<?php
/**
 * FU-PB-01 (PB-RV2-07): exam rules of R0-22 §1.4 "Prüfung und Quiz-Regel".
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
use CourseCaptain\Question\QuestionTypes;
use CourseCaptain\Storage\Database;

/**
 * Real tables.
 *
 * @group FU-PB-01
 */
final class CourseValidatorFuPb01ExamsTest extends SchemaTestCase {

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
	 * Course with one module and one text lesson.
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
	 * Published question in the pool of a module.
	 *
	 * @param int    $module Module.
	 * @param string $type   Type: `single` (one right, one wrong), `all` (multiple choice, all right) or `open`.
	 * @return int
	 */
	private function question( int $module, string $type = 'single' ): int {
		$answers = array(
			array(
				'key'     => 'A',
				'text'    => 'a',
				'correct' => true,
			),
			array(
				'key'     => 'B',
				'text'    => 'b',
				'correct' => 'all' === $type,
			),
		);
		if ( 'open' === $type ) {
			$answers = array(
				array(
					'key'  => 'MODEL',
					'text' => 'Model answer',
				),
			);
		}
		$repo  = QuestionRepository::current();
		$admin = Actor::user( $this->admin );
		$id    = $repo->create(
			$admin,
			array(
				'question_type' => array(
					'single' => QuestionTypes::SINGLE,
					'all'    => QuestionTypes::MULTI,
					'open'   => QuestionTypes::OPEN_TEXT,
				)[ $type ],
				'question_text' => 'Question ' . wp_generate_password( 6, false ),
				'answers'       => $answers,
			)
		);
		$repo->publish( $admin, $id );
		$repo->add_to_pool( $admin, $module, $id );
		return $id;
	}

	/**
	 * Draft rule with a pass mark and a blueprint on the module.
	 *
	 * @param int                  $num      Pass mark numerator.
	 * @param int                  $den      Pass mark denominator.
	 * @param int                  $count    Questions drawn.
	 * @param int|null             $limit    Time limit (seconds).
	 * @param array<string, mixed> $settings Settings.
	 * @return int
	 */
	private function rule( int $num, int $den, int $count, ?int $limit = 3600, array $settings = array() ): int {
		$rules = ExamRules::current();
		$admin = Actor::user( $this->admin );
		$rule  = $rules->create(
			$admin,
			$this->course,
			'v' . wp_generate_password( 4, false ),
			array(
				'min_ratio' => array(
					'num' => $num,
					'den' => $den,
				),
			),
			$limit,
			$settings
		);
		$rules->set_blueprint( $admin, $rule, $this->module, $count );
		return $rule;
	}

	/**
	 * Issues of one code.
	 *
	 * @param string $code Code.
	 * @return list<array<string, mixed>>
	 */
	private function issues( string $code ): array {
		return array_values( array_filter( CourseValidator::validate( $this->course )['issues'], static fn( array $i ): bool => $code === $i['code'] ) );
	}

	/**
	 * Store raw settings JSON (legacy shape without `_format`, e.g. from an old import).
	 *
	 * @param int    $rule Rule.
	 * @param string $json Settings JSON.
	 * @return void
	 */
	private static function raw_settings( int $rule, string $json ): void {
		$db = Database::current();
		$db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_exam_rule' ) . '` SET settings = %s WHERE id = %d', $json, $rule ) );
	}

	/**
	 * VAL-077: pass mark below 50 % is a notice; 50 % is not.
	 */
	public function test_VAL_077_low_pass_mark(): void {
		$this->question( $this->module );
		$low = $this->rule( 1, 3, 1 );
		$this->rule( 1, 2, 1 );
		$issues = $this->issues( 'VAL-077' );
		self::assertCount( 1, $issues );
		self::assertSame( 'notice', $issues[0]['severity'] );
		self::assertSame( $low, $issues[0]['object']['id'] );
		self::assertSame( array( 'percent' => 33 ), $issues[0]['params'] );
		self::assertSame( 'cc.val.exam.passing_low', $issues[0]['message_key'] );
	}

	/**
	 * VAL-078 (PUB-013, INV-E-008): ticking every option passes.
	 *
	 * @group PUB-013
	 */
	public function test_VAL_078_select_all_passes(): void {
		$single = $this->question( $this->module );
		$this->rule( 3, 4, 1 );
		self::assertSame( array(), $this->issues( 'VAL-078' ), 'single choice: ticking all is no valid answer' );

		$all = array();
		for ( $i = 0; $i < 3; $i++ ) {
			$all[] = $this->question( $this->module, 'all' );
		}
		// Best draw of 4 out of 4: 3 all-correct questions + 1 single choice = 75 %.
		$db = Database::current();
		$db->execute( 'DELETE FROM `' . $db->table( 'ccap_exam_blueprint' ) . '`' );
		$db->execute( 'DELETE FROM `' . $db->table( 'ccap_exam_rule' ) . '`' );
		$this->rule( 3, 4, 4 );
		$issues = $this->issues( 'VAL-078' );
		self::assertCount( 1, $issues );
		self::assertSame( 'blocker', $issues[0]['severity'] );
		sort( $all );
		self::assertSame( array( 'questions' => $all ), $issues[0]['params'] );
		self::assertNotContains( $single, $issues[0]['params']['questions'] );

		// 80 % is out of reach (3 of 4 points).
		$db->execute( 'DELETE FROM `' . $db->table( 'ccap_exam_blueprint' ) . '`' );
		$db->execute( 'DELETE FROM `' . $db->table( 'ccap_exam_rule' ) . '`' );
		$this->rule( 4, 5, 4 );
		self::assertSame( array(), $this->issues( 'VAL-078' ) );
	}

	/**
	 * VAL-080 (PUB-023): fewer than 10 seconds per drawn question.
	 *
	 * @group PUB-023
	 */
	public function test_VAL_080_time_per_question(): void {
		for ( $i = 0; $i < 6; $i++ ) {
			$this->question( $this->module );
		}
		$this->rule( 1, 2, 6, 59 );
		$issues = $this->issues( 'VAL-080' );
		self::assertCount( 1, $issues );
		self::assertSame( 'warning', $issues[0]['severity'] );
		self::assertSame(
			array(
				'questions' => 6,
				'seconds'   => 59,
			),
			$issues[0]['params']
		);
		self::assertSame( 'time_limit_seconds', $issues[0]['field'] );

		$db = Database::current();
		$db->execute( 'UPDATE `' . $db->table( 'ccap_exam_rule' ) . '` SET time_limit_seconds = 60' );
		self::assertSame( array(), $this->issues( 'VAL-080' ), '10 s per question is enough' );
		$db->execute( 'UPDATE `' . $db->table( 'ccap_exam_rule' ) . '` SET time_limit_seconds = NULL' );
		self::assertSame( array(), $this->issues( 'VAL-080' ), 'no limit' );
	}

	/**
	 * VAL-088 (PUB-016): two sections share pool questions.
	 *
	 * @group PUB-016
	 */
	public function test_VAL_088_pool_overlap(): void {
		$admin  = Actor::user( $this->admin );
		$second = $this->post( 'ccap_module', 'publish', 'Second', 0, '' );
		CourseStructure::current()->assign_module( $admin, $this->course, $second );
		$this->post( 'ccap_lesson', 'publish', 'L2', $second, 'Text' );
		$shared = array();
		for ( $i = 0; $i < 3; $i++ ) {
			$shared[] = $this->question( $this->module );
		}
		$this->question( $this->module );
		$this->question( $second );
		$rule = $this->rule( 1, 2, 2 );
		self::assertSame( array(), $this->issues( 'VAL-088' ), 'one section' );
		foreach ( $shared as $question ) {
			QuestionRepository::current()->add_to_pool( $admin, $second, $question );
		}
		ExamRules::current()->set_blueprint( $admin, $rule, $second, 2 );
		$issues = $this->issues( 'VAL-088' );
		self::assertCount( 1, $issues );
		self::assertSame( 'notice', $issues[0]['severity'] );
		self::assertSame( $second, $issues[0]['object']['id'] );
		self::assertSame(
			array(
				'module'    => $this->module,
				'remaining' => 1,
				'rule'      => $rule,
				'shared'    => 3,
			),
			$issues[0]['params']
		);
	}

	/**
	 * VAL-091: zero attempts or a negative waiting time block (stored settings outside the register range).
	 */
	public function test_VAL_091_attempts(): void {
		$this->question( $this->module );
		$rule = $this->rule( 1, 2, 1 );
		self::assertSame( array(), $this->issues( 'VAL-091' ) );
		self::raw_settings( $rule, '{"attempt_policy":{"max_attempts":0,"cooldown_seconds":-5}}' );
		$issues = $this->issues( 'VAL-091' );
		self::assertSame( array( 'blocker', 'blocker' ), array_column( $issues, 'severity' ) );
		self::assertSame( array( 'settings.attempt_policy.max_attempts', 'settings.attempt_policy.cooldown_seconds' ), array_column( $issues, 'field' ) );
		self::raw_settings( $rule, '{"attempt_policy":{"max_attempts":null,"cooldown_seconds":0}}' );
		self::assertSame( array(), $this->issues( 'VAL-091' ), 'unlimited' );
	}

	/**
	 * VAL-095: an evidence exam scores self-assessment questions.
	 */
	public function test_VAL_095_open_text_in_evidence(): void {
		$this->question( $this->module );
		$rule = $this->rule( 1, 2, 1 );
		self::assertSame( array(), $this->issues( 'VAL-095' ), 'no open question' );
		$this->question( $this->module, 'open' );
		$issues = $this->issues( 'VAL-095' );
		self::assertCount( 1, $issues );
		self::assertSame( 'warning', $issues[0]['severity'] );
		self::assertSame( array( 'questions' => 1 ), $issues[0]['params'] );
		self::assertSame( $rule, $issues[0]['object']['id'] );
		self::raw_settings( $rule, '{"open_text_in_score":false}' );
		self::assertSame( array(), $this->issues( 'VAL-095' ), 'open questions not scored' );
		self::raw_settings( $rule, '{"purpose":"practice"}' );
		self::assertSame( array(), $this->issues( 'VAL-095' ), 'practice exam' );
	}

	/**
	 * VAL-096: feedback "always" acts like "after submission" in an exam.
	 */
	public function test_VAL_096_feedback_always(): void {
		$this->question( $this->module );
		$rule = $this->rule( 1, 2, 1 );
		self::assertSame( array(), $this->issues( 'VAL-096' ) );
		self::raw_settings( $rule, '{"feedback":{"feedback_visibility":"always"}}' );
		$issues = $this->issues( 'VAL-096' );
		self::assertCount( 1, $issues );
		self::assertSame( 'notice', $issues[0]['severity'] );
		self::assertSame( 'settings.feedback.feedback_visibility', $issues[0]['field'] );
	}
}
