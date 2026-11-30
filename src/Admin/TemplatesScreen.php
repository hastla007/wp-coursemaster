<?php
/**
 * Admin page "Course templates" (R2-03).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Admin;

use CourseCaptain\Course\CourseException;
use CourseCaptain\Course\CourseTemplates;
use CourseCaptain\Policy\Actor;

defined( 'ABSPATH' ) || exit;

/**
 * Lists the neutral starter templates; "Check" runs the import dry run of
 * the template package and discards it, "Create course" imports it as a new
 * draft course and opens its editor. Both go through `admin-post` with a
 * nonce; the rights are checked in {@see CourseTemplates::install()}.
 */
final class TemplatesScreen {

	public const SLUG   = 'course-captain-templates';
	public const ACTION = 'ccap_course_template';
	public const CAP    = 'ccap_import_content';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action(
			'admin_menu',
			static function (): void {
				add_submenu_page( EditorScreens::MENU, __( 'Course templates', 'course-captain' ), __( 'Course templates', 'course-captain' ), self::CAP, self::SLUG, array( self::class, 'render' ), 8 );
			},
			21
		);
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Page output.
	 *
	 * @return void
	 */
	public static function render(): void {
		echo self::html( wp_unslash( $_GET ), get_current_user_id() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.Security.NonceVerification.Recommended -- Escaped while building; read-only view parameters.
	}

	/**
	 * Admin-post entry point.
	 *
	 * @return void
	 */
	public static function handle(): void {
		$out = self::process( wp_unslash( $_POST ), get_current_user_id() ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in process().
		if ( $out['course_id'] > 0 ) {
			wp_safe_redirect( add_query_arg( 'ccap_template_created', '1', (string) get_edit_post_link( $out['course_id'], 'raw' ) ) );
			exit;
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'        => self::SLUG,
					'ccap_result' => $out['result'],
					'template'    => $out['template'],
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Run a form action.
	 *
	 * @param array<string, mixed> $post    Form data (unslashed).
	 * @param int                  $user_id User.
	 * @return array{result: string, template: string, course_id: int}
	 */
	public static function process( array $post, int $user_id ): array {
		$nonce    = isset( $post['_wpnonce'] ) && is_string( $post['_wpnonce'] ) ? $post['_wpnonce'] : '';
		$template = isset( $post['template'] ) && is_string( $post['template'] ) ? sanitize_key( $post['template'] ) : '';
		$out      = array(
			'result'    => 'error',
			'template'  => in_array( $template, CourseTemplates::KEYS, true ) ? $template : '',
			'course_id' => 0,
		);
		if ( ! wp_verify_nonce( $nonce, self::ACTION ) ) {
			$out['result'] = 'nonce';
			return $out;
		}
		$check = 'check' === ( $post['mode'] ?? '' );
		try {
			$result           = CourseTemplates::current()->install( Actor::user( $user_id ), $template, $check );
			$out['result']    = $check ? 'checked' : 'created';
			$out['course_id'] = $result['course_id'];
		} catch ( CourseException $e ) {
			$out['result'] = 'ccap_forbidden' === $e->error_code ? 'forbidden' : 'error';
		}
		return $out;
	}

	/**
	 * Page HTML.
	 *
	 * @param array<string, mixed> $get     Query (unslashed).
	 * @param int                  $user_id User.
	 * @return string
	 */
	public static function html( array $get, int $user_id ): string {
		if ( ! user_can( $user_id, self::CAP ) ) {
			return '<div class="wrap"><h1>' . esc_html__( 'Course templates', 'course-captain' ) . '</h1><p>' . esc_html__( 'You are not allowed to create courses from templates.', 'course-captain' ) . '</p></div>';
		}
		$catalog = CourseTemplates::catalog();
		$result  = isset( $get['ccap_result'] ) && is_string( $get['ccap_result'] ) ? sanitize_key( $get['ccap_result'] ) : '';
		$current = isset( $get['template'] ) && is_string( $get['template'] ) ? sanitize_key( $get['template'] ) : '';
		$html    = '<div class="wrap"><h1>' . esc_html__( 'Course templates', 'course-captain' ) . '</h1>';
		$html   .= '<p>' . esc_html__( 'Create a new draft course with neutral placeholder texts. The template runs through the normal import check; nothing is published, and you replace the placeholders before you publish the course.', 'course-captain' ) . '</p>';
		$notice  = array(
			'checked'   => array( 'success', __( 'Check passed: the template can be imported without errors. Nothing was created.', 'course-captain' ) ),
			'forbidden' => array( 'error', __( 'You are not allowed to create courses from templates. This needs the rights to import content and to publish courses.', 'course-captain' ) ),
			'error'     => array( 'error', __( 'The course could not be created from the template. Please try again or contact support.', 'course-captain' ) ),
			'nonce'     => array( 'error', __( 'The form has expired. Please try again.', 'course-captain' ) ),
		)[ $result ] ?? null;
		if ( null !== $notice ) {
			$title = isset( $catalog[ $current ] ) ? ' ' . $catalog[ $current ]['title'] . '.' : '';
			$html .= '<div class="notice notice-' . esc_attr( $notice[0] ) . '" role="' . ( 'error' === $notice[0] ? 'alert' : 'status' ) . '"><p>' . esc_html( $notice[1] . $title ) . '</p></div>';
		}
		$html .= '<ul class="ccap-templates">';
		foreach ( $catalog as $key => $entry ) {
			$parts = array(
				/* translators: %s: number of modules */
				sprintf( _n( '%s module', '%s modules', $entry['modules'], 'course-captain' ), number_format_i18n( $entry['modules'] ) ),
				/* translators: %s: number of lessons */
				sprintf( _n( '%s lesson', '%s lessons', $entry['lessons'], 'course-captain' ), number_format_i18n( $entry['lessons'] ) ),
			);
			if ( $entry['questions'] > 0 ) {
				/* translators: %s: number of placeholder questions */
				$parts[] = sprintf( _n( '%s placeholder question', '%s placeholder questions', $entry['questions'], 'course-captain' ), number_format_i18n( $entry['questions'] ) );
			}
			if ( $entry['flashcards'] > 0 ) {
				/* translators: %s: number of placeholder flashcards */
				$parts[] = sprintf( _n( '%s placeholder flashcard', '%s placeholder flashcards', $entry['flashcards'], 'course-captain' ), number_format_i18n( $entry['flashcards'] ) );
			}
			if ( $entry['exam'] ) {
				$parts[] = __( 'draft exam', 'course-captain' );
			}
			/* translators: %s: number of course FAQ entries */
			$parts[] = sprintf( _n( '%s course FAQ entry', '%s course FAQ entries', CourseTemplates::FAQ_COUNT, 'course-captain' ), number_format_i18n( CourseTemplates::FAQ_COUNT ) );
			$id      = 'ccap-template-' . $key;
			$html   .= '<li class="card" aria-labelledby="' . esc_attr( $id ) . '"><h2 id="' . esc_attr( $id ) . '">' . esc_html( $entry['title'] ) . '</h2>';
			$html   .= '<p>' . esc_html( $entry['description'] ) . '</p>';
			$html   .= '<p>' . esc_html( implode( ', ', $parts ) ) . '</p>';
			$html   .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			$html   .= '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
			$html   .= '<input type="hidden" name="template" value="' . esc_attr( $key ) . '" />';
			$html   .= wp_nonce_field( self::ACTION, '_wpnonce', true, false );
			$html   .= '<p><button type="submit" name="mode" value="create" class="button button-primary" aria-describedby="' . esc_attr( $id ) . '">' . esc_html__( 'Create course', 'course-captain' ) . '</button> ';
			$html   .= '<button type="submit" name="mode" value="check" class="button" aria-describedby="' . esc_attr( $id ) . '">' . esc_html__( 'Check only', 'course-captain' ) . '</button></p>';
			$html   .= '</form></li>';
		}
		$html .= '</ul></div>';
		return $html;
	}
}
