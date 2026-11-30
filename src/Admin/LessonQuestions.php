<?php
/**
 * Questions of a lesson in the lesson editor (R2-04 "direct question creation").
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Admin;

use CourseCaptain\Activity\ActivityService;
use CourseCaptain\Cache\CacheStore;
use CourseCaptain\Cache\StructureCache;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Event\AuditLog;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Relations;
use CourseCaptain\Question\QuestionRepository;
use CourseCaptain\Question\QuestionTypes;
use CourseCaptain\Storage\Database;

defined( 'ABSPATH' ) || exit;

/**
 * The fixed questions of a quiz or flashcard lesson (`ccap_activity_question`,
 * read by {@see \CourseCaptain\Question\QuestionPresenter::inline_questions()})
 * could so far only be set by an import. This panel in the lesson editor
 * lists them (order by number fields plus keyboard move buttons, remove),
 * adds an existing question and creates a new one in place, without
 * leaving the editor: one form for the five quick types (one/several
 * correct answers, true or false, free text, flashcard); every other type
 * through the full question editor, which returns to the lesson.
 *
 * Rights: the lesson needs M-06 (`EDIT_COURSE_ITEM`), every linked
 * question M-07 (`EDIT_QUESTION`), creating needs `ccap_edit_courses`
 * (the question repository checks it). Every change is audited
 * (`lesson_questions_changed`, `question_saved`, `question_published`).
 * The block editor saves meta boxes again without reloading them: order
 * and removals of a stale form are not applied (list version), a created
 * question is not created twice (one-time token per form).
 */
final class LessonQuestions {

	public const BOX       = 'ccap-lesson-questions';
	public const NONCE     = 'ccap_lesson_questions_nonce';
	public const MAX_PICK  = 200;
	public const QUICK     = array( QuestionTypes::SINGLE, QuestionTypes::MULTI, QuestionTypes::TRUE_FALSE, QuestionTypes::OPEN_TEXT, QuestionTypes::FLASHCARD );
	private const TOKENS   = 'ccap_lq_tokens_';
	private const MAX_KEEP = 20;

	/**
	 * Nonce action of the panel.
	 *
	 * @param int $lesson_id Lesson.
	 * @return string
	 */
	public static function nonce_action( int $lesson_id ): string {
		return 'ccap_lesson_questions_' . $lesson_id;
	}

	/**
	 * Linked questions of a lesson in order, any status.
	 *
	 * @param int $lesson_id Lesson.
	 * @return list<array{question_id: int, sort_order: int, status: string, type: string, text: string}>
	 */
	public static function rows( int $lesson_id ): array {
		$db   = Database::current();
		$aq   = $db->table( 'ccap_activity_question' );
		$q    = $db->table( 'ccap_question' );
		$r    = $db->table( 'ccap_question_revision' );
		$rows = $db->rows( $db->prepare( "SELECT aq.question_id, aq.sort_order, q.status, r.question_type, r.question_text FROM `{$aq}` aq JOIN `{$q}` q ON q.id = aq.question_id JOIN `{$r}` r ON r.id = (SELECT id FROM `{$r}` WHERE question_id = q.id ORDER BY revision_no DESC LIMIT 1) WHERE aq.activity_id = %d ORDER BY aq.sort_order, aq.question_id", $lesson_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names.
		return array_map(
			static fn( array $row ): array => array(
				'question_id' => (int) $row['question_id'],
				'sort_order'  => (int) $row['sort_order'],
				'status'      => (string) $row['status'],
				'type'        => (string) $row['question_type'],
				'text'        => self::excerpt( (string) $row['question_text'] ),
			),
			$rows
		);
	}

	/**
	 * Attach a question to a lesson (last position unless given).
	 *
	 * @param Actor    $actor       Author.
	 * @param int      $lesson_id   Lesson.
	 * @param int      $question_id Question.
	 * @param int|null $sort_order  Position.
	 * @return void
	 * @throws CourseException 404 for unknown objects, 403 without rights.
	 */
	public static function attach( Actor $actor, int $lesson_id, int $question_id, ?int $sort_order = null ): void {
		self::authorize_lesson( $actor, $lesson_id );
		$db = Database::current();
		if ( null === $db->scalar( $db->prepare( 'SELECT id FROM `' . $db->table( 'ccap_question' ) . "` WHERE id = %d AND status <> 'archived'", $question_id ) ) ) {
			throw new CourseException( 'ccap_not_found', 'Unknown question.', 404 );
		}
		CourseException::unless_allowed( PolicyService::instance()->decide( $actor, PolicyService::EDIT_QUESTION, array( $question_id ) ), 'Not allowed to use this question.' );
		$aq   = $db->table( 'ccap_activity_question' );
		$sort = $sort_order ?? ( (int) $db->scalar( $db->prepare( "SELECT COALESCE(MAX(sort_order), 0) FROM `{$aq}` WHERE activity_id = %d", $lesson_id ) ) + 10 ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name.
		$db->execute( $db->prepare( "INSERT INTO `{$aq}` (activity_id, question_id, sort_order) VALUES (%d, %d, %d) ON DUPLICATE KEY UPDATE sort_order = VALUES(sort_order)", $lesson_id, $question_id, $sort ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name.
		self::changed( $actor, $lesson_id, array( 'added' => array( $question_id ) ) );
	}

	/**
	 * Change order and remove questions of a lesson.
	 *
	 * @param Actor          $actor     Author.
	 * @param int            $lesson_id Lesson.
	 * @param array<int,int> $order     Question → position (questions of the lesson only).
	 * @param array          $remove    Questions to unlink (the questions stay in the bank).
	 * @phpstan-param list<int> $remove
	 * @return void
	 * @throws CourseException 403 without rights, 422 for invalid positions.
	 */
	public static function update( Actor $actor, int $lesson_id, array $order, array $remove ): void {
		self::authorize_lesson( $actor, $lesson_id );
		$db      = Database::current();
		$aq      = $db->table( 'ccap_activity_question' );
		$current = array_column( self::rows( $lesson_id ), 'sort_order', 'question_id' );
		$changes = array();
		foreach ( $order as $question => $sort ) {
			if ( $sort < 0 || $sort > 999999999 ) {
				throw new CourseException( 'ccap_validation_failed', 'sort_order', 422 );
			}
			if ( isset( $current[ $question ] ) && (int) $current[ $question ] !== $sort && ! in_array( $question, $remove, true ) ) {
				$db->execute( $db->prepare( "UPDATE `{$aq}` SET sort_order = %d WHERE activity_id = %d AND question_id = %d", $sort, $lesson_id, $question ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name.
				$changes['order'][] = $question;
			}
		}
		foreach ( $remove as $question ) {
			if ( isset( $current[ $question ] ) ) {
				$db->execute( $db->prepare( "DELETE FROM `{$aq}` WHERE activity_id = %d AND question_id = %d", $lesson_id, $question ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name.
				$changes['removed'][] = $question;
			}
		}
		if ( array() !== $changes ) {
			self::changed( $actor, $lesson_id, $changes );
		}
	}

	/**
	 * Create a question from the quick form and link it to the lesson.
	 *
	 * @param Actor                $actor     Author.
	 * @param int                  $lesson_id Lesson.
	 * @param array<string, mixed> $input     `type`, `text`, `choices` (one per line, `*` marks correct ones), `tf` (true|false), `back` (model answer / back side), `publish`, `pool`.
	 * @return array{question: int, published: bool, errors: list<string>} Question 0 when the form was empty.
	 * @throws CourseException 403 without rights, 422 for an unknown type.
	 */
	public static function quick_create( Actor $actor, int $lesson_id, array $input ): array {
		$text = trim( wp_kses_post( (string) ( $input['text'] ?? '' ) ) );
		if ( '' === $text ) {
			return array(
				'question'  => 0,
				'published' => false,
				'errors'    => array(),
			);
		}
		self::authorize_lesson( $actor, $lesson_id );
		$type = sanitize_key( (string) ( $input['type'] ?? '' ) );
		if ( ! in_array( $type, self::QUICK, true ) ) {
			throw new CourseException( 'ccap_invalid_param', 'type', 422 );
		}
		$data   = self::quick_data( $type, $text, $input );
		$repo   = QuestionRepository::current();
		$db     = Database::current();
		$id     = $repo->create( $actor, $data );
		$latest = QuestionsScreen::latest_revision( $id );
		AuditLog::write(
			$db,
			$actor,
			'question_saved',
			'question',
			(string) $id,
			null,
			array(
				'revision_id' => $latest,
				'lesson_id'   => $lesson_id,
			)
		);
		$errors    = QuestionTypes::validate( $data );
		$published = false;
		if ( array() === $errors && ! empty( $input['publish'] ) ) {
			$revision  = $repo->publish( $actor, $id, $latest );
			$published = true;
			AuditLog::write( $db, $actor, 'question_published', 'question', (string) $id, null, array( 'revision_id' => $revision ) );
		}
		self::attach( $actor, $lesson_id, $id );
		$module = (int) wp_get_post_parent_id( $lesson_id );
		if ( ! empty( $input['pool'] ) && $module > 0 ) {
			$repo->add_to_pool( $actor, $module, $id );
			AuditLog::write( $db, $actor, 'question_pool_changed', 'question', (string) $id, null, array( 'module_id' => $module ) );
		}
		return array(
			'question'  => $id,
			'published' => $published,
			'errors'    => $errors,
		);
	}

	/**
	 * Revision data of the quick form.
	 *
	 * @param string               $type  Quick type.
	 * @param string               $text  Question text.
	 * @param array<string, mixed> $input Form input.
	 * @return array<string, mixed>
	 */
	public static function quick_data( string $type, string $text, array $input ): array {
		$data = array(
			'question_type' => $type,
			'question_text' => $text,
			'settings'      => array(),
			'answers'       => array(),
		);
		$back = trim( sanitize_textarea_field( (string) ( $input['back'] ?? '' ) ) );
		switch ( $type ) {
			case QuestionTypes::SINGLE:
			case QuestionTypes::MULTI:
				$lines   = preg_split( '/\R/u', (string) ( $input['choices'] ?? '' ) );
				$letters = range( 'A', 'Z' );
				foreach ( false === $lines ? array() : $lines as $line ) {
					$line    = trim( sanitize_text_field( $line ) );
					$correct = str_starts_with( $line, '*' );
					$line    = trim( ltrim( $line, '*' ) );
					$i       = count( $data['answers'] );
					if ( '' === $line || $i >= count( $letters ) ) {
						continue;
					}
					$data['answers'][] = array(
						'key'     => $letters[ $i ],
						'text'    => $line,
						'correct' => $correct,
						'sort'    => $i,
					);
				}
				break;
			case QuestionTypes::TRUE_FALSE:
				$true            = 'true' === (string) ( $input['tf'] ?? '' );
				$false           = 'false' === (string) ( $input['tf'] ?? '' );
				$data['answers'] = array(
					array(
						'key'     => 'T',
						'text'    => __( 'True', 'course-captain' ),
						'correct' => $true,
						'sort'    => 0,
					),
					array(
						'key'     => 'F',
						'text'    => __( 'False', 'course-captain' ),
						'correct' => $false,
						'sort'    => 1,
					),
				);
				break;
			case QuestionTypes::OPEN_TEXT:
				$data['answers'][] = array(
					'key'     => 'MODEL',
					'text'    => $back,
					'correct' => true,
					'sort'    => 0,
				);
				break;
			case QuestionTypes::FLASHCARD:
				$data['settings']['back'] = $back;
				break;
		}
		return $data;
	}

	/**
	 * Meta box.
	 *
	 * @param \WP_Post $post Lesson.
	 * @return void
	 */
	public static function render( \WP_Post $post ): void {
		echo self::html( $post ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped while building.
	}

	/**
	 * Panel HTML.
	 *
	 * @param \WP_Post $post Lesson.
	 * @return string
	 */
	public static function html( \WP_Post $post ): string {
		$lesson = (int) $post->ID;
		$rows   = self::rows( $lesson );
		$labels = QuestionForm::type_labels();
		$type   = ActivityService::definition( $lesson )['type'];
		$html   = wp_nonce_field( self::nonce_action( $lesson ), self::NONCE, true, false );
		$html  .= '<p class="description">' . esc_html__( 'Fixed questions of a quiz or flashcard lesson, in this order. A quiz that draws its questions from the module pool does not use this list.', 'course-captain' ) . '</p>';
		if ( '' !== $type && ! in_array( $type, array( 'quiz', 'flashcard' ), true ) ) {
			$html .= '<p><strong>' . esc_html__( 'This lesson is not a quiz or flashcard lesson: learners do not see these questions until you change the activity type.', 'course-captain' ) . '</strong></p>';
		}
		$html .= '<div data-ccap-reorder data-ccap-step="10">' . BuilderUi::status_region();
		$html .= '<table class="widefat striped"><caption class="screen-reader-text">' . esc_html__( 'Questions of this lesson', 'course-captain' ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Question', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Question type', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Status', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Position', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Remove', 'course-captain' ) . '</th></tr></thead><tbody>';
		if ( array() === $rows ) {
			$html .= '<tr><td colspan="5">' . esc_html__( 'No questions yet. Create one below or add one from the question bank.', 'course-captain' ) . '</td></tr>';
		}
		$back = (string) get_edit_post_link( $lesson, 'raw' );
		foreach ( $rows as $i => $row ) {
			$id    = 'ccap-lq-' . $row['question_id'];
			$edit  = add_query_arg(
				array(
					'page'     => QuestionsScreen::SLUG,
					'action'   => 'edit',
					'question' => $row['question_id'],
					'return'   => rawurlencode( $back ),
				),
				admin_url( 'admin.php' )
			);
			$state = QuestionsScreen::status_label( $row['status'] ) . ( 'published' === $row['status'] ? '' : ' – ' . __( 'learners do not see it yet', 'course-captain' ) );
			$html .= '<tr data-ccap-row data-ccap-title="' . esc_attr( $row['text'] ) . '"><th scope="row"><a href="' . esc_url( $edit ) . '">' . esc_html( $row['text'] ) . '</a><input type="hidden" name="ccap_lq[' . (int) $i . '][question_id]" value="' . (int) $row['question_id'] . '"></th>';
			$html .= '<td>' . esc_html( $labels[ $row['type'] ] ?? $row['type'] ) . '</td><td>' . esc_html( $state ) . '</td>';
			$html .= '<td><label class="screen-reader-text" for="' . esc_attr( $id ) . '-sort">' . esc_html( sprintf( /* translators: %s: title of the question or lesson */ __( 'Position of %s', 'course-captain' ), $row['text'] ) ) . '</label><input id="' . esc_attr( $id ) . '-sort" type="number" min="0" step="1" class="small-text" data-ccap-pos name="ccap_lq[' . (int) $i . '][sort_order]" value="' . (int) $row['sort_order'] . '"> ' . BuilderUi::move_buttons( $row['text'] ) . '</td>';
			$html .= '<td><label><input type="checkbox" name="ccap_lq[' . (int) $i . '][remove]" value="1"> ' . esc_html__( 'Remove from lesson', 'course-captain' ) . '<span class="screen-reader-text">: ' . esc_html( $row['text'] ) . '</span></label></td></tr>';
		}
		$html .= '</tbody></table></div>';
		$html .= '<input type="hidden" name="ccap_lq_rev" value="' . esc_attr( self::rev( $rows ) ) . '">';
		$html .= '<input type="hidden" name="ccap_lq_token" value="' . esc_attr( wp_generate_uuid4() ) . '">';
		$html .= self::pick_field( $lesson, array_column( $rows, 'question_id' ) );
		$html .= self::quick_fields( $lesson, $back );
		return $html;
	}

	/**
	 * "Add an existing question" select.
	 *
	 * @param int   $lesson_id Lesson.
	 * @param array $linked    Questions already linked.
	 * @phpstan-param list<int> $linked
	 * @return string
	 */
	private static function pick_field( int $lesson_id, array $linked ): string {
		$db     = Database::current();
		$q      = $db->table( 'ccap_question' );
		$r      = $db->table( 'ccap_question_revision' );
		$mq     = $db->table( 'ccap_module_question' );
		$module = (int) wp_get_post_parent_id( $lesson_id );
		// Questions of the lesson's module first, then the newest ones.
		$rows    = $db->rows( $db->prepare( "SELECT q.id, r.question_text, (SELECT COUNT(*) FROM `{$mq}` mq WHERE mq.question_id = q.id AND mq.module_id = %d) AS in_module FROM `{$q}` q JOIN `{$r}` r ON r.id = (SELECT id FROM `{$r}` WHERE question_id = q.id ORDER BY revision_no DESC LIMIT 1) WHERE q.status <> 'archived' ORDER BY in_module DESC, q.id DESC LIMIT 500", $module ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names.
		$actor   = Actor::user( get_current_user_id() );
		$options = '';
		$n       = 0;
		foreach ( $rows as $row ) {
			$id = (int) $row['id'];
			if ( in_array( $id, $linked, true ) || ! PolicyService::instance()->decide( $actor, PolicyService::EDIT_QUESTION, array( $id ) )->allowed ) {
				continue;
			}
			$options .= '<option value="' . $id . '">' . esc_html( self::excerpt( (string) $row['question_text'] ) . ( (int) $row['in_module'] > 0 ? ' – ' . __( 'in this module', 'course-captain' ) : '' ) ) . '</option>';
			if ( ++$n >= self::MAX_PICK ) {
				break;
			}
		}
		if ( '' === $options ) {
			return '';
		}
		return '<p><label for="ccap-lq-add">' . esc_html__( 'Add an existing question', 'course-captain' ) . '</label><br><select id="ccap-lq-add" name="ccap_lq_add"><option value="0">' . esc_html__( '— none —', 'course-captain' ) . '</option>' . $options . '</select></p>';
	}

	/**
	 * Quick form "Create a question here".
	 *
	 * @param int    $lesson_id Lesson.
	 * @param string $back      Edit link of the lesson.
	 * @return string
	 */
	private static function quick_fields( int $lesson_id, string $back ): string {
		$labels = QuestionForm::type_labels();
		$html   = '<fieldset class="ccap-lq-new"><legend><strong>' . esc_html__( 'Create a new question for this lesson', 'course-captain' ) . '</strong></legend>';
		$html  .= '<p class="description" id="ccap-lq-new-help">' . esc_html__( 'The question is created when you save the lesson and is added at the end of the list. Leave the question text empty to create nothing.', 'course-captain' ) . '</p>';
		$html  .= '<p><label for="ccap-lq-new-type">' . esc_html__( 'Question type', 'course-captain' ) . '</label><br><select id="ccap-lq-new-type" name="ccap_lq_new[type]">';
		foreach ( self::QUICK as $type ) {
			$html .= '<option value="' . esc_attr( $type ) . '">' . esc_html( $labels[ $type ] ) . '</option>';
		}
		$html .= '</select></p>';
		$html .= '<p><label for="ccap-lq-new-text">' . esc_html__( 'Question text', 'course-captain' ) . '</label><textarea id="ccap-lq-new-text" name="ccap_lq_new[text]" rows="3" class="widefat" aria-describedby="ccap-lq-new-help"></textarea></p>';
		$html .= '<p><label for="ccap-lq-new-choices">' . esc_html__( 'Answers (for one or several correct answers)', 'course-captain' ) . '</label><textarea id="ccap-lq-new-choices" name="ccap_lq_new[choices]" rows="4" class="widefat" aria-describedby="ccap-lq-new-choices-help"></textarea><span id="ccap-lq-new-choices-help" class="description">' . esc_html__( 'One answer per line. Start each correct answer with an asterisk (*).', 'course-captain' ) . '</span></p>';
		$html .= '<p><label for="ccap-lq-new-tf">' . esc_html__( 'Correct answer (for true or false)', 'course-captain' ) . '</label><br><select id="ccap-lq-new-tf" name="ccap_lq_new[tf]"><option value="">' . esc_html__( '— choose —', 'course-captain' ) . '</option><option value="true">' . esc_html__( 'True', 'course-captain' ) . '</option><option value="false">' . esc_html__( 'False', 'course-captain' ) . '</option></select></p>';
		$html .= '<p><label for="ccap-lq-new-back">' . esc_html__( 'Model answer (free text) or back side (flashcard)', 'course-captain' ) . '</label><textarea id="ccap-lq-new-back" name="ccap_lq_new[back]" rows="2" class="widefat"></textarea></p>';
		$html .= '<p><label><input type="checkbox" name="ccap_lq_new[publish]" value="1" checked> ' . esc_html__( 'Publish the question right away if it is complete', 'course-captain' ) . '</label></p>';
		$html .= '<p><label><input type="checkbox" name="ccap_lq_new[pool]" value="1"> ' . esc_html__( 'Also add it to the question pool of the module (practice and exams)', 'course-captain' ) . '</label></p>';
		$full  = add_query_arg(
			array(
				'page'   => QuestionsScreen::SLUG,
				'action' => 'new',
				'lesson' => $lesson_id,
				'module' => (int) wp_get_post_parent_id( $lesson_id ),
				'return' => rawurlencode( $back ),
			),
			admin_url( 'admin.php' )
		);
		$html .= '<p><a href="' . esc_url( $full ) . '">' . esc_html__( 'Other question types, image or feedback: open the full question editor', 'course-captain' ) . '</a></p>';
		return $html . '</fieldset>';
	}

	/**
	 * Save the panel (from `save_post_ccap_lesson`).
	 *
	 * @param int                  $lesson_id Lesson.
	 * @param array<string, mixed> $post      Unslashed POST data.
	 * @param int                  $user_id   Current user.
	 * @return list<string> Messages for the author (empty = nothing to report).
	 */
	public static function save( int $lesson_id, array $post, int $user_id ): array {
		if ( ! isset( $post[ self::NONCE ] ) || ! wp_verify_nonce( (string) $post[ self::NONCE ], self::nonce_action( $lesson_id ) ) ) {
			return array();
		}
		$actor    = Actor::user( $user_id );
		$messages = array();
		try {
			$posted_rev = (string) ( $post['ccap_lq_rev'] ?? '' );
			$order      = array();
			$remove     = array();
			foreach ( (array) ( $post['ccap_lq'] ?? array() ) as $row ) {
				$row      = (array) $row;
				$question = absint( $row['question_id'] ?? 0 );
				if ( $question <= 0 ) {
					continue;
				}
				if ( ! empty( $row['remove'] ) ) {
					$remove[] = $question;
				}
				$sort = (string) ( $row['sort_order'] ?? '' );
				if ( 1 !== preg_match( '/^\d{1,9}$/', $sort ) ) {
					$messages[] = __( 'Positions must be whole numbers. The order of the questions was not changed.', 'course-captain' );
					$order      = array();
					$remove     = array();
					break;
				}
				$order[ $question ] = (int) $sort;
			}
			if ( ( array() !== $order || array() !== $remove ) && ! hash_equals( self::rev( self::rows( $lesson_id ) ), $posted_rev ) ) {
				$messages[] = __( 'The question list of this lesson was changed by an earlier save. Order and removals were not saved; reload the page to change them.', 'course-captain' );
			} elseif ( array() !== $order || array() !== $remove ) {
				self::update( $actor, $lesson_id, $order, $remove );
			}
			$add = absint( $post['ccap_lq_add'] ?? 0 );
			if ( $add > 0 ) {
				self::attach( $actor, $lesson_id, $add );
			}
			$new = (array) ( $post['ccap_lq_new'] ?? array() );
			if ( '' !== trim( (string) ( $new['text'] ?? '' ) ) && self::claim_token( $user_id, (string) ( $post['ccap_lq_token'] ?? '' ) ) ) {
				$created = self::quick_create( $actor, $lesson_id, $new );
				if ( array() !== $created['errors'] ) {
					// R2-07 D-5: say how to recover (the quick form cannot change a created question).
					$messages[] = __( 'The new question was saved as a draft and added to the lesson, but it is not complete yet:', 'course-captain' ) . ' ' . implode( ' ', QuestionForm::messages( $created['errors'] ) ) . ' ' . __( 'Open the question from the list "Questions of this lesson" to complete and publish it; in the quick form, start each correct answer with an asterisk (*).', 'course-captain' );
				}
			}
		} catch ( CourseException $e ) {
			/* translators: %s: error details */
			$messages[] = sprintf( __( 'Questions of the lesson not saved: %s', 'course-captain' ), $e->getMessage() );
		}
		return $messages;
	}

	/**
	 * One-time token of a quick form (a re-sent stale form creates nothing).
	 *
	 * @param int    $user_id User.
	 * @param string $token   Token.
	 * @return bool Whether the token was fresh.
	 */
	private static function claim_token( int $user_id, string $token ): bool {
		if ( 1 !== preg_match( '/^[0-9a-f-]{36}$/', $token ) ) {
			return false;
		}
		$used = get_transient( self::TOKENS . $user_id );
		$used = is_array( $used ) ? $used : array();
		if ( in_array( $token, $used, true ) ) {
			return false;
		}
		$used[] = $token;
		set_transient( self::TOKENS . $user_id, array_slice( $used, -self::MAX_KEEP ), DAY_IN_SECONDS );
		return true;
	}

	/**
	 * Version of the list (question IDs and positions).
	 *
	 * @param list<array{question_id: int, sort_order: int}> $rows Rows of {@see rows()}.
	 * @return string
	 */
	private static function rev( array $rows ): string {
		return BuilderUi::rev( array_map( static fn( array $r ): array => array( $r['question_id'], $r['sort_order'] ), $rows ) );
	}

	/**
	 * Edit right on the lesson (M-06), 404 for other post types.
	 *
	 * @param Actor $actor     Author.
	 * @param int   $lesson_id Lesson.
	 * @return void
	 * @throws CourseException 404/403.
	 */
	private static function authorize_lesson( Actor $actor, int $lesson_id ): void {
		if ( null === ( new Relations( Database::current() ) )->post( $lesson_id, Relations::LESSON_TYPE ) ) {
			throw new CourseException( 'ccap_not_found', 'Unknown lesson.', 404 );
		}
		CourseException::unless_allowed( PolicyService::instance()->decide( $actor, PolicyService::EDIT_COURSE_ITEM, array( $lesson_id, 'lesson' ) ), 'Not allowed to edit this lesson.' );
	}

	/**
	 * Caches and audit after a change.
	 *
	 * @param Actor                $actor     Author.
	 * @param int                  $lesson_id Lesson.
	 * @param array<string, mixed> $context   Change.
	 * @return void
	 */
	private static function changed( Actor $actor, int $lesson_id, array $context ): void {
		CacheStore::bump_content();
		StructureCache::invalidate();
		AuditLog::write( Database::current(), $actor, 'lesson_questions_changed', 'lesson', (string) $lesson_id, null, $context );
	}

	/**
	 * Short plain text of a question.
	 *
	 * @param string $text Question text (HTML).
	 * @return string
	 */
	public static function excerpt( string $text ): string {
		$plain = mb_substr( trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) ), 0, 90 );
		return '' === $plain ? __( '(no text)', 'course-captain' ) : $plain;
	}
}
