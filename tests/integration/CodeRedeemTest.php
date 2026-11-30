<?php
/**
 * R-52 `POST /me/codes/redeem` and the connector capability
 * `code_redeemer` (E-500, E-501), reconciler target `failed` (E-503).
 *
 * Test catalogue CRD-001…CRD-007, documented in docs/r3/R3-04-nachweis.md.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Access\GrantReconciler;
use CourseCaptain\Connector\ConnectorClient;
use CourseCaptain\Connector\ConnectorRegistry;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Course\ObjectIdentity;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Learner\CodeRedeemRoutes;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Relations;
use CourseCaptain\Storage\Database;
use CourseCaptain\Tests\Support\FakeCodeRedeemer;
use CourseCaptain\Tests\Support\FakeConnector;
use CourseCaptain\Tests\Support\LifecycleSource;
use WP_Error;

/**
 * Real REST server, registry and grant tables; the redeemer is the
 * test-only {@see FakeCodeRedeemer}.
 *
 * @group R3-04
 * @group E-500
 */
final class CodeRedeemTest extends SchemaTestCase {

	private const ROUTE = '/course-captain/v1/me/codes/redeem';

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
	 * Second learner.
	 *
	 * @var int
	 */
	private int $other;

	/**
	 * Course.
	 *
	 * @var int
	 */
	private int $course;

	/**
	 * Redeemer under test.
	 *
	 * @var FakeCodeRedeemer
	 */
	private FakeCodeRedeemer $redeemer;

	/**
	 * Fixture.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		ConnectorRegistry::reset();
		$this->admin                    = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->learner                  = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->other                    = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->course                   = (int) wp_insert_post(
			array(
				'post_type'   => 'ccap_course',
				'post_status' => 'publish',
				'post_title'  => 'Code course',
				'post_author' => $this->admin,
			)
		);
		$this->redeemer                 = new FakeCodeRedeemer();
		$this->redeemer->default_course = $this->course;
		PolicyService::flush();
	}

	/**
	 * Clean up: drop the registry and the REST server holding R-52.
	 */
	public function tear_down(): void {
		ConnectorRegistry::reset();
		remove_all_actions( 'course_captain_register_connectors_v1' );
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Drop R-52 again.
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Register the redeemer (optionally enable it) and rebuild the REST server.
	 *
	 * @param bool $enable Operator opt-in.
	 * @return void
	 */
	private function connect( bool $enable = true ): void {
		$client = ConnectorRegistry::instance()->register( $this->redeemer );
		self::assertInstanceOf( ConnectorClient::class, $client );
		$this->redeemer->client = $client;
		if ( $enable ) {
			ConnectorRegistry::instance()->enable( Actor::cli(), $this->redeemer->id );
		}
		$this->rest_server();
	}

	/**
	 * Fresh REST server (routes depend on the registered connectors).
	 *
	 * @return \WP_REST_Server
	 */
	private function rest_server(): \WP_REST_Server {
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Fresh REST server.
		return rest_get_server();
	}

	/**
	 * R-52 through the REST server (incl. `rest_post_dispatch`).
	 *
	 * @param string      $code   Code.
	 * @param bool        $course Send the course UID.
	 * @param int|null    $user   Learner (null: fixture learner; 0: logged out).
	 * @param string|null $key    Idempotency key (null: new UUID, '': none).
	 * @return array{0: int, 1: array<string, mixed>}
	 */
	private function redeem( string $code, bool $course = true, ?int $user = null, ?string $key = null ): array {
		wp_set_current_user( $user ?? $this->learner );
		$request = new \WP_REST_Request( 'POST', self::ROUTE );
		$request->set_param( 'code', $code );
		if ( $course ) {
			$request->set_param( 'course_uid', $this->course_uid() );
		}
		$key = $key ?? wp_generate_uuid4();
		if ( '' !== $key ) {
			$request->set_header( 'Idempotency-Key', $key );
		}
		$response = apply_filters( 'rest_post_dispatch', rest_do_request( $request ), rest_get_server(), $request ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core filter.
		wp_set_current_user( 0 );
		return array( $response->get_status(), (array) $response->get_data() );
	}

	/**
	 * UID of the fixture course.
	 *
	 * @return string
	 */
	private function course_uid(): string {
		return (string) ( new ObjectIdentity( Database::current() ) )->uid_of( 'course', $this->course );
	}

	/**
	 * Grants of the redeemer's source as `status@user`.
	 *
	 * @return list<string>
	 */
	private function grants(): array {
		$db = Database::current();
		return array_map(
			static fn( array $row ): string => $row['status'] . '@' . $row['user_id'],
			$db->rows( 'SELECT status, user_id FROM `' . $db->table( 'ccap_grant' ) . "` WHERE source_type = 'fake' ORDER BY id" )
		);
	}

	/**
	 * Effective view access.
	 *
	 * @param int $user User.
	 * @return bool
	 */
	private function access( int $user ): bool {
		PolicyService::flush();
		return 'ok' === ( new Relations( Database::current() ) )->effective_access( $user, $this->course, 0, 'view' );
	}

	/**
	 * CRD-001 (E-500, E-430 pattern): the route exists only while a code
	 * redeemer is registered and answers `404 ccap_feature_unavailable`
	 * until the operator enables it, without calling the redeemer;
	 * registration rules of the capability `code_redeemer`.
	 *
	 * @group CRD-001
	 */
	public function test_CRD_001_route_only_with_a_redeemer(): void {
		self::assertArrayNotHasKey( self::ROUTE, $this->rest_server()->get_routes(), 'no redeemer, no route' );
		self::assertSame( array(), CodeRedeemRoutes::redeemers( false ) );

		// A plain grant source does not open the route.
		self::assertInstanceOf( ConnectorClient::class, ConnectorRegistry::instance()->register( new FakeConnector() ) );
		self::assertArrayNotHasKey( self::ROUTE, $this->rest_server()->get_routes() );

		$this->connect( false );
		self::assertArrayHasKey( self::ROUTE, rest_get_server()->get_routes() );
		self::assertSame( array( 'fake-codes' ), CodeRedeemRoutes::redeemers( false ) );
		self::assertSame( array(), CodeRedeemRoutes::redeemers( true ) );
		$this->redeemer->codes['GOOD-0001'] = 'grant';
		[ $status, $body ]                  = $this->redeem( 'GOOD-0001' );
		self::assertSame( array( 404, 'ccap_feature_unavailable' ), array( $status, $body['code'] ) );
		self::assertSame( array(), $this->redeemer->calls, 'no redeemer call while disabled' );

		ConnectorRegistry::instance()->enable( Actor::cli(), 'fake-codes' );
		self::assertSame( 200, $this->redeem( 'GOOD-0001' )[0] );
		ConnectorRegistry::instance()->disable( Actor::cli(), 'fake-codes', 'test' );
		self::assertSame( 404, $this->redeem( 'GOOD-0001' )[0] );
		self::assertTrue( $this->access( $this->learner ), 'disabling takes nothing back' );

		// `code_redeemer` needs the interface and the capability `grant_source`.
		$rejects = array(
			new FakeCodeRedeemer( 'codes-only', array( 'code_redeemer' ) ),
			new FakeConnector( 'not-a-redeemer', '>=0.1 <2.0', 'active', array( 'grant_source', 'code_redeemer' ) ),
		);
		foreach ( $rejects as $connector ) {
			$result = ConnectorRegistry::instance()->register( $connector );
			self::assertInstanceOf( WP_Error::class, $result );
			self::assertSame( 'invalid_capabilities', $result->get_error_data()['reason'] );
		}
	}

	/**
	 * CRD-002 (R0-19 §2.3): login required (401) and a mandatory
	 * `Idempotency-Key` (UUID, otherwise 428); an unknown course is 404.
	 *
	 * @group CRD-002
	 */
	public function test_CRD_002_login_and_idempotency_key(): void {
		$this->connect();
		$this->redeemer->codes['GOOD-0001'] = 'grant';
		self::assertSame( 401, $this->redeem( 'GOOD-0001', true, 0 )[0] );
		foreach ( array( '', 'not-a-uuid' ) as $key ) {
			[ $status, $body ] = $this->redeem( 'GOOD-0001', true, null, $key );
			self::assertSame( array( 428, 'ccap_idempotency_key_required' ), array( $status, $body['code'] ), $key );
		}
		self::assertSame( array(), $this->redeemer->calls );

		wp_set_current_user( $this->learner );
		$request = new \WP_REST_Request( 'POST', self::ROUTE );
		$request->set_param( 'code', 'GOOD-0001' );
		$request->set_param( 'course_uid', '00000000-0000-4000-8000-000000000000' );
		$request->set_header( 'Idempotency-Key', wp_generate_uuid4() );
		$response = rest_do_request( $request );
		wp_set_current_user( 0 );
		self::assertSame( 404, $response->get_status() );
		self::assertSame( 'ccap_not_found', $response->as_error()->get_error_code() );

		try {
			CodeRedeemRoutes::redeem( Actor::user( 0 ), 'GOOD-0001', null, wp_generate_uuid4() );
			self::fail( 'anonymous redemption accepted' );
		} catch ( CourseException $e ) {
			self::assertSame( array( 'ccap_auth_required', 401 ), array( $e->error_code, $e->status ) );
		}
		self::assertSame( array(), $this->grants() );
	}

	/**
	 * CRD-003: success through the redeemer's own grant source; a repeated
	 * key answers the stored result (`duplicate`, no second call); another
	 * request under the same key is 409; `pending` releases the key.
	 *
	 * @group CRD-003
	 */
	public function test_CRD_003_redeem_and_idempotency(): void {
		$this->connect();
		$this->redeemer->codes['GOOD-0001'] = 'grant';
		$this->redeemer->codes['WAIT-0001'] = 'pending';
		$key                                = wp_generate_uuid4();

		[ $status, $body ] = $this->redeem( 'GOOD-0001', true, null, $key );
		self::assertSame( 200, $status );
		self::assertSame( array( 'redeemed', 'created', $this->course_uid() ), array( $body['status'], $body['code'], $body['course_uid'] ) );
		self::assertCount( 1, $body['grant_uids'] );
		self::assertSame( array( 'active@' . $this->learner ), $this->grants() );
		self::assertTrue( $this->access( $this->learner ) );
		self::assertSame( $this->course, $this->redeemer->calls[0]['context']['course_id'] );
		self::assertMatchesRegularExpression( '/^[0-9a-f-]{36}$/', (string) $this->redeemer->calls[0]['context']['correlation_id'] );

		[ $status, $again ] = $this->redeem( 'GOOD-0001', true, null, $key );
		self::assertSame( 200, $status );
		self::assertSame( 'duplicate', $again['code'] );
		self::assertSame( $body['grant_uids'], $again['grant_uids'] );
		self::assertCount( 1, $this->redeemer->calls, 'stored answer, no second call' );

		[ $status, $conflict ] = $this->redeem( 'WAIT-0001', true, null, $key );
		self::assertSame( array( 409, 'ccap_idempotency_conflict' ), array( $status, $conflict['code'] ) );

		// Without a course the redeemer's target is reported.
		[ $status, $own ] = $this->redeem( 'GOOD-0001', false, $this->other );
		self::assertSame( array( 200, $this->course_uid() ), array( $status, $own['course_uid'] ) );

		$wait = wp_generate_uuid4();
		self::assertSame( 'pending', $this->redeem( 'WAIT-0001', true, null, $wait )[1]['status'] );
		self::assertSame( 'pending', $this->redeem( 'WAIT-0001', true, null, $wait )[1]['status'] );
		self::assertCount( 4, $this->redeemer->calls, 'pending releases the key' );
		$db = Database::current();
		self::assertSame( 0, (int) $db->scalar( $db->prepare( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_request_idempotency' ) . "` WHERE scope = 'code_redeem' AND idem_key = %s", $wait ) ) );
		self::assertStringNotContainsString( 'GOOD-0001', (string) $db->scalar( 'SELECT GROUP_CONCAT(CONCAT_WS("|", request_hash, response)) FROM `' . $db->table( 'ccap_request_idempotency' ) . '`' ), 'the code is never stored' );
	}

	/**
	 * CRD-004 (E-500): error mapping and isolation — a redeemer error is
	 * passed on with its status and `reason`; a foreign error code becomes
	 * `ccap_partner_error`; an exception or a broken answer becomes
	 * `503 ccap_temporarily_unavailable`; a failed request releases the key.
	 *
	 * @group CRD-004
	 */
	public function test_CRD_004_error_mapping_and_isolation(): void {
		$this->connect();
		$this->redeemer->codes['USED-0001'] = new WP_Error(
			'ccap_code_already_used',
			'used',
			array(
				'status'       => 409,
				'reason'       => 'used',
				'partner_code' => 'p-1',
				'secret'       => 'internal',
			)
		);
		$this->redeemer->codes['ODD-0001']  = new WP_Error( 'vendor_specific', 'odd', array( 'status' => 502 ) );
		$this->redeemer->codes['BOOM-0001'] = 'throw';
		$this->redeemer->codes['BAD-0001']  = 'broken';

		[ $status, $body ] = $this->redeem( 'NOPE-0001' );
		self::assertSame( array( 422, 'ccap_code_invalid', 'unknown' ), array( $status, $body['code'], $body['reason'] ) );
		self::assertNotSame( '', (string) $body['message'] );
		[ $status, $body ] = $this->redeem( 'USED-0001' );
		self::assertSame( array( 409, 'ccap_code_already_used', 'used' ), array( $status, $body['code'], $body['reason'] ) );
		self::assertStringNotContainsString( 'internal', (string) wp_json_encode( $body ), 'only whitelisted details' );
		[ $status, $body ] = $this->redeem( 'ODD-0001' );
		self::assertSame( array( 502, 'ccap_partner_error' ), array( $status, $body['code'] ) );
		foreach ( array( 'BOOM-0001', 'BAD-0001' ) as $code ) {
			[ $status, $body ] = $this->redeem( $code );
			self::assertSame( array( 503, 'ccap_temporarily_unavailable' ), array( $status, $body['code'] ), $code );
			self::assertStringNotContainsString( 'partner down', (string) wp_json_encode( $body ), 'no exception text' );
		}
		self::assertSame( array(), $this->grants() );

		$key = wp_generate_uuid4();
		self::assertSame( 422, $this->redeem( 'NOPE-0001', true, null, $key )[0] );
		$this->redeemer->codes['NOPE-0001'] = 'grant';
		self::assertSame( 200, $this->redeem( 'NOPE-0001', true, null, $key )[0], 'a rejected request released its key' );
	}

	/**
	 * CRD-005 (E-46, R0-19 §2.1): rate limit `code_redeem` per account,
	 * fail-closed: a broken counter store blocks with
	 * `503 limiter_unavailable`; blocked requests never reach the redeemer.
	 *
	 * @group CRD-005
	 */
	public function test_CRD_005_rate_limit_is_fail_closed(): void {
		$this->connect();
		for ( $i = 0; $i < CodeRedeemRoutes::PER_USER; $i++ ) {
			self::assertSame( 422, $this->redeem( 'WRONG-' . $i )[0] );
		}
		[ $status, $body ] = $this->redeem( 'WRONG-X' );
		self::assertSame( array( 429, 'ccap_rate_limited' ), array( $status, $body['code'] ) );
		self::assertSame( 'code_redeem', $body['details']['bucket'] );
		self::assertGreaterThan( 0, $body['retry_after'] );
		self::assertCount( CodeRedeemRoutes::PER_USER, $this->redeemer->calls );

		$break = static fn( string $sql ): string => str_contains( $sql, 'ccap_rate_limit' ) ? 'SELECT * FROM ccap_missing_table_x' : $sql;
		add_filter( 'query', $break );
		$GLOBALS['wpdb']->suppress_errors( true );
		[ $status, $body ] = $this->redeem( 'WRONG-Y', true, $this->other );
		$GLOBALS['wpdb']->suppress_errors( false );
		remove_filter( 'query', $break );
		self::assertSame( array( 503, 'ccap_temporarily_unavailable', 'limiter_unavailable' ), array( $status, $body['code'], $body['reason'] ) );
		self::assertCount( CodeRedeemRoutes::PER_USER, $this->redeemer->calls, 'blocked requests never reach the redeemer' );
	}

	/**
	 * CRD-006 (RBAC, E-431): a learner can neither enable the redeemer nor
	 * write another source through it; the redeemer's grants carry its own
	 * source type only.
	 *
	 * @group CRD-006
	 */
	public function test_CRD_006_rights(): void {
		$this->connect( false );
		try {
			ConnectorRegistry::instance()->enable( Actor::user( $this->learner ), 'fake-codes' );
			self::fail( 'learner enabled a connector' );
		} catch ( CourseException $e ) {
			self::assertSame( 'ccap_forbidden', $e->error_code );
		}
		ConnectorRegistry::instance()->enable( Actor::cli(), 'fake-codes' );
		$foreign = $this->redeemer->client?->command(
			array(
				'command'         => 'grant.create',
				'schema_version'  => '1.0',
				'idempotency_key' => 'foreign-source-0001',
				'payload'         => array(
					'source_type'      => 'manual',
					'source_reference' => 'x:1',
					'course_id'        => $this->course,
					'user_id'          => $this->learner,
				),
			)
		);
		self::assertInstanceOf( WP_Error::class, $foreign );
		self::assertSame( 'ccap_source_not_allowed', $foreign->get_error_code() );
		$this->redeemer->codes['GOOD-0001'] = 'grant';
		self::assertSame( 200, $this->redeem( 'GOOD-0001' )[0] );
		$db = Database::current();
		self::assertSame( array( 'fake' ), array_column( $db->rows( 'SELECT DISTINCT source_type FROM `' . $db->table( 'ccap_grant' ) . '`' ), 'source_type' ) );
	}

	/**
	 * CRD-007 (E-503, G-06): desired-grant target `failed` ends a pending
	 * grant; a missing grant is never created as `failed`; a later `revoked`
	 * leaves a failed grant alone (no `ignored` noise).
	 *
	 * @group CRD-007
	 * @group E-503
	 */
	public function test_CRD_007_reconciler_target_failed(): void {
		$source = new LifecycleSource();
		$sync   = static function ( string $reference, array $fields ) use ( $source ): array {
			$source->put( $reference, $fields );
			return GrantReconciler::current()->reconcile( $source, $source, $reference );
		};
		$db     = Database::current();
		$rows   = static fn( string $reference ): array => array_column( $db->rows( $db->prepare( 'SELECT status FROM `' . $db->table( 'ccap_grant' ) . "` WHERE source_type = 'lifecycle' AND source_id = %s ORDER BY id", $reference ) ), 'status' );
		$events = static fn( string $reference ): int => (int) $db->scalar( $db->prepare( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_grant_event' ) . '` e JOIN `' . $db->table( 'ccap_grant' ) . "` g ON g.id = e.grant_id WHERE g.source_type = 'lifecycle' AND g.source_id = %s", $reference ) );

		$first = $sync(
			'never',
			array(
				'user_id' => $this->learner,
				'courses' => array( $this->course ),
				'status'  => 'aborted',
			)
		);
		self::assertSame( 0, $first['created'] );
		self::assertSame( array(), $rows( 'never' ), 'never created as failed' );

		$sync(
			'p',
			array(
				'user_id' => $this->learner,
				'courses' => array( $this->course ),
				'status'  => 'waiting',
			)
		);
		self::assertSame( array( 'pending_confirmation' ), $rows( 'p' ) );
		self::assertFalse( $this->access( $this->learner ) );
		self::assertSame( 1, $sync( 'p', array( 'status' => 'aborted' ) )['changed'] );
		self::assertSame( array( 'failed' ), $rows( 'p' ) );
		self::assertSame( 'source_aborted', $db->scalar( $db->prepare( 'SELECT e.reason_code FROM `' . $db->table( 'ccap_grant_event' ) . '` e JOIN `' . $db->table( 'ccap_grant' ) . "` g ON g.id = e.grant_id WHERE g.source_type = 'lifecycle' AND g.source_id = %s ORDER BY e.id DESC LIMIT 1", 'p' ) ) );

		$before = $events( 'p' );
		$result = $sync( 'p', array( 'status' => 'withdrawn' ) );
		self::assertSame( array( 0, 0 ), array( $result['changed'], $result['ignored'] ) );
		self::assertSame( array( 'failed' ), $rows( 'p' ) );
		self::assertSame( $before, $events( 'p' ), 'no ignored noise' );
		self::assertFalse( $this->access( $this->learner ) );
	}
}
