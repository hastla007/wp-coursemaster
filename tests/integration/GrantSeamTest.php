<?php
/**
 * P2: R3-07 follow-up — `grant.*` 1.1 (course_uid, reason) and the connector query `grant` (E-830, E-831).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Access\GrantService;
use CourseCaptain\Access\GrantTransitions;
use CourseCaptain\Connector\ConnectorClient;
use CourseCaptain\Connector\ConnectorRegistry;
use CourseCaptain\Contract\Api;
use CourseCaptain\Course\ObjectIdentity;
use CourseCaptain\Event\EventCatalog;
use CourseCaptain\Event\OutboxDispatcher;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Storage\Database;
use CourseCaptain\Tests\Support\FakeConnector;
use WP_Error;

/**
 * Real tables, fake connectors.
 *
 * @group P2
 * @group R3-07
 */
final class GrantSeamTest extends SchemaTestCase {

	/**
	 * Administrator.
	 *
	 * @var int
	 */
	private int $admin = 0;

	/**
	 * Learner.
	 *
	 * @var int
	 */
	private int $learner = 0;

	/**
	 * Course.
	 *
	 * @var int
	 */
	private int $course = 0;

	/**
	 * Fixture.
	 *
	 * @return void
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
				'post_title'  => 'Seam course',
				'post_author' => $this->admin,
			)
		);
		PolicyService::flush();
	}

	/**
	 * Clean up.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		ConnectorRegistry::reset();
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
	 * Course UID (created on demand like every public reference).
	 *
	 * @return string
	 */
	private function course_uid(): string {
		$uid = GrantService::course_uid( Database::current(), $this->course );
		self::assertIsString( $uid );
		self::assertMatchesRegularExpression( '/^[0-9a-f]{8}-[0-9a-f]{4}-/', $uid );
		self::assertSame( $uid, ( new ObjectIdentity( Database::current() ) )->uid_of( 'course', $this->course ) );
		return $uid;
	}

	/**
	 * `grant.*` 1.1: payload and envelope carry the course UID, the payload the
	 * reason code of the transition; free text never leaves the core.
	 *
	 * @return void
	 */
	public function test_grant_events_carry_course_uid_and_reason(): void {
		$this->assertTrue( ( new Api() )->supports( 'events.catalog.1_1' ) );
		$this->assertSame( '1.1', EventCatalog::VERSION );
		$fake = new FakeConnector();
		$this->connect( $fake );
		$admin = Actor::user( $this->admin );
		$grant = GrantService::current()->grant_manual( $admin, $this->learner, $this->course, wp_generate_uuid4(), 'Freitext mit Begruendung' );
		GrantService::current()->transition( $admin, $grant, GrantTransitions::SUSPENDED, 'manual_suspended', true );
		GrantService::current()->transition( $admin, $grant, GrantTransitions::ACTIVE, 'Wieder freigegeben von Frau X', true );
		GrantService::current()->transition( $admin, $grant, GrantTransitions::REVOKED, 'manual_revoked', true );
		OutboxDispatcher::current()->dispatch();
		$this->assertCount( 5, $fake->received );
		$uid     = $this->course_uid();
		$reasons = array();
		$types   = array();
		foreach ( $fake->received as $envelope ) {
			$types[] = $envelope['event_type'];
			$this->assertSame( '1.1', $envelope['schema_version'] );
			$this->assertSame( $uid, $envelope['course_uid'] );
			$this->assertSame( $uid, $envelope['payload']['course_uid'] );
			$this->assertSame( array(), EventCatalog::validate( $envelope ) );
			$reasons[] = $envelope['payload']['reason'];
		}
		$this->assertSame( array( 'grant.created', 'grant.activated', 'grant.suspended', 'grant.resumed', 'grant.revoked' ), $types );
		$this->assertSame( array( 'manual_grant', 'manual_grant', 'manual_suspended', 'other', 'manual_revoked' ), $reasons );
		$this->assertStringNotContainsString( 'Frau X', (string) wp_json_encode( $fake->received ) );
		$this->assertStringNotContainsString( 'Freitext', (string) wp_json_encode( $fake->received ) );
	}

	/**
	 * Public reason codes.
	 *
	 * @return void
	 */
	public function test_public_reason(): void {
		$this->assertNull( GrantService::public_reason( null ) );
		$this->assertNull( GrantService::public_reason( '' ) );
		$this->assertSame( 'order_refunded', GrantService::public_reason( 'order_refunded' ) );
		$this->assertSame( 'other', GrantService::public_reason( 'Erstattet am 3.12.' ) );
		$this->assertSame( 'other', GrantService::public_reason( str_repeat( 'a', 65 ) ) );
		$this->assertSame( 'other', GrantService::public_reason( 42 ) );
	}

	/**
	 * Query `grant`: own source with reference, grant subscriber without it,
	 * anyone else gets the same 404 as an unknown UID (IDOR).
	 *
	 * @return void
	 */
	public function test_grant_query_scope_idor(): void {
		$this->assertTrue( ( new Api() )->supports( 'connectors.grant_query.v1' ) );
		$db  = Database::current();
		$own = $this->connect( new FakeConnector() );
		$own->command(
			array(
				'command'         => 'grant.create',
				'schema_version'  => '1.0',
				'idempotency_key' => 'order-700-a',
				'payload'         => array(
					'source_type'      => 'fake',
					'source_reference' => 'order:700',
					'user_id'          => $this->learner,
					'course_id'        => $this->course,
				),
			)
		);
		$fake_uid = (string) $db->scalar( 'SELECT uid FROM `' . $db->table( 'ccap_grant' ) . "` WHERE source_type = 'fake' AND source_id = 'order:700'" );
		$this->assertNotSame( '', $fake_uid );
		$foreign_uid = $db->uuid();
		$db->insert(
			'ccap_grant',
			array(
				'uid'         => $foreign_uid,
				'user_id'     => $this->learner,
				'course_id'   => $this->course,
				'status'      => 'active',
				'source_type' => 'other_shop',
				'source_id'   => 'order:999',
			),
			array( 'created_at', 'updated_at' )
		);

		// Own source: full answer including the source reference.
		$answer = $own->query( 'grant', array( 'grant_uid' => $fake_uid ) );
		$this->assertIsArray( $answer );
		$this->assertSame( '1.0', $answer['schema_version'] );
		$grant = $answer['grant'];
		$this->assertSame( array( $fake_uid, 'active', $this->course_uid(), $this->course, 'fake', 'order:700', 'user:' . $this->learner ), array( $grant['grant_uid'], $grant['status'], $grant['course_uid'], $grant['course_id'], $grant['source_type'], $grant['source_reference'], $grant['user_ref'] ) );
		$this->assertArrayHasKey( 'reason', $grant );
		// Upper-case UID is the same grant.
		$this->assertSame( $fake_uid, $own->query( 'grant', array( 'grant_uid' => strtoupper( $fake_uid ) ) )['grant']['grant_uid'] );

		// The fake connector also subscribes to grant.*: foreign grants without source reference.
		$foreign = $own->query( 'grant', array( 'grant_uid' => $foreign_uid ) );
		$this->assertIsArray( $foreign );
		$this->assertSame( 'other_shop', $foreign['grant']['source_type'] );
		$this->assertArrayNotHasKey( 'source_reference', $foreign['grant'] );
		$this->assertArrayNotHasKey( 'source_line', $foreign['grant'] );

		// Source only, no event subscription: only its own grants; others look unknown (IDOR).
		$source_only = $this->connect( new FakeConnector( 'source-only', '>=0.1 <2.0', 'active', array( 'grant_source' ), array() ) );
		$this->assertIsArray( $source_only->query( 'grant', array( 'grant_uid' => $fake_uid ) ), 'same source type fake' );
		$denied = $source_only->query( 'grant', array( 'grant_uid' => $foreign_uid ) );
		$this->assertInstanceOf( WP_Error::class, $denied );
		$unknown = $source_only->query( 'grant', array( 'grant_uid' => $db->uuid() ) );
		$this->assertInstanceOf( WP_Error::class, $unknown );
		$this->assertSame( array( $unknown->get_error_code(), $unknown->get_error_data() ), array( $denied->get_error_code(), $denied->get_error_data() ), 'no oracle' );
		$this->assertSame( 'ccap_not_found', $denied->get_error_code() );

		// A connector with a declared but unused adapter and no capability is no source.
		$neither = $this->connect( new FakeConnector( 'neither', '>=0.1 <2.0', 'active', array( 'event_subscriber' ), array( 'course.*' => '1' ) ) );
		$this->assertSame( 'ccap_not_found', $neither->query( 'grant', array( 'grant_uid' => $fake_uid ) )->get_error_code() );

		// Disabled connector and invalid UID.
		ConnectorRegistry::instance()->disable( Actor::cli(), 'fake-shop' );
		$this->assertSame( 'ccap_feature_unavailable', $own->query( 'grant', array( 'grant_uid' => $fake_uid ) )->get_error_code() );
		$this->assertSame( 'ccap_validation_failed', $source_only->query( 'grant', array( 'grant_uid' => 'order:700' ) )->get_error_code() );
		$this->assertSame( 'ccap_validation_failed', $source_only->query( 'grant' )->get_error_code() );
	}
}
