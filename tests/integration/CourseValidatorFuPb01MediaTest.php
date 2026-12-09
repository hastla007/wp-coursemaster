<?php
/**
 * FU-PB-01 "Medien/Freischaltung": validator rules VAL-106…VAL-114 and
 * VAL-122…VAL-128 (R0-22 §1.4).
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
use CourseCaptain\Settings\Settings;
use CourseCaptain\Storage\Database;

/**
 * Real tables.
 *
 * @group FU-PB-01
 */
final class CourseValidatorFuPb01MediaTest extends SchemaTestCase {

	/** 1×1 PNG. */
	private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

	/** YouTube page. */
	private const YOUTUBE = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ';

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
	 * Files written by the test.
	 *
	 * @var list<string>
	 */
	private array $files = array();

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
	 * Remove written files.
	 */
	public function tear_down(): void {
		foreach ( $this->files as $file ) {
			if ( is_file( $file ) ) {
				wp_delete_file( $file );
			}
		}
		parent::tear_down();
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
	 * A medium with a real attachment file, linked to an object.
	 *
	 * @param string               $object_type Object type.
	 * @param int                  $object_id   Object.
	 * @param array<string, mixed> $columns     Column overrides of `ccap_media`.
	 * @param string               $name        File name.
	 * @param string|null          $data        File content (default: PNG).
	 * @param string               $role        Role.
	 * @return array{id: int, file: string}
	 */
	private function medium( string $object_type, int $object_id, array $columns = array(), string $name = 'picture.png', ?string $data = null, string $role = 'image' ): array {
		$data = $data ?? (string) base64_decode( self::PNG, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Test fixture.
		$dir  = wp_upload_dir()['basedir'] . '/ccap-fu-pb-01/' . wp_generate_password( 8, false, false );
		wp_mkdir_p( $dir );
		$file          = $dir . '/' . $name;
		$this->files[] = $file;
		file_put_contents( $file, $data ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.
		$mime       = (string) ( $columns['mime_type'] ?? 'image/png' );
		$attachment = (int) wp_insert_attachment(
			array(
				'post_title'     => pathinfo( $name, PATHINFO_FILENAME ),
				'post_mime_type' => $mime,
				'post_status'    => 'inherit',
			),
			$file
		);
		$db         = Database::current();
		$id         = $db->insert(
			'ccap_media',
			$columns + array(
				'uid'           => $db->uuid(),
				'attachment_id' => $attachment,
				'media_type'    => explode( '/', $mime )[0],
				'mime_type'     => $mime,
				'size_bytes'    => strlen( $data ),
				'sha256'        => hash( 'sha256', $data ),
				'access'        => 'protected',
				'alt_text'      => 'A picture',
				'rights_status' => 'own',
				'status'        => 'active',
			),
			array( 'created_at', 'updated_at' )
		);
		$db->execute( $db->prepare( 'INSERT INTO `' . $db->table( 'ccap_content_media' ) . '` (object_type, object_id, media_id, role, sort_order) VALUES (%s, %d, %d, %s, 0)', $object_type, $object_id, $id, $role ) );
		return array(
			'id'   => $id,
			'file' => $file,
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
	 * Video lesson with an external address.
	 *
	 * @param array<string, mixed> $rule Completion rule.
	 * @return int
	 */
	private function video( array $rule = array() ): int {
		$video = $this->post( 'ccap_lesson', 'publish', 'Video', $this->module, '' );
		ActivityService::current()->define(
			Actor::user( $this->admin ),
			$video,
			'video',
			array(
				'provider'   => 'youtube',
				'url'        => self::YOUTUBE,
				'transcript' => 'Transcript',
			),
			$rule
		);
		return $video;
	}

	/**
	 * Set privacy settings.
	 *
	 * @param array<string, mixed> $values Values.
	 * @return void
	 */
	private function privacy( array $values ): void {
		Settings::save( Actor::user( $this->admin ), 'privacy', $values, array_keys( $values ), Settings::rev( 'privacy' ) );
	}

	/**
	 * Further module of the course.
	 *
	 * @param string      $title Title.
	 * @param string|null $rules Module rules JSON.
	 * @return int
	 */
	private function module( string $title, ?string $rules = null ): int {
		$module = $this->post( 'ccap_module', 'publish', $title, 0, '' );
		CourseStructure::current()->assign_module( Actor::user( $this->admin ), $this->course, $module, null, true, $rules );
		$lesson = $this->post( 'ccap_lesson', 'publish', $title . ' lesson', $module, 'Text' );
		ActivityService::current()->define( Actor::user( $this->admin ), $lesson, 'lesson', array() );
		return $module;
	}

	/**
	 * Prerequisite rules JSON.
	 *
	 * @param string $type Type.
	 * @param int    $id   Target.
	 * @return string
	 */
	private static function prerequisite( string $type, int $id ): string {
		return (string) wp_json_encode(
			array(
				'prerequisites' => array(
					array(
						'type' => $type,
						'id'   => $id,
					),
				),
			)
		);
	}

	/**
	 * Drip rule of a module.
	 *
	 * @param int $module Module.
	 * @param int $days   Days.
	 * @return void
	 */
	private function drip( int $module, int $days ): void {
		Database::current()->insert(
			'ccap_access_rule',
			array(
				'course_id'   => $this->course,
				'module_id'   => $module,
				'scope'       => 'view',
				'access_type' => 'drip',
				'limit_value' => $days,
			),
			array( 'created_at', 'updated_at' )
		);
	}

	/**
	 * Exam rule with a blueprint on a module and an exam lesson for it.
	 *
	 * @param int $lesson_module Module of the exam lesson.
	 * @param int $from_module   Blueprint module.
	 * @param int $count         Questions drawn.
	 * @return array{rule: int, lesson: int}
	 */
	private function exam( int $lesson_module, int $from_module, int $count ): array {
		$admin = Actor::user( $this->admin );
		$rules = ExamRules::current();
		$rule  = $rules->create(
			$admin,
			$this->course,
			'v1',
			array(
				'min_ratio' => array(
					'num' => 1,
					'den' => 2,
				),
			),
			600
		);
		$rules->set_blueprint( $admin, $rule, $from_module, $count );
		$db     = Database::current();
		$uid    = (string) $db->scalar( $db->prepare( 'SELECT uid FROM `' . $db->table( 'ccap_exam_rule' ) . '` WHERE id = %d', $rule ) );
		$lesson = $this->post( 'ccap_lesson', 'publish', 'Final exam', $lesson_module, '' );
		ActivityService::current()->define( $admin, $lesson, 'exam', array( 'rule_uid' => $uid ) );
		return array(
			'rule'   => $rule,
			'lesson' => $lesson,
		);
	}

	/**
	 * Published single-choice question in a module pool.
	 *
	 * @param int $module Module.
	 * @return void
	 */
	private function pool_question( int $module ): void {
		$admin = Actor::user( $this->admin );
		$repo  = QuestionRepository::current();
		$q     = $repo->create(
			$admin,
			array(
				'question_type' => 'single_choice',
				'question_text' => 'Pool question ' . wp_generate_password( 6, false, false ),
				'answers'       => array(
					array(
						'key'     => 'A',
						'text'    => 'a',
						'correct' => true,
					),
					array(
						'key'  => 'B',
						'text' => 'b',
					),
				),
			)
		);
		$repo->publish( $admin, $q );
		$repo->add_to_pool( $admin, $module, $q );
	}

	/**
	 * VAL-106: a foreign licence that ends within 30 days is a notice; later or own material is not.
	 */
	public function test_VAL_106_licence_ends_soon(): void {
		$soon = gmdate( 'Y-m-d', time() + 10 * DAY_IN_SECONDS );
		$late = gmdate( 'Y-m-d', time() + 60 * DAY_IN_SECONDS );
		$this->medium(
			'lesson',
			$this->lesson,
			array(
				'rights_status'     => 'licensed',
				'license_reference' => (string) wp_json_encode(
					array(
						'license'     => 'CC0-1.0',
						'valid_until' => $soon,
					)
				),
			)
		);
		$this->medium(
			'lesson',
			$this->lesson,
			array(
				'rights_status'     => 'licensed',
				'license_reference' => (string) wp_json_encode( array( 'valid_until' => $late ) ),
			),
			'later.png'
		);
		$this->medium( 'lesson', $this->lesson, array( 'license_reference' => (string) wp_json_encode( array( 'valid_until' => $soon ) ) ), 'own.png' );
		$issues = $this->issues( 'VAL-106' );
		self::assertCount( 1, $issues );
		self::assertSame( 'notice', $issues[0]['severity'] );
		self::assertSame( array( 'date' => $soon ), $issues[0]['params'] );
		self::assertSame( 'picture', $issues[0]['object']['title'] );
	}

	/**
	 * VAL-107: a missing file or a file whose SHA-256 differs blocks publishing.
	 */
	public function test_VAL_107_file_missing_or_damaged(): void {
		$this->medium( 'lesson', $this->lesson );
		self::assertSame( array(), $this->issues( 'VAL-107' ), 'intact file' );
		$damaged = $this->medium( 'lesson', $this->lesson, array( 'sha256' => str_repeat( 'a', 64 ) ), 'damaged.png' );
		$issues  = $this->issues( 'VAL-107' );
		self::assertCount( 1, $issues );
		self::assertSame( 'blocker', $issues[0]['severity'] );
		self::assertSame( array( 'reason' => 'differs' ), $issues[0]['params'] );
		self::assertSame( $damaged['id'], $issues[0]['object']['id'] );
		$gone = $this->medium( 'module', $this->module, array(), 'gone.png' );
		wp_delete_file( $gone['file'] );
		$reasons = array_column( array_column( $this->issues( 'VAL-107' ), 'params' ), 'reason' );
		sort( $reasons );
		self::assertSame( array( 'differs', 'missing' ), $reasons );
		self::assertFalse( CourseValidator::publishable( CourseValidator::validate( $this->course ) ) );
	}

	/**
	 * VAL-108: a type outside the allowlist or an extension that does not match the MIME type blocks.
	 */
	public function test_VAL_108_file_type_not_allowed(): void {
		$this->medium( 'lesson', $this->lesson );
		self::assertSame( array(), $this->issues( 'VAL-108' ), 'PNG is allowed' );
		$this->medium( 'lesson', $this->lesson, array( 'mime_type' => 'image/svg+xml' ), 'vector.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>' );
		$this->medium( 'lesson', $this->lesson, array( 'mime_type' => 'image/jpeg' ), 'renamed.png' );
		$issues = $this->issues( 'VAL-108' );
		self::assertCount( 2, $issues );
		self::assertSame( array( 'blocker', 'blocker' ), array_column( $issues, 'severity' ) );
		self::assertSame( array( 'image/svg+xml', 'image/jpeg' ), array_column( array_column( $issues, 'params' ), 'mime' ) );
	}

	/**
	 * VAL-109: a medium of gated content in the public storage class is a warning; course (catalogue) media are not.
	 */
	public function test_VAL_109_gated_medium_public(): void {
		$this->medium( 'course', $this->course, array( 'access' => 'public' ), 'cover.png' );
		self::assertSame( array(), $this->issues( 'VAL-109' ), 'catalogue image' );
		$public = $this->medium( 'lesson', $this->lesson, array( 'access' => 'public' ) );
		$issues = $this->issues( 'VAL-109' );
		self::assertCount( 1, $issues );
		self::assertSame( 'warning', $issues[0]['severity'] );
		self::assertSame( $public['id'], $issues[0]['object']['id'] );
		self::assertSame( 'access', $issues[0]['field'] );
	}

	/**
	 * VAL-112 (a): in the default mode `always_load` an external video is a notice per service (PUB-029 a).
	 */
	public function test_VAL_112_always_load_without_consent(): void {
		self::assertSame( array(), $this->issues( 'VAL-112' ), 'no external media' );
		$this->video();
		$this->video();
		$issues = $this->issues( 'VAL-112' );
		self::assertCount( 1, $issues, 'one notice per service' );
		self::assertSame( 'notice', $issues[0]['severity'] );
		self::assertSame( 'cc.val.external.no_consent', $issues[0]['message_key'] );
		self::assertSame( array( 'provider' => 'YouTube' ), $issues[0]['params'] );
		self::assertSame( array(), $this->issues( 'VAL-097' ) );
	}

	/**
	 * VAL-112 (b): `click_to_load` without a consent tool is one notice (PUB-029 b); `link_only` has none.
	 */
	public function test_VAL_112_click_to_load_without_consent_tool(): void {
		$this->video();
		$this->privacy( array( 'external_media_mode' => 'click_to_load' ) );
		$issues = $this->issues( 'VAL-112' );
		self::assertCount( 1, $issues );
		self::assertSame( 'cc.val.external.no_consent_tool', $issues[0]['message_key'] );
		self::assertSame( 'notice', $issues[0]['severity'] );
		$this->privacy( array( 'external_media_mode' => 'link_only' ) );
		self::assertSame( array(), $this->issues( 'VAL-112' ) );
	}

	/**
	 * VAL-113: `position_ratio` on an embedded service without player API is a warning.
	 */
	public function test_VAL_113_position_ratio_on_embedded_service(): void {
		$this->video( array( 'type' => 'manual_confirm' ) );
		self::assertSame( array(), $this->issues( 'VAL-113' ) );
		$video  = $this->video(
			array(
				'type'   => 'position_ratio',
				'params' => array( 'ratio' => 0.9 ),
			)
		);
		$issues = $this->issues( 'VAL-113' );
		self::assertCount( 1, $issues );
		self::assertSame( 'warning', $issues[0]['severity'] );
		self::assertSame( $video, $issues[0]['object']['id'] );
		self::assertSame( array( 'provider' => 'YouTube' ), $issues[0]['params'] );
	}

	/**
	 * VAL-114: in `click_to_load` an external video without an own poster is a notice.
	 */
	public function test_VAL_114_no_local_poster(): void {
		$video = $this->video();
		self::assertSame( array(), $this->issues( 'VAL-114' ), 'always_load shows no placeholder' );
		$this->privacy( array( 'external_media_mode' => 'click_to_load' ) );
		$issues = $this->issues( 'VAL-114' );
		self::assertCount( 1, $issues );
		self::assertSame( 'notice', $issues[0]['severity'] );
		self::assertSame( $video, $issues[0]['object']['id'] );
		$this->medium( 'lesson', $video, array(), 'poster.png', null, 'poster' );
		self::assertSame( array(), $this->issues( 'VAL-114' ) );
	}

	/**
	 * VAL-122: `passed_exam` on an exam that can only run reduced makes the module unreachable (PUB-036).
	 */
	public function test_VAL_122_prerequisite_on_unpassable_exam(): void {
		$exam  = $this->exam( $this->module, $this->module, 2 );
		$after = $this->module( 'After the exam', self::prerequisite( 'passed_exam', $exam['lesson'] ) );
		$this->pool_question( $this->module );
		$issues = $this->issues( 'VAL-122' );
		self::assertCount( 1, $issues, 'pool of 1 for 2 questions: reduced only' );
		self::assertSame( 'blocker', $issues[0]['severity'] );
		self::assertSame( $after, $issues[0]['object']['id'] );
		self::assertSame( array( 'exam' => $exam['lesson'] ), $issues[0]['params'] );
		$this->pool_question( $this->module );
		self::assertSame( array(), $this->issues( 'VAL-122' ), 'full pool' );
		$db = Database::current();
		$db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_exam_rule' ) . '` SET time_limit_seconds = 90000 WHERE id = %d', $exam['rule'] ) );
		self::assertCount( 1, $this->issues( 'VAL-122' ), 'blocker VAL-079 on the rule' );
	}

	/**
	 * VAL-125: a module that unlocks by drip before a module it requires is a notice.
	 */
	public function test_VAL_125_drip_order_contradicts_prerequisite(): void {
		$second = $this->module( 'Second', self::prerequisite( 'completed_module', $this->module ) );
		$this->drip( $this->module, 3 );
		$this->drip( $second, 7 );
		self::assertSame( array(), $this->issues( 'VAL-125' ), 'required module opens first' );
		$this->drip( $this->module, 10 );
		$issues = $this->issues( 'VAL-125' );
		self::assertCount( 1, $issues );
		self::assertSame( 'notice', $issues[0]['severity'] );
		self::assertSame( $second, $issues[0]['object']['id'] );
		self::assertSame(
			array(
				'day'          => 7,
				'required'     => $this->module,
				'required_day' => 10,
			),
			$issues[0]['params']
		);
	}

	/**
	 * VAL-126: an exam that is open before a blueprint module unlocks starts only from that day.
	 */
	public function test_VAL_126_exam_waits_for_blueprint_drip(): void {
		$later = $this->module( 'Later' );
		$this->pool_question( $later );
		$exam = $this->exam( $this->module, $later, 1 );
		self::assertSame( array(), $this->issues( 'VAL-126' ) );
		$this->drip( $later, 20 );
		$issues = $this->issues( 'VAL-126' );
		self::assertCount( 1, $issues );
		self::assertSame( 'notice', $issues[0]['severity'] );
		self::assertSame( $exam['lesson'], $issues[0]['object']['id'] );
		self::assertSame(
			array(
				'day'    => 20,
				'module' => $later,
			),
			$issues[0]['params']
		);
		$this->drip( $this->module, 20 );
		self::assertSame( array(), $this->issues( 'VAL-126' ), 'exam module opens the same day' );
	}

	/**
	 * VAL-128: a prerequisite chain longer than 50 steps is a warning.
	 */
	public function test_VAL_128_long_unlock_chain(): void {
		$previous = $this->module;
		for ( $i = 1; $i <= 50; $i++ ) {
			$previous = $this->module( 'Step ' . $i, self::prerequisite( 'completed_module', $previous ) );
		}
		self::assertSame( array(), $this->issues( 'VAL-128' ), '50 steps' );
		$this->module( 'Step 51', self::prerequisite( 'completed_module', $previous ) );
		$issues = $this->issues( 'VAL-128' );
		self::assertCount( 1, $issues );
		self::assertSame( 'warning', $issues[0]['severity'] );
		self::assertSame(
			array(
				'depth' => 51,
				'edges' => 51,
			),
			$issues[0]['params']
		);
	}
}
