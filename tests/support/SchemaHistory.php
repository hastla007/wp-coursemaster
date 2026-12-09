<?php
/**
 * Released core schema versions and their additive deltas (R3-11 upgrade matrix).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Support;

use CourseCaptain\Storage\Database;
use CourseCaptain\Storage\Migrator;
use CourseCaptain\Storage\Schema;

/**
 * Every released schema version with what it added on top of the previous
 * one (taken from the history of `src/Storage/Schema.php`: 1.1.0 = R2-01
 * notes, a176d6c; 1.2.0 = R3-01 connector contract, 625a9c6; 1.3.0 = SET-CC-08 certificate
 * number scheme, P2; 1.4.0 = plain keys only, PB-RV3-09/-10/-11). The current
 * schema minus the newer deltas is exactly the structure the older release
 * left behind, so the tests can rewind a fresh installation to any released
 * version and upgrade it with the current code.
 *
 * Raising `Schema::VERSION` without a new entry here fails
 * UM-001 in `tests/unit/ContractBumpMatrixTest.php` (the matrix must grow with the schema).
 */
final class SchemaHistory {

	/**
	 * Version => delta of that release and the compatibility mark it stores.
	 *
	 * @var array<string, array{tables: list<string>, columns: array<string, list<string>>, keys: array<string, list<string>>, compat_min: string}>
	 */
	public const RELEASES = array(
		'1.0.0' => array(
			'tables'     => array(),
			'columns'    => array(),
			'keys'       => array(),
			'compat_min' => '1.0.0',
		),
		'1.1.0' => array(
			'tables'     => array( 'ccap_note' ),
			'columns'    => array(),
			'keys'       => array(),
			'compat_min' => '1.0.0',
		),
		'1.2.0' => array(
			'tables'     => array( 'ccap_integration' ),
			'columns'    => array( 'ccap_inbox_event' => array( 'causation_id', 'object_ref', 'object_version', 'error_class', 'result' ) ),
			'keys'       => array( 'ccap_inbox_event' => array( 'connector_object', 'connector_received' ) ),
			'compat_min' => '1.0.0',
		),
		'1.3.0' => array(
			'tables'     => array( 'ccap_counter', 'ccap_certificate_number' ),
			'columns'    => array(),
			'keys'       => array(),
			'compat_min' => '1.0.0',
		),
		'1.4.0' => array(
			'tables'     => array(),
			'columns'    => array(),
			'keys'       => array(
				'ccap_notification'    => array( 'event_type', 'type_recipient_ref' ),
				'ccap_outbox_delivery' => array( 'subscriber_status' ),
			),
			'compat_min' => '1.0.0',
		),
	);

	/**
	 * Released versions, oldest first.
	 *
	 * @return list<string>
	 */
	public static function versions(): array {
		return array_keys( self::RELEASES );
	}

	/**
	 * Newest released version (must equal `Schema::VERSION`).
	 *
	 * @return string
	 */
	public static function latest(): string {
		return (string) array_key_last( self::RELEASES );
	}

	/**
	 * Tables the given release has (all current tables minus newer deltas).
	 *
	 * @param string $version Released version.
	 * @return list<string>
	 */
	public static function tables_of( string $version ): array {
		$newer = array();
		foreach ( self::RELEASES as $release => $delta ) {
			if ( version_compare( $release, $version, '>' ) ) {
				$newer = array_merge( $newer, $delta['tables'] );
			}
		}
		return array_values( array_diff( Schema::table_names(), $newer ) );
	}

	/**
	 * Bring the installed current schema back to the structure of an older
	 * release and store the options that release leaves behind.
	 *
	 * @param string $version Released version.
	 * @return void
	 */
	public static function rewind_to( string $version ): void {
		self::rewind_structure( $version );
		self::mark( $version );
	}

	/**
	 * Structure only (newest delta first): drop newer keys, columns and tables.
	 *
	 * @param string $version Released version.
	 * @return void
	 */
	public static function rewind_structure( string $version ): void {
		$db       = Database::current();
		$existing = array_map( 'strval', (array) $db->wpdb()->get_col( 'SHOW TABLES' ) );
		foreach ( array_reverse( self::RELEASES, true ) as $release => $delta ) {
			if ( version_compare( (string) $release, $version, '<=' ) ) {
				break;
			}
			// Key-only deltas (1.4.0) have no column entry for their table.
			foreach ( $delta['columns'] + array_fill_keys( array_keys( $delta['keys'] ), array() ) as $table => $columns ) {
				if ( ! in_array( $db->table( $table ), $existing, true ) ) {
					continue;
				}
				$present = array_map( 'strval', (array) $db->wpdb()->get_col( 'SHOW COLUMNS FROM `' . $db->table( $table ) . '`' ) );
				$indexes = array_map( 'strval', (array) $db->wpdb()->get_col( 'SHOW INDEX FROM `' . $db->table( $table ) . '`', 2 ) );
				$parts   = array();
				foreach ( $delta['keys'][ $table ] ?? array() as $key ) {
					if ( in_array( $key, $indexes, true ) ) {
						$parts[] = "DROP KEY `{$key}`";
					}
				}
				foreach ( $columns as $column ) {
					if ( in_array( $column, $present, true ) ) {
						$parts[] = "DROP COLUMN `{$column}`";
					}
				}
				if ( array() !== $parts ) {
					$db->execute( 'ALTER TABLE `' . $db->table( $table ) . '` ' . implode( ', ', array_unique( $parts ) ) );
				}
			}
			foreach ( $delta['tables'] as $table ) {
				$db->execute( 'DROP TABLE IF EXISTS `' . $db->table( $table ) . '`' );
			}
		}
	}

	/**
	 * Emulate the upgrade done by an older release: apply only its own
	 * additive delta (from the current definitions) and store its options.
	 *
	 * @param string $version Released version.
	 * @return void
	 */
	public static function apply( string $version ): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$db     = Database::current();
		$delta  = self::RELEASES[ $version ];
		$tables = array_unique( array_merge( $delta['tables'], array_keys( $delta['columns'] ), array_keys( $delta['keys'] ) ) );
		foreach ( $tables as $table ) {
			dbDelta( Schema::create_statement( $table, $db->wpdb()->prefix, $db->wpdb()->get_charset_collate() ) );
		}
		self::mark( $version );
	}

	/**
	 * Options an installation of the release leaves behind: its version
	 * value, its compatibility mark and no fingerprint of the current code.
	 *
	 * @param string $version Released version.
	 * @return void
	 */
	public static function mark( string $version ): void {
		update_option( Migrator::DB_VERSION, $version . '+000000000000', true );
		update_option( Migrator::COMPAT_MIN, self::RELEASES[ $version ]['compat_min'], true );
		update_option( Migrator::FINGERPRINT, 'release-' . $version, true );
	}
}
