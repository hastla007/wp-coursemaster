<?php
/**
 * Read-only learner API for Customer 360 of Support Captain Pro (E-885…E-888).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Contract\Api;
use CourseCaptain\Contract\Learners;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Roles;
use CourseCaptain\Storage\Database;

/**
 * Real tables; rows inserted directly (the API only reads).
 *
 * @group suite
 * @group learners
 */
final class LearnersApiTest extends SchemaTestCase {

	/**
	 * Courses: done, started, not started, trashed.
	 *
	 * @var array<string, int>
	 */
	private array $courses = array();

	/**
	 * Learner with the courses.
	 *
	 * @var int
	 */
	private int $learner = 0;

	/**
	 * Group of the learner.
	 *
	 * @var int
	 */
	private int $group = 0;

	/**
	 * Set up.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		$db            = Database::current();
		$this->courses = array();
		foreach ( array( 'done', 'started', 'fresh', 'trashed' ) as $key ) {
			$this->courses[ $key ] = (int) self::factory()->post->create(
				array(
					'post_type'   => 'ccap_course',
					'post_status' => 'publish',
					'post_title'  => 'Kurs ' . $key,
				)
			);
		}
		wp_trash_post( $this->courses['trashed'] );
		$this->learner = (int) self::factory()->user->create(
			array(
				'role'         => 'subscriber',
				'display_name' => 'Geheimname',
				'user_email'   => 'geheim-' . wp_generate_password( 8, false ) . '@example.org',
			)
		);
		$this->group   = $db->insert(
			'ccap_group',
			array(
				'uid'  => $db->uuid(),
				'name' => 'Gruppe A',
			),
			array( 'created_at', 'updated_at' )
		);
		$db->insert(
			'ccap_seat',
			array(
				'group_id' => $this->group,
				'user_id'  => $this->learner,
				'status'   => 'active',
			),
			array( 'created_at', 'updated_at' )
		);
		$this->grant( $this->courses['done'], 'active', '2026-01-10 08:00:00', null );
		$this->grant( $this->courses['started'], 'active', '2026-03-01 09:00:00', '2099-12-31 00:00:00' );
		$this->grant( $this->courses['fresh'], 'expired', '2026-05-05 10:00:00', '2026-06-01 00:00:00' );
		$this->grant( $this->courses['trashed'], 'active', '2026-06-06 10:00:00', null );
		$this->progress( $this->courses['done'], 'completed', '1.0000', '2026-02-02 12:00:00' );
		$this->progress( $this->courses['started'], 'in_progress', '0.4567', null );
		PolicyService::flush();
	}

	/**
	 * Grant row of the learner.
	 *
	 * @param int         $course  Course.
	 * @param string      $status  Status.
	 * @param string      $created Creation time.
	 * @param string|null $until   End of access.
	 * @return void
	 */
	private function grant( int $course, string $status, string $created, ?string $until ): void {
		$db = Database::current();
		$db->insert(
			'ccap_grant',
			array(
				'uid'         => $db->uuid(),
				'user_id'     => $this->learner,
				'course_id'   => $course,
				'status'      => $status,
				'source_type' => 'manual',
				'source_id'   => 'order-geheim-' . $course,
				'valid_from'  => $created,
				'valid_until' => $until,
				'reason'      => 'Geheimer Grund',
				'created_at'  => $created,
				'updated_at'  => $created,
			)
		);
	}

	/**
	 * Course progress row of the learner.
	 *
	 * @param int         $course    Course.
	 * @param string      $status    Status.
	 * @param string      $ratio     Completion ratio.
	 * @param string|null $completed Completion time.
	 * @return void
	 */
	private function progress( int $course, string $status, string $ratio, ?string $completed ): void {
		$db = Database::current();
		$db->insert(
			'ccap_course_progress',
			array(
				'user_id'          => $this->learner,
				'course_id'        => $course,
				'status'           => $status,
				'completion_ratio' => $ratio,
				'started_at'       => '2026-01-11 08:00:00',
				'completed_at'     => $completed,
				'last_activity_at' => '2026-03-03 08:00:00',
				'updated_at'       => '2026-03-03 08:00:00',
			)
		);
	}

	/**
	 * New user with a role.
	 *
	 * @param string $role Role.
	 * @return int
	 */
	private function user( string $role ): int {
		return (int) self::factory()->user->create( array( 'role' => $role ) );
	}

	/**
	 * Trainer assignment.
	 *
	 * @param int $trainer Trainer.
	 * @param int $course  Course.
	 * @param int $group   Group (0 = whole course).
	 * @return void
	 */
	private function assign( int $trainer, int $course, int $group ): void {
		Database::current()->insert(
			'ccap_course_staff',
			array(
				'course_id' => $course,
				'user_id'   => $trainer,
				'role'      => 'trainer',
				'group_id'  => $group,
			),
			array( 'created_at', 'updated_at' )
		);
		PolicyService::flush();
	}

	/**
	 * Course IDs of a result.
	 *
	 * @param array<string, mixed> $result Result.
	 * @return list<int>
	 */
	private static function ids( array $result ): array {
		return array_map( static fn( array $item ): int => (int) $item['course_id'], $result['items'] );
	}

	/**
	 * Expect an error code.
	 *
	 * @param string   $code Code.
	 * @param int      $http Status.
	 * @param callable $call Call.
	 * @return void
	 */
	private function assert_error( string $code, int $http, callable $call ): void {
		try {
			$call();
			$this->fail( 'Expected ' . $code );
		} catch ( CourseException $e ) {
			$this->assertSame( $code, $e->error_code );
			$this->assertSame( $http, $e->status );
		}
	}

	/**
	 * Site-wide staff read every course: newest enrolment first, progress, access, no personal data.
	 *
	 * @return void
	 */
	public function test_site_wide_staff_read_courses_and_progress(): void {
		$api = new Api();
		$this->assertTrue( $api->supports( 'learners.v1' ) );
		$this->assertInstanceOf( Learners::class, $api->learners() );
		$this->assertSame( '0.1.0', $api->contract_version(), 'Pre-release: the contract stays 0.1.0 (E-833, E-888).' );

		$result = $api->learners()->courses( Actor::user( $this->user( 'administrator' ) ), $this->learner );
		$this->assertSame( Learners::SCHEMA_VERSION, $result['schema_version'] );
		$this->assertSame( 'user:' . $this->learner, $result['user_ref'] );
		$this->assertSame( 3, $result['total'], 'Trashed courses are left out.' );
		$this->assertFalse( $result['truncated'] );
		$this->assertSame( array( $this->courses['fresh'], $this->courses['started'], $this->courses['done'] ), self::ids( $result ) );

		list( $fresh, $started, $done ) = $result['items'];
		$this->assertSame( 'Kurs done', $done['title'] );
		$this->assertSame( 'completed', $done['status'] );
		$this->assertSame( 100, $done['progress_percent'] );
		$this->assertSame( 'active', $done['access_state'] );
		$this->assertNull( $done['access_until'], 'No end: permanent access.' );
		$this->assertSame( '2026-01-10 08:00:00', $done['enrolled_at'] );
		$this->assertSame( '2026-02-02 12:00:00', $done['completed_at'] );
		$this->assertSame( '2026-03-03 08:00:00', $done['last_activity_at'] );

		$this->assertSame( 'in_progress', $started['status'] );
		$this->assertSame( 45, $started['progress_percent'] );
		$this->assertSame( '2099-12-31 00:00:00', $started['access_until'] );
		$this->assertNull( $started['completed_at'] );

		$this->assertSame( 'not_started', $fresh['status'] );
		$this->assertSame( 0, $fresh['progress_percent'] );
		$this->assertSame( 'expired', $fresh['access_state'] );
		$this->assertNull( $fresh['last_activity_at'] );

		$json = (string) wp_json_encode( $result );
		foreach ( array( 'Geheim', 'geheim', '@example.org', 'source', 'reason' ) as $needle ) {
			$this->assertStringNotContainsString( $needle, $json );
		}
	}

	/**
	 * The limit is clamped to 1…100 and marks a truncated list.
	 *
	 * @return void
	 */
	public function test_limit_is_clamped(): void {
		$admin  = Actor::user( $this->user( 'administrator' ) );
		$result = Learners::current()->courses( $admin, $this->learner, 2 );
		$this->assertSame( 3, $result['total'] );
		$this->assertTrue( $result['truncated'] );
		$this->assertCount( 2, $result['items'] );
		$this->assertCount( 1, Learners::current()->courses( $admin, $this->learner, 0 )['items'] );
		$this->assertCount( 1, Learners::current()->courses( $admin, $this->learner, -5 )['items'] );
		$this->assertCount( 3, Learners::current()->courses( $admin, $this->learner, 1000 )['items'] );
		$this->assertSame( 0, Learners::current()->courses( $admin, $this->user( 'subscriber' ) )['total'], 'No grants: empty list.' );
		$this->assert_error( 'ccap_invalid_param', 422, fn() => Learners::current()->courses( $admin, 0 ) );
	}

	/**
	 * The learner sees their own courses; others need staff scope or a trainer assignment (IDOR).
	 *
	 * @return void
	 */
	public function test_rights(): void {
		$learners = Learners::current();
		$this->assertSame( 3, $learners->courses( Actor::user( $this->learner ), $this->learner )['total'], 'Own courses.' );
		$this->assertSame( 3, $learners->courses( Actor::user( $this->user( Roles::COURSE_MANAGER ) ), $this->learner )['total'] );

		$trainer = $this->user( Roles::TRAINER );
		$this->assert_error( 'ccap_forbidden', 403, fn() => $learners->courses( Actor::user( $trainer ), $this->learner ) );
		$this->assign( $trainer, $this->courses['started'], $this->group );
		$this->assertSame( array( $this->courses['started'] ), self::ids( $learners->courses( Actor::user( $trainer ), $this->learner ) ), 'Only the assigned course.' );

		$other_group = $this->user( Roles::TRAINER );
		$this->assign( $other_group, $this->courses['done'], $this->group + 1000 );
		$this->assert_error( 'ccap_forbidden', 403, fn() => $learners->courses( Actor::user( $other_group ), $this->learner ) );

		$whole = $this->user( Roles::TRAINER );
		$this->assign( $whole, $this->courses['done'], 0 );
		$this->assertSame( array( $this->courses['done'] ), self::ids( $learners->courses( Actor::user( $whole ), $this->learner ) ) );

		$this->assert_error( 'ccap_forbidden', 403, fn() => $learners->courses( Actor::user( $this->user( 'subscriber' ) ), $this->learner ) );
		$this->assert_error( 'ccap_forbidden', 403, fn() => $learners->courses( Actor::user( 0 ), $this->learner ) );
	}

	/**
	 * A locked viewer is refused, even for staff.
	 *
	 * @return void
	 */
	public function test_locked_viewer_is_forbidden(): void {
		$manager = $this->user( Roles::COURSE_MANAGER );
		Database::current()->insert(
			'ccap_learner_lock',
			array(
				'user_id'     => $manager,
				'reason_code' => 'test',
			),
			array( 'created_at', 'updated_at' )
		);
		PolicyService::flush();
		$this->assert_error( 'ccap_forbidden', 403, fn() => Learners::current()->courses( Actor::user( $manager ), $this->learner ) );
	}

	/**
	 * Constant number of queries, independent of the number of courses (R0-14 OP-01).
	 *
	 * @return void
	 */
	public function test_query_count_is_constant(): void {
		global $wpdb;
		$admin = Actor::user( $this->user( 'administrator' ) );
		Learners::current()->courses( $admin, $this->learner );
		$before = $wpdb->num_queries;
		Learners::current()->courses( $admin, $this->learner );
		$few = $wpdb->num_queries - $before;
		for ( $i = 0; $i < 10; $i++ ) {
			$course = (int) self::factory()->post->create( array( 'post_type' => 'ccap_course' ) );
			$this->grant( $course, 'active', '2026-07-0' . ( $i % 9 + 1 ) . ' 00:00:00', null );
		}
		Learners::current()->courses( $admin, $this->learner );
		$before = $wpdb->num_queries;
		Learners::current()->courses( $admin, $this->learner );
		$this->assertSame( $few, $wpdb->num_queries - $before );
	}
}
