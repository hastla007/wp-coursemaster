<?php
/**
 * Neutral starter templates, installed through the importer (R2-03, E-411).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Course;

use CourseCaptain\Event\AuditLog;
use CourseCaptain\Import\ImportService;
use CourseCaptain\Import\PackageExporter;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Question\QuestionTypes;
use CourseCaptain\Storage\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Starter templates are `cc-package` packages (R0-10 §1) built at run time
 * from neutral placeholder texts in the site language and installed with
 * the normal import path: upload → V1–V5 → dry run → approval → import
 * (E-411). Each installation gets its own source system
 * (`cctpl-<template>-<8 hex>`), so every use creates a new course and a
 * later import never archives or updates it; the package carries the
 * installation UUID and `rights.status = own`, so the content counts as
 * own content (R0-10 §2.2). The course record is a draft
 * (`editorial_status`), so the importer writes it without publishing it.
 *
 * The texts are placeholders that describe what belongs there; they hold
 * no subject content and no third-party material (Kap. 26, Kap. 27.1).
 * The five course FAQ entries of every template are the neutral start
 * texts of E-16 and go through the starter seeder (GM-189).
 *
 * Rights: the import needs `ccap_import_content` and `ccap_publish_courses`
 * (course manager, administrator); a dry run alone needs the same rights
 * because it is a real import batch that is discarded afterwards.
 */
final class CourseTemplates {

	public const KEYS          = array( 'structured', 'final-exam', 'flashcards' );
	public const SYSTEM_PREFIX = 'cctpl-';
	public const COURSE_SOURCE = 'course';
	public const FAQ_COUNT     = 5;

	/**
	 * Audit reason when the temporary import batch of a template is
	 * discarded (dry run or failed check; E-372 needs at least 10 characters).
	 */
	public const DISCARD_REASON = 'Course template: temporary import batch discarded';

	/**
	 * Constructor.
	 *
	 * @param Database      $db      Database access.
	 * @param ImportService $service Importer.
	 */
	public function __construct( private Database $db, private ImportService $service ) {
	}

	/**
	 * Instance for the current site.
	 *
	 * @return self
	 */
	public static function current(): self {
		return new self( Database::current(), ImportService::current() );
	}

	/**
	 * Templates with title, description and content counts (current language).
	 *
	 * @return array<string, array{key: string, title: string, description: string, modules: int, lessons: int, questions: int, flashcards: int, exam: bool}>
	 */
	public static function catalog(): array {
		$texts = array(
			'structured' => array(
				__( 'Structured course', 'course-captain' ),
				__( 'Three modules for introduction, main part and summary with placeholder lessons. A good start for any topic.', 'course-captain' ),
			),
			'final-exam' => array(
				__( 'Course with final exam', 'course-captain' ),
				__( 'Two content modules and a final exam module with placeholder questions and a draft exam you complete and publish yourself.', 'course-captain' ),
			),
			'flashcards' => array(
				__( 'Self-paced course with flashcards', 'course-captain' ),
				__( 'Lessons that learners work through at their own pace; each module ends with placeholder flashcards for repetition.', 'course-captain' ),
			),
		);
		$out   = array();
		foreach ( self::KEYS as $key ) {
			$records     = self::records( $key );
			$out[ $key ] = array(
				'key'         => $key,
				'title'       => $texts[ $key ][0],
				'description' => $texts[ $key ][1],
				'modules'     => count( $records['modules'] ?? array() ),
				'lessons'     => count( $records['lessons'] ?? array() ),
				'questions'   => count( $records['questions'] ?? array() ),
				'flashcards'  => count( $records['flashcards'] ?? array() ),
				'exam'        => array() !== ( $records['blueprints'] ?? array() ),
			);
		}
		return $out;
	}

	/**
	 * Package records of a template in the current language.
	 *
	 * @param string $key Template key.
	 * @return array<string, list<array<string, mixed>>>
	 * @throws CourseException 404 for an unknown template.
	 */
	public static function records( string $key ): array {
		if ( ! in_array( $key, self::KEYS, true ) ) {
			throw new CourseException( 'ccap_not_found', 'Unknown template.', 404 );
		}
		$lesson  = static function ( string $id, string $title, string $body, string $type = 'lesson', array $settings = array(), array $quiz = array() ): array {
			$record = array(
				'source_id'     => $id,
				'title'         => $title,
				'body_html'     => $body,
				'activity_type' => $type,
				'settings'      => (object) $settings,
			);
			if ( array() !== $quiz ) {
				$record['quiz'] = $quiz;
			}
			return PackageExporter::sealed( $record );
		};
		$module  = static function ( string $id, string $title, array $lessons, array $pool = array() ): array {
			$record = array(
				'source_id' => $id,
				'title'     => $title,
				'summary'   => '',
				'lessons'   => array_map(
					static fn( string $l, int $i ): array => array(
						'lesson' => $l,
						'sort'   => ( $i + 1 ) * 10,
					),
					$lessons,
					array_keys( $lessons )
				),
			);
			if ( array() !== $pool ) {
				$record['question_pool'] = array_map(
					static fn( string $q, int $i ): array => array(
						'question' => $q,
						'sort'     => $i + 1,
					),
					$pool,
					array_keys( $pool )
				);
			}
			return PackageExporter::sealed( $record );
		};
		$body    = static fn( string ...$paragraphs ): string => implode( '', array_map( static fn( string $p ): string => '<p>' . esc_html( $p ) . '</p>', $paragraphs ) );
		$generic = __( 'Replace this text with the content of the lesson. Short paragraphs, headings and lists make it easier to read.', 'course-captain' );
		$out     = array();
		$modules = array();
		$titles  = array();
		switch ( $key ) {
			case 'structured':
				$out['lessons'] = array(
					$lesson( 'L-1', __( 'Welcome and course overview', 'course-captain' ), $body( __( 'Welcome learners and describe what they will be able to do after the course.', 'course-captain' ), __( 'Give an overview of the modules and how long the course takes.', 'course-captain' ) ) ),
					$lesson( 'L-2', __( 'How this course works', 'course-captain' ), $body( __( 'Explain how learners move through the course, which lessons are required and where they can ask questions.', 'course-captain' ) ) ),
					/* translators: %d: lesson number */
					$lesson( 'L-3', sprintf( __( 'Lesson %d', 'course-captain' ), 1 ), $body( $generic ) ),
					/* translators: %d: lesson number */
					$lesson( 'L-4', sprintf( __( 'Lesson %d', 'course-captain' ), 2 ), $body( $generic ) ),
					$lesson( 'L-5', __( 'Summary and next steps', 'course-captain' ), $body( __( 'Summarise the most important points and suggest what learners can do next.', 'course-captain' ) ) ),
				);
				$modules        = array(
					$module( 'M-1', __( 'Introduction', 'course-captain' ), array( 'L-1', 'L-2' ) ),
					$module( 'M-2', __( 'Main part', 'course-captain' ), array( 'L-3', 'L-4' ) ),
					$module( 'M-3', __( 'Summary', 'course-captain' ), array( 'L-5' ) ),
				);
				$titles         = array( __( 'New structured course', 'course-captain' ), __( 'Describe here what learners achieve in this course, who it is for and how much time it takes.', 'course-captain' ) );
				break;
			case 'final-exam':
				$questions = array();
				$pool      = array();
				for ( $i = 1; $i <= 5; $i++ ) {
					$questions[] = PackageExporter::sealed(
						array(
							'source_id' => 'Q-' . $i,
							'revision'  => array(
								'question_type' => QuestionTypes::SINGLE,
								/* translators: %d: question number */
								'text_html'     => '<p>' . esc_html( sprintf( __( 'Placeholder question %d: replace this text with your question.', 'course-captain' ), $i ) ) . '</p>',
								'settings'      => (object) array(),
							),
							'answers'   => array(
								array(
									'key'       => 'A',
									'text_html' => esc_html__( 'Correct answer (replace)', 'course-captain' ),
									'correct'   => true,
								),
								array(
									'key'       => 'B',
									'text_html' => esc_html__( 'Wrong answer (replace)', 'course-captain' ),
									'correct'   => false,
								),
								array(
									'key'       => 'C',
									'text_html' => esc_html__( 'Another wrong answer (replace)', 'course-captain' ),
									'correct'   => false,
								),
							),
							'tags'      => array(),
						)
					);
					$pool[]      = 'Q-' . $i;
				}
				$out['questions'] = $questions;
				$out['lessons']   = array(
					$lesson( 'L-1', __( 'Welcome and course overview', 'course-captain' ), $body( __( 'Welcome learners and describe what they will be able to do after the course.', 'course-captain' ), __( 'Explain that the course ends with a final exam and what is needed to pass it.', 'course-captain' ) ) ),
					/* translators: %d: lesson number */
					$lesson( 'L-2', sprintf( __( 'Lesson %d', 'course-captain' ), 1 ), $body( $generic ) ),
					/* translators: %d: lesson number */
					$lesson( 'L-3', sprintf( __( 'Lesson %d', 'course-captain' ), 2 ), $body( $generic ) ),
					$lesson( 'L-4', __( 'About the final exam', 'course-captain' ), $body( __( 'Describe how the final exam works: number of questions, time limit, pass mark and how often it can be repeated.', 'course-captain' ), __( 'The exam of this template is a draft. Replace the placeholder questions, check the pass mark and publish the exam before you publish the course.', 'course-captain' ) ) ),
				);
				$modules          = array(
					$module( 'M-1', __( 'Basics', 'course-captain' ), array( 'L-1', 'L-2' ) ),
					$module( 'M-2', __( 'Practice', 'course-captain' ), array( 'L-3' ) ),
					$module( 'M-3', __( 'Final exam', 'course-captain' ), array( 'L-4' ), $pool ),
				);
				$titles           = array( __( 'New course with final exam', 'course-captain' ), __( 'Describe here what learners achieve in this course and how the final exam is passed.', 'course-captain' ) );
				// Draft exam: the pass mark is a placeholder the author confirms before publishing (no built-in default, INV-C-132).
				$out['blueprints'] = array(
					PackageExporter::sealed(
						array(
							'source_id'    => 'exam',
							'course'       => self::COURSE_SOURCE,
							'title'        => __( 'Final exam', 'course-captain' ),
							'version'      => '1',
							'status'       => 'draft',
							'passing_rule' => array(
								'min_ratio' => array(
									'num' => 1,
									'den' => 2,
								),
							),
							'draws'        => array(
								array(
									'module' => 'M-3',
									'count'  => 5,
								),
							),
							'settings'     => array( 'purpose' => 'evidence' ),
						)
					),
				);
				break;
			case 'flashcards':
				$cards = array();
				for ( $i = 1; $i <= 6; $i++ ) {
					$cards[] = PackageExporter::sealed(
						array(
							'source_id'  => 'F-' . $i,
							/* translators: %d: card number */
							'front_html' => '<p>' . esc_html( sprintf( __( 'Term %d (replace)', 'course-captain' ), $i ) ) . '</p>',
							/* translators: %d: card number */
							'back_html'  => '<p>' . esc_html( sprintf( __( 'Explanation of term %d (replace)', 'course-captain' ), $i ) ) . '</p>',
							'mode'       => 'self_assessment',
							'tags'       => array(),
						)
					);
				}
				$out['flashcards'] = $cards;
				$quiz              = static fn( array $ids ): array => array_map(
					static fn( string $id, int $i ): array => array(
						'flashcard' => $id,
						'sort'      => $i + 1,
					),
					$ids,
					array_keys( $ids )
				);
				$cards_mode        = array( 'mode' => 'self_assessment' );
				$out['lessons']    = array(
					$lesson( 'L-1', __( 'Start here', 'course-captain' ), $body( __( 'Explain that learners can work through this course at their own pace and in their own order.', 'course-captain' ), __( 'Recommend repeating the flashcards at the end of each module until all cards are known.', 'course-captain' ) ) ),
					/* translators: %d: lesson number */
					$lesson( 'L-2', sprintf( __( 'Lesson %d', 'course-captain' ), 1 ), $body( $generic ) ),
					$lesson( 'L-3', __( 'Flashcards: key terms', 'course-captain' ), $body( __( 'Go through the cards and mark which ones you already know.', 'course-captain' ) ), 'flashcard', $cards_mode, $quiz( array( 'F-1', 'F-2', 'F-3' ) ) ),
					/* translators: %d: lesson number */
					$lesson( 'L-4', sprintf( __( 'Lesson %d', 'course-captain' ), 2 ), $body( $generic ) ),
					$lesson( 'L-5', __( 'Flashcards: review', 'course-captain' ), $body( __( 'Go through the cards and mark which ones you already know.', 'course-captain' ) ), 'flashcard', $cards_mode, $quiz( array( 'F-4', 'F-5', 'F-6' ) ) ),
				);
				$modules = array(
					$module( 'M-1', __( 'First steps', 'course-captain' ), array( 'L-1', 'L-2', 'L-3' ) ),
					$module( 'M-2', __( 'Deepen and repeat', 'course-captain' ), array( 'L-4', 'L-5' ) ),
				);
				$titles  = array( __( 'New self-paced course', 'course-captain' ), __( 'Describe here what learners achieve in this course. Learners decide themselves when and in which order they work through it.', 'course-captain' ) );
				break;
		}
		$out['modules'] = $modules;
		$out['courses'] = array(
			PackageExporter::sealed(
				array(
					'source_id'        => self::COURSE_SOURCE,
					'title'            => $titles[0],
					'summary'          => '',
					'description_html' => $body( $titles[1] ),
					'editorial_status' => 'draft',
					'rights'           => array( 'status' => 'own' ),
					'modules'          => array_map(
						static fn( array $m, int $i ): array => array(
							'module'   => (string) $m['source_id'],
							'sort'     => ( $i + 1 ) * CourseStructure::SORT_STEP,
							'required' => true,
						),
						$modules,
						array_keys( $modules )
					),
				)
			),
		);
		return $out;
	}

	/**
	 * Neutral course FAQ start texts (E-16), current language.
	 *
	 * @return list<array{question: string, answer: string}>
	 */
	public static function faq(): array {
		return array(
			array(
				'question' => __( 'Where do I continue after a break?', 'course-captain' ),
				'answer'   => __( 'Open the course again. Your progress is saved, so you can go on with the next open lesson.', 'course-captain' ),
			),
			array(
				'question' => __( 'When does a lesson count as completed?', 'course-captain' ),
				'answer'   => __( 'Each lesson has a completion rule, for example opening it or working through its questions. The course overview shows which lessons are still open.', 'course-captain' ),
			),
			array(
				'question' => __( 'Can I open completed lessons again?', 'course-captain' ),
				'answer'   => __( 'Yes. As long as you have access to the course, you can open completed lessons again.', 'course-captain' ),
			),
			array(
				'question' => __( 'How long do I have access to the course?', 'course-captain' ),
				'answer'   => __( 'Replace this answer with the access period of this course.', 'course-captain' ),
			),
			array(
				'question' => __( 'Whom can I ask about the content?', 'course-captain' ),
				'answer'   => __( 'Replace this answer with the contact for questions about this course, for example the trainer or a support address.', 'course-captain' ),
			),
		);
	}

	/**
	 * Check (dry run) or create a course from a template through the importer.
	 *
	 * @param Actor  $actor   Importer (`ccap_import_content`, `ccap_publish_courses`, `ccap_edit_courses`).
	 * @param string $key     Template key.
	 * @param bool   $dry_run Only check: the batch is discarded after the dry run.
	 * @return array{template: string, dry_run: bool, batch: int, plan: array<string, array<string, int>>, course_id: int, faq: string}
	 * @throws CourseException 404 unknown template, 403 without rights, 422 `ccap_template_invalid` when the package does not pass.
	 */
	public function install( Actor $actor, string $key, bool $dry_run = false ): array {
		if ( ! in_array( $key, self::KEYS, true ) ) {
			throw new CourseException( 'ccap_not_found', 'Unknown template.', 404 );
		}
		foreach ( array( 'ccap_import_content', 'ccap_publish_courses', 'ccap_edit_courses' ) as $cap ) {
			if ( $actor->user_id <= 0 || ! user_can( $actor->user_id, $cap ) ) {
				throw new CourseException( 'ccap_forbidden', 'Not allowed to create courses from templates.', 403 );
			}
		}
		// Content in the site (course) language, not in the language of the admin's profile (LOC-001).
		$switched = get_locale() !== determine_locale() && switch_to_locale( get_locale() );
		try {
			$records = self::records( $key );
			$title   = self::catalog()[ $key ]['title'];
			$faq     = self::faq();
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
		}
		$system = self::SYSTEM_PREFIX . $key . '-' . substr( str_replace( '-', '', $this->db->uuid() ), 0, 8 );
		/* translators: %s: template title */
		$file = PackageExporter::write( $records, $system, sprintf( __( 'Template: %s', 'course-captain' ), $title ), null, PackageExporter::RECORDS_PER_FILE, array(), true );
		try {
			$batch = $this->service->upload( $actor, $file, array( 'template' => $key ) );
		} finally {
			wp_delete_file( $file );
		}
		$fail = function ( string $why ) use ( $actor, $batch ): never {
			try {
				$this->service->discard( $actor, $batch, self::DISCARD_REASON );
			} catch ( CourseException $e ) {
				unset( $e );
			}
			throw new CourseException( 'ccap_template_invalid', esc_html( $why ), 422 );
		};
		if ( 'validated' !== $this->service->validate( $actor, $batch )['status'] ) {
			$fail( 'validation' );
		}
		$preview = $this->service->preview( $actor, $batch );
		foreach ( $preview['items'] as $item ) {
			if ( 'create' !== $item['action'] ) {
				$fail( $item['entity'] . ':' . $item['source_id'] . ':' . $item['action'] );
			}
		}
		if ( 'previewed' !== $preview['status'] ) {
			$fail( 'preview' );
		}
		$out = array(
			'template'  => $key,
			'dry_run'   => $dry_run,
			'batch'     => $batch,
			'plan'      => $preview['plan'],
			'course_id' => 0,
			'faq'       => '',
		);
		if ( $dry_run ) {
			$this->service->discard( $actor, $batch, self::DISCARD_REASON );
			return $out;
		}
		$this->service->approve( $actor, $batch );
		$this->service->run( $actor, $batch );
		$map    = $this->db->table( 'ccap_source_map' );
		$course = (int) $this->db->scalar( $this->db->prepare( "SELECT object_id FROM `{$map}` WHERE source_system = %s AND object_type = 'course' AND source_id = %s", $system, self::COURSE_SOURCE ) );
		$post   = get_post( $course );
		if ( ! $post instanceof \WP_Post ) {
			throw new CourseException( 'ccap_template_invalid', 'course', 422 );
		}
		$uid   = ( new ObjectIdentity( $this->db ) )->ensure( $post );
		$items = array();
		foreach ( $faq as $i => $entry ) {
			$items[] = array(
				'key'      => 'tpl:' . $uid . ':faq-' . ( $i + 1 ),
				'course'   => $course,
				'question' => $entry['question'],
				'answer'   => $entry['answer'],
				'order'    => ( $i + 1 ) * 10,
			);
		}
		// An authorised editorial action, never a visitor request: the seeder runs in the admin context (GM-189).
		$out['faq']       = StarterContent::seed( $items, 'admin' )['status'];
		$out['course_id'] = $course;
		AuditLog::write(
			$this->db,
			$actor,
			'course_created_from_template',
			'course',
			$uid,
			null,
			array(
				'template' => $key,
				'batch'    => $batch,
			)
		);
		return $out;
	}
}
