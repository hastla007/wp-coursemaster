<?php
/**
 * Admin notice for a failed or blocked database update (R0-05 GM-167, R0-37 §4.5).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Admin;

use CourseCaptain\Infrastructure\Migration\MigrationRunner;
use CourseCaptain\Storage\Migrator;

defined( 'ABSPATH' ) || exit;

/**
 * Exactly one notice in the bundled admin notices (GM-140), however many
 * steps failed. A schema newer than the code (E-90) adds an error notice
 * (maintenance, code below the compatibility mark) or an info notice
 * (compatible downgrade, normal operation). The text names only the step IDs; the database message
 * (table names, user, host) stays in the step log, Site Health and the CLI.
 * Only users with `manage_options` see it.
 */
final class MigrationNotice {

	public const CODE = 'ccap_migration_failed';

	/** Info notice: schema newer, code compatible (E-90). */
	public const CODE_NEWER_COMPATIBLE = 'ccap_schema_newer_compatible';

	/**
	 * Add the notice for the current request when the update failed.
	 *
	 * @param MigrationRunner $runner Migration runner.
	 * @return bool Whether a notice was added.
	 */
	public static function maybe_add( MigrationRunner $runner ): bool {
		if ( ! $runner instanceof Migrator || ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		$report  = $runner->report();
		$message = self::message( $report );
		if ( null === $message ) {
			return false;
		}
		if ( 'newer_compatible' === $report['state'] ) {
			Notices::add( self::CODE_NEWER_COMPATIBLE, 'info', $message );
		} else {
			Notices::add( self::CODE, 'error', $message );
		}
		return true;
	}

	/**
	 * Masked text for a migration report, or null when nothing to report.
	 *
	 * @param array<string, mixed> $report {@see Migrator::report()}.
	 * @return string|null
	 */
	public static function message( array $report ): ?string {
		$steps = array_map( static fn( $id ): string => (string) preg_replace( '/[^a-z0-9:_-]/', '', strtolower( (string) $id ) ), array_merge( (array) ( $report['poison'] ?? array() ), (array) ( $report['failed'] ?? array() ) ) );
		$steps = array_values( array_unique( array_filter( $steps ) ) );
		switch ( $report['state'] ?? '' ) {
			case 'newer':
				return sprintf(
					/* translators: 1: stored schema version, 2: schema version of the code */
					__( 'Course Captain is in maintenance mode: the database schema (%1$s) belongs to a newer plugin version, and this version (schema %2$s) cannot work with it. Changes are paused. Install the newer plugin version again or restore database and files together.', 'course-captain' ),
					self::version( $report['stored_version'] ?? '' ),
					self::version( $report['code_version'] ?? '' )
				);
			case 'newer_compatible':
				return sprintf(
					/* translators: 1: stored schema version, 2: schema version of the code */
					__( 'The database schema (%1$s) is newer than this plugin version (schema %2$s), which can still work with it. Course Captain runs normally; install the newer plugin version again when possible.', 'course-captain' ),
					self::version( $report['stored_version'] ?? '' ),
					self::version( $report['code_version'] ?? '' )
				);
			case 'blocked':
			case 'failed':
				return sprintf(
					/* translators: %s: step IDs, e.g. "core:0002_seat" */
					__( 'The database update failed (step %s). Course Captain keeps the data unchanged and retries later. Details are in Tools > Site Health or with "wp course-captain migrate --status".', 'course-captain' ),
					array() === $steps ? '-' : implode( ', ', $steps )
				);
		}
		return null;
	}

	/**
	 * Semver part of a stored schema version, without the definition hash.
	 *
	 * @param mixed $value Stored or code version.
	 * @return string
	 */
	private static function version( mixed $value ): string {
		$version = \CourseCaptain\Storage\Schema::semver_of( is_string( $value ) ? $value : '' );
		return '' === $version ? '-' : $version;
	}
}
