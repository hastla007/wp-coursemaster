<?php
/**
 * P2: action `course_captain_admin_menu_built_v1` (E-832).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Admin\EditorScreens;
use CourseCaptain\Contract\Api;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Policy\PolicyService;

/**
 * Runs the `admin_menu` hook of a request with fresh menu globals.
 *
 * @group P2
 */
final class AdminMenuSeamTest extends SchemaTestCase {

	/**
	 * Calls of the action.
	 *
	 * @var list<string>
	 */
	private array $calls = array();

	/**
	 * Set up.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		$this->calls = array();
		add_action( 'course_captain_admin_menu_built_v1', array( $this, 'extension' ) );
	}

	/**
	 * Clean up.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		remove_action( 'course_captain_admin_menu_built_v1', array( $this, 'extension' ) );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/**
	 * Fake extension: adds one screen below the Course Captain menu.
	 *
	 * @param string $parent_slug Parent.
	 * @return void
	 */
	public function extension( string $parent_slug ): void {
		$this->calls[] = $parent_slug;
		add_submenu_page( $parent_slug, 'Notenbuch', 'Notenbuch', 'ccap_view_reports', 'fake-gradebook', '__return_null' );
	}

	/**
	 * Build the admin menu for a user.
	 *
	 * @param int $user User.
	 * @return array<string, mixed> Submenu.
	 */
	private function build_menu( int $user ): array {
		global $menu, $submenu, $_wp_menu_nopriv, $_wp_submenu_nopriv, $pagenow, $typenow, $plugin_page, $_wp_real_parent_file, $_registered_pages, $_parent_pages, $admin_page_hooks, $parent_file;
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		wp_set_current_user( $user );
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
		$plugin_page          = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$parent_file          = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$pagenow              = 'index.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$typenow              = ''; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		// The `admin_menu` part of wp-admin/menu.php (the file itself can only be loaded once per process).
		do_action( 'admin_menu', '' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook under test.
		return (array) $submenu;
	}

	/**
	 * Fired once, after every own submenu, with the parent slug.
	 *
	 * @return void
	 */
	public function test_fires_once_after_the_own_menu(): void {
		$this->assertTrue( ( new Api() )->supports( 'admin.menu_built.v1' ) );
		$this->assertSame( EditorScreens::MENU_BUILT_PRIORITY, has_action( 'admin_menu', array( EditorScreens::class, 'menu_built' ) ) );
		// Every other own admin_menu callback runs earlier.
		global $wp_filter;
		foreach ( $wp_filter['admin_menu']->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$function = $callback['function'];
				$class    = is_array( $function ) ? ( is_object( $function[0] ) ? get_class( $function[0] ) : (string) $function[0] ) : '';
				if ( str_starts_with( $class, 'CourseCaptain\\' ) && array( EditorScreens::class, 'menu_built' ) !== $function ) {
					$this->assertLessThan( EditorScreens::MENU_BUILT_PRIORITY, $priority, $class );
				}
			}
		}

		$submenu = $this->build_menu( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( array( EditorScreens::MENU ), $this->calls );
		$slugs = array_column( (array) ( $submenu[ EditorScreens::MENU ] ?? array() ), 2 );
		$this->assertGreaterThan( 1, count( $slugs ) );
		$this->assertSame( 'fake-gradebook', end( $slugs ), 'extension screens come after the own submenus' );
	}

	/**
	 * A trainer without course editing still gets the menu (reports) and the action.
	 *
	 * @return void
	 */
	public function test_fires_for_staff_with_a_submenu_only(): void {
		$trainer = (int) self::factory()->user->create( array( 'role' => \CourseCaptain\Policy\Roles::TRAINER ) );
		$this->assertFalse( user_can( $trainer, 'ccap_edit_courses' ) );
		$this->build_menu( $trainer );
		$this->assertSame( array( EditorScreens::MENU ), $this->calls );
	}

	/**
	 * Without the Course Captain menu (no rights) nothing is fired.
	 *
	 * @return void
	 */
	public function test_not_fired_without_the_menu(): void {
		$this->build_menu( (int) self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( array(), $this->calls );
	}
}
