<?php
/**
 * Handover of native flows to a connector and the native fallback (R3-17).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Connector;

use CourseCaptain\Admin\Notices;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Event\AuditLog;
use CourseCaptain\Event\EventCatalog;
use CourseCaptain\Notification\NotificationService;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Storage\Database;
use Throwable;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Responsibility boundary between the core and a flow owner (R0-32 W12,
 * W15, W18; R0-34 `ownership_claims`; E-259, E-640…E-646).
 *
 * The core always runs its native flows. A flow of the closed list
 * {@see self::FLOWS} is **handed over** only while all of these hold
 * ({@see self::decision()}):
 *
 * - the operator accepted the takeover for exactly this connector and flow
 *   (option {@see self::OPTION}; audit `integration.flow_accepted`);
 * - the connector is registered (an expired licence or a deactivated
 *   add-on registers nothing), its partner is active, its contract range
 *   matches, the operator enabled it, it is neither paused nor `failed`;
 * - it still declares the flow with the flow contract major
 *   {@see self::FLOW_MAJOR} ({@see FlowOwnerConnector::owned_flows()});
 * - it receives the triggering event (subscription and privacy classes).
 *
 * Per occurrence (one notification row, deduplicated by event ID, type and
 * recipient) the core waits only as long as the connector can still claim
 * it ({@see self::native_check()}): no delivery row for the connector,
 * a delivery that ended `failed`/`dead`/`skipped`, a decline, any of the
 * conditions above failing, or {@see self::GRACE} seconds without a claim
 * let the core act natively. {@see self::claim()} and the native send both
 * move the row out of `queued`/`retry_wait` by compare-and-set, so exactly
 * one of them acts: no double mail, no lost mail.
 */
final class FlowOwnership {

	public const CAPABILITY = 'flow_owner';
	public const FEATURE    = 'connectors.flow_owner.v1';
	public const OPTION     = 'course_captain_flow_handover';
	public const FLOW_MAJOR = '1';
	public const SCHEMA     = '1.0';

	/** Seconds between two native checks of a waiting occurrence. */
	public const RECHECK = 300;

	/** Longest wait for a claim before the core acts natively. */
	public const GRACE = 3600;

	public const REASON_PENDING  = 'handover_pending';
	public const REASON_DECLINED = 'handover_declined';
	public const REASON_HANDED   = 'handed_over';
	public const REASON_FALLBACK = 'handover_fallback';

	/**
	 * Closed list of flows a connector may take over: flow key => notification type and triggering public event.
	 *
	 * @var array<string, array{mail: string, event: string}>
	 */
	public const FLOWS = array(
		'mail.access_granted'    => array(
			'mail'  => 'access_granted',
			'event' => 'access.changed',
		),
		'mail.access_expired'    => array(
			'mail'  => 'access_expired',
			'event' => 'grant.expired',
		),
		'mail.seat_claimed'      => array(
			'mail'  => 'seat_claimed',
			'event' => 'seat.claimed',
		),
		'mail.course_completed'  => array(
			'mail'  => 'course_completed',
			'event' => 'course.completed',
		),
		'mail.grading_completed' => array(
			'mail'  => 'grading_completed',
			'event' => 'exam.reevaluated',
		),
	);

	/**
	 * Flows that always stay native: key => reason (diagnostics of ignored declarations, E-641).
	 *
	 * @var array<string, string>
	 */
	public const NATIVE_ONLY = array(
		'mail.seat_invitation'       => 'secret_in_mail',
		'mail.certificate_corrected' => 'required_notice',
		'mail.certificate_revoked'   => 'required_notice',
		'mail.attempt_voided'        => 'required_notice',
		'mail.attempt_annulled'      => 'required_notice',
		'mail.assignment_submitted'  => 'internal_event',
		'mail.assignment_returned'   => 'internal_event',
		'mail.assignment_graded'     => 'internal_event',
		'mail.certificate_issued'    => 'not_wired_yet',
		'mail.access_transferred'    => 'not_wired_yet',
		'mail.test_mail'             => 'operator_tool',
		'mail.ops_alert'             => 'operator_tool',
		'grant.lifecycle'            => 'course_owns_state',
		'certificate.issue'          => 'course_owns_state',
		'progress.completion'        => 'course_owns_state',
		'privacy.retention'          => 'legal_duty',
	);

	private const KEY = '/^[a-z][a-z0-9_]{0,23}\.[a-z0-9_.]{1,63}$/';

	/**
	 * Flow key of a notification type, or null when the type is not handover-capable.
	 *
	 * @param string $mail_type Notification type.
	 * @return string|null
	 */
	public static function flow_for_mail( string $mail_type ): ?string {
		foreach ( self::FLOWS as $flow => $def ) {
			if ( $def['mail'] === $mail_type ) {
				return $flow;
			}
		}
		return null;
	}

	/**
	 * Valid and ignored flow declarations of a registered connector (never throws).
	 *
	 * @param ConnectorRegistry $registry Registry.
	 * @param string            $id       Connector ID.
	 * @return array{flows: list<string>, ignored: array<string, string>}
	 */
	public static function declared( ConnectorRegistry $registry, string $id ): array {
		$out       = array(
			'flows'   => array(),
			'ignored' => array(),
		);
		$connector = $registry->get( $id );
		if ( ! $connector instanceof FlowOwnerConnector || ! in_array( self::CAPABILITY, $registry->handshake( $id )['capabilities'], true ) ) {
			return $out;
		}
		$declared = $registry->guard( $id, 'owned_flows', static fn(): array => $connector->owned_flows(), array() );
		$count    = 0;
		foreach ( is_array( $declared ) ? $declared : array() as $flow => $major ) {
			if ( ++$count > 50 ) {
				break;
			}
			$flow = (string) $flow;
			if ( 1 !== preg_match( self::KEY, $flow ) ) {
				$out['ignored'][ substr( sanitize_key( $flow ), 0, 64 ) ] = 'invalid_key';
			} elseif ( isset( self::NATIVE_ONLY[ $flow ] ) ) {
				$out['ignored'][ $flow ] = 'native_only';
			} elseif ( ! isset( self::FLOWS[ $flow ] ) ) {
				$out['ignored'][ $flow ] = 'unknown_flow';
			} elseif ( ! is_scalar( $major ) || self::FLOW_MAJOR !== strtok( (string) $major, '.' ) ) {
				$out['ignored'][ $flow ] = 'incompatible_flow_version';
			} else {
				$out['flows'][] = $flow;
			}
		}
		return $out;
	}

	/**
	 * Accepted takeovers of this site: connector => flow => `{since, by_role}`.
	 *
	 * @return array<string, array<string, array{since: string, by_role: string}>>
	 */
	public static function accepted(): array {
		$stored = get_option( self::OPTION, array() );
		$out    = array();
		foreach ( is_array( $stored ) ? $stored : array() as $id => $flows ) {
			if ( ! is_string( $id ) || 1 !== preg_match( ConnectorRegistry::ID_PATTERN, $id ) || ! is_array( $flows ) ) {
				continue;
			}
			foreach ( $flows as $flow => $meta ) {
				if ( is_string( $flow ) && isset( self::FLOWS[ $flow ] ) && is_array( $meta ) ) {
					$out[ $id ][ $flow ] = array(
						'since'   => (string) ( $meta['since'] ?? '' ),
						'by_role' => substr( (string) ( $meta['by_role'] ?? 'unknown' ), 0, 32 ),
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Effective owner of a flow right now (never throws).
	 *
	 * @param string                 $flow     Flow key.
	 * @param ConnectorRegistry|null $registry Registry (default: request instance).
	 * @return array{owner: string|null, connector: string|null, reason: string}
	 *         `owner` is the connector ID while handed over; `connector` the accepted one, if any.
	 */
	public static function decision( string $flow, ?ConnectorRegistry $registry = null ): array {
		$native = array(
			'owner'     => null,
			'connector' => null,
			'reason'    => 'native',
		);
		if ( ! isset( self::FLOWS[ $flow ] ) ) {
			return $native;
		}
		foreach ( self::accepted() as $id => $flows ) {
			if ( isset( $flows[ $flow ] ) ) {
				$reason = self::blocker( $registry ?? ConnectorRegistry::instance(), $id, $flow );
				return array(
					'owner'     => 'ok' === $reason ? $id : null,
					'connector' => $id,
					'reason'    => $reason,
				);
			}
		}
		return $native;
	}

	/**
	 * Why a connector cannot own a flow now (`ok` when it can; never throws).
	 *
	 * @param ConnectorRegistry $registry Registry.
	 * @param string            $id       Connector ID.
	 * @param string            $flow     Flow key.
	 * @return string
	 */
	public static function blocker( ConnectorRegistry $registry, string $id, string $flow ): string {
		try {
			if ( null === $registry->get( $id ) ) {
				return 'not_registered';
			}
			$shake = $registry->handshake( $id );
			$map   = array(
				ConnectorRegistry::NOT_INSTALLED       => 'partner_missing',
				ConnectorRegistry::INACTIVE            => 'partner_inactive',
				ConnectorRegistry::ACTIVE_INCOMPATIBLE => 'incompatible',
				ConnectorRegistry::FAILED              => 'detection_failed',
			);
			if ( isset( $map[ $shake['state'] ] ) ) {
				return $map[ $shake['state'] ];
			}
			if ( ! $registry->exchange_allowed( $id ) ) {
				return 'not_enabled';
			}
			$declared = self::declared( $registry, $id );
			if ( ! in_array( $flow, $declared['flows'], true ) ) {
				return isset( $declared['ignored'][ $flow ] ) ? $declared['ignored'][ $flow ] : 'not_declared';
			}
			if ( in_array( ConnectorRegistry::SUBSCRIBER_PREFIX . $id, $registry->halted_subscribers(), true ) ) {
				return 'halted';
			}
			$event = self::FLOWS[ $flow ]['event'];
			$entry = EventCatalog::types()[ $event ] ?? null;
			$tags  = is_array( $entry ) ? array_values( array_map( 'strval', (array) $entry['privacy_tags'] ) ) : array();
			$route = $registry->delivery_decision( $id, $event, $tags );
			return 'deliver' === $route ? 'ok' : $route;
		} catch ( Throwable $e ) {
			unset( $e );
			return 'internal';
		}
	}

	/**
	 * Native side of one notification row: wait for a claim or act natively.
	 *
	 * @param array<string, mixed> $row Row of `ccap_notification`.
	 * @return array{wait: bool, owner: string|null, reason: string}
	 *         `reason` is `native` when no takeover was ever involved.
	 */
	public static function native_check( array $row ): array {
		$flow = self::flow_for_mail( (string) ( $row['type'] ?? '' ) );
		$out  = array(
			'wait'   => false,
			'owner'  => null,
			'reason' => 'native',
		);
		if ( null === $flow || array() === self::accepted() ) {
			return $out;
		}
		if ( self::REASON_DECLINED === ( $row['reason_code'] ?? null ) ) {
			$out['reason'] = 'declined';
			return $out;
		}
		$decision = self::decision( $flow );
		if ( null === $decision['owner'] ) {
			if ( null !== $decision['connector'] ) {
				$out['reason'] = $decision['reason'];
			}
			return $out;
		}
		$db     = Database::current();
		$status = $db->scalar( $db->prepare( 'SELECT status FROM `' . $db->table( 'ccap_outbox_delivery' ) . '` WHERE event_uuid = %s AND subscriber_id = %s', (string) $row['event_uuid'], ConnectorRegistry::SUBSCRIBER_PREFIX . $decision['owner'] ) );
		if ( null === $status ) {
			$out['reason'] = 'no_delivery';
			return $out;
		}
		if ( in_array( $status, array( 'failed', 'dead', 'skipped' ), true ) ) {
			$out['reason'] = 'delivery_failed';
			return $out;
		}
		$created = strtotime( (string) ( $row['created_at'] ?? '' ) . ' UTC' );
		if ( false !== $created && time() - $created > self::GRACE ) {
			$out['reason'] = 'grace_expired';
			return $out;
		}
		return array(
			'wait'   => true,
			'owner'  => $decision['owner'],
			'reason' => self::REASON_PENDING,
		);
	}

	/**
	 * Claim (or decline) one occurrence of a flow for a connector (via {@see ConnectorClient::claim_flow()}; never throws).
	 *
	 * Outcomes: `claimed` (now yours: act), `already_claimed` (yours from an
	 * earlier call: act idempotently), `declined` (the core acts), `native`
	 * (the core acted or acts: do **not** act), `no_action` (the core has
	 * nothing to do for this event: neither should the flow owner on its behalf).
	 *
	 * @param ConnectorRegistry $registry Registry.
	 * @param string            $id       Connector ID.
	 * @param string            $flow     Flow key.
	 * @param string            $event_id Event ID (UUID) of the triggering event.
	 * @param string            $decision `take` or `decline`.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function claim( ConnectorRegistry $registry, string $id, string $flow, string $event_id, string $decision = 'take' ) {
		$db          = Database::current();
		$correlation = $db->uuid();
		try {
			if ( ! isset( self::FLOWS[ $flow ] ) || 1 !== preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $event_id ) || ! in_array( $decision, array( 'take', 'decline' ), true ) ) {
				return self::error( 'ccap_invalid_param', 'Unknown flow, invalid event ID or decision.', 400, 'validation', $correlation );
			}
			$owner = self::decision( $flow, $registry );
			if ( $owner['owner'] !== $id ) {
				return self::error( 'ccap_integration_state_invalid', 'This connector does not own the flow right now.', 409, 'not_allowed', $correlation, array( 'reason' => $owner['connector'] === $id ? $owner['reason'] : 'not_accepted' ) );
			}
			$json     = $db->scalar( $db->prepare( 'SELECT payload FROM `' . $db->table( 'ccap_outbox_event' ) . '` WHERE event_uuid = %s', $event_id ) );
			$envelope = null === $json ? null : json_decode( (string) $json, true );
			if ( ! is_array( $envelope ) ) {
				return self::error( 'ccap_not_found', 'Unknown event.', 404, 'validation', $correlation );
			}
			if ( ( $envelope['event_type'] ?? '' ) !== self::FLOWS[ $flow ]['event'] ) {
				return self::error( 'ccap_invalid_param', 'The event does not trigger this flow.', 400, 'validation', $correlation, array( 'reason' => 'event_mismatch' ) );
			}
			$correlation = is_string( $envelope['correlation_id'] ?? null ) && '' !== $envelope['correlation_id'] ? $envelope['correlation_id'] : $correlation;
			$result      = NotificationService::current()->handover_claim( $envelope, self::FLOWS[ $flow ]['mail'], ConnectorRegistry::SUBSCRIBER_PREFIX . $id, 'take' === $decision );
		} catch ( Throwable $e ) {
			\CourseCaptain\Ops\Log::write(
				'error',
				'connector.flow_claim_failed',
				array(
					'connector' => $id,
					'flow'      => $flow,
					'error'     => get_class( $e ),
				)
			);
			return self::error( 'ccap_internal_error', 'The claim could not be processed.', 500, 'internal', $correlation );
		}
		return array(
			'schema_version' => self::SCHEMA,
			'flow'           => $flow,
			'event_id'       => $event_id,
			'outcome'        => $result,
			'owner'          => in_array( $result, array( 'claimed', 'already_claimed' ), true ) ? 'connector' : ( 'no_action' === $result ? null : 'course' ),
			'correlation_id' => $correlation,
		);
	}

	/**
	 * Operator accepts a takeover (E-259).
	 *
	 * @param Actor  $actor Actor (`ccap_manage_integrations`; CLI allowed).
	 * @param string $id    Connector ID.
	 * @param string $flow  Flow key.
	 * @return array{code: string, flow: array<string, mixed>}
	 * @throws CourseException `ccap_forbidden`, `ccap_not_found`, `ccap_invalid_param`, `ccap_integration_state_invalid`, `ccap_conflict`.
	 */
	public static function accept( Actor $actor, string $id, string $flow ): array {
		ConnectorRegistry::assert_cap( $actor, ConnectorRegistry::MANAGE_CAP );
		$registry = ConnectorRegistry::instance();
		if ( null === $registry->get( $id ) ) {
			throw new CourseException( 'ccap_not_found', 'Unknown connector.', 404 );
		}
		if ( ! isset( self::FLOWS[ $flow ] ) ) {
			throw new CourseException( 'ccap_invalid_param', 'Unknown flow.', 400, array( 'reason' => 'unknown_flow' ) );
		}
		$all = self::accepted();
		foreach ( $all as $other => $flows ) {
			if ( $other !== $id && isset( $flows[ $flow ] ) ) {
				throw new CourseException( 'ccap_conflict', 'Another connector already took over this flow. Withdraw it there first.', 409, array( 'reason' => 'owned_by_other' ) );
			}
		}
		$blocker = self::blocker( $registry, $id, $flow );
		if ( 'ok' !== $blocker ) {
			throw new CourseException( 'ccap_integration_state_invalid', 'The connector cannot take over this flow now.', 409, array( 'reason' => esc_html( $blocker ) ) );
		}
		if ( isset( $all[ $id ][ $flow ] ) ) {
			return array(
				'code' => 'unchanged',
				'flow' => self::entry( $registry, $id, $flow ),
			);
		}
		$all[ $id ][ $flow ] = array(
			'since'   => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'by_role' => self::role_of( $actor ),
		);
		update_option( self::OPTION, $all, false );
		AuditLog::write( Database::current(), $actor, 'integration.flow_accepted', 'integration', $id, null, array( 'flow' => $flow ) );
		return array(
			'code' => 'updated',
			'flow' => self::entry( $registry, $id, $flow ),
		);
	}

	/**
	 * Operator withdraws a takeover; the core acts natively again from the next check (also for an unregistered connector).
	 *
	 * @param Actor  $actor Actor (`ccap_manage_integrations`; CLI allowed).
	 * @param string $id    Connector ID.
	 * @param string $flow  Flow key; `*` withdraws every flow of the connector.
	 * @param string $cause Audit context (`operator`, `disabled`).
	 * @return array{code: string, withdrawn: list<string>}
	 * @throws CourseException `ccap_forbidden`, `ccap_invalid_param`.
	 */
	public static function withdraw( Actor $actor, string $id, string $flow, string $cause = 'operator' ): array {
		ConnectorRegistry::assert_cap( $actor, ConnectorRegistry::MANAGE_CAP );
		if ( '*' !== $flow && ! isset( self::FLOWS[ $flow ] ) ) {
			throw new CourseException( 'ccap_invalid_param', 'Unknown flow.', 400, array( 'reason' => 'unknown_flow' ) );
		}
		$all  = self::accepted();
		$gone = '*' === $flow ? array_keys( $all[ $id ] ?? array() ) : ( isset( $all[ $id ][ $flow ] ) ? array( $flow ) : array() );
		if ( array() === $gone ) {
			return array(
				'code'      => 'unchanged',
				'withdrawn' => array(),
			);
		}
		foreach ( $gone as $key ) {
			unset( $all[ $id ][ $key ] );
		}
		if ( array() === ( $all[ $id ] ?? array() ) ) {
			unset( $all[ $id ] );
		}
		update_option( self::OPTION, $all, false );
		$db = Database::current();
		foreach ( $gone as $key ) {
			AuditLog::write(
				$db,
				$actor,
				'integration.flow_withdrawn',
				'integration',
				$id,
				null,
				array(
					'flow'  => $key,
					'cause' => substr( sanitize_key( $cause ), 0, 32 ),
				)
			);
		}
		// Waiting occurrences are checked again right away (no five-minute gap).
		$db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_notification' ) . "` SET next_attempt_at = NULL WHERE status = 'retry_wait' AND reason_code = %s", self::REASON_PENDING ) );
		NotificationService::schedule( 5 );
		return array(
			'code'      => 'updated',
			'withdrawn' => $gone,
		);
	}

	/**
	 * Diagnostics of one connector (R0-34 `ownership_claims`, R3-16 provider status; never throws).
	 *
	 * @param ConnectorRegistry $registry Registry.
	 * @param string            $id       Connector ID (registered or only accepted).
	 * @return list<array{flow: string, state: string, since: string|null, by_role: string|null, effective: bool, reason: string}>
	 */
	public static function claims( ConnectorRegistry $registry, string $id ): array {
		$declared = null === $registry->get( $id ) ? array(
			'flows'   => array(),
			'ignored' => array(),
		) : self::declared( $registry, $id );
		$accepted = self::accepted()[ $id ] ?? array();
		$keys     = array_values( array_unique( array_merge( $declared['flows'], array_keys( $accepted ), array_keys( $declared['ignored'] ) ) ) );
		sort( $keys );
		$out = array();
		foreach ( $keys as $flow ) {
			$out[] = self::entry( $registry, $id, $flow, $declared, $accepted );
		}
		return $out;
	}

	/**
	 * One diagnostics entry.
	 *
	 * @param ConnectorRegistry                                               $registry Registry.
	 * @param string                                                          $id       Connector ID.
	 * @param string                                                          $flow     Flow key.
	 * @param array{flows: list<string>, ignored: array<string, string>}|null $declared Declarations.
	 * @param array<string, array{since: string, by_role: string}>|null       $accepted Acceptances of the connector.
	 * @return array{flow: string, state: string, since: string|null, by_role: string|null, effective: bool, reason: string}
	 */
	private static function entry( ConnectorRegistry $registry, string $id, string $flow, ?array $declared = null, ?array $accepted = null ): array {
		$declared = $declared ?? ( null === $registry->get( $id ) ? array(
			'flows'   => array(),
			'ignored' => array(),
		) : self::declared( $registry, $id ) );
		$accepted = $accepted ?? ( self::accepted()[ $id ] ?? array() );
		if ( isset( $declared['ignored'][ $flow ] ) && ! isset( $accepted[ $flow ] ) ) {
			return array(
				'flow'      => $flow,
				'state'     => 'rejected',
				'since'     => null,
				'by_role'   => null,
				'effective' => false,
				'reason'    => $declared['ignored'][ $flow ],
			);
		}
		if ( ! isset( $accepted[ $flow ] ) ) {
			$blocker = self::blocker( $registry, $id, $flow );
			return array(
				'flow'      => $flow,
				'state'     => 'proposed',
				'since'     => null,
				'by_role'   => null,
				'effective' => false,
				'reason'    => 'ok' === $blocker ? 'not_accepted' : $blocker,
			);
		}
		$reason = self::blocker( $registry, $id, $flow );
		return array(
			'flow'      => $flow,
			'state'     => 'accepted',
			'since'     => $accepted[ $flow ]['since'],
			'by_role'   => $accepted[ $flow ]['by_role'],
			'effective' => 'ok' === $reason,
			'reason'    => $reason,
		);
	}

	/**
	 * Admin notice (E-259): which flows a connector performs instead of Course Captain, and which fell back.
	 *
	 * @return void
	 */
	public static function admin_notice(): void {
		if ( ! current_user_can( ConnectorRegistry::VIEW_CAP ) ) {
			return;
		}
		try {
			$all = self::accepted();
			if ( array() === $all ) {
				return;
			}
			$registry = ConnectorRegistry::instance();
			$handed   = array();
			$fallback = array();
			foreach ( $all as $id => $flows ) {
				foreach ( array_keys( $flows ) as $flow ) {
					if ( 'ok' === self::blocker( $registry, $id, $flow ) ) {
						$handed[] = self::label( $flow ) . ' (' . $id . ')';
					} else {
						$fallback[] = self::label( $flow ) . ' (' . $id . ')';
					}
				}
			}
		} catch ( Throwable $e ) {
			return;
		}
		if ( array() !== $handed ) {
			/* translators: %s: list of flows with the connector ID in brackets */
			Notices::add( 'ccap_flow_handover', 'info', sprintf( __( 'A connected plugin performs these Course Captain flows instead of Course Captain: %s. You can switch this off under System status > Integrations.', 'course-captain' ), implode( ', ', $handed ) ) );
		}
		if ( array() !== $fallback ) {
			/* translators: %s: list of flows with the connector ID in brackets */
			Notices::add( 'ccap_flow_fallback', 'warning', sprintf( __( 'Course Captain performs these flows itself again because the connector that took them over is not available: %s.', 'course-captain' ), implode( ', ', $fallback ) ) );
		}
	}

	/**
	 * Translated label of a flow.
	 *
	 * @param string $flow Flow key.
	 * @return string
	 */
	public static function label( string $flow ): string {
		$labels = array(
			'mail.access_granted'    => __( 'Email: access granted', 'course-captain' ),
			'mail.access_expired'    => __( 'Email: access expired', 'course-captain' ),
			'mail.seat_claimed'      => __( 'Email: group seat claimed', 'course-captain' ),
			'mail.course_completed'  => __( 'Email: course completed', 'course-captain' ),
			'mail.grading_completed' => __( 'Email: grading completed', 'course-captain' ),
		);
		return $labels[ $flow ] ?? $flow;
	}

	/**
	 * Error in the connector format (`data.status`, `error_class`, `retryable`, `correlation_id`).
	 *
	 * @param string               $code        Code.
	 * @param string               $message     Message.
	 * @param int                  $status      HTTP status.
	 * @param string               $error_class Error class.
	 * @param string               $correlation Correlation ID.
	 * @param array<string, mixed> $extra       Extra data.
	 * @return WP_Error
	 */
	private static function error( string $code, string $message, int $status, string $error_class, string $correlation, array $extra = array() ): WP_Error {
		return new WP_Error(
			$code,
			$message,
			array(
				'status'         => $status,
				'error_class'    => $error_class,
				'retryable'      => 'internal' === $error_class,
				'correlation_id' => $correlation,
			) + $extra
		);
	}

	/**
	 * Role of an actor (no person, like the opt-in).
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
}
