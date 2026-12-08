<?php
/**
 * R3-16: suite provider status – partner state, contract versions, last
 * accepted event, last inbound command, last error with correlation ID;
 * permission checks, no cross-plugin data access, no personal data; REST,
 * CLI and admin page show the same record; status-audit damper (AB-9) and
 * connection-test rate limit (IA-02).
 *
 * Test catalogue PST-001…PST-007, documented in docs/r3/R3-16-nachweis.md.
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
use CourseCaptain\Ops\ConnectorRecovery;
use CourseCaptain\Ops\OpsCommand;
use CourseCaptain\Ops\OpsScreen;
use CourseCaptain\Ops\ProviderStatus;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Roles;
use CourseCaptain\Storage\Database;
use CourseCaptain\Tests\Support\FakeConnector;

/**
 * Real tables; the connector is a test double.
 *
 * @group R3-16
 * @group connectors
 */
final class ProviderStatusTest extends SchemaTestCase {

	private const CANARY_MAIL   = '@canary-provider.test';
	private const CANARY_OPTION = 'partner-canary-7c1d';

	/**
	 * Admin.
	 *
	 * @var int
	 */
	private int $admin;

	/**
	 * Support (#22 only).
	 *
	 * @var int
	 */
	private int $support;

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
		delete_option( ConnectorRegistry::AUDIT_DAMP_OPTION );
		$this->admin   = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->support = (int) self::factory()->user->create( array( 'role' => Roles::SUPPORT ) );
		$this->learner = (int) self::factory()->user->create(
			array(
				'role'       => 'subscriber',
				'user_email' => 'learner' . wp_rand( 1000, 99999 ) . self::CANARY_MAIL,
			)
		);
		$this->course  = (int) wp_insert_post(
			array(
				'post_type'   => 'ccap_course',
				'post_status' => 'publish',
				'post_title'  => 'Provider course',
				'post_author' => $this->admin,
			)
		);
		PolicyService::flush();
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core hook under test.
	}

	/**
	 * Clean up.
	 */
	public function tear_down(): void {
		ConnectorRegistry::reset();
		remove_all_actions( 'course_captain_register_connectors_v1' );
		delete_option( ConnectorHealth::PAUSE_OPTION );
		delete_option( ConnectorRegistry::AUDIT_DAMP_OPTION );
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
	 * Accepted command, delivered event and a later delivery failure.
	 *
	 * @param FakeConnector   $fake   Connector.
	 * @param ConnectorClient $client Client.
	 * @return array{command: array<string, mixed>, correlation: string}
	 */
	private function traffic( FakeConnector $fake, ConnectorClient $client ): array {
		$correlation = wp_generate_uuid4();
		$command     = $client->command(
			array(
				'command'         => 'grant.create',
				'schema_version'  => '1.0',
				'idempotency_key' => 'pst-order-0001',
				'correlation_id'  => $correlation,
				'payload'         => array(
					'source_type'      => 'fake',
					'source_reference' => 'order:canary-ref-5521',
					'user_id'          => $this->learner,
					'course_id'        => $this->course,
				),
			)
		);
		self::assertIsArray( $command );
		OutboxDispatcher::current()->dispatch();
		$fake->throws = array( 'handle' );
		GrantService::current()->grant_manual( Actor::user( $this->admin ), (int) self::factory()->user->create(), $this->course, wp_generate_uuid4(), 'Test fixture: manual grant' );
		OutboxDispatcher::current()->dispatch();
		$fake->throws = array();
		return array(
			'command'     => $command,
			'correlation' => $correlation,
		);
	}

	/**
	 * REST call as a user.
	 *
	 * @param int    $user User (0 = anonymous).
	 * @param string $path Path.
	 * @param array  $args Query args.
	 * @return \WP_REST_Response
	 */
	private static function rest( int $user, string $path, array $args = array() ): \WP_REST_Response {
		wp_set_current_user( $user );
		$request = new \WP_REST_Request( 'GET', '/course-captain/v1' . $path );
		foreach ( $args as $name => $value ) {
			$request->set_param( $name, $value );
		}
		return apply_filters( 'rest_post_dispatch', rest_do_request( $request ), rest_get_server(), $request ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core filter under test.
	}

	/**
	 * PST-001 (DoD R3-16, R0-34 §2.1): state, contract versions, last
	 * accepted event, last inbound command and last error with correlation ID.
	 *
	 * @group PST-001
	 */
	public function test_PST_001_provider_record(): void {
		$fake    = new FakeConnector();
		$client  = $this->connect( $fake );
		$traffic = $this->traffic( $fake, $client );
		$record  = ProviderStatus::one( Actor::user( $this->support ), 'fake-shop' );

		self::assertSame( '1.0', $record['schema_version'] );
		self::assertSame( 'fake-shop', $record['provider_id'] );
		self::assertSame( 'connector', $record['kind'] );
		self::assertSame( 'degraded', $record['state'] );
		self::assertSame( 'retries_pending', $record['state_reason'] );
		self::assertNotSame( '', $record['state_label'] );
		self::assertSame( '0.1.0', $record['contract']['course'] );
		self::assertSame( '>=0.1 <2.0', $record['contract']['connector_range'] );
		self::assertSame( '4.5.6', $record['contract']['partner_version'] );
		self::assertTrue( $record['contract']['compatible'] );
		self::assertSame( array( 'grant_source', 'event_subscriber' ), $record['connector']['capabilities'] );

		$event = $record['last_accepted_event'];
		self::assertIsArray( $event );
		self::assertStringStartsWith( 'grant.', $event['event_type'] );
		self::assertSame( '1.1', $event['schema_version'], 'grant.* 1.1 (E-830)' );
		self::assertSame( $traffic['correlation'], $event['correlation_id'], 'events of a command carry its correlation ID' );
		self::assertMatchesRegularExpression( '/^[0-9a-f-]{36}$/', $event['event_id'] );
		self::assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', (string) $event['at'] );

		$inbound = $record['last_inbound'];
		self::assertSame( 'grant.create', $inbound['command'] );
		self::assertSame( 'created', $inbound['result'] );
		self::assertSame( $traffic['correlation'], $inbound['correlation_id'] );

		$error = $record['last_error'];
		self::assertSame( 'partner_error', $error['error_class'] );
		self::assertSame( 'ccap_temporarily_unavailable', $error['error_code'] );
		self::assertStringStartsWith( 'grant.', (string) $error['error_id'] );
		self::assertMatchesRegularExpression( '/^[0-9a-f-]{36}$/', (string) $error['correlation_id'] );
		self::assertNotSame( $traffic['correlation'], $error['correlation_id'], 'the failed delivery has its own correlation' );

		self::assertGreaterThan( 0, $record['queue']['retry_wait'] + $record['queue']['pending'] );
		self::assertSame( 'IK-1', $record['privacy']['class'] );
		self::assertNull( $record['partner_reported'], 'no partner status API is read (R0-34 §2.6)' );
		self::assertArrayNotHasKey( 'skipped', $record, 'A-field only for #20' );

		// Partner without connector: contract data from the documented constant only.
		$partners = ProviderStatus::all( Actor::user( $this->support ), false );
		$woo      = array_values( array_filter( $partners, static fn( array $r ): bool => 'woocommerce' === $r['provider_id'] ) )[0];
		self::assertSame( 'partner', $woo['kind'] );
		self::assertNull( $woo['last_accepted_event'] );
		self::assertNull( $woo['connector'] );
		self::assertSame( '>=8.0.0', $woo['contract']['required'] );
	}

	/**
	 * PST-002 (R0-34 §2.5, INT-009/010/047, E-255): permission checks on PHP and REST.
	 *
	 * @group PST-002
	 */
	public function test_PST_002_permissions(): void {
		$fake = new FakeConnector();
		$this->connect( $fake );
		foreach ( array( Actor::user( $this->learner ), Actor::connector( 'fake-shop' ), Actor::user( 0 ) ) as $actor ) {
			foreach ( array( 'all', 'one' ) as $call ) {
				try {
					'all' === $call ? ProviderStatus::all( $actor ) : ProviderStatus::one( $actor, 'fake-shop' );
					self::fail( 'viewer without #22 must be refused' );
				} catch ( CourseException $e ) {
					self::assertSame( 'ccap_forbidden', $e->error_code );
				}
			}
		}
		$admin = ProviderStatus::one( Actor::user( $this->admin ), 'fake-shop' );
		self::assertArrayHasKey( 'skipped', $admin, '#20 sees A-fields' );
		self::assertSame( array( 'count_30d', 'by_reason' ), array_keys( $admin['skipped'] ) );
		try {
			ProviderStatus::one( Actor::user( $this->admin ), 'no-such-provider' );
			self::fail( 'unknown provider' );
		} catch ( CourseException $e ) {
			self::assertSame( 'ccap_not_found', $e->error_code );
		}

		$anon = self::rest( 0, '/integrations' );
		self::assertSame( 401, $anon->get_status() );
		self::assertSame( 'ccap_auth_required', $anon->get_data()['code'] );
		$learner = self::rest( $this->learner, '/integrations' );
		self::assertSame( 403, $learner->get_status() );
		self::assertSame( 403, self::rest( $this->learner, '/integrations/fake-shop' )->get_status() );
		$support = self::rest( $this->support, '/integrations' );
		self::assertSame( 200, $support->get_status() );
		self::assertSame( 'no-store, private', $support->get_headers()['Cache-Control'] );
		self::assertSame( '1.0', $support->get_data()['schema_version'] );
		self::assertContains( 'fake-shop', array_column( $support->get_data()['items'], 'provider_id' ) );
		self::assertNotContains( 'pass-captain', array_column( $support->get_data()['items'], 'provider_id' ), 'not installed partners only with filter=all (E-256)' );
		self::assertContains( 'pass-captain', array_column( self::rest( $this->support, '/integrations', array( 'filter' => 'all' ) )->get_data()['items'], 'provider_id' ) );
		$one = self::rest( $this->support, '/integrations/fake-shop' );
		self::assertSame( 200, $one->get_status() );
		self::assertArrayNotHasKey( 'skipped', $one->get_data() );
		self::assertArrayHasKey( 'skipped', self::rest( $this->admin, '/integrations/fake-shop' )->get_data() );
		$missing = self::rest( $this->support, '/integrations/no-such-provider' );
		self::assertSame( 404, $missing->get_status() );
		self::assertSame( 'ccap_not_found', $missing->get_data()['code'] );
		self::assertSame( 404, self::rest( $this->support, '/integrations/Bad_ID' )->get_status(), 'invalid ID never reaches the code' );
	}

	/**
	 * PST-003 (R0-34 §2.6, FIN-INV-08, R0-17): no cross-plugin data access
	 * and no personal data in any output.
	 *
	 * @group PST-003
	 */
	public function test_PST_003_no_cross_plugin_access_and_no_personal_data(): void {
		update_option( 'woocommerce_canary_settings', self::CANARY_OPTION );
		update_option( 'vcap_canary_settings', self::CANARY_OPTION );
		$fake   = new FakeConnector();
		$client = $this->connect( $fake );
		$this->traffic( $fake, $client );

		global $wpdb;
		$queries = array();
		$options = array();
		$sql     = static function ( string $query ) use ( &$queries ): string {
			$queries[] = $query;
			return $query;
		};
		$hooks   = static function ( string $hook ) use ( &$options ): void {
			if ( str_starts_with( $hook, 'pre_option_' ) ) {
				$options[] = substr( $hook, 11 );
			}
		};
		add_filter( 'query', $sql );
		add_action( 'all', $hooks );
		wp_cache_flush();
		$outputs = array(
			wp_json_encode( ProviderStatus::all( Actor::user( $this->admin ), false ) ),
			wp_json_encode( self::rest( $this->admin, '/integrations', array( 'filter' => 'all' ) )->get_data() ),
			wp_json_encode( self::rest( $this->support, '/integrations/fake-shop' )->get_data() ),
			implode( "\n", OpsCommand::execute( 'integrations providers', array(), array( 'all' => '' ), Actor::cli() )['lines'] ),
		);
		remove_filter( 'query', $sql );
		remove_action( 'all', $hooks );
		wp_set_current_user( $this->admin );
		$outputs[] = OpsScreen::html(
			array(
				'area'   => 'integrations',
				'filter' => 'all',
			)
		);

		// Own tables and WordPress core tables; on multisite also the network tables
		// core reads for capability checks (`sitemeta` site_admins, MS-*).
		$allowed = '/^(' . preg_quote( $wpdb->prefix, '/' ) . '(ccap_[a-z_]+|options|users|usermeta|posts|postmeta)|' . preg_quote( $wpdb->base_prefix, '/' ) . '(sitemeta|site|blogs|blogmeta))$/';
		foreach ( $queries as $query ) {
			preg_match_all( '/(?:FROM|JOIN|INTO|UPDATE)\s+`?(' . preg_quote( $wpdb->prefix, '/' ) . '[a-z0-9_]+)`?/i', $query, $m );
			foreach ( $m[1] as $table ) {
				self::assertMatchesRegularExpression( $allowed, $table, 'only own tables: ' . $query );
			}
			self::assertDoesNotMatchRegularExpression( '/woocommerce|wc_|vcap|wpac|voucher|affiliate/i', $query );
		}
		self::assertNotEmpty( $queries );
		foreach ( array_unique( $options ) as $option ) {
			self::assertDoesNotMatchRegularExpression( '/^(woocommerce|wc_|vcap|wpac|voucher|affiliate|workflow|form_captain|review_captain|pass_captain)/', $option, 'no partner option read: ' . $option );
		}
		foreach ( $outputs as $output ) {
			self::assertStringNotContainsString( self::CANARY_OPTION, (string) $output );
			self::assertStringNotContainsString( self::CANARY_MAIL, (string) $output );
			self::assertStringNotContainsString( 'canary-ref-5521', (string) $output, 'no source reference' );
			self::assertStringNotContainsString( 'user:' . $this->learner, (string) $output );
			self::assertStringNotContainsString( 'secret@example.org', (string) $output, 'no exception text of the connector' );
			self::assertStringNotContainsString( '"payload"', (string) $output );
		}
	}

	/**
	 * PST-004 (INT-052, E-587): PHP, REST and CLI return the same records.
	 *
	 * @group PST-004
	 */
	public function test_PST_004_same_record_on_every_path(): void {
		$fake   = new FakeConnector();
		$client = $this->connect( $fake );
		$this->traffic( $fake, $client );
		$php   = ProviderStatus::all( Actor::user( $this->admin ), false );
		$rest  = self::rest( $this->admin, '/integrations', array( 'filter' => 'all' ) )->get_data()['items'];
		$cli   = json_decode(
			OpsCommand::execute(
				'integrations providers',
				array(),
				array(
					'all'    => '',
					'format' => 'json',
				),
				Actor::cli()
			)['lines'][0],
			true
		);
		$strip = static fn( array $records ): array => array_map(
			static function ( array $record ): array {
				unset( $record['checked_at'] );
				return $record;
			},
			$records
		);
		self::assertSame( $strip( $php ), $strip( json_decode( (string) wp_json_encode( $rest ), true ) ) );
		self::assertSame( $strip( json_decode( (string) wp_json_encode( $php ), true ) ), $strip( $cli ) );
		$text = OpsCommand::execute( 'integrations providers', array(), array(), Actor::cli() );
		self::assertSame( 0, $text['exit'] );
		self::assertStringContainsString( 'fake-shop', implode( "\n", $text['lines'] ) );
		self::assertStringContainsString( 'contract=0.1.0', implode( "\n", $text['lines'] ) );
	}

	/**
	 * PST-005 (R0-34 §3.2): admin page "Suite provider status".
	 *
	 * @group PST-005
	 */
	public function test_PST_005_admin_view(): void {
		$fake    = new FakeConnector();
		$client  = $this->connect( $fake );
		$traffic = $this->traffic( $fake, $client );
		wp_set_current_user( $this->support );
		$html = OpsScreen::html( array( 'area' => 'integrations' ) );
		self::assertStringContainsString( 'Suite provider status', $html );
		self::assertStringContainsString( 'Last accepted event', $html );
		self::assertStringContainsString( 'Last command received', $html );
		self::assertStringContainsString( 'Last error and correlation ID', $html );
		self::assertStringContainsString( $traffic['correlation'], $html );
		self::assertStringContainsString( 'Course Captain 0.1.0', $html );
		self::assertStringContainsString( 'Connector supports &gt;=0.1 &lt;2.0', $html );
		self::assertStringContainsString( 'partner_error', $html );
		self::assertStringNotContainsString( self::CANARY_MAIL, $html );
		self::assertStringNotContainsString( 'canary-ref-5521', $html );
		self::assertStringNotContainsString( 'name="op" value="connector_enable"', $html, 'support has no actions' );
		wp_set_current_user( $this->learner );
		try {
			OpsScreen::html( array( 'area' => 'integrations' ) );
			self::fail( 'learner must not see the page' );
		} catch ( CourseException $e ) {
			self::assertSame( 'ccap_forbidden', $e->error_code );
		}
	}

	/**
	 * PST-006 (AB-9, INT-045, E-585): flapping states write at most one
	 * audit entry per state in 10 minutes; the action fires every time.
	 *
	 * @group PST-006
	 */
	public function test_PST_006_status_audit_damper(): void {
		$fired = 0;
		add_action(
			'course_captain_connector_status_changed',
			static function () use ( &$fired ): void {
				++$fired;
			}
		);
		$fake = new FakeConnector();
		$this->connect( $fake );
		$service = ConnectorRecovery::current();
		for ( $i = 0; $i < 5; $i++ ) {
			$service->pause( Actor::cli(), 'fake-shop', 'Flapping test number ' . $i );
			$service->resume( Actor::cli(), 'fake-shop' );
		}
		$db     = Database::current();
		$audits = static fn(): array => array_map(
			static fn( array $row ): array => json_decode( (string) $row['context'], true ),
			$db->rows( $db->prepare( 'SELECT context FROM `' . $db->table( 'ccap_audit_log' ) . "` WHERE action = 'integration_status_changed' AND object_id = %s ORDER BY id", 'fake-shop' ) )
		);
		$rows   = $audits();
		self::assertGreaterThanOrEqual( 10, $fired, 'the action fires on every change' );
		$by_to = array_count_values( array_column( $rows, 'to' ) );
		self::assertLessThanOrEqual( 1, $by_to['degraded'] ?? 0 );
		self::assertLessThanOrEqual( 1, $by_to['connected'] ?? 0 );

		// After the window the next entry carries the number of suppressed changes.
		$store = get_option( ConnectorRegistry::AUDIT_DAMP_OPTION );
		foreach ( $store['fake-shop'] as $state => $entry ) {
			$store['fake-shop'][ $state ]['at'] = (int) $entry['at'] - ConnectorRegistry::AUDIT_DAMP_WINDOW - 1;
		}
		update_option( ConnectorRegistry::AUDIT_DAMP_OPTION, $store, false );
		$service->pause( Actor::cli(), 'fake-shop', 'After the window' );
		$last = $audits()[ count( $audits() ) - 1 ];
		self::assertSame( 'degraded', $last['to'] );
		self::assertSame( 4, $last['suppressed'] );
		self::assertFalse( wp_load_alloptions()[ ConnectorRegistry::AUDIT_DAMP_OPTION ] ?? false, 'not autoloaded' );
		self::assertContains( ConnectorRegistry::AUDIT_DAMP_OPTION, \CourseCaptain\Kernel\UninstallManifest::OPTIONS );
	}

	/**
	 * PST-007 (IA-02, INT-029, E-586): at most 10 connection tests per
	 * connector and hour from the admin; the CLI stays available.
	 *
	 * @group PST-007
	 */
	public function test_PST_007_connection_test_rate_limit(): void {
		$fake = new FakeConnector();
		$this->connect( $fake );
		$other = new FakeConnector( 'other-shop' );
		$this->connect( $other );
		$admin = Actor::user( $this->admin );
		for ( $i = 0; $i < ConnectorRegistry::TESTS_PER_HOUR; $i++ ) {
			self::assertTrue( ConnectorRegistry::instance()->test( $admin, 'fake-shop' )['ok'] );
		}
		try {
			ConnectorRegistry::instance()->test( $admin, 'fake-shop' );
			self::fail( '11th test must be limited' );
		} catch ( CourseException $e ) {
			self::assertSame( 'ccap_rate_limited', $e->error_code );
			self::assertSame( 429, $e->status );
			self::assertSame( 'integration_action', $e->data['bucket'] );
			self::assertGreaterThan( 0, $e->data['retry_after'] );
		}
		self::assertTrue( ConnectorRegistry::instance()->test( $admin, 'other-shop' )['ok'], 'per connector' );
		self::assertTrue( ConnectorRegistry::instance()->test( Actor::cli(), 'fake-shop' )['ok'], 'CLI is not limited' );
		wp_set_current_user( $this->admin );
		$out = OpsScreen::process(
			array(
				'op'        => 'connector_test',
				'connector' => 'fake-shop',
				'_wpnonce'  => wp_create_nonce( 'ccap_ops_connector_test' ),
			),
			$this->admin
		);
		self::assertSame( 'ccap_rate_limited', $out['result'] );
	}
}
