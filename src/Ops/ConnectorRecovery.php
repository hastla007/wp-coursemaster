<?php
/**
 * Support recovery for registered connectors: failed-event view, retry,
 * discard, pause/resume and reconcile (R0-34 §3.2 e, §4.1 IA-04…IA-06,
 * §4.2, §4.3; R0-13 §3 K-14/K-16; R3-10).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Ops;

use CourseCaptain\Access\GrantReconciler;
use CourseCaptain\Access\GrantSourceAdapter;
use CourseCaptain\Access\SelfEnrollment;
use CourseCaptain\Access\SourceStatusMapper;
use CourseCaptain\Connector\ConnectorHealth;
use CourseCaptain\Connector\ConnectorRegistry;
use CourseCaptain\Connector\GrantSourceConnector;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Event\AuditLog;
use CourseCaptain\Event\CorrelationContext;
use CourseCaptain\Event\OutboxDispatcher;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Storage\Database;
use CourseCaptain\Storage\NamedLock;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * Operator tooling for any registered connector (Free core, E-542). Rules:
 *
 * - Reading the failed-event list needs `ccap_view_system_status` (#22,
 *   E-255); it holds metadata only (event type, correlation ID, error
 *   class, attempts, times, "person affected" yes/no) – never payloads,
 *   error texts, user references or object IDs (R0-34 §3.2 e).
 * - Retry, pause and resume need `ccap_manage_integrations` (#20);
 *   discard and reconcile additionally `ccap_run_maintenance` (#23,
 *   R0-34 §2.5, R0-13 K-14). The CLI acts as system actor.
 * - Every action filters on `subscriber_id = connector:<id>`; a delivery
 *   ID of another subscriber is `ccap_not_found` for the whole action (SR-4,
 *   no existence oracle). Row changes are compare-and-set on the status
 *   (ID-3); counted are the affected rows.
 * - Work and audit share one transaction; a `request_key` returns the first
 *   result without a second effect (ID-1, scope `ia_<action>:<id>`).
 * - No `SELECT … FOR UPDATE`: the CAS update decides (R0-21).
 */
final class ConnectorRecovery {

	public const MAX_MANUAL_RETRIES = 5;
	public const MAX_ROWS           = 1000;
	public const PAGE               = 50;
	public const RECONCILE_BATCH    = 200;
	public const AUDIT_IDS          = 20;
	public const CORE_SOURCES       = array( 'manual', 'group_seat', SelfEnrollment::SOURCE );
	public const REPLAY_MAX_EVENTS  = 10000;
	public const REPLAY_STEP        = 500;
	public const TYPE_PATTERN       = '/^[a-z]+(\.[a-z_]+)*(\.\*)?$/';

	/**
	 * Constructor.
	 *
	 * @param Database $db Database.
	 */
	public function __construct( private Database $db ) {
	}

	/**
	 * Instance for the current site.
	 *
	 * @return self
	 */
	public static function current(): self {
		return new self( Database::current() );
	}

	/**
	 * Failed and dead deliveries of one connector (metadata only, newest first).
	 *
	 * @param Actor  $actor  Viewer (#22).
	 * @param string $id     Connector ID.
	 * @param int    $page   Page (1-based).
	 * @param int    $per    Rows per page (1…200).
	 * @return array{total: int, page: int, pages: int, items: list<array{delivery_id: int, event_id: string, event_type: string, schema_version: string, object_type: string, status: string, error_class: string, attempts: int, manual_retries: int, created_at: string|null, last_attempt_at: string|null, correlation_id: string|null, has_person: bool}>}
	 * @throws CourseException `ccap_forbidden`, `ccap_not_found`.
	 */
	public function failures( Actor $actor, string $id, int $page = 1, int $per = self::PAGE ): array {
		ConnectorRegistry::assert_cap( $actor, ConnectorRegistry::VIEW_CAP );
		$this->assert_known( $id );
		$per   = max( 1, min( 200, $per ) );
		$table = $this->db->table( 'ccap_outbox_delivery' );
		$total = (int) $this->db->scalar( $this->db->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE subscriber_id = %s AND status IN ('failed', 'dead')", ConnectorRegistry::SUBSCRIBER_PREFIX . $id ) );
		$pages = max( 1, (int) ceil( $total / $per ) );
		$page  = max( 1, min( $pages, $page ) );
		$rows  = $this->db->rows(
			$this->db->prepare(
				'SELECT d.id, d.status, d.attempts, d.manual_retries, d.last_error_class, d.created_at, d.next_attempt_at, e.event_uuid, e.event_type, e.schema_version, e.object_type, e.correlation_id, (e.user_ref IS NOT NULL) AS has_person FROM `' . $table . '` d JOIN `' . $this->db->table( 'ccap_outbox_event' ) . "` e ON e.event_uuid = d.event_uuid WHERE d.subscriber_id = %s AND d.status IN ('failed', 'dead') ORDER BY d.id DESC LIMIT %d OFFSET %d",
				ConnectorRegistry::SUBSCRIBER_PREFIX . $id,
				$per,
				( $page - 1 ) * $per
			)
		);
		$items = array();
		foreach ( $rows as $row ) {
			$items[] = array(
				'delivery_id'     => (int) $row['id'],
				'event_id'        => (string) $row['event_uuid'],
				'event_type'      => (string) $row['event_type'],
				'schema_version'  => (string) $row['schema_version'],
				'object_type'     => (string) $row['object_type'],
				'status'          => (string) $row['status'],
				'error_class'     => ConnectorHealth::error_class( (string) $row['last_error_class'] ),
				'attempts'        => (int) $row['attempts'],
				'manual_retries'  => (int) $row['manual_retries'],
				'created_at'      => self::rfc( $row['created_at'] ),
				'last_attempt_at' => self::rfc( $row['next_attempt_at'] ?? $row['created_at'] ),
				'correlation_id'  => self::uuid_or_null( $row['correlation_id'] ?? null ),
				'has_person'      => 1 === (int) $row['has_person'],
			);
		}
		return array(
			'total' => $total,
			'page'  => $page,
			'pages' => $pages,
			'items' => $items,
		);
	}

	/**
	 * Health report of one connector: state, thresholds, metrics, pause,
	 * last success/failure (no payloads, no persons).
	 *
	 * @param Actor  $actor Viewer (#22).
	 * @param string $id    Connector ID.
	 * @return array<string, mixed>
	 * @throws CourseException `ccap_forbidden`, `ccap_not_found`.
	 */
	public function health( Actor $actor, string $id ): array {
		ConnectorRegistry::assert_cap( $actor, ConnectorRegistry::VIEW_CAP );
		$status = ConnectorRegistry::instance()->status( $id );
		if ( null === $status ) {
			throw new CourseException( 'ccap_not_found', 'Unknown connector.', 404 );
		}
		$success = is_array( $status['last_success'] ) ? (string) $status['last_success']['at'] : null;
		$failure = is_array( $status['last_failure'] ) ? $status['last_failure'] : array();
		return array(
			'id'               => $id,
			'state'            => $status['state'],
			'state_reason'     => $status['state_reason'],
			'state_since'      => $status['state_since'],
			'enabled'          => $status['opt_in']['enabled'],
			'paused'           => $status['paused'],
			'halted'           => in_array( ConnectorRegistry::SUBSCRIBER_PREFIX . $id, ConnectorRegistry::instance()->halted_subscribers(), true ),
			'thresholds'       => ConnectorHealth::thresholds(),
			'streak'           => (int) ( $failure['streak'] ?? 0 ),
			'test_streak'      => (int) ( $failure['test_streak'] ?? 0 ),
			'last_success_at'  => $success,
			'last_success_age' => null === $success ? null : max( 0, $this->db->time() - (int) strtotime( $success ) ),
			'last_failure'     => array() === $failure ? null : array_intersect_key( $failure, array_flip( array( 'at', 'error_class', 'error_code', 'ref', 'correlation_id' ) ) ),
			'metrics'          => $status['health'],
		);
	}

	/**
	 * IA-04 Retry: one delivery or all failed/dead deliveries of the
	 * connector (at most 1 000, at most 5 manual retries per delivery);
	 * same event ID, attempts reset, due now.
	 *
	 * @param Actor    $actor       Actor (#20).
	 * @param string   $id          Connector ID.
	 * @param int|null $delivery    Delivery ID or null for all.
	 * @param string   $request_key Form key.
	 * @return array{count: int, skipped: int}
	 * @throws CourseException `ccap_forbidden`, `ccap_not_found`, `ccap_integration_state_invalid`, `ccap_idempotency_conflict`.
	 */
	public function retry( Actor $actor, string $id, ?int $delivery = null, string $request_key = '' ): array {
		ConnectorRegistry::assert_cap( $actor, ConnectorRegistry::MANAGE_CAP );
		$this->assert_enabled( $id );
		$result = $this->db->transaction(
			function ( Database $db ) use ( $actor, $id, $delivery, $request_key ): array {
				$stored = RepairService::current()->claim( $actor, 'ia_retry:' . $id, $request_key, (string) $delivery );
				if ( null !== $stored ) {
					return array(
						'count'   => (int) ( $stored['count'] ?? 0 ),
						'skipped' => (int) ( $stored['skipped'] ?? 0 ),
					);
				}
				$table = $db->table( 'ccap_outbox_delivery' );
				$sub   = ConnectorRegistry::SUBSCRIBER_PREFIX . $id;
				if ( null !== $delivery ) {
					$row = $this->own_delivery( $id, $delivery );
					if ( (int) $row['manual_retries'] >= self::MAX_MANUAL_RETRIES && in_array( $row['status'], array( 'failed', 'dead' ), true ) ) {
						throw new CourseException( 'ccap_integration_state_invalid', 'This delivery was retried too often; discard it instead.', 409, array( 'reason' => 'manual_retry_limit' ) );
					}
					$ids     = in_array( $row['status'], array( 'failed', 'dead' ), true ) ? array( $delivery ) : array();
					$skipped = 0;
				} else {
					$ids     = array_map( 'intval', array_column( $db->rows( $db->prepare( "SELECT id FROM `{$table}` WHERE subscriber_id = %s AND status IN ('failed', 'dead') AND manual_retries < %d ORDER BY id LIMIT %d", $sub, self::MAX_MANUAL_RETRIES, self::MAX_ROWS ) ), 'id' ) );
					$skipped = (int) $db->scalar( $db->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE subscriber_id = %s AND status IN ('failed', 'dead') AND manual_retries >= %d", $sub, self::MAX_MANUAL_RETRIES ) );
				}
				$count = array() === $ids ? 0 : $db->execute(
					$db->prepare(
						"UPDATE `{$table}` SET status = 'pending', attempts = 0, next_attempt_at = %s, manual_retries = manual_retries + 1, locked_until = NULL, lock_owner = NULL WHERE subscriber_id = %s AND status IN ('failed', 'dead') AND manual_retries < %d AND id IN (" . implode( ',', $ids ) . ')', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integer IDs.
						$db->now(),
						$sub,
						self::MAX_MANUAL_RETRIES
					)
				);
				if ( $count > 0 ) {
					AuditLog::write( $db, $actor, 'delivery_retried', 'integration', $id, null, self::id_context( $ids, $count ) + array( 'skipped' => $skipped ) );
				}
				$result = array(
					'count'   => $count,
					'skipped' => $skipped,
				);
				RepairService::current()->complete( $actor, 'ia_retry:' . $id, $request_key, $result );
				return $result;
			}
		);
		if ( $result['count'] > 0 ) {
			OutboxDispatcher::schedule_soon();
		}
		return $result;
	}

	/**
	 * IA-06 Discard: one or all failed/dead deliveries (at most 1 000) become
	 * `skipped/discarded`; the event stays in the log.
	 *
	 * @param Actor    $actor       Actor (#20 and #23).
	 * @param string   $id          Connector ID (also of a connector that is no longer registered).
	 * @param int|null $delivery    Delivery ID or null for all.
	 * @param string   $reason      Justification (≥ 10 characters).
	 * @param string   $request_key Form key.
	 * @return array{count: int, by_error_class: array<string, int>}
	 * @throws CourseException `ccap_forbidden`, `ccap_reason_required`, `ccap_not_found`, `ccap_idempotency_conflict`.
	 */
	public function discard( Actor $actor, string $id, ?int $delivery, string $reason, string $request_key = '' ): array {
		ConnectorRegistry::assert_cap( $actor, ConnectorRegistry::MANAGE_CAP );
		self::assert_maintenance( $actor );
		$reason = RepairService::reason( $reason );
		$this->assert_known( $id );
		return $this->db->transaction(
			function ( Database $db ) use ( $actor, $id, $delivery, $reason, $request_key ): array {
				$stored = RepairService::current()->claim( $actor, 'ia_discard:' . $id, $request_key, $delivery . '|' . $reason );
				if ( null !== $stored ) {
					return array(
						'count'          => (int) ( $stored['count'] ?? 0 ),
						'by_error_class' => array_map( 'intval', (array) ( $stored['by_error_class'] ?? array() ) ),
					);
				}
				$table = $db->table( 'ccap_outbox_delivery' );
				$sub   = ConnectorRegistry::SUBSCRIBER_PREFIX . $id;
				if ( null !== $delivery ) {
					$row  = $this->own_delivery( $id, $delivery );
					$rows = in_array( $row['status'], array( 'failed', 'dead' ), true ) ? array( $row ) : array();
				} else {
					$rows = $db->rows( $db->prepare( "SELECT id, status, last_error_class FROM `{$table}` WHERE subscriber_id = %s AND status IN ('failed', 'dead') ORDER BY id LIMIT %d", $sub, self::MAX_ROWS ) );
				}
				$ids     = array_map( 'intval', array_column( $rows, 'id' ) );
				$classes = array();
				foreach ( $rows as $row ) {
					$class             = ConnectorHealth::error_class( (string) ( $row['last_error_class'] ?? '' ) );
					$classes[ $class ] = ( $classes[ $class ] ?? 0 ) + 1;
				}
				ksort( $classes );
				$count = array() === $ids ? 0 : $db->execute(
					$db->prepare(
						"UPDATE `{$table}` SET status = 'skipped', skip_reason = 'discarded', discarded_at = %s, locked_until = NULL, lock_owner = NULL WHERE subscriber_id = %s AND status IN ('failed', 'dead') AND id IN (" . implode( ',', $ids ) . ')', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integer IDs.
						$db->now(),
						$sub
					)
				);
				if ( $count > 0 ) {
					AuditLog::write( $db, $actor, 'dead_letter_discarded', 'integration', $id, $reason, self::id_context( $ids, $count ) + array( 'by_error_class' => $classes ) );
				}
				$result = array(
					'count'          => $count,
					'by_error_class' => $count > 0 ? $classes : array(),
				);
				RepairService::current()->complete( $actor, 'ia_discard:' . $id, $request_key, $result );
				return $result;
			}
		);
	}

	/**
	 * IA-05 Pause: the dispatcher skips the connector (AB-7); events and
	 * delivery rows keep being created. Already paused → `unchanged`.
	 *
	 * @param Actor  $actor       Actor (#20).
	 * @param string $id          Connector ID.
	 * @param string $reason      Justification (≥ 10 characters; audit only).
	 * @param string $request_key Form key.
	 * @return array{code: string}
	 * @throws CourseException `ccap_forbidden`, `ccap_reason_required`, `ccap_not_found`, `ccap_integration_state_invalid`.
	 */
	public function pause( Actor $actor, string $id, string $reason, string $request_key = '' ): array {
		ConnectorRegistry::assert_cap( $actor, ConnectorRegistry::MANAGE_CAP );
		$reason = RepairService::reason( $reason );
		$this->assert_enabled( $id );
		$result = $this->db->transaction(
			function ( Database $db ) use ( $actor, $id, $reason, $request_key ): array {
				$stored = RepairService::current()->claim( $actor, 'ia_pause:' . $id, $request_key, $reason );
				if ( null !== $stored ) {
					return array( 'code' => (string) ( $stored['code'] ?? 'unchanged' ) );
				}
				$result = array( 'code' => 'unchanged' );
				if ( null === ConnectorHealth::paused( $id ) ) {
					$before = (array) ConnectorRegistry::instance()->status( $id );
					AuditLog::write(
						$db,
						$actor,
						'integration_paused',
						'integration',
						$id,
						$reason,
						array(
							'state_before'  => (string) ( $before['state'] ?? '' ),
							'reason_before' => (string) ( $before['state_reason'] ?? '' ),
						)
					);
					ConnectorHealth::set_paused( $id, self::role_of( $actor ), $db->time() );
					$result = array( 'code' => 'updated' );
				}
				RepairService::current()->complete( $actor, 'ia_pause:' . $id, $request_key, $result );
				return $result;
			}
		);
		ConnectorRegistry::instance()->status( $id );
		return $result;
	}

	/**
	 * IA-05 Resume: normal claim again; not paused → `unchanged`.
	 *
	 * @param Actor  $actor       Actor (#20).
	 * @param string $id          Connector ID.
	 * @param string $request_key Form key.
	 * @return array{code: string}
	 * @throws CourseException `ccap_forbidden`, `ccap_not_found`.
	 */
	public function resume( Actor $actor, string $id, string $request_key = '' ): array {
		ConnectorRegistry::assert_cap( $actor, ConnectorRegistry::MANAGE_CAP );
		$this->assert_known( $id );
		$result = $this->db->transaction(
			function ( Database $db ) use ( $actor, $id, $request_key ): array {
				$stored = RepairService::current()->claim( $actor, 'ia_resume:' . $id, $request_key, '' );
				if ( null !== $stored ) {
					return array( 'code' => (string) ( $stored['code'] ?? 'unchanged' ) );
				}
				$result = array( 'code' => 'unchanged' );
				$paused = ConnectorHealth::paused( $id );
				if ( null !== $paused ) {
					AuditLog::write( $db, $actor, 'integration_resumed', 'integration', $id, null, array( 'paused_since' => $paused['since'] ) );
					ConnectorHealth::set_paused( $id, null, $db->time() );
					$result = array( 'code' => 'updated' );
				}
				RepairService::current()->complete( $actor, 'ia_resume:' . $id, $request_key, $result );
				return $result;
			}
		);
		if ( 'updated' === $result['code'] ) {
			if ( null !== ConnectorRegistry::instance()->get( $id ) ) {
				ConnectorRegistry::instance()->status( $id );
			}
			OutboxDispatcher::schedule_soon();
		}
		return $result;
	}

	/**
	 * Reconcile (K-14 for a connector source): asks the connector's
	 * `GrantSourceAdapter` for the current snapshot of one source reference
	 * or of a batch of the references the core already knows for its source
	 * type, and applies the difference with the `GrantReconciler`
	 * (idempotent, stale revisions ignored, E-29). The v1 contract has no
	 * listing of source objects, so references the core never saw cannot be
	 * found here (E-543). External calls run outside a transaction (R-6);
	 * one run per connector at a time (named lock).
	 *
	 * @param Actor  $actor       Actor (#20 and #23).
	 * @param string $id          Connector ID.
	 * @param string $reference   One source reference, or '' for a batch.
	 * @param int    $after       Batch cursor (`next` of the previous batch; an internal grant ID, never a reference).
	 * @param string $request_key Form key.
	 * @return array{checked: int, created: int, changed: int, stale: int, no_change: int, errors: int, next: int|null, correlation_id: string}
	 * @throws CourseException `ccap_forbidden`, `ccap_not_found`, `ccap_integration_state_invalid`, `ccap_invalid_param`, `ccap_resource_busy`.
	 */
	public function reconcile( Actor $actor, string $id, string $reference = '', int $after = 0, string $request_key = '' ): array {
		ConnectorRegistry::assert_cap( $actor, ConnectorRegistry::MANAGE_CAP );
		self::assert_maintenance( $actor );
		$this->assert_enabled( $id );
		$registry  = ConnectorRegistry::instance();
		$connector = $registry->get( $id );
		if ( ! $connector instanceof GrantSourceConnector || ! in_array( 'grant_source', $registry->handshake( $id )['capabilities'], true ) ) {
			throw new CourseException( 'ccap_integration_state_invalid', 'The connector has no grant source.', 409, array( 'reason' => 'no_grant_source' ) );
		}
		$reference = trim( $reference );
		if ( strlen( $reference ) > 191 || $after < 0 ) {
			throw new CourseException( 'ccap_invalid_param', 'The source reference is too long.', 400 );
		}
		$adapter = $registry->guard( $id, 'grant_source_adapter', static fn() => $connector->grant_source_adapter(), null );
		$mapper  = $registry->guard( $id, 'source_status_mapper', static fn() => $connector->source_status_mapper(), null );
		$type    = $adapter instanceof GrantSourceAdapter ? $registry->guard( $id, 'source_type', static fn(): string => $adapter->source_type(), null ) : null;
		if ( ! $adapter instanceof GrantSourceAdapter || ! $mapper instanceof SourceStatusMapper || ! is_string( $type ) || 1 !== preg_match( '/^[a-z0-9_]{1,32}$/', $type ) || in_array( $type, self::CORE_SOURCES, true ) ) {
			$registry->status( $id );
			throw new CourseException( 'ccap_integration_state_invalid', 'The grant source of the connector is not available.', 409, array( 'reason' => 'source_unavailable' ) );
		}
		$lock = NamedLock::for_key( $this->db, 'integration-reconcile:' . $id );
		if ( NamedLock::ACQUIRED !== $lock->acquire( 0 ) ) {
			throw new CourseException( 'ccap_resource_busy', 'A reconcile run for this connector is already running.', 409, array( 'reason' => 'lock' ) );
		}
		try {
			$stored = RepairService::current()->claim( $actor, 'ia_reconcile:' . $id, $request_key, $reference . '|' . $after );
			if ( null !== $stored ) {
				return self::reconcile_result( $stored );
			}
			$grants = $this->db->table( 'ccap_grant' );
			if ( '' !== $reference ) {
				$references = array( $reference );
				$next       = null;
			} else {
				$batch      = $this->db->rows( $this->db->prepare( "SELECT source_id, MIN(id) AS first_id FROM `{$grants}` WHERE source_type = %s GROUP BY source_id HAVING first_id > %d ORDER BY first_id LIMIT %d", $type, $after, self::RECONCILE_BATCH + 1 ) );
				$next       = count( $batch ) > self::RECONCILE_BATCH ? (int) $batch[ self::RECONCILE_BATCH - 1 ]['first_id'] : null;
				$references = array_map( 'strval', array_column( array_slice( $batch, 0, self::RECONCILE_BATCH ), 'source_id' ) );
			}
			$correlation = $this->db->uuid();
			$result      = array(
				'checked'        => 0,
				'created'        => 0,
				'changed'        => 0,
				'stale'          => 0,
				'no_change'      => 0,
				'errors'         => 0,
				'next'           => $next,
				'correlation_id' => $correlation,
			);
			$reconciler  = GrantReconciler::current();
			foreach ( $references as $ref ) {
				++$result['checked'];
				try {
					$outcome = CorrelationContext::run( $correlation, null, static fn(): array => $reconciler->reconcile( $adapter, $mapper, $ref, null, Actor::connector( $id ) ) );
				} catch ( Throwable $e ) {
					++$result['errors'];
					Log::write(
						'error',
						'connector.reconcile_failed',
						array(
							'connector' => $id,
							'error'     => get_class( $e ),
						)
					);
					continue;
				}
				$result['created'] += $outcome['created'];
				$result['changed'] += $outcome['changed'];
				if ( $outcome['stale'] ) {
					++$result['stale'];
				} elseif ( $outcome['no_change'] || 0 === $outcome['created'] + $outcome['changed'] ) {
					++$result['no_change'];
				}
			}
		} finally {
			$lock->release();
		}
		if ( $result['errors'] > 0 ) {
			$registry->record_failure( $id, 'partner_error', 'ccap_temporarily_unavailable', 'reconcile', $correlation, false );
		}
		AuditLog::write(
			$this->db,
			$actor,
			'reconcile_applied',
			'integration',
			$id,
			null,
			array(
				'scope'            => '' === $reference ? 'batch' : 'reference',
				'reference_sha256' => '' === $reference ? null : hash( 'sha256', $reference ),
				'correlation_id'   => $correlation,
			) + array_intersect_key( $result, array_flip( array( 'checked', 'created', 'changed', 'stale', 'no_change', 'errors' ) ) ) + array( 'more' => null !== $result['next'] )
		);
		RepairService::current()->complete( $actor, 'ia_reconcile:' . $id, $request_key, $result );
		return $result;
	}

	/**
	 * IA-03 Replay (R3-12, E-584): deliver events of the log again to one
	 * connector, from a point in time and optionally only some types.
	 *
	 * - Events the connector would receive today (catalogue type, subscribed
	 *   schema major, granted privacy classes) get a delivery row: a missing
	 *   row is created (`INSERT IGNORE`, backfill after opt-in), a
	 *   `failed`/`dead`/`skipped` row is reset to `pending`; `delivered` rows
	 *   only with `$include_delivered` (E-311). Always the **same event ID**,
	 *   so subscribers deduplicate on `event_id`; nothing new is created.
	 * - Events with a class the operator did not grant end as
	 *   `skipped/privacy_not_granted` (INT-037).
	 * - `pending` and `dispatching` rows are left alone (counted `unchanged`).
	 * - The start is clamped to the retention of the log (INT-034); Free keeps
	 *   only events that had a subscriber when they were created (E-119 is Pro).
	 * - At most 10 000 events per run in steps of 500, cursor `next`
	 *   (`ccap_outbox_event.id`); one run per connector (named lock, busy →
	 *   `ccap_resource_busy`, INT-035); not while paused (INT-039).
	 *
	 * @param Actor    $actor             Actor (#20 and #23).
	 * @param string   $id                Connector ID.
	 * @param string   $since             Start (`Y-m-d`, `Y-m-d H:i:s` or RFC 3339, UTC).
	 * @param string[] $types             Type patterns (`grant.*`, `course.completed`); empty = all subscribed.
	 * @phpstan-param list<string> $types
	 * @param bool     $include_delivered Also re-send delivered events (E-311).
	 * @param string   $reason            Justification (≥ 10 characters; audit).
	 * @param int      $after             Cursor (`next` of the previous run).
	 * @param string   $request_key       Form key.
	 * @return array{scanned: int, created: int, reset: int, privacy_skipped: int, unchanged: int, since: string, clamped: bool, next: int|null, correlation_id: string}
	 * @throws CourseException `ccap_forbidden`, `ccap_reason_required`, `ccap_not_found`, `ccap_invalid_param`, `ccap_integration_state_invalid`, `ccap_resource_busy`, `ccap_idempotency_conflict`.
	 */
	public function replay( Actor $actor, string $id, string $since, array $types, bool $include_delivered, string $reason, int $after = 0, string $request_key = '' ): array {
		ConnectorRegistry::assert_cap( $actor, ConnectorRegistry::MANAGE_CAP );
		self::assert_maintenance( $actor );
		$reason = RepairService::reason( $reason );
		$this->assert_enabled( $id );
		$registry = ConnectorRegistry::instance();
		if ( ! in_array( 'event_subscriber', $registry->handshake( $id )['capabilities'], true ) ) {
			throw new CourseException( 'ccap_integration_state_invalid', 'The connector receives no events.', 409, array( 'reason' => 'no_event_subscriber' ) );
		}
		if ( null !== ConnectorHealth::paused( $id ) ) {
			throw new CourseException( 'ccap_integration_state_invalid', 'Resume the delivery before a replay.', 409, array( 'reason' => 'paused' ) );
		}
		$time  = strtotime( trim( $since ) . ( 1 === preg_match( '/(Z|[+-]\d{2}:?\d{2})$/', trim( $since ) ) ? '' : ' UTC' ) );
		$types = array_values( array_unique( array_filter( array_map( 'trim', $types ) ) ) );
		if ( '' === trim( $since ) || false === $time || $after < 0 || count( $types ) > 50 || array() !== array_filter( $types, static fn( string $t ): bool => 1 !== preg_match( self::TYPE_PATTERN, $t ) ) ) {
			throw new CourseException( 'ccap_invalid_param', 'Give a valid start date and event types such as grant.* or course.completed.', 400 );
		}
		$floor   = $this->db->time() - max( 1, \CourseCaptain\Privacy\RetentionPolicy::int( 'inbox_days' ) ) * DAY_IN_SECONDS;
		$clamped = $time < $floor;
		$start   = gmdate( 'Y-m-d H:i:s', max( $time, $floor ) );
		$lock    = NamedLock::for_key( $this->db, 'integration-replay:' . $id );
		if ( NamedLock::ACQUIRED !== $lock->acquire( 0 ) ) {
			throw new CourseException( 'ccap_resource_busy', 'A replay for this connector is already running.', 409, array( 'reason' => 'lock' ) );
		}
		try {
			$params = implode( '|', array( $start, implode( ',', $types ), $include_delivered ? '1' : '0', (string) $after, $reason ) );
			$stored = RepairService::current()->claim( $actor, 'ia_replay:' . $id, $request_key, $params );
			if ( null !== $stored ) {
				return self::replay_result( $stored );
			}
			$result = array(
				'scanned'         => 0,
				'created'         => 0,
				'reset'           => 0,
				'privacy_skipped' => 0,
				'unchanged'       => 0,
				'since'           => self::rfc( $start ) ?? '',
				'clamped'         => $clamped,
				'next'            => null,
				'correlation_id'  => $this->db->uuid(),
			);
			$events = $this->db->table( 'ccap_outbox_event' );
			$cursor = $after;
			while ( $result['scanned'] < self::REPLAY_MAX_EVENTS ) {
				$rows = $this->db->rows( $this->db->prepare( "SELECT id, event_uuid, event_type, privacy_tags FROM `{$events}` WHERE id > %d AND created_at >= %s ORDER BY id LIMIT %d", $cursor, $start, self::REPLAY_STEP ) );
				if ( array() === $rows ) {
					break;
				}
				$this->db->transaction(
					function ( Database $db ) use ( $rows, $id, $types, $include_delivered, $registry, &$result ): void {
						foreach ( $rows as $row ) {
							++$result['scanned'];
							$type = (string) $row['event_type'];
							if ( array() !== $types && array() === array_filter( $types, static fn( string $t ): bool => \CourseCaptain\Event\EventCatalog::matches( $t, $type ) ) ) {
								continue;
							}
							$decision = $registry->delivery_decision( $id, $type, array_values( array_filter( explode( ',', (string) $row['privacy_tags'] ) ) ) );
							if ( 'deliver' === $decision ) {
								$this->replay_row( $db, (string) $row['event_uuid'], $id, $include_delivered, $result );
							} elseif ( 'privacy_not_granted' === $decision ) {
								$this->replay_privacy_skip( $db, (string) $row['event_uuid'], $id, $result );
							}
						}
					}
				);
				$cursor = (int) $rows[ count( $rows ) - 1 ]['id'];
				if ( count( $rows ) < self::REPLAY_STEP ) {
					$cursor = 0;
					break;
				}
			}
			if ( $cursor > 0 && $result['scanned'] >= self::REPLAY_MAX_EVENTS ) {
				$result['next'] = $cursor;
			}
			AuditLog::write(
				$this->db,
				$actor,
				'deliveries_replayed',
				'integration',
				$id,
				$reason,
				array(
					'since'             => $result['since'],
					'clamped'           => $clamped,
					'types'             => $types,
					'include_delivered' => $include_delivered,
					'correlation_id'    => $result['correlation_id'],
					'more'              => null !== $result['next'],
				) + array_intersect_key( $result, array_flip( array( 'scanned', 'created', 'reset', 'privacy_skipped', 'unchanged' ) ) )
			);
			RepairService::current()->complete( $actor, 'ia_replay:' . $id, $request_key, $result );
		} finally {
			$lock->release();
		}
		if ( $result['created'] + $result['reset'] > 0 ) {
			OutboxDispatcher::schedule_soon();
		}
		return self::replay_result( $result );
	}

	/**
	 * Create or reset the delivery row of one event (same event ID).
	 *
	 * @param Database             $db                Database (in transaction).
	 * @param string               $event_uuid        Event.
	 * @param string               $id                Connector ID.
	 * @param bool                 $include_delivered Reset delivered rows too.
	 * @param array<string, mixed> $result            Counters.
	 * @return void
	 */
	private function replay_row( Database $db, string $event_uuid, string $id, bool $include_delivered, array &$result ): void {
		$table = $db->table( 'ccap_outbox_delivery' );
		$sub   = ConnectorRegistry::SUBSCRIBER_PREFIX . $id;
		$now   = $db->now();
		if ( 1 === $db->execute( $db->prepare( "INSERT IGNORE INTO `{$table}` (event_uuid, subscriber_id, status, created_at) VALUES (%s, %s, 'pending', %s)", $event_uuid, $sub, $now ) ) ) {
			++$result['created'];
			return;
		}
		$statuses = $include_delivered ? "'failed', 'dead', 'skipped', 'delivered'" : "'failed', 'dead', 'skipped'";
		$reset    = $db->execute(
			$db->prepare(
				"UPDATE `{$table}` SET status = 'pending', attempts = 0, next_attempt_at = %s, manual_retries = LEAST(manual_retries + 1, 65535), skip_reason = NULL, discarded_at = NULL, locked_until = NULL, lock_owner = NULL WHERE event_uuid = %s AND subscriber_id = %s AND status IN ({$statuses})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed status list.
				$now,
				$event_uuid,
				$sub
			)
		);
		if ( $reset > 0 ) {
			++$result['reset'];
		} else {
			++$result['unchanged'];
		}
	}

	/**
	 * Mark one event as not deliverable for lack of a privacy grant (INT-037).
	 *
	 * @param Database             $db         Database (in transaction).
	 * @param string               $event_uuid Event.
	 * @param string               $id         Connector ID.
	 * @param array<string, mixed> $result     Counters.
	 * @return void
	 */
	private function replay_privacy_skip( Database $db, string $event_uuid, string $id, array &$result ): void {
		$table = $db->table( 'ccap_outbox_delivery' );
		$sub   = ConnectorRegistry::SUBSCRIBER_PREFIX . $id;
		$done  = $db->execute( $db->prepare( "INSERT IGNORE INTO `{$table}` (event_uuid, subscriber_id, status, skip_reason, created_at) VALUES (%s, %s, 'skipped', 'privacy_not_granted', %s)", $event_uuid, $sub, $db->now() ) );
		if ( 0 === $done ) {
			$done = $db->execute( $db->prepare( "UPDATE `{$table}` SET status = 'skipped', skip_reason = 'privacy_not_granted', locked_until = NULL, lock_owner = NULL WHERE event_uuid = %s AND subscriber_id = %s AND status IN ('failed', 'dead', 'skipped', 'pending')", $event_uuid, $sub ) );
		}
		$result['privacy_skipped'] += $done > 0 ? 1 : 0;
	}

	/**
	 * Stored replay result.
	 *
	 * @param array<string, mixed> $stored Stored.
	 * @return array{scanned: int, created: int, reset: int, privacy_skipped: int, unchanged: int, since: string, clamped: bool, next: int|null, correlation_id: string}
	 */
	private static function replay_result( array $stored ): array {
		return array(
			'scanned'         => (int) ( $stored['scanned'] ?? 0 ),
			'created'         => (int) ( $stored['created'] ?? 0 ),
			'reset'           => (int) ( $stored['reset'] ?? 0 ),
			'privacy_skipped' => (int) ( $stored['privacy_skipped'] ?? 0 ),
			'unchanged'       => (int) ( $stored['unchanged'] ?? 0 ),
			'since'           => (string) ( $stored['since'] ?? '' ),
			'clamped'         => ! empty( $stored['clamped'] ),
			'next'            => isset( $stored['next'] ) ? (int) $stored['next'] : null,
			'correlation_id'  => (string) ( $stored['correlation_id'] ?? '' ),
		);
	}

	/**
	 * A delivery of this connector (any status) or `ccap_not_found`.
	 *
	 * @param string $id       Connector ID.
	 * @param int    $delivery Delivery ID.
	 * @return array<string, mixed>
	 * @throws CourseException `ccap_not_found` for an unknown ID or another subscriber (SR-4).
	 */
	private function own_delivery( string $id, int $delivery ): array {
		$row = $this->db->row( $this->db->prepare( 'SELECT id, status, manual_retries, last_error_class FROM `' . $this->db->table( 'ccap_outbox_delivery' ) . '` WHERE id = %d AND subscriber_id = %s', $delivery, ConnectorRegistry::SUBSCRIBER_PREFIX . $id ) );
		if ( null === $row ) {
			throw new CourseException( 'ccap_not_found', 'Unknown delivery.', 404 );
		}
		return $row;
	}

	/**
	 * Registered or still known by its status row.
	 *
	 * @param string $id Connector ID.
	 * @return void
	 * @throws CourseException `ccap_not_found`.
	 */
	private function assert_known( string $id ): void {
		if ( 1 !== preg_match( ConnectorRegistry::ID_PATTERN, $id ) || ( null === ConnectorRegistry::instance()->get( $id ) && null === ConnectorRegistry::instance()->row( $id ) ) ) {
			throw new CourseException( 'ccap_not_found', 'Unknown connector.', 404 );
		}
	}

	/**
	 * Registered, compatible and enabled (ID-7).
	 *
	 * @param string $id Connector ID.
	 * @return void
	 * @throws CourseException `ccap_not_found`, `ccap_integration_state_invalid`.
	 */
	private function assert_enabled( string $id ): void {
		$this->assert_known( $id );
		$registry = ConnectorRegistry::instance();
		$status   = null === $registry->get( $id ) ? null : $registry->status( $id );
		if ( null === $status || ! $registry->exchange_allowed( $id ) ) {
			$details = array(
				'state'        => (string) ( $status['state'] ?? 'not_registered' ),
				'state_reason' => (string) ( $status['state_reason'] ?? '' ),
			);
			throw new CourseException( 'ccap_integration_state_invalid', 'This action is not possible in the current state of the connector.', 409, $details ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Data array, not output.
		}
	}

	/**
	 * `ccap_run_maintenance` for mass actions (R0-34 §2.5).
	 *
	 * @param Actor $actor Actor.
	 * @return void
	 * @throws CourseException `ccap_forbidden`.
	 */
	private static function assert_maintenance( Actor $actor ): void {
		if ( ! RepairService::can( $actor ) ) {
			throw new CourseException( 'ccap_forbidden', 'Not allowed to run repair actions.', 403 );
		}
	}

	/**
	 * Audit context of affected deliveries: count, SHA-256 of the sorted IDs, at most 20 IDs (R0-34 §4.3).
	 *
	 * @param int[] $ids   Selected IDs.
	 * @phpstan-param list<int> $ids
	 * @param int   $count Affected rows.
	 * @return array<string, mixed>
	 */
	private static function id_context( array $ids, int $count ): array {
		sort( $ids );
		return array(
			'count'        => $count,
			'ids_sha256'   => hash( 'sha256', implode( ',', $ids ) ),
			'delivery_ids' => array_slice( $ids, 0, self::AUDIT_IDS ),
		);
	}

	/**
	 * Stored reconcile result.
	 *
	 * @param array<string, mixed> $stored Stored.
	 * @return array{checked: int, created: int, changed: int, stale: int, no_change: int, errors: int, next: int|null, correlation_id: string}
	 */
	private static function reconcile_result( array $stored ): array {
		return array(
			'checked'        => (int) ( $stored['checked'] ?? 0 ),
			'created'        => (int) ( $stored['created'] ?? 0 ),
			'changed'        => (int) ( $stored['changed'] ?? 0 ),
			'stale'          => (int) ( $stored['stale'] ?? 0 ),
			'no_change'      => (int) ( $stored['no_change'] ?? 0 ),
			'errors'         => (int) ( $stored['errors'] ?? 0 ),
			'next'           => isset( $stored['next'] ) ? (int) $stored['next'] : null,
			'correlation_id' => (string) ( $stored['correlation_id'] ?? '' ),
		);
	}

	/**
	 * Role recorded for the pause (no person, like E-145).
	 *
	 * @param Actor $actor Actor.
	 * @return string
	 */
	private static function role_of( Actor $actor ): string {
		if ( $actor->is_system() ) {
			return 'cli';
		}
		$user = get_userdata( $actor->user_id );
		return false === $user || array() === $user->roles ? 'unknown' : substr( (string) reset( $user->roles ), 0, 32 );
	}

	/**
	 * MySQL UTC datetime to RFC 3339.
	 *
	 * @param mixed $value Datetime.
	 * @return string|null
	 */
	private static function rfc( $value ): ?string {
		return is_string( $value ) && '' !== $value ? str_replace( ' ', 'T', $value ) . 'Z' : null;
	}

	/**
	 * UUID or null.
	 *
	 * @param mixed $value Candidate.
	 * @return string|null
	 */
	private static function uuid_or_null( $value ): ?string {
		return is_string( $value ) && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $value ) ? $value : null;
	}
}
