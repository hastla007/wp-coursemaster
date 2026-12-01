<?php
/**
 * E-369 (MS-R-05, MS-008): notice state and public holder name are user
 * options per site; legacy network user meta is moved by a backfill.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Admin\Notices;
use CourseCaptain\Certificate\CertificateService;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Storage\Database;
use CourseCaptain\Storage\Migrator;
use CourseCaptain\Storage\MigrationTrigger;
use CourseCaptain\Storage\UserOptionSiteScopeBackfill;

/**
 * Real tables; the multisite cases run with WP_TESTS_MULTISITE=1.
 *
 * @group E-369
 * @group MS-R-05
 */
final class UserOptionSiteScopeTest extends SchemaTestCase {

	/**
	 * Users whose meta rows the test removes again (DDL commits them).
	 *
	 * @var list<int>
	 */
	private array $users = array();

	/**
	 * Remove the committed meta rows of the test users.
	 */
	public function tear_down(): void {
		global $wpdb;
		foreach ( $this->users as $user ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM `{$wpdb->usermeta}` WHERE user_id = %d AND (meta_key LIKE %s OR meta_key LIKE %s)", $user, '%ccap\\_%', '%course\\_captain\\_%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			wp_cache_delete( $user, 'user_meta' );
		}
		Notices::reset();
		parent::tear_down();
	}

	/**
	 * New user.
	 *
	 * @return int
	 */
	private function user(): int {
		$user          = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->users[] = $user;
		return $user;
	}

	/**
	 * Raw legacy rows of a user.
	 *
	 * @param int $user User.
	 * @return list<string>
	 */
	private static function legacy_keys( int $user ): array {
		global $wpdb;
		return array_values( array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT meta_key FROM `{$wpdb->usermeta}` WHERE user_id = %d AND meta_key IN ('ccap_notice_state', 'ccap_certificate_name_public') ORDER BY meta_key", $user ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Pending rows of the step for the given users on the current site.
	 *
	 * @param UserOptionSiteScopeBackfill $step  Step.
	 * @param array                       $users Users.
	 * @phpstan-param list<int> $users
	 * @return int
	 */
	private static function pending( UserOptionSiteScopeBackfill $step, array $users ): int {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$wpdb->usermeta}` WHERE user_id IN (" . implode( ',', array_map( 'intval', $users ) ) . ') AND ' . $step->pending_where() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Integer list, constant condition.
	}

	/**
	 * Legacy `umeta_id`s of the given users.
	 *
	 * @param array $users Users.
	 * @phpstan-param list<int> $users
	 * @return list<int>
	 */
	private static function legacy_ids( array $users ): array {
		global $wpdb;
		return array_values( array_map( 'intval', (array) $wpdb->get_col( "SELECT umeta_id FROM `{$wpdb->usermeta}` WHERE user_id IN (" . implode( ',', array_map( 'intval', $users ) ) . ") AND meta_key IN ('ccap_notice_state', 'ccap_certificate_name_public') ORDER BY umeta_id" ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Integer list.
	}

	/**
	 * Single site: the activation's migration moves the legacy network meta
	 * into the site options; a value the new code already wrote wins; the
	 * legacy rows are gone; the step is done and idempotent.
	 *
	 * @group ms-excluded
	 */
	public function test_E_369_backfill_moves_legacy_meta_on_single_site(): void {
		$a = $this->user();
		$b = $this->user();
		add_user_meta( $a, 'ccap_notice_state', array( 'old_notice' => 'dismissed' ) );
		add_user_meta( $a, 'ccap_certificate_name_public', array( 'uid-1', 'uid-2' ) );
		add_user_meta( $b, 'ccap_notice_state', array( 'legacy' => 'dismissed' ) );
		update_user_option( $b, Notices::META, array( 'fresh' => 'dismissed' ) );

		Plugin::activate( false );
		wp_cache_delete( $a, 'user_meta' );
		wp_cache_delete( $b, 'user_meta' );

		$step = new UserOptionSiteScopeBackfill();
		self::assertContains( UserOptionSiteScopeBackfill::ID, array_map( static fn( $s ): string => $s->id(), Migrator::core_backfills() ) );
		self::assertSame( 'done', (string) Database::current()->scalar( Database::current()->prepare( 'SELECT status FROM `' . Database::current()->table( 'ccap_migration_step' ) . '` WHERE step_id = %s', UserOptionSiteScopeBackfill::ID ) ) );
		self::assertSame( array( 'old_notice' => 'dismissed' ), get_user_option( Notices::META, $a ) );
		self::assertSame( array( 'uid-1', 'uid-2' ), get_user_option( CertificateService::NAME_META, $a ) );
		self::assertSame( array( 'fresh' => 'dismissed' ), get_user_option( Notices::META, $b ), 'dual write wins over the legacy value' );
		self::assertSame( array(), self::legacy_keys( $a ), 'single site: moved, not copied' );
		self::assertSame( array(), self::legacy_keys( $b ) );
		self::assertSame( 0, self::pending( $step, array( $a, $b ) ) );
		self::assertSame( 0, $step->apply( Database::current(), array( 1, 2, 3 ) ), 'idempotent' );

		// Second run of the step: a late legacy row (old code during W2) is moved again.
		add_user_meta( $a, 'ccap_notice_state', array( 'late' => 'dismissed' ) );
		self::assertSame( 1, self::pending( $step, array( $a ) ) );
		self::assertSame( 0, $step->apply( Database::current(), self::legacy_ids( array( $a ) ) ), 'existing site value is kept' );
		self::assertSame( array(), self::legacy_keys( $a ) );
		self::assertSame( array( 'old_notice' => 'dismissed' ), get_user_option( Notices::META, $a ) );
	}

	/**
	 * Multisite: a notice dismissed and a holder name made public on site 1
	 * are not visible on site 2 (and vice versa).
	 *
	 * @group ms-required
	 */
	public function test_E_369_values_set_on_site_1_are_not_visible_on_site_2(): void {
		global $wpdb;
		$user  = $this->user();
		$site2 = (int) self::factory()->blog->create();
		add_user_to_blog( $site2, $user, 'administrator' );
		try {
			Notices::add( 'ccap_probe', 'warning', 'Probe' );
			Notices::hide( $user, 'ccap_probe', true );
			update_user_option( $user, CertificateService::NAME_META, array( 'uid-site-1' ) );
			self::assertArrayNotHasKey( 'ccap_probe', Notices::visible( $user ), 'site 1: dismissed' );
			self::assertSame( array( 'uid-site-1' ), get_user_option( CertificateService::NAME_META, $user ) );
			$name_public = new \ReflectionMethod( CertificateService::class, 'name_public' );

			switch_to_blog( $site2 );
			try {
				wp_cache_delete( $user, 'user_meta' );
				self::assertFalse( get_user_option( Notices::META, $user ), 'site 2: no state of site 1' );
				self::assertArrayHasKey( 'ccap_probe', Notices::visible( $user ), 'site 2: still visible' );
				self::assertFalse( get_user_option( CertificateService::NAME_META, $user ), 'site 2: name not public' );
				update_option( 'course_captain_settings_certificates', array( 'holder_name_policy' => 'learner_opt_in' ) );
				self::assertFalse( $name_public->invoke( CertificateService::current(), $user, 'uid-site-1' ) );
				Notices::hide( $user, 'ccap_other', true );
				delete_option( 'course_captain_settings_certificates' );
			} finally {
				restore_current_blog();
			}

			wp_cache_delete( $user, 'user_meta' );
			self::assertArrayNotHasKey( 'ccap_other', (array) get_user_option( Notices::META, $user ), 'site 1: no state of site 2' );
			self::assertSame( array(), self::legacy_keys( $user ), 'no network user meta written' );
		} finally {
			wp_delete_site( $site2 );
			$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/**
	 * Multisite: each site's migration copies the legacy network meta into
	 * its own option for its users only; the legacy row stays for the
	 * other sites; a second run copies nothing.
	 *
	 * @group ms-required
	 */
	public function test_E_369_backfill_copies_legacy_meta_per_site(): void {
		global $wpdb;
		$member = $this->user();
		$other  = $this->user();
		$site2  = (int) self::factory()->blog->create();
		add_user_to_blog( $site2, $member, 'subscriber' );
		add_user_meta( $member, 'ccap_notice_state', array( 'legacy' => 'dismissed' ) );
		add_user_meta( $other, 'ccap_certificate_name_public', array( 'uid-x' ) );
		try {
			switch_to_blog( $site2 );
			try {
				self::reset_schema();
				$result = Migrator::for_current_site()->run( MigrationTrigger::CONTEXT_ADMIN );
				self::assertSame( 'done', $result['status'], (string) wp_json_encode( $result ) );
				self::assertSame( 'done', $result['backfill'][ UserOptionSiteScopeBackfill::ID ] ?? '' );
				wp_cache_delete( $member, 'user_meta' );
				wp_cache_delete( $other, 'user_meta' );
				self::assertSame( array( 'legacy' => 'dismissed' ), get_user_option( Notices::META, $member ), 'site 2 member: copied' );
				self::assertFalse( get_user_option( CertificateService::NAME_META, $other ), 'no copy for a user without role on site 2' );
				$step = new UserOptionSiteScopeBackfill();
				self::assertSame( 0, self::pending( $step, array( $member, $other ) ) );
				self::assertSame( 0, $step->apply( Database::current(), self::legacy_ids( array( $member, $other ) ) ), 'idempotent' );
				self::reset_schema();
			} finally {
				restore_current_blog();
			}
			self::assertSame( array( 'ccap_notice_state' ), self::legacy_keys( $member ), 'legacy row stays for the other sites' );

			Plugin::activate( false );
			wp_cache_delete( $member, 'user_meta' );
			wp_cache_delete( $other, 'user_meta' );
			self::assertSame( array( 'legacy' => 'dismissed' ), get_user_option( Notices::META, $member ), 'site 1: own copy' );
			self::assertSame( array( 'uid-x' ), get_user_option( CertificateService::NAME_META, $other ) );
			self::assertSame( '1', (string) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$wpdb->usermeta}` WHERE user_id = %d AND meta_key = %s", $member, $wpdb->get_blog_prefix( $site2 ) . Notices::META ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} finally {
			wp_delete_site( $site2 );
			$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}
}
