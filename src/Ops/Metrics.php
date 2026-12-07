<?php
/**
 * Operating metrics and warnings (SEAM-109; thresholds R0-14, E-840…E-845).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Ops;

use CourseCaptain\Course\CourseException;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Storage\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Six metrics computed locally from own tables, read only (no row, option,
 * transient or audit entry is written; nothing leaves the site):
 *
 * - `M-01 time_to_access`: seconds from payment (`paid_at`, else creation of
 *   the grant) to its first activation, p50/p95/max over the newest grants
 *   of the window; warn when p95 > 60 min (R0-14 NFR-009/L4, E-841);
 * - `M-02 orphaned_pending`: `pending_confirmation` grants older than the
 *   pending timeout (24 h, E-201) plus the cron warning time (RB-01), i.e.
 *   the cleanup should have ended them; warn from 1 (E-842);
 * - `M-03 retry`: newest outbox deliveries: retried, delivered after a
 *   retry, dead letters; warn when the final failure rate > 0.1 % (R0-14
 *   §2.2 L1 "Fehlerquote < 0,1 %", E-843);
 * - `M-04 duplicates`: more than one live grant (pending, suspended,
 *   active and not past its end) for the same source line – the "double
 *   side effect" the unique invariants exclude (NFR-010); warn from 1 (E-844);
 * - `M-05 support`: manual repair actions in the audit log (retry, discard,
 *   resend, cache flush …) as a proxy for support cases; info only (E-845);
 * - `M-06 e2e_success`: share of finished grants of the window that reached
 *   access (`failed` counts as failure); warn when failures > 0.1 % (E-843).
 *
 * Cost (R0-14 §1.1/§2.3, E-840): at most {@see self::QUERY_BUDGET} queries,
 * independent of the data volume; large tables are only read through the
 * primary key (newest N rows) or an index (no `type = ALL`).
 */
final class Metrics {

	public const QUERY_BUDGET      = 8;
	public const WINDOW            = 7 * DAY_IN_SECONDS;
	public const SAMPLE_GRANTS     = 500;
	public const SAMPLE_DELIVERIES = 1000;
	public const SAMPLE_SOURCES    = 2000;
	public const ACCESS_P95_WARN   = HOUR_IN_SECONDS;
	public const PENDING_TIMEOUT   = 24 * HOUR_IN_SECONDS;
	public const FAILURE_RATE_WARN = 0.001;
	public const MAX_IDS           = 20;

	/**
	 * Audit actions that stand for a manual intervention (M-05).
	 *
	 * @var list<string>
	 */
	public const SUPPORT_ACTIONS = array( 'job_retried', 'job_discarded', 'delivery_retried', 'dead_letter_discarded', 'cache_flushed', 'notification_resent', 'notifications_released', 'notifications_discarded', 'invitation_resent', 'maintenance_action', 'import_resumed', 'import_discarded', 'integration_resumed', 'sessions_terminated' );

	/**
	 * Hooks: Site Health test `course_captain_metrics`.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'site_status_tests', array( self::class, 'tests' ) );
	}

	/**
	 * Register the Site Health test.
	 *
	 * @param mixed $tests Tests.
	 * @return array<string, mixed>
	 */
	public static function tests( $tests ): array {
		$tests = (array) $tests;

		$tests['direct']['course_captain_metrics'] = array(
			'label' => __( 'Course Captain operating metrics', 'course-captain' ),
			'test'  => array( self::class, 'health' ),
		);
		return $tests;
	}

	/**
	 * Report for a viewer (cap #22 or a system actor such as the CLI).
	 *
	 * @param Actor $actor Viewer.
	 * @return array{generated_at: string, window_days: int, overall: string, metrics: list<array{id: string, key: string, status: string, label: string, value: array<string, mixed>, threshold: string, basis: string, ids: list<string>}>}
	 * @throws CourseException Without the capability.
	 */
	public static function report( Actor $actor ): array {
		OpsStatus::assert_can_view( $actor );
		return self::collect( Database::current() );
	}

	/**
	 * Compute all metrics (no capability check; callers check).
	 *
	 * @param Database $db Database.
	 * @return array{generated_at: string, window_days: int, overall: string, metrics: list<array{id: string, key: string, status: string, label: string, value: array<string, mixed>, threshold: string, basis: string, ids: list<string>}>}
	 */
	public static function collect( Database $db ): array {
		$since   = $db->time() - self::WINDOW;
		$grants  = self::grant_sample( $db, $since );
		$metrics = array(
			self::time_to_access( $grants ),
			self::orphaned_pending( $db ),
			self::retry( $db ),
			self::duplicates( $db ),
			self::support( $db, $since ),
			self::e2e_success( $grants ),
		);
		return array(
			'generated_at' => gmdate( 'Y-m-d\TH:i:s\Z', $db->time() ),
			'window_days'  => intdiv( self::WINDOW, DAY_IN_SECONDS ),
			'overall'      => in_array( 'warn', array_column( $metrics, 'status' ), true ) ? 'warn' : 'ok',
			'metrics'      => $metrics,
		);
	}

	/**
	 * Site Health test `course_captain_metrics`.
	 *
	 * @return array<string, mixed>
	 */
	public static function health(): array {
		try {
			$report = self::collect( Database::current() );
		} catch ( \Throwable $e ) {
			unset( $e );
			$report = null;
		}
		$warned = null === $report ? array() : array_values( array_filter( $report['metrics'], static fn( array $m ): bool => 'warn' === $m['status'] ) );
		$status = array() === $warned ? 'good' : 'recommended';
		$label  = null === $report ? __( 'The Course Captain operating metrics could not be read.', 'course-captain' ) : ( array() === $warned ? __( 'Course Captain operating metrics are within their thresholds.', 'course-captain' ) : __( 'A Course Captain operating metric is above its threshold.', 'course-captain' ) );
		$lines  = array();
		foreach ( $warned as $metric ) {
			/* translators: 1: metric ID, e.g. M-01, 2: metric text, 3: threshold */
			$lines[] = sprintf( __( '%1$s %2$s (threshold: %3$s)', 'course-captain' ), $metric['id'], $metric['label'], $metric['threshold'] );
		}
		if ( array() !== $warned ) {
			$lines[] = __( 'Details: "wp course-captain metrics". The metrics are computed on this site only; nothing is sent anywhere.', 'course-captain' );
		}
		return array(
			'label'       => null === $report ? __( 'Course Captain operating metrics', 'course-captain' ) . ': ' . $label : $label,
			'status'      => null === $report ? 'recommended' : $status,
			'badge'       => array(
				'label' => __( 'Course Captain', 'course-captain' ),
				'color' => 'good' === $status && null !== $report ? 'blue' : 'orange',
			),
			'description' => array() === $lines ? '' : '<p>' . implode( '</p><p>', array_map( 'esc_html', $lines ) ) . '</p>',
			'actions'     => '',
			'test'        => 'course_captain_metrics',
		);
	}

	/**
	 * Newest grants of the window with the time of their first activation
	 * (two queries: primary key, then `grant_created` index).
	 *
	 * @param Database $db    Database.
	 * @param int      $since Start of the window (Unix time).
	 * @return list<array{uid: string, status: string, start: int, activated: int|null}>
	 */
	private static function grant_sample( Database $db, int $since ): array {
		$rows = $db->rows( $db->prepare( 'SELECT id, uid, status, created_at, paid_at FROM `' . $db->table( 'ccap_grant' ) . '` ORDER BY id DESC LIMIT %d', self::SAMPLE_GRANTS ) );
		$keep = array();
		foreach ( $rows as $row ) {
			$created = self::ts( $row['created_at'] );
			if ( null !== $created && $created >= $since ) {
				$keep[ (int) $row['id'] ] = $row;
			}
		}
		if ( array() === $keep ) {
			return array();
		}
		$ids   = implode( ',', array_map( 'intval', array_keys( $keep ) ) );
		$first = array();
		foreach ( $db->rows( 'SELECT grant_id, MIN(created_at) AS at FROM `' . $db->table( 'ccap_grant_event' ) . "` WHERE grant_id IN ({$ids}) AND to_status = 'active' GROUP BY grant_id" ) as $row ) {
			$first[ (int) $row['grant_id'] ] = self::ts( $row['at'] );
		}
		$out = array();
		foreach ( $keep as $id => $row ) {
			$created = (int) self::ts( $row['created_at'] );
			$paid    = self::ts( $row['paid_at'] );
			$out[]   = array(
				'uid'       => (string) $row['uid'],
				'status'    => (string) $row['status'],
				'start'     => null !== $paid && $paid < $created ? $paid : $created,
				'activated' => $first[ $id ] ?? null,
			);
		}
		return $out;
	}

	/**
	 * M-01 time to access.
	 *
	 * @param list<array{uid: string, status: string, start: int, activated: int|null}> $grants Sample.
	 * @return array{id: string, key: string, status: string, label: string, value: array<string, mixed>, threshold: string, basis: string, ids: list<string>}
	 */
	private static function time_to_access( array $grants ): array {
		$seconds = array();
		$slow    = array();
		foreach ( $grants as $grant ) {
			if ( null !== $grant['activated'] ) {
				$s         = max( 0, $grant['activated'] - $grant['start'] );
				$seconds[] = $s;
				if ( $s > self::ACCESS_P95_WARN ) {
					$slow[] = 'grant:' . $grant['uid'];
				}
			}
		}
		sort( $seconds );
		$p95    = self::percentile( $seconds, 95 );
		$status = null !== $p95 && $p95 > self::ACCESS_P95_WARN ? 'warn' : ( array() === $seconds ? 'info' : 'ok' );
		return self::metric(
			'M-01',
			'time_to_access',
			$status,
			array() === $seconds
				? __( 'Time to access: no access was granted in the last 7 days.', 'course-captain' )
				/* translators: 1: number of grants, 2: median in minutes, 3: 95th percentile in minutes */
				: sprintf( __( 'Time to access over %1$d grants: median %2$s min, 95 %% within %3$s min.', 'course-captain' ), count( $seconds ), self::minutes( (int) self::percentile( $seconds, 50 ) ), self::minutes( (int) $p95 ) ),
			array(
				'count' => count( $seconds ),
				'p50_s' => self::percentile( $seconds, 50 ),
				'p95_s' => $p95,
				'max_s' => array() === $seconds ? null : (int) max( $seconds ),
			),
			__( '95th percentile at most 60 min', 'course-captain' ),
			'R0-14 NFR-009/L4, E-841',
			'warn' === $status ? array_slice( $slow, 0, self::MAX_IDS ) : array()
		);
	}

	/**
	 * M-02 orphaned pending grants.
	 *
	 * @param Database $db Database.
	 * @return array{id: string, key: string, status: string, label: string, value: array<string, mixed>, threshold: string, basis: string, ids: list<string>}
	 */
	private static function orphaned_pending( Database $db ): array {
		$table  = $db->table( 'ccap_grant' );
		$before = $db->now( -( self::PENDING_TIMEOUT + Monitor::cron_stale() ) );
		$count  = (int) $db->scalar( $db->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE status = 'pending_confirmation' AND created_at < %s", $before ) );
		$ids    = array();
		$oldest = null;
		if ( $count > 0 ) {
			$rows   = $db->rows( $db->prepare( "SELECT uid, created_at FROM `{$table}` WHERE status = 'pending_confirmation' AND created_at < %s ORDER BY id LIMIT %d", $before, self::MAX_IDS ) );
			$ids    = array_map( static fn( array $r ): string => 'grant:' . $r['uid'], $rows );
			$times  = array_map( 'strval', array_column( $rows, 'created_at' ) );
			$oldest = array() === $times ? null : min( $times );
		}
		return self::metric(
			'M-02',
			'orphaned_pending',
			$count > 0 ? 'warn' : 'ok',
			0 === $count
				? __( 'No orphaned pending grants.', 'course-captain' )
				/* translators: %d: number of grants */
				: sprintf( _n( '%d grant waits for confirmation longer than the pending timeout allows.', '%d grants wait for confirmation longer than the pending timeout allows.', $count, 'course-captain' ), $count ),
			array(
				'count'          => $count,
				'oldest_created' => $oldest,
				'older_than_h'   => intdiv( self::PENDING_TIMEOUT + Monitor::cron_stale(), HOUR_IN_SECONDS ),
			),
			__( 'none older than the pending timeout plus the maintenance warning time', 'course-captain' ),
			'E-201, R0-14 RB-01, E-842',
			$ids
		);
	}

	/**
	 * M-03 retry success of the newest deliveries (one aggregated query on a
	 * primary-key sample).
	 *
	 * @param Database $db Database.
	 * @return array{id: string, key: string, status: string, label: string, value: array<string, mixed>, threshold: string, basis: string, ids: list<string>}
	 */
	private static function retry( Database $db ): array {
		$counts = array(
			'sample'     => 0,
			'delivered'  => 0,
			'retried'    => 0,
			'retried_ok' => 0,
			'dead'       => 0,
			'waiting'    => 0,
		);
		$sql    = $db->prepare( 'SELECT s.status, s.attempts > 1 AS retried, COUNT(*) AS n FROM (SELECT status, attempts FROM `' . $db->table( 'ccap_outbox_delivery' ) . '` ORDER BY id DESC LIMIT %d) s GROUP BY s.status, retried', self::SAMPLE_DELIVERIES );
		foreach ( $db->rows( $sql ) as $row ) {
			$n                  = (int) $row['n'];
			$retried            = '1' === (string) $row['retried'];
			$counts['sample']  += $n;
			$counts['retried'] += $retried ? $n : 0;
			switch ( (string) $row['status'] ) {
				case 'delivered':
					$counts['delivered']  += $n;
					$counts['retried_ok'] += $retried ? $n : 0;
					break;
				case 'dead':
					$counts['dead'] += $n;
					break;
				case 'failed':
				case 'pending':
				case 'dispatching':
					$counts['waiting'] += $retried ? $n : 0;
					break;
			}
		}
		$finished = $counts['delivered'] + $counts['dead'];
		$rate     = 0 === $finished ? null : round( $counts['dead'] / $finished, 4 );
		$success  = 0 === $counts['retried_ok'] + $counts['dead'] ? null : round( $counts['retried_ok'] / ( $counts['retried_ok'] + $counts['dead'] ), 4 );
		$status   = null === $rate ? 'info' : ( $rate > self::FAILURE_RATE_WARN ? 'warn' : 'ok' );
		return self::metric(
			'M-03',
			'retry',
			$status,
			null === $rate
				? __( 'Retries: no finished event delivery yet.', 'course-captain' )
				/* translators: 1: retried deliveries, 2: delivered after a retry, 3: failed permanently, 4: number of deliveries checked */
				: sprintf( __( 'Retries: %1$d retried, %2$d delivered after a retry, %3$d failed permanently (of the newest %4$d deliveries).', 'course-captain' ), $counts['retried'], $counts['retried_ok'], $counts['dead'], $counts['sample'] ),
			$counts + array(
				'retry_success_rate' => $success,
				'final_failure_rate' => $rate,
			),
			__( 'failed permanently: at most 0.1%', 'course-captain' ),
			'R0-14 §2.2 L1, NFR-005, E-843',
			array()
		);
	}

	/**
	 * M-04 duplicate side effects: live grants of the same source line
	 * (newest source lines, joined through the `grant_source` index).
	 *
	 * @param Database $db Database.
	 * @return array{id: string, key: string, status: string, label: string, value: array<string, mixed>, threshold: string, basis: string, ids: list<string>}
	 */
	private static function duplicates( Database $db ): array {
		$table = $db->table( 'ccap_grant' );
		$now   = $db->now();
		$live  = static fn( string $a ): string => "({$a}.status IN ('pending_claim', 'pending_confirmation', 'suspended') OR ({$a}.status = 'active' AND ({$a}.valid_until IS NULL OR {$a}.valid_until > %s)))";
		$rows  = $db->rows(
			$db->prepare(
				"SELECT DISTINCT s.uid FROM (SELECT id, uid, status, valid_until, source_type, source_id, source_line, course_id, module_id FROM `{$table}` ORDER BY id DESC LIMIT %d) s JOIN `{$table}` g ON g.source_type = s.source_type AND g.source_id = s.source_id AND g.source_line = s.source_line AND g.course_id = s.course_id AND g.module_id = s.module_id AND g.id <> s.id WHERE " . $live( 's' ) . ' AND ' . $live( 'g' ) . ' ORDER BY s.uid',
				self::SAMPLE_SOURCES,
				$now,
				$now
			)
		);
		$count = count( $rows );
		return self::metric(
			'M-04',
			'duplicates',
			$count > 0 ? 'warn' : 'ok',
			0 === $count
				? __( 'No duplicate grants from the same source.', 'course-captain' )
				/* translators: %d: number of grants */
				: sprintf( _n( '%d grant has a second live grant from the same source line.', '%d grants have a second live grant from the same source line.', $count, 'course-captain' ), $count ),
			array(
				'grants' => $count,
				'sample' => self::SAMPLE_SOURCES,
			),
			__( 'none', 'course-captain' ),
			'R0-14 NFR-010, E-844',
			array_slice( array_map( static fn( array $r ): string => 'grant:' . $r['uid'], $rows ), 0, self::MAX_IDS )
		);
	}

	/**
	 * M-05 manual interventions (audit log, `action` index).
	 *
	 * @param Database $db    Database.
	 * @param int      $since Start of the window.
	 * @return array{id: string, key: string, status: string, label: string, value: array<string, mixed>, threshold: string, basis: string, ids: list<string>}
	 */
	private static function support( Database $db, int $since ): array {
		$in     = implode( ', ', array_fill( 0, count( self::SUPPORT_ACTIONS ), '%s' ) );
		$by     = array();
		$total  = 0;
		$params = array_merge( self::SUPPORT_ACTIONS, array( gmdate( 'Y-m-d H:i:s', $since ) ) );
		foreach ( $db->rows( $db->prepare( 'SELECT action, COUNT(*) AS n FROM `' . $db->table( 'ccap_audit_log' ) . "` WHERE action IN ({$in}) AND created_at >= %s GROUP BY action ORDER BY action", ...$params ) ) as $row ) {
			$by[ (string) $row['action'] ] = (int) $row['n'];
			$total                        += (int) $row['n'];
		}
		return self::metric(
			'M-05',
			'support',
			'info',
			/* translators: %d: number of actions */
			sprintf( _n( '%d manual repair action in the last 7 days.', '%d manual repair actions in the last 7 days.', $total, 'course-captain' ), $total ),
			array(
				'total'     => $total,
				'by_action' => $by,
			),
			__( 'no threshold (baseline)', 'course-captain' ),
			'R0-26 §7, E-845',
			array()
		);
	}

	/**
	 * M-06 end-to-end success of the window's finished grants.
	 *
	 * @param list<array{uid: string, status: string, start: int, activated: int|null}> $grants Sample.
	 * @return array{id: string, key: string, status: string, label: string, value: array<string, mixed>, threshold: string, basis: string, ids: list<string>}
	 */
	private static function e2e_success( array $grants ): array {
		$reached = 0;
		$failed  = array();
		$open    = 0;
		foreach ( $grants as $grant ) {
			if ( null !== $grant['activated'] ) {
				++$reached;
			} elseif ( 'failed' === $grant['status'] ) {
				$failed[] = 'grant:' . $grant['uid'];
			} elseif ( str_starts_with( $grant['status'], 'pending' ) ) {
				++$open;
			}
		}
		$finished = $reached + count( $failed );
		$rate     = 0 === $finished ? null : round( $reached / $finished, 4 );
		$status   = null === $rate ? 'info' : ( 1 - $rate > self::FAILURE_RATE_WARN ? 'warn' : 'ok' );
		return self::metric(
			'M-06',
			'e2e_success',
			$status,
			null === $rate
				? __( 'End-to-end success: no finished grant in the last 7 days.', 'course-captain' )
				/* translators: 1: grants that reached access, 2: finished grants, 3: grants still waiting */
				: sprintf( __( 'End-to-end success: %1$d of %2$d grants reached access (%3$d still waiting).', 'course-captain' ), $reached, $finished, $open ),
			array(
				'reached' => $reached,
				'failed'  => count( $failed ),
				'waiting' => $open,
				'rate'    => $rate,
			),
			__( 'failed: at most 0.1%', 'course-captain' ),
			'R0-14 §2.2 L1, E-843',
			array_slice( $failed, 0, self::MAX_IDS )
		);
	}

	/**
	 * One metric row.
	 *
	 * @param string               $id        ID.
	 * @param string               $key       Key.
	 * @param string               $status    ok|warn|info.
	 * @param string               $label     Text.
	 * @param array<string, mixed> $value     Values.
	 * @param string               $threshold Threshold text.
	 * @param string               $basis     Source of the threshold.
	 * @param string[]             $ids       Object IDs (UIDs only).
	 * @return array{id: string, key: string, status: string, label: string, value: array<string, mixed>, threshold: string, basis: string, ids: list<string>}
	 */
	private static function metric( string $id, string $key, string $status, string $label, array $value, string $threshold, string $basis, array $ids ): array {
		return array(
			'id'        => $id,
			'key'       => $key,
			'status'    => $status,
			'label'     => $label,
			'value'     => $value,
			'threshold' => $threshold,
			'basis'     => $basis,
			'ids'       => array_values( $ids ),
		);
	}

	/**
	 * Nearest-rank percentile of sorted values.
	 *
	 * @param int[] $sorted Sorted values, a list.
	 * @param int   $p      Percentile.
	 * @return int|null
	 */
	private static function percentile( array $sorted, int $p ): ?int {
		if ( array() === $sorted ) {
			return null;
		}
		$rank = (int) ceil( $p / 100 * count( $sorted ) );
		return (int) $sorted[ max( 0, min( count( $sorted ) - 1, $rank - 1 ) ) ];
	}

	/**
	 * Minutes with one decimal.
	 *
	 * @param int $seconds Seconds.
	 * @return string
	 */
	private static function minutes( int $seconds ): string {
		return number_format_i18n( $seconds / MINUTE_IN_SECONDS, 1 );
	}

	/**
	 * UTC timestamp of a DATETIME value.
	 *
	 * @param mixed $value Value.
	 * @return int|null
	 */
	private static function ts( $value ): ?int {
		if ( ! is_string( $value ) || '' === $value || str_starts_with( $value, '0000' ) ) {
			return null;
		}
		$t = strtotime( $value . ' UTC' );
		return false === $t ? null : $t;
	}
}
