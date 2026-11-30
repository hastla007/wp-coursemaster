<?php
/**
 * Connector health: delivery metrics, thresholds and the derived state
 * (R0-34 §2.3 AB-2…AB-7, E-311; R3-10).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Connector;

use CourseCaptain\Storage\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Pure read model of one enabled connector. Metrics come from
 * `ccap_outbox_delivery` of the subscriber `connector:<id>` (counts and
 * times only, never payloads, error texts or user references) and from the
 * failure streaks stored in the status row (`last_failure.streak`,
 * `last_failure.test_streak`). The operator pause lives in the option
 * {@see self::PAUSE_OPTION} (per site; no schema change, E-541).
 *
 * State rules (precedence AB-2, `failed` before `degraded`):
 *
 * - `failed/auth_failed`: the last outbound failure has the class
 *   `auth_failed` and no outbound success followed (AB-5).
 * - `failed/dead_letter_threshold`: at least `dead_letters_per_hour` new
 *   dead letters (status `dead` or `failed`, not `retention`) within 60 min
 *   (AB-4, E-311).
 * - `failed/consecutive_failures`: at least `consecutive_failures`
 *   outbound failures (deliveries, tests, connector calls) in a row (E-540).
 * - `failed/health_check_failed`: at least `failed_tests` failed
 *   connection tests in a row (AB-4, D34-4).
 * - `degraded/paused_by_admin` (AB-7), `degraded/dead_letters_present`
 *   (AB-4), `degraded/queue_stale` (never-tried deliveries older than
 *   `stale_minutes` while the last outbound success is older too, or an
 *   expired lease; AB-3), `degraded/retries_pending` (AB-3).
 */
final class ConnectorHealth {

	public const PAUSE_OPTION = 'course_captain_connector_pause';

	/**
	 * Default thresholds (filter `course_captain_connector_health_thresholds`).
	 *
	 * @var array{consecutive_failures: int, failed_tests: int, dead_letters_per_hour: int, stale_minutes: int}
	 */
	public const DEFAULTS = array(
		'consecutive_failures'  => 10,
		'failed_tests'          => 3,
		'dead_letters_per_hour' => 3,
		'stale_minutes'         => 15,
	);

	/**
	 * Effective thresholds (each at least 1).
	 *
	 * @return array{consecutive_failures: int, failed_tests: int, dead_letters_per_hour: int, stale_minutes: int}
	 */
	public static function thresholds(): array {
		/**
		 * Health thresholds of enabled connectors (R3-10).
		 *
		 * @since 0.1.0
		 * @param array{consecutive_failures: int, failed_tests: int, dead_letters_per_hour: int, stale_minutes: int} $defaults Defaults.
		 */
		$filtered = apply_filters( 'course_captain_connector_health_thresholds', self::DEFAULTS );
		$out      = self::DEFAULTS;
		foreach ( array_keys( self::DEFAULTS ) as $key ) {
			if ( is_array( $filtered ) && isset( $filtered[ $key ] ) && is_numeric( $filtered[ $key ] ) ) {
				$out[ $key ] = max( 1, min( 10000, (int) $filtered[ $key ] ) );
			}
		}
		return $out;
	}

	/**
	 * All operator pauses of this site: ID => `{since, by_role}`.
	 *
	 * @return array<string, array{since: string, by_role: string}>
	 */
	public static function pauses(): array {
		$stored = get_option( self::PAUSE_OPTION, array() );
		$out    = array();
		foreach ( is_array( $stored ) ? $stored : array() as $id => $pause ) {
			if ( is_string( $id ) && 1 === preg_match( ConnectorRegistry::ID_PATTERN, $id ) && is_array( $pause ) ) {
				$out[ $id ] = array(
					'since'   => (string) ( $pause['since'] ?? '' ),
					'by_role' => substr( (string) ( $pause['by_role'] ?? 'unknown' ), 0, 32 ),
				);
			}
		}
		return $out;
	}

	/**
	 * Pause of one connector (`since` in RFC 3339) or null.
	 *
	 * @param string $id Connector ID.
	 * @return array{since: string, by_role: string}|null
	 */
	public static function paused( string $id ): ?array {
		return self::pauses()[ $id ] ?? null;
	}

	/**
	 * Store or remove a pause (caller checks rights and audits).
	 *
	 * @param string      $id      Connector ID.
	 * @param string|null $by_role Role of the operator; null removes the pause.
	 * @param int         $now     Unix time.
	 * @return void
	 */
	public static function set_paused( string $id, ?string $by_role, int $now ): void {
		$pauses = self::pauses();
		if ( null === $by_role ) {
			unset( $pauses[ $id ] );
		} else {
			$pauses[ $id ] = array(
				'since'   => gmdate( 'Y-m-d\TH:i:s\Z', $now ),
				'by_role' => substr( $by_role, 0, 32 ),
			);
		}
		update_option( self::PAUSE_OPTION, $pauses, false );
	}

	/**
	 * Delivery metrics of one connector subscriber (counts and times only).
	 *
	 * @param Database    $db      Database.
	 * @param string      $id      Connector ID.
	 * @param string|null $cleared Last successful connection test (MySQL UTC): new dead letters count from there at the earliest.
	 * @return array{pending: int, dispatching: int, retry_wait: int, stale_leases: int, never_tried_oldest_at: string|null, oldest_pending_at: string|null, next_attempt_at: string|null, dead_letters: int, fresh_dead_letters: int, dead_oldest_at: string|null, dead_newest_at: string|null, by_error_class: array<string, int>}
	 */
	public static function metrics( Database $db, string $id, ?string $cleared = null ): array {
		$table = $db->table( 'ccap_outbox_delivery' );
		$sub   = ConnectorRegistry::SUBSCRIBER_PREFIX . $id;
		$now   = $db->now();
		$since = $db->now( -HOUR_IN_SECONDS );
		if ( null !== $cleared && 1 === preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $cleared ) && $cleared > $since ) {
			$since = $cleared;
		}
		$out = array(
			'pending'               => 0,
			'dispatching'           => 0,
			'retry_wait'            => 0,
			'stale_leases'          => 0,
			'never_tried_oldest_at' => null,
			'oldest_pending_at'     => null,
			'next_attempt_at'       => null,
			'dead_letters'          => 0,
			'fresh_dead_letters'    => 0,
			'dead_oldest_at'        => null,
			'dead_newest_at'        => null,
			'by_error_class'        => array(),
		);
		$row = (array) $db->row(
			$db->prepare(
				"SELECT SUM(status = 'pending') AS pending, SUM(status = 'dispatching') AS dispatching, SUM(status = 'pending' AND attempts > 0) AS retry_wait, SUM(status = 'dispatching' AND locked_until < %s) AS stale_leases, MIN(CASE WHEN status = 'pending' AND attempts = 0 THEN created_at END) AS never_tried, MIN(CASE WHEN status = 'pending' THEN created_at END) AS oldest_pending, MIN(CASE WHEN status = 'pending' AND attempts > 0 THEN next_attempt_at END) AS next_attempt, SUM(status IN ('dead', 'failed')) AS dead, SUM(status IN ('dead', 'failed') AND COALESCE(last_error_class, '') <> 'retention' AND COALESCE(next_attempt_at, created_at) >= %s) AS fresh, MIN(CASE WHEN status IN ('dead', 'failed') THEN created_at END) AS dead_oldest, MAX(CASE WHEN status IN ('dead', 'failed') THEN created_at END) AS dead_newest FROM `{$table}` WHERE subscriber_id = %s AND status IN ('pending', 'dispatching', 'dead', 'failed')",
				$now,
				$since,
				$sub
			)
		);
		foreach ( array( 'pending', 'dispatching', 'retry_wait', 'stale_leases' ) as $key ) {
			$out[ $key ] = (int) ( $row[ $key ] ?? 0 );
		}
		$out['dead_letters']          = (int) ( $row['dead'] ?? 0 );
		$out['fresh_dead_letters']    = (int) ( $row['fresh'] ?? 0 );
		$out['never_tried_oldest_at'] = self::rfc( $row['never_tried'] ?? null );
		$out['oldest_pending_at']     = self::rfc( $row['oldest_pending'] ?? null );
		$out['next_attempt_at']       = self::rfc( $row['next_attempt'] ?? null );
		$out['dead_oldest_at']        = self::rfc( $row['dead_oldest'] ?? null );
		$out['dead_newest_at']        = self::rfc( $row['dead_newest'] ?? null );
		if ( $out['dead_letters'] > 0 ) {
			foreach ( $db->rows( $db->prepare( "SELECT COALESCE(last_error_class, 'internal') AS error_class, COUNT(*) AS n FROM `{$table}` WHERE subscriber_id = %s AND status IN ('dead', 'failed') GROUP BY error_class ORDER BY error_class", $sub ) ) as $class ) {
				$out['by_error_class'][ self::error_class( (string) $class['error_class'] ) ] = ( $out['by_error_class'][ self::error_class( (string) $class['error_class'] ) ] ?? 0 ) + (int) $class['n'];
			}
		}
		return $out;
	}

	/**
	 * Derived state of an enabled, compatible connector.
	 *
	 * @param array<string, mixed>                       $metrics         {@see self::metrics()}.
	 * @param array<string, mixed>|null                  $failure         Decoded `last_failure` (streaks).
	 * @param array{since: string, by_role: string}|null $paused          Operator pause.
	 * @param string|null                                $last_success_at Last success (MySQL UTC) of any kind.
	 * @param int                                        $now             Unix time.
	 * @return array{0: string, 1: string}
	 */
	public static function state( array $metrics, ?array $failure, ?array $paused, ?string $last_success_at, int $now ): array {
		$limits = self::thresholds();
		$streak = (int) ( $failure['streak'] ?? 0 );
		if ( $streak > 0 && 'auth_failed' === ( $failure['error_class'] ?? '' ) ) {
			return array( ConnectorRegistry::FAILED, 'auth_failed' );
		}
		if ( (int) $metrics['fresh_dead_letters'] >= $limits['dead_letters_per_hour'] ) {
			return array( ConnectorRegistry::FAILED, 'dead_letter_threshold' );
		}
		if ( $streak >= $limits['consecutive_failures'] ) {
			return array( ConnectorRegistry::FAILED, 'consecutive_failures' );
		}
		if ( (int) ( $failure['test_streak'] ?? 0 ) >= $limits['failed_tests'] ) {
			return array( ConnectorRegistry::FAILED, 'health_check_failed' );
		}
		if ( null !== $paused ) {
			return array( ConnectorRegistry::DEGRADED, 'paused_by_admin' );
		}
		if ( (int) $metrics['dead_letters'] > 0 ) {
			return array( ConnectorRegistry::DEGRADED, 'dead_letters_present' );
		}
		$window  = $limits['stale_minutes'] * MINUTE_IN_SECONDS;
		$waiting = self::time( $metrics['never_tried_oldest_at'] ?? null );
		$success = null === $last_success_at ? null : (int) strtotime( $last_success_at . ' UTC' );
		if ( (int) $metrics['stale_leases'] > 0 || ( null !== $waiting && $now - $waiting > $window && ( null === $success || $now - $success > $window ) ) ) {
			return array( ConnectorRegistry::DEGRADED, 'queue_stale' );
		}
		if ( (int) $metrics['retry_wait'] > 0 ) {
			return array( ConnectorRegistry::DEGRADED, 'retries_pending' );
		}
		return array( ConnectorRegistry::CONNECTED, 'ok' );
	}

	/**
	 * Known error class (R0-19 §6), otherwise `internal`.
	 *
	 * @param string $error_class Candidate.
	 * @return string
	 */
	public static function error_class( string $error_class ): string {
		$known = array( 'incompatible_contract', 'not_configured', 'auth_failed', 'timeout', 'network', 'rate_limited', 'partner_error', 'validation', 'hold_mode', 'internal', 'retention', 'conflict', 'not_allowed' );
		return in_array( $error_class, $known, true ) ? $error_class : 'internal';
	}

	/**
	 * MySQL UTC datetime to RFC 3339.
	 *
	 * @param mixed $value Datetime.
	 * @return string|null
	 */
	private static function rfc( $value ): ?string {
		return is_string( $value ) && '' !== $value ? str_replace( ' ', 'T', $value ) . 'Z' : null;
	}

	/**
	 * RFC 3339 to Unix time.
	 *
	 * @param mixed $value Time.
	 * @return int|null
	 */
	private static function time( $value ): ?int {
		if ( ! is_string( $value ) || '' === $value ) {
			return null;
		}
		$time = strtotime( $value );
		return false === $time ? null : $time;
	}
}
