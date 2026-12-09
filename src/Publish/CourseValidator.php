<?php
/**
 * Course publish validator (R0-22 §1, ValidationReport §1.2).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Publish;

use CourseCaptain\Activity\ActivityRegistry;
use CourseCaptain\Activity\ActivityService;
use CourseCaptain\Course\CoursePublisher;
use CourseCaptain\Course\CourseStructure;
use CourseCaptain\Course\ObjectIdentity;
use CourseCaptain\Exam\ExamRules;
use CourseCaptain\Policy\Relations;
use CourseCaptain\Question\QuestionRepository;
use CourseCaptain\Question\QuestionTypes;
use CourseCaptain\Settings\EffectiveSettings;
use CourseCaptain\Settings\Settings;
use CourseCaptain\Storage\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Deterministic, server-side rules with stable codes `VAL-nnn`; the
 * candidate is the live draft structure. Blockers prevent publishing
 * (no override); warnings need an acknowledgement per fingerprint; notices
 * are informational. An exception inside a rule is the blocker `VAL-000`.
 * Messages name object, problem and next step without internal IDs.
 */
final class CourseValidator {

	public const VERSION = '1.0.0';

	/**
	 * Mapping of question type validation codes to catalog codes.
	 *
	 * @var array<string, string>
	 */
	private const QUESTION_CODES = array(
		'text_missing'         => 'VAL-040',
		'at_least_one_correct' => 'VAL-044',
		'answers_count'        => 'VAL-045',
		'answer_key_invalid'   => 'VAL-045',
		'true_false_shape'     => 'VAL-053',
		'model_answer'         => 'VAL-054',
		'back_missing'         => 'VAL-055',
		'scoring_not_allowed'  => 'VAL-056',
		'target_invalid'       => 'VAL-063',
		'tolerance_invalid'    => 'VAL-063',
		'pairs_count'          => 'VAL-066',
		'pairs_duplicate'      => 'VAL-066',
		'items_count'          => 'VAL-067',
		'items_duplicate'      => 'VAL-067',
		'gaps_invalid'         => 'VAL-068',
		'gap_answers'          => 'VAL-068',
	);

	/**
	 * Issues of the run.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $issues = array();

	/**
	 * Validate a course candidate.
	 *
	 * @param int    $course_id    Course.
	 * @param string $context      live|manual|submit|publish|import_dry_run|health.
	 * @param array  $acknowledged Acknowledged warning fingerprints.
	 * @phpstan-param list<string> $acknowledged
	 * @return array{course_uid: string, context: string, candidate_hash: string, validated_at: string, validator_version: string, summary: array{blocker: int, warning: int, notice: int, acknowledged: int}, issues: list<array<string, mixed>>}
	 */
	public static function validate( int $course_id, string $context = 'manual', array $acknowledged = array() ): array {
		$self = new self();
		$db   = Database::current();
		$post = get_post( $course_id );
		$uid  = $post instanceof \WP_Post ? ( new ObjectIdentity( $db ) )->ensure( $post ) : '';
		$hash = '';
		foreach ( array( 'course', 'structure', 'questions', 'exams', 'prerequisites', 'media', 'rights', 'certificates', 'accessibility' ) as $group ) {
			try {
				switch ( $group ) {
					case 'course':
						$self->course( $course_id, $post );
						break;
					case 'structure':
						$self->structure( $course_id );
						break;
					case 'questions':
						$self->questions( $course_id );
						break;
					case 'exams':
						$self->exams( $course_id );
						break;
					case 'prerequisites':
						$self->prerequisites( $course_id );
						break;
					case 'media':
						$self->alt_texts( $course_id, $post instanceof \WP_Post ? $post : null );
						break;
					case 'rights':
						$self->rights( $course_id );
						break;
					case 'certificates':
						$self->certificates( $course_id );
						break;
					case 'accessibility':
						$self->subtitle_files( $course_id );
						$self->option_texts( $course_id );
						break;
				}
			} catch ( \Throwable $e ) {
				$self->add( 'VAL-000', 'blocker', 'course', $course_id, (string) ( $post->post_title ?? '' ), 'cc.val.internal', array( 'group' => $group ), __( 'The check could not run completely. Please try again or contact support.', 'course-captain' ) );
			}
		}
		try {
			$hash = 'sha256:' . hash( 'sha256', (string) wp_json_encode( CoursePublisher::current()->build_structure( $course_id ) ) );
			$live = CoursePublisher::current()->current_revision( $course_id );
			if ( null !== $live && $hash === $live['structure_hash'] ) {
				$self->add( 'VAL-008', 'notice', 'course', $course_id, (string) ( $post->post_title ?? '' ), 'cc.val.course.unchanged', array(), __( 'Nothing changed since the published revision.', 'course-captain' ) );
			}
		} catch ( \Throwable $e ) {
			$hash = 'sha256:' . str_repeat( '0', 64 );
		}
		$summary = array(
			'blocker'      => 0,
			'warning'      => 0,
			'notice'       => 0,
			'acknowledged' => 0,
		);
		foreach ( $self->issues as $i => $issue ) {
			if ( 'blocker' === $issue['severity'] ) {
				++$summary['blocker'];
			} elseif ( 'warning' === $issue['severity'] ) {
				++$summary['warning'];
			} else {
				++$summary['notice'];
			}
			if ( 'warning' === $issue['severity'] && in_array( $issue['fingerprint'], $acknowledged, true ) ) {
				$self->issues[ $i ]['acknowledged'] = true;
				++$summary['acknowledged'];
			}
		}
		return array(
			'course_uid'        => $uid,
			'context'           => $context,
			'candidate_hash'    => $hash,
			'validated_at'      => gmdate( 'c' ),
			'validator_version' => self::VERSION,
			'summary'           => $summary,
			'issues'            => $self->issues,
		);
	}

	/**
	 * Whether a report allows publishing (no blockers, all warnings acknowledged).
	 *
	 * @param array<string, mixed> $report Report.
	 * @return bool
	 */
	public static function publishable( array $report ): bool {
		return 0 === $report['summary']['blocker'] && $report['summary']['warning'] === $report['summary']['acknowledged'];
	}

	/**
	 * VAL-001…VAL-006.
	 *
	 * @param int           $course_id Course.
	 * @param \WP_Post|null $post      Post.
	 * @return void
	 */
	private function course( int $course_id, ?\WP_Post $post ): void {
		$title = null === $post ? '' : $post->post_title;
		if ( '' === trim( $title ) ) {
			$this->add( 'VAL-001', 'blocker', 'course', $course_id, $title, 'cc.val.course.title', array(), __( 'The course has no title. Enter a title.', 'course-captain' ), 'post_title' );
		}
		$language = CourseStructure::course_language( $course_id );
		if ( 1 !== preg_match( '/^[a-z]{2,3}(-[A-Za-z0-9]{2,8})*$/', $language ) ) {
			$this->add( 'VAL-002', 'blocker', 'course', $course_id, $title, 'cc.val.course.language', array( 'language' => $language ), __( 'The course language is missing or invalid. Choose a language.', 'course-captain' ), 'language' );
		}
		if ( array() === CourseStructure::current()->modules( $course_id ) ) {
			$this->add( 'VAL-003', 'blocker', 'course', $course_id, $title, 'cc.val.course.no_modules', array(), __( 'The course has no modules. Add at least one module.', 'course-captain' ) );
		}
		if ( null !== $post && '' === trim( wp_strip_all_tags( $post->post_excerpt . $post->post_content ) ) ) {
			$this->add( 'VAL-006', 'notice', 'course', $course_id, $title, 'cc.val.course.description', array(), __( 'The course has no description. A short description helps learners.', 'course-captain' ), 'post_content' );
		}
	}

	/**
	 * VAL-004, VAL-020…VAL-033.
	 *
	 * @param int $course_id Course.
	 * @return void
	 */
	private function structure( int $course_id ): void {
		$structure = CourseStructure::current();
		$registry  = ActivityRegistry::instance();
		$required  = 0;
		$exams     = 0;
		foreach ( $structure->modules( $course_id ) as $link ) {
			$module = get_post( $link['module_id'] );
			if ( ! $module instanceof \WP_Post ) {
				continue;
			}
			$lessons = array_values( array_filter( $structure->lessons( $link['module_id'] ), static fn( \WP_Post $l ): bool => 'publish' === $l->post_status ) );
			$pool    = QuestionRepository::current()->pool( $link['module_id'], true );
			if ( '' === trim( $module->post_title ) ) {
				$this->add( 'VAL-021', 'blocker', 'module', (int) $module->ID, '', 'cc.val.module.title', array(), __( 'A module has no title. Enter a title.', 'course-captain' ), 'post_title' );
			}
			if ( array() === $lessons && array() === $pool ) {
				$this->add( 'VAL-020', 'blocker', 'module', (int) $module->ID, $module->post_title, 'cc.val.module.empty', array(), __( 'This module has no lessons and no questions. Add content or remove the module.', 'course-captain' ) );
			}
			$titles = array();
			foreach ( $lessons as $lesson ) {
				$definition = ActivityService::definition( (int) $lesson->ID );
				$type       = $definition['type'];
				if ( $link['required'] ) {
					++$required;
					$exams += 'exam' === $type ? 1 : 0;
				}
				$key = mb_strtolower( trim( $lesson->post_title ) );
				if ( isset( $titles[ $key ] ) ) {
					$this->add( 'VAL-033', 'notice', 'lesson', (int) $lesson->ID, $lesson->post_title, 'cc.val.lesson.duplicate_title', array(), __( 'Two lessons in this module have the same title.', 'course-captain' ), 'post_title' );
				}
				$titles[ $key ] = true;
				if ( '' === $type ) {
					$this->add( 'VAL-023', 'blocker', 'lesson', (int) $lesson->ID, $lesson->post_title, 'cc.val.lesson.no_activity', array(), __( 'This lesson has no activity type. Choose a type in the lesson editor.', 'course-captain' ), 'activity_type' );
					continue;
				}
				if ( null === $registry->get( $type ) ) {
					$this->add( 'VAL-024', 'blocker', 'activity', (int) $lesson->ID, $lesson->post_title, 'cc.val.activity.provider', array( 'type' => $type ), __( 'The activity type of this lesson is not available. Choose another type or activate the extension.', 'course-captain' ), 'activity_type' );
					continue;
				}
				// SET-CC-24: activities of a switched-off module are ignored by the check.
				if ( ! \CourseCaptain\Settings\Modules::activity_enabled( $type ) ) {
					continue;
				}
				$errors = $registry->validate_settings( $type, $definition['settings'] );
				if ( array() !== $errors ) {
					$this->add( 'VAL-025', 'blocker', 'activity', (int) $lesson->ID, $lesson->post_title, 'cc.val.activity.settings', array( 'errors' => implode( ',', $errors ) ), __( 'The activity settings of this lesson are invalid. Correct them in the lesson editor.', 'course-captain' ), 'settings' );
				}
				$placeholder = ! empty( $definition['settings']['placeholder'] );
				if ( 'lesson' === $type && '' === trim( wp_strip_all_tags( $lesson->post_content ) ) ) {
					$this->add( 'VAL-026', 'blocker', 'activity', (int) $lesson->ID, $lesson->post_title, 'cc.val.lesson.empty', array(), __( 'This lesson has no content. Write the lesson text.', 'course-captain' ), 'post_content' );
				}
				if ( 'video' === $type && ! $placeholder && '' === (string) ( $definition['settings']['url'] ?? '' ) && array() === \CourseCaptain\Activity\MediaLibrary::current()->media_of( 'lesson', (int) $lesson->ID ) ) {
					$this->add( 'VAL-027', 'blocker', 'activity', (int) $lesson->ID, $lesson->post_title, 'cc.val.video.source', array(), __( 'This video lesson has no video. Add a video file or address.', 'course-captain' ), 'settings.url' );
				}
				// SET-CC-18 (A11Y-090): a video without transcript is reported; with `display.require_transcripts` it blocks.
				if ( 'video' === $type && ! $placeholder && '' === trim( (string) ( $definition['settings']['transcript'] ?? '' ) ) && '' === (string) ( $definition['settings']['transcript_url'] ?? '' ) ) {
					$this->add( 'VAL-144', true === Settings::get( 'display.require_transcripts' ) ? 'blocker' : 'notice', 'activity', (int) $lesson->ID, $lesson->post_title, 'cc.val.video.transcript', array(), __( 'This video lesson has no transcript. Enter the transcript as text or link in the lesson settings.', 'course-captain' ), 'settings.transcript' );
				}
				if ( 'video' === $type && ! $placeholder ) {
					$this->captions( $lesson, $definition['settings'] );
				}
				if ( 'video' === $type && $placeholder ) {
					$this->add( 'VAL-027', 'notice', 'activity', (int) $lesson->ID, $lesson->post_title, 'cc.val.video.placeholder', array(), __( 'This video lesson is a placeholder and does not count for completion.', 'course-captain' ), 'settings.placeholder' );
				}
				if ( 'quiz' === $type && \CourseCaptain\Question\QuizPool::SOURCE === ( $definition['settings']['source'] ?? '' ) ) {
					// UI-F5: drawn from the module pool; the pool must hold deliverable questions (R0-22 VAL-029).
					$eligible = count( \CourseCaptain\Question\QuizPool::current()->eligible( (int) $lesson->ID, true ) );
					$wanted   = \CourseCaptain\Question\QuizPool::count_setting( $definition['settings'] );
					if ( 0 === $eligible ) {
						$this->add( 'VAL-029', 'blocker', 'activity', (int) $lesson->ID, $lesson->post_title, 'cc.val.quiz.pool_empty', array(), __( 'This quiz draws its questions from the module pool, but the pool of its module has no questions that can be delivered. Add published questions to the module pool.', 'course-captain' ), 'settings.source' );
					} elseif ( $eligible < $wanted ) {
						$this->add(
							'VAL-029',
							'notice',
							'activity',
							(int) $lesson->ID,
							$lesson->post_title,
							'cc.val.quiz.pool_small',
							array(
								'available' => $eligible,
								'count'     => $wanted,
							),
							sprintf(
								/* translators: 1: questions in the module pool, 2: questions per attempt */
								_n( 'The module pool has only %1$s question for this quiz; each attempt asks for %2$s. Learners get all available questions.', 'The module pool has only %1$s questions for this quiz; each attempt asks for %2$s. Learners get all available questions.', $eligible, 'course-captain' ),
								number_format_i18n( $eligible ),
								number_format_i18n( $wanted )
							),
							'settings.count'
						);
					}
				} elseif ( 'quiz' === $type && array() === \CourseCaptain\Question\QuestionPresenter::current()->inline_questions( (int) $lesson->ID ) ) {
					$this->add( 'VAL-029', 'blocker', 'activity', (int) $lesson->ID, $lesson->post_title, 'cc.val.quiz.empty', array(), __( 'This quiz has no questions. Add questions to the quiz.', 'course-captain' ) );
				}
			}
		}
		if ( 0 === $required && array() !== $structure->modules( $course_id ) ) {
			$this->add( 'VAL-004', 'warning', 'course', $course_id, (string) get_the_title( $course_id ), 'cc.val.course.no_required', array(), __( 'The course has no required activity, so it can never be completed.', 'course-captain' ) );
		}
		// SET-CC-P1 (R0-27 SET-050): `learning.course_completion_default` = `required_modules_and_exam` needs a required exam activity.
		$rule = EffectiveSettings::resolve( 'learning.course_completion_default', array( 'course' => EffectiveSettings::course_overrides( $course_id ) ) )['value'];
		if ( 'required_modules_and_exam' === $rule && 0 === $exams && array() !== $structure->modules( $course_id ) ) {
			$this->add( 'VAL-013', 'blocker', 'course', $course_id, (string) get_the_title( $course_id ), 'cc.val.course.exam_required', array(), __( 'This course is only completed with an exam, but no required module contains an exam. Add an exam lesson to a required module or change the completion rule.', 'course-captain' ) );
		}
	}

	/**
	 * VAL-040…VAL-058 for every question reachable through the course pools.
	 *
	 * @param int $course_id Course.
	 * @return void
	 */
	private function questions( int $course_id ): void {
		$db   = Database::current();
		$repo = QuestionRepository::current();
		$seen = array();
		foreach ( CourseStructure::current()->modules( $course_id ) as $link ) {
			// All pool rows, also unpublished ones (VAL-058); delivery uses only published ones.
			$all = array_map( 'intval', $db->wpdb()->get_col( $db->prepare( 'SELECT question_id FROM `' . $db->table( 'ccap_module_question' ) . '` WHERE module_id = %d ORDER BY question_id', $link['module_id'] ) ) );
			foreach ( $all as $question ) {
				if ( isset( $seen[ $question ] ) ) {
					continue;
				}
				$seen[ $question ] = true;
				$row               = (array) $db->row( $db->prepare( 'SELECT status, current_revision_id FROM `' . $db->table( 'ccap_question' ) . '` WHERE id = %d', $question ) );
				$revision          = (array) $repo->revision( (int) ( $row['current_revision_id'] ?? 0 ) );
				$title             = mb_substr( wp_strip_all_tags( (string) ( $revision['question_text'] ?? '' ) ), 0, 60 );
				if ( QuestionTypes::FLASHCARD === ( $revision['question_type'] ?? '' ) && ! \CourseCaptain\Settings\Modules::enabled( \CourseCaptain\Settings\Modules::FLASHCARDS ) ) {
					continue;
				}
				if ( 'published' !== ( $row['status'] ?? '' ) ) {
					$this->add( 'VAL-058', 'warning', 'question', $question, $title, 'cc.val.question.unpublished', array(), __( 'A question in the pool has no published revision and will not be delivered.', 'course-captain' ) );
					continue;
				}
				foreach ( QuestionTypes::validate( $revision ) as $error ) {
					$code = self::QUESTION_CODES[ $error ] ?? 'VAL-041';
					if ( 'exactly_one_correct' === $error ) {
						$correct = count( array_filter( (array) $revision['answers'], static fn( $a ): bool => is_array( $a ) && ! empty( $a['correct'] ) ) );
						$code    = 0 === $correct ? 'VAL-042' : 'VAL-043';
					}
					$this->add( $code, 'blocker', 'question', $question, $title, 'cc.val.question.' . $error, array(), __( 'This question is incomplete or contradictory. Correct it in the question editor.', 'course-captain' ) );
				}
				$keys  = array();
				$texts = array();
				foreach ( (array) ( $revision['answers'] ?? array() ) as $answer ) {
					$answer = (array) $answer;
					$key    = (string) ( $answer['key'] ?? '' );
					if ( isset( $keys[ $key ] ) ) {
						$this->add( 'VAL-049', 'blocker', 'question', $question, $title, 'cc.val.option.duplicate_key', array( 'key' => $key ), __( 'Two options of this question have the same key.', 'course-captain' ) );
					}
					$keys[ $key ] = true;
					$norm         = mb_strtolower( (string) preg_replace( '/\s+/u', ' ', trim( wp_strip_all_tags( (string) ( $answer['text'] ?? '' ) ) ) ) );
					if ( '' !== $norm && isset( $texts[ $norm ] ) ) {
						$correct  = ! empty( $answer['correct'] );
						$conflict = $correct !== $texts[ $norm ];
						$this->add( $conflict ? 'VAL-047' : 'VAL-048', $conflict ? 'blocker' : 'warning', 'question', $question, $title, 'cc.val.option.duplicate_text', array(), $conflict ? __( 'Two options have the same text, one right and one wrong.', 'course-captain' ) : __( 'Two options of this question have the same text.', 'course-captain' ) );
					}
					$texts[ $norm ] = ! empty( $answer['correct'] );
				}
				if ( QuestionTypes::MULTI === ( $revision['question_type'] ?? '' ) && array() !== $texts && ! in_array( false, $texts, true ) ) {
					$this->add( 'VAL-052', 'warning', 'question', $question, $title, 'cc.val.multi.all_correct', array(), __( 'All options of this multiple-choice question are correct.', 'course-captain' ) );
				}
			}
		}
	}

	/**
	 * VAL-073…VAL-090 for the exam rules and variants of the course.
	 *
	 * @param int $course_id Course.
	 * @return void
	 */
	private function exams( int $course_id ): void {
		$db        = Database::current();
		$relations = new Relations( $db );
		$rules     = ExamRules::current();
		$ids       = $db->wpdb()->get_col( $db->prepare( 'SELECT id FROM `' . $db->table( 'ccap_exam_rule' ) . "` WHERE course_id = %d AND status IN ('draft', 'published')", $course_id ) );
		foreach ( $ids as $id ) {
			$rule   = (array) $rules->get( (int) $id );
			$title  = (string) $rule['version'];
			$errors = ExamRules::validate_passing_rule( $rule['passing_rule'] );
			if ( array( 'passing_rule_part' ) === $errors ) {
				$this->add( 'VAL-075', 'blocker', 'exam_rule', (int) $id, $title, 'cc.val.exam.part', array(), __( 'A part of the pass rule is invalid. Each part needs at least one module and a pass mark between 0 and 100 %.', 'course-captain' ), 'passing_rule.parts' );
			} elseif ( array() !== $errors ) {
				$this->add( null === $rule['passing_rule'] ? 'VAL-073' : 'VAL-074', 'blocker', 'exam_rule', (int) $id, $title, 'cc.val.exam.passing_rule', array(), __( 'The pass mark of this exam is missing or invalid. Set a pass mark between 0 and 100 %.', 'course-captain' ), 'passing_rule.min_ratio' );
			} else {
				$this->exam_parts( (int) $id, $title, (array) $rule['passing_rule'], array_values( array_map( static fn( array $b ): int => (int) $b['module_id'], (array) $rule['blueprints'] ) ) );
			}
			$limit = $rule['time_limit_seconds'];
			if ( null !== $limit && ( (int) $limit <= 0 || (int) $limit > 86400 ) ) {
				$this->add( 'VAL-079', 'blocker', 'exam_rule', (int) $id, $title, 'cc.val.exam.time_limit', array(), __( 'The time limit must be between 1 second and 24 hours.', 'course-captain' ), 'time_limit_seconds' );
			}
			foreach ( array( 'grace_seconds', 'late_tolerance_seconds' ) as $field ) {
				$value = (int) ( $rule['settings'][ $field ] ?? 0 );
				if ( $value < 0 || $value > 600 ) {
					$this->add( 'VAL-082', 'blocker', 'exam_rule', (int) $id, $title, 'cc.val.exam.grace', array( 'field' => $field ), __( 'Grace and tolerance times must be between 0 and 600 seconds.', 'course-captain' ), 'settings.' . $field );
				}
			}
			foreach ( (array) $rule['blueprints'] as $blueprint ) {
				$module = (int) $blueprint['module_id'];
				$count  = (int) $blueprint['question_count'];
				if ( ! in_array( $course_id, $relations->courses_of_module( $module ), true ) ) {
					$this->add( 'VAL-083', 'blocker', 'blueprint', $module, (string) get_the_title( $module ), 'cc.val.blueprint.module', array(), __( 'The exam draws from a module that is not part of this course.', 'course-captain' ) );
					continue;
				}
				if ( $count < 1 ) {
					$this->add( 'VAL-084', 'blocker', 'blueprint', $module, (string) get_the_title( $module ), 'cc.val.blueprint.count', array(), __( 'The exam must draw at least one question from each module.', 'course-captain' ) );
				}
				// D2 (B-03): flashcards are never drawn into an exam, so only scorable questions count.
				$available = count( QuestionRepository::current()->pool_revisions( $module, true, true ) );
				$cards     = count( QuestionRepository::current()->pool_revisions( $module, false, true ) ) - $available;
				if ( $cards > 0 && ( 0 === $available || $count > $available ) ) {
					$this->add(
						'VAL-099',
						'warning',
						'blueprint',
						$module,
						(string) get_the_title( $module ),
						0 === $available ? 'cc.val.exam.pool_only_flashcards' : 'cc.val.exam.pool_flashcards',
						array(
							'available'  => $available,
							'flashcards' => $cards,
							'required'   => $count,
						),
						0 === $available
							? __( 'The pool of this module holds only flashcards. Flashcards are never drawn into exams; add scorable questions or draw from another module.', 'course-captain' )
							: sprintf(
								/* translators: 1: flashcards in the pool, 2: scorable questions, 3: questions drawn */
								_n( 'The pool of this module holds %1$s flashcard, which is never drawn into exams. Only %2$s scorable questions remain for %3$s drawn questions.', 'The pool of this module holds %1$s flashcards, which are never drawn into exams. Only %2$s scorable questions remain for %3$s drawn questions.', $cards, 'course-captain' ),
								number_format_i18n( $cards ),
								number_format_i18n( $available ),
								number_format_i18n( $count )
							)
					);
				}
				if ( 0 === $available ) {
					$this->add( 'VAL-085', 'blocker', 'blueprint', $module, (string) get_the_title( $module ), 'cc.val.exam.pool_empty', array(), __( 'The module has no deliverable questions for the exam.', 'course-captain' ) );
				} elseif ( $count > $available ) {
					$evidence = 'evidence' === ( $rule['settings']['purpose'] ?? 'evidence' );
					$this->add(
						$evidence ? 'VAL-086' : 'VAL-087',
						$evidence ? 'blocker' : 'warning',
						'blueprint',
						$module,
						(string) get_the_title( $module ),
						'cc.val.exam.pool_too_small',
						array(
							'required'  => $count,
							'available' => $available,
						),
						sprintf(
							/* translators: 1: available questions, 2: required questions */
							_n( 'Only %1$s of %2$s question is available in this module. Reduce the number or add questions.', 'Only %1$s of %2$s questions are available in this module. Reduce the number or add questions.', $count, 'course-captain' ),
							number_format_i18n( $available ),
							number_format_i18n( $count )
						)
					);
				}
			}
		}
		$variants = $db->rows( $db->prepare( 'SELECT id, variant_no FROM `' . $db->table( 'ccap_exam_variant' ) . "` WHERE course_id = %d AND status = 'published'", $course_id ) );
		foreach ( $variants as $variant ) {
			$rows = $db->rows( $db->prepare( 'SELECT v.position, v.question_id, q.status FROM `' . $db->table( 'ccap_exam_variant_question' ) . '` v LEFT JOIN `' . $db->table( 'ccap_question' ) . '` q ON q.id = v.question_id WHERE v.variant_id = %d ORDER BY v.position', (int) $variant['id'] ) );
			$name = sprintf( /* translators: %d: variant number */ __( 'Variant %d', 'course-captain' ), (int) $variant['variant_no'] );
			if ( array() === $rows || array_column( $rows, 'position' ) !== array_map( 'strval', range( 1, count( $rows ) ) ) ) {
				$this->add( 'VAL-090', 'blocker', 'variant', (int) $variant['id'], $name, 'cc.val.variant.positions', array(), __( 'The variant is empty or its positions have gaps.', 'course-captain' ) );
			}
			if ( in_array( true, array_map( static fn( array $r ): bool => 'published' !== $r['status'], $rows ), true ) ) {
				$this->add( 'VAL-089', 'blocker', 'variant', (int) $variant['id'], $name, 'cc.val.variant.undeliverable', array(), __( 'The variant contains a question that cannot be delivered.', 'course-captain' ) );
			}
			// D2 (B-03): a fixed variant with a flashcard cannot start.
			$cards = count( QuestionRepository::current()->flashcards( array_map( static fn( array $r ): int => (int) $r['question_id'], $rows ) ) );
			if ( $cards > 0 ) {
				$this->add( 'VAL-089', 'blocker', 'variant', (int) $variant['id'], $name, 'cc.val.variant.flashcard', array( 'flashcards' => $cards ), __( 'The variant contains a flashcard. Flashcards never count in exams: remove it from the variant.', 'course-captain' ) );
			}
		}
	}

	/**
	 * VAL-075 / VAL-092 on the parts of a passing rule (E-331): a part may
	 * cover several blueprint modules, but only modules the blueprint
	 * draws from; a blueprint module outside every part counts only for
	 * the total ratio.
	 *
	 * @param int                  $id      Rule.
	 * @param string               $title   Rule title.
	 * @param array<string, mixed> $passing Passing rule.
	 * @param array                $modules Blueprint modules.
	 * @phpstan-param list<int> $modules
	 * @return void
	 */
	private function exam_parts( int $id, string $title, array $passing, array $modules ): void {
		$parts = ExamRules::parts( $passing );
		if ( array() === $parts || array() === $modules ) {
			return;
		}
		$covered = array();
		foreach ( $parts as $part ) {
			$foreign = array_values( array_diff( $part['sections'], $modules ) );
			if ( array() !== $foreign ) {
				$this->add(
					'VAL-075',
					'blocker',
					'exam_rule',
					$id,
					$title,
					'cc.val.exam.part_section',
					array(
						'part'    => $part['key'],
						'modules' => $foreign,
					),
					sprintf(
						/* translators: %s: part key such as P2 */
						__( 'Part %s refers to a module the exam does not draw from.', 'course-captain' ),
						$part['key']
					),
					'passing_rule.parts'
				);
			}
			$covered = array_merge( $covered, $part['sections'] );
		}
		$outside = array_values( array_diff( $modules, $covered ) );
		if ( array() !== $outside ) {
			$this->add(
				'VAL-092',
				'warning',
				'exam_rule',
				$id,
				$title,
				'cc.val.exam.part_missing',
				array( 'modules' => $outside ),
				__( 'Some questions of this exam belong to no part and count only for the total.', 'course-captain' ),
				'passing_rule.parts'
			);
		}
	}

	/**
	 * VAL-120, VAL-121, VAL-127 on module prerequisites.
	 *
	 * @param int $course_id Course.
	 * @return void
	 */
	private function prerequisites( int $course_id ): void {
		$modules = CourseStructure::current()->modules( $course_id );
		$ids     = array_column( $modules, 'module_id' );
		$edges   = array();
		foreach ( $modules as $link ) {
			$rules = null === $link['rules'] ? array() : (array) ( json_decode( (string) $link['rules'], true )['prerequisites'] ?? array() );
			foreach ( $rules as $rule ) {
				$type = (string) ( $rule['type'] ?? '' );
				$ref  = (int) ( $rule['id'] ?? 0 );
				if ( 'completed_module' === $type ) {
					if ( ! in_array( $ref, $ids, true ) ) {
						$exists = get_post( $ref ) instanceof \WP_Post;
						$this->add( $exists ? 'VAL-127' : 'VAL-121', 'blocker', 'module', $link['module_id'], (string) get_the_title( $link['module_id'] ), 'cc.val.prerequisite.missing', array(), $exists ? __( 'A prerequisite points to a module of another course.', 'course-captain' ) : __( 'A prerequisite points to a module that no longer exists.', 'course-captain' ) );
						continue;
					}
					$edges[ $link['module_id'] ][] = $ref;
				} elseif ( in_array( $type, array( 'completed_activity', 'passed_exam' ), true ) ) {
					$lesson = get_post( $ref );
					if ( ! $lesson instanceof \WP_Post || 'publish' !== $lesson->post_status || ! in_array( (int) $lesson->post_parent, $ids, true ) ) {
						$this->add( 'VAL-121', 'blocker', 'module', $link['module_id'], (string) get_the_title( $link['module_id'] ), 'cc.val.prerequisite.missing', array(), __( 'A prerequisite points to an activity that is missing, archived or outside this course.', 'course-captain' ) );
					}
				}
			}
		}
		$state = array();
		$visit = function ( int $node ) use ( &$visit, &$state, $edges ): bool {
			$state[ $node ] = 1;
			foreach ( $edges[ $node ] ?? array() as $next ) {
				if ( 1 === ( $state[ $next ] ?? 0 ) || ( 0 === ( $state[ $next ] ?? 0 ) && $visit( $next ) ) ) {
					return true;
				}
			}
			$state[ $node ] = 2;
			return false;
		};
		foreach ( array_keys( $edges ) as $node ) {
			if ( 0 === ( $state[ $node ] ?? 0 ) && $visit( $node ) ) {
				$this->add( 'VAL-120', 'blocker', 'course', $course_id, (string) get_the_title( $course_id ), 'cc.val.prerequisite.cycle', array(), __( 'The prerequisites form a cycle, so some modules can never be unlocked. Remove one prerequisite.', 'course-captain' ) );
				break;
			}
		}
	}

	/**
	 * VAL-142 (E-131, R0-27 SET-043): a video without a captions track is a
	 * notice; with `display.require_captions` a blocker. A track is a VTT
	 * address (`subtitles = vtt` with an https `subtitle_url`) or a medium
	 * of the lesson with the role `subtitle`. Embedded YouTube/Vimeo videos
	 * bring their captions from the service, which the check cannot read:
	 * they are always a notice ("check the captions there").
	 *
	 * @param \WP_Post             $lesson   Video lesson.
	 * @param array<string, mixed> $settings Activity settings.
	 * @return void
	 */
	private function captions( \WP_Post $lesson, array $settings ): void {
		if ( 'vtt' === ( $settings['subtitles'] ?? 'off' ) && \CourseCaptain\Activity\SettingsSchema::is_https_url( (string) ( $settings['subtitle_url'] ?? '' ) ) ) {
			return;
		}
		$db = Database::current();
		if ( null !== $db->scalar( $db->prepare( 'SELECT 1 FROM `' . $db->table( 'ccap_content_media' ) . "` WHERE object_type = 'lesson' AND object_id = %d AND role = 'subtitle' LIMIT 1", (int) $lesson->ID ) ) ) {
			return;
		}
		if ( in_array( (string) ( $settings['provider'] ?? '' ), array( 'youtube', 'vimeo' ), true ) ) {
			$this->add( 'VAL-142', 'notice', 'activity', (int) $lesson->ID, $lesson->post_title, 'cc.val.video.captions_external', array(), __( 'This video is shown from a video service. The course check cannot see its captions: make sure captions are switched on there.', 'course-captain' ), 'settings.subtitles' );
			return;
		}
		$this->add( 'VAL-142', true === Settings::get( 'display.require_captions' ) ? 'blocker' : 'notice', 'activity', (int) $lesson->ID, $lesson->post_title, 'cc.val.video.captions', array(), __( 'This video has no captions. Add a captions file (WebVTT) in the lesson settings.', 'course-captain' ), 'settings.subtitles' );
	}

	/**
	 * VAL-100…VAL-105 (R0-22 "Medium und Rechte", R0-38 §3.2, E-18, D8):
	 * rights of the course and module metadata, the questions and
	 * flashcards of the pools and the linked media. Foreign content with
	 * `unknown`/`restricted` rights or an expired `valid_until` is hidden
	 * from learners: a blocker in the mandatory path (VAL-100), else a
	 * warning (VAL-101), one issue each with the count and an example.
	 * Own content is never blocked (VAL-102 warning for `restricted`,
	 * VAL-103 notice for `unknown`); `review` is a warning (VAL-104); a
	 * licence of the attribution registry without attribution is a warning
	 * (VAL-105). Every finding points to the "Rights & release" page.
	 *
	 * @param int $course_id Course.
	 * @return void
	 */
	private function rights( int $course_id ): void {
		$hidden = array(
			'VAL-100' => array(),
			'VAL-101' => array(),
		);
		foreach ( \CourseCaptain\Import\Rights::current()->course_rights_items( $course_id ) as $item ) {
			$label = '' === $item['title'] ? '#' . $item['id'] : $item['title'];
			if ( $item['foreign'] && ( in_array( $item['status'], \CourseCaptain\Import\Rights::BLOCKING, true ) || $item['expired'] ) ) {
				$hidden[ $item['required'] ? 'VAL-100' : 'VAL-101' ][] = $item;
				continue;
			}
			if ( ! $item['foreign'] && 'restricted' === $item['status'] ) {
				/* translators: %s: title of the content or file */
				$this->rights_issue( $course_id, 'VAL-102', 'warning', $item, 'cc.val.rights.own_restricted', sprintf( __( '"%s" is marked as "must not be shown", but it is own material and is delivered to learners.', 'course-captain' ), $label ) );
			} elseif ( ! $item['foreign'] && 'unknown' === $item['status'] ) {
				/* translators: %s: title of the content or file */
				$this->rights_issue( $course_id, 'VAL-103', 'notice', $item, 'cc.val.rights.own_unknown', sprintf( __( 'The rights for "%s" are not documented.', 'course-captain' ), $label ) );
			} elseif ( 'review' === $item['status'] ) {
				/* translators: %s: title of the content or file */
				$this->rights_issue( $course_id, 'VAL-104', 'warning', $item, 'cc.val.rights.review', sprintf( __( '"%s" is still under rights review.', 'course-captain' ), $label ) );
			}
			if ( in_array( $item['status'], array( 'licensed', 'public' ), true ) && '' === $item['attribution'] && \CourseCaptain\Import\Rights::requires_attribution( $item['license'] ) ) {
				/* translators: 1: licence name such as CC-BY-4.0, 2: title of the content or file */
				$this->rights_issue( $course_id, 'VAL-105', 'warning', $item, 'cc.val.rights.attribution', sprintf( __( 'The licence %1$s of "%2$s" requires an attribution. Add it.', 'course-captain' ), $item['license'], $label ), 'attribution' );
			}
		}
		foreach ( $hidden as $code => $items ) {
			if ( array() === $items ) {
				continue;
			}
			$n       = count( $items );
			$first   = $items[0];
			$title   = '' === $first['title'] ? '#' . $first['id'] : $first['title'];
			$message = 'VAL-100' === $code
				? sprintf(
					/* translators: 1: number of items, 2: title of the first item, 3: lesson, module or course it belongs to */
					_n( '%1$s imported item has unclear rights and is not shown to learners: "%2$s" in "%3$s".', '%1$s imported items have unclear rights and are not shown to learners, among them "%2$s" in "%3$s".', $n, 'course-captain' ),
					number_format_i18n( $n ),
					$title,
					$first['where']
				)
				: sprintf(
					/* translators: 1: number of items, 2: title of the first item, 3: lesson, module or course it belongs to */
					_n( '%1$s imported item outside the required path has unclear rights and is not shown to learners: "%2$s" in "%3$s". Learners see the placeholder "Media not available" there.', '%1$s imported items outside the required path have unclear rights and are not shown to learners, among them "%2$s" in "%3$s". Learners see the placeholder "Media not available" there.', $n, 'course-captain' ),
					number_format_i18n( $n ),
					$title,
					$first['where']
				);
			$this->add(
				$code,
				'VAL-100' === $code ? 'blocker' : 'warning',
				'course',
				$course_id,
				(string) get_the_title( $course_id ),
				'VAL-100' === $code ? 'cc.val.rights.foreign_required' : 'cc.val.rights.foreign_optional',
				array(
					'count' => $n,
					'items' => array_map( static fn( array $i ): string => $i['type'] . ':' . $i['id'], array_slice( $items, 0, 20 ) ),
				),
				$message
			);
			$this->link_rights( $course_id );
		}
	}

	/**
	 * One rights issue of an item, linked to the "Rights & release" page.
	 *
	 * @param int                  $course_id Course.
	 * @param string               $code      Code.
	 * @param string               $severity  Severity.
	 * @param array<string, mixed> $item      Item of Rights::course_rights_items().
	 * @param string               $key       Message key.
	 * @param string               $message   Message.
	 * @param string|null          $field     Field.
	 * @return void
	 */
	private function rights_issue( int $course_id, string $code, string $severity, array $item, string $key, string $message, ?string $field = null ): void {
		$this->add( $code, $severity, (string) $item['type'], (int) $item['id'], (string) $item['title'], $key, array( 'status' => (string) $item['status'] ), $message, $field );
		$this->link_rights( $course_id );
	}

	/**
	 * Jump target of the last issue: area "Rights & release" of the course
	 * (R0-22: A-13 › Rechte & Freigabe; editors without
	 * `ccap_release_rights` are told to inform the course administration).
	 *
	 * @param int $course_id Course.
	 * @return void
	 */
	private function link_rights( int $course_id ): void {
		$last                                      = count( $this->issues ) - 1;
		$this->issues[ $last ]['target']['page']   = 'rights';
		$this->issues[ $last ]['target']['course'] = $course_id;
		$this->issues[ $last ]['target']['url']    = \CourseCaptain\Admin\RightsArea::url( $course_id );
	}

	/**
	 * VAL-140/VAL-141 (E-131, A11Y-110): images without alternative text.
	 *
	 * An image counts as described when its `alt` is not empty; `alt=""`
	 * counts only when it is explicitly decorative (`data-ccap-decorative`,
	 * `role="presentation"`/`"none"` or `aria-hidden="true"`). Course media
	 * rows (`ccap_media`) of type image need `alt_text` (NULL = missing,
	 * '' = decorative). A question that needs its image (`image_required`)
	 * must describe it in words; decorative is not enough (VAL-141). One
	 * issue per object with the number of images.
	 *
	 * @param int           $course_id Course.
	 * @param \WP_Post|null $post      Course post.
	 * @return void
	 */
	private function alt_texts( int $course_id, ?\WP_Post $post ): void {
		$db      = Database::current();
		$message = static fn( int $n ): string => sprintf(
			/* translators: %d: number of images */
			_n( '%d image has no alternative text. Screen reader users do not learn what it shows. Add an alternative text or mark the image as decorative.', '%d images have no alternative text. Screen reader users do not learn what they show. Add an alternative text or mark the images as decorative.', $n, 'course-captain' ),
			$n
		);
		$media   = static function ( string $type, int $id, bool $words = false ): int {
			$db = Database::current();
			return (int) $db->scalar( $db->prepare( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_content_media' ) . '` cm JOIN `' . $db->table( 'ccap_media' ) . "` m ON m.id = cm.media_id WHERE cm.object_type = %s AND cm.object_id = %d AND m.media_type = 'image' AND " . ( $words ? "(m.alt_text IS NULL OR m.alt_text = '')" : 'm.alt_text IS NULL' ), $type, $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed condition.
		};
		if ( $post instanceof \WP_Post ) {
			$missing = self::images_without_alt( $post->post_content )['missing'] + $media( 'course', $course_id );
			if ( $missing > 0 ) {
				$this->add( 'VAL-140', 'blocker', 'course', $course_id, $post->post_title, 'cc.val.media.alt_missing', array( 'count' => $missing ), $message( $missing ), 'alt_text' );
			}
		}
		$seen = array();
		foreach ( CourseStructure::current()->modules( $course_id ) as $link ) {
			$module  = (int) $link['module_id'];
			$missing = $media( 'module', $module );
			if ( $missing > 0 ) {
				$this->add( 'VAL-140', 'blocker', 'module', $module, (string) get_the_title( $module ), 'cc.val.media.alt_missing', array( 'count' => $missing ), $message( $missing ), 'alt_text' );
			}
			foreach ( CourseStructure::current()->lessons( $module ) as $lesson ) {
				$missing = self::images_without_alt( $lesson->post_content )['missing'] + $media( 'lesson', (int) $lesson->ID );
				if ( $missing > 0 ) {
					$this->add( 'VAL-140', 'blocker', 'lesson', (int) $lesson->ID, $lesson->post_title, 'cc.val.media.alt_missing', array( 'count' => $missing ), $message( $missing ), 'alt_text' );
				}
			}
			foreach ( array_map( 'intval', $db->wpdb()->get_col( $db->prepare( 'SELECT question_id FROM `' . $db->table( 'ccap_module_question' ) . '` WHERE module_id = %d ORDER BY question_id', $module ) ) ) as $question ) {
				if ( isset( $seen[ $question ] ) ) {
					continue;
				}
				$seen[ $question ] = true;
				$row               = $db->row( $db->prepare( 'SELECT r.id, r.question_text, r.image_required FROM `' . $db->table( 'ccap_question' ) . '` q JOIN `' . $db->table( 'ccap_question_revision' ) . "` r ON r.id = q.current_revision_id WHERE q.id = %d AND q.status <> 'archived'", $question ) );
				if ( null === $row ) {
					continue;
				}
				$title  = mb_substr( wp_strip_all_tags( (string) $row['question_text'] ), 0, 60 );
				$images = self::images_without_alt( (string) $row['question_text'] );
				if ( '1' === (string) $row['image_required'] ) {
					$undescribed = $images['undescribed'] + $media( 'question_revision', (int) $row['id'], true );
					if ( $undescribed > 0 ) {
						$this->add( 'VAL-141', 'blocker', 'question', $question, $title, 'cc.val.media.alt_required', array( 'count' => $undescribed ), __( 'The question cannot be solved without the image, but the image is not described. Enter an alternative text; "decorative" is not enough here.', 'course-captain' ), 'alt_text' );
					}
					continue;
				}
				$missing = $images['missing'] + $media( 'question_revision', (int) $row['id'] );
				if ( $missing > 0 ) {
					$this->add( 'VAL-140', 'blocker', 'question', $question, $title, 'cc.val.media.alt_missing', array( 'count' => $missing ), $message( $missing ), 'alt_text' );
				}
			}
		}
	}

	/**
	 * Images in HTML: total, `missing` (no alt, or an empty alt without a
	 * decorative marker) and `undescribed` (empty alt, decorative or not).
	 *
	 * @param string $html HTML.
	 * @return array{total: int, missing: int, undescribed: int}
	 */
	public static function images_without_alt( string $html ): array {
		$out = array(
			'total'       => 0,
			'missing'     => 0,
			'undescribed' => 0,
		);
		if ( false === stripos( $html, '<img' ) ) {
			return $out;
		}
		// UI-F8: images of block-editor image blocks switched to "decorative" carry the marker.
		$html = DecorativeImages::mark( $html );
		if ( ! preg_match_all( '/<img\b[^>]*>/i', $html, $tags ) ) {
			return $out;
		}
		foreach ( $tags[0] as $tag ) {
			++$out['total'];
			$alt = null;
			if ( 1 === preg_match( '/\salt\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $tag, $m ) ) {
				$alt = trim( html_entity_decode( (string) ( $m[1] . ( $m[2] ?? '' ) ), ENT_QUOTES, 'UTF-8' ) );
			}
			if ( null !== $alt && '' !== $alt ) {
				continue;
			}
			++$out['undescribed'];
			$decorative = 1 === preg_match( '/data-ccap-decorative\s*=\s*["\']1["\']|role\s*=\s*["\'](?:presentation|none)["\']|aria-hidden\s*=\s*["\']true["\']/i', $tag );
			if ( null === $alt || ! $decorative ) {
				++$out['missing'];
			}
		}
		return $out;
	}

	/**
	 * FU-PB-01 "Zertifikat und Nachweis" (R0-22 §1.4, VAL-131…VAL-137).
	 *
	 * The plugin has no separate certificate rule per course: with the
	 * certificates module on and `certificates.auto_issue` effective for the
	 * draft (course override, class E), every eligible evidence of the
	 * course is certified, a passed evidence exam (`exam_session`) as well as
	 * the course completion (`course_completion`, CertificateService CF-02).
	 * "Issuance active" means exactly that. VAL-131…VAL-134 only run then;
	 * VAL-136 checks every exam rule (the value also limits the competency
	 * evidence) and VAL-137 runs while the module is on (manual issuance
	 * prints the issuer as well).
	 *
	 * @param int $course_id Course.
	 * @return void
	 */
	private function certificates( int $course_id ): void {
		$db     = Database::current();
		$rules  = ExamRules::current();
		$title  = (string) get_the_title( $course_id );
		$module = \CourseCaptain\Settings\Modules::enabled( \CourseCaptain\Settings\Modules::CERTIFICATES );
		$auto   = $module && true === EffectiveSettings::resolve( 'certificates.auto_issue', array( 'course' => EffectiveSettings::course_overrides( $course_id ) ) )['value'];
		$ids    = array_map( 'intval', $db->wpdb()->get_col( $db->prepare( 'SELECT id FROM `' . $db->table( 'ccap_exam_rule' ) . "` WHERE course_id = %d AND status IN ('draft', 'published') ORDER BY id", $course_id ) ) );
		foreach ( $ids as $id ) {
			$rule = (array) $rules->get( $id );
			$name = (string) $rule['version'];
			$days = $rule['settings']['competency_validity_days'] ?? null;
			if ( null !== $days && ( ! is_numeric( $days ) || (int) $days < 1 || (int) $days > 3650 ) ) {
				$this->add( 'VAL-136', 'blocker', 'exam_rule', $id, $name, 'cc.val.certificate.validity', array( 'days' => is_scalar( $days ) ? (string) $days : '' ), __( 'The validity must be between 1 day and 10 years, or unlimited.', 'course-captain' ), 'settings.competency_validity_days' );
			}
			if ( ! $auto || 'practice' === ( $rule['settings']['purpose'] ?? 'evidence' ) ) {
				continue;
			}
			$modules = array_map( static fn( array $b ): int => (int) $b['module_id'], (array) $rule['blueprints'] );
			if ( $this->exam_unusable( $course_id, $id, (array) $rule['blueprints'] ) ) {
				$this->add(
					'VAL-131',
					'blocker',
					'exam_rule',
					$id,
					$name,
					'cc.val.certificate.exam_unusable',
					array( 'exam' => $name ),
					sprintf(
						/* translators: %s: version label of the exam rule */
						__( 'Nobody can receive a certificate with the exam "%s": it can only run shortened or cannot start at all. Fix the exam first.', 'course-captain' ),
						$name
					)
				);
			}
			$objectives = array_values( array_filter( array_map( 'strval', (array) ( $rule['settings']['certifies_objectives'] ?? array() ) ), static fn( string $o ): bool => '' !== $o ) );
			if ( array() === $objectives || array() === $modules ) {
				continue;
			}
			$covered = $db->wpdb()->get_col(
				'SELECT DISTINCT t.tag_key FROM `' . $db->table( 'ccap_question_tag' ) . '` t JOIN `' . $db->table( 'ccap_question' ) . '` q ON q.current_revision_id = t.revision_id JOIN `' . $db->table( 'ccap_module_question' ) . "` mq ON mq.question_id = q.id WHERE t.tag_type = 'competency' AND q.status = 'published' AND mq.module_id IN (" . implode( ',', array_map( 'intval', $modules ) ) . ')' // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Integer list and fixed table names.
			);
			foreach ( array_values( array_diff( $objectives, array_map( 'strval', $covered ) ) ) as $objective ) {
				$this->add(
					'VAL-134',
					'warning',
					'exam_rule',
					$id,
					$name,
					'cc.val.certificate.objective_uncovered',
					array( 'objective' => $objective ),
					sprintf(
						/* translators: %s: learning objective */
						__( 'The certificate names the objective "%s", but no question of the exam checks it. Tag a question of the exam with this competency or remove the objective.', 'course-captain' ),
						$objective
					),
					'settings.certifies_objectives'
				);
			}
		}
		if ( $auto ) {
			$required = $this->required_path( $course_id );
			if ( 0 === $required['activities'] ) {
				$this->add( 'VAL-132', 'blocker', 'course', $course_id, $title, 'cc.val.certificate.no_required', array(), __( 'Certificates are issued automatically, but the course has no required activity: the certificate would be issued without any achievement. Mark a module with content as required.', 'course-captain' ) );
			} elseif ( 0 === $required['graded'] ) {
				$this->add( 'VAL-133', 'warning', 'course', $course_id, $title, 'cc.val.certificate.ungraded', array(), __( 'The certificate only confirms that the content was worked through, not that anything was checked: the required path has no graded activity (quiz, exam or assignment).', 'course-captain' ) );
			}
		}
		if ( $module ) {
			$template = (array) EffectiveSettings::resolve( 'certificates.base_template', array( 'course' => EffectiveSettings::course_overrides( $course_id ) ) )['value'];
			if ( '' === trim( (string) ( $template['issuer_name'] ?? '' ) ) && '' === trim( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) ) ) {
				$this->add( 'VAL-137', 'warning', 'course', $course_id, $title, 'cc.val.certificate.issuer', array(), __( 'The certificate names no issuer. Enter the name of your organisation in the certificate template or give the website a title.', 'course-captain' ), 'certificates.base_template.issuer_name' );
			}
		}
	}

	/**
	 * VAL-131: an evidence exam that can only run `reduced` or not at all –
	 * a blocker of its rule (VAL-073…VAL-082, already in the report) or a
	 * blueprint outside the course, with fewer than one question or with
	 * more questions than the module has deliverable ones (VAL-083…VAL-086).
	 *
	 * @param int                              $course_id  Course.
	 * @param int                              $rule_id    Rule.
	 * @param array<int, array<string, mixed>> $blueprints Blueprints of the rule.
	 * @return bool
	 */
	private function exam_unusable( int $course_id, int $rule_id, array $blueprints ): bool {
		foreach ( $this->issues as $issue ) {
			if ( 'blocker' === $issue['severity'] && 'exam_rule' === $issue['object']['type'] && $rule_id === $issue['object']['id'] && str_starts_with( (string) $issue['code'], 'VAL-0' ) ) {
				return true;
			}
		}
		if ( array() === $blueprints ) {
			return true;
		}
		$relations = new Relations( Database::current() );
		foreach ( $blueprints as $blueprint ) {
			$module = (int) $blueprint['module_id'];
			$count  = (int) $blueprint['question_count'];
			if ( $count < 1 || ! in_array( $course_id, $relations->courses_of_module( $module ), true ) || $count > count( QuestionRepository::current()->pool_revisions( $module, true, true ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Required activities of the course and how many of them are graded
	 * (provider capability `gradable`: quiz, exam, assignment). Counted like
	 * VAL-004: published lessons of required modules whose activity type is
	 * registered and switched on.
	 *
	 * @param int $course_id Course.
	 * @return array{activities: int, graded: int}
	 */
	private function required_path( int $course_id ): array {
		$out       = array(
			'activities' => 0,
			'graded'     => 0,
		);
		$structure = CourseStructure::current();
		foreach ( $structure->modules( $course_id ) as $link ) {
			if ( ! $link['required'] ) {
				continue;
			}
			foreach ( $structure->lessons( $link['module_id'] ) as $lesson ) {
				if ( 'publish' !== $lesson->post_status ) {
					continue;
				}
				$type     = ActivityService::definition( (int) $lesson->ID )['type'];
				$provider = '' === $type ? null : ActivityRegistry::instance()->get( $type );
				if ( null === $provider || ! \CourseCaptain\Settings\Modules::activity_enabled( $type ) ) {
					continue;
				}
				++$out['activities'];
				$out['graded'] += empty( $provider->capabilities()['gradable'] ) ? 0 : 1;
			}
		}
		return $out;
	}

	/**
	 * VAL-143 (R0-22 "Barrierefreiheit"): a captions file of a lesson
	 * (medium with the role `subtitle`) that is not WebVTT: no `WEBVTT`
	 * header or no cue (`-->`). Only files stored on this site are read; a
	 * VTT address of a video (`subtitle_url`) is not fetched, and the
	 * plugin stores no captions language (see FU-PB-01 evidence).
	 *
	 * @param int $course_id Course.
	 * @return void
	 */
	private function subtitle_files( int $course_id ): void {
		$db = Database::current();
		foreach ( CourseStructure::current()->modules( $course_id ) as $link ) {
			foreach ( CourseStructure::current()->lessons( $link['module_id'] ) as $lesson ) {
				$rows = $db->rows( $db->prepare( 'SELECT m.attachment_id FROM `' . $db->table( 'ccap_content_media' ) . '` cm JOIN `' . $db->table( 'ccap_media' ) . "` m ON m.id = cm.media_id WHERE cm.object_type = 'lesson' AND cm.object_id = %d AND cm.role = 'subtitle' AND m.status = 'active' ORDER BY cm.sort_order, m.id", (int) $lesson->ID ) );
				foreach ( $rows as $row ) {
					$file = (int) $row['attachment_id'] > 0 ? get_attached_file( (int) $row['attachment_id'], true ) : false;
					if ( false === $file || ! is_readable( $file ) ) {
						continue; // A missing file is VAL-107, not a format error.
					}
					if ( self::valid_vtt( (string) file_get_contents( $file, false, null, 0, 1048576 ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file, first MiB only.
						continue;
					}
					$name = wp_basename( $file );
					$this->add(
						'VAL-143',
						'warning',
						'activity',
						(int) $lesson->ID,
						$lesson->post_title,
						'cc.val.media.vtt_invalid',
						array( 'file' => $name ),
						sprintf(
							/* translators: %s: file name */
							__( 'The captions file "%s" is not a valid WebVTT file. Learners may see no captions. Upload the file again in WebVTT format.', 'course-captain' ),
							$name
						),
						'subtitle'
					);
				}
			}
		}
	}

	/**
	 * Whether a text is WebVTT: the `WEBVTT` signature (after an optional
	 * BOM, followed by the line end, a space or a tab) and at least one cue
	 * timing line.
	 *
	 * @param string $text File content.
	 * @return bool
	 */
	public static function valid_vtt( string $text ): bool {
		$text = str_starts_with( $text, "\u{FEFF}" ) ? substr( $text, 3 ) : $text;
		return 1 === preg_match( '/\AWEBVTT(?:[ \t][^\r\n]*)?(?:\r\n|\r|\n|\z)/', $text ) && 1 === preg_match( '/^[^\r\n]*-->[^\r\n]*$/m', $text );
	}

	/**
	 * VAL-145 (R0-22 "Barrierefreiheit"): an option of a choice question
	 * without text. Options are shown as plain text, so an option that is
	 * empty or consists only of markup (such as an image) has no meaning
	 * for anyone. One warning per question with the option keys.
	 *
	 * @param int $course_id Course.
	 * @return void
	 */
	private function option_texts( int $course_id ): void {
		$db   = Database::current();
		$repo = QuestionRepository::current();
		$seen = array();
		foreach ( CourseStructure::current()->modules( $course_id ) as $link ) {
			foreach ( array_map( 'intval', $db->wpdb()->get_col( $db->prepare( 'SELECT question_id FROM `' . $db->table( 'ccap_module_question' ) . '` WHERE module_id = %d ORDER BY question_id', $link['module_id'] ) ) ) as $question ) {
				if ( isset( $seen[ $question ] ) ) {
					continue;
				}
				$seen[ $question ] = true;
				$row               = (array) $db->row( $db->prepare( 'SELECT status, current_revision_id FROM `' . $db->table( 'ccap_question' ) . '` WHERE id = %d', $question ) );
				if ( 'published' !== ( $row['status'] ?? '' ) ) {
					continue;
				}
				$revision = (array) $repo->revision( (int) ( $row['current_revision_id'] ?? 0 ) );
				if ( ! in_array( $revision['question_type'] ?? '', array( QuestionTypes::SINGLE, QuestionTypes::MULTI ), true ) ) {
					continue;
				}
				$keys = array();
				foreach ( (array) ( $revision['answers'] ?? array() ) as $answer ) {
					$answer = (array) $answer;
					if ( '' === trim( html_entity_decode( wp_strip_all_tags( (string) ( $answer['text'] ?? '' ) ), ENT_QUOTES, 'UTF-8' ) ) ) {
						$keys[] = (string) ( $answer['key'] ?? '' );
					}
				}
				if ( array() === $keys ) {
					continue;
				}
				$this->add(
					'VAL-145',
					'warning',
					'question',
					$question,
					mb_substr( wp_strip_all_tags( (string) ( $revision['question_text'] ?? '' ) ), 0, 60 ),
					'cc.val.option.no_text',
					array( 'keys' => $keys ),
					sprintf(
						/* translators: %s: option keys such as "A, C" */
						_n( 'Option %s has no text. Learners, also with a screen reader, cannot tell what it means. Enter a text for the option.', 'Options %s have no text. Learners, also with a screen reader, cannot tell what they mean. Enter a text for each option.', count( $keys ), 'course-captain' ),
						implode( ', ', $keys )
					),
					'answers'
				);
			}
		}
	}

	/**
	 * Add an issue.
	 *
	 * @param string               $code     Code.
	 * @param string               $severity blocker|warning|notice.
	 * @param string               $type     Object type.
	 * @param int                  $id       Object ID.
	 * @param string               $title    Object title.
	 * @param string               $key      Message key.
	 * @param array<string, mixed> $params   Parameters.
	 * @param string               $message  Translated message.
	 * @param string|null          $field    Field.
	 * @return void
	 */
	private function add( string $code, string $severity, string $type, int $id, string $title, string $key, array $params, string $message, ?string $field = null ): void {
		ksort( $params );
		$this->issues[] = array(
			'code'         => $code,
			'severity'     => $severity,
			'fingerprint'  => 'sha256:' . hash( 'sha256', $code . '|' . $type . ':' . $id . '|' . (string) $field . '|' . (string) wp_json_encode( $params ) ),
			'object'       => array(
				'type'  => $type,
				'id'    => $id,
				'title' => $title,
			),
			'field'        => $field,
			'message_key'  => $key,
			'params'       => $params,
			'message'      => $message,
			'target'       => array(
				'object_id' => $id,
				'field'     => $field,
			),
			'acknowledged' => false,
		);
	}
}
