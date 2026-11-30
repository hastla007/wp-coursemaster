<?php
/**
 * R2-01: private learning notes (service, REST, learning area, privacy,
 * retention, deletion guard, schema 1.0.0 → 1.1.0).
 *
 * Test catalogue NOTE-001…NOTE-012 (R0-12 gate D-2: positive, negative,
 * rights, export/eraser, migration); documented in docs/r2/R2-01-nachweis.md.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Activity\ActivityService;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Course\CoursePublisher;
use CourseCaptain\Course\CourseStructure;
use CourseCaptain\Course\DeletionGuard;
use CourseCaptain\Course\ObjectIdentity;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Kernel\UninstallManifest;
use CourseCaptain\Kernel\Uninstaller;
use CourseCaptain\Learner\LearningArea;
use CourseCaptain\Learner\LessonView;
use CourseCaptain\Learner\NotesView;
use CourseCaptain\Learning\Notes;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Roles;
use CourseCaptain\Privacy\PrivacyService;
use CourseCaptain\Privacy\RetentionService;
use CourseCaptain\Storage\Database;
use CourseCaptain\Storage\Migrator;
use CourseCaptain\Storage\MigrationTrigger;
use CourseCaptain\Storage\Schema;
use CourseCaptain\Tests\Support\A11yDom;

/**
 * Real tables; course C-N with M1 (L1, L2) and M2 (L3, drip-locked on
 * demand), course C-O with L4. The learner has access to C-N and C-O.
 *
 * @group R2-01
 */
final class NotesTest extends SchemaTestCase {

	/**
	 * Admin.
	 *
	 * @var int
	 */
	private int $admin;

	/**
	 * Learner with access.
	 *
	 * @var int
	 */
	private int $learner;

	/**
	 * Second learner with access.
	 *
	 * @var int
	 */
	private int $other;

	/**
	 * Course C-N.
	 *
	 * @var int
	 */
	private int $course;

	/**
	 * Course C-O.
	 *
	 * @var int
	 */
	private int $second;

	/**
	 * Modules of C-N.
	 *
	 * @var list<int>
	 */
	private array $modules = array();

	/**
	 * Lessons L1, L2 (M1), L3 (M2), L4 (C-O).
	 *
	 * @var list<int>
	 */
	private array $lessons = array();

	/**
	 * Fixture.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		$this->admin   = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->learner = (int) self::factory()->user->create(
			array(
				'role'       => 'subscriber',
				'user_email' => 'notes-' . wp_generate_password( 6, false ) . '@example.org',
			)
		);
		$this->other   = (int) self::factory()->user->create(
			array(
				'role'       => 'subscriber',
				'user_email' => 'notes-other-' . wp_generate_password( 6, false ) . '@example.org',
			)
		);
		$admin         = Actor::user( $this->admin );
		$this->course  = $this->post( 'ccap_course', 'C-N' );
		foreach ( array( 'M1', 'M2' ) as $title ) {
			$module          = $this->post( 'ccap_module', $title );
			$this->modules[] = $module;
			CourseStructure::current()->assign_module( $admin, $this->course, $module );
		}
		foreach ( array( array( 'L1', 0 ), array( 'L2', 0 ), array( 'L3', 1 ) ) as $i => $def ) {
			$lesson          = $this->post( 'ccap_lesson', $def[0], $this->modules[ $def[1] ], $i );
			$this->lessons[] = $lesson;
			ActivityService::current()->define( $admin, $lesson, 'lesson', array(), array( 'type' => 'manual_confirm' ) );
		}
		CoursePublisher::current()->publish( $admin, $this->course );
		$this->second = $this->post( 'ccap_course', 'C-O' );
		$module       = $this->post( 'ccap_module', 'M-O' );
		CourseStructure::current()->assign_module( $admin, $this->second, $module );
		$this->lessons[] = $this->post( 'ccap_lesson', 'L4', $module );
		ActivityService::current()->define( $admin, $this->lessons[3], 'lesson', array(), array( 'type' => 'manual_confirm' ) );
		CoursePublisher::current()->publish( $admin, $this->second );
		foreach ( array( $this->learner, $this->other ) as $user ) {
			$this->grant( $user, $this->course );
			$this->grant( $user, $this->second );
		}
		wp_set_current_user( $this->learner );
	}

	/**
	 * Published post.
	 *
	 * @param string $type      Type.
	 * @param string $title     Title.
	 * @param int    $parent_id Parent.
	 * @param int    $order     Menu order.
	 * @return int
	 */
	private function post( string $type, string $title, int $parent_id = 0, int $order = 0 ): int {
		return (int) wp_insert_post(
			array(
				'post_type'    => $type,
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => $title . ' text.',
				'post_parent'  => $parent_id,
				'menu_order'   => $order,
				'post_author'  => $this->admin,
			)
		);
	}

	/**
	 * Active manual grant.
	 *
	 * @param int $user   User.
	 * @param int $course Course.
	 * @return int Grant ID.
	 */
	private function grant( int $user, int $course ): int {
		$db = Database::current();
		$id = $db->insert(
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
		return $id;
	}

	/**
	 * REST call as the current user.
	 *
	 * @param string               $method  Method.
	 * @param string               $path    Path below the namespace.
	 * @param array<string, mixed> $params  Parameters.
	 * @param array<string, mixed> $headers Headers.
	 * @return \WP_REST_Response
	 */
	private static function rest( string $method, string $path, array $params = array(), array $headers = array() ): \WP_REST_Response {
		$request = new \WP_REST_Request( $method, '/course-captain/v1' . $path );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		foreach ( $headers as $key => $value ) {
			$request->set_header( $key, $value );
		}
		return apply_filters( 'rest_post_dispatch', rest_do_request( $request ), rest_get_server(), $request ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core filter.
	}

	/**
	 * Status and error code of a response.
	 *
	 * @param \WP_REST_Response $response Response.
	 * @return array{0: int, 1: string}
	 */
	private static function code( \WP_REST_Response $response ): array {
		$data = $response->get_data();
		return array( $response->get_status(), is_array( $data ) ? (string) ( $data['code'] ?? '' ) : '' );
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

	/**
	 * Lesson path below the learning area.
	 *
	 * @param int $lesson Lesson.
	 * @return string
	 */
	private function path( int $lesson ): string {
		return 'kurs/' . self::uid( $this->course ) . '/lektion/' . $lesson;
	}

	/**
	 * Notes REST path of a lesson.
	 *
	 * @param int      $lesson Lesson.
	 * @param int|null $course Course (default C-N).
	 * @return string
	 */
	private function lesson_notes( int $lesson, ?int $course = null ): string {
		return '/courses/' . self::uid( $course ?? $this->course ) . '/lessons/' . $lesson . '/notes';
	}

	/**
	 * Rows of the note table.
	 *
	 * @param int|null $user Only this user.
	 * @return int
	 */
	private static function notes_count( ?int $user = null ): int {
		$db = Database::current();
		return (int) $db->scalar( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_note' ) . '`' . ( null === $user ? '' : $db->prepare( ' WHERE user_id = %d', $user ) ) );
	}

	/**
	 * Lesson form POST data.
	 *
	 * @param int                  $lesson Lesson.
	 * @param string               $action `ccap_do`.
	 * @param array<string, mixed> $extra  More fields.
	 * @return array<string, mixed>
	 */
	private static function form( int $lesson, string $action, array $extra = array() ): array {
		return array(
			'_wpnonce' => wp_create_nonce( LessonView::NONCE . ':' . $lesson ),
			'ccap_do'  => $action,
		) + $extra;
	}

	/**
	 * NOTE-001 (positive): create, read, update with If-Match, delete over
	 * REST; private no-store responses; plain text with control characters removed.
	 *
	 * @group NOTE-001
	 */
	public function test_NOTE_001_rest_crud(): void {
		$created = self::rest( 'POST', $this->lesson_notes( $this->lessons[0] ), array( 'body' => "  First idea\r\nsecond line\x07  " ) );
		self::assertSame( 201, $created->get_status() );
		self::assertSame( 'no-store, private', $created->get_headers()['Cache-Control'] );
		$note = $created->get_data();
		self::assertMatchesRegularExpression( '/^[0-9a-f-]{36}$/', $note['uid'] );
		self::assertSame( "First idea\nsecond line", $note['body'], 'trimmed, CRLF normalised, control character removed' );
		self::assertSame( array( $this->course, $this->lessons[0], 0 ), array( $note['course_id'], $note['lesson_id'], $note['row_version'] ) );
		self::assertArrayNotHasKey( 'user_id', $note, 'no user reference in the payload' );
		self::assertArrayNotHasKey( 'id', $note );

		$list = self::rest( 'GET', $this->lesson_notes( $this->lessons[0] ) );
		self::assertSame( 200, $list->get_status() );
		self::assertSame( array( $note['uid'] ), array_column( $list->get_data(), 'uid' ) );
		self::assertSame( $note, self::rest( 'GET', '/me/notes/' . $note['uid'] )->get_data() );

		$updated = self::rest( 'PUT', '/me/notes/' . $note['uid'], array( 'body' => '<b>bold</b> & more' ), array( 'If-Match' => '"0"' ) );
		self::assertSame( 200, $updated->get_status() );
		self::assertSame( '<b>bold</b> & more', $updated->get_data()['body'], 'stored as plain text, escaped on output' );
		self::assertSame( 1, $updated->get_data()['row_version'] );
		self::assertSame( '"1"', $updated->get_headers()['ETag'] );
		self::assertSame( array( 409, 'ccap_version_conflict' ), self::code( self::rest( 'PUT', '/me/notes/' . $note['uid'], array( 'body' => 'stale' ), array( 'If-Match' => '"0"' ) ) ), 'stale version' );

		$deleted = self::rest( 'DELETE', '/me/notes/' . $note['uid'] );
		self::assertSame( array( 'deleted' => true ), $deleted->get_data() );
		self::assertSame( array( 404, 'ccap_not_found' ), self::code( self::rest( 'GET', '/me/notes/' . $note['uid'] ) ) );
		self::assertSame( array( 404, 'ccap_not_found' ), self::code( self::rest( 'DELETE', '/me/notes/' . $note['uid'] ) ), 'second delete' );
		self::assertSame( 0, self::notes_count() );
	}

	/**
	 * NOTE-002 (negative): empty, too long, limits, unknown lesson or
	 * course, lesson of another course, rate limit bucket.
	 *
	 * @group NOTE-002
	 */
	public function test_NOTE_002_validation_and_limits(): void {
		$reason = static fn( \WP_REST_Response $r ): array => array( $r->get_status(), (string) $r->get_data()['code'], (string) $r->get_data()['reason'] );
		self::assertSame( array( 422, 'ccap_validation_failed', 'empty' ), $reason( self::rest( 'POST', $this->lesson_notes( $this->lessons[0] ), array( 'body' => " \n\x01 " ) ) ) );
		self::assertSame( array( 422, 'ccap_validation_failed', 'too_long' ), $reason( self::rest( 'POST', $this->lesson_notes( $this->lessons[0] ), array( 'body' => str_repeat( 'ä', Notes::MAX_LENGTH + 1 ) ) ) ) );
		self::assertSame( 201, self::rest( 'POST', $this->lesson_notes( $this->lessons[0] ), array( 'body' => str_repeat( 'ä', Notes::MAX_LENGTH ) ) )->get_status(), 'limit counts characters, not bytes' );
		self::assertSame( 400, self::rest( 'POST', $this->lesson_notes( $this->lessons[0] ) )->get_status(), 'body is required' );

		self::assertSame( array( 404, 'ccap_not_found' ), self::code( self::rest( 'POST', $this->lesson_notes( $this->lessons[3] ), array( 'body' => 'x' ) ) ), 'lesson of another course' );
		self::assertSame( array( 404, 'ccap_not_found' ), self::code( self::rest( 'POST', $this->lesson_notes( 999999 ), array( 'body' => 'x' ) ) ) );
		self::assertSame( array( 404, 'ccap_not_found' ), self::code( self::rest( 'POST', '/courses/00000000-0000-4000-8000-000000000000/lessons/' . $this->lessons[0] . '/notes', array( 'body' => 'x' ) ) ) );
		self::assertSame( array( 404, 'ccap_not_found' ), self::code( self::rest( 'GET', $this->lesson_notes( $this->lessons[3] ) ) ), 'read: lesson outside the course' );
		self::assertSame( array( 404, 'rest_no_route' ), self::code( self::rest( 'GET', '/me/notes/not-a-uid' ) ) );

		// Per-lesson limit (rows written directly; the service counts them).
		$db = Database::current();
		for ( $i = 1; $i < Notes::MAX_PER_LESSON; $i++ ) {
			$db->insert(
				'ccap_note',
				array(
					'uid'       => $db->uuid(),
					'user_id'   => $this->learner,
					'course_id' => $this->course,
					'lesson_id' => $this->lessons[0],
					'body'      => 'n' . $i,
				),
				array( 'created_at', 'updated_at' )
			);
		}
		self::assertSame( array( 422, 'ccap_validation_failed', 'limit' ), $reason( self::rest( 'POST', $this->lesson_notes( $this->lessons[0] ), array( 'body' => 'one more' ) ) ) );
		self::assertSame( 201, self::rest( 'POST', $this->lesson_notes( $this->lessons[1] ), array( 'body' => 'other lesson' ) )->get_status() );
		self::assertCount( Notes::MAX_PER_LESSON, self::rest( 'GET', $this->lesson_notes( $this->lessons[0] ) )->get_data() );

		// Write rate limit per person and hour.
		$before = (int) $db->scalar( $db->prepare( 'SELECT hits FROM `' . $db->table( 'ccap_rate_limit' ) . '` WHERE bucket_hash = %s', hash( 'sha256', 'note_write:' . $this->learner ) ) );
		self::assertGreaterThanOrEqual( 2, $before, 'writes are counted in bucket note_write' );
		$db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_rate_limit' ) . '` SET hits = %d WHERE bucket_hash = %s', Notes::WRITES_PER_HOUR, hash( 'sha256', 'note_write:' . $this->learner ) ) );
		$limited = self::rest( 'POST', $this->lesson_notes( $this->lessons[1] ), array( 'body' => 'too fast' ) );
		self::assertSame( array( 429, 'ccap_rate_limited' ), self::code( $limited ) );
		self::assertSame( 'note_write', $limited->get_data()['details']['bucket'] );
	}

	/**
	 * NOTE-003 (rights/IDOR): only the author reads, changes, deletes or
	 * finds a note; administrators, trainers and other learners get 404 or
	 * their own (empty) list; guests 401.
	 *
	 * @group NOTE-003
	 * @group RBAC
	 */
	public function test_NOTE_003_only_the_author_sees_a_note(): void {
		$note = self::rest( 'POST', $this->lesson_notes( $this->lessons[0] ), array( 'body' => 'my secret thought' ) )->get_data();
		$uid  = (string) $note['uid'];

		$trainer = (int) self::factory()->user->create( array( 'role' => Roles::TRAINER ) );
		Database::current()->insert(
			'ccap_course_staff',
			array(
				'course_id' => $this->course,
				'user_id'   => $trainer,
				'role'      => 'trainer',
				'group_id'  => 0,
			),
			array( 'created_at', 'updated_at' )
		);
		PolicyService::flush();
		foreach ( array(
			'other learner' => $this->other,
			'administrator' => $this->admin,
			'trainer'       => $trainer,
		) as $who => $user ) {
			wp_set_current_user( $user );
			self::assertSame( array( 404, 'ccap_not_found' ), self::code( self::rest( 'GET', '/me/notes/' . $uid ) ), $who . ' GET' );
			self::assertSame( array( 404, 'ccap_not_found' ), self::code( self::rest( 'PUT', '/me/notes/' . $uid, array( 'body' => 'hijack' ) ) ), $who . ' PUT' );
			self::assertSame( array( 404, 'ccap_not_found' ), self::code( self::rest( 'DELETE', '/me/notes/' . $uid ) ), $who . ' DELETE' );
			self::assertSame( array(), self::rest( 'GET', '/me/notes' )->get_data(), $who . ': own list only' );
			self::assertSame( array(), self::rest( 'GET', '/me/notes', array( 'q' => 'secret' ) )->get_data(), $who . ': search finds nothing foreign' );
			$lesson = self::rest( 'GET', $this->lesson_notes( $this->lessons[0] ) );
			self::assertSame( array(), 200 === $lesson->get_status() ? $lesson->get_data() : array(), $who . ': lesson list is own only' );
			$page = LearningArea::page( Actor::user( $user ), $this->path( $this->lessons[0] ) );
			self::assertStringNotContainsString( 'my secret thought', $page, $who . ': lesson page' );
			self::assertStringNotContainsString( 'my secret thought', LearningArea::page( Actor::user( $user ), 'notizen' ), $who . ': notes page' );
		}
		// Service level: the actor comes from the session, a foreign UID never resolves.
		try {
			Notes::current()->update( Actor::user( $this->admin ), $uid, 'x' );
			self::fail( 'admin may not change a learner note' );
		} catch ( CourseException $e ) {
			self::assertSame( 404, $e->status );
		}

		wp_set_current_user( 0 );
		foreach ( array( array( 'GET', '/me/notes' ), array( 'GET', '/me/notes/' . $uid ), array( 'DELETE', '/me/notes/' . $uid ), array( 'GET', $this->lesson_notes( $this->lessons[0] ) ) ) as $call ) {
			self::assertSame( array( 401, 'ccap_auth_required' ), self::code( self::rest( $call[0], $call[1] ) ), implode( ' ', $call ) );
		}
		self::assertSame( array( 401, 'ccap_auth_required' ), self::code( self::rest( 'POST', $this->lesson_notes( $this->lessons[0] ), array( 'body' => 'x' ) ) ) );

		wp_set_current_user( $this->learner );
		self::assertSame( 'my secret thought', self::rest( 'GET', '/me/notes/' . $uid )->get_data()['body'], 'unchanged' );
	}

	/**
	 * NOTE-004 (rights): new notes need learning access (grant, drip);
	 * after the access ended the own notes stay readable, editable and deletable.
	 *
	 * @group NOTE-004
	 */
	public function test_NOTE_004_access_for_new_notes_only(): void {
		$stranger = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $stranger );
		self::assertSame( 403, self::rest( 'POST', $this->lesson_notes( $this->lessons[0] ), array( 'body' => 'x' ) )->get_status(), 'no grant' );
		self::assertSame( 0, self::notes_count() );

		wp_set_current_user( $this->learner );
		Database::current()->insert(
			'ccap_access_rule',
			array(
				'course_id'   => $this->course,
				'module_id'   => $this->modules[1],
				'scope'       => 'view',
				'access_type' => 'drip',
				'limit_value' => 30,
			)
		);
		PolicyService::flush();
		self::assertSame( array( 403, 'ccap_content_locked' ), self::code( self::rest( 'POST', $this->lesson_notes( $this->lessons[2] ), array( 'body' => 'x' ) ) ), 'drip-locked lesson' );
		$locked = LearningArea::resolve( Actor::user( $this->learner ), $this->path( $this->lessons[2] ) );
		self::assertSame( 403, $locked['status'] );
		self::assertStringNotContainsString( 'ccap-notes', $locked['body'], 'no notes panel on a locked lesson' );

		$uid = (string) self::rest( 'POST', $this->lesson_notes( $this->lessons[0] ), array( 'body' => 'kept' ) )->get_data()['uid'];
		$db  = Database::current();
		$db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_grant' ) . "` SET status = 'revoked' WHERE user_id = %d AND course_id = %d", $this->learner, $this->course ) );
		PolicyService::flush();
		self::assertSame( 403, self::rest( 'POST', $this->lesson_notes( $this->lessons[0] ), array( 'body' => 'new' ) )->get_status(), 'access ended: no new note' );
		self::assertSame( array( $uid ), array_column( self::rest( 'GET', $this->lesson_notes( $this->lessons[0] ) )->get_data(), 'uid' ), 'own notes stay readable' );
		self::assertSame( 200, self::rest( 'PUT', '/me/notes/' . $uid, array( 'body' => 'still mine' ) )->get_status() );
		self::assertSame( array( $uid ), array_column( self::rest( 'GET', '/me/notes' )->get_data(), 'uid' ) );
		self::assertSame( 200, self::rest( 'DELETE', '/me/notes/' . $uid )->get_status() );
	}

	/**
	 * NOTE-005 (search): own notes across courses, case-insensitive,
	 * LIKE wildcards literal, course filter, paging headers, length check.
	 *
	 * @group NOTE-005
	 */
	public function test_NOTE_005_search(): void {
		$notes = Notes::current();
		$me    = Actor::user( $this->learner );
		$notes->create( $me, $this->course, $this->lessons[0], 'Photosynthesis needs light' );
		$notes->create( $me, $this->course, $this->lessons[1], 'Remember: 100% of the LIGHT energy' );
		$notes->create( $me, $this->second, $this->lessons[3], 'light again, other course' );
		$notes->create( $me, $this->second, $this->lessons[3], 'nothing here' );
		$notes->create( Actor::user( $this->other ), $this->course, $this->lessons[0], 'light of the other learner' );

		$all = self::rest( 'GET', '/me/notes' );
		self::assertSame( '4', $all->get_headers()['X-WP-Total'] );
		self::assertSame( 'nothing here', $all->get_data()[0]['body'], 'newest change first' );

		$light = self::rest( 'GET', '/me/notes', array( 'q' => 'light' ) );
		self::assertSame( '3', $light->get_headers()['X-WP-Total'] );
		self::assertNotContains( 'light of the other learner', array_column( $light->get_data(), 'body' ) );
		self::assertSame( array( 'Remember: 100% of the LIGHT energy' ), array_column( self::rest( 'GET', '/me/notes', array( 'q' => '100%' ) )->get_data(), 'body' ), '% is literal' );
		self::assertSame( array(), self::rest( 'GET', '/me/notes', array( 'q' => 'l_ght' ) )->get_data(), '_ is literal' );
		self::assertSame(
			array( 'light again, other course' ),
			array_column(
				self::rest(
					'GET',
					'/me/notes',
					array(
						'q'      => 'light',
						'course' => self::uid( $this->second ),
					)
				)->get_data(),
				'body'
			)
		);
		self::assertSame( array( 404, 'ccap_not_found' ), self::code( self::rest( 'GET', '/me/notes', array( 'course' => '00000000-0000-4000-8000-000000000000' ) ) ) );

		$paged = self::rest(
			'GET',
			'/me/notes',
			array(
				'q'        => 'light',
				'per_page' => 2,
				'page'     => 2,
			)
		);
		self::assertCount( 1, $paged->get_data() );
		self::assertSame( '2', $paged->get_headers()['X-WP-TotalPages'] );
		self::assertSame( 400, self::rest( 'GET', '/me/notes', array( 'per_page' => 51 ) )->get_status(), 'per_page maximum' );
		$short = self::rest( 'GET', '/me/notes', array( 'q' => 'l' ) );
		self::assertSame( array( 422, 'ccap_invalid_param' ), self::code( $short ) );
		self::assertSame( 'query_length', $short->get_data()['reason'] );
		self::assertSame( 422, self::rest( 'GET', '/me/notes', array( 'q' => str_repeat( 'x', Notes::SEARCH_MAX + 1 ) ) )->get_status() );
	}

	/**
	 * NOTE-006 (E2E-style, no JS): lesson panel, add/edit/delete via the
	 * forms with PRG and nonce, escaping, status texts, accessibility.
	 *
	 * @group NOTE-006
	 * @group A11Y
	 */
	public function test_NOTE_006_lesson_panel_flow(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$actor = Actor::user( $this->learner );
		$path  = $this->path( $this->lessons[0] );

		$html  = LearningArea::page( $actor, $path );
		$xpath = A11yDom::xpath( $html );
		self::assertSame( array(), A11yDom::document_problems( $html ) );
		self::assertSame( 1, $xpath->query( '//section[@aria-labelledby="ccap-notes-heading"]/h2[@id="ccap-notes-heading"]' )->length );
		self::assertSame( 1, $xpath->query( '//label[@for="ccap-note-new"]' )->length );
		self::assertSame( 'ccap-notes-privacy ccap-notes-limit', $xpath->query( '//textarea[@id="ccap-note-new"]' )->item( 0 )->getAttribute( 'aria-describedby' ) );
		self::assertStringContainsString( 'Only you can see your notes.', $html );
		self::assertStringContainsString( 'You have no notes on this lesson yet.', $html );
		self::assertStringNotContainsString( 'ccap-notes-link', $html, 'header link only once notes exist' );

		self::assertStringContainsString( 'ccap_status=ccap_invalid_token', LearningArea::handle_post( $actor, $path, array( '_wpnonce' => 'bad' ) + self::form( $this->lessons[0], 'note_add', array( 'note_body' => 'x' ) ) ) );
		self::assertStringContainsString( 'ccap_status=ccap_invalid_token', LearningArea::handle_post( $actor, $path, self::form( $this->lessons[1], 'note_add', array( 'note_body' => 'x' ) ) ), 'nonce bound to the lesson' );
		self::assertSame( 0, self::notes_count() );

		$target = LearningArea::handle_post( $actor, $path, self::form( $this->lessons[0], 'note_add', array( 'note_body' => "<script>alert(1)</script>\nLine two" ) ) );
		self::assertSame( add_query_arg( 'ccap_status', 'note_added', LearningArea::lesson_url( self::uid( $this->course ), $this->lessons[0] ) ) . '#ccap-main', $target );
		self::assertStringContainsString( 'ccap_status=note_empty', LearningArea::handle_post( $actor, $path, self::form( $this->lessons[0], 'note_add', array( 'note_body' => '   ' ) ) ) );
		self::assertStringContainsString( 'ccap_status=note_too_long', LearningArea::handle_post( $actor, $path, self::form( $this->lessons[0], 'note_add', array( 'note_body' => str_repeat( 'x', Notes::MAX_LENGTH + 1 ) ) ) ) );

		$html  = LearningArea::page( $actor, $path, 'note_added' );
		$xpath = A11yDom::xpath( $html );
		self::assertSame( array(), A11yDom::document_problems( $html ) );
		self::assertSame( 'Your note has been saved.', trim( (string) $xpath->query( '//*[@role="status"]' )->item( 0 )->textContent ) );
		self::assertStringNotContainsString( '<script>alert(1)</script>', $html, 'escaped' );
		self::assertStringContainsString( '&lt;script&gt;alert(1)&lt;/script&gt;', $html );
		self::assertSame( 1, $xpath->query( '//ol[@class="ccap-note-list"]/li/details/summary' )->length );
		self::assertStringContainsString( 'Edit or delete note 1', $html );
		self::assertSame( 1, $xpath->query( '//header//a[@class="ccap-notes-link"]' )->length );
		$uid     = (string) $xpath->query( '//details//input[@name="note"]' )->item( 0 )->getAttribute( 'value' );
		$version = (string) $xpath->query( '//details//input[@name="row_version"]' )->item( 0 )->getAttribute( 'value' );
		self::assertSame( 1, $xpath->query( '//label[@for="ccap-note-edit-' . $uid . '"]' )->length );

		self::assertStringContainsString(
			'ccap_status=note_saved',
			LearningArea::handle_post(
				$actor,
				$path,
				self::form(
					$this->lessons[0],
					'note_save',
					array(
						'note'        => $uid,
						'row_version' => $version,
						'note_body'   => 'Changed text',
					)
				)
			)
		);
		self::assertStringContainsString(
			'ccap_status=ccap_version_conflict',
			LearningArea::handle_post(
				$actor,
				$path,
				self::form(
					$this->lessons[0],
					'note_save',
					array(
						'note'        => $uid,
						'row_version' => $version,
						'note_body'   => 'Old tab',
					)
				)
			),
			'second tab with the old version'
		);
		self::assertStringContainsString( 'Changed text', LearningArea::page( $actor, $path, 'note_saved' ) );
		self::assertStringContainsString( 'Your changes to the note have been saved.', LearningArea::page( $actor, $path, 'note_saved' ) );

		// Another learner cannot use the form of the author.
		$foreign = Actor::user( $this->other );
		wp_set_current_user( $this->other );
		self::assertStringContainsString( 'ccap_status=ccap_not_found', LearningArea::handle_post( $foreign, $path, self::form( $this->lessons[0], 'note_delete', array( 'note' => $uid ) ) ) );
		wp_set_current_user( $this->learner );
		self::assertSame( 1, self::notes_count( $this->learner ) );

		self::assertStringContainsString( 'ccap_status=note_deleted', LearningArea::handle_post( $actor, $path, self::form( $this->lessons[0], 'note_delete', array( 'note' => $uid ) ) ) );
		self::assertSame( 0, self::notes_count() );
		self::assertStringContainsString( 'The note has been deleted.', LearningArea::page( $actor, $path, 'note_deleted' ) );
	}

	/**
	 * NOTE-007 (E2E-style): page "My notes" with search, result count,
	 * lesson links, delete with nonce and accessibility.
	 *
	 * @group NOTE-007
	 * @group A11Y
	 */
	public function test_NOTE_007_notes_page_with_search(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$actor = Actor::user( $this->learner );
		$notes = Notes::current();
		$keep  = $notes->create( $actor, $this->course, $this->lessons[0], 'Mitochondria are the powerhouse' );
		$notes->create( $actor, $this->second, $this->lessons[3], 'Unrelated <em>thought</em>' );

		$html = LearningArea::page( $actor, 'notizen' );
		self::assertSame( array(), A11yDom::document_problems( $html ) );
		$xpath = A11yDom::xpath( $html );
		self::assertSame( 'My notes', trim( (string) $xpath->query( '//h1' )->item( 0 )->textContent ) );
		self::assertSame( 1, $xpath->query( '//form[@role="search"][@method="get"]//label[@for="ccap-note-q"]' )->length );
		self::assertSame( 'You have 2 notes.', trim( (string) $xpath->query( '//*[@id="ccap-notes-count"]' )->item( 0 )->textContent ) );
		self::assertSame( 2, $xpath->query( '//ol[@class="ccap-note-results"]/li/article/h2/a' )->length );
		self::assertSame( LearningArea::lesson_url( self::uid( $this->course ), $this->lessons[0] ) . '#ccap-note-' . $keep['uid'], $xpath->query( '//a[contains(., "L1")]' )->item( 0 )->getAttribute( 'href' ) );
		self::assertStringContainsString( 'Unrelated &lt;em&gt;thought&lt;/em&gt;', $html );
		self::assertSame( 200, LearningArea::resolve( $actor, 'notes' )['status'], 'English alias' );

		$found = LearningArea::page( $actor, 'notizen', '', '', array( 'ccap_q' => 'powerhouse' ) );
		self::assertSame( array(), A11yDom::document_problems( $found ) );
		self::assertStringContainsString( '1 note found for “powerhouse”.', $found );
		self::assertStringNotContainsString( 'Unrelated', $found );
		self::assertStringContainsString( 'No notes match your search.', LearningArea::page( $actor, 'notizen', '', '', array( 'ccap_q' => 'zebra' ) ) );
		self::assertStringContainsString( 'Please enter between 2 and 100 characters to search.', LearningArea::page( $actor, 'notizen', '', '', array( 'ccap_q' => 'z' ) ) );

		$post = array(
			'_wpnonce' => wp_create_nonce( NotesView::NONCE ),
			'ccap_do'  => 'note_delete',
			'note'     => $keep['uid'],
			'ccap_q'   => 'powerhouse',
		);
		self::assertStringContainsString( 'ccap_status=ccap_invalid_token', LearningArea::handle_post( $actor, 'notizen', array( '_wpnonce' => 'x' ) + $post ) );
		$target = LearningArea::handle_post( $actor, 'notizen', $post );
		self::assertStringContainsString( 'ccap_status=note_deleted', $target );
		self::assertStringContainsString( 'ccap_q=powerhouse', $target, 'search kept' );
		self::assertSame( 1, self::notes_count( $this->learner ) );

		// Many notes: paging links.
		for ( $i = 0; $i <= NotesView::PER_PAGE; $i++ ) {
			$notes->create( $actor, $this->course, $this->lessons[1], 'Paged note ' . $i );
		}
		$paged = A11yDom::xpath( LearningArea::page( $actor, 'notizen', '', '', array( 'ccap_q' => 'Paged' ) ) );
		self::assertSame( 1, $paged->query( '//nav[@aria-label="Pages of your notes"]//a[@rel="next"]' )->length );
		$second = LearningArea::page(
			$actor,
			'notizen',
			'',
			'',
			array(
				'ccap_q'    => 'Paged',
				'ccap_page' => 2,
			)
		);
		self::assertStringContainsString( 'Page 2 of 2', $second );
	}

	/**
	 * NOTE-008 (export/eraser): the WordPress exporter lists the person's
	 * notes with full text (never other people's); the eraser and the
	 * account deletion remove exactly the person's notes.
	 *
	 * @group NOTE-008
	 * @group PRIV
	 */
	public function test_NOTE_008_export_and_erasure(): void {
		$notes = Notes::current();
		$mine  = $notes->create( Actor::user( $this->learner ), $this->course, $this->lessons[0], 'Exported thought' );
		$notes->create( Actor::user( $this->other ), $this->course, $this->lessons[0], 'Foreign thought' );

		$export = PrivacyService::export( get_userdata( $this->learner )->user_email );
		$items  = array_values( array_filter( $export['data'], static fn( array $i ): bool => 'cc-notes' === $i['group_id'] ) );
		self::assertCount( 1, $items );
		$values = array_column( $items[0]['data'], 'value', 'name' );
		self::assertSame( 'Exported thought', $values['body'] );
		self::assertSame( $mine['uid'], $values['uid'] );
		self::assertSame( (string) $this->lessons[0], $values['lesson_id'] );
		self::assertStringNotContainsString( 'Foreign thought', (string) wp_json_encode( $export ) );
		self::assertSame( array( 'delete', 'cc-notes' ), PrivacyService::PERSON_COLUMNS['ccap_note.user_id'] );
		self::assertSame( 'personal', PrivacyService::CLASSIFICATION['ccap_note'] );
		self::assertContains( 'ccap_note', Schema::personal_data_tables() );

		$erased = PrivacyService::erase( get_userdata( $this->learner )->user_email );
		self::assertTrue( $erased['items_removed'] );
		self::assertSame( 0, self::notes_count( $this->learner ) );
		self::assertSame( 1, self::notes_count( $this->other ), 'other people keep their notes' );

		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $this->other );
		self::assertSame( 0, self::notes_count(), 'account deletion removes the notes' );
	}

	/**
	 * NOTE-009 (retention, deletion guard, uninstall): notes are not removed
	 * by any retention step (RT-46 like RT-03), they protect their lesson
	 * against permanent deletion, and a confirmed uninstall drops the table.
	 *
	 * @group NOTE-009
	 */
	public function test_NOTE_009_retention_guard_and_uninstall(): void {
		$db = Database::current();
		Notes::current()->create( Actor::user( $this->learner ), $this->course, $this->lessons[1], 'Old note' );
		$db->execute( 'UPDATE `' . $db->table( 'ccap_note' ) . "` SET created_at = '2001-01-01 00:00:00', updated_at = '2001-01-01 00:00:00'" );
		RetentionService::run( time() );
		self::assertSame( 1, self::notes_count(), 'no retention step deletes notes (until the person or the eraser does)' );

		// A lesson outside every course (module detached) is protected by a note alone.
		$loose  = $this->post( 'ccap_lesson', 'Loose', $this->post( 'ccap_module', 'M-loose' ) );
		$lesson = get_post( $loose );
		self::assertFalse( DeletionGuard::is_protected( $lesson ) );
		$db->insert(
			'ccap_note',
			array(
				'uid'       => $db->uuid(),
				'user_id'   => $this->learner,
				'course_id' => $this->course,
				'lesson_id' => $loose,
				'body'      => 'note on a lesson that left the course',
			),
			array( 'created_at', 'updated_at' )
		);
		self::assertTrue( DeletionGuard::is_protected( $lesson ), 'a note alone protects the lesson' );
		self::assertFalse( wp_delete_post( $loose, true ), 'permanent deletion refused' );

		update_option( UninstallManifest::GENERAL_SETTINGS_OPTION, array( 'values' => array( UninstallManifest::DELETE_DATA_KEY => true ) ) );
		Uninstaller::uninstall_current_site();
		self::assertArrayNotHasKey( 'ccap_note', self::inspector()->tables() );
	}

	/**
	 * NOTE-010 (migration): schema 1.0.0 without `ccap_note` is migrated
	 * to 1.1.0; existing learning data stays; a second run is a no-op.
	 *
	 * @group NOTE-010
	 * @group MIG
	 */
	public function test_NOTE_010_migration_from_schema_1_0_0(): void {
		$db = Database::current();
		Notes::current()->create( Actor::user( $this->learner ), $this->course, $this->lessons[0], 'before downgrade' );
		$grants = (int) $db->scalar( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_grant' ) . '`' );
		$db->execute( 'DROP TABLE `' . $db->table( 'ccap_note' ) . '`' );
		update_option( Migrator::DB_VERSION, '1.0.0+000000000000' );
		delete_option( Migrator::FINGERPRINT );
		self::assertArrayNotHasKey( 'ccap_note', self::inspector()->tables() );
		self::assertFalse( Plugin::schema_ready() );

		$result = Migrator::for_current_site()->run( MigrationTrigger::CONTEXT_CRON );

		self::assertSame( 'done', $result['status'], $result['error'] );
		self::assertTrue( version_compare( Schema::VERSION, '1.1.0', '>=' ), 'schema 1.1.0 or a later additive version' );
		self::assertSame( Schema::db_version(), get_option( Migrator::DB_VERSION ) );
		self::assertStringStartsWith( Schema::VERSION . '+', (string) get_option( Migrator::DB_VERSION ) );
		self::assertSame( Schema::COMPAT_MIN, get_option( Migrator::COMPAT_MIN ) );
		self::assertArrayHasKey( 'ccap_note', self::inspector()->tables() );
		self::assertSame( Schema::OWNER_COMMENT, self::inspector()->tables()['ccap_note']['comment'] );
		self::assertSame( array( 'user_id', 'lesson_id' ), self::inspector()->indexes( 'ccap_note' )['user_lesson']['columns'] );
		self::assertSame( array(), self::inspector()->drift( Schema::table_names() ) );
		self::assertSame( $grants, (int) $db->scalar( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_grant' ) . '`' ), 'existing data kept' );
		self::assertTrue( Plugin::schema_ready() );
		self::assertSame( 201, self::rest( 'POST', $this->lesson_notes( $this->lessons[0] ), array( 'body' => 'after migration' ) )->get_status() );

		$again = Migrator::for_current_site()->run( MigrationTrigger::CONTEXT_CLI );
		self::assertContains( $again['status'], array( 'none', 'done' ) );
		self::assertSame( array(), $again['dbdelta'] );
	}

	/**
	 * NOTE-011 (MIG-016, code 1.1.0 against schema 1.0.0): until the
	 * migration ran, the lesson page still renders (notes "not available"),
	 * "My notes" answers without error and REST writes get 503.
	 *
	 * @group NOTE-011
	 * @group MIG-016
	 */
	public function test_NOTE_011_new_code_on_old_schema(): void {
		$db = Database::current();
		$db->execute( 'DROP TABLE `' . $db->table( 'ccap_note' ) . '`' );
		update_option( Migrator::FINGERPRINT, 'stale' );
		$actor = Actor::user( $this->learner );
		$db->wpdb()->suppress_errors( true );

		$page = LearningArea::resolve( $actor, $this->path( $this->lessons[0] ) );
		self::assertSame( 200, $page['status'] );
		self::assertStringContainsString( 'L1 text.', $page['body'] );
		self::assertStringContainsString( 'Notes are not available at the moment.', $page['body'] );
		self::assertSame( 200, LearningArea::resolve( $actor, 'notizen' )['status'] );
		self::assertStringContainsString( 'Notes are not available at the moment.', LearningArea::resolve( $actor, 'notizen' )['body'] );
		self::assertStringContainsString( 'ccap_status=ccap_temporarily_unavailable', LearningArea::handle_post( $actor, $this->path( $this->lessons[0] ), self::form( $this->lessons[0], 'note_add', array( 'note_body' => 'x' ) ) ) );
		self::assertFalse( NotesView::has_notes( $actor ) );

		$migrator = Migrator::for_current_site();
		$migrator->on_request();
		self::assertSame( array( 503, 'ccap_maintenance' ), self::code( self::rest( 'POST', $this->lesson_notes( $this->lessons[0] ), array( 'body' => 'x' ) ) ) );
		remove_filter( 'rest_pre_dispatch', array( $migrator, 'filter_rest_maintenance' ), 5 );
		$db->wpdb()->suppress_errors( false );
	}

	/**
	 * NOTE-012 (privacy text): the suggested privacy policy names the notes and who can read them.
	 *
	 * @group NOTE-012
	 */
	public function test_NOTE_012_policy_text(): void {
		$text = PrivacyService::policy_html();
		self::assertStringContainsString( 'Only the learner who wrote a note can read it', $text );
		self::assertSame( 0, preg_match_all( '/<a\s|https?:\/\//i', $text ) );
	}
}
