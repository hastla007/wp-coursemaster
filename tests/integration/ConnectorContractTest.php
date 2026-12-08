<?php
/**
 * R3-01: public connector contract (registry, version handshake, partner
 * detection, versioned commands with idempotency keys, out-of-order,
 * outbound events through the outbox, queries, correlation IDs,
 * diagnostics, error isolation, schema 1.1.0 → 1.2.0).
 *
 * Test catalogue CONN-001…CONN-016, documented in docs/r3/R3-01-nachweis.md.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Access\GrantService;
use CourseCaptain\Connector\CommandProcessor;
use CourseCaptain\Connector\ConnectorClient;
use CourseCaptain\Connector\ConnectorRegistry;
use CourseCaptain\Contract\Api;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Event\Outbox;
use CourseCaptain\Event\OutboxDispatcher;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Ops\Diagnostics;
use CourseCaptain\Ops\HealthChecks;
use CourseCaptain\Ops\IntegrationStatus;
use CourseCaptain\Ops\OpsCommand;
use CourseCaptain\Ops\OpsScreen;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Storage\Database;
use CourseCaptain\Storage\MigrationTrigger;
use CourseCaptain\Storage\Migrator;
use CourseCaptain\Storage\Schema;
use CourseCaptain\Tests\Support\FakeConnector;
use WP_Error;

/**
 * Real tables; the connector is a test double (`FakeConnector`, source type `fake`).
 *
 * @group R3-01
 * @group connectors
 */
final class ConnectorContractTest extends SchemaTestCase {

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
		$this->admin   = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->learner = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->course  = (int) wp_insert_post(
			array(
				'post_type'   => 'ccap_course',
				'post_status' => 'publish',
				'post_title'  => 'Connector course',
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
		remove_all_actions( 'course_captain_connector_status_changed' );
		parent::tear_down();
	}

	/**
	 * Register a connector and return its client.
	 *
	 * @param FakeConnector $connector Connector.
	 * @param bool          $enable    Operator opt-in.
	 * @return ConnectorClient
	 */
	private function connect( FakeConnector $connector, bool $enable = true ): ConnectorClient {
		$client = ConnectorRegistry::instance()->register( $connector );
		self::assertInstanceOf( ConnectorClient::class, $client );
		if ( $enable ) {
			ConnectorRegistry::instance()->enable( Actor::cli(), $connector->id );
		}
		return $client;
	}

	/**
	 * Command envelope.
	 *
	 * @param string               $command Command.
	 * @param string               $key     Idempotency key.
	 * @param array<string, mixed> $payload Payload additions.
	 * @param array<string, mixed> $extra   Envelope additions.
	 * @return array<string, mixed>
	 */
	private function cmd( string $command, string $key, array $payload = array(), array $extra = array() ): array {
		return $extra + array(
			'command'         => $command,
			'schema_version'  => '1.0',
			'idempotency_key' => $key,
			'payload'         => $payload + array(
				'source_type'      => 'fake',
				'source_reference' => 'order:100',
				'user_id'          => $this->learner,
				'course_id'        => $this->course,
			),
		);
	}

	/**
	 * Count rows of a table with an optional condition.
	 *
	 * @param string $table Table.
	 * @param string $where Prepared condition.
	 * @return int
	 */
	private static function rows_in( string $table, string $where = '1=1' ): int {
		$db = Database::current();
		return (int) $db->scalar( 'SELECT COUNT(*) FROM `' . $db->table( $table ) . '` WHERE ' . $where );
	}

	/**
	 * Grant rows of the fake source.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function grants(): array {
		$db = Database::current();
		return array_values( $db->rows( 'SELECT * FROM `' . $db->table( 'ccap_grant' ) . "` WHERE source_type = 'fake' ORDER BY id" ) );
	}

	/**
	 * CONN-001 (schema/version handshake): a compatible connector registers
	 * through `course_captain_register_connectors_v1`, is detected and
	 * stays `active_compatible/not_enabled` until the operator enables it;
	 * the contract feature is announced; invalid and duplicate registrations
	 * are rejected without exception.
	 *
	 * @group CONN-001
	 * @group CT-08
	 */
	public function test_CONN_001_registration_and_handshake(): void {
		self::assertTrue( ( new Api() )->supports( 'connectors.v1' ) );
		self::assertFalse( ( new Api() )->supports( 'events.v1' ), 'public event hooks stay unsupported (E-38)' );
		$fake    = new FakeConnector();
		$clients = array();
		add_action(
			'course_captain_register_connectors_v1',
			static function ( ConnectorRegistry $registry ) use ( $fake, &$clients ): void {
				$clients[] = $registry->register( $fake );
				$clients[] = $registry->register( new FakeConnector() );
				$clients[] = $registry->register( new FakeConnector( 'Bad ID!' ) );
				$clients[] = $registry->register( new FakeConnector( 'odd-caps', '>=0.1', 'active', array( 'recipient_resolver' ) ) );
			}
		);
		ConnectorRegistry::instance()->boot();
		ConnectorRegistry::instance()->boot();
		self::assertCount( 4, $clients, 'the action fires once' );
		self::assertInstanceOf( ConnectorClient::class, $clients[0] );
		self::assertSame( 'fake-shop', $clients[0]->connector_id() );
		foreach ( array(
			1 => 'duplicate_id',
			2 => 'invalid_id',
			3 => 'invalid_capabilities',
		) as $i => $reason ) {
			self::assertInstanceOf( WP_Error::class, $clients[ $i ] );
			self::assertSame( 'ccap_validation_failed', $clients[ $i ]->get_error_code() );
			self::assertSame( $reason, $clients[ $i ]->get_error_data()['reason'] );
		}
		self::assertSame( array( 'duplicate_id', 'invalid_id', 'invalid_capabilities' ), array_column( ConnectorRegistry::instance()->rejected(), 'error_class' ) );

		$status = ConnectorRegistry::instance()->status( 'fake-shop' );
		self::assertSame( array( 'active_compatible', 'not_enabled' ), array( $status['state'], $status['state_reason'] ) );
		self::assertSame( '>=0.1 <2.0', $status['connector']['contract_range'] );
		self::assertSame( COURSE_CAPTAIN_CONTRACT_VERSION, $status['course']['contract_version'] );
		self::assertSame( array( 'active', '4.5.6' ), array( $status['partner']['detected'], $status['partner']['version'] ) );
		self::assertSame( array( 'grant_source', 'event_subscriber' ), $status['connector']['capabilities'] );
		self::assertSame( '1.0', $status['schema_version'] );
		self::assertFalse( $status['opt_in']['enabled'] );

		$enabled = ConnectorRegistry::instance()->enable( Actor::user( $this->admin ), 'fake-shop' );
		self::assertSame( array( 'connected', 'ok' ), array( $enabled['state'], $enabled['state_reason'] ) );
		self::assertSame( 'administrator', $enabled['opt_in']['enabled_by_role'] );
		self::assertSame( 1, self::rows_in( 'ccap_audit_log', "action = 'integration.enabled'" ) );
	}

	/**
	 * CONN-002 (incompatible version): a connector whose contract range
	 * does not contain the core contract is `active_incompatible`, can
	 * neither be enabled nor send commands, receives no events and is
	 * never called beyond the handshake; the change is audited and fires
	 * `course_captain_connector_status_changed`. No fatal.
	 *
	 * @group CONN-002
	 * @group CT-08
	 */
	public function test_CONN_002_incompatible_contract_is_disabled_with_diagnostic(): void {
		$changes = array();
		add_action(
			'course_captain_connector_status_changed',
			static function ( string $id, string $from, string $to, ?string $error_class ) use ( &$changes ): void {
				$changes[] = array( $id, $from, $to, $error_class );
			},
			10,
			4
		);
		$fake   = new FakeConnector( 'future-shop', '>=2.0 <3.0' );
		$client = ConnectorRegistry::instance()->register( $fake );
		self::assertInstanceOf( ConnectorClient::class, $client );
		$status = ConnectorRegistry::instance()->status( 'future-shop' );
		self::assertSame( array( 'active_incompatible', 'connector_contract_mismatch', 'incompatible_contract' ), array( $status['state'], $status['state_reason'], $status['error_class'] ) );
		self::assertSame( array( array( 'future-shop', 'new', 'active_incompatible', 'incompatible_contract' ) ), $changes );
		self::assertSame( 1, self::rows_in( 'ccap_audit_log', "action = 'integration_status_changed'" ) );

		try {
			ConnectorRegistry::instance()->enable( Actor::cli(), 'future-shop' );
			self::fail( 'enable must refuse an incompatible connector' );
		} catch ( CourseException $e ) {
			self::assertSame( 'ccap_incompatible_contract', $e->error_code );
		}
		$result = $client->command( $this->cmd( 'grant.create', 'order-100-a' ) );
		self::assertInstanceOf( WP_Error::class, $result );
		self::assertSame( 'ccap_incompatible_contract', $result->get_error_code() );
		self::assertSame( 409, $result->get_error_data()['status'] );
		self::assertFalse( $result->get_error_data()['retryable'] );
		self::assertSame( array(), self::grants() );
		self::assertSame( 0, self::rows_in( 'ccap_inbox_event' ) );

		GrantService::current()->grant_manual( Actor::user( $this->admin ), $this->learner, $this->course, wp_generate_uuid4(), 'Test fixture: manual grant' );
		self::assertSame( 0, self::rows_in( 'ccap_outbox_delivery', "subscriber_id = 'connector:future-shop'" ) );
		self::assertSame( array(), $fake->received );
		self::assertSame( 'ccap_incompatible_contract', $client->query( 'contract' )->get_error_code() );

		$failure = ConnectorRegistry::instance()->status( 'future-shop' )['last_failure'];
		self::assertSame( array( 'incompatible_contract', 'ccap_incompatible_contract', 'grant.create' ), array( $failure['error_class'], $failure['error_code'], $failure['ref'] ) );
	}

	/**
	 * CONN-003 (disabled partner): partner deactivated → `inactive`, not
	 * installed → `not_installed`; commands are refused with
	 * `ccap_feature_unavailable`; disabling an enabled connector stops the
	 * exchange but keeps its grants (R0-32 V4).
	 *
	 * @group CONN-003
	 * @group CT-09
	 */
	public function test_CONN_003_disabled_partner_and_opt_out(): void {
		$fake   = new FakeConnector();
		$client = $this->connect( $fake );
		self::assertSame( 'created', $client->command( $this->cmd( 'grant.create', 'order-100-a' ) )['code'] );

		ConnectorRegistry::instance()->disable( Actor::cli(), 'fake-shop', 'Ticket 42: shop paused' );
		$refused = $client->command( $this->cmd( 'grant.revoke', 'order-100-b' ) );
		self::assertSame( array( 'ccap_feature_unavailable', 'not_enabled' ), array( $refused->get_error_code(), $refused->get_error_data()['reason'] ) );
		self::assertSame( 'active', self::grants()[0]['status'], 'disabling removes nothing' );
		self::assertSame( 'active_compatible', ConnectorRegistry::instance()->status( 'fake-shop' )['state'] );

		ConnectorRegistry::reset();
		$inactive = new FakeConnector( 'fake-shop', '>=0.1 <2.0', 'installed' );
		$client   = ConnectorRegistry::instance()->register( $inactive );
		self::assertSame( array( 'inactive', 'plugin_inactive' ), array( ConnectorRegistry::instance()->status( 'fake-shop' )['state'], ConnectorRegistry::instance()->status( 'fake-shop' )['state_reason'] ) );
		$refused = $client->command( $this->cmd( 'grant.revoke', 'order-100-c' ) );
		self::assertSame( array( 'ccap_feature_unavailable', 'partner_inactive' ), array( $refused->get_error_code(), $refused->get_error_data()['reason'] ) );
		self::assertSame( 'active', self::grants()[0]['status'] );

		ConnectorRegistry::reset();
		ConnectorRegistry::instance()->register( new FakeConnector( 'fake-shop', '>=0.1 <2.0', 'missing' ) );
		self::assertSame( 'not_installed', ConnectorRegistry::instance()->status( 'fake-shop' )['state'] );
		self::assertNotContains( 'fake-shop', array_column( IntegrationStatus::all( Actor::cli(), true ), 'provider_id' ), 'not installed is hidden by "only detected"' );
		self::assertContains( 'fake-shop', array_column( IntegrationStatus::all( Actor::cli() ), 'provider_id' ) );
	}

	/**
	 * CONN-004 (idempotent replay): `grant.create` creates one active grant
	 * and its events carry the command's correlation ID and the connector
	 * as actor; the same command again returns the stored result
	 * (`duplicate`, `replayed`) without any effect.
	 *
	 * @group CONN-004
	 * @group FIN-003
	 */
	public function test_CONN_004_idempotent_replay(): void {
		$client      = $this->connect( new FakeConnector() );
		$correlation = wp_generate_uuid4();
		$causation   = wp_generate_uuid4();
		$command     = $this->cmd(
			'grant.create',
			'order-100-line-1',
			array( 'source_line' => '1' ),
			array(
				'correlation_id' => $correlation,
				'causation_id'   => $causation,
			)
		);
		$first       = $client->command( $command );
		self::assertIsArray( $first, $first instanceof WP_Error ? $first->get_error_message() : '' );
		self::assertSame( array( true, 'created', false, $correlation ), array( $first['success'], $first['code'], $first['replayed'], $first['correlation_id'] ) );
		self::assertCount( 1, $first['grant_uids'] );
		$grants = self::grants();
		self::assertCount( 1, $grants );
		self::assertSame( array( 'active', $first['grant_uids'][0] ), array( $grants[0]['status'], $grants[0]['uid'] ) );
		$events = self::rows_in( 'ccap_outbox_event' );
		self::assertGreaterThan( 0, $events );
		$db       = Database::current();
		$envelope = json_decode( (string) $db->scalar( 'SELECT payload FROM `' . $db->table( 'ccap_outbox_event' ) . "` WHERE event_type = 'grant.created' ORDER BY id DESC LIMIT 1" ), true );
		self::assertSame( array( $correlation, $causation, 'connector', 'connector:fake-shop' ), array( $envelope['correlation_id'], $envelope['causation_id'], $envelope['actor_type'], $envelope['actor_ref'] ) );
		self::assertSame( $correlation, $db->scalar( 'SELECT correlation_id FROM `' . $db->table( 'ccap_grant_event' ) . '` WHERE grant_id = ' . (int) $grants[0]['id'] . ' ORDER BY id LIMIT 1' ) );

		$again = $client->command( $command );
		self::assertSame( array( true, 'duplicate', 'created', true ), array( $again['success'], $again['code'], $again['original_code'], $again['replayed'] ) );
		self::assertSame( $first['grant_uids'], $again['grant_uids'] );
		self::assertCount( 1, self::grants() );
		self::assertSame( $events, self::rows_in( 'ccap_outbox_event' ), 'a replay writes no event' );
		self::assertSame( 1, self::rows_in( 'ccap_inbox_event' ) );
		$inbox = $db->row( 'SELECT * FROM `' . $db->table( 'ccap_inbox_event' ) . '`' );
		self::assertSame( array( 'processed', 'grant.create', 'fake:order:100', '1.0' ), array( $inbox['status'], $inbox['event_type'], $inbox['object_ref'], $inbox['contract_version'] ) );
		self::assertSame( array( 'command', 'object_ref' ), array_keys( (array) json_decode( (string) $inbox['payload'], true ) ), 'no personal data in the inbox' );
		$state = ConnectorRegistry::instance()->status( 'fake-shop' );
		self::assertSame( array( 'inbound', 'grant.create:order-100-line-1', $correlation ), array( $state['last_success']['kind'], $state['last_success']['ref'], $state['last_success']['correlation_id'] ) );
	}

	/**
	 * CONN-005 (duplicate command): the same key with other content is
	 * `ccap_idempotency_conflict`; a new key for the same source line is
	 * deduplicated by the grant source key (`duplicate`); a permanently
	 * rejected command is replayed as the same error; envelope validation.
	 *
	 * @group CONN-005
	 * @group CT-04
	 */
	public function test_CONN_005_duplicate_and_invalid_commands(): void {
		$client = $this->connect( new FakeConnector() );
		self::assertSame( 'created', $client->command( $this->cmd( 'grant.create', 'order-100-a' ) )['code'] );

		$conflict = $client->command( $this->cmd( 'grant.create', 'order-100-a', array( 'course_id' => $this->course + 999 ) ) );
		self::assertSame( array( 'ccap_idempotency_conflict', 409 ), array( $conflict->get_error_code(), $conflict->get_error_data()['status'] ) );
		$second = $client->command( $this->cmd( 'grant.create', 'order-100-b' ) );
		self::assertSame( array( 'duplicate', false ), array( $second['code'], $second['replayed'] ), 'natural dedupe over the grant source key' );
		self::assertCount( 1, self::grants() );

		$other = (int) self::factory()->user->create();
		$taken = $client->command( $this->cmd( 'grant.create', 'order-100-c', array( 'user_id' => $other ) ) );
		self::assertSame( 'ccap_idempotency_conflict', $taken->get_error_code(), 'source key of another learner' );
		$replay = $client->command( $this->cmd( 'grant.create', 'order-100-c', array( 'user_id' => $other ) ) );
		self::assertSame( array( 'ccap_idempotency_conflict', true, 409 ), array( $replay->get_error_code(), $replay->get_error_data()['replayed'], $replay->get_error_data()['status'] ) );

		$cases = array(
			'unknown command'     => array( array( 'command' => 'grant.delete' ), 'ccap_validation_failed' ),
			'schema major 2'      => array( array( 'schema_version' => '2.0' ), 'ccap_incompatible_contract' ),
			'missing schema'      => array( array( 'schema_version' => null ), 'ccap_validation_failed' ),
			'short key'           => array( array( 'idempotency_key' => 'abc' ), 'ccap_validation_failed' ),
			'bad correlation'     => array( array( 'correlation_id' => 'not-a-uuid' ), 'ccap_validation_failed' ),
			'negative version'    => array( array( 'object_version' => -1 ), 'ccap_validation_failed' ),
			'missing reference'   => array( array( 'payload' => array( 'source_type' => 'fake' ) ), 'ccap_validation_failed' ),
			'foreign source type' => array(
				array(
					'payload' => array(
						'source_type'      => 'manual',
						'source_reference' => 'x',
					),
				),
				'ccap_source_not_allowed',
			),
			'other source type'   => array(
				array(
					'payload' => array(
						'source_type'      => 'woo_order',
						'source_reference' => 'x',
					),
				),
				'ccap_source_not_allowed',
			),
		);
		foreach ( $cases as $label => [ $override, $code ] ) {
			$command = array_merge( $this->cmd( 'grant.create', 'order-100-z' ), $override );
			$result  = $client->command( array_filter( $command, static fn( $v ): bool => null !== $v ) );
			self::assertInstanceOf( WP_Error::class, $result, $label );
			self::assertSame( $code, $result->get_error_code(), $label );
		}
		self::assertSame( 0, self::rows_in( 'ccap_inbox_event', "event_id = 'order-100-z'" ), 'invalid commands leave no inbox row' );
		$unknown = $client->command(
			$this->cmd(
				'grant.create',
				'order-100-d',
				array(
					'course_id'  => 0,
					'course_uid' => wp_generate_uuid4(),
				)
			)
		);
		self::assertSame( array( 'ccap_not_found', false ), array( $unknown->get_error_code(), $unknown->get_error_data()['retryable'] ) );
	}

	/**
	 * CONN-006 (out-of-order): commands carry the source revision as
	 * `object_version`; a late, older command is acknowledged as `stale`
	 * and changes nothing; suspend/resume/revoke act only on this source.
	 *
	 * @group CONN-006
	 * @group FIN-041
	 */
	public function test_CONN_006_out_of_order_commands(): void {
		$client = $this->connect( new FakeConnector() );
		self::assertSame( 'created', $client->command( $this->cmd( 'grant.create', 'order-100-v1', array(), array( 'object_version' => 1 ) ) )['code'] );
		self::assertSame( 'updated', $client->command( $this->cmd( 'grant.suspend', 'order-100-v2', array(), array( 'object_version' => 2 ) ) )['code'] );
		self::assertSame( 'suspended', self::grants()[0]['status'] );
		self::assertSame( 'updated', $client->command( $this->cmd( 'grant.resume', 'order-100-v3', array(), array( 'object_version' => 3 ) ) )['code'] );
		self::assertSame( 'updated', $client->command( $this->cmd( 'grant.revoke', 'order-100-v5', array( 'reason_code' => 'order_refunded' ), array( 'object_version' => 5 ) ) )['code'] );
		self::assertSame( 'revoked', self::grants()[0]['status'] );

		$late = $client->command( $this->cmd( 'grant.resume', 'order-100-v4', array(), array( 'object_version' => 4 ) ) );
		self::assertSame( array( 'stale', 5 ), array( $late['code'], $late['newest_version'] ) );
		self::assertSame( 'revoked', self::grants()[0]['status'], 'a late resume never revives a revoked grant' );
		self::assertSame( 'unchanged', $client->command( $this->cmd( 'grant.resume', 'order-100-v6', array(), array( 'object_version' => 6 ) ) )['code'], 'revoked → active never (E-29)' );
		self::assertSame( 'ccap_not_found', $client->command( $this->cmd( 'grant.suspend', 'order-999-v1', array( 'source_reference' => 'order:999' ) ) )->get_error_code() );

		// Pull path: snapshot revisions of the source are ordered by the reconciler.
		$fake = new FakeConnector( 'sync-shop' );
		$sync = $this->connect( $fake );
		$line = array(
			'line'    => '1',
			'targets' => array( array( 'course_id' => $this->course ) ),
		);
		$fake->source->put(
			array(
				'reference' => 'order:200',
				'status'    => 'paid',
				'revision'  => 2,
				'user_id'   => $this->learner,
				'lines'     => array( $line ),
			)
		);
		$first = $sync->command( $this->cmd( 'source.sync', 'sync-200-r2', array( 'source_reference' => 'order:200' ) ) );
		self::assertSame( array( 'updated', 1 ), array( $first['code'], $first['created'] ) );
		$fake->source->put(
			array(
				'reference' => 'order:200',
				'status'    => 'refunded',
				'revision'  => 1,
				'user_id'   => $this->learner,
				'lines'     => array( $line ),
			)
		);
		self::assertSame( 'stale', $sync->command( $this->cmd( 'source.sync', 'sync-200-r1', array( 'source_reference' => 'order:200' ) ) )['code'] );
		$db = Database::current();
		self::assertSame( 'active', $db->scalar( 'SELECT status FROM `' . $db->table( 'ccap_grant' ) . "` WHERE source_id = 'order:200'" ) );
	}

	/**
	 * CONN-007 (error isolation): a connector that throws in any method
	 * never breaks a core flow: registration, detection, event
	 * subscription and delivery, snapshot reads; grants keep working and
	 * other subscribers are delivered.
	 *
	 * @group CONN-007
	 * @group GM-156
	 */
	public function test_CONN_007_throwing_connector_is_isolated(): void {
		$broken_id         = new FakeConnector( 'broken-id' );
		$broken_id->throws = array( 'id' );
		$rejected          = ConnectorRegistry::instance()->register( $broken_id );
		self::assertInstanceOf( WP_Error::class, $rejected );
		self::assertSame( 'invalid', ConnectorRegistry::instance()->rejected()[0]['id'] );

		$detect         = new FakeConnector( 'broken-detect' );
		$detect->throws = array( 'detect_partner' );
		$client         = ConnectorRegistry::instance()->register( $detect );
		$status         = ConnectorRegistry::instance()->status( 'broken-detect' );
		self::assertSame( array( 'failed', 'health_check_failed' ), array( $status['state'], $status['state_reason'] ) );
		self::assertSame( array( 'internal', 'detect_partner' ), array( $status['last_failure']['error_class'], $status['last_failure']['ref'] ) );
		self::assertSame( 'ccap_feature_unavailable', $client->command( $this->cmd( 'grant.create', 'order-100-a' ) )->get_error_code() );

		$subscriber = new FakeConnector( 'flaky-shop' );
		$this->connect( $subscriber );
		$subscriber->throws = array( 'subscribed_events' );
		ConnectorRegistry::instance()->sync_all();
		GrantService::current()->grant_manual( Actor::user( $this->admin ), $this->learner, $this->course, wp_generate_uuid4(), 'Test fixture: manual grant' );
		self::assertSame( 0, self::rows_in( 'ccap_outbox_delivery', "subscriber_id = 'connector:flaky-shop'" ), 'a throwing subscription only drops this subscriber' );
		self::assertGreaterThan( 0, self::rows_in( 'ccap_outbox_delivery', "subscriber_id = 'cache'" ) );

		$subscriber->throws = array( 'handle' );
		$other              = (int) self::factory()->user->create();
		GrantService::current()->grant_manual( Actor::user( $this->admin ), $other, $this->course, wp_generate_uuid4(), 'Test fixture: manual grant' );
		$stats = OutboxDispatcher::current()->dispatch();
		self::assertGreaterThan( 0, $stats['retried'] );
		self::assertGreaterThan( 0, $stats['delivered'], 'internal subscribers are still delivered' );
		self::assertSame( 0, self::rows_in( 'ccap_outbox_delivery', "subscriber_id = 'cache' AND status <> 'delivered'" ) );
		$flaky = ConnectorRegistry::instance()->status( 'flaky-shop' );
		self::assertSame( array( 'degraded', 'retries_pending' ), array( $flaky['state'], $flaky['state_reason'] ) );
		self::assertSame( 'partner_error', $flaky['last_failure']['error_class'] );
		self::assertStringNotContainsString( 'secret@example.org', (string) wp_json_encode( $flaky ), 'exception texts are never stored' );

		$down         = new FakeConnector( 'down-shop' );
		$down->throws = array( 'snapshot' );
		$sync         = $this->connect( $down );
		$failed       = $sync->command( $this->cmd( 'source.sync', 'sync-300-a', array( 'source_reference' => 'order:300' ) ) );
		self::assertSame( array( 'ccap_temporarily_unavailable', 'partner_error', true ), array( $failed->get_error_code(), $failed->get_error_data()['error_class'], $failed->get_error_data()['retryable'] ) );
		self::assertSame( 'failed', Database::current()->scalar( 'SELECT status FROM `' . Database::current()->table( 'ccap_inbox_event' ) . "` WHERE event_id = 'sync-300-a'" ) );
		$down->throws = array();
		$down->source->put(
			array(
				'reference' => 'order:300',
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
		$retry = $sync->command( $this->cmd( 'source.sync', 'sync-300-a', array( 'source_reference' => 'order:300' ) ) );
		self::assertSame( array( 'updated', false ), array( $retry['code'], $retry['replayed'] ), 'a retryable failure runs again with the same key' );
		self::assertSame( '2', Database::current()->scalar( 'SELECT attempts FROM `' . Database::current()->table( 'ccap_inbox_event' ) . "` WHERE event_id = 'sync-300-a'" ) );

		$health         = new FakeConnector( 'sick-shop' );
		$health->throws = array( 'health_check' );
		$this->connect( $health );
		self::assertSame( array( false, 'internal' ), array_values( ConnectorRegistry::instance()->test( Actor::cli(), 'sick-shop' ) ) );
	}

	/**
	 * CONN-008 (outbound versioned events): an enabled event subscriber gets
	 * the grant events of the outbox (envelope v1, at least once); events
	 * with personal classes beyond the access state need the operator
	 * release (E-120); a subscription to another schema major gets nothing;
	 * a disabled connector's open deliveries are skipped.
	 *
	 * @group CONN-008
	 * @group CT-07
	 */
	public function test_CONN_008_outbound_events_through_the_outbox(): void {
		$fake = new FakeConnector();
		$this->connect( $fake );
		$v2 = new FakeConnector( 'v2-shop', '>=0.1 <2.0', 'active', array( 'event_subscriber' ), array( 'grant.*' => '2' ) );
		$this->connect( $v2 );
		GrantService::current()->grant_manual( Actor::user( $this->admin ), $this->learner, $this->course, wp_generate_uuid4(), 'Test fixture: manual grant' );
		self::assertGreaterThan( 0, self::rows_in( 'ccap_outbox_delivery', "subscriber_id = 'connector:fake-shop'" ) );
		self::assertSame( 0, self::rows_in( 'ccap_outbox_delivery', "subscriber_id = 'connector:v2-shop'" ) );
		OutboxDispatcher::current()->dispatch();
		self::assertNotEmpty( $fake->received );
		$envelope = $fake->received[0];
		self::assertSame( array( '1.1', 'course-captain', COURSE_CAPTAIN_CONTRACT_VERSION ), array( $envelope['schema_version'], $envelope['source_plugin'], $envelope['contract_version'] ) );
		self::assertStringStartsWith( 'grant.', (string) $envelope['event_type'] );
		self::assertSame( 'user:' . $this->learner, $envelope['user_ref'] );
		self::assertSame( 'delivery', ConnectorRegistry::instance()->status( 'fake-shop' )['last_success']['kind'] );

		$db           = Database::current();
		$fake->events = array( 'course.*' => '1' );
		ConnectorRegistry::reset();
		ConnectorRegistry::instance()->register( $fake );
		self::assertNotContains( 'connector:fake-shop', Outbox::subscribers_for( 'course.completed', array( 'personal_ref', 'learning_progress' ) ), 'learning progress needs the release' );
		ConnectorRegistry::instance()->enable( Actor::cli(), 'fake-shop', array( 'learning_progress' ) );
		self::assertContains( 'connector:fake-shop', Outbox::subscribers_for( 'course.completed', array( 'personal_ref', 'learning_progress' ) ) );
		self::assertNotContains( 'connector:fake-shop', Outbox::subscribers_for( 'exam.passed', array( 'personal_ref', 'assessment_result' ) ) );
		self::assertSame( 'IK-2', ConnectorRegistry::instance()->status( 'fake-shop' )['privacy']['class'] );

		// Pending delivery, then opt-out: the delivery is skipped, not lost silently.
		$fake->events = array( 'grant.*' => '1' );
		ConnectorRegistry::reset();
		ConnectorRegistry::instance()->register( $fake );
		$other = (int) self::factory()->user->create();
		GrantService::current()->grant_manual( Actor::user( $this->admin ), $other, $this->course, wp_generate_uuid4(), 'Test fixture: manual grant' );
		ConnectorRegistry::instance()->disable( Actor::cli(), 'fake-shop' );
		OutboxDispatcher::current()->dispatch();
		self::assertGreaterThan( 0, (int) $db->scalar( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_outbox_delivery' ) . "` WHERE subscriber_id = 'connector:fake-shop' AND status = 'skipped' AND skip_reason = 'disabled'" ) );

		// Permanent rejection by the subscriber: `failed` at once.
		ConnectorRegistry::instance()->enable( Actor::cli(), 'fake-shop' );
		$fake->permanent = true;
		GrantService::current()->grant_manual( Actor::user( $this->admin ), (int) self::factory()->user->create(), $this->course, wp_generate_uuid4(), 'Test fixture: manual grant' );
		self::assertGreaterThan( 0, OutboxDispatcher::current()->dispatch()['failed'] );
		self::assertSame( 'validation', ConnectorRegistry::instance()->status( 'fake-shop' )['last_failure']['error_class'] );
	}

	/**
	 * CONN-009 (read queries): contract, own grants of a source reference,
	 * state of an own command; never another source or another connector.
	 *
	 * @group CONN-009
	 */
	public function test_CONN_009_queries(): void {
		$client = $this->connect( new FakeConnector() );
		$client->command( $this->cmd( 'grant.create', 'order-100-a' ) );
		$contract = $client->query( 'contract' );
		self::assertSame( array( '1.0', COURSE_CAPTAIN_CONTRACT_VERSION, '1.0' ), array( $contract['schema_version'], $contract['contract_version'], $contract['command_schema'] ) );
		self::assertSame( CommandProcessor::COMMANDS, $contract['commands'] );

		$grants = $client->query( 'grants', array( 'source_reference' => 'order:100' ) );
		self::assertSame( 'fake', $grants['source_type'] );
		self::assertCount( 1, $grants['grants'] );
		self::assertSame( array( 'active', 'user:' . $this->learner, $this->course ), array( $grants['grants'][0]['status'], $grants['grants'][0]['user_ref'], $grants['grants'][0]['course_id'] ) );
		$db = Database::current();
		$db->insert(
			'ccap_grant',
			array(
				'uid'         => $db->uuid(),
				'user_id'     => $this->learner,
				'course_id'   => $this->course,
				'status'      => 'active',
				'source_type' => 'other_shop',
				'source_id'   => 'order:100',
				'created_at'  => $db->now(),
				'updated_at'  => $db->now(),
			)
		);
		self::assertCount( 1, $client->query( 'grants', array( 'source_reference' => 'order:100' ) )['grants'], 'only the own source type' );

		$state = $client->query( 'command', array( 'idempotency_key' => 'order-100-a' ) );
		self::assertSame( array( 'processed', 'grant.create', 'created' ), array( $state['status'], $state['command'], $state['result']['code'] ) );
		$other = $this->connect( new FakeConnector( 'other-shop' ) );
		self::assertSame( 'ccap_not_found', $other->query( 'command', array( 'idempotency_key' => 'order-100-a' ) )->get_error_code(), 'no access to another connector' );
		self::assertSame( 'ccap_validation_failed', $client->query( 'users' )->get_error_code() );
	}

	/**
	 * CONN-010 (diagnostics, rights): status, Site Health, system status,
	 * diagnostics package and the integrations screen list the connector
	 * with contract, last accepted exchange and last error; reading needs
	 * `ccap_view_system_status`, enabling `ccap_manage_integrations`; no
	 * personal data and no exception text in any of them.
	 *
	 * @group CONN-010
	 * @group R3-16
	 */
	public function test_CONN_010_diagnostics_and_rights(): void {
		$client = $this->connect( new FakeConnector(), false );
		$future = new FakeConnector( 'future-shop', '>=2.0' );
		ConnectorRegistry::instance()->register( $future );
		$learner = Actor::user( $this->learner );
		foreach ( array( 'statuses', 'enable', 'disable', 'test' ) as $method ) {
			try {
				if ( 'statuses' === $method ) {
					ConnectorRegistry::instance()->statuses( $learner );
				} else {
					ConnectorRegistry::instance()->$method( $learner, 'fake-shop' );
				}
				self::fail( $method . ' without capability' );
			} catch ( CourseException $e ) {
				self::assertSame( 'ccap_forbidden', $e->error_code, $method );
			}
		}
		try {
			ConnectorRegistry::instance()->enable( Actor::connector( 'fake-shop' ), 'fake-shop' );
			self::fail( 'a connector cannot enable itself' );
		} catch ( CourseException $e ) {
			self::assertSame( 'ccap_forbidden', $e->error_code );
		}

		$post = array(
			'op'        => 'connector_enable',
			'connector' => 'fake-shop',
			'confirm'   => '1',
		);
		wp_set_current_user( $this->learner );
		$post['_wpnonce'] = wp_create_nonce( 'ccap_ops_connector_enable' );
		self::assertSame( 'ccap_forbidden', OpsScreen::process( $post, $this->learner )['result'] );
		wp_set_current_user( $this->admin );
		$post['_wpnonce'] = wp_create_nonce( 'ccap_ops_connector_enable' );
		self::assertSame( 'ccap_confirmation_required', OpsScreen::process( array_diff_key( $post, array( 'confirm' => 1 ) ), $this->admin )['result'] );
		self::assertSame( 'ok', OpsScreen::process( $post, $this->admin )['result'] );
		self::assertSame( 'connected', ConnectorRegistry::instance()->status( 'fake-shop' )['state'] );

		$client->command( $this->cmd( 'grant.create', 'order-100-a', array(), array( 'correlation_id' => '11111111-2222-4333-8444-555555555555' ) ) );
		$client->command( $this->cmd( 'grant.create', 'order-100-a', array( 'course_id' => 1 ) ) );

		$records = ConnectorRegistry::instance()->statuses( Actor::user( $this->admin ) );
		self::assertSame( array( 'fake-shop', 'future-shop' ), array_column( $records, 'provider_id' ) );
		self::assertSame( array( 'connected', 'active_incompatible' ), array_column( $records, 'state' ) );
		self::assertSame( 'grant.create:order-100-a', $records[0]['last_success']['ref'] );
		self::assertSame( '11111111-2222-4333-8444-555555555555', $records[0]['last_success']['correlation_id'] );
		self::assertSame( array( 'validation', 'ccap_idempotency_conflict' ), array( $records[0]['last_failure']['error_class'], $records[0]['last_failure']['error_code'] ) );

		$health = HealthChecks::test_connectors();
		self::assertSame( 'recommended', $health['status'] );
		self::assertStringContainsString( 'future-shop (active_incompatible/connector_contract_mismatch)', (string) $health['description'] );
		self::assertArrayHasKey( 'course_captain_connectors', HealthChecks::tests( array() )['direct'] );

		$package = Diagnostics::current()->build( Actor::user( $this->admin ) );
		self::assertSame( array( 'fake-shop', 'future-shop' ), array_column( $package['connectors']['registered'], 'id' ) );
		self::assertSame( 'processed', array_key_first( $package['connectors']['inbox'] ) );
		self::assertArrayHasKey( 'connectors', $package['manifest']['sections'] );
		$json = (string) wp_json_encode( $package['connectors'] );
		self::assertStringNotContainsString( 'user:' . $this->learner, $json );
		self::assertStringNotContainsString( '@', $json );

		$integrations = array_column( IntegrationStatus::all( Actor::user( $this->admin ) ), null, 'provider_id' );
		self::assertSame( 'connector', $integrations['fake-shop']['kind'] );
		self::assertSame( 'Connected', IntegrationStatus::texts( $integrations['fake-shop'] )['badge'] );
		self::assertSame( 'Not compatible', IntegrationStatus::texts( $integrations['future-shop'] )['badge'] );
		$html = OpsScreen::html( array( 'area' => 'integrations' ) );
		self::assertStringContainsString( 'Last accepted exchange', $html );
		self::assertStringContainsString( '11111111-2222-4333-8444-555555555555', $html );
		self::assertStringContainsString( 'name="op" value="connector_disable"', $html );

		$out = OpsCommand::execute( 'integrations disable', array( 'fake-shop' ), array( 'reason' => 'ticket 7' ), Actor::cli() );
		self::assertSame( 0, $out['exit'] );
		self::assertSame( 'active_compatible', ConnectorRegistry::instance()->status( 'fake-shop' )['state'] );
		self::assertSame( 1, OpsCommand::execute( 'integrations enable', array( 'future-shop' ), array(), Actor::cli() )['exit'] );
		self::assertSame( 0, OpsCommand::execute( 'integrations enable', array( 'fake-shop' ), array( 'format' => 'json' ), Actor::cli() )['exit'] );
		self::assertSame( 0, OpsCommand::execute( 'integrations test', array( 'fake-shop' ), array(), Actor::cli() )['exit'] );
		self::assertSame( 'test', ConnectorRegistry::instance()->status( 'fake-shop' )['last_success']['kind'] );
	}

	/**
	 * CONN-011 (contract by course UID; no access for unknown learners):
	 * `course_uid` resolves through the object identity; a missing learner
	 * account is rejected permanently (E-30).
	 *
	 * @group CONN-011
	 */
	public function test_CONN_011_course_uid_and_learner_required(): void {
		$client = $this->connect( new FakeConnector() );
		$uid    = ( new \CourseCaptain\Course\ObjectIdentity( Database::current() ) )->uid_of( 'course', $this->course );
		self::assertNotNull( $uid );
		$result = $client->command(
			$this->cmd(
				'grant.create',
				'order-100-uid',
				array(
					'course_id'  => 0,
					'course_uid' => $uid,
				)
			)
		);
		self::assertSame( 'created', $result['code'] );
		self::assertSame( $this->course, (int) self::grants()[0]['course_id'] );
		$guest = $client->command(
			$this->cmd(
				'grant.create',
				'order-101-guest',
				array(
					'user_id'          => 0,
					'source_reference' => 'order:101',
				)
			)
		);
		self::assertSame( array( 'ccap_user_required', false ), array( $guest->get_error_code(), $guest->get_error_data()['retryable'] ) );
		self::assertSame( 'rejected', Database::current()->scalar( 'SELECT status FROM `' . Database::current()->table( 'ccap_inbox_event' ) . "` WHERE event_id = 'order-101-guest'" ) );
	}

	/**
	 * CONN-012 (hourly sync and status change): a connector whose partner
	 * becomes inactive changes its state in the hourly check; the change
	 * is audited once and fired once.
	 *
	 * @group CONN-012
	 */
	public function test_CONN_012_hourly_sync_records_state_changes(): void {
		$fake = new FakeConnector();
		$this->connect( $fake );
		$changes = array();
		add_action(
			'course_captain_connector_status_changed',
			static function ( string $id, string $from, string $to ) use ( &$changes ): void {
				$changes[] = $from . '>' . $to;
			},
			10,
			3
		);
		$fake->partner = 'installed';
		self::assertSame( 1, ConnectorRegistry::instance()->sync_all() );
		ConnectorRegistry::instance()->sync_all();
		self::assertSame( array( 'connected>inactive' ), $changes );
		$fake->partner = 'active';
		ConnectorRegistry::instance()->sync_all();
		self::assertSame( array( 'connected>inactive', 'inactive>connected' ), $changes, 'the opt-in survives a partner pause' );
	}

	/**
	 * CONN-013 (migration 1.1.0 → 1.2.0): a site on schema 1.1.0 without
	 * `ccap_integration` and the command columns of `ccap_inbox_event` is
	 * migrated additively; existing rows stay; a second run is a no-op.
	 *
	 * @group CONN-013
	 * @group MIG
	 */
	public function test_CONN_013_migration_from_schema_1_1_0(): void {
		$db    = Database::current();
		$inbox = $db->table( 'ccap_inbox_event' );
		$db->insert_values(
			'ccap_inbox_event',
			array(
				'connector_id'     => 'legacy',
				'event_id'         => 'legacy-event-1',
				'contract_version' => '1.0',
				'event_type'       => 'order.changed',
				'payload'          => '{}',
				'payload_hash'     => str_repeat( 'a', 64 ),
				'occurred_at'      => $db->now(),
				'received_at'      => $db->now(),
			)
		);
		$db->execute( 'DROP TABLE `' . $db->table( 'ccap_integration' ) . '`' );
		$db->execute( "ALTER TABLE `{$inbox}` DROP KEY connector_object, DROP KEY connector_received, DROP COLUMN causation_id, DROP COLUMN object_ref, DROP COLUMN object_version, DROP COLUMN error_class, DROP COLUMN result" );
		update_option( Migrator::DB_VERSION, '1.1.0+000000000000' );
		delete_option( Migrator::FINGERPRINT );
		self::assertArrayNotHasKey( 'ccap_integration', self::inspector()->tables() );
		self::assertFalse( Plugin::schema_ready() );

		$result = Migrator::for_current_site()->run( MigrationTrigger::CONTEXT_CRON );

		self::assertSame( 'done', $result['status'], (string) $result['error'] );
		self::assertTrue( version_compare( Schema::VERSION, '1.2.0', '>=' ), 'schema 1.2.0 or a later additive version' );
		self::assertStringStartsWith( Schema::VERSION . '+', (string) get_option( Migrator::DB_VERSION ) );
		self::assertArrayHasKey( 'ccap_integration', self::inspector()->tables() );
		self::assertSame( Schema::OWNER_COMMENT, self::inspector()->tables()['ccap_integration']['comment'] );
		self::assertSame( array( 'connector_id', 'object_ref' ), self::inspector()->indexes( 'ccap_inbox_event' )['connector_object']['columns'] );
		self::assertSame( array(), self::inspector()->drift( Schema::table_names() ) );
		self::assertSame( 'order.changed', $db->scalar( "SELECT event_type FROM `{$inbox}` WHERE event_id = 'legacy-event-1'" ), 'existing inbox rows stay' );
		self::assertTrue( Plugin::schema_ready() );
		$client = $this->connect( new FakeConnector() );
		self::assertSame( 'created', $client->command( $this->cmd( 'grant.create', 'after-migration' ) )['code'] );

		$again = Migrator::for_current_site()->run( MigrationTrigger::CONTEXT_CLI );
		self::assertContains( $again['status'], array( 'none', 'done' ) );
		self::assertSame( array(), $again['dbdelta'] );
	}

	/**
	 * CONN-014 (new code on old schema): before the migration ran, a
	 * registered connector neither breaks the request nor the outbox; its
	 * commands fail retryably and nothing is written.
	 *
	 * @group CONN-014
	 * @group MIG-016
	 */
	public function test_CONN_014_new_code_on_old_schema(): void {
		$db = Database::current();
		$db->execute( 'DROP TABLE `' . $db->table( 'ccap_integration' ) . '`' );
		$db->wpdb()->suppress_errors( true );
		$client = ConnectorRegistry::instance()->register( new FakeConnector() );
		self::assertSame( 'active_compatible', ConnectorRegistry::instance()->status( 'fake-shop' )['state'] );
		self::assertFalse( ConnectorRegistry::instance()->exchange_allowed( 'fake-shop' ) );
		self::assertSame( 'ccap_feature_unavailable', $client->command( $this->cmd( 'grant.create', 'order-100-a' ) )->get_error_code() );
		GrantService::current()->grant_manual( Actor::user( $this->admin ), $this->learner, $this->course, wp_generate_uuid4(), 'Test fixture: manual grant' );
		self::assertSame( 0, self::rows_in( 'ccap_outbox_delivery', "subscriber_id LIKE 'connector:%'" ) );
		self::assertSame( 'good', HealthChecks::test_connectors()['status'] );
		$db->wpdb()->suppress_errors( false );
	}

	/**
	 * CONN-015 (concurrency): a command whose key is still being processed
	 * by another request answers `ccap_request_in_progress`; after the
	 * lease expired the command is taken over and runs once.
	 *
	 * @group CONN-015
	 * @group CT-04
	 */
	public function test_CONN_015_in_progress_and_expired_lease(): void {
		$client  = $this->connect( new FakeConnector() );
		$db      = Database::current();
		$command = $this->cmd( 'grant.create', 'order-100-lease' );
		self::assertSame( 'created', $client->command( $command )['code'] );
		$db->execute( 'UPDATE `' . $db->table( 'ccap_inbox_event' ) . "` SET status = 'processing', result = NULL, locked_until = '" . $db->now( 60 ) . "', lock_owner = 'other' WHERE event_id = 'order-100-lease'" );
		$busy = $client->command( $command );
		self::assertSame( array( 'ccap_request_in_progress', true ), array( $busy->get_error_code(), $busy->get_error_data()['retryable'] ) );
		$db->execute( 'UPDATE `' . $db->table( 'ccap_inbox_event' ) . "` SET locked_until = '" . $db->now( -1 ) . "' WHERE event_id = 'order-100-lease'" );
		$taken = $client->command( $command );
		self::assertSame( array( 'duplicate', false ), array( $taken['code'], $taken['replayed'] ), 'crash after the grant commit: the grant source key keeps it single' );
		self::assertCount( 1, self::grants() );
	}

	/**
	 * CONN-016 (hook snapshot and docs): the new public hooks are part of
	 * the documented contract.
	 *
	 * @group CONN-016
	 * @group CT-05
	 */
	public function test_CONN_016_hooks_documented(): void {
		$hooks = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/docs/api/hooks.v1.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Fixture.
		self::assertSame( 'action', $hooks['course_captain_register_connectors_v1'] );
		self::assertSame( 'action', $hooks['course_captain_connector_status_changed'] );
		$api = (string) file_get_contents( dirname( __DIR__, 2 ) . '/docs/API.md' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Fixture.
		foreach ( array( 'course_captain_register_connectors_v1', 'course_captain_connector_status_changed', 'ConnectorClient', 'GrantSourceConnector', 'EventSubscriber', 'connectors.v1' ) as $needle ) {
			self::assertStringContainsString( $needle, $api );
		}
	}
}
