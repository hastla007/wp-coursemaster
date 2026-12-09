<?php
/**
 * FU-PB-02 (R1-40 O-3): exams during a migration – deadline after the
 * maintenance window (E-173, MIG-015) and deferred auto-updates (E-174, MIG-027).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Course\CourseStructure;
use CourseCaptain\Exam\AutoUpdateDeferral;
use CourseCaptain\Exam\ExamRules;
use CourseCaptain\Exam\ExamSessions;
use CourseCaptain\Exam\MaintenanceWindow;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Question\QuestionRepository;
use CourseCaptain\Question\QuestionTypes;
use CourseCaptain\Question\Randomizer;
use CourseCaptain\Storage\Database;
use CourseCaptain\Storage\MigrationTrigger;
use CourseCaptain\Storage\Migrator;

/**
 * Real tables, real migrator.
 *
 * @group R1-40
 * @group FU-PB-02
 */
final class MigrationDuringExamTest extends SchemaTestCase {

	/**
	 * Admin.
	 *
	 * @var int
	 */
	private int $admin;

	/**
	 * Course.
	 *
	 * @var int
	 */
	private int $course;

	/**
	 * Published rule (one module, two questions, 600 s).
	 *
	 * @var int
	 */
	private int $rule;

	/**
	 * Course with one module, two questions and a published rule.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		$this->admin  = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->course = $this->post( 'ccap_course' );
		PolicyService::flush();
		$admin  = Actor::user( $this->admin );
		$module = $this->post( 'ccap_module' );
		CourseStructure::current()->assign_module( $admin, $this->course, $module );
		$repo = QuestionRepository::current();
		for ( $i = 0; $i < 2; $i++ ) {
			$id = $repo->create(
				$admin,
				array(
					'question_type' => QuestionTypes::SINGLE,
					'question_text' => 'Q ' . $i,
					'answers'       => array(
						array(
							'key'     => 'A',
							'text'    => 'right',
							'correct' => true,
						),
						array(
							'key'  => 'B',
							'text' => 'wrong',
						),
					),
				)
			);
			$repo->publish( $admin, $id );
			$repo->add_to_pool( $admin, $module, $id );
		}
		$rules      = ExamRules::current();
		$this->rule = $rules->create(
			$admin,
			$this->course,
			'v1',
			array(
				'min_ratio' => array(
					'num' => 1,
					'den' => 2,
				),
			),
			600,
			array()
		);
		$rules->set_blueprint( $admin, $this->rule, $module, 2 );
		$rules->publish( $admin, $this->rule );
	}

	/**
	 * Remove the logs of this test.
	 */
	public function tear_down(): void {
		delete_option( MaintenanceWindow::OPTION );
		delete_option( AutoUpdateDeferral::OPTION );
		parent::tear_down();
	}

	/**
	 * Published post.
	 *
	 * @param string $type Type.
	 * @return int
	 */
	private function post( string $type ): int {
		return (int) wp_insert_post(
			array(
				'post_type'   => $type,
				'post_status' => 'publish',
				'post_title'  => $type,
				'post_author' => $this->admin,
			)
		);
	}

	/**
	 * New learner with grant who starts an attempt at `$started` (deadline = started + 600 s).
	 *
	 * @param int $started Unix time of the start.
	 * @return array{0: int, 1: int} Learner, session.
	 */
	private function attempt( int $started ): array {
		$learner = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$db      = Database::current();
		$db->insert(
			'ccap_grant',
			array(
				'uid'         => $db->uuid(),
				'user_id'     => $learner,
				'course_id'   => $this->course,
				'status'      => 'active',
				'source_type' => 'manual',
				'source_id'   => $db->uuid(),
			),
			array( 'created_at', 'updated_at' )
		);
		PolicyService::flush();
		$sessions = ExamSessions::current();
		$sessions->set_now( $started );
		return array( $learner, $sessions->start( Actor::user( $learner ), $this->rule, null, wp_generate_uuid4(), new Randomizer( '20300115' ) ) );
	}

	/**
	 * Stored deadline of a session (Unix time).
	 *
	 * @param int $session Session.
	 * @return int
	 */
	private static function deadline( int $session ): int {
		$db = Database::current();
		return (int) strtotime( (string) $db->scalar( $db->prepare( 'SELECT deadline_at FROM `' . $db->table( 'ccap_exam_session' ) . '` WHERE id = %d', $session ) ) . ' UTC' );
	}

	/**
	 * Audit entries of the extension.
	 *
	 * @return int
	 */
	private static function extension_audits(): int {
		$db = Database::current();
		return (int) $db->scalar( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_audit_log' ) . "` WHERE action = 'attempt_deadline_extended'" );
	}

	/**
	 * Route of an answer write.
	 *
	 * @param int $session Session.
	 * @return string
	 */
	private static function answer_route( int $session ): string {
		return '/course-captain/v1/exam-sessions/' . $session . '/answers/1';
	}

	/**
	 * MIG-015 / E-173: deadline = window end + 120 s, at most + 30 min, only
	 * for attempts whose deadline fell into the window and whose write was
	 * rejected before deadline + grace. Answers after the old deadline then
	 * count; the snapshot stays unchanged; every extension is audited.
	 *
	 * @group MIG-015
	 * @group E-173
	 */
	public function test_MIG_015_deadline_after_maintenance_window(): void {
		$t0 = 1900000000;
		// Window [t0, t0 + 300].
		list( $learner_a, $a ) = $this->attempt( $t0 - 600 + 100 );  // Deadline t0 + 100, rejected at t0 + 50.
		list( , $b )           = $this->attempt( $t0 - 600 + 100 );  // Deadline in the window, no write rejected.
		list( , $c )           = $this->attempt( $t0 - 600 + 400 );  // Deadline after the window end.
		list( , $e )           = $this->attempt( $t0 - 600 + 10 );   // Rejected only after deadline + grace.
		$db                    = Database::current();
		$hash_a                = (string) $db->scalar( $db->prepare( 'SELECT snapshot_hash FROM `' . $db->table( 'ccap_exam_session' ) . '` WHERE id = %d', $a ) );

		MaintenanceWindow::record( '/course-captain/v1/probe', $t0 );
		MaintenanceWindow::record( self::answer_route( $a ), $t0 + 50 );
		MaintenanceWindow::record( '/course-captain/v1/exam-sessions/' . $c . '/submit', $t0 + 60 );
		MaintenanceWindow::record( self::answer_route( $e ), $t0 + 20 );
		MaintenanceWindow::record( self::answer_route( $a ), $t0 + 90 ); // The first rejection counts.
		self::assertTrue( MaintenanceWindow::is_open() );
		self::assertSame( $t0, get_option( MaintenanceWindow::OPTION )['start'] );
		self::assertSame( $t0 + 50, get_option( MaintenanceWindow::OPTION )['sessions'][ $a ] );

		self::assertSame( 1, MaintenanceWindow::close( $t0 + 300 ) );
		self::assertFalse( MaintenanceWindow::is_open() );
		self::assertSame( 0, MaintenanceWindow::close( $t0 + 400 ), 'closed once' );

		self::assertSame( $t0 + 300 + 120, self::deadline( $a ), 'window end + 120 s' );
		self::assertSame( $t0 + 100, self::deadline( $b ), 'no rejected write' );
		self::assertSame( $t0 + 400, self::deadline( $c ), 'deadline after the window' );
		self::assertSame( $t0 + 10, self::deadline( $e ), 'rejected after deadline + grace' );
		self::assertSame( $hash_a, (string) $db->scalar( $db->prepare( 'SELECT snapshot_hash FROM `' . $db->table( 'ccap_exam_session' ) . '` WHERE id = %d', $a ) ), 'snapshot unchanged' );
		self::assertSame( 1, self::extension_audits() );

		$sessions = ExamSessions::current();
		$sessions->set_now( $t0 + 350 );
		self::assertTrue( $sessions->save_answer( Actor::user( $learner_a ), $a, 1, array( 'A' ) )['applied'], 'buffered answer after the old deadline counts' );
		$sessions->expire_due();
		self::assertSame( 'in_progress', (string) $db->scalar( $db->prepare( 'SELECT status FROM `' . $db->table( 'ccap_exam_session' ) . '` WHERE id = %d', $a ) ), 'not expired before the new deadline' );

		// Long window: at most 30 min extension.
		list( , $d ) = $this->attempt( $t0 - 600 + 100 );
		MaintenanceWindow::record( self::answer_route( $d ), $t0 + 10 );
		self::assertSame( 1, MaintenanceWindow::close( $t0 + 7200 ) );
		self::assertSame( $t0 + 100 + 1800, self::deadline( $d ), 'capped at 30 min' );
		$sessions->set_now( null );
	}

	/**
	 * MIG-015 end to end: in W1 the exam write gets 503 and is logged; the
	 * migration run that makes the schema current again closes the window
	 * and extends the deadline. A window the run did not close is closed by
	 * the first request after W1.
	 *
	 * @group MIG-015
	 * @group E-173
	 */
	public function test_MIG_015_rest_rejection_logged_and_closed_after_w1(): void {
		$now          = time();
		list( , $a )  = $this->attempt( $now - 603 ); // Deadline 3 s ago, still within grace.
		$migrator     = Migrator::for_current_site();
		$current_hash = (string) get_option( Migrator::FINGERPRINT );

		update_option( Migrator::FINGERPRINT, 'stale' );
		$response = $migrator->filter_rest_maintenance( null, null, new \WP_REST_Request( 'PUT', self::answer_route( $a ) ) );
		self::assertInstanceOf( \WP_REST_Response::class, $response );
		self::assertSame( 503, $response->get_status() );
		self::assertSame( 'migration', $response->get_data()['data']['details']['reason'] );
		self::assertArrayHasKey( $a, get_option( MaintenanceWindow::OPTION )['sessions'] );

		$migrator->run( MigrationTrigger::CONTEXT_CRON );
		self::assertSame( $current_hash, get_option( Migrator::FINGERPRINT ) );
		self::assertFalse( MaintenanceWindow::is_open(), 'closed by the run' );
		self::assertGreaterThanOrEqual( $now + 120, self::deadline( $a ) );
		self::assertLessThanOrEqual( time() + 120, self::deadline( $a ) );

		// Window left open (for example closed by another process that crashed): the next request closes it.
		list( , $b ) = $this->attempt( time() - 600 );
		update_option( Migrator::FINGERPRINT, 'stale' );
		$migrator->filter_rest_maintenance( null, null, new \WP_REST_Request( 'POST', '/course-captain/v1/exam-sessions/' . $b . '/submit' ) );
		update_option( Migrator::FINGERPRINT, $current_hash );
		$migrator->on_request();
		self::assertFalse( MaintenanceWindow::is_open() );
		self::assertGreaterThan( time() + 60, self::deadline( $b ) );
		self::assertSame( 2, self::extension_audits() );
	}

	/**
	 * MIG-027 / E-174: an auto-update of Course Captain waits while `strict`
	 * attempts run, at most 24 h; manual updates, other plugins and attempts
	 * in practice mode are never affected.
	 *
	 * @group MIG-027
	 * @group E-174
	 */
	public function test_MIG_027_auto_update_deferred_during_strict_exams(): void {
		$base  = plugin_basename( COURSE_CAPTAIN_FILE );
		$item  = (object) array( 'plugin' => $base );
		$other = (object) array( 'plugin' => 'other/other.php' );
		$t0    = 1900000000;

		self::assertTrue( AutoUpdateDeferral::filter( true, $item, $base, $t0 ), 'no attempt running' );
		self::assertFalse( get_option( AutoUpdateDeferral::OPTION ) );

		list( , $session ) = $this->attempt( time() );
		self::assertFalse( apply_filters( 'auto_update_plugin', true, $item ), 'filter registered' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core hook under test.
		delete_option( AutoUpdateDeferral::OPTION );

		self::assertFalse( AutoUpdateDeferral::filter( true, $item, $base, $t0 ), 'deferred' );
		self::assertSame( $t0, (int) get_option( AutoUpdateDeferral::OPTION ) );
		self::assertFalse( AutoUpdateDeferral::filter( true, $item, $base, $t0 + 23 * 3600 ), 'still under 24 h' );
		self::assertTrue( AutoUpdateDeferral::filter( true, $item, $base, $t0 + 24 * 3600 ), 'runs after 24 h' );
		self::assertNull( AutoUpdateDeferral::filter( null, $item, $base, $t0 ), 'plugin list / manual: unchanged' );
		self::assertFalse( AutoUpdateDeferral::filter( false, $item, $base, $t0 ), 'auto-update off stays off' );
		self::assertTrue( AutoUpdateDeferral::filter( true, $other, $base, $t0 ), 'other plugins' );

		// After the update (T-2) the clock starts again.
		self::assertNotFalse( has_action( 'upgrader_process_complete', array( Plugin::instance(), 'on_upgrader_process_complete' ) ) );
		Plugin::instance()->on_upgrader_process_complete(
			null,
			array(
				'type'    => 'plugin',
				'plugins' => array( $base ),
			)
		);
		self::assertFalse( get_option( AutoUpdateDeferral::OPTION ) );

		// Practice mode does not defer; the clock is reset when no strict attempt runs.
		AutoUpdateDeferral::filter( true, $item, $base, $t0 );
		$db = Database::current();
		$db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_exam_session' ) . "` SET snapshot = JSON_SET(snapshot, '$.timing.timer_mode', 'practice') WHERE id = %d", $session ) );
		self::assertTrue( AutoUpdateDeferral::filter( true, $item, $base, $t0 + 60 ) );
		self::assertFalse( get_option( AutoUpdateDeferral::OPTION ) );
	}
}
