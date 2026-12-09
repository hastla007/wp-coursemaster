<?php
/**
 * R2-03: duplicate a course, neutral starter templates through the importer.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Activity\ActivityService;
use CourseCaptain\Admin\AuthoringService;
use CourseCaptain\Admin\EditorScreens;
use CourseCaptain\Admin\TemplatesScreen;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Course\CoursePublisher;
use CourseCaptain\Course\CourseStructure;
use CourseCaptain\Course\CourseTemplates;
use CourseCaptain\Course\ObjectIdentity;
use CourseCaptain\Exam\ExamRules;
use CourseCaptain\Import\ImportService;
use CourseCaptain\Import\PackageExporter;
use CourseCaptain\Import\Rights;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Publish\CourseValidator;
use CourseCaptain\Question\QuestionRepository;
use CourseCaptain\Question\QuestionTypes;
use CourseCaptain\Storage\Database;

/**
 * Real tables and packages.
 *
 * @group R2-03
 */
final class CourseTemplatesTest extends SchemaTestCase {

	/**
	 * Admin.
	 *
	 * @var int
	 */
	private int $admin;

	/**
	 * Fixture.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		$this->admin = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin );
		PolicyService::flush();
	}

	/**
	 * Post.
	 *
	 * @param string $type      Type.
	 * @param string $status    Status.
	 * @param string $title     Title.
	 * @param int    $parent_id Parent.
	 * @param int    $author    Author (default admin).
	 * @return int
	 */
	private function post( string $type, string $status, string $title, int $parent_id = 0, int $author = 0 ): int {
		return (int) wp_insert_post(
			array(
				'post_type'    => $type,
				'post_status'  => $status,
				'post_title'   => $title,
				'post_parent'  => $parent_id,
				'post_author'  => $author > 0 ? $author : $this->admin,
				'post_content' => '<p>Body of ' . $title . '</p>',
			)
		);
	}

	/**
	 * Expect a CourseException code.
	 *
	 * @param callable $call  Call.
	 * @param array    $codes Accepted codes.
	 * @phpstan-param list<string> $codes
	 */
	private function assertRejected( callable $call, array $codes ): void {
		try {
			$call();
			self::fail( 'expected ' . implode( '|', $codes ) );
		} catch ( CourseException $e ) {
			self::assertContains( $e->error_code, $codes );
		}
	}

	/**
	 * Count rows.
	 *
	 * @param string $table Table without prefix.
	 * @param string $where Condition.
	 * @param mixed  ...$args Arguments.
	 * @return int
	 */
	private static function rows_where( string $table, string $where, ...$args ): int {
		$db  = Database::current();
		$sql = 'SELECT COUNT(*) FROM `' . $db->table( $table ) . '` WHERE ' . $where;
		return (int) $db->scalar( array() === $args ? $sql : $db->prepare( $sql, ...$args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Test helper.
	}

	/**
	 * Published single choice question.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private function question( string $text ): int {
		$admin = Actor::user( $this->admin );
		$id    = QuestionRepository::current()->create(
			$admin,
			array(
				'question_type' => QuestionTypes::SINGLE,
				'question_text' => $text,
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
		QuestionRepository::current()->publish( $admin, $id );
		return $id;
	}

	/**
	 * Source course: two modules (second requires the first), text, quiz and
	 * exam lessons, pool, published exam rule with a part on module 2, fixed
	 * variant, drip rule, FAQ, settings/SEO/rights meta; published.
	 *
	 * @param int $author Author.
	 * @return array{course: int, modules: list<int>, lessons: list<int>, questions: list<int>, rule: int}
	 */
	private function source( int $author = 0 ): array {
		$author = $author > 0 ? $author : $this->admin;
		$admin  = Actor::user( $this->admin );
		$course = $this->post( 'ccap_course', 'draft', 'Source course', 0, $author );
		$m1     = $this->post( 'ccap_module', 'publish', 'Module one', 0, $author );
		$m2     = $this->post( 'ccap_module', 'publish', 'Module two', 0, $author );
		CourseStructure::current()->assign_module( $admin, $course, $m1, 10, true );
		CourseStructure::current()->assign_module(
			$admin,
			$course,
			$m2,
			20,
			false,
			(string) wp_json_encode(
				array(
					'prerequisites' => array(
						array(
							'type' => 'completed_module',
							'id'   => $m1,
						),
					),
				)
			)
		);
		PolicyService::flush();
		$text = $this->post( 'ccap_lesson', 'publish', 'Text lesson', $m1, $author );
		ActivityService::current()->define( $admin, $text, 'lesson', array() );
		$quiz = $this->post( 'ccap_lesson', 'publish', 'Quiz lesson', $m1, $author );
		ActivityService::current()->define(
			$admin,
			$quiz,
			'quiz',
			array(
				'source' => 'inline',
				'scored' => true,
			)
		);
		$questions = array( $this->question( 'Q one' ), $this->question( 'Q two' ), $this->question( 'Q three' ) );
		$db        = Database::current();
		$db->insert(
			'ccap_activity_question',
			array(
				'activity_id' => $quiz,
				'question_id' => $questions[0],
				'sort_order'  => 1,
			)
		);
		foreach ( array( $questions[1], $questions[2] ) as $i => $q ) {
			$db->insert(
				'ccap_module_question',
				array(
					'module_id'   => $m2,
					'question_id' => $q,
					'sort_order'  => $i + 1,
				)
			);
		}
		$rule = ExamRules::current()->create(
			$admin,
			$course,
			'v1',
			array(
				'min_ratio' => array(
					'num' => 1,
					'den' => 2,
				),
				'parts'     => array(
					array(
						'key'       => 'P1',
						'section'   => $m2,
						'min_ratio' => array(
							'num' => 1,
							'den' => 2,
						),
					),
				),
			)
		);
		ExamRules::current()->set_blueprint( $admin, $rule, $m2, 2 );
		ExamRules::current()->publish( $admin, $rule );
		$rule_uid = (string) $db->scalar( $db->prepare( 'SELECT uid FROM `' . $db->table( 'ccap_exam_rule' ) . '` WHERE id = %d', $rule ) );
		$exam     = $this->post( 'ccap_lesson', 'publish', 'Exam lesson', $m2, $author );
		ActivityService::current()->define( $admin, $exam, 'exam', array( 'rule_uid' => $rule_uid ) );
		ExamRules::current()->create_variant( $admin, $course, 1, array( $questions[1], $questions[2] ) );
		$db->insert(
			'ccap_access_rule',
			array(
				'course_id'   => $course,
				'module_id'   => $m2,
				'scope'       => 'view',
				'access_type' => 'drip',
				'limit_type'  => 'days',
				'limit_value' => 7,
			),
			array( 'created_at', 'updated_at' )
		);
		$this->post( 'ccap_faq', 'publish', 'How long?', $course, $author );
		update_post_meta( $course, '_ccap_settings', wp_slash( (string) wp_json_encode( array( 'learning.show_progress' => true ) ) ) );
		update_post_meta( $course, '_ccap_seo_index', 'noindex' );
		update_post_meta( $course, Rights::COURSE_META, wp_slash( (string) wp_json_encode( array( 'status' => 'own' ) ) ) );
		PolicyService::flush();
		AuthoringService::current()->publish( $admin, $course, 'minor' );
		return array(
			'course'    => $course,
			'modules'   => array( $m1, $m2 ),
			'lessons'   => array( $text, $quiz, $exam ),
			'questions' => $questions,
			'rule'      => $rule,
		);
	}

	/**
	 * Deep copy: new IDs and UIDs, draft without revision, no learner data,
	 * structure/prerequisites/pools/exam/variants/access rules/FAQ/meta
	 * remapped, questions shared; the copy passes the publish validator
	 * once its exam is published again.
	 *
	 * @group R2-03-DUP
	 */
	public function test_duplicate_is_a_fresh_deep_copy(): void {
		$src     = $this->source();
		$admin   = Actor::user( $this->admin );
		$learner = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		\CourseCaptain\Access\GrantService::current()->grant_manual( $admin, $learner, $src['course'], wp_generate_uuid4(), 'Test fixture: manual grant' );
		$db = Database::current();
		$db->insert(
			'ccap_activity_progress',
			array(
				'user_id'        => $learner,
				'activity_id'    => $src['lessons'][0],
				'course_id'      => $src['course'],
				'activity_type'  => 'lesson',
				'status'         => 'completed',
				'last_access_at' => $db->now(),
				'created_at'     => $db->now(),
			)
		);
		$db->insert(
			'ccap_course_staff',
			array(
				'course_id' => $src['course'],
				'user_id'   => $learner,
				'role'      => 'trainer',
			),
			array( 'created_at', 'updated_at' )
		);

		$result = AuthoringService::current()->duplicate_course( $admin, $src['course'] );
		$copy   = $result['course_id'];
		self::assertGreaterThan( $src['course'], $copy );
		self::assertSame( array( 2, 3, 1, 1 ), array( $result['modules'], $result['lessons'], $result['exam_rules'], $result['variants'] ) );
		$post = get_post( $copy );
		self::assertSame( array( 'draft', 'Source course (copy)', $this->admin ), array( $post->post_status, $post->post_title, (int) $post->post_author ) );
		$identity = new ObjectIdentity( $db );
		self::assertNotSame( $identity->uid_of( 'course', $src['course'] ), $identity->uid_of( 'course', $copy ) );
		self::assertSame( $identity->uid_of( 'course', $src['course'] ), get_post_meta( $copy, AuthoringService::COPIED_FROM_META, true ) );

		// Revisions reset, no learner data, no staff.
		self::assertNull( CoursePublisher::current()->current_revision( $copy ) );
		self::assertSame( 0, self::rows_where( 'ccap_course_revision', 'course_id = %d', $copy ) );
		self::assertSame( 0, self::rows_where( 'ccap_grant', 'course_id = %d', $copy ) );
		self::assertSame( 0, self::rows_where( 'ccap_course_staff', 'course_id = %d', $copy ) );
		self::assertSame( 0, self::rows_where( 'ccap_course_progress', 'course_id = %d', $copy ) );
		self::assertSame( 1, self::rows_where( 'ccap_grant', 'course_id = %d', $src['course'] ), 'source untouched' );

		// Structure with new modules, prerequisites remapped.
		$links = CourseStructure::current()->modules( $copy );
		$new   = array_column( $links, 'module_id' );
		self::assertCount( 2, $new );
		self::assertSame( array(), array_intersect( $new, $src['modules'] ) );
		self::assertSame( array( true, false ), array_column( $links, 'required' ) );
		$prereq = json_decode( (string) $links[1]['rules'], true )['prerequisites'][0];
		self::assertSame( array( 'completed_module', $new[0] ), array( $prereq['type'], $prereq['id'] ) );
		foreach ( $new as $module ) {
			self::assertNotSame( '', (string) get_post_meta( $module, AuthoringService::COPIED_FROM_META, true ) );
		}

		// Lessons: new posts below the new modules, activity copied, new activity UID.
		$lessons = CourseStructure::current()->lessons_of( $new );
		self::assertSame( array( 'Text lesson', 'Quiz lesson' ), array_map( static fn( \WP_Post $p ): string => $p->post_title, $lessons[ $new[0] ] ) );
		$quiz = (int) $lessons[ $new[0] ][1]->ID;
		self::assertSame( 'quiz', ActivityService::definition( $quiz )['type'] );
		self::assertNotSame( get_post_meta( $src['lessons'][1], ObjectIdentity::ACTIVITY_UID_META, true ), get_post_meta( $quiz, ObjectIdentity::ACTIVITY_UID_META, true ) );
		self::assertSame( 0, self::rows_where( 'ccap_activity_progress', 'activity_id = %d', $quiz ) );

		// Questions shared, not copied.
		self::assertSame( array( $src['questions'][0] ), array_map( 'intval', array_column( $db->rows( $db->prepare( 'SELECT question_id FROM `' . $db->table( 'ccap_activity_question' ) . '` WHERE activity_id = %d', $quiz ) ), 'question_id' ) ) );
		self::assertSame( array( $src['questions'][1], $src['questions'][2] ), array_map( 'intval', array_column( $db->rows( $db->prepare( 'SELECT question_id FROM `' . $db->table( 'ccap_module_question' ) . '` WHERE module_id = %d ORDER BY sort_order', $new[1] ) ), 'question_id' ) ) );

		// Exam rule: a draft of the copy, blueprint and passing part on the new module; exam lesson points to it.
		$rule = $db->row( $db->prepare( 'SELECT id, uid, status FROM `' . $db->table( 'ccap_exam_rule' ) . '` WHERE course_id = %d', $copy ) );
		self::assertSame( 'draft', $rule['status'] );
		$full = ExamRules::current()->get( (int) $rule['id'] );
		self::assertSame( $new[1], (int) $full['blueprints'][0]['module_id'] );
		self::assertSame( $new[1], (int) $full['passing_rule']['parts'][0]['section'] );
		$exam = (int) $lessons[ $new[1] ][0]->ID;
		self::assertSame( $rule['uid'], ActivityService::definition( $exam )['settings']['rule_uid'] );
		self::assertSame( 'draft', ExamRules::current()->variants( $copy )[0]['status'] );

		// Access rule, FAQ and meta.
		self::assertSame( 1, self::rows_where( 'ccap_access_rule', "course_id = %d AND module_id = %d AND access_type = 'drip' AND limit_value = 7", $copy, $new[1] ) );
		self::assertSame( 1, self::rows_where( 'ccap_access_rule', 'course_id = %d', $src['course'] ) );
		self::assertCount( 1, get_posts( array( 'post_type' => 'ccap_faq', 'post_parent' => $copy, 'post_status' => 'any' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		self::assertSame( 'noindex', get_post_meta( $copy, '_ccap_seo_index', true ) );
		self::assertSame( get_post_meta( $src['course'], '_ccap_settings', true ), get_post_meta( $copy, '_ccap_settings', true ) );
		self::assertSame( array( 'status' => 'own' ), Rights::course_meta( $copy ) );

		// Audit.
		self::assertSame( 1, self::rows_where( 'ccap_audit_log', "action = 'course_duplicated'" ) );

		// Publish validator: the copy's exam must be published again; then the copy is publishable.
		ExamRules::current()->publish( $admin, (int) $rule['id'] );
		$report = CourseValidator::validate( $copy, 'publish' );
		self::assertSame( 0, $report['summary']['blocker'], (string) wp_json_encode( $report['issues'] ) );
		$revision = AuthoringService::current()->publish( $admin, $copy, 'minor', null, array_values( array_column( array_filter( $report['issues'], static fn( array $i ): bool => 'warning' === $i['severity'] ), 'fingerprint' ) ) );
		self::assertGreaterThan( 0, $revision );
		self::assertSame( 1, (int) CoursePublisher::current()->current_revision( $copy )['revision_no'] );
		self::assertSame( 'publish', get_post_status( $src['course'] ) );
	}

	/**
	 * Rights (R0-07 M-03): own course yes, foreign course no for authors;
	 * managers duplicate every course; subscribers never; HTTP variants;
	 * row action with nonce.
	 *
	 * @group R2-03-RBAC
	 */
	public function test_duplicate_rights_and_http(): void {
		$author  = (int) self::factory()->user->create( array( 'role' => 'ccap_author' ) );
		$other   = (int) self::factory()->user->create( array( 'role' => 'ccap_author' ) );
		$manager = (int) self::factory()->user->create( array( 'role' => 'ccap_course_manager' ) );
		$own     = $this->post( 'ccap_course', 'draft', 'Own course', 0, $author );
		$admins  = $this->post( 'ccap_course', 'draft', 'Admin course' );
		PolicyService::flush();

		$copy = AuthoringService::current()->duplicate_course( Actor::user( $author ), $own )['course_id'];
		self::assertSame( $author, (int) get_post( $copy )->post_author );
		$this->assertRejected( fn() => AuthoringService::current()->duplicate_course( Actor::user( $author ), $admins ), array( 'ccap_forbidden', 'ccap_not_found' ) );
		$this->assertRejected( fn() => AuthoringService::current()->duplicate_course( Actor::user( $other ), $own ), array( 'ccap_forbidden', 'ccap_not_found' ) );
		$this->assertRejected( fn() => AuthoringService::current()->duplicate_course( Actor::user( (int) self::factory()->user->create( array( 'role' => 'subscriber' ) ) ), $own ), array( 'ccap_forbidden', 'ccap_not_found' ) );
		$this->assertRejected( fn() => AuthoringService::current()->duplicate_course( Actor::user( $this->admin ), $this->post( 'ccap_module', 'publish', 'Not a course' ) ), array( 'ccap_not_found' ) );
		self::assertGreaterThan( 0, AuthoringService::current()->duplicate_course( Actor::user( $manager ), $own )['course_id'] );

		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core hook under test.
		$rest = static function ( string $method, string $route, array $params = array() ): \WP_REST_Response {
			$request = new \WP_REST_Request( $method, '/course-captain/v1' . $route );
			foreach ( $params as $key => $value ) {
				$request->set_param( $key, $value );
			}
			return rest_do_request( $request );
		};
		wp_set_current_user( 0 );
		self::assertSame( 401, $rest( 'POST', '/courses/' . $own . '/duplicate' )->get_status() );
		wp_set_current_user( $other );
		self::assertContains( $rest( 'POST', '/courses/' . $own . '/duplicate' )->get_status(), array( 403, 404 ) );
		wp_set_current_user( $author );
		$ok = $rest( 'POST', '/courses/' . $own . '/duplicate' );
		self::assertSame( 201, $ok->get_status() );
		self::assertSame( 'draft', get_post_status( $ok->get_data()['course_id'] ) );

		// Row action: only with the edit right, nonce-protected link.
		$actions = EditorScreens::row_actions( array(), get_post( $own ) );
		self::assertArrayHasKey( 'ccap_duplicate_course', $actions );
		self::assertStringContainsString( 'action=ccap_duplicate_course', $actions['ccap_duplicate_course'] );
		self::assertStringContainsString( '_wpnonce=', $actions['ccap_duplicate_course'] );
		self::assertArrayNotHasKey( 'ccap_duplicate_course', EditorScreens::row_actions( array(), get_post( $admins ) ) );
	}

	/**
	 * Foreign imported content is refused (rights lock R0-10 §2.2); a
	 * re-import of an own export counts as own and may be duplicated.
	 *
	 * @group R2-03-RIGHTS
	 */
	public function test_foreign_content_is_not_duplicated(): void {
		$records = array(
			'lessons' => array(
				PackageExporter::sealed(
					array(
						'source_id'     => 'L-1',
						'title'         => 'Foreign lesson',
						'body_html'     => '<p>Text</p>',
						'activity_type' => 'lesson',
						'settings'      => (object) array(),
					)
				),
			),
			'modules' => array(
				PackageExporter::sealed(
					array(
						'source_id' => 'M-1',
						'title'     => 'Foreign module',
						'lessons'   => array(
							array(
								'lesson' => 'L-1',
								'sort'   => 1,
							),
						),
					)
				),
			),
			'courses' => array(
				PackageExporter::sealed(
					array(
						'source_id'        => 'C-1',
						'title'            => 'Foreign course',
						'description_html' => '<p>About</p>',
						'modules'          => array(
							array(
								'module' => 'M-1',
								'sort'   => 10,
							),
						),
					)
				),
			),
		);
		$admin   = Actor::user( $this->admin );
		$service = ImportService::current();
		$dir     = get_temp_dir();
		$ids     = array();
		foreach ( array(
			'publisher-x' => false,
			'own-export'  => true,
		) as $system => $own ) {
			$file  = PackageExporter::write( $records, $system, 'Fixture', $dir . 'ccap-r203-' . $system . '.zip', PackageExporter::RECORDS_PER_FILE, array(), $own );
			$batch = $service->upload( $admin, $file );
			$service->validate( $admin, $batch );
			$service->preview( $admin, $batch );
			$service->approve( $admin, $batch );
			$service->run( $admin, $batch );
			wp_delete_file( $file );
			$db             = Database::current();
			$ids[ $system ] = (int) $db->scalar( $db->prepare( 'SELECT object_id FROM `' . $db->table( 'ccap_source_map' ) . "` WHERE source_system = %s AND object_type = 'course'", $system ) );
		}
		PolicyService::flush();
		$this->assertRejected( fn() => AuthoringService::current()->duplicate_course( $admin, $ids['publisher-x'] ), array( 'ccap_duplicate_foreign' ) );
		self::assertSame( 0, self::rows_where( 'ccap_audit_log', "action = 'course_duplicated'" ) );
		self::assertGreaterThan( 0, AuthoringService::current()->duplicate_course( $admin, $ids['own-export'] )['course_id'] );
	}

	/**
	 * Every template: dry run plans only creations and leaves nothing; the
	 * import creates an own draft course without revision, with the
	 * catalog's structure, five FAQ entries and no validator blocker; a
	 * second use creates a second independent course.
	 *
	 * @group R2-03-TPL
	 * @group GM-189
	 */
	public function test_templates_import_as_own_draft_courses(): void {
		$admin   = Actor::user( $this->admin );
		$catalog = CourseTemplates::catalog();
		self::assertSame( CourseTemplates::KEYS, array_keys( $catalog ) );
		foreach ( CourseTemplates::KEYS as $key ) {
			$courses = self::rows_where( 'ccap_source_map', "object_type = 'course'" );
			$check   = CourseTemplates::current()->install( $admin, $key, true );
			self::assertSame( 0, $check['course_id'] );
			self::assertSame( 'discarded', ImportService::current()->get( $check['batch'] )['status'] );
			self::assertSame( $courses, self::rows_where( 'ccap_source_map', "object_type = 'course'" ), 'dry run writes nothing' );
			foreach ( $check['plan'] as $entity => $actions ) {
				self::assertSame( array( 'create' ), array_keys( $actions ), $key . ':' . $entity );
			}

			$out    = CourseTemplates::current()->install( $admin, $key );
			$course = $out['course_id'];
			self::assertSame( 'done', $out['faq'] );
			$batch = (array) ImportService::current()->get( $out['batch'] );
			self::assertSame( 'published', $batch['status'] );
			self::assertSame( array( $course ), (array) json_decode( (string) $batch['stats'], true )['draft_courses'] );
			self::assertSame( 'draft', get_post_status( $course ), 'never published by the import' );
			self::assertNull( CoursePublisher::current()->current_revision( $course ) );
			self::assertSame( $this->admin, (int) get_post( $course )->post_author );
			$modules = array_column( CourseStructure::current()->modules( $course ), 'module_id' );
			self::assertCount( $catalog[ $key ]['modules'], $modules, $key );
			self::assertSame( $catalog[ $key ]['lessons'], array_sum( array_map( 'count', CourseStructure::current()->lessons_of( $modules ) ) ), $key );
			self::assertCount( CourseTemplates::FAQ_COUNT, get_posts( array( 'post_type' => 'ccap_faq', 'post_parent' => $course, 'post_status' => 'publish' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			foreach ( Rights::current()->course_rights_items( $course ) as $item ) {
				self::assertFalse( $item['foreign'], $key . ': own content ' . $item['type'] );
			}
			$rules = Database::current()->rows( Database::current()->prepare( 'SELECT id, status FROM `' . Database::current()->table( 'ccap_exam_rule' ) . '` WHERE course_id = %d', $course ) );
			self::assertSame( $catalog[ $key ]['exam'] ? array( 'draft' ) : array(), array_column( $rules, 'status' ) );
			if ( $catalog[ $key ]['exam'] ) {
				// The author confirms the draft exam (pass mark placeholder) before publishing the course.
				ExamRules::current()->publish( $admin, (int) $rules[0]['id'] );
			}
			$report = CourseValidator::validate( $course, 'publish' );
			self::assertSame( 0, $report['summary']['blocker'], $key . ' ' . wp_json_encode( $report['issues'] ) );
			self::assertSame( 1, self::rows_where( 'ccap_audit_log', "action = 'course_created_from_template' AND context LIKE %s", '%"' . $key . '"%' ) );

			$again = CourseTemplates::current()->install( $admin, $key );
			self::assertNotSame( $course, $again['course_id'] );
			self::assertSame( 'draft', get_post_status( $course ), 'first course untouched' );
			self::assertCount( count( $modules ), CourseStructure::current()->modules( $course ) );
		}
		// Flashcard lessons hold their cards; the course with exam pools its questions.
		$flash = CourseTemplates::current()->install( $admin, 'flashcards' )['course_id'];
		$cards = 0;
		foreach ( CourseStructure::current()->lessons_of( array_column( CourseStructure::current()->modules( $flash ), 'module_id' ) ) as $list ) {
			foreach ( $list as $lesson ) {
				if ( 'flashcard' === ActivityService::definition( (int) $lesson->ID )['type'] ) {
					$cards += self::rows_where( 'ccap_activity_question', 'activity_id = %d', (int) $lesson->ID );
				}
			}
		}
		self::assertSame( 6, $cards );
		// A template course can be duplicated like any own course.
		self::assertGreaterThan( 0, AuthoringService::current()->duplicate_course( $admin, $flash )['course_id'] );
	}

	/**
	 * Neutral content: placeholders only, no links, no media, no subject
	 * terms; English source texts and German translation.
	 *
	 * @group R2-03-I18N
	 */
	public function test_templates_are_neutral_and_translated(): void {
		foreach ( CourseTemplates::KEYS as $key ) {
			$json = (string) wp_json_encode( CourseTemplates::records( $key ), JSON_UNESCAPED_UNICODE );
			self::assertDoesNotMatchRegularExpression( '#https?:|www\.|<img|<iframe|<script#i', $json, $key );
			self::assertArrayNotHasKey( 'media', CourseTemplates::records( $key ), $key );
		}
		$faq = (string) wp_json_encode( CourseTemplates::faq() );
		self::assertDoesNotMatchRegularExpression( '#https?:|@#', $faq );
		$this->assertRejected( fn() => CourseTemplates::records( 'unknown' ), array( 'ccap_not_found' ) );

		$switcher = $GLOBALS['wp_locale_switcher'];
		$property = new \ReflectionProperty( $switcher, 'available_languages' );
		$before   = $property->getValue( $switcher );
		$property->setValue( $switcher, array_values( array_unique( array_merge( (array) $before, array( 'de_DE' ) ) ) ) );
		$switched = false;
		try {
			$switched = switch_to_locale( 'de_DE' );
			self::assertTrue( $switched );
			$catalog = CourseTemplates::catalog();
			self::assertSame( 'Kurs mit Abschlussprüfung', $catalog['final-exam']['title'] );
			self::assertSame( 'Neuer strukturierter Kurs', CourseTemplates::records( 'structured' )['courses'][0]['title'] );
			self::assertStringContainsString( 'Lektion', (string) wp_json_encode( CourseTemplates::faq(), JSON_UNESCAPED_UNICODE ) );
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
			$property->setValue( $switcher, $before );
		}
		self::assertSame( 'Course with final exam', CourseTemplates::catalog()['final-exam']['title'] );
	}

	/**
	 * Rights for templates (import + publish): authors no, managers yes;
	 * REST catalog and dry run; admin screen with nonce.
	 *
	 * @group R2-03-RBAC
	 */
	public function test_template_rights_rest_and_screen(): void {
		$author  = (int) self::factory()->user->create( array( 'role' => 'ccap_author' ) );
		$manager = (int) self::factory()->user->create( array( 'role' => 'ccap_course_manager' ) );
		$this->assertRejected( fn() => CourseTemplates::current()->install( Actor::user( $author ), 'structured', true ), array( 'ccap_forbidden' ) );
		$this->assertRejected( fn() => CourseTemplates::current()->install( Actor::user( $manager ), 'nope' ), array( 'ccap_not_found' ) );
		self::assertGreaterThan( 0, CourseTemplates::current()->install( Actor::user( $manager ), 'structured' )['course_id'] );

		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core hook under test.
		$rest = static function ( string $method, string $route, array $params = array() ): \WP_REST_Response {
			$request = new \WP_REST_Request( $method, '/course-captain/v1' . $route );
			foreach ( $params as $key => $value ) {
				$request->set_param( $key, $value );
			}
			return rest_do_request( $request );
		};
		wp_set_current_user( 0 );
		self::assertSame( 401, $rest( 'GET', '/course-templates' )->get_status() );
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		self::assertSame( 403, $rest( 'GET', '/course-templates' )->get_status() );
		wp_set_current_user( $author );
		self::assertCount( 3, $rest( 'GET', '/course-templates' )->get_data() );
		self::assertSame( 403, $rest( 'POST', '/course-templates/structured', array( 'dry_run' => true ) )->get_status() );
		wp_set_current_user( $this->admin );
		$dry = $rest( 'POST', '/course-templates/final-exam', array( 'dry_run' => true ) );
		self::assertSame( array( 200, 0 ), array( $dry->get_status(), $dry->get_data()['course_id'] ) );
		self::assertSame( 404, $rest( 'POST', '/course-templates/unknown' )->get_status() );
		$made = $rest( 'POST', '/course-templates/final-exam' );
		self::assertSame( 201, $made->get_status() );
		self::assertSame( 'draft', get_post_status( $made->get_data()['course_id'] ) );

		// Screen: listed with both buttons, nonce required, check and create.
		$html = TemplatesScreen::html( array(), $this->admin );
		self::assertSame( 3, substr_count( $html, 'value="create"' ) );
		self::assertStringContainsString( 'name="_wpnonce"', $html );
		self::assertStringContainsString( 'not allowed', TemplatesScreen::html( array(), $author ) );
		self::assertSame( 'nonce', TemplatesScreen::process( array( 'template' => 'structured' ), $this->admin )['result'] );
		$nonce = wp_create_nonce( TemplatesScreen::ACTION );
		$check = TemplatesScreen::process(
			array(
				'_wpnonce' => $nonce,
				'template' => 'flashcards',
				'mode'     => 'check',
			),
			$this->admin
		);
		self::assertSame( array( 'checked', 0 ), array( $check['result'], $check['course_id'] ) );
		self::assertStringContainsString(
			'Check passed',
			TemplatesScreen::html(
				array(
					'ccap_result' => 'checked',
					'template'    => 'flashcards',
				),
				$this->admin
			)
		);
		$create = TemplatesScreen::process(
			array(
				'_wpnonce' => $nonce,
				'template' => 'flashcards',
				'mode'     => 'create',
			),
			$this->admin
		);
		self::assertSame( 'created', $create['result'] );
		self::assertSame( 'draft', get_post_status( $create['course_id'] ) );
		wp_set_current_user( $author );
		self::assertSame( 'forbidden', TemplatesScreen::process( array( '_wpnonce' => wp_create_nonce( TemplatesScreen::ACTION ), 'template' => 'flashcards' ), $author )['result'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
	}

	/**
	 * Multisite: a course of another site cannot be duplicated here (404).
	 *
	 * @group ms-required
	 */
	public function test_multisite_isolation(): void {
		if ( ! is_multisite() ) {
			self::markTestSkipped( 'multisite only' );
		}
		$course = $this->post( 'ccap_course', 'draft', 'Main site course' );
		$blog   = (int) self::factory()->blog->create();
		switch_to_blog( $blog );
		try {
			Plugin::activate( false );
			$admin = Actor::user( $this->admin );
			grant_super_admin( $this->admin );
			PolicyService::flush();
			$this->assertRejected( fn() => AuthoringService::current()->duplicate_course( $admin, $course ), array( 'ccap_not_found' ) );
		} finally {
			restore_current_blog();
			wp_delete_site( $blog );
			$GLOBALS['wpdb']->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		self::assertSame( 0, self::rows_where( 'ccap_audit_log', "action = 'course_duplicated'" ) );
	}
}
