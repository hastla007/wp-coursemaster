<?php
/**
 * FU-PB-01 "Kurs/Struktur": publish rules VAL-007, 012, 028, 030…032,
 * 034, 035, 037…039 from R0-22 §1.4.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Access\TrialLimits;
use CourseCaptain\Activity\ActivityService;
use CourseCaptain\Admin\AuthoringService;
use CourseCaptain\Course\CourseStaff;
use CourseCaptain\Course\CourseStructure;
use CourseCaptain\Course\ObjectIdentity;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Publish\CourseValidator;
use CourseCaptain\Storage\Database;

/**
 * Real tables.
 *
 * @group FU-PB-01
 */
final class CourseValidatorFuPb01StructureTest extends SchemaTestCase {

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
	 * Text lesson.
	 *
	 * @var int
	 */
	private int $lesson;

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
		$this->lesson = $this->post( 'ccap_lesson', 'publish', 'Lesson', $this->module, 'Text' );
		ActivityService::current()->define( Actor::user( $this->admin ), $this->lesson, 'lesson', array() );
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
	 * Issues of a code.
	 *
	 * @param string $code Code.
	 * @return list<array<string, mixed>>
	 */
	private function issues( string $code ): array {
		return array_values( array_filter( CourseValidator::validate( $this->course )['issues'], static fn( array $i ): bool => $code === $i['code'] ) );
	}

	/**
	 * Lesson with an activity stored as raw meta (as an import or an older
	 * version could leave it; `define()` would refuse or normalise it).
	 *
	 * @param string               $type     Activity type.
	 * @param array<string, mixed> $settings Settings.
	 * @param array<string, mixed> $rule     Completion rule.
	 * @param string               $title    Title.
	 * @return int
	 */
	private function raw_lesson( string $type, array $settings, array $rule = array(), string $title = 'Raw' ): int {
		$id = $this->post( 'ccap_lesson', 'publish', $title, $this->module, 'Text' );
		update_post_meta( $id, ObjectIdentity::ACTIVITY_TYPE_META, $type );
		update_post_meta( $id, ActivityService::SETTINGS_META, wp_slash( (string) wp_json_encode( (object) $settings ) ) );
		update_post_meta( $id, ActivityService::RULE_META, wp_slash( (string) wp_json_encode( (object) $rule ) ) );
		return $id;
	}

	/**
	 * Assignment settings with a task description.
	 *
	 * @param array<string, mixed> $extra Overrides.
	 * @return array<string, mixed>
	 */
	private static function task( array $extra = array() ): array {
		return $extra + array(
			'submission_type' => 'text',
			'max_points'      => 10,
			'instructions'    => 'Describe the three steps of the process.',
		);
	}

	/**
	 * VAL-007: a free partial access that covers every lesson of a module.
	 */
	public function test_VAL_007_partial_access_covers_whole_module(): void {
		$second = $this->post( 'ccap_lesson', 'publish', 'Second', $this->module, 'More' );
		ActivityService::current()->define( Actor::user( $this->admin ), $second, 'lesson', array() );
		TrialLimits::current()->set( Actor::user( $this->admin ), $this->course, 0, array( TrialLimits::LESSONS => 1 ) );
		self::assertSame( array(), $this->issues( 'VAL-007' ), 'one of two lessons free' );
		TrialLimits::current()->set( Actor::user( $this->admin ), $this->course, $this->module, array( TrialLimits::LESSONS => 2 ) );
		$issues = $this->issues( 'VAL-007' );
		self::assertCount( 1, $issues );
		self::assertSame( 'notice', $issues[0]['severity'] );
		self::assertSame( $this->module, $issues[0]['object']['id'] );
		self::assertSame( 2, $issues[0]['params']['total'] );
	}

	/**
	 * VAL-012: content marked with another language than the course.
	 */
	public function test_VAL_012_mixed_languages_warn(): void {
		update_post_meta( $this->course, CourseStructure::LANGUAGE_META, 'de-DE' );
		update_post_meta( $this->lesson, CourseStructure::LANGUAGE_META, 'de-AT' );
		self::assertSame( array(), $this->issues( 'VAL-012' ), 'same primary language' );
		$other = $this->post( 'ccap_lesson', 'publish', 'English part', $this->module, 'Text' );
		ActivityService::current()->define( Actor::user( $this->admin ), $other, 'lesson', array() );
		update_post_meta( $other, CourseStructure::LANGUAGE_META, 'en-GB' );
		$issues = $this->issues( 'VAL-012' );
		self::assertCount( 1, $issues );
		self::assertSame( 'warning', $issues[0]['severity'] );
		self::assertSame( array( 'en' ), $issues[0]['params']['languages'] );
	}

	/**
	 * VAL-028: the download of a file lesson does not exist.
	 */
	public function test_VAL_028_file_missing(): void {
		$file = $this->post( 'ccap_lesson', 'publish', 'Handout', $this->module, '' );
		ActivityService::current()->define( Actor::user( $this->admin ), $file, 'file', array( 'media_uid' => wp_generate_uuid4() ) );
		$issues = $this->issues( 'VAL-028' );
		self::assertCount( 1, $issues );
		self::assertSame( 'blocker', $issues[0]['severity'] );
		self::assertSame( $file, $issues[0]['object']['id'] );
	}

	/**
	 * VAL-030: completion rule of another type, `passed` on an unscored quiz, parameter out of range.
	 */
	public function test_VAL_030_completion_rule_does_not_fit(): void {
		$text = $this->raw_lesson( 'lesson', array(), array( 'type' => 'downloaded' ), 'Text with download rule' );
		$quiz = $this->raw_lesson( 'quiz', array( 'source' => 'inline' ), array( 'type' => 'passed' ), 'Unscored quiz' );
		$view = $this->raw_lesson(
			'lesson',
			array(),
			array(
				'type'   => 'view',
				'params' => array( 'min_seconds' => -5 ),
			),
			'Negative time'
		);
		$ok   = $this->raw_lesson( 'quiz', array( 'scored' => true ), array( 'type' => 'passed' ), 'Scored quiz' );
		$hits = array_column( array_column( $this->issues( 'VAL-030' ), 'object' ), 'id' );
		sort( $hits );
		self::assertSame( array( $text, $quiz, $view ), $hits );
		self::assertNotContains( $ok, $hits );
	}

	/**
	 * VAL-031: video completed by playback position.
	 */
	public function test_VAL_031_video_position_ratio_notice(): void {
		$video = $this->post( 'ccap_lesson', 'publish', 'Video', $this->module, '' );
		ActivityService::current()->define(
			Actor::user( $this->admin ),
			$video,
			'video',
			array( 'url' => 'https://example.org/v.mp4' ),
			array(
				'type'   => 'position_ratio',
				'params' => array( 'ratio' => 0.9 ),
			)
		);
		$issues = $this->issues( 'VAL-031' );
		self::assertCount( 1, $issues );
		self::assertSame( 'notice', $issues[0]['severity'] );
		self::assertSame( array(), $this->issues( 'VAL-030' ), 'ratio 0.9 is in range' );
	}

	/**
	 * VAL-032: an unscored quiz as evidence.
	 */
	public function test_VAL_032_unscored_quiz_as_evidence(): void {
		$quiz = $this->post( 'ccap_lesson', 'publish', 'Quiz', $this->module, '' );
		ActivityService::current()->define( Actor::user( $this->admin ), $quiz, 'quiz', array( 'counts_as_evidence' => true ) );
		$issues = $this->issues( 'VAL-032' );
		self::assertCount( 1, $issues );
		self::assertSame( 'blocker', $issues[0]['severity'] );
		ActivityService::current()->define(
			Actor::user( $this->admin ),
			$quiz,
			'quiz',
			array(
				'counts_as_evidence' => true,
				'scored'             => true,
			)
		);
		self::assertSame( array(), $this->issues( 'VAL-032' ) );
	}

	/**
	 * VAL-034: the type of a published activity changed.
	 */
	public function test_VAL_034_type_change_after_publication(): void {
		AuthoringService::current()->publish( Actor::user( $this->admin ), $this->course, 'minor' );
		self::assertSame( array(), $this->issues( 'VAL-034' ) );
		update_post_meta( $this->lesson, ObjectIdentity::ACTIVITY_TYPE_META, 'video' );
		$issues = $this->issues( 'VAL-034' );
		self::assertCount( 1, $issues );
		self::assertSame( 'blocker', $issues[0]['severity'] );
		self::assertSame( 'lesson', $issues[0]['params']['from'] );
	}

	/**
	 * VAL-035: a required lesson with learner progress is dropped.
	 */
	public function test_VAL_035_removed_lesson_with_progress(): void {
		$second = $this->post( 'ccap_lesson', 'publish', 'Second', $this->module, 'More' );
		ActivityService::current()->define( Actor::user( $this->admin ), $second, 'lesson', array() );
		AuthoringService::current()->publish( Actor::user( $this->admin ), $this->course, 'minor' );
		$learner = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$db      = Database::current();
		$db->insert(
			'ccap_activity_progress',
			array(
				'user_id'        => $learner,
				'activity_id'    => $second,
				'course_id'      => $this->course,
				'activity_type'  => 'lesson',
				'status'         => 'started',
				'last_access_at' => gmdate( 'Y-m-d H:i:s' ),
				'created_at'     => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		self::assertSame( array(), $this->issues( 'VAL-035' ) );
		wp_update_post(
			array(
				'ID'          => $second,
				'post_status' => 'draft',
			)
		);
		$issues = $this->issues( 'VAL-035' );
		self::assertCount( 1, $issues );
		self::assertSame( 'warning', $issues[0]['severity'] );
		self::assertSame( 1, $issues[0]['params']['learners'] );
	}

	/**
	 * VAL-037: assignment without task description.
	 *
	 * @group PUB-057
	 */
	public function test_VAL_037_assignment_without_instructions(): void {
		$task = $this->post( 'ccap_lesson', 'publish', 'Task', $this->module, '' );
		ActivityService::current()->define( Actor::user( $this->admin ), $task, 'assignment', self::task( array( 'instructions' => '<p> </p>' ) ) );
		$issues = $this->issues( 'VAL-037' );
		self::assertCount( 1, $issues );
		self::assertSame( 'blocker', $issues[0]['severity'] );
		self::assertSame( 'settings.instructions', $issues[0]['field'] );
		ActivityService::current()->define( Actor::user( $this->admin ), $task, 'assignment', self::task() );
		self::assertSame( array(), $this->issues( 'VAL-037' ) );
	}

	/**
	 * VAL-038: grading and submission settings of an assignment.
	 *
	 * @group PUB-058
	 */
	public function test_VAL_038_assignment_grading_and_files(): void {
		$admin = Actor::user( $this->admin );
		$a     = $this->post( 'ccap_lesson', 'publish', 'Too many points to pass', $this->module, '' );
		ActivityService::current()->define( $admin, $a, 'assignment', self::task( array( 'passing_points' => 12 ) ) );
		$b = $this->post( 'ccap_lesson', 'publish', 'Passed without mark', $this->module, '' );
		ActivityService::current()->define( $admin, $b, 'assignment', self::task(), array( 'type' => 'passed' ) );
		$this->raw_lesson(
			'assignment',
			self::task(
				array(
					'submission_type' => 'file',
					'file_rules'      => array(
						'allowlist' => array( 'pdf', 'svg' ),
						'max_bytes' => PHP_INT_MAX,
					),
				)
			),
			array(),
			'SVG allowed'
		);
		$keys = array_column( $this->issues( 'VAL-038' ), 'message_key' );
		sort( $keys );
		self::assertSame( array( 'cc.val.assignment.file_types', 'cc.val.assignment.max_bytes', 'cc.val.assignment.passing_missing', 'cc.val.assignment.passing_points' ), $keys );
		ActivityService::current()->define( $admin, $b, 'assignment', self::task( array( 'passing_points' => 6 ) ), array( 'type' => 'passed' ) );
		self::assertNotContains( 'cc.val.assignment.passing_missing', array_column( $this->issues( 'VAL-038' ), 'message_key' ) );
	}

	/**
	 * VAL-039: course with an assignment and no trainer.
	 *
	 * @group PUB-059
	 */
	public function test_VAL_039_assignment_without_trainer(): void {
		$task = $this->post( 'ccap_lesson', 'publish', 'Task', $this->module, '' );
		ActivityService::current()->define( Actor::user( $this->admin ), $task, 'assignment', self::task() );
		$issues = $this->issues( 'VAL-039' );
		self::assertCount( 1, $issues );
		self::assertSame( 'notice', $issues[0]['severity'] );
		self::assertTrue( CourseValidator::publishable( CourseValidator::validate( $this->course ) ), 'a notice does not stop publishing' );
		$trainer = (int) self::factory()->user->create( array( 'role' => 'ccap_trainer' ) );
		CourseStaff::current()->assign( Actor::user( $this->admin ), $this->course, $trainer, 'trainer' );
		self::assertSame( array(), $this->issues( 'VAL-039' ) );
	}
}
