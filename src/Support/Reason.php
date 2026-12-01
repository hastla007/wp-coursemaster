<?php
/**
 * Mandatory reason of correction actions (E-372, SUP-007, R0-13 §3).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Support;

use CourseCaptain\Course\CourseException;

defined( 'ABSPATH' ) || exit;

/**
 * One validator for every correction action (K-01…K-17 and the other
 * corrections listed in `docs/r1/SET-CC-entscheidungen-a.md`): the free
 * text must have at least {@see self::MIN} characters after trimming,
 * otherwise `422 ccap_reason_required` with a field error and no effect.
 * The caller stores the returned text in the audit entry.
 */
final class Reason {

	/**
	 * Minimum length after trim (E-372).
	 */
	public const MIN = 10;

	/**
	 * Field error code: empty or too short.
	 */
	public const TOO_SHORT = 'reason_too_short';

	/**
	 * Validate and return the trimmed reason.
	 *
	 * @param string|null $reason Free text (already sanitised by the entry point or not).
	 * @param string      $field  Form/REST field name for the field error.
	 * @return string Trimmed reason (at least {@see self::MIN} characters).
	 * @throws CourseException `422 ccap_reason_required` with `errors[$field]` and `params.min`.
	 */
	public static function require( ?string $reason, string $field = 'reason' ): string {
		$reason = trim( sanitize_textarea_field( (string) $reason ) );
		if ( ! self::valid( $reason ) ) {
			$data = array(
				'errors' => array( $field => self::TOO_SHORT ),
				'params' => array( 'min' => self::MIN ),
			);
			throw new CourseException( 'ccap_reason_required', 'A reason of at least 10 characters is required.', 422, $data ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: machine code, field error and status for the entry point.
		}
		return $reason;
	}

	/**
	 * Whether a reason is long enough (after trim).
	 *
	 * @param string|null $reason Free text.
	 * @return bool
	 */
	public static function valid( ?string $reason ): bool {
		return mb_strlen( trim( (string) $reason ) ) >= self::MIN;
	}

	/**
	 * Translated message for forms and the REST error catalog.
	 *
	 * @return string
	 */
	public static function message(): string {
		/* translators: %d: minimum number of characters. */
		return sprintf( __( 'Please enter a reason of at least %d characters (for example the ticket number and the cause).', 'course-captain' ), self::MIN );
	}
}
