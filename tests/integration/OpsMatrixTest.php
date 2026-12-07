<?php
/**
 * FLOW-203: OPS-01…10 over the standalone and connector matrix with the
 * binding R0-14 thresholds (docs/r3/MESSKONZEPT.md §3, §4; owner decision 11,
 * E-846/E-847).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Connector\ConnectorRegistry;
use CourseCaptain\Event\OutboxDispatcher;
use CourseCaptain\Kernel\SiteIdentity;
use CourseCaptain\Notification\NotificationService;
use CourseCaptain\Notification\OutboundMode;
use CourseCaptain\Ops\Diagnostics;
use CourseCaptain\Ops\HealthChecks;
use CourseCaptain\Ops\Metrics;
use CourseCaptain\Ops\OpsCommand;
use CourseCaptain\Ops\OpsStatus;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Tests\Support\FakeConnector;

/**
 * The matrix lives in the document; this test keeps document and code in
 * step and adds the cells no other test covered (connector on/off for the
 * operating surfaces, OPS-08 with a connector, OPS-10 outbound silence).
 *
 * @group FLOW-203
 * @group R3-09
 */
final class OpsMatrixTest extends SchemaTestCase {

	use CompatFixture;

	private const DOC = 'docs/r3/MESSKONZEPT.md';

	private const COLUMNS = array( 'Standalone', 'Connector', 'Deaktivierung', 'Upgrade', 'Sicherheit', 'Datenschutz', 'Last', 'Recovery' );

	/**
	 * Mail sink.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $sink = array();

	/**
	 * Fixture.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->install_fixture();
		$this->sink = array();
	}

	/**
	 * Clean up.
	 */
	public function tear_down(): void {
		remove_all_filters( 'pre_wp_mail' );
		remove_all_filters( 'course_captain_outbound_mode' );
		$this->remove_fixture_hooks();
		parent::tear_down();
	}

	/**
	 * Lines of the document.
	 *
	 * @return list<string>
	 */
	private static function doc(): array {
		$file = dirname( __DIR__, 2 ) . '/' . self::DOC;
		self::assertFileExists( $file );
		return (array) file( $file, FILE_IGNORE_NEW_LINES );
	}

	/**
	 * Cells of the table rows that start with the given prefix.
	 *
	 * @param string $prefix Row prefix, e.g. `| OPS-`.
	 * @return array<string, list<string>> First cell → remaining cells.
	 */
	private static function rows( string $prefix ): array {
		$out = array();
		foreach ( self::doc() as $line ) {
			if ( str_starts_with( $line, $prefix ) ) {
				$cells                     = array_map( 'trim', explode( '|', trim( $line, " |\t" ) ) );
				$out[ (string) $cells[0] ] = array_slice( $cells, 1 );
			}
		}
		return $out;
	}

	/**
	 * Value of a class constant (also private), via reflection.
	 *
	 * @param string $ref `Class::CONST`.
	 * @return mixed
	 */
	private static function constant_value( string $ref ) {
		[ $class, $name ] = explode( '::', $ref );
		self::assertTrue( class_exists( $class ), $class );
		$reflection = new \ReflectionClassConstant( $class, $name );
		return $reflection->getValue();
	}

	/**
	 * Every OPS case has a test or a reasoned `n/a` in every column, and
	 * every named test method exists (integration or unit suite).
	 *
	 * @group E-846
	 */
	public function test_FLOW_203_matrix_is_complete_and_every_test_exists(): void {
		$header = array_values( array_filter( self::doc(), static fn( string $l ): bool => str_starts_with( $l, '| Fall |' ) ) );
		self::assertCount( 1, $header );
		self::assertSame( array_merge( array( 'Fall' ), self::COLUMNS ), array_map( 'trim', explode( '|', trim( $header[0], " |\t" ) ) ) );
		$rows = self::rows( '| OPS-' );
		self::assertSame( array_map( static fn( int $i ): string => sprintf( 'OPS-%02d', $i ), range( 1, 10 ) ), array_keys( $rows ) );
		$root    = dirname( __DIR__, 2 ) . '/tests/';
		$missing = array();
		$tests   = 0;
		foreach ( $rows as $case => $cells ) {
			self::assertCount( count( self::COLUMNS ), $cells, $case );
			foreach ( $cells as $i => $cell ) {
				$where = $case . ' / ' . self::COLUMNS[ $i ];
				preg_match_all( '/`([A-Za-z0-9]+)::(test_[A-Za-z0-9_]+)`/', $cell, $refs, PREG_SET_ORDER );
				self::assertTrue( array() !== $refs || str_starts_with( $cell, 'n/a (' ), $where . ': a test or "n/a (reason)"' );
				self::assertStringNotContainsStringIgnoringCase( 'Lücke', $cell, $where );
				foreach ( $refs as $ref ) {
					++$tests;
					$file = is_file( $root . 'integration/' . $ref[1] . '.php' ) ? $root . 'integration/' . $ref[1] . '.php' : $root . 'unit/' . $ref[1] . '.php';
					if ( ! is_file( $file ) || 1 !== preg_match( '/function\s+' . preg_quote( $ref[2], '/' ) . '\s*\(/', (string) file_get_contents( $file ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local test file.
						$missing[] = $where . ': ' . $ref[1] . '::' . $ref[2];
					}
				}
			}
		}
		self::assertSame( array(), $missing, 'named tests exist' );
		self::assertGreaterThanOrEqual( 70, $tests, 'the matrix names real tests, not placeholders' );
	}

	/**
	 * Owner decision 11: the R0-14 thresholds are binding. Every value of
	 * MESSKONZEPT §3 equals its code constant; the open deviations (§3.1) are
	 * exactly the listed ones – a new deviation or a fixed one turns this red.
	 *
	 * @group E-846
	 * @group E-847
	 */
	public function test_FLOW_203_r0_14_thresholds_are_binding(): void {
		$thresholds = self::rows( '| T-' );
		self::assertCount( 12, $thresholds );
		foreach ( $thresholds as $id => $cells ) {
			self::assertSame( 1, preg_match( '/^`([^`]+)`$/', (string) $cells[2], $m ), $id . ': one code constant' );
			$expected = (string) $cells[1];
			$actual   = self::constant_value( $m[1] );
			self::assertSame( $expected, is_float( $actual ) ? rtrim( rtrim( number_format( $actual, 6, '.', '' ), '0' ), '.' ) : (string) $actual, $id . ' ' . $m[1] );
		}
		$deviations = self::rows( '| A-' );
		self::assertSame( array( 'A-01', 'A-02' ), array_keys( $deviations ) );
		foreach ( $deviations as $id => $cells ) {
			self::assertSame( 1, preg_match( '/^`([^`]+)`$/', (string) $cells[2], $m ), $id );
			self::assertSame( (string) $cells[1], (string) self::constant_value( $m[1] ), $id . ': deviation still as documented' );
			self::assertGreaterThan( (int) self::constant_value( 'CourseCaptain\Access\GroupService::LOCK_WAIT' ), (int) self::constant_value( $m[1] ), $id . ': still above the R0-14 value' );
		}
	}

	/**
	 * OPS-06 standalone, with a connector and with the connector switched off:
	 * the system status, the metrics, Site Health and the diagnostics stay
	 * readable, name the connector's state, keep the same check IDs, and the
	 * access the connector created stays in place (no mass revocation, no
	 * duplicate) when it is disabled.
	 *
	 * @group E-846
	 */
	public function test_FLOW_203_ops_surfaces_with_connector_on_and_off(): void {
		$cli        = Actor::cli();
		$standalone = OpsStatus::report( $cli );
		$ids        = array_column( $standalone['checks'], 'id' );
		self::assertSame( 'good', HealthChecks::test_connectors()['status'] );
		self::assertStringContainsString( 'No Course Captain connector', HealthChecks::test_connectors()['label'] );
		self::assertSame( 'ok', Metrics::collect( \CourseCaptain\Storage\Database::current() )['overall'] );

		// Connector on: a grant through the connector, its events delivered.
		$client  = $this->connect_fake( new FakeConnector( 'ops-shop' ) );
		$learner = (int) self::factory()->user->create();
		self::assertSame( 'created', $client->command( $this->grant_command( 'ops-a', 'order:ops', $learner ) )['code'] );
		OutboxDispatcher::current()->dispatch();
		$on = OpsStatus::report( $cli );
		self::assertSame( $ids, array_column( $on['checks'], 'id' ), 'same checks with a connector' );
		self::assertStringContainsString( '1 Course Captain connector', HealthChecks::test_connectors()['label'] );
		$metrics = array_column( Metrics::collect( \CourseCaptain\Storage\Database::current() )['metrics'], null, 'key' );
		self::assertSame( 'ok', $metrics['duplicates']['status'] );
		self::assertGreaterThanOrEqual( 1, $metrics['time_to_access']['value']['count'], 'the connector grant counts' );
		self::assertGreaterThanOrEqual( 1, $metrics['retry']['value']['sample'], 'its deliveries count' );
		$package = Diagnostics::current()->export( $cli );
		self::assertStringContainsString( 'ops-shop', $package['body'] );
		self::assertStringNotContainsString( (string) get_userdata( $learner )->user_email, $package['body'], 'no learner address in the diagnostics' );
		self::assertStringNotContainsString( 'order:ops', $package['body'], 'no source reference in the diagnostics' );

		// Connector off: surfaces still work, access stays, no duplicate.
		ConnectorRegistry::instance()->disable( $cli, 'ops-shop', 'FLOW-203' );
		$off = OpsStatus::report( $cli );
		self::assertSame( $ids, array_column( $off['checks'], 'id' ), 'same checks with the connector off' );
		self::assertSame( 1, self::count_rows( 'ccap_grant', "user_id = {$learner} AND status = 'active'" ), 'access stays in place' );
		$metrics = array_column( Metrics::collect( \CourseCaptain\Storage\Database::current() )['metrics'], null, 'key' );
		self::assertSame( 'ok', $metrics['duplicates']['status'] );
		self::assertNotSame( 'critical', HealthChecks::test_connectors()['status'] );
		self::assertSame( 0, OpsCommand::execute( 'metrics', array(), array(), $cli )['exit'] );
		self::assertSame( 'fail' === $standalone['overall'] ? 1 : 0, OpsCommand::execute( 'status', array(), array(), $cli )['exit'], 'status does not fail because the connector is off' );
	}

	/**
	 * OPS-08 with a connector: a grant created through the connector sends
	 * exactly one access mail; the same command again (replay) sends none.
	 *
	 * @group E-846
	 */
	public function test_FLOW_203_OPS_08_connector_grant_mails_once(): void {
		SiteIdentity::check();
		add_filter(
			'course_captain_outbound_mode',
			static fn(): array => array(
				'mode'          => OutboundMode::ON,
				'catch_address' => '',
				'warning'       => '',
			)
		);
		add_filter(
			'pre_wp_mail',
			function ( $value, $atts ) {
				unset( $value );
				$this->sink[] = (array) $atts;
				return true;
			},
			10,
			2
		);
		$client  = $this->connect_fake( new FakeConnector( 'mail-shop' ) );
		$learner = (int) self::factory()->user->create( array( 'user_email' => 'ops08-' . strtolower( wp_generate_password( 6, false ) ) . '@example.org' ) );
		$command = $this->grant_command( 'ops08', 'order:ops08', $learner );
		self::assertSame( 'created', $client->command( $command )['code'] );
		OutboxDispatcher::current()->dispatch();
		NotificationService::current()->process_queue();
		$to = static fn( array $sink ): int => count( array_filter( $sink, static fn( array $m ): bool => in_array( get_userdata( $learner )->user_email, (array) $m['to'], true ) || get_userdata( $learner )->user_email === $m['to'] ) );
		self::assertSame( 1, $to( $this->sink ), 'one access mail' );

		$again = $client->command( $command );
		self::assertNotSame( 'created', $again['code'] ?? '', 'replay creates nothing' );
		OutboxDispatcher::current()->dispatch();
		NotificationService::current()->process_queue();
		self::assertSame( 1, $to( $this->sink ), 'no second mail on replay' );
		self::assertSame( 1, self::count_rows( 'ccap_grant', "user_id = {$learner}" ) );
	}

	/**
	 * OPS-10 (Free only, no partner, no licence server): the operating
	 * surfaces – status, metrics, Site Health, diagnostics, CLI – make no
	 * outbound request and create no licence state.
	 *
	 * @group E-846
	 */
	public function test_FLOW_203_OPS_10_ops_surfaces_send_nothing(): void {
		$GLOBALS['ccap_test_http_requests'] = array();
		$cli                                = Actor::cli();
		OpsStatus::report( $cli );
		Metrics::report( $cli );
		Metrics::health();
		foreach ( array( 'test_storage', 'test_cron', 'test_outbox', 'test_migration', 'test_identity', 'test_connectors' ) as $test ) {
			HealthChecks::$test();
		}
		Diagnostics::current()->export( $cli );
		foreach ( array( 'status', 'metrics', 'outbox status', 'integrations status' ) as $command ) {
			OpsCommand::execute( $command, array(), array( 'format' => 'json' ), $cli );
		}
		self::assertSame( array(), $GLOBALS['ccap_test_http_requests'], 'no outbound request (LG-1)' );
		$licence = array_filter( self::own_options(), static fn( string $o ): bool => false !== stripos( $o, 'licen' ) );
		self::assertSame( array(), array_values( $licence ), 'no licence state' );
	}
}
