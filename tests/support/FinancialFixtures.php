<?php
/**
 * Loader and validator of the financial fixtures (R3-19).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Support;

use RuntimeException;

/**
 * Reads `tests/fixtures/financial/*.json` and checks their structure
 * against `fixture.schema.json` (hand-written checks, no schema library).
 * The fixtures are partner-neutral and meant to be loaded by other suites
 * as well (captain-pro `tests/Course*` replays them against the real
 * WooCommerce/Voucher connectors through their own driver).
 */
final class FinancialFixtures {

	/** Step types the driver understands. */
	public const STEPS = array( 'change', 'command', 'resend', 'sync', 'manual_grant', 'manual_revoke', 'fill_group', 'dispatch', 'replay', 'retry', 'dead_letters', 'reconcile', 'request', 'outage', 'pause', 'resume', 'check' );

	/** Expectation keys the driver understands. */
	public const EXPECT = array( 'code', 'error', 'replayed', 'retryable', 'reason', 'result', 'grants', 'rows', 'access', 'outbox', 'grant_events', 'group', 'partner', 'deliveries', 'state', 'inbox' );

	/** Partner profiles. */
	public const PROFILES = array( 'voucher', 'order', 'affiliate' );

	/**
	 * Fixture directory.
	 *
	 * @return string
	 */
	public static function dir(): string {
		return dirname( __DIR__ ) . '/fixtures/financial';
	}

	/**
	 * Fixture names (file name without `.json`), sorted; the schema file is not a fixture.
	 *
	 * @return list<string>
	 */
	public static function names(): array {
		$names = array();
		foreach ( (array) glob( self::dir() . '/*.json' ) as $file ) {
			$name = basename( (string) $file, '.json' );
			if ( 'fixture.schema' !== $name ) {
				$names[] = $name;
			}
		}
		sort( $names );
		return $names;
	}

	/**
	 * Load and validate one fixture.
	 *
	 * @param string $name Name.
	 * @return array<string, mixed>
	 * @throws RuntimeException On an invalid fixture.
	 */
	public static function load( string $name ): array {
		$file = self::dir() . '/' . $name . '.json';
		$raw  = is_readable( $file ) ? file_get_contents( $file ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test fixture.
		$data = false === $raw ? null : json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			throw new RuntimeException( 'Fixture ' . $name . ' is not valid JSON.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test message.
		}
		$errors = self::errors( $data );
		if ( array() !== $errors ) {
			throw new RuntimeException( 'Fixture ' . $name . ': ' . implode( '; ', $errors ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test message.
		}
		return $data;
	}

	/**
	 * Structural errors of a fixture.
	 *
	 * @param array<string, mixed> $data Fixture.
	 * @return list<string>
	 */
	public static function errors( array $data ): array {
		$errors = array();
		foreach ( array( 'id', 'title' ) as $key ) {
			if ( ! is_string( $data[ $key ] ?? null ) || '' === $data[ $key ] ) {
				$errors[] = $key . ' missing';
			}
		}
		if ( ! is_string( $data['id'] ?? null ) || 1 !== preg_match( '/^FX-\d{2}$/', $data['id'] ) ) {
			$errors[] = 'id must match FX-NN';
		}
		foreach ( (array) ( $data['fin'] ?? array() ) as $case ) {
			if ( ! is_string( $case ) || 1 !== preg_match( '/^FIN-(\d{3}|INV-\d{2})$/', $case ) ) {
				$errors[] = 'invalid FIN reference';
			}
		}
		if ( array() === (array) ( $data['fin'] ?? array() ) ) {
			$errors[] = 'fin missing';
		}
		$partners = $data['partners'] ?? null;
		if ( ! is_array( $partners ) || array() === $partners ) {
			$errors[] = 'partners missing';
			$partners = array();
		}
		foreach ( $partners as $alias => $partner ) {
			if ( ! is_string( $alias ) || 1 !== preg_match( '/^[a-z][a-z0-9]{0,15}$/', $alias ) || ! is_array( $partner ) || ! in_array( $partner['profile'] ?? null, self::PROFILES, true ) ) {
				$errors[] = 'invalid partner ' . (string) $alias;
			}
		}
		$users   = (array) ( $data['users'] ?? array() );
		$courses = (array) ( $data['courses'] ?? array() );
		$ids     = array();
		foreach ( (array) ( $data['steps'] ?? array() ) as $index => $step ) {
			$where = 'step ' . (string) $index;
			if ( ! is_array( $step ) || ! in_array( $step['do'] ?? null, self::STEPS, true ) ) {
				$errors[] = $where . ': unknown step type';
				continue;
			}
			if ( isset( $step['id'] ) ) {
				if ( ! is_string( $step['id'] ) || isset( $ids[ $step['id'] ] ) ) {
					$errors[] = $where . ': duplicate or invalid id';
				}
				$ids[ (string) $step['id'] ] = true;
			}
			if ( isset( $step['partner'] ) && ! isset( $partners[ $step['partner'] ] ) ) {
				$errors[] = $where . ': unknown partner';
			}
			if ( 'resend' === $step['do'] && ! isset( $ids[ (string) ( $step['step'] ?? '' ) ] ) ) {
				$errors[] = $where . ': resend of an unknown step';
			}
			foreach ( array_keys( (array) ( $step['expect'] ?? array() ) ) as $key ) {
				if ( ! in_array( $key, self::EXPECT, true ) ) {
					$errors[] = $where . ': unknown expectation ' . (string) $key;
				}
			}
			$json = (string) json_encode( $step ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Also used by the unit suite without WordPress.
			if ( preg_match_all( '/@(user|course):([a-z0-9]+)/', $json, $m, PREG_SET_ORDER ) ) {
				foreach ( $m as $ref ) {
					$pool = 'user' === $ref[1] ? $users : $courses;
					if ( ! in_array( $ref[2], $pool, true ) && ! ( 'user' === $ref[1] && 1 === preg_match( '/^seat\d+$/', $ref[2] ) ) ) {
						$errors[] = $where . ': unknown ' . $ref[0];
					}
				}
			}
		}
		if ( array() === (array) ( $data['steps'] ?? array() ) ) {
			$errors[] = 'steps missing';
		}
		return $errors;
	}
}
