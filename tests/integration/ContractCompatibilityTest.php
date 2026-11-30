<?php
/**
 * R3-11: contract compatibility – connector handshake matrix, mixed
 * versions across requests, partner versions, add-on absent/older/newer
 * against the public contract (fakes only, no add-on code).
 *
 * Test catalogue CC-001…CC-007, documented in docs/r3/R3-11-nachweis.md.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Connector\ConnectorClient;
use CourseCaptain\Connector\ConnectorRegistry;
use CourseCaptain\Connector\ContractRange;
use CourseCaptain\Contract\Api;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Event\OutboxDispatcher;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Storage\Database;
use CourseCaptain\Tests\Support\ContractMatrix;
use CourseCaptain\Tests\Support\FakeConnector;
use CourseCaptain\Tests\Support\FakeProAddon;
use WP_Error;

/**
 * Real tables; connectors and the add-on are test doubles.
 *
 * @group R3-11
 * @group connectors
 */
final class ContractCompatibilityTest extends SchemaTestCase {

	use CompatFixture;

	/**
	 * Fixture.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->install_fixture();
	}

	/**
	 * Clean up.
	 */
	public function tear_down(): void {
		$this->remove_fixture_hooks();
		parent::tear_down();
	}

	/**
	 * Deliveries of a connector subscriber by status.
	 *
	 * @param string $id Connector ID.
	 * @return array<string, int>
	 */
	private static function deliveries( string $id ): array {
		$db   = Database::current();
		$rows = $db->rows( $db->prepare( 'SELECT status, COUNT(*) AS n FROM `' . $db->table( 'ccap_outbox_delivery' ) . '` WHERE subscriber_id = %s GROUP BY status ORDER BY status', ConnectorRegistry::SUBSCRIBER_PREFIX . $id ) );
		return array_map( 'intval', array_column( $rows, 'n', 'status' ) );
	}

	/**
	 * A new request: the registry is rebuilt and the given connectors register again.
	 *
	 * @param FakeConnector ...$connectors Connectors still loaded.
	 * @return array<string, ConnectorClient> Clients by connector ID.
	 */
	private static function next_request( FakeConnector ...$connectors ): array {
		ConnectorRegistry::reset();
		$clients = array();
		foreach ( $connectors as $connector ) {
			$client = ConnectorRegistry::instance()->register( $connector );
			self::assertInstanceOf( ConnectorClient::class, $client );
			$clients[ $connector->id ] = $client;
		}
		return $clients;
	}

	/**
	 * CC-001 (handshake matrix at the running contract): every declared
	 * range of the matrix gets the verdict `ContractRange::satisfies( range,
	 * running contract )` – nothing else decides (basis of the bump
	 * simulation, E-621). Compatible builds can be enabled, send commands
	 * and receive events; older, newer and invalid ranges end as
	 * `active_incompatible/connector_contract_mismatch`, cannot be enabled,
	 * get `409 ccap_incompatible_contract` (not retryable), no delivery
	 * rows, and are never called beyond the handshake.
	 *
	 * @group CC-001
	 * @group CT-08
	 */
	public function test_CC_001_handshake_matrix(): void {
		$fakes   = array();
		$clients = array();
		$i       = 0;
		foreach ( ContractMatrix::cases() as $name => $case ) {
			$id             = 'matrix-' . ( ++$i );
			$fakes[ $name ] = new FakeConnector( $id, $case['range'] );
			$client         = ConnectorRegistry::instance()->register( $fakes[ $name ] );
			self::assertInstanceOf( ConnectorClient::class, $client, $name . ': a range never rejects the registration' );
			$clients[ $name ] = $client;
		}
		foreach ( ContractMatrix::cases() as $name => $case ) {
			$id         = $fakes[ $name ]->id;
			$compatible = $case['verdict'][ ContractMatrix::RUNNING ];
			self::assertSame( $compatible, ContractRange::satisfies( $case['range'], COURSE_CAPTAIN_CONTRACT_VERSION ), $name . ': registry verdict = range verdict' );
			$status = ConnectorRegistry::instance()->status( $id );
			if ( $compatible ) {
				self::assertSame( array( 'active_compatible', 'not_enabled' ), array( $status['state'], $status['state_reason'] ), $name );
				self::assertSame( 'connected', ConnectorRegistry::instance()->enable( Actor::cli(), $id )['state'], $name );
				$result = $clients[ $name ]->command( $this->grant_command( 'cc1-' . $id, 'order:' . $id, (int) self::factory()->user->create() ) );
				self::assertIsArray( $result, $name );
				self::assertSame( 'created', $result['code'], $name );
				continue;
			}
			self::assertSame( array( 'active_incompatible', 'connector_contract_mismatch', 'incompatible_contract' ), array( $status['state'], $status['state_reason'], $status['error_class'] ), $name );
			self::assertSame( $case['range'], $status['connector']['contract_range'], $name . ': declared range shown for support' );
			try {
				ConnectorRegistry::instance()->enable( Actor::cli(), $id );
				self::fail( $name . ': enable must refuse an incompatible build' );
			} catch ( CourseException $e ) {
				self::assertSame( 'ccap_incompatible_contract', $e->error_code, $name );
			}
			$result = $clients[ $name ]->command( $this->grant_command( 'cc1-' . $id, 'order:' . $id ) );
			self::assertInstanceOf( WP_Error::class, $result, $name );
			self::assertSame( array( 'ccap_incompatible_contract', 409, false ), array( $result->get_error_code(), $result->get_error_data()['status'], $result->get_error_data()['retryable'] ), $name );
		}

		$this->manual_grant( (int) self::factory()->user->create() );
		OutboxDispatcher::current()->dispatch();
		foreach ( ContractMatrix::cases() as $name => $case ) {
			$fake = $fakes[ $name ];
			if ( $case['verdict'][ ContractMatrix::RUNNING ] ) {
				self::assertNotSame( array(), $fake->received, $name . ': compatible build receives events' );
				self::assertSame( 1, self::count_rows( 'ccap_grant', "source_type = 'fake' AND source_id LIKE 'order:" . $fake->id . "%'" ), $name );
				continue;
			}
			self::assertSame( array(), self::deliveries( $fake->id ), $name . ': no delivery rows for an incompatible build' );
			self::assertSame( array(), $fake->received, $name );
			self::assertSame( 0, self::count_rows( 'ccap_inbox_event', "connector_id = '" . $fake->id . "'" ), $name . ': nothing stored' );
		}
	}

	/**
	 * CC-002 (mixed versions across requests): an enabled connector is
	 * updated to a build that needs a newer core (`>=0.2`). It drops to
	 * `active_incompatible`, its commands are refused, and its open
	 * deliveries are **paused, not skipped** (R0-19 §6: a change to
	 * `active_incompatible` pauses only the affected deliveries; E-620).
	 * When the versions match again (connector back to a compatible build,
	 * equivalent to the core reaching the needed contract) it is
	 * `connected` without a new opt-in and every paused delivery arrives
	 * exactly once.
	 *
	 * @group CC-002
	 * @group CT-08
	 */
	public function test_CC_002_connector_update_needing_newer_core_pauses_deliveries(): void {
		$fake = new FakeConnector( 'mixed-shop', '>=0.1 <2.0' );
		$this->connect_fake( $fake );
		$this->manual_grant();
		$open = self::deliveries( 'mixed-shop' );
		self::assertGreaterThan( 0, $open['pending'] ?? 0 );

		$fake->range = '>=0.2';
		$client      = self::next_request( $fake )['mixed-shop'];
		$status      = ConnectorRegistry::instance()->status( 'mixed-shop' );
		self::assertSame( 'active_incompatible', $status['state'] );
		self::assertTrue( $status['opt_in']['enabled'], 'the opt-in is kept while the versions do not match' );
		$stats = OutboxDispatcher::current()->dispatch();
		self::assertSame( 0, $stats['skipped'], 'E-620: nothing skipped while the connector is incompatible' );
		self::assertSame( $open, self::deliveries( 'mixed-shop' ), 'deliveries stay pending (paused)' );
		self::assertSame( array(), $fake->received );
		self::assertSame( 'ccap_incompatible_contract', $client->command( $this->grant_command( 'cc2-a' ) )->get_error_code() );

		$fake->range = '^0.1';
		self::next_request( $fake );
		self::assertSame( 'connected', ConnectorRegistry::instance()->status( 'mixed-shop' )['state'], 'no new opt-in needed' );
		OutboxDispatcher::current()->dispatch();
		self::assertSame( array( 'delivered' => array_sum( $open ) ), self::deliveries( 'mixed-shop' ) );
		$received = count( $fake->received );
		self::assertSame( array_sum( $open ), $received );
		OutboxDispatcher::current()->dispatch();
		self::assertCount( $received, $fake->received, 'delivered once' );
	}

	/**
	 * CC-003 (partner versions): a partner update between requests is
	 * recorded (status and stored row); a deactivated partner gives
	 * `inactive/plugin_inactive`, refuses commands with `partner_inactive`,
	 * keeps its grants and pauses open deliveries (E-620); after the
	 * partner is active again they arrive once. A removed partner is
	 * `not_installed`; grants stay (R0-32 V4).
	 *
	 * @group CC-003
	 * @group CT-09
	 */
	public function test_CC_003_partner_update_deactivation_and_removal(): void {
		$fake   = new FakeConnector( 'partner-shop' );
		$client = $this->connect_fake( $fake );
		self::assertSame( 'created', $client->command( $this->grant_command( 'cc3-a' ) )['code'] );
		self::assertSame( '4.5.6', ConnectorRegistry::instance()->status( 'partner-shop' )['partner']['version'] );

		$fake->partner_version = '5.0.0';
		self::next_request( $fake );
		self::assertSame( array( 'connected', '5.0.0' ), array( ConnectorRegistry::instance()->status( 'partner-shop' )['state'], ConnectorRegistry::instance()->status( 'partner-shop' )['partner']['version'] ) );
		// The stored versions are refreshed with the next check (at most every 5 minutes without a state change).
		$db = Database::current();
		$db->execute( 'UPDATE `' . $db->table( 'ccap_integration' ) . "` SET checked_at = '" . $db->now( -301 ) . "' WHERE connector_id = 'partner-shop'" );
		self::next_request( $fake );
		ConnectorRegistry::instance()->status( 'partner-shop' );
		self::assertSame( '5.0.0', (string) $db->scalar( 'SELECT partner_version FROM `' . $db->table( 'ccap_integration' ) . "` WHERE connector_id = 'partner-shop'" ) );

		$this->manual_grant( (int) self::factory()->user->create() );
		$open          = self::deliveries( 'partner-shop' );
		$fake->partner = 'installed';
		$client        = self::next_request( $fake )['partner-shop'];
		self::assertSame( array( 'inactive', 'plugin_inactive' ), array( ConnectorRegistry::instance()->status( 'partner-shop' )['state'], ConnectorRegistry::instance()->status( 'partner-shop' )['state_reason'] ) );
		$refused = $client->command( $this->grant_command( 'cc3-b' ) );
		self::assertSame( array( 'ccap_feature_unavailable', 'partner_inactive' ), array( $refused->get_error_code(), $refused->get_error_data()['reason'] ) );
		self::assertSame( 0, OutboxDispatcher::current()->dispatch()['skipped'], 'E-620: partner inactive pauses, does not skip' );
		self::assertSame( $open, self::deliveries( 'partner-shop' ) );
		self::assertSame( 1, self::count_rows( 'ccap_grant', "source_type = 'fake' AND status = 'active'" ), 'grants stay' );

		$fake->partner = 'active';
		self::next_request( $fake );
		OutboxDispatcher::current()->dispatch();
		self::assertSame( array( 'delivered' => array_sum( $open ) ), self::deliveries( 'partner-shop' ) );

		$fake->partner = 'missing';
		self::next_request( $fake );
		self::assertSame( 'not_installed', ConnectorRegistry::instance()->status( 'partner-shop' )['state'] );
		self::assertSame( 1, self::count_rows( 'ccap_grant', "source_type = 'fake' AND status = 'active'" ) );
	}

	/**
	 * Observable Free behaviour (FG-05, DI-1 in spirit): feature keys,
	 * contract, REST routes, internal outbox subscribers and the internal
	 * deliveries of a new grant.
	 *
	 * @return array<string, mixed>
	 */
	private function free_fingerprint(): array {
		$features = array();
		foreach ( array( 'certificates', 'settings.fields.v1', 'settings.hints.v1', 'connectors.v1', 'events.v1', 'grants.write.v1', 'unknown.v9' ) as $key ) {
			$features[ $key ] = course_captain_supports( $key );
		}
		$routes = array_keys( rest_get_server()->get_routes( 'course-captain/v1' ) );
		sort( $routes );
		$internal = array_values( array_filter( array_keys( OutboxDispatcher::handlers() ), static fn( $id ): bool => ! str_starts_with( (string) $id, ConnectorRegistry::SUBSCRIBER_PREFIX ) ) );
		sort( $internal );
		$user  = (int) self::factory()->user->create();
		$grant = $this->manual_grant( $user );
		$db    = Database::current();
		$subs  = array_map(
			'strval',
			array_column(
				$db->rows(
					$db->prepare(
						'SELECT DISTINCT d.subscriber_id FROM `' . $db->table( 'ccap_outbox_delivery' ) . '` d JOIN `' . $db->table( 'ccap_outbox_event' ) . "` e ON e.event_uuid = d.event_uuid WHERE e.object_type = 'grant' AND e.object_id = %s AND d.subscriber_id NOT LIKE 'connector:%%' ORDER BY d.subscriber_id",
						(string) $grant
					)
				),
				'subscriber_id'
			)
		);
		return array(
			'contract' => course_captain_contract_version(),
			'api'      => ( new Api() )->contract_version(),
			'features' => $features,
			'routes'   => $routes,
			'internal' => $internal,
			'grant'    => array( 'active' === (string) $db->scalar( $db->prepare( 'SELECT status FROM `' . $db->table( 'ccap_grant' ) . '` WHERE id = %d', $grant ) ), $subs ),
		);
	}

	/**
	 * Load an add-on build and run the handshake of one request.
	 *
	 * @param FakeProAddon|null $addon Add-on, null = absent.
	 * @return void
	 */
	private static function boot_with( ?FakeProAddon $addon ): void {
		ConnectorRegistry::reset();
		remove_all_actions( 'course_captain_loaded_v1' );
		remove_all_actions( 'course_captain_register_connectors_v1' );
		if ( null !== $addon ) {
			$addon->load();
		}
		do_action( 'course_captain_loaded_v1', new Api() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Own hook.
		ConnectorRegistry::instance()->boot();
	}

	/**
	 * CC-004 (add-on absent / older / newer, R0-39 §2.2, E-274, FG-05):
	 * add-on builds of different age only see the public contract
	 * (`course_captain_loaded_v1`, `course_captain_contract_version()`,
	 * `course_captain_supports()`, `course_captain_register_connectors_v1`).
	 * A build for the current or the previous Free minor runs; a build
	 * for an older or newer contract, or one that needs an unsupported
	 * feature, stays in its free fallback; a newer build that skips its own
	 * check is stopped by the core handshake and never called. In every
	 * case the Free behaviour is identical to the run without add-on.
	 *
	 * @group CC-004
	 * @group LIC-006
	 * @group FG-05
	 */
	public function test_CC_004_addon_absent_older_newer(): void {
		self::boot_with( null );
		$baseline = $this->free_fingerprint();
		self::assertSame( COURSE_CAPTAIN_CONTRACT_VERSION, $baseline['contract'] );
		self::assertFalse( $baseline['features']['events.v1'], 'public event hooks stay add-on/R3-12' );
		self::assertFalse( $baseline['features']['unknown.v9'] );
		self::assertSame( array(), array_keys( ConnectorRegistry::instance()->all() ), 'no add-on, no connector' );

		$builds = array(
			'current build'                  => array( '>=0.1 <2.0', array( 'connectors.v1' ), true, 'active', '', 'active_compatible' ),
			'previous minor build (E-274)'   => array( '^0.1', array( 'connectors.v1', 'settings.fields.v1' ), true, 'active', '', 'active_compatible' ),
			'older contract build'           => array( '^0.0.5', array( 'connectors.v1' ), true, 'fallback', 'contract', null ),
			'newer build, missing feature'   => array( '>=0.1 <2.0', array( 'connectors.v1', 'events.v1' ), true, 'fallback', 'feature:events.v1', null ),
			'newer contract build'           => array( '>=0.2', array( 'connectors.v1' ), true, 'fallback', 'contract', null ),
			'newer build without self check' => array( '>=0.2', array( 'connectors.v1' ), false, 'active', '', 'active_incompatible' ),
		);
		foreach ( $builds as $name => [ $range, $requires, $self_check, $state, $reason, $connector_state ] ) {
			$fake  = new FakeConnector( 'course-pro-fake' );
			$addon = new FakeProAddon( $range, $requires, $fake, $self_check );
			self::boot_with( $addon );
			self::assertSame( array( $state, $reason ), array( $addon->state, $addon->reason ), $name );
			if ( null === $connector_state ) {
				self::assertNull( $addon->client, $name . ': nothing registered in fallback' );
				self::assertSame( array(), array_keys( ConnectorRegistry::instance()->all() ), $name );
			} else {
				self::assertInstanceOf( ConnectorClient::class, $addon->client, $name );
				self::assertSame( $connector_state, ConnectorRegistry::instance()->status( 'course-pro-fake' )['state'], $name );
			}
			if ( 'active_incompatible' === $connector_state ) {
				self::assertFalse( ConnectorRegistry::instance()->exchange_allowed( 'course-pro-fake' ), $name );
			}
			$fingerprint = $this->free_fingerprint();
			self::assertSame( $baseline, $fingerprint, $name . ': Free behaves exactly as without add-on (FG-05)' );
			OutboxDispatcher::current()->dispatch();
			self::assertSame( array(), $fake->received, $name . ': not enabled, nothing delivered' );
			$addon->unload();
		}
	}

	/**
	 * CC-005 (add-on deactivated with an enabled connector and open
	 * deliveries, R0-39 T-10/E-94): while no add-on code runs, its grants
	 * stay, nothing is delivered and nothing is skipped – the deliveries
	 * wait (E-620, bounded by the 30-day retention E-258); after the add-on
	 * is active again they arrive once. The operator's own opt-out still
	 * ends open deliveries as `skipped/disabled` (IA-07).
	 *
	 * @group CC-005
	 * @group LIC-061
	 */
	public function test_CC_005_addon_deactivated_with_open_deliveries(): void {
		$fake  = new FakeConnector( 'course-pro-fake' );
		$addon = new FakeProAddon( '>=0.1 <2.0', array( 'connectors.v1' ), $fake );
		self::boot_with( $addon );
		ConnectorRegistry::instance()->enable( Actor::cli(), 'course-pro-fake' );
		$client = $addon->client;
		self::assertInstanceOf( ConnectorClient::class, $client );
		self::assertSame( 'created', $client->command( $this->grant_command( 'cc5-a' ) )['code'] );
		$this->manual_grant( (int) self::factory()->user->create() );
		$open = self::deliveries( 'course-pro-fake' );
		self::assertGreaterThan( 0, $open['pending'] ?? 0 );

		$addon->unload();
		self::boot_with( null );
		$stats = OutboxDispatcher::current()->dispatch();
		self::assertSame( 0, $stats['skipped'], 'E-620: an absent add-on pauses its deliveries' );
		self::assertSame( $open, self::deliveries( 'course-pro-fake' ) );
		self::assertSame( 1, self::count_rows( 'ccap_grant', "source_type = 'fake' AND status = 'active'" ), 'grants of the add-on source stay (E-93/E-94)' );
		self::assertSame( array(), $fake->received );

		self::boot_with( $addon );
		self::assertSame( 'connected', ConnectorRegistry::instance()->status( 'course-pro-fake' )['state'], 'the opt-in survives the deactivation' );
		OutboxDispatcher::current()->dispatch();
		self::assertSame( array( 'delivered' => array_sum( $open ) ), self::deliveries( 'course-pro-fake' ) );
		self::assertCount( array_sum( $open ), $fake->received );

		// Operator opt-out (IA-07) still skips open deliveries.
		$this->manual_grant( (int) self::factory()->user->create() );
		ConnectorRegistry::instance()->disable( Actor::cli(), 'course-pro-fake' );
		self::assertGreaterThan( 0, OutboxDispatcher::current()->dispatch()['skipped'] );
		self::assertSame( 0, self::deliveries( 'course-pro-fake' )['pending'] ?? 0 );
		$addon->unload();
	}

	/**
	 * CC-006 (retention bound of paused deliveries, E-258): open deliveries
	 * of an absent connector older than `outbox_event_days` become dead
	 * letters with class `retention` – a connector that never comes back
	 * does not keep rows forever.
	 *
	 * @group CC-006
	 */
	public function test_CC_006_paused_deliveries_end_at_retention(): void {
		$fake = new FakeConnector( 'gone-shop' );
		$this->connect_fake( $fake );
		$this->manual_grant();
		self::next_request();
		$db = Database::current();
		$db->execute( 'UPDATE `' . $db->table( 'ccap_outbox_delivery' ) . "` SET created_at = '" . $db->now( -40 * DAY_IN_SECONDS ) . "' WHERE subscriber_id = 'connector:gone-shop'" );
		OutboxDispatcher::current()->dispatch();
		self::assertGreaterThan( 0, self::deliveries( 'gone-shop' )['pending'] ?? 0 );
		OutboxDispatcher::current()->purge();
		self::assertSame( 0, self::deliveries( 'gone-shop' )['pending'] ?? 0 );
		self::assertGreaterThan( 0, self::count_rows( 'ccap_outbox_delivery', "subscriber_id = 'connector:gone-shop' AND status = 'dead' AND last_error_class = 'retention'" ) );
	}

	/**
	 * CC-007 (deprecation window, E-570 / R-3.7): the documented contract
	 * keeps `_v1` hooks additive and removes nothing before two MINOR
	 * releases **and** six months; the handshake functions and feature
	 * keys an add-on build relies on are documented.
	 *
	 * @group CC-007
	 * @group CT-05
	 */
	public function test_CC_007_deprecation_window_documented(): void {
		$api = (string) file_get_contents( dirname( __DIR__, 2 ) . '/docs/API.md' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Fixture.
		self::assertStringContainsString( 'frühestens nach zwei Minor-Releases **und** sechs Monaten', $api );
		foreach ( array( 'course_captain_contract_version()', 'course_captain_supports(', 'connectors.v1', 'course_captain_register_connectors_v1', 'course_captain_loaded_v1' ) as $needle ) {
			self::assertStringContainsString( $needle, $api, $needle );
		}
		$hooks = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/docs/api/hooks.v1.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Fixture.
		self::assertSame( 'action', $hooks['course_captain_loaded_v1'] );
		self::assertSame( 'action', $hooks['course_captain_register_connectors_v1'] );
	}
}
