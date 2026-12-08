<?php
/**
 * Read-only results of a course for extensions (Pro gradebook K-05; E-828).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Contract;

use CourseCaptain\Course\CourseException;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Relations;
use CourseCaptain\Storage\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Paged read of quiz, exam and assignment results of one course, straight
 * from the core tables (no copy, nothing is written; R0-08 "nicht doppelt
 * zur Lernhistorie speichern"). Reached through `Api::results()` on
 * `course_captain_loaded_v1` (feature `results.v1`).
 *
 * Rights (checked per course on every call, like the course report M-11):
 * the viewer needs `ccap_view_reports`; staff with site-wide learner scope
 * see every learner, an assigned trainer only the learners of the assigned
 * groups (all learners with an assignment for the whole course); anyone
 * else gets `ccap_forbidden` (403), an unknown course `ccap_not_found` (404).
 *
 * Personal data: only the reference `user_ref` (`user:<id>`); no names,
 * e-mail addresses, answers, texts, files, feedback or grader identities.
 * Times are UTC (`Y-m-d H:i:s`), points in thousandths (`*_milli`).
 *
 * @api
 * @since 0.1.0
 */
final class Results {

	public const SCHEMA_VERSION = '1.0';

	/** Result kinds. */
	public const KINDS = array( 'quiz', 'exam', 'assignment' );

	/** Largest page. */
	public const MAX_PER_PAGE = 100;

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
	 * One page of results, oldest first (keyset on the row ID).
	 *
	 * Items per kind:
	 * - `quiz`: `{kind, result_id, lesson_id, user_ref, status, answered, correct, total, completed_at, last_activity_at}`
	 *   (state of the lesson quiz per learner).
	 * - `exam`: `{kind, result_id, session_uid, rule_uid, user_ref, mode, evaluation_no, points_milli,
	 *   max_points_milli, passed, submitted_at, evaluated_at}` (evaluated attempts only).
	 * - `assignment`: `{kind, result_id, submission_uid, lesson_id, user_ref, submission_no, status,
	 *   submitted_at, returned_at, graded_at, evaluation_no, points_milli, max_points_milli, passed}`
	 *   (submitted, returned and graded versions; current evaluation).
	 *
	 * @param Actor  $viewer    Viewer.
	 * @param int    $course_id Course.
	 * @param string $kind      One of {@see self::KINDS}.
	 * @param int    $after     Cursor (`next_cursor` of the previous page, 0 = start).
	 * @param int    $per_page  Page size (1…100).
	 * @return array{schema_version: string, course_id: int, course_uid: string|null, kind: string, items: list<array<string, mixed>>, next_cursor: int|null}
	 * @throws CourseException `ccap_invalid_param` (422), `ccap_not_found` (404), `ccap_forbidden` (403).
	 */
	public function page( Actor $viewer, int $course_id, string $kind, int $after = 0, int $per_page = 50 ): array {
		if ( ! in_array( $kind, self::KINDS, true ) || $after < 0 || $per_page < 1 || $per_page > self::MAX_PER_PAGE ) {
			throw new CourseException( 'ccap_invalid_param', 'Invalid kind, cursor or page size.', 422, array( 'reason' => 'results_query' ) );
		}
		$relations = new Relations( $this->db );
		if ( null === $relations->post( $course_id, Relations::COURSE_TYPE ) ) {
			throw new CourseException( 'ccap_not_found', 'Unknown course.', 404 );
		}
		$scope = $this->scope( $viewer, $course_id, $relations );
		$users = '';
		if ( null !== $scope ) {
			$in    = implode( ',', array_map( 'intval', $scope ) );
			$users = ' AND r.user_id IN (SELECT s.user_id FROM `' . $this->db->table( 'ccap_seat' ) . "` s WHERE s.status = 'active' AND s.group_id IN ({$in}))";
		}
		$limit = $per_page + 1;
		switch ( $kind ) {
			case 'quiz':
				$sql = 'SELECT r.id, r.activity_id, r.user_id, r.status, r.data, r.completed_at, r.last_access_at FROM `' . $this->db->table( 'ccap_activity_progress' ) . "` r WHERE r.course_id = %d AND r.activity_type = 'quiz' AND r.id > %d{$users} ORDER BY r.id LIMIT %d";
				break;
			case 'exam':
				$sql = 'SELECT r.id, r.uid, x.uid AS rule_uid, r.user_id, r.mode, r.evaluation_no, r.points_milli, r.max_points_milli, r.passed, r.submitted_at, r.evaluated_at FROM `' . $this->db->table( 'ccap_exam_session' ) . '` r LEFT JOIN `' . $this->db->table( 'ccap_exam_rule' ) . "` x ON x.id = r.rule_id WHERE r.course_id = %d AND r.status = 'evaluated' AND r.id > %d{$users} ORDER BY r.id LIMIT %d";
				break;
			default:
				$sql = 'SELECT r.id, r.uid, r.activity_id, r.user_id, r.submission_no, r.status, r.submitted_at, r.returned_at, r.graded_at, g.evaluation_no, g.points_milli, g.max_points_milli, g.passed FROM `' . $this->db->table( 'ccap_assignment_submission' ) . '` r LEFT JOIN `' . $this->db->table( 'ccap_assignment_grade' ) . "` g ON g.id = r.current_grade_id WHERE r.course_id = %d AND r.status IN ('submitted', 'returned', 'graded') AND r.id > %d{$users} ORDER BY r.id LIMIT %d";
		}
		$rows = $this->db->rows( $this->db->prepare( $sql, $course_id, $after, $limit ) );
		$more = count( $rows ) > $per_page;
		$rows = array_slice( $rows, 0, $per_page );
		$last = end( $rows );
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'course_id'      => $course_id,
			'course_uid'     => \CourseCaptain\Access\GrantService::course_uid( $this->db, $course_id ),
			'kind'           => $kind,
			'items'          => array_map( fn( array $row ): array => $this->item( $kind, $row ), $rows ),
			'next_cursor'    => $more && is_array( $last ) ? (int) $last['id'] : null,
		);
	}

	/**
	 * Viewer scope: null = all learners, list = group IDs (like the course report, B-3).
	 *
	 * @param Actor     $viewer    Viewer.
	 * @param int       $course_id Course.
	 * @param Relations $relations Relations.
	 * @return list<int>|null
	 * @throws CourseException `ccap_forbidden`.
	 */
	private function scope( Actor $viewer, int $course_id, Relations $relations ): ?array {
		if ( $viewer->user_id <= 0 || ! user_can( $viewer->user_id, 'ccap_view_reports' ) || $relations->is_locked( $viewer->user_id ) ) {
			throw new CourseException( 'ccap_forbidden', 'Not allowed to view results.', 403 );
		}
		if ( PolicyService::has_site_wide_learner_scope( $viewer->user_id ) ) {
			return null;
		}
		$groups = $relations->trainer_groups( $viewer->user_id, $course_id );
		if ( array() === $groups ) {
			throw new CourseException( 'ccap_forbidden', 'Course not assigned.', 403 );
		}
		return array( 0 ) === $groups ? null : $groups;
	}

	/**
	 * Public item of one row.
	 *
	 * @param string               $kind Kind.
	 * @param array<string, mixed> $row  Row.
	 * @return array<string, mixed>
	 */
	private function item( string $kind, array $row ): array {
		$int  = static fn( $v ): ?int => null === $v ? null : (int) $v;
		$bool = static fn( $v ): ?bool => null === $v ? null : '1' === (string) $v;
		$base = array(
			'kind'      => $kind,
			'result_id' => (int) $row['id'],
		);
		if ( 'quiz' === $kind ) {
			$data = json_decode( (string) ( $row['data'] ?? '' ), true );
			$data = is_array( $data ) ? $data : array();
			return $base + array(
				'lesson_id'        => (int) $row['activity_id'],
				'user_ref'         => 'user:' . (int) $row['user_id'],
				'status'           => (string) $row['status'],
				'answered'         => (int) ( $data['answered'] ?? 0 ),
				'correct'          => (int) ( $data['correct'] ?? 0 ),
				'total'            => (int) ( $data['total'] ?? 0 ),
				'completed_at'     => $row['completed_at'],
				'last_activity_at' => $row['last_access_at'],
			);
		}
		if ( 'exam' === $kind ) {
			return $base + array(
				'session_uid'      => (string) $row['uid'],
				'rule_uid'         => null === $row['rule_uid'] ? null : (string) $row['rule_uid'],
				'user_ref'         => 'user:' . (int) $row['user_id'],
				'mode'             => (string) $row['mode'],
				'evaluation_no'    => (int) $row['evaluation_no'],
				'points_milli'     => $int( $row['points_milli'] ),
				'max_points_milli' => $int( $row['max_points_milli'] ),
				'passed'           => $bool( $row['passed'] ),
				'submitted_at'     => $row['submitted_at'],
				'evaluated_at'     => $row['evaluated_at'],
			);
		}
		return $base + array(
			'submission_uid'   => (string) $row['uid'],
			'lesson_id'        => (int) $row['activity_id'],
			'user_ref'         => 'user:' . (int) $row['user_id'],
			'submission_no'    => (int) $row['submission_no'],
			'status'           => (string) $row['status'],
			'submitted_at'     => $row['submitted_at'],
			'returned_at'      => $row['returned_at'],
			'graded_at'        => $row['graded_at'],
			'evaluation_no'    => $int( $row['evaluation_no'] ),
			'points_milli'     => $int( $row['points_milli'] ),
			'max_points_milli' => $int( $row['max_points_milli'] ),
			'passed'           => $bool( $row['passed'] ),
		);
	}
}
