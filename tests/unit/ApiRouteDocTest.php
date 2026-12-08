<?php
/**
 * PB-RV2-16: the route table in docs/API.md matches the route snapshot.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Unit;

/**
 * Runs the generator `tools/docs/api-routes-doc.php --check` and checks
 * that every snapshot route appears once per method.
 *
 * @group PB-RV2-16
 */
final class ApiRouteDocTest extends TestCase {

	/**
	 * The committed table is up to date (`--check`).
	 */
	public function test_PB_RV2_16_route_table_is_up_to_date(): void {
		$root = dirname( __DIR__, 2 );
		$out  = array();
		$code = 0;
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $root . '/tools/docs/api-routes-doc.php' ) . ' --check 2>&1', $out, $code ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- Test runs the repository generator.
		self::assertSame( 0, $code, implode( "\n", $out ) );
	}

	/**
	 * Every route and method of the snapshot has exactly one row; no extra rows;
	 * §6 no longer lists the WP-CLI or the general header as planned only.
	 */
	public function test_PB_RV2_16_rows_match_snapshot(): void {
		$root   = dirname( __DIR__, 2 );
		$routes = json_decode( (string) file_get_contents( $root . '/docs/api/routes.v1.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Repository file.
		$doc    = (string) file_get_contents( $root . '/docs/API.md' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Repository file.
		$want   = array();
		foreach ( (array) $routes as $route ) {
			foreach ( $route['methods'] as $method ) {
				$want[] = $method . ' ' . preg_replace( '#^/course-captain/v1#', '', $route['route'] );
			}
		}
		preg_match_all( '/^\| `([A-Z]+)` \| `([^`]+)` \|/m', $doc, $m, PREG_SET_ORDER );
		$have = array_map( static fn( array $row ): string => $row[1] . ' ' . $row[2], $m );
		sort( $want );
		sort( $have );
		self::assertSame( $want, $have );
		self::assertContains( 'GET /course-templates', $have );
		self::assertContains( 'POST /courses/(?P<id>\d+)/duplicate', $have );
		$planned = substr( $doc, (int) strpos( $doc, '## 6. Geplant' ), 2000 );
		self::assertStringNotContainsString( 'WP-CLI `wp course-captain', $planned );
	}
}
