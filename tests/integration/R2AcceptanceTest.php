<?php
/**
 * R2-05 / R2-06: acceptance of the R2 features across their licence and
 * privacy boundaries (notes R2-01, assignments R1-46 = R2-02, course
 * duplication and templates R2-03, builder workflow R2-04).
 *
 * Closes the gaps of the per-feature catalogues (R0-12 gate D-2) found in
 * the R2-06 review: object rights across users, courses, trainers and
 * authors; missing nonces; personal data in duplicates and templates;
 * grader erasure; network-wide account deletion on multisite (MS-018);
 * orphaned notes after a downgrade (RT-46, E-90); a newer schema left
 * alone: normal operation with a compatible code, maintenance below the
 * compatibility mark, re-upgrade (MIG-019 a–c, R2-06 O-1); uninstall with
 * the uploaded files; privacy text.
 * Matrix: docs/r2/R2-06-nachweis.md.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Access\ProtectedFiles;
use CourseCaptain\Activity\ActivityService;
use CourseCaptain\Admin\AuthoringService;
use CourseCaptain\Admin\EditorScreens;
use CourseCaptain\Admin\LessonQuestions;
use CourseCaptain\Admin\MigrationNotice;
use CourseCaptain\Admin\Notices;
use CourseCaptain\Admin\ModuleLessons;
use CourseCaptain\Assignment\AssignmentService;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Course\CoursePublisher;
use CourseCaptain\Course\CourseStructure;
use CourseCaptain\Course\CourseTemplates;
use CourseCaptain\Course\ObjectIdentity;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Kernel\UninstallManifest;
use CourseCaptain\Kernel\Uninstaller;
use CourseCaptain\Kernel\CronHooks;
use CourseCaptain\Learning\Notes;
use CourseCaptain\Ops\HealthChecks;
use CourseCaptain\Ops\MigrateCommand;
use CourseCaptain\Ops\OpsStatus;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Privacy\DataExport;
use CourseCaptain\Privacy\PrivacyService;
use CourseCaptain\Privacy\RetentionService;
use CourseCaptain\Question\QuestionRepository;
use CourseCaptain\Question\QuestionTypes;
use CourseCaptain\Storage\Database;
use CourseCaptain\Storage\MigrationTrigger;
use CourseCaptain\Storage\Migrator;
use CourseCaptain\Storage\Schema;
use CourseCaptain\Storage\StepLog;

/**
 * Two authors with one course each (C-A: text lesson LA1 and assignment
 * LA2; C-B: assignment LB1), learners L1 (C-A and C-B) and L2 (C-A only),
 * trainer TA on C-A and TB on C-B.
 *
 * @group R2-05
 * @group R2-06
 */
final class R2AcceptanceTest extends SchemaTestCase {

	/**
	 * Users by role key (admin, author_a, author_b, l1, l2, ta, tb).
	 *
	 * @var array<string, int>
	 */
	private array $u = array();

	/**
	 * Course C-A.
	 *
	 * @var int
	 */
	private int $ca;

	/**
	 * Course C-B.
	 *
	 * @var int
	 */
	private int $cb;

	/**
	 * Module of C-A.
	 *
	 * @var int
	 */
	private int $ma;

	/**
	 * Lessons LA1 (text), LA2 (assignment), LB1 (assignment).
	 *
	 * @var array<string, int>
	 */
	private array $l = array();

	/**
	 * Temporary files.
	 *
	 * @var list<string>
	 */
	private array $tmp = array();

	/**
	 * Fixture.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		$this->u['admin'] = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		foreach ( array( 'author_a' => 'ccap_author', 'author_b' => 'ccap_author', 'l1' => 'subscriber', 'l2' => 'subscriber', 'ta' => 'ccap_trainer', 'tb' => 'ccap_trainer' ) as $key => $role ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			$this->u[ $key ] = (int) self::factory()->user->create(
				array(
					'role'       => $role,
					'user_email' => 'r2-' . $key . '-' . wp_generate_password( 6, false ) . '@example.org',
				)
			);
		}
		PolicyService::flush();
		$world    = $this->world( $this->u['author_a'], array( 'LA1' => 'lesson', 'LA2' => 'assignment' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->ca = $world['course'];
		$this->ma = $world['module'];
		$this->l  = $world['lessons'];
		$world    = $this->world( $this->u['author_b'], array( 'LB1' => 'assignment' ) );
		$this->cb = $world['course'];
		$this->l += $world['lessons'];
		$this->grant( $this->u['l1'], $this->ca );
		$this->grant( $this->u['l1'], $this->cb );
		$this->grant( $this->u['l2'], $this->ca );
		$this->staff( $this->u['ta'], $this->ca );
		$this->staff( $this->u['tb'], $this->cb );
	}

	/**
	 * Remove temporary files and REST globals.
	 */
	public function tear_down(): void {
		unset( $GLOBALS['wp_rest_auth_cookie'], $_REQUEST['_wpnonce'], $_GET['post'], $_GET['_wpnonce'], $_REQUEST['post'] );
		foreach ( $this->tmp as $file ) {
			if ( is_file( $file ) ) {
				wp_delete_file( $file );
			}
		}
		// Table of the simulated later release (MIG-019 b), also after a failed assertion.
		$GLOBALS['wpdb']->query( 'DROP TABLE IF EXISTS `' . $GLOBALS['wpdb']->prefix . 'ccap_future_probe`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Fixed test table name.
		parent::tear_down();
	}

	// ------------------------------------------------------------------
	// Fixture helpers.
	// ------------------------------------------------------------------

	/**
	 * Published course of an author with one module and lessons.
	 *
	 * @param int                   $author  Author.
	 * @param array<string, string> $lessons Title → `lesson` | `assignment`.
	 * @return array{course: int, module: int, lessons: array<string, int>}
	 */
	private function world( int $author, array $lessons ): array {
		$admin  = Actor::user( $this->u['admin'] );
		$course = $this->post( 'ccap_course', 'Course of ' . $author, 0, $author );
		$module = $this->post( 'ccap_module', 'Module of ' . $author, 0, $author );
		CourseStructure::current()->assign_module( $admin, $course, $module );
		$out = array();
		foreach ( $lessons as $title => $kind ) {
			$lesson        = $this->post( 'ccap_lesson', $title, $module, $author );
			$out[ $title ] = $lesson;
			if ( 'assignment' === $kind ) {
				ActivityService::current()->define(
					$admin,
					$lesson,
					'assignment',
					array(
						'submission_type' => 'text_and_file',
						'max_points'      => 10,
					),
					array( 'type' => 'graded' )
				);
			} else {
				ActivityService::current()->define( $admin, $lesson, 'lesson', array(), array( 'type' => 'manual_confirm' ) );
			}
		}
		CoursePublisher::current()->publish( $admin, $course );
		PolicyService::flush();
		return array(
			'course'  => $course,
			'module'  => $module,
			'lessons' => $out,
		);
	}

	/**
	 * Published post.
	 *
	 * @param string $type      Post type.
	 * @param string $title     Title.
	 * @param int    $parent_id Parent.
	 * @param int    $author    Author.
	 * @return int
	 */
	private function post( string $type, string $title, int $parent_id, int $author ): int {
		return (int) wp_insert_post(
			array(
				'post_type'    => $type,
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => $title . ' text.',
				'post_parent'  => $parent_id,
				'post_author'  => $author,
			)
		);
	}

	/**
	 * Active manual grant.
	 *
	 * @param int $user   User.
	 * @param int $course Course.
	 * @return void
	 */
	private function grant( int $user, int $course ): void {
		$db = Database::current();
		$db->insert(
			'ccap_grant',
			array(
				'uid'         => $db->uuid(),
				'user_id'     => $user,
				'course_id'   => $course,
				'status'      => 'active',
				'source_type' => 'manual',
				'source_id'   => $db->uuid(),
			),
			array( 'created_at', 'updated_at' )
		);
		PolicyService::flush();
	}

	/**
	 * Trainer assignment.
	 *
	 * @param int $user   Trainer.
	 * @param int $course Course.
	 * @return void
	 */
	private function staff( int $user, int $course ): void {
		Database::current()->insert(
			'ccap_course_staff',
			array(
				'course_id' => $course,
				'user_id'   => $user,
				'role'      => 'trainer',
				'group_id'  => 0,
			),
			array( 'created_at', 'updated_at' )
		);
		PolicyService::flush();
	}

	/**
	 * Small valid PDF in a temporary file.
	 *
	 * @return string
	 */
	private function pdf(): string {
		$path = (string) wp_tempnam( 'ccap-r2' );
		file_put_contents( $path, "%PDF-1.4\n1 0 obj<<>>endobj\n%" . str_repeat( 'A', 1500 ) . "\ntrailer<<>>\n%%EOF\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test fixture.
		$this->tmp[] = $path;
		return $path;
	}

	/**
	 * Draft with text and one file of a learner.
	 *
	 * @param int    $user   Learner.
	 * @param int    $course Course.
	 * @param string $lesson Lesson key.
	 * @return array{uid: string, media: string, path: string}
	 */
	private function submission( int $user, int $course, string $lesson ): array {
		$service = AssignmentService::current();
		$draft   = $service->save_draft( Actor::user( $user ), $course, $this->l[ $lesson ], 'Answer of ' . $user );
		$file    = $service->add_file( Actor::user( $user ), $draft['submission_uid'], $this->pdf(), 'answer.pdf', 'application/pdf' );
		$path    = ProtectedFiles::current()->prepare( Actor::user( $user ), $file['file']['media_uid'] )['path'];
		return array(
			'uid'   => $draft['submission_uid'],
			'media' => $file['file']['media_uid'],
			'path'  => $path,
		);
	}

	/**
	 * Expect a CourseException with one of the codes.
	 *
	 * @param callable $call  Call.
	 * @param array    $codes Allowed codes.
	 * @phpstan-param list<string> $codes
	 * @return CourseException
	 */
	private static function rejected( callable $call, array $codes ): CourseException {
		try {
			$call();
		} catch ( CourseException $e ) {
			self::assertContains( $e->error_code, $codes, $e->getMessage() );
			return $e;
		}
		self::fail( 'expected ' . implode( '|', $codes ) );
	}

	/**
	 * Row count.
	 *
	 * @param string $table Table without prefix.
	 * @param string $where Condition.
	 * @return int
	 */
	private static function rows( string $table, string $where = '1=1' ): int {
		$db = Database::current();
		return (int) $db->scalar( 'SELECT COUNT(*) FROM `' . $db->table( $table ) . '` WHERE ' . $where ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Test helper with fixed conditions.
	}

	/**
	 * REST call as the current user.
	 *
	 * @param string               $method Method.
	 * @param string               $path   Path below the namespace.
	 * @param array<string, mixed> $params Parameters.
	 * @return \WP_REST_Response
	 */
	private static function rest( string $method, string $path, array $params = array() ): \WP_REST_Response {
		$request = new \WP_REST_Request( $method, '/course-captain/v1' . $path );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_do_request( $request );
	}

	/**
	 * Course UID.
	 *
	 * @param int $course Course.
	 * @return string
	 */
	private static function uid( int $course ): string {
		return ( new ObjectIdentity( Database::current() ) )->ensure( get_post( $course ) );
	}

	// ------------------------------------------------------------------
	// R2-06: rights (IDOR) per feature.
	// ------------------------------------------------------------------

	/**
	 * R2-06-R1 (assignments, IDOR): another learner, a lesson of another
	 * course, a trainer and an author of another course never reach a
	 * submission or its file; the assigned trainer does.
	 *
	 * @group R2-06-R1
	 */
	public function test_assignment_rights_across_users_courses_and_trainers(): void {
		$service = AssignmentService::current();
		$l1      = Actor::user( $this->u['l1'] );
		$l2      = Actor::user( $this->u['l2'] );
		$sub     = $this->submission( $this->u['l1'], $this->ca, 'LA2' );

		// Another learner of the same course: every object route is 404, nothing changes.
		foreach ( array(
			'detail' => fn() => $service->detail( $l2, $sub['uid'] ),
			'submit' => fn() => $service->submit( $l2, $sub['uid'] ),
			'file'   => fn() => $service->add_file( $l2, $sub['uid'], $this->pdf(), 'x.pdf', 'application/pdf' ),
			'remove' => fn() => $service->remove_file( $l2, $sub['uid'], $sub['media'] ),
			'draft'  => fn() => $service->save_draft( $l2, $this->ca, $this->l['LA2'], 'hijack', $sub['uid'] ),
			'grade'  => fn() => $service->grade( $l2, $sub['uid'], 'grade', 1000, '', '', 'r2-key-l2' ),
		) as $label => $call ) {
			$e = self::rejected( $call, array( 'ccap_not_found', 'ccap_forbidden' ) );
			self::assertContains( $e->status, array( 403, 404 ), $label );
		}
		self::rejected( fn() => ProtectedFiles::current()->prepare( $l2, $sub['media'] ), array( 'ccap_not_found' ) );
		self::assertSame( 'Answer of ' . $this->u['l1'], (string) Database::current()->scalar( Database::current()->prepare( 'SELECT text_answer FROM `' . Database::current()->table( 'ccap_assignment_submission' ) . '` WHERE uid = %s', $sub['uid'] ) ) );
		self::assertSame( 1, self::rows( 'ccap_assignment_file' ) );

		// Cross-course: a lesson of C-A addressed under C-B (and vice versa) is unknown.
		self::rejected( fn() => $service->view( $l1, $this->cb, $this->l['LA2'] ), array( 'ccap_not_found' ) );
		// A lesson outside the addressed course counts as removed from it (REV-048): read-only, 4xx, nothing written.
		foreach ( array( array( $this->cb, 'LA2' ), array( $this->ca, 'LB1' ) ) as $pair ) {
			$e = self::rejected( fn() => $service->save_draft( $l1, $pair[0], $this->l[ $pair[1] ], 'x' ), array( 'ccap_not_found', 'ccap_submission_not_editable' ) );
			self::assertContains( $e->status, array( 404, 409 ) );
		}
		self::assertSame( 1, self::rows( 'ccap_assignment_submission' ), 'no chain under the wrong course' );
		// Without access to C-B no chain is started.
		self::assertSame( 403, self::rejected( fn() => $service->save_draft( $l2, $this->cb, $this->l['LB1'], 'x' ), array( 'ccap_content_locked', 'ccap_access_denied' ) )->status );

		// Submitted: the trainer of C-A sees it, the trainer and the author of C-B do not.
		$service->submit( $l1, $sub['uid'] );
		$ta = Actor::user( $this->u['ta'] );
		$tb = Actor::user( $this->u['tb'] );
		self::assertSame( $sub['uid'], $service->detail( $ta, $sub['uid'] )['uid'] );
		self::assertSame( 200, ProtectedFiles::current()->prepare( $ta, $sub['media'] )['status'] );
		foreach ( array( $tb, Actor::user( $this->u['author_b'] ) ) as $foreign ) {
			self::rejected( fn() => $service->detail( $foreign, $sub['uid'] ), array( 'ccap_not_found', 'ccap_forbidden' ) );
			self::rejected( fn() => $service->grade( $foreign, $sub['uid'], 'grade', 1000, '', '', 'r2-key-' . $foreign->user_id ), array( 'ccap_not_found', 'ccap_forbidden' ) );
			self::rejected( fn() => ProtectedFiles::current()->prepare( $foreign, $sub['media'] ), array( 'ccap_not_found' ) );
			self::assertNotContains( $sub['uid'], array_column( $service->queue( $foreign, null )['items'] ?? array(), 'submission_uid' ) );
		}
		$queue = $service->queue( $tb, null );
		self::assertSame( 0, (int) ( $queue['total'] ?? count( $queue['items'] ?? array() ) ), 'the C-B queue does not list C-A' );
		self::assertSame( 0, self::rows( 'ccap_assignment_grade' ), 'no foreign evaluation' );
	}

	/**
	 * R2-06-R2 (all new REST write routes, nonce missing): a cookie request
	 * without `X-WP-Nonce` runs anonymously and every new write route of
	 * R2 answers 401 `ccap_auth_required`; nothing is written.
	 *
	 * @group R2-06-R2
	 */
	public function test_new_rest_write_routes_without_nonce(): void {
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core hook.
		wp_set_current_user( $this->u['l1'] );
		$note = Notes::current()->create( Actor::user( $this->u['l1'] ), $this->ca, $this->l['LA1'], 'kept' );
		$sub  = $this->submission( $this->u['l1'], $this->ca, 'LA2' );

		$GLOBALS['wp_rest_auth_cookie'] = true; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Core global of the cookie check.
		unset( $_REQUEST['_wpnonce'] );
		self::assertTrue( rest_cookie_check_errors( null ) );
		self::assertSame( 0, get_current_user_id(), 'without nonce the cookie does not authenticate' );
		$before = array( self::rows( 'ccap_note' ), self::rows( 'ccap_assignment_submission' ), self::rows( 'ccap_assignment_grade' ), (int) wp_count_posts( 'ccap_course' )->draft );
		foreach ( array(
			array( 'POST', '/courses/' . self::uid( $this->ca ) . '/lessons/' . $this->l['LA1'] . '/notes', array( 'body' => 'x' ) ),
			array( 'PUT', '/me/notes/' . $note['uid'], array( 'body' => 'x' ) ),
			array( 'DELETE', '/me/notes/' . $note['uid'], array() ),
			array( 'PUT', '/courses/' . $this->ca . '/assignments/' . $this->l['LA2'] . '/draft', array( 'text' => 'x' ) ),
			array( 'POST', '/assignment-submissions/' . $sub['uid'] . '/submit', array() ),
			array( 'DELETE', '/assignment-submissions/' . $sub['uid'] . '/files/' . $sub['media'], array() ),
			array( 'PUT', '/assignment-submissions/' . $sub['uid'] . '/grade', array( 'action' => 'grade', 'points_milli' => 1000 ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			array( 'POST', '/courses/' . $this->ca . '/duplicate', array() ),
			array( 'POST', '/course-templates/structured', array() ),
		) as $call ) {
			$response = self::rest( $call[0], $call[1], $call[2] );
			self::assertSame( 401, $response->get_status(), $call[0] . ' ' . $call[1] );
			self::assertSame( 'ccap_auth_required', $response->get_data()['code'] ?? '', $call[1] );
		}
		self::assertSame( $before, array( self::rows( 'ccap_note' ), self::rows( 'ccap_assignment_submission' ), self::rows( 'ccap_assignment_grade' ), (int) wp_count_posts( 'ccap_course' )->draft ) );

		// A wrong nonce is refused before any route runs.
		$_REQUEST['_wpnonce'] = 'invalid';
		$refused              = rest_cookie_check_errors( null );
		self::assertInstanceOf( \WP_Error::class, $refused );
		self::assertSame( 403, $refused->get_error_data()['status'] );
	}

	/**
	 * R2-06-R3 (course duplicate, admin-post): missing, invalid or foreign
	 * nonce stops the handler before anything is copied.
	 *
	 * @group R2-06-R3
	 */
	public function test_duplicate_admin_post_requires_its_nonce(): void {
		wp_set_current_user( $this->u['author_a'] );
		$courses = self::rows( 'ccap_audit_log', "action = 'course_duplicated'" );
		$count   = count( get_posts( array( 'post_type' => 'ccap_course', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		foreach ( array( null, 'invalid', wp_create_nonce( 'ccap_duplicate_course_' . $this->cb ) ) as $nonce ) {
			$_GET['post']     = (string) $this->ca;
			$_REQUEST['post'] = (string) $this->ca;
			unset( $_REQUEST['_wpnonce'], $_GET['_wpnonce'] );
			if ( null !== $nonce ) {
				$_REQUEST['_wpnonce'] = $nonce;
				$_GET['_wpnonce']     = $nonce;
			}
			try {
				EditorScreens::handle_duplicate_course();
				self::fail( 'the handler must stop' );
			} catch ( \WPDieException $e ) {
				self::assertNotSame( '', $e->getMessage() );
			}
		}
		self::assertSame( $courses, self::rows( 'ccap_audit_log', "action = 'course_duplicated'" ) );
		self::assertCount( $count, get_posts( array( 'post_type' => 'ccap_course', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
	}

	/**
	 * R2-06-R4 (builder workflow, cross-author): author B cannot link a
	 * question to author A's lesson, use A's question, reorder A's lessons,
	 * duplicate A's question, or restore a revision of another question;
	 * a lesson nonce does not authorise another lesson.
	 *
	 * @group R2-06-R4
	 */
	public function test_builder_rights_across_authors(): void {
		$a       = Actor::user( $this->u['author_a'] );
		$b       = Actor::user( $this->u['author_b'] );
		$created = LessonQuestions::quick_create(
			$a,
			$this->l['LA1'],
			array(
				'type'    => QuestionTypes::SINGLE,
				'text'    => 'Own question of A?',
				'choices' => "* Yes\nNo",
				'publish' => '1',
			)
		);
		$qa      = $created['question'];
		self::assertGreaterThan( 0, $qa );
		$qb    = LessonQuestions::quick_create(
			$b,
			$this->l['LB1'],
			array(
				'type'    => QuestionTypes::SINGLE,
				'text'    => 'Own question of B?',
				'choices' => "* Yes\nNo",
				'publish' => '1',
			)
		)['question'];
		$links = self::rows( 'ccap_activity_question' );

		self::rejected( fn() => LessonQuestions::attach( $b, $this->l['LA1'], $qb ), array( 'ccap_forbidden', 'ccap_not_found' ) );
		self::rejected( fn() => LessonQuestions::attach( $b, $this->l['LB1'], $qa ), array( 'ccap_forbidden', 'ccap_not_found' ) );
		self::rejected( fn() => LessonQuestions::update( $b, $this->l['LA1'], array(), array( $qa ) ), array( 'ccap_forbidden', 'ccap_not_found' ) );
		self::rejected(
			fn() => LessonQuestions::quick_create(
				$b,
				$this->l['LA1'],
				array(
					'type' => QuestionTypes::SINGLE,
					'text' => 'Injected?',
				)
			),
			array( 'ccap_forbidden', 'ccap_not_found' )
		);
		self::rejected( fn() => QuestionRepository::current()->duplicate( $b, $qa ), array( 'ccap_forbidden', 'ccap_not_found' ) );
		self::assertSame( $links, self::rows( 'ccap_activity_question' ), 'nothing linked or unlinked' );

		// Restore only within the same question.
		$rev_b = (int) Database::current()->scalar( Database::current()->prepare( 'SELECT id FROM `' . Database::current()->table( 'ccap_question_revision' ) . '` WHERE question_id = %d ORDER BY id LIMIT 1', $qb ) );
		self::rejected( fn() => QuestionRepository::current()->restore( $a, $qa, $rev_b ), array( 'ccap_not_found' ) );
		self::rejected( fn() => QuestionRepository::current()->restore( $b, $qa, $rev_b ), array( 'ccap_forbidden', 'ccap_not_found' ) );

		// Panel saves: the nonce of B's lesson does not open A's lesson; B cannot reorder A's module.
		$messages = LessonQuestions::save(
			$this->l['LA1'],
			array(
				LessonQuestions::NONCE => wp_create_nonce( LessonQuestions::nonce_action( $this->l['LB1'] ) ),
				'ccap_lq_add'          => $qb,
			),
			$this->u['author_b']
		);
		self::assertSame( array(), $messages );
		wp_set_current_user( $this->u['author_b'] );
		$lessons = CourseStructure::current()->lessons( $this->ma );
		$out     = ModuleLessons::save(
			$this->ma,
			array(
				ModuleLessons::NONCE => wp_create_nonce( ModuleLessons::nonce_action( $this->ma ) ),
				'ccap_ml'            => array(
					array(
						'lesson_id'  => $lessons[0]->ID,
						'menu_order' => '99',
					),
				),
			),
			$this->u['author_b']
		);
		self::assertStringContainsString( 'may not', implode( ' ', $out ) );
		self::assertSame( (int) $lessons[0]->menu_order, (int) get_post( $lessons[0]->ID )->menu_order );
		self::assertSame( $links, self::rows( 'ccap_activity_question' ) );
	}

	// ------------------------------------------------------------------
	// R2-06: export and eraser.
	// ------------------------------------------------------------------

	/**
	 * R2-06-P1 (export/eraser of assignments and notes together): the
	 * WordPress exporter and the self-service export file carry the notes
	 * and submissions (text, file metadata, evaluation with feedback) of
	 * the person only, never the grader; erasing the grader keeps the
	 * learner's evaluation without the grader; erasing the learner removes
	 * notes, submissions and the uploaded file.
	 *
	 * @group R2-06-P1
	 */
	public function test_export_and_erasure_of_notes_and_assignments(): void {
		$l1 = Actor::user( $this->u['l1'] );
		Notes::current()->create( $l1, $this->ca, $this->l['LA1'], 'My private thought' );
		Notes::current()->create( Actor::user( $this->u['l2'] ), $this->ca, $this->l['LA1'], 'Thought of L2' );
		$sub = $this->submission( $this->u['l1'], $this->ca, 'LA2' );
		AssignmentService::current()->submit( $l1, $sub['uid'] );
		AssignmentService::current()->grade( Actor::user( $this->u['ta'] ), $sub['uid'], 'grade', 8000, 'Well argued', '', 'r2-grade-0001' );
		$trainer_mail = (string) get_userdata( $this->u['ta'] )->user_email;

		$export = PrivacyService::export( (string) get_userdata( $this->u['l1'] )->user_email );
		$json   = (string) wp_json_encode( $export );
		$groups = array_count_values( array_column( $export['data'], 'group_id' ) );
		self::assertSame( 1, $groups['cc-notes'] ?? 0 );
		self::assertSame( 1, $groups['cc-submissions'] ?? 0 );
		self::assertSame( 1, $groups['cc-submission-files'] ?? 0 );
		self::assertSame( 1, $groups['cc-submission-grades'] ?? 0 );
		foreach ( array( 'My private thought', 'Answer of ' . $this->u['l1'], 'answer.pdf', 'Well argued' ) as $needle ) {
			self::assertStringContainsString( $needle, $json );
		}
		foreach ( array( 'Thought of L2', $trainer_mail, 'graded_by', (string) $sub['path'] ) as $needle ) {
			self::assertStringNotContainsString( $needle, $json );
		}

		// Self-service export file (GM-175) carries the same groups.
		DataExport::request( $l1 );
		self::assertSame( DataExport::READY, DataExport::generate( $this->u['l1'] ) );
		$file = (string) DataExport::path( (array) DataExport::job( $this->u['l1'] ) );
		$data = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Private export file.
		self::assertStringContainsString( 'My private thought', $data );
		self::assertStringContainsString( 'Well argued', $data );
		self::assertStringNotContainsString( 'Thought of L2', $data );

		// The trainer's export holds nothing of the learner.
		$trainer = (string) wp_json_encode( PrivacyService::export( $trainer_mail ) );
		self::assertStringNotContainsString( 'Well argued', $trainer );
		self::assertStringNotContainsString( 'My private thought', $trainer );

		// Erasing the grader keeps the learner's evaluation, without the grader.
		PrivacyService::erase( $trainer_mail );
		self::assertSame( 1, self::rows( 'ccap_assignment_grade', 'graded_by = 0' ) );
		self::assertSame( 0, self::rows( 'ccap_assignment_grade', 'graded_by = ' . $this->u['ta'] ) );
		self::assertSame( 1, self::rows( 'ccap_assignment_submission' ) );

		// Erasing the learner removes notes, submission, evaluation, file row and file.
		self::assertFileExists( $sub['path'] );
		PrivacyService::erase( (string) get_userdata( $this->u['l1'] )->user_email );
		self::assertSame( 0, self::rows( 'ccap_note', 'user_id = ' . $this->u['l1'] ) );
		self::assertSame( 1, self::rows( 'ccap_note' ), 'L2 keeps the own note' );
		self::assertSame( 0, self::rows( 'ccap_assignment_submission' ) );
		self::assertSame( 0, self::rows( 'ccap_assignment_grade' ) );
		self::assertSame( 0, self::rows( 'ccap_assignment_file' ) );
		self::assertFileDoesNotExist( $sub['path'] );
	}

	/**
	 * R2-06-P2 (duplicates and templates carry no personal data): with
	 * notes, a submission with a file, progress and staff on the source,
	 * neither the duplicate nor a template course adds a row to any
	 * personal table; copies hold only allowlisted meta and belong to the
	 * acting author.
	 *
	 * @group R2-06-P2
	 */
	public function test_duplicates_and_templates_carry_no_personal_data(): void {
		Notes::current()->create( Actor::user( $this->u['l1'] ), $this->ca, $this->l['LA1'], 'Not to be copied' );
		$sub = $this->submission( $this->u['l1'], $this->ca, 'LA2' );
		AssignmentService::current()->submit( Actor::user( $this->u['l1'] ), $sub['uid'] );
		$personal = array_values( array_diff( Schema::personal_data_tables(), array( 'ccap_audit_log', 'ccap_audit_identity' ) ) );
		$count    = static function () use ( $personal ): array {
			$out = array();
			foreach ( $personal as $table ) {
				$out[ $table ] = self::rows( $table );
			}
			return $out;
		};
		$before   = $count();

		$copy = AuthoringService::current()->duplicate_course( Actor::user( $this->u['author_a'] ), $this->ca )['course_id'];
		self::assertSame( $before, $count(), 'the duplicate writes no personal rows' );
		$posts = array( $copy );
		foreach ( CourseStructure::current()->modules( $copy ) as $module ) {
			$module_id = (int) $module['module_id'];
			$posts[]   = $module_id;
			foreach ( CourseStructure::current()->lessons( $module_id ) as $lesson ) {
				$posts[] = (int) $lesson->ID;
			}
		}
		self::assertCount( 4, $posts, 'course, module and two lessons copied' );
		$allowed = array_merge( \CourseCaptain\Course\CourseDuplicator::COURSE_META, \CourseCaptain\Course\CourseDuplicator::ITEM_META, UninstallManifest::POST_META );
		foreach ( $posts as $id ) {
			self::assertSame( $this->u['author_a'], (int) get_post( $id )->post_author );
			$keys = array_keys( (array) get_post_meta( $id ) );
			self::assertSame( array(), array_values( array_diff( $keys, $allowed ) ), 'only allowlisted meta on ' . $id );
			foreach ( (array) get_post_meta( $id ) as $values ) {
				foreach ( (array) $values as $value ) {
					self::assertStringNotContainsString( '@example.org', (string) $value );
				}
			}
			self::assertSame( 0, self::rows( 'ccap_note', 'lesson_id = ' . $id ) );
			self::assertSame( 0, self::rows( 'ccap_assignment_submission', 'activity_id = ' . $id ) );
		}

		$template = CourseTemplates::current()->install( Actor::user( $this->u['admin'] ), 'structured' );
		self::assertGreaterThan( 0, $template['course_id'] );
		self::assertSame( $before, $count(), 'the template writes no personal rows' );
		self::assertSame( $this->u['admin'], (int) get_post( $template['course_id'] )->post_author );
		$export = (string) wp_json_encode( PrivacyService::export( (string) get_userdata( $this->u['l1'] )->user_email ) );
		self::assertStringContainsString( 'Not to be copied', $export, 'the source note stays with its author' );
	}

	// ------------------------------------------------------------------
	// R2-06: retention, migration, uninstall, privacy text.
	// ------------------------------------------------------------------

	/**
	 * R2-06-RT1 (RT-46, E-90): notes of an account deleted while no eraser
	 * for notes ran (older plugin after a downgrade, plugin inactive) are
	 * removed by the next retention run; notes of existing accounts stay
	 * however old they are.
	 *
	 * @group R2-06-RT1
	 * @group RT-46
	 */
	public function test_orphaned_notes_are_removed_by_retention(): void {
		$db = Database::current();
		Notes::current()->create( Actor::user( $this->u['l1'] ), $this->ca, $this->l['LA1'], 'Kept' );
		Notes::current()->create( Actor::user( $this->u['l2'] ), $this->ca, $this->l['LA1'], 'Orphaned' );
		$db->execute( 'UPDATE `' . $db->table( 'ccap_note' ) . "` SET created_at = '2001-01-01 00:00:00', updated_at = '2001-01-01 00:00:00'" );
		// The account goes without Course Captain's hooks (as with a 1.0.0 plugin, which knows no notes).
		$db->wpdb()->delete( $db->wpdb()->users, array( 'ID' => $this->u['l2'] ) );
		clean_user_cache( $this->u['l2'] );
		self::assertSame( 1, self::rows( 'ccap_note', 'user_id = ' . $this->u['l2'] ) );

		$result = RetentionService::run( time() );

		self::assertSame( 1, $result['RT-46_orphan_notes'] );
		self::assertSame( 0, self::rows( 'ccap_note', 'user_id = ' . $this->u['l2'] ) );
		self::assertSame( 1, self::rows( 'ccap_note', 'user_id = ' . $this->u['l1'] ), 'notes of existing accounts are never aged out' );
		self::assertSame( 1, self::rows( 'ccap_audit_log', "action = 'retention_applied' AND object_id = 'RT-46_orphan_notes'" ) );
		self::assertSame( 0, RetentionService::run( time() )['RT-46_orphan_notes'], 'second run without effect' );
	}

	/**
	 * R2-06-M1 (schema 1.1.0, E-90 / MIG-019 a): the step is Expand only
	 * (one new table, no key from or to it, `COMPAT_MIN` stays 1.0.0); a
	 * newer schema is left alone (no DDL, notes kept); an older stored
	 * version with an existing note table migrates without touching the notes.
	 *
	 * @group R2-06-M1
	 * @group MIG-019
	 */
	public function test_schema_1_1_0_expand_only_and_downgrade_rules(): void {
		self::assertSame( '1.0.0', Schema::COMPAT_MIN, 'R1 code (1.0.0) may run on the 1.1.0 schema' );
		self::assertTrue( version_compare( Schema::VERSION, '1.1.0', '>=' ), 'notes arrived with 1.1.0; later steps are additive too' );
		foreach ( Schema::foreign_keys() as $fk ) {
			self::assertNotContains( 'ccap_note', array( $fk['table'], $fk['ref_table'] ), 'no key from or to the note table' );
		}
		Notes::current()->create( Actor::user( $this->u['l1'] ), $this->ca, $this->l['LA1'], 'Survives' );

		// A newer schema this code is not compatible with (compat mark above the code, MIG-019 c): no action, maintenance.
		update_option( Migrator::DB_VERSION, '99.0.0+abcdefabcdef' );
		update_option( Migrator::COMPAT_MIN, '99.0.0' );
		delete_option( Migrator::FINGERPRINT );
		self::assertFalse( Plugin::schema_ready(), 'incompatible: maintenance' );
		self::assertSame( array( 503, 'schema_newer' ), self::write_gate( Migrator::for_current_site() ) );
		self::assertSame(
			MigrationTrigger::NONE,
			MigrationTrigger::action(
				MigrationTrigger::CONTEXT_ADMIN,
				array(
					'stored_version' => '99.0.0+abcdefabcdef',
					'code_version'   => Schema::db_version(),
				),
				time()
			)
		);
		$result = Migrator::for_current_site()->run( MigrationTrigger::CONTEXT_CLI );
		self::assertSame( 'newer', $result['status'] );
		self::assertSame( 'newer', Migrator::for_current_site()->report()['state'] );
		self::assertSame( '99.0.0+abcdefabcdef', get_option( Migrator::DB_VERSION ), 'stored version untouched' );
		self::assertSame( 1, self::rows( 'ccap_note' ) );

		// Re-upgrade from an older stored version with the table already there: notes kept.
		update_option( Migrator::DB_VERSION, '1.0.0+000000000000' );
		delete_option( Migrator::COMPAT_MIN );
		$result = Migrator::for_current_site()->run( MigrationTrigger::CONTEXT_CRON );
		self::assertSame( 'done', $result['status'], (string) $result['error'] );
		self::assertSame( Schema::db_version(), get_option( Migrator::DB_VERSION ) );
		self::assertSame( Schema::COMPAT_MIN, get_option( Migrator::COMPAT_MIN ) );
		self::assertSame( 1, self::rows( 'ccap_note' ), 'existing notes survive the re-run' );
		self::assertTrue( Plugin::schema_ready() );
	}

	/**
	 * MIG-019 b (E-90, R2-06 O-1): this code on the schema of a later
	 * Expand-only release (extra table, extra nullable column, a step of the
	 * later code still running) with `compat_min` ≤ this code runs normally:
	 * reads and writes work and leave the extra column empty, no DDL, the
	 * stored version, mark, fingerprint and step log stay untouched, the
	 * unknown step is ignored; Site Health "recommended", ops dashboard
	 * "info", an info admin notice, CLI exit 0.
	 *
	 * @group MIG-019
	 * @group E-90
	 */
	public function test_MIG_019_b_newer_compatible_schema_runs_normally(): void {
		$db    = Database::current();
		$l1    = Actor::user( $this->u['l1'] );
		$first = Notes::current()->create( $l1, $this->ca, $this->l['LA1'], 'Before the downgrade' );
		// The later release: one more table, one more nullable column, its own step still running.
		$db->execute( 'CREATE TABLE `' . $db->table( 'ccap_future_probe' ) . "` (id bigint(20) unsigned NOT NULL AUTO_INCREMENT, PRIMARY KEY (id)) ENGINE=InnoDB COMMENT='course-captain:core'" );
		$db->execute( 'ALTER TABLE `' . $db->table( 'ccap_note' ) . '` ADD COLUMN future_flag tinyint(1) NULL' );
		$db->execute( $db->prepare( 'INSERT INTO `' . $db->table( 'ccap_migration_step' ) . "` (step_id, module, kind, status, checksum, released_in, started_at) VALUES (%s, 'core', 'backfill', 'running', %s, '9.9.9', %s)", 'core:9001_future_backfill', str_repeat( 'a', 40 ), $db->now() ) );
		update_option( Migrator::DB_VERSION, '1.9.0+abcdefabcdef' );
		update_option( Migrator::COMPAT_MIN, '1.0.0' );
		update_option( Migrator::FINGERPRINT, 'later-release' );
		update_option( Migrator::BACKFILL_OPEN, array( 'core:9001_future_backfill' ) );
		$before = self::schema_state();
		$ddl    = self::count_ddl();

		$migrator = Migrator::for_current_site();
		self::assertSame( Schema::NEWER_COMPATIBLE, $migrator->downgrade_mode() );
		self::assertTrue( $migrator->operational() );
		self::assertTrue( Plugin::schema_ready() );
		$migrator->on_request();
		self::assertFalse( has_filter( 'rest_pre_dispatch', array( $migrator, 'filter_rest_maintenance' ) ), 'no write gate' );
		self::assertFalse( wp_next_scheduled( CronHooks::MIGRATE ), 'no migration scheduled' );
		self::assertNull( self::write_gate( $migrator ) );
		self::assertSame( MigrationTrigger::NONE, $migrator->dispatch( MigrationTrigger::CONTEXT_ADMIN ) );
		foreach ( array( MigrationTrigger::CONTEXT_CRON, MigrationTrigger::CONTEXT_ADMIN, MigrationTrigger::CONTEXT_CLI ) as $context ) {
			$result = $migrator->run( $context, MigrationTrigger::CONTEXT_CLI === $context );
			self::assertSame( Schema::NEWER_COMPATIBLE, $result['status'], $context );
			self::assertSame( array(), $result['dbdelta'], $context );
		}
		$cli = MigrateCommand::execute( $migrator, array() );
		self::assertSame( array( 0, 'newer_compatible' ), array( $cli['exit'], $cli['status'] ) );
		self::assertSame( 0, MigrateCommand::execute( $migrator, array( 'status' => '1' ) )['exit'] );

		// Normal reads and writes over REST.
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core hook.
		wp_set_current_user( $this->u['l1'] );
		$created = self::rest( 'POST', '/courses/' . self::uid( $this->ca ) . '/lessons/' . $this->l['LA1'] . '/notes', array( 'body' => 'Written by the older code' ) );
		self::assertSame( 201, $created->get_status(), (string) wp_json_encode( $created->get_data() ) );
		self::assertSame( 200, self::rest( 'PUT', '/me/notes/' . $first['uid'], array( 'body' => 'Changed by the older code' ) )->get_status() );
		$list = self::rest( 'GET', '/me/notes' );
		self::assertSame( 200, $list->get_status() );
		self::assertSame( 2, self::rows( 'ccap_note' ) );
		self::assertSame( 2, self::rows( 'ccap_note', 'future_flag IS NULL' ), 'the column of the later release stays empty' );
		self::assertSame( 1, self::rows( 'ccap_note', "body = 'Changed by the older code'" ) );

		// Health, ops dashboard, notice: informational only.
		$report = $migrator->report();
		self::assertSame( 'newer_compatible', $report['state'] );
		self::assertSame( '1.0.0', $report['compat_min'] );
		$health = HealthChecks::test_migration( $migrator );
		self::assertSame( 'recommended', $health['status'] );
		self::assertStringContainsString( 'runs normally', $health['label'] );
		$h02 = self::ops_check( 'H-02', $migrator );
		self::assertSame( 'info', $h02['status'] );
		self::assertStringContainsString( '(1.9.0)', $h02['label'] );
		wp_set_current_user( $this->u['admin'] );
		Notices::reset();
		self::assertTrue( MigrationNotice::maybe_add( $migrator ) );
		$notices = Notices::visible( $this->u['admin'] );
		self::assertSame( 'info', $notices[ MigrationNotice::CODE_NEWER_COMPATIBLE ]['severity'] ?? null );
		self::assertArrayNotHasKey( MigrationNotice::CODE, $notices );

		self::assertSame( 0, $ddl(), 'no DDL' );
		self::assertSame( $before, self::schema_state(), 'version, mark, fingerprint, gates and step log untouched' );
		self::assertArrayHasKey( 'ccap_future_probe', self::inspector()->tables() );
		self::assertContains( 'future_flag', self::inspector()->columns( 'ccap_note' ) );
	}

	/**
	 * MIG-019 c (E-90): code below the stored compatibility mark (a
	 * Contract release or more than the allowed distance) stays in
	 * maintenance: writes 503 `schema_newer`, background jobs paused, Site
	 * Health "critical", error notice, CLI exit 1, no DDL, nothing written.
	 * MIG-019 re-upgrade: after a compatible older code ran (simulated via
	 * the schema version seam), the current code is ready at once, runs no
	 * step again and keeps everything written meanwhile.
	 *
	 * @group MIG-019
	 * @group E-90
	 */
	public function test_MIG_019_c_incompatible_code_keeps_maintenance_and_reupgrade(): void {
		$attempts = self::attempts();
		$before   = self::schema_state();
		$ddl      = self::count_ddl();

		// Code of schema 0.9.0 < compat_min 1.0.0: maintenance.
		$old = ( new Migrator( Database::current(), '0.9.0' ) )->as_schema_version( '0.9.0' );
		Plugin::override_migration_runner( $old );
		self::assertSame( Schema::NEWER, $old->downgrade_mode() );
		self::assertFalse( $old->operational() );
		self::assertFalse( Plugin::schema_ready() );
		self::assertSame( array( 503, 'schema_newer' ), self::write_gate( $old ) );
		$response = $old->filter_rest_maintenance( null, null, new \WP_REST_Request( 'GET', '/course-captain/v1/me/notes' ) );
		self::assertNull( $response, 'reads pass' );
		self::assertSame( Schema::NEWER, $old->run( MigrationTrigger::CONTEXT_ADMIN )['status'] );
		$cli = MigrateCommand::execute( $old, array() );
		self::assertSame( array( 1, 'newer' ), array( $cli['exit'], $cli['status'] ) );
		self::assertSame( 1, MigrateCommand::execute( $old, array( 'status' => '1' ) )['exit'] );
		$health = HealthChecks::test_migration( $old );
		self::assertSame( 'critical', $health['status'] );
		self::assertStringContainsString( 'maintenance mode', $health['label'] );
		self::assertSame( 'fail', self::ops_check( 'H-02', $old )['status'] );
		wp_set_current_user( $this->u['admin'] );
		Notices::reset();
		self::assertTrue( MigrationNotice::maybe_add( $old ) );
		$notice = Notices::visible( $this->u['admin'] )[ MigrationNotice::CODE ] ?? array();
		self::assertSame( 'error', $notice['severity'] ?? null );
		self::assertStringContainsString( 'maintenance mode', $notice['message'] ?? '' );
		self::assertStringContainsString( '(' . Schema::VERSION . ')', $notice['message'] ?? '' );
		wp_clear_scheduled_hook( CronHooks::OUTBOX_DISPATCH );
		Plugin::run_outbox_dispatch();
		self::assertNotFalse( wp_next_scheduled( CronHooks::OUTBOX_DISPATCH ), 'background delivery postponed' );

		// Code of schema 1.1.0 ≥ compat_min 1.0.0: normal operation, writes pass.
		$compatible = ( new Migrator( Database::current(), '1.1.0' ) )->as_schema_version( '1.1.0' );
		Plugin::override_migration_runner( $compatible );
		self::assertFalse( $compatible->fingerprint_current() );
		self::assertTrue( Plugin::schema_ready() );
		self::assertNull( self::write_gate( $compatible ) );
		self::assertSame( Schema::NEWER_COMPATIBLE, $compatible->run( MigrationTrigger::CONTEXT_CRON )['status'] );
		Notes::current()->create( Actor::user( $this->u['l1'] ), $this->ca, $this->l['LA1'], 'Written by 1.1.0' );

		self::assertSame( 0, $ddl(), 'no DDL' );
		self::assertSame( $before, self::schema_state(), 'stored version, mark, fingerprint and step log untouched' );

		// Re-upgrade: the current code is back.
		Plugin::override_migration_runner( null );
		self::assertTrue( Plugin::schema_ready(), 'ready at once: nothing was changed meanwhile' );
		$again = Migrator::for_current_site()->run( MigrationTrigger::CONTEXT_CRON );
		self::assertContains( $again['status'], array( 'none', 'done' ), $again['error'] );
		self::assertSame( array(), $again['dbdelta'] );
		self::assertSame( $attempts, self::attempts(), 'no step ran twice' );
		self::assertSame( 'ok', Migrator::for_current_site()->report()['state'] );
		self::assertSame( 1, self::rows( 'ccap_note', "body = 'Written by 1.1.0'" ) );
	}

	/**
	 * Status and `details.reason` of the REST write gate, or null when writes pass.
	 *
	 * @param Migrator $migrator Migrator.
	 * @return array{0: int, 1: string}|null
	 */
	private static function write_gate( Migrator $migrator ): ?array {
		$response = $migrator->filter_rest_maintenance( null, null, new \WP_REST_Request( 'POST', '/course-captain/v1/me/notes' ) );
		if ( ! $response instanceof \WP_REST_Response ) {
			return null;
		}
		$data = (array) $response->get_data();
		return array( $response->get_status(), (string) ( $data['data']['details']['reason'] ?? '' ) );
	}

	/**
	 * One check of the ops dashboard.
	 *
	 * @param string   $id       Check ID.
	 * @param Migrator $migrator Migrator.
	 * @return array<string, mixed>
	 */
	private static function ops_check( string $id, Migrator $migrator ): array {
		foreach ( OpsStatus::report( Actor::cli(), $migrator )['checks'] as $check ) {
			if ( $id === $check['id'] ) {
				return $check;
			}
		}
		self::fail( 'check ' . $id . ' missing' );
	}

	/**
	 * Stored schema options and step log (must not change in downgrade mode).
	 *
	 * @return array<string, mixed>
	 */
	private static function schema_state(): array {
		$db      = Database::current();
		$options = array();
		foreach ( array( Migrator::DB_VERSION, Migrator::COMPAT_MIN, Migrator::FINGERPRINT, Migrator::BACKFILL_OPEN ) as $option ) {
			$options[ $option ] = $db->scalar( $db->prepare( "SELECT option_value FROM `{$db->wpdb()->options}` WHERE option_name = %s", $option ) );
		}
		return array(
			'options' => $options,
			'steps'   => $db->rows( 'SELECT * FROM `' . $db->table( 'ccap_migration_step' ) . '` ORDER BY step_id' ),
		);
	}

	/**
	 * Attempts per step.
	 *
	 * @return array<string, int>
	 */
	private static function attempts(): array {
		return array_map( static fn( array $row ): int => (int) $row['attempts'], ( new StepLog( Database::current() ) )->all() );
	}

	/**
	 * Counter of CREATE/ALTER TABLE statements from now on.
	 *
	 * @return \Closure(): int
	 */
	private static function count_ddl(): \Closure {
		$count = 0;
		add_filter(
			'query',
			static function ( $query ) use ( &$count ) {
				if ( 1 === preg_match( '/^\s*(CREATE|ALTER|DROP)\s+TABLE/i', (string) $query ) ) {
					++$count;
				}
				return $query;
			}
		);
		return static function () use ( &$count ): int {
			return $count;
		};
	}

	/**
	 * R2-06-U1 (uninstall): the confirmed uninstall removes the note and
	 * assignment tables and also the uploaded assignment files and
	 * self-service export files (personal data outside the tables).
	 *
	 * @group R2-06-U1
	 */
	public function test_uninstall_removes_r2_data_and_files(): void {
		$l1 = Actor::user( $this->u['l1'] );
		Notes::current()->create( $l1, $this->ca, $this->l['LA1'], 'To be removed' );
		$sub = $this->submission( $this->u['l1'], $this->ca, 'LA2' );
		DataExport::request( $l1 );
		DataExport::generate( $this->u['l1'] );
		$export = (string) DataExport::path( (array) DataExport::job( $this->u['l1'] ) );
		self::assertFileExists( $sub['path'] );
		self::assertFileExists( $export );

		update_option( UninstallManifest::GENERAL_SETTINGS_OPTION, array( 'values' => array( UninstallManifest::DELETE_DATA_KEY => true ) ) );
		self::assertTrue( Uninstaller::uninstall_current_site() );

		$tables = self::inspector()->tables();
		foreach ( array( 'ccap_note', 'ccap_assignment_submission', 'ccap_assignment_file', 'ccap_assignment_grade' ) as $table ) {
			self::assertArrayNotHasKey( $table, $tables );
		}
		self::assertFileDoesNotExist( $sub['path'], 'uploaded assignment file removed' );
		self::assertFileDoesNotExist( $export, 'self-service export file removed' );
	}

	/**
	 * R2-06-T1 (privacy policy text): the suggestion names the new data
	 * (notes, assignment submissions with files) with who sees them and the
	 * retention from the settings; no links.
	 *
	 * @group R2-06-T1
	 */
	public function test_privacy_text_names_notes_and_assignments(): void {
		$settings = get_option( 'course_captain_settings_privacy' );
		$text     = PrivacyService::policy_html();
		self::assertStringContainsString( 'Only the learner who wrote a note can read it', $text );
		self::assertStringContainsString( 'submit assignments as text or files', $text );
		self::assertStringContainsString( 'kept for 2 years after the end of a course and are part of the personal data export and erasure', $text );
		self::assertSame( 0, preg_match_all( '/<a\s|https?:\/\//i', $text ) );
		unset( $settings );
	}

	// ------------------------------------------------------------------
	// R2-06: multisite.
	// ------------------------------------------------------------------

	/**
	 * R2-06-MS1 (multisite, MS-018): notes and submissions of one site are
	 * unknown on another; a network-wide account deletion erases the notes,
	 * submissions and uploaded files on every site with own tables.
	 *
	 * @group R2-06-MS1
	 * @group MS-018
	 * @group ms-required
	 */
	public function test_multisite_isolation_and_network_erasure(): void {
		if ( ! is_multisite() ) {
			self::markTestSkipped( 'multisite only' );
		}
		require_once ABSPATH . 'wp-admin/includes/ms.php';
		$l1    = Actor::user( $this->u['l1'] );
		$main  = Notes::current()->create( $l1, $this->ca, $this->l['LA1'], 'Main site note' );
		$msub  = $this->submission( $this->u['l1'], $this->ca, 'LA2' );
		$blog  = (int) self::factory()->blog->create();
		$other = array();
		switch_to_blog( $blog );
		try {
			Plugin::activate( false );
			grant_super_admin( $this->u['admin'] );
			PolicyService::flush();
			add_user_to_blog( $blog, $this->u['l1'], 'subscriber' );
			$world = $this->world( $this->u['admin'], array( 'S2L' => 'lesson', 'S2A' => 'assignment' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			$this->grant( $this->u['l1'], $world['course'] );
			$this->l += $world['lessons'];
			// Main-site objects are unknown here.
			self::rejected( fn() => Notes::current()->get( $l1, $main['uid'] ), array( 'ccap_not_found' ) );
			self::rejected( fn() => AssignmentService::current()->detail( $l1, $msub['uid'] ), array( 'ccap_not_found' ) );
			self::rejected( fn() => ProtectedFiles::current()->prepare( $l1, $msub['media'] ), array( 'ccap_not_found' ) );
			$other['note'] = Notes::current()->create( $l1, $world['course'], $world['lessons']['S2L'], 'Second site note' );
			$other['sub']  = $this->submission( $this->u['l1'], $world['course'], 'S2A' );
			self::assertSame( array( 'Second site note' ), array_column( Notes::current()->search( $l1 )['items'] ?? array(), 'body' ) );
		} finally {
			restore_current_blog();
			PolicyService::flush();
		}
		self::rejected( fn() => Notes::current()->get( $l1, $other['note']['uid'] ), array( 'ccap_not_found' ) );
		self::assertSame( array( 'Main site note' ), array_column( Notes::current()->search( $l1 )['items'] ?? array(), 'body' ) );

		// Network-wide deletion of the account: both sites are erased, files included.
		self::assertTrue( wpmu_delete_user( $this->u['l1'] ) );
		self::assertSame( 0, self::rows( 'ccap_note', 'user_id = ' . $this->u['l1'] ) );
		self::assertSame( 0, self::rows( 'ccap_assignment_submission' ) );
		self::assertFileDoesNotExist( $msub['path'] );
		switch_to_blog( $blog );
		try {
			self::assertSame( 0, self::rows( 'ccap_note' ), 'second site erased' );
			self::assertSame( 0, self::rows( 'ccap_assignment_submission' ) );
			self::assertFileDoesNotExist( $other['sub']['path'] );
		} finally {
			restore_current_blog();
			wp_delete_site( $blog );
			$GLOBALS['wpdb']->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}
}
