<?php
/**
 * Version handshake: SemVer ranges (R0-19 §1.6, CT-08).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Connector;

defined( 'ABSPATH' ) || exit;

/**
 * A range is one or more space-separated comparators, all of which must
 * hold: `>=1.0`, `<2.0`, `>1.2.3`, `<=1.4`, `=1.0.0`, `1.0.0` (exact),
 * `^1.2` (`>=1.2.0 <2.0.0`; for `0.x` `>=0.x.0 <0.(x+1).0`) and `~1.2`
 * (`>=1.2.0 <1.3.0`). Missing parts count as 0. Anything else is invalid
 * and never matches (handshake fails, the connector is never called).
 *
 * @api
 * @since 0.1.0
 */
final class ContractRange {

	private const TOKEN = '/^(>=|<=|>|<|=|\^|~)?(\d{1,4})(?:\.(\d{1,4}))?(?:\.(\d{1,4}))?$/';

	/**
	 * Whether a range is syntactically valid.
	 *
	 * @param string $range Range.
	 * @return bool
	 */
	public static function valid( string $range ): bool {
		return null !== self::parse( $range );
	}

	/**
	 * Whether a version satisfies a range.
	 *
	 * @param string $range   Range.
	 * @param string $version Version (SemVer; pre-release/build suffix ignored).
	 * @return bool
	 */
	public static function satisfies( string $range, string $version ): bool {
		$comparators = self::parse( $range );
		$version     = self::normalise( $version );
		if ( null === $comparators || null === $version ) {
			return false;
		}
		foreach ( $comparators as [ $operator, $bound ] ) {
			if ( ! version_compare( $version, $bound, $operator ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether a version is below the range: it fails a lower bound (`>=`,
	 * `>`, `=`, `^`, `~`). An invalid range or version counts as below
	 * (fail-closed, R3-19 `version_too_low`).
	 *
	 * @param string $range   Range.
	 * @param string $version Version.
	 * @return bool
	 */
	public static function below( string $range, string $version ): bool {
		$comparators = self::parse( $range );
		$version     = self::normalise( $version );
		if ( null === $comparators || null === $version ) {
			return true;
		}
		foreach ( $comparators as [ $operator, $bound ] ) {
			$lower = in_array( $operator, array( '>=', '>' ), true ) && ! version_compare( $version, $bound, $operator );
			if ( $lower || ( '==' === $operator && version_compare( $version, $bound, '<' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Parse into `[operator, version]` pairs, or null when invalid.
	 *
	 * @param string $range Range.
	 * @return list<array{0: string, 1: string}>|null
	 */
	private static function parse( string $range ): ?array {
		$range = trim( $range );
		if ( '' === $range || strlen( $range ) > 64 ) {
			return null;
		}
		$out = array();
		foreach ( (array) preg_split( '/\s+/', $range ) as $token ) {
			if ( 1 !== preg_match( self::TOKEN, (string) $token, $m ) ) {
				return null;
			}
			$major = (int) $m[2];
			$minor = (int) ( $m[3] ?? 0 );
			$patch = (int) ( $m[4] ?? 0 );
			$base  = $major . '.' . $minor . '.' . $patch;
			switch ( $m[1] ) {
				case '^':
					$out[] = array( '>=', $base );
					$out[] = array( '<', 0 === $major ? '0.' . ( $minor + 1 ) . '.0' : ( $major + 1 ) . '.0.0' );
					break;
				case '~':
					$out[] = array( '>=', $base );
					$out[] = array( '<', $major . '.' . ( $minor + 1 ) . '.0' );
					break;
				case '':
				case '=':
					$out[] = array( '==', $base );
					break;
				default:
					$out[] = array( $m[1], $base );
			}
		}
		return $out;
	}

	/**
	 * `MAJOR.MINOR.PATCH` of a version, or null.
	 *
	 * @param string $version Version.
	 * @return string|null
	 */
	private static function normalise( string $version ): ?string {
		if ( 1 !== preg_match( '/^(\d{1,4})(?:\.(\d{1,4}))?(?:\.(\d{1,4}))?(?:[-+][0-9A-Za-z.-]+)?$/', trim( $version ), $m ) ) {
			return null;
		}
		return (int) $m[1] . '.' . (int) ( $m[2] ?? 0 ) . '.' . (int) ( $m[3] ?? 0 );
	}
}
