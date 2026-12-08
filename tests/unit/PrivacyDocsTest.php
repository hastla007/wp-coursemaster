<?php
/**
 * PB-RV2-02 / PB-RV2-03: the operator privacy notes (docs/user/datenschutz.md)
 * and the Privacy section of readme.txt name what the code stores.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Unit;

/**
 * Compares the documents with the cookie names, export groups and the
 * retention anchor in the source.
 *
 * @group PB-RV2-02
 * @group PB-RV2-03
 */
final class PrivacyDocsTest extends TestCase {

	/**
	 * Repository file.
	 *
	 * @param string $path Relative path.
	 * @return string
	 */
	private static function file( string $path ): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/' . $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Repository file.
	}

	/**
	 * Cookie names as set in the code.
	 *
	 * @return list<string>
	 */
	private static function cookies(): array {
		preg_match( "/DEVICE_COOKIE\s*=\s*'([a-z_]+)'/", self::file( 'src/Security/Hardening.php' ), $device );
		preg_match( "/const COOKIE\s*=\s*'([a-z_]+)'/", self::file( 'src/Learner/ExamBufferPurge.php' ), $purge );
		self::assertNotEmpty( $device[1] ?? '' );
		self::assertNotEmpty( $purge[1] ?? '' );
		return array( $device[1], $purge[1] );
	}

	/**
	 * PB-RV2-02: datenschutz.md names notes, cookies, local storage and RT-04 after course end.
	 */
	public function test_PB_RV2_02_operator_notes_match_code(): void {
		$doc = self::file( 'docs/user/datenschutz.md' );
		foreach ( self::cookies() as $cookie ) {
			self::assertStringContainsString( '`' . $cookie . '`', $doc );
		}
		self::assertStringContainsString( 'localStorage', $doc );
		self::assertStringContainsString( '`note`', $doc );
		self::assertStringContainsString( '`cc-notes`', $doc );
		self::assertStringContainsString( 'nach Kursende', $doc );
		self::assertStringNotContainsString( '**keine** eigenen Cookies', $doc );
		self::assertStringNotContainsString( '730 Tage nach Erstellung', $doc );
		self::assertStringNotContainsString( 'noch keine Wirkung', $doc );
		self::assertStringContainsString( "'ccap_note'                  => 'personal'", self::file( 'src/Privacy/PrivacyService.php' ) );
		self::assertStringContainsString( 'raw_answers_years_after_course_end', self::file( 'src/Privacy/RetentionService.php' ) );
	}

	/**
	 * PB-RV2-03: readme.txt Privacy names the cookies and local storage and
	 * the retention after the end of the course; the description no longer
	 * calls built screens unavailable.
	 */
	public function test_PB_RV2_03_readme_privacy_matches_code(): void {
		$readme  = self::file( 'readme.txt' );
		$privacy = substr( $readme, (int) strpos( $readme, '== Privacy ==' ) );
		foreach ( self::cookies() as $cookie ) {
			self::assertStringContainsString( $cookie, $privacy );
		}
		self::assertStringContainsString( 'localStorage', $privacy );
		self::assertStringContainsString( 'private learning notes', $privacy );
		self::assertStringContainsString( '2 years after the end of the course', $privacy );
		self::assertStringNotContainsString( 'sets no cookies', $readme );
		self::assertStringNotContainsString( 'not available yet', $readme );
	}
}
