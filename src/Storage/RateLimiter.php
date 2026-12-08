<?php
/**
 * Atomic fixed-window rate limits in `ccap_rate_limit` (R0-08 §6.5, R0-19).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Storage;

use CourseCaptain\Course\CourseException;

defined( 'ABSPATH' ) || exit;

/**
 * One counter row per bucket and subject; the bucket key is hashed so no
 * user ID is stored in clear text. Never options (no autoload growth).
 */
final class RateLimiter {

	/**
	 * Count one hit and throw when the limit is exceeded.
	 *
	 * @param Database $db      Database.
	 * @param string   $bucket  Catalog bucket (`answer`, `exam_start`, …).
	 * @param int      $subject Subject (user ID).
	 * @param int      $window  Window length in seconds.
	 * @param int      $limit   Allowed hits per window.
	 * @param int      $now     Current Unix time.
	 * @return void
	 * @throws CourseException `ccap_rate_limited` (429) with `bucket` and `retry_after`.
	 */
	public static function hit( Database $db, string $bucket, int $subject, int $window, int $limit, int $now ): void {
		$start = $now - $now % $window;
		$key   = hash( 'sha256', $bucket . ':' . $subject );
		$table = $db->table( 'ccap_rate_limit' );
		// The new counter comes back through LAST_INSERT_ID(expr) (one statement, R0-14 OP-04/OP-05):
		// a new row affects 1 row (hits = 1), an updated row 2 rows with the counter as insert ID.
		$affected = $db->execute(
			$db->prepare(
				"INSERT INTO `{$table}` (bucket_hash, window_start, hits, expires_at) VALUES (%s, %d, 1, %s) ON DUPLICATE KEY UPDATE hits = LAST_INSERT_ID(IF(window_start = VALUES(window_start), hits + 1, 1)), window_start = VALUES(window_start), expires_at = VALUES(expires_at)",
				$key,
				$start,
				gmdate( 'Y-m-d H:i:s', $start + 2 * $window )
			)
		);
		$counter  = (int) $db->wpdb()->insert_id;
		$hits     = 1 === $affected ? 1 : $counter;
		if ( $hits <= 0 ) {
			$hits = (int) $db->scalar( $db->prepare( "SELECT hits FROM `{$table}` WHERE bucket_hash = %s", $key ) );
		}
		if ( $hits > $limit ) {
			$details = array(
				'bucket'      => $bucket,
				'retry_after' => max( 1, $start + $window - $now ),
			);
			throw new CourseException( 'ccap_rate_limited', 'Rate limit reached.', 429, $details ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: machine details for the entry point.
		}
	}

	/**
	 * Fail-closed variant (E-46, R0-19 §2.1): like {@see self::hit()}, but a
	 * broken counter store blocks with `503 ccap_temporarily_unavailable`
	 * (`reason: limiter_unavailable`, `retry_after` 30 s) instead of letting
	 * the request through (PB-RV2-17).
	 *
	 * @param Database $db      Database.
	 * @param string   $bucket  Catalog bucket.
	 * @param int      $subject Subject (user ID).
	 * @param int      $window  Window length in seconds.
	 * @param int      $limit   Allowed hits per window.
	 * @param int      $now     Current Unix time.
	 * @return void
	 * @throws CourseException `ccap_rate_limited` (429) or `ccap_temporarily_unavailable` (503).
	 */
	public static function hit_fail_closed( Database $db, string $bucket, int $subject, int $window, int $limit, int $now ): void {
		try {
			self::hit( $db, $bucket, $subject, $window, $limit, $now );
			return;
		} catch ( CourseException $e ) {
			if ( 'ccap_rate_limited' === $e->error_code ) {
				throw $e;
			}
		} catch ( \Throwable $e ) {
			unset( $e );
		}
		throw new CourseException(
			'ccap_temporarily_unavailable',
			'Rate limit store unavailable.',
			503,
			array(
				'reason'      => 'limiter_unavailable',
				'retry_after' => 30,
			)
		);
	}
}
