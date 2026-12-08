<?php
/**
 * R3-09 (Free-core part): the compatibility matrix in docs/KOMPATIBILITAET.md
 * matches code, plugin header, readme.txt and the CI matrix.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Unit;

/**
 * Static comparison (no WordPress needed): every machine-readable row of
 * the matrix is read back from its source; a drift in either direction is
 * red. CMX-001…CMX-004, documented in docs/r3/R3-09-nachweis.md.
 *
 * @group R3-09
 */
final class CompatibilityMatrixTest extends TestCase {

	/**
	 * Repository file.
	 *
	 * @param string $path Relative path.
	 * @return string
	 */
	private static function file( string $path ): string {
		$text = file_get_contents( dirname( __DIR__, 2 ) . '/' . $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local test fixture.
		self::assertIsString( $text, $path );
		return $text;
	}

	/**
	 * Matrix rows key => value.
	 *
	 * @return array<string, string>
	 */
	private static function matrix(): array {
		$doc = self::file( 'docs/KOMPATIBILITAET.md' );
		self::assertStringContainsString( '<!-- MATRIX-START -->', $doc );
		$part = explode( '<!-- MATRIX-END -->', explode( '<!-- MATRIX-START -->', $doc, 2 )[1], 2 )[0];
		$rows = array();
		foreach ( explode( "\n", $part ) as $line ) {
			if ( 1 === preg_match( '/^\| ([a-z_]+) \| ([^|]+) \|/', $line, $m ) ) {
				$rows[ $m[1] ] = trim( $m[2] );
			}
		}
		return $rows;
	}

	/**
	 * Value of a class constant from its source file.
	 *
	 * @param string $path File.
	 * @param string $name Constant.
	 * @return string
	 */
	private static function constant_in( string $path, string $name ): string {
		self::assertSame( 1, preg_match( '/const ' . $name . '\s*=\s*\'([^\']+)\'/', self::file( $path ), $m ), $name );
		return $m[1];
	}

	/**
	 * Comma-separated list.
	 *
	 * @param string $value Value.
	 * @return list<string>
	 */
	private static function items( string $value ): array {
		return array_map( 'trim', explode( ',', $value ) );
	}

	/**
	 * CMX-001: runtime minimums and WordPress window agree with
	 * Requirements, plugin header and readme.txt.
	 *
	 * @group CMX-001
	 */
	public function test_CMX_001_runtime_rows(): void {
		$m      = self::matrix();
		$req    = 'src/Kernel/Requirements.php';
		$header = self::file( 'course-captain.php' );
		$readme = self::file( 'readme.txt' );
		self::assertSame( self::constant_in( $req, 'MIN_PHP' ), $m['php_min'] );
		self::assertSame( self::constant_in( $req, 'MIN_WP' ), $m['wp_min'] );
		self::assertSame( self::constant_in( $req, 'MIN_MARIADB' ), $m['mariadb_min'] );
		self::assertSame( self::constant_in( $req, 'MIN_MYSQL' ), $m['mysql_min'] );
		self::assertSame( self::constant_in( $req, 'SUPPORTED_MARIADB' ), $m['mariadb_supported'] );
		self::assertSame( self::constant_in( $req, 'SUPPORTED_MYSQL' ), $m['mysql_supported'] );
		self::assertMatchesRegularExpression( '/Requires PHP:\s+' . preg_quote( rtrim( preg_replace( '/\.0$/', '', $m['php_min'] ) ?? '', '.' ), '/' ) . '\b/', $header );
		self::assertMatchesRegularExpression( '/Requires at least:\s+' . preg_quote( $m['wp_min'], '/' ) . '\b/', $header );
		self::assertMatchesRegularExpression( '/Requires at least: ' . preg_quote( $m['wp_min'], '/' ) . '\b/', $readme );
		self::assertMatchesRegularExpression( '/Tested up to: ' . preg_quote( $m['wp_tested'], '/' ) . '\b/', $readme );
	}

	/**
	 * CMX-002: schema, compat floor, contract version and feature list.
	 *
	 * @group CMX-002
	 */
	public function test_CMX_002_data_and_contract_rows(): void {
		$m = self::matrix();
		self::assertSame( self::constant_in( 'src/Storage/Schema.php', 'VERSION' ), $m['schema'] );
		self::assertSame( self::constant_in( 'src/Storage/Schema.php', 'COMPAT_MIN' ), $m['schema_compat_min'] );
		self::assertSame( 1, preg_match( "/define\( 'COURSE_CAPTAIN_CONTRACT_VERSION', '([^']+)' \)/", self::file( 'course-captain.php' ), $c ) );
		self::assertSame( $c[1], $m['contract'] );
		self::assertSame( 1, preg_match( '/function features\(\): array \{.*?return array\(([^)]*)\);/s', self::file( 'src/Contract/Api.php' ), $f ) );
		$features = array_map( static fn( string $v ): string => trim( $v, " '\t\n" ), explode( ',', $f[1] ) );
		self::assertSame( $features, self::items( $m['features'] ) );
	}

	/**
	 * CMX-003: partner states are exactly the constants of the registry.
	 *
	 * @group CMX-003
	 */
	public function test_CMX_003_connector_states(): void {
		$src = self::file( 'src/Connector/ConnectorRegistry.php' );
		$out = array();
		foreach ( array( 'NOT_INSTALLED', 'INACTIVE', 'ACTIVE_INCOMPATIBLE', 'ACTIVE_COMPATIBLE', 'CONNECTED', 'DEGRADED', 'FAILED' ) as $name ) {
			self::assertSame( 1, preg_match( '/const ' . $name . '\s*=\s*\'([a-z_]+)\'/', $src, $m ), $name );
			$out[] = $m[1];
		}
		self::assertSame( $out, self::items( self::matrix()['connector_states'] ) );
	}

	/**
	 * CMX-004: the CI rows of the sharded integration job (read-only parse).
	 *
	 * @group CMX-004
	 */
	public function test_CMX_004_ci_rows(): void {
		$ci = self::file( '.github/workflows/ci.yml' );
		// Since E-723/E-724 the rows live in the sharded job (the `integration` job only aggregates).
		self::assertSame( 1, preg_match( '/\n  integration-shard:\n(.*?)\n  [a-z-]+:\n/s', $ci, $job ) );
		preg_match_all( "/- row: (M-[A-Z0-9]+)\n(?:\s+#[^\n]*\n)*\s+php: '([^']+)'\n\s+wp: '([^']+)'\n\s+wp_phpunit: '[^']+'\n\s+db_image: '([^']+)'/", $job[1], $rows, PREG_SET_ORDER );
		self::assertNotEmpty( $rows );
		$expected = array();
		foreach ( $rows as $row ) {
			$expected[] = $row[1] . ': PHP ' . $row[2] . ' / WP ' . $row[3] . ' / ' . $row[4];
		}
		self::assertSame( $expected, array_map( 'trim', explode( ';', self::matrix()['ci_rows'] ) ) );
	}
}
