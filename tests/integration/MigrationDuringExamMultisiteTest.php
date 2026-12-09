<?php
/**
 * FU-PB-02 multisite: the auto-update deferral (E-174) sees strict
 * attempts on every site where the plugin is active.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Exam\AutoUpdateDeferral;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Storage\Database;

/**
 * Runs only with WP_TESTS_MULTISITE=1.
 *
 * @group R1-40
 * @group FU-PB-02
 * @group ms-required
 */
final class MigrationDuringExamMultisiteTest extends SchemaTestCase {

	/**
	 * MIG-027 (network): WordPress runs the updater once per network; a
	 * strict attempt on another site with the plugin active defers the
	 * auto-update, a site without the plugin does not count.
	 *
	 * @group MIG-027
	 * @group E-174
	 */
	public function test_MIG_027_strict_attempt_on_other_site_defers(): void {
		global $wpdb;
		$base  = plugin_basename( COURSE_CAPTAIN_FILE );
		$item  = (object) array( 'plugin' => $base );
		$site2 = (int) self::factory()->blog->create();
		Plugin::activate( false );

		switch_to_blog( $site2 );
		try {
			self::reset_schema();
			Plugin::activate( false );
			update_option( 'active_plugins', array( $base ) );
			$db = Database::current();
			$db->execute( 'SET FOREIGN_KEY_CHECKS = 0' );
			$db->insert(
				'ccap_exam_session',
				array(
					'uid'           => $db->uuid(),
					'user_id'       => 1,
					'course_id'     => 1,
					'rule_id'       => 1,
					'mode'          => 'exam',
					'form_key'      => 'f',
					'start_token'   => $db->uuid(),
					'snapshot'      => '{"timing":{"timer_mode":"strict"}}',
					'snapshot_hash' => 'sha256:' . str_repeat( '0', 64 ),
					'started_at'    => $db->now(),
				)
			);
			$db->execute( 'SET FOREIGN_KEY_CHECKS = 1' );
		} finally {
			restore_current_blog();
		}

		try {
			self::assertFalse( AutoUpdateDeferral::filter( true, $item, $base, 1900000000 ), 'strict attempt on site 2' );
			switch_to_blog( $site2 );
			update_option( 'active_plugins', array() );
			restore_current_blog();
			self::assertTrue( AutoUpdateDeferral::filter( true, $item, $base, 1900000060 ), 'plugin not active on site 2' );
		} finally {
			delete_option( AutoUpdateDeferral::OPTION );
			switch_to_blog( $site2 );
			self::reset_schema();
			restore_current_blog();
			wp_delete_site( $site2 );
			$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}
}
