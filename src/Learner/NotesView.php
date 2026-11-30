<?php
/**
 * Private learning notes in the learning area: panel on the lesson page
 * and the page "My notes" with search (R2-01, E-397).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Learner;

use CourseCaptain\Course\CourseException;
use CourseCaptain\Course\CourseStructure;
use CourseCaptain\Kernel\Locale;
use CourseCaptain\Learning\Notes;
use CourseCaptain\Ops\Compatibility;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Rest\RestContract;
use CourseCaptain\Storage\StorageException;

defined( 'ABSPATH' ) || exit;

/**
 * Uses only the {@see Notes} service and works without JavaScript (forms,
 * PRG, nonce). Accessibility (R0-15): the panel is a named section with an
 * `h2`, every text field has a visible label and its limit as description,
 * the privacy notice is read with the new-note field, edit and delete sit
 * in a native `details` element per note (keyboard operable), statuses are
 * text in a `status`/`alert` region (R2-07 D-4: deleting on "My notes" is
 * one step behind a `details` element as on the lesson page, and both say
 * that it cannot be undone), the search form is a `search`
 * landmark and announces the number of results. Note texts are the
 * learner's own words: always escaped, never run through content filters.
 * While the notes table is missing (code newer than the schema, MIG-016)
 * the panel says that notes are not available instead of failing the page.
 */
final class NotesView {

	/** Nonce action of the "My notes" page. */
	public const NONCE = 'ccap_notes';

	/** Path of the "My notes" page below the learning area. */
	public const ROUTE = '#^(?:notes|notizen)/?$#';

	/** Results per page of "My notes". */
	public const PER_PAGE = 20;

	/**
	 * URL of "My notes".
	 *
	 * @param array<string, string|int> $args Query arguments (`ccap_q`, `ccap_page`).
	 * @return string
	 */
	public static function url( array $args = array() ): string {
		$args = array_filter(
			$args,
			static fn( $v, string $k ): bool => 'ccap_page' === $k ? (int) $v > 1 : '' !== (string) $v,
			ARRAY_FILTER_USE_BOTH
		);
		return array() === $args ? LearningArea::url( 'notizen' ) : add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $args ) ), LearningArea::url( 'notizen' ) );
	}

	/**
	 * Whether the viewer has notes (header link).
	 *
	 * @param Actor $actor Viewer.
	 * @return bool
	 */
	public static function has_notes( Actor $actor ): bool {
		try {
			return Notes::current()->count( $actor->user_id ) > 0;
		} catch ( StorageException $e ) {
			unset( $e );
			return false;
		}
	}

	/**
	 * Notes panel of a lesson page (only rendered for an accessible lesson).
	 *
	 * @param Actor $actor     Learner.
	 * @param int   $course_id Course.
	 * @param int   $lesson_id Lesson.
	 * @return string
	 */
	public static function section( Actor $actor, int $course_id, int $lesson_id ): string {
		$html = '<section class="ccap-notes" aria-labelledby="ccap-notes-heading"><h2 id="ccap-notes-heading">' . esc_html__( 'My notes', 'course-captain' ) . '</h2>';
		try {
			$notes = Notes::current()->for_lesson( $actor, $course_id, $lesson_id );
		} catch ( CourseException $e ) {
			return $html . '<p>' . esc_html( RestContract::user_message( $e->error_code ) ) . '</p></section>';
		} catch ( StorageException $e ) {
			unset( $e );
			return $html . '<p>' . esc_html__( 'Notes are not available at the moment. Please try again later.', 'course-captain' ) . '</p></section>';
		}
		$action = LearningArea::lesson_url( LearningArea::course_uid( $course_id ), $lesson_id );
		$nonce  = wp_nonce_field( LessonView::NONCE . ':' . $lesson_id, '_wpnonce', false, false );
		$html  .= '<p id="ccap-notes-privacy">' . esc_html__( 'Only you can see your notes. Trainers and administrators cannot read them.', 'course-captain' ) . '</p>';
		$html  .= '<p id="ccap-notes-limit">' . esc_html( self::limit_hint() ) . '</p>';
		if ( array() === $notes ) {
			$html .= '<p>' . esc_html__( 'You have no notes on this lesson yet.', 'course-captain' ) . '</p>';
		} else {
			$html .= '<ol class="ccap-note-list">';
			foreach ( array_values( $notes ) as $i => $note ) {
				$uid   = (string) $note['uid'];
				$label = sprintf(
					/* translators: %s: number of the note on this lesson */
					__( 'Edit or delete note %s', 'course-captain' ),
					number_format_i18n( $i + 1 )
				);
				$html .= '<li id="ccap-note-' . esc_attr( $uid ) . '"><div class="ccap-note-body">' . self::body( (string) $note['body'] ) . '</div>'
					. '<p class="ccap-note-meta">' . esc_html( self::changed( $note ) ) . '</p>'
					. '<details><summary>' . esc_html( $label ) . '</summary>'
					. '<form method="post" action="' . esc_url( $action . '#ccap-note-' . $uid ) . '">' . $nonce
					. '<input type="hidden" name="note" value="' . esc_attr( $uid ) . '"><input type="hidden" name="row_version" value="' . (int) $note['row_version'] . '">'
					. '<p><label for="ccap-note-edit-' . esc_attr( $uid ) . '">' . esc_html__( 'Note text', 'course-captain' ) . '</label><br><textarea id="ccap-note-edit-' . esc_attr( $uid ) . '" name="note_body" rows="6" cols="60" maxlength="' . (int) Notes::MAX_LENGTH . '" aria-describedby="ccap-notes-limit">' . esc_textarea( (string) $note['body'] ) . '</textarea></p>'
					. '<p><button type="submit" class="ccap-button" name="ccap_do" value="note_save">' . esc_html__( 'Save changes', 'course-captain' ) . '</button> '
					. '<button type="submit" class="ccap-button" name="ccap_do" value="note_delete" aria-describedby="ccap-note-final-' . esc_attr( $uid ) . '">' . esc_html__( 'Delete note', 'course-captain' ) . '</button></p>'
					. '<p id="ccap-note-final-' . esc_attr( $uid ) . '" class="ccap-note-meta">' . esc_html__( 'Deleting a note cannot be undone.', 'course-captain' ) . '</p>'
					. '</form></details></li>';
			}
			$html .= '</ol>';
		}
		$html .= '<form method="post" action="' . esc_url( $action . '#ccap-notes-heading' ) . '">' . $nonce
			. '<p><label for="ccap-note-new">' . esc_html__( 'New note', 'course-captain' ) . '</label><br><textarea id="ccap-note-new" name="note_body" rows="6" cols="60" maxlength="' . (int) Notes::MAX_LENGTH . '" aria-describedby="ccap-notes-privacy ccap-notes-limit"></textarea></p>'
			. '<p><button type="submit" class="ccap-button" name="ccap_do" value="note_add">' . esc_html__( 'Add note', 'course-captain' ) . '</button></p></form>';
		return $html . '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( 'All my notes and search', 'course-captain' ) . '</a></p></section>';
	}

	/**
	 * Handle a note form of the lesson page (nonce checked by the caller).
	 *
	 * @param Actor                $actor     Learner.
	 * @param int                  $course_id Course.
	 * @param int                  $lesson_id Lesson.
	 * @param string               $action    `note_add`, `note_save` or `note_delete`.
	 * @param array<string, mixed> $post      Unslashed POST data.
	 * @return string Status for the redirect.
	 */
	public static function handle( Actor $actor, int $course_id, int $lesson_id, string $action, array $post ): string {
		$notes = Notes::current();
		$body  = isset( $post['note_body'] ) && is_string( $post['note_body'] ) ? $post['note_body'] : '';
		$uid   = isset( $post['note'] ) && is_string( $post['note'] ) ? $post['note'] : '';
		try {
			switch ( $action ) {
				case 'note_add':
					$notes->create( $actor, $course_id, $lesson_id, $body );
					return 'note_added';
				case 'note_save':
					$version = isset( $post['row_version'] ) && is_numeric( $post['row_version'] ) ? (int) $post['row_version'] : null;
					$notes->update( $actor, $uid, $body, $version );
					return 'note_saved';
				case 'note_delete':
					$notes->delete( $actor, $uid );
					return 'note_deleted';
				default:
					return 'ccap_invalid_param';
			}
		} catch ( CourseException $e ) {
			return self::error_status( $e );
		} catch ( StorageException $e ) {
			unset( $e );
			return 'ccap_temporarily_unavailable';
		}
	}

	/**
	 * Messages for the statuses of the note forms (null = not ours).
	 *
	 * @param string $status Status.
	 * @return array{text: string, ok: bool}|null
	 */
	public static function message( string $status ): ?array {
		$ok = array(
			'note_added'   => __( 'Your note has been saved.', 'course-captain' ),
			'note_saved'   => __( 'Your changes to the note have been saved.', 'course-captain' ),
			'note_deleted' => __( 'The note has been deleted.', 'course-captain' ),
		);
		if ( isset( $ok[ $status ] ) ) {
			return array(
				'text' => $ok[ $status ],
				'ok'   => true,
			);
		}
		$errors = array(
			'note_empty'    => __( 'The note is empty. Please write some text.', 'course-captain' ),
			'note_too_long' => self::limit_hint(),
			'note_limit'    => __( 'You have reached the maximum number of notes. Please delete notes you no longer need.', 'course-captain' ),
		);
		return isset( $errors[ $status ] ) ? array(
			'text' => 'note_too_long' === $status ? __( 'The note is too long.', 'course-captain' ) . ' ' . $errors[ $status ] : $errors[ $status ],
			'ok'   => false,
		) : null;
	}

	/**
	 * Status paragraph for a note status, '' when the status is not ours.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function status_html( string $status ): string {
		$message = self::message( $status );
		if ( null === $message ) {
			return '';
		}
		return $message['ok'] ? '<p class="ccap-status" role="status">' . esc_html( $message['text'] ) . '</p>' : '<p class="ccap-error" role="alert">' . esc_html( $message['text'] ) . '</p>';
	}

	/**
	 * Page "My notes": search and the own notes, newest change first.
	 *
	 * @param Actor                $actor  Learner.
	 * @param string               $status Status after a form post.
	 * @param array<string, mixed> $query  Display values `ccap_q` (search text) and `ccap_page`.
	 * @return array{status: int, title: string, title_attr: string, body: string}
	 */
	public static function page( Actor $actor, string $status = '', array $query = array() ): array {
		$q    = trim( (string) ( $query['ccap_q'] ?? '' ) );
		$page = max( 1, (int) ( $query['ccap_page'] ?? 1 ) );
		$html = self::status_html( $status );
		if ( '' === $html && '' !== $status ) {
			$html = '<p class="ccap-error" role="alert">' . esc_html( RestContract::user_message( $status ) ) . '</p>';
		}
		$html .= '<p>' . esc_html__( 'Only you can see your notes. Trainers and administrators cannot read them.', 'course-captain' ) . '</p>';
		$html .= self::search_form( $q );
		try {
			$result = Notes::current()->search( $actor, $q, null, $page, self::PER_PAGE );
		} catch ( CourseException $e ) {
			$text = 'query_length' === ( $e->data['reason'] ?? '' )
				? sprintf(
					/* translators: 1: minimum, 2: maximum number of characters */
					__( 'Please enter between %1$s and %2$s characters to search.', 'course-captain' ),
					number_format_i18n( Notes::SEARCH_MIN ),
					number_format_i18n( Notes::SEARCH_MAX )
				)
				: RestContract::user_message( $e->error_code );
			return self::page_parts( $html . '<p class="ccap-error" role="alert">' . esc_html( $text ) . '</p>' );
		} catch ( StorageException $e ) {
			unset( $e );
			return self::page_parts( $html . '<p role="alert">' . esc_html__( 'Notes are not available at the moment. Please try again later.', 'course-captain' ) . '</p>' );
		}
		$total = (int) $result['total'];
		if ( '' !== $q ) {
			$count = sprintf(
				/* translators: 1: number of notes, 2: search text */
				_n( '%1$s note found for “%2$s”.', '%1$s notes found for “%2$s”.', $total, 'course-captain' ),
				number_format_i18n( $total ),
				$q
			);
		} else {
			$count = sprintf(
				/* translators: %s: number of notes */
				_n( 'You have %s note.', 'You have %s notes.', $total, 'course-captain' ),
				number_format_i18n( $total )
			);
		}
		$html .= '<p id="ccap-notes-count" role="status">' . esc_html( $count ) . '</p>';
		if ( 0 === $total ) {
			$html .= '<p>' . esc_html( '' === $q ? __( 'You can write notes on every lesson you have access to.', 'course-captain' ) : __( 'No notes match your search.', 'course-captain' ) ) . '</p>';
			return self::page_parts( $html );
		}
		$html .= '<ol class="ccap-note-results">';
		foreach ( $result['items'] as $note ) {
			$html .= self::result( $note, $q );
		}
		$html .= '</ol>' . self::pagination( $q, $page, (int) $result['pages'] );
		return self::page_parts( $html );
	}

	/**
	 * Handle the delete form of "My notes"; returns the redirect target.
	 *
	 * @param Actor                $actor Learner.
	 * @param array<string, mixed> $post  Unslashed POST data.
	 * @return string
	 */
	public static function handle_page( Actor $actor, array $post ): string {
		$q      = isset( $post['ccap_q'] ) && is_string( $post['ccap_q'] ) ? sanitize_text_field( $post['ccap_q'] ) : '';
		$status = 'ccap_invalid_token';
		if ( false !== wp_verify_nonce( (string) ( $post['_wpnonce'] ?? '' ), self::NONCE ) ) {
			$status = 'note_delete' === ( $post['ccap_do'] ?? '' )
				? self::handle( $actor, 0, 0, 'note_delete', $post )
				: 'ccap_invalid_param';
		}
		return add_query_arg( 'ccap_status', $status, self::url( array( 'ccap_q' => $q ) ) ) . '#ccap-main';
	}

	/**
	 * Status code for a service error.
	 *
	 * @param CourseException $e Error.
	 * @return string
	 */
	private static function error_status( CourseException $e ): string {
		$reason = (string) ( $e->data['reason'] ?? '' );
		if ( 'ccap_validation_failed' === $e->error_code && in_array( $reason, array( 'empty', 'too_long', 'limit' ), true ) ) {
			return 'note_' . $reason;
		}
		return $e->error_code;
	}

	/**
	 * One search result with lesson link and delete form.
	 *
	 * @param array<string, mixed> $note Note.
	 * @param string               $q    Search text (kept after deleting).
	 * @return string
	 */
	private static function result( array $note, string $q ): string {
		$uid     = (string) $note['uid'];
		$course  = (int) $note['course_id'];
		$lesson  = get_post( (int) $note['lesson_id'] );
		$room    = get_post( $course );
		$lang    = Locale::content_attributes( CourseStructure::course_language( $course ) );
		$heading = 'ccap-note-heading-' . $uid;
		$title   = $lesson instanceof \WP_Post && 'ccap_lesson' === $lesson->post_type ? wp_strip_all_tags( $lesson->post_title ) : '';
		if ( '' === $title ) {
			$link = '<span>' . esc_html__( 'Lesson no longer available', 'course-captain' ) . '</span>';
		} else {
			$link = '<a href="' . esc_url( LearningArea::lesson_url( LearningArea::course_uid( $course ), (int) $note['lesson_id'] ) . '#ccap-note-' . $uid ) . '"' . $lang . '>' . esc_html( $title ) . '</a>';
		}
		$html = '<li><article aria-labelledby="' . esc_attr( $heading ) . '"><h2 id="' . esc_attr( $heading ) . '">' . $link . '</h2>';
		if ( $room instanceof \WP_Post && 'ccap_course' === $room->post_type ) {
			/* translators: %s: course title */
			$parts = explode( '%s', __( 'Course: %s', 'course-captain' ), 2 );
			$html .= '<p class="ccap-note-course">' . esc_html( $parts[0] ) . '<span' . $lang . '>' . esc_html( wp_strip_all_tags( $room->post_title ) ) . '</span>' . esc_html( $parts[1] ?? '' ) . '</p>';
		}
		$html .= '<div class="ccap-note-body">' . self::body( (string) $note['body'] ) . '</div><p class="ccap-note-meta">' . esc_html( self::changed( $note ) ) . '</p>';
		$html .= '<form method="post" action="' . esc_url( self::url() ) . '">' . wp_nonce_field( self::NONCE, '_wpnonce', false, false )
			. '<input type="hidden" name="note" value="' . esc_attr( $uid ) . '"><input type="hidden" name="ccap_q" value="' . esc_attr( $q ) . '">'
			. '<details><summary>' . esc_html__( 'Delete this note', 'course-captain' ) . '</summary><p id="ccap-note-final-' . esc_attr( $uid ) . '">' . esc_html__( 'Deleting a note cannot be undone.', 'course-captain' ) . '</p>'
			. '<p><button type="submit" class="ccap-button" name="ccap_do" value="note_delete" aria-describedby="' . esc_attr( $heading . ' ccap-note-final-' . $uid ) . '">' . esc_html__( 'Delete note', 'course-captain' ) . '</button></p></details></form>';
		return $html . '</article></li>';
	}

	/**
	 * Search form (GET; works with plain permalinks too).
	 *
	 * @param string $q Current search text.
	 * @return string
	 */
	private static function search_form( string $q ): string {
		$hidden = Compatibility::plain_permalinks() ? '<input type="hidden" name="' . esc_attr( LearningArea::QUERY_VAR ) . '" value="notizen">' : '';
		return '<form method="get" role="search" class="ccap-note-search" action="' . esc_url( Compatibility::plain_permalinks() ? home_url( '/' ) : self::url() ) . '" aria-label="' . esc_attr__( 'Search your notes', 'course-captain' ) . '">' . $hidden
			. '<p><label for="ccap-note-q">' . esc_html__( 'Search your notes', 'course-captain' ) . '</label><br><input type="search" id="ccap-note-q" name="ccap_q" value="' . esc_attr( $q ) . '" maxlength="' . (int) Notes::SEARCH_MAX . '" aria-describedby="ccap-note-q-hint"> '
			. '<button type="submit" class="ccap-button">' . esc_html__( 'Search', 'course-captain' ) . '</button><br><span id="ccap-note-q-hint">' . esc_html(
				sprintf(
					/* translators: %s: minimum number of characters */
					__( 'At least %s characters. Leave the field empty to see all notes.', 'course-captain' ),
					number_format_i18n( Notes::SEARCH_MIN )
				)
			) . '</span></p></form>';
	}

	/**
	 * Previous/next page links.
	 *
	 * @param string $q     Search text.
	 * @param int    $page  Current page.
	 * @param int    $pages Number of pages.
	 * @return string
	 */
	private static function pagination( string $q, int $page, int $pages ): string {
		if ( $pages <= 1 ) {
			return '';
		}
		$links = array();
		if ( $page > 1 ) {
			$links[] = '<li><a rel="prev" href="' . esc_url(
				self::url(
					array(
						'ccap_q'    => $q,
						'ccap_page' => $page - 1,
					)
				)
			) . '">' . esc_html__( 'Previous page', 'course-captain' ) . '</a></li>';
		}
		$links[] = '<li aria-current="page">' . esc_html(
			sprintf(
				/* translators: 1: current page, 2: number of pages */
				__( 'Page %1$s of %2$s', 'course-captain' ),
				number_format_i18n( $page ),
				number_format_i18n( $pages )
			)
		) . '</li>';
		if ( $page < $pages ) {
			$links[] = '<li><a rel="next" href="' . esc_url(
				self::url(
					array(
						'ccap_q'    => $q,
						'ccap_page' => $page + 1,
					)
				)
			) . '">' . esc_html__( 'Next page', 'course-captain' ) . '</a></li>';
		}
		return '<nav aria-label="' . esc_attr__( 'Pages of your notes', 'course-captain' ) . '"><ul class="ccap-lesson-nav">' . implode( '', $links ) . '</ul></nav>';
	}

	/**
	 * Page parts of "My notes".
	 *
	 * @param string $body Body.
	 * @return array{status: int, title: string, title_attr: string, body: string}
	 */
	private static function page_parts( string $body ): array {
		return array(
			'status'     => 200,
			'title'      => __( 'My notes', 'course-captain' ),
			'title_attr' => '',
			'body'       => $body,
		);
	}

	/**
	 * Note text as escaped paragraphs.
	 *
	 * @param string $body Text.
	 * @return string
	 */
	private static function body( string $body ): string {
		return wpautop( esc_html( $body ) );
	}

	/**
	 * "Last changed on …" in the site date and time format.
	 *
	 * @param array<string, mixed> $note Note.
	 * @return string
	 */
	private static function changed( array $note ): string {
		$time = is_string( $note['updated_at'] ?? null ) ? strtotime( (string) $note['updated_at'] ) : false;
		return sprintf(
			/* translators: %s: date and time */
			__( 'Last changed on %s', 'course-captain' ),
			false === $time ? '–' : (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time )
		);
	}

	/**
	 * Length limit as sentence.
	 *
	 * @return string
	 */
	private static function limit_hint(): string {
		return sprintf(
			/* translators: %s: maximum number of characters */
			__( 'Each note can have up to %s characters.', 'course-captain' ),
			number_format_i18n( Notes::MAX_LENGTH )
		);
	}
}
