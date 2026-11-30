<?php
/**
 * Shared parts of the builder panels (R2-04): keyboard reordering and links.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Admin;

use CourseCaptain\Policy\Relations;
use CourseCaptain\Storage\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Reordering never needs dragging (WCAG 2.5.7): every list keeps its
 * number fields ("Position"), which work without JavaScript; with
 * JavaScript each row also gets "Move up"/"Move down" buttons that move
 * the row, renumber the fields and announce the new position in a polite
 * live region (`assets/js/builder-reorder.js`). The order is stored with
 * the normal save of the panel. No keyboard shortcuts are added (they
 * would compete with the block editor and screen readers).
 */
final class BuilderUi {

	public const SCRIPT = 'ccap-builder-reorder';

	/**
	 * Layout rules: the move buttons stay hidden until the script runs.
	 */
	public const CSS = '.ccap-move{display:none;white-space:nowrap}.ccap-reorder-js .ccap-move{display:inline-block}.ccap-move .button{margin:2px 2px 2px 0}#ccap-course-structure td a{text-decoration:underline}';

	/**
	 * Move buttons of one row.
	 *
	 * @param string $title Visible name of the row (part of the accessible names).
	 * @return string
	 */
	public static function move_buttons( string $title ): string {
		$title = '' === $title ? __( '(no title)', 'course-captain' ) : $title;
		return '<span class="ccap-move">'
			. '<button type="button" class="button button-small" data-ccap-move="up">' . esc_html__( 'Move up', 'course-captain' ) . '<span class="screen-reader-text">: ' . esc_html( $title ) . '</span></button>'
			. '<button type="button" class="button button-small" data-ccap-move="down">' . esc_html__( 'Move down', 'course-captain' ) . '<span class="screen-reader-text">: ' . esc_html( $title ) . '</span></button>'
			. '</span>';
	}

	/**
	 * Polite live region of a reorderable list.
	 *
	 * @return string
	 */
	public static function status_region(): string {
		return '<p class="screen-reader-text" role="status" aria-live="polite" data-ccap-reorder-status></p>';
	}

	/**
	 * Version of a list as shown in a form (stale-form check of the block
	 * editor, which saves meta boxes again without reloading them).
	 *
	 * @param array<mixed> $rows Rows.
	 * @return string
	 */
	public static function rev( array $rows ): string {
		return md5( (string) wp_json_encode( $rows ) );
	}

	/**
	 * Register the reorder script and its texts (block editor of courses,
	 * modules and lessons).
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		wp_enqueue_script( self::SCRIPT, plugins_url( 'assets/js/builder-reorder.js', COURSE_CAPTAIN_FILE ), array(), COURSE_CAPTAIN_VERSION, true );
		wp_localize_script(
			self::SCRIPT,
			'ccapBuilderReorder',
			array(
				/* translators: 1: item title, 2: new position, 3: number of items */
				'moved'  => __( '%1$s moved to position %2$d of %3$d. Save to keep the new order.', 'course-captain' ),
				/* translators: %s: item title */
				'first'  => __( '%s is already in the first position.', 'course-captain' ),
				/* translators: %s: item title */
				'last'   => __( '%s is already in the last position.', 'course-captain' ),
				'noName' => __( '(no title)', 'course-captain' ),
			)
		);
	}

	/**
	 * Courses that contain a module, limited to those the viewer may edit.
	 *
	 * @param int $module_id Module.
	 * @return list<int>
	 */
	public static function editable_courses_of_module( int $module_id ): array {
		if ( $module_id <= 0 ) {
			return array();
		}
		$courses = ( new Relations( Database::current() ) )->courses_of_module( $module_id );
		return array_values( array_filter( $courses, static fn( int $course ): bool => current_user_can( 'edit_post', $course ) ) );
	}

	/**
	 * "Preview as learner" links of a module or lesson: one per course
	 * that contains it, jumping to the item (R2-04 "preview from every editor").
	 *
	 * @param int    $module_id Module.
	 * @param string $anchor    Anchor in the preview (without `#`).
	 * @return string List items (escaped) or ''.
	 */
	public static function preview_links( int $module_id, string $anchor ): string {
		$html    = '';
		$courses = self::editable_courses_of_module( $module_id );
		foreach ( $courses as $course ) {
			$label = 1 === count( $courses ) ? __( 'Preview as learner', 'course-captain' ) : sprintf( /* translators: %s: course title */ __( 'Preview as learner in "%s"', 'course-captain' ), (string) get_the_title( $course ) );
			$html .= '<li><a href="' . esc_url( PreviewScreen::url( $course ) . '#' . $anchor ) . '">' . esc_html( $label ) . '</a></li>';
		}
		return $html;
	}

	/**
	 * R2-07 D-3: links back up the structure from a module or lesson editor:
	 * the module of a lesson and every editable course that contains the
	 * module, so an author returns to the course to publish without the
	 * course list (where copies share the same title).
	 *
	 * @param \WP_Post $post Module or lesson.
	 * @return string List items (escaped) or ''.
	 */
	public static function parent_links( \WP_Post $post ): string {
		$html   = '';
		$module = Relations::LESSON_TYPE === $post->post_type ? (int) $post->post_parent : (int) $post->ID;
		if ( Relations::LESSON_TYPE === $post->post_type && $module > 0 && current_user_can( 'edit_post', $module ) ) {
			/* translators: %s: module title */
			$html .= '<li><a href="' . esc_url( (string) get_edit_post_link( $module, 'raw' ) ) . '">' . esc_html( sprintf( __( 'Edit module "%s"', 'course-captain' ), (string) get_the_title( $module ) ) ) . '</a></li>';
		}
		foreach ( self::editable_courses_of_module( $module ) as $course ) {
			/* translators: %s: course title */
			$html .= '<li><a href="' . esc_url( (string) get_edit_post_link( $course, 'raw' ) ) . '">' . esc_html( sprintf( __( 'Edit course "%s"', 'course-captain' ), (string) get_the_title( $course ) ) ) . '</a></li>';
		}
		return $html;
	}

	/**
	 * "Duplicate" link of a module or lesson (existing admin-post action).
	 *
	 * @param \WP_Post $post Module or lesson.
	 * @return string List item (escaped) or ''.
	 */
	public static function duplicate_link( \WP_Post $post ): string {
		if ( 'auto-draft' === $post->post_status || ! current_user_can( 'edit_post', $post->ID ) ) {
			return '';
		}
		$url   = wp_nonce_url( admin_url( 'admin-post.php?action=ccap_duplicate&post=' . (int) $post->ID ), 'ccap_duplicate_' . $post->ID );
		$label = Relations::MODULE_TYPE === $post->post_type ? __( 'Duplicate this module (as draft)', 'course-captain' ) : __( 'Duplicate this lesson (as draft)', 'course-captain' );
		return '<li><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></li>';
	}
}
