<?php
/**
 * FU-PB-01 group "Zertifikat/Barrierefreiheit": validator rules VAL-131…
 * VAL-137, VAL-143 and VAL-145 (R0-22 §1.4).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Activity\ActivityService;
use CourseCaptain\Activity\MediaLibrary;
use CourseCaptain\Course\CourseStructure;
use CourseCaptain\Exam\ExamRules;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Publish\CourseValidator;
use CourseCaptain\Question\QuestionRepository;
use CourseCaptain\Settings\Settings;

/**
 * Real tables.
 *
 * @group FU-PB-01
 */
final class CourseValidatorFuPb01CertificateTest extends SchemaTestCase {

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
	 * Valid course with one required module and one text lesson.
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
	 * Save certificate settings.
	 *
	 * @param array<string, mixed> $values Values.
	 * @return void
	 */
	private function certificates( array $values ): void {
		Settings::save( Actor::user( $this->admin ), 'certificates', $values, array_keys( $values ), Settings::rev( 'certificates' ) );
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
	 * Published single-choice question in the module pool.
	 *
	 * @param list<array<string, mixed>> $answers Answers.
	 * @param list<array<string, mixed>> $tags    Tags.
	 * @return int
	 */
	private function question( array $answers = array(), array $tags = array() ): int {
		$admin = Actor::user( $this->admin );
		$repo  = QuestionRepository::current();
		$id    = $repo->create(
			$admin,
			array(
				'question_type' => 'single_choice',
				'question_text' => 'Question ' . wp_generate_password( 4, false ),
				'answers'       => array() !== $answers ? $answers : array(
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
				'tags'          => $tags,
			)
		);
		$repo->publish( $admin, $id );
		$repo->add_to_pool( $admin, $this->module, $id );
		return $id;
	}

	/**
	 * Draft exam rule of the course drawing from the module.
	 *
	 * @param int                  $count    Questions drawn.
	 * @param array<string, mixed> $settings Rule settings.
	 * @return int
	 */
	private function rule( int $count, array $settings = array() ): int {
		$rules = ExamRules::current();
		$id    = $rules->create(
			Actor::user( $this->admin ),
			$this->course,
			'v' . wp_generate_password( 6, false ),
			array(
				'min_ratio' => array(
					'num' => 1,
					'den' => 2,
				),
			),
			600,
			$settings
		);
		$rules->set_blueprint( Actor::user( $this->admin ), $id, $this->module, $count );
		return $id;
	}

	/**
	 * VAL-131: with automatic issuance an evidence exam that can only run
	 * shortened blocks; a practice exam or issuance off does not.
	 */
	public function test_VAL_131_evidence_exam_unusable(): void {
		$this->question();
		$rule = $this->rule( 3 );
		self::assertSame( array(), $this->issues( 'VAL-131' ), 'issuance off' );
		$this->certificates( array( 'auto_issue' => true ) );
		$issues = $this->issues( 'VAL-131' );
		self::assertCount( 1, $issues );
		self::assertSame( 'blocker', $issues[0]['severity'] );
		self::assertSame( array( 'exam_rule', $rule ), array( $issues[0]['object']['type'], $issues[0]['object']['id'] ) );
		self::assertSame( 'cc.val.certificate.exam_unusable', $issues[0]['message_key'] );
		self::assertFalse( CourseValidator::publishable( CourseValidator::validate( $this->course ) ) );

		$this->question();
		$this->question();
		self::assertSame( array(), $this->issues( 'VAL-131' ), 'pool large enough' );

		$second = $this->rule( 9, array( 'purpose' => 'practice' ) );
		self::assertSame( array(), $this->issues( 'VAL-131' ), 'practice exam is no evidence' );
		unset( $second );
	}

	/**
	 * VAL-132: automatic issuance without any required activity blocks.
	 */
	public function test_VAL_132_no_required_activity(): void {
		$optional = $this->post( 'ccap_module', 'publish', 'Optional', 0, '' );
		CourseStructure::current()->assign_module( Actor::user( $this->admin ), $this->course, $optional, null, false );
		CourseStructure::current()->remove_module( Actor::user( $this->admin ), $this->course, $this->module );
		$this->post( 'ccap_lesson', 'publish', 'Extra', $optional, 'Text' );
		self::assertSame( array(), $this->issues( 'VAL-132' ), 'issuance off' );
		$this->certificates( array( 'auto_issue' => true ) );
		$issues = $this->issues( 'VAL-132' );
		self::assertCount( 1, $issues );
		self::assertSame( 'blocker', $issues[0]['severity'] );
		self::assertSame( 'course', $issues[0]['object']['type'] );
		self::assertSame( array(), $this->issues( 'VAL-133' ), 'VAL-132 replaces VAL-133' );
	}

	/**
	 * VAL-133: a required path without graded activity is a warning; an
	 * exam in the required path removes it.
	 */
	public function test_VAL_133_no_graded_activity(): void {
		$this->certificates( array( 'auto_issue' => true ) );
		$issues = $this->issues( 'VAL-133' );
		self::assertCount( 1, $issues );
		self::assertSame( 'warning', $issues[0]['severity'] );
		self::assertSame( 'cc.val.certificate.ungraded', $issues[0]['message_key'] );

		$this->question();
		$rule = (array) ExamRules::current()->get( $this->rule( 1 ) );
		$exam = $this->post( 'ccap_lesson', 'publish', 'Exam', $this->module, '' );
		ActivityService::current()->define( Actor::user( $this->admin ), $exam, 'exam', array( 'rule_uid' => (string) $rule['uid'] ) );
		self::assertSame( array(), $this->issues( 'VAL-133' ) );
	}

	/**
	 * VAL-134: an objective the certificate names that no question of the
	 * exam checks (competency tag) is a warning per objective.
	 */
	public function test_VAL_134_objective_not_covered(): void {
		$this->certificates( array( 'auto_issue' => true ) );
		$this->question(
			array(),
			array(
				array(
					'type'  => 'competency',
					'key'   => 'navigation',
					'label' => 'Navigation',
				),
			)
		);
		$rule   = $this->rule( 1, array( 'certifies_objectives' => array( 'navigation', 'safety' ) ) );
		$issues = $this->issues( 'VAL-134' );
		self::assertCount( 1, $issues );
		self::assertSame( 'warning', $issues[0]['severity'] );
		self::assertSame( array( 'objective' => 'safety' ), $issues[0]['params'] );
		self::assertSame( $rule, $issues[0]['object']['id'] );
		self::assertSame( 'settings.certifies_objectives', $issues[0]['field'] );
	}

	/**
	 * VAL-136: `competency_validity_days` outside 1…3 650 blocks; empty
	 * (unlimited) and values in the range do not.
	 */
	public function test_VAL_136_validity_range(): void {
		$this->question();
		$this->rule( 1, array( 'competency_validity_days' => 0 ) );
		$issues = $this->issues( 'VAL-136' );
		self::assertCount( 1, $issues );
		self::assertSame( 'blocker', $issues[0]['severity'] );
		self::assertSame( 'settings.competency_validity_days', $issues[0]['field'] );

		$this->rule( 1, array( 'competency_validity_days' => 3651 ) );
		self::assertCount( 2, $this->issues( 'VAL-136' ) );

		$this->rule( 1, array( 'competency_validity_days' => 3650 ) );
		$this->rule( 1 );
		self::assertCount( 2, $this->issues( 'VAL-136' ), 'valid and unlimited rules pass' );
	}

	/**
	 * VAL-137: no issuer name and no site title is a warning; the site
	 * title or a template issuer is enough.
	 */
	public function test_VAL_137_issuer_missing(): void {
		self::assertSame( array(), $this->issues( 'VAL-137' ), 'site title is the issuer' );
		update_option( 'blogname', '' );
		$issues = $this->issues( 'VAL-137' );
		self::assertCount( 1, $issues );
		self::assertSame( 'warning', $issues[0]['severity'] );
		self::assertSame( 'certificates.base_template.issuer_name', $issues[0]['field'] );
		$this->certificates( array( 'base_template' => array( 'issuer_name' => 'Sailing school' ) ) );
		self::assertSame( array(), $this->issues( 'VAL-137' ), 'template issuer' );
		$this->certificates( array( 'enabled' => false ) );
		self::assertSame( array(), $this->issues( 'VAL-137' ), 'module off' );
	}

	/**
	 * VAL-143: a captions file of a lesson that is not WebVTT is a warning.
	 */
	public function test_VAL_143_invalid_vtt(): void {
		self::assertTrue( CourseValidator::valid_vtt( "\xEF\xBB\xBFWEBVTT\n\n00:00.000 --> 00:01.000\nHi\n" ) );
		self::assertFalse( CourseValidator::valid_vtt( "1\n00:00:00,000 --> 00:00:01,000\nHi\n" ), 'SRT' );
		self::assertFalse( CourseValidator::valid_vtt( "WEBVTT\n" ), 'no cue' );

		$upload = wp_upload_bits( 'captions-' . wp_generate_password( 6, false ) . '.vtt', null, "1\n00:00:00,000 --> 00:00:01,000\nHello\n" );
		self::assertEmpty( $upload['error'] );
		$attachment = (int) self::factory()->attachment->create_object(
			array(
				'file'           => $upload['file'],
				'post_mime_type' => 'text/vtt',
				'post_title'     => 'Captions',
			)
		);
		update_attached_file( $attachment, $upload['file'] );
		$library = MediaLibrary::current();
		$media   = $library->register_attachment( Actor::user( $this->admin ), $attachment );
		$library->attach( Actor::user( $this->admin ), $media, 'lesson', $this->lesson, 'subtitle' );
		$issues = $this->issues( 'VAL-143' );
		self::assertCount( 1, $issues );
		self::assertSame( 'warning', $issues[0]['severity'] );
		self::assertSame( $this->lesson, $issues[0]['object']['id'] );
		self::assertSame( wp_basename( $upload['file'] ), $issues[0]['params']['file'] );

		file_put_contents( $upload['file'], "WEBVTT\n\n00:00.000 --> 00:01.000\nHello\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.
		self::assertSame( array(), $this->issues( 'VAL-143' ), 'valid file' );
		wp_delete_file( $upload['file'] );
	}

	/**
	 * VAL-145: an option without text (empty or only an image) is a warning.
	 */
	public function test_VAL_145_option_without_text(): void {
		$question = $this->question(
			array(
				array(
					'key'     => 'A',
					'text'    => '<img src="https://example.org/a.png" alt="">',
					'correct' => true,
				),
				array(
					'key'  => 'B',
					'text' => 'Starboard',
				),
				array(
					'key'  => 'C',
					'text' => ' ',
				),
			)
		);
		$issues   = $this->issues( 'VAL-145' );
		self::assertCount( 1, $issues );
		self::assertSame( 'warning', $issues[0]['severity'] );
		self::assertSame( $question, $issues[0]['object']['id'] );
		self::assertSame( array( 'keys' => array( 'A', 'C' ) ), $issues[0]['params'] );
		self::assertSame( 'cc.val.option.no_text', $issues[0]['message_key'] );
	}
}
