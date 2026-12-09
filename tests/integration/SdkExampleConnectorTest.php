<?php
/**
 * SUITE-111 / SEAM-110: the SDK example connector under
 * docs/sdk/example-connector/ registers through the real
 * `course_captain_register_connectors_v1` action and receives an event
 * through the real outbox, so the example in the SDK guide cannot rot.
 *
 * Test catalogue SDK-001…SDK-003, documented in docs/r3/SUITE-111-SEAM-110-nachweis.md.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use AcmeCourseConnector\AcmeConnector;
use AcmeCourseConnector\Bootstrap;
use CourseCaptain\Access\GrantService;
use CourseCaptain\Connector\ConnectorClient;
use CourseCaptain\Connector\ConnectorRegistry;
use CourseCaptain\Connector\ConnectorSettings;
use CourseCaptain\Contract\Api;
use CourseCaptain\Event\OutboxDispatcher;
use CourseCaptain\Event\PermanentDeliveryError;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;

/**
 * Real tables, real registry, real outbox; the connector is the shipped example.
 *
 * @group SUITE-111
 * @group connectors
 */
final class SdkExampleConnectorTest extends SchemaTestCase {

	private const HOOK = 'course_captain_register_connectors_v1';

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
	 * Load the example plugin like WordPress would (plugin file only).
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		ConnectorRegistry::reset();
		require_once dirname( __DIR__, 2 ) . '/docs/sdk/example-connector/acme-course-connector.php';
		// The plugin file adds its callback when it is loaded; the WordPress
		// test case restores the hooks after each test, so add it again.
		if ( false === has_action( self::HOOK, array( Bootstrap::class, 'register' ) ) ) {
			add_action( self::HOOK, array( Bootstrap::class, 'register' ) );
		}
		delete_option( 'acme_course_connector_state' );
		$this->admin  = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->course = (int) wp_insert_post(
			array(
				'post_type'   => 'ccap_course',
				'post_status' => 'publish',
				'post_title'  => 'SDK example course',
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
		delete_option( 'acme_course_connector_state' );
		delete_option( ConnectorSettings::OPTION );
		parent::tear_down();
	}

	/**
	 * Grant access to a new learner (creates `grant.*` outbox events).
	 *
	 * @return int Learner ID.
	 */
	private function grant(): int {
		$learner = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		GrantService::current()->grant_manual( Actor::user( $this->admin ), $learner, $this->course, wp_generate_uuid4(), 'Test fixture: SDK example grant' );
		return $learner;
	}

	/**
	 * SDK-001: the example registers through the action of the plugin file,
	 * passes the handshake and is `active_compatible/not_enabled` until the
	 * operator enables it; settings and partner checks reach the core.
	 */
	public function test_SDK_001_example_registers_through_the_hook(): void {
		self::assertNotFalse( has_action( self::HOOK, array( Bootstrap::class, 'register' ) ), 'the plugin file hooks itself in' );
		ConnectorRegistry::instance()->boot();

		self::assertInstanceOf( ConnectorClient::class, Bootstrap::client() );
		self::assertSame( AcmeConnector::ID, Bootstrap::client()->connector_id() );
		self::assertSame( array(), ConnectorRegistry::instance()->rejected() );
		$status = ConnectorRegistry::instance()->status( AcmeConnector::ID );
		self::assertIsArray( $status );
		self::assertSame( array( 'active_compatible', 'not_enabled' ), array( $status['state'], $status['state_reason'] ) );
		self::assertSame( array( 'event_subscriber' ), $status['connector']['capabilities'] );

		$api = new Api();
		self::assertTrue( $api->supports( 'connectors.v1' ) );
		self::assertTrue( $api->supports( ConnectorSettings::FEATURE ) );
		self::assertTrue( $api->supports( ConnectorSettings::FEATURE_DX ) );
		$inspect = ConnectorSettings::inspect( AcmeConnector::ID );
		self::assertSame( array(), $inspect['dropped'], 'every field definition of the example is valid' );
		self::assertSame( array( 'log_limit', 'api_key' ), array_keys( $inspect['fields'] ) );
		self::assertTrue( $inspect['fields']['api_key']['secret'] );
		self::assertSame( 'COURSE_CAPTAIN_ACME_EXAMPLE_API_KEY', ConnectorSettings::constant_name( AcmeConnector::ID, 'api_key' ) );
		self::assertSame( array( 'api_key', 'events_received' ), array_column( ConnectorSettings::checks( AcmeConnector::ID ), 'id' ) );

		$enabled = ConnectorRegistry::instance()->enable( Actor::user( $this->admin ), AcmeConnector::ID );
		self::assertSame( array( 'connected', 'ok' ), array( $enabled['state'], $enabled['state_reason'] ) );
		self::assertTrue( (bool) ConnectorRegistry::instance()->test( Actor::cli(), AcmeConnector::ID )['ok'] );
	}

	/**
	 * SDK-002: after the opt-in the example receives `grant.*` events
	 * through the outbox; a redelivery and an older object version change
	 * nothing (at least once, ordered per object).
	 */
	public function test_SDK_002_example_receives_an_event_through_the_outbox(): void {
		ConnectorRegistry::instance()->boot();
		$this->grant();
		OutboxDispatcher::current()->dispatch();
		self::assertSame( array(), AcmeConnector::state()['log'], 'nothing reaches a connector before the opt-in' );

		ConnectorRegistry::instance()->enable( Actor::cli(), AcmeConnector::ID );
		$this->grant();
		OutboxDispatcher::current()->dispatch();
		$log = AcmeConnector::state()['log'];
		self::assertNotEmpty( $log );
		self::assertStringStartsWith( 'grant.', $log[0]['event_type'] );
		self::assertStringStartsWith( '1.', $log[0]['schema_version'] );
		self::assertMatchesRegularExpression( '/^[0-9a-f-]{36}$/', $log[0]['correlation_id'] );
		self::assertArrayNotHasKey( 'user_ref', $log[0], 'the example keeps no personal reference' );
		self::assertSame( 'delivery', ConnectorRegistry::instance()->status( AcmeConnector::ID )['last_success']['kind'] );

		$connector = ConnectorRegistry::instance()->get( AcmeConnector::ID );
		self::assertInstanceOf( AcmeConnector::class, $connector );
		$count = count( $log );
		$connector->handle(
			array(
				'event_id'       => $log[0]['event_id'],
				'event_type'     => $log[0]['event_type'],
				'schema_version' => $log[0]['schema_version'],
			)
		);
		self::assertCount( $count, AcmeConnector::state()['log'], 'a redelivered event is ignored' );
		$versions      = AcmeConnector::state()['versions'];
		$object        = (string) array_key_first( $versions );
		[ $type, $id ] = explode( ':', $object, 2 );
		$connector->handle(
			array(
				'event_id'       => wp_generate_uuid4(),
				'event_type'     => 'grant.suspended',
				'schema_version' => '1.1',
				'object_type'    => $type,
				'object_id'      => $id,
				'object_version' => $versions[ $object ] - 1,
			)
		);
		self::assertCount( $count, AcmeConnector::state()['log'], 'an older object version is dropped' );
	}

	/**
	 * SDK-003: the setting saved on the connector page reaches the
	 * connector (`ConnectorSettings::values()`), and an envelope without
	 * event ID is rejected as permanent error, not retried.
	 */
	public function test_SDK_003_settings_reach_the_connector(): void {
		ConnectorRegistry::instance()->boot();
		ConnectorRegistry::instance()->enable( Actor::cli(), AcmeConnector::ID );
		$saved = ConnectorSettings::save( Actor::cli(), AcmeConnector::ID, array( 'log_limit' => '1' ) );
		self::assertSame( array( 'log_limit' ), $saved['changed'] );
		self::assertSame( 1, ConnectorSettings::values( AcmeConnector::ID )['log_limit'] );
		$this->grant();
		$this->grant();
		OutboxDispatcher::current()->dispatch();
		self::assertCount( 1, AcmeConnector::state()['log'] );

		$connector = ConnectorRegistry::instance()->get( AcmeConnector::ID );
		self::assertInstanceOf( AcmeConnector::class, $connector );
		$this->expectException( PermanentDeliveryError::class );
		$connector->handle( array( 'event_type' => 'grant.created' ) );
	}
}
