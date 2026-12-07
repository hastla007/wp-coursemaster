<?php
/**
 * J-12 sharding (E-720…E-724): splits a PHPUnit integration configuration
 * into N disjoint shards of whole test files and proves that the shards
 * together run exactly the full suite.
 *
 * The split is deterministic: the test files are discovered the way PHPUnit
 * discovers them (<directory> with suffix/prefix, <file>, <exclude>), weighted
 * by a known runtime (tools/ci/integration-weights.json; files without an
 * entry get "test methods × mean seconds per test") and distributed by
 * "longest file first onto the lightest shard", ties broken by path and
 * shard number. New test files are picked up automatically; the weights only
 * change the balance, never which tests run.
 *
 * Usage:
 *   php tools/ci/shard-tests.php plan   --config=<xml> --shards=N [--weights=<json>]
 *   php tools/ci/shard-tests.php write  --config=<xml> --shards=N --shard=K --out=<xml> [--weights=<json>]
 *   php tools/ci/shard-tests.php verify --config=<xml> --shards=N [--weights=<json>] [--work=<dir>]
 *   php tools/ci/shard-tests.php weights --junit=<xml>[,<xml>...] [--out=<json>]
 *
 * `write` writes a copy of the configuration (every setting, group filter,
 * <php> constant kept; paths made absolute) whose only testsuite lists the
 * files of shard K. `verify` runs `phpunit --list-tests` for the full
 * configuration and for every shard configuration and fails (exit 1) on a
 * test that is missing, listed twice or unknown, on an empty shard and on
 * a test file that is in no shard or in several. It needs the same
 * database as the suite (the WordPress test bootstrap installs WordPress).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tools\Ci;

/**
 * Pure functions, also used by tests/unit/ShardTestsTest.php.
 */
final class ShardTests {

	/**
	 * Default seconds per test when the weights file has no mean.
	 */
	public const DEFAULT_SECONDS_PER_TEST = 1.0;

	/**
	 * Test files of a configuration, as PHPUnit discovers them, relative to the configuration directory, sorted.
	 *
	 * @param string $config Path of the PHPUnit XML configuration.
	 * @return list<string>
	 * @throws \RuntimeException On an unreadable configuration or an unsupported element.
	 */
	public static function discover( string $config ): array {
		$dom = self::load( $config );
		$dir = dirname( (string) realpath( $config ) );

		$include = array();
		$exclude = array();
		foreach ( $dom->getElementsByTagName( 'testsuite' ) as $suite ) {
			foreach ( $suite->childNodes as $node ) {
				if ( ! $node instanceof \DOMElement ) {
					continue;
				}
				if ( $node->hasAttribute( 'phpVersion' ) ) {
					throw new \RuntimeException( 'phpVersion filters are not supported by the shard script: ' . $node->C14N() );
				}
				$path = self::absolute( $dir, trim( $node->textContent ) );
				switch ( $node->tagName ) {
					case 'directory':
						$suffix = $node->hasAttribute( 'suffix' ) ? $node->getAttribute( 'suffix' ) : 'Test.php';
						$prefix = $node->getAttribute( 'prefix' );
						foreach ( self::scan( $path, $prefix, $suffix ) as $file ) {
							$include[ $file ] = true;
						}
						break;
					case 'file':
						if ( is_file( $path ) ) {
							$include[ (string) realpath( $path ) ] = true;
						}
						break;
					case 'exclude':
						$exclude[] = rtrim( (string) ( realpath( $path ) ?: $path ), '/' );
						break;
					default:
						throw new \RuntimeException( 'Unsupported testsuite element <' . $node->tagName . '> in ' . $config );
				}
			}
		}

		$files = array();
		foreach ( array_keys( $include ) as $file ) {
			foreach ( $exclude as $ex ) {
				if ( $file === $ex || str_starts_with( $file, $ex . '/' ) ) {
					continue 2;
				}
			}
			$files[] = self::relative( $dir, $file );
		}
		sort( $files, SORT_STRING );
		return $files;
	}

	/**
	 * Weight of every file: known seconds, else test methods × mean seconds per test.
	 *
	 * @param string                                                $root    Directory the file paths are relative to.
	 * @param list<string>                                          $files   Relative paths.
	 * @param array{files?: array<string, float>, per_test?: float} $weights Decoded weights file.
	 * @return array<string, float>
	 */
	public static function weigh( string $root, array $files, array $weights ): array {
		$known    = $weights['files'] ?? array();
		$per_test = (float) ( $weights['per_test'] ?? self::DEFAULT_SECONDS_PER_TEST );
		$out      = array();
		foreach ( $files as $file ) {
			if ( isset( $known[ $file ] ) ) {
				$out[ $file ] = max( 0.001, (float) $known[ $file ] );
				continue;
			}
			$out[ $file ] = max( 1, self::count_tests( (string) file_get_contents( $root . '/' . $file ) ) ) * $per_test;
		}
		return $out;
	}

	/**
	 * Number of test methods in a file (`function test…` or `@test`), used for files without a measured weight.
	 *
	 * @param string $source PHP source.
	 */
	public static function count_tests( string $source ): int {
		return (int) preg_match_all( '/\bfunction\s+test\w*\s*\(/', $source ) + (int) preg_match_all( '/@test\b/', $source );
	}

	/**
	 * Deterministic split: heaviest file first onto the lightest shard (ties: path, then lower shard number).
	 *
	 * @param array<string, float> $weights File → weight.
	 * @param int                  $shards  Number of shards (≥ 1).
	 * @return list<list<string>> Shard index (0-based) → sorted file list.
	 * @throws \InvalidArgumentException On fewer files than shards.
	 */
	public static function split( array $weights, int $shards ): array {
		if ( $shards < 1 ) {
			throw new \InvalidArgumentException( 'At least one shard.' );
		}
		if ( count( $weights ) < $shards ) {
			throw new \InvalidArgumentException( sprintf( '%d test files cannot fill %d shards.', count( $weights ), $shards ) );
		}
		$files = array_keys( $weights );
		usort(
			$files,
			static function ( string $a, string $b ) use ( $weights ): int {
				// Integer milliseconds keep the order independent of float noise.
				$wa = (int) round( $weights[ $a ] * 1000 );
				$wb = (int) round( $weights[ $b ] * 1000 );
				return $wb <=> $wa ?: strcmp( $a, $b );
			}
		);
		$load = array_fill( 0, $shards, 0 );
		$out  = array_fill( 0, $shards, array() );
		foreach ( $files as $file ) {
			$min = 0;
			for ( $i = 1; $i < $shards; $i++ ) {
				if ( $load[ $i ] < $load[ $min ] ) {
					$min = $i;
				}
			}
			$out[ $min ][] = $file;
			$load[ $min ] += (int) round( $weights[ $file ] * 1000 );
		}
		foreach ( $out as &$list ) {
			sort( $list, SORT_STRING );
		}
		unset( $list );
		return $out;
	}

	/**
	 * Configuration of one shard: the full configuration with absolute paths and a single testsuite of the shard's files.
	 *
	 * @param string       $config Path of the full configuration.
	 * @param list<string> $files  Files of the shard, relative to the configuration directory.
	 * @param string       $label  Shard label for the testsuite name, e.g. "1/3".
	 * @return string XML.
	 */
	public static function shard_config( string $config, array $files, string $label ): string {
		$dom  = self::load( $config, true );
		$dir  = dirname( (string) realpath( $config ) );
		$root = $dom->documentElement;
		if ( null === $root ) {
			throw new \RuntimeException( 'Empty configuration ' . $config );
		}

		foreach ( array( 'bootstrap', 'cacheResultFile', 'cacheDirectory' ) as $attr ) {
			if ( $root->hasAttribute( $attr ) ) {
				$root->setAttribute( $attr, self::absolute( $dir, $root->getAttribute( $attr ) ) );
			}
		}
		$xsi = 'http://www.w3.org/2001/XMLSchema-instance';
		if ( $root->hasAttributeNS( $xsi, 'noNamespaceSchemaLocation' ) ) {
			$root->setAttributeNS( $xsi, 'xsi:noNamespaceSchemaLocation', self::absolute( $dir, $root->getAttributeNS( $xsi, 'noNamespaceSchemaLocation' ) ) );
		}

		$suites = $dom->getElementsByTagName( 'testsuites' )->item( 0 );
		if ( ! $suites instanceof \DOMElement ) {
			throw new \RuntimeException( 'No <testsuites> in ' . $config );
		}
		$first = $dom->getElementsByTagName( 'testsuite' )->item( 0 );
		$name  = $first instanceof \DOMElement ? $first->getAttribute( 'name' ) : 'integration';
		while ( $suites->firstChild ) {
			$suites->removeChild( $suites->firstChild );
		}
		$suite = $dom->createElement( 'testsuite' );
		$suite->setAttribute( 'name', $name . ' shard ' . $label );
		foreach ( $files as $file ) {
			$suite->appendChild( $dom->createElement( 'file', htmlspecialchars( $dir . '/' . $file, ENT_XML1 ) ) );
		}
		$suites->appendChild( $suite );
		$suites->insertBefore( $dom->createComment( ' Generated by tools/ci/shard-tests.php from ' . basename( $config ) . ' – do not edit. ' ), $suite );

		return (string) $dom->saveXML();
	}

	/**
	 * Test IDs of a `phpunit --list-tests` output (lines " - Class::method…"), sorted, duplicates kept.
	 *
	 * @param string $output Command output.
	 * @return list<string>
	 */
	public static function parse_list( string $output ): array {
		$ids = array();
		foreach ( preg_split( '/\R/', $output ) ?: array() as $line ) {
			if ( str_starts_with( $line, ' - ' ) ) {
				$ids[] = substr( $line, 3 );
			}
		}
		sort( $ids, SORT_STRING );
		return $ids;
	}

	/**
	 * Compares the full list with the shard lists.
	 *
	 * @param list<string>       $full   Test IDs of the full configuration.
	 * @param list<list<string>> $shards Test IDs per shard.
	 * @return array{missing: list<string>, duplicate: list<string>, unknown: list<string>, empty: list<int>}
	 */
	public static function compare( array $full, array $shards ): array {
		$want  = array_count_values( $full );
		$have  = array();
		$empty = array();
		foreach ( $shards as $i => $ids ) {
			if ( array() === $ids ) {
				$empty[] = $i + 1;
			}
			foreach ( $ids as $id ) {
				$have[ $id ] = ( $have[ $id ] ?? 0 ) + 1;
			}
		}
		$missing   = array();
		$duplicate = array();
		$unknown   = array();
		foreach ( $want as $id => $n ) {
			$got = $have[ $id ] ?? 0;
			if ( $got < $n ) {
				$missing[] = (string) $id;
			} elseif ( $got > $n ) {
				$duplicate[] = (string) $id;
			}
		}
		foreach ( array_keys( $have ) as $id ) {
			if ( ! isset( $want[ $id ] ) ) {
				$unknown[] = (string) $id;
			}
		}
		return array(
			'missing'   => $missing,
			'duplicate' => $duplicate,
			'unknown'   => $unknown,
			'empty'     => $empty,
		);
	}

	/**
	 * Weights from JUnit logs: seconds per file (mean over the logs) and mean seconds per test.
	 *
	 * A skipped test (e.g. a pcntl test on a machine without pcntl) counts with the mean
	 * seconds of a test that ran, so the weight stays close to a run where it does run.
	 *
	 * @param list<string> $junit Paths of JUnit XML logs.
	 * @param string       $root  Repository root (file paths become relative to it).
	 * @return array{files: array<string, float>, per_test: float}
	 */
	public static function weights_from_junit( array $junit, string $root ): array {
		$sum     = array();
		$skipped = array();
		$seen    = array();
		$time    = 0.0;
		$ran     = 0;
		foreach ( $junit as $log ) {
			$dom = self::load( $log );
			foreach ( $dom->getElementsByTagName( 'testsuite' ) as $suite ) {
				$file = $suite->getAttribute( 'file' );
				// A class suite has a file; data-provider suites nested below it have none.
				if ( '' === $file || ! $suite->parentNode instanceof \DOMElement || $suite->parentNode->hasAttribute( 'file' ) ) {
					continue;
				}
				$rel = self::relative( $root, $file );
				if ( str_starts_with( $rel, '/' ) ) {
					// Absolute path of another checkout (CI runner): keep the part from tests/ on.
					$pos = strpos( $rel, '/tests/' );
					$rel = false === $pos ? $rel : substr( $rel, $pos + 1 );
				}
				$skip                 = (int) $suite->getAttribute( 'skipped' );
				$sum[ $rel ]          = ( $sum[ $rel ] ?? 0.0 ) + (float) $suite->getAttribute( 'time' );
				$skipped[ $rel ]      = ( $skipped[ $rel ] ?? 0 ) + $skip;
				$seen[ $rel ][ $log ] = true;
				$time                += (float) $suite->getAttribute( 'time' );
				$ran                 += (int) $suite->getAttribute( 'tests' ) - $skip;
			}
		}
		$per_test = $ran > 0 ? round( $time / $ran, 3 ) : self::DEFAULT_SECONDS_PER_TEST;
		$files    = array();
		foreach ( $sum as $rel => $seconds ) {
			$files[ $rel ] = round( ( $seconds + $skipped[ $rel ] * $per_test ) / count( $seen[ $rel ] ), 3 );
		}
		ksort( $files, SORT_STRING );
		return array(
			'files'    => $files,
			'per_test' => $per_test,
		);
	}

	/**
	 * Loads an XML file.
	 *
	 * @param string $path   Path.
	 * @param bool   $pretty Re-indent on save.
	 * @throws \RuntimeException On a missing or invalid file.
	 */
	private static function load( string $path, bool $pretty = false ): \DOMDocument {
		$xml                     = is_file( $path ) ? file_get_contents( $path ) : false;
		$dom                     = new \DOMDocument();
		$dom->preserveWhiteSpace = ! $pretty;
		$dom->formatOutput       = $pretty;
		if ( false === $xml || ! $dom->loadXML( $xml ) ) {
			throw new \RuntimeException( 'Cannot read XML ' . $path );
		}
		return $dom;
	}

	/**
	 * Files below a directory with prefix and suffix (PHPUnit's file iterator rules), absolute.
	 *
	 * @param string $dir    Directory.
	 * @param string $prefix File name prefix.
	 * @param string $suffix File name suffix.
	 * @return list<string>
	 */
	private static function scan( string $dir, string $prefix, string $suffix ): array {
		if ( ! is_dir( $dir ) ) {
			return array();
		}
		$out = array();
		$it  = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::FOLLOW_SYMLINKS ) );
		foreach ( $it as $file ) {
			if ( ! $file instanceof \SplFileInfo || ! $file->isFile() ) {
				continue;
			}
			$name = $file->getFilename();
			if ( str_ends_with( $name, $suffix ) && ( '' === $prefix || str_starts_with( $name, $prefix ) ) ) {
				$out[] = (string) realpath( $file->getPathname() );
			}
		}
		return $out;
	}

	/**
	 * Absolute path.
	 *
	 * @param string $dir  Base directory.
	 * @param string $path Relative or absolute path.
	 */
	private static function absolute( string $dir, string $path ): string {
		return str_starts_with( $path, '/' ) ? $path : $dir . '/' . $path;
	}

	/**
	 * Path relative to a directory (unchanged when outside).
	 *
	 * @param string $dir  Base directory.
	 * @param string $path Absolute path.
	 */
	private static function relative( string $dir, string $path ): string {
		$dir = rtrim( $dir, '/' ) . '/';
		return str_starts_with( $path, $dir ) ? substr( $path, strlen( $dir ) ) : $path;
	}
}

/**
 * CLI entry point.
 *
 * @param list<string> $argv Arguments.
 * @return int Exit code.
 */
function shard_tests_main( array $argv ): int {
	$cmd  = $argv[1] ?? '';
	$opts = array();
	foreach ( array_slice( $argv, 2 ) as $arg ) {
		if ( preg_match( '/^--([a-z]+)=(.*)$/', $arg, $m ) ) {
			$opts[ $m[1] ] = $m[2];
		} else {
			fwrite( STDERR, "Unknown argument: $arg\n" );
			return 2;
		}
	}
	$root = dirname( __DIR__, 2 );

	if ( 'weights' === $cmd ) {
		$logs = array_values( array_filter( explode( ',', $opts['junit'] ?? '' ) ) );
		if ( array() === $logs ) {
			fwrite( STDERR, "weights needs --junit=<xml>[,<xml>...]\n" );
			return 2;
		}
		$w    = ShardTests::weights_from_junit( $logs, $root );
		$json = json_encode(
			array(
				'_comment' => 'Runtime weights for tools/ci/shard-tests.php (J-12, E-721). Only the balance of the shards depends on them, never which tests run. Regenerate: php tools/ci/shard-tests.php weights --junit=<junit.xml>[,...] --out=tools/ci/integration-weights.json',
				'per_test' => $w['per_test'],
				'files'    => $w['files'],
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		) . "\n";
		if ( isset( $opts['out'] ) ) {
			file_put_contents( $opts['out'], $json );
		} else {
			echo $json;
		}
		return 0;
	}

	$config = $opts['config'] ?? '';
	$shards = (int) ( $opts['shards'] ?? 0 );
	if ( ! in_array( $cmd, array( 'plan', 'write', 'verify' ), true ) || '' === $config || $shards < 1 ) {
		fwrite( STDERR, "Usage: php tools/ci/shard-tests.php plan|write|verify --config=<xml> --shards=N [--shard=K --out=<xml>] [--weights=<json>] [--work=<dir>]\n       php tools/ci/shard-tests.php weights --junit=<xml>[,...] [--out=<json>]\n" );
		return 2;
	}
	$wfile   = $opts['weights'] ?? $root . '/tools/ci/integration-weights.json';
	$weights = is_file( $wfile ) ? json_decode( (string) file_get_contents( $wfile ), true ) : array();
	$weights = is_array( $weights ) ? $weights : array();

	try {
		$dir   = dirname( (string) realpath( $config ) );
		$files = ShardTests::discover( $config );
		$w     = ShardTests::weigh( $dir, $files, $weights );
		$plan  = ShardTests::split( $w, $shards );
	} catch ( \RuntimeException | \InvalidArgumentException $e ) {
		fwrite( STDERR, $e->getMessage() . "\n" );
		return 2;
	}

	if ( 'plan' === $cmd ) {
		printf( "%s: %d test files, %d shards\n", basename( $config ), count( $files ), $shards );
		foreach ( $plan as $i => $list ) {
			$sec = array_sum( array_map( static fn( string $f ): float => $w[ $f ], $list ) );
			printf( "shard %d/%d: %d files, weight %.0f s\n", $i + 1, $shards, count( $list ), $sec );
			foreach ( $list as $f ) {
				printf( "  %s (%.1f s)\n", $f, $w[ $f ] );
			}
		}
		return 0;
	}

	if ( 'write' === $cmd ) {
		$shard = (int) ( $opts['shard'] ?? 0 );
		$out   = $opts['out'] ?? '';
		if ( $shard < 1 || $shard > $shards || '' === $out ) {
			fwrite( STDERR, "write needs --shard=1..$shards and --out=<xml>\n" );
			return 2;
		}
		if ( ! is_dir( dirname( $out ) ) ) {
			mkdir( dirname( $out ), 0777, true );
		}
		file_put_contents( $out, ShardTests::shard_config( $config, $plan[ $shard - 1 ], "$shard/$shards" ) );
		printf( "Shard %d/%d of %s: %d of %d test files -> %s\n", $shard, $shards, basename( $config ), count( $plan[ $shard - 1 ] ), count( $files ), $out );
		foreach ( $plan[ $shard - 1 ] as $f ) {
			echo '  ' . $f . "\n";
		}
		return 0;
	}

	// verify.
	$fail = false;
	$seen = array();
	foreach ( $plan as $list ) {
		foreach ( $list as $f ) {
			$seen[ $f ] = ( $seen[ $f ] ?? 0 ) + 1;
		}
	}
	foreach ( $files as $f ) {
		if ( 1 !== ( $seen[ $f ] ?? 0 ) ) {
			fwrite( STDERR, sprintf( "FILE %s is in %d shards (expected exactly 1)\n", $f, $seen[ $f ] ?? 0 ) );
			$fail = true;
		}
	}

	$work = $opts['work'] ?? sys_get_temp_dir() . '/ccap-shards-' . getmypid();
	if ( ! is_dir( $work ) ) {
		mkdir( $work, 0777, true );
	}
	$phpunit = $root . '/vendor/bin/phpunit';
	$list    = static function ( string $cfg ) use ( $phpunit ): array {
		$cmd = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $phpunit ) . ' --configuration ' . escapeshellarg( $cfg ) . ' --list-tests 2>&1';
		exec( $cmd, $out, $code );
		if ( 0 !== $code ) {
			throw new \RuntimeException( "--list-tests failed ($code) for $cfg:\n" . implode( "\n", array_slice( $out, -20 ) ) );
		}
		return ShardTests::parse_list( implode( "\n", $out ) );
	};
	try {
		$full  = $list( (string) realpath( $config ) );
		$parts = array();
		foreach ( $plan as $i => $files_of_shard ) {
			$cfg = sprintf( '%s/%s.shard-%d-of-%d.xml', $work, basename( $config, '.xml.dist' ), $i + 1, $shards );
			file_put_contents( $cfg, ShardTests::shard_config( $config, $files_of_shard, ( $i + 1 ) . "/$shards" ) );
			$parts[] = $list( $cfg );
		}
	} catch ( \RuntimeException $e ) {
		fwrite( STDERR, $e->getMessage() . "\n" );
		return 1;
	}
	$diff = ShardTests::compare( $full, $parts );
	foreach ( array( 'missing', 'duplicate', 'unknown' ) as $kind ) {
		foreach ( $diff[ $kind ] as $id ) {
			fwrite( STDERR, strtoupper( $kind ) . " $id\n" );
			$fail = true;
		}
	}
	foreach ( $diff['empty'] as $n ) {
		fwrite( STDERR, "EMPTY shard $n/$shards\n" );
		$fail = true;
	}
	if ( array() === $full ) {
		fwrite( STDERR, "The full configuration lists no tests.\n" );
		$fail = true;
	}
	printf(
		"%s: full suite %d tests in %d files; shards %s = %d tests -> %s\n",
		basename( $config ),
		count( $full ),
		count( $files ),
		implode( ' + ', array_map( 'count', $parts ) ),
		array_sum( array_map( 'count', $parts ) ),
		$fail ? 'INCOMPLETE' : 'complete, disjoint'
	);
	return $fail ? 1 : 0;
}

if ( PHP_SAPI === 'cli' && isset( $argv[0] ) && realpath( $argv[0] ) === __FILE__ ) {
	exit( shard_tests_main( array_values( $argv ) ) );
}
