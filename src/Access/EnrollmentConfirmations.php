<?php
/**
 * Confirmations at self-enrollment (SET-CC-03 / E-383, SET-CC-17 / E-386).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Access;

use CourseCaptain\Course\CourseException;
use CourseCaptain\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Two neutral check boxes, both off by default:
 *
 * - `withdrawal`: "start at once and know that the right of withdrawal
 *   lapses" (`enrollment.withdrawal_consent`, own text
 *   `enrollment.withdrawal_consent_text`),
 * - `min_age`: "I am at least N years old or have the consent of a parent
 *   or guardian" (`enrollment.min_age`, empty = no limit).
 *
 * The core decides nothing legal: texts are suggestions marked
 * "unreviewed – legal review" in the settings. A confirmation is stored
 * with time, text, text version (`sha256:` + 16 hex of the text) and
 * language in the grant (`meta.confirmations`), named in the audit entry
 * `grant.self_enrolled` and listed in the personal data export
 * (`cc-enrollment-confirmations`). No commerce code: a shop add-on reads
 * the texts with {@see self::text()} (context `checkout`) or replaces them
 * with the filter `course_captain_enrollment_confirmation_text`.
 */
final class EnrollmentConfirmations {

	/** Kind: start at once, right of withdrawal lapses. */
	public const WITHDRAWAL = 'withdrawal';

	/** Kind: minimum age or parental consent. */
	public const MIN_AGE = 'min_age';

	/** Filter for the texts (add-on checkout, own wording). */
	public const FILTER = 'course_captain_enrollment_confirmation_text';

	/** Grant meta key. */
	public const META_KEY = 'confirmations';

	/** Form/REST parameter per kind. */
	public const PARAMS = array(
		self::WITHDRAWAL => 'confirm_withdrawal',
		self::MIN_AGE    => 'confirm_min_age',
	);

	/**
	 * Standard text of a kind (translated; unreviewed suggestion).
	 *
	 * @param string $kind Kind.
	 * @return string
	 */
	public static function standard_text( string $kind ): string {
		if ( self::MIN_AGE === $kind ) {
			$age = Settings::get( 'enrollment.min_age' );
			return self::min_age_text( is_int( $age ) ? $age : 0 );
		}
		return __( 'I want to start the course at once. I know that I lose my right of withdrawal once access begins.', 'course-captain' );
	}

	/**
	 * Text of the age confirmation for an age.
	 *
	 * @param int $age Minimum age.
	 * @return string
	 */
	public static function min_age_text( int $age ): string {
		/* translators: %s: minimum age in years */
		return sprintf( _n( 'I am at least %s year old or have the consent of a parent or guardian.', 'I am at least %s years old or have the consent of a parent or guardian.', $age, 'course-captain' ), (string) $age );
	}

	/**
	 * Kinds required for self-enrollment now.
	 *
	 * @return list<string>
	 */
	public static function required(): array {
		$out = array();
		if ( true === Settings::get( 'enrollment.withdrawal_consent' ) ) {
			$out[] = self::WITHDRAWAL;
		}
		$age = Settings::get( 'enrollment.min_age' );
		if ( is_int( $age ) && $age > 0 ) {
			$out[] = self::MIN_AGE;
		}
		return $out;
	}

	/**
	 * Effective text of a kind.
	 *
	 * @param string $kind      Kind.
	 * @param int    $course_id Course (0 = none).
	 * @param string $context   `enrollment` (core form, REST) or `checkout` (add-on).
	 * @return string
	 */
	public static function text( string $kind, int $course_id = 0, string $context = 'enrollment' ): string {
		$own  = self::WITHDRAWAL === $kind ? trim( (string) Settings::get( 'enrollment.withdrawal_consent_text' ) ) : '';
		$text = '' !== $own ? $own : self::standard_text( $kind );
		/**
		 * Text of a confirmation at enrollment (SET-CC-03, SET-CC-17). An
		 * add-on may show its checkout wording; the stored text version
		 * follows the returned text. Empty or non-string results are ignored.
		 *
		 * @param string $text      Text.
		 * @param string $kind      `withdrawal` or `min_age`.
		 * @param int    $course_id Course (0 = none).
		 * @param string $context   `enrollment` or `checkout`.
		 */
		$filtered = apply_filters( 'course_captain_enrollment_confirmation_text', $text, $kind, $course_id, $context );
		return is_string( $filtered ) && '' !== trim( $filtered ) ? sanitize_textarea_field( $filtered ) : $text;
	}

	/**
	 * Text version: `sha256:` and the first 16 hex digits of the text.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function version( string $text ): string {
		return 'sha256:' . substr( hash( 'sha256', $text ), 0, 16 );
	}

	/**
	 * Check the given confirmations and build the record to store.
	 *
	 * @param array<string, mixed> $given     Parameter => value (`confirm_withdrawal`, `confirm_min_age`).
	 * @param int                  $course_id Course.
	 * @param string               $now       UTC datetime.
	 * @return array<string, array<string, mixed>> Kind => record (empty when none is required).
	 * @throws CourseException `ccap_validation_failed` (422, `reason: confirmation_required`, `errors` per parameter).
	 */
	public static function collect( array $given, int $course_id, string $now ): array {
		$records = array();
		$missing = array();
		foreach ( self::required() as $kind ) {
			$param = self::PARAMS[ $kind ];
			if ( ! filter_var( $given[ $param ] ?? false, FILTER_VALIDATE_BOOLEAN ) ) {
				$missing[ $param ] = 'required';
				continue;
			}
			$text             = self::text( $kind, $course_id );
			$records[ $kind ] = array(
				'confirmed_at' => $now,
				'text'         => $text,
				'version'      => self::version( $text ),
				'locale'       => determine_locale(),
			);
			if ( self::MIN_AGE === $kind ) {
				$records[ $kind ]['min_age'] = (int) Settings::get( 'enrollment.min_age' );
			}
		}
		if ( array() !== $missing ) {
			$details = array(
				'reason' => 'confirmation_required',
				'errors' => $missing,
			);
			throw new CourseException( 'ccap_validation_failed', 'Confirmation required.', 422, $details ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: machine details for the entry point.
		}
		return $records;
	}

	/**
	 * Records of a grant meta value (JSON).
	 *
	 * @param string|null $meta Raw `ccap_grant.meta`.
	 * @return array<string, array<string, mixed>>
	 */
	public static function from_meta( ?string $meta ): array {
		$data = null === $meta || '' === $meta ? null : json_decode( $meta, true );
		$out  = array();
		foreach ( is_array( $data ) && is_array( $data[ self::META_KEY ] ?? null ) ? $data[ self::META_KEY ] : array() as $kind => $record ) {
			if ( is_string( $kind ) && is_array( $record ) ) {
				$out[ $kind ] = $record;
			}
		}
		return $out;
	}
}
