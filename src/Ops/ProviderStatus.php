<?php
/**
 * Suite provider status: one record per partner and connector with state,
 * contract versions, last accepted event, last inbound command and last
 * error with correlation ID (R0-34 §2.1, §2.5, §2.6, §3.2; R3-16).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Ops;

use CourseCaptain\Connector\ConnectorRegistry;
use CourseCaptain\Connector\FlowOwnership;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Rest\RestContract;
use CourseCaptain\Storage\Database;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * Same records on every access path – admin page, REST `GET /integrations`,
 * `GET /integrations/{connector}` and WP-CLI `integrations providers`
 * (INT-052, E-587). Rules:
 *
 * - Reading needs `ccap_view_system_status` (#22, E-255); the A-field
 *   `skipped` only appears for `ccap_manage_integrations` (#20).
 * - Only data the core stores itself: partner detection through documented
 *   version constants (`IntegrationStatus`), the connector status row
 *   (`ccap_integration`), the core's own delivery rows
 *   (`ccap_outbox_delivery`/`ccap_outbox_event`) and inbox rows
 *   (`ccap_inbox_event`). Never partner tables, options or logs (R0-34
 *   §2.6); `partner_reported` stays null until a partner publishes a
 *   documented status API.
 * - Never payloads, user references, error texts or source references:
 *   event type, event ID, command name, result code, error class/code,
 *   correlation ID and times only.
 */
final class ProviderStatus {

	public const SCHEMA_VERSION = '1.0';
	public const ROUTE          = '/integrations';
	public const ID_ROUTE       = '/integrations/(?P<connector>[a-z0-9][a-z0-9-]{0,47})';

	private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * REST routes (R0-34 §2.6 delta to R0-19 §2.3; read-only).
	 *
	 * @return void
	 */
	public static function routes(): void {
		register_rest_route(
			RestContract::NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'rest_list' ),
				'permission_callback' => array( Monitor::class, 'can_view_status' ),
				'args'                => array(
					'filter' => array(
						'type'     => 'string',
						'enum'     => array( 'detected', 'all' ),
						'required' => false,
					),
				),
			)
		);
		register_rest_route(
			RestContract::NAMESPACE,
			self::ID_ROUTE,
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'rest_one' ),
				'permission_callback' => array( Monitor::class, 'can_view_status' ),
			)
		);
	}

	/**
	 * `GET /integrations`.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function rest_list( \WP_REST_Request $request ) {
		try {
			$items = self::all( Actor::current(), 'all' !== $request->get_param( 'filter' ) );
		} catch ( CourseException $e ) {
			return new \WP_Error( $e->error_code, $e->getMessage(), array( 'status' => $e->status ) );
		}
		return self::response(
			array(
				'schema_version'   => self::SCHEMA_VERSION,
				'contract_version' => ConnectorRegistry::contract_version(),
				'items'            => $items,
			)
		);
	}

	/**
	 * `GET /integrations/{connector}`.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function rest_one( \WP_REST_Request $request ) {
		try {
			$record = self::one( Actor::current(), (string) $request->get_param( 'connector' ) );
		} catch ( CourseException $e ) {
			return new \WP_Error( $e->error_code, $e->getMessage(), array( 'status' => $e->status ) );
		}
		return self::response( $record );
	}

	/**
	 * Provider records of all known partners and registered connectors.
	 *
	 * @param Actor $actor         Viewer (#22; CLI allowed).
	 * @param bool  $detected_only Hide partners that are not installed (E-256).
	 * @return list<array<string, mixed>>
	 * @throws CourseException `ccap_forbidden`.
	 */
	public static function all( Actor $actor, bool $detected_only = true ): array {
		self::assert_view( $actor );
		$manage = self::can_manage( $actor );
		$out    = array();
		foreach ( IntegrationStatus::all( $actor, $detected_only ) as $record ) {
			$out[] = self::record( $record, $manage );
		}
		return $out;
	}

	/**
	 * Provider record of one partner or connector.
	 *
	 * @param Actor  $actor Viewer (#22; CLI allowed).
	 * @param string $id    Provider ID.
	 * @return array<string, mixed>
	 * @throws CourseException `ccap_forbidden`, `ccap_not_found`.
	 */
	public static function one( Actor $actor, string $id ): array {
		self::assert_view( $actor );
		foreach ( IntegrationStatus::all( $actor, false ) as $record ) {
			if ( $record['provider_id'] === $id ) {
				return self::record( $record, self::can_manage( $actor ) );
			}
		}
		throw new CourseException( 'ccap_not_found', 'Unknown integration.', 404 );
	}

	/**
	 * Normalised provider record (schema `ProviderStatus` 1.0).
	 *
	 * @param array<string, mixed> $record Record from {@see IntegrationStatus::all()}.
	 * @param bool                 $manage Viewer has #20.
	 * @return array<string, mixed>
	 */
	private static function record( array $record, bool $manage ): array {
		$id        = (string) $record['provider_id'];
		$partner   = (array) ( $record['partner'] ?? array() );
		$connector = isset( $record['connector'] ) && is_array( $record['connector'] ) ? $record['connector'] : null;
		$failure   = isset( $record['last_failure'] ) && is_array( $record['last_failure'] ) ? $record['last_failure'] : null;
		$health    = isset( $record['health'] ) && is_array( $record['health'] ) ? $record['health'] : null;
		$texts     = IntegrationStatus::texts( $record );
		$out       = array(
			'schema_version'      => self::SCHEMA_VERSION,
			'provider_id'         => $id,
			'label'               => (string) $record['label'],
			'kind'                => (string) $record['kind'],
			'state'               => (string) $record['state'],
			'state_reason'        => (string) $record['state_reason'],
			'state_label'         => $texts['badge'],
			'state_since'         => $record['state_since'] ?? null,
			'checked_at'          => $record['checked_at'] ?? null,
			'contract'            => array(
				'course'          => (string) ( $record['course']['contract_version'] ?? ConnectorRegistry::contract_version() ),
				'connector_range' => null === $connector ? null : (string) $connector['contract_range'],
				'partner'         => $partner['contract_version'] ?? null,
				'partner_version' => $partner['version'] ?? null,
				'required'        => '' === (string) ( $partner['required'] ?? '' ) ? null : (string) $partner['required'],
				'compatible'      => ! in_array( (string) $record['state'], array( 'not_installed', 'inactive', 'active_incompatible' ), true ),
			),
			'connector'           => null === $connector ? null : array(
				'version'      => $connector['version'],
				'capabilities' => array_values( (array) $connector['capabilities'] ),
			),
			'opt_in'              => isset( $record['opt_in'] ) && is_array( $record['opt_in'] ) ? $record['opt_in'] : null,
			'paused'              => isset( $record['paused'] ) && is_array( $record['paused'] ) ? array_intersect_key( $record['paused'], array_flip( array( 'since', 'by_role' ) ) ) : null,
			'last_accepted_event' => null === $connector ? null : self::last_delivery( $id ),
			'last_inbound'        => null === $connector ? null : self::last_inbound( $id ),
			'last_error'          => null === $failure ? null : array(
				'at'             => $failure['at'] ?? null,
				'error_class'    => $failure['error_class'] ?? null,
				'error_code'     => $failure['error_code'] ?? null,
				'error_id'       => $failure['ref'] ?? null,
				'correlation_id' => $failure['correlation_id'] ?? null,
			),
			'queue'               => null === $health ? null : array(
				'pending'      => (int) ( $health['pending'] ?? 0 ),
				'retry_wait'   => (int) ( $health['retry_wait'] ?? 0 ),
				'dead_letters' => (int) ( $health['dead_letters'] ?? 0 ),
			),
			'privacy'             => array( 'class' => (string) ( $record['privacy']['class'] ?? 'IK-0' ) ),
			'partner_reported'    => null,
			// R3-17 (R0-34 `ownership_claims`, E-645): declared, accepted and effective flow takeovers.
			'ownership_claims'    => null === $connector ? null : FlowOwnership::claims( ConnectorRegistry::instance(), $id ),
		);
		if ( $manage && null !== $connector ) {
			$out['skipped'] = self::skipped( $id );
		}
		return $out;
	}

	/**
	 * Last event the connector accepted (delivery `delivered`), metadata only.
	 *
	 * @param string $id Connector ID.
	 * @return array{at: string|null, event_type: string, event_id: string, schema_version: string, correlation_id: string|null}|null
	 */
	private static function last_delivery( string $id ): ?array {
		try {
			$db  = Database::current();
			$row = $db->row( $db->prepare( 'SELECT d.delivered_at, e.event_type, e.event_uuid, e.schema_version, e.correlation_id FROM `' . $db->table( 'ccap_outbox_delivery' ) . '` d JOIN `' . $db->table( 'ccap_outbox_event' ) . "` e ON e.event_uuid = d.event_uuid WHERE d.subscriber_id = %s AND d.status = 'delivered' ORDER BY d.delivered_at DESC, d.id DESC LIMIT 1", ConnectorRegistry::SUBSCRIBER_PREFIX . $id ) );
		} catch ( Throwable $e ) {
			unset( $e );
			return null;
		}
		if ( null === $row ) {
			return null;
		}
		return array(
			'at'             => self::rfc( $row['delivered_at'] ?? null ),
			'event_type'     => (string) $row['event_type'],
			'event_id'       => (string) $row['event_uuid'],
			'schema_version' => (string) $row['schema_version'],
			'correlation_id' => self::uuid( $row['correlation_id'] ?? null ),
		);
	}

	/**
	 * Last command the core accepted from the connector (inbox `processed`), metadata only.
	 *
	 * @param string $id Connector ID.
	 * @return array{at: string|null, command: string, schema_version: string, result: string|null, correlation_id: string|null}|null
	 */
	private static function last_inbound( string $id ): ?array {
		try {
			$db  = Database::current();
			$row = $db->row( $db->prepare( 'SELECT event_type, contract_version, received_at, correlation_id, result FROM `' . $db->table( 'ccap_inbox_event' ) . "` WHERE connector_id = %s AND status = 'processed' ORDER BY received_at DESC, id DESC LIMIT 1", $id ) );
		} catch ( Throwable $e ) {
			unset( $e );
			return null;
		}
		if ( null === $row ) {
			return null;
		}
		$result = json_decode( (string) ( $row['result'] ?? '' ), true );
		$code   = is_array( $result ) && is_string( $result['code'] ?? null ) && 1 === preg_match( '/^[a-z_]{1,32}$/', $result['code'] ) ? $result['code'] : null;
		return array(
			'at'             => self::rfc( $row['received_at'] ?? null ),
			'command'        => (string) $row['event_type'],
			'schema_version' => (string) $row['contract_version'],
			'result'         => $code,
			'correlation_id' => self::uuid( $row['correlation_id'] ?? null ),
		);
	}

	/**
	 * Skipped deliveries of the last 30 days by reason (A-field, #20).
	 *
	 * @param string $id Connector ID.
	 * @return array{count_30d: int, by_reason: array<string, int>}
	 */
	private static function skipped( string $id ): array {
		$out = array(
			'count_30d' => 0,
			'by_reason' => array(),
		);
		try {
			$db   = Database::current();
			$rows = $db->rows( $db->prepare( 'SELECT skip_reason, COUNT(*) AS n FROM `' . $db->table( 'ccap_outbox_delivery' ) . "` WHERE subscriber_id = %s AND status = 'skipped' AND created_at >= %s GROUP BY skip_reason ORDER BY skip_reason", ConnectorRegistry::SUBSCRIBER_PREFIX . $id, $db->now( -30 * DAY_IN_SECONDS ) ) );
		} catch ( Throwable $e ) {
			unset( $e );
			return $out;
		}
		foreach ( $rows as $row ) {
			$reason                      = 1 === preg_match( '/^[a-z_]{1,32}$/', (string) $row['skip_reason'] ) ? (string) $row['skip_reason'] : 'other';
			$out['by_reason'][ $reason ] = ( $out['by_reason'][ $reason ] ?? 0 ) + (int) $row['n'];
			$out['count_30d']           += (int) $row['n'];
		}
		return $out;
	}

	/**
	 * No-store response.
	 *
	 * @param array<string, mixed> $data Body.
	 * @return \WP_REST_Response
	 */
	private static function response( array $data ): \WP_REST_Response {
		$response = new \WP_REST_Response( $data );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}

	/**
	 * #22 (system actors pass; connector actors never).
	 *
	 * @param Actor $actor Viewer.
	 * @return void
	 * @throws CourseException `ccap_forbidden`.
	 */
	private static function assert_view( Actor $actor ): void {
		ConnectorRegistry::assert_cap( $actor, ConnectorRegistry::VIEW_CAP );
	}

	/**
	 * Whether the viewer may see A-fields (#20).
	 *
	 * @param Actor $actor Viewer.
	 * @return bool
	 */
	private static function can_manage( Actor $actor ): bool {
		return Actor::CONNECTOR !== $actor->type && ( $actor->is_system() || ( $actor->user_id > 0 && user_can( $actor->user_id, ConnectorRegistry::MANAGE_CAP ) ) );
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
	private static function uuid( $value ): ?string {
		return is_string( $value ) && 1 === preg_match( self::UUID, $value ) ? $value : null;
	}
}
