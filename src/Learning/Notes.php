<?php
/**
 * Private learning notes per lesson (R2-01, R0-11 BS-07 F2, E-397).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Learning;

use CourseCaptain\Access\ContentGate;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\Relations;
use CourseCaptain\Storage\Database;
use CourseCaptain\Storage\RateLimiter;

defined( 'ABSPATH' ) || exit;

/**
 * A note belongs to exactly one person and one lesson (the course is kept
 * as context for links and search). Privacy by default (E-397):
 *
 * - Only the author reads, changes, searches or deletes a note. There is
 *   no staff path: administrators, trainers and course managers do not see
 *   note content or note counts in Course Captain. The only ways out are
 *   the person's own data export and the WordPress privacy exporter.
 * - Writing a new note needs learning access to the lesson (content gate);
 *   own notes stay readable, editable and deletable after the access ended.
 * - Foreign or unknown notes answer 404 `ccap_not_found` (no existence oracle).
 * - Plain text only, at most {@see self::MAX_LENGTH} characters, control
 *   characters removed; output is escaped by the caller. Limits per lesson
 *   and per person keep the storage load bounded.
 * - No audit entries and no events: writing a note is not an action other
 *   people need to see (R0-17 data minimisation).
 * - Retention like favorites (R0-31 RT-03/RT-46): kept until the person
 *   deletes the note or the account (eraser, account deletion).
 */
final class Notes {

	public const MAX_LENGTH      = 10000;
	public const MAX_PER_LESSON  = 50;
	public const MAX_PER_USER    = 2000;
	public const SEARCH_MIN      = 2;
	public const SEARCH_MAX      = 100;
	public const PER_PAGE_MAX    = 50;
	public const WRITES_PER_HOUR = 300;

	/**
	 * Constructor.
	 *
	 * @param Database    $db        Database access.
	 * @param Relations   $relations Course relations.
	 * @param ContentGate $gate      Content gate.
	 */
	public function __construct( private Database $db, private Relations $relations, private ContentGate $gate ) {
	}

	/**
	 * Instance for the current site.
	 *
	 * @return self
	 */
	public static function current(): self {
		$db = Database::current();
		return new self( $db, new Relations( $db ), ContentGate::current() );
	}

	/**
	 * Create a note on a lesson of a course.
	 *
	 * @param Actor  $actor     Learner.
	 * @param int    $course_id Course.
	 * @param int    $lesson_id Lesson.
	 * @param string $body      Text.
	 * @return array<string, mixed> The note.
	 * @throws CourseException 401, 404 (lesson not in the course), 403 (no access), 422 (`reason: empty|too_long|limit`).
	 */
	public function create( Actor $actor, int $course_id, int $lesson_id, string $body ): array {
		self::require_login( $actor );
		$this->lesson_in_course( $course_id, $lesson_id, true );
		$this->gate->lesson( $actor, $course_id, $lesson_id )->assert();
		$body = self::valid_body( $body );
		$this->rate_limit( $actor );
		$table = $this->db->table( 'ccap_note' );
		return $this->db->transaction(
			function ( Database $db ) use ( $actor, $course_id, $lesson_id, $body, $table ): array {
				// Serialise parallel writes of the same person (limits stay exact).
				$counts = (array) $db->row( $db->prepare( "SELECT COUNT(*) AS total, SUM(lesson_id = %d) AS lesson FROM `{$table}` WHERE user_id = %d FOR UPDATE", $lesson_id, $actor->user_id ) );
				if ( (int) ( $counts['lesson'] ?? 0 ) >= self::MAX_PER_LESSON || (int) ( $counts['total'] ?? 0 ) >= self::MAX_PER_USER ) {
					throw new CourseException( 'ccap_validation_failed', 'Note limit reached.', 422, array( 'reason' => 'limit' ) );
				}
				$now = $db->now();
				$id  = $db->insert(
					'ccap_note',
					array(
						'uid'        => $db->uuid(),
						'user_id'    => $actor->user_id,
						'course_id'  => $course_id,
						'lesson_id'  => $lesson_id,
						'body'       => $body,
						'created_at' => $now,
						'updated_at' => $now,
					)
				);
				return self::present( (array) $db->row( $db->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $id ) ) );
			}
		);
	}

	/**
	 * Change the text of an own note.
	 *
	 * @param Actor    $actor    Author.
	 * @param string   $uid      Note UID.
	 * @param string   $body     New text.
	 * @param int|null $if_match Expected `row_version` (optional).
	 * @return array<string, mixed>
	 * @throws CourseException 401, 404, 409 `ccap_version_conflict`, 422.
	 */
	public function update( Actor $actor, string $uid, string $body, ?int $if_match = null ): array {
		$row  = $this->own( $actor, $uid );
		$body = self::valid_body( $body );
		$this->rate_limit( $actor );
		if ( null !== $if_match && $if_match !== (int) $row['row_version'] ) {
			throw new CourseException( 'ccap_version_conflict', 'The note changed in the meantime.', 409 );
		}
		if ( ! $this->db->compare_and_swap(
			'ccap_note',
			(int) $row['id'],
			(int) $row['row_version'],
			array(
				'body'       => $body,
				'updated_at' => $this->db->now(),
			)
		) ) {
			throw new CourseException( 'ccap_version_conflict', 'The note changed in the meantime.', 409 );
		}
		return self::present( $this->own( $actor, $uid ) );
	}

	/**
	 * Delete an own note (irreversible).
	 *
	 * @param Actor  $actor Author.
	 * @param string $uid   Note UID.
	 * @return void
	 * @throws CourseException 401, 404.
	 */
	public function delete( Actor $actor, string $uid ): void {
		$row = $this->own( $actor, $uid );
		$this->db->execute( $this->db->prepare( 'DELETE FROM `' . $this->db->table( 'ccap_note' ) . '` WHERE id = %d AND user_id = %d', (int) $row['id'], $actor->user_id ) );
	}

	/**
	 * One own note.
	 *
	 * @param Actor  $actor Author.
	 * @param string $uid   Note UID.
	 * @return array<string, mixed>
	 * @throws CourseException 401, 404.
	 */
	public function get( Actor $actor, string $uid ): array {
		return self::present( $this->own( $actor, $uid ) );
	}

	/**
	 * Own notes of a lesson (oldest first). The lesson must belong to the
	 * course; no access check (own data stays readable).
	 *
	 * @param Actor $actor     Learner.
	 * @param int   $course_id Course.
	 * @param int   $lesson_id Lesson.
	 * @return list<array<string, mixed>>
	 * @throws CourseException 401, 404.
	 */
	public function for_lesson( Actor $actor, int $course_id, int $lesson_id ): array {
		self::require_login( $actor );
		$this->lesson_in_course( $course_id, $lesson_id, false );
		$rows = $this->db->rows( $this->db->prepare( 'SELECT * FROM `' . $this->db->table( 'ccap_note' ) . '` WHERE user_id = %d AND lesson_id = %d ORDER BY created_at, id LIMIT %d', $actor->user_id, $lesson_id, self::MAX_PER_LESSON ) );
		return array_map( array( self::class, 'present' ), $rows );
	}

	/**
	 * Own notes, newest change first, optionally filtered by a search text
	 * (case-insensitive substring of the text) and a course.
	 *
	 * @param Actor    $actor     Learner.
	 * @param string   $query     Search text ('' = all).
	 * @param int|null $course_id Only this course.
	 * @param int      $page      Page (1-based).
	 * @param int      $per_page  Page size (1…50).
	 * @return array{items: list<array<string, mixed>>, total: int, pages: int}
	 * @throws CourseException 401, 422 `ccap_invalid_param` (`reason: query_length`).
	 */
	public function search( Actor $actor, string $query = '', ?int $course_id = null, int $page = 1, int $per_page = 20 ): array {
		self::require_login( $actor );
		$query = trim( (string) preg_replace( '/\s+/u', ' ', self::clean( $query ) ) );
		if ( '' !== $query && ( mb_strlen( $query ) < self::SEARCH_MIN || mb_strlen( $query ) > self::SEARCH_MAX ) ) {
			throw new CourseException( 'ccap_invalid_param', 'Search text length.', 422, array( 'reason' => 'query_length' ) );
		}
		$per_page = max( 1, min( self::PER_PAGE_MAX, $per_page ) );
		$page     = max( 1, $page );
		$table    = $this->db->table( 'ccap_note' );
		$where    = $this->db->prepare( 'WHERE user_id = %d', $actor->user_id );
		if ( null !== $course_id ) {
			$where .= $this->db->prepare( ' AND course_id = %d', $course_id );
		}
		if ( '' !== $query ) {
			$where .= $this->db->prepare( ' AND body LIKE %s', '%' . $this->db->wpdb()->esc_like( $query ) . '%' );
		}
		$total = (int) $this->db->scalar( "SELECT COUNT(*) FROM `{$table}` {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Prepared parts.
		$rows  = $this->db->rows( $this->db->prepare( "SELECT * FROM `{$table}` {$where} ORDER BY updated_at DESC, id DESC LIMIT %d OFFSET %d", $per_page, ( $page - 1 ) * $per_page ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Prepared parts.
		return array(
			'items' => array_map( array( self::class, 'present' ), $rows ),
			'total' => $total,
			'pages' => (int) ceil( $total / $per_page ),
		);
	}

	/**
	 * Number of own notes (header link of the learning area).
	 *
	 * @param int $user_id User.
	 * @return int
	 */
	public function count( int $user_id ): int {
		return $user_id <= 0 ? 0 : (int) $this->db->scalar( $this->db->prepare( 'SELECT COUNT(*) FROM `' . $this->db->table( 'ccap_note' ) . '` WHERE user_id = %d', $user_id ) );
	}

	/**
	 * Public shape of a note (no internal ID, no user ID).
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 */
	public static function present( array $row ): array {
		return array(
			'uid'         => (string) $row['uid'],
			'course_id'   => (int) $row['course_id'],
			'lesson_id'   => (int) $row['lesson_id'],
			'body'        => (string) $row['body'],
			'row_version' => (int) $row['row_version'],
			'created_at'  => self::rfc( $row['created_at'] ),
			'updated_at'  => self::rfc( $row['updated_at'] ),
		);
	}

	/**
	 * Own note row or 404 (also for malformed UIDs).
	 *
	 * @param Actor  $actor Author.
	 * @param string $uid   UID.
	 * @return array<string, mixed>
	 * @throws CourseException 401, 404.
	 */
	private function own( Actor $actor, string $uid ): array {
		self::require_login( $actor );
		if ( 1 !== preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $uid ) ) {
			throw new CourseException( 'ccap_not_found', 'Unknown note.', 404 );
		}
		$row = $this->db->row( $this->db->prepare( 'SELECT * FROM `' . $this->db->table( 'ccap_note' ) . '` WHERE uid = %s', $uid ) );
		if ( null === $row || (int) $row['user_id'] !== $actor->user_id ) {
			throw new CourseException( 'ccap_not_found', 'Unknown note.', 404 );
		}
		return $row;
	}

	/**
	 * The lesson exists and belongs to the course (published for new notes).
	 *
	 * @param int  $course_id Course.
	 * @param int  $lesson_id Lesson.
	 * @param bool $published Require a published lesson.
	 * @return void
	 * @throws CourseException 404.
	 */
	private function lesson_in_course( int $course_id, int $lesson_id, bool $published ): void {
		$lesson = $this->relations->post( $lesson_id, Relations::LESSON_TYPE );
		if ( null === $lesson || $course_id <= 0 || ! in_array( $course_id, $this->relations->courses_of_item( $lesson ), true ) || ( $published && 'publish' !== $lesson->post_status ) ) {
			throw new CourseException( 'ccap_not_found', 'Unknown lesson.', 404 );
		}
	}

	/**
	 * Cleaned and checked note text.
	 *
	 * @param string $body Raw text.
	 * @return string
	 * @throws CourseException 422 `ccap_validation_failed` (`reason: empty|too_long`).
	 */
	private static function valid_body( string $body ): string {
		$body = trim( self::clean( $body ) );
		if ( '' === $body ) {
			throw new CourseException( 'ccap_validation_failed', 'The note is empty.', 422, array( 'reason' => 'empty' ) );
		}
		if ( mb_strlen( $body ) > self::MAX_LENGTH ) {
			throw new CourseException( 'ccap_validation_failed', 'The note is too long.', 422, array( 'reason' => 'too_long' ) );
		}
		return $body;
	}

	/**
	 * Plain text: valid UTF-8, no control characters (line breaks and tabs kept).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function clean( string $text ): string {
		$text = wp_check_invalid_utf8( $text, true );
		return (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', str_replace( "\r\n", "\n", $text ) );
	}

	/**
	 * Writes per person and hour (bucket `note_write`).
	 *
	 * @param Actor $actor Author.
	 * @return void
	 * @throws CourseException 429 `ccap_rate_limited`.
	 */
	private function rate_limit( Actor $actor ): void {
		RateLimiter::hit( $this->db, 'note_write', $actor->user_id, HOUR_IN_SECONDS, self::WRITES_PER_HOUR, time() );
	}

	/**
	 * Logged in (401).
	 *
	 * @param Actor $actor Actor.
	 * @return void
	 * @throws CourseException 401.
	 */
	private static function require_login( Actor $actor ): void {
		if ( $actor->user_id <= 0 ) {
			throw new CourseException( 'ccap_auth_required', 'Login required.', 401 );
		}
	}

	/**
	 * RFC 3339 UTC or null.
	 *
	 * @param mixed $datetime MySQL UTC datetime.
	 * @return string|null
	 */
	private static function rfc( $datetime ): ?string {
		if ( null === $datetime || '' === $datetime ) {
			return null;
		}
		$time = strtotime( (string) $datetime . ' UTC' );
		return false === $time ? null : gmdate( 'Y-m-d\TH:i:s\Z', $time );
	}
}
