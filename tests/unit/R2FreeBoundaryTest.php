<?php
/**
 * R2-05: Free/Pro boundary of the R2 features (R0-11 BS-05, BS-07, BS-24,
 * BS-29, "Kursvorlagen, Demokurse, Duplikation" = F2; ER-1).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Unit;

use CourseCaptain\Tests\Guards\FreeGuard;

require_once dirname( __DIR__ ) . '/guards/free-guard.php';

/**
 * The R2 code is Free (F2) and stays independent of the suite: no
 * licence, Pro, WooCommerce, voucher or connector code, no rights keys of
 * the licence catalogue, no purchase-source logic and no upsell text.
 * Static scan of the R2 files plus the Free guard on exactly these files.
 *
 * @group R2-05
 */
final class R2FreeBoundaryTest extends TestCase {

	/**
	 * Files that make up the R2 features (R2-01, R2-02 = R1-46, R2-03, R2-04).
	 */
	private const FILES = array(
		// R2-01 learning notes.
		'src/Learning/Notes.php',
		'src/Learning/NoteRoutes.php',
		'src/Learner/NotesView.php',
		// R2-02 (pulled forward as R1-46) assignments.
		'src/Assignment/AssignmentService.php',
		'src/Assignment/AssignmentFiles.php',
		'src/Assignment/AssignmentRoutes.php',
		'src/Activity/Providers/AssignmentProvider.php',
		// R2-03 duplication and templates.
		'src/Course/CourseDuplicator.php',
		'src/Course/CourseTemplates.php',
		'src/Admin/TemplatesScreen.php',
		// R2-04 builder workflow.
		'src/Admin/LessonQuestions.php',
		'src/Admin/ModuleLessons.php',
		'src/Admin/BuilderUi.php',
		'src/Admin/CourseHistory.php',
	);

	/**
	 * Suite dependencies that must not be reached from the R2 code.
	 */
	private const FORBIDDEN = array(
		'licence/licence client'   => '/licen[cs]e|entitle/i',
		'Pro namespace or edition' => '/CourseCaptainPro|course_captain_pro|\bis_pro\b|\bPro\b/',
		'WooCommerce'              => '/woocommerce|\bWC_|\bwc_[a-z]|woo_order/i',
		'voucher'                  => '/voucher/i',
		'connectors and webhooks'  => '/Connector|webhook/i',
		'purchase sources'         => '/PurchaseSources|GrantSourceAdapter/',
		'licence rights keys'      => '/[\'"]course\.[a-z_]+[\'"]/',
		'upsell'                   => '/upgrade to|buy now|premium/i',
	);

	/**
	 * Every R2 file exists and has none of the suite dependencies.
	 */
	public function test_r2_code_has_no_suite_dependency(): void {
		foreach ( self::FILES as $file ) {
			$path = self::root() . '/' . $file;
			self::assertFileExists( $path );
			$code = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Static scan.
			foreach ( self::FORBIDDEN as $label => $pattern ) {
				self::assertSame( 0, preg_match( $pattern, $code, $m ), $file . ': ' . $label . ' (' . ( $m[0] ?? '' ) . ')' );
			}
		}
	}

	/**
	 * The Free guard (G-1…G-15) has no finding in the R2 files and needs no allowlist entry for them.
	 */
	public function test_free_guard_is_clean_for_r2(): void {
		$guard  = new FreeGuard( self::root(), self::root() . '/tools/qa/free-guard-allow.txt' );
		$result = $guard->run();
		$hits   = array_filter(
			(array) $result['findings'],
			static function ( $finding ): bool {
				$text = is_array( $finding ) ? implode( ' ', array_map( 'strval', $finding ) ) : (string) $finding;
				foreach ( self::FILES as $file ) {
					if ( str_contains( $text, $file ) ) {
						return true;
					}
				}
				return false;
			}
		);
		self::assertSame( array(), array_values( $hits ) );
		foreach ( $guard->allowlist() as $entry ) {
			$text = is_array( $entry ) ? implode( ' ', array_map( 'strval', $entry ) ) : (string) $entry;
			foreach ( self::FILES as $file ) {
				self::assertStringNotContainsString( $file, $text, 'no allowlist entry for R2 code' );
			}
		}
	}
}
