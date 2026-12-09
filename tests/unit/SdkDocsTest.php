<?php
/**
 * SUITE-111 / SEAM-110: the SDK guide, the data-flow page and the operator
 * pages name only classes, methods, constants, hooks, options and error
 * codes that exist in the code, and link only to files that exist.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Unit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- Reads local repository files.

/**
 * Reads only repository files (no WordPress).
 *
 * @group SUITE-111
 */
final class SdkDocsTest extends TestCase {

	/**
	 * Checked pages.
	 *
	 * @var list<string>
	 */
	private const PAGES = array( 'docs/sdk/README.md', 'docs/sdk/datenfluss.md', 'docs/user/integrationen.md', 'docs/user/betrieb.md', 'docs/CI-MATRIX.md' );

	/**
	 * Directories that hold PHP classes the pages may name.
	 *
	 * @var list<string>
	 */
	private const CLASS_DIRS = array( 'src', 'tests', 'docs/sdk/example-connector' );

	/**
	 * Names the pages mention as not part of the free core (Pro, E-38);
	 * they must be listed as planned in docs/API.md instead.
	 *
	 * @var list<string>
	 */
	private const NOT_IN_FREE = array( 'course_captain_event_v1' );

	/**
	 * Concatenated PHP source of `src/` (lazy).
	 *
	 * @var string|null
	 */
	private static ?string $src = null;

	/**
	 * Class name => file (lazy).
	 *
	 * @var array<string, string>|null
	 */
	private static ?array $classes = null;

	/**
	 * File content.
	 *
	 * @param string $path Absolute path.
	 * @return string
	 */
	private static function read( string $path ): string {
		$text = file_get_contents( $path );
		self::assertIsString( $text, $path );
		return $text;
	}

	/**
	 * PHP files below a directory.
	 *
	 * @param string $dir Directory relative to the root.
	 * @return list<string>
	 */
	private static function php_files( string $dir ): array {
		$out  = array();
		$iter = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( self::root() . '/' . $dir, \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $iter as $file ) {
			if ( $file instanceof \SplFileInfo && 'php' === $file->getExtension() && ! str_contains( $file->getPathname(), '/fixtures/' ) ) {
				$out[] = $file->getPathname();
			}
		}
		return $out;
	}

	/**
	 * Source of `src/`.
	 *
	 * @return string
	 */
	private static function src(): string {
		if ( null === self::$src ) {
			self::$src = '';
			foreach ( self::php_files( 'src' ) as $path ) {
				self::$src .= self::read( $path ) . "\n";
			}
		}
		return self::$src;
	}

	/**
	 * Map of declared class/interface names to their file.
	 *
	 * @return array<string, string>
	 */
	private static function classes(): array {
		if ( null === self::$classes ) {
			self::$classes = array();
			foreach ( self::CLASS_DIRS as $dir ) {
				foreach ( self::php_files( $dir ) as $path ) {
					if ( 1 === preg_match( '/^\s*(?:final\s+|abstract\s+)?(?:class|interface|trait)\s+([A-Za-z0-9_]+)/m', self::read( $path ), $m ) ) {
						self::$classes[ $m[1] ] = $path;
					}
				}
			}
		}
		return self::$classes;
	}

	/**
	 * Inline code spans of all pages: page => list of spans.
	 *
	 * @return array<string, list<string>>
	 */
	private static function spans(): array {
		$out = array();
		foreach ( self::PAGES as $page ) {
			$text = (string) preg_replace( '/^```.*?^```/ms', '', self::read( self::root() . '/' . $page ) );
			preg_match_all( '/`([^`\n]+)`/', $text, $m );
			$out[ $page ] = $m[1];
		}
		return $out;
	}

	/**
	 * Every named class exists; every `Class::member` exists in that class.
	 */
	public function test_SUITE_111_named_classes_and_members_exist(): void {
		$classes = self::classes();
		self::assertArrayHasKey( 'ConnectorRegistry', $classes, 'class scan works' );
		$missing = array();
		$checked = 0;
		foreach ( self::spans() as $page => $spans ) {
			foreach ( $spans as $span ) {
				// Fully qualified class or namespace below the CourseCaptain root.
				if ( 1 === preg_match( '/^\\\\?CourseCaptain\\\\([A-Za-z\\\\]+?)(?:::|$)/', $span, $m ) ) {
					$rel = str_replace( '\\', '/', $m[1] );
					++$checked;
					if ( ! is_file( self::root() . '/src/' . $rel . '.php' ) && ! is_dir( self::root() . '/src/' . $rel ) ) {
						$missing[] = $page . ': ' . $span;
					}
				}
				// `Name::method()` / `Name::CONST` (short or qualified name).
				if ( 1 === preg_match( '/(?:^|\\\\)([A-Z][A-Za-z0-9]+)::([A-Za-z_][A-Za-z0-9_]*)(\()?/', $span, $m ) ) {
					++$checked;
					$file = $classes[ $m[1] ] ?? null;
					if ( null === $file ) {
						$missing[] = $page . ': ' . $span . ' (class)';
						continue;
					}
					$code   = self::read( $file );
					$member = preg_quote( $m[2], '/' );
					$found  = isset( $m[3] ) || 1 !== preg_match( '/^[A-Z][A-Z0-9_]*$/', $m[2] )
						? preg_match( '/function\s+' . $member . '\s*\(/', $code )
						: preg_match( '/const\s+' . $member . '\b/', $code );
					if ( 1 !== $found ) {
						$missing[] = $page . ': ' . $span . ' (member)';
					}
					continue;
				}
				// Bare class or interface name with at least two humps: `EventSubscriber`.
				if ( 1 === preg_match( '/^([A-Z][a-z0-9]+(?:[A-Z][a-z0-9]+)+)(?:\(\))?$/', $span, $m ) && 'CourseCaptain' !== $m[1] ) {
					++$checked;
					if ( ! isset( $classes[ $m[1] ] ) && ! is_file( self::root() . '/tests/integration/' . $m[1] . '.php' ) && ! is_file( self::root() . '/tests/unit/' . $m[1] . '.php' ) ) {
						$missing[] = $page . ': ' . $span;
					}
				}
			}
		}
		self::assertGreaterThan( 50, $checked, 'the pages name classes' );
		self::assertSame( array(), $missing );
	}

	/**
	 * Every named hook, option, cron hook, capability, table and error code
	 * occurs as a string literal (or function) in `src/`.
	 */
	public function test_SUITE_111_named_hooks_options_and_codes_exist(): void {
		$src     = self::src();
		$api     = self::read( self::root() . '/docs/API.md' );
		$missing = array();
		$checked = 0;
		foreach ( self::spans() as $page => $spans ) {
			foreach ( $spans as $span ) {
				preg_match_all( '/\b((?:course_captain|ccap)_[a-z0-9_]*[a-z0-9])\b(?![*<])/', $span, $m );
				foreach ( $m[1] as $name ) {
					++$checked;
					if ( in_array( $name, self::NOT_IN_FREE, true ) ) {
						self::assertStringContainsString( '`' . $name . '`', $api, $name . ' is listed in docs/API.md' );
						continue;
					}
					if ( ! str_contains( $src, "'" . $name . "'" ) && ! str_contains( $src, 'function ' . $name . '(' ) ) {
						$missing[] = $page . ': ' . $name;
					}
				}
			}
		}
		self::assertGreaterThan( 40, $checked, 'the pages name hooks and codes' );
		self::assertSame( array(), array_values( array_unique( $missing ) ) );
	}

	/**
	 * Relative links of the pages point to existing files or directories.
	 */
	public function test_SUITE_111_links_resolve(): void {
		$broken = array();
		foreach ( self::PAGES as $page ) {
			preg_match_all( '/\]\(([^)#\s]+)(?:#[^)]*)?\)/', self::read( self::root() . '/' . $page ), $m );
			foreach ( $m[1] as $link ) {
				if ( str_contains( $link, '://' ) ) {
					continue;
				}
				if ( ! file_exists( dirname( self::root() . '/' . $page ) . '/' . $link ) ) {
					$broken[] = $page . ': ' . $link;
				}
			}
		}
		self::assertSame( array(), $broken );
	}

	/**
	 * The example connector stays out of the shipped plugin and is analysed.
	 */
	public function test_SUITE_111_example_is_not_shipped(): void {
		self::assertStringContainsString( '/docs               export-ignore', self::read( self::root() . '/.gitattributes' ) );
		self::assertMatchesRegularExpression( '#\(tests\|tools\|docs\|#', self::read( self::root() . '/tools/release/check-zip.php' ) );
		self::assertStringContainsString( 'docs/sdk/example-connector', self::read( self::root() . '/phpstan.neon.dist' ) );
		self::assertStringContainsString( '```mermaid', self::read( self::root() . '/docs/sdk/datenfluss.md' ) );
	}
}
