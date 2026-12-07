<?php
/**
 * Read queries of a connector (R0-19 §4.1 class L, R3-01).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Connector;

use Throwable;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Queries v1 (every answer carries `schema_version`):
 *
 * - `contract`: contract version, connector contract, supported command schema
 *   and commands; allowed after the handshake (also before the opt-in).
 * - `grants` (`source_reference`): grants of the connector's **own** source
 *   type and reference (`grant_uid`, `status`, `course_id`, `module_id`,
 *   `source_line`, `valid_from`, `valid_until`, `user_ref`) and, additive
 *   since R3-06 (E-687, feature `connectors.source_groups.v1`), the
 *   source-bound seat groups of that reference (`groups`: `group_uid`,
 *   `source_line`, `status`, `seats`, `occupied`, `owner_ref`, `valid_from`,
 *   `valid_until`, `source_revision`, `targets`); opt-in required.
 * - `command` (`idempotency_key`): state of an own command (`processing|
 *   processed|rejected|failed`, stored result or error code); opt-in required.
 * - `grant` (`grant_uid`, R3-07 follow-up, E-831, feature
 *   `connectors.grant_query.v1`): one grant by UID with the fields of the
 *   `grant.*` events 1.1 (`grant_uid`, `status`, `course_uid`, `course_id`,
 *   `module_id`, `scopes`, `valid_from`, `valid_until`, `source_type`,
 *   `source_revision`, `reason`, `user_ref`). Visible only to a connector
 *   that owns the grant's source type (then also `source_reference` and
 *   `source_line`) or that receives `grant.*` events right now (subscribed,
 *   enabled, privacy classes granted); everything else is `ccap_not_found`
 *   (no oracle); opt-in required.
 *
 * Nothing is read from partner tables, and no other connector's data is visible.
 */
final class QueryService {

	public const SCHEMA_VERSION = '1.0';
	public const QUERIES        = array( 'contract', 'grants', 'command', 'grant' );

	/**
	 * Constructor.
	 *
	 * @param ConnectorRegistry $registry Registry.
	 */
	public function __construct( private ConnectorRegistry $registry ) {
	}

	/**
	 * Run a query (never throws).
	 *
	 * @param string               $id    Connector ID.
	 * @param string               $query Query name.
	 * @param array<string, mixed> $args  Arguments.
	 * @return array<string, mixed>|WP_Error
	 */
	public function run( string $id, string $query, array $args ) {
		try {
			$connector = $this->registry->get( $id );
			if ( null === $connector ) {
				return self::error( 'ccap_not_found', 'Unknown connector.', 404 );
			}
			if ( ! in_array( $query, self::QUERIES, true ) ) {
				return self::error( 'ccap_validation_failed', 'Unknown query.', 422 );
			}
			$shake = $this->registry->handshake( $id );
			if ( ConnectorRegistry::ACTIVE_INCOMPATIBLE === $shake['state'] ) {
				return self::error( 'ccap_incompatible_contract', 'The connector contract range does not match this Course Captain version.', 409 );
			}
			if ( 'contract' === $query ) {
				return array(
					'schema_version'   => self::SCHEMA_VERSION,
					'contract_version' => ConnectorRegistry::contract_version(),
					'command_schema'   => CommandProcessor::SCHEMA_MAJOR . '.0',
					'commands'         => CommandProcessor::COMMANDS,
					'queries'          => self::QUERIES,
					'state'            => $shake['state'],
				);
			}
			if ( ! $this->registry->exchange_allowed( $id ) ) {
				return self::error( 'ccap_feature_unavailable', 'The connector is not enabled on this site.', 404 );
			}
			$db = \CourseCaptain\Storage\Database::current();
			if ( 'command' === $query ) {
				$key = is_string( $args['idempotency_key'] ?? null ) ? $args['idempotency_key'] : '';
				$row = $db->row( $db->prepare( 'SELECT event_id, event_type, status, result, error_class, last_error, correlation_id, attempts, received_at, processed_at FROM `' . $db->table( 'ccap_inbox_event' ) . '` WHERE connector_id = %s AND event_id = %s', $id, $key ) );
				if ( null === $row ) {
					return self::error( 'ccap_not_found', 'Unknown command.', 404 );
				}
				$result = json_decode( (string) $row['result'], true );
				return array(
					'schema_version'  => self::SCHEMA_VERSION,
					'idempotency_key' => $row['event_id'],
					'command'         => $row['event_type'],
					'status'          => $row['status'],
					'result'          => 'processed' === $row['status'] && is_array( $result ) ? $result : null,
					'error_code'      => '' === (string) $row['last_error'] ? null : $row['last_error'],
					'error_class'     => '' === (string) $row['error_class'] ? null : $row['error_class'],
					'correlation_id'  => $row['correlation_id'],
					'attempts'        => (int) $row['attempts'],
					'received_at'     => $row['received_at'],
					'processed_at'    => $row['processed_at'],
				);
			}
			if ( 'grant' === $query ) {
				return $this->grant( $db, $id, $connector, $args );
			}
			if ( ! $connector instanceof GrantSourceConnector ) {
				return self::error( 'ccap_source_not_allowed', 'The connector has no grant source capability.', 403 );
			}
			$type      = $this->registry->guard( $id, 'source_type', static fn(): string => $connector->grant_source_adapter()->source_type(), null );
			$reference = is_string( $args['source_reference'] ?? null ) ? $args['source_reference'] : '';
			if ( ! is_string( $type ) || '' === $reference ) {
				return self::error( 'ccap_validation_failed', 'source_reference is required.', 422 );
			}
			$rows = $db->rows( $db->prepare( 'SELECT uid, status, course_id, module_id, source_line, valid_from, valid_until, user_id FROM `' . $db->table( 'ccap_grant' ) . '` WHERE source_type = %s AND source_id = %s ORDER BY id', $type, $reference ) );
			return array(
				'schema_version' => self::SCHEMA_VERSION,
				'source_type'    => $type,
				'grants'         => array_map(
					static fn( array $r ): array => array(
						'grant_uid'   => $r['uid'],
						'status'      => $r['status'],
						'course_id'   => (int) $r['course_id'],
						'module_id'   => (int) $r['module_id'],
						'source_line' => $r['source_line'],
						'valid_from'  => $r['valid_from'],
						'valid_until' => $r['valid_until'],
						'user_ref'    => null === $r['user_id'] ? null : 'user:' . (int) $r['user_id'],
					),
					$rows
				),
				'groups'         => array_map(
					static fn( array $g ): array => array(
						'group_uid'       => $g['group_uid'],
						'source_line'     => substr( (string) $g['source_id'], strlen( $reference ) + 1 ),
						'status'          => $g['status'],
						'seats'           => $g['seats'],
						'occupied'        => $g['occupied'],
						'owner_ref'       => $g['owner_user_id'] > 0 ? 'user:' . $g['owner_user_id'] : null,
						'valid_from'      => $g['valid_from'],
						'valid_until'     => $g['valid_until'],
						'source_revision' => $g['source_revision'],
						'targets'         => $g['targets'],
					),
					\CourseCaptain\Access\GroupService::current()->find_by_reference( $type, $reference )
				),
			);
		} catch ( Throwable $e ) {
			unset( $e );
			return self::error( 'ccap_internal_error', 'The query could not be answered.', 500 );
		}
	}

	/**
	 * Query `grant`: one grant by UID, scoped to the asking connector (E-831).
	 *
	 * @param \CourseCaptain\Storage\Database $db        Database.
	 * @param string                          $id        Connector ID.
	 * @param Connector                       $connector Connector.
	 * @param array<string, mixed>            $args      Arguments (`grant_uid`).
	 * @return array<string, mixed>|WP_Error
	 */
	private function grant( \CourseCaptain\Storage\Database $db, string $id, Connector $connector, array $args ) {
		$uid = is_string( $args['grant_uid'] ?? null ) ? strtolower( $args['grant_uid'] ) : '';
		if ( 1 !== preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $uid ) ) {
			return self::error( 'ccap_validation_failed', 'grant_uid is required.', 422 );
		}
		$row = $db->row( $db->prepare( 'SELECT id, uid, status, course_id, module_id, scopes, source_type, source_id, source_line, source_revision, valid_from, valid_until, user_id FROM `' . $db->table( 'ccap_grant' ) . '` WHERE uid = %s', $uid ) );
		if ( null === $row ) {
			return self::error( 'ccap_not_found', 'Unknown grant.', 404 );
		}
		$own  = false;
		$caps = (array) $this->registry->guard( $id, 'capabilities', static fn(): array => $connector->capabilities(), array() );
		if ( $connector instanceof GrantSourceConnector && in_array( 'grant_source', $caps, true ) ) {
			$type = $this->registry->guard( $id, 'source_type', static fn(): string => $connector->grant_source_adapter()->source_type(), null );
			$own  = is_string( $type ) && $type === $row['source_type'];
		}
		$events = $own;
		foreach ( \CourseCaptain\Event\EventCatalog::types() as $type => $entry ) {
			if ( ! $events && str_starts_with( $type, 'grant.' ) && 'deliver' === $this->registry->delivery_decision( $id, $type, $entry['privacy_tags'] ) ) {
				$events = true;
			}
		}
		if ( ! $events ) {
			// Same answer as an unknown UID: no oracle for grants of other sources (IDOR).
			return self::error( 'ccap_not_found', 'Unknown grant.', 404 );
		}
		$reason = $db->scalar( $db->prepare( 'SELECT reason_code FROM `' . $db->table( 'ccap_grant_event' ) . '` WHERE grant_id = %d ORDER BY id DESC LIMIT 1', (int) $row['id'] ) );
		$grant  = array(
			'grant_uid'       => $row['uid'],
			'status'          => $row['status'],
			'course_uid'      => \CourseCaptain\Access\GrantService::course_uid( $db, (int) $row['course_id'] ),
			'course_id'       => (int) $row['course_id'],
			'module_id'       => (int) $row['module_id'],
			'scopes'          => $row['scopes'],
			'valid_from'      => $row['valid_from'],
			'valid_until'     => $row['valid_until'],
			'source_type'     => $row['source_type'],
			'source_revision' => (int) $row['source_revision'],
			'reason'          => \CourseCaptain\Access\GrantService::public_reason( $reason ),
			'user_ref'        => null === $row['user_id'] ? null : 'user:' . (int) $row['user_id'],
		);
		if ( $own ) {
			$grant['source_reference'] = $row['source_id'];
			$grant['source_line']      = $row['source_line'];
		}
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'grant'          => $grant,
		);
	}

	/**
	 * Error.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @param int    $status  Status.
	 * @return WP_Error
	 */
	private static function error( string $code, string $message, int $status ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
