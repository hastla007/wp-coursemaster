<?php
/**
 * R2-04 improved builder workflow: questions created and ordered from the
 * lesson editor, lesson order in the module editor, keyboard move buttons,
 * question duplicate/compare/restore, preview links from every editor,
 * course revision history (own test catalogue, Gate D-2).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Activity\ActivityService;
use CourseCaptain\Admin\AdminUi;
use CourseCaptain\Admin\AuthoringService;
use CourseCaptain\Admin\BuilderUi;
use CourseCaptain\Admin\CourseHistory;
use CourseCaptain\Admin\EditorScreens;
use CourseCaptain\Admin\ExamsScreen;
use CourseCaptain\Admin\LessonQuestions;
use CourseCaptain\Admin\ModuleLessons;
use CourseCaptain\Admin\PreviewScreen;
use CourseCaptain\Admin\QuestionsScreen;
use CourseCaptain\Course\CoursePublisher;
use CourseCaptain\Course\CourseStructure;
use CourseCaptain\Exam\ExamRules;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Roles;
use CourseCaptain\Question\QuestionPresenter;
use CourseCaptain\Question\QuestionRepository;
use CourseCaptain\Question\QuestionTypes;
use CourseCaptain\Storage\Database;

/**
 * Real tables; panels through their render/save functions and the
 * question screen through `process()`/`html()`.
 *
 * @group R2-04
 */
final class BuilderWorkflowTest extends SchemaTestCase {

	/**
	 * Admin.
	 *
	 * @var int
	 */
	private int $admin;

	/**
	 * Subscriber without authoring rights.
	 *
	 * @var int
	 */
	private int $subscriber;

	/**
	 * Course.
	 *
	 * @var int
	 */
	private int $course;

	/**
	 * Modules.
	 *
	 * @var list<int>
	 */
	private array $modules = array();

	/**
	 * Quiz lesson in module 1.
	 *
	 * @var int
	 */
	private int $quiz;

	/**
	 * Course with two modules, a quiz lesson and a text lesson in module 1.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		$this->admin      = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->subscriber = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->course     = $this->post( 'ccap_course', 0, 'Course' );
		PolicyService::flush();
		$admin = Actor::user( $this->admin );
		for ( $i = 1; $i <= 2; $i++ ) {
			$module          = $this->post( 'ccap_module', 0, 'Module ' . $i );
			$this->modules[] = $module;
			CourseStructure::current()->assign_module( $admin, $this->course, $module, $i * 10 );
		}
		$this->quiz = $this->post( 'ccap_lesson', $this->modules[0], 'Quiz lesson', 'Quiz', 10 );
		ActivityService::current()->define( $admin, $this->quiz, 'quiz', array( 'source' => 'inline' ) );
		$text = $this->post( 'ccap_lesson', $this->modules[0], 'Text lesson', 'Read this.', 20 );
		ActivityService::current()->define( $admin, $text, 'lesson', array() );
		wp_set_current_user( $this->admin );
	}

	/**
	 * Cleanup.
	 */
	public function tear_down(): void {
		$_POST = array();
		$_GET  = array();
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Published post.
	 *
	 * @param string $type      Type.
	 * @param int    $parent_id Parent.
	 * @param string $title     Title.
	 * @param string $content   Content.
	 * @param int    $order     Menu order.
	 * @return int
	 */
	private function post( string $type, int $parent_id, string $title, string $content = 'Text', int $order = 0 ): int {
		return (int) wp_insert_post(
			array(
				'post_type'    => $type,
				'post_status'  => 'publish',
				'post_parent'  => $parent_id,
				'post_author'  => $this->admin,
				'post_title'   => $title,
				'post_content' => $content,
				'menu_order'   => $order,
			)
		);
	}

	/**
	 * Published single choice question.
	 *
	 * @param string $text Question text.
	 * @return int
	 */
	private function question( string $text ): int {
		$actor = Actor::user( $this->admin );
		$repo  = QuestionRepository::current();
		$id    = $repo->create(
			$actor,
			array(
				'question_type' => QuestionTypes::SINGLE,
				'question_text' => $text,
				'answers'       => array(
					array(
						'key'     => 'A',
						'text'    => 'Right ' . $text,
						'correct' => true,
					),
					array(
						'key'     => 'B',
						'text'    => 'Wrong ' . $text,
						'correct' => false,
					),
				),
			)
		);
		$repo->publish( $actor, $id );
		return $id;
	}

	/**
	 * Audit rows of an action.
	 *
	 * @param string $action Action.
	 * @return int
	 */
	private static function audits( string $action ): int {
		$db = Database::current();
		return (int) $db->scalar( $db->prepare( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_audit_log' ) . '` WHERE action = %s', $action ) );
	}

	/**
	 * Hidden field value from panel HTML.
	 *
	 * @param string $html HTML.
	 * @param string $name Field name.
	 * @return string
	 */
	private static function hidden( string $html, string $name ): string {
		self::assertSame( 1, preg_match( '/name="' . preg_quote( $name, '/' ) . '" value="([^"]*)"/', $html, $m ), 'hidden field ' . $name );
		return html_entity_decode( $m[1] );
	}

	/**
	 * Fields without a label (visible inputs, selects, textareas).
	 *
	 * @param string $html HTML.
	 * @return list<string>
	 */
	private static function unlabelled( string $html ): array {
		$doc = new \DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><div>' . $html . '</div>' );
		libxml_clear_errors();
		$labels = array();
		foreach ( $doc->getElementsByTagName( 'label' ) as $label ) {
			$labels[] = $label->getAttribute( 'for' );
		}
		$missing = array();
		foreach ( array( 'input', 'select', 'textarea' ) as $tag ) {
			foreach ( $doc->getElementsByTagName( $tag ) as $field ) {
				if ( 'hidden' === $field->getAttribute( 'type' ) ) {
					continue;
				}
				$wrapped = false;
				for ( $node = $field->parentNode; null !== $node; $node = $node->parentNode ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
					if ( 'label' === $node->nodeName ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
						$wrapped = true;
						break;
					}
				}
				if ( ! $wrapped && ! in_array( $field->getAttribute( 'id' ), $labels, true ) ) {
					$missing[] = $tag . '#' . $field->getAttribute( 'id' ) . '[' . $field->getAttribute( 'name' ) . ']';
				}
			}
		}
		return $missing;
	}

	/**
	 * POST of the question screen with a valid nonce.
	 *
	 * @param string               $op       Operation.
	 * @param int                  $question Question.
	 * @param array<string, mixed> $data     Fields.
	 * @param int                  $user     User (0 = admin).
	 * @return array<string, mixed>
	 */
	private function question_op( string $op, int $question, array $data, int $user = 0 ): array {
		$user  = 0 === $user ? $this->admin : $user;
		$group = in_array( $op, array( 'save', 'save_publish' ), true ) ? 'editor' : $op;
		wp_set_current_user( $user );
		$post = array(
			'op'       => $op,
			'object'   => $question,
			'_wpnonce' => wp_create_nonce( AdminUi::nonce_action( QuestionsScreen::ACTION, $group, $question ) ),
		) + $data;
		if ( 'editor' === $group ) {
			$post['nonce_op'] = 'editor';
		}
		$out = QuestionsScreen::process( $post, $user );
		wp_set_current_user( $this->admin );
		PolicyService::flush();
		return $out;
	}

	/**
	 * Save the lesson editor (activity + questions panel) like the block editor does.
	 *
	 * @param array<string, mixed> $questions Fields of the questions panel (without nonce).
	 * @param int                  $user      User.
	 * @return void
	 */
	private function save_lesson( array $questions, int $user = 0 ): void {
		$user = 0 === $user ? $this->admin : $user;
		wp_set_current_user( $user );
		$_POST = array(
			'ccap_activity_nonce'    => wp_create_nonce( 'ccap_lesson_activity_' . $this->quiz ),
			'ccap_activity_type'     => 'quiz',
			'ccap_activity_settings' => '{"source": "inline"}',
			'ccap_activity_rule'     => '',
			LessonQuestions::NONCE   => wp_create_nonce( LessonQuestions::nonce_action( $this->quiz ) ),
		) + $questions;
		EditorScreens::save_lesson( $this->quiz, get_post( $this->quiz ) );
		$_POST = array();
		wp_set_current_user( $this->admin );
		PolicyService::flush();
	}

	/**
	 * Pending editor message of the admin (taken once).
	 *
	 * @return string
	 */
	private function flash(): string {
		$value = get_transient( 'ccap_editor_error_' . $this->admin );
		delete_transient( 'ccap_editor_error_' . $this->admin );
		return is_string( $value ) ? $value : '';
	}

	/**
	 * Direct question creation in the lesson editor: quick form for the five
	 * quick types, published and delivered at once; incomplete → draft with
	 * guidance; existing question added; one-time token; stale form; forged
	 * nonce; rights; audit; A11y DOM (labels, no symbols only).
	 */
	public function test_lesson_questions_panel_creates_and_links_questions(): void {
		$html = LessonQuestions::html( get_post( $this->quiz ) );
		self::assertSame( array(), self::unlabelled( $html ), 'every field has a label' );
		self::assertStringContainsString( 'No questions yet.', $html );
		self::assertStringContainsString( 'Create a new question for this lesson', $html );
		self::assertStringContainsString( 'page=course-captain-questions&#038;action=new&#038;lesson=' . $this->quiz, $html, 'full editor for the other types' );
		$token = self::hidden( $html, 'ccap_lq_token' );

		// Quick create: one correct answer, published, delivered to learners at once.
		$fields = array(
			'ccap_lq_rev'   => self::hidden( $html, 'ccap_lq_rev' ),
			'ccap_lq_token' => $token,
			'ccap_lq_new'   => array(
				'type'    => QuestionTypes::SINGLE,
				'text'    => 'Which colour has the sky?',
				'choices' => "* Blue\nGreen\n\nRed",
				'publish' => '1',
			),
		);
		$this->save_lesson( $fields );
		self::assertSame( '', $this->flash(), 'no message for a complete question' );
		$inline = QuestionPresenter::current()->inline_questions( $this->quiz );
		self::assertCount( 1, $inline );
		$first    = $inline[0];
		$revision = QuestionRepository::current()->revision( QuestionsScreen::latest_revision( $first ) );
		self::assertSame( 'published', $revision['editorial_status'] );
		self::assertSame( array( 'A', 'B', 'C' ), array_column( $revision['answers'], 'key' ) );
		self::assertSame( array( true, false, false ), array_column( $revision['answers'], 'correct' ) );
		self::assertSame( 'Blue', $revision['answers'][0]['text'] );
		self::assertSame( 1, self::audits( 'lesson_questions_changed' ) );
		self::assertSame( 1, self::audits( 'question_published' ) );
		self::assertSame( array(), QuestionRepository::current()->pool( $this->modules[0] ), 'not in the module pool unless asked' );

		// The block editor posts the same (stale) form again: nothing is created twice.
		$this->save_lesson( $fields );
		self::assertCount( 1, LessonQuestions::rows( $this->quiz ), 'token used once' );

		// Incomplete true/false: draft, linked, guidance with the missing part; pool on request.
		$html = LessonQuestions::html( get_post( $this->quiz ) );
		$this->save_lesson(
			array(
				'ccap_lq_rev'   => self::hidden( $html, 'ccap_lq_rev' ),
				'ccap_lq_token' => self::hidden( $html, 'ccap_lq_token' ),
				'ccap_lq_new'   => array(
					'type'    => QuestionTypes::TRUE_FALSE,
					'text'    => 'Water is dry.',
					'publish' => '1',
					'pool'    => '1',
				),
			)
		);
		$message = $this->flash();
		self::assertStringContainsString( 'saved as a draft', $message );
		$rows = LessonQuestions::rows( $this->quiz );
		self::assertCount( 2, $rows );
		self::assertSame( 'draft', $rows[1]['status'] );
		self::assertCount( 1, QuestionPresenter::current()->inline_questions( $this->quiz ), 'learners only get published questions' );
		self::assertSame( '1', (string) Database::current()->scalar( Database::current()->prepare( 'SELECT COUNT(*) FROM `' . Database::current()->table( 'ccap_module_question' ) . '` WHERE module_id = %d AND question_id = %d', $this->modules[0], $rows[1]['question_id'] ) ), 'added to the module pool' );
		self::assertStringContainsString( 'learners do not see it yet', LessonQuestions::html( get_post( $this->quiz ) ) );

		// Flashcard and free text from the quick form.
		foreach ( array( QuestionTypes::FLASHCARD, QuestionTypes::OPEN_TEXT ) as $type ) {
			$html = LessonQuestions::html( get_post( $this->quiz ) );
			$this->save_lesson(
				array(
					'ccap_lq_rev'   => self::hidden( $html, 'ccap_lq_rev' ),
					'ccap_lq_token' => self::hidden( $html, 'ccap_lq_token' ),
					'ccap_lq_new'   => array(
						'type'    => $type,
						'text'    => 'Front ' . $type,
						'back'    => 'Back ' . $type,
						'publish' => '1',
					),
				)
			);
			self::assertSame( '', $this->flash(), $type . ' complete' );
		}
		self::assertCount( 3, QuestionPresenter::current()->inline_questions( $this->quiz ) );

		// Add an existing question from the bank (offered in the select).
		$existing = $this->question( 'From the bank' );
		$html     = LessonQuestions::html( get_post( $this->quiz ) );
		self::assertStringContainsString( '<option value="' . $existing . '">From the bank</option>', $html );
		$this->save_lesson(
			array(
				'ccap_lq_rev' => self::hidden( $html, 'ccap_lq_rev' ),
				'ccap_lq_add' => (string) $existing,
			)
		);
		self::assertSame( $existing, array_column( LessonQuestions::rows( $this->quiz ), 'question_id' )[4] );

		// Unknown type → nothing created, message.
		$html = LessonQuestions::html( get_post( $this->quiz ) );
		$this->save_lesson(
			array(
				'ccap_lq_token' => self::hidden( $html, 'ccap_lq_token' ),
				'ccap_lq_new'   => array(
					'type' => 'numeric_tolerance',
					'text' => 'Not a quick type',
				),
			)
		);
		self::assertStringContainsString( 'Questions of the lesson not saved', $this->flash() );
		self::assertCount( 5, LessonQuestions::rows( $this->quiz ) );

		// Forged nonce: nothing happens.
		wp_set_current_user( $this->admin );
		$_POST = array(
			'ccap_activity_nonce'  => wp_create_nonce( 'ccap_lesson_activity_' . $this->quiz ),
			'ccap_activity_type'   => 'quiz',
			LessonQuestions::NONCE => 'forged',
			'ccap_lq_add'          => (string) $this->question( 'Forged' ),
		);
		EditorScreens::save_lesson( $this->quiz, get_post( $this->quiz ) );
		$_POST = array();
		self::assertCount( 5, LessonQuestions::rows( $this->quiz ), 'forged nonce ignored' );

		// Rights: a subscriber may neither create nor link (service level, M-06/M-07).
		$before = (int) Database::current()->scalar( 'SELECT COUNT(*) FROM `' . Database::current()->table( 'ccap_question' ) . '`' );
		// No existence leak for people without any authoring right (404 like the other item checks).
		$this->assertRejected( fn() => LessonQuestions::quick_create( Actor::user( $this->subscriber ), $this->quiz, array( 'type' => QuestionTypes::SINGLE, 'text' => 'x', 'choices' => "*a\nb" ) ), 'ccap_not_found' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short test input.
		$this->assertRejected( fn() => LessonQuestions::attach( Actor::user( $this->subscriber ), $this->quiz, $existing ), 'ccap_not_found' );
		$this->assertRejected( fn() => LessonQuestions::attach( Actor::user( $this->admin ), $this->modules[0], $existing ), 'ccap_not_found' );
		self::assertSame( $before, (int) Database::current()->scalar( 'SELECT COUNT(*) FROM `' . Database::current()->table( 'ccap_question' ) . '`' ), 'nothing created without rights' );
		// Archived questions cannot be linked.
		QuestionRepository::current()->archive( Actor::user( $this->admin ), $existing );
		$this->assertRejected( fn() => LessonQuestions::attach( Actor::user( $this->admin ), $this->quiz, $existing ), 'ccap_not_found' );
	}

	/**
	 * Order and removal of lesson questions: number fields (no JavaScript),
	 * move buttons with accessible names, stale-form protection, invalid
	 * positions, the question itself stays in the bank.
	 */
	public function test_lesson_questions_reorder_and_remove(): void {
		$actor = Actor::user( $this->admin );
		$ids   = array( $this->question( 'One' ), $this->question( 'Two' ), $this->question( 'Three' ) );
		foreach ( $ids as $id ) {
			LessonQuestions::attach( $actor, $this->quiz, $id );
		}
		$html = LessonQuestions::html( get_post( $this->quiz ) );
		self::assertStringContainsString( 'data-ccap-reorder', $html );
		self::assertStringContainsString( 'role="status" aria-live="polite" data-ccap-reorder-status', $html );
		self::assertStringContainsString( 'Move up<span class="screen-reader-text">: Two</span>', $html, 'visible label first in the accessible name (WCAG 2.5.3)' );
		self::assertSame( 3, substr_count( $html, 'data-ccap-pos' ) );
		self::assertSame( array(), self::unlabelled( $html ) );
		$rev = self::hidden( $html, 'ccap_lq_rev' );

		// "Three" to the top, "One" removed.
		$this->save_lesson(
			array(
				'ccap_lq_rev' => $rev,
				'ccap_lq'     => array(
					array(
						'question_id' => (string) $ids[0],
						'sort_order'  => '10',
						'remove'      => '1',
					),
					array(
						'question_id' => (string) $ids[1],
						'sort_order'  => '30',
					),
					array(
						'question_id' => (string) $ids[2],
						'sort_order'  => '5',
					),
				),
			)
		);
		self::assertSame( '', $this->flash() );
		self::assertSame( array( $ids[2], $ids[1] ), QuestionPresenter::current()->inline_questions( $this->quiz ) );
		self::assertNotNull( QuestionRepository::current()->revision( QuestionsScreen::latest_revision( $ids[0] ) ), 'removed from the lesson, not deleted' );

		// The same (stale) form again: order and removals are not applied.
		$this->save_lesson(
			array(
				'ccap_lq_rev' => $rev,
				'ccap_lq'     => array(
					array(
						'question_id' => (string) $ids[1],
						'sort_order'  => '1',
					),
				),
			)
		);
		self::assertStringContainsString( 'changed by an earlier save', $this->flash() );
		self::assertSame( array( $ids[2], $ids[1] ), QuestionPresenter::current()->inline_questions( $this->quiz ) );

		// Invalid position: nothing changed, message.
		$html = LessonQuestions::html( get_post( $this->quiz ) );
		$this->save_lesson(
			array(
				'ccap_lq_rev' => self::hidden( $html, 'ccap_lq_rev' ),
				'ccap_lq'     => array(
					array(
						'question_id' => (string) $ids[1],
						'sort_order'  => '-3',
					),
				),
			)
		);
		self::assertStringContainsString( 'whole numbers', $this->flash() );
		self::assertSame( array( $ids[2], $ids[1] ), QuestionPresenter::current()->inline_questions( $this->quiz ) );
		$this->assertRejected( fn() => LessonQuestions::update( Actor::user( $this->subscriber ), $this->quiz, array( $ids[1] => 1 ), array() ), 'ccap_not_found' );
		self::assertGreaterThanOrEqual( 4, self::audits( 'lesson_questions_changed' ) );
	}

	/**
	 * Lesson order in the module editor (keyboard reordering without
	 * dragging), "add a lesson to this module" preselects the module,
	 * duplicate keeps the fixed questions, tools panel links.
	 */
	public function test_module_lessons_panel_and_tools(): void {
		$module  = $this->modules[0];
		$lessons = array_map( static fn( \WP_Post $p ): int => (int) $p->ID, CourseStructure::current()->lessons( $module ) );
		self::assertSame( $this->quiz, $lessons[0] );
		$html = ModuleLessons::html( get_post( $module ) );
		self::assertSame( array(), self::unlabelled( $html ) );
		self::assertStringContainsString( 'Move down<span class="screen-reader-text">: Quiz lesson</span>', $html );
		self::assertStringContainsString( 'post-new.php?post_type=ccap_lesson&#038;ccap_module=' . $module, $html );
		self::assertStringContainsString( 'action=new&#038;module=' . $module, $html, 'add a question to this module' );
		$rev  = self::hidden( $html, 'ccap_ml_rev' );
		$post = array(
			ModuleLessons::NONCE => wp_create_nonce( ModuleLessons::nonce_action( $module ) ),
			'ccap_ml_rev'        => $rev,
			'ccap_ml'            => array(
				array(
					'lesson_id'  => (string) $lessons[0],
					'menu_order' => '20',
				),
				array(
					'lesson_id'  => (string) $lessons[1],
					'menu_order' => '10',
				),
			),
		);
		self::assertSame( array(), ModuleLessons::save( $module, $post, $this->admin ) );
		self::assertSame( array( $lessons[1], $lessons[0] ), array_map( static fn( \WP_Post $p ): int => (int) $p->ID, CourseStructure::current()->lessons( $module ) ) );
		self::assertSame( 1, self::audits( 'module_lessons_reordered' ) );
		self::assertStringContainsString( 'changed by an earlier save', ModuleLessons::save( $module, $post, $this->admin )[0], 'stale form' );
		$fresh                             = $post;
		$fresh['ccap_ml_rev']              = self::hidden( ModuleLessons::html( get_post( $module ) ), 'ccap_ml_rev' );
		$fresh['ccap_ml'][0]['menu_order'] = 'x';
		self::assertStringContainsString( 'whole numbers', ModuleLessons::save( $module, $fresh, $this->admin )[0] );
		$fresh[ ModuleLessons::NONCE ] = 'forged';
		self::assertSame( array(), ModuleLessons::save( $module, $fresh, $this->admin ), 'forged nonce: silently ignored' );
		wp_set_current_user( $this->subscriber );
		$denied                         = $post;
		$denied[ ModuleLessons::NONCE ] = wp_create_nonce( ModuleLessons::nonce_action( $module ) );
		self::assertStringContainsString( 'may not change', ModuleLessons::save( $module, $denied, $this->subscriber )[0] );
		wp_set_current_user( $this->admin );

		// "Add a lesson to this module": the new lesson's module select starts at that module.
		$draft = get_default_post_to_edit( 'ccap_lesson', true );
		$_GET  = array( 'ccap_module' => (string) $module );
		ob_start();
		EditorScreens::render_activity( $draft );
		$activity = (string) ob_get_clean();
		$_GET     = array();
		self::assertStringContainsString( '<option value="' . $module . '" selected=\'selected\'>', $activity );

		// Tools panel of a lesson: preview jumps to the lesson, duplicate, another lesson.
		ob_start();
		EditorScreens::render_tools( get_post( $this->quiz ) );
		$tools = (string) ob_get_clean();
		self::assertStringContainsString( 'page=course-captain-preview&#038;course=' . $this->course . '#ccap-pv-lesson-' . $this->quiz, $tools );
		self::assertStringContainsString( 'action=ccap_duplicate&#038;post=' . $this->quiz, $tools );
		self::assertStringContainsString( 'Add another lesson to this module', $tools );
		ob_start();
		EditorScreens::render_tools( get_post( $module ) );
		self::assertStringContainsString( '#ccap-pv-module-' . $module, (string) ob_get_clean() );
		$loose = $this->post( 'ccap_module', 0, 'Loose module' );
		ob_start();
		EditorScreens::render_tools( get_post( $loose ) );
		self::assertStringContainsString( 'add the module to a course first', (string) ob_get_clean() );
		wp_set_current_user( $this->subscriber );
		self::assertSame( '', BuilderUi::preview_links( $module, 'x' ), 'no preview links without the edit right' );
		wp_set_current_user( $this->admin );

		// Duplicating a quiz lesson keeps its fixed questions (same questions, same order).
		$q1 = $this->question( 'Dup one' );
		$q2 = $this->question( 'Dup two' );
		LessonQuestions::attach( Actor::user( $this->admin ), $this->quiz, $q1 );
		LessonQuestions::attach( Actor::user( $this->admin ), $this->quiz, $q2 );
		$copy = AuthoringService::current()->duplicate( Actor::user( $this->admin ), $this->quiz );
		self::assertSame( array( $q1, $q2 ), QuestionPresenter::current()->inline_questions( $copy ) );
		self::assertSame( 'quiz', ActivityService::definition( $copy )['type'] );
	}

	/**
	 * Course structure panel: move buttons per module with accessible
	 * names, polite live region, number fields keep working (no JS);
	 * revision history and unpublished changes in words.
	 */
	public function test_course_structure_keyboard_and_history(): void {
		ob_start();
		EditorScreens::render_structure( get_post( $this->course ) );
		$html = (string) ob_get_clean();
		self::assertStringContainsString( 'data-ccap-reorder data-ccap-step="10"', $html );
		self::assertStringContainsString( 'Move up<span class="screen-reader-text">: Module 2</span>', $html );
		self::assertSame( 2, substr_count( $html, 'data-ccap-pos' ) );
		self::assertSame( array(), self::unlabelled( $html ) );

		$draft = (int) wp_insert_post(
			array(
				'post_type'   => 'ccap_course',
				'post_status' => 'draft',
				'post_title'  => 'Unpublished course',
			)
		);
		self::assertSame( '', CourseHistory::html( $draft ), 'nothing without a published revision' );
		CoursePublisher::current()->publish( Actor::user( $this->admin ), $this->course, 'minor', 'First release' );
		$history = CourseHistory::html( $this->course );
		self::assertStringContainsString( 'No unpublished changes', $history );
		self::assertStringContainsString( 'First release', $history );
		self::assertStringContainsString( '<caption class="screen-reader-text">Published revisions of this course</caption>', $history );

		$new = $this->post( 'ccap_lesson', $this->modules[1], 'New lesson' );
		ActivityService::current()->define( Actor::user( $this->admin ), $new, 'lesson', array() );
		wp_update_post(
			array(
				'ID'           => $this->quiz,
				'post_content' => 'Changed quiz intro',
			)
		);
		AuthoringService::current()->update_structure( Actor::user( $this->admin ), $this->course, array( array( 'module_id' => $this->modules[1] ), array( 'module_id' => $this->modules[0] ) ) );
		$history = CourseHistory::html( $this->course );
		self::assertStringContainsString( 'Unpublished changes since the published revision:', $history );
		self::assertStringContainsString( '1 lesson added', $history );
		self::assertStringContainsString( '1 lesson changed', $history );
		self::assertStringContainsString( '2 modules moved', $history );

		ob_start();
		EditorScreens::render_publish( get_post( $this->course ) );
		self::assertStringContainsString( 'Published revisions', (string) ob_get_clean() );
	}

	/**
	 * Question duplicate, compare and restore (question bank), with nonces,
	 * rights, confirmation and audit; a published version never changes.
	 */
	public function test_question_duplicate_compare_restore(): void {
		$q = $this->question( 'Original text' );
		QuestionRepository::current()->add_to_pool( Actor::user( $this->admin ), $this->modules[0], $q );
		$v1 = QuestionsScreen::latest_revision( $q );

		// Duplicate: new draft question, same content and module, audit; forbidden/forged rejected.
		self::assertSame( 'ccap_forbidden', $this->question_op( 'duplicate', $q, array(), $this->subscriber )['result'] );
		$forged = QuestionsScreen::process(
			array(
				'op'       => 'duplicate',
				'object'   => $q,
				'_wpnonce' => 'x',
			),
			$this->admin
		);
		self::assertSame( 'ccap_invalid_nonce', $forged['result'] );
		$out  = $this->question_op( 'duplicate', $q, array() );
		$copy = $out['question'];
		self::assertSame( 'duplicated', $out['result'] );
		self::assertNotSame( $q, $copy );
		$copied = QuestionRepository::current()->revision( QuestionsScreen::latest_revision( $copy ) );
		self::assertSame( 'draft', $copied['editorial_status'] );
		self::assertSame( 'Original text', $copied['question_text'] );
		self::assertCount( 2, $copied['answers'] );
		self::assertSame( '1', (string) Database::current()->scalar( Database::current()->prepare( 'SELECT COUNT(*) FROM `' . Database::current()->table( 'ccap_module_question' ) . '` WHERE module_id = %d AND question_id = %d', $this->modules[0], $copy ) ), 'copy in the same module' );
		self::assertSame( 1, self::audits( 'question_duplicated' ) );
		self::assertStringContainsString( 'Copy created as a draft', QuestionsScreen::html( array( 'action' => 'edit', 'question' => $copy, 'ccap_result' => 'duplicated' ), $this->admin ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short test input.

		// Edit the published question → version 2 (draft).
		$save = $this->question_op(
			'save',
			$q,
			array(
				'question_type'  => QuestionTypes::SINGLE,
				'question_text'  => 'Changed text',
				'answers'        => array(
					array( 'text' => 'Right Original text' ),
					array( 'text' => 'Wrong Original text' ),
					array( 'text' => 'Third' ),
				),
				'correct_single' => '0',
				'change_class'   => 'substantive',
			)
		);
		self::assertSame( 'ok', $save['result'] );
		$v2 = QuestionsScreen::latest_revision( $q );
		self::assertNotSame( $v1, $v2 );

		// Versions table: compare link and restore form for the older version.
		$page = QuestionsScreen::html( array( 'action' => 'edit', 'question' => $q, 'compare' => $v1 ), $this->admin ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short test input.
		self::assertStringContainsString( 'Compare version 1 with the newest version', $page );
		self::assertStringContainsString( 'Restore version 1 as draft', $page );
		self::assertStringContainsString( 'Compare version 1 with version 2 (newest)', $page );
		self::assertStringContainsString( '3 parts changed.', $page, 'text, answers and the shuffle setting of the form' );
		self::assertMatchesRegularExpression( '/Question text<\/th><td>Original text<\/td><td>Changed text<\/td><td><strong>changed<\/strong>/', $page );
		self::assertStringContainsString( 'Duplicate question', $page );
		self::assertSame( array(), self::unlabelled( $page ) );
		$other = $this->question( 'Other' );
		self::assertStringContainsString( 'This version does not exist.', QuestionsScreen::html( array( 'action' => 'edit', 'question' => $q, 'compare' => QuestionsScreen::latest_revision( $other ) ), $this->admin ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short test input.

		// Restore v1: the open draft is replaced only after confirmation.
		self::assertSame( 'ccap_confirmation_required', $this->question_op( 'restore', $q, array( 'revision' => $v1 ) )['result'] );
		self::assertSame( 'ccap_not_found', $this->question_op( 'restore', $q, array( 'revision' => QuestionsScreen::latest_revision( $other ) ) )['result'], 'version of another question' );
		self::assertSame( 'ccap_forbidden', $this->question_op( 'restore', $q, array( 'revision' => $v1, 'confirm' => '1' ), $this->subscriber )['result'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short test input.
		$out = $this->question_op( 'restore', $q, array( 'revision' => $v1, 'confirm' => '1' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short test input.
		self::assertSame( 'restored', $out['result'] );
		self::assertSame( $v2, QuestionsScreen::latest_revision( $q ), 'unreferenced draft overwritten in place' );
		$restored = QuestionRepository::current()->revision( $v2 );
		self::assertSame( 'Original text', $restored['question_text'] );
		self::assertCount( 2, $restored['answers'] );
		self::assertSame( 'published', QuestionRepository::current()->revision( $v1 )['editorial_status'], 'published version unchanged and still current' );
		self::assertSame( 1, self::audits( 'question_restored' ) );

		// Publish v2, then restore v1 again: a new draft version 3 (published ones never change).
		QuestionRepository::current()->publish( Actor::user( $this->admin ), $q, $v2 );
		$out = $this->question_op( 'restore', $q, array( 'revision' => $v1 ) );
		self::assertSame( 'restored', $out['result'], 'no confirmation needed without an open draft' );
		$v3 = QuestionsScreen::latest_revision( $q );
		self::assertNotSame( $v2, $v3 );
		self::assertSame( 3, QuestionRepository::current()->revision( $v3 )['revision_no'] );
		self::assertSame( 'draft', QuestionRepository::current()->revision( $v3 )['editorial_status'] );
		self::assertSame( 'restore_unchanged', $this->question_op( 'restore', $q, array( 'revision' => $v3 ) )['result'] );
	}

	/**
	 * Full question editor opened from a lesson or an exam: the new question
	 * is linked to the lesson, the way back is kept (local admin URLs only),
	 * rights on the lesson are checked; the exam editor links "Add question"
	 * per module and the course preview.
	 */
	public function test_full_editor_from_lesson_and_exam(): void {
		$back = (string) get_edit_post_link( $this->quiz, 'raw' );
		self::assertSame( $back, QuestionsScreen::return_url( rawurlencode( $back ) ) );
		self::assertSame( '', QuestionsScreen::return_url( 'https://evil.example/wp-admin/' ), 'external address rejected' );
		self::assertSame( '', QuestionsScreen::return_url( 'javascript:alert(1)' ) );

		$step = QuestionsScreen::html( array( 'action' => 'new', 'lesson' => $this->quiz, 'module' => $this->modules[0], 'return' => $back ), $this->admin ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short test input.
		self::assertStringContainsString( 'name="lesson" value="' . $this->quiz . '"', $step );
		self::assertStringContainsString( 'The new question is added to the lesson &quot;Quiz lesson&quot;.', $step );
		$editor = QuestionsScreen::html( array( 'action' => 'new', 'type' => QuestionTypes::NUMERIC, 'lesson' => $this->quiz, 'return' => $back ), $this->admin ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short test input.
		self::assertStringContainsString( 'Back to the editor you came from', $editor );
		self::assertStringContainsString( 'name="return" value="' . esc_attr( $back ) . '"', $editor );

		$numeric = array(
			'question_type'  => QuestionTypes::NUMERIC,
			'question_text'  => 'How many legs has a spider?',
			'target'         => '8',
			'tolerance'      => '0',
			'tolerance_type' => 'absolute',
			'lesson'         => (string) $this->quiz,
		);
		self::assertSame( 'ccap_forbidden', $this->question_op( 'save_publish', 0, $numeric, $this->subscriber )['result'] );
		$author = (int) self::factory()->user->create( array( 'role' => Roles::AUTHOR ) );
		PolicyService::flush();
		self::assertSame( 'ccap_not_found', $this->question_op( 'save_publish', 0, $numeric, $author )['result'], 'author without the right on this lesson (no existence leak)' );
		self::assertSame( array(), LessonQuestions::rows( $this->quiz ), 'nothing linked or created on the way' );
		$out = $this->question_op( 'save_publish', 0, $numeric );
		self::assertSame( 'published', $out['result'] );
		self::assertSame( array( $out['question'] ), QuestionPresenter::current()->inline_questions( $this->quiz ) );

		// Exam editor: "Add question" per module with the way back, preview link.
		$rule = ExamRules::current()->create( Actor::user( $this->admin ), $this->course, 'Final', array( 'min_ratio' => array( 'num' => 1, 'den' => 2 ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short test input.
		$exam = ExamsScreen::html( array( 'area' => 'exams', 'rule' => $rule ), $this->admin ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short test input.
		self::assertStringContainsString( 'action=new&#038;module=' . $this->modules[1] . '&#038;return=', $exam );
		self::assertStringContainsString( 'Add question<span class="screen-reader-text">: Module 2</span>', $exam );
		self::assertStringContainsString( 'page=course-captain-preview&#038;course=' . $this->course . '#ccap-pv-exams', $exam );
	}

	/**
	 * Preview as learner: lessons have anchors for the editor links; the
	 * fixed questions of a quiz lesson are shown as switched-off forms
	 * without solution data; a pool quiz names its draw.
	 */
	public function test_preview_shows_lesson_questions(): void {
		$q = $this->question( 'Preview me' );
		LessonQuestions::attach( Actor::user( $this->admin ), $this->quiz, $q );
		$html = PreviewScreen::html( $this->course, $this->admin );
		self::assertStringContainsString( 'id="ccap-pv-lesson-' . $this->quiz . '"', $html );
		self::assertStringContainsString( '1 question in this lesson', $html );
		self::assertStringContainsString( 'Preview me', $html );
		self::assertStringContainsString( 'disabled', $html );
		self::assertStringNotContainsString( '"correct"', $html, 'no solution data' );
		ActivityService::current()->define( Actor::user( $this->admin ), $this->quiz, 'quiz', array( 'source' => 'module_pool', 'count' => 3 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short test input.
		self::assertStringContainsString( 'Each attempt draws 3 questions from the question pool of the module.', PreviewScreen::html( $this->course, $this->admin ) );
	}

	/**
	 * Fresh panels after a background save include the new boxes (UI-F6).
	 */
	public function test_fresh_boxes_cover_builder_panels(): void {
		self::assertSame( array( 'ccap-lesson-activity', LessonQuestions::BOX, 'ccap-builder-tools' ), array_keys( EditorScreens::fresh_boxes( $this->quiz ) ) );
		self::assertSame( array( ModuleLessons::BOX, 'ccap-builder-tools' ), array_keys( EditorScreens::fresh_boxes( $this->modules[0] ) ) );
		wp_set_current_user( $this->subscriber );
		self::assertSame( array(), EditorScreens::fresh_boxes( $this->quiz ) );
	}

	/**
	 * Expect a CourseException with the given code.
	 *
	 * @param callable $call Call.
	 * @param string   $code Error code.
	 * @return void
	 */
	private function assertRejected( callable $call, string $code ): void {
		try {
			$call();
		} catch ( \CourseCaptain\Course\CourseException $e ) {
			self::assertSame( $code, $e->error_code );
			return;
		}
		self::fail( 'Expected ' . $code );
	}
}
