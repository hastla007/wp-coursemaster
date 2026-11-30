<?php
/**
 * Lessons of a module in the module editor (R2-04 keyboard ordering).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Admin;

use CourseCaptain\Activity\ActivityService;
use CourseCaptain\Cache\StructureCache;
use CourseCaptain\Course\CourseStructure;
use CourseCaptain\Event\AuditLog;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Relations;
use CourseCaptain\Storage\Database;

defined( 'ABSPATH' ) || exit;

/**
 * The order of lessons is their "Order" (`menu_order`); so far it could only
 * be set one lesson at a time in the page attributes of each lesson. This
 * panel lists the lessons of the module with a number field each (works
 * without JavaScript) plus move buttons ({@see BuilderUi}), links to edit
 * the lesson, and a link to add a new lesson that is already put into the
 * module. Saving writes `menu_order` of the changed lessons the author may
 * edit; a stale form (block editor background save) is not applied.
 */
final class ModuleLessons {

	public const BOX   = 'ccap-module-lessons';
	public const NONCE = 'ccap_module_lessons_nonce';

	/**
	 * Nonce action.
	 *
	 * @param int $module_id Module.
	 * @return string
	 */
	public static function nonce_action( int $module_id ): string {
		return 'ccap_module_lessons_' . $module_id;
	}

	/**
	 * Meta box.
	 *
	 * @param \WP_Post $post Module.
	 * @return void
	 */
	public static function render( \WP_Post $post ): void {
		echo self::html( $post ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped while building.
	}

	/**
	 * Panel HTML.
	 *
	 * @param \WP_Post $post Module.
	 * @return string
	 */
	public static function html( \WP_Post $post ): string {
		$module  = (int) $post->ID;
		$lessons = CourseStructure::current()->lessons( $module );
		$html    = wp_nonce_field( self::nonce_action( $module ), self::NONCE, true, false );
		$html   .= '<div data-ccap-reorder data-ccap-step="10">' . BuilderUi::status_region();
		$html   .= '<table class="widefat striped"><caption class="screen-reader-text">' . esc_html__( 'Lessons of this module', 'course-captain' ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Lesson', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Activity type', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Status', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Position', 'course-captain' ) . '</th></tr></thead><tbody>';
		if ( array() === $lessons ) {
			$html .= '<tr><td colspan="4">' . esc_html__( 'This module has no lessons yet.', 'course-captain' ) . '</td></tr>';
		}
		foreach ( $lessons as $i => $lesson ) {
			$title = '' === $lesson->post_title ? __( '(no title)', 'course-captain' ) : $lesson->post_title;
			$id    = 'ccap-ml-' . (int) $lesson->ID;
			$edit  = current_user_can( 'edit_post', $lesson->ID ) ? (string) get_edit_post_link( (int) $lesson->ID, 'raw' ) : '';
			$html .= '<tr data-ccap-row data-ccap-title="' . esc_attr( $title ) . '"><th scope="row">' . ( '' === $edit ? esc_html( $title ) : '<a href="' . esc_url( $edit ) . '">' . esc_html( $title ) . '</a>' ) . '<input type="hidden" name="ccap_ml[' . (int) $i . '][lesson_id]" value="' . (int) $lesson->ID . '"></th>';
			$html .= '<td>' . esc_html( PreviewScreen::activity_label( ActivityService::definition( (int) $lesson->ID )['type'] ) ) . '</td>';
			$html .= '<td>' . esc_html( 'publish' === $lesson->post_status ? __( 'published', 'course-captain' ) : __( 'not published', 'course-captain' ) ) . '</td>';
			$html .= '<td><label class="screen-reader-text" for="' . esc_attr( $id ) . '">' . esc_html( sprintf( /* translators: %s: title of the question or lesson */ __( 'Position of %s', 'course-captain' ), $title ) ) . '</label><input id="' . esc_attr( $id ) . '" type="number" min="0" step="1" class="small-text" data-ccap-pos name="ccap_ml[' . (int) $i . '][menu_order]" value="' . (int) $lesson->menu_order . '"> ' . BuilderUi::move_buttons( $title ) . '</td></tr>';
		}
		$html .= '</tbody></table></div>';
		$html .= '<input type="hidden" name="ccap_ml_rev" value="' . esc_attr( self::rev( $lessons ) ) . '">';
		$type  = get_post_type_object( Relations::LESSON_TYPE );
		$links = '';
		if ( 'auto-draft' !== $post->post_status && null !== $type && current_user_can( (string) $type->cap->create_posts ) ) {
			$links .= '<li><a href="' . esc_url( admin_url( 'post-new.php?post_type=' . Relations::LESSON_TYPE . '&ccap_module=' . $module ) ) . '">' . esc_html__( 'Add a lesson to this module', 'course-captain' ) . '</a></li>';
		}
		if ( 'auto-draft' !== $post->post_status ) {
			$links .= '<li><a href="' . esc_url( add_query_arg( array( 'page' => QuestionsScreen::SLUG, 'module' => $module ), admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'Questions of this module (question bank)', 'course-captain' ) . '</a></li>'; // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short URL args.
			$links .= '<li><a href="' . esc_url( QuestionsScreen::new_url( $module, 0, (string) get_edit_post_link( $module, 'raw' ) ) ) . '">' . esc_html__( 'Add a question to this module', 'course-captain' ) . '</a></li>';
		}
		$html .= '' === $links ? '' : '<ul>' . $links . '</ul>';
		return $html . '<p class="description">' . esc_html__( 'The new order is saved with the module. Learners keep their published course revision until the course is published again.', 'course-captain' ) . '</p>';
	}

	/**
	 * Save the panel (from `save_post_ccap_module`).
	 *
	 * @param int                  $module_id Module.
	 * @param array<string, mixed> $post      Unslashed POST data.
	 * @param int                  $user_id   Current user.
	 * @return list<string> Messages (empty = nothing to report).
	 */
	public static function save( int $module_id, array $post, int $user_id ): array {
		if ( ! isset( $post[ self::NONCE ] ) || ! wp_verify_nonce( (string) $post[ self::NONCE ], self::nonce_action( $module_id ) ) ) {
			return array();
		}
		$actor = Actor::user( $user_id );
		if ( ! PolicyService::instance()->decide( $actor, PolicyService::EDIT_COURSE_ITEM, array( $module_id, 'module' ) )->allowed ) {
			return array( __( 'You may not change the lessons of this module.', 'course-captain' ) );
		}
		$lessons = CourseStructure::current()->lessons( $module_id );
		if ( ! hash_equals( self::rev( $lessons ), (string) ( $post['ccap_ml_rev'] ?? '' ) ) ) {
			return array( __( 'The lessons of this module were changed by an earlier save. The order was not saved; reload the page to change it.', 'course-captain' ) );
		}
		$current = array();
		foreach ( $lessons as $lesson ) {
			$current[ (int) $lesson->ID ] = (int) $lesson->menu_order;
		}
		$changed = array();
		foreach ( (array) ( $post['ccap_ml'] ?? array() ) as $row ) {
			$row    = (array) $row;
			$lesson = absint( $row['lesson_id'] ?? 0 );
			$order  = (string) ( $row['menu_order'] ?? '' );
			if ( ! isset( $current[ $lesson ] ) ) {
				continue;
			}
			if ( 1 !== preg_match( '/^\d{1,9}$/', $order ) ) {
				return array( __( 'Positions must be whole numbers. The order of the lessons was not changed.', 'course-captain' ) );
			}
			if ( (int) $order !== $current[ $lesson ] ) {
				if ( ! user_can( $user_id, 'edit_post', $lesson ) ) {
					return array( __( 'You may not change all lessons of this module. The order was not changed.', 'course-captain' ) );
				}
				$changed[ $lesson ] = (int) $order;
			}
		}
		if ( array() === $changed ) {
			return array();
		}
		global $wpdb;
		foreach ( $changed as $lesson => $order ) {
			$wpdb->update( $wpdb->posts, array( 'menu_order' => $order ), array( 'ID' => $lesson ), array( '%d' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Order only; wp_update_post() would re-run the save hooks of the editor request.
			clean_post_cache( $lesson );
		}
		StructureCache::invalidate();
		\CourseCaptain\Cache\CacheStore::bump_content();
		AuditLog::write( Database::current(), $actor, 'module_lessons_reordered', 'module', (string) $module_id, null, array( 'lessons' => $changed ) );
		return array();
	}

	/**
	 * Version of the list (lesson IDs and order).
	 *
	 * @param array $lessons Lessons.
	 * @phpstan-param list<\WP_Post> $lessons
	 * @return string
	 */
	private static function rev( array $lessons ): string {
		return BuilderUi::rev( array_map( static fn( \WP_Post $l ): array => array( (int) $l->ID, (int) $l->menu_order ), $lessons ) );
	}
}
