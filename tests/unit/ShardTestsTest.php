<?php
/**
 * E-720…E-724: J-12 shard script (tools/ci/shard-tests.php).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Unit;

use CourseCaptain\Tools\Ci\ShardTests;

require_once dirname( __DIR__, 2 ) . '/tools/ci/shard-tests.php';

/**
 * Every integration test file lands in exactly one shard, deterministically.
 *
 * @group E-720
 */
final class ShardTestsTest extends TestCase {

	/**
	 * The real configurations: every discovered file in exactly one of three shards, no shard empty, same plan twice.
	 */
	public function test_repository_configurations_split_into_disjoint_complete_shards(): void {
		$root    = dirname( __DIR__, 2 );
		$weights = json_decode( (string) file_get_contents( $root . '/tools/ci/integration-weights.json' ), true );
		self::assertIsArray( $weights );
		foreach ( array( 'phpunit-integration.xml.dist', 'phpunit-integration-multisite.xml.dist' ) as $config ) {
			$files = ShardTests::discover( $root . '/' . $config );
			self::assertContains( 'tests/integration/ConcurrencyGaps2Test.php', $files );
			self::assertContains( 'tests/integration/CompatibilityNamesTest.php', $files );
			$glob = glob( $root . '/tests/integration/*Test.php' );
			self::assertSame( count( false === $glob ? array() : $glob ), count( $files ), $config );

			$plan = ShardTests::split( ShardTests::weigh( $root, $files, $weights ), 3 );
			self::assertCount( 3, $plan );
			$all = array_merge( ...$plan );
			sort( $all );
			self::assertSame( $files, $all, 'each file exactly once' );
			foreach ( $plan as $list ) {
				self::assertNotSame( array(), $list );
			}
			self::assertSame( $plan, ShardTests::split( ShardTests::weigh( $root, array_reverse( $files ), $weights ), 3 ), 'input order does not matter' );
		}
	}

	/**
	 * Longest file first onto the lightest shard; ties by path and lower shard.
	 */
	public function test_split_is_greedy_and_deterministic(): void {
		$plan = ShardTests::split(
			array(
				'd.php' => 1.0,
				'a.php' => 5.0,
				'c.php' => 2.0,
				'b.php' => 2.0,
				'e.php' => 4.0,
			),
			2
		);
		// a(5) → 1; e(4) → 2; b(2) → 2 (4 < 5); c(2) → 1 (5 < 6); d(1) → 2 (6 < 7).
		self::assertSame( array( array( 'a.php', 'c.php' ), array( 'b.php', 'd.php', 'e.php' ) ), $plan );

		$this->expectException( \InvalidArgumentException::class );
		ShardTests::split( array( 'a.php' => 1.0 ), 2 );
	}

	/**
	 * New files without a measured weight count as test methods × mean seconds per test.
	 */
	public function test_unknown_files_are_weighted_by_test_count(): void {
		$root = dirname( __DIR__, 2 );
		$w    = ShardTests::weigh(
			$root,
			array( 'tests/integration/ConcurrencyGaps2Test.php' ),
			array(
				'files'    => array(),
				'per_test' => 2.0,
			)
		);
		$n    = ShardTests::count_tests( (string) file_get_contents( $root . '/tests/integration/ConcurrencyGaps2Test.php' ) );
		self::assertGreaterThan( 5, $n );
		self::assertEqualsWithDelta( 2.0 * $n, $w['tests/integration/ConcurrencyGaps2Test.php'], 0.001 );
		self::assertSame( 3, ShardTests::count_tests( "function test_a() {}\nfunction testB( \$x ) {}\n/** @test */ function c() {}\nfunction helper() {}" ) );
	}

	/**
	 * The completeness check reports missing, duplicate and unknown tests and empty shards.
	 */
	public function test_compare_reports_every_gap(): void {
		$full = ShardTests::parse_list( "PHPUnit 9\n\nAvailable test(s):\n - A::x\n - A::y\n - B::z\"set 1\"\n - B::z\"set 2\"\n" );
		self::assertSame( array( 'A::x', 'A::y', 'B::z"set 1"', 'B::z"set 2"' ), $full );

		self::assertSame(
			array(
				'missing'   => array(),
				'duplicate' => array(),
				'unknown'   => array(),
				'empty'     => array(),
			),
			ShardTests::compare( $full, array( array( 'A::x', 'A::y' ), array( 'B::z"set 1"', 'B::z"set 2"' ) ) )
		);
		self::assertSame(
			array(
				'missing'   => array( 'B::z"set 2"' ),
				'duplicate' => array( 'A::x' ),
				'unknown'   => array( 'C::new' ),
				'empty'     => array( 3 ),
			),
			ShardTests::compare( $full, array( array( 'A::x', 'A::y', 'C::new' ), array( 'A::x', 'B::z"set 1"' ), array() ) )
		);
	}

	/**
	 * The shard configuration keeps every setting and group filter and lists only the shard's files.
	 */
	public function test_shard_config_keeps_settings_and_lists_only_the_shard(): void {
		$root = dirname( __DIR__, 2 );
		$xml  = ShardTests::shard_config( $root . '/phpunit-integration-multisite.xml.dist', array( 'tests/integration/MultisiteTest.php' ), '2/3' );
		$dom  = new \DOMDocument();
		self::assertTrue( $dom->loadXML( $xml ) );
		$top = $dom->documentElement; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
		self::assertNotNull( $top );
		self::assertSame( $root . '/tests/integration/bootstrap.php', $top->getAttribute( 'bootstrap' ) );
		self::assertSame( 'random', $top->getAttribute( 'executionOrder' ) );
		self::assertSame( 'true', $top->getAttribute( 'failOnRisky' ) );
		self::assertSame( 'WP_TESTS_MULTISITE', $dom->getElementsByTagName( 'const' )->item( 0 )?->getAttribute( 'name' ) );
		self::assertSame( 'ms-excluded', $dom->getElementsByTagName( 'group' )->item( 0 )?->textContent );
		self::assertSame( 1, $dom->getElementsByTagName( 'testsuite' )->length );
		self::assertSame( 0, $dom->getElementsByTagName( 'directory' )->length );
		$files = $dom->getElementsByTagName( 'file' );
		self::assertSame( 1, $files->length );
		self::assertSame( $root . '/tests/integration/MultisiteTest.php', $files->item( 0 )?->textContent );
	}
}
