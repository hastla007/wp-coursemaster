<?php
/**
 * Inbound connector commands: validation, dedupe, ordering, execution (R0-19 §4.1, §5.4 Nr. 9/10; R0-40 §2; R3-01).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Connector;

use CourseCaptain\Access\GrantReconciler;
use CourseCaptain\Access\GrantService;
use CourseCaptain\Access\GrantTransitions;
use CourseCaptain\Access\SelfEnrollment;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Course\ObjectIdentity;
use CourseCaptain\Event\CorrelationContext;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Storage\Database;
use CourseCaptain\Storage\NamedLock;
use CourseCaptain\Storage\StorageException;
use Throwable;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Command envelope v1:
 *
 * `{command, schema_version: "1.x", idempotency_key, correlation_id?,
 * causation_id?, object_version?, occurred_at?, payload}`.
 *
 * - `idempotency_key` `^[A-Za-z0-9][A-Za-z0-9._:\-]{7,63}$`, unique per
 *   connector; it is stored in `ccap_inbox_event (connector_id, event_id)`.
 *   The same key with the same content returns the stored result
 *   (`code: duplicate`, `replayed: true`) without any effect; with other
 *   content `ccap_idempotency_conflict`. A permanent rejection is replayed
 *   as the same error; a retryable failure is executed again.
 * - `object_version` (source revision): a command older than the newest
 *   processed one of the same source object (`source_type:source_reference`)
 *   is acknowledged as `stale` without effect (out-of-order).
 * - Commands of one source object run under a named lock; the grant
 *   services stay idempotent on their own (`grant_source` key), so a crash
 *   between grant commit and inbox update cannot double a grant.
 * - The inbox stores no payload, only the command name, the object
 *   reference and a hash (no personal data, R0-17).
 */
final class CommandProcessor {

	public const SCHEMA_MAJOR = '1';
	public const COMMANDS     = array( 'grant.create', 'grant.revoke', 'grant.suspend', 'grant.resume', 'source.sync' );
	public const KEY_PATTERN  = '/^[A-Za-z0-9][A-Za-z0-9._:\-]{7,63}$/';
	public const LEASE        = 60;

	private const UUID       = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';
	private const RETRYABLE  = array( 'ccap_conflict', 'ccap_db_busy', 'ccap_temporarily_unavailable', 'ccap_request_in_progress', 'ccap_internal_error' );
	private const NOT_SOURCE = array( 'manual', 'group_seat', SelfEnrollment::SOURCE );

	/**
	 * Database.
	 *
	 * @var Database
	 */
	private Database $db;

	/**
	 * Constructor.
	 *
	 * @param ConnectorRegistry $registry Registry.
	 */
	public function __construct( private ConnectorRegistry $registry ) {
		$this->db = Database::current();
	}

	/**
	 * Execute one command for a connector (never throws).
	 *
	 * @param string               $connector_id Connector ID.
	 * @param array<string, mixed> $command      Command envelope v1.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute( string $connector_id, array $command ) {
		$correlation = isset( $command['correlation_id'] ) && is_string( $command['correlation_id'] ) && 1 === preg_match( self::UUID, $command['correlation_id'] ) ? $command['correlation_id'] : $this->db->uuid();
		try {
			return $this->run( $connector_id, $command, $correlation );
		} catch ( Throwable $e ) {
			\CourseCaptain\Ops\Log::write(
				'error',
				'connector.command_failed',
				array(
					'connector' => $connector_id,
					'error'     => get_class( $e ),
				)
			);
			return $this->fail( $connector_id, 'ccap_internal_error', 'The command could not be processed.', 500, 'internal', $correlation, (string) ( $command['command'] ?? '' ) );
		}
	}

	/**
	 * Validation, gate, dedupe and execution.
	 *
	 * @param string               $id          Connector ID.
	 * @param array<string, mixed> $command     Command.
	 * @param string               $correlation Correlation ID.
	 * @return array<string, mixed>|WP_Error
	 */
	private function run( string $id, array $command, string $correlation ) {
		$connector = $this->registry->get( $id );
		if ( null === $connector ) {
			return $this->fail( '', 'ccap_not_found', 'Unknown connector.', 404, 'not_configured', $correlation, '' );
		}
		$this->registry->status( $id );
		$shake = $this->registry->handshake( $id );
		$name  = is_string( $command['command'] ?? null ) ? $command['command'] : '';
		if ( ConnectorRegistry::ACTIVE_INCOMPATIBLE === $shake['state'] ) {
			return $this->fail( $id, 'ccap_incompatible_contract', 'The connector or partner version does not match this Course Captain version.', 409, 'incompatible_contract', $correlation, $name, array( 'reason' => $shake['reason'] ) );
		}
		if ( ConnectorRegistry::ACTIVE_COMPATIBLE !== $shake['state'] ) {
			return $this->fail( $id, 'ccap_feature_unavailable', 'The partner plugin is not active.', 404, 'not_configured', $correlation, $name, array( 'reason' => 'partner_inactive' ) );
		}
		if ( ! $this->registry->exchange_allowed( $id ) ) {
			return $this->fail( $id, 'ccap_feature_unavailable', 'The connector is not enabled on this site.', 404, 'not_configured', $correlation, $name, array( 'reason' => 'not_enabled' ) );
		}
		if ( ! $connector instanceof GrantSourceConnector || ! in_array( 'grant_source', $shake['capabilities'], true ) ) {
			return $this->fail( $id, 'ccap_source_not_allowed', 'The connector has no grant source capability.', 403, 'not_allowed', $correlation, $name );
		}
		$envelope = $this->validate( $command, $correlation );
		if ( $envelope instanceof WP_Error ) {
			$data = (array) $envelope->get_error_data();
			return $this->fail( $id, (string) $envelope->get_error_code(), $envelope->get_error_message(), (int) $data['status'], (string) $data['error_class'], $correlation, $name, array_diff_key( $data, array_flip( array( 'status', 'error_class' ) ) ) );
		}
		$adapter = $this->registry->guard( $id, 'grant_source_adapter', static fn() => $connector->grant_source_adapter(), null );
		$type    = null === $adapter ? null : $this->registry->guard( $id, 'source_type', static fn(): string => $adapter->source_type(), null );
		if ( ! is_string( $type ) || $type !== $envelope['payload']['source_type'] || in_array( $type, self::NOT_SOURCE, true ) || 1 !== preg_match( '/^[a-z0-9_]{1,32}$/', $type ) ) {
			return $this->fail( $id, 'ccap_source_not_allowed', 'A connector may only write its own grant source.', 403, 'not_allowed', $correlation, $name );
		}
		$object_ref = substr( $type . ':' . $envelope['payload']['source_reference'], 0, 191 );
		$lock       = NamedLock::for_key( $this->db, 'connector-object:' . md5( $id . '|' . $object_ref ) );
		if ( NamedLock::ACQUIRED !== $lock->acquire( 5 ) ) {
			return $this->fail( $id, 'ccap_request_in_progress', 'A command for the same source object is still running.', 409, 'conflict', $correlation, $name, array( 'retry_after' => 2 ) );
		}
		try {
			return $this->process( $id, $connector, $envelope, $object_ref );
		} finally {
			$lock->release();
		}
	}

	/**
	 * Dedupe, ordering and execution under the object lock.
	 *
	 * @param string               $id         Connector ID.
	 * @param GrantSourceConnector $connector  Connector.
	 * @param array<string, mixed> $envelope   Validated envelope.
	 * @param string               $object_ref Object reference.
	 * @return array<string, mixed>|WP_Error
	 * @throws StorageException On database errors other than a duplicate key.
	 */
	private function process( string $id, GrantSourceConnector $connector, array $envelope, string $object_ref ) {
		$table = $this->db->table( 'ccap_inbox_event' );
		$hash  = hash( 'sha256', (string) wp_json_encode( array( $envelope['command'], self::canonical( $envelope['payload'] ), $envelope['object_version'] ) ) );
		$owner = substr( str_replace( '-', '', $this->db->uuid() ), 0, 32 );
		$row   = $this->db->row( $this->db->prepare( "SELECT * FROM `{$table}` WHERE connector_id = %s AND event_id = %s", $id, $envelope['idempotency_key'] ) );
		if ( null === $row ) {
			try {
				$row_id = $this->db->insert_values(
					'ccap_inbox_event',
					array(
						'connector_id'     => $id,
						'event_id'         => $envelope['idempotency_key'],
						'contract_version' => $envelope['schema_version'],
						'event_type'       => $envelope['command'],
						'correlation_id'   => $envelope['correlation_id'],
						'causation_id'     => $envelope['causation_id'],
						'payload'          => (string) wp_json_encode(
							array(
								'command'    => $envelope['command'],
								'object_ref' => $object_ref,
							)
						),
						'payload_hash'     => $hash,
						'status'           => 'processing',
						'attempts'         => 1,
						'locked_until'     => $this->db->now( self::LEASE ),
						'lock_owner'       => $owner,
						'occurred_at'      => $envelope['occurred_at'],
						'received_at'      => $this->db->now(),
						'object_ref'       => $object_ref,
						'object_version'   => $envelope['object_version'],
					)
				);
			} catch ( StorageException $e ) {
				if ( 1062 !== (int) $e->getCode() ) {
					throw $e;
				}
				return $this->fail( $id, 'ccap_request_in_progress', 'The same command is still being processed.', 409, 'conflict', $envelope['correlation_id'], $envelope['command'], array( 'retry_after' => 2 ) );
			}
		} else {
			$row_id = (int) $row['id'];
			if ( ! hash_equals( (string) $row['payload_hash'], $hash ) ) {
				return $this->fail( $id, 'ccap_idempotency_conflict', 'This idempotency key was already used for a different command.', 409, 'validation', $envelope['correlation_id'], $envelope['command'] );
			}
			$replay = $this->replay( $row );
			if ( null !== $replay ) {
				return $replay;
			}
			$claimed = $this->db->execute(
				$this->db->prepare(
					"UPDATE `{$table}` SET status = 'processing', attempts = attempts + 1, locked_until = %s, lock_owner = %s, correlation_id = %s WHERE id = %d AND (status = 'failed' OR (status = 'processing' AND locked_until < %s))",
					$this->db->now( self::LEASE ),
					$owner,
					$envelope['correlation_id'],
					$row_id,
					$this->db->now()
				)
			);
			if ( 1 !== $claimed ) {
				return $this->fail( $id, 'ccap_request_in_progress', 'The same command is still being processed.', 409, 'conflict', $envelope['correlation_id'], $envelope['command'], array( 'retry_after' => 2 ) );
			}
		}

		$result = null;
		if ( null !== $envelope['object_version'] ) {
			$newest = $this->db->scalar( $this->db->prepare( "SELECT MAX(object_version) FROM `{$table}` WHERE connector_id = %s AND object_ref = %s AND status = 'processed' AND id <> %d", $id, $object_ref, $row_id ) );
			if ( null !== $newest && (int) $envelope['object_version'] < (int) $newest ) {
				$result = array(
					'code'           => 'stale',
					'newest_version' => (int) $newest,
				);
			}
		}
		if ( null === $result ) {
			$result = CorrelationContext::run(
				$envelope['correlation_id'],
				$envelope['causation_id'],
				function () use ( $id, $connector, $envelope ) {
					try {
						return $this->apply( $id, $connector, $envelope );
					} catch ( CourseException $e ) {
						$retryable = in_array( $e->error_code, self::RETRYABLE, true ) || $e->status >= 500;
						return new WP_Error(
							$e->error_code,
							$e->getMessage(),
							array(
								'status'      => $e->status,
								'error_class' => $retryable ? 'conflict' : 'validation',
							)
						);
					} catch ( Throwable $e ) {
						\CourseCaptain\Ops\Log::write(
							'error',
							'connector.command_failed',
							array(
								'connector' => $id,
								'command'   => $envelope['command'],
								'error'     => get_class( $e ),
							)
						);
						return new WP_Error(
							'source.sync' === $envelope['command'] ? 'ccap_temporarily_unavailable' : 'ccap_internal_error',
							'The command could not be processed.',
							array(
								'status'      => 503,
								'error_class' => 'source.sync' === $envelope['command'] ? 'partner_error' : 'internal',
							)
						);
					}
				}
			);
		}
		$base = array(
			'command'         => $envelope['command'],
			'idempotency_key' => $envelope['idempotency_key'],
			'correlation_id'  => $envelope['correlation_id'],
		);
		if ( $result instanceof WP_Error ) {
			$data      = (array) $result->get_error_data();
			$retryable = in_array( (string) $result->get_error_code(), self::RETRYABLE, true ) || (int) $data['status'] >= 500;
			$this->finish( $row_id, $owner, $retryable ? 'failed' : 'rejected', array( 'http_status' => (int) $data['status'] ), (string) $data['error_class'], (string) $result->get_error_code() );
			return $this->fail( $id, (string) $result->get_error_code(), $result->get_error_message(), (int) $data['status'], (string) $data['error_class'], $envelope['correlation_id'], $envelope['command'], array( 'idempotency_key' => $envelope['idempotency_key'] ) );
		}
		$stored = $base + $result;
		$this->finish( $row_id, $owner, 'processed', $stored, null, null );
		$this->registry->record_success( $id, 'inbound', $envelope['command'] . ':' . $envelope['idempotency_key'], $envelope['correlation_id'] );
		return array(
			'success'  => true,
			'replayed' => false,
		) + $stored;
	}

	/**
	 * Stored outcome of a finished command, or null when it must run (again).
	 *
	 * @param array<string, mixed> $row Inbox row.
	 * @return array<string, mixed>|WP_Error|null
	 */
	private function replay( array $row ) {
		if ( 'processed' === $row['status'] ) {
			$stored = json_decode( (string) $row['result'], true );
			$stored = is_array( $stored ) ? $stored : array();
			return array(
				'success'       => true,
				'replayed'      => true,
				'original_code' => $stored['code'] ?? null,
			) + array( 'code' => 'duplicate' ) + $stored;
		}
		if ( 'rejected' === $row['status'] ) {
			$stored = json_decode( (string) $row['result'], true );
			return new WP_Error(
				(string) $row['last_error'],
				'This command was rejected before.',
				array(
					'status'          => (int) ( is_array( $stored ) ? ( $stored['http_status'] ?? 422 ) : 422 ),
					'error_class'     => (string) $row['error_class'],
					'retryable'       => false,
					'replayed'        => true,
					'correlation_id'  => $row['correlation_id'],
					'idempotency_key' => $row['event_id'],
				)
			);
		}
		return null;
	}

	/**
	 * Apply the command through the core services.
	 *
	 * @param string               $id        Connector ID.
	 * @param GrantSourceConnector $connector Connector.
	 * @param array<string, mixed> $envelope  Envelope.
	 * @return array<string, mixed>|WP_Error
	 * @throws CourseException From the grant services.
	 */
	private function apply( string $id, GrantSourceConnector $connector, array $envelope ) {
		$actor     = Actor::connector( $id );
		$payload   = $envelope['payload'];
		$type      = (string) $payload['source_type'];
		$reference = (string) $payload['source_reference'];
		$grants    = GrantService::current();
		switch ( $envelope['command'] ) {
			case 'grant.create':
				$course = $this->course_id( $payload );
				if ( $course <= 0 ) {
					return self::error( 'ccap_not_found', 'Unknown course.', 404, 'validation' );
				}
				$outcome = $grants->grant_from_source(
					array(
						'user_id'          => (int) ( $payload['user_id'] ?? 0 ),
						'course_id'        => $course,
						'module_id'        => (int) ( $payload['module_id'] ?? 0 ),
						'scopes'           => (string) ( $payload['scopes'] ?? 'all' ),
						'source_type'      => $type,
						'source_reference' => $reference,
						'source_line'      => (string) ( $payload['source_line'] ?? '' ),
						'duration_days'    => isset( $payload['duration_days'] ) ? (int) $payload['duration_days'] : null,
						'renewal_mode'     => (string) ( $payload['renewal_mode'] ?? 'extend' ),
						'reason'           => (string) ( $payload['reason_code'] ?? 'source_grant' ),
					),
					$actor
				);
				return array(
					'code'       => $outcome['code'],
					'grant_uids' => $this->uids( array( (int) $outcome['grant_id'] ) ),
				);
			case 'grant.revoke':
				$outcome = $grants->revoke_source( $actor, $type, $reference, 'revoke', (string) ( $payload['reason_code'] ?? 'source_revoked' ) );
				return array(
					'code'       => $outcome['code'],
					'grant_uids' => $this->uids( $outcome['grant_ids'] ),
				);
			case 'grant.suspend':
			case 'grant.resume':
				$rows = $this->db->rows( $this->db->prepare( 'SELECT id, status FROM `' . $this->db->table( 'ccap_grant' ) . '` WHERE source_type = %s AND source_id = %s ORDER BY id', $type, $reference ) );
				if ( array() === $rows ) {
					return self::error( 'ccap_not_found', 'No grant for this reference.', 404, 'validation' );
				}
				$suspend = 'grant.suspend' === $envelope['command'];
				$from    = $suspend ? GrantTransitions::ACTIVE : GrantTransitions::SUSPENDED;
				$to      = $suspend ? GrantTransitions::SUSPENDED : GrantTransitions::ACTIVE;
				$reason  = (string) ( $payload['reason_code'] ?? ( $suspend ? 'source_suspended' : 'source_resumed' ) );
				$changed = false;
				$ids     = array();
				foreach ( $rows as $row ) {
					$ids[] = (int) $row['id'];
					if ( $from === $row['status'] ) {
						$changed = $to === $grants->transition( $actor, (int) $row['id'], $to, $reason ) || $changed;
					}
				}
				return array(
					'code'       => $changed ? 'updated' : 'unchanged',
					'grant_uids' => $this->uids( $ids ),
				);
			default:
				$adapter = $connector->grant_source_adapter();
				$mapper  = $connector->source_status_mapper();
				$outcome = GrantReconciler::current()->reconcile( $adapter, $mapper, $reference, $envelope['idempotency_key'], $actor );
				$code    = $outcome['stale'] ? 'stale' : ( $outcome['created'] + $outcome['changed'] > 0 ? 'updated' : 'unchanged' );
				return array(
					'code'      => $code,
					'created'   => $outcome['created'],
					'changed'   => $outcome['changed'],
					'ignored'   => $outcome['ignored'],
					'no_change' => $outcome['no_change'],
				);
		}
	}

	/**
	 * Validate and normalise the envelope.
	 *
	 * @param array<string, mixed> $command     Raw command.
	 * @param string               $correlation Correlation ID.
	 * @return array{command: string, schema_version: string, idempotency_key: string, correlation_id: string, causation_id: string|null, object_version: int|null, occurred_at: string, payload: array<string, mixed>}|WP_Error
	 */
	private function validate( array $command, string $correlation ) {
		$schema = $command['schema_version'] ?? null;
		if ( ! is_string( $schema ) || 1 !== preg_match( '/^(\d{1,3})\.(\d{1,3})$/', $schema, $m ) ) {
			return self::error( 'ccap_validation_failed', 'schema_version must be MAJOR.MINOR.', 422, 'validation', array( 'field' => 'schema_version' ) );
		}
		if ( self::SCHEMA_MAJOR !== $m[1] ) {
			return self::error( 'ccap_incompatible_contract', 'Unsupported command schema major.', 409, 'incompatible_contract', array( 'supported' => self::SCHEMA_MAJOR ) );
		}
		$name = $command['command'] ?? null;
		if ( ! is_string( $name ) || ! in_array( $name, self::COMMANDS, true ) ) {
			return self::error( 'ccap_validation_failed', 'Unknown command.', 422, 'validation', array( 'field' => 'command' ) );
		}
		$key = $command['idempotency_key'] ?? null;
		if ( ! is_string( $key ) || 1 !== preg_match( self::KEY_PATTERN, $key ) ) {
			return self::error( 'ccap_validation_failed', 'Invalid idempotency key.', 422, 'validation', array( 'field' => 'idempotency_key' ) );
		}
		$causation = $command['causation_id'] ?? null;
		if ( null !== $causation && ( ! is_string( $causation ) || 1 !== preg_match( self::UUID, $causation ) ) ) {
			return self::error( 'ccap_validation_failed', 'Invalid causation ID.', 422, 'validation', array( 'field' => 'causation_id' ) );
		}
		if ( isset( $command['correlation_id'] ) && $command['correlation_id'] !== $correlation ) {
			return self::error( 'ccap_validation_failed', 'Invalid correlation ID.', 422, 'validation', array( 'field' => 'correlation_id' ) );
		}
		$version = $command['object_version'] ?? null;
		if ( null !== $version && ( ! is_int( $version ) || $version < 0 || $version > 4294967295 ) ) {
			return self::error( 'ccap_validation_failed', 'Invalid object version.', 422, 'validation', array( 'field' => 'object_version' ) );
		}
		$occurred = $this->db->now();
		if ( isset( $command['occurred_at'] ) ) {
			$time = is_string( $command['occurred_at'] ) ? strtotime( $command['occurred_at'] ) : false;
			if ( false === $time ) {
				return self::error( 'ccap_validation_failed', 'Invalid occurred_at.', 422, 'validation', array( 'field' => 'occurred_at' ) );
			}
			$occurred = gmdate( 'Y-m-d H:i:s', $time );
		}
		$payload = $command['payload'] ?? null;
		if ( ! is_array( $payload ) || ! is_string( $payload['source_type'] ?? null ) || ! is_string( $payload['source_reference'] ?? null ) || '' === $payload['source_reference'] || strlen( $payload['source_reference'] ) > 191 ) {
			return self::error( 'ccap_validation_failed', 'source_type and source_reference are required.', 422, 'validation', array( 'field' => 'payload' ) );
		}
		if ( isset( $payload['reason_code'] ) && ( ! is_string( $payload['reason_code'] ) || 1 !== preg_match( '/^[a-z0-9_]{1,64}$/', $payload['reason_code'] ) ) ) {
			return self::error( 'ccap_validation_failed', 'Invalid reason code.', 422, 'validation', array( 'field' => 'reason_code' ) );
		}
		return array(
			'command'         => $name,
			'schema_version'  => $schema,
			'idempotency_key' => $key,
			'correlation_id'  => $correlation,
			'causation_id'    => $causation,
			'object_version'  => $version,
			'occurred_at'     => $occurred,
			'payload'         => $payload,
		);
	}

	/**
	 * Course ID from `course_id` or `course_uid`.
	 *
	 * @param array<string, mixed> $payload Payload.
	 * @return int
	 */
	private function course_id( array $payload ): int {
		if ( isset( $payload['course_uid'] ) && is_string( $payload['course_uid'] ) ) {
			return (int) ( new ObjectIdentity( $this->db ) )->post_id_of( 'course', $payload['course_uid'] );
		}
		return (int) ( $payload['course_id'] ?? 0 );
	}

	/**
	 * Grant UIDs of grant IDs.
	 *
	 * @param int[] $ids Grant IDs.
	 * @phpstan-param list<int> $ids
	 * @return list<string>
	 */
	private function uids( array $ids ): array {
		if ( array() === $ids ) {
			return array();
		}
		$ids = array_map( 'intval', $ids );
		return array_map( 'strval', array_column( $this->db->rows( 'SELECT uid FROM `' . $this->db->table( 'ccap_grant' ) . '` WHERE id IN (' . implode( ',', $ids ) . ') ORDER BY id' ), 'uid' ) );
	}

	/**
	 * Close the inbox row (only with our lease).
	 *
	 * @param int                       $row_id      Row.
	 * @param string                    $owner       Lease owner.
	 * @param string                    $status      `processed|rejected|failed`.
	 * @param array<string, mixed>|null $result      Stored result.
	 * @param string|null               $error_class Error class.
	 * @param string|null               $error_code  Error code.
	 * @return void
	 */
	private function finish( int $row_id, string $owner, string $status, ?array $result, ?string $error_class, ?string $error_code ): void {
		$this->db->execute(
			$this->db->prepare(
				'UPDATE `' . $this->db->table( 'ccap_inbox_event' ) . '` SET status = %s, result = %s, error_class = %s, last_error = %s, processed_at = %s, locked_until = NULL, lock_owner = NULL WHERE id = %d AND lock_owner = %s',
				$status,
				null === $result ? '' : (string) wp_json_encode( $result ),
				(string) $error_class,
				(string) $error_code,
				$this->db->now(),
				$row_id,
				$owner
			)
		);
	}

	/**
	 * Error result; stores the last failure of the connector.
	 *
	 * @param string               $id          Connector ID (empty: unknown).
	 * @param string               $code        `ccap_*` code.
	 * @param string               $message     Message.
	 * @param int                  $status      HTTP-like status.
	 * @param string               $error_class Error class.
	 * @param string               $correlation Correlation ID.
	 * @param string               $command     Command name.
	 * @param array<string, mixed> $extra       More data.
	 * @return WP_Error
	 */
	private function fail( string $id, string $code, string $message, int $status, string $error_class, string $correlation, string $command, array $extra = array() ): WP_Error {
		if ( '' !== $id ) {
			$this->registry->record_failure( $id, $error_class, $code, '' === $command ? 'command' : $command, $correlation, false );
		}
		return new WP_Error(
			$code,
			$message,
			array(
				'status'         => $status,
				'error_class'    => $error_class,
				'retryable'      => in_array( $code, self::RETRYABLE, true ) || $status >= 500,
				'replayed'       => false,
				'correlation_id' => $correlation,
			) + $extra
		);
	}

	/**
	 * Plain error.
	 *
	 * @param string               $code        Code.
	 * @param string               $message     Message.
	 * @param int                  $status      Status.
	 * @param string               $error_class Error class.
	 * @param array<string, mixed> $extra       Data.
	 * @return WP_Error
	 */
	private static function error( string $code, string $message, int $status, string $error_class, array $extra = array() ): WP_Error {
		return new WP_Error(
			$code,
			$message,
			array(
				'status'      => $status,
				'error_class' => $error_class,
			) + $extra
		);
	}

	/**
	 * Key-sorted payload for the content hash.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function canonical( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		if ( ! array_is_list( $value ) ) {
			ksort( $value );
		}
		return array_map( array( self::class, 'canonical' ), $value );
	}
}
