<?php
/**
 * PB-RV2-07, PB-RV2-11…15, PB-RV2-19: the user documentation in docs/user/
 * describes the code as it is.
 *
 * The reviews of 01.12.2026 found pages that still announced finished tasks
 * as "geplant (R1-xx)", a validator table without the implemented rules and
 * a constants list without the constants the code reads. These guards keep
 * that from coming back.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Unit;

/**
 * Reads only repository files (no WordPress).
 *
 * @group PB-RV2
 */
final class UserDocsStateTest extends TestCase {

	/**
	 * Pages checked for stale announcements. `datenschutz.md` is reworked
	 * under PB-RV2-02 and joins the list once that finding is merged.
	 *
	 * @var list<string>
	 */
	private const PAGES = array( 'README.md', 'admin.md', 'autoren.md', 'betrieb.md', 'entwickler.md', 'installation.md', 'integrationen.md', 'lernende.md', 'release.md', 'troubleshooting.md' );

	/**
	 * File content.
	 *
	 * @param string $path Path relative to the root.
	 * @return string
	 */
	private static function read( string $path ): string {
		$text = file_get_contents( self::root() . '/' . $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local repository file.
		self::assertIsString( $text, $path );
		return $text;
	}

	/**
	 * Task IDs ticked as done in the TODO (`- [x] **R1-23 …`).
	 *
	 * @return list<string>
	 */
	private static function done_tasks(): array {
		preg_match_all( '/^- \[x\] \*\*(R[0-9]-[0-9]{2})\b/m', self::read( 'TODO-WETTBEWERBSANALYSE.md' ), $m );
		return array_values( array_unique( $m[1] ) );
	}

	/**
	 * PB-RV2-11/12/14/15/19: no page announces a finished task as planned or upcoming.
	 */
	public function test_PB_RV2_11_no_done_task_is_announced_as_planned(): void {
		$done = array_flip( self::done_tasks() );
		self::assertArrayHasKey( 'R1-28', $done, 'TODO parsing works' );
		$stale = array();
		foreach ( self::PAGES as $page ) {
			$text = self::read( 'docs/user/' . $page );
			preg_match_all( '/\b(?:geplant|folgt|folgen|kommt mit|kommen mit|entsteht mit|ab|in Arbeit)\b[^|\n.]{0,40}?\b(R[0-9]-[0-9]{2})\b/u', $text, $m, PREG_SET_ORDER );
			foreach ( $m as $hit ) {
				if ( isset( $done[ $hit[1] ] ) ) {
					$stale[] = $page . ': ' . $hit[0];
				}
			}
		}
		self::assertSame( array(), $stale, 'Finished tasks still announced as planned' );
	}

	/**
	 * PB-RV2-13: every COURSE_CAPTAIN_* constant the code defines or reads is in entwickler.md §6.
	 */
	public function test_PB_RV2_13_every_constant_is_documented(): void {
		$found = array();
		$files = array( self::root() . '/course-captain.php' );
		$iter  = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( self::root() . '/src', \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $iter as $file ) {
			if ( $file instanceof \SplFileInfo && 'php' === $file->getExtension() ) {
				$files[] = $file->getPathname();
			}
		}
		foreach ( $files as $path ) {
			preg_match_all( '/\bCOURSE_CAPTAIN_[A-Z][A-Z_]*[A-Z]\b/', (string) file_get_contents( $path ), $m ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local repository file.
			foreach ( $m[0] as $name ) {
				$found[ $name ] = true;
			}
		}
		self::assertArrayHasKey( 'COURSE_CAPTAIN_HARDENING', $found, 'scan works' );
		$doc     = self::read( 'docs/user/entwickler.md' );
		$missing = array_values( array_filter( array_keys( $found ), static fn( string $name ): bool => ! str_contains( $doc, '`' . $name . '`' ) ) );
		self::assertSame( array(), $missing, 'Constants missing in docs/user/entwickler.md' );
		self::assertStringNotContainsString( 'Geplant (nicht vorhanden)', $doc );
	}

	/**
	 * VAL numbers named in the first cell of the validator table of autoren.md
	 * (`VAL-040…045, 053…056`, `VAL-073 / 074`).
	 *
	 * @return list<string>
	 */
	private static function documented_val_codes(): array {
		$codes = array();
		foreach ( explode( "\n", self::read( 'docs/user/autoren.md' ) ) as $line ) {
			if ( ! str_starts_with( $line, '| VAL-' ) ) {
				continue;
			}
			$cell = explode( '|', $line )[1];
			preg_match_all( '/(\d{3})(?:…(\d{3}))?/u', $cell, $m, PREG_SET_ORDER );
			foreach ( $m as $hit ) {
				$last = isset( $hit[2] ) && '' !== $hit[2] ? (int) $hit[2] : (int) $hit[1];
				for ( $n = (int) $hit[1]; $n <= $last; $n++ ) {
					$codes[] = sprintf( 'VAL-%03d', $n );
				}
			}
		}
		return array_values( array_unique( $codes ) );
	}

	/**
	 * PB-RV2-07: the validator table of autoren.md lists exactly the codes the validator emits.
	 */
	public function test_PB_RV2_07_validator_table_matches_the_code(): void {
		preg_match_all( "/'(VAL-\d{3})'/", self::read( 'src/Publish/CourseValidator.php' ), $m );
		$code = array_values( array_unique( $m[1] ) );
		sort( $code );
		$doc = self::documented_val_codes();
		sort( $doc );
		self::assertSame( array(), array_values( array_diff( $code, $doc ) ), 'Validator codes missing in docs/user/autoren.md §6' );
		self::assertSame( array(), array_values( array_diff( $doc, $code ) ), 'Codes in docs/user/autoren.md §6 that the validator does not emit' );
	}
}
