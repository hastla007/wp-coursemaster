<?php
/**
 * Course team: staff assignments of authors and trainers (R0-07 B-2/B-3,
 * D07-1, E-78; audit R0-13 §4.1 `staff_assigned`/`staff_removed`).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Course;

use CourseCaptain\Event\AuditLog;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Relations;
use CourseCaptain\Storage\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Free core of the course team. The course owner (`post_author`, B-1) is
 * shown but never stored here. Rows in `ccap_course_staff` give an author
 * the edit right on the course (M-03) and a trainer the learner, report and
 * grading scope of the course, optionally limited to groups linked to the
 * course (B-3). Writes need `ccap_assign_staff` (#24) and take effect at
 * once (policy memo flushed, R0-07 P-11).
 *
 * Not here (Pro, R0-11 BS-36 `course.multi_instructor`, R3-08): roles
 * within the team such as lead or co-trainer, responsibilities per role
 * and approvals of team changes.
 *
 * Privacy: members are returned with display name only, never with the
 * e-mail address (E-81); the rows are deleted with the account
 * (PrivacyService, R0-31 RT-20).
 */
final class CourseStaff {

	/** Staff roles of the free core (R0-07 B-2). */
	public const ROLES = array( 'author', 'trainer' );

	/**
	 * Capability the assigned account must hold per staff role, so a team
	 * entry never grants rights the account's role does not carry.
	 *
	 * @var array<string, string>
	 */
	public const REQUIRED_CAP = array(
		'author'  => 'ccap_edit_courses',
		'trainer' => 'ccap_view_reports',
	);

	/** Most candidates offered in the admin picker. */
	public const CANDIDATE_LIMIT = 200;

	/**
	 * Constructor.
	 *
	 * @param Database      $db     Database.
	 * @param PolicyService $policy Policy.
	 */
	public function __construct( private Database $db, private PolicyService $policy ) {
	}

	/**
	 * Service with the current database.
	 *
	 * @return self
	 */
	public static function current(): self {
		return new self( Database::current(), PolicyService::instance() );
	}

	/**
	 * Whether the actor may change the team of a course.
	 *
	 * @param Actor $actor     Actor.
	 * @param int   $course_id Course.
	 * @return bool
	 */
	public function can_manage( Actor $actor, int $course_id ): bool {
		return $actor->user_id > 0 && null !== $this->course( $course_id ) && user_can( $actor->user_id, 'ccap_assign_staff' );
	}

	/**
	 * Whether the actor may see the team: team managers, everyone who may
	 * edit the course and members of the team.
	 *
	 * @param Actor $actor     Actor.
	 * @param int   $course_id Course.
	 * @return bool
	 */
	public function can_view( Actor $actor, int $course_id ): bool {
		if ( $actor->user_id <= 0 || null === $this->course( $course_id ) ) {
			return false;
		}
		if ( user_can( $actor->user_id, 'ccap_assign_staff' ) || $this->policy->decide( $actor, PolicyService::EDIT_COURSE, array( $course_id ) )->allowed ) {
			return true;
		}
		$table = $this->db->table( 'ccap_course_staff' );
		return null !== $this->db->scalar( $this->db->prepare( "SELECT 1 FROM `{$table}` WHERE course_id = %d AND user_id = %d LIMIT 1", $course_id, $actor->user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name.
	}

	/**
	 * Team of a course: owner first, then the assignments.
	 *
	 * @param Actor $actor     Viewer.
	 * @param int   $course_id Course.
	 * @return array{course_id: int, owner: array{user_id: int, display_name: string}|null, members: list<array{id: int, user_id: int, display_name: string, role: string, group_id: int, group_name: string, assigned_at: string}>}
	 * @throws CourseException 404 unknown course, 403 without the right.
	 */
	public function team( Actor $actor, int $course_id ): array {
		$course = $this->course( $course_id );
		if ( null === $course ) {
			throw new CourseException( 'ccap_not_found', 'Unknown course.', 404 );
		}
		if ( ! $this->can_view( $actor, $course_id ) ) {
			throw new CourseException( 'ccap_forbidden', 'Not allowed to see the course team.', 403 );
		}
		$owner = (int) $course->post_author;
		return array(
			'course_id' => $course_id,
			'owner'     => $owner > 0 ? array(
				'user_id'      => $owner,
				'display_name' => self::display_name( $owner ),
			) : null,
			'members'   => $this->members( $course_id ),
		);
	}

	/**
	 * Assignments of a course (no rights check; callers check).
	 *
	 * @param int $course_id Course.
	 * @return list<array{id: int, user_id: int, display_name: string, role: string, group_id: int, group_name: string, assigned_at: string}>
	 */
	public function members( int $course_id ): array {
		$staff = $this->db->table( 'ccap_course_staff' );
		$group = $this->db->table( 'ccap_group' );
		$rows  = $this->db->rows(
			$this->db->prepare( "SELECT s.id, s.user_id, s.role, s.group_id, s.created_at, g.name AS group_name FROM `{$staff}` s LEFT JOIN `{$group}` g ON g.id = s.group_id WHERE s.course_id = %d ORDER BY s.role, s.user_id, s.group_id, s.id", $course_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names.
		);
		return array_map(
			static fn( array $row ): array => array(
				'id'           => (int) $row['id'],
				'user_id'      => (int) $row['user_id'],
				'display_name' => self::display_name( (int) $row['user_id'] ),
				'role'         => (string) $row['role'],
				'group_id'     => (int) $row['group_id'],
				'group_name'   => (string) ( $row['group_name'] ?? '' ),
				'assigned_at'  => (string) $row['created_at'],
			),
			$rows
		);
	}

	/**
	 * Groups linked to a course (possible trainer scopes, B-3).
	 *
	 * @param int $course_id Course.
	 * @return array<int, string> Group ID => name.
	 */
	public function course_groups( int $course_id ): array {
		$link  = $this->db->table( 'ccap_group_course' );
		$group = $this->db->table( 'ccap_group' );
		$rows  = $this->db->rows( $this->db->prepare( "SELECT DISTINCT g.id, g.name FROM `{$link}` l JOIN `{$group}` g ON g.id = l.group_id WHERE l.course_id = %d ORDER BY g.name, g.id", $course_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names.
		$out   = array();
		foreach ( $rows as $row ) {
			$out[ (int) $row['id'] ] = (string) $row['name'];
		}
		return $out;
	}

	/**
	 * Accounts of this site that can take a staff role (display names only).
	 *
	 * @param string $role author|trainer.
	 * @return array<int, string> User ID => display name.
	 */
	public static function candidates( string $role ): array {
		if ( ! isset( self::REQUIRED_CAP[ $role ] ) ) {
			return array();
		}
		$users = get_users(
			array(
				'capability' => self::REQUIRED_CAP[ $role ],
				'number'     => self::CANDIDATE_LIMIT,
				'orderby'    => 'display_name',
				'fields'     => array( 'ID', 'display_name' ),
			)
		);
		$out   = array();
		foreach ( $users as $user ) {
			$out[ (int) $user->ID ] = (string) $user->display_name;
		}
		return $out;
	}

	/**
	 * Assign an account to the team.
	 *
	 * @param Actor  $actor     Actor with `ccap_assign_staff`.
	 * @param int    $course_id Course.
	 * @param int    $user_id   Account to assign.
	 * @param string $role     author|trainer.
	 * @param int    $group_id  0 = whole course; trainers only: a group linked to the course.
	 * @return int Assignment ID.
	 * @throws CourseException 404, 403, 422 `ccap_validation_failed` (`errors[].field`/`reason`).
	 */
	public function assign( Actor $actor, int $course_id, int $user_id, string $role, int $group_id = 0 ): int {
		$this->authorize( $actor, $course_id );
		if ( ! in_array( $role, self::ROLES, true ) ) {
			throw self::invalid( 'role', 'unknown' );
		}
		if ( $user_id <= 0 || false === get_userdata( $user_id ) || ( is_multisite() && ! is_user_member_of_blog( $user_id ) ) ) {
			throw self::invalid( 'user', 'unknown' );
		}
		if ( ! user_can( $user_id, self::REQUIRED_CAP[ $role ] ) ) {
			throw self::invalid( 'user', 'role_missing' );
		}
		if ( 'author' === $role && 0 !== $group_id ) {
			throw self::invalid( 'group', 'author_whole_course' );
		}
		if ( 0 !== $group_id && ! isset( $this->course_groups( $course_id )[ $group_id ] ) ) {
			throw self::invalid( 'group', 'not_linked' );
		}
		if ( 'author' === $role && (int) get_post_field( 'post_author', $course_id ) === $user_id ) {
			throw self::invalid( 'user', 'owner' );
		}
		$table = $this->db->table( 'ccap_course_staff' );
		$id    = $this->db->transaction(
			function ( Database $db ) use ( $table, $actor, $course_id, $user_id, $role, $group_id ): int {
				$exists = $db->scalar( $db->prepare( "SELECT id FROM `{$table}` WHERE course_id = %d AND user_id = %d AND role = %s AND group_id = %d FOR UPDATE", $course_id, $user_id, $role, $group_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name.
				if ( null !== $exists ) {
					throw self::invalid( 'user', 'exists' );
				}
				$id = $db->insert(
					'ccap_course_staff',
					array(
						'course_id'   => $course_id,
						'user_id'     => $user_id,
						'role'        => $role,
						'group_id'    => $group_id,
						'assigned_by' => $actor->user_id,
					),
					array( 'created_at', 'updated_at' )
				);
				AuditLog::write(
					$db,
					$actor,
					'staff_assigned',
					'course',
					(string) $course_id,
					null,
					array(
						'role'     => $role,
						'group_id' => $group_id,
					),
					$user_id
				);
				return $id;
			}
		);
		self::changed();
		return (int) $id;
	}

	/**
	 * Remove an assignment.
	 *
	 * @param Actor $actor     Actor with `ccap_assign_staff`.
	 * @param int   $course_id Course.
	 * @param int   $staff_id  Assignment of this course.
	 * @return void
	 * @throws CourseException 404 (also for assignments of other courses), 403.
	 */
	public function remove( Actor $actor, int $course_id, int $staff_id ): void {
		$this->authorize( $actor, $course_id );
		$table = $this->db->table( 'ccap_course_staff' );
		$this->db->transaction(
			function ( Database $db ) use ( $table, $actor, $course_id, $staff_id ): void {
				$row = $db->row( $db->prepare( "SELECT user_id, role, group_id FROM `{$table}` WHERE id = %d AND course_id = %d FOR UPDATE", $staff_id, $course_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name.
				if ( null === $row ) {
					throw new CourseException( 'ccap_not_found', 'Unknown assignment.', 404 );
				}
				$db->execute( $db->prepare( "DELETE FROM `{$table}` WHERE id = %d", $staff_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name.
				AuditLog::write(
					$db,
					$actor,
					'staff_removed',
					'course',
					(string) $course_id,
					null,
					array(
						'role'     => (string) $row['role'],
						'group_id' => (int) $row['group_id'],
					),
					(int) $row['user_id']
				);
			}
		);
		self::changed();
	}

	/**
	 * Course post of this site or null.
	 *
	 * @param int $course_id Course.
	 * @return \WP_Post|null
	 */
	private function course( int $course_id ): ?\WP_Post {
		$post = $course_id > 0 ? get_post( $course_id ) : null;
		return $post instanceof \WP_Post && Relations::COURSE_TYPE === $post->post_type && 'trash' !== $post->post_status ? $post : null;
	}

	/**
	 * 404 for unknown courses, 403 without `ccap_assign_staff`.
	 *
	 * @param Actor $actor     Actor.
	 * @param int   $course_id Course.
	 * @return void
	 * @throws CourseException 404/403.
	 */
	private function authorize( Actor $actor, int $course_id ): void {
		if ( null === $this->course( $course_id ) ) {
			throw new CourseException( 'ccap_not_found', 'Unknown course.', 404 );
		}
		if ( ! $this->can_manage( $actor, $course_id ) ) {
			throw new CourseException( 'ccap_forbidden', 'Not allowed to change the course team.', 403, array( 'reason' => 'capability' ) );
		}
	}

	/**
	 * Validation error with one field.
	 *
	 * @param string $field  Field.
	 * @param string $reason Reason code.
	 * @return CourseException
	 */
	private static function invalid( string $field, string $reason ): CourseException {
		return new CourseException(
			'ccap_validation_failed',
			'Invalid course team entry.',
			422,
			array(
				'errors' => array(
					array(
						'field'  => $field,
						'reason' => $reason,
					),
				),
			)
		);
	}

	/**
	 * Display name of an account ('' when deleted).
	 *
	 * @param int $user_id User.
	 * @return string
	 */
	private static function display_name( int $user_id ): string {
		$user = get_userdata( $user_id );
		return false === $user ? '' : (string) $user->display_name;
	}

	/**
	 * Immediate effect (R0-07 P-11).
	 *
	 * @return void
	 */
	private static function changed(): void {
		PolicyService::flush();
		do_action( 'course_captain_policy_changed' );
	}
}
