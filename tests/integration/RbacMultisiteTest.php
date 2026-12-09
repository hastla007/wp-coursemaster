<?php
/**
 * FU-PB-03: RBAC cases on a second site (R0-07 RBAC-010, RBAC-078; E-07:
 * officially single site, per-site activation must still isolate).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Course\CourseException;
use CourseCaptain\Course\ObjectIdentity;
use CourseCaptain\Import\ImportService;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Roles;
use CourseCaptain\Storage\Database;

/**
 * Runs only with WP_TESTS_MULTISITE=1.
 *
 * @group R1-03
 * @group FU-PB-03
 * @group ms-required
 */
final class RbacMultisiteTest extends SchemaTestCase {

	/**
	 * Site 2.
	 *
	 * @var int
	 */
	private int $site2 = 0;

	/**
	 * Plugin active on both sites.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		$this->site2 = (int) self::factory()->blog->create();
		$this->on_site2(
			static function (): void {
				self::reset_schema();
				Plugin::activate( false );
			}
		);
	}

	/**
	 * Remove site 2 and its tables.
	 */
	public function tear_down(): void {
		if ( $this->site2 > 0 ) {
			$this->on_site2(
				static function (): void {
					self::reset_schema();
				}
			);
			wp_delete_site( $this->site2 );
			$GLOBALS['wpdb']->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Run a callback on site 2.
	 *
	 * @param callable $callback Callback.
	 * @return mixed
	 */
	private function on_site2( callable $callback ) {
		switch_to_blog( $this->site2 );
		try {
			return $callback();
		} finally {
			restore_current_blog();
			PolicyService::flush();
		}
	}

	/**
	 * Import batch row of the current site.
	 *
	 * @param int $user Creator.
	 * @return int
	 */
	private static function batch( int $user ): int {
		return Database::current()->insert(
			'ccap_import_batch',
			array(
				'package_id'     => 'pkg-' . wp_generate_password( 6, false ),
				'schema_version' => '1',
				'status'         => 'previewed',
				'manifest'       => '{"source":{"system":"fixture-a"}}',
				'created_by'     => $user,
			),
			array( 'created_at' )
		);
	}

	/**
	 * RBAC-010: the administrator of site 1 asks for a course of site 2 by
	 * ID and by UID → 404; the own course of site 1 answers 200.
	 *
	 * @group RBAC-010
	 */
	public function test_RBAC_010_course_of_second_site(): void {
		$admin   = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$foreign = $this->on_site2(
			static function () use ( $admin ): array {
				$id = (int) wp_insert_post(
					array(
						'post_type'   => 'ccap_course',
						'post_status' => 'publish',
						'post_author' => $admin,
						'post_title'  => 'Course of site 2',
					)
				);
				return array( $id, ( new ObjectIdentity( Database::current() ) )->ensure( get_post( $id ) ) );
			}
		);
		$own     = (int) wp_insert_post(
			array(
				'post_type'   => 'ccap_course',
				'post_status' => 'publish',
				'post_author' => $admin,
				'post_title'  => 'Course of site 1',
			)
		);
		self::assertNotSame( 'ccap_course', get_post_type( $foreign[0] ), 'precondition: the ID is no course on site 1' );

		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core hook under test.
		wp_set_current_user( $admin );
		foreach ( array( (string) $foreign[0], $foreign[1] ) as $reference ) {
			$response = rest_do_request( new \WP_REST_Request( 'GET', '/course-captain/v1/courses/' . $reference ) );
			self::assertSame( 404, $response->get_status(), $reference );
			self::assertStringNotContainsString( 'Course of site 2', (string) wp_json_encode( $response->get_data() ) );
		}
		self::assertSame( 200, rest_do_request( new \WP_REST_Request( 'GET', '/course-captain/v1/courses/' . $own ) )->get_status() );
	}

	/**
	 * RBAC-078: RF-MGR of site 1 uses a batch ID that exists only on site 2
	 * → 404 (no step, no report); the batch on site 2 stays unchanged.
	 *
	 * @group RBAC-078
	 */
	public function test_RBAC_078_import_batch_of_second_site(): void {
		$manager = (int) self::factory()->user->create( array( 'role' => Roles::COURSE_MANAGER ) );
		$own     = self::batch( $manager );
		$foreign = $this->on_site2(
			static function () use ( $manager ): int {
				self::batch( $manager );
				self::batch( $manager );
				return self::batch( $manager );
			}
		);
		self::assertGreaterThan( $own, $foreign, 'precondition: the ID does not exist on site 1' );
		PolicyService::flush();
		$actor = Actor::user( $manager );
		self::assertFalse( PolicyService::instance()->decide( $actor, PolicyService::MANAGE_IMPORT, array( $foreign ) )->allowed );
		foreach ( array( 'approve', 'discard', 'report' ) as $step ) {
			try {
				if ( 'approve' === $step ) {
					ImportService::current()->approve( $actor, $foreign );
				} elseif ( 'discard' === $step ) {
					ImportService::current()->discard( $actor, $foreign, 'Test: batch of site 2' );
				} else {
					\CourseCaptain\Import\ImportReport::export( $actor, $foreign, 'json' );
				}
				self::fail( $step . ' on a batch of site 2' );
			} catch ( CourseException $e ) {
				self::assertSame( array( 'ccap_not_found', 404 ), array( $e->error_code, $e->status ), $step );
			}
		}
		self::assertTrue( PolicyService::instance()->decide( $actor, PolicyService::MANAGE_IMPORT, array( $own ) )->allowed, 'own batch' );
		self::assertSame(
			'previewed',
			$this->on_site2( static fn() => (string) Database::current()->scalar( Database::current()->prepare( 'SELECT status FROM `' . Database::current()->table( 'ccap_import_batch' ) . '` WHERE id = %d', $foreign ) ) )
		);
	}
}
