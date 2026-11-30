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
 *
 * Nothing is read from partner tables, and no other connector's data is visible.
 */
final class QueryService {

	public const SCHEMA_VERSION = '1.0';
	public const QUERIES        = array( 'contract', 'grants', 'command' );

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
