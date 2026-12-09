<?php
/**
 * LT-CC-01: hidden admin pages have a page title (no `strip_tags( null )`).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Admin\CourseTeamScreen;
use CourseCaptain\Admin\MailTextsScreen;
use CourseCaptain\Admin\PreviewScreen;
use CourseCaptain\Admin\SetupWizard;
use CourseCaptain\Admin\SettingLocksScreen;
use CourseCaptain\Admin\SettingsBackup;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Policy\PolicyService;

/**
 * Runs the part of `wp-admin/admin.php` and `admin-header.php` that finds
 * the page title, for every page the plugin registers without a menu entry.
 *
 * @group LT-CC-01
 */
final class HiddenAdminPageTitleTest extends SchemaTestCase {

	/**
	 * Set up.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
	}

	/**
	 * Clean up.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		global $title, $plugin_page, $pagenow;
		unset( $_GET['page'] );
		$title       = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Admin globals of the request under test.
		$plugin_page = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$pagenow     = 'index.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/**
	 * Hidden pages and their expected titles.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function pages(): array {
		return array(
			'setup'         => array( SetupWizard::SLUG, 'Setup' ),
			'preview'       => array( PreviewScreen::SLUG, 'Preview as learner' ),
			'course team'   => array( CourseTeamScreen::SLUG, 'Course team' ),
			'mail texts'    => array( MailTextsScreen::SLUG, 'Mail texts' ),
			'setting locks' => array( SettingLocksScreen::SLUG, 'Locks and course overrides' ),
			'backup'        => array( SettingsBackup::SLUG, 'Back up settings' ),
		);
	}

	/**
	 * LT-CC-01: `admin.php?page=<hidden page>` finds a title before the
	 * header strips its tags; no deprecation from `strip_tags( null )` (in
	 * this strict-types file a `null` title fails as a TypeError instead).
	 *
	 * @dataProvider pages
	 *
	 * @param string $slug     Page slug.
	 * @param string $expected Page title.
	 * @return void
	 */
	public function test_LT_CC_01_hidden_page_has_title( string $slug, string $expected ): void {
		global $menu, $submenu, $_wp_menu_nopriv, $_wp_submenu_nopriv, $pagenow, $typenow, $plugin_page, $_wp_real_parent_file, $_registered_pages, $_parent_pages, $admin_page_hooks, $parent_file, $title;
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		PolicyService::flush();
		set_current_screen( 'dashboard' );
		$menu                 = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Admin menu globals of the request under test.
		$submenu              = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$_wp_menu_nopriv      = array();
		$_wp_submenu_nopriv   = array();
		$_wp_real_parent_file = array();
		$_registered_pages    = array();
		$_parent_pages        = array();
		$admin_page_hooks     = array();
		$parent_file          = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$title                = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$pagenow              = 'admin.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$typenow              = ''; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$plugin_page          = $slug; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$_GET['page']         = $slug;
		// wp-admin/menu.php, then wp-admin/admin.php: page hook and `load-{$page_hook}`.
		do_action( 'admin_menu', '' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook under test.
		$page_hook = get_plugin_page_hook( $slug, $pagenow ) ?? get_plugin_page_hook( $slug, $slug );
		self::assertNotNull( $page_hook, 'page registered for an administrator' );
		do_action( 'load-' . $page_hook ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores -- WordPress core hook under test.

		// wp-admin/admin-header.php:40-41.
		$deprecations = array();
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Collects the deprecation under test.
			static function ( int $errno, string $message ) use ( &$deprecations ): bool {
				$deprecations[] = $message;
				return true;
			},
			E_DEPRECATED | E_USER_DEPRECATED
		);
		try {
			get_admin_page_title();
			$title = strip_tags( $title ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags, WordPress.WP.GlobalVariablesOverride.Prohibited -- Same call as the admin header.
		} finally {
			restore_error_handler();
		}
		self::assertSame( array(), $deprecations );
		self::assertSame( $expected, $title );
	}
}
