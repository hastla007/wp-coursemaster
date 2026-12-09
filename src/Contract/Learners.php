<?php
/**
 * Read-only courses and progress of one learner for extensions (Customer 360 of Support Captain Pro).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Contract;

use CourseCaptain\Course\CourseException;
use CourseCaptain\Learner\LearnerQueries;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Relations;
use CourseCaptain\Storage\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Courses of one person with access state and progress, straight from the
 * core tables (no copy, nothing is written; R0-08). Reached through
 * `Api::learners()` on `course_captain_loaded_v1` (feature `learners.v1`,
 * E-885).
 *
 * Rights (checked on every call, like the results API E-828; E-886): the
 * learner always sees their own courses; staff with site-wide learner
 * scope see every course of every learner; a trainer with
 * `ccap_view_reports` sees only the courses they are assigned to and only
 * when the learner is in an assigned group (or the assignment covers the
 * whole course); anyone else gets `ccap_forbidden` (403). A locked viewer
 * is always refused. The caller should still check its own capability
 * before it shows the data.
 *
 * Personal data: only the reference `user_ref` (`user:<id>`) and the course
 * data; no names, e-mail addresses, answers, sources or order references.
 * Times are UTC (`Y-m-d H:i:s`).
 *
 * Cost: a fixed number of queries (grants by `user_access`, progress by
 * `user_course`, course UIDs, post cache priming), independent of the
 * number of courses (R0-14 OP-01).
 *
 * @api
 * @since 0.1.0
 */
final class Learners {

	public const SCHEMA_VERSION = '1.0';

	/** Default number of courses. */
	public const DEFAULT_LIMIT = 20;

	/** Largest number of courses per call. */
	public const MAX_LIMIT = 100;

	/**
	 * Constructor.
	 *
	 * @param Database $db Database.
	 */
	public function __construct( private Database $db ) {
	}

	/**
	 * Instance for the current site.
	 *
	 * @return self
	 */
	public static function current(): self {
		return new self( Database::current() );
	}

	/**
	 * Courses of a learner, newest enrolment first.
	 *
	 * Item: `{course_id, course_uid, title, status, progress_percent, access_state, access_until,
	 * enrolled_at, completed_at, last_activity_at}`. `status` is the progress status
	 * (`not_started`, `in_progress`, `completed`), `access_state` follows GM-091 (`active`,
	 * `limited`, `suspended`, `expired`, `pending`, `not_granted`). `enrolled_at` is the creation
	 * time of the first grant of the course. Courses in the trash and deleted courses are left out.
	 *
	 * @param Actor $viewer  Viewer.
	 * @param int   $user_id Learner.
	 * @param int   $limit   Most courses (clamped to 1…100, default 20).
	 * @return array{schema_version: string, user_ref: string, total: int, truncated: bool, items: list<array<string, mixed>>}
	 * @throws CourseException `ccap_invalid_param` (422), `ccap_forbidden` (403).
	 */
	public function courses( Actor $viewer, int $user_id, int $limit = self::DEFAULT_LIMIT ): array {
		if ( $user_id <= 0 ) {
			throw new CourseException( 'ccap_invalid_param', 'Invalid learner.', 422, array( 'reason' => 'learner_query' ) );
		}
		$limit     = max( 1, min( self::MAX_LIMIT, $limit ) );
		$relations = new Relations( $this->db );
		$this->check_viewer( $viewer, $relations );

		$grants = array();
		foreach ( $this->db->rows( $this->db->prepare( 'SELECT course_id, module_id, status, valid_from, valid_until, created_at FROM `' . $this->db->table( 'ccap_grant' ) . '` WHERE user_id = %d', $user_id ) ) as $row ) {
			$grants[ (int) $row['course_id'] ][] = $row;
		}
		$ids   = array_keys( $grants );
		$scope = $this->scope( $viewer, $user_id, $ids, $relations );
		if ( null !== $scope ) {
			$ids = $scope;
		}
		$out = array(
			'schema_version' => self::SCHEMA_VERSION,
			'user_ref'       => 'user:' . $user_id,
			'total'          => 0,
			'truncated'      => false,
			'items'          => array(),
		);
		if ( array() === $ids ) {
			return $out;
		}
		_prime_post_caches( $ids, false, false );
		$ids      = array_values(
			array_filter(
				$ids,
				static function ( int $id ): bool {
					$post = get_post( $id );
					return $post instanceof \WP_Post && Relations::COURSE_TYPE === $post->post_type && 'trash' !== $post->post_status;
				}
			)
		);
		$enrolled = array();
		foreach ( $ids as $id ) {
			$enrolled[ $id ] = (string) min( array_map( static fn( array $row ): string => (string) $row['created_at'], $grants[ $id ] ) );
		}
		// Newest enrolment first, then the course ID for a stable order.
		usort( $ids, static fn( int $a, int $b ): int => array( $enrolled[ $b ], $b ) <=> array( $enrolled[ $a ], $a ) );
		$out['total']     = count( $ids );
		$out['truncated'] = count( $ids ) > $limit;
		$ids              = array_slice( $ids, 0, $limit );
		if ( array() === $ids ) {
			return $out;
		}

		$in       = implode( ',', array_map( 'intval', $ids ) );
		$progress = array();
		foreach ( $this->db->rows( $this->db->prepare( 'SELECT course_id, status, completion_ratio, completed_at, last_activity_at FROM `' . $this->db->table( 'ccap_course_progress' ) . "` WHERE user_id = %d AND course_id IN ({$in})", $user_id ) ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integer list.
			$progress[ (int) $row['course_id'] ] = $row;
		}
		$uids = array();
		foreach ( $this->db->rows( 'SELECT object_id, uid FROM `' . $this->db->table( 'ccap_source_map' ) . "` WHERE object_type = 'course' AND object_id IN ({$in})" ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integer list.
			$uids[ (int) $row['object_id'] ] = (string) $row['uid'];
		}
		$queries = LearnerQueries::current();
		$learner = Actor::user( $user_id );
		foreach ( $ids as $id ) {
			$post           = get_post( $id );
			$row            = $progress[ $id ] ?? null;
			$access         = $queries->access_of( $learner, $id, $grants[ $id ] );
			$out['items'][] = array(
				'course_id'        => $id,
				'course_uid'       => $uids[ $id ] ?? null,
				'title'            => $post instanceof \WP_Post ? $post->post_title : '',
				'status'           => null === $row ? 'not_started' : (string) $row['status'],
				'progress_percent' => null === $row ? 0 : max( 0, min( 100, (int) floor( (float) $row['completion_ratio'] * 100 ) ) ),
				'access_state'     => $access['state'],
				'access_until'     => $access['valid_until'],
				'enrolled_at'      => $enrolled[ $id ],
				'completed_at'     => null === $row || null === $row['completed_at'] ? null : (string) $row['completed_at'],
				'last_activity_at' => null === $row || null === $row['last_activity_at'] ? null : (string) $row['last_activity_at'],
			);
		}
		return $out;
	}

	/**
	 * A viewer must be signed in and not locked.
	 *
	 * @param Actor     $viewer    Viewer.
	 * @param Relations $relations Relations.
	 * @return void
	 * @throws CourseException `ccap_forbidden`.
	 */
	private function check_viewer( Actor $viewer, Relations $relations ): void {
		if ( $viewer->user_id <= 0 || $relations->is_locked( $viewer->user_id ) ) {
			throw new CourseException( 'ccap_forbidden', 'Not allowed to view this learner.', 403 );
		}
	}

	/**
	 * Viewer scope: null = every course of the learner, list = the learner's courses the viewer may see.
	 *
	 * @param Actor     $viewer    Viewer.
	 * @param int       $user_id   Learner.
	 * @param int[]     $courses   Courses of the learner.
	 * @phpstan-param list<int> $courses
	 * @param Relations $relations Relations.
	 * @return list<int>|null
	 * @throws CourseException `ccap_forbidden`.
	 */
	private function scope( Actor $viewer, int $user_id, array $courses, Relations $relations ): ?array {
		if ( $viewer->user_id === $user_id || PolicyService::has_site_wide_learner_scope( $viewer->user_id ) ) {
			return null;
		}
		if ( ! user_can( $viewer->user_id, 'ccap_view_reports' ) ) {
			throw new CourseException( 'ccap_forbidden', 'Not allowed to view this learner.', 403 );
		}
		$visible = array();
		if ( array() !== $courses ) {
			// Only courses of the learner that the trainer is assigned to: bounded by the learner's courses.
			$in   = implode( ',', array_map( 'intval', $courses ) );
			$rows = $this->db->rows( $this->db->prepare( 'SELECT DISTINCT course_id FROM `' . $this->db->table( 'ccap_course_staff' ) . "` WHERE user_id = %d AND role = 'trainer' AND course_id IN ({$in})", $viewer->user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integer list.
			foreach ( $rows as $row ) {
				$course = (int) $row['course_id'];
				if ( $relations->trainer_covers_learner( $viewer->user_id, $user_id, $course ) ) {
					$visible[] = $course;
				}
			}
		}
		if ( array() === $visible ) {
			throw new CourseException( 'ccap_forbidden', 'Learner not in an assigned group.', 403 );
		}
		return $visible;
	}
}
