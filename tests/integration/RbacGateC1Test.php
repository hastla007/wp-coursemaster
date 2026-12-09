<?php
/**
 * FU-PB-03 (PB-RV2-10): RBAC cases of R0-07 §5 that R1-03 handed over to
 * later tasks and that had no test with ID marker yet (gate criterion C-1).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Access\ContentGate;
use CourseCaptain\Access\ContentProtection;
use CourseCaptain\Access\GrantService;
use CourseCaptain\Activity\ActivityService;
use CourseCaptain\Admin\AdminUi;
use CourseCaptain\Admin\ExportArea;
use CourseCaptain\Admin\GradingArea;
use CourseCaptain\Admin\LearnersScreen;
use CourseCaptain\Admin\PreviewScreen;
use CourseCaptain\Assignment\AssignmentService;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Course\CoursePublisher;
use CourseCaptain\Course\CourseStructure;
use CourseCaptain\Exam\ExamRules;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Learner\LessonView;
use CourseCaptain\Learning\AnswerService;
use CourseCaptain\Learning\Favorites;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Roles;
use CourseCaptain\Question\QuestionPresenter;
use CourseCaptain\Question\QuestionRepository;
use CourseCaptain\Question\QuestionTypes;
use CourseCaptain\Storage\Database;

/**
 * Two courses: C-A (administrator) with module M-A, C-B (author RF-AU2)
 * with module M-B; learners U-L1/U-L2 with a grant for C-A, U-X with a
 * grant for C-B; RF-MGR, U-TUT (trainer of C-A).
 *
 * @group R1-03
 * @group FU-PB-03
 */
final class RbacGateC1Test extends SchemaTestCase {

	private const T0 = 1794830400;

	// phpcs:disable Squiz.Commenting.VariableComment.Missing -- Fixture IDs, named after R0-07 §5.1.
	private int $adm;
	private int $au2;
	private int $mgr;
	private int $tut;
	private int $l1;
	private int $l2;
	private int $x;
	private int $course_a;
	private int $course_b;
	private int $module_a;
	private int $module_b;
	/**
	 * Lessons of M-A.
	 *
	 * @var list<int>
	 */
	private array $lessons_a = array();
	private int $lesson_b;
	/**
	 * Pool of M-A.
	 *
	 * @var list<int>
	 */
	private array $pool_a = array();
	private int $question_b;
	// phpcs:enable

	/**
	 * Fixture.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		$this->adm = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->au2 = (int) self::factory()->user->create( array( 'role' => Roles::AUTHOR ) );
		$this->mgr = (int) self::factory()->user->create( array( 'role' => Roles::COURSE_MANAGER ) );
		$this->tut = (int) self::factory()->user->create( array( 'role' => Roles::TRAINER ) );
		$this->l1  = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->l2  = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->x   = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		PolicyService::flush();

		$this->course_a = $this->post( 'ccap_course', 'publish', $this->adm );
		$this->course_b = $this->post( 'ccap_course', 'publish', $this->au2 );
		$this->module_a = $this->post( 'ccap_module', 'publish', $this->adm );
		$this->module_b = $this->post( 'ccap_module', 'publish', $this->au2 );
		PolicyService::flush();
		CourseStructure::current()->assign_module( Actor::user( $this->adm ), $this->course_a, $this->module_a );
		CourseStructure::current()->assign_module( Actor::user( $this->adm ), $this->course_b, $this->module_b );
		for ( $i = 0; $i < 2; $i++ ) {
			$lesson            = $this->post( 'ccap_lesson', 'publish', $this->adm, $this->module_a, 'Lesson text A' . $i );
			$this->lessons_a[] = $lesson;
			ActivityService::current()->define( Actor::user( $this->adm ), $lesson, 'lesson', array() );
			$this->pool_a[] = $this->question( $this->module_a );
		}
		$this->lesson_b = $this->post( 'ccap_lesson', 'publish', $this->au2, $this->module_b, 'Lesson text B' );
		ActivityService::current()->define( Actor::user( $this->adm ), $this->lesson_b, 'lesson', array() );
		$this->question_b = $this->question( $this->module_b );

		$this->grant( $this->l1, $this->course_a );
		$this->grant( $this->l2, $this->course_a );
		$this->grant( $this->x, $this->course_b );
		Database::current()->insert(
			'ccap_course_staff',
			array(
				'course_id' => $this->course_a,
				'user_id'   => $this->tut,
				'role'      => 'trainer',
				'group_id'  => 0,
			),
			array( 'created_at', 'updated_at' )
		);
		PolicyService::flush();
		ContentProtection::flush();
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core hook under test.
	}

	/**
	 * Reset clocks and request state.
	 */
	public function tear_down(): void {
		ContentGate::set_now( null );
		wp_set_current_user( 0 );
		unset( $GLOBALS['wp_rest_auth_cookie'], $_REQUEST['_wpnonce'] );
		parent::tear_down();
	}

	/**
	 * Post of the own types.
	 *
	 * @param string $type      Type.
	 * @param string $status    Status.
	 * @param int    $author    Author.
	 * @param int    $parent_id Parent.
	 * @param string $content   Content.
	 * @return int
	 */
	private function post( string $type, string $status, int $author, int $parent_id = 0, string $content = '' ): int {
		return (int) wp_insert_post(
			array(
				'post_type'    => $type,
				'post_status'  => $status,
				'post_author'  => $author,
				'post_parent'  => $parent_id,
				'post_title'   => $type . ' ' . wp_generate_password( 4, false ),
				'post_content' => $content,
			)
		);
	}

	/**
	 * Published single-choice question in a module pool.
	 *
	 * @param int $module Module.
	 * @return int
	 */
	private function question( int $module ): int {
		$admin = Actor::user( $this->adm );
		$q     = QuestionRepository::current()->create(
			$admin,
			array(
				'question_type' => QuestionTypes::SINGLE,
				'question_text' => 'Q ' . wp_generate_password( 6, false ),
				'answers'       => array(
					array(
						'key'     => 'A',
						'text'    => 'a',
						'correct' => true,
					),
					array(
						'key'  => 'B',
						'text' => 'b',
					),
				),
			)
		);
		QuestionRepository::current()->publish( $admin, $q );
		QuestionRepository::current()->add_to_pool( $admin, $module, $q );
		return $q;
	}

	/**
	 * Active manual grant.
	 *
	 * @param int                  $user   User.
	 * @param int                  $course Course.
	 * @param array<string, mixed> $extra  Columns.
	 * @return int
	 */
	private function grant( int $user, int $course, array $extra = array() ): int {
		$db = Database::current();
		$id = $db->insert(
			'ccap_grant',
			$extra + array(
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
	 * REST call as a user; returns status and body (errors flattened: code, reason).
	 *
	 * @param int                  $user   User (0 = guest).
	 * @param string               $method Method.
	 * @param string               $route  Route (full, with namespace).
	 * @param array<string, mixed> $params Parameters.
	 * @return array{0: int, 1: array<string, mixed>}
	 */
	private static function rest( int $user, string $method, string $route, array $params = array() ): array {
		wp_set_current_user( $user );
		$request = new \WP_REST_Request( $method, $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		$response = rest_do_request( $request );
		$data     = (array) $response->get_data();
		if ( isset( $data['data'] ) && is_array( $data['data'] ) ) {
			$data += $data['data'];
		}
		wp_set_current_user( 0 );
		return array( $response->get_status(), $data );
	}

	/**
	 * Row count.
	 *
	 * @param string $table Table without prefix.
	 * @param string $where SQL condition (trusted test input).
	 * @return int
	 */
	private static function rows( string $table, string $where = '1=1' ): int {
		$db = Database::current();
		return (int) $db->scalar( 'SELECT COUNT(*) FROM `' . $db->table( $table ) . '` WHERE ' . $where );
	}

	/**
	 * Expect a CourseException; returns it.
	 *
	 * @param callable $call Call.
	 * @param string   $code Code.
	 * @return CourseException
	 */
	private static function rejected( callable $call, string $code ): CourseException {
		try {
			$call();
		} catch ( CourseException $e ) {
			self::assertSame( $code, $e->error_code, $e->getMessage() );
			return $e;
		}
		self::fail( 'expected ' . $code );
	}

	/**
	 * Set a role and let the policy see it (P-11).
	 *
	 * @param int    $user User.
	 * @param string $role Role ('' = none).
	 */
	private static function set_role( int $user, string $role ): void {
		( new \WP_User( $user ) )->set_role( $role );
		clean_user_cache( $user );
		PolicyService::flush();
		ContentProtection::flush();
	}

	/**
	 * RBAC-011: RF-AU2 takes over C-A per core REST (`author=<RF-AU2>`) and
	 * moves the own C-B to U-X — both 403 (changing the author needs
	 * `ccap_edit_others_courses`); `post_author` stays unchanged.
	 *
	 * @group RBAC-011
	 */
	public function test_RBAC_011_author_change_per_core_rest(): void {
		[ $status ] = self::rest( $this->au2, 'POST', '/wp/v2/ccap_course/' . $this->course_a, array( 'author' => $this->au2 ) );
		self::assertSame( 403, $status, 'take over C-A' );
		[ $status ] = self::rest( $this->au2, 'POST', '/wp/v2/ccap_course/' . $this->course_b, array( 'author' => $this->x ) );
		self::assertSame( 403, $status, 'move C-B to U-X' );
		self::assertSame( array( $this->adm, $this->au2 ), array( (int) get_post_field( 'post_author', $this->course_a ), (int) get_post_field( 'post_author', $this->course_b ) ) );
		self::assertFalse( user_can( $this->au2, 'ccap_edit_others_courses' ) );
		[ $status ] = self::rest( $this->au2, 'POST', '/wp/v2/ccap_course/' . $this->course_b, array( 'title' => 'Renamed by the author' ) );
		self::assertSame( 200, $status, 'own course stays editable' );
	}

	/**
	 * RBAC-014: a drip-locked lesson — the lesson view (GET) shows only the
	 * lock notice, `PUT …/progress` answers 403 `scheduled_release` and
	 * writes no row into `ccap_activity_progress`.
	 *
	 * @group RBAC-014
	 */
	public function test_RBAC_014_drip_locked_lesson(): void {
		$db = Database::current();
		$db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_grant' ) . '` SET valid_from = %s WHERE user_id = %d', gmdate( 'Y-m-d H:i:s', self::T0 ), $this->l1 ) );
		$db->insert(
			'ccap_access_rule',
			array(
				'course_id'   => $this->course_a,
				'module_id'   => $this->module_a,
				'scope'       => 'view',
				'access_type' => 'drip',
				'limit_value' => 3,
			)
		);
		PolicyService::flush();
		ContentGate::set_now( self::T0 + 86400 );

		$view = LessonView::render( Actor::user( $this->l1 ), $this->course_a, $this->lessons_a[0] );
		self::assertSame( 403, $view['status'] );
		self::assertStringNotContainsString( 'Lesson text A0', $view['body'] );

		[ $status, $body ] = self::rest( $this->l1, 'PUT', '/course-captain/v1/courses/' . $this->course_a . '/lessons/' . $this->lessons_a[0] . '/progress', array( 'kind' => 'confirm' ) );
		self::assertSame( array( 403, 'ccap_content_locked', 'scheduled_release' ), array( $status, $body['code'], $body['reason'] ) );
		self::assertSame( 0, self::rows( 'ccap_activity_progress', 'user_id = ' . $this->l1 ) );
	}

	/**
	 * RBAC-015: guest and U-X get no lesson text through the core REST API
	 * (`/wp/v2/ccap_lesson/<id>`, list and search), no excerpt, and lessons
	 * stay out of search, sitemap and oEmbed. Learners with access and
	 * editors keep the text.
	 *
	 * @group RBAC-015
	 */
	public function test_RBAC_015_lesson_text_not_exposed(): void {
		$lesson = $this->lessons_a[0];
		foreach ( array(
			'guest' => 0,
			'U-X'   => $this->x,
		) as $label => $user ) {
			[ $status, $body ] = self::rest( $user, 'GET', '/wp/v2/ccap_lesson/' . $lesson, array( 'context' => 'view' ) );
			$json              = (string) wp_json_encode( $body );
			self::assertStringNotContainsString( 'Lesson text A0', $json, $label . ': single' );
			if ( 200 === $status ) {
				self::assertTrue( $body['content']['protected'], $label );
			}
			[ , $list ] = self::rest( $user, 'GET', '/wp/v2/ccap_lesson' );
			self::assertStringNotContainsString( 'Lesson text A', (string) wp_json_encode( $list ), $label . ': list' );
			[ , $found ] = self::rest( $user, 'GET', '/wp/v2/search', array( 'search' => 'Lesson' ) );
			self::assertNotContains( $lesson, array_map( 'intval', array_column( $found, 'id' ) ), $label . ': search' );
			wp_set_current_user( $user );
			self::assertStringNotContainsString( 'Lesson text', (string) apply_filters( 'get_the_excerpt', 'Lesson text A0', get_post( $lesson ) ), $label . ': excerpt' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core filter under test.
			wp_set_current_user( 0 );
		}
		self::assertFalse( is_post_type_viewable( 'ccap_lesson' ), 'no permalink, feed or search' );
		self::assertSame( 0, \CourseCaptain\Seo\CourseSeo::oembed( $lesson ) );
		self::assertArrayNotHasKey( 'ccap_lesson', \CourseCaptain\Seo\CourseSeo::sitemap_post_types( array( 'ccap_lesson' => 1 ) ) );

		[ , $own ] = self::rest( $this->l1, 'GET', '/wp/v2/ccap_lesson/' . $lesson );
		self::assertStringContainsString( 'Lesson text A0', (string) wp_json_encode( $own ), 'learner with access' );
		[ , $edit ] = self::rest( $this->adm, 'GET', '/wp/v2/ccap_lesson/' . $lesson );
		self::assertStringContainsString( 'Lesson text A0', (string) wp_json_encode( $edit ), 'editor' );
	}

	/**
	 * RBAC-016: U-X opening a lesson with an access requirement gets the
	 * gate notice without content; page-builder data of the lesson is
	 * dropped, the content filter shows the notice.
	 *
	 * @group RBAC-016
	 */
	public function test_RBAC_016_gate_notice_and_builder_data(): void {
		$lesson = $this->lessons_a[1];
		$view   = LessonView::render( Actor::user( $this->x ), $this->course_a, $lesson );
		self::assertSame( 403, $view['status'] );
		self::assertStringNotContainsString( 'Lesson text A1', $view['body'] );
		self::assertStringContainsString( 'ccap-locked', $view['body'] );

		$layout = array(
			array(
				'id'     => 'a1',
				'elType' => 'section',
			),
		);
		wp_set_current_user( $this->x );
		self::assertSame( array(), apply_filters( 'elementor/frontend/builder_content_data', $layout, $lesson ), 'builder data dropped' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals, WordPress.NamingConventions.ValidHookName -- Foreign filter emulated.
		$GLOBALS['post'] = get_post( $lesson ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Test context.
		self::assertStringNotContainsString( 'Lesson text', (string) apply_filters( 'the_content', 'Lesson text A1' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core filter under test.
		wp_set_current_user( $this->l1 );
		ContentProtection::flush();
		self::assertSame( $layout, apply_filters( 'elementor/frontend/builder_content_data', $layout, $lesson ), 'learner with access' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals, WordPress.NamingConventions.ValidHookName -- Foreign filter emulated.
		self::assertStringContainsString( 'Lesson text A1', (string) apply_filters( 'the_content', 'Lesson text A1' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core filter under test.
		unset( $GLOBALS['post'] );
	}

	/**
	 * Preview screen HTML as the viewer (the content filters read the current user).
	 *
	 * @param int $course Course.
	 * @param int $user   Viewer.
	 * @return string
	 */
	private function preview( int $course, int $user ): string {
		wp_set_current_user( $user );
		$html = PreviewScreen::html( $course, $user );
		wp_set_current_user( 0 );
		return $html;
	}

	/**
	 * RBAC-017 / RBAC-018: RF-AU2 cannot preview a draft lesson of C-A
	 * (REST 403/404, preview screen refused); the own draft lesson of C-B
	 * is visible (200) until the author role is withdrawn, then not any
	 * more (no M-03).
	 *
	 * @group RBAC-017
	 * @group RBAC-018
	 */
	public function test_RBAC_017_018_draft_lesson_preview(): void {
		$draft_a = $this->post( 'ccap_lesson', 'draft', $this->adm, $this->module_a, 'Draft text A' );
		$draft_b = $this->post( 'ccap_lesson', 'draft', $this->au2, $this->module_b, 'Draft text B' );
		PolicyService::flush();

		[ $status, $body ] = self::rest( $this->au2, 'GET', '/wp/v2/ccap_lesson/' . $draft_a );
		self::assertContains( $status, array( 403, 404 ) );
		self::assertStringNotContainsString( 'Draft text A', (string) wp_json_encode( $body ) );
		self::assertFalse( user_can( $this->au2, 'read_post', $draft_a ) );
		self::assertStringNotContainsString( 'Draft text A', $this->preview( $this->course_a, $this->au2 ) );

		[ $status, $body ] = self::rest( $this->au2, 'GET', '/wp/v2/ccap_lesson/' . $draft_b, array( 'context' => 'edit' ) );
		self::assertSame( 200, $status );
		self::assertStringContainsString( 'Draft text B', (string) wp_json_encode( $body ) );
		self::assertStringContainsString( 'Draft text B', $this->preview( $this->course_b, $this->au2 ) );

		// RBAC-018: role withdrawn → no M-03, the own draft is gone.
		self::set_role( $this->au2, '' );
		[ $status, $body ] = self::rest( $this->au2, 'GET', '/wp/v2/ccap_lesson/' . $draft_b );
		self::assertContains( $status, array( 403, 404 ) );
		self::assertStringNotContainsString( 'Draft text B', (string) wp_json_encode( $body ) );
		self::assertFalse( user_can( $this->au2, 'read_post', $draft_b ) );
		self::assertStringNotContainsString( 'Draft text B', $this->preview( $this->course_b, $this->au2 ) );
	}

	/**
	 * RBAC-019: after the grant of U-L2 is revoked, `PUT …/progress` answers
	 * 403 `revoked` and the progress stays unchanged.
	 *
	 * @group RBAC-019
	 */
	public function test_RBAC_019_revoked_grant_progress(): void {
		$route      = '/course-captain/v1/courses/' . $this->course_a . '/lessons/' . $this->lessons_a[0] . '/progress';
		[ $status ] = self::rest( $this->l2, 'PUT', $route, array( 'kind' => 'view' ) );
		self::assertSame( 200, $status );
		$db     = Database::current();
		$before = $db->rows( $db->prepare( 'SELECT * FROM `' . $db->table( 'ccap_activity_progress' ) . '` WHERE user_id = %d', $this->l2 ) );
		$db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_grant' ) . "` SET status = 'revoked' WHERE user_id = %d", $this->l2 ) );
		do_action( 'course_captain_policy_changed' );

		[ $status, $body ] = self::rest( $this->l2, 'PUT', $route, array( 'kind' => 'confirm' ) );
		self::assertSame( array( 403, 'ccap_content_locked', 'revoked' ), array( $status, $body['code'], $body['reason'] ) );
		self::assertSame( $before, $db->rows( $db->prepare( 'SELECT * FROM `' . $db->table( 'ccap_activity_progress' ) . '` WHERE user_id = %d', $this->l2 ) ) );
	}

	/**
	 * RBAC-021: favourite of a question that is only in C-B, set under C-A
	 * by U-L1 (no grant for C-B) → 404, no row in `ccap_favorite`.
	 *
	 * @group RBAC-021
	 */
	public function test_RBAC_021_favorite_outside_course(): void {
		[ $status, $body ] = self::rest( $this->l1, 'PUT', '/course-captain/v1/courses/' . $this->course_a . '/favorites/' . $this->question_b );
		self::assertSame( array( 404, 'ccap_not_found' ), array( $status, $body['code'] ) );
		[ $status ] = self::rest( $this->l1, 'PUT', '/course-captain/v1/courses/' . $this->course_b . '/favorites/' . $this->question_b );
		self::assertContains( $status, array( 403, 404 ), 'no grant for C-B' );
		self::assertSame( 0, self::rows( 'ccap_favorite' ) );
		[ $status ] = self::rest( $this->l1, 'PUT', '/course-captain/v1/courses/' . $this->course_a . '/favorites/' . $this->pool_a[0] );
		self::assertSame( 200, $status, 'own course' );
	}

	/**
	 * RBAC-022 / RBAC-027 / RBAC-028: `POST /answers` with a question token
	 * issued for U-X (422 `ccap_invalid_token`, R0-19 §8 delta to R0-07),
	 * with an expired token (403 `expired`) and after a learner lock
	 * (`ccap_account_locked`); none of them writes an attempt.
	 *
	 * @group RBAC-022
	 * @group RBAC-027
	 * @group RBAC-028
	 */
	public function test_RBAC_022_027_028_answer_tokens(): void {
		$presenter = QuestionPresenter::current();
		$answer    = static fn( int $user, string $token ): array => self::rest(
			$user,
			'POST',
			'/course-captain/v1/answers',
			array(
				'token'           => $token,
				'answer'          => array( 'A' ),
				'idempotency_key' => wp_generate_uuid4(),
			)
		);

		// RBAC-022: token of U-X (grant for C-B) used by U-L1.
		$foreign           = $presenter->deliver( Actor::user( $this->x ), $this->course_b, $this->module_b, $this->question_b )['token'];
		[ $status, $body ] = $answer( $this->l1, $foreign );
		self::assertSame( array( 422, 'ccap_invalid_token' ), array( $status, $body['code'] ) );
		self::assertSame( 0, self::rows( 'ccap_attempt' ) );

		// RBAC-027: token issued before valid_until, answer sent afterwards.
		$token = $presenter->deliver( Actor::user( $this->l1 ), $this->course_a, $this->module_a, $this->pool_a[0] )['token'];
		$db    = Database::current();
		$db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_grant' ) . '` SET valid_until = %s WHERE user_id = %d', $db->now( -60 ), $this->l1 ) );
		do_action( 'course_captain_policy_changed' );
		[ $status, $body ] = $answer( $this->l1, $token );
		self::assertSame( array( 403, 'ccap_content_locked', 'expired' ), array( $status, $body['code'], $body['reason'] ) );
		self::assertSame( 0, self::rows( 'ccap_attempt' ) );
		// The token's own lifetime counts the same way.
		$parts             = explode( '.', $presenter->deliver( Actor::user( $this->l2 ), $this->course_a, $this->module_a, $this->pool_a[0] )['token'] );
		$claims            = json_decode( (string) base64_decode( strtr( $parts[0], '-_', '+/' ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reads the test's own token.
		$claims['exp']     = time() - 1;
		$stale             = ( new \ReflectionMethod( QuestionPresenter::class, 'sign' ) )->invoke( null, $claims );
		[ $status, $body ] = $answer( $this->l2, (string) $stale );
		self::assertSame( array( 403, 'ccap_content_locked' ), array( $status, $body['code'] ) );
		self::assertSame( 0, self::rows( 'ccap_attempt' ) );

		// RBAC-028: token issued before the learner lock, answer afterwards.
		$token = $presenter->deliver( Actor::user( $this->l2 ), $this->course_a, $this->module_a, $this->pool_a[1] )['token'];
		$db->insert(
			'ccap_learner_lock',
			array(
				'user_id'     => $this->l2,
				'reason_code' => 'test',
				'valid_from'  => $db->now( -60 ),
			),
			array( 'created_at', 'updated_at' )
		);
		do_action( 'course_captain_policy_changed' );
		[ $status, $body ] = $answer( $this->l2, $token );
		self::assertSame( array( 403, 'ccap_account_locked' ), array( $status, $body['code'] ) );
		self::assertSame( 0, self::rows( 'ccap_attempt' ) );
	}

	/**
	 * RBAC-023: practice with a module of another course (`?module=<M-B>`
	 * on C-A) and the trainer with a collection of U-X → 404.
	 *
	 * @group RBAC-023
	 */
	public function test_RBAC_023_foreign_module_and_collection(): void {
		[ $status, $body ] = self::rest(
			$this->l1,
			'GET',
			'/course-captain/v1/courses/' . $this->course_a . '/practice',
			array(
				'module'   => (string) $this->module_b,
				'question' => (string) $this->question_b,
			)
		);
		self::assertSame( array( 404, 'ccap_not_found' ), array( $status, $body['code'] ?? wp_json_encode( $body ) ) );

		$this->grant( $this->x, $this->course_a );
		Favorites::current()->add( Actor::user( $this->x ), $this->course_a, $this->pool_a[0] );
		$collection        = Favorites::current()->create_collection( Actor::user( $this->x ), $this->course_a, 'Mine' );
		[ $status, $body ] = self::rest( $this->l1, 'GET', '/course-captain/v1/courses/' . $this->course_a . '/next-question', array( 'mode' => 'favorites', 'collection' => (string) $collection ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short test input.
		self::assertSame( array( 404, 'ccap_not_found' ), array( $status, $body['code'] ?? wp_json_encode( $body ) ) );
		[ $status ] = self::rest( $this->x, 'GET', '/course-captain/v1/courses/' . $this->course_a . '/next-question', array( 'mode' => 'favorites', 'collection' => (string) $collection ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short test input.
		self::assertSame( 200, $status, 'own collection' );
	}

	/**
	 * RBAC-031: starting an exam of C-A with a fixed variant of C-B → 404,
	 * no attempt.
	 *
	 * @group RBAC-031
	 */
	public function test_RBAC_031_foreign_variant(): void {
		$admin = Actor::user( $this->adm );
		$rule  = ExamRules::current()->create(
			$admin,
			$this->course_a,
			'v1',
			array(
				'min_ratio' => array(
					'num' => 1,
					'den' => 2,
				),
			),
			600
		);
		ExamRules::current()->set_blueprint( $admin, $rule, $this->module_a, 1 );
		ExamRules::current()->publish( $admin, $rule );
		$variant_b         = ExamRules::current()->create_variant( $admin, $this->course_b, 1, array( $this->question_b ) );
		[ $status, $body ] = self::rest(
			$this->l1,
			'POST',
			'/course-captain/v1/courses/' . $this->course_a . '/exam-sessions',
			array(
				'rule'        => (string) $rule,
				'variant'     => $variant_b,
				'request_key' => 'rbac031-' . wp_generate_password( 8, false ),
			)
		);
		self::assertSame( array( 404, 'ccap_not_found' ), array( $status, $body['code'] ) );
		self::assertSame( 0, self::rows( 'ccap_exam_session' ) );
	}

	/**
	 * Submitted text assignment of U-L1 in C-A (graded by U-TUT).
	 *
	 * @return string Submission UID.
	 */
	private function submission(): string {
		$admin  = Actor::user( $this->adm );
		$lesson = $this->post( 'ccap_lesson', 'publish', $this->adm, $this->module_a );
		ActivityService::current()->define(
			$admin,
			$lesson,
			'assignment',
			array(
				'submission_type' => 'text',
				'max_points'      => 10,
				'passing_points'  => 6,
				'instructions'    => 'Describe the knot.',
			),
			array( 'type' => 'graded' )
		);
		CoursePublisher::current()->publish( $admin, $this->course_a );
		$service = AssignmentService::current();
		$draft   = $service->save_draft( Actor::user( $this->l1 ), $this->course_a, $lesson, 'Bowline: loop, then tuck.' );
		$service->submit( Actor::user( $this->l1 ), $draft['submission_uid'] );
		return $draft['submission_uid'];
	}

	/**
	 * RBAC-039: the trainer's assignment is removed while the grading form
	 * is open; submitting the grade → 403, no evaluation stored.
	 *
	 * @group RBAC-039
	 */
	public function test_RBAC_039_grade_after_assignment_removed(): void {
		$uid  = $this->submission();
		$form = array(
			'op'          => 'grade',
			'nonce_op'    => 'grading',
			'submission'  => $uid,
			'points'      => '7',
			'feedback'    => 'Good.',
			'request_key' => wp_generate_uuid4(),
		);
		wp_set_current_user( $this->tut );
		$form['_wpnonce'] = wp_create_nonce( AdminUi::nonce_action( GradingArea::ACTION, 'grading', 0 ) );
		wp_set_current_user( 0 );
		self::assertTrue( PolicyService::instance()->decide( Actor::user( $this->tut ), PolicyService::GRADE_SUBMISSION, array( (int) Database::current()->scalar( Database::current()->prepare( 'SELECT id FROM `' . Database::current()->table( 'ccap_assignment_submission' ) . '` WHERE uid = %s', $uid ) ) ) )->allowed, 'form was allowed' );

		Database::current()->execute( Database::current()->prepare( 'DELETE FROM `' . Database::current()->table( 'ccap_course_staff' ) . '` WHERE user_id = %d', $this->tut ) );
		do_action( 'course_captain_policy_changed' );
		wp_set_current_user( $this->tut );
		$out = GradingArea::process( $form, $this->tut );
		wp_set_current_user( 0 );
		// No longer assigned: the submission is not visible any more (404 instead of 403, no existence oracle, P-02).
		self::assertContains( $out['result'], array( 'ccap_forbidden', 'ccap_not_found' ) );
		[ $status ] = self::rest(
			$this->tut,
			'PUT',
			'/course-captain/v1/assignment-submissions/' . $uid . '/grade',
			array(
				'action'       => 'grade',
				'points_milli' => 7000,
				'request_key'  => 'rbac039-rest-1',
			)
		);
		self::assertContains( $status, array( 403, 404 ) );
		self::assertSame( 0, self::rows( 'ccap_assignment_grade' ) );
	}

	/**
	 * RBAC-040: grading without or with a foreign nonce is refused — the
	 * admin form answers `ccap_invalid_nonce`, a cookie-authenticated REST
	 * call `rest_cookie_invalid_nonce` (403); nothing is stored.
	 *
	 * @group RBAC-040
	 */
	public function test_RBAC_040_grade_without_or_with_foreign_nonce(): void {
		$uid  = $this->submission();
		$form = array(
			'op'          => 'grade',
			'nonce_op'    => 'grading',
			'submission'  => $uid,
			'points'      => '7',
			'request_key' => wp_generate_uuid4(),
		);
		wp_set_current_user( $this->tut );
		self::assertSame( 'ccap_invalid_nonce', GradingArea::process( $form, $this->tut )['result'], 'without nonce' );
		$foreign = $form + array( '_wpnonce' => wp_create_nonce( AdminUi::nonce_action( LearnersScreen::ACTION, 'grant', 0 ) ) );
		self::assertSame( 'ccap_invalid_nonce', GradingArea::process( $foreign, $this->tut )['result'], 'nonce of another form' );

		// REST with cookie authentication: core nonce check stays in force.
		$GLOBALS['wp_rest_auth_cookie'] = true; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- Core global under test.
		$_REQUEST['_wpnonce']           = wp_create_nonce( 'another_action' );
		$check                          = rest_cookie_check_errors( null );
		self::assertInstanceOf( \WP_Error::class, $check );
		self::assertSame( 'rest_cookie_invalid_nonce', $check->get_error_code() );
		self::assertSame( 403, $check->get_error_data()['status'] );
		self::assertSame( 0, self::rows( 'ccap_assignment_grade' ) );
	}

	/**
	 * RBAC-041: `GET /me/courses?user_id=<U-X>` ignores the parameter.
	 *
	 * @group RBAC-041
	 */
	public function test_RBAC_041_user_id_parameter_ignored(): void {
		[ $status, $mine ]  = self::rest( $this->l1, 'GET', '/course-captain/v1/me/courses' );
		[ $again, $forged ] = self::rest( $this->l1, 'GET', '/course-captain/v1/me/courses', array( 'user_id' => $this->x ) );
		self::assertSame( array( 200, 200 ), array( $status, $again ) );
		self::assertSame( $mine, $forged );
		self::assertNotEmpty( $mine );
		$ids = array_map( static fn( $uid ): int => \CourseCaptain\Learner\LearnerQueries::current()->course_id( (string) $uid ), array_column( $forged, 'course_uid' ) );
		self::assertSame( array( $this->course_a ), $ids, 'only own courses, not the C-B of U-X' );
	}

	/**
	 * Learners-screen form for a grant change.
	 *
	 * @param string $op     Operation.
	 * @param int    $grant  Grant in the nonce.
	 * @param int    $target Grant posted as object.
	 * @return array<string, mixed>
	 */
	private function grant_form( string $op, int $grant, int $target ): array {
		wp_set_current_user( $this->mgr );
		$nonce = wp_create_nonce( AdminUi::nonce_action( LearnersScreen::ACTION, $op, $grant ) );
		return array(
			'op'       => $op,
			'course'   => $this->course_a,
			'object'   => $target,
			'reason'   => 'Ticket 4711: support case',
			'confirm'  => '1',
			'_wpnonce' => $nonce,
		);
	}

	/**
	 * RBAC-043 / RBAC-044: a grant change with the nonce of grant G-1 on
	 * grant G-10, without nonce or as GET (no POST data) is refused; G-10
	 * stays unchanged.
	 *
	 * @group RBAC-043
	 * @group RBAC-044
	 */
	public function test_RBAC_043_044_grant_change_nonce(): void {
		$db  = Database::current();
		$g1  = (int) $db->scalar( $db->prepare( 'SELECT id FROM `' . $db->table( 'ccap_grant' ) . '` WHERE user_id = %d', $this->l1 ) );
		$g10 = (int) $db->scalar( $db->prepare( 'SELECT id FROM `' . $db->table( 'ccap_grant' ) . '` WHERE user_id = %d', $this->l2 ) );
		$row = static fn(): array => (array) $db->row( $db->prepare( 'SELECT status, row_version, valid_until FROM `' . $db->table( 'ccap_grant' ) . '` WHERE id = %d', $g10 ) );
		$was = $row();
		wp_set_current_user( $this->mgr );
		foreach ( array( 'suspend', 'revoke' ) as $op ) {
			self::assertSame( 'ccap_invalid_nonce', LearnersScreen::process( $this->grant_form( $op, $g1, $g10 ), $this->mgr )['result'], 'RBAC-043 ' . $op );
		}
		$without = $this->grant_form( 'suspend', $g10, $g10 );
		unset( $without['_wpnonce'] );
		self::assertSame( 'ccap_invalid_nonce', LearnersScreen::process( $without, $this->mgr )['result'], 'RBAC-044 without nonce' );
		// RBAC-044 GET: the admin-post handler reads only POST data, so a GET request has no operation.
		self::assertSame( 'ccap_not_found', LearnersScreen::process( array(), $this->mgr )['result'], 'RBAC-044 GET' );
		self::assertSame( $was, $row() );
		// The matching nonce works (control).
		self::assertSame( 'ok', LearnersScreen::process( $this->grant_form( 'suspend', $g10, $g10 ), $this->mgr )['result'] );
		wp_set_current_user( 0 );
	}

	/**
	 * RBAC-046: an expired grant G-7 is not revived silently by
	 * "extending": the extension is refused (409); the manager reactivates
	 * it as a new revision with an event in `ccap_grant_event`, and access
	 * exists only afterwards.
	 *
	 * @group RBAC-046
	 */
	public function test_RBAC_046_expired_grant_new_revision(): void {
		$db     = Database::current();
		$g7     = $this->grant(
			$this->l2,
			$this->course_b,
			array(
				'status'      => 'expired',
				'valid_until' => $db->now( -3600 ),
			)
		);
		$mgr    = Actor::user( $this->mgr );
		$access = fn(): bool => PolicyService::instance()->decide( Actor::user( $this->l2 ), PolicyService::LEARN, array( $this->course_b ) )->allowed;
		$events = static fn(): int => (int) $db->scalar( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_grant_event' ) . '`' );
		$before = $events();
		self::assertFalse( $access() );
		self::rejected( fn() => GrantService::current()->extend( $mgr, $g7, $db->now( 86400 ), 'Ticket 4712: goodwill' ), 'ccap_conflict' );
		PolicyService::flush();
		self::assertFalse( $access(), 'no silent revival' );
		self::assertSame( 'expired', $db->scalar( $db->prepare( 'SELECT status FROM `' . $db->table( 'ccap_grant' ) . '` WHERE id = %d', $g7 ) ) );

		$new = GrantService::current()->reactivate( $mgr, $g7, 'reactivated', $db->now( 86400 ) );
		PolicyService::flush();
		self::assertNotSame( $g7, $new );
		self::assertGreaterThan( $before, $events(), 'event in ccap_grant_event' );
		self::assertSame( '2', (string) $db->scalar( $db->prepare( 'SELECT source_revision FROM `' . $db->table( 'ccap_grant' ) . '` WHERE id = %d', $new ) ) );
		self::assertSame( 'expired', $db->scalar( $db->prepare( 'SELECT status FROM `' . $db->table( 'ccap_grant' ) . '` WHERE id = %d', $g7 ) ) );
		self::assertTrue( $access(), 'access only after the new revision' );
	}

	/**
	 * RBAC-088: RF-AU2 cannot export C-A; with the export capability the
	 * own C-B is exportable, after the author role is withdrawn not any more.
	 *
	 * @group RBAC-088
	 */
	public function test_RBAC_088_export_rights(): void {
		$form   = function ( int $course ): array {
			wp_set_current_user( $this->au2 );
			$nonce = wp_create_nonce( AdminUi::nonce_action( ExportArea::ACTION, 'export', 0 ) );
			return array(
				'op'       => 'export',
				'object'   => 0,
				'courses'  => array( $course ),
				'_wpnonce' => $nonce,
			);
		};
		$export = function ( int $course ) use ( $form ): string {
			wp_set_current_user( $this->au2 );
			$out = ExportArea::process( $form( $course ), $this->au2 );
			wp_set_current_user( 0 );
			if ( '' !== $out['file'] && is_file( $out['file'] ) ) {
				wp_delete_file( $out['file'] );
			}
			return $out['result'];
		};
		self::assertSame( 'ccap_forbidden', $export( $this->course_a ), 'default author role has no export' );

		( new \WP_User( $this->au2 ) )->add_cap( ExportArea::CAP );
		clean_user_cache( $this->au2 );
		PolicyService::flush();
		self::assertContains( $export( $this->course_a ), array( 'ccap_forbidden', 'ccap_not_found' ), 'C-A: not the author' );
		try {
			\CourseCaptain\Import\PackageExporter::collect( Actor::user( $this->au2 ), array( $this->course_a ) );
			self::fail( 'C-A must not be collected' );
		} catch ( CourseException $e ) {
			self::assertContains( $e->error_code, array( 'ccap_forbidden', 'ccap_not_found' ) );
		}
		self::assertSame( 'ok', $export( $this->course_b ), 'own course' );

		self::set_role( $this->au2, '' );
		self::assertTrue( user_can( $this->au2, ExportArea::CAP ), 'the user capability itself stays' );
		self::assertContains( $export( $this->course_b ), array( 'ccap_forbidden', 'ccap_not_found' ), 'C-B after the role is withdrawn' );
	}
}
