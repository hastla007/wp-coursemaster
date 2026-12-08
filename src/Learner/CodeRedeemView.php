<?php
/**
 * "Redeem code" screen of the learning area (R3-13, E-600; R0-19 R-52, E-279).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Learner;

use CourseCaptain\Connector\CodeRedeemer;
use CourseCaptain\Connector\ConnectorRegistry;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Course\ObjectIdentity;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Rest\RestContract;
use CourseCaptain\Storage\Database;

defined( 'ABSPATH' ) || exit;

/**
 * `/<area>/code-einloesen[?ccap_course=<course-uid>]`: one form that redeems
 * an access code through the same service as `POST /me/codes/redeem`
 * ({@see CodeRedeemRoutes::redeem()}, login, `Idempotency-Key`, fail-closed
 * rate limit, error envelope). The screen and its links exist only while a
 * compatible code redeemer is registered **and** enabled by the operator
 * (otherwise 404 with a neutral text).
 *
 * Without JavaScript the form posts to the learning area (nonce, PRG, the
 * result as a one-time message without the code). With JavaScript
 * (`assets/js/code-redeem.js`) the same form calls the REST route with the
 * form's idempotency key and shows the result in the live region; any
 * network or nonce problem falls back to the plain form post. The key is a
 * hidden field created with the page, so a double submit (double click,
 * reload of the post) reaches the redeemer once (CodeRedeemRoutes stores
 * `redeemed` answers for 7 days and answers repeats as `duplicate`).
 *
 * Below the form the learner sees the courses that codes unlocked, with
 * the same access state as on "My learning" (never a second, diverging
 * state). The code itself is never stored or echoed back.
 */
final class CodeRedeemView {

	/**
	 * Path of the screen: `code-einloesen` (alias `redeem`).
	 */
	public const ROUTE = '#^(?:redeem|code-einloesen)/?$#';

	/**
	 * Nonce action of the form.
	 */
	public const NONCE = 'ccap_redeem_code';

	/**
	 * Flash code of a result.
	 */
	private const FLASH = 'code_redeem';

	/**
	 * ID of the error text the code field points at (PB-RV3-22).
	 */
	public const ERROR_ID = 'ccap-redeem-error';

	/**
	 * Whether the screen is offered: a code redeemer is registered, compatible and enabled.
	 *
	 * @return bool
	 */
	public static function available(): bool {
		return array() !== CodeRedeemRoutes::redeemers( true );
	}

	/**
	 * URL of the screen, optionally for one course.
	 *
	 * @param string $course_uid Course UID ('' = any).
	 * @return string
	 */
	public static function url( string $course_uid = '' ): string {
		$url = LearningArea::url( 'code-einloesen' );
		return '' === $course_uid ? $url : add_query_arg( 'ccap_course', $course_uid, $url );
	}

	/**
	 * The page.
	 *
	 * @param Actor                $actor  Learner.
	 * @param string               $status Status after a form post (`done`, display only).
	 * @param array<string, mixed> $query  Display-only query values (`ccap_course`).
	 * @return array{status: int, title: string, title_attr: string, body: string}
	 * @throws CourseException `ccap_feature_unavailable` 404 while no redeemer is enabled.
	 */
	public static function page( Actor $actor, string $status = '', array $query = array() ): array {
		if ( ! self::available() ) {
			throw new CourseException( 'ccap_feature_unavailable', 'Code redemption is not available.', 404 );
		}
		unset( $status );
		$course     = self::course( (string) ( $query['ccap_course'] ?? '' ) );
		$course_uid = null === $course ? '' : LearningArea::course_uid( $course );
		$texts      = self::texts();
		$flash      = LearningArea::take_flash( $actor->user_id );
		$result     = null !== $flash && self::FLASH === $flash['code'] ? self::result_html( $flash['data'] ) : '';
		$html       = '<p id="ccap-redeem-intro">' . esc_html__( 'Enter the access code you received, for example on a voucher or in an order confirmation. Redeeming the code adds the course to your learning area.', 'course-captain' ) . '</p>';
		if ( null !== $course ) {
			/* translators: %s: course title */
			$html .= '<p class="ccap-redeem-target">' . esc_html( sprintf( __( 'The code will be redeemed for the course “%s”.', 'course-captain' ), wp_strip_all_tags( (string) get_the_title( $course ) ) ) ) . '</p>';
		}
		// The live region exists from the start, so a result written by the script is announced (A11Y-071).
		$html .= '<div id="ccap-redeem-result" class="ccap-redeem-result" aria-live="polite" aria-atomic="true" tabindex="-1">' . $result . '</div>';
		$html .= '<form method="post" class="ccap-redeem-form" action="' . esc_url( self::url( $course_uid ) ) . '"'
			. ' data-ccap-rest="' . esc_url( rest_url( LearnerRoutes::NAMESPACE . CodeRedeemRoutes::ROUTE ) ) . '"'
			. ' data-ccap-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '"'
			. ' data-ccap-course-url="' . esc_url( LearningArea::url( 'kurs/__CCAP_COURSE__' ) ) . '"';
		foreach ( $texts as $key => $text ) {
			$html .= ' data-ccap-msg-' . esc_attr( $key ) . '="' . esc_attr( $text ) . '"';
		}
		$html .= '>' . wp_nonce_field( self::NONCE, '_wpnonce', false, false );
		$html .= '<input type="hidden" name="ccap_key" value="' . esc_attr( wp_generate_uuid4() ) . '">';
		$html .= '<input type="hidden" name="course_uid" value="' . esc_attr( $course_uid ) . '">';
		$html .= '<p><label for="ccap-code">' . esc_html__( 'Access code', 'course-captain' ) . '</label><br>';
		// PB-RV3-22: after a rejected code (form post) the field is marked invalid and names the error text.
		$failed = null !== $flash && self::FLASH === $flash['code'] && isset( $flash['data']['error'] );
		$html  .= '<input type="text" id="ccap-code" name="ccap_code" required maxlength="300" autocomplete="off" autocapitalize="characters" spellcheck="false"' . ( $failed ? ' aria-invalid="true" aria-describedby="' . self::ERROR_ID . ' ccap-code-hint"' : ' aria-describedby="ccap-code-hint"' ) . '></p>';
		$html  .= '<p id="ccap-code-hint">' . esc_html__( 'Spaces at the beginning and at the end are ignored. The code is checked by the connected plugin that issued it.', 'course-captain' ) . '</p>';
		$html  .= '<p><button type="submit" class="ccap-button">' . esc_html__( 'Redeem code', 'course-captain' ) . '</button></p></form>';
		$html  .= self::unlocked( $actor );
		self::enqueue();
		return array(
			'status'     => 200,
			'title'      => __( 'Redeem code', 'course-captain' ),
			'title_attr' => '',
			'body'       => $html,
		);
	}

	/**
	 * Form post (PRG): redeem through the service of the REST route, keep the result as a one-time message.
	 *
	 * @param Actor                $actor Learner.
	 * @param array<string, mixed> $post  Unslashed POST data.
	 * @return string Redirect target.
	 */
	public static function handle( Actor $actor, array $post ): string {
		$course_uid = is_string( $post['course_uid'] ?? null ) && 1 === preg_match( '/^[0-9a-f-]{36}$/', $post['course_uid'] ) ? $post['course_uid'] : '';
		$back       = self::url( $course_uid );
		if ( false === wp_verify_nonce( (string) ( $post['_wpnonce'] ?? '' ), self::NONCE ) ) {
			$data = array( 'error' => 'ccap_invalid_token' );
		} else {
			$data = self::redeem( $actor, is_string( $post['ccap_code'] ?? null ) ? $post['ccap_code'] : '', $course_uid, is_string( $post['ccap_key'] ?? null ) ? $post['ccap_key'] : '' );
		}
		LearningArea::flash( $actor->user_id, self::FLASH, $data );
		return add_query_arg( 'ccap_status', 'done', $back ) . '#ccap-redeem-result';
	}

	/**
	 * Redeem and reduce the answer to what the page shows (never the code).
	 *
	 * @param Actor  $actor      Learner.
	 * @param string $code       Code.
	 * @param string $course_uid Course UID ('' = target of the redeemer).
	 * @param string $key        Idempotency key of the form.
	 * @return array<string, mixed> `{status, code, course_uid}` or `{error, retry_after}`.
	 */
	public static function redeem( Actor $actor, string $code, string $course_uid, string $key ): array {
		try {
			$result = CodeRedeemRoutes::redeem( $actor, $code, '' === $course_uid ? null : $course_uid, $key );
		} catch ( CourseException $e ) {
			return array(
				'error'       => $e->error_code,
				'retry_after' => isset( $e->data['retry_after'] ) ? (int) $e->data['retry_after'] : null,
			);
		}
		return array(
			'status'     => $result['status'],
			'code'       => $result['code'],
			'course_uid' => $result['course_uid'],
		);
	}

	/**
	 * Result message of a redemption (server rendering; the script uses the same texts).
	 *
	 * @param array<string, mixed> $data Result.
	 * @return string
	 */
	public static function result_html( array $data ): string {
		$texts = self::texts();
		if ( isset( $data['error'] ) ) {
			$code = (string) $data['error'];
			$text = 'ccap_request_in_progress' === $code ? $texts['progress'] : RestContract::user_message( $code );
			// PB-RV3-22: the result region is already a live region (no role=alert inside it); the
			// field points at this text with aria-describedby.
			return '<p id="' . self::ERROR_ID . '" class="ccap-error">' . esc_html( $text ) . '</p>';
		}
		$status = (string) ( $data['status'] ?? '' );
		$course = self::course( (string) ( $data['course_uid'] ?? '' ) );
		if ( 'pending' === $status ) {
			$html = '<p class="ccap-warning">' . esc_html( $texts['pending'] ) . '</p>';
		} else {
			$html = '<p class="ccap-status">' . esc_html( 'duplicate' === ( $data['code'] ?? '' ) ? $texts['duplicate'] : $texts['redeemed'] ) . '</p>';
		}
		if ( null !== $course ) {
			/* translators: %s: course title */
			$html .= '<p><a class="ccap-button" href="' . esc_url( LearningArea::url( 'kurs/' . LearningArea::course_uid( $course ) ) ) . '">' . esc_html( sprintf( __( 'Go to the course “%s”', 'course-captain' ), wp_strip_all_tags( (string) get_the_title( $course ) ) ) ) . '</a></p>';
		}
		return $html;
	}

	/**
	 * Texts shared by the server rendering and the script.
	 *
	 * @return array<string, string>
	 */
	public static function texts(): array {
		return array(
			'redeemed'  => __( 'Your code has been redeemed. You now have access to the course.', 'course-captain' ),
			'duplicate' => __( 'You have already redeemed this code. Your access stays as it is; nothing was redeemed twice.', 'course-captain' ),
			'pending'   => __( 'Your code has been accepted and is being confirmed. You get access as soon as the confirmation arrives; you do not need to enter the code again. The status is shown on this page and in “My learning”.', 'course-captain' ),
			'progress'  => __( 'Your code is already being redeemed. Please reload this page in a moment to see the result.', 'course-captain' ),
			'busy'      => __( 'Checking your code …', 'course-captain' ),
			'error'     => __( 'The code could not be redeemed. Please try again later.', 'course-captain' ),
			'link'      => __( 'Go to the course', 'course-captain' ),
		);
	}

	/**
	 * Courses unlocked by codes, with the access state of "My learning".
	 *
	 * @param Actor $actor Learner.
	 * @return string
	 */
	private static function unlocked( Actor $actor ): string {
		$types = self::source_types();
		if ( array() === $types || $actor->user_id <= 0 ) {
			return '';
		}
		$db      = Database::current();
		$in      = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		$courses = array_values( array_unique( array_map( 'intval', $db->wpdb()->get_col( $db->prepare( 'SELECT course_id FROM `' . $db->table( 'ccap_grant' ) . "` WHERE user_id = %d AND source_type IN ({$in}) ORDER BY id DESC LIMIT 50", $actor->user_id, ...$types ) ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholder list.
		$items   = '';
		foreach ( $courses as $course ) {
			if ( 'publish' !== get_post_status( $course ) ) {
				continue;
			}
			$state  = LearnerQueries::current()->access_state( $actor, $course )['state'];
			$items .= '<li><a href="' . esc_url( LearningArea::url( 'kurs/' . LearningArea::course_uid( $course ) ) ) . '">' . esc_html( wp_strip_all_tags( (string) get_the_title( $course ) ) ) . '</a> – <span class="ccap-state">' . esc_html( LearningArea::state_label( $state ) ) . '</span></li>';
		}
		if ( '' === $items ) {
			return '';
		}
		return '<section class="ccap-redeemed" aria-labelledby="ccap-redeemed-heading"><h2 id="ccap-redeemed-heading">' . esc_html__( 'Courses unlocked with a code', 'course-captain' ) . '</h2><ul>' . $items . '</ul></section>';
	}

	/**
	 * Grant source types of the enabled redeemers.
	 *
	 * @return list<string>
	 */
	private static function source_types(): array {
		$registry = ConnectorRegistry::instance();
		$out      = array();
		foreach ( CodeRedeemRoutes::redeemers( true ) as $id ) {
			$redeemer = $registry->get( $id );
			if ( ! $redeemer instanceof CodeRedeemer ) {
				continue;
			}
			$type = $registry->guard( $id, 'source_type', static fn(): string => $redeemer->grant_source_adapter()->source_type(), '' );
			if ( is_string( $type ) && '' !== $type ) {
				$out[] = $type;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Published course of a UID.
	 *
	 * @param string $uid Course UID.
	 * @return int|null
	 */
	private static function course( string $uid ): ?int {
		if ( 1 !== preg_match( '/^[0-9a-f-]{36}$/', $uid ) ) {
			return null;
		}
		$id = (int) ( new ObjectIdentity( Database::current() ) )->post_id_of( 'course', $uid );
		return $id > 0 && 'publish' === get_post_status( $id ) ? $id : null;
	}

	/**
	 * Script of the progressive enhancement (only on this screen).
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		wp_enqueue_script( 'ccap-code-redeem', plugins_url( 'assets/js/code-redeem.js', COURSE_CAPTAIN_FILE ), array(), COURSE_CAPTAIN_VERSION, true );
	}
}
