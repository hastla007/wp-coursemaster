<?php
/**
 * R3-08 (free-core part of TODO "Gradebook/Notenbuch" and
 * "Tutorbewertung"): the core only offers the docking point for add-on
 * screens and keeps the Pro parts out (E-288, E-99, E-74, R0-11 BS-06/BS-08,
 * R0-39 K-04/K-05). Documented in docs/r3/R3-08-nachweis.md.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Admin\EditorScreens;
use CourseCaptain\Kernel\Plugin;

/**
 * Admin menu docking point and edition boundary.
 *
 * @group R3-08
 */
final class GradebookBoundaryTest extends SchemaTestCase {

	/**
	 * Roles and capabilities installed.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
	}

	/**
	 * Run the `admin_menu` action of a wp-admin request (wp-admin/menu.php
	 * may only be loaded once per process, so only its action is replayed).
	 *
	 * @return array<string, mixed> `$submenu` after the build.
	 */
	private static function build_menu(): array {
		global $menu, $submenu, $_wp_menu_nopriv, $_wp_submenu_nopriv, $_registered_pages, $_parent_pages, $admin_page_hooks;
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		set_current_screen( 'dashboard' );
		$menu               = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Admin menu globals of the request under test.
		$submenu            = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$_wp_menu_nopriv    = array();
		$_wp_submenu_nopriv = array();
		$_registered_pages  = array();
		$_parent_pages      = array();
		$admin_page_hooks   = array();
		do_action( 'admin_menu', '' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core hook under test.
		return (array) $submenu;
	}

	/**
	 * R0-19 §4.2: the action fires once per menu build, after every own
	 * submenu, with the parent slug; an extension screen added there lands at
	 * the requested position (R0-30: add-on screens between "reports" and the
	 * next entry). Without a listener nothing is added (FG-05).
	 */
	public function test_admin_menu_built_docking_point(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$without = self::build_menu();
		$own     = array_column( (array) ( $without[ EditorScreens::MENU ] ?? array() ), 2 );
		self::assertNotSame( array(), $own );
		self::assertNotContains( 'ccap-test-addon-screen', $own );

		$seen     = array();
		$listener = static function ( string $parent_slug ) use ( &$seen ): void {
			global $submenu;
			$seen[] = array( $parent_slug, array_column( (array) ( $submenu[ $parent_slug ] ?? array() ), 2 ) );
			add_submenu_page( $parent_slug, 'Add-on screen', 'Add-on screen', 'ccap_edit_courses', 'ccap-test-addon-screen', '__return_null', 1 );
		};
		add_action( EditorScreens::MENU_BUILT_ACTION, $listener );
		try {
			$with = self::build_menu();
		} finally {
			remove_action( EditorScreens::MENU_BUILT_ACTION, $listener );
		}

		self::assertCount( 1, $seen, 'once per build' );
		self::assertSame( EditorScreens::MENU, $seen[0][0] );
		self::assertSame( array(), array_values( array_diff( $own, $seen[0][1] ) ), 'every own submenu exists before the action' );
		$slugs = array_column( (array) ( $with[ EditorScreens::MENU ] ?? array() ), 2 );
		self::assertSame( 'ccap-test-addon-screen', $slugs[1] ?? null, 'position honoured' );
		self::assertSame( $own, array_values( array_diff( $slugs, array( 'ccap-test-addon-screen' ) ) ), 'own menu unchanged' );
		self::assertSame( 'course_captain_admin_menu_built_v1', EditorScreens::MENU_BUILT_ACTION );
		set_current_screen( 'front' );
	}

	/**
	 * Edition boundary (E-288, E-74, R0-19 R-47): the core registers no
	 * gradebook, rubric or exam-grade route; assignment grading (R1-46)
	 * stays the only grading surface.
	 */
	public function test_core_has_no_pro_grading_routes(): void {
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core hook under test.
		$routes = array_keys( rest_get_server()->get_routes( 'course-captain/v1' ) );
		self::assertContains( '/course-captain/v1/grading/queue', $routes );
		foreach ( $routes as $route ) {
			self::assertDoesNotMatchRegularExpression( '#gradebook|rubric|/exam-sessions/[^/]+/grades#i', $route );
		}
	}
}
