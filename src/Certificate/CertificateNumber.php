<?php
/**
 * Certificate number scheme (SET-CC-08, E3 → E-384; E-820…E-823).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Certificate;

use CourseCaptain\Settings\Settings;
use CourseCaptain\Storage\Database;
use CourseCaptain\Storage\StorageException;

defined( 'ABSPATH' ) || exit;

/**
 * Freely configurable certificate numbers with the placeholders `{YEAR}`
 * and `{SEQ}` (owner decision E-384, setting `certificates.number_scheme`).
 *
 * - Empty scheme (default): the number stays `CC-XXXX-XXXX` derived from the
 *   certificate UID ({@see CertificateSnapshot::display_id()}); nothing is
 *   stored here.
 * - `{SEQ}` (exactly once) is the running number without leading zeros,
 *   `{SEQ:n}` (n = 1…9) pads it with zeros to at least n digits; longer
 *   numbers are never cut (E-821). `{YEAR}` (at most once) is the year of
 *   issuance in the site time zone; with `{YEAR}` the running number starts
 *   at 1 in every year, without it there is one running number (E-822).
 * - Allowed literal characters: `A–Z a–z 0–9 . _ / # -` (no spaces).
 * - The counter row (`ccap_counter`) is locked and raised inside the issuing
 *   transaction: parallel issuances wait for each other, a rolled-back
 *   issuance gives its number back (no gaps from errors or lost races). The
 *   number is stored in `ccap_certificate_number` with unique keys on the
 *   number and on the certificate; a number that already exists (e.g. after a
 *   scheme change) or that looks like the old UID format is skipped (E-822).
 * - Issued certificates keep their number: it is part of the sealed
 *   snapshot (`display_id`), corrections copy it, revocation and erasure never
 *   free it (E-823).
 *
 * @api
 * @since 0.1.0
 */
final class CertificateNumber {

	/** Longest scheme (characters). */
	public const MAX_SCHEME = 40;

	/** Longest generated number (column width). */
	public const MAX_NUMBER = 64;

	/** Counter name prefix in `ccap_counter`. */
	public const COUNTER = 'certificate_no';

	/** Placeholder pattern: `{YEAR}`, `{SEQ}`, `{SEQ:n}`. */
	private const TOKEN = '/\{YEAR\}|\{SEQ(?::([1-9]))?\}/';

	/** Skipped numbers per issuance before giving up (collisions after scheme changes). */
	private const MAX_SKIPS = 1000;

	/**
	 * Current scheme ('' = old UID-based number).
	 *
	 * @return string
	 */
	public static function scheme(): string {
		$scheme = Settings::get( 'certificates.number_scheme' );
		return is_string( $scheme ) && self::valid( $scheme ) ? $scheme : '';
	}

	/**
	 * Whether a scheme is valid ('' is valid: old number).
	 *
	 * @param string $scheme Scheme.
	 * @return bool
	 */
	public static function valid( string $scheme ): bool {
		if ( '' === $scheme ) {
			return true;
		}
		if ( strlen( $scheme ) > self::MAX_SCHEME ) {
			return false;
		}
		$seq  = preg_match_all( '/\{SEQ(?::[1-9])?\}/', $scheme );
		$year = substr_count( $scheme, '{YEAR}' );
		$rest = (string) preg_replace( self::TOKEN, '', $scheme );
		return 1 === $seq && $year <= 1 && 1 === preg_match( '/^[A-Za-z0-9._\/#-]*$/', $rest );
	}

	/**
	 * Number for a year and a running number.
	 *
	 * @param string $scheme Valid, non-empty scheme.
	 * @param string $year   Four-digit year.
	 * @param int    $seq    Running number (≥ 1).
	 * @return string
	 */
	public static function format( string $scheme, string $year, int $seq ): string {
		return (string) preg_replace_callback(
			self::TOKEN,
			static function ( array $m ) use ( $year, $seq ): string {
				if ( '{YEAR}' === $m[0] ) {
					return $year;
				}
				return isset( $m[1] ) ? str_pad( (string) $seq, (int) $m[1], '0', STR_PAD_LEFT ) : (string) $seq;
			},
			$scheme
		);
	}

	/**
	 * Counter of a scheme: one per year with `{YEAR}`, otherwise one for all.
	 *
	 * @param string $scheme Scheme.
	 * @param string $year   Year of issuance.
	 * @return string
	 */
	public static function counter( string $scheme, string $year ): string {
		return str_contains( $scheme, '{YEAR}' ) ? self::COUNTER . ':' . $year : self::COUNTER;
	}

	/**
	 * Whether a number has the format of the old UID-based numbers.
	 *
	 * @param string $number Number.
	 * @return bool
	 */
	public static function legacy( string $number ): bool {
		return 1 === preg_match( '/^CC-[0-9A-F]{4}-[0-9A-F]{4}$/', $number );
	}

	/**
	 * Example for the settings help (first number of the current year).
	 *
	 * @param string $scheme Scheme.
	 * @return string
	 */
	public static function example( string $scheme ): string {
		return '' === $scheme || ! self::valid( $scheme ) ? 'CC-7F3A-91D2' : self::format( $scheme, substr( (string) wp_date( 'Y-m-d' ), 0, 4 ), 1 );
	}

	/**
	 * Plan of one issuance, read before the transaction; creates the
	 * counter row (outside the issuing transaction, so that a new year never
	 * makes parallel issuances fight over the insert).
	 *
	 * @param Database $db Database.
	 * @return array{scheme: string, year: string, counter: string}|null Null for the old number.
	 * @throws StorageException On database errors (e.g. before the 1.3.0 migration).
	 */
	public static function plan( Database $db ): ?array {
		$scheme = self::scheme();
		if ( '' === $scheme ) {
			return null;
		}
		$year    = substr( (string) wp_date( 'Y-m-d', $db->time() ), 0, 4 ); // Machine year (ISO date, I18N-005).
		$counter = self::counter( $scheme, $year );
		$db->execute( $db->prepare( 'INSERT IGNORE INTO `' . $db->table( 'ccap_counter' ) . '` (name, value, updated_at) VALUES (%s, 0, %s)', $counter, $db->now() ) );
		return array(
			'scheme'  => $scheme,
			'year'    => $year,
			'counter' => $counter,
		);
	}

	/**
	 * Lock the counter (first statement of the issuing transaction).
	 *
	 * @param Database                                             $db   Database (in transaction).
	 * @param array{scheme: string, year: string, counter: string} $plan Plan.
	 * @return int Current value.
	 */
	public static function lock( Database $db, array $plan ): int {
		return (int) $db->scalar( $db->prepare( 'SELECT value FROM `' . $db->table( 'ccap_counter' ) . '` WHERE name = %s FOR UPDATE', $plan['counter'] ) );
	}

	/**
	 * Draw the next free number and store it for the certificate (inside the
	 * issuing transaction, after {@see self::lock()}).
	 *
	 * @param Database                                             $db    Database (in transaction).
	 * @param array{scheme: string, year: string, counter: string} $plan  Plan.
	 * @param int                                                  $value Locked counter value.
	 * @param string                                               $uid   Certificate UID.
	 * @return string The number.
	 * @throws StorageException When no free number is found.
	 */
	public static function assign( Database $db, array $plan, int $value, string $uid ): string {
		$numbers = $db->table( 'ccap_certificate_number' );
		for ( $i = 1; $i <= self::MAX_SKIPS; $i++ ) {
			$seq    = $value + $i;
			$number = self::format( $plan['scheme'], $plan['year'], $seq );
			if ( strlen( $number ) > self::MAX_NUMBER || self::legacy( $number ) || null !== $db->scalar( $db->prepare( "SELECT id FROM `{$numbers}` WHERE certificate_no = %s", $number ) ) ) {
				continue;
			}
			$db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_counter' ) . '` SET value = %d, updated_at = %s WHERE name = %s', $seq, $db->now(), $plan['counter'] ) );
			$db->insert_values(
				'ccap_certificate_number',
				array(
					'certificate_no'  => $number,
					'certificate_uid' => $uid,
					'counter'         => $plan['counter'],
					'seq'             => $seq,
					'scheme'          => $plan['scheme'],
					'created_at'      => $db->now(),
				)
			);
			return $number;
		}
		throw new StorageException( 'No free certificate number.' );
	}

	/**
	 * Certificate UID of a number (search in the administration).
	 *
	 * @param Database $db     Database.
	 * @param string   $number Number.
	 * @return string|null
	 */
	public static function uid_of( Database $db, string $number ): ?string {
		$uid = $db->scalar( $db->prepare( 'SELECT certificate_uid FROM `' . $db->table( 'ccap_certificate_number' ) . '` WHERE certificate_no = %s', $number ) );
		return null === $uid ? null : (string) $uid;
	}
}
