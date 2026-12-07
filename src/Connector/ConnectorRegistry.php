<?php
/**
 * Connector registry: registration, handshake, opt-in, status (R0-19 §5.7, §6; R0-34; R3-01).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Connector;

use CourseCaptain\Course\CourseException;
use CourseCaptain\Event\AuditLog;
use CourseCaptain\Event\EventCatalog;
use CourseCaptain\Event\Outbox;
use CourseCaptain\Event\PermanentDeliveryError;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Storage\Database;
use Throwable;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * One instance per request. Connectors register on
 * `course_captain_register_connectors_v1` and receive a
 * {@see ConnectorClient} bound to their ID; that client is the only way to
 * send commands and queries. Rules:
 *
 * - Registration never throws: an invalid or duplicate ID, an exception in
 *   the connector or an invalid capability list end as a rejected
 *   registration with a diagnostic entry (R0-19 §1.6: no fatal).
 * - Handshake: `contract_range()` must contain `COURSE_CAPTAIN_CONTRACT_VERSION`,
 *   otherwise `active_incompatible/connector_contract_mismatch`, error
 *   class `incompatible_contract`; the connector is never called again.
 *   A partner version outside the range the connector declares in
 *   {@see PartnerDetection::active()} ends as
 *   `active_incompatible/version_too_low|version_too_high` (R3-19, E-660).
 * - Data exchange only after the operator enabled the connector (Kap. 33,
 *   `active_compatible/not_enabled` before); disabling removes nothing.
 * - Every call into connector code goes through {@see self::guard()}.
 *
 * The status row lives in `ccap_integration` (R0-34 §2.6); a state change
 * fires `course_captain_connector_status_changed` and is audited.
 */
final class ConnectorRegistry {

	public const SCHEMA_VERSION    = '1.0';
	public const ID_PATTERN        = '/^[a-z0-9][a-z0-9-]{0,47}$/';
	public const CAPABILITIES      = array( 'grant_source', 'event_subscriber', 'code_redeemer', 'flow_owner' );
	public const BASE_PRIVACY_TAGS = array( 'personal_ref', 'access_state' );
	public const GRANTABLE_TAGS    = array( 'learning_progress', 'assessment_result', 'certificate' );
	public const SUBSCRIBER_PREFIX = 'connector:';
	public const MANAGE_CAP        = 'ccap_manage_integrations';
	public const VIEW_CAP          = 'ccap_view_system_status';
	public const AUDIT_DAMP_OPTION = 'course_captain_connector_status_audit';
	public const AUDIT_DAMP_WINDOW = 600;
	public const TESTS_PER_HOUR    = 10;

	public const NOT_INSTALLED       = 'not_installed';
	public const INACTIVE            = 'inactive';
	public const ACTIVE_INCOMPATIBLE = 'active_incompatible';
	public const ACTIVE_COMPATIBLE   = 'active_compatible';
	public const CONNECTED           = 'connected';
	public const DEGRADED            = 'degraded';
	public const FAILED              = 'failed';

	/**
	 * Instance of this request.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Accepted connectors by ID.
	 *
	 * @var array<string, Connector>
	 */
	private array $connectors = array();

	/**
	 * Rejected registrations: `{id, error_class, reason, at}`.
	 *
	 * @var list<array{id: string, error_class: string, reason: string, at: string}>
	 */
	private array $rejected = array();

	/**
	 * Memo of the derived handshake per connector (request scope).
	 *
	 * @var array<string, array{state: string, reason: string, partner: PartnerDetection|null, range: string, version: string, capabilities: list<string>, error_class: string|null}>
	 */
	private array $handshakes = array();

	/**
	 * Memo of the status rows (request scope).
	 *
	 * @var array<string, array<string, mixed>|null>
	 */
	private array $rows = array();

	/**
	 * Failed connector calls not yet stored: ID => method.
	 *
	 * @var array<string, string>
	 */
	private array $pending = array();

	/**
	 * Delivery metrics of the last status derivation per connector (R3-10).
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $health = array();

	/**
	 * Whether the registration action fired.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Instance of this request.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Drop the instance (tests, multisite switch).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$instance = null;
	}

	/**
	 * Fire `course_captain_register_connectors_v1` once (kernel, right after `course_captain_loaded_v1`).
	 *
	 * @return void
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;
		/**
		 * Register connectors (R0-19 §4.2). Call `$registry->register( $connector )`
		 * and keep the returned {@see ConnectorClient} for commands and queries.
		 *
		 * @since 0.1.0
		 * @param ConnectorRegistry $registry Registry of this request.
		 */
		do_action( 'course_captain_register_connectors_v1', $this );
	}

	/**
	 * Register a connector.
	 *
	 * @param Connector $connector Connector.
	 * @return ConnectorClient|WP_Error Client bound to the connector; `ccap_validation_failed` for an invalid or duplicate ID or capability list.
	 */
	public function register( Connector $connector ) {
		$id = $this->guard( '', 'id', static fn(): string => $connector->id(), '' );
		if ( ! is_string( $id ) || 1 !== preg_match( self::ID_PATTERN, $id ) ) {
			return $this->reject( is_string( $id ) && '' !== $id ? substr( sanitize_key( $id ), 0, 48 ) : 'invalid', 'invalid_id', 'The connector ID is invalid.' );
		}
		if ( isset( $this->connectors[ $id ] ) ) {
			return $this->reject( $id, 'duplicate_id', 'A connector with this ID is already registered.' );
		}
		$capabilities = $this->guard( $id, 'capabilities', static fn(): array => $connector->capabilities(), null );
		if ( ! is_array( $capabilities ) || array() !== array_diff( $capabilities, self::CAPABILITIES ) ) {
			return $this->reject( $id, 'invalid_capabilities', 'Unknown connector capability.' );
		}
		if ( in_array( 'grant_source', $capabilities, true ) && ! $connector instanceof GrantSourceConnector ) {
			return $this->reject( $id, 'invalid_capabilities', 'A grant source connector must implement GrantSourceConnector.' );
		}
		if ( in_array( 'code_redeemer', $capabilities, true ) && ( ! $connector instanceof CodeRedeemer || ! in_array( 'grant_source', $capabilities, true ) ) ) {
			return $this->reject( $id, 'invalid_capabilities', 'A code redeemer must implement CodeRedeemer and be a grant source.' );
		}
		if ( in_array( 'event_subscriber', $capabilities, true ) && ! $connector instanceof EventSubscriber ) {
			return $this->reject( $id, 'invalid_capabilities', 'An event subscriber must implement EventSubscriber.' );
		}
		// R3-17 (E-640): a flow owner receives the triggering events, so it is always an event subscriber.
		if ( in_array( 'flow_owner', $capabilities, true ) && ( ! $connector instanceof FlowOwnerConnector || ! in_array( 'event_subscriber', $capabilities, true ) ) ) {
			return $this->reject( $id, 'invalid_capabilities', 'A flow owner must implement FlowOwnerConnector and be an event subscriber.' );
		}
		$this->connectors[ $id ] = $connector;
		unset( $this->handshakes[ $id ] );
		return new ConnectorClient( $this, $id );
	}

	/**
	 * Connector by ID.
	 *
	 * @param string $id ID.
	 * @return Connector|null
	 */
	public function get( string $id ): ?Connector {
		return $this->connectors[ $id ] ?? null;
	}

	/**
	 * All accepted connectors.
	 *
	 * @return array<string, Connector>
	 */
	public function all(): array {
		return $this->connectors;
	}

	/**
	 * Rejected registrations of this request (diagnostics).
	 *
	 * @return list<array{id: string, error_class: string, reason: string, at: string}>
	 */
	public function rejected(): array {
		return $this->rejected;
	}

	/**
	 * Handshake and detection (memoised; never throws).
	 *
	 * @param string $id Connector ID.
	 * @return array{state: string, reason: string, partner: PartnerDetection|null, range: string, version: string, capabilities: list<string>, error_class: string|null}
	 */
	public function handshake( string $id ): array {
		if ( isset( $this->handshakes[ $id ] ) ) {
			return $this->handshakes[ $id ];
		}
		$connector = $this->connectors[ $id ];
		$range     = (string) $this->guard( $id, 'contract_range', static fn(): string => $connector->contract_range(), '' );
		$version   = (string) $this->guard( $id, 'version', static fn(): string => $connector->version(), '' );
		$caps      = (array) $this->guard( $id, 'capabilities', static fn(): array => $connector->capabilities(), array() );
		$partner   = $this->guard( $id, 'detect_partner', static fn(): PartnerDetection => $connector->detect_partner(), null );
		$result    = array(
			'state'        => self::ACTIVE_COMPATIBLE,
			'reason'       => 'not_enabled',
			'partner'      => $partner instanceof PartnerDetection ? $partner : null,
			'range'        => substr( $range, 0, 64 ),
			'version'      => substr( $version, 0, 32 ),
			'capabilities' => array_values( array_intersect( self::CAPABILITIES, array_map( 'strval', $caps ) ) ),
			'error_class'  => null,
		);
		if ( ! $partner instanceof PartnerDetection ) {
			$result['state']       = self::FAILED;
			$result['reason']      = 'health_check_failed';
			$result['error_class'] = 'internal';
		} elseif ( PartnerDetection::MISSING === $partner->detected ) {
			$result['state']  = self::NOT_INSTALLED;
			$result['reason'] = 'not_found';
		} elseif ( PartnerDetection::INSTALLED === $partner->detected ) {
			$result['state']  = self::INACTIVE;
			$result['reason'] = 'plugin_inactive';
		} elseif ( ! ContractRange::satisfies( $range, self::contract_version() ) ) {
			$result['state']       = self::ACTIVE_INCOMPATIBLE;
			$result['reason']      = 'connector_contract_mismatch';
			$result['error_class'] = 'incompatible_contract';
		} elseif ( ! $partner->version_supported() ) {
			// R3-19 (E-660, FIN-044, R0-34 INT-003): partner version outside the range the connector needs.
			$result['state']       = self::ACTIVE_INCOMPATIBLE;
			$result['reason']      = null !== $partner->version && ! ContractRange::below( (string) $partner->required, $partner->version ) ? 'version_too_high' : 'version_too_low';
			$result['error_class'] = 'incompatible_contract';
		}
		$this->handshakes[ $id ] = $result;
		return $result;
	}

	/**
	 * Whether the connector passed the handshake and is enabled by the operator.
	 *
	 * @param string $id Connector ID.
	 * @return bool
	 */
	public function exchange_allowed( string $id ): bool {
		if ( ! isset( $this->connectors[ $id ] ) || self::ACTIVE_COMPATIBLE !== $this->handshake( $id )['state'] ) {
			return false;
		}
		$row = $this->row( $id );
		return null !== $row && 1 === (int) $row['opt_in'];
	}

	/**
	 * Status record of one connector (schema `IntegrationStatus` v1 fields of R0-34 §2.1); persists state changes.
	 *
	 * @param string $id Connector ID.
	 * @return array<string, mixed>|null Null for an unknown ID.
	 */
	public function status( string $id ): ?array {
		if ( ! isset( $this->connectors[ $id ] ) ) {
			return null;
		}
		$shake              = $this->handshake( $id );
		[ $state, $reason ] = $this->derive( $id, $shake );
		$row                = $this->sync( $id, $state, $reason, $shake );
		$tags               = self::tags( (string) ( $row['granted_tags'] ?? '' ) );
		$label              = (string) $this->guard( $id, 'label', fn(): string => $this->connectors[ $id ]->label(), $id );
		if ( isset( $this->pending[ $id ] ) ) {
			$this->record_failure( $id, 'internal', 'ccap_internal_error', $this->pending[ $id ], null );
			unset( $this->pending[ $id ] );
			$row = (array) $this->row( $id );
		}
		$failure = null === ( $row['last_failure'] ?? null ) ? null : json_decode( (string) $row['last_failure'], true );
		return array(
			'provider_id'    => $id,
			'label'          => '' === $label ? $id : $label,
			'kind'           => 'connector',
			'partner'        => array(
				'detected'         => null === $shake['partner'] ? null : $shake['partner']->detected,
				'version'          => null === $shake['partner'] ? null : $shake['partner']->version,
				'contract_version' => null,
				'required'         => in_array( $shake['reason'], array( 'version_too_low', 'version_too_high' ), true ) && null !== $shake['partner'] ? (string) $shake['partner']->required : $shake['range'],
			),
			'connector'      => array(
				'id'             => $id,
				'version'        => '' === $shake['version'] ? null : $shake['version'],
				'contract_range' => $shake['range'],
				'capabilities'   => $shake['capabilities'],
			),
			'course'         => array( 'contract_version' => self::contract_version() ),
			'state'          => $state,
			'state_reason'   => $reason,
			'state_since'    => self::rfc( $row['state_since'] ?? null ),
			'checked_at'     => self::rfc( $row['checked_at'] ?? null ),
			'opt_in'         => array(
				'enabled'         => 1 === (int) ( $row['opt_in'] ?? 0 ),
				'enabled_at'      => self::rfc( $row['opt_in_at'] ?? null ),
				'enabled_by_role' => $row['opt_in_role'] ?? null,
			),
			'last_success'   => null === ( $row['last_success_at'] ?? null ) ? null : array(
				'at'             => self::rfc( $row['last_success_at'] ),
				'kind'           => $row['last_success_kind'],
				'ref'            => $row['last_success_ref'],
				'correlation_id' => $row['last_correlation_id'],
			),
			'last_failure'   => is_array( $failure ) ? $failure : null,
			'error_class'    => $shake['error_class'],
			// R3-10: operator pause (role, no person) and delivery metrics (counts and times only).
			'paused'         => ConnectorHealth::paused( $id ),
			'health'         => self::ACTIVE_COMPATIBLE === $shake['state'] && 1 === (int) ( $row['opt_in'] ?? 0 ) ? ( $this->health[ $id ] ?? null ) : null,
			'privacy'        => array(
				'class'        => self::privacy_class( $shake['capabilities'], $tags ),
				'granted_tags' => $tags,
			),
			'actions'        => array(),
			'schema_version' => self::SCHEMA_VERSION,
		);
	}

	/**
	 * Status records of all connectors (`ccap_view_system_status`; CLI allowed).
	 *
	 * @param Actor $actor Viewer.
	 * @return list<array<string, mixed>>
	 * @throws CourseException Without the capability.
	 */
	public function statuses( Actor $actor ): array {
		self::assert_cap( $actor, self::VIEW_CAP );
		$out = array();
		foreach ( array_keys( $this->connectors ) as $id ) {
			$status = $this->status( $id );
			if ( null !== $status ) {
				$out[] = $status;
			}
		}
		return $out;
	}

	/**
	 * Re-check every connector and persist state changes (hourly, AB-1).
	 *
	 * @return int Number of connectors checked.
	 */
	public function sync_all(): int {
		$this->handshakes = array();
		$this->rows       = array();
		foreach ( array_keys( $this->connectors ) as $id ) {
			$this->status( $id );
		}
		return count( $this->connectors );
	}

	/**
	 * Operator opt-in (Kap. 33): enable the exchange, optionally with personal event classes (E-120).
	 *
	 * @param Actor    $actor        Actor (`ccap_manage_integrations`; CLI allowed).
	 * @param string   $id           Connector ID.
	 * @param string[] $privacy_tags Additional event classes out of {@see self::GRANTABLE_TAGS}.
	 * @phpstan-param list<string> $privacy_tags
	 * @return array<string, mixed> Status record.
	 * @throws CourseException `ccap_forbidden`, `ccap_not_found`, `ccap_incompatible_contract`, `ccap_invalid_param`.
	 */
	public function enable( Actor $actor, string $id, array $privacy_tags = array() ): array {
		self::assert_cap( $actor, self::MANAGE_CAP );
		if ( ! isset( $this->connectors[ $id ] ) ) {
			throw new CourseException( 'ccap_not_found', 'Unknown connector.', 404 );
		}
		if ( array() !== array_diff( $privacy_tags, self::GRANTABLE_TAGS ) ) {
			throw new CourseException( 'ccap_invalid_param', 'Unknown privacy class.', 400 );
		}
		if ( self::ACTIVE_COMPATIBLE !== $this->handshake( $id )['state'] ) {
			throw new CourseException( 'ccap_incompatible_contract', 'The connector is not compatible or its partner is not active.', 409 );
		}
		$this->status( $id );
		$db   = Database::current();
		$tags = array_values( array_unique( $privacy_tags ) );
		sort( $tags );
		$db->execute(
			$db->prepare(
				'UPDATE `' . $db->table( 'ccap_integration' ) . '` SET opt_in = 1, opt_in_at = %s, opt_in_role = %s, granted_tags = %s, updated_at = %s, row_version = row_version + 1 WHERE connector_id = %s',
				$db->now(),
				self::role_of( $actor ),
				implode( ',', $tags ),
				$db->now(),
				$id
			)
		);
		AuditLog::write( $db, $actor, 'integration.enabled', 'integration', $id, null, array( 'privacy_tags' => $tags ) );
		$this->rows = array();
		return (array) $this->status( $id );
	}

	/**
	 * Operator opt-out: no further exchange; grants and history stay (R0-32 V4).
	 *
	 * @param Actor  $actor  Actor (`ccap_manage_integrations`; CLI allowed).
	 * @param string $id     Connector ID (also of a connector that is no longer registered).
	 * @param string $reason Reason (audit).
	 * @return void
	 * @throws CourseException `ccap_forbidden`, `ccap_not_found`.
	 */
	public function disable( Actor $actor, string $id, string $reason = '' ): void {
		self::assert_cap( $actor, self::MANAGE_CAP );
		$db         = Database::current();
		$changed    = $db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_integration' ) . '` SET opt_in = 0, granted_tags = %s, updated_at = %s, row_version = row_version + 1 WHERE connector_id = %s', '', $db->now(), $id ) );
		$this->rows = array();
		if ( 0 === $changed && null === $this->row( $id ) ) {
			throw new CourseException( 'ccap_not_found', 'Unknown connector.', 404 );
		}
		$note = trim( $reason );
		AuditLog::write( $db, $actor, 'integration.disabled', 'integration', $id, '' === $note ? null : $note );
		$this->rows = array();
		// R3-17 (E-644): the opt-out also ends every accepted flow takeover; a new opt-in needs a new acceptance.
		FlowOwnership::withdraw( $actor, $id, '*', 'disabled' );
		if ( isset( $this->connectors[ $id ] ) ) {
			$this->status( $id );
		}
	}

	/**
	 * Connection test (`health_check()`, isolated); result stored as last success/failure.
	 *
	 * @param Actor  $actor Actor (`ccap_manage_integrations`; CLI allowed).
	 * @param string $id    Connector ID.
	 * @return array{ok: bool, error_class: string|null}
	 * @throws CourseException `ccap_forbidden`, `ccap_not_found`, `ccap_rate_limited` (bucket `integration_action`).
	 */
	public function test( Actor $actor, string $id ): array {
		self::assert_cap( $actor, self::MANAGE_CAP );
		if ( ! isset( $this->connectors[ $id ] ) ) {
			throw new CourseException( 'ccap_not_found', 'Unknown connector.', 404 );
		}
		if ( ! $actor->is_system() ) {
			// R3-16 (IA-02, INT-029, E-586): at most 10 tests per connector and hour from the admin; the CLI is the support fallback.
			\CourseCaptain\Storage\RateLimiter::hit( Database::current(), 'integration_action', (int) sprintf( '%u', crc32( 'test:' . $id ) ), HOUR_IN_SECONDS, self::TESTS_PER_HOUR, time() );
		}
		if ( self::ACTIVE_COMPATIBLE !== $this->handshake( $id )['state'] ) {
			$this->status( $id );
			return self::tested(
				$actor,
				$id,
				array(
					'ok'          => false,
					'error_class' => $this->handshake( $id )['error_class'] ?? 'not_configured',
				)
			);
		}
		$connector = $this->connectors[ $id ];
		$result    = $this->guard(
			$id,
			'health_check',
			static fn(): array => $connector->health_check(),
			array(
				'ok'          => false,
				'error_class' => 'internal',
			)
		);
		$ok        = is_array( $result ) && true === ( $result['ok'] ?? false );
		$class     = $ok ? null : self::error_class( (string) ( is_array( $result ) ? ( $result['error_class'] ?? 'partner_error' ) : 'internal' ) );
		$this->status( $id );
		if ( $ok ) {
			$this->record_success( $id, 'test', 'health_check', null );
		} else {
			$this->record_failure( $id, (string) $class, 'ccap_temporarily_unavailable', 'health_check', null );
		}
		return self::tested(
			$actor,
			$id,
			array(
				'ok'          => $ok,
				'error_class' => $class,
			)
		);
	}

	/**
	 * Audit entry of a connection test (IA-02 `integration_tested`, R0-34
	 * §4.3; SUITE-109): result and error class only, written after the
	 * external call (ID-6).
	 *
	 * @param Actor                                 $actor  Actor.
	 * @param string                                $id     Connector ID.
	 * @param array{ok: bool, error_class: ?string} $result Test result.
	 * @return array{ok: bool, error_class: ?string}
	 */
	private static function tested( Actor $actor, string $id, array $result ): array {
		AuditLog::write(
			Database::current(),
			$actor,
			'integration_tested',
			'integration',
			$id,
			null,
			array(
				'ok'          => $result['ok'],
				'error_class' => $result['error_class'],
			)
		);
		return $result;
	}

	/**
	 * Outbox subscribers of an event for connected event subscribers (privacy filter E-120, schema major).
	 *
	 * @param string   $event_type   Event type.
	 * @param string[] $privacy_tags Privacy tags of the event.
	 * @phpstan-param list<string> $privacy_tags
	 * @return list<string> Subscriber IDs `connector:<id>`.
	 */
	public function subscribers_for( string $event_type, array $privacy_tags ): array {
		$out = array();
		// R3-12 (E-581): only types of the public catalogue reach connectors.
		if ( ! EventCatalog::is_public( $event_type ) ) {
			return $out;
		}
		foreach ( $this->connectors as $id => $connector ) {
			if ( ! $connector instanceof EventSubscriber || ! in_array( 'event_subscriber', $this->handshake( $id )['capabilities'], true ) || ! $this->exchange_allowed( $id ) ) {
				continue;
			}
			$allowed = array_merge( self::BASE_PRIVACY_TAGS, self::tags( (string) ( $this->row( $id )['granted_tags'] ?? '' ) ) );
			if ( array() !== array_diff( $privacy_tags, $allowed ) ) {
				continue;
			}
			$major = $this->subscribed_major( $id, $event_type );
			if ( null !== $major && strtok( Outbox::schema_version( $event_type ), '.' ) === $major ) {
				$out[] = self::SUBSCRIBER_PREFIX . $id;
			}
		}
		return $out;
	}

	/**
	 * Outbox handlers of the connected event subscribers.
	 *
	 * @return array<string, callable>
	 */
	public function outbox_handlers(): array {
		$out = array();
		foreach ( $this->connectors as $id => $connector ) {
			if ( ! $connector instanceof EventSubscriber || ! $this->exchange_allowed( $id ) ) {
				continue;
			}
			$out[ self::SUBSCRIBER_PREFIX . $id ] = function ( array $envelope, ?DeliveryContext $context = null ) use ( $id, $connector ): void {
				$type  = (string) ( $envelope['event_type'] ?? '' );
				$major = $this->subscribed_major( $id, $type );
				if ( null === $major || strtok( (string) ( $envelope['schema_version'] ?? '' ), '.' ) !== $major ) {
					$this->record_failure( $id, 'incompatible_contract', 'ccap_incompatible_contract', $type, $envelope['correlation_id'] ?? null );
					throw new PermanentDeliveryError( 'incompatible_contract' );
				}
				try {
					if ( $connector instanceof ContextAwareSubscriber && null !== $context ) {
						$connector->handle_delivery( $envelope, $context );
					} else {
						$connector->handle( $envelope );
					}
				} catch ( PermanentDeliveryError $e ) {
					$this->record_failure( $id, 'validation', 'ccap_validation_failed', $type, $envelope['correlation_id'] ?? null );
					throw $e;
				} catch ( Throwable $e ) {
					$this->record_failure( $id, 'partner_error', 'ccap_temporarily_unavailable', $type, $envelope['correlation_id'] ?? null );
					throw $e;
				}
				$this->record_success( $id, 'delivery', $type . ':' . (string) ( $envelope['event_id'] ?? '' ), isset( $envelope['correlation_id'] ) ? (string) $envelope['correlation_id'] : null );
			};
		}
		return $out;
	}

	/**
	 * Whether an event would be delivered to a connector now (R3-12 replay,
	 * E-584): `deliver`, `privacy_not_granted` (the event carries a class the
	 * operator did not grant, E-120), `not_subscribed` (no subscription, other
	 * schema major, internal type) or `not_enabled`.
	 *
	 * @param string   $id           Connector ID.
	 * @param string   $event_type   Event type.
	 * @param string[] $privacy_tags Privacy tags of the event.
	 * @phpstan-param list<string> $privacy_tags
	 * @return string
	 */
	public function delivery_decision( string $id, string $event_type, array $privacy_tags ): string {
		$connector = $this->connectors[ $id ] ?? null;
		if ( ! $connector instanceof EventSubscriber || ! $this->exchange_allowed( $id ) || ! in_array( 'event_subscriber', $this->handshake( $id )['capabilities'], true ) ) {
			return 'not_enabled';
		}
		$major = $this->subscribed_major( $id, $event_type );
		if ( ! EventCatalog::is_public( $event_type ) || null === $major || strtok( Outbox::schema_version( $event_type ), '.' ) !== $major ) {
			return 'not_subscribed';
		}
		$allowed = array_merge( self::BASE_PRIVACY_TAGS, self::tags( (string) ( $this->row( $id )['granted_tags'] ?? '' ) ) );
		return array() === array_diff( $privacy_tags, $allowed ) ? 'deliver' : 'privacy_not_granted';
	}

	/**
	 * Store the last successful exchange (never throws).
	 *
	 * @param string      $id             Connector ID.
	 * @param string      $kind           `inbound|delivery|test`.
	 * @param string      $ref            Command/event reference (no payload).
	 * @param string|null $correlation_id Correlation ID.
	 * @return void
	 */
	public function record_success( string $id, string $kind, string $ref, ?string $correlation_id ): void {
		$fields = array(
			'last_success_at'     => Database::current()->now(),
			'last_success_kind'   => $kind,
			'last_success_ref'    => substr( $ref, 0, 191 ),
			'last_correlation_id' => self::uuid_or_null( $correlation_id ),
		);
		// R3-10: an outbound success ends the failure streaks; a successful
		// connection test also restarts the dead-letter window (AB-6, E-541).
		if ( in_array( $kind, array( 'delivery', 'test' ), true ) ) {
			$failure = $this->last_failure( $id );
			if ( null !== $failure && ( 'test' === $kind || (int) ( $failure['streak'] ?? 0 ) > 0 || (int) ( $failure['test_streak'] ?? 0 ) > 0 ) ) {
				$reset = array(
					'streak'      => 0,
					'test_streak' => 0,
				);
				if ( 'test' === $kind ) {
					$reset['cleared_at'] = $fields['last_success_at'];
				}
				$fields['last_failure'] = (string) wp_json_encode( $reset + $failure );
			}
		}
		$this->write_row( $id, $fields );
	}

	/**
	 * Store the last failure (R0-34 §2.1 `last_failure`; never throws).
	 *
	 * @param string      $id             Connector ID.
	 * @param string      $error_class    Error class (R0-19 §6).
	 * @param string      $error_code     `ccap_*` code.
	 * @param string      $ref            Command/event reference.
	 * @param string|null $correlation_id Correlation ID.
	 * @param bool        $outbound       Counts towards the failure streak (deliveries, tests, connector calls; not inbound commands; R3-10).
	 * @return void
	 */
	public function record_failure( string $id, string $error_class, string $error_code, string $ref, $correlation_id, bool $outbound = true ): void {
		// An older, not yet stored call failure is superseded by this one.
		unset( $this->pending[ $id ] );
		$now      = Database::current()->now();
		$previous = $this->last_failure( $id );
		$streak   = (int) ( $previous['streak'] ?? 0 ) + ( $outbound ? 1 : 0 );
		$tests    = (int) ( $previous['test_streak'] ?? 0 ) + ( $outbound && 'health_check' === $ref ? 1 : 0 );
		$this->write_row(
			$id,
			array(
				'last_failure_at' => $now,
				'last_failure'    => (string) wp_json_encode(
					array(
						'at'             => self::rfc( $now ),
						'error_class'    => self::error_class( $error_class ),
						'error_code'     => 1 === preg_match( '/^ccap_[a-z_]{1,60}$/', $error_code ) ? $error_code : 'ccap_internal_error',
						'ref'            => 1 === preg_match( '/^[A-Za-z0-9._:\-]{1,191}$/', $ref ) ? $ref : '<redacted>',
						'correlation_id' => self::uuid_or_null( is_string( $correlation_id ) ? $correlation_id : null ),
						'streak'         => $streak,
						'test_streak'    => $tests,
						'cleared_at'     => is_string( $previous['cleared_at'] ?? null ) ? $previous['cleared_at'] : null,
					)
				),
			)
		);
	}

	/**
	 * Decoded `last_failure` of the status row, or null.
	 *
	 * @param string $id Connector ID.
	 * @return array<string, mixed>|null
	 */
	private function last_failure( string $id ): ?array {
		$row     = $this->row( $id );
		$failure = null === $row || null === ( $row['last_failure'] ?? null ) ? null : json_decode( (string) $row['last_failure'], true );
		return is_array( $failure ) ? $failure : null;
	}

	/**
	 * Run connector code isolated: exceptions and errors are caught, logged
	 * without message text and turned into the fallback (error isolation).
	 *
	 * @param string   $id       Connector ID (empty before the ID is known).
	 * @param string   $what     Method name.
	 * @param callable $call     Call.
	 * @param mixed    $fallback Value on failure.
	 * @return mixed
	 */
	public function guard( string $id, string $what, callable $call, $fallback ) {
		try {
			return $call();
		} catch ( Throwable $e ) {
			\CourseCaptain\Ops\Log::write(
				'error',
				'connector.call_failed',
				array(
					'connector' => '' === $id ? 'unknown' : $id,
					'call'      => $what,
					'error'     => get_class( $e ),
				)
			);
			if ( '' !== $id && 'health_check' !== $what ) {
				// Stored with the next status sync, never inside a business transaction.
				$this->pending[ $id ] = $what;
			}
			return $fallback;
		}
	}

	/**
	 * Status row (memoised; null when absent or the table is missing).
	 *
	 * @param string $id Connector ID.
	 * @return array<string, mixed>|null
	 */
	public function row( string $id ): ?array {
		if ( array_key_exists( $id, $this->rows ) ) {
			return $this->rows[ $id ];
		}
		try {
			$db  = Database::current();
			$row = $db->row( $db->prepare( 'SELECT * FROM `' . $db->table( 'ccap_integration' ) . '` WHERE connector_id = %s', $id ) );
		} catch ( Throwable $e ) {
			unset( $e );
			$row = null;
		}
		$this->rows[ $id ] = $row;
		return $row;
	}

	/**
	 * Running contract version (V-01).
	 *
	 * @return string
	 */
	public static function contract_version(): string {
		return defined( 'COURSE_CAPTAIN_CONTRACT_VERSION' ) ? (string) COURSE_CAPTAIN_CONTRACT_VERSION : '0.0.0';
	}

	/**
	 * Capability check (system actors such as the CLI pass).
	 *
	 * @param Actor  $actor Actor.
	 * @param string $cap   Capability.
	 * @return void
	 * @throws CourseException `ccap_forbidden`.
	 */
	public static function assert_cap( Actor $actor, string $cap ): void {
		if ( Actor::CONNECTOR === $actor->type || ( ! $actor->is_system() && ( $actor->user_id <= 0 || ! user_can( $actor->user_id, $cap ) ) ) ) {
			throw new CourseException( 'ccap_forbidden', 'Not allowed to manage integrations.', 403 );
		}
	}

	/**
	 * Accepted schema major for an event type, or null.
	 *
	 * @param string $id         Connector ID.
	 * @param string $event_type Event type.
	 * @return string|null
	 */
	private function subscribed_major( string $id, string $event_type ): ?string {
		$connector = $this->connectors[ $id ];
		if ( ! $connector instanceof EventSubscriber ) {
			return null;
		}
		$map = $this->guard( $id, 'subscribed_events', static fn(): array => $connector->subscribed_events(), array() );
		foreach ( is_array( $map ) ? $map : array() as $pattern => $major ) {
			$pattern = (string) $pattern;
			if ( EventCatalog::matches( $pattern, $event_type ) ) {
				return (string) $major;
			}
		}
		return null;
	}

	/**
	 * Full state from handshake, opt-in and delivery health (R0-34 §2.3 AB-2…AB-4).
	 *
	 * @param string               $id    Connector ID.
	 * @param array<string, mixed> $shake Handshake.
	 * @return array{0: string, 1: string}
	 */
	private function derive( string $id, array $shake ): array {
		unset( $this->health[ $id ] );
		if ( self::ACTIVE_COMPATIBLE !== $shake['state'] ) {
			return array( (string) $shake['state'], (string) $shake['reason'] );
		}
		$row = $this->row( $id );
		if ( null === $row || 1 !== (int) $row['opt_in'] ) {
			return array( self::ACTIVE_COMPATIBLE, 'not_enabled' );
		}
		// R3-10: thresholds, pause and streaks (ConnectorHealth, E-540/E-541).
		try {
			$db                  = Database::current();
			$failure             = null === ( $row['last_failure'] ?? null ) ? null : json_decode( (string) $row['last_failure'], true );
			$this->health[ $id ] = ConnectorHealth::metrics( $db, $id, is_array( $failure ) && is_string( $failure['cleared_at'] ?? null ) ? $failure['cleared_at'] : null );
			$now                 = $db->time();
		} catch ( Throwable $e ) {
			unset( $e );
			return array( self::CONNECTED, 'ok' );
		}
		return ConnectorHealth::state( $this->health[ $id ], is_array( $failure ) ? $failure : null, ConnectorHealth::paused( $id ), isset( $row['last_success_at'] ) ? (string) $row['last_success_at'] : null, $now );
	}

	/**
	 * Outbox subscribers whose delivery is halted (R3-10, E-541): an
	 * enabled connector paused by the operator (AB-7) or in the state
	 * `failed` (AB-6), and (R3-11, E-620) an enabled connector that cannot
	 * exchange in this request. Their deliveries stay `pending`; a successful
	 * connection test or the end of the dead-letter window lifts `failed`.
	 *
	 * @return list<string> Subscriber IDs `connector:<id>`.
	 */
	public function halted_subscribers(): array {
		$out = array();
		foreach ( array_keys( $this->connectors ) as $id ) {
			if ( ! $this->exchange_allowed( $id ) ) {
				continue;
			}
			$status = $this->status( $id );
			if ( null !== $status && ( null !== $status['paused'] || self::FAILED === $status['state'] ) ) {
				$out[] = self::SUBSCRIBER_PREFIX . $id;
			}
		}
		// R3-11 (E-620, R0-19 §6): a connector the operator enabled but that cannot
		// exchange in this request (add-on not loaded, partner inactive or missing,
		// contract no longer compatible) keeps its open deliveries `pending`; only
		// the operator's opt-out ends them as `skipped/disabled` (IA-07). E-258 bounds the wait.
		foreach ( $this->enabled_ids() as $id ) {
			if ( ! $this->exchange_allowed( $id ) ) {
				$out[] = self::SUBSCRIBER_PREFIX . $id;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Connector IDs with a stored operator opt-in (registered or not; never throws).
	 *
	 * @return list<string>
	 */
	private function enabled_ids(): array {
		try {
			$db = Database::current();
			return array_map( 'strval', array_column( $db->rows( 'SELECT connector_id FROM `' . $db->table( 'ccap_integration' ) . '` WHERE opt_in = 1' ), 'connector_id' ) );
		} catch ( Throwable $e ) {
			unset( $e );
			return array();
		}
	}

	/**
	 * Create or update the status row; a state change fires the action and is audited (AB-9).
	 *
	 * @param string                                                                                          $id     Connector ID.
	 * @param string                                                                                          $state  State.
	 * @param string                                                                                          $reason Reason.
	 * @param array{range: string, version: string, partner: PartnerDetection|null, error_class: string|null} $shake  Handshake.
	 * @return array<string, mixed> Row (empty without table).
	 */
	private function sync( string $id, string $state, string $reason, array $shake ): array {
		try {
			$db    = Database::current();
			$table = $db->table( 'ccap_integration' );
			$now   = $db->now();
			$row   = $this->row( $id );
			$base  = array(
				'connector_version' => '' === $shake['version'] ? null : $shake['version'],
				'contract_range'    => '' === $shake['range'] ? null : $shake['range'],
				'partner_version'   => null === $shake['partner'] ? null : $shake['partner']->version,
			);
			if ( null === $row ) {
				$db->execute(
					$db->prepare(
						"INSERT IGNORE INTO `{$table}` (connector_id, state, state_reason, state_since, checked_at, connector_version, contract_range, partner_version, created_at, updated_at) VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s)",
						$id,
						$state,
						$reason,
						$now,
						$now,
						(string) $base['connector_version'],
						(string) $base['contract_range'],
						(string) $base['partner_version'],
						$now,
						$now
					)
				);
				unset( $this->rows[ $id ] );
				$this->changed( $id, self::NOT_INSTALLED === $state ? '' : 'new', $state, $shake['error_class'] );
				return (array) $this->row( $id );
			}
			$from = (string) $row['state'];
			if ( $from !== $state || (string) $row['state_reason'] !== $reason ) {
				$updated = $db->execute( $db->prepare( "UPDATE `{$table}` SET state = %s, state_reason = %s, state_since = %s, checked_at = %s, connector_version = %s, contract_range = %s, partner_version = %s, updated_at = %s, row_version = row_version + 1 WHERE connector_id = %s AND state = %s AND state_reason = %s", $state, $reason, $now, $now, (string) $base['connector_version'], (string) $base['contract_range'], (string) $base['partner_version'], $now, $id, $from, (string) $row['state_reason'] ) );
				unset( $this->rows[ $id ] );
				if ( 1 === $updated && $from !== $state ) {
					$this->changed( $id, $from, $state, $shake['error_class'] );
				}
				return (array) $this->row( $id );
			}
			if ( strtotime( (string) $row['checked_at'] . ' UTC' ) < $db->time() - 300 ) {
				$db->execute( $db->prepare( "UPDATE `{$table}` SET checked_at = %s, connector_version = %s, contract_range = %s, partner_version = %s WHERE connector_id = %s", $now, (string) $base['connector_version'], (string) $base['contract_range'], (string) $base['partner_version'], $id ) );
				unset( $this->rows[ $id ] );
				return (array) $this->row( $id );
			}
			return $row;
		} catch ( Throwable $e ) {
			unset( $e );
			return array();
		}
	}

	/**
	 * Fire `course_captain_connector_status_changed` and audit the change.
	 *
	 * @param string      $id          Connector ID.
	 * @param string      $from        Previous state (empty for a new row).
	 * @param string      $to          New state.
	 * @param string|null $error_class Error class of the handshake.
	 * @return void
	 */
	private function changed( string $id, string $from, string $to, ?string $error_class ): void {
		if ( '' === $from || $from === $to ) {
			return;
		}
		// R3-16 (AB-9, INT-045, E-585): at most one audit entry per connector and
		// target state in 10 minutes; suppressed changes are counted in the next one.
		$suppressed = self::damp( $id, $to );
		if ( null !== $suppressed ) {
			AuditLog::write(
				Database::current(),
				Actor::cron(),
				'integration_status_changed',
				'integration',
				$id,
				null,
				array(
					'from'        => $from,
					'to'          => $to,
					'error_class' => $error_class,
					'suppressed'  => $suppressed,
				)
			);
		}
		/**
		 * A connector changed its integration state (R0-19 §4.2, §6).
		 *
		 * @since 0.1.0
		 * @param string      $connector_id Connector ID.
		 * @param string      $from         Previous state (`new` for a first registration).
		 * @param string      $to           New state.
		 * @param string|null $error_class  Error class, e.g. `incompatible_contract`.
		 */
		do_action( 'course_captain_connector_status_changed', $id, $from, $to, $error_class );
	}

	/**
	 * Flapping damper of the status audit (AB-9): null = suppress this entry,
	 * otherwise the number of changes to `$to` suppressed since the last entry.
	 *
	 * @param string $id Connector ID.
	 * @param string $to Target state.
	 * @return int|null
	 */
	private static function damp( string $id, string $to ): ?int {
		$now   = time();
		$store = get_option( self::AUDIT_DAMP_OPTION, array() );
		$store = is_array( $store ) ? $store : array();
		$entry = isset( $store[ $id ][ $to ] ) && is_array( $store[ $id ][ $to ] ) ? $store[ $id ][ $to ] : null;
		if ( null !== $entry && $now - (int) ( $entry['at'] ?? 0 ) < self::AUDIT_DAMP_WINDOW ) {
			$store[ $id ][ $to ]['suppressed'] = (int) ( $entry['suppressed'] ?? 0 ) + 1;
			update_option( self::AUDIT_DAMP_OPTION, $store, false );
			return null;
		}
		$store[ $id ][ $to ] = array(
			'at'         => $now,
			'suppressed' => 0,
		);
		update_option( self::AUDIT_DAMP_OPTION, $store, false );
		return null === $entry ? 0 : (int) ( $entry['suppressed'] ?? 0 );
	}

	/**
	 * Update columns of the status row (creating it when missing; never throws).
	 *
	 * @param string               $id     Connector ID.
	 * @param array<string, mixed> $fields Columns.
	 * @return void
	 */
	private function write_row( string $id, array $fields ): void {
		try {
			if ( null === $this->row( $id ) ) {
				return;
			}
			$db     = Database::current();
			$sets   = array();
			$values = array();
			foreach ( $fields as $column => $value ) {
				Database::assert_identifier( $column );
				if ( null === $value ) {
					$sets[] = "`{$column}` = NULL";
					continue;
				}
				$sets[]   = "`{$column}` = %s";
				$values[] = (string) $value;
			}
			$values[] = $db->now();
			$values[] = $id;
			$db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_integration' ) . '` SET ' . implode( ', ', $sets ) . ', updated_at = %s WHERE connector_id = %s', ...$values ) );
			unset( $this->rows[ $id ] );
		} catch ( Throwable $e ) {
			unset( $e );
		}
	}

	/**
	 * Record a rejected registration.
	 *
	 * @param string $id          ID (sanitised).
	 * @param string $error_class Reason class.
	 * @param string $message     Message.
	 * @return WP_Error
	 */
	private function reject( string $id, string $error_class, string $message ): WP_Error {
		$this->rejected[] = array(
			'id'          => '' === $id ? 'invalid' : $id,
			'error_class' => $error_class,
			'reason'      => $message,
			'at'          => gmdate( 'Y-m-d\TH:i:s\Z' ),
		);
		\CourseCaptain\Ops\Log::write(
			'warning',
			'connector.rejected',
			array(
				'connector' => '' === $id ? 'invalid' : $id,
				'reason'    => $error_class,
			)
		);
		return new WP_Error(
			'ccap_validation_failed',
			$message,
			array(
				'status' => 422,
				'reason' => $error_class,
			)
		);
	}

	/**
	 * Comma list to tags.
	 *
	 * @param string $stored Stored comma list.
	 * @return list<string>
	 */
	private static function tags( string $stored ): array {
		return array_values( array_intersect( self::GRANTABLE_TAGS, array_filter( explode( ',', $stored ) ) ) );
	}

	/**
	 * Privacy class (R0-34 §2.4).
	 *
	 * @param string[] $capabilities Capabilities.
	 * @phpstan-param list<string> $capabilities
	 * @param string[] $tags         Granted tags.
	 * @phpstan-param list<string> $tags
	 * @return string
	 */
	private static function privacy_class( array $capabilities, array $tags ): string {
		if ( in_array( 'assessment_result', $tags, true ) || in_array( 'certificate', $tags, true ) ) {
			return 'IK-3';
		}
		if ( in_array( 'learning_progress', $tags, true ) ) {
			return 'IK-2';
		}
		return array() === $capabilities ? 'IK-0' : 'IK-1';
	}

	/**
	 * Known error class (R0-19 §6), otherwise `internal`.
	 *
	 * @param string $error_class Candidate.
	 * @return string
	 */
	private static function error_class( string $error_class ): string {
		$known = array( 'incompatible_contract', 'not_configured', 'auth_failed', 'timeout', 'network', 'rate_limited', 'partner_error', 'validation', 'hold_mode', 'internal', 'retention', 'conflict', 'not_allowed' );
		return in_array( $error_class, $known, true ) ? $error_class : 'internal';
	}

	/**
	 * Role recorded for the opt-in (no person, like E-145).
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
	 * @param string|null $value Candidate.
	 * @return string|null
	 */
	private static function uuid_or_null( ?string $value ): ?string {
		return is_string( $value ) && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $value ) ? $value : null;
	}
}
