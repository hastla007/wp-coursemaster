<?php
/**
 * R3-10: integration monitoring and support recovery for registered
 * connectors (health thresholds, failed-event view, retry/discard,
 * pause/resume, reconcile, alerting, rights/nonce/IDOR, no data leak).
 *
 * Test catalogue MON-001…MON-012, documented in docs/r3/R3-10-nachweis.md.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Access\GrantService;
use CourseCaptain\Connector\ConnectorClient;
use CourseCaptain\Connector\ConnectorHealth;
use CourseCaptain\Connector\ConnectorRegistry;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Event\OutboxDispatcher;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Ops\ConnectorAlerts;
use CourseCaptain\Ops\ConnectorRecovery;
use CourseCaptain\Ops\ConnectorScreen;
use CourseCaptain\Ops\Diagnostics;
use CourseCaptain\Ops\HealthChecks;
use CourseCaptain\Ops\OpsCommand;
use CourseCaptain\Ops\OpsScreen;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Storage\Database;
use CourseCaptain\Tests\Support\FakeConnector;

/**
 * Real tables; the connector is the test double `FakeConnector`.
 *
 * @group R3-10
 * @group connectors
 */
final class ConnectorRecoveryTest extends SchemaTestCase {

	private const CANARY_MAIL  = '@canary-mailhost.test';
	private const CANARY_ERROR = 'Bearer sk_live_canary_token';
	private const CANARY_REF   = 'order:canary-7781';

	/**
	 * Admin.
	 *
	 * @var int
	 */
	private int $admin;

	/**
	 * Learner.
	 *
	 * @var int
	 */
	private int $learner;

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
		ConnectorRegistry::reset();
		delete_option( ConnectorHealth::PAUSE_OPTION );
		delete_option( ConnectorAlerts::OPTION );
		ConnectorAlerts::set_now( null );
		$this->admin   = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->learner = (int) self::factory()->user->create(
			array(
				'role'       => 'subscriber',
				'user_email' => 'person' . wp_rand( 1000, 999999 ) . self::CANARY_MAIL,
			)
		);
		$this->course  = (int) wp_insert_post(
			array(
				'post_type'   => 'ccap_course',
				'post_status' => 'publish',
				'post_title'  => 'Monitoring course',
				'post_author' => $this->admin,
			)
		);
		PolicyService::flush();
		reset_phpmailer_instance();
	}

	/**
	 * Clean up.
	 */
	public function tear_down(): void {
		ConnectorRegistry::reset();
		ConnectorAlerts::set_now( null );
		remove_all_filters( 'course_captain_connector_health_thresholds' );
		remove_all_filters( 'course_captain_outbound_mode' );
		delete_option( ConnectorHealth::PAUSE_OPTION );
		delete_option( ConnectorAlerts::OPTION );
		reset_phpmailer_instance();
		parent::tear_down();
	}

	/**
	 * Register and enable a connector.
	 *
	 * @param FakeConnector $connector Connector.
	 * @return ConnectorClient
	 */
	private function connect( FakeConnector $connector ): ConnectorClient {
		$client = ConnectorRegistry::instance()->register( $connector );
		self::assertInstanceOf( ConnectorClient::class, $client );
		ConnectorRegistry::instance()->enable( Actor::cli(), $connector->id );
		return $client;
	}

	/**
	 * A manual grant for a new learner (creates grant events → deliveries).
	 *
	 * @return int User.
	 */
	private function grant(): int {
		$user = (int) self::factory()->user->create();
		GrantService::current()->grant_manual( Actor::user( $this->admin ), $user, $this->course, wp_generate_uuid4(), 'Test fixture: manual grant' );
		return $user;
	}

	/**
	 * Deliveries of a subscriber by status.
	 *
	 * @param string $subscriber Subscriber.
	 * @param string $status     Status ('' = all).
	 * @return int
	 */
	private static function deliveries( string $subscriber, string $status = '' ): int {
		$db = Database::current();
		return (int) $db->scalar( $db->prepare( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_outbox_delivery' ) . "` WHERE subscriber_id = %s AND (%s = '' OR status = %s)", $subscriber, $status, $status ) );
	}

	/**
	 * Mark all open deliveries of a connector as dead letters (with a canary error text).
	 *
	 * @param string $id    Connector ID.
	 * @param bool   $fresh Died within the last hour.
	 * @return list<int> Delivery IDs.
	 */
	private static function kill( string $id, bool $fresh = true ): array {
		$db    = Database::current();
		$table = $db->table( 'ccap_outbox_delivery' );
		$ids   = array_map( 'intval', array_column( $db->rows( $db->prepare( "SELECT id FROM `{$table}` WHERE subscriber_id = %s AND status IN ('pending', 'dispatching') ORDER BY id", 'connector:' . $id ) ), 'id' ) );
		$db->execute( $db->prepare( "UPDATE `{$table}` SET status = 'dead', attempts = 8, last_error_class = 'internal', last_error = %s, next_attempt_at = %s, lock_owner = NULL, locked_until = NULL WHERE subscriber_id = %s AND status IN ('pending', 'dispatching')", self::CANARY_ERROR . ' ' . self::CANARY_MAIL, $db->now( $fresh ? -60 : -2 * HOUR_IN_SECONDS ), 'connector:' . $id ) );
		return $ids;
	}

	/**
	 * Move the last successful connection test (start of the dead-letter window) two hours back.
	 *
	 * @param FakeConnector $fake Registered connector.
	 * @return void
	 */
	private function backdate_test( FakeConnector $fake ): void {
		$db      = Database::current();
		$table   = $db->table( 'ccap_integration' );
		$failure = json_decode( (string) $db->scalar( $db->prepare( "SELECT last_failure FROM `{$table}` WHERE connector_id = %s", $fake->id ) ), true );
		if ( is_array( $failure ) ) {
			$failure['cleared_at'] = $db->now( -2 * HOUR_IN_SECONDS );
			$db->execute( $db->prepare( "UPDATE `{$table}` SET last_failure = %s WHERE connector_id = %s", (string) wp_json_encode( $failure ), $fake->id ) );
		}
		ConnectorRegistry::reset();
		ConnectorRegistry::instance()->register( $fake );
	}

	/**
	 * Audit entries of an action for an object.
	 *
	 * @param string $action Action.
	 * @return list<array<string, mixed>>
	 */
	private static function audits( string $action ): array {
		$db = Database::current();
		return $db->rows( $db->prepare( 'SELECT * FROM `' . $db->table( 'ccap_audit_log' ) . '` WHERE action = %s ORDER BY id', $action ) );
	}

	/**
	 * State pair of a connector.
	 *
	 * @param string $id Connector ID.
	 * @return array{0: string, 1: string}
	 */
	private static function state( string $id ): array {
		$status = (array) ConnectorRegistry::instance()->status( $id );
		return array( (string) $status['state'], (string) $status['state_reason'] );
	}

	/**
	 * MON-001 (health thresholds, consecutive failures, AB-5/AB-6, E-540/E-541):
	 * outbound failures count as a streak; at the threshold the connector is
	 * `failed/consecutive_failures` and its delivery halts (deliveries stay
	 * `pending`, other subscribers keep running); inbound command failures do
	 * not count; a successful connection test ends the streak and restarts
	 * the delivery.
	 *
	 * @group MON-001
	 */
	public function test_MON_001_consecutive_failures_halt_and_test_recovers(): void {
		add_filter(
			'course_captain_connector_health_thresholds',
			static fn( array $t ): array => array( 'consecutive_failures' => 3 ) + $t
		);
		$fake         = new FakeConnector();
		$client       = $this->connect( $fake );
		$fake->throws = array( 'handle' );
		$this->grant();
		OutboxDispatcher::current()->dispatch();
		self::assertSame( array( 'degraded', 'retries_pending' ), self::state( 'fake-shop' ) );
		$streak = (int) ConnectorRegistry::instance()->status( 'fake-shop' )['last_failure']['streak'];
		self::assertGreaterThan( 0, $streak );

		// Inbound command failures (here: unknown course) never count towards the streak.
		$client->command(
			array(
				'command'         => 'grant.create',
				'schema_version'  => '1.0',
				'idempotency_key' => 'order-unknown-course',
				'payload'         => array(
					'source_type'      => 'fake',
					'source_reference' => 'order:1',
					'user_id'          => $this->learner,
					'course_id'        => 999999,
				),
			)
		);
		self::assertSame( $streak, (int) ConnectorRegistry::instance()->status( 'fake-shop' )['last_failure']['streak'] );

		$rounds = 0;
		while ( $rounds++ < 3 && 'failed' !== self::state( 'fake-shop' )[0] ) {
			$this->grant();
			$db = Database::current();
			$db->execute( 'UPDATE `' . $db->table( 'ccap_outbox_delivery' ) . "` SET next_attempt_at = NULL WHERE status = 'pending'" );
			OutboxDispatcher::current()->dispatch();
		}
		self::assertSame( array( 'failed', 'consecutive_failures' ), self::state( 'fake-shop' ) );
		self::assertSame( array( 'connector:fake-shop' ), ConnectorRegistry::instance()->halted_subscribers() );
		self::assertCount( 1, array_filter( self::audits( 'integration_status_changed' ), static fn( array $r ): bool => str_contains( (string) $r['context'], '"to":"failed"' ) ) );

		// Halted: nothing is claimed for the connector, the cache subscriber is still delivered.
		$fake->throws = array();
		$this->grant();
		$db = Database::current();
		$db->execute( 'UPDATE `' . $db->table( 'ccap_outbox_delivery' ) . "` SET next_attempt_at = NULL WHERE status = 'pending'" );
		$pending = self::deliveries( 'connector:fake-shop', 'pending' );
		OutboxDispatcher::current()->dispatch();
		self::assertSame( $pending, self::deliveries( 'connector:fake-shop', 'pending' ), 'a failed connector gets no delivery' );
		self::assertSame( array(), $fake->received );
		self::assertSame( 0, self::deliveries( 'cache', 'pending' ) );

		// A successful connection test ends the streak; the delivery runs again.
		self::assertTrue( ConnectorRegistry::instance()->test( Actor::cli(), 'fake-shop' )['ok'] );
		self::assertSame( 0, (int) ConnectorRegistry::instance()->status( 'fake-shop' )['last_failure']['streak'] );
		self::assertSame( array(), ConnectorRegistry::instance()->halted_subscribers() );
		OutboxDispatcher::current()->dispatch();
		self::assertNotSame( array(), $fake->received );
		self::assertSame( 0, self::deliveries( 'connector:fake-shop', 'pending' ) );
		self::assertSame( array( 'connected', 'ok' ), self::state( 'fake-shop' ) );
	}

	/**
	 * MON-002 (thresholds: failed tests, auth failure, dead letters, last
	 * success age; AB-3, AB-4, E-311): three failed connection tests →
	 * `failed/health_check_failed`; an `auth_failed` test → `failed/auth_failed`;
	 * two fresh dead letters → `degraded/dead_letters_present`, three →
	 * `failed/dead_letter_threshold`, old ones only `degraded`; a successful
	 * test restarts the dead-letter window; never-tried deliveries older
	 * than 15 min without a recent success → `degraded/queue_stale`.
	 *
	 * @group MON-002
	 */
	public function test_MON_002_thresholds(): void {
		$fake = new FakeConnector();
		$this->connect( $fake );
		$fake->health = array(
			'ok'          => false,
			'error_class' => 'timeout',
		);
		ConnectorRegistry::instance()->test( Actor::cli(), 'fake-shop' );
		ConnectorRegistry::instance()->test( Actor::cli(), 'fake-shop' );
		self::assertSame( 'connected', self::state( 'fake-shop' )[0], 'two failed tests stay below the threshold' );
		ConnectorRegistry::instance()->test( Actor::cli(), 'fake-shop' );
		self::assertSame( array( 'failed', 'health_check_failed' ), self::state( 'fake-shop' ) );
		$fake->health = array( 'ok' => true );
		ConnectorRegistry::instance()->test( Actor::cli(), 'fake-shop' );
		self::assertSame( array( 'connected', 'ok' ), self::state( 'fake-shop' ) );

		$fake->health = array(
			'ok'          => false,
			'error_class' => 'auth_failed',
		);
		ConnectorRegistry::instance()->test( Actor::cli(), 'fake-shop' );
		self::assertSame( array( 'failed', 'auth_failed' ), self::state( 'fake-shop' ) );
		$fake->health = array( 'ok' => true );
		ConnectorRegistry::instance()->test( Actor::cli(), 'fake-shop' );
		self::assertSame( array( 'connected', 'ok' ), self::state( 'fake-shop' ) );

		// Dead letters: 2 fresh → degraded, 3 fresh → failed, window restarts after a good test.
		$this->backdate_test( $fake );
		$this->grant();
		$ids = self::kill( 'fake-shop' );
		self::assertGreaterThanOrEqual( 1, count( $ids ) );
		while ( self::deliveries( 'connector:fake-shop', 'dead' ) < 2 ) {
			$this->grant();
			self::kill( 'fake-shop' );
		}
		$db    = Database::current();
		$table = $db->table( 'ccap_outbox_delivery' );
		$dead  = self::deliveries( 'connector:fake-shop', 'dead' );
		if ( $dead > 2 ) {
			$db->execute( "UPDATE `{$table}` SET status = 'skipped', skip_reason = 'discarded' WHERE subscriber_id = 'connector:fake-shop' AND status = 'dead' ORDER BY id LIMIT " . ( $dead - 2 ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Integer.
		}
		self::assertSame( array( 'degraded', 'dead_letters_present' ), self::state( 'fake-shop' ) );
		$this->grant();
		self::kill( 'fake-shop' );
		self::assertSame( array( 'failed', 'dead_letter_threshold' ), self::state( 'fake-shop' ) );
		self::assertSame( 'internal', array_key_first( ConnectorRegistry::instance()->status( 'fake-shop' )['health']['by_error_class'] ) );
		ConnectorRegistry::instance()->test( Actor::cli(), 'fake-shop' );
		self::assertSame( array( 'degraded', 'dead_letters_present' ), self::state( 'fake-shop' ), 'a good test restarts the window (AB-6); the dead letters stay visible' );
		$fake->health = array(
			'ok'          => false,
			'error_class' => 'timeout',
		);
		ConnectorRegistry::instance()->test( Actor::cli(), 'fake-shop' );
		self::assertSame( array( 'degraded', 'dead_letters_present' ), self::state( 'fake-shop' ), 'a later failure keeps the restarted window' );
		$fake->health = array( 'ok' => true );
		$db->execute( "UPDATE `{$table}` SET status = 'skipped', skip_reason = 'discarded' WHERE subscriber_id = 'connector:fake-shop' AND status = 'dead'" );

		// Old dead letters alone never make a connector fail.
		$this->grant();
		self::kill( 'fake-shop', false );
		$this->grant();
		self::kill( 'fake-shop', false );
		$this->grant();
		self::kill( 'fake-shop', false );
		self::assertSame( array( 'degraded', 'dead_letters_present' ), self::state( 'fake-shop' ) );
		$db->execute( "UPDATE `{$table}` SET status = 'skipped', skip_reason = 'discarded' WHERE subscriber_id = 'connector:fake-shop' AND status = 'dead'" );

		// Queue stale: never tried for 30 min and no recent success.
		$this->grant();
		$db->execute( $db->prepare( "UPDATE `{$table}` SET created_at = %s WHERE subscriber_id = 'connector:fake-shop' AND status = 'pending'", $db->now( -30 * MINUTE_IN_SECONDS ) ) );
		$db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_integration' ) . "` SET last_success_at = %s WHERE connector_id = 'fake-shop'", $db->now( -40 * MINUTE_IN_SECONDS ) ) );
		ConnectorRegistry::reset();
		ConnectorRegistry::instance()->register( $fake );
		self::assertSame( array( 'degraded', 'queue_stale' ), self::state( 'fake-shop' ) );
		$health = ConnectorRecovery::current()->health( Actor::user( $this->admin ), 'fake-shop' );
		self::assertGreaterThanOrEqual( 40 * MINUTE_IN_SECONDS, $health['last_success_age'] );
		self::assertSame( ConnectorHealth::DEFAULTS, $health['thresholds'] );
	}

	/**
	 * MON-003 (failed-event view, R0-34 §3.2 e): metadata only – event
	 * type, correlation ID, error class, attempts, times, "person
	 * affected" – never payloads, error texts, user references or object
	 * IDs; paged; #22 reads, a learner does not; unknown connector 404.
	 *
	 * @group MON-003
	 */
	public function test_MON_003_failed_event_view_has_metadata_only(): void {
		$this->connect( new FakeConnector() );
		GrantService::current()->grant_manual( Actor::user( $this->admin ), $this->learner, $this->course, wp_generate_uuid4(), 'Test fixture: manual grant' );
		self::kill( 'fake-shop' );
		$support = (int) self::factory()->user->create( array( 'role' => 'ccap_support' ) );
		$list    = ConnectorRecovery::current()->failures( Actor::user( $support ), 'fake-shop' );
		self::assertGreaterThan( 0, $list['total'] );
		$item = $list['items'][0];
		self::assertSame( array( 'delivery_id', 'event_id', 'event_type', 'schema_version', 'object_type', 'status', 'error_class', 'attempts', 'manual_retries', 'created_at', 'last_attempt_at', 'correlation_id', 'has_person' ), array_keys( $item ) );
		self::assertSame( array( 'dead', 'internal', 8, true ), array( $item['status'], $item['error_class'], $item['attempts'], $item['has_person'] ) );
		self::assertMatchesRegularExpression( '/^grant\./', $item['event_type'] );
		$json = (string) wp_json_encode( $list );
		foreach ( array( self::CANARY_MAIL, self::CANARY_ERROR, 'user:' . $this->learner, '"payload"', 'object_id' ) as $needle ) {
			self::assertStringNotContainsString( $needle, $json );
		}
		self::assertSame( 1, ConnectorRecovery::current()->failures( Actor::user( $this->admin ), 'fake-shop', 1, 1 )['page'] );
		self::assertSame( $list['total'], ConnectorRecovery::current()->failures( Actor::user( $this->admin ), 'fake-shop', 1, 1 )['pages'] );
		foreach ( array( array( Actor::user( $this->learner ), 'fake-shop', 'ccap_forbidden' ), array( Actor::connector( 'fake-shop' ), 'fake-shop', 'ccap_forbidden' ), array( Actor::user( $this->admin ), 'nope-shop', 'ccap_not_found' ) ) as $case ) {
			try {
				ConnectorRecovery::current()->failures( $case[0], $case[1] );
				self::fail( 'expected ' . $case[2] );
			} catch ( CourseException $e ) {
				self::assertSame( $case[2], $e->error_code );
			}
		}
	}

	/**
	 * MON-004 (retry one/all, IA-04, ID-1…ID-3): same event ID, attempts
	 * reset, manual retry counted, due now; audit `delivery_retried` with
	 * count and ID hash; same request key → same result, one audit; other
	 * selection with the same key → 409; 5 manual retries → state invalid;
	 * a claimed (`dispatching`) delivery is not touched; another
	 * connector's delivery → 404 without effect (SR-4).
	 *
	 * @group MON-004
	 */
	public function test_MON_004_retry(): void {
		$fake  = new FakeConnector();
		$other = new FakeConnector( 'other-shop' );
		$this->connect( $fake );
		$this->connect( $other );
		$this->grant();
		$this->grant();
		$ids       = self::kill( 'fake-shop' );
		$other_ids = self::kill( 'other-shop' );
		$db        = Database::current();
		$table     = $db->table( 'ccap_outbox_delivery' );
		$event     = (string) $db->scalar( $db->prepare( "SELECT event_uuid FROM `{$table}` WHERE id = %d", $ids[0] ) );
		$service   = ConnectorRecovery::current();

		try {
			$service->retry( Actor::user( $this->admin ), 'fake-shop', $other_ids[0] );
			self::fail( 'IDOR' );
		} catch ( CourseException $e ) {
			self::assertSame( 'ccap_not_found', $e->error_code );
		}
		self::assertSame( 'dead', $db->scalar( $db->prepare( "SELECT status FROM `{$table}` WHERE id = %d", $other_ids[0] ) ), 'no effect on the other connector' );

		$one = $service->retry( Actor::user( $this->admin ), 'fake-shop', $ids[0], 'key-one' );
		self::assertSame( 1, $one['count'] );
		$row = $db->row( $db->prepare( "SELECT status, attempts, manual_retries, event_uuid, next_attempt_at FROM `{$table}` WHERE id = %d", $ids[0] ) );
		self::assertSame( array( 'pending', '0', '1', $event ), array( $row['status'], (string) $row['attempts'], (string) $row['manual_retries'], $row['event_uuid'] ) );
		self::assertNotNull( $row['next_attempt_at'] );
		self::assertSame( $one, $service->retry( Actor::user( $this->admin ), 'fake-shop', $ids[0], 'key-one' ), 'same key → stored result' );
		self::assertCount( 1, self::audits( 'delivery_retried' ) );
		try {
			$service->retry( Actor::user( $this->admin ), 'fake-shop', null, 'key-one' );
			self::fail( 'key conflict' );
		} catch ( CourseException $e ) {
			self::assertSame( 'ccap_idempotency_conflict', $e->error_code );
		}
		self::assertSame( 0, $service->retry( Actor::user( $this->admin ), 'fake-shop', $ids[0] )['count'], 'pending → nothing to do' );

		$all = $service->retry( Actor::user( $this->admin ), 'fake-shop' );
		self::assertSame( count( $ids ) - 1, $all['count'] );
		$audit   = self::audits( 'delivery_retried' );
		$context = json_decode( (string) end( $audit )['context'], true );
		self::assertSame( 'integration', end( $audit )['object_type'] );
		self::assertSame( count( $ids ) - 1, $context['count'] );
		self::assertSame( 64, strlen( $context['ids_sha256'] ) );
		self::assertSame( 0, self::deliveries( 'connector:fake-shop', 'dead' ) );
		self::assertSame( count( $other_ids ), self::deliveries( 'connector:other-shop', 'dead' ), 'retry all only touches the own subscriber' );

		// Manual retry limit and claimed rows.
		$db->execute( $db->prepare( "UPDATE `{$table}` SET status = 'dead', manual_retries = 5 WHERE id = %d", $ids[0] ) );
		try {
			$service->retry( Actor::user( $this->admin ), 'fake-shop', $ids[0] );
			self::fail( 'limit' );
		} catch ( CourseException $e ) {
			self::assertSame( array( 'ccap_integration_state_invalid', 'manual_retry_limit' ), array( $e->error_code, $e->data['reason'] ) );
		}
		self::assertSame(
			array(
				'count'   => 0,
				'skipped' => 1,
			),
			$service->retry( Actor::user( $this->admin ), 'fake-shop' )
		);
		if ( isset( $ids[1] ) ) {
			$db->execute( $db->prepare( "UPDATE `{$table}` SET status = 'dispatching', lock_owner = 'other', locked_until = %s WHERE id = %d", $db->now( 60 ), $ids[1] ) );
			self::assertSame( 0, $service->retry( Actor::user( $this->admin ), 'fake-shop', $ids[1] )['count'] );
			self::assertSame( 'dispatching', $db->scalar( $db->prepare( "SELECT status FROM `{$table}` WHERE id = %d", $ids[1] ) ) );
		}

		// Disabled connector: no retry (ID-7).
		ConnectorRegistry::instance()->disable( Actor::cli(), 'other-shop' );
		try {
			$service->retry( Actor::user( $this->admin ), 'other-shop' );
			self::fail( 'disabled' );
		} catch ( CourseException $e ) {
			self::assertSame( 'ccap_integration_state_invalid', $e->error_code );
		}
	}

	/**
	 * MON-005 (discard, IA-06): reason ≥ 10 characters and #23 required;
	 * failed/dead → `skipped/discarded`, the event stays; audit
	 * `dead_letter_discarded` with reason, count and error classes; works
	 * for a disabled connector; an admin without #23 cannot discard.
	 *
	 * @group MON-005
	 */
	public function test_MON_005_discard(): void {
		$this->connect( new FakeConnector() );
		$this->grant();
		$ids     = self::kill( 'fake-shop' );
		$service = ConnectorRecovery::current();
		try {
			$service->discard( Actor::user( $this->admin ), 'fake-shop', null, 'short' );
			self::fail( 'reason' );
		} catch ( CourseException $e ) {
			self::assertSame( 'ccap_reason_required', $e->error_code );
			self::assertSame( array( 'reason' => 'reason_too_short' ), $e->data['errors'], 'E-372: shared validator with field error' );
		}
		try {
			// E-372: nine characters after trim are not enough.
			$service->discard( Actor::user( $this->admin ), 'fake-shop', null, "   123456789 \n " );
			self::fail( 'trimmed reason' );
		} catch ( CourseException $e ) {
			self::assertSame( 'ccap_reason_required', $e->error_code );
		}
		$no_maint = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		get_user_by( 'id', $no_maint )->add_cap( 'ccap_run_maintenance', false );
		try {
			$service->discard( Actor::user( $no_maint ), 'fake-shop', null, 'Ticket 4711 partner bug' );
			self::fail( '#23 missing' );
		} catch ( CourseException $e ) {
			self::assertSame( 'ccap_forbidden', $e->error_code );
		}
		self::assertSame( count( $ids ), $service->retry( Actor::user( $no_maint ), 'fake-shop' )['count'], '#20 alone may retry' );
		self::kill( 'fake-shop' );

		ConnectorRegistry::instance()->disable( Actor::cli(), 'fake-shop' );
		$result = $service->discard( Actor::user( $this->admin ), 'fake-shop', $ids[0], 'Ticket 4711 partner bug' );
		self::assertSame( array( 1, array( 'internal' => 1 ) ), array( $result['count'], $result['by_error_class'] ) );
		$rest = $service->discard( Actor::user( $this->admin ), 'fake-shop', null, 'Ticket 4711 partner bug' );
		self::assertSame( count( $ids ) - 1, $rest['count'] );
		$db = Database::current();
		self::assertSame( count( $ids ), (int) $db->scalar( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_outbox_delivery' ) . "` WHERE subscriber_id = 'connector:fake-shop' AND status = 'skipped' AND skip_reason = 'discarded' AND discarded_at IS NOT NULL" ) );
		self::assertGreaterThan( 0, (int) $db->scalar( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_outbox_event' ) . '`' ), 'events stay in the log' );
		$audit = self::audits( 'dead_letter_discarded' );
		self::assertSame( 'Ticket 4711 partner bug', $audit[0]['reason'] );
		self::assertSame( 0, $service->discard( Actor::user( $this->admin ), 'fake-shop', null, 'Ticket 4711 partner bug' )['count'] );
		self::assertCount( count( $ids ) > 1 ? 2 : 1, self::audits( 'dead_letter_discarded' ), 'nothing left → no audit entry' );
	}

	/**
	 * MON-006 (pause/resume, IA-05, AB-7): pause needs a reason; state
	 * `degraded/paused_by_admin`; events and delivery rows keep being
	 * created but nothing is delivered, other subscribers run; repeated
	 * pause is `unchanged` without a second audit; resume delivers; audits
	 * with role, not person; not enabled → state invalid.
	 *
	 * @group MON-006
	 */
	public function test_MON_006_pause_and_resume(): void {
		$fake = new FakeConnector();
		$this->connect( $fake );
		$service = ConnectorRecovery::current();
		try {
			$service->pause( Actor::user( $this->admin ), 'fake-shop', '' );
			self::fail( 'reason' );
		} catch ( CourseException $e ) {
			self::assertSame( 'ccap_reason_required', $e->error_code );
		}
		self::assertSame( 'updated', $service->pause( Actor::user( $this->admin ), 'fake-shop', 'Partner maintenance window' )['code'] );
		self::assertSame( 'unchanged', $service->pause( Actor::user( $this->admin ), 'fake-shop', 'Partner maintenance window' )['code'] );
		self::assertCount( 1, self::audits( 'integration_paused' ) );
		self::assertSame( array( 'degraded', 'paused_by_admin' ), self::state( 'fake-shop' ) );
		self::assertSame( 'administrator', ConnectorRegistry::instance()->status( 'fake-shop' )['paused']['by_role'] );

		$this->grant();
		self::assertGreaterThan( 0, self::deliveries( 'connector:fake-shop', 'pending' ), 'rows keep being created' );
		OutboxDispatcher::current()->dispatch();
		self::assertSame( array(), $fake->received );
		self::assertGreaterThan( 0, self::deliveries( 'connector:fake-shop', 'pending' ) );
		self::assertSame( 0, self::deliveries( 'cache', 'pending' ) );

		self::assertSame( 'updated', $service->resume( Actor::user( $this->admin ), 'fake-shop' )['code'] );
		self::assertSame( 'unchanged', $service->resume( Actor::user( $this->admin ), 'fake-shop' )['code'] );
		self::assertCount( 1, self::audits( 'integration_resumed' ) );
		OutboxDispatcher::current()->dispatch();
		self::assertNotSame( array(), $fake->received );
		self::assertSame( array( 'connected', 'ok' ), self::state( 'fake-shop' ) );

		ConnectorRegistry::instance()->register( new FakeConnector( 'idle-shop' ) );
		try {
			$service->pause( Actor::user( $this->admin ), 'idle-shop', 'Partner maintenance window' );
			self::fail( 'not enabled' );
		} catch ( CourseException $e ) {
			self::assertSame( array( 'ccap_integration_state_invalid', 'active_compatible' ), array( $e->error_code, $e->data['state'] ) );
		}
	}

	/**
	 * MON-007 (reconcile through the GrantSourceAdapter, K-14): a batch
	 * over the known references of the connector's source applies the
	 * current snapshots (refund → revoked), a repeated run changes nothing
	 * (stale); one reference; source errors are counted and recorded
	 * without text; audit `reconcile_applied` with counters and the
	 * reference only as hash; needs #20 and #23.
	 *
	 * @group MON-007
	 */
	public function test_MON_007_reconcile(): void {
		$fake   = new FakeConnector();
		$client = $this->connect( $fake );
		foreach ( array( 'order:100', self::CANARY_REF ) as $ref ) {
			$fake->source->put(
				array(
					'reference' => $ref,
					'status'    => 'paid',
					'revision'  => 1,
					'user_id'   => $this->learner,
					'lines'     => array(
						array(
							'line'    => '1',
							'targets' => array( array( 'course_id' => $this->course ) ),
						),
					),
				)
			);
			$sync = $client->command(
				array(
					'command'         => 'source.sync',
					'schema_version'  => '1.0',
					'idempotency_key' => 'sync-' . md5( $ref ),
					'payload'         => array(
						'source_type'      => 'fake',
						'source_reference' => $ref,
					),
				)
			);
			self::assertIsArray( $sync );
		}
		$db     = Database::current();
		$grants = $db->table( 'ccap_grant' );
		self::assertSame( 2, (int) $db->scalar( "SELECT COUNT(*) FROM `{$grants}` WHERE source_type = 'fake' AND status = 'active'" ) );

		// The partner refunded order:100 while its event was lost.
		$fake->source->put(
			array(
				'reference' => 'order:100',
				'status'    => 'refunded',
				'revision'  => 2,
				'user_id'   => $this->learner,
				'lines'     => array(
					array(
						'line'    => '1',
						'targets' => array( array( 'course_id' => $this->course ) ),
					),
				),
			)
		);
		$service  = ConnectorRecovery::current();
		$no_maint = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		get_user_by( 'id', $no_maint )->add_cap( 'ccap_run_maintenance', false );
		try {
			$service->reconcile( Actor::user( $no_maint ), 'fake-shop' );
			self::fail( '#23 missing' );
		} catch ( CourseException $e ) {
			self::assertSame( 'ccap_forbidden', $e->error_code );
		}
		$run = $service->reconcile( Actor::user( $this->admin ), 'fake-shop' );
		self::assertSame( array( 2, 1, 1, 0, null ), array( $run['checked'], $run['changed'], $run['stale'], $run['errors'], $run['next'] ) );
		self::assertSame( 'revoked', $db->scalar( "SELECT status FROM `{$grants}` WHERE source_id = 'order:100'" ) );
		$again = $service->reconcile( Actor::user( $this->admin ), 'fake-shop' );
		self::assertSame( array( 0, 0, 2 ), array( $again['created'], $again['changed'], $again['stale'] ), 'applied states are never applied twice' );

		$one = $service->reconcile( Actor::user( $this->admin ), 'fake-shop', self::CANARY_REF, 0, 'rk-1' );
		self::assertSame( 1, $one['checked'] );
		self::assertSame( $one, $service->reconcile( Actor::user( $this->admin ), 'fake-shop', self::CANARY_REF, 0, 'rk-1' ) );
		$audits = self::audits( 'reconcile_applied' );
		self::assertCount( 3, $audits );
		$context = json_decode( (string) end( $audits )['context'], true );
		self::assertSame( array( 'reference', hash( 'sha256', self::CANARY_REF ) ), array( $context['scope'], $context['reference_sha256'] ) );
		self::assertStringNotContainsString( self::CANARY_REF, (string) wp_json_encode( $audits ) );

		// The partner is down: errors are counted, the failure is recorded without text.
		$fake->throws = array( 'snapshot' );
		$down         = $service->reconcile( Actor::user( $this->admin ), 'fake-shop', 'order:100' );
		self::assertSame( 1, $down['errors'] );
		$failure = ConnectorRegistry::instance()->status( 'fake-shop' )['last_failure'];
		self::assertSame( array( 'partner_error', 'reconcile', $down['correlation_id'] ), array( $failure['error_class'], $failure['ref'], $failure['correlation_id'] ) );
		self::assertStringNotContainsString( 'partner down', (string) wp_json_encode( $failure ) );

		// No grant source capability → state invalid.
		$events_only = new FakeConnector( 'events-only', '>=0.1 <2.0', 'active', array( 'event_subscriber' ) );
		$this->connect( $events_only );
		try {
			$service->reconcile( Actor::user( $this->admin ), 'events-only' );
			self::fail( 'no grant source' );
		} catch ( CourseException $e ) {
			self::assertSame( array( 'ccap_integration_state_invalid', 'no_grant_source' ), array( $e->error_code, $e->data['reason'] ) );
		}
	}

	/**
	 * MON-008 (admin-post: rights, nonce per action and connector, IDOR,
	 * confirmation): a learner and `ccap_support` (#22) are forbidden; a
	 * nonce of another connector or action is rejected; a missing
	 * confirmation is rejected; no effect in any rejected case; the admin
	 * succeeds and the redirect carries the connector.
	 *
	 * @group MON-008
	 */
	public function test_MON_008_admin_post_rights_and_nonces(): void {
		$this->connect( new FakeConnector() );
		$this->connect( new FakeConnector( 'other-shop' ) );
		$this->grant();
		$ids     = self::kill( 'fake-shop' );
		$support = (int) self::factory()->user->create( array( 'role' => 'ccap_support' ) );
		$post    = array(
			'op'        => 'integration_pause',
			'connector' => 'fake-shop',
			'reason'    => 'Partner maintenance window',
			'confirm'   => '1',
		);
		foreach ( array( $this->learner, $support ) as $user ) {
			wp_set_current_user( $user );
			$post['_wpnonce'] = wp_create_nonce( ConnectorScreen::nonce_action( 'integration_pause', 'fake-shop' ) );
			self::assertSame( 'ccap_forbidden', OpsScreen::process( $post, $user )['result'] );
		}
		wp_set_current_user( $this->admin );
		$post['_wpnonce'] = wp_create_nonce( ConnectorScreen::nonce_action( 'integration_pause', 'other-shop' ) );
		self::assertSame( 'ccap_invalid_nonce', OpsScreen::process( $post, $this->admin )['result'], 'nonce bound to the connector' );
		$post['_wpnonce'] = wp_create_nonce( ConnectorScreen::nonce_action( 'integration_resume', 'fake-shop' ) );
		self::assertSame( 'ccap_invalid_nonce', OpsScreen::process( $post, $this->admin )['result'], 'nonce bound to the action' );
		$post['_wpnonce'] = wp_create_nonce( ConnectorScreen::nonce_action( 'integration_pause', 'fake-shop' ) );
		self::assertSame( 'ccap_confirmation_required', OpsScreen::process( array_diff_key( $post, array( 'confirm' => 1 ) ), $this->admin )['result'] );
		self::assertNull( ConnectorHealth::paused( 'fake-shop' ), 'no effect of rejected requests' );
		self::assertSame( array(), self::audits( 'integration_paused' ) );
		$out = OpsScreen::process( $post, $this->admin );
		self::assertSame( array( 'integration_paused', 'integrations', 'fake-shop' ), array( $out['result'], $out['area'], $out['connector'] ) );

		// Retry with a delivery of another connector through the form: 404, no effect.
		$other_ids = self::kill( 'other-shop' );
		$retry     = array(
			'op'        => 'integration_retry',
			'connector' => 'fake-shop',
			'delivery'  => (string) ( $other_ids[0] ?? 999999 ),
			'_wpnonce'  => wp_create_nonce( ConnectorScreen::nonce_action( 'integration_retry', 'fake-shop' ) ),
		);
		self::assertSame( 'ccap_not_found', OpsScreen::process( $retry, $this->admin )['result'] );
		$retry['delivery'] = (string) $ids[0];
		self::assertSame( array( 'ok', 1 ), array_values( array_intersect_key( OpsScreen::process( $retry, $this->admin ), array_flip( array( 'result', 'count' ) ) ) ) );

		$discard = array(
			'op'        => 'integration_discard',
			'connector' => 'fake-shop',
			'reason'    => 'Ticket 4711 partner bug',
			'confirm'   => '1',
			'_wpnonce'  => wp_create_nonce( ConnectorScreen::nonce_action( 'integration_discard', 'fake-shop' ) ),
		);
		self::assertSame( 'ok', OpsScreen::process( $discard, $this->admin )['result'] );
		$reconcile = array(
			'op'        => 'integration_reconcile',
			'connector' => 'fake-shop',
			'confirm'   => '1',
			'_wpnonce'  => wp_create_nonce( ConnectorScreen::nonce_action( 'integration_reconcile', 'fake-shop' ) ),
		);
		self::assertSame( 'reconcile_done', OpsScreen::process( $reconcile, $this->admin )['result'] );
		$resume = array(
			'op'        => 'integration_resume',
			'connector' => 'fake-shop',
			'_wpnonce'  => wp_create_nonce( ConnectorScreen::nonce_action( 'integration_resume', 'fake-shop' ) ),
		);
		self::assertSame( 'integration_resumed', OpsScreen::process( $resume, $this->admin )['result'] );
		self::assertSame( 'unchanged', OpsScreen::process( $resume, $this->admin )['result'] );
	}

	/**
	 * MON-009 (detail page): health, thresholds and failed events for #22;
	 * action forms only for #20 (discard/reconcile only with #23); nonces per
	 * connector; no canaries in the HTML.
	 *
	 * @group MON-009
	 */
	public function test_MON_009_detail_page(): void {
		$this->connect( new FakeConnector() );
		GrantService::current()->grant_manual( Actor::user( $this->admin ), $this->learner, $this->course, wp_generate_uuid4(), 'Test fixture: manual grant' );
		self::kill( 'fake-shop' );
		$support = (int) self::factory()->user->create( array( 'role' => 'ccap_support' ) );
		wp_set_current_user( $support );
		$html = OpsScreen::html(
			array(
				'area'      => 'integrations',
				'connector' => 'fake-shop',
			)
		);
		self::assertStringContainsString( 'Failures in a row', $html );
		self::assertStringContainsString( 'Failed events', $html );
		self::assertStringNotContainsString( 'name="op" value="integration_', $html, '#22 reads only' );
		wp_set_current_user( $this->admin );
		$html = OpsScreen::html(
			array(
				'area'      => 'integrations',
				'connector' => 'fake-shop',
			)
		);
		foreach ( array( 'integration_retry', 'integration_discard', 'integration_pause', 'integration_reconcile', 'connector_test' ) as $op ) {
			self::assertStringContainsString( 'name="op" value="' . $op . '"', $html );
		}
		self::assertStringContainsString( wp_create_nonce( ConnectorScreen::nonce_action( 'integration_pause', 'fake-shop' ) ), $html );
		foreach ( array( self::CANARY_MAIL, self::CANARY_ERROR, 'user:' . $this->learner ) as $needle ) {
			self::assertStringNotContainsString( $needle, $html );
		}
		$list = OpsScreen::html( array( 'area' => 'integrations' ) );
		self::assertStringContainsString( 'connector=fake-shop', $list );
		self::assertStringContainsString(
			'not found',
			OpsScreen::html(
				array(
					'area'      => 'integrations',
					'connector' => 'nope-shop',
				)
			)
		);
	}

	/**
	 * MON-010 (alerting, E-257, R0-34 §3.4): a change to `failed` mails the
	 * site admin once (connector, state, error class/code, correlation ID,
	 * link; no personal data); further failures within 24 h are bundled and
	 * sent by the hourly run after 24 h; outbound `off` sends nothing;
	 * admin notices for failed, long pauses and old dead letters; Site
	 * Health names the connector with its dead letters.
	 *
	 * @group MON-010
	 */
	public function test_MON_010_alerting(): void {
		add_filter(
			'course_captain_outbound_mode',
			static fn( array $m ): array => array(
				'mode'          => 'on',
				'catch_address' => '',
			) + $m
		);
		$fake = new FakeConnector();
		$this->connect( $fake );
		$this->grant();
		self::kill( 'fake-shop' );
		$this->grant();
		self::kill( 'fake-shop' );
		$this->grant();
		self::kill( 'fake-shop' );
		self::assertSame( 'failed', self::state( 'fake-shop' )[0] );
		$mailer = tests_retrieve_phpmailer_instance();
		$mail   = $mailer->get_sent( 0 );
		self::assertNotFalse( $mail );
		self::assertSame( get_option( 'admin_email' ), $mail->to[0][0] );
		self::assertStringContainsString( 'fake-shop: failed/dead_letter_threshold', $mail->body );
		self::assertStringContainsString( 'page=course-captain-status', $mail->body );
		foreach ( array( self::CANARY_MAIL, self::CANARY_ERROR, 'user:' ) as $needle ) {
			self::assertStringNotContainsString( $needle, $mail->body );
		}
		self::assertFalse( $mailer->get_sent( 1 ) );

		// Second failure within 24 h: bundled, not sent at once.
		$second = new FakeConnector( 'second-shop' );
		$this->connect( $second );
		$second->health = array(
			'ok'          => false,
			'error_class' => 'auth_failed',
		);
		ConnectorRegistry::instance()->test( Actor::cli(), 'second-shop' );
		self::assertSame( 'failed', self::state( 'second-shop' )[0] );
		self::assertFalse( $mailer->get_sent( 1 ), 'rate limited: at most one mail per 24 h' );
		self::assertSame( array( 'second-shop' ), ConnectorAlerts::state()['pending'] );
		ConnectorAlerts::set_now( time() + DAY_IN_SECONDS + 60 );
		ConnectorAlerts::hourly();
		self::assertStringContainsString( 'second-shop: failed/auth_failed', $mailer->get_sent( 1 )->body );
		self::assertSame( array(), ConnectorAlerts::state()['pending'] );

		// Outbound off: nothing is sent.
		remove_all_filters( 'course_captain_outbound_mode' );
		add_filter(
			'course_captain_outbound_mode',
			static fn( array $m ): array => array(
				'mode'          => 'off',
				'catch_address' => '',
			) + $m
		);
		delete_option( ConnectorAlerts::OPTION );
		ConnectorAlerts::status_changed( 'second-shop', 'connected', 'failed' );
		self::assertFalse( $mailer->get_sent( 2 ) );

		// Admin notices: failed, long pause, old dead letters.
		ConnectorAlerts::set_now( null );
		$notices = ConnectorAlerts::notices();
		self::assertNotEmpty( array_filter( array_keys( $notices ), static fn( string $c ): bool => str_starts_with( $c, 'ccap_connector_fake-shop_failed_' ) ) );
		ConnectorHealth::set_paused( 'second-shop', 'administrator', time() - 8 * DAY_IN_SECONDS );
		$db = Database::current();
		$db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_outbox_delivery' ) . "` SET created_at = %s WHERE subscriber_id = 'connector:fake-shop'", $db->now( -2 * DAY_IN_SECONDS ) ) );
		$codes = array_keys( ConnectorAlerts::notices() );
		self::assertNotEmpty( array_filter( $codes, static fn( string $c ): bool => str_starts_with( $c, 'ccap_connector_second-shop_paused_' ) ) );
		self::assertNotEmpty( array_filter( $codes, static fn( string $c ): bool => str_starts_with( $c, 'ccap_connector_fake-shop_dead_' ) ) );
		foreach ( ConnectorAlerts::notices() as $notice ) {
			self::assertStringNotContainsString( self::CANARY_MAIL, $notice['message'] );
		}

		$health = HealthChecks::test_connectors();
		self::assertSame( 'recommended', $health['status'] );
		self::assertMatchesRegularExpression( '/fake-shop \(failed\/dead_letter_threshold\) \[dead letters: \d+\]/', (string) $health['description'] );
	}

	/**
	 * MON-011 (CLI and diagnostics without data leak): health, failures,
	 * retry, discard, pause, resume, reconcile as system actor with `--yes`;
	 * text and JSON output and the diagnostics package hold no payload,
	 * error text, e-mail, user reference or source reference.
	 *
	 * @group MON-011
	 */
	public function test_MON_011_cli_and_diagnostics_without_leak(): void {
		$this->connect( new FakeConnector() );
		GrantService::current()->grant_manual( Actor::user( $this->admin ), $this->learner, $this->course, wp_generate_uuid4(), 'Test fixture: manual grant' );
		self::kill( 'fake-shop' );
		$outputs = array();
		foreach ( array( 'integrations health', 'integrations failures' ) as $command ) {
			foreach ( array( array(), array( 'format' => 'json' ) ) as $assoc ) {
				$out = OpsCommand::execute( $command, array( 'fake-shop' ), $assoc, Actor::cli() );
				self::assertSame( 0, $out['exit'], $command );
				$outputs[] = implode( "\n", $out['lines'] );
			}
		}
		self::assertStringContainsString( 'Failed events:', $outputs[2] );
		self::assertSame( 1, OpsCommand::execute( 'integrations retry', array( 'fake-shop' ), array(), Actor::cli() )['exit'], '--yes required' );
		$retry = OpsCommand::execute( 'integrations retry', array( 'fake-shop' ), array( 'yes' => '' ), Actor::cli() );
		self::assertSame( 0, $retry['exit'] );
		self::assertStringStartsWith( 'Success:', $retry['lines'][0] );
		self::kill( 'fake-shop' );
		self::assertSame( 1, OpsCommand::execute( 'integrations discard', array( 'fake-shop' ), array( 'yes' => '' ), Actor::cli() )['exit'], 'reason required' );
		self::assertSame(
			0,
			OpsCommand::execute(
				'integrations discard',
				array( 'fake-shop' ),
				array(
					'yes'    => '',
					'reason' => 'Ticket 4711 cleanup',
				),
				Actor::cli()
			)['exit']
		);
		self::assertSame(
			0,
			OpsCommand::execute(
				'integrations pause',
				array( 'fake-shop' ),
				array(
					'yes'    => '',
					'reason' => 'Partner maintenance window',
				),
				Actor::cli()
			)['exit']
		);
		self::assertSame( 'cli', ConnectorHealth::paused( 'fake-shop' )['by_role'] );
		self::assertSame( 0, OpsCommand::execute( 'integrations resume', array( 'fake-shop' ), array(), Actor::cli() )['exit'] );
		$reconcile = OpsCommand::execute(
			'integrations reconcile',
			array( 'fake-shop' ),
			array(
				'yes'    => '',
				'format' => 'json',
			),
			Actor::cli()
		);
		self::assertSame( 0, $reconcile['exit'] );
		$outputs[] = implode( "\n", $reconcile['lines'] );
		self::assertSame( 1, OpsCommand::execute( 'integrations health', array( 'nope-shop' ), array(), Actor::cli() )['exit'] );

		$this->grant();
		self::kill( 'fake-shop' );
		$package   = Diagnostics::current()->build( Actor::user( $this->admin ) );
		$connector = $package['connectors']['registered'][0];
		self::assertArrayHasKey( 'health', $connector );
		self::assertNotEmpty( $connector['failures'] );
		$outputs[] = (string) wp_json_encode( $package['connectors'] );
		foreach ( $outputs as $output ) {
			foreach ( array( self::CANARY_MAIL, self::CANARY_ERROR, 'user:' . $this->learner, '"payload"', 'sk_live' ) as $needle ) {
				self::assertStringNotContainsString( $needle, $output );
			}
		}
	}

	/**
	 * MON-012 (audit catalogue): the new actions are labelled in the audit
	 * view (area "ops") and carry the connector as object.
	 *
	 * @group MON-012
	 */
	public function test_MON_012_audit_catalogue(): void {
		$catalog = \CourseCaptain\Ops\AuditView::registry();
		foreach ( array( 'integration_paused', 'integration_resumed', 'delivery_retried', 'dead_letter_discarded', 'reconcile_applied' ) as $action ) {
			self::assertArrayHasKey( $action, $catalog );
			self::assertSame( 'ops', $catalog[ $action ][0] );
		}
	}
}
