<?php
/**
 * SEAM-109: operating metrics and warnings (E-840…E-845; thresholds R0-14).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Access\GrantService;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Ops\Metrics;
use CourseCaptain\Ops\OpsCommand;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Storage\Database;

/**
 * Real tables; rows are written directly with controlled timestamps.
 *
 * @group SEAM-109
 * @group R3-09
 */
final class OpsMetricsTest extends SchemaTestCase {

	/**
	 * Administrator.
	 *
	 * @var int
	 */
	private int $admin;

	/**
	 * Course.
	 *
	 * @var int
	 */
	private int $course;

	/**
	 * Fixture.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		$this->admin  = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->course = (int) wp_insert_post(
			array(
				'post_type'   => 'ccap_course',
				'post_status' => 'publish',
				'post_title'  => 'Metrics course',
			)
		);
		PolicyService::flush();
	}

	/**
	 * Grant row with an activation event.
	 *
	 * @param array<string, mixed> $row       Columns (status, source_id, created_at, paid_at …).
	 * @param int|null             $active_at Seconds after `created_at` of the first activation; null = never active.
	 * @return string UID.
	 */
	private function grant( array $row, ?int $active_at = 0 ): string {
		$db  = Database::current();
		$uid = $db->uuid();
		$id  = $db->insert(
			'ccap_grant',
			$row + array(
				'uid'         => $uid,
				'user_id'     => (int) self::factory()->user->create(),
				'course_id'   => $this->course,
				'status'      => 'active',
				'source_type' => 'metrics',
				'source_id'   => $db->uuid(),
				'created_at'  => $db->now( -600 ),
				'updated_at'  => $db->now(),
			)
		);
		if ( null !== $active_at ) {
			$created = strtotime( (string) $db->scalar( $db->prepare( 'SELECT created_at FROM `' . $db->table( 'ccap_grant' ) . '` WHERE id = %d', $id ) ) . ' UTC' );
			$db->insert(
				'ccap_grant_event',
				array(
					'grant_id'    => $id,
					'event_type'  => 0 === $active_at ? 'created' : 'status_changed',
					'from_status' => 0 === $active_at ? null : 'pending_confirmation',
					'to_status'   => 'active',
					'occurred_at' => gmdate( 'Y-m-d H:i:s', $created + $active_at ),
					'created_at'  => gmdate( 'Y-m-d H:i:s', $created + $active_at ),
				)
			);
		}
		return $uid;
	}

	/**
	 * Metric of a report by key.
	 *
	 * @param array<string, mixed> $report Report.
	 * @param string               $key    Key.
	 * @return array<string, mixed>
	 */
	private static function metric( array $report, string $key ): array {
		return array_column( $report['metrics'], null, 'key' )[ $key ];
	}

	/**
	 * Fingerprint of the own tables (row counts) and the options (read-only proof).
	 *
	 * @return array<string, mixed>
	 */
	private static function state(): array {
		$db  = Database::current();
		$out = array();
		foreach ( array( 'ccap_grant', 'ccap_grant_event', 'ccap_outbox_event', 'ccap_outbox_delivery', 'ccap_audit_log', 'ccap_notification' ) as $table ) {
			$out[ $table ] = (string) ( $db->rows( 'CHECKSUM TABLE `' . $db->table( $table ) . '`' )[0]['Checksum'] ?? '' ) . '/' . $db->scalar( 'SELECT COUNT(*) FROM `' . $db->table( $table ) . '`' );
		}
		$out['options'] = (int) $db->scalar( "SELECT COUNT(*) FROM `{$db->wpdb()->options}`" );
		return $out;
	}

	/**
	 * Empty site: every metric has a defined state, no warning, no IDs.
	 *
	 * @group E-840
	 */
	public function test_SEAM_109_empty_site_is_ok(): void {
		$report = Metrics::collect( Database::current() );
		self::assertSame( 'ok', $report['overall'] );
		self::assertSame( array( 'M-01', 'M-02', 'M-03', 'M-04', 'M-05', 'M-06' ), array_column( $report['metrics'], 'id' ) );
		self::assertSame( array( 'info', 'ok', 'info', 'ok', 'info', 'info' ), array_column( $report['metrics'], 'status' ) );
		foreach ( $report['metrics'] as $metric ) {
			self::assertNotSame( '', $metric['threshold'], $metric['id'] . ' names its threshold' );
			self::assertMatchesRegularExpression( '/E-84[0-5]/', $metric['basis'], $metric['id'] . ' names its decision' );
		}
		self::assertSame( 'good', Metrics::health()['status'] );
		self::assertSame( 0, OpsCommand::execute( 'metrics', array(), array(), Actor::cli() )['exit'] );
	}

	/**
	 * M-01: time from payment to the first activation; p95 above 60 min
	 * warns (R0-14 NFR-009, E-841); grants outside the 7-day window and
	 * never-active grants do not count.
	 *
	 * @group E-841
	 */
	public function test_SEAM_109_time_to_access_threshold(): void {
		$db = Database::current();
		for ( $i = 0; $i < 19; $i++ ) {
			$this->grant( array(), 0 );
		}
		$slow = $this->grant(
			array(
				'created_at' => $db->now( -7200 ),
				'paid_at'    => $db->now( -7300 ),
			),
			4000
		);
		// Outside the window: ignored even though it took days.
		$this->grant( array( 'created_at' => $db->now( -9 * DAY_IN_SECONDS ) ), 3 * DAY_IN_SECONDS );
		$this->grant( array( 'status' => 'pending_confirmation' ), null );

		$m = self::metric( Metrics::collect( $db ), 'time_to_access' );
		self::assertSame( 'ok', $m['status'], 'one slow grant of 20 stays below p95' );
		self::assertSame( 20, $m['value']['count'] );
		self::assertSame( 0, $m['value']['p50_s'] );
		self::assertSame( 4100, $m['value']['max_s'], 'measured from the payment, not from the row' );

		// Two of 20 over the threshold: p95 above 60 min → warn with the slow grants' UIDs only.
		$this->grant( array( 'created_at' => $db->now( -8000 ) ), 4000 );
		$m = self::metric( Metrics::collect( $db ), 'time_to_access' );
		self::assertSame( 'warn', $m['status'] );
		self::assertGreaterThan( Metrics::ACCESS_P95_WARN, $m['value']['p95_s'] );
		self::assertContains( 'grant:' . $slow, $m['ids'] );
		self::assertCount( 2, $m['ids'] );
	}

	/**
	 * M-02: `pending_confirmation` older than the pending timeout (E-201)
	 * plus the maintenance warning time (RB-01) is orphaned; younger ones and
	 * `pending_claim` (open invitations) are not (E-842).
	 *
	 * @group E-842
	 */
	public function test_SEAM_109_orphaned_pending_grants(): void {
		$db = Database::current();
		$this->grant(
			array(
				'status'     => 'pending_confirmation',
				'created_at' => $db->now( -25 * HOUR_IN_SECONDS ),
			),
			null
		);
		$this->grant(
			array(
				'status'     => 'pending_claim',
				'created_at' => $db->now( -40 * DAY_IN_SECONDS ),
			),
			null
		);
		self::assertSame( 'ok', self::metric( Metrics::collect( $db ), 'orphaned_pending' )['status'], 'within timeout + cron grace' );

		$orphan = $this->grant(
			array(
				'status'     => 'pending_confirmation',
				'created_at' => $db->now( -28 * HOUR_IN_SECONDS ),
			),
			null
		);
		$m      = self::metric( Metrics::collect( $db ), 'orphaned_pending' );
		self::assertSame( 'warn', $m['status'] );
		self::assertSame( 1, $m['value']['count'] );
		self::assertSame( 27, $m['value']['older_than_h'], '24 h (E-201) + 3 h (RB-01 default)' );
		self::assertSame( array( 'grant:' . $orphan ), $m['ids'] );

		// The cleanup (E-201) ends it: the warning goes away.
		GrantService::current()->fail_stale_pending();
		self::assertSame( 'ok', self::metric( Metrics::collect( $db ), 'orphaned_pending' )['status'] );
	}

	/**
	 * M-03: retry success and final failure rate of the newest deliveries;
	 * a final failure rate above 0.1 % warns (R0-14 L1, E-843).
	 *
	 * @group E-843
	 */
	public function test_SEAM_109_retry_rate(): void {
		$db  = Database::current();
		$add = static function ( string $status, int $attempts, int $n ) use ( $db ): void {
			for ( $i = 0; $i < $n; $i++ ) {
				$uuid = $db->uuid();
				$db->insert(
					'ccap_outbox_event',
					array(
						'event_uuid'       => $uuid,
						'event_type'       => 'metrics.tick',
						'schema_version'   => '1.0',
						'contract_version' => '1.0',
						'object_type'      => 'metrics',
						'object_id'        => $uuid,
						'idempotency_key'  => $uuid,
						'payload'          => '{}',
					),
					array( 'created_at' )
				);
				$db->insert(
					'ccap_outbox_delivery',
					array(
						'event_uuid'    => $uuid,
						'subscriber_id' => 'metrics',
						'status'        => $status,
						'attempts'      => $attempts,
					),
					array( 'created_at' )
				);
			}
		};
		$add( 'delivered', 1, 1000 );
		$add( 'delivered', 3, 4 );
		$add( 'failed', 2, 1 );
		$m = self::metric( Metrics::collect( $db ), 'retry' );
		self::assertSame( 'ok', $m['status'] );
		self::assertSame( 1000, $m['value']['sample'], 'newest 1 000 deliveries only' );
		self::assertSame( 4, $m['value']['retried_ok'] );
		self::assertSame( 5, $m['value']['retried'] );
		self::assertSame( 1, $m['value']['waiting'] );
		self::assertSame( 1.0, $m['value']['retry_success_rate'] );
		self::assertSame( 0.0, $m['value']['final_failure_rate'] );

		$add( 'dead', 8, 2 );
		$m = self::metric( Metrics::collect( $db ), 'retry' );
		self::assertSame( 'warn', $m['status'], '2 of 998 finished > 0.1 %' );
		self::assertSame( 2, $m['value']['dead'] );
		self::assertSame( round( 4 / 6, 4 ), $m['value']['retry_success_rate'] );
	}

	/**
	 * M-04: a second live grant of the same source line is a duplicate
	 * side effect (E-844); a new revision after the end of the old one, or an
	 * old revision past its end that the expiry cron has not reached yet, is not.
	 *
	 * @group E-844
	 */
	public function test_SEAM_109_duplicate_side_effects(): void {
		$db   = Database::current();
		$user = (int) self::factory()->user->create();
		$src  = 'order-' . wp_generate_password( 6, false );
		$this->grant(
			array(
				'user_id'         => $user,
				'source_id'       => $src,
				'status'          => 'revoked',
				'source_revision' => 1,
			)
		);
		$this->grant(
			array(
				'user_id'         => $user,
				'source_id'       => $src,
				'source_revision' => 2,
			)
		);
		$self = 'self-' . wp_generate_password( 6, false );
		$this->grant(
			array(
				'user_id'         => $user,
				'source_id'       => $self,
				'source_revision' => 1,
				'valid_until'     => $db->now( -60 ),
			)
		);
		$this->grant(
			array(
				'user_id'         => $user,
				'source_id'       => $self,
				'source_revision' => 2,
			)
		);
		self::assertSame( 'ok', self::metric( Metrics::collect( $db ), 'duplicates' )['status'] );

		$a = $this->grant(
			array(
				'user_id'         => $user,
				'source_id'       => $src,
				'source_revision' => 3,
				'status'          => 'pending_confirmation',
			),
			null
		);
		$m = self::metric( Metrics::collect( $db ), 'duplicates' );
		self::assertSame( 'warn', $m['status'] );
		self::assertSame( 2, $m['value']['grants'], 'both live grants of the line are named' );
		self::assertContains( 'grant:' . $a, $m['ids'] );
	}

	/**
	 * M-05 counts manual repair actions of the window (info only, E-845);
	 * M-06 the share of finished grants that reached access (E-843).
	 *
	 * @group E-845
	 * @group E-843
	 */
	public function test_SEAM_109_support_actions_and_end_to_end_success(): void {
		$db = Database::current();
		foreach ( array( 'job_retried', 'job_retried', 'cache_flushed', 'question_saved' ) as $i => $action ) {
			\CourseCaptain\Event\AuditLog::write( $db, Actor::user( $this->admin ), $action, 'test', (string) $i );
		}
		$db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_audit_log' ) . '` SET created_at = %s WHERE object_id = %s', $db->now( -8 * DAY_IN_SECONDS ), '1' ) );
		$m = self::metric( Metrics::collect( $db ), 'support' );
		self::assertSame( 'info', $m['status'] );
		self::assertSame(
			array(
				'total'     => 2,
				'by_action' => array(
					'cache_flushed' => 1,
					'job_retried'   => 1,
				),
			),
			$m['value'],
			'only repair actions of the last 7 days'
		);

		for ( $i = 0; $i < 30; $i++ ) {
			$this->grant( array(), 0 );
		}
		$this->grant( array( 'status' => 'pending_confirmation' ), null );
		$m = self::metric( Metrics::collect( $db ), 'e2e_success' );
		self::assertSame( array( 'ok', 30, 0, 1, 1.0 ), array( $m['status'], $m['value']['reached'], $m['value']['failed'], $m['value']['waiting'], $m['value']['rate'] ) );
		$failed = $this->grant( array( 'status' => 'failed' ), null );
		$m      = self::metric( Metrics::collect( $db ), 'e2e_success' );
		self::assertSame( 'warn', $m['status'] );
		self::assertSame( array( 'grant:' . $failed ), $m['ids'] );
	}

	/**
	 * Read only, rights, CLI and Site Health: nothing is written; viewers
	 * need #22; the CLI exits 2 on a warning; Site Health names the metric.
	 *
	 * @group E-840
	 */
	public function test_SEAM_109_read_only_rights_cli_and_site_health(): void {
		$db = Database::current();
		$this->grant(
			array(
				'status'     => 'pending_confirmation',
				'created_at' => $db->now( -30 * HOUR_IN_SECONDS ),
			),
			null
		);
		$before = self::state();
		$report = Metrics::report( Actor::user( $this->admin ) );
		$health = Metrics::health();
		$cli    = OpsCommand::execute( 'metrics', array(), array( 'format' => 'json' ), Actor::cli() );
		$text   = OpsCommand::execute( 'metrics', array(), array(), Actor::cli() );
		self::assertSame( $before, self::state(), 'read only' );

		self::assertSame( 'warn', $report['overall'] );
		self::assertSame( 2, $cli['exit'] );
		self::assertSame( $report['metrics'], json_decode( $cli['lines'][0], true )['metrics'] );
		self::assertStringStartsWith( 'Overall: warn', $text['lines'][0] );
		self::assertStringContainsString( 'M-02  warn', implode( "\n", $text['lines'] ) );
		self::assertSame( 'recommended', $health['status'] );
		self::assertStringContainsString( 'M-02', $health['description'] );
		self::assertArrayHasKey( 'course_captain_metrics', Metrics::tests( array() )['direct'] );
		self::assertNotFalse( has_filter( 'site_status_tests', array( Metrics::class, 'tests' ) ), 'registered with the health checks' );
		self::assertDoesNotMatchRegularExpression( '/@|user_id|display_name|user_email/', (string) wp_json_encode( $report ), 'no personal data, UIDs only' );

		$learner = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		try {
			Metrics::report( Actor::user( $learner ) );
			self::fail( 'learners must not read the metrics' );
		} catch ( CourseException $e ) {
			self::assertSame( 'ccap_forbidden', $e->error_code );
		}

		// The cleanup ends the orphan; the timeout now counts as a failed grant (M-06).
		GrantService::current()->fail_stale_pending();
		$after = Metrics::collect( $db );
		self::assertSame( 'ok', self::metric( $after, 'orphaned_pending' )['status'] );
		self::assertSame( 'warn', self::metric( $after, 'e2e_success' )['status'] );
	}
}
