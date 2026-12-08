<?php
/**
 * Review findings of 01.12.2026 on the admin lists (Prüfbefunde PB-RV1-05,
 * PB-RV3-01, -02, -04, -05, -17, -18, -20, -25): SQL paging with accessible
 * page navigation, rights filters as SQL conditions equal to the policy,
 * the revoke check of the learner list, empty filter results, field errors
 * of the question editor and localized percentages.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Access\GrantService;
use CourseCaptain\Activity\ActivityService;
use CourseCaptain\Admin\AdminUi;
use CourseCaptain\Admin\ExamsScreen;
use CourseCaptain\Admin\LearnersScreen;
use CourseCaptain\Admin\Pager;
use CourseCaptain\Admin\QuestionForm;
use CourseCaptain\Admin\QuestionsScreen;
use CourseCaptain\Certificate\CertificateAdmin;
use CourseCaptain\Course\CoursePublisher;
use CourseCaptain\Course\CourseStructure;
use CourseCaptain\Exam\ExamRules;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Roles;
use CourseCaptain\Question\QuestionRepository;
use CourseCaptain\Storage\Database;

/**
 * Real tables; screens through their testable `process()` / `html()`.
 *
 * @group PB-RV3
 */
final class AdminListsPagingTest extends SchemaTestCase {

	/**
	 * Administrator.
	 *
	 * @var int
	 */
	private int $admin;

	/**
	 * Course A.
	 *
	 * @var int
	 */
	private int $course;

	/**
	 * Course B.
	 *
	 * @var int
	 */
	private int $course_b;

	/**
	 * Module of course A.
	 *
	 * @var int
	 */
	private int $module;

	/**
	 * Temporary files.
	 *
	 * @var list<string>
	 */
	private array $tmp = array();

	/**
	 * Two courses, one module with a lesson in course A.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		$this->admin    = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->course   = $this->post( 'ccap_course', 0, 'Course A' );
		$this->course_b = $this->post( 'ccap_course', 0, 'Course B' );
		PolicyService::flush();
		$this->module = $this->post( 'ccap_module', 0, 'Module A' );
		CourseStructure::current()->assign_module( Actor::user( $this->admin ), $this->course, $this->module, 1 );
		$lesson = $this->post( 'ccap_lesson', $this->module, 'Lesson A' );
		ActivityService::current()->define( Actor::user( $this->admin ), $lesson, 'lesson', array() );
		wp_set_current_user( $this->admin );
	}

	/**
	 * Cleanup.
	 */
	public function tear_down(): void {
		foreach ( $this->tmp as $file ) {
			if ( is_file( $file ) ) {
				wp_delete_file( $file );
			}
		}
		parent::tear_down();
	}

	/**
	 * Published post by the admin.
	 *
	 * @param string $type      Type.
	 * @param int    $parent_id Parent.
	 * @param string $title     Title.
	 * @param int    $author    Author (0 = admin).
	 * @return int
	 */
	private function post( string $type, int $parent_id, string $title, int $author = 0 ): int {
		return (int) wp_insert_post(
			array(
				'post_type'    => $type,
				'post_status'  => 'publish',
				'post_parent'  => $parent_id,
				'post_author'  => 0 === $author ? $this->admin : $author,
				'post_title'   => $title,
				'post_content' => 'Text',
			)
		);
	}

	/**
	 * POST of a screen with a valid nonce.
	 *
	 * @param string               $action    admin-post action.
	 * @param string               $op        Operation.
	 * @param int                  $object_id Object.
	 * @param array<string, mixed> $data      Fields.
	 * @param string               $nonce_op  Nonce group ('' = op).
	 * @return array<string, mixed>
	 */
	private function form( string $action, string $op, int $object_id, array $data, string $nonce_op = '' ): array {
		wp_set_current_user( $this->admin );
		$post = array(
			'op'       => $op,
			'object'   => $object_id,
			'_wpnonce' => wp_create_nonce( AdminUi::nonce_action( $action, '' === $nonce_op ? $op : $nonce_op, $object_id ) ),
		) + $data;
		if ( '' !== $nonce_op ) {
			$post['nonce_op'] = $nonce_op;
		}
		return $post;
	}

	/**
	 * Grant row inserted directly (list tests only).
	 *
	 * @param int $user   Learner.
	 * @param int $course Course.
	 * @return int
	 */
	private function grant_row( int $user, int $course ): int {
		$db = Database::current();
		return $db->insert(
			'ccap_grant',
			array(
				'uid'         => $db->uuid(),
				'user_id'     => $user,
				'course_id'   => $course,
				'module_id'   => 0,
				'status'      => 'active',
				'source_type' => 'manual',
				'source_id'   => 'test-' . $user . '-' . $course,
			),
			array( 'created_at', 'updated_at' )
		);
	}

	/**
	 * Single choice question created through the repository.
	 *
	 * @param int    $author Author.
	 * @param string $text   Question text.
	 * @return int
	 */
	private function question( int $author, string $text ): int {
		$data = QuestionForm::from_post(
			array(
				'question_type'  => 'single_choice',
				'question_text'  => $text,
				'answers'        => array( array( 'text' => 'Yes' ), array( 'text' => 'No' ) ),
				'correct_single' => '0',
			)
		);
		unset( $data['image'] );
		$id = QuestionRepository::current()->create( Actor::user( $author ), $data );
		PolicyService::flush();
		return $id;
	}

	/**
	 * PB-RV1-05: "End access" checks that the grant belongs to the course of
	 * the form (like suspend/resume/extend); the audit entry names the
	 * course of the grant and the learner as subject.
	 */
	public function test_PB_RV1_05_revoke_checks_course_and_names_learner(): void {
		$learner = (int) self::factory()->user->create();
		GrantService::current()->grant_manual( Actor::user( $this->admin ), $learner, $this->course_b, wp_generate_uuid4(), 'Manual grant (test case)', array() );
		$db    = Database::current();
		$grant = (int) $db->scalar( $db->prepare( 'SELECT id FROM `' . $db->table( 'ccap_grant' ) . '` WHERE user_id = %d AND course_id = %d', $learner, $this->course_b ) );
		$post  = array(
			'reason'  => 'Support ticket 4711 (test case)',
			'confirm' => '1',
		);

		$wrong = LearnersScreen::process( $this->form( LearnersScreen::ACTION, 'revoke', $grant, array( 'course' => $this->course ) + $post ), $this->admin );
		self::assertSame( 'ccap_not_found', $wrong['result'], 'grant of another course' );
		self::assertSame( 'active', $db->scalar( $db->prepare( 'SELECT status FROM `' . $db->table( 'ccap_grant' ) . '` WHERE id = %d', $grant ) ) );

		$ok = LearnersScreen::process( $this->form( LearnersScreen::ACTION, 'revoke', $grant, array( 'course' => $this->course_b ) + $post ), $this->admin );
		self::assertSame( 'ok', $ok['result'] );
		$audit = $db->row( $db->prepare( 'SELECT subject_ref, context FROM `' . $db->table( 'ccap_audit_log' ) . '` WHERE action = %s ORDER BY id DESC LIMIT 1', 'grant.revoked_manually' ) );
		self::assertIsArray( $audit );
		self::assertNotNull( $audit['subject_ref'], 'learner is the subject' );
		self::assertSame( $this->course_b, (int) json_decode( (string) $audit['context'], true )['course_id'] );
	}

	/**
	 * PB-RV3-02: the access list pages in SQL (50 per page) with page
	 * navigation, range and total; a page beyond the end shows the last
	 * page; the queries do not grow with the number of learners; a trainer
	 * of a group sees exactly the learners the policy lets them see.
	 */
	public function test_PB_RV3_02_access_list_paged_and_scoped(): void {
		$learners = array();
		for ( $i = 1; $i <= 55; $i++ ) {
			$learners[] = (int) self::factory()->user->create( array( 'display_name' => sprintf( 'Learner %02d', $i ) ) );
		}
		foreach ( $learners as $learner ) {
			$this->grant_row( $learner, $this->course );
		}
		global $wpdb;
		$before = $wpdb->num_queries;
		$first  = LearnersScreen::html( array( 'course' => $this->course ), $this->admin );
		$used   = $wpdb->num_queries - $before;
		self::assertSame( LearnersScreen::PER_PAGE, substr_count( $first, 'Progress of Learner' ) );
		self::assertStringContainsString( '55 accesses in this list.', $first );
		self::assertStringContainsString( 'aria-label="Pages of the access list"', $first );
		// PB-RV3-21: every "End access" form names its learner (form name, reason label, confirmation).
		self::assertSame( LearnersScreen::PER_PAGE, substr_count( $first, 'aria-label="End the access of Learner' ) );
		self::assertStringContainsString( 'Reason for ending the access of Learner', $first );
		self::assertStringContainsString( 'Confirm: end the access of Learner', $first );
		self::assertStringContainsString( 'Page 1 of 2', $first );
		self::assertStringContainsString( 'Entries 1 to 50 of 55', $first );
		self::assertStringContainsString( 'aria-current="page"', $first );
		self::assertStringContainsString( 'rel="next"', $first );
		self::assertLessThan( 150, $used, 'no queries per row' );

		$second = LearnersScreen::html(
			array(
				'course' => $this->course,
				'paged'  => '2',
			),
			$this->admin
		);
		self::assertSame( 5, substr_count( $second, 'Progress of Learner' ) );
		self::assertStringContainsString( 'Entries 51 to 55 of 55', $second );
		self::assertStringContainsString( 'rel="prev"', $second );
		$beyond = LearnersScreen::html(
			array(
				'course' => $this->course,
				'paged'  => '99',
			),
			$this->admin
		);
		self::assertStringContainsString( 'Page 2 of 2', $beyond, 'clamped to the last page' );

		// Trainer of one group: sees the active members of the group only, as the policy says.
		$trainer = (int) self::factory()->user->create( array( 'role' => Roles::TRAINER ) );
		$db      = Database::current();
		$group   = $db->insert(
			'ccap_group',
			array(
				'uid'  => $db->uuid(),
				'name' => 'Team',
			),
			array( 'created_at', 'updated_at' )
		);
		foreach ( array_slice( $learners, 0, 3 ) as $member ) {
			$db->insert(
				'ccap_seat',
				array(
					'group_id' => $group,
					'user_id'  => $member,
					'status'   => 'active',
				),
				array( 'created_at', 'updated_at' )
			);
		}
		$db->insert(
			'ccap_seat',
			array(
				'group_id' => $group,
				'user_id'  => $learners[3],
				'status'   => 'removed',
			),
			array( 'created_at', 'updated_at' )
		);
		$db->insert(
			'ccap_course_staff',
			array(
				'course_id' => $this->course,
				'user_id'   => $trainer,
				'role'      => 'trainer',
				'group_id'  => $group,
			),
			array( 'created_at', 'updated_at' )
		);
		PolicyService::flush();
		$view = LearnersScreen::html( array( 'course' => $this->course ), $trainer );
		self::assertSame( 3, substr_count( $view, 'Progress of Learner' ) );
		self::assertStringContainsString( '3 accesses in this list.', $view );
		self::assertStringNotContainsString( 'Learner 04', $view );

		$scope   = LearnersScreen::scope_sql( $trainer, $this->course );
		$visible = array_map( 'intval', $db->wpdb()->get_col( $db->prepare( 'SELECT g.user_id FROM `' . $db->table( 'ccap_grant' ) . '` g WHERE g.course_id = %d' . $scope, $this->course ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Integer scope.
		foreach ( $learners as $learner ) {
			self::assertSame(
				PolicyService::instance()->decide( Actor::user( $trainer ), PolicyService::VIEW_LEARNER, array( $learner, $this->course ) )->allowed,
				in_array( $learner, $visible, true ),
				'SQL scope equals the policy for learner ' . $learner
			);
		}
	}

	/**
	 * PB-RV3-01: the question list filters rights, counts and pages in SQL
	 * (no 1000-row cap, no policy call per question of the bank); the SQL
	 * rights condition equals the EDIT_QUESTION policy for authors with and
	 * without courses, a trainer and a course manager.
	 */
	public function test_PB_RV3_01_question_list_sql_paging_and_rights(): void {
		$author  = (int) self::factory()->user->create( array( 'role' => Roles::AUTHOR ) );
		$author2 = (int) self::factory()->user->create( array( 'role' => Roles::AUTHOR ) );
		$manager = (int) self::factory()->user->create( array( 'role' => Roles::COURSE_MANAGER ) );
		$trainer = (int) self::factory()->user->create( array( 'role' => Roles::TRAINER ) );
		for ( $i = 1; $i <= 55; $i++ ) {
			$this->question( $this->admin, sprintf( 'Bank question %02d', $i ) );
		}
		$own    = $this->question( $author, 'Own question of the author' );
		$pooled = $this->question( $this->admin, 'Pooled question in course A' );
		QuestionRepository::current()->add_to_pool( Actor::user( $this->admin ), $this->module, $pooled );
		$authored = $this->question( $author2, 'Question in course B' );
		$module_b = $this->post( 'ccap_module', 0, 'Module B' );
		CourseStructure::current()->assign_module( Actor::user( $this->admin ), $this->course_b, $module_b, 1 );
		QuestionRepository::current()->add_to_pool( Actor::user( $this->admin ), $module_b, $authored );
		$db = Database::current();
		$db->insert(
			'ccap_course_staff',
			array(
				'course_id' => $this->course_b,
				'user_id'   => $author2,
				'role'      => 'author',
				'group_id'  => 0,
			),
			array( 'created_at', 'updated_at' )
		);
		PolicyService::flush();

		$first = QuestionsScreen::html( array(), $this->admin );
		self::assertStringContainsString( '58 questions found.', $first );
		self::assertSame( QuestionsScreen::PER_PAGE, substr_count( $first, 'name="questions[]"' ) );
		self::assertStringContainsString( 'aria-label="Question pages"', $first );
		self::assertStringContainsString( 'Entries 1 to 50 of 58', $first );
		self::assertStringContainsString( 'Module A', $first, 'module titles of the page' );
		$second = QuestionsScreen::html( array( 'paged' => '2' ), $this->admin );
		self::assertSame( 8, substr_count( $second, 'name="questions[]"' ) );

		$mine = QuestionsScreen::html( array(), $author );
		self::assertStringContainsString( '1 question found.', $mine );
		self::assertStringContainsString( 'Own question of the author', $mine );

		$q   = $db->table( 'ccap_question' );
		$ids = array_map( 'intval', $db->wpdb()->get_col( "SELECT id FROM `{$q}`" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name.
		self::assertContains( $own, $ids );
		foreach ( array( $this->admin, $author, $author2, $manager, $trainer ) as $user ) {
			$sql     = QuestionsScreen::editable_sql( $user );
			$allowed = array_map( 'intval', $db->wpdb()->get_col( "SELECT q.id FROM `{$q}` q WHERE {$sql}" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Built condition.
			foreach ( $ids as $id ) {
				self::assertSame(
					PolicyService::instance()->decide( Actor::user( $user ), PolicyService::EDIT_QUESTION, array( $id ) )->allowed,
					in_array( $id, $allowed, true ),
					'SQL rights equal the policy (user ' . $user . ', question ' . $id . ')'
				);
			}
		}
		$author2_list = QuestionsScreen::html( array(), $author2 );
		self::assertStringContainsString( 'Question in course B', $author2_list, 'author of all courses of the question' );
	}

	/**
	 * PB-RV3-17: an empty filter result says so and offers to reset the
	 * filter; only a really empty bank says "No questions yet".
	 */
	public function test_PB_RV3_17_empty_filter_result(): void {
		self::assertStringContainsString( 'No questions yet.', QuestionsScreen::html( array(), $this->admin ) );
		$this->question( $this->admin, 'The only question' );
		$html = QuestionsScreen::html( array( 's' => 'nothing like this' ), $this->admin );
		self::assertStringContainsString( 'No questions match the filter.', $html );
		self::assertStringContainsString( 'Reset the filter and show all questions', $html );
		self::assertStringNotContainsString( 'No questions yet.', $html );
	}

	/**
	 * PB-RV3-20: a kept field error is attached to its field: aria-invalid,
	 * aria-describedby with error and help, visible text at the field.
	 */
	public function test_PB_RV3_20_field_errors_at_the_field(): void {
		$upload = wp_upload_dir();
		wp_mkdir_p( $upload['path'] );
		$file  = $upload['path'] . '/ccap-test-' . wp_generate_password( 6, false, false ) . '.png';
		$image = imagecreatetruecolor( 4, 4 );
		imagepng( $image, $file );
		$this->tmp[] = $file;
		$attachment  = (int) wp_insert_attachment(
			array(
				'post_mime_type' => 'image/png',
				'post_title'     => 'Chart',
				'post_status'    => 'inherit',
			),
			$file
		);
		$question    = $this->question( $this->admin, 'Which chart?' );
		$post        = $this->form(
			QuestionsScreen::ACTION,
			'save',
			$question,
			array(
				'question_type'  => 'single_choice',
				'question_text'  => 'Which chart?',
				'answers'        => array( array( 'text' => 'Yes' ), array( 'text' => 'No' ) ),
				'correct_single' => '0',
				'image_id'       => (string) $attachment,
				'image_alt'      => '',
			),
			'editor'
		);
		$out         = QuestionsScreen::process( $post, $this->admin );
		self::assertSame( 'ccap_alt_missing', $out['result'] );
		$html = QuestionsScreen::html(
			array(
				'action'      => 'edit',
				'question'    => $question,
				'ccap_result' => 'ccap_alt_missing',
			),
			$this->admin
		);
		self::assertMatchesRegularExpression( '/<input id="ccap-q-image-alt"[^>]*aria-describedby="ccap-q-image-alt-error ccap-q-image-alt-help" aria-invalid="true"/', $html );
		self::assertStringContainsString( 'id="ccap-q-image-alt-error"', $html );
		self::assertStringContainsString( 'href="#ccap-q-image-alt"', $html, 'the notice still links to the field' );
		self::assertDoesNotMatchRegularExpression( '/<select id="ccap-q-image"[^>]*aria-invalid/', $html );
		$again = QuestionsScreen::html(
			array(
				'action'   => 'edit',
				'question' => $question,
			),
			$this->admin
		);
		self::assertStringNotContainsString( 'aria-invalid="true"', $again, 'errors are shown once' );
	}

	/**
	 * Certificate row inserted directly (list only).
	 *
	 * @param int         $revision Course revision.
	 * @param string      $holder   Holder.
	 * @param string|null $until    Valid until (Y-m-d) or null.
	 * @param string      $status   issued|revoked.
	 * @param string      $issued   Issue time.
	 * @return string UID.
	 */
	private function certificate( int $revision, string $holder, ?string $until, string $status, string $issued ): string {
		$db       = Database::current();
		$uid      = $db->uuid();
		$snapshot = array(
			'display_id'  => 'CC-' . strtoupper( substr( $uid, 0, 4 ) ),
			'holder'      => array( 'display_name' => $holder ),
			'course'      => array( 'title' => 'Course A' ),
			'valid_until' => $until,
			'template'    => array( 'kind' => 'base' ),
			'padding'     => str_repeat( 'x', 2000 ),
		);
		$db->insert(
			'ccap_certificate',
			array(
				'certificate_uid'    => $uid,
				'revision_no'        => 1,
				'user_id'            => $this->admin,
				'course_id'          => $this->course,
				'course_revision_id' => $revision,
				'evidence_type'      => 'course_completion',
				'evidence_id'        => wp_rand( 1, 99999999 ),
				'status'             => $status,
				'template_version'   => '1',
				'snapshot'           => (string) wp_json_encode( $snapshot ),
				'snapshot_hash'      => 'sha256:' . hash( 'sha256', $uid ),
				'verify_token_hash'  => hash( 'sha256', 'v' . $uid ),
				'issued_at'          => $issued,
				'created_at'         => $issued,
			)
		);
		return $uid;
	}

	/**
	 * PB-RV3-04: the certificate list pages, counts and filters (validity,
	 * template kind) in SQL without reading whole snapshots; the latest
	 * revision only; the total is exact.
	 */
	public function test_PB_RV3_04_certificate_list_sql_paging(): void {
		$revision = CoursePublisher::current()->publish( Actor::user( $this->admin ), $this->course );
		$base     = strtotime( '2026-01-01 08:00:00' );
		for ( $i = 0; $i < 45; $i++ ) {
			$this->certificate( $revision, 'Holder ' . $i, null, 'issued', gmdate( 'Y-m-d H:i:s', $base + $i * 60 ) );
		}
		for ( $i = 0; $i < 10; $i++ ) {
			$this->certificate( $revision, 'Expired ' . $i, '2020-01-01', 'issued', gmdate( 'Y-m-d H:i:s', $base + 4000 + $i ) );
		}
		$this->certificate( $revision, 'Revoked one', null, 'revoked', gmdate( 'Y-m-d H:i:s', $base + 5000 ) );
		$corrected = $this->certificate( $revision, 'Old name', null, 'corrected', gmdate( 'Y-m-d H:i:s', $base + 6000 ) );
		$db        = Database::current();
		$old       = $db->row( $db->prepare( 'SELECT * FROM `' . $db->table( 'ccap_certificate' ) . '` WHERE certificate_uid = %s', $corrected ) );
		self::assertIsArray( $old );
		unset( $old['id'] );
		$db->insert(
			'ccap_certificate',
			array(
				'revision_no'       => 2,
				'status'            => 'issued',
				'snapshot'          => (string) wp_json_encode(
					array(
						'display_id' => 'NEW',
						'holder'     => array( 'display_name' => 'New name' ),
						'template'   => array( 'kind' => 'base' ),
					)
				),
				'verify_token_hash' => hash( 'sha256', 'w' . $corrected ),
				'evidence_id'       => wp_rand( 1, 99999999 ),
			) + $old
		);

		$admin = Actor::user( $this->admin );
		$all   = CertificateAdmin::query( $admin );
		self::assertSame( 57, $all['total'], 'latest revision per certificate' );
		self::assertSame( 2, $all['pages'] );
		self::assertCount( CertificateAdmin::PER_PAGE, $all['items'] );
		self::assertSame( 'New name', $all['items'][0]['holder'], 'newest first, latest revision' );
		self::assertArrayNotHasKey( 'snapshot', $all['items'][0] );
		$last = CertificateAdmin::query( $admin, array(), 9 );
		self::assertSame( 2, $last['page'], 'clamped' );
		self::assertCount( 7, $last['items'] );

		$expired = CertificateAdmin::query( $admin, array( 'status' => 'expired' ) );
		self::assertSame( 10, $expired['total'] );
		self::assertSame( 'expired', $expired['items'][0]['status'] );
		self::assertSame( '2020-01-01', $expired['items'][0]['valid_until'] );
		self::assertSame( 46, CertificateAdmin::query( $admin, array( 'status' => 'valid' ) )['total'] );
		self::assertSame( 1, CertificateAdmin::query( $admin, array( 'status' => 'revoked' ) )['total'] );
		self::assertSame( 57, CertificateAdmin::query( $admin, array( 'kind' => 'base' ) )['total'] );
		self::assertSame( 0, CertificateAdmin::query( $admin, array( 'kind' => 'designer' ) )['total'] );
		self::assertCount( 57, CertificateAdmin::query( $admin, array(), 0 )['items'], 'export reads all up to the limit' );

		$screen = \CourseCaptain\Admin\CertificatesScreen::html( array( 'paged' => '2' ), $this->admin );
		self::assertStringContainsString( 'aria-label="Certificate pages"', $screen );
		self::assertStringContainsString( 'Entries 51 to 57 of 57', $screen );
	}

	/**
	 * PB-RV3-05 / PB-RV3-25: the exam list pages in SQL and loads the rules
	 * of the page in one query; the pass mark in display texts uses the
	 * decimal separator of the site language.
	 */
	public function test_PB_RV3_05_25_exam_list_paged_and_localized(): void {
		$actor = Actor::user( $this->admin );
		for ( $i = 1; $i <= 52; $i++ ) {
			ExamRules::current()->create(
				$actor,
				$this->course,
				sprintf( 'Exam %02d', $i ),
				array(
					'min_ratio' => array(
						'num' => 2,
						'den' => 3,
					),
				)
			);
		}
		global $wpdb, $wp_locale;
		$before = $wpdb->num_queries;
		$first  = ExamsScreen::html( array( 'area' => 'exams' ), $this->admin );
		$used   = $wpdb->num_queries - $before;
		self::assertSame( ExamsScreen::PER_PAGE, substr_count( $first, ', pass mark ' ) );
		self::assertStringContainsString( 'aria-label="Exam pages"', $first );
		self::assertStringContainsString( 'Entries 1 to 50 of 52', $first );
		self::assertLessThan( 100, $used, 'no rule query per row' );
		$second = ExamsScreen::html(
			array(
				'area'  => 'exams',
				'paged' => '2',
			),
			$this->admin
		);
		self::assertSame( 2, substr_count( $second, ', pass mark ' ) );
		$one = (int) $wpdb->get_var( 'SELECT MIN(id) FROM `' . Database::current()->table( 'ccap_exam_rule' ) . '`' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name.
		self::assertSame( array( $one ), array_keys( ExamRules::current()->many( array( $one, 99999999 ) ) ), 'unknown IDs are left out' );
		self::assertSame( ExamRules::current()->get( $one ), ExamRules::current()->many( array( $one ) )[ $one ], 'same rule as get()' );

		self::assertStringContainsString( 'pass mark 66.67 %', $first );
		$saved                                     = $wp_locale->number_format;
		$wp_locale->number_format['decimal_point'] = ',';
		$wp_locale->number_format['thousands_sep'] = '.';
		try {
			self::assertSame( '66,67', ExamsScreen::percent_text( 2, 3 ) );
			self::assertSame( '50', ExamsScreen::percent_text( 1, 2 ) );
			self::assertSame( '12,5', ExamsScreen::percent_text( 1, 8 ) );
			$rules = ExamRules::current()->many( array_map( 'intval', $wpdb->get_col( 'SELECT id FROM `' . Database::current()->table( 'ccap_exam_rule' ) . '` LIMIT 1' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name.
			self::assertStringContainsString( 'pass mark 66,67 %', ExamsScreen::summary( (array) reset( $rules ) ) );
			self::assertSame( '66.67', AdminUi::percent( 2, 3 ), 'input prefill keeps the point' );
		} finally {
			$wp_locale->number_format = $saved;
		}
	}

	/**
	 * PB-RV3-18: without an editable course the "New exam" form is replaced
	 * by a hint to create a course first.
	 */
	public function test_PB_RV3_18_no_course_no_exam_form(): void {
		$author = (int) self::factory()->user->create( array( 'role' => Roles::AUTHOR ) );
		$html   = ExamsScreen::html( array( 'area' => 'exams' ), $author );
		self::assertStringContainsString( 'There is no course you may edit yet', $html );
		self::assertStringNotContainsString( 'id="ccap-new-course"', $html );
		self::assertStringContainsString( 'id="ccap-new-course"', ExamsScreen::html( array( 'area' => 'exams' ), $this->admin ) );
	}

	/**
	 * Pager arithmetic and markup (PB-RV3-01/02/04/05).
	 */
	public function test_PB_RV3_pager(): void {
		self::assertSame( 1, Pager::requested( 'abc' ) );
		self::assertSame( 3, Pager::clamp( 7, 101, 50 ) );
		self::assertSame( 1, Pager::clamp( 4, 0, 50 ) );
		self::assertSame( 100, Pager::offset( 3, 50 ) );
		self::assertSame( '', Pager::nav( 'Pages', 1, 50, 50, array() ) );
		$nav = Pager::nav( 'Pages', 6, 1000, 50, array( 'page' => 'x' ) );
		self::assertStringContainsString( 'aria-label="Page 1"', $nav );
		self::assertStringContainsString( 'aria-label="Page 20"', $nav );
		self::assertStringContainsString( 'aria-current="page" aria-label="Page 6"', $nav );
		self::assertStringNotContainsString( 'aria-label="Page 10"', $nav );
		self::assertStringContainsString( '<li aria-hidden="true">…</li>', $nav );
	}
}
