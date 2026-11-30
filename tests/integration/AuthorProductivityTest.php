<?php
/**
 * R2-07 author productivity: the defects of the heuristic and keyboard
 * review of the R2 author screens (`docs/r2/R2-07-nachweis.md` §4) that
 * were fixed, each with the case that failed before the fix.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Activity\ActivityService;
use CourseCaptain\Admin\BuilderUi;
use CourseCaptain\Admin\EditorScreens;
use CourseCaptain\Admin\LessonQuestions;
use CourseCaptain\Course\CoursePublisher;
use CourseCaptain\Course\CourseStructure;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Learner\NotesView;
use CourseCaptain\Learning\Notes;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Roles;
use CourseCaptain\Question\QuestionTypes;
use CourseCaptain\Storage\Database;

/**
 * Panels rendered through their render functions with real tables.
 *
 * @group R2-07
 */
final class AuthorProductivityTest extends SchemaTestCase {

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
	 * Module in the course.
	 *
	 * @var int
	 */
	private int $module;

	/**
	 * Lesson in the module.
	 *
	 * @var int
	 */
	private int $lesson;

	/**
	 * Course "Course" with module "Module A" and lesson "Lesson A".
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		$this->admin = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		PolicyService::flush();
		$this->course = $this->post( 'ccap_course', 0, 'Course' );
		$this->module = $this->post( 'ccap_module', 0, 'Module A' );
		$admin        = Actor::user( $this->admin );
		CourseStructure::current()->assign_module( $admin, $this->course, $this->module, 10 );
		$this->lesson = $this->post( 'ccap_lesson', $this->module, 'Lesson A' );
		ActivityService::current()->define( $admin, $this->lesson, 'lesson', array() );
		wp_set_current_user( $this->admin );
	}

	/**
	 * Cleanup.
	 */
	public function tear_down(): void {
		$_GET = array();
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Published post.
	 *
	 * @param string $type      Type.
	 * @param int    $parent_id Parent.
	 * @param string $title     Title.
	 * @return int
	 */
	private function post( string $type, int $parent_id, string $title ): int {
		return (int) wp_insert_post(
			array(
				'post_type'    => $type,
				'post_status'  => 'publish',
				'post_parent'  => $parent_id,
				'post_author'  => $this->admin,
				'post_title'   => $title,
				'post_content' => 'Text',
			)
		);
	}

	/**
	 * Output of a render function.
	 *
	 * @param callable $render Render function.
	 * @param int      $post   Post.
	 * @return string
	 */
	private static function render( callable $render, int $post ): string {
		ob_start();
		$render( get_post( $post ) );
		return (string) ob_get_clean();
	}

	/**
	 * D-1: after "Duplicate" or "Create course" from a template, the success
	 * message reaches the block editor (the classic notice is hidden there):
	 * it is handed to editor-notices.js, which shows it as an editor notice.
	 */
	public function test_d1_success_message_reaches_the_block_editor(): void {
		self::assertSame( '', EditorScreens::success_message() );
		$_GET = array( 'ccap_duplicated' => '1' );
		self::assertStringContainsString( 'duplicated as a draft', EditorScreens::success_message() );
		$_GET = array( 'ccap_template_created' => '1' );
		self::assertStringContainsString( 'created from the template', EditorScreens::success_message() );

		set_current_screen( 'ccap_course' );
		EditorScreens::editor_notices();
		$data = (string) wp_scripts()->get_data( 'ccap-editor-notices', 'data' );
		self::assertStringContainsString( '"success":"The course was created from the template as a draft.', $data );
		$script = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/editor-notices.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		self::assertStringContainsString( 'createSuccessNotice( cfg.success', $script );
		set_current_screen( 'front' );
	}

	/**
	 * D-2: the module titles of the course structure panel open the module
	 * editor (the lessons of the module panel already linked its lessons);
	 * without the edit right on the module the title stays plain text.
	 */
	public function test_d2_course_structure_links_the_modules(): void {
		$html = self::render( array( EditorScreens::class, 'render_structure' ), $this->course );
		self::assertStringContainsString( '<a href="' . esc_url( (string) get_edit_post_link( $this->module, 'raw' ) ) . '">Module A</a>', $html );

		$author = (int) self::factory()->user->create( array( 'role' => Roles::AUTHOR ) );
		wp_set_current_user( $author );
		PolicyService::flush();
		$foreign = self::render( array( EditorScreens::class, 'render_structure' ), $this->course );
		self::assertStringNotContainsString( '>Module A</a>', $foreign, 'no link without the edit right' );
	}

	/**
	 * D-3: the tools panel of a lesson links back to its module and course,
	 * the one of a module to its course (the way back to "Publish");
	 * only editable parents are linked.
	 */
	public function test_d3_tools_panel_links_back_to_module_and_course(): void {
		$tools = self::render( array( EditorScreens::class, 'render_tools' ), $this->lesson );
		self::assertStringContainsString( 'Edit module &quot;Module A&quot;', $tools );
		self::assertStringContainsString( 'Edit course &quot;Course&quot;', $tools );
		self::assertStringContainsString( esc_url( (string) get_edit_post_link( $this->course, 'raw' ) ), $tools );
		$module = self::render( array( EditorScreens::class, 'render_tools' ), $this->module );
		self::assertStringContainsString( 'Edit course &quot;Course&quot;', $module );
		self::assertStringNotContainsString( 'Edit module', $module );

		$subscriber = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber );
		self::assertSame( '', BuilderUi::parent_links( get_post( $this->lesson ) ), 'nothing without edit rights' );
	}
	/**
	 * D-4: deleting a note is permanent; "My notes" deleted with a single
	 * press of a button next to the result. Now the delete button sits behind
	 * "Delete this note" (a `details` element, as on the lesson page) and both
	 * places say that deleting cannot be undone (read with the button).
	 */
	public function test_d4_note_delete_is_one_deliberate_step_and_says_it_is_final(): void {
		$admin = Actor::user( $this->admin );
		CoursePublisher::current()->publish( $admin, $this->course );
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
		wp_set_current_user( $learner );
		PolicyService::flush();
		$note = Notes::current()->create( Actor::user( $learner ), $this->course, $this->lesson, 'Remember the milestones' );
		$uid  = (string) $note['uid'];

		$page = NotesView::page( Actor::user( $learner ) )['body'];
		self::assertMatchesRegularExpression( '#<details><summary>Delete this note</summary><p id="ccap-note-final-' . preg_quote( $uid, '#' ) . '">Deleting a note cannot be undone.</p><p><button type="submit" class="ccap-button" name="ccap_do" value="note_delete" aria-describedby="ccap-note-heading-' . preg_quote( $uid, '#' ) . ' ccap-note-final-' . preg_quote( $uid, '#' ) . '">Delete note</button></p></details>#', $page );

		$panel = NotesView::section( Actor::user( $learner ), $this->course, $this->lesson );
		self::assertStringContainsString( 'value="note_delete" aria-describedby="ccap-note-final-' . $uid . '">Delete note</button>', $panel );
		self::assertStringContainsString( '<p id="ccap-note-final-' . $uid . '" class="ccap-note-meta">Deleting a note cannot be undone.</p>', $panel );
		self::assertSame( 1, substr_count( $panel, 'id="ccap-note-final-' . $uid . '"' ), 'unique id' );
	}
	/**
	 * D-5: a quick question without a marked answer is saved as an
	 * incomplete draft; the message used the wording of the full editor
	 * ("Mark exactly one answer as correct") and did not say how to go on.
	 * It now names the way to complete it and the asterisk of the quick form.
	 */
	public function test_d5_incomplete_quick_question_says_how_to_recover(): void {
		$quiz = $this->post( 'ccap_lesson', $this->module, 'Quiz' );
		ActivityService::current()->define( Actor::user( $this->admin ), $quiz, 'quiz', array( 'source' => 'inline' ) );
		$html = LessonQuestions::html( get_post( $quiz ) );
		self::assertSame( 1, preg_match( '/name="ccap_lq_token" value="([^"]*)"/', $html, $token ) );
		self::assertSame( 1, preg_match( '/name="ccap_lq_rev" value="([^"]*)"/', $html, $rev ) );
		$messages = LessonQuestions::save(
			$quiz,
			array(
				LessonQuestions::NONCE => wp_create_nonce( LessonQuestions::nonce_action( $quiz ) ),
				'ccap_lq_rev'          => html_entity_decode( $rev[1] ),
				'ccap_lq_token'        => $token[1],
				'ccap_lq_new'          => array(
					'type'    => QuestionTypes::SINGLE,
					'text'    => 'Which statement is right?',
					'choices' => "Right\nWrong",
					'publish' => '1',
				),
			),
			$this->admin
		);
		self::assertCount( 1, $messages );
		self::assertStringContainsString( 'not complete yet', $messages[0] );
		self::assertStringContainsString( 'Open the question from the list "Questions of this lesson" to complete and publish it; in the quick form, start each correct answer with an asterisk (*).', $messages[0] );
	}
}
