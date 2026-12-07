<?php
/**
 * Course with completion evidence for certificate tests (P2: SET-CC-08, template seam).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Support;

use CourseCaptain\Activity\ActivityProgress;
use CourseCaptain\Activity\ActivityService;
use CourseCaptain\Certificate\CertificateService;
use CourseCaptain\Course\CoursePublisher;
use CourseCaptain\Course\CourseStructure;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Roles;
use CourseCaptain\Settings\Settings;
use CourseCaptain\Storage\Database;

/**
 * One published course (one module, two lessons) and helpers that let a
 * learner complete it and a certificate manager issue the certificate of
 * that completion. For classes extending `SchemaTestCase` (real tables).
 */
trait CertificateFixture {

	/**
	 * Administrator.
	 *
	 * @var int
	 */
	protected int $admin = 0;

	/**
	 * Course manager (certificate manager).
	 *
	 * @var int
	 */
	protected int $manager = 0;

	/**
	 * Course.
	 *
	 * @var int
	 */
	protected int $course = 0;

	/**
	 * Lessons of the course.
	 *
	 * @var list<int>
	 */
	protected array $lessons = array();

	/**
	 * Create the course.
	 *
	 * @return void
	 */
	protected function create_certificate_course(): void {
		Plugin::activate( false );
		$this->admin   = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->manager = (int) self::factory()->user->create( array( 'role' => Roles::COURSE_MANAGER ) );
		$this->course  = $this->fixture_post( 'ccap_course', 0, 'Grundkurs Zertifikate' );
		PolicyService::flush();
		$admin  = Actor::user( $this->admin );
		$module = $this->fixture_post( 'ccap_module', 0, 'Modul' );
		CourseStructure::current()->assign_module( $admin, $this->course, $module );
		$this->lessons = array();
		for ( $i = 0; $i < 2; $i++ ) {
			$lesson = $this->fixture_post( 'ccap_lesson', $module, 'Lektion ' . $i );
			ActivityService::current()->define( $admin, $lesson, 'lesson', array() );
			$this->lessons[] = $lesson;
		}
		CoursePublisher::current()->publish( $admin, $this->course );
	}

	/**
	 * Published post.
	 *
	 * @param string $type      Post type.
	 * @param int    $parent_id Parent.
	 * @param string $title     Title.
	 * @return int
	 */
	protected function fixture_post( string $type, int $parent_id, string $title ): int {
		return (int) wp_insert_post(
			array(
				'post_type'    => $type,
				'post_status'  => 'publish',
				'post_parent'  => $parent_id,
				'post_author'  => $this->admin,
				'post_title'   => $title,
				'post_content' => 'content',
			)
		);
	}

	/**
	 * New learner with an active grant who completed the course.
	 *
	 * @param string $name Display name.
	 * @return array{user: int, progress: int}
	 */
	protected function learner_with_completion( string $name = 'Lernende Person' ): array {
		$user = (int) self::factory()->user->create(
			array(
				'role'         => 'subscriber',
				'display_name' => $name,
			)
		);
		$db   = Database::current();
		$db->insert(
			'ccap_grant',
			array(
				'uid'         => $db->uuid(),
				'user_id'     => $user,
				'course_id'   => $this->course,
				'status'      => 'active',
				'source_type' => 'manual',
				'source_id'   => $db->uuid(),
			),
			array( 'created_at', 'updated_at' )
		);
		PolicyService::flush();
		foreach ( $this->lessons as $lesson ) {
			ActivityProgress::current()->interact( Actor::user( $user ), $this->course, $lesson, 'confirm' );
		}
		$progress = (int) $db->scalar( $db->prepare( 'SELECT id FROM `' . $db->table( 'ccap_course_progress' ) . '` WHERE user_id = %d AND course_id = %d', $user, $this->course ) );
		return array(
			'user'     => $user,
			'progress' => $progress,
		);
	}

	/**
	 * Manual issuance for a completion.
	 *
	 * @param int $progress Progress row.
	 * @return array{id: int, certificate_uid: string, created: bool}
	 */
	protected function issue_for( int $progress ): array {
		return CertificateService::current()->issue( Actor::user( $this->manager ), CertificateService::EVIDENCE_COURSE, $progress, 'Ausstellung im Test' );
	}

	/**
	 * Newest revision row of a certificate.
	 *
	 * @param string $uid Certificate UID.
	 * @return array<string, mixed>
	 */
	protected static function certificate_row( string $uid ): array {
		return (array) CertificateService::current()->latest( $uid );
	}

	/**
	 * Decoded snapshot of the newest revision.
	 *
	 * @param string $uid Certificate UID.
	 * @return array<string, mixed>
	 */
	protected static function certificate_snapshot( string $uid ): array {
		return (array) json_decode( (string) self::certificate_row( $uid )['snapshot'], true );
	}

	/**
	 * Save `certificates.*` settings as the administrator.
	 *
	 * @param array<string, mixed> $values Values.
	 * @return array<string, mixed> Result of `Settings::save()`.
	 */
	protected function certificate_settings( array $values ): array {
		return Settings::save( Actor::user( $this->admin ), 'certificates', $values, array_keys( $values ), Settings::rev( 'certificates' ) );
	}
}
