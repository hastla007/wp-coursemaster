<?php
/**
 * Backfill: legacy network user meta into per-site user options (E-369, MS-R-05).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Storage;

use CourseCaptain\Kernel\UninstallManifest;

defined( 'ABSPATH' ) || exit;

/**
 * Before E-369 the admin notice state (`ccap_notice_state`) and the list of
 * certificates with a public holder name (`ccap_certificate_name_public`)
 * were network-wide user meta. They are now user options of the site
 * (`<blog prefix>course_captain_notice_state`,
 * `<blog prefix>course_captain_certificate_name_public`).
 *
 * The step runs per site (R0-37 §4.4, cursor on `usermeta.umeta_id`):
 *
 * - Single site: the legacy row is **moved** (copied into the site option
 *   unless the new code already wrote one, then deleted).
 * - Multisite: the legacy row is **copied** into the option of the current
 *   site for users of this site (role on the site); it stays for the other
 *   sites, whose own run copies it, and is deleted on uninstall once every
 *   site agreed (MS-R-13, {@see UninstallManifest::USER_META}).
 *
 * Natural idempotency (I-M4): a legacy row is pending only while it exists
 * (single site) or while the user of this site has no site option yet
 * (multisite). A value the new code wrote in the meantime always wins
 * (dual write, R0-37 §3.3); of duplicate legacy rows the newest is copied.
 */
final class UserOptionSiteScopeBackfill implements ForeignTableBackfill {

	public const ID = 'core:0006_user_option_site_scope';

	/**
	 * Prefix of the new user option names (SR-1 `user.<name>`).
	 */
	public const TARGET_PREFIX = 'course_captain_';

	/**
	 * Length of the legacy prefix `ccap_` plus one (SQL `SUBSTRING` start).
	 */
	private const LEGACY_CUT = 6;

	/**
	 * Constructor.
	 *
	 * @param \wpdb|null $wpdb Database handle (default: the global one, current site).
	 */
	public function __construct( private ?\wpdb $wpdb = null ) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * {@inheritDoc}
	 */
	public function module(): string {
		return 'core';
	}

	/**
	 * {@inheritDoc} WordPress core table, see {@see self::source_table()}.
	 */
	public function table(): string {
		return 'usermeta';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Database $db Database.
	 */
	public function source_table( Database $db ): string {
		return $this->handle()->usermeta;
	}

	/**
	 * {@inheritDoc}
	 */
	public function key_column(): string {
		return 'umeta_id';
	}

	/**
	 * New option name of a legacy key (`ccap_x` → `course_captain_x`).
	 *
	 * @param string $legacy Legacy key.
	 * @return string
	 */
	public static function target_name( string $legacy ): string {
		return self::TARGET_PREFIX . substr( $legacy, self::LEGACY_CUT - 1 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function pending_where(): string {
		$table = $this->handle()->usermeta;
		$where = 'meta_key IN (' . self::legacy_list() . ')';
		if ( ! is_multisite() ) {
			return $where;
		}
		$prefix = esc_sql( $this->handle()->get_blog_prefix() );
		return $where
			. " AND EXISTS (SELECT 1 FROM `{$table}` ccap_cap WHERE ccap_cap.user_id = `{$table}`.user_id AND ccap_cap.meta_key = '{$prefix}capabilities')"
			. " AND NOT EXISTS (SELECT 1 FROM `{$table}` ccap_new WHERE ccap_new.user_id = `{$table}`.user_id AND ccap_new.meta_key = CONCAT('{$prefix}" . self::TARGET_PREFIX . "', SUBSTRING(`{$table}`.meta_key, " . self::LEGACY_CUT . ')))';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Database $db  Database.
	 * @param array    $ids Legacy `umeta_id`s.
	 * @phpstan-param list<int> $ids
	 */
	public function apply( Database $db, array $ids ): int {
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( array() === $ids ) {
			return 0;
		}
		$table  = $this->handle()->usermeta;
		$prefix = esc_sql( $this->handle()->get_blog_prefix() );
		$list   = implode( ',', $ids );
		$where  = 'umeta_id IN (' . $list . ') AND ' . $this->pending_where();
		$users  = array_map( 'intval', array_column( $db->rows( "SELECT DISTINCT user_id FROM `{$table}` WHERE {$where}" ), 'user_id' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integer list, core table, constant predicate.
		$target = "CONCAT('{$prefix}" . self::TARGET_PREFIX . "', SUBSTRING(o.meta_key, " . self::LEGACY_CUT . '))';
		$insert = "INSERT INTO `{$table}` (user_id, meta_key, meta_value) SELECT o.user_id, {$target}, o.meta_value FROM `{$table}` o"
			. ' WHERE o.umeta_id IN (' . $list . ') AND o.meta_key IN (' . self::legacy_list() . ')'
			. " AND o.umeta_id = (SELECT MAX(d.umeta_id) FROM `{$table}` d WHERE d.user_id = o.user_id AND d.meta_key = o.meta_key)"
			. " AND NOT EXISTS (SELECT 1 FROM `{$table}` n WHERE n.user_id = o.user_id AND n.meta_key = {$target})"
			. ( is_multisite() ? " AND EXISTS (SELECT 1 FROM `{$table}` c WHERE c.user_id = o.user_id AND c.meta_key = '{$prefix}capabilities')" : '' );
		$copied = $db->execute( $insert );
		if ( ! is_multisite() ) {
			$db->execute( "DELETE FROM `{$table}` WHERE umeta_id IN ({$list}) AND meta_key IN (" . self::legacy_list() . ')' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integer list, core table, constants.
		}
		foreach ( array_unique( $users ) as $user ) {
			$db->after_commit( static fn() => wp_cache_delete( $user, 'user_meta' ) );
		}
		return $copied;
	}

	/**
	 * {@inheritDoc}
	 */
	public function checksum(): string {
		return sha1( self::ID . '|' . implode( ',', UninstallManifest::USER_META ) . '|' . self::TARGET_PREFIX . '|single:move|multi:copy-members' );
	}

	/**
	 * Quoted legacy key list for SQL.
	 *
	 * @return string
	 */
	private static function legacy_list(): string {
		return "'" . implode( "','", array_map( 'esc_sql', UninstallManifest::USER_META ) ) . "'";
	}

	/**
	 * Database handle.
	 *
	 * @return \wpdb
	 */
	private function handle(): \wpdb {
		if ( null === $this->wpdb ) {
			global $wpdb;
			return $wpdb;
		}
		return $this->wpdb;
	}
}
