<?php
/**
 * PB-RV3-23: every translatable string of the plugin code is in
 * `languages/course-captain.pot` (incl. context and plural form). The
 * reviewer found three plural strings that `wp i18n make-pot` did not
 * extract because the count argument was a cast of a parenthesised
 * expression; this test reads the gettext calls with the PHP tokenizer
 * and fails when the POT lags behind the code.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Unit;

use PHPUnit\Framework\TestCase;

// phpcs:disable WordPress.WP.AlternativeFunctions -- Reads local files.

/**
 * Tokenizer extraction against the POT.
 *
 * @group PB-RV3-23
 */
final class PotCompletenessTest extends TestCase {

	/**
	 * Gettext functions: argument positions (0-based) of msgid, plural, context, domain.
	 *
	 * @var array<string, array{0: int, 1: int|null, 2: int|null, 3: int}>
	 */
	private const FUNCTIONS = array(
		'__'         => array( 0, null, null, 1 ),
		'_e'         => array( 0, null, null, 1 ),
		'esc_html__' => array( 0, null, null, 1 ),
		'esc_html_e' => array( 0, null, null, 1 ),
		'esc_attr__' => array( 0, null, null, 1 ),
		'esc_attr_e' => array( 0, null, null, 1 ),
		'_x'         => array( 0, null, 1, 2 ),
		'_ex'        => array( 0, null, 1, 2 ),
		'esc_html_x' => array( 0, null, 1, 2 ),
		'esc_attr_x' => array( 0, null, 1, 2 ),
		'_n'         => array( 0, 1, null, 3 ),
		'_nx'        => array( 0, 1, 3, 4 ),
		'_n_noop'    => array( 0, 1, null, 2 ),
		'_nx_noop'   => array( 0, 1, 2, 3 ),
	);

	/**
	 * Keys `context\x04msgid\x00plural` of the POT.
	 *
	 * @return array<string, true>
	 */
	private static function pot(): array {
		$text  = (string) file_get_contents( dirname( __DIR__, 2 ) . '/languages/course-captain.pot' );
		$out   = array();
		$entry = array();
		$field = '';
		foreach ( array_merge( explode( "\n", $text ), array( '' ) ) as $line ) {
			if ( '' === trim( $line ) ) {
				if ( isset( $entry['msgid'] ) && '' !== $entry['msgid'] ) {
					$out[ ( $entry['msgctxt'] ?? '' ) . "\x04" . $entry['msgid'] . "\x00" . ( $entry['msgid_plural'] ?? '' ) ] = true;
				}
				$entry = array();
				$field = '';
				continue;
			}
			if ( 1 === preg_match( '/^(msgctxt|msgid_plural|msgid|msgstr(?:\[\d+\])?) "(.*)"$/', $line, $m ) ) {
				$field           = $m[1];
				$entry[ $field ] = stripcslashes( $m[2] );
			} elseif ( '' !== $field && 1 === preg_match( '/^"(.*)"$/', $line, $m ) ) {
				$entry[ $field ] .= stripcslashes( $m[1] );
			}
		}
		return $out;
	}

	/**
	 * Value of a PHP string literal token.
	 *
	 * @param string $literal Token text.
	 * @return string
	 */
	private static function literal( string $literal ): string {
		$body = substr( $literal, 1, -1 );
		return "'" === $literal[0] ? str_replace( array( '\\\\', "\\'" ), array( '\\', "'" ), $body ) : stripcslashes( $body );
	}

	/**
	 * Gettext calls of the plugin domain with literal arguments in one file.
	 *
	 * @param string $file PHP file.
	 * @return list<array{key: string, line: int, msgid: string}>
	 */
	private static function calls( string $file ): array {
		$tokens = array_values( array_filter( token_get_all( (string) file_get_contents( $file ) ), static fn( $t ): bool => ! is_array( $t ) || ! in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) );
		$out    = array();
		$count  = count( $tokens );
		for ( $i = 0; $i < $count - 1; $i++ ) {
			$token = $tokens[ $i ];
			if ( ! is_array( $token ) || T_STRING !== $token[0] || ! isset( self::FUNCTIONS[ $token[1] ] ) || '(' !== $tokens[ $i + 1 ] ) {
				continue;
			}
			$before = $tokens[ $i - 1 ] ?? null;
			if ( is_array( $before ) && in_array( $before[0], array( T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NULLSAFE_OBJECT_OPERATOR ), true ) ) {
				continue;
			}
			// Arguments: each is a literal string when it consists of exactly one string token.
			$args  = array( array() );
			$depth = 0;
			for ( $j = $i + 2; $j < $count; $j++ ) {
				$t = $tokens[ $j ];
				if ( in_array( $t, array( '(', '[', '{' ), true ) || ( is_array( $t ) && in_array( $t[0], array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) ) ) {
					++$depth;
				} elseif ( in_array( $t, array( ')', ']', '}' ), true ) ) {
					if ( 0 === $depth ) {
						break;
					}
					--$depth;
				} elseif ( ',' === $t && 0 === $depth ) {
					$args[] = array();
					continue;
				}
				$args[ count( $args ) - 1 ][] = $t;
			}
			$value = static function ( int $n ) use ( $args ): ?string {
				$arg = $args[ $n ] ?? array();
				return 1 === count( $arg ) && is_array( $arg[0] ) && T_CONSTANT_ENCAPSED_STRING === $arg[0][0] ? self::literal( $arg[0][1] ) : null;
			};
			list( $msgid_at, $plural_at, $context_at, $domain_at ) = self::FUNCTIONS[ $token[1] ];
			$msgid = $value( $msgid_at );
			if ( 'course-captain' !== $value( $domain_at ) || null === $msgid || '' === $msgid ) {
				continue;
			}
			$out[] = array(
				'key'   => ( null === $context_at ? '' : (string) $value( $context_at ) ) . "\x04" . $msgid . "\x00" . ( null === $plural_at ? '' : (string) $value( $plural_at ) ),
				'line'  => (int) $token[2],
				'msgid' => $msgid,
			);
		}
		return $out;
	}

	/**
	 * PB-RV3-23: no gettext string of the plugin code is missing in the POT.
	 */
	public function test_PB_RV3_23_every_code_string_is_in_the_pot(): void {
		$root    = dirname( __DIR__, 2 );
		$pot     = self::pot();
		$files   = array( $root . '/course-captain.php', $root . '/uninstall.php' );
		$iterate = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . '/src', \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $iterate as $file ) {
			if ( $file instanceof \SplFileInfo && 'php' === $file->getExtension() ) {
				$files[] = $file->getPathname();
			}
		}
		$missing = array();
		$checked = 0;
		foreach ( $files as $file ) {
			foreach ( self::calls( $file ) as $call ) {
				++$checked;
				if ( ! isset( $pot[ $call['key'] ] ) ) {
					$missing[] = substr( $file, strlen( $root ) + 1 ) . ':' . $call['line'] . ' ' . $call['msgid'];
				}
			}
		}
		self::assertGreaterThan( 3000, $checked, 'the extraction finds the strings' );
		self::assertSame( array(), $missing, 'Strings missing in languages/course-captain.pot: regenerate it with `wp i18n make-pot . languages/course-captain.pot --domain=course-captain --exclude=vendor,tests,tools,docs,node_modules,dist`, translate the new strings in both PO files and rebuild the MO files.' );
	}
}
