<?php
/**
 * FU-PB-01 group "Fragen": question and exam-reference rules of the
 * publish validator (R0-22 §1.4 VAL-046…069, VAL-070…072).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Activity\ActivityService;
use CourseCaptain\Course\CourseStructure;
use CourseCaptain\Exam\ExamRules;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Publish\CourseValidator;
use CourseCaptain\Question\QuestionRepository;
use CourseCaptain\Storage\Database;

/**
 * Real tables.
 *
 * @group FU-PB-01
 */
final class CourseValidatorFuPb01QuestionsTest extends SchemaTestCase {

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
	 * Module.
	 *
	 * @var int
	 */
	private int $module;

	/**
	 * Valid course with one module and one text lesson.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		$this->admin  = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->course = $this->post( 'ccap_course', 'draft', 'Course', 0, 'About the course' );
		$this->module = $this->post( 'ccap_module', 'publish', 'Module', 0, '' );
		PolicyService::flush();
		CourseStructure::current()->assign_module( Actor::user( $this->admin ), $this->course, $this->module );
		$lesson = $this->post( 'ccap_lesson', 'publish', 'Lesson', $this->module, 'Text' );
		ActivityService::current()->define( Actor::user( $this->admin ), $lesson, 'lesson', array() );
	}

	/**
	 * Post.
	 *
	 * @param string $type      Type.
	 * @param string $status    Status.
	 * @param string $title     Title.
	 * @param int    $parent_id Parent.
	 * @param string $content   Content.
	 * @return int
	 */
	private function post( string $type, string $status, string $title, int $parent_id, string $content ): int {
		return (int) wp_insert_post(
			array(
				'post_type'    => $type,
				'post_status'  => $status,
				'post_title'   => $title,
				'post_parent'  => $parent_id,
				'post_content' => $content,
				'post_author'  => $this->admin,
			)
		);
	}

	/**
	 * Published pool question.
	 *
	 * @param array<string, mixed> $data Revision data (question text defaults to a random text).
	 * @return int
	 */
	private function question( array $data ): int {
		$repo = QuestionRepository::current();
		$id   = $repo->create( Actor::user( $this->admin ), $data + array( 'question_text' => 'Question ' . wp_generate_password( 6, false ) ) );
		$repo->publish( Actor::user( $this->admin ), $id );
		$repo->add_to_pool( Actor::user( $this->admin ), $this->module, $id );
		return $id;
	}

	/**
	 * Two choice options, the first correct.
	 *
	 * @param string $second Text of the second option.
	 * @return list<array<string, mixed>>
	 */
	private static function options( string $second = 'No' ): array {
		return array(
			array(
				'key'     => 'A',
				'text'    => 'Yes',
				'correct' => true,
			),
			array(
				'key'  => 'B',
				'text' => $second,
			),
		);
	}

	/**
	 * Issues of a code (optionally for one object).
	 *
	 * @param string   $code   Code.
	 * @param int|null $object_id Object ID.
	 * @return list<array<string, mixed>>
	 */
	private function issues( string $code, ?int $object_id = null ): array {
		$report = CourseValidator::validate( $this->course );
		return array_values( array_filter( $report['issues'], static fn( array $i ): bool => $code === $i['code'] && ( null === $object_id || $object_id === $i['object']['id'] ) ) );
	}

	/**
	 * Exam lesson referencing a rule UID.
	 *
	 * @param string $uid Rule UID.
	 * @return int Lesson.
	 */
	private function exam_lesson( string $uid ): int {
		$lesson = $this->post( 'ccap_lesson', 'publish', 'Final exam', $this->module, '' );
		ActivityService::current()->define( Actor::user( $this->admin ), $lesson, 'exam', array( 'rule_uid' => $uid ) );
		return $lesson;
	}

	/**
	 * Exam rule of the course.
	 *
	 * @param string $version Version.
	 * @return int
	 */
	private function rule( string $version ): int {
		return ExamRules::current()->create(
			Actor::user( $this->admin ),
			$this->course,
			$version,
			array(
				'min_ratio' => array(
					'num' => 1,
					'den' => 2,
				),
			),
			600
		);
	}

	/**
	 * UID of a rule.
	 *
	 * @param int $rule Rule.
	 * @return string
	 */
	private static function rule_uid( int $rule ): string {
		$db = Database::current();
		return (string) $db->scalar( $db->prepare( 'SELECT uid FROM `' . $db->table( 'ccap_exam_rule' ) . '` WHERE id = %d', $rule ) );
	}

	/**
	 * VAL-046: an option without text and image blocks; an image-only option does not.
	 */
	public function test_VAL_046_empty_option(): void {
		$empty = $this->question(
			array(
				'question_type' => 'single_choice',
				'answers'       => self::options( ' &nbsp; ' ),
			)
		);
		$image = $this->question(
			array(
				'question_type' => 'single_choice',
				'answers'       => self::options( '<img src="https://example.org/a.png" alt="A cat">' ),
			)
		);
		$found = $this->issues( 'VAL-046' );
		self::assertCount( 1, $found );
		self::assertSame( $empty, $found[0]['object']['id'] );
		self::assertSame( 'blocker', $found[0]['severity'] );
		self::assertSame( array( 'key' => 'B' ), $found[0]['params'] );
		self::assertSame( 'cc.val.option.empty', $found[0]['message_key'] );
		self::assertSame( array(), $this->issues( 'VAL-046', $image ) );
	}

	/**
	 * VAL-057: `image_required` without any image blocks; with an image in the text it does not.
	 */
	public function test_VAL_057_required_image_missing(): void {
		$without = $this->question(
			array(
				'question_type'  => 'single_choice',
				'answers'        => self::options(),
				'image_required' => true,
			)
		);
		$with    = $this->question(
			array(
				'question_type'  => 'single_choice',
				'question_text'  => '<figure class="ccap-question-image"><img src="https://example.org/b.png" alt="Bar chart of sales"></figure>Which month?',
				'answers'        => self::options(),
				'image_required' => true,
			)
		);
		$found   = $this->issues( 'VAL-057' );
		self::assertCount( 1, $found );
		self::assertSame( $without, $found[0]['object']['id'] );
		self::assertSame( 'blocker', $found[0]['severity'] );
		self::assertSame( 'image', $found[0]['field'] );
		self::assertSame( array(), $this->issues( 'VAL-057', $with ) );
	}

	/**
	 * VAL-059: expired validity is a warning, expiry within 30 days a notice, later nothing.
	 */
	public function test_VAL_059_validity(): void {
		$now      = Database::current()->time();
		$expired  = $this->question(
			array(
				'question_type' => 'single_choice',
				'answers'       => self::options(),
				'valid_to'      => gmdate( 'Y-m-d', $now - DAY_IN_SECONDS ),
			)
		);
		$expiring = $this->question(
			array(
				'question_type' => 'single_choice',
				'answers'       => self::options(),
				'valid_to'      => gmdate( 'Y-m-d', $now + 10 * DAY_IN_SECONDS ),
			)
		);
		$later    = $this->question(
			array(
				'question_type' => 'single_choice',
				'answers'       => self::options(),
				'valid_to'      => gmdate( 'Y-m-d', $now + 60 * DAY_IN_SECONDS ),
			)
		);
		$a        = $this->issues( 'VAL-059', $expired );
		$b        = $this->issues( 'VAL-059', $expiring );
		self::assertCount( 1, $a );
		self::assertSame( 'warning', $a[0]['severity'] );
		self::assertSame( 'cc.val.question.expired', $a[0]['message_key'] );
		self::assertSame( array( 'date' => gmdate( 'Y-m-d', $now - DAY_IN_SECONDS ) ), $a[0]['params'] );
		self::assertCount( 1, $b );
		self::assertSame( 'notice', $b[0]['severity'] );
		self::assertSame( 'cc.val.question.expiring', $b[0]['message_key'] );
		self::assertSame( array(), $this->issues( 'VAL-059', $later ) );
	}

	/**
	 * VAL-061: a substantive revision published after the course revision, in an evidence exam, is a notice.
	 */
	public function test_VAL_061_substantive_change_in_evidence_exam(): void {
		$admin    = Actor::user( $this->admin );
		$repo     = QuestionRepository::current();
		$data     = array(
			'question_type' => 'single_choice',
			'question_text' => 'Capital of France?',
			'answers'       => self::options( 'Lyon' ),
		);
		$question = $this->question( $data );
		$other    = $this->question( array( 'question_text' => 'Other' ) + $data );
		$rule     = $this->rule( 'v1' );
		ExamRules::current()->set_blueprint( $admin, $rule, $this->module, 1 );
		$db = Database::current();
		$db->insert(
			'ccap_course_revision',
			array(
				'course_id'      => $this->course,
				'revision_no'    => 1,
				'status'         => 'published',
				'structure'      => '{}',
				'structure_hash' => 'sha256:' . str_repeat( '0', 64 ),
				'published_at'   => gmdate( 'Y-m-d H:i:s', $db->time() - HOUR_IN_SECONDS ),
			)
		);
		self::assertSame( array(), $this->issues( 'VAL-061' ), 'nothing changed yet' );

		$changed            = $data;
		$changed['answers'] = self::options( 'Paris' );
		// Option A changes from "Yes" (right) to "Marseille": a substantive change.
		$changed['answers'][0]['text'] = 'Marseille';
		$repo->add_revision( $admin, $question, $changed, 'substantive' );
		$repo->publish( $admin, $question );
		$repo->add_revision( $admin, $other, array( 'question_text' => 'Other (typo fixed)' ) + $data, 'editorial' );
		$repo->publish( $admin, $other );

		$found = $this->issues( 'VAL-061' );
		self::assertCount( 1, $found, 'only the substantive change' );
		self::assertSame( $question, $found[0]['object']['id'] );
		self::assertSame( 'notice', $found[0]['severity'] );

		// A practice exam carries no evidence: no notice.
		$db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_exam_rule' ) . '` SET settings = %s WHERE id = %d', '{"purpose":"practice"}', $rule ) );
		self::assertSame( array(), $this->issues( 'VAL-061' ) );
	}

	/**
	 * VAL-064: tolerance 0 with decimals, relative tolerance with target 0.
	 */
	public function test_VAL_064_numeric_tolerance(): void {
		$zero     = $this->question(
			array(
				'question_type' => 'numeric_tolerance',
				'settings'      => array(
					'target'         => '2.5',
					'tolerance'      => '0',
					'tolerance_type' => 'absolute',
					'unit'           => 'm',
				),
			)
		);
		$relative = $this->question(
			array(
				'question_type' => 'numeric_tolerance',
				'settings'      => array(
					'target'         => '0',
					'tolerance'      => '5',
					'tolerance_type' => 'relative',
					'unit'           => 'm',
				),
			)
		);
		$fine     = $this->question(
			array(
				'question_type' => 'numeric_tolerance',
				'settings'      => array(
					'target'         => '3',
					'tolerance'      => '0',
					'tolerance_type' => 'absolute',
					'unit'           => 'm',
				),
			)
		);
		$a        = $this->issues( 'VAL-064', $zero );
		$b        = $this->issues( 'VAL-064', $relative );
		self::assertCount( 1, $a );
		self::assertSame( 'warning', $a[0]['severity'] );
		self::assertSame( 'cc.val.numeric.zero_tolerance', $a[0]['message_key'] );
		self::assertSame( array( 'value' => '2.5' ), $a[0]['params'] );
		self::assertCount( 1, $b );
		self::assertSame( 'cc.val.numeric.relative_zero', $b[0]['message_key'] );
		self::assertSame( array(), $this->issues( 'VAL-064', $fine ), 'integer target with tolerance 0 is fine' );
	}

	/**
	 * VAL-065: a numeric question without unit is a notice.
	 */
	public function test_VAL_065_numeric_unit(): void {
		$settings = array(
			'target'         => '3',
			'tolerance'      => '0.5',
			'tolerance_type' => 'absolute',
		);
		$without  = $this->question(
			array(
				'question_type' => 'numeric_tolerance',
				'settings'      => $settings,
			)
		);
		$with     = $this->question(
			array(
				'question_type' => 'numeric_tolerance',
				'settings'      => $settings + array( 'unit' => 'kg' ),
			)
		);
		$found    = $this->issues( 'VAL-065', $without );
		self::assertCount( 1, $found );
		self::assertSame( 'notice', $found[0]['severity'] );
		self::assertSame( 'settings.unit', $found[0]['field'] );
		self::assertSame( array(), $this->issues( 'VAL-065', $with ) );
	}

	/**
	 * VAL-069: two accepted answers of a gap that are equal after normalization.
	 */
	public function test_VAL_069_cloze_duplicate_answer(): void {
		$duplicate = $this->question(
			array(
				'question_type' => 'cloze',
				'question_text' => 'The capital of France is [[1]].',
				'settings'      => array(
					'gaps' => array(
						array(
							'id'       => '1',
							'accepted' => array( 'Paris', '  paris ' ),
						),
					),
				),
			)
		);
		$sensitive = $this->question(
			array(
				'question_type' => 'cloze',
				'question_text' => 'The symbol is [[1]].',
				'settings'      => array(
					'case_sensitive' => true,
					'gaps'           => array(
						array(
							'id'       => '1',
							'accepted' => array( 'Co', 'CO' ),
						),
					),
				),
			)
		);
		$found     = $this->issues( 'VAL-069', $duplicate );
		self::assertCount( 1, $found );
		self::assertSame( 'notice', $found[0]['severity'] );
		self::assertSame(
			array(
				'a'   => 'Paris',
				'b'   => '  paris ',
				'gap' => '1',
			),
			$found[0]['params']
		);
		self::assertSame( array(), $this->issues( 'VAL-069', $sensitive ), 'case-sensitive gap keeps both' );
	}

	/**
	 * VAL-070: an exam activity whose rule reference is not a rule of this course blocks.
	 */
	public function test_VAL_070_exam_without_rule(): void {
		$lesson = $this->exam_lesson( wp_generate_uuid4() );
		$found  = $this->issues( 'VAL-070' );
		self::assertCount( 1, $found );
		self::assertSame( $lesson, $found[0]['object']['id'] );
		self::assertSame( 'blocker', $found[0]['severity'] );
		self::assertSame( 'settings.rule_uid', $found[0]['field'] );

		// A rule of another course is no reference either.
		$other = $this->post( 'ccap_course', 'draft', 'Other', 0, '' );
		$rule  = ExamRules::current()->create(
			Actor::user( $this->admin ),
			$other,
			'x1',
			array(
				'min_ratio' => array(
					'num' => 1,
					'den' => 2,
				),
			)
		);
		ActivityService::current()->define( Actor::user( $this->admin ), $lesson, 'exam', array( 'rule_uid' => self::rule_uid( $rule ) ) );
		self::assertCount( 1, $this->issues( 'VAL-070' ) );
		ActivityService::current()->define( Actor::user( $this->admin ), $lesson, 'exam', array( 'rule_uid' => self::rule_uid( $this->rule( 'v1' ) ) ) );
		self::assertSame( array(), $this->issues( 'VAL-070' ) );
	}

	/**
	 * VAL-071: a reference to a retired rule blocks and names the current version.
	 */
	public function test_VAL_071_retired_rule(): void {
		$admin = Actor::user( $this->admin );
		$old   = $this->rule( 'v1' );
		ExamRules::current()->publish( $admin, $old );
		$lesson = $this->exam_lesson( self::rule_uid( $old ) );
		self::assertSame( array(), $this->issues( 'VAL-071' ), 'published rule is fine' );
		$new = $this->rule( 'v2' );
		ExamRules::current()->publish( $admin, $new );
		$found = $this->issues( 'VAL-071' );
		self::assertCount( 1, $found );
		self::assertSame( $lesson, $found[0]['object']['id'] );
		self::assertSame( 'blocker', $found[0]['severity'] );
		self::assertSame(
			array(
				'current' => 'v2',
				'rule'    => 'v1',
			),
			$found[0]['params']
		);
	}

	/**
	 * VAL-072: a reference to a draft rule is a notice.
	 */
	public function test_VAL_072_draft_rule(): void {
		$lesson = $this->exam_lesson( self::rule_uid( $this->rule( 'v1' ) ) );
		$found  = $this->issues( 'VAL-072' );
		self::assertCount( 1, $found );
		self::assertSame( $lesson, $found[0]['object']['id'] );
		self::assertSame( 'notice', $found[0]['severity'] );
		self::assertSame( array( 'rule' => 'v1' ), $found[0]['params'] );
	}
}
