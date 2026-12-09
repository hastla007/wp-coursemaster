<?php
/**
 * Maintenance window log for exam deadlines (E-173, R0-37 §3.3).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Exam;

use CourseCaptain\Ops\Log;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * While the schema migration runs (W1), writes to `course-captain/v1`
 * get `503 ccap_maintenance`. The migrator logs that window here: the
 * first rejected write opens it, every rejected write of an exam attempt
 * (answers, flags, reveal, submit) notes the attempt with the time of
 * its first rejection. When the schema is current again, the first
 * caller that removes the log closes the window and the attempts get
 * their deadline extension ({@see ExamSessions::extend_after_maintenance()}).
 *
 * A write lost to a parallel update of the log is noted again with the
 * client's next retry (`Retry-After: 30`).
 */
final class MaintenanceWindow {

	/** Autoload option: `{start: int, sessions: {id: first rejection}}`. */
	public const OPTION = 'course_captain_maintenance_window';

	/** Writes of a running attempt in the learner API. */
	private const SESSION_ROUTE = '#^/?course-captain/v1/exam-sessions/(\d+)/(?:answers|submit)(?:/|$)#';

	/**
	 * Log a rejected write: open the window, note the attempt.
	 *
	 * @param string $route REST route of the rejected request.
	 * @param int    $now   Unix time.
	 * @return void
	 */
	public static function record( string $route, int $now ): void {
		$log     = self::log();
		$changed = false;
		if ( null === $log ) {
			$log     = array(
				'start'    => $now,
				'sessions' => array(),
			);
			$changed = true;
		}
		if ( 1 === preg_match( self::SESSION_ROUTE, $route, $m ) && ! isset( $log['sessions'][ (int) $m[1] ] ) ) {
			$log['sessions'][ (int) $m[1] ] = $now;
			$changed                        = true;
		}
		if ( $changed ) {
			update_option( self::OPTION, $log, true );
		}
	}

	/**
	 * Whether a window is logged and not closed yet.
	 *
	 * @return bool
	 */
	public static function is_open(): bool {
		return null !== self::log();
	}

	/**
	 * Close the window at `$now` and extend the deadlines. Only the caller
	 * whose delete removes the log row extends (no double extension by
	 * parallel requests).
	 *
	 * @param int $now Unix time (window end).
	 * @return int Number of extended attempts.
	 */
	public static function close( int $now ): int {
		$log = self::log();
		if ( null === $log || ! delete_option( self::OPTION ) ) {
			return 0;
		}
		if ( array() === $log['sessions'] ) {
			return 0;
		}
		try {
			return ExamSessions::current()->extend_after_maintenance( $log['start'], $now, $log['sessions'] );
		} catch ( Throwable $e ) {
			// Never breaks the migration run or the request; the attempts keep their deadline.
			Log::write( 'error', 'exam.deadline_extension_failed', array( 'error' => get_class( $e ) ) );
			return 0;
		}
	}

	/**
	 * Stored log, or null.
	 *
	 * @return array{start: int, sessions: array<int, int>}|null
	 */
	private static function log(): ?array {
		$log = get_option( self::OPTION, null );
		if ( ! is_array( $log ) || ! isset( $log['start'] ) ) {
			return null;
		}
		$sessions = array();
		foreach ( (array) ( $log['sessions'] ?? array() ) as $id => $at ) {
			$sessions[ (int) $id ] = (int) $at;
		}
		return array(
			'start'    => (int) $log['start'],
			'sessions' => $sessions,
		);
	}
}
