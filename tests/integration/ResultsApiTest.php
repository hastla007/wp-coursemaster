<?php
/**
 * P2: read-only results API for the Pro gradebook (K-05; E-828).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Contract\Api;
use CourseCaptain\Contract\Results;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Roles;
use CourseCaptain\Storage\Database;

/**
 * Real tables; rows inserted directly (the API only reads).
 *
 * @group P2
 * @group K-05
 */
final class ResultsApiTest extends SchemaTestCase {

	/**
	 * Course and a second course.
	 *
	 * @var int
	 */
	private int $course = 0;

	/**
	 * Other course.
	 *
	 * @var int
	 */
	private int $other = 0;

	/**
	 * Learners: two in group A, one in group B.
	 *
	 * @var list<int>
	 */
	private array $learners = array();

	/**
	 * Groups A and B.
	 *
	 * @var list<int>
	 */
	private array $groups = array();

	/**
	 * Set up.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		$this->course = (int) self::factory()->post->create(
			array(
				'post_type'   => 'ccap_course',
				'post_status' => 'publish',
			)
		);
		$this->other  = (int) self::factory()->post->create(
			array(
				'post_type'   => 'ccap_course',
				'post_status' => 'publish',
			)
		);
		$db           = Database::current();
		$this->groups = array();
		foreach ( array( 'Gruppe A', 'Gruppe B' ) as $name ) {
			$this->groups[] = $db->insert(
				'ccap_group',
				array(
					'uid'  => $db->uuid(),
					'name' => $name,
				),
				array( 'created_at', 'updated_at' )
			);
		}
		$this->learners = array();
		foreach ( array( 0, 0, 1 ) as $i => $group ) {
			$user             = (int) self::factory()->user->create(
				array(
					'role'         => 'subscriber',
					'display_name' => 'Geheimname ' . $i,
					'user_email'   => 'geheim' . $i . '@example.org',
				)
			);
			$this->learners[] = $user;
			$db->insert(
				'ccap_seat',
				array(
					'group_id' => $this->groups[ $group ],
					'user_id'  => $user,
					'status'   => 'active',
				),
				array( 'created_at', 'updated_at' )
			);
			$this->results_for( $user, $this->course );
		}
		// Results in the other course must never leak into this course.
		$this->results_for( $this->learners[0], $this->other );
		PolicyService::flush();
	}

	/**
	 * One quiz, one evaluated exam and one graded assignment per learner and course.
	 *
	 * @param int $user   Learner.
	 * @param int $course Course.
	 * @return void
	 */
	private function results_for( int $user, int $course ): void {
		$db   = Database::current();
		$now  = $db->now();
		$rule = (int) $db->scalar( $db->prepare( 'SELECT id FROM `' . $db->table( 'ccap_exam_rule' ) . '` WHERE course_id = %d', $course ) );
		if ( 0 === $rule ) {
			$rule = $db->insert(
				'ccap_exam_rule',
				array(
					'uid'          => $db->uuid(),
					'course_id'    => $course,
					'version'      => '1',
					'status'       => 'published',
					'passing_rule' => '{}',
				),
				array( 'created_at', 'updated_at' )
			);
		}
		$db->insert(
			'ccap_activity_progress',
			array(
				'user_id'        => $user,
				'activity_id'    => $course === $this->course ? 9001 : 9101,
				'course_id'      => $course,
				'activity_type'  => 'quiz',
				'status'         => 'completed',
				'data'           => (string) wp_json_encode(
					array(
						'answered' => 4,
						'correct'  => 3,
						'total'    => 5,
					)
				),
				'completed_at'   => $now,
				'last_access_at' => $now,
				'created_at'     => $now,
			)
		);
		foreach ( array( 'evaluated', 'in_progress' ) as $status ) {
			$db->insert(
				'ccap_exam_session',
				array(
					'uid'              => $db->uuid(),
					'user_id'          => $user,
					'course_id'        => $course,
					'rule_id'          => $rule,
					'mode'             => 'exam',
					'form_key'         => 'f-' . $status . '-' . $course,
					'status'           => $status,
					'start_token'      => $db->uuid(),
					'snapshot'         => '{}',
					'snapshot_hash'    => str_repeat( 'a', 64 ),
					'evaluation_no'    => 'evaluated' === $status ? 1 : 0,
					'started_at'       => $now,
					'submitted_at'     => 'evaluated' === $status ? $now : null,
					'evaluated_at'     => 'evaluated' === $status ? $now : null,
					'points_milli'     => 'evaluated' === $status ? 7500 : null,
					'max_points_milli' => 'evaluated' === $status ? 10000 : null,
					'passed'           => 'evaluated' === $status ? 1 : null,
					'result'           => 'evaluated' === $status ? '{"answers":"geheim"}' : null,
				)
			);
		}
		foreach ( array(
			1 => 'graded',
			2 => 'draft',
		) as $no => $status ) {
			$submission = $db->insert(
				'ccap_assignment_submission',
				array(
					'uid'           => $db->uuid(),
					'user_id'       => $user,
					'course_id'     => $course,
					'activity_id'   => $course === $this->course ? 9002 : 9102,
					'activity_uid'  => $db->uuid(),
					'submission_no' => $no,
					'status'        => $status,
					'text_answer'   => 'Geheime Antwort',
					'submitted_at'  => 'graded' === $status ? $now : null,
					'graded_at'     => 'graded' === $status ? $now : null,
				),
				array( 'created_at', 'updated_at' )
			);
			if ( 'graded' === $status ) {
				$grade = $db->insert(
					'ccap_assignment_grade',
					array(
						'submission_id'    => $submission,
						'evaluation_no'    => 1,
						'points_milli'     => 3000,
						'max_points_milli' => 4000,
						'passed'           => 0,
						'feedback'         => 'Geheimes Feedback',
						'graded_by'        => 1,
						'graded_at'        => $now,
						'created_at'       => $now,
					)
				);
				$db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_assignment_submission' ) . '` SET current_grade_id = %d WHERE id = %d', $grade, $submission ) );
			}
		}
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
		$db = Database::current();
		$db->insert(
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
	 * User refs of a page.
	 *
	 * @param array<string, mixed> $page Page.
	 * @return list<string>
	 */
	private static function refs( array $page ): array {
		$refs = array_map( static fn( array $item ): string => (string) $item['user_ref'], $page['items'] );
		sort( $refs );
		return $refs;
	}

	/**
	 * Expected refs.
	 *
	 * @param int ...$users Users.
	 * @return list<string>
	 */
	private static function expect( int ...$users ): array {
		$refs = array_map( static fn( int $id ): string => 'user:' . $id, $users );
		sort( $refs );
		return $refs;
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
	 * Site-wide staff see every learner of the course, per kind, only from the core rows.
	 *
	 * @return void
	 */
	public function test_site_wide_staff_read_all_kinds(): void {
		$api = new Api();
		$this->assertTrue( $api->supports( 'results.v1' ) );
		$this->assertInstanceOf( Results::class, $api->results() );
		$manager = Actor::user( $this->user( Roles::COURSE_MANAGER ) );
		$all     = self::expect( ...$this->learners );

		$quiz = $api->results()->page( $manager, $this->course, 'quiz' );
		$this->assertSame( Results::SCHEMA_VERSION, $quiz['schema_version'] );
		$this->assertSame( $this->course, $quiz['course_id'] );
		$this->assertSame( 'quiz', $quiz['kind'] );
		$this->assertNull( $quiz['next_cursor'] );
		$this->assertSame( $all, self::refs( $quiz ) );
		$this->assertSame( 4, $quiz['items'][0]['answered'] );
		$this->assertSame( 3, $quiz['items'][0]['correct'] );
		$this->assertSame( 5, $quiz['items'][0]['total'] );
		$this->assertSame( 9001, $quiz['items'][0]['lesson_id'] );

		$exam = $api->results()->page( $manager, $this->course, 'exam' );
		$this->assertSame( $all, self::refs( $exam ), 'Only evaluated sessions.' );
		$this->assertSame( 7500, $exam['items'][0]['points_milli'] );
		$this->assertTrue( $exam['items'][0]['passed'] );
		$this->assertMatchesRegularExpression( '/^[0-9a-f-]{36}$/', (string) $exam['items'][0]['rule_uid'] );

		$assignment = $api->results()->page( $manager, $this->course, 'assignment' );
		$this->assertSame( $all, self::refs( $assignment ), 'Drafts are not results.' );
		$this->assertSame( 'graded', $assignment['items'][0]['status'] );
		$this->assertSame( 3000, $assignment['items'][0]['points_milli'] );
		$this->assertFalse( $assignment['items'][0]['passed'] );

		// No personal data beyond the reference; no answers, feedback or grader.
		$json = (string) wp_json_encode( array( $quiz, $exam, $assignment ) );
		foreach ( array( 'Geheim', 'geheim', '@example.org', 'graded_by', 'feedback', 'text_answer' ) as $needle ) {
			$this->assertStringNotContainsString( $needle, $json );
		}
	}

	/**
	 * Keyset paging over `next_cursor`.
	 *
	 * @return void
	 */
	public function test_paging(): void {
		$admin = Actor::user( $this->user( 'administrator' ) );
		$seen  = array();
		$after = 0;
		$pages = 0;
		do {
			$page  = Results::current()->page( $admin, $this->course, 'quiz', $after, 2 );
			$seen  = array_merge( $seen, self::refs( $page ) );
			$after = (int) $page['next_cursor'];
			++$pages;
		} while ( null !== $page['next_cursor'] );
		sort( $seen );
		$this->assertSame( 2, $pages );
		$this->assertSame( self::expect( ...$this->learners ), $seen );
	}

	/**
	 * IDOR: trainers see only their groups and courses; others get 403/404.
	 *
	 * @return void
	 */
	public function test_scope_per_course_idor(): void {
		$results = Results::current();

		$trainer_a = $this->user( Roles::TRAINER );
		$this->assign( $trainer_a, $this->course, $this->groups[0] );
		$page = $results->page( Actor::user( $trainer_a ), $this->course, 'exam' );
		$this->assertSame( self::expect( $this->learners[0], $this->learners[1] ), self::refs( $page ), 'Group A only.' );

		$trainer_all = $this->user( Roles::TRAINER );
		$this->assign( $trainer_all, $this->course, 0 );
		$page = $results->page( Actor::user( $trainer_all ), $this->course, 'assignment' );
		$this->assertSame( self::expect( ...$this->learners ), self::refs( $page ), 'Whole course.' );

		// Trainer of the course asks for another course (IDOR via course_id).
		$this->assert_error( 'ccap_forbidden', 403, fn() => $results->page( Actor::user( $trainer_a ), $this->other, 'quiz' ) );
		// Trainer of the other course only.
		$trainer_other = $this->user( Roles::TRAINER );
		$this->assign( $trainer_other, $this->other, 0 );
		$this->assert_error( 'ccap_forbidden', 403, fn() => $results->page( Actor::user( $trainer_other ), $this->course, 'quiz' ) );
		// Learners, guests and unknown courses.
		$this->assert_error( 'ccap_forbidden', 403, fn() => $results->page( Actor::user( $this->learners[0] ), $this->course, 'quiz' ) );
		$this->assert_error( 'ccap_forbidden', 403, fn() => $results->page( Actor::user( 0 ), $this->course, 'quiz' ) );
		$this->assert_error( 'ccap_not_found', 404, fn() => $results->page( Actor::user( $trainer_a ), 999999, 'quiz' ) );
		$post = (int) self::factory()->post->create();
		$this->assert_error( 'ccap_not_found', 404, fn() => $results->page( Actor::user( $trainer_a ), $post, 'quiz' ) );
		// Invalid parameters.
		foreach ( array( array( 'grades', 0, 50 ), array( 'quiz', -1, 50 ), array( 'quiz', 0, 0 ), array( 'quiz', 0, 101 ) ) as $bad ) {
			$this->assert_error( 'ccap_invalid_param', 422, fn() => $results->page( Actor::user( $trainer_a ), $this->course, $bad[0], $bad[1], $bad[2] ) );
		}
	}

	/**
	 * A locked staff member loses access.
	 *
	 * @return void
	 */
	public function test_locked_viewer_is_forbidden(): void {
		$manager = $this->user( Roles::COURSE_MANAGER );
		$db      = Database::current();
		$db->insert(
			'ccap_learner_lock',
			array(
				'user_id'     => $manager,
				'reason_code' => 'test',
			),
			array( 'created_at', 'updated_at' )
		);
		PolicyService::flush();
		$this->assert_error( 'ccap_forbidden', 403, fn() => Results::current()->page( Actor::user( $manager ), $this->course, 'quiz' ) );
	}
}
