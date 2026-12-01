<?php
/**
 * R3-12: event and connector contract compatibility – catalogue snapshots,
 * emitted envelopes, schema evolution and unknown-field tolerance, retry
 * and replay with stable event IDs, disabled partners, the webhook
 * signature contract and the version handshake matrix.
 *
 * Test catalogue EVC-001…EVC-008, documented in docs/r3/R3-12-nachweis.md.
 * Snapshots live in `docs/api/`; after a deliberate change run the test once
 * with `CCAP_UPDATE_SNAPSHOTS=1` and add an API-CHANGELOG entry.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Access\GrantService;
use CourseCaptain\Access\GroupService;
use CourseCaptain\Connector\ConnectorClient;
use CourseCaptain\Connector\ConnectorRegistry;
use CourseCaptain\Contract\Api;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Event\EventCatalog;
use CourseCaptain\Event\Outbox;
use CourseCaptain\Event\OutboxDispatcher;
use CourseCaptain\Event\PermanentDeliveryError;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Ops\ConnectorRecovery;
use CourseCaptain\Ops\OpsCommand;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Roles;
use CourseCaptain\Storage\Database;
use CourseCaptain\Tests\Support\FakeConnector;
use CourseCaptain\Tests\Support\FakeWebhookConnector;
use CourseCaptain\Tests\Support\WebhookSignatureReference;

/**
 * Real tables; connectors are test doubles.
 *
 * @group R3-12
 * @group connectors
 */
final class ConnectorCompatibilityTest extends SchemaTestCase {

	private const REASON = 'Ticket 4711: partner was down';

	/**
	 * Admin.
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
		ConnectorRegistry::reset();
		delete_option( \CourseCaptain\Connector\ConnectorHealth::PAUSE_OPTION );
		$this->admin  = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->course = (int) wp_insert_post(
			array(
				'post_type'   => 'ccap_course',
				'post_status' => 'publish',
				'post_title'  => 'Compatibility course',
				'post_author' => $this->admin,
			)
		);
		PolicyService::flush();
	}

	/**
	 * Clean up.
	 */
	public function tear_down(): void {
		ConnectorRegistry::reset();
		remove_all_actions( 'course_captain_register_connectors_v1' );
		remove_all_filters( 'course_captain_internal_subscribers' );
		delete_option( \CourseCaptain\Connector\ConnectorHealth::PAUSE_OPTION );
		parent::tear_down();
	}

	/**
	 * Register (and enable) a connector.
	 *
	 * @param object   $connector Connector.
	 * @param bool     $enable    Operator opt-in.
	 * @param string[] $tags      Granted privacy classes.
	 * @return ConnectorClient
	 */
	private function connect( object $connector, bool $enable = true, array $tags = array() ): ConnectorClient {
		$client = ConnectorRegistry::instance()->register( $connector );
		self::assertInstanceOf( ConnectorClient::class, $client );
		if ( $enable ) {
			ConnectorRegistry::instance()->enable( Actor::cli(), $connector->id(), $tags );
		}
		return $client;
	}

	/**
	 * A manual grant for a new learner.
	 *
	 * @return int Grant ID.
	 */
	private function grant(): int {
		$user = (int) self::factory()->user->create();
		return GrantService::current()->grant_manual( Actor::user( $this->admin ), $user, $this->course, wp_generate_uuid4(), 'Test fixture: manual grant' );
	}

	/**
	 * Run the dispatcher until nothing is due.
	 *
	 * @return void
	 */
	private static function dispatch(): void {
		for ( $i = 0; $i < 5; $i++ ) {
			$stats = OutboxDispatcher::current()->dispatch();
			if ( 0 === array_sum( $stats ) ) {
				return;
			}
		}
	}

	/**
	 * Delivery rows of a subscriber by status.
	 *
	 * @param string $subscriber Subscriber.
	 * @param string $status     Status ('' = all).
	 * @return int
	 */
	private static function deliveries( string $subscriber, string $status = '' ): int {
		$db = Database::current();
		return (int) $db->scalar( $db->prepare( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_outbox_delivery' ) . '` WHERE subscriber_id = %s AND ( %s = \'\' OR status = %s )', $subscriber, $status, $status ) );
	}

	/**
	 * Compare with a snapshot under docs/api or rewrite it on request.
	 *
	 * @param string $file   File.
	 * @param mixed  $actual Value.
	 * @return void
	 */
	private static function assert_snapshot( string $file, $actual ): void {
		$path = dirname( __DIR__, 2 ) . '/docs/api/' . $file;
		$json = (string) wp_json_encode( $actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n";
		if ( '1' === getenv( 'CCAP_UPDATE_SNAPSHOTS' ) ) {
			file_put_contents( $path, $json ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test fixture.
		}
		self::assertFileExists( $path );
		self::assertSame( (string) file_get_contents( $path ), $json, $file . ' differs: undeclared contract change (update snapshot + API-CHANGELOG)' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test fixture.
	}

	/**
	 * EVC-001 (CT-05, CT-06, CT-12): catalogue and JSON Schema are fixed by
	 * snapshot; the code never breaks the committed contract.
	 *
	 * @group EVC-001
	 * @group CT-06
	 * @group CT-12
	 */
	public function test_EVC_001_catalogue_snapshots_and_evolution_gate(): void {
		$path      = dirname( __DIR__, 2 ) . '/docs/api/events.v1.json';
		$committed = is_file( $path ) ? json_decode( (string) file_get_contents( $path ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions -- Fixture.
		self::assert_snapshot( 'events.v1.json', EventCatalog::export() );
		self::assert_snapshot( 'event-envelope.v1.schema.json', EventCatalog::json_schema() );
		self::assertIsArray( $committed );
		self::assertSame( array(), EventCatalog::evolution( $committed, EventCatalog::export() ), 'no breaking or undeclared change against the committed catalogue' );
		foreach ( EventCatalog::types() as $type => $entry ) {
			self::assertMatchesRegularExpression( '/^[a-z]+(\.[a-z_]+)+$/', $type );
			self::assertSame( $entry['schema_version'], Outbox::schema_version( $type ) );
			self::assertContains( $entry['stability'], array( 'stable', 'experimental' ) );
			self::assertSame( array(), array_diff( $entry['privacy_tags'], EventCatalog::PRIVACY_TAGS ) );
			self::assertSame( array(), EventCatalog::forbidden_keys( array_flip( array_merge( $entry['payload'], $entry['optional'] ) ) ), $type );
		}
		self::assertSame( Outbox::SCHEMA_VERSION, Outbox::schema_version( 'unknown.type' ) );
	}

	/**
	 * EVC-002 (CT-06, CT-07, E-581): real flows emit envelopes that match the
	 * catalogue; a connector subscribed to everything receives catalogue
	 * types only – internal types (assignment.*) never.
	 *
	 * @group EVC-002
	 * @group CT-06
	 */
	public function test_EVC_002_emitted_envelopes_match_the_catalogue(): void {
		$fake = new FakeConnector( 'all-shop', '>=0.1 <2.0', 'active', array( 'event_subscriber' ), array( '*' => '1' ) );
		$this->connect( $fake, true, array( 'learning_progress', 'assessment_result', 'certificate' ) );
		$admin = Actor::user( $this->admin );
		$grant = $this->grant();
		GrantService::current()->transition( $admin, $grant, 'suspended', 'manual_suspend', true );
		GrantService::current()->transition( $admin, $grant, 'active', 'manual_resume', true );
		GrantService::current()->extend( $admin, $grant, gmdate( 'Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS ), 'extended by support' );
		GrantService::current()->transition( $admin, $grant, 'revoked', 'manual_revoke', true );
		$group  = GroupService::current()->create( $admin, $this->admin, 'Team', 3, array( array( 'course_id' => $this->course ) ), wp_generate_uuid4() );
		$invite = GroupService::current()->invite( $admin, $group, 'member' . wp_rand( 1000, 99999 ) . '@example.org' );
		self::assertIsArray( $invite );
		GroupService::current()->set_status( $admin, $group, 'suspended' );

		// An internal type stored for an internal subscriber never reaches a connector.
		add_filter( 'course_captain_internal_subscribers', static fn( array $s ): array => $s + array( 'test' => array( 'assignment.*' ) ) );
		Database::current()->transaction(
			static function ( Database $db ): void {
				Outbox::record( $db, 'assignment.submitted', 'assignment_submission', wp_generate_uuid4(), 1, array( 'submission_uid' => 'x' ), array( 'privacy_tags' => array( 'personal_ref', 'assessment_result' ) ) );
			}
		);
		self::dispatch();

		$db     = Database::current();
		$stored = $db->rows( 'SELECT event_type, payload FROM `' . $db->table( 'ccap_outbox_event' ) . '` ORDER BY id' );
		$types  = array();
		foreach ( $stored as $row ) {
			$envelope = json_decode( (string) $row['payload'], true );
			if ( EventCatalog::is_public( (string) $row['event_type'] ) ) {
				self::assertSame( array(), EventCatalog::validate( $envelope ), (string) $row['event_type'] );
				$types[ (string) $row['event_type'] ] = true;
			}
		}
		foreach ( array( 'grant.created', 'grant.activated', 'grant.suspended', 'grant.resumed', 'grant.extended', 'grant.revoked', 'access.changed', 'group.created', 'group.status_changed', 'seat.invited' ) as $expected ) {
			self::assertArrayHasKey( $expected, $types, $expected . ' emitted and valid' );
		}
		$received = array_unique( array_column( $fake->received, 'event_type' ) );
		self::assertNotEmpty( $received );
		foreach ( $received as $type ) {
			self::assertTrue( EventCatalog::is_public( (string) $type ), (string) $type );
		}
		self::assertNotContains( 'assignment.submitted', $received );
		self::assertSame( 0, (int) $db->scalar( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_outbox_delivery' ) . '` d JOIN `' . $db->table( 'ccap_outbox_event' ) . "` e ON e.event_uuid = d.event_uuid WHERE e.event_type LIKE 'assignment.%' AND d.subscriber_id LIKE 'connector:%'" ) );
		foreach ( $fake->received as $envelope ) {
			self::assertSame( array(), EventCatalog::validate( $envelope ) );
			self::assertStringNotContainsString( '@example.org', (string) wp_json_encode( $envelope ) );
		}
	}

	/**
	 * EVC-003 (CT-12, R0-19 §1.4/§5.1): unknown-field tolerance and major
	 * handling in both directions.
	 *
	 * @group EVC-003
	 * @group CT-12
	 */
	public function test_EVC_003_schema_evolution_and_unknown_fields(): void {
		$fake   = new FakeConnector();
		$client = $this->connect( $fake );
		$v2     = new FakeConnector( 'v2-shop', '>=0.1 <2.0', 'active', array( 'event_subscriber' ), array( 'grant.*' => '2' ) );
		$this->connect( $v2 );
		$user = (int) self::factory()->user->create();
		$cmd  = fn( string $key, string $schema, array $extra = array(), array $payload = array() ): array => $extra + array(
			'command'         => 'grant.create',
			'schema_version'  => $schema,
			'idempotency_key' => $key,
			'payload'         => $payload + array(
				'source_type'      => 'fake',
				'source_reference' => 'order:' . $key,
				'user_id'          => $user,
				'course_id'        => $this->course,
			),
		);

		// Inbound: a later minor with unknown envelope and payload fields is accepted (additive).
		$result = $client->command( $cmd( 'evc-003-minor', '1.7', array( 'future_envelope_field' => array( 'x' => 1 ) ), array( 'future_payload_key' => 'ignored' ) ) );
		self::assertIsArray( $result );
		self::assertSame( 'created', $result['code'] );
		// Another major is refused before anything is stored.
		foreach ( array( '2.0', '0.9', '1', 'x.y' ) as $i => $schema ) {
			$refused = $client->command( $cmd( 'evc-003-major-' . $i, $schema ) );
			self::assertInstanceOf( \WP_Error::class, $refused, $schema );
			self::assertSame( in_array( $schema, array( '2.0', '0.9' ), true ) ? 'ccap_incompatible_contract' : 'ccap_validation_failed', $refused->get_error_code(), $schema );
		}
		$db = Database::current();
		self::assertSame( 0, (int) $db->scalar( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_inbox_event' ) . "` WHERE event_id LIKE 'evc-003-major-%'" ) );

		// Outbound: the subscriber pinned to major 1 receives 1.x, the major-2 subscriber nothing.
		self::dispatch();
		self::assertNotEmpty( $fake->received );
		self::assertSame( array(), $v2->received );
		self::assertSame( 0, self::deliveries( 'connector:v2-shop' ) );
		foreach ( $fake->received as $envelope ) {
			self::assertSame( '1', strtok( (string) $envelope['schema_version'], '.' ) );
		}

		// A later minor of the same type with unknown keys is delivered unchanged to major 1;
		// a major-2 envelope to a major-1 subscriber is refused permanently, the connector is not called.
		$handler = ConnectorRegistry::instance()->outbox_handlers()['connector:fake-shop'];
		$minor   = array(
			'schema_version' => '1.4',
			'payload'        => $fake->received[0]['payload'] + array( 'future_key' => array( 'nested' => true ) ),
			'future_field'   => 'x',
		) + $fake->received[0];
		$count   = count( $fake->received );
		$handler( $minor );
		self::assertCount( $count + 1, $fake->received );
		self::assertSame( 'x', $fake->received[ $count ]['future_field'] );
		$major = array( 'schema_version' => '2.0' ) + $fake->received[0];
		try {
			$handler( $major );
			self::fail( 'a major-2 envelope must be refused' );
		} catch ( PermanentDeliveryError $e ) {
			self::assertSame( 'incompatible_contract', $e->getMessage() );
		}
		self::assertCount( $count + 1, $fake->received );
		self::assertSame( 'incompatible_contract', ConnectorRegistry::instance()->status( 'fake-shop' )['last_failure']['error_class'] );
	}

	/**
	 * EVC-004 (CT-07, IA-03/IA-04, INT-030/033/034/037/039, E-311, E-584):
	 * retry and replay keep the event ID; subscribers stay idempotent;
	 * backfill after opt-in; privacy re-check; delivered only with flag.
	 *
	 * @group EVC-004
	 * @group CT-07
	 */
	public function test_EVC_004_retry_and_replay_keep_event_ids(): void {
		// Events before the opt-in are in the log (internal subscriber `cache`), but not for the connector.
		$this->grant();
		$hook = new FakeWebhookConnector();
		$this->connect( $hook, false );
		self::dispatch();
		self::assertSame( array(), $hook->requests );
		ConnectorRegistry::instance()->enable( Actor::cli(), 'fake-webhook' );
		$service = ConnectorRecovery::current();
		$admin   = Actor::user( $this->admin );

		// Backfill (INT-033): missing rows are created, same event IDs, a second run creates nothing.
		$since  = gmdate( 'Y-m-d', time() - DAY_IN_SECONDS );
		$result = $service->replay( $admin, 'fake-webhook', $since, array( 'grant.*' ), false, self::REASON, 0, wp_generate_uuid4() );
		self::assertSame( 2, $result['created'], 'grant.created and grant.activated' );
		self::assertSame( 0, $result['reset'] );
		self::assertFalse( $result['clamped'] );
		self::assertMatchesRegularExpression( '/^[0-9a-f-]{36}$/', $result['correlation_id'] );
		self::dispatch();
		self::assertCount( 2, $hook->requests );
		$first_ids = array_keys( $hook->applied );
		$again     = $service->replay( $admin, 'fake-webhook', $since, array(), false, self::REASON );
		self::assertSame( 0, $again['created'] + $again['reset'], 'delivered events are not re-sent without the flag' );
		self::assertSame( 2, $again['unchanged'] );

		// Retry after a failure keeps the event and delivery ID (IA-04).
		$events = $this->grant();
		unset( $events );
		$db = Database::current();
		self::dispatch();
		$delivery = (int) $db->scalar( $db->prepare( 'SELECT id FROM `' . $db->table( 'ccap_outbox_delivery' ) . '` WHERE subscriber_id = %s ORDER BY id DESC LIMIT 1', 'connector:fake-webhook' ) );
		$db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_outbox_delivery' ) . "` SET status = 'dead', attempts = 8 WHERE id = %d", $delivery ) );
		$before = count( $hook->requests );
		self::assertSame( 1, $service->retry( $admin, 'fake-webhook', $delivery )['count'] );
		self::dispatch();
		$last = $hook->requests[ count( $hook->requests ) - 1 ];
		self::assertSame( (string) $delivery, $last['headers']['X-CC-Delivery-Id'], 'stable delivery ID across a retry' );
		self::assertSame( $before + 1, count( $hook->requests ) );

		// Re-send delivered events only with the flag and a reason (E-311); subscribers dedupe on event_id.
		try {
			$service->replay( $admin, 'fake-webhook', $since, array(), true, 'short' );
			self::fail( 'reason required' );
		} catch ( CourseException $e ) {
			self::assertSame( 'ccap_reason_required', $e->error_code );
		}
		$unique = count( $hook->applied );
		$full   = $service->replay( $admin, 'fake-webhook', $since, array( 'grant.created', 'grant.activated' ), true, self::REASON );
		self::assertSame( 4, $full['reset'] );
		self::dispatch();
		self::assertCount( $unique, $hook->applied, 'no new event IDs: the receiver applies each fact once' );
		foreach ( $first_ids as $event_id ) {
			self::assertSame( 2, $hook->applied[ $event_id ], 'replayed with the same event ID' );
		}
		$audit = (array) $db->row( $db->prepare( 'SELECT * FROM `' . $db->table( 'ccap_audit_log' ) . "` WHERE action = 'deliveries_replayed' AND object_id = %s ORDER BY id DESC LIMIT 1", 'fake-webhook' ) );
		self::assertStringContainsString( '"include_delivered":true', (string) $audit['context'] );
		self::assertStringContainsString( '"reset":4', (string) $audit['context'] );
		self::assertStringNotContainsString( 'payload', (string) $audit['context'] );

		// Privacy re-check (INT-037): a class the operator did not grant ends as skipped.
		$fake = new FakeConnector( 'exam-shop', '>=0.1 <2.0', 'active', array( 'event_subscriber' ), array( 'exam.*' => '1' ) );
		$this->connect( $fake );
		add_filter( 'course_captain_internal_subscribers', static fn( array $s ): array => $s + array( 'test' => array( 'exam.*' ) ) );
		$user = (int) self::factory()->user->create();
		$db->transaction(
			static function ( Database $db ) use ( $user ): void {
				$uid = wp_generate_uuid4();
				Outbox::record(
					$db,
					'exam.passed',
					'exam_session',
					$uid,
					1,
					array(
						'session_uid'       => $uid,
						'mode'              => 'exam',
						'points_milli'      => 9000,
						'max_points_milli'  => 10000,
						'evaluation_no'     => 1,
						'evidence_eligible' => true,
					),
					array(
						'user_id'      => $user,
						'privacy_tags' => array( 'personal_ref', 'assessment_result' ),
					)
				);
			}
		);
		self::assertSame( 0, self::deliveries( 'connector:exam-shop' ), 'not granted: no delivery row at creation' );
		$skip = $service->replay( $admin, 'exam-shop', $since, array(), false, self::REASON );
		self::assertSame( 1, $skip['privacy_skipped'] );
		self::assertSame( 0, $skip['created'] );
		self::assertSame( 1, (int) $db->scalar( $db->prepare( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_outbox_delivery' ) . "` WHERE subscriber_id = %s AND status = 'skipped' AND skip_reason = 'privacy_not_granted'", 'connector:exam-shop' ) ) );
		ConnectorRegistry::instance()->enable( Actor::cli(), 'exam-shop', array( 'assessment_result' ) );
		$granted = $service->replay( $admin, 'exam-shop', $since, array(), false, self::REASON );
		self::assertSame( 1, $granted['reset'], 'after the grant the skipped row is sent' );
		self::dispatch();
		self::assertCount( 1, $fake->received );

		// Clamp to the retention (INT-034), invalid input, request key, rights, pause (INT-039).
		self::assertTrue( $service->replay( $admin, 'exam-shop', '2001-01-01', array(), false, self::REASON )['clamped'] );
		foreach ( array( array( '', array() ), array( 'not a date', array() ), array( $since, array( 'GRANT.*' ) ), array( $since, array( 'grant.*; DROP' ) ) ) as [ $bad_since, $bad_types ] ) {
			try {
				$service->replay( $admin, 'exam-shop', $bad_since, $bad_types, false, self::REASON );
				self::fail( 'invalid input accepted' );
			} catch ( CourseException $e ) {
				self::assertSame( 'ccap_invalid_param', $e->error_code );
			}
		}
		$key   = wp_generate_uuid4();
		$once  = $service->replay( $admin, 'exam-shop', $since, array(), true, self::REASON, 0, $key );
		$twice = $service->replay( $admin, 'exam-shop', $since, array(), true, self::REASON, 0, $key );
		self::assertSame( $once, $twice, 'same request key, same result, no second effect' );
		$support = (int) self::factory()->user->create( array( 'role' => Roles::SUPPORT ) );
		foreach ( array( Actor::user( $support ), Actor::connector( 'exam-shop' ) ) as $actor ) {
			try {
				$service->replay( $actor, 'exam-shop', $since, array(), false, self::REASON );
				self::fail( 'forbidden' );
			} catch ( CourseException $e ) {
				self::assertSame( 'ccap_forbidden', $e->error_code );
			}
		}
		$service->pause( $admin, 'exam-shop', 'Partner maintenance window' );
		try {
			$service->replay( $admin, 'exam-shop', $since, array(), false, self::REASON );
			self::fail( 'paused' );
		} catch ( CourseException $e ) {
			self::assertSame( 'ccap_integration_state_invalid', $e->error_code );
			self::assertSame( 'paused', $e->data['reason'] );
		}

		// CLI: `--yes` required, JSON output, same counters.
		$cli = OpsCommand::execute(
			'integrations replay',
			array( 'fake-webhook' ),
			array(
				'since'  => $since,
				'reason' => self::REASON,
			),
			Actor::cli()
		);
		self::assertSame( 1, $cli['exit'] );
		$cli = OpsCommand::execute(
			'integrations replay',
			array( 'fake-webhook' ),
			array(
				'since'  => $since,
				'reason' => self::REASON,
				'types'  => 'grant.*',
				'yes'    => '',
				'format' => 'json',
			),
			Actor::cli()
		);
		self::assertSame( 0, $cli['exit'] );
		$json = json_decode( $cli['lines'][0], true );
		self::assertSame( 0, $json['created'] + $json['reset'] );
	}

	/**
	 * EVC-005 (CT-09, IA-07, INT-043, R0-32 V4): disabled partners – operator
	 * opt-out, partner plugin deactivated and reactivated, pause.
	 *
	 * @group EVC-005
	 * @group CT-09
	 */
	public function test_EVC_005_disabled_partners(): void {
		$fake    = new FakeConnector();
		$client  = $this->connect( $fake );
		$admin   = Actor::user( $this->admin );
		$since   = gmdate( 'Y-m-d', time() - DAY_IN_SECONDS );
		$user    = (int) self::factory()->user->create();
		$cmd     = fn( string $key ): array => array(
			'command'         => 'grant.create',
			'schema_version'  => '1.0',
			'idempotency_key' => $key,
			'payload'         => array(
				'source_type'      => 'fake',
				'source_reference' => 'order:' . $key,
				'user_id'          => $user,
				'course_id'        => $this->course,
			),
		);
		self::assertSame( 'created', $client->command( $cmd( 'evc-005-a' ) )['code'] );
		$pending = self::deliveries( 'connector:fake-shop', 'pending' );
		self::assertGreaterThan( 0, $pending );

		// Operator opt-out: open deliveries end skipped/disabled, grants stay, nothing is exchanged.
		ConnectorRegistry::instance()->disable( Actor::cli(), 'fake-shop', 'Partner contract ended' );
		self::dispatch();
		self::assertSame( array(), $fake->received );
		self::assertSame( $pending, (int) Database::current()->scalar( Database::current()->prepare( 'SELECT COUNT(*) FROM `' . Database::current()->table( 'ccap_outbox_delivery' ) . "` WHERE subscriber_id = %s AND status = 'skipped' AND skip_reason = 'disabled'", 'connector:fake-shop' ) ) );
		self::assertSame( 'active', (string) Database::current()->scalar( 'SELECT status FROM `' . Database::current()->table( 'ccap_grant' ) . "` WHERE source_type = 'fake' LIMIT 1" ) );
		$refused = $client->command( $cmd( 'evc-005-b' ) );
		self::assertSame( 'ccap_feature_unavailable', $refused->get_error_code() );
		self::assertSame( 'not_enabled', $refused->get_error_data()['reason'] );
		self::assertInstanceOf( \WP_Error::class, $client->query( 'grants', array( 'source_reference' => 'order:evc-005-a' ) ) );
		$this->grant();
		self::assertSame( 0, self::deliveries( 'connector:fake-shop', 'pending' ), 'no new delivery rows while disabled' );
		foreach ( array( 'replay', 'retry', 'pause' ) as $action ) {
			try {
				match ( $action ) {
					'replay' => ConnectorRecovery::current()->replay( $admin, 'fake-shop', $since, array(), false, self::REASON ),
					'retry'  => ConnectorRecovery::current()->retry( $admin, 'fake-shop' ),
					default  => ConnectorRecovery::current()->pause( $admin, 'fake-shop', 'Partner maintenance window' ),
				};
				self::fail( $action . ' while disabled' );
			} catch ( CourseException $e ) {
				self::assertSame( 'ccap_integration_state_invalid', $e->error_code, $action );
			}
		}
		self::assertSame( 'active_compatible', ConnectorRegistry::instance()->status( 'fake-shop' )['state'] );

		// Re-enable, then the partner plugin is deactivated: no exchange, opt-in kept.
		ConnectorRegistry::instance()->enable( Actor::cli(), 'fake-shop' );
		$fake->partner = 'installed';
		ConnectorRegistry::instance()->sync_all();
		$status = ConnectorRegistry::instance()->status( 'fake-shop' );
		self::assertSame( array( 'inactive', 'plugin_inactive' ), array( $status['state'], $status['state_reason'] ) );
		self::assertTrue( $status['opt_in']['enabled'] );
		$this->grant();
		self::assertSame( 0, self::deliveries( 'connector:fake-shop', 'pending' ) );
		self::assertSame( 'partner_inactive', $client->command( $cmd( 'evc-005-c' ) )->get_error_data()['reason'] );
		$fake->partner = 'missing';
		ConnectorRegistry::instance()->sync_all();
		self::assertSame( 'not_installed', ConnectorRegistry::instance()->status( 'fake-shop' )['state'] );

		// Back: connected without a new opt-in; missed events can be replayed (backfill).
		$fake->partner = 'active';
		ConnectorRegistry::instance()->sync_all();
		self::assertSame( 'connected', ConnectorRegistry::instance()->status( 'fake-shop' )['state'] );
		$replay = ConnectorRecovery::current()->replay( $admin, 'fake-shop', $since, array( 'grant.*' ), false, self::REASON );
		self::assertGreaterThan( 0, $replay['created'] + $replay['reset'] );
		self::dispatch();
		self::assertNotEmpty( $fake->received );
		$ids = array_column( $fake->received, 'event_id' );
		self::assertSame( count( $ids ), count( array_unique( $ids ) ), 'each event once' );

		// Pause: deliveries stay pending; resume delivers.
		ConnectorRecovery::current()->pause( $admin, 'fake-shop', 'Partner maintenance window' );
		$count = count( $fake->received );
		$this->grant();
		self::dispatch();
		self::assertCount( $count, $fake->received );
		self::assertGreaterThan( 0, self::deliveries( 'connector:fake-shop', 'pending' ) );
		ConnectorRecovery::current()->resume( $admin, 'fake-shop' );
		self::dispatch();
		self::assertGreaterThan( $count, count( $fake->received ) );
	}

	/**
	 * EVC-006 (CT-11, R0-19 §5.7, E-583): the delivery context carries what
	 * the signing contract needs; signatures verify against the published
	 * vectors' rules; a repeated event ID has no second effect inbound.
	 *
	 * @group EVC-006
	 * @group CT-11
	 */
	public function test_EVC_006_webhook_signature_contract(): void {
		$hook = new FakeWebhookConnector( array( 'test-secret-current-0001-not-real', 'test-secret-previous-0000-not-real' ) );
		$this->connect( $hook );
		$this->grant();
		self::dispatch();
		self::assertCount( 2, $hook->requests );
		foreach ( $hook->requests as $request ) {
			$envelope = json_decode( $request['body'], true );
			self::assertSame( $envelope['event_id'], $request['headers']['X-CC-Event-Id'] );
			self::assertMatchesRegularExpression( '/^[1-9]\d*$/', $request['headers']['X-CC-Delivery-Id'] );
			self::assertMatchesRegularExpression( '/^t=\d+,v1=[0-9a-f]{64},v1=[0-9a-f]{64}$/', $request['headers']['X-CC-Signature'] );
			// Receiver with only the previous secret (rotation), clock within ±300 s.
			self::assertSame( 'valid', WebhookSignatureReference::verify( $request['headers']['X-CC-Signature'], $request['body'], array( 'test-secret-previous-0000-not-real' ), $hook->clock + 299 ) );
			self::assertSame( 'signature_mismatch', WebhookSignatureReference::verify( $request['headers']['X-CC-Signature'], $request['body'] . ' ', array( 'test-secret-previous-0000-not-real' ), $hook->clock ) );
			self::assertSame( 'signature_mismatch', WebhookSignatureReference::verify( $request['headers']['X-CC-Signature'], $request['body'], array( 'another-secret' ), $hook->clock ) );
			self::assertSame( 'timestamp_out_of_tolerance', WebhookSignatureReference::verify( $request['headers']['X-CC-Signature'], $request['body'], array( 'test-secret-current-0001-not-real' ), $hook->clock + 301 ) );
		}

		// Inbound half (R0-19 §5.4 Nr. 9): a partner webhook is mapped by its connector to a
		// command whose idempotency key is the partner event ID; a replay is a duplicate.
		$fake    = new FakeConnector();
		$client  = $this->connect( $fake );
		$user    = (int) self::factory()->user->create();
		$body    = (string) wp_json_encode(
			array(
				'event_id' => 'partner-evt-000123',
				'order'    => 'order:9001',
			)
		);
		$header  = WebhookSignatureReference::sign( array( 'shared-secret-not-real' ), 1795000000, $body );
		$receive = function () use ( $client, $body, $header, $user ) {
			if ( 'valid' !== WebhookSignatureReference::verify( $header, $body, array( 'shared-secret-not-real' ), 1795000010 ) ) {
				return 401;
			}
			$data = json_decode( $body, true );
			return $client->command(
				array(
					'command'         => 'grant.create',
					'schema_version'  => '1.0',
					'idempotency_key' => (string) $data['event_id'],
					'payload'         => array(
						'source_type'      => 'fake',
						'source_reference' => (string) $data['order'],
						'user_id'          => $user,
						'course_id'        => $this->course,
					),
				)
			);
		};
		$first   = $receive();
		$second  = $receive();
		self::assertSame( 'created', $first['code'] );
		self::assertSame( 'duplicate', $second['code'] );
		self::assertTrue( $second['replayed'] );
		self::assertSame( 1, (int) Database::current()->scalar( 'SELECT COUNT(*) FROM `' . Database::current()->table( 'ccap_grant' ) . "` WHERE source_type = 'fake' AND source_id = 'order:9001'" ) );
	}

	/**
	 * Version handshake matrix for the running contract version.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	public static function handshake_matrix(): array {
		return array(
			'open range'                => array( '>=0.1 <2.0', 'active', 'active_compatible', 'not_enabled' ),
			'caret minor'               => array( '^0.1', 'active', 'active_compatible', 'not_enabled' ),
			'tilde patch'               => array( '~0.1.0', 'active', 'active_compatible', 'not_enabled' ),
			'exact'                     => array( '=0.1.0', 'active', 'active_compatible', 'not_enabled' ),
			'only next major'           => array( '>=1.0 <2.0', 'active', 'active_incompatible', 'connector_contract_mismatch' ),
			'caret next minor'          => array( '^0.2', 'active', 'active_incompatible', 'connector_contract_mismatch' ),
			'too old upper bound'       => array( '<0.1', 'active', 'active_incompatible', 'connector_contract_mismatch' ),
			'garbage range'             => array( 'latest', 'active', 'active_incompatible', 'connector_contract_mismatch' ),
			'empty range'               => array( '', 'active', 'active_incompatible', 'connector_contract_mismatch' ),
			'partner inactive'          => array( '>=0.1 <2.0', 'installed', 'inactive', 'plugin_inactive' ),
			'partner missing'           => array( '>=0.1 <2.0', 'missing', 'not_installed', 'not_found' ),
			'incompatible and inactive' => array( '>=1.0', 'installed', 'inactive', 'plugin_inactive' ),
		);
	}

	/**
	 * EVC-007 (CT-08, R0-19 §1.6): version handshake matrix – state, opt-in,
	 * commands and deliveries; an incompatible connector is never called.
	 *
	 * @dataProvider handshake_matrix
	 * @group EVC-007
	 * @group CT-08
	 *
	 * @param string $range   Contract range of the connector.
	 * @param string $partner Partner detection.
	 * @param string $state   Expected state.
	 * @param string $reason  Expected reason.
	 */
	public function test_EVC_007_version_handshake_matrix( string $range, string $partner, string $state, string $reason ): void {
		self::assertSame( '0.1.0', ConnectorRegistry::contract_version(), 'matrix written for contract 0.1.0' );
		$fake   = new FakeConnector( 'matrix-shop', $range, $partner );
		$client = $this->connect( $fake, false );
		$status = ConnectorRegistry::instance()->status( 'matrix-shop' );
		self::assertSame( array( $state, $reason ), array( $status['state'], $status['state_reason'] ) );
		self::assertSame( 'active_incompatible' === $state ? 'incompatible_contract' : null, $status['error_class'] );
		$compatible = 'active_compatible' === $state;
		try {
			ConnectorRegistry::instance()->enable( Actor::cli(), 'matrix-shop' );
			self::assertTrue( $compatible, 'only a compatible connector can be enabled' );
		} catch ( CourseException $e ) {
			self::assertFalse( $compatible );
			self::assertSame( 'ccap_incompatible_contract', $e->error_code );
		}
		$user   = (int) self::factory()->user->create();
		$result = $client->command(
			array(
				'command'         => 'grant.create',
				'schema_version'  => '1.0',
				'idempotency_key' => 'evc-007-' . md5( $range . $partner ),
				'payload'         => array(
					'source_type'      => 'fake',
					'source_reference' => 'order:matrix',
					'user_id'          => $user,
					'course_id'        => $this->course,
				),
			)
		);
		$this->grant();
		self::dispatch();
		if ( $compatible ) {
			self::assertSame( 'created', $result['code'] );
			self::assertNotEmpty( $fake->received );
			self::assertSame( 'connected', ConnectorRegistry::instance()->status( 'matrix-shop' )['state'] );
		} else {
			self::assertInstanceOf( \WP_Error::class, $result );
			self::assertSame( 'active_incompatible' === $state ? 'ccap_incompatible_contract' : 'ccap_feature_unavailable', $result->get_error_code() );
			self::assertSame( array(), $fake->received, 'never called' );
			self::assertSame( 0, self::deliveries( 'connector:matrix-shop' ) );
		}
		self::assertTrue( ( new Api() )->supports( 'connectors.v1' ) );
		self::assertFalse( ( new Api() )->supports( 'events.v1' ), 'public event hooks and pull API stay Pro (E-38, E-580)' );
	}

	/**
	 * EVC-008 (E-583): the delivery context is stable and marks redeliveries.
	 *
	 * @group EVC-008
	 */
	public function test_EVC_008_delivery_context(): void {
		$web = new FakeWebhookConnector();
		$this->connect( $web );
		$this->grant();
		$db = Database::current();
		// Capture the context through the registry handler directly.
		$handler = ConnectorRegistry::instance()->outbox_handlers()['connector:fake-webhook'];
		$row     = (array) $db->row( $db->prepare( 'SELECT d.id, d.event_uuid, e.payload FROM `' . $db->table( 'ccap_outbox_delivery' ) . '` d JOIN `' . $db->table( 'ccap_outbox_event' ) . '` e ON e.event_uuid = d.event_uuid WHERE d.subscriber_id = %s ORDER BY d.id LIMIT 1', 'connector:fake-webhook' ) );
		$context = new \CourseCaptain\Connector\DeliveryContext( (int) $row['id'], (string) $row['event_uuid'], 'connector:fake-webhook', 2, 1 );
		self::assertTrue( $context->is_redelivery() );
		$handler( json_decode( (string) $row['payload'], true ), $context );
		self::assertSame( (string) $row['id'], $web->requests[0]['headers']['X-CC-Delivery-Id'] );
		self::dispatch();
		$ids = array_column( array_column( $web->requests, 'headers' ), 'X-CC-Delivery-Id' );
		self::assertContains( (string) $row['id'], array_slice( $ids, 1 ), 'the dispatcher passes the same delivery ID' );
		self::assertNotContains( '0', $ids, 'the dispatcher always passes a context' );
	}
}
