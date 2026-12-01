<?php
/**
 * E-376 / MED-005: solution media of questions, delivered only after the
 * feedback is released (practice and exam), never in the question payload;
 * package role `solution` (schema 1.1) with validator and round trip.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Access\ProtectedFiles;
use CourseCaptain\Access\ProtectedStorage;
use CourseCaptain\Activity\MediaLibrary;
use CourseCaptain\Admin\AdminUi;
use CourseCaptain\Admin\PreviewScreen;
use CourseCaptain\Admin\QuestionsScreen;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Course\CourseStructure;
use CourseCaptain\Exam\ExamRules;
use CourseCaptain\Exam\ExamSessions;
use CourseCaptain\Import\ImportMedia;
use CourseCaptain\Import\ImportService;
use CourseCaptain\Import\PackageExporter;
use CourseCaptain\Import\PackageValidator;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Learning\AnswerService;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Question\QuestionPresenter;
use CourseCaptain\Question\QuestionRepository;
use CourseCaptain\Question\QuestionTypes;
use CourseCaptain\Question\Randomizer;
use CourseCaptain\Question\SolutionMedia;
use CourseCaptain\Settings\Settings;
use CourseCaptain\Storage\Database;
use CourseCaptain\Tests\Support\A11yDom;

/**
 * Real tables; the solution file lies in the protected folder.
 *
 * @group R1-14
 * @group MED-005
 */
final class SolutionMediaTest extends SchemaTestCase {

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
	 * Module with the two questions.
	 *
	 * @var int
	 */
	private int $module;

	/**
	 * Question with the solution medium and a second one.
	 *
	 * @var array{0: int, 1: int}
	 */
	private array $questions;

	/**
	 * Solution medium.
	 *
	 * @var array{uid: string, media: int, attachment: int}
	 */
	private array $solution;

	/**
	 * Scratch directory.
	 *
	 * @var string
	 */
	private string $dir = '';

	/**
	 * Course with one module and two published single-choice questions
	 * (right answer A); the first carries a PDF as solution medium.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		$this->admin  = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$admin        = Actor::user( $this->admin );
		$this->course = $this->post( 'ccap_course' );
		$this->module = $this->post( 'ccap_module' );
		PolicyService::flush();
		CourseStructure::current()->assign_module( $admin, $this->course, $this->module );
		$repo = QuestionRepository::current();
		$ids  = array();
		foreach ( array( 0, 1 ) as $i ) {
			$id = $repo->create(
				$admin,
				array(
					'question_type' => QuestionTypes::SINGLE,
					'question_text' => 'Frage ' . $i,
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
			if ( 0 === $i ) {
				$this->solution = $this->attach_solution( $id );
			}
			$repo->publish( $admin, $id );
			$repo->add_to_pool( $admin, $this->module, $id );
			$ids[] = $id;
		}
		$this->questions = array( $ids[0], $ids[1] );
		PolicyService::flush();
	}

	/**
	 * Remove scratch files.
	 */
	public function tear_down(): void {
		foreach ( '' === $this->dir ? array() : (array) glob( $this->dir . '/*' ) as $file ) {
			wp_delete_file( (string) $file );
		}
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
	 * Latest revision of a question.
	 *
	 * @param int $question Question.
	 * @return int
	 */
	private static function latest( int $question ): int {
		$db = Database::current();
		return (int) $db->scalar( $db->prepare( 'SELECT MAX(id) FROM `' . $db->table( 'ccap_question_revision' ) . '` WHERE question_id = %d', $question ) );
	}

	/**
	 * Upload a PDF and set it as solution of the draft revision (editor path).
	 *
	 * @param int $question Question with a draft revision.
	 * @return array{uid: string, media: int, attachment: int}
	 */
	private function attach_solution( int $question ): array {
		$upload = wp_upload_bits( 'loesung-' . wp_generate_password( 6, false ) . '.pdf', null, "%PDF-1.4\n" . str_repeat( 'Lösungsweg ', 30 ) . "\n%%EOF\n" );
		$id     = (int) wp_insert_attachment(
			array(
				'post_title'     => 'Lösungsweg',
				'post_mime_type' => 'application/pdf',
				'post_status'    => 'inherit',
			),
			$upload['file']
		);
		SolutionMedia::current()->sync( Actor::user( $this->admin ), self::latest( $question ), array( $id ) );
		$db  = Database::current();
		$row = (array) $db->row( $db->prepare( 'SELECT id, uid FROM `' . $db->table( 'ccap_media' ) . '` WHERE attachment_id = %d', $id ) );
		return array(
			'uid'        => (string) $row['uid'],
			'media'      => (int) $row['id'],
			'attachment' => $id,
		);
	}

	/**
	 * Learner with an active grant for the course.
	 *
	 * @return int
	 */
	private function learner(): int {
		$user = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$db   = Database::current();
		$db->insert(
			'ccap_grant',
			array(
				'uid'         => $db->uuid(),
				'user_id'     => $user,
				'course_id'   => $this->course,
				'status'      => 'active',
				'source_type' => 'manual',
				'source_id'   => $db->uuid(),
			),
			array( 'created_at', 'updated_at' )
		);
		PolicyService::flush();
		return $user;
	}

	/**
	 * HTTP status of the file endpoint for a user (403/404 as exception status).
	 *
	 * @param int $user User.
	 * @return int
	 */
	private function status( int $user ): int {
		try {
			return ProtectedFiles::current()->prepare( Actor::user( $user ), $this->solution['uid'] )['status'];
		} catch ( CourseException $e ) {
			self::assertSame( 403 === $e->status ? 'ccap_content_locked' : $e->error_code, $e->error_code );
			return $e->status;
		}
	}

	/**
	 * Practice answer of a learner.
	 *
	 * @param int    $user     Learner.
	 * @param int    $question Question.
	 * @param string $key      Chosen option.
	 * @return array<string, mixed> Payload JSON of the delivery and result.
	 */
	private function practise( int $user, int $question, string $key ): array {
		$learner   = Actor::user( $user );
		$delivered = QuestionPresenter::current()->deliver( $learner, $this->course, $this->module, $question, new Randomizer( 'loesung' ) );
		return array(
			'payload' => (string) wp_json_encode( $delivered['question'] ),
			'result'  => AnswerService::current()->answer( $learner, $delivered['token'], array( $key ), wp_generate_uuid4() ),
		);
	}

	/**
	 * Published exam rule drawing both questions; pass mark 2/2.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return int
	 */
	private function rule( array $settings ): int {
		$rules = ExamRules::current();
		$admin = Actor::user( $this->admin );
		$rule  = $rules->create(
			$admin,
			$this->course,
			'v' . wp_generate_password( 4, false ),
			array(
				'min_ratio' => array(
					'num' => 2,
					'den' => 2,
				),
			),
			null,
			$settings
		);
		$rules->set_blueprint( $admin, $rule, $this->module, 2 );
		$rules->publish( $admin, $rule );
		return $rule;
	}

	/**
	 * MED-005 practice: before an answer 403 and nothing in the payload;
	 * after the answer the result names the medium and the file opens;
	 * other learners stay locked; `show_correct_answers = false` keeps it
	 * locked; editors are exempt and see it in the preview with a notice.
	 */
	public function test_MED_005_practice_before_and_after_answer(): void {
		$learner = $this->learner();
		self::assertSame( 403, $this->status( $learner ), 'before answering' );

		$first = $this->practise( $learner, $this->questions[0], 'B' );
		self::assertStringNotContainsString( $this->solution['uid'], $first['payload'], 'never in the question payload' );
		self::assertStringNotContainsString( 'solution', $first['payload'] );
		self::assertFalse( $first['result']['correct'] );
		self::assertSame( array( $this->solution['uid'] ), array_column( $first['result']['solution_media'], 'uid' ) );
		self::assertSame( 'Lösungsweg.pdf', $first['result']['solution_media'][0]['name'] );
		self::assertSame( ProtectedFiles::url( $this->solution['uid'] ), $first['result']['solution_media'][0]['url'] );
		self::assertSame( 200, $this->status( $learner ), 'after answering' );

		// The other question carries no solution medium; answering it releases nothing.
		$other = $this->learner();
		self::assertArrayNotHasKey( 'solution_media', $this->practise( $other, $this->questions[1], 'A' )['result'] );
		self::assertSame( 403, $this->status( $other ) );

		// Learning feedback without correct answers: no release.
		update_option(
			Settings::OPTION_PREFIX . 'learning',
			array(
				'values' => array(
					'feedback' => array(
						'visibility'           => 'always',
						'show_correct_answers' => false,
					),
				),
			)
		);
		self::assertFalse( Settings::get( 'learning.feedback' )['show_correct_answers'] );
		$hidden = $this->learner();
		$answer = $this->practise( $hidden, $this->questions[0], 'A' );
		self::assertArrayNotHasKey( 'solution_media', $answer['result'] );
		self::assertArrayNotHasKey( 'correct_ids', $answer['result'] );
		self::assertSame( 403, $this->status( $hidden ) );
		self::assertSame( 403, $this->status( $learner ), 'the release follows the current setting' );

		// No grant: the course rule answers first (403 content locked).
		self::assertSame( 403, $this->status( (int) self::factory()->user->create( array( 'role' => 'subscriber' ) ) ) );
		// Editors are exempt; the course preview shows the medium with a notice.
		self::assertSame( 200, $this->status( $this->admin ) );
		$preview = PreviewScreen::html( $this->course, $this->admin );
		self::assertStringContainsString( 'ccap-pv-solution', $preview );
		self::assertStringContainsString( esc_url( ProtectedFiles::url( $this->solution['uid'] ) ), $preview );
	}

	/**
	 * MED-005 exam: locked while the attempt runs (also after practising)
	 * and in the running view; after submit per `feedback_visibility`,
	 * `show_correct_answers` and `show_correct_answers_when` (E-20, E-147,
	 * E-229); the result names the medium only when solutions are visible.
	 */
	public function test_MED_005_exam_visibility_settings(): void {
		$sessions = ExamSessions::current();
		$cases    = array(
			'default, failed, attempts left' => array( array(), 'B', false ),
			'default, passed'                => array( array(), 'A', true ),
			'default, failed, last attempt'  => array(
				array(
					'attempt_policy' => array(
						'max_attempts'     => 1,
						'cooldown_seconds' => 0,
					),
				),
				'B',
				true,
			),
			'after_submit, failed'           => array( array( 'feedback' => array( 'show_correct_answers_when' => 'after_submit' ) ), 'B', true ),
			'no correct answers, passed'     => array( array( 'feedback' => array( 'show_correct_answers' => false ) ), 'A', false ),
			'visibility never, passed'       => array(
				array(
					'feedback' => array(
						'feedback_visibility'       => 'never',
						'show_correct_answers_when' => 'after_submit',
					),
				),
				'A',
				false,
			),
		);
		foreach ( $cases as $label => list( $settings, $key, $visible ) ) {
			$user    = $this->learner();
			$learner = Actor::user( $user );
			$session = $sessions->start( $learner, $this->rule( $settings ), null, wp_generate_uuid4(), new Randomizer( 'loesung' ) );
			$view    = (string) wp_json_encode( $sessions->view( $learner, $session ) );
			self::assertStringNotContainsString( $this->solution['uid'], $view, $label . ': running view' );
			self::assertSame( 403, $this->status( $user ), $label . ': before submit' );
			foreach ( array( 1, 2 ) as $position ) {
				$sessions->save_answer( $learner, $session, $position, array( $key ) );
			}
			$result = $sessions->submit( $learner, $session );
			$json   = (string) wp_json_encode( $result );
			if ( $visible ) {
				self::assertTrue( $result['solutions_visible'], $label );
				$media = array_values( array_filter( array_map( static fn( array $q ): array => $q['solution_media'] ?? array(), $result['questions'] ) ) );
				self::assertCount( 1, $media, $label . ': only the question with a solution medium' );
				self::assertSame( $this->solution['uid'], $media[0][0]['uid'], $label );
				self::assertSame( 200, $this->status( $user ), $label . ': after submit' );
			} else {
				self::assertStringNotContainsString( $this->solution['uid'], $json, $label . ': not in the result' );
				self::assertStringNotContainsString( 'solution_media', $json, $label );
				self::assertSame( 403, $this->status( $user ), $label . ': after submit' );
			}
			self::assertSame( $json, (string) wp_json_encode( array( 'status' => 'evaluated' ) + ( $sessions->view( $learner, $session )['result'] ?? array() ) ), $label . ': view shows the same result' );
		}

		// Released in practice, then an exam with the question starts: locked while it runs.
		$user    = $this->learner();
		$learner = Actor::user( $user );
		$this->practise( $user, $this->questions[0], 'A' );
		self::assertSame( 200, $this->status( $user ) );
		$session = $sessions->start( $learner, $this->rule( array() ), null, wp_generate_uuid4(), new Randomizer( 'loesung' ) );
		self::assertSame( 403, $this->status( $user ), 'running attempt' );
		$sessions->cancel( $learner, $session );
		self::assertSame( 200, $this->status( $user ), 'after the attempt' );
	}

	/**
	 * Roles: `solution` is a media role, only for question revisions; a
	 * medium also linked in another role follows that link; a new draft
	 * revision keeps the solution of the published one (editor carry-over
	 * happens in the question editor, here the explicit sync).
	 */
	public function test_role_rules(): void {
		self::assertContains( 'solution', MediaLibrary::ROLES );
		$admin = Actor::user( $this->admin );
		try {
			MediaLibrary::current()->attach( $admin, $this->solution['media'], 'lesson', $this->post( 'ccap_lesson' ), 'solution' );
			self::fail( 'solution only on question revisions' );
		} catch ( CourseException $e ) {
			self::assertSame( 'ccap_invalid_param', $e->error_code );
		}
		self::assertTrue( ProtectedStorage::is_protected_path( (string) get_attached_file( $this->solution['attachment'], true ) ), 'solution files are protected' );
		self::assertSame( array( self::latest( $this->questions[0] ) ), SolutionMedia::current()->solution_revisions( $this->solution['media'] ) );

		// Also used as a module download: the module rule applies (course grant opens it).
		MediaLibrary::current()->attach( $admin, $this->solution['media'], 'module', $this->module, 'download' );
		self::assertNull( SolutionMedia::current()->solution_revisions( $this->solution['media'] ) );
		self::assertSame( 200, $this->status( $this->learner() ) );
	}

	/**
	 * Question editor: the author picks solution files; a new version
	 * without the field keeps them, an empty selection removes them; the
	 * editor page has the labelled field and the preview notice.
	 */
	public function test_question_editor_solution_field(): void {
		$upload     = wp_upload_bits( 'skizze-' . wp_generate_password( 6, false ) . '.pdf', null, "%PDF-1.4\nSkizze\n%%EOF\n" );
		$attachment = (int) wp_insert_attachment(
			array(
				'post_title'     => 'Skizze',
				'post_mime_type' => 'application/pdf',
				'post_status'    => 'inherit',
			),
			$upload['file']
		);
		$form       = function ( int $question, array $data ): array {
			wp_set_current_user( $this->admin );
			return array(
				'op'       => 0 === $question ? 'save_publish' : 'save',
				'object'   => $question,
				'nonce_op' => 'editor',
				'_wpnonce' => wp_create_nonce( AdminUi::nonce_action( QuestionsScreen::ACTION, 'editor', $question ) ),
			) + $data + array(
				'question_type'  => QuestionTypes::SINGLE,
				'question_text'  => 'Welche Skizze passt?',
				'answers'        => array( array( 'text' => 'Diese' ), array( 'text' => 'Jene' ) ),
				'correct_single' => '0',
			);
		};
		$created    = QuestionsScreen::process(
			$form(
				0,
				array(
					'solution_field' => '1',
					'solution_media' => array( (string) $attachment ),
				)
			),
			$this->admin
		);
		self::assertSame( 'published', $created['result'] );
		$question = $created['question'];
		$first    = self::latest( $question );
		self::assertSame( array( $attachment ), SolutionMedia::current()->attachments( $first ) );
		self::assertTrue( ProtectedStorage::is_protected_path( (string) get_attached_file( $attachment, true ) ) );

		// New version from the published one without the field: the solution stays.
		self::assertSame( 'ok', QuestionsScreen::process( $form( $question, array( 'question_text' => 'Welche Skizze passt genau?' ) ), $this->admin )['result'] );
		$second = self::latest( $question );
		self::assertNotSame( $first, $second );
		self::assertSame( array( $attachment ), SolutionMedia::current()->attachments( $second ) );

		$page = QuestionsScreen::html(
			array(
				'action'   => 'edit',
				'question' => $question,
			),
			$this->admin
		);
		self::assertStringContainsString( '<label for="ccap-q-solution">', $page );
		self::assertSame( array(), A11yDom::fragment_problems( $page ), 'labelled controls (R0-15)' );
		self::assertMatchesRegularExpression( '/<option value="' . $attachment . '" selected>/', $page );

		// Only the solution changes on a published version: a new draft version takes it.
		self::assertSame( 'published', QuestionsScreen::process( array( 'op' => 'save_publish' ) + $form( $question, array( 'question_text' => 'Welche Skizze passt genau?' ) ), $this->admin )['result'] );
		$published = self::latest( $question );
		self::assertSame(
			'ok',
			QuestionsScreen::process(
				$form(
					$question,
					array(
						'question_text'  => 'Welche Skizze passt genau?',
						'solution_field' => '1',
					)
				),
				$this->admin
			)['result']
		);
		self::assertNotSame( $published, self::latest( $question ), 'new draft version' );
		self::assertSame( array(), SolutionMedia::current()->attachments( self::latest( $question ) ) );
		self::assertSame( array( $attachment ), SolutionMedia::current()->attachments( $published ), 'published version unchanged' );

		// Empty selection removes the solution of the draft.
		self::assertSame(
			'ok',
			QuestionsScreen::process(
				$form(
					$question,
					array(
						'solution_field' => '1',
						'question_text'  => 'Welche Skizze passt genau?',
					)
				),
				$this->admin
			)['result']
		);
		self::assertSame( array(), SolutionMedia::current()->attachments( self::latest( $question ) ) );
		self::assertSame( array( $attachment ), SolutionMedia::current()->attachments( $first ), 'published revision unchanged' );
	}

	/**
	 * Package role `solution` (schema 1.1, E-376): export writes 1.1.0,
	 * import links the role, a re-import is unchanged; `solution` on a
	 * lesson or with a public medium is an object error; a 1.0 package
	 * without the role keeps 1.0.0.
	 *
	 * @group IMP-030
	 */
	public function test_import_round_trip_and_validator(): void {
		$this->dir = get_temp_dir() . 'ccap-sol-' . wp_generate_password( 6, false, false );
		wp_mkdir_p( $this->dir );
		self::assertSame( 'solution', ImportMedia::role( 'solution', 'document' ), 'stored role kept' );
		self::assertSame( 'solution', PackageExporter::package_role( ImportMedia::role( 'solution', 'document' ), 'document' ), 'role round trip' );
		self::assertSame( 'caption', PackageExporter::package_role( ImportMedia::role( 'caption', 'captions' ), 'captions' ) );

		$file = $this->package( 'fixture-sol', 'protected', 'questions' );
		self::assertSame( '1.1.0', PackageValidator::validate( $file )['manifest']['schema_version'] );
		$batch = $this->import( $file );
		self::assertSame( 'published', (string) ImportService::current()->get( $batch )['status'] );
		$db       = Database::current();
		$question = (int) $db->scalar( 'SELECT object_id FROM `' . $db->table( 'ccap_source_map' ) . "` WHERE source_system = 'fixture-sol' AND object_type = 'question' AND source_id = 'Q-1'" );
		$revision = (int) $db->scalar( $db->prepare( 'SELECT current_revision_id FROM `' . $db->table( 'ccap_question' ) . '` WHERE id = %d', $question ) );
		self::assertSame( array( 'solution' ), array_map( 'strval', $db->wpdb()->get_col( $db->prepare( 'SELECT role FROM `' . $db->table( 'ccap_content_media' ) . "` WHERE object_type = 'question_revision' AND object_id = %d", $revision ) ) ) );
		self::assertCount( 1, SolutionMedia::current()->of_revisions( array( $revision ) )[ $revision ] ?? array(), 'deliverable after release' );

		// Re-import of the same package: nothing changes.
		$service = ImportService::current();
		$admin   = Actor::user( $this->admin );
		$again   = $service->upload( $admin, $file );
		self::assertSame( 'validated', $service->validate( $admin, $again )['status'] );
		$plan = $service->preview( $admin, $again );
		foreach ( $plan['items'] as $item ) {
			self::assertSame( 'unchanged', $item['action'], $item['entity'] . ' ' . $item['source_id'] );
		}

		// Course export of main (schema 1.1, E-382) carries the role; importing it elsewhere keeps it.
		$course = (int) $db->scalar( 'SELECT object_id FROM `' . $db->table( 'ccap_source_map' ) . "` WHERE source_system = 'fixture-sol' AND object_type = 'course' AND source_id = 'C-1'" );
		// Imported content counts as foreign: export it with the confirmed opt-in.
		$export = PackageExporter::collect( $admin, array( $course ), true );
		self::assertSame( array(), $export['export']['excluded'] );
		$qlinks = (array) ( $export['records']['questions'][0]['media'] ?? array() );
		self::assertSame( array( 'solution' ), array_column( $qlinks, 'role' ), 'exported role' );
		self::assertSame( 'protected', (string) $export['records']['media'][0]['access'] );
		self::assertSame( 1, PackageExporter::schema_minor( $export['records'] ) );
		$out = PackageExporter::write( $export['records'], 'site-sol', 'Rundreise', $this->dir . '/rt.zip', PackageExporter::RECORDS_PER_FILE, $export['media'], false, $export['export'], $export['warnings'] );
		self::assertSame( '1.1.0', PackageValidator::validate( $out )['manifest']['schema_version'] );
		$this->import( $out );
		$copy = (int) $db->scalar( $db->prepare( 'SELECT object_id FROM `' . $db->table( 'ccap_source_map' ) . "` WHERE source_system = 'site-sol' AND object_type = 'question' AND source_id = %s", (string) $export['records']['questions'][0]['source_id'] ) );
		$crev = (int) $db->scalar( $db->prepare( 'SELECT current_revision_id FROM `' . $db->table( 'ccap_question' ) . '` WHERE id = %d', $copy ) );
		self::assertGreaterThan( 0, $crev );
		self::assertNotSame( $revision, $crev );
		self::assertSame( array( 'solution' ), array_map( 'strval', $db->wpdb()->get_col( $db->prepare( 'SELECT role FROM `' . $db->table( 'ccap_content_media' ) . "` WHERE object_type = 'question_revision' AND object_id = %d", $crev ) ) ), 'role after export and import' );

		// Validator: solution on a lesson, or a public solution medium.
		foreach ( array(
			'lesson' => $this->package( 'fixture-sol-l', 'protected', 'lessons' ),
			'public' => $this->package( 'fixture-sol-p', 'public', 'questions' ),
		) as $label => $bad ) {
			$id = $service->upload( $admin, $bad );
			self::assertSame( 'validated', $service->validate( $admin, $id )['status'], $label );
			$items = $service->preview( $admin, $id )['items'];
			$rules = array_column( array_filter( $items, static fn( array $i ): bool => 'error' === $i['action'] ), 'rule' );
			self::assertContains( 'solution_media', $rules, $label );
		}

		// Without the role the package stays 1.0.0 (older sites keep importing it).
		self::assertSame( '1.0.0', PackageValidator::validate( $this->package( 'fixture-sol-n', 'protected', 'none' ) )['manifest']['schema_version'] );
	}

	/**
	 * Package with a PDF medium, a question, a lesson, module and course.
	 *
	 * @param string $system Source system.
	 * @param string $access Access of the medium.
	 * @param string $where  questions|lessons|none: record with the solution link.
	 * @return string
	 */
	private function package( string $system, string $access, string $where ): string {
		$pdf  = "%PDF-1.4\n" . str_repeat( 'Lösung ', 20 ) . "\n%%EOF\n";
		$link = array(
			array(
				'media' => 'MED-S',
				'role'  => 'solution',
				'sort'  => 1,
			),
		);
		$q    = array(
			'source_id' => 'Q-1',
			'revision'  => array(
				'question_type' => 'single_choice',
				'text_html'     => 'Importierte Frage',
				'settings'      => (object) array(),
			),
			'answers'   => array(
				array(
					'key'       => 'A',
					'text_html' => 'right',
					'correct'   => true,
				),
				array(
					'key'       => 'B',
					'text_html' => 'wrong',
					'correct'   => false,
				),
			),
			'tags'      => array(),
		);
		$l    = array(
			'source_id'     => 'L-1',
			'title'         => 'Lektion',
			'body_html'     => '<p>Text</p>',
			'activity_type' => 'lesson',
			'settings'      => (object) array(),
		);
		if ( 'questions' === $where ) {
			$q['media'] = $link;
		} elseif ( 'lessons' === $where ) {
			$l['media'] = $link;
		}
		$records = array(
			'media'     => array(
				PackageExporter::sealed(
					array(
						'source_id'  => 'MED-S',
						'path'       => 'media/loesung.pdf',
						'media_type' => 'document',
						'mime_type'  => 'application/pdf',
						'size'       => strlen( $pdf ),
						'sha256'     => hash( 'sha256', $pdf ),
						'alt_text'   => '',
						'caption'    => '',
						'access'     => $access,
						'rights'     => array(
							'status'  => 'own',
							'license' => 'CC0-1.0',
						),
					)
				),
			),
			'questions' => array( PackageExporter::sealed( $q ) ),
			'lessons'   => array( PackageExporter::sealed( $l ) ),
			'modules'   => array(
				PackageExporter::sealed(
					array(
						'source_id'     => 'M-1',
						'title'         => 'Modul',
						'summary'       => '',
						'lessons'       => array(
							array(
								'lesson' => 'L-1',
								'sort'   => 1,
							),
						),
						'question_pool' => array(
							array(
								'question' => 'Q-1',
								'sort'     => 1,
							),
						),
					)
				),
			),
			'courses'   => array(
				PackageExporter::sealed(
					array(
						'source_id'        => 'C-1',
						'title'            => 'Kurs ' . $system,
						'slug'             => 'kurs-' . $system,
						'summary'          => '',
						'description_html' => '<p>Kurs</p>',
						'modules'          => array(
							array(
								'module'   => 'M-1',
								'sort'     => 10,
								'required' => true,
							),
						),
					)
				),
			),
		);
		return PackageExporter::write( $records, $system, 'Fixture', $this->dir . '/' . $system . '.zip', PackageExporter::RECORDS_PER_FILE, array( 'media/loesung.pdf' => $pdf ) );
	}

	/**
	 * Run an import to the end.
	 *
	 * @param string $file Package.
	 * @return int Batch.
	 */
	private function import( string $file ): int {
		$service = ImportService::current();
		$admin   = Actor::user( $this->admin );
		$batch   = $service->upload( $admin, $file );
		self::assertSame( 'validated', $service->validate( $admin, $batch )['status'] );
		self::assertSame( 'previewed', $service->preview( $admin, $batch )['status'] );
		$service->approve( $admin, $batch );
		$service->run( $admin, $batch );
		return $batch;
	}
}
