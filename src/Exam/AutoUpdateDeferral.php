<?php
/**
 * Defer WordPress auto-updates during strict exams (E-174, R0-37 §2.1 T-2).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Exam;

use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * `auto_update_plugin`: while an attempt in `strict` timer mode is running,
 * WordPress does not auto-update Course Captain. The deferral starts with
 * the first auto-update WordPress would run and lasts at most 24 h
 * (option `course_captain_auto_update_deferred_since`); after that the
 * update runs even with running attempts. Without running `strict`
 * attempts the clock is reset. Manual updates never pass this filter.
 * Only an auto-update WordPress would really run (`$update === true`) is
 * deferred, so the plugin list keeps showing the site owner's choice.
 */
final class AutoUpdateDeferral {

	/** Start of the current deferral (Unix time, not autoloaded). */
	public const OPTION = 'course_captain_auto_update_deferred_since';

	/** E-174: longest deferral. */
	public const MAX_SECONDS = 86400;

	/**
	 * Filter callback.
	 *
	 * @param mixed  $update   Whether to update (bool or null).
	 * @param mixed  $item     Update offer (`plugin` = basename).
	 * @param string $basename Basename of this plugin.
	 * @param int    $now      Unix time.
	 * @return mixed
	 */
	public static function filter( $update, $item, string $basename, int $now ) {
		if ( true !== $update || ! is_object( $item ) || ( $item->plugin ?? null ) !== $basename ) {
			return $update;
		}
		if ( ! self::strict_running( $basename ) ) {
			delete_option( self::OPTION );
			return $update;
		}
		$since = get_option( self::OPTION, null );
		if ( ! is_numeric( $since ) ) {
			update_option( self::OPTION, $now, false );
			return false;
		}
		return $now - (int) $since >= self::MAX_SECONDS ? $update : false;
	}

	/**
	 * Whether a `strict` attempt runs on this site or, in a network, on any
	 * other site where this plugin is active (the updater runs once per
	 * network).
	 *
	 * @param string $basename Basename of this plugin.
	 * @return bool
	 */
	private static function strict_running( string $basename ): bool {
		if ( self::strict_running_here() ) {
			return true;
		}
		if ( ! is_multisite() ) {
			return false;
		}
		$current = get_current_blog_id();
		foreach ( get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) as $site ) {
			if ( $current === (int) $site || ! in_array( $basename, (array) get_blog_option( (int) $site, 'active_plugins', array() ), true ) ) {
				continue;
			}
			switch_to_blog( (int) $site );
			try {
				$running = self::strict_running_here();
			} finally {
				restore_current_blog();
			}
			if ( $running ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Check of the current site; tables missing or the database busy never
	 * block an update. The result depends on the site switched to.
	 *
	 * @phpstan-impure
	 * @return bool
	 */
	private static function strict_running_here(): bool {
		try {
			return ExamSessions::current()->strict_running();
		} catch ( Throwable $e ) {
			unset( $e );
			return false;
		}
	}

	/**
	 * Reset the clock after an update of this plugin (T-2).
	 *
	 * @return void
	 */
	public static function reset(): void {
		delete_option( self::OPTION );
	}
}
