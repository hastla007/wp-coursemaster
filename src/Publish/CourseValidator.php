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
		foreach ( array( 'course', 'structure', 'questions', 'exams', 'prerequisites', 'unlock', 'media', 'media_files', 'rights', 'certificates', 'accessibility' ) as $group ) {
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
					case 'unlock':
						$self->unlock( $course_id );
						break;
					case 'media':
						$self->alt_texts( $course_id, $post instanceof \WP_Post ? $post : null );
						break;
					case 'media_files':
						$self->media_files( $course_id );
						$self->external_media( $course_id );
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
		$this->trial_scope( $course_id );
		$this->mixed_languages( $course_id, $language );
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
		$tasks     = 0;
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
				$this->activity_rules( $lesson, $type, $definition );
				$tasks      += 'assignment' === $type ? 1 : 0;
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
		$this->assignment_staff( $course_id, $tasks );
		$this->revision_rules( $course_id );
	}

	/**
	 * VAL-007 (FU-PB-01): a partial-access limit (`free_limited`, E-332)
	 * that already covers every lesson or every deliverable question of a
	 * module frees the whole module. Limits of the course and of the module
	 * count; the larger one wins, as in the gate.
	 *
	 * @param int $course_id Course.
	 * @return void
	 */
	private function trial_scope( int $course_id ): void {
		$trial  = \CourseCaptain\Access\TrialLimits::current();
		$course = $trial->limits( $course_id );
		foreach ( CourseStructure::current()->modules( $course_id ) as $link ) {
			$module = (int) $link['module_id'];
			$own    = $trial->limits( $course_id, $module );
			$totals = array(
				\CourseCaptain\Access\TrialLimits::LESSONS => count( array_filter( CourseStructure::current()->lessons( $module ), static fn( \WP_Post $l ): bool => 'publish' === $l->post_status ) ),
				\CourseCaptain\Access\TrialLimits::QUESTIONS => count( QuestionRepository::current()->pool( $module, true ) ),
			);
			foreach ( $totals as $kind => $total ) {
				$limit = max( $course[ $kind ] ?? 0, $own[ $kind ] ?? 0 );
				if ( $limit < 1 || $total < 1 || $limit < $total ) {
					continue;
				}
				$this->add(
					'VAL-007',
					'notice',
					'module',
					$module,
					(string) get_the_title( $module ),
					'cc.val.course.trial_whole_section',
					array(
						'kind'  => $kind,
						'limit' => $limit,
						'total' => $total,
					),
					\CourseCaptain\Access\TrialLimits::LESSONS === $kind
						? sprintf(
							/* translators: 1: free lessons of the partial access, 2: lessons of the module */
							_n( 'The free partial access covers %1$s lesson, and this module has only %2$s lesson. Learners without access get the whole module.', 'The free partial access covers %1$s lessons, and this module has only %2$s lessons. Learners without access get the whole module.', $total, 'course-captain' ),
							number_format_i18n( $limit ),
							number_format_i18n( $total )
						)
						: sprintf(
							/* translators: 1: free questions of the partial access, 2: questions in the module pool */
							_n( 'The free partial access covers %1$s question, and the pool of this module has only %2$s question. Learners without access get all questions of the module.', 'The free partial access covers %1$s questions, and the pool of this module has only %2$s questions. Learners without access get all questions of the module.', $total, 'course-captain' ),
							number_format_i18n( $limit ),
							number_format_i18n( $total )
						),
					'access.free_limited'
				);
			}
		}
	}

	/**
	 * VAL-012 (FU-PB-01, E-157): modules, lessons and pool questions with
	 * their own language that differs from the course language. Only the
	 * primary language counts (`de-AT` in a `de` course is no finding);
	 * unmarked content is not detected (OP-22-4).
	 *
	 * @param int    $course_id Course.
	 * @param string $language  Course language.
	 * @return void
	 */
	private function mixed_languages( int $course_id, string $language ): void {
		$primary = static fn( string $tag ): string => strtolower( (string) strtok( str_replace( '_', '-', trim( $tag ) ), '-' ) );
		$course  = $primary( $language );
		$found   = array();
		$db      = Database::current();
		$check   = static function ( string $tag ) use ( $primary, $course, &$found ): void {
			if ( '' !== trim( $tag ) && '' !== $course && $primary( $tag ) !== $course ) {
				$found[ $primary( $tag ) ] = true;
			}
		};
		foreach ( CourseStructure::current()->modules( $course_id ) as $link ) {
			$module = (int) $link['module_id'];
			$check( (string) get_post_meta( $module, CourseStructure::LANGUAGE_META, true ) );
			foreach ( CourseStructure::current()->lessons( $module ) as $lesson ) {
				if ( 'publish' === $lesson->post_status ) {
					$check( (string) get_post_meta( (int) $lesson->ID, CourseStructure::LANGUAGE_META, true ) );
				}
			}
			$tags = $db->wpdb()->get_col( $db->prepare( 'SELECT DISTINCT q.language FROM `' . $db->table( 'ccap_module_question' ) . '` mq JOIN `' . $db->table( 'ccap_question' ) . "` q ON q.id = mq.question_id WHERE mq.module_id = %d AND q.status <> 'archived'", $module ) );
			foreach ( $tags as $tag ) {
				$check( (string) $tag );
			}
		}
		if ( array() === $found ) {
			return;
		}
		$languages = array_keys( $found );
		sort( $languages );
		$this->add(
			'VAL-012',
			'warning',
			'course',
			$course_id,
			(string) get_the_title( $course_id ),
			'cc.val.course.mixed_languages',
			array( 'languages' => $languages ),
			sprintf(
				/* translators: %s: comma-separated language codes such as "en, fr" */
				__( 'The course contains parts in other languages (%s). Mixed languages are allowed; check that this is intended.', 'course-captain' ),
				implode( ', ', $languages )
			),
			'language'
		);
	}

	/**
	 * VAL-028, VAL-030…VAL-032, VAL-037, VAL-038 (FU-PB-01) for one
	 * activity of the candidate.
	 *
	 * @param \WP_Post                                                                        $lesson     Lesson.
	 * @param string                                                                          $type       Activity type.
	 * @param array{type: string, settings: array<string, mixed>, rule: array<string, mixed>} $definition Draft definition.
	 * @return void
	 */
	private function activity_rules( \WP_Post $lesson, string $type, array $definition ): void {
		$id       = (int) $lesson->ID;
		$title    = $lesson->post_title;
		$settings = $definition['settings'];
		$kind     = (string) ( $definition['rule']['type'] ?? '' );
		$params   = is_array( $definition['rule']['params'] ?? null ) ? $definition['rule']['params'] : array();
		$provider = ActivityRegistry::instance()->get( $type );
		// VAL-030: rule type of another activity type, `passed` on an unscored quiz, parameters out of range.
		$foreign = null !== $provider && '' !== $kind && ! in_array( $kind, $provider->completion_rule_types(), true );
		$ratio   = $params['ratio'] ?? ( $params['position_ratio'] ?? null );
		$range   = ( null !== $ratio && ( ! is_numeric( $ratio ) || (float) $ratio <= 0.0 || (float) $ratio > 1.0 ) )
			|| ( isset( $params['min_seconds'] ) && ( ! is_numeric( $params['min_seconds'] ) || (int) $params['min_seconds'] < 0 ) );
		if ( $foreign || ( 'quiz' === $type && 'passed' === $kind && true !== ( $settings['scored'] ?? false ) ) ) {
			$this->add( 'VAL-030', 'blocker', 'activity', $id, $title, 'cc.val.activity.completion_rule', array( 'rule' => $kind ), __( 'The completion rule of this lesson is not possible for its type (for example "passed" for an unscored quiz). Choose another completion rule in the lesson editor.', 'course-captain' ), 'completion_rule.type' );
		} elseif ( $range ) {
			$this->add( 'VAL-030', 'blocker', 'activity', $id, $title, 'cc.val.activity.completion_params', array( 'rule' => $kind ), __( 'A value of the completion rule of this lesson is out of range. A share must be above 0 and at most 100 %, a minimum time cannot be negative.', 'course-captain' ), 'completion_rule.params' );
		}
		if ( 'video' === $type && 'position_ratio' === $kind ) {
			$this->add( 'VAL-031', 'notice', 'activity', $id, $title, 'cc.val.video.position_ratio', array(), __( 'The video player reports the playback position itself. It is no reliable proof that the video was watched.', 'course-captain' ), 'completion_rule.type' );
		}
		if ( 'quiz' === $type && true === ( $settings['counts_as_evidence'] ?? false ) && true !== ( $settings['scored'] ?? false ) ) {
			$this->add( 'VAL-032', 'blocker', 'activity', $id, $title, 'cc.val.quiz.evidence_unscored', array(), __( 'An unscored quiz cannot count as evidence. Switch scoring on or switch evidence off.', 'course-captain' ), 'settings.counts_as_evidence' );
		}
		if ( 'file' === $type ) {
			$this->file_present( $lesson, (string) ( $settings['media_uid'] ?? '' ) );
		}
		if ( 'assignment' === $type ) {
			$this->assignment_rules( $lesson, $settings, $kind );
		}
	}

	/**
	 * VAL-028 (FU-PB-01): the download of a file activity must exist, be
	 * active and, for a library file, be present in the storage. A missing
	 * `media_uid` is already VAL-025 (required by the schema).
	 *
	 * @param \WP_Post $lesson File lesson.
	 * @param string   $uid    Media UID.
	 * @return void
	 */
	private function file_present( \WP_Post $lesson, string $uid ): void {
		if ( '' === $uid ) {
			return;
		}
		$media   = ( new Relations( Database::current() ) )->media_by_uid( $uid );
		$missing = null === $media || 'active' !== (string) $media['status'];
		if ( ! $missing && (int) $media['attachment_id'] > 0 ) {
			$path    = (string) get_attached_file( (int) $media['attachment_id'], true );
			$missing = '' === $path || ! is_file( $path );
		}
		if ( $missing ) {
			$this->add( 'VAL-028', 'blocker', 'activity', (int) $lesson->ID, $lesson->post_title, 'cc.val.file.missing', array(), __( 'The file of this lesson is missing. Upload it again.', 'course-captain' ), 'settings.media_uid' );
		}
	}

	/**
	 * VAL-037/VAL-038 (FU-PB-01, R0-08 §2.5, E-168, E-289) for an
	 * assignment. File rules are compared with the site rules
	 * (`learning.assignment_*`, PHP/WP upload limit): a task may only be
	 * stricter. Without an own allowlist the site allowlist applies; it is
	 * a finding only when no file type remains.
	 *
	 * @param \WP_Post             $lesson   Assignment lesson.
	 * @param array<string, mixed> $settings Settings.
	 * @param string               $kind     Completion rule type.
	 * @return void
	 */
	private function assignment_rules( \WP_Post $lesson, array $settings, string $kind ): void {
		$id    = (int) $lesson->ID;
		$title = $lesson->post_title;
		$type  = (string) ( $settings['submission_type'] ?? '' );
		if ( '' === trim( wp_strip_all_tags( (string) ( $settings['instructions'] ?? '' ) ) ) || '' === $type ) {
			$this->add( 'VAL-037', 'blocker', 'activity', $id, $title, 'cc.val.assignment.instructions', array(), __( 'This assignment has no task description yet or no way to submit. Write the task and choose text, file or both.', 'course-captain' ), '' === $type ? 'settings.submission_type' : 'settings.instructions' );
		}
		$max     = $settings['max_points'] ?? null;
		$passing = $settings['passing_points'] ?? null;
		if ( ! is_int( $max ) || $max < 1 ) {
			$this->add( 'VAL-038', 'blocker', 'activity', $id, $title, 'cc.val.assignment.max_points', array(), __( 'The grading of this assignment is not set up: the maximum points must be a whole number of at least 1.', 'course-captain' ), 'settings.max_points' );
		} elseif ( null !== $passing && ( ! is_int( $passing ) || $passing > $max ) ) {
			$this->add(
				'VAL-038',
				'blocker',
				'activity',
				$id,
				$title,
				'cc.val.assignment.passing_points',
				array(
					'max_points'     => $max,
					'passing_points' => $passing,
				),
				__( 'The grading of this assignment is not set up: the points to pass are higher than the maximum points.', 'course-captain' ),
				'settings.passing_points'
			);
		}
		if ( 'passed' === $kind && null === $passing ) {
			$this->add( 'VAL-038', 'blocker', 'activity', $id, $title, 'cc.val.assignment.passing_missing', array(), __( 'This assignment is completed when passed, but has no points to pass. Set the points to pass or complete it when graded.', 'course-captain' ), 'settings.passing_points' );
		}
		if ( ! in_array( $type, array( 'file', 'text_and_file' ), true ) ) {
			return;
		}
		$own  = is_array( $settings['file_rules'] ?? null ) ? $settings['file_rules'] : array();
		$site = \CourseCaptain\Assignment\AssignmentFiles::rules( array() );
		if ( is_array( $own['allowlist'] ?? null ) ) {
			$foreign = array_values( array_diff( array_map( 'strval', $own['allowlist'] ), $site['allowlist'] ) );
			if ( array() !== $foreign ) {
				$this->add(
					'VAL-038',
					'blocker',
					'activity',
					$id,
					$title,
					'cc.val.assignment.file_types',
					array( 'types' => $foreign ),
					sprintf(
						/* translators: %s: comma-separated file types such as "svg, html" */
						__( 'The submission of this assignment is not set up: these file types are not allowed on this site: %s. Remove them.', 'course-captain' ),
						implode( ', ', $foreign )
					),
					'settings.file_rules.allowlist'
				);
			}
		}
		if ( array() === \CourseCaptain\Assignment\AssignmentFiles::rules( $settings )['allowlist'] ) {
			$this->add( 'VAL-038', 'blocker', 'activity', $id, $title, 'cc.val.assignment.no_file_types', array(), __( 'The submission of this assignment is not set up: no file type is allowed, so learners cannot upload a file.', 'course-captain' ), 'settings.file_rules.allowlist' );
		}
		if ( isset( $own['max_bytes'] ) && (int) $own['max_bytes'] > $site['max_bytes'] ) {
			$this->add(
				'VAL-038',
				'blocker',
				'activity',
				$id,
				$title,
				'cc.val.assignment.max_bytes',
				array(
					'limit'     => $site['max_bytes'],
					'max_bytes' => (int) $own['max_bytes'],
				),
				sprintf(
					/* translators: %s: file size such as "20 MB" */
					__( 'The submission of this assignment is not set up: the maximum file size is above the limit of this site (%s).', 'course-captain' ),
					size_format( $site['max_bytes'] )
				),
				'settings.file_rules.max_bytes'
			);
		}
	}

	/**
	 * VAL-039 (FU-PB-01, E-288): a course with an assignment and no trainer
	 * in the course team; submissions are then graded only by course
	 * managers.
	 *
	 * @param int $course_id Course.
	 * @param int $tasks     Assignments in the candidate.
	 * @return void
	 */
	private function assignment_staff( int $course_id, int $tasks ): void {
		if ( $tasks < 1 ) {
			return;
		}
		$db = Database::current();
		if ( null !== $db->scalar( $db->prepare( 'SELECT 1 FROM `' . $db->table( 'ccap_course_staff' ) . "` WHERE course_id = %d AND role = 'trainer' LIMIT 1", $course_id ) ) ) {
			return;
		}
		$this->add( 'VAL-039', 'notice', 'course', $course_id, (string) get_the_title( $course_id ), 'cc.val.assignment.no_trainer', array(), __( 'Nobody is entered as trainer for this course. Submissions are then graded only by course managers.', 'course-captain' ), 'staff' );
	}

	/**
	 * VAL-034/VAL-035 (FU-PB-01, R0-08 §2.3, R0-23 RV-07) against the
	 * published revision: a lesson whose activity type changed, and a lesson
	 * of a required module that the candidate drops although learners have
	 * progress on it.
	 *
	 * @param int $course_id Course.
	 * @return void
	 */
	private function revision_rules( int $course_id ): void {
		$json = CoursePublisher::current()->current_structure( $course_id );
		$live = null === $json ? null : json_decode( $json, true );
		if ( ! is_array( $live ) ) {
			return;
		}
		$candidate = array();
		$structure = CourseStructure::current();
		foreach ( $structure->modules( $course_id ) as $link ) {
			$module = get_post( $link['module_id'] );
			if ( ! $module instanceof \WP_Post || 'publish' !== $module->post_status ) {
				continue;
			}
			foreach ( $structure->lessons( $link['module_id'] ) as $lesson ) {
				if ( 'publish' === $lesson->post_status ) {
					$candidate[ (int) $lesson->ID ] = ActivityService::definition( (int) $lesson->ID )['type'];
				}
			}
		}
		$db = Database::current();
		foreach ( (array) ( $live['modules'] ?? array() ) as $module ) {
			foreach ( (array) ( $module['lessons'] ?? array() ) as $lesson ) {
				$id   = (int) ( $lesson['lesson_id'] ?? 0 );
				$type = (string) ( $lesson['activity_type'] ?? '' );
				if ( isset( $candidate[ $id ] ) ) {
					if ( '' !== $type && '' !== $candidate[ $id ] && $type !== $candidate[ $id ] ) {
						$this->add(
							'VAL-034',
							'blocker',
							'activity',
							$id,
							(string) get_the_title( $id ),
							'cc.val.activity.type_changed',
							array(
								'from' => $type,
								'to'   => $candidate[ $id ],
							),
							__( 'The type of a published lesson cannot be changed. Create a new lesson and archive the old one.', 'course-captain' ),
							'activity_type'
						);
					}
					continue;
				}
				if ( empty( $module['required'] ) ) {
					continue;
				}
				$learners = (int) $db->scalar( $db->prepare( 'SELECT COUNT(DISTINCT user_id) FROM `' . $db->table( 'ccap_activity_progress' ) . '` WHERE activity_id = %d AND course_id = %d', $id, $course_id ) );
				if ( $learners < 1 ) {
					continue;
				}
				$this->add(
					'VAL-035',
					'warning',
					'activity',
					$id,
					(string) get_the_title( $id ),
					'cc.val.activity.removed_with_progress',
					array( 'learners' => $learners ),
					sprintf(
						/* translators: %s: number of learners */
						_n( '%s learner has started or completed this removed lesson. The completion stays; open progress is dropped.', '%s learners have started or completed this removed lesson. Completions stay; open progress is dropped.', $learners, 'course-captain' ),
						number_format_i18n( $learners )
					)
				);
			}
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
				$this->question_details( $course_id, $question, $title, $revision );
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
			$this->exam_rule_checks( $course_id, (int) $id, $title, $rule );
		}
		$this->exam_references( $course_id );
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
	 * Questions in an evidence exam of the course (VAL-061), built once per run.
	 *
	 * @var array<int, true>|null
	 */
	private ?array $evidence_questions = null;

	/**
	 * Option, media, validity, revision and type details of a published
	 * pool question (FU-PB-01): VAL-046, VAL-057, VAL-059, VAL-061,
	 * VAL-064, VAL-065, VAL-069.
	 *
	 * @param int                  $course_id Course.
	 * @param int                  $question  Question.
	 * @param string               $title     Question title.
	 * @param array<string, mixed> $revision  Current revision (QuestionTypes shape).
	 * @return void
	 */
	private function question_details( int $course_id, int $question, string $title, array $revision ): void {
		$db       = Database::current();
		$type     = (string) ( $revision['question_type'] ?? '' );
		$settings = is_array( $revision['settings'] ?? null ) ? $revision['settings'] : array();
		if ( in_array( $type, array( QuestionTypes::SINGLE, QuestionTypes::MULTI, QuestionTypes::TRUE_FALSE ), true ) ) {
			foreach ( (array) ( $revision['answers'] ?? array() ) as $answer ) {
				$answer = (array) $answer;
				$text   = (string) ( $answer['text'] ?? '' );
				// An option is empty without visible text and without an image in it.
				if ( '' === (string) preg_replace( '/[\s\x{00A0}]+/u', '', html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ) ) && 0 === self::images_without_alt( $text )['total'] ) {
					$key = (string) ( $answer['key'] ?? '' );
					$this->add(
						'VAL-046',
						'blocker',
						'question',
						$question,
						$title,
						'cc.val.option.empty',
						array( 'key' => $key ),
						sprintf(
							/* translators: %s: option key such as B */
							__( 'Answer %s is empty. Enter a text or remove the answer.', 'course-captain' ),
							$key
						),
						'answers'
					);
				}
			}
		}
		$extra = (array) $db->row( $db->prepare( 'SELECT revision_no, change_class, image_required, valid_to, published_at FROM `' . $db->table( 'ccap_question_revision' ) . '` WHERE id = %d', (int) ( $revision['id'] ?? 0 ) ) );
		if ( '1' === (string) ( $extra['image_required'] ?? '0' ) && 0 === self::images_without_alt( (string) ( $revision['question_text'] ?? '' ) )['total'] ) {
			$linked = (int) $db->scalar( $db->prepare( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_content_media' ) . '` cm JOIN `' . $db->table( 'ccap_media' ) . "` m ON m.id = cm.media_id WHERE cm.object_type = 'question_revision' AND cm.object_id = %d AND cm.role <> 'solution' AND m.media_type = 'image'", (int) ( $revision['id'] ?? 0 ) ) );
			if ( 0 === $linked ) {
				$this->add( 'VAL-057', 'blocker', 'question', $question, $title, 'cc.val.question.image_missing', array(), __( 'The question requires an image, but none is attached. Add the image or clear "The question can only be solved with the image".', 'course-captain' ), 'image' );
			}
		}
		$valid_to = (string) ( $extra['valid_to'] ?? '' );
		if ( 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $valid_to ) ) {
			$today = gmdate( 'Y-m-d', $db->time() );
			$date  = (string) wp_date( (string) get_option( 'date_format' ), (int) strtotime( $valid_to . ' 12:00:00 UTC' ) );
			if ( $valid_to < $today ) {
				$this->add(
					'VAL-059',
					'warning',
					'question',
					$question,
					$title,
					'cc.val.question.expired',
					array( 'date' => $valid_to ),
					sprintf(
						/* translators: %s: date */
						__( 'This question was valid until %s and is no longer shown to learners. Extend the validity or replace the question.', 'course-captain' ),
						$date
					),
					'valid_to'
				);
			} elseif ( $valid_to <= gmdate( 'Y-m-d', $db->time() + 30 * DAY_IN_SECONDS ) ) {
				$this->add(
					'VAL-059',
					'notice',
					'question',
					$question,
					$title,
					'cc.val.question.expiring',
					array( 'date' => $valid_to ),
					sprintf(
						/* translators: %s: date */
						__( 'This question is valid until %s. After that date it is no longer shown to learners.', 'course-captain' ),
						$date
					),
					'valid_to'
				);
			}
		}
		if ( 'substantive' === ( $extra['change_class'] ?? '' ) && (int) ( $extra['revision_no'] ?? 0 ) > 1 && isset( $this->evidence_questions( $course_id )[ $question ] ) ) {
			$live = CoursePublisher::current()->current_revision( $course_id );
			if ( null !== $live && (string) ( $extra['published_at'] ?? '' ) > (string) $live['published_at'] ) {
				$this->add( 'VAL-061', 'notice', 'question', $question, $title, 'cc.val.question.changed_solution', array( 'revision' => (int) $extra['revision_no'] ), __( 'The solution of this question was changed after the last course revision. Exam attempts that are already running keep the old version.', 'course-captain' ) );
			}
		}
		if ( QuestionTypes::NUMERIC === $type ) {
			$this->numeric_details( $question, $title, $settings );
		}
		if ( QuestionTypes::CLOZE === $type ) {
			$case = ! empty( $settings['case_sensitive'] );
			foreach ( is_array( $settings['gaps'] ?? null ) ? $settings['gaps'] : array() as $gap ) {
				$seen = array();
				foreach ( is_array( $gap['accepted'] ?? null ) ? $gap['accepted'] : array() as $accepted ) {
					$norm = QuestionTypes::normalize( (string) $accepted, $case );
					if ( '' === $norm ) {
						continue;
					}
					if ( isset( $seen[ $norm ] ) ) {
						$this->add(
							'VAL-069',
							'notice',
							'question',
							$question,
							$title,
							'cc.val.cloze.duplicate_answer',
							array(
								'a'   => $seen[ $norm ],
								'b'   => (string) $accepted,
								'gap' => (string) ( $gap['id'] ?? '' ),
							),
							sprintf(
								/* translators: 1: gap ID, 2: accepted answer, 3: equivalent accepted answer */
								__( 'Gap %1$s: "%2$s" and "%3$s" count as the same answer; one is enough.', 'course-captain' ),
								(string) ( $gap['id'] ?? '' ),
								$seen[ $norm ],
								(string) $accepted
							),
							'settings.gaps'
						);
						continue;
					}
					$seen[ $norm ] = (string) $accepted;
				}
			}
		}
	}

	/**
	 * VAL-064 / VAL-065 on a valid numeric question (VAL-063 covers invalid values).
	 *
	 * @param int                  $question Question.
	 * @param string               $title    Question title.
	 * @param array<string, mixed> $settings Settings.
	 * @return void
	 */
	private function numeric_details( int $question, string $title, array $settings ): void {
		$target    = QuestionTypes::to_micro( (string) ( $settings['target'] ?? '' ) );
		$tolerance = QuestionTypes::to_micro( (string) ( $settings['tolerance'] ?? '' ) );
		$kind      = (string) ( $settings['tolerance_type'] ?? '' );
		if ( null === $target || null === $tolerance || $tolerance < 0 || ! in_array( $kind, array( 'absolute', 'relative' ), true ) ) {
			return;
		}
		if ( 'relative' === $kind && 0 === $target ) {
			$this->add( 'VAL-064', 'warning', 'question', $question, $title, 'cc.val.numeric.relative_zero', array(), __( 'A percentage deviation from 0 is always 0. Use a fixed deviation.', 'course-captain' ), 'settings.tolerance_type' );
		} elseif ( 0 === $tolerance && 0 !== $target % 1000000 ) {
			$value = trim( (string) $settings['target'] );
			$this->add(
				'VAL-064',
				'warning',
				'question',
				$question,
				$title,
				'cc.val.numeric.zero_tolerance',
				array( 'value' => $value ),
				sprintf(
					/* translators: %s: correct value */
					__( 'With a tolerance of 0, only exactly %s counts as correct. Allow a small deviation if rounded answers should count.', 'course-captain' ),
					$value
				),
				'settings.tolerance'
			);
		}
		if ( '' === trim( (string) ( $settings['unit'] ?? '' ) ) ) {
			$this->add( 'VAL-065', 'notice', 'question', $question, $title, 'cc.val.numeric.unit_missing', array(), __( 'Without a unit, learners do not know in which unit to answer.', 'course-captain' ), 'settings.unit' );
		}
	}

	/**
	 * FU-PB-01 exam rule checks (R0-22 §1.4): VAL-077, VAL-078, VAL-080,
	 * VAL-088, VAL-091, VAL-095 and VAL-096 on one rule.
	 *
	 * @param int                  $course_id Course.
	 * @param int                  $id        Rule.
	 * @param string               $title     Rule title.
	 * @param array<string, mixed> $rule      Rule from {@see ExamRules::get()}.
	 * @return void
	 */
	private function exam_rule_checks( int $course_id, int $id, string $title, array $rule ): void {
		$settings = (array) $rule['settings'];
		$sections = $this->exam_sections( $course_id, $rule );
		$passing  = is_array( $rule['passing_rule'] ) && array() === ExamRules::validate_passing_rule( $rule['passing_rule'] ) ? $rule['passing_rule'] : null;
		if ( null !== $passing && 2 * (int) $passing['min_ratio']['num'] < (int) $passing['min_ratio']['den'] ) {
			$percent = intdiv( 100 * (int) $passing['min_ratio']['num'], (int) $passing['min_ratio']['den'] );
			$this->add(
				'VAL-077',
				'notice',
				'exam_rule',
				$id,
				$title,
				'cc.val.exam.passing_low',
				array( 'percent' => $percent ),
				sprintf(
					/* translators: %s: pass mark in percent */
					__( 'The pass mark of %s %% is below half.', 'course-captain' ),
					number_format_i18n( $percent )
				),
				'passing_rule.min_ratio'
			);
		}
		if ( null !== $passing && 'variants' !== ExamRules::form_mode( $rule ) ) {
			$this->exam_select_all( $id, $title, $passing, $sections );
		}
		$limit = $rule['time_limit_seconds'];
		$drawn = array_sum( array_column( $sections, 'count' ) );
		if ( null !== $limit && (int) $limit > 0 && (int) $limit <= 86400 && $drawn > 0 && (int) $limit < 10 * $drawn ) {
			$this->add(
				'VAL-080',
				'warning',
				'exam_rule',
				$id,
				$title,
				'cc.val.exam.time_per_question',
				array(
					'questions' => $drawn,
					'seconds'   => (int) $limit,
				),
				sprintf(
					/* translators: 1: number of questions, 2: time limit in seconds */
					_n( '%1$s question in %2$s seconds: that is less than 10 seconds per question.', '%1$s questions in %2$s seconds: that is less than 10 seconds per question.', $drawn, 'course-captain' ),
					number_format_i18n( $drawn ),
					number_format_i18n( (int) $limit )
				),
				'time_limit_seconds'
			);
		}
		$this->exam_overlap( $id, $sections );
		$policy = (array) ( $settings['attempt_policy'] ?? array() );
		if ( null !== ( $policy['max_attempts'] ?? null ) && (int) $policy['max_attempts'] < 1 ) {
			$this->add( 'VAL-091', 'blocker', 'exam_rule', $id, $title, 'cc.val.exam.attempts', array( 'field' => 'max_attempts' ), __( 'The number of attempts must be at least 1 or unlimited.', 'course-captain' ), 'settings.attempt_policy.max_attempts' );
		}
		if ( (int) ( $policy['cooldown_seconds'] ?? 0 ) < 0 ) {
			$this->add( 'VAL-091', 'blocker', 'exam_rule', $id, $title, 'cc.val.exam.attempts', array( 'field' => 'cooldown_seconds' ), __( 'The waiting time between attempts cannot be negative.', 'course-captain' ), 'settings.attempt_policy.cooldown_seconds' );
		}
		if ( 'evidence' === ( $settings['purpose'] ?? 'evidence' ) && ! empty( $settings['open_text_in_score'] ) ) {
			$this->exam_open_text( $course_id, $id, $title, $rule, $sections );
		}
		if ( 'always' === ( $settings['feedback']['feedback_visibility'] ?? null ) ) {
			$this->add( 'VAL-096', 'notice', 'exam_rule', $id, $title, 'cc.val.exam.feedback_always', array(), __( 'There are no solutions during a scored exam. “Always” acts like “after submission” here.', 'course-captain' ), 'settings.feedback.feedback_visibility' );
		}
	}

	/**
	 * Questions the course's evidence exams can show (VAL-061): pools of
	 * the blueprint modules of evidence rules plus the fixed variants.
	 *
	 * @param int $course_id Course.
	 * @return array<int, true>
	 */
	private function evidence_questions( int $course_id ): array {
		if ( null !== $this->evidence_questions ) {
			return $this->evidence_questions;
		}
		$db      = Database::current();
		$rules   = ExamRules::current();
		$modules = array();
		$found   = false;
		foreach ( $db->wpdb()->get_col( $db->prepare( 'SELECT id FROM `' . $db->table( 'ccap_exam_rule' ) . "` WHERE course_id = %d AND status IN ('draft', 'published')", $course_id ) ) as $id ) {
			$rule = (array) $rules->get( (int) $id );
			if ( 'evidence' !== ( $rule['settings']['purpose'] ?? 'evidence' ) ) {
				continue;
			}
			$found = true;
			foreach ( (array) ( $rule['blueprints'] ?? array() ) as $blueprint ) {
				$modules[] = (int) $blueprint['module_id'];
			}
		}
		$ids = array();
		if ( $found ) {
			$modules = array_values( array_unique( $modules ) );
			if ( array() !== $modules ) {
				$ids = $db->wpdb()->get_col( 'SELECT question_id FROM `' . $db->table( 'ccap_module_question' ) . '` WHERE module_id IN (' . implode( ',', $modules ) . ')' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integer list.
			}
			$ids = array_merge( $ids, $db->wpdb()->get_col( $db->prepare( 'SELECT q.question_id FROM `' . $db->table( 'ccap_exam_variant_question' ) . '` q JOIN `' . $db->table( 'ccap_exam_variant' ) . "` v ON v.id = q.variant_id WHERE v.course_id = %d AND v.status <> 'retired'", $course_id ) ) );
		}
		$this->evidence_questions = array_fill_keys( array_map( 'intval', $ids ), true );
		return $this->evidence_questions;
	}

	/**
	 * VAL-070…VAL-072 on the rule reference (`rule_uid`) of each published
	 * exam activity: missing or not a rule of this course, retired or
	 * archived, still a draft.
	 *
	 * @param int $course_id Course.
	 * @return void
	 */
	private function exam_references( int $course_id ): void {
		if ( ! \CourseCaptain\Settings\Modules::activity_enabled( 'exam' ) ) {
			return;
		}
		$db        = Database::current();
		$table     = $db->table( 'ccap_exam_rule' );
		$structure = CourseStructure::current();
		$current   = null;
		foreach ( $structure->modules( $course_id ) as $link ) {
			foreach ( $structure->lessons( $link['module_id'] ) as $lesson ) {
				if ( 'publish' !== $lesson->post_status ) {
					continue;
				}
				$definition = ActivityService::definition( (int) $lesson->ID );
				if ( 'exam' !== $definition['type'] ) {
					continue;
				}
				$uid  = $definition['settings']['rule_uid'] ?? '';
				$rule = is_string( $uid ) && '' !== $uid ? $db->row( $db->prepare( "SELECT version, status FROM `{$table}` WHERE uid = %s AND course_id = %d", $uid, $course_id ) ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name.
				if ( null === $rule ) {
					$this->add(
						'VAL-070',
						'blocker',
						'activity',
						(int) $lesson->ID,
						$lesson->post_title,
						'cc.val.exam.rule_missing',
						array(),
						sprintf(
							/* translators: %s: lesson title */
							__( 'The exam "%s" is not linked to an exam rule of this course. Choose a rule in the lesson settings.', 'course-captain' ),
							$lesson->post_title
						),
						'settings.rule_uid'
					);
					continue;
				}
				$version = (string) $rule['version'];
				if ( in_array( (string) $rule['status'], array( 'retired', 'archived' ), true ) ) {
					$current ??= (string) $db->scalar( $db->prepare( "SELECT version FROM `{$table}` WHERE course_id = %d AND status = 'published' ORDER BY id DESC LIMIT 1", $course_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name.
					$this->add(
						'VAL-071',
						'blocker',
						'activity',
						(int) $lesson->ID,
						$lesson->post_title,
						'cc.val.exam.rule_retired',
						array(
							'current' => $current,
							'rule'    => $version,
						),
						'' === $current
							? sprintf(
								/* translators: %s: rule version */
								__( 'The exam rule %s is no longer in force. Publish a new version and choose it in the lesson settings.', 'course-captain' ),
								$version
							)
							: sprintf(
								/* translators: 1: rule version, 2: current rule version */
								__( 'The exam rule %1$s is no longer in force. Choose the current version %2$s in the lesson settings.', 'course-captain' ),
								$version,
								$current
							),
						'settings.rule_uid'
					);
				} elseif ( 'draft' === (string) $rule['status'] ) {
					$this->add(
						'VAL-072',
						'notice',
						'activity',
						(int) $lesson->ID,
						$lesson->post_title,
						'cc.val.exam.rule_draft',
						array( 'rule' => $version ),
						sprintf(
							/* translators: %s: rule version */
							__( 'The exam rule %s is still a draft. Learners can take the exam only once the rule is published.', 'course-captain' ),
							$version
						),
						'settings.rule_uid'
					);
				}
			}
		}
	}

	/**
	 * Blueprint sections of a rule that draw from a module of the course,
	 * in blueprint order, with their pool (scorable, as VAL-085 counts it).
	 *
	 * @param int                  $course_id Course.
	 * @param array<string, mixed> $rule      Rule.
	 * @return list<array{module: int, count: int, points: int, pool: array<int, int>}>
	 */
	private function exam_sections( int $course_id, array $rule ): array {
		$relations = new Relations( Database::current() );
		$out       = array();
		foreach ( (array) $rule['blueprints'] as $blueprint ) {
			$module = (int) $blueprint['module_id'];
			$count  = (int) $blueprint['question_count'];
			if ( $count < 1 || ! in_array( $course_id, $relations->courses_of_module( $module ), true ) ) {
				continue;
			}
			$meta  = json_decode( (string) $blueprint['rules'], true );
			$out[] = array(
				'module' => $module,
				'count'  => $count,
				'points' => max( 1, (int) ( is_array( $meta ) ? ( $meta['points'] ?? 1 ) : 1 ) ),
				'pool'   => QuestionRepository::current()->pool_revisions( $module, true, true ),
			);
		}
		return $out;
	}

	/**
	 * VAL-078 (R0-08 §3.2, INV-E-008): someone who ticks every option of
	 * every question passes. Upper bound over all draws: per section the
	 * best `k` questions by the points that "select all" earns with the
	 * question's scoring; only choice types earn points this way. The
	 * parts of the rule must be reached as well.
	 *
	 * @param int                                                                      $id       Rule.
	 * @param string                                                                   $title    Rule title.
	 * @param array<string, mixed>                                                     $passing  Valid passing rule.
	 * @param list<array{module: int, count: int, points: int, pool: array<int, int>}> $sections Sections.
	 * @return void
	 */
	private function exam_select_all( int $id, string $title, array $passing, array $sections ): void {
		$choice    = array( QuestionTypes::SINGLE, QuestionTypes::TRUE_FALSE, QuestionTypes::MULTI );
		$revisions = QuestionRepository::current()->revisions( array_values( array_merge( array(), ...array_map( static fn( array $s ): array => array_values( $s['pool'] ), $sections ) ) ) );
		$best      = array();
		$max       = array();
		$affected  = array();
		foreach ( $sections as $section ) {
			$scores = array();
			foreach ( $section['pool'] as $question => $revision_id ) {
				$revision = (array) ( $revisions[ $revision_id ] ?? array() );
				$score    = 0;
				if ( in_array( $revision['question_type'] ?? '', $choice, true ) ) {
					$keys  = array_map( static fn( $a ): string => (string) ( (array) $a )['key'], (array) ( $revision['answers'] ?? array() ) );
					$score = QuestionTypes::evaluate( $revision, $keys, array(), 1000 )->points_milli;
				}
				if ( $score > 0 ) {
					$affected[] = (int) $question;
				}
				$scores[] = $score;
			}
			rsort( $scores );
			$k = min( $section['count'], count( $scores ) );
			if ( 0 === $k ) {
				continue;
			}
			$best[ $section['module'] ] = array_sum( array_slice( $scores, 0, $k ) ) * $section['points'];
			$max[ $section['module'] ]  = $k * 1000 * $section['points'];
		}
		if ( array() === $max || array() === $affected || ! self::ratio_reached( array_sum( $best ), array_sum( $max ), $passing['min_ratio'] ) ) {
			return;
		}
		foreach ( ExamRules::parts( $passing ) as $part ) {
			$in = array_flip( $part['sections'] );
			if ( array() !== array_intersect_key( $max, $in ) && ! self::ratio_reached( array_sum( array_intersect_key( $best, $in ) ), array_sum( array_intersect_key( $max, $in ) ), $part['min_ratio'] ) ) {
				return;
			}
		}
		$affected = array_values( array_unique( $affected ) );
		sort( $affected );
		$this->add( 'VAL-078', 'blocker', 'exam_rule', $id, $title, 'cc.val.exam.select_all_passes', array( 'questions' => $affected ), __( 'Anyone who ticks every option of every question passes this exam. Check questions whose options are all correct.', 'course-captain' ), 'passing_rule.min_ratio' );
	}

	/**
	 * Whether `points / max` reaches `num / den` (integers, R0-08 §4.1).
	 *
	 * @param int                $points Points.
	 * @param int                $max    Maximum.
	 * @param array<string, int> $ratio  `num`, `den`.
	 * @return bool
	 */
	private static function ratio_reached( int $points, int $max, array $ratio ): bool {
		return $max > 0 && $points * (int) $ratio['den'] >= (int) $ratio['num'] * $max;
	}

	/**
	 * VAL-088: pools of two sections overlap. Counted with the questions of
	 * earlier sections excluded, in section order (ES:237-252).
	 *
	 * @param int                                                                      $id       Rule.
	 * @param list<array{module: int, count: int, points: int, pool: array<int, int>}> $sections Sections.
	 * @return void
	 */
	private function exam_overlap( int $id, array $sections ): void {
		foreach ( $sections as $b => $later ) {
			$earlier = array_slice( $sections, 0, $b );
			if ( array() === $earlier ) {
				continue;
			}
			$left = count( array_diff_key( $later['pool'], ...array_map( static fn( array $s ): array => $s['pool'], $earlier ) ) );
			foreach ( $earlier as $first ) {
				$shared = count( array_intersect_key( $first['pool'], $later['pool'] ) );
				if ( 0 === $shared ) {
					continue;
				}
				$a = wp_strip_all_tags( (string) get_the_title( $first['module'] ) );
				$c = wp_strip_all_tags( (string) get_the_title( $later['module'] ) );
				$this->add(
					'VAL-088',
					'notice',
					'blueprint',
					$later['module'],
					$c,
					'cc.val.exam.pool_overlap',
					array(
						'module'    => $first['module'],
						'remaining' => $left,
						'rule'      => $id,
						'shared'    => $shared,
					),
					sprintf(
						/* translators: 1: first module, 2: second module, 3: shared questions, 4: questions left for the second module */
						_n( 'Modules %1$s and %2$s share %3$s question. %4$s remain for %2$s.', 'Modules %1$s and %2$s share %3$s questions. %4$s remain for %2$s.', $shared, 'course-captain' ),
						$a,
						$c,
						number_format_i18n( $shared ),
						number_format_i18n( $left )
					)
				);
			}
		}
	}

	/**
	 * VAL-095 (R0-08 §3.3): an evidence exam scores self-assessment
	 * questions (`open_text` with `open_text_in_score`). Looks at the
	 * blueprint pools and, unless the rule draws only at random, at the
	 * published fixed variants of the course.
	 *
	 * @param int                                                                      $course_id Course.
	 * @param int                                                                      $id        Rule.
	 * @param string                                                                   $title     Rule title.
	 * @param array<string, mixed>                                                     $rule      Rule.
	 * @param list<array{module: int, count: int, points: int, pool: array<int, int>}> $sections  Sections.
	 * @return void
	 */
	private function exam_open_text( int $course_id, int $id, string $title, array $rule, array $sections ): void {
		$current = array();
		foreach ( $sections as $section ) {
			$current += $section['pool'];
		}
		if ( 'random' !== ExamRules::form_mode( $rule ) ) {
			$db = Database::current();
			foreach ( $db->rows( $db->prepare( 'SELECT q.id, q.current_revision_id FROM `' . $db->table( 'ccap_exam_variant_question' ) . '` v JOIN `' . $db->table( 'ccap_exam_variant' ) . '` e ON e.id = v.variant_id JOIN `' . $db->table( 'ccap_question' ) . "` q ON q.id = v.question_id WHERE e.course_id = %d AND e.status = 'published'", $course_id ) ) as $row ) {
				$current[ (int) $row['id'] ] = (int) $row['current_revision_id'];
			}
		}
		$open = 0;
		foreach ( QuestionRepository::current()->revisions( array_values( $current ) ) as $revision ) {
			if ( QuestionTypes::OPEN_TEXT === ( $revision['question_type'] ?? '' ) ) {
				++$open;
			}
		}
		if ( 0 === $open ) {
			return;
		}
		$this->add(
			'VAL-095',
			'warning',
			'exam_rule',
			$id,
			$title,
			'cc.val.exam.open_text_scored',
			array( 'questions' => $open ),
			sprintf(
				/* translators: %s: number of self-assessment questions */
				_n( 'The pools of this evidence exam hold %s self-assessment question that counts towards the result. Remove it from the pool or acknowledge this warning.', 'The pools of this evidence exam hold %s self-assessment questions that count towards the result. Remove them from the pool or acknowledge this warning.', $open, 'course-captain' ),
				number_format_i18n( $open )
			),
			'settings.open_text_in_score'
		);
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
	 * Active media of the course (FU-PB-01): media linked to the course, its
	 * modules, published lessons and the current revisions of the pool
	 * questions, once per medium with the first object that uses it.
	 * `bound` = linked to content behind the access gate (module, lesson,
	 * question), not only to the course itself (catalogue).
	 *
	 * @param int $course_id Course.
	 * @return array<int, array<string, mixed>> Rows of `ccap_media` plus `bound`.
	 */
	private function course_media( int $course_id ): array {
		$db      = Database::current();
		$objects = array( array( 'course', $course_id ) );
		foreach ( CourseStructure::current()->modules( $course_id ) as $link ) {
			$module    = (int) $link['module_id'];
			$objects[] = array( 'module', $module );
			foreach ( CourseStructure::current()->lessons( $module ) as $lesson ) {
				if ( 'publish' === $lesson->post_status ) {
					$objects[] = array( 'lesson', (int) $lesson->ID );
				}
			}
			$revisions = $db->wpdb()->get_col( $db->prepare( 'SELECT q.current_revision_id FROM `' . $db->table( 'ccap_module_question' ) . '` mq JOIN `' . $db->table( 'ccap_question' ) . "` q ON q.id = mq.question_id WHERE mq.module_id = %d AND q.status <> 'archived' AND q.current_revision_id IS NOT NULL ORDER BY q.id", $module ) );
			foreach ( $revisions as $revision ) {
				$objects[] = array( 'question_revision', (int) $revision );
			}
		}
		$out = array();
		foreach ( $objects as $object ) {
			$rows = $db->rows( $db->prepare( 'SELECT m.id, m.attachment_id, m.storage_key, m.package_path, m.mime_type, m.size_bytes, m.sha256, m.access, m.source_system, m.rights_status, m.license_reference FROM `' . $db->table( 'ccap_content_media' ) . '` cm JOIN `' . $db->table( 'ccap_media' ) . "` m ON m.id = cm.media_id WHERE cm.object_type = %s AND cm.object_id = %d AND m.status = 'active' ORDER BY cm.sort_order, m.id", $object[0], $object[1] ) );
			foreach ( $rows as $row ) {
				$id = (int) $row['id'];
				if ( isset( $out[ $id ] ) ) {
					$out[ $id ]['bound'] = $out[ $id ]['bound'] || 'course' !== $object[0];
					continue;
				}
				$out[ $id ] = $row + array( 'bound' => 'course' !== $object[0] );
			}
		}
		return $out;
	}

	/**
	 * VAL-106…VAL-109 (R0-22 "Medium und Rechte", R0-10 §3.2 V4, E-65) on
	 * the media of the course: a foreign licence that ends within 30 days
	 * (VAL-106, notice), a missing file or a file whose size or SHA-256
	 * differs from the media row (VAL-107, blocker), a type outside the
	 * allowlist or an extension that does not match the stored or detected
	 * MIME type (VAL-108, blocker; allowlist = upload types of
	 * {@see \CourseCaptain\Activity\MediaLibrary::allowed_mime_types()} and
	 * package types of {@see \CourseCaptain\Import\PackageValidator}) and a
	 * medium of gated content in the storage class `public` (VAL-109,
	 * warning).
	 *
	 * @param int $course_id Course.
	 * @return void
	 */
	private function media_files( int $course_id ): void {
		$db      = Database::current();
		$today   = gmdate( 'Y-m-d', $db->time() );
		$horizon = gmdate( 'Y-m-d', $db->time() + 30 * DAY_IN_SECONDS );
		$rights  = \CourseCaptain\Import\Rights::current();
		$package = \CourseCaptain\Import\PackageValidator::MEDIA_TYPES;
		$allowed = array_values( array_unique( array_merge( \CourseCaptain\Activity\MediaLibrary::allowed_mime_types(), array_values( $package ) ) ) );
		foreach ( $this->course_media( $course_id ) as $id => $row ) {
			$attachment = (int) $row['attachment_id'];
			$path       = $attachment > 0 ? (string) get_attached_file( $attachment, true ) : '';
			$name       = basename( '' !== $path ? $path : (string) ( $row['package_path'] ?? $row['storage_key'] ?? '' ) );
			$title      = $attachment > 0 && '' !== (string) get_the_title( $attachment ) ? (string) get_the_title( $attachment ) : ( '' !== $name ? $name : '#' . $id );
			$mime       = (string) $row['mime_type'];
			$license    = (array) json_decode( (string) ( $row['license_reference'] ?? '' ), true );
			$until      = is_scalar( $license['valid_until'] ?? null ) ? (string) $license['valid_until'] : '';
			if ( 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $until ) && $until >= $today && $until <= $horizon && $rights->media_foreign( (string) $row['source_system'], (string) $row['rights_status'] ) ) {
				$this->add(
					'VAL-106',
					'notice',
					'media',
					$id,
					$title,
					'cc.val.media.license_ending',
					array( 'date' => $until ),
					/* translators: 1: title of the file, 2: date */
					sprintf( __( 'The licence for "%1$s" ends on %2$s.', 'course-captain' ), $title, date_i18n( (string) get_option( 'date_format' ), (int) strtotime( $until . ' 00:00:00 UTC' ), true ) ),
					'license.valid_until'
				);
			}
			$exists = '' !== $path && is_file( $path );
			if ( ! $exists || (int) filesize( $path ) !== (int) $row['size_bytes'] || ! hash_equals( strtolower( (string) $row['sha256'] ), (string) hash_file( 'sha256', $path ) ) ) {
				/* translators: %s: title of the file */
				$this->add( 'VAL-107', 'blocker', 'media', $id, $title, 'cc.val.media.file_missing', array( 'reason' => $exists ? 'differs' : 'missing' ), sprintf( __( 'The file "%s" is missing or damaged. Upload it again.', 'course-captain' ), $title ) );
			}
			$parts = explode( '.', strtolower( $name ) );
			$ext   = count( $parts ) > 1 ? (string) end( $parts ) : '';
			if ( isset( $package[ $ext ] ) ) {
				$type_ok = $package[ $ext ] === $mime && ( ! $exists || null === \CourseCaptain\Import\PackageValidator::file_error( $name, $path ) );
			} else {
				$type_ok = '' !== $ext && wp_check_filetype( $name )['type'] === $mime;
			}
			if ( ! in_array( $mime, $allowed, true ) || ( '' !== $name && ! $type_ok ) ) {
				/* translators: 1: title of the file, 2: MIME type such as image/svg+xml */
				$this->add( 'VAL-108', 'blocker', 'media', $id, $title, 'cc.val.media.file_type', array( 'mime' => $mime ), sprintf( __( '"%1$s" has a file type that is not allowed (%2$s). Remove the file or upload it in an allowed format.', 'course-captain' ), $title, '' === $mime ? '?' : $mime ) );
			}
			if ( $row['bound'] && 'public' === (string) $row['access'] ) {
				/* translators: %s: title of the file */
				$this->add( 'VAL-109', 'warning', 'media', $id, $title, 'cc.val.media.public_storage', array(), sprintf( __( '"%s" can be opened publicly, although it belongs to protected course content. Store it as protected.', 'course-captain' ), $title ), 'access' );
			}
		}
	}

	/**
	 * VAL-112…VAL-114 (R0-22 "Medium und Rechte", R0-10 §5, E-45a) on the
	 * video lessons whose address lies on a foreign host
	 * ({@see \CourseCaptain\Activity\ExternalMedia}): in the default mode
	 * `always_load` one notice per service, which is loaded without consent
	 * (VAL-112 a); in `click_to_load` without the WP Consent API one notice
	 * that learners load each medium by click (VAL-112 b). A completion rule
	 * `position_ratio` on an embedded service (YouTube/Vimeo, no player API)
	 * or on any foreign video in `link_only` is a warning (VAL-113). In
	 * `click_to_load` a lesson without an own poster medium is a notice: the
	 * placeholder shows a neutral graphic (VAL-114).
	 *
	 * @param int $course_id Course.
	 * @return void
	 */
	private function external_media( int $course_id ): void {
		$mode     = \CourseCaptain\Activity\ExternalMedia::mode();
		$db       = Database::current();
		$services = array();
		foreach ( CourseStructure::current()->modules( $course_id ) as $link ) {
			foreach ( CourseStructure::current()->lessons( (int) $link['module_id'] ) as $lesson ) {
				if ( 'publish' !== $lesson->post_status ) {
					continue;
				}
				$definition = ActivityService::definition( (int) $lesson->ID );
				$url        = (string) ( $definition['settings']['url'] ?? '' );
				if ( 'video' !== $definition['type'] || ! empty( $definition['settings']['placeholder'] ) || ! \CourseCaptain\Activity\SettingsSchema::is_https_url( $url ) ) {
					continue;
				}
				$host = \CourseCaptain\Activity\ExternalMedia::foreign_hosts( array( $url ) )[0] ?? null;
				if ( null === $host ) {
					continue;
				}
				$service              = \CourseCaptain\Activity\ExternalMedia::service( $host )['name'];
				$services[ $service ] = true;
				$embedded             = null !== \CourseCaptain\Activity\ExternalMedia::embed_url( $url );
				if ( 'position_ratio' === ( $definition['rule']['type'] ?? '' ) && ( $embedded || \CourseCaptain\Activity\ExternalMedia::LINK_ONLY === $mode ) ) {
					/* translators: %s: name of the video service such as YouTube */
					$this->add( 'VAL-113', 'warning', 'activity', (int) $lesson->ID, $lesson->post_title, 'cc.val.external.no_position', array( 'provider' => $service ), sprintf( __( '%s does not report the playback position. Learners can only confirm the lesson. Use completion by confirmation.', 'course-captain' ), $service ), 'completion_rule' );
				}
				if ( \CourseCaptain\Activity\ExternalMedia::CLICK_TO_LOAD === $mode && null === $db->scalar( $db->prepare( 'SELECT 1 FROM `' . $db->table( 'ccap_content_media' ) . "` WHERE object_type = 'lesson' AND object_id = %d AND role = 'poster' LIMIT 1", (int) $lesson->ID ) ) ) {
					$this->add( 'VAL-114', 'notice', 'activity', (int) $lesson->ID, $lesson->post_title, 'cc.val.external.poster', array(), __( 'Without an own preview image the placeholder shows a neutral graphic.', 'course-captain' ), 'poster' );
				}
			}
		}
		if ( array() === $services ) {
			return;
		}
		$title = (string) get_the_title( $course_id );
		if ( \CourseCaptain\Activity\ExternalMedia::ALWAYS_LOAD === $mode ) {
			foreach ( array_keys( $services ) as $service ) {
				/* translators: %s: name of the video service such as YouTube */
				$this->add( 'VAL-112', 'notice', 'course', $course_id, $title, 'cc.val.external.no_consent', array( 'provider' => (string) $service ), sprintf( __( '%s is loaded without consent when learners open the lesson. Name the service in your privacy policy.', 'course-captain' ), (string) $service ) );
			}
		} elseif ( \CourseCaptain\Activity\ExternalMedia::CLICK_TO_LOAD === $mode && ! \CourseCaptain\Activity\ExternalMedia::consent()['consent_api'] ) {
			$this->add( 'VAL-112', 'notice', 'course', $course_id, $title, 'cc.val.external.no_consent_tool', array(), __( 'No consent tool is connected. Learners load external media one by one with a click.', 'course-captain' ) );
		}
	}

	/**
	 * VAL-122, VAL-125, VAL-126, VAL-128 (R0-22 "Freischaltung,
	 * Voraussetzungen, Erreichbarkeit"), simulated for a newly enrolled
	 * learner with full access. Prerequisites are module rules; an activity
	 * or exam prerequisite counts as an edge to the module of that lesson.
	 * Drip days per module as {@see \CourseCaptain\Access\ContentGate}
	 * computes them (strongest rule, else the drip plan).
	 *
	 * - VAL-122 (blocker): `passed_exam` on an exam that cannot be passed
	 *   (rule missing, a blocker on the rule, or a blueprint that can only
	 *   run reduced or not at all);
	 * - VAL-125 (notice): a module unlocks by drip before a module it requires;
	 * - VAL-126 (notice): an exam is open before a blueprint module unlocks;
	 * - VAL-128 (warning): a prerequisite chain longer than 50 steps or more
	 *   than 500 prerequisites.
	 *
	 * @param int $course_id Course.
	 * @return void
	 */
	private function unlock( int $course_id ): void {
		$links = \CourseCaptain\Access\ContentGate::current()->course_modules( $course_id );
		if ( array() === $links ) {
			return;
		}
		$plan  = EffectiveSettings::resolve( 'enrollment.default_drip_days' )['value'];
		$plan  = is_int( $plan ) && $plan > 0 ? $plan : 0;
		$drip  = array();
		$index = 0;
		foreach ( $links as $module => $link ) {
			$drip[ $module ] = null === $link['drip'] ? $index * $plan : max( 0, (int) $link['drip']['limit_value'] );
			++$index;
		}
		$edges = array();
		$count = 0;
		foreach ( $links as $module => $link ) {
			$rules = null === $link['rules'] ? array() : (array) ( json_decode( (string) $link['rules'], true )['prerequisites'] ?? array() );
			foreach ( $rules as $rule ) {
				$type   = (string) ( $rule['type'] ?? '' );
				$ref    = (int) ( $rule['id'] ?? 0 );
				$target = 'completed_module' === $type ? $ref : 0;
				if ( in_array( $type, array( 'completed_activity', 'passed_exam' ), true ) ) {
					$lesson = get_post( $ref );
					$target = $lesson instanceof \WP_Post && 'publish' === $lesson->post_status ? (int) $lesson->post_parent : 0;
				}
				if ( ! isset( $links[ $target ] ) ) {
					continue;
				}
				++$count;
				$edges[ $module ][ $target ] = true;
				if ( 'passed_exam' === $type ) {
					$exam = $this->unpassable_exam( $course_id, $ref );
					if ( null !== $exam ) {
						$this->add(
							'VAL-122',
							'blocker',
							'module',
							$module,
							(string) get_the_title( $module ),
							'cc.val.prerequisite.exam_unpassable',
							array( 'exam' => $ref ),
							/* translators: 1: module title, 2: exam lesson title */
							sprintf( __( '"%1$s" can never be reached because the exam "%2$s" cannot be passed. Correct the exam first.', 'course-captain' ), (string) get_the_title( $module ), $exam )
						);
					}
				}
				if ( $drip[ $target ] > $drip[ $module ] ) {
					$this->add(
						'VAL-125',
						'notice',
						'module',
						$module,
						(string) get_the_title( $module ),
						'cc.val.prerequisite.drip_order',
						array(
							'day'          => $drip[ $module ],
							'required'     => $target,
							'required_day' => $drip[ $target ],
						),
						/* translators: 1: module title, 2: day, 3: title of the required module, 4: day */
						sprintf( __( '"%1$s" is visible from day %2$s, but can only be worked on after "%3$s" (from day %4$s).', 'course-captain' ), (string) get_the_title( $module ), number_format_i18n( $drip[ $module ] ), (string) get_the_title( $target ), number_format_i18n( $drip[ $target ] ) )
					);
				}
			}
		}
		$this->exam_drip( $course_id, $drip );
		$depth   = array();
		$walk    = function ( int $node ) use ( &$walk, &$depth, $edges ): int {
			if ( isset( $depth[ $node ] ) ) {
				return max( 0, $depth[ $node ] );
			}
			$depth[ $node ] = -1;
			$best           = 0;
			foreach ( array_keys( $edges[ $node ] ?? array() ) as $next ) {
				$best = max( $best, 1 + $walk( (int) $next ) );
			}
			$depth[ $node ] = $best;
			return $best;
		};
		$longest = 0;
		foreach ( array_keys( $edges ) as $node ) {
			$longest = max( $longest, $walk( (int) $node ) );
		}
		if ( $longest > 50 || $count > 500 ) {
			$this->add(
				'VAL-128',
				'warning',
				'course',
				$course_id,
				(string) get_the_title( $course_id ),
				'cc.val.prerequisite.chain_long',
				array(
					'depth' => $longest,
					'edges' => $count,
				),
				/* translators: %s: number of steps */
				sprintf( _n( 'The unlock chain is very long (%s step). Check whether all prerequisites are needed.', 'The unlock chain is very long (%s steps). Check whether all prerequisites are needed.', $longest, 'course-captain' ), number_format_i18n( $longest ) )
			);
		}
	}

	/**
	 * Exam rule of an exam lesson of the course (`rule_uid`), or null.
	 *
	 * @param int $course_id Course.
	 * @param int $lesson_id Exam lesson.
	 * @return array<string, mixed>|null
	 */
	private function lesson_exam_rule( int $course_id, int $lesson_id ): ?array {
		$uid = (string) ( ActivityService::definition( $lesson_id )['settings']['rule_uid'] ?? '' );
		if ( '' === $uid ) {
			return null;
		}
		$db = Database::current();
		$id = (int) $db->scalar( $db->prepare( 'SELECT id FROM `' . $db->table( 'ccap_exam_rule' ) . "` WHERE uid = %s AND course_id = %d AND status IN ('draft', 'published')", $uid, $course_id ) );
		return $id > 0 ? ExamRules::current()->get( $id ) : null;
	}

	/**
	 * Title of an exam lesson that can never be passed (VAL-122), else null:
	 * no exam rule, a blocker of the exam checks on the rule, or a blueprint
	 * outside the course, with fewer than one question or with more
	 * questions than the deliverable pool (reduced run, never evidence).
	 *
	 * @param int $course_id Course.
	 * @param int $lesson_id Exam lesson.
	 * @return string|null
	 */
	private function unpassable_exam( int $course_id, int $lesson_id ): ?string {
		$title = (string) get_the_title( $lesson_id );
		$rule  = $this->lesson_exam_rule( $course_id, $lesson_id );
		if ( null === $rule || array() === (array) $rule['blueprints'] ) {
			return $title;
		}
		foreach ( $this->issues as $issue ) {
			if ( 'blocker' === $issue['severity'] && 'exam_rule' === $issue['object']['type'] && (int) $rule['id'] === $issue['object']['id'] ) {
				return $title;
			}
		}
		$relations = new Relations( Database::current() );
		foreach ( (array) $rule['blueprints'] as $blueprint ) {
			$module = (int) $blueprint['module_id'];
			$count  = (int) $blueprint['question_count'];
			if ( $count < 1 || ! in_array( $course_id, $relations->courses_of_module( $module ), true ) || $count > count( QuestionRepository::current()->pool_revisions( $module, true, true ) ) ) {
				return $title;
			}
		}
		return null;
	}

	/**
	 * VAL-126: an exam lesson is open (drip of its module) before a module
	 * of its blueprint unlocks, so the exam starts only from that day.
	 *
	 * @param int             $course_id Course.
	 * @param array<int, int> $drip      Drip days per module.
	 * @return void
	 */
	private function exam_drip( int $course_id, array $drip ): void {
		foreach ( array_keys( $drip ) as $module ) {
			foreach ( CourseStructure::current()->lessons( (int) $module ) as $lesson ) {
				if ( 'publish' !== $lesson->post_status || 'exam' !== ActivityService::definition( (int) $lesson->ID )['type'] ) {
					continue;
				}
				$rule = $this->lesson_exam_rule( $course_id, (int) $lesson->ID );
				if ( null === $rule ) {
					continue;
				}
				$latest = 0;
				$day    = $drip[ $module ];
				foreach ( (array) $rule['blueprints'] as $blueprint ) {
					$from = (int) $blueprint['module_id'];
					if ( isset( $drip[ $from ] ) && $drip[ $from ] > $day ) {
						$day    = $drip[ $from ];
						$latest = $from;
					}
				}
				if ( $latest > 0 ) {
					$this->add(
						'VAL-126',
						'notice',
						'activity',
						(int) $lesson->ID,
						$lesson->post_title,
						'cc.val.exam.drip_start',
						array(
							'day'    => $day,
							'module' => $latest,
						),
						/* translators: 1: exam title, 2: day, 3: module title */
						sprintf( __( 'The exam "%1$s" can only be started from day %2$s, because "%3$s" is locked until then.', 'course-captain' ), $lesson->post_title, number_format_i18n( $day ), (string) get_the_title( $latest ) )
					);
				}
			}
		}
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
