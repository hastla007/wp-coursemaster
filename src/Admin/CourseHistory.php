<?php
/**
 * Course revisions in the course editor (R2-04 "revisions").
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Admin;

use CourseCaptain\Course\CourseException;
use CourseCaptain\Course\CoursePublisher;
use CourseCaptain\Storage\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Two views next to "Publish revision": what the draft changes compared
 * with the published revision (modules and lessons added, removed, moved
 * or changed; counted in words), and the list of published revisions with
 * date, kind of change and note for learners. Published revisions are
 * immutable snapshots; they are not restored as a whole (the text of
 * single lessons, modules and the course is restored with the WordPress
 * revisions, linked from the tools panel).
 */
final class CourseHistory {

	public const MAX_ROWS = 10;

	/**
	 * Panel part.
	 *
	 * @param int $course_id Course.
	 * @return string
	 */
	public static function html( int $course_id ): string {
		$current = CoursePublisher::current()->current_revision( $course_id );
		if ( null === $current ) {
			return '';
		}
		$html  = self::pending( $course_id, (array) json_decode( (string) $current['structure'], true ) );
		$db    = Database::current();
		$rows  = $db->rows( $db->prepare( 'SELECT revision_no, change_class, notes, published_at FROM `' . $db->table( 'ccap_course_revision' ) . '` WHERE course_id = %d ORDER BY revision_no DESC LIMIT %d', $course_id, self::MAX_ROWS ) );
		$html .= '<details><summary>' . esc_html__( 'Published revisions', 'course-captain' ) . '</summary><table class="widefat striped"><caption class="screen-reader-text">' . esc_html__( 'Published revisions of this course', 'course-captain' ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Revision', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Published (UTC)', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Kind of change', 'course-captain' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$note  = trim( (string) ( $row['notes'] ?? '' ) );
			$html .= '<tr><td>' . (int) $row['revision_no'] . '</td><td>' . esc_html( (string) $row['published_at'] ) . '</td><td>' . esc_html( 'patch' === $row['change_class'] ? __( 'Correction', 'course-captain' ) : __( 'Content change', 'course-captain' ) ) . ( '' === $note ? '' : '<br><span class="description">' . esc_html( $note ) . '</span>' ) . '</td></tr>';
		}
		return $html . '</tbody></table></details>';
	}

	/**
	 * Changes of the draft against a published structure.
	 *
	 * @param int                  $course_id Course.
	 * @param array<string, mixed> $published Structure of the published revision.
	 * @return string
	 */
	public static function pending( int $course_id, array $published ): string {
		try {
			$draft = CoursePublisher::current()->build_structure( $course_id );
		} catch ( CourseException $e ) {
			return '';
		}
		$diff  = self::diff( $published, $draft );
		$lines = array();
		$texts = array(
			/* translators: %d: number of modules */
			'modules_added'   => _n_noop( '%d module added', '%d modules added', 'course-captain' ),
			/* translators: %d: number of modules */
			'modules_removed' => _n_noop( '%d module removed', '%d modules removed', 'course-captain' ),
			/* translators: %d: number of modules */
			'modules_moved'   => _n_noop( '%d module moved or changed in its settings', '%d modules moved or changed in their settings', 'course-captain' ),
			/* translators: %d: number of lessons */
			'lessons_added'   => _n_noop( '%d lesson added', '%d lessons added', 'course-captain' ),
			/* translators: %d: number of lessons */
			'lessons_removed' => _n_noop( '%d lesson removed', '%d lessons removed', 'course-captain' ),
			/* translators: %d: number of lessons */
			'lessons_changed' => _n_noop( '%d lesson changed (text, activity or position)', '%d lessons changed (text, activity or position)', 'course-captain' ),
		);
		foreach ( $texts as $key => $noop ) {
			if ( $diff[ $key ] > 0 ) {
				$lines[] = sprintf( translate_nooped_plural( $noop, $diff[ $key ], 'course-captain' ), $diff[ $key ] );
			}
		}
		if ( array() === $lines ) {
			return '<p>' . esc_html__( 'No unpublished changes to modules and lessons.', 'course-captain' ) . '</p>';
		}
		return '<p>' . esc_html__( 'Unpublished changes since the published revision:', 'course-captain' ) . '</p><ul>' . implode( '', array_map( static fn( string $l ): string => '<li>' . esc_html( $l ) . '</li>', $lines ) ) . '</ul>';
	}

	/**
	 * Count the differences of two structures (format_version 1).
	 *
	 * @param array<string, mixed> $old Published structure.
	 * @param array<string, mixed> $draft Draft structure.
	 * @return array{modules_added: int, modules_removed: int, modules_moved: int, lessons_added: int, lessons_removed: int, lessons_changed: int}
	 */
	public static function diff( array $old, array $draft ): array {
		$index                             = static function ( array $structure ): array {
			$modules = array();
			$lessons = array();
			foreach ( (array) ( $structure['modules'] ?? array() ) as $m => $module ) {
				$module                                       = (array) $module;
				$modules[ (string) ( $module['uid'] ?? '' ) ] = array( $m, (int) ( $module['sort_order'] ?? 0 ), (bool) ( $module['required'] ?? true ), $module['rules'] ?? null );
				foreach ( (array) ( $module['lessons'] ?? array() ) as $l => $lesson ) {
					$lesson                                       = (array) $lesson;
					$lessons[ (string) ( $lesson['uid'] ?? '' ) ] = array( (string) ( $module['uid'] ?? '' ), $l, (string) ( $lesson['content_hash'] ?? '' ), (string) ( $lesson['activity_type'] ?? '' ), wp_json_encode( $lesson['activity'] ?? null ) );
				}
			}
			return array( $modules, $lessons );
		};
		list( $old_modules, $old_lessons ) = $index( $old );
		list( $new_modules, $new_lessons ) = $index( $draft );
		$changed                           = 0;
		foreach ( array_intersect_key( $new_lessons, $old_lessons ) as $uid => $row ) {
			$changed += $row === $old_lessons[ $uid ] ? 0 : 1;
		}
		$moved = 0;
		foreach ( array_intersect_key( $new_modules, $old_modules ) as $uid => $row ) {
			$moved += $row === $old_modules[ $uid ] ? 0 : 1;
		}
		return array(
			'modules_added'   => count( array_diff_key( $new_modules, $old_modules ) ),
			'modules_removed' => count( array_diff_key( $old_modules, $new_modules ) ),
			'modules_moved'   => $moved,
			'lessons_added'   => count( array_diff_key( $new_lessons, $old_lessons ) ),
			'lessons_removed' => count( array_diff_key( $old_lessons, $new_lessons ) ),
			'lessons_changed' => $changed,
		);
	}
}
