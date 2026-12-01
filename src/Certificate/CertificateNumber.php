<?php
/**
 * Certificate number scheme (SET-CC-08, E-384).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Certificate;

use CourseCaptain\Storage\Database;

defined( 'ABSPATH' ) || exit;

/**
 * `certificates.number_scheme` empty (default) keeps the number derived
 * from the certificate UID (`CC-7F3A-91D2`, {@see CertificateSnapshot::display_id()}).
 * A scheme is free text with the placeholders `{YEAR}` (year of issue in
 * the site time zone), `{SEQ}` (running number, at least four digits,
 * required) and `{COURSE}` (course ID).
 *
 * The running number comes from one counter option per site
 * (`course_captain_certificate_numbers`, JSON `{"2026": 12, "*": 3}`): per
 * year when the scheme contains `{YEAR}`, otherwise one counter for all
 * years. It is taken inside the issuing transaction with a locking read on
 * the option row, so parallel issues wait for each other and a rolled-back
 * issue gives its number back. A result that already exists (for example
 * after the scheme was changed) is skipped. The number is written into the
 * snapshot once; issued certificates never change.
 */
final class CertificateNumber {

	/** Counter option. */
	public const OPTION = 'course_captain_certificate_numbers';

	/** Known placeholders. */
	public const PLACEHOLDERS = array( '{YEAR}', '{SEQ}', '{COURSE}' );

	/** Maximum length of a scheme. */
	public const MAX = 40;

	/** Minimum digits of `{SEQ}`. */
	public const SEQ_DIGITS = 4;

	/** Counter key of a scheme without `{YEAR}`. */
	public const ALL_YEARS = '*';

	/**
	 * Whether a scheme is valid: empty, or `{SEQ}` exactly once, only known
	 * placeholders and the characters A–Z, a–z, 0–9, `-`, `_`, `/`, `.`, `#`
	 * and spaces (no leading or trailing space).
	 *
	 * @param string $scheme Scheme.
	 * @return bool
	 */
	public static function valid( string $scheme ): bool {
		if ( '' === $scheme ) {
			return true;
		}
		if ( strlen( $scheme ) > self::MAX || trim( $scheme ) !== $scheme || 1 !== substr_count( $scheme, '{SEQ}' ) ) {
			return false;
		}
		$rest = str_replace( self::PLACEHOLDERS, '', $scheme );
		return 1 === preg_match( '#^[A-Za-z0-9 ._/\#-]*$#', $rest );
	}

	/**
	 * Number of a placeholder set.
	 *
	 * @param string $scheme Valid, non-empty scheme.
	 * @param int    $year   Year.
	 * @param int    $seq    Running number.
	 * @param int    $course Course ID.
	 * @return string
	 */
	public static function format( string $scheme, int $year, int $seq, int $course ): string {
		return strtr(
			$scheme,
			array(
				'{YEAR}'   => (string) $year,
				'{SEQ}'    => str_pad( (string) $seq, self::SEQ_DIGITS, '0', STR_PAD_LEFT ),
				'{COURSE}' => (string) $course,
			)
		);
	}

	/**
	 * Example for the settings help (year of today, number 1, course 12).
	 *
	 * @param string $scheme Scheme.
	 * @return string
	 */
	public static function example( string $scheme ): string {
		return '' === $scheme || ! self::valid( $scheme ) ? CertificateSnapshot::display_id( '7f3a91d2-0000-4000-8000-000000000000' ) : self::format( $scheme, self::year( time() ), 1, 12 );
	}

	/**
	 * Counter key of a scheme for an issue time.
	 *
	 * @param string $scheme Scheme.
	 * @param int    $time   Unix time of the issue.
	 * @return string
	 */
	public static function counter_key( string $scheme, int $time ): string {
		return str_contains( $scheme, '{YEAR}' ) ? (string) self::year( $time ) : self::ALL_YEARS;
	}

	/**
	 * Year of an issue time in the site time zone.
	 *
	 * @param int $time Unix time.
	 * @return int
	 */
	public static function year( int $time ): int {
		return (int) ( new \DateTimeImmutable( '@' . $time ) )->setTimezone( wp_timezone() )->format( 'Y' );
	}

	/**
	 * Number of a new certificate. Must run inside the issuing transaction.
	 *
	 * @param Database $db     Database (in a transaction).
	 * @param string   $scheme `certificates.number_scheme`.
	 * @param string   $uid    Certificate UID (fallback number).
	 * @param int      $course Course ID.
	 * @return string
	 */
	public static function next( Database $db, string $scheme, string $uid, int $course ): string {
		if ( '' === $scheme || ! self::valid( $scheme ) ) {
			return CertificateSnapshot::display_id( $uid );
		}
		$time     = $db->time();
		$key      = self::counter_key( $scheme, $time );
		$options  = $db->wpdb()->options;
		$counters = self::lock_counters( $db );
		$seq      = (int) ( $counters[ $key ] ?? 0 );
		$number   = '';
		// A number that already exists (scheme changed back and forth) is skipped.
		for ( $try = 0; $try < 1000; $try++ ) {
			++$seq;
			$number = self::format( $scheme, self::year( $time ), $seq, $course );
			if ( ! self::taken( $db, $number ) ) {
				break;
			}
			$number = '';
		}
		$counters[ $key ] = $seq;
		$db->execute( $db->prepare( "UPDATE `{$options}` SET option_value = %s WHERE option_name = %s", (string) wp_json_encode( $counters ), self::OPTION ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core table name.
		wp_cache_delete( self::OPTION, 'options' );
		return '' === $number ? CertificateSnapshot::display_id( $uid ) : $number;
	}

	/**
	 * Current counters (display and tests; no lock).
	 *
	 * @return array<string, int>
	 */
	public static function counters(): array {
		$db  = Database::current();
		$raw = $db->scalar( $db->prepare( 'SELECT option_value FROM `' . $db->wpdb()->options . '` WHERE option_name = %s', self::OPTION ) );
		return self::decode( $raw );
	}

	/**
	 * Create the counter row before the issuing transaction (autocommit), so
	 * that inside it only the locking read runs: two transactions that both
	 * inserted-or-found the row with a shared lock would deadlock on the
	 * upgrade.
	 *
	 * @param Database $db     Database.
	 * @param string   $scheme `certificates.number_scheme`.
	 * @return void
	 */
	public static function prepare( Database $db, string $scheme ): void {
		if ( '' === $scheme || ! self::valid( $scheme ) ) {
			return;
		}
		$options = $db->wpdb()->options;
		if ( null === $db->scalar( $db->prepare( "SELECT option_id FROM `{$options}` WHERE option_name = %s", self::OPTION ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core table name.
			// INSERT IGNORE never overwrites a row a parallel request just created.
			$db->execute( $db->prepare( "INSERT IGNORE INTO `{$options}` (option_name, option_value, autoload) VALUES (%s, %s, 'off')", self::OPTION, '{}' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core table name.
			wp_cache_delete( self::OPTION, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
	}

	/**
	 * Lock the counter row and read it (the row exists after {@see self::prepare()}).
	 *
	 * @param Database $db Database.
	 * @return array<string, int>
	 */
	private static function lock_counters( Database $db ): array {
		$options = $db->wpdb()->options;
		$raw     = $db->scalar( $db->prepare( "SELECT option_value FROM `{$options}` WHERE option_name = %s FOR UPDATE", self::OPTION ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core table name.
		if ( null === $raw ) {
			// Nested call without prepare(): create the row inside this transaction.
			$db->execute( $db->prepare( "INSERT INTO `{$options}` (option_name, option_value, autoload) VALUES (%s, %s, 'off')", self::OPTION, '{}' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core table name.
			$raw = '{}';
		}
		return self::decode( $raw );
	}

	/**
	 * Decode the counter JSON.
	 *
	 * @param string|null $raw Raw option value.
	 * @return array<string, int>
	 */
	private static function decode( ?string $raw ): array {
		$data = null === $raw ? null : json_decode( $raw, true );
		$out  = array();
		foreach ( is_array( $data ) ? $data : array() as $key => $value ) {
			if ( is_int( $value ) && $value >= 0 ) {
				$out[ (string) $key ] = $value;
			}
		}
		return $out;
	}

	/**
	 * Whether a certificate with this number exists (canonical snapshot JSON).
	 *
	 * @param Database $db     Database.
	 * @param string   $number Number.
	 * @return bool
	 */
	private static function taken( Database $db, string $number ): bool {
		$needle = '%' . $db->wpdb()->esc_like( '"display_id":' . (string) wp_json_encode( $number, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) . '%';
		return null !== $db->scalar( $db->prepare( 'SELECT id FROM `' . $db->table( 'ccap_certificate' ) . '` WHERE snapshot LIKE %s LIMIT 1', $needle ) );
	}
}
