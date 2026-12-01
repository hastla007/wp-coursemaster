<?php
/**
 * Solution media of a question (E-376, MED-005).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Question;

use CourseCaptain\Access\ProtectedFiles;
use CourseCaptain\Access\ProtectedStorage;
use CourseCaptain\Access\RightsGate;
use CourseCaptain\Activity\MediaLibrary;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Exam\ExamSessions;
use CourseCaptain\Learning\AnswerService;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\Decision;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Relations;
use CourseCaptain\Storage\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Media linked to a question revision with the role `solution`
 * (`ccap_content_media`). They are never part of the question payload;
 * a learner gets them only once the feedback of that question is
 * released, following the existing rules:
 *
 * - practice (R0-08 §4.5): after an own answer to the revision, while the
 *   learning feedback shows correct answers (`learning.feedback`);
 * - exam (E-20, E-147, E-229): after submit, when the result of an
 *   evaluated attempt with that revision shows the solutions
 *   (`feedback_visibility`, `show_correct_answers`,
 *   `show_correct_answers_when`, frozen in the snapshot);
 * - never while an own exam attempt with that question is running.
 *
 * Before that the file endpoint answers `403 ccap_content_locked`. Editors
 * of a course using the question are exempt (preview with a notice). A
 * medium that is also linked in another role (or to another object)
 * follows the rules of those links only; the release applies to media
 * used solely as solution. Solution media are always protected files.
 */
final class SolutionMedia {

	public const ROLE = 'solution';

	/**
	 * Autoloaded flag: a solution link was ever written on this site. Until
	 * then no request pays a query for solution media (R0-14 OP-04/OP-07).
	 */
	public const OPTION = 'course_captain_solution_media';

	/**
	 * Constructor.
	 *
	 * @param Database $db Database access.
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
	 * Whether this site has (ever had) solution media.
	 *
	 * @return bool
	 */
	public static function in_use(): bool {
		return '1' === (string) get_option( self::OPTION, '' );
	}

	/**
	 * Record that a solution link exists (idempotent, autoloaded).
	 *
	 * @return void
	 */
	public static function mark_in_use(): void {
		if ( ! self::in_use() ) {
			update_option( self::OPTION, '1', true );
		}
	}

	/**
	 * Solution media of revisions as learners get them after the release:
	 * active protected media without withheld foreign media (R0-10 §2.2).
	 *
	 * @param array $revision_ids Revisions.
	 * @phpstan-param list<int> $revision_ids
	 * @return array<int, list<array{uid: string, name: string, mime_type: string, url: string}>> Revision → media in order.
	 */
	public function of_revisions( array $revision_ids ): array {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $revision_ids ), static fn( int $id ): bool => $id > 0 ) ) );
		if ( array() === $ids || ! self::in_use() ) {
			return array();
		}
		$rows     = $this->db->rows( $this->db->prepare( 'SELECT cm.object_id, m.id, m.uid, m.mime_type, m.attachment_id FROM `' . $this->db->table( 'ccap_content_media' ) . '` cm JOIN `' . $this->db->table( 'ccap_media' ) . "` m ON m.id = cm.media_id WHERE cm.object_type = 'question_revision' AND cm.role = %s AND m.access = 'protected' AND m.status = 'active' AND cm.object_id IN (" . implode( ',', $ids ) . ') ORDER BY cm.object_id, cm.sort_order, m.id', self::ROLE ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integer list.
		$withheld = array() === $rows ? array() : RightsGate::current()->media( array_map( static fn( array $r ): int => (int) $r['id'], $rows ) );
		$out      = array();
		foreach ( $rows as $row ) {
			if ( isset( $withheld[ (int) $row['id'] ] ) ) {
				continue;
			}
			$attachment                       = (int) $row['attachment_id'];
			$path                             = $attachment > 0 ? (string) get_attached_file( $attachment, true ) : '';
			$out[ (int) $row['object_id'] ][] = array(
				'uid'       => (string) $row['uid'],
				'name'      => ProtectedFiles::download_name( $attachment > 0 ? (string) get_post_field( 'post_title', $attachment, 'raw' ) : '', '' === $path ? (string) $row['uid'] : $path ),
				'mime_type' => (string) $row['mime_type'],
				'url'       => ProtectedFiles::url( (string) $row['uid'] ),
			);
		}
		return $out;
	}

	/**
	 * Learner markup of released solution media (links to the checked endpoint).
	 *
	 * @param array<int, mixed> $media Items of {@see self::of_revisions()}.
	 * @return string Empty without media.
	 */
	public static function html( array $media ): string {
		$items = '';
		foreach ( $media as $item ) {
			if ( is_array( $item ) && '' !== (string) ( $item['url'] ?? '' ) ) {
				$items .= '<li><a href="' . esc_url( (string) $item['url'] ) . '">' . esc_html( (string) ( $item['name'] ?? '' ) ) . '</a></li>';
			}
		}
		return '' === $items ? '' : '<div class="ccap-solution-media"><p><strong>' . esc_html__( 'Solution material', 'course-captain' ) . '</strong></p><ul>' . $items . '</ul></div>';
	}

	/**
	 * Revisions that use a medium as solution, or null when the medium is
	 * not a pure solution medium (no solution link, or also linked otherwise).
	 *
	 * @param int $media_id Medium.
	 * @return list<int>|null
	 */
	public function solution_revisions( int $media_id ): ?array {
		if ( ! self::in_use() ) {
			return null;
		}
		$rows      = $this->db->rows( $this->db->prepare( 'SELECT object_type, object_id, role FROM `' . $this->db->table( 'ccap_content_media' ) . '` WHERE media_id = %d', $media_id ) );
		$revisions = array();
		foreach ( $rows as $row ) {
			if ( self::ROLE !== (string) $row['role'] || 'question_revision' !== (string) $row['object_type'] ) {
				return null;
			}
			$revisions[] = (int) $row['object_id'];
		}
		return array() === $revisions ? null : array_values( array_unique( $revisions ) );
	}

	/**
	 * Gate of the file endpoint for a pure solution medium (MED-005).
	 *
	 * @param Actor $actor    Requesting user.
	 * @param int   $media_id Medium.
	 * @return void
	 * @throws CourseException `403 ccap_content_locked` before the release.
	 */
	public function assert_released( Actor $actor, int $media_id ): void {
		$revisions = $this->solution_revisions( $media_id );
		if ( null === $revisions ) {
			return;
		}
		$courses = ( new Relations( $this->db ) )->courses_of_media( $media_id );
		foreach ( $courses as $course ) {
			if ( RightsGate::exempt( $actor->user_id, (int) $course ) ) {
				return;
			}
		}
		if ( array() === $courses && $actor->user_id > 0 && user_can( $actor->user_id, 'ccap_edit_courses' ) ) {
			return;
		}
		if ( ! $this->released( $actor->user_id, $revisions ) ) {
			throw new CourseException( Decision::CONTENT_LOCKED, 'solution_not_released', 403, array( 'reason' => 'solution_not_released' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Machine code constant.
		}
	}

	/**
	 * Whether the feedback of one of the revisions is released for a learner.
	 *
	 * @param int   $user_id   Learner.
	 * @param array $revisions Revisions carrying the medium.
	 * @phpstan-param list<int> $revisions
	 * @return bool
	 */
	public function released( int $user_id, array $revisions ): bool {
		$revisions = array_values( array_filter( array_map( 'intval', $revisions ), static fn( int $id ): bool => $id > 0 ) );
		if ( $user_id <= 0 || array() === $revisions ) {
			return false;
		}
		$list      = implode( ',', $revisions );
		$sessions  = $this->db->table( 'ccap_exam_session' );
		$questions = $this->db->table( 'ccap_exam_session_question' );
		// No solution while an own exam attempt with the question runs (R0-08 §4, GM-028).
		$running = $this->db->scalar( $this->db->prepare( "SELECT 1 FROM `{$sessions}` s JOIN `{$questions}` sq ON sq.session_id = s.id JOIN `" . $this->db->table( 'ccap_question_revision' ) . "` r ON r.question_id = sq.question_id WHERE s.user_id = %d AND s.status = 'in_progress' AND r.id IN ({$list}) LIMIT 1", $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integer list.
		if ( null !== $running ) {
			return false;
		}
		if ( AnswerService::show_correct_answers() && null !== $this->db->scalar( $this->db->prepare( 'SELECT 1 FROM `' . $this->db->table( 'ccap_attempt' ) . "` WHERE user_id = %d AND revision_id IN ({$list}) LIMIT 1", $user_id ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integer list.
			return true;
		}
		$rows = $this->db->rows( $this->db->prepare( "SELECT DISTINCT s.* FROM `{$sessions}` s JOIN `{$questions}` sq ON sq.session_id = s.id WHERE s.user_id = %d AND s.status = 'evaluated' AND sq.revision_id IN ({$list}) ORDER BY s.id DESC", $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integer list.
		$exam = ExamSessions::current();
		foreach ( $rows as $row ) {
			if ( ! empty( $exam->learner_result( $row, (array) json_decode( (string) $row['snapshot'], true ) )['solutions_visible'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Attachment IDs of the solution media of a revision (editor).
	 *
	 * @param int $revision_id Revision.
	 * @return list<int>
	 */
	public function attachments( int $revision_id ): array {
		if ( $revision_id <= 0 ) {
			return array();
		}
		$ids = $this->db->wpdb()->get_col( $this->db->prepare( 'SELECT m.attachment_id FROM `' . $this->db->table( 'ccap_content_media' ) . '` cm JOIN `' . $this->db->table( 'ccap_media' ) . "` m ON m.id = cm.media_id WHERE cm.object_type = 'question_revision' AND cm.object_id = %d AND cm.role = %s AND m.attachment_id IS NOT NULL ORDER BY cm.sort_order, m.id", $revision_id, self::ROLE ) );
		return array_values( array_filter( array_map( 'intval', $ids ) ) );
	}

	/**
	 * Set the solution media of a draft revision from attachments (question
	 * editor). Each file becomes a protected course medium in the protected
	 * folder; an image without alternative text takes the one of the media
	 * library. Links of other roles stay.
	 *
	 * @param Actor $actor       Author (`upload_files`, `ccap_edit_courses`, edit right on the question).
	 * @param int   $revision_id Draft revision.
	 * @param array $attachments Attachments in order.
	 * @phpstan-param list<int> $attachments
	 * @return void
	 * @throws CourseException On missing rights, a forbidden file type or a failed move.
	 */
	public function sync( Actor $actor, int $revision_id, array $attachments ): void {
		$question = (int) $this->db->scalar( $this->db->prepare( 'SELECT question_id FROM `' . $this->db->table( 'ccap_question_revision' ) . "` WHERE id = %d AND editorial_status = 'draft'", $revision_id ) );
		if ( 0 === $question ) {
			throw new CourseException( 'ccap_revision_frozen', 'Only draft revisions take new media.', 409 );
		}
		CourseException::unless_allowed( PolicyService::instance()->decide( $actor, PolicyService::EDIT_QUESTION, array( $question ) ), 'Not allowed to edit this question.' );
		$library = MediaLibrary::current();
		$media   = array();
		foreach ( array_values( array_unique( array_filter( array_map( 'intval', $attachments ), static fn( int $id ): bool => $id > 0 ) ) ) as $attachment ) {
			$id = $library->register_attachment( $actor, $attachment );
			$this->db->execute( $this->db->prepare( 'UPDATE `' . $this->db->table( 'ccap_media' ) . "` SET access = 'protected', updated_at = %s WHERE id = %d AND access <> 'protected'", $this->db->now(), $id ) );
			ProtectedStorage::protect_attachment( $attachment, $id );
			$alt = trim( (string) get_post_meta( $attachment, '_wp_attachment_image_alt', true ) );
			if ( '' !== $alt ) {
				$this->db->execute( $this->db->prepare( 'UPDATE `' . $this->db->table( 'ccap_media' ) . "` SET alt_text = %s, updated_at = %s WHERE id = %d AND media_type = 'image' AND alt_text IS NULL", $alt, $this->db->now(), $id ) );
			}
			$media[] = $id;
		}
		$table = $this->db->table( 'ccap_content_media' );
		$keep  = array() === $media ? '' : ' AND media_id NOT IN (' . implode( ',', $media ) . ')';
		if ( array() !== $media ) {
			self::mark_in_use();
		}
		foreach ( $media as $i => $id ) {
			$library->attach( $actor, $id, 'question_revision', $revision_id, self::ROLE, $i + 1 );
		}
		$this->db->execute( $this->db->prepare( "DELETE FROM `{$table}` WHERE object_type = 'question_revision' AND object_id = %d AND role = %s" . $keep, $revision_id, self::ROLE ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Integer list.
	}
}
