<?php
/**
 * E-372 / SUP-007: one validator for the reason of every correction action.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Unit;

use Brain\Monkey\Functions;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Support\Reason;

/**
 * Validator rules and a static check that every correction entry point
 * calls it (the list matches `docs/r1/SET-CC-entscheidungen-a.md`).
 *
 * @group E-372
 * @group SUP-007
 */
final class CorrectionReasonTest extends TestCase {

	/**
	 * Correction entry points: file => methods that must call the validator.
	 *
	 * @var array<string, list<string>>
	 */
	private const ENTRY_POINTS = array(
		'src/Access/GrantService.php'            => array( 'grant_manual', 'extend' ),
		'src/Admin/LearnersScreen.php'           => array( 'process', 'change_grant', 'reset' ),
		'src/Policy/LearnerLock.php'             => array( 'lock', 'lift' ),
		'src/Progress/ProgressReset.php'         => array( 'reset_course' ),
		'src/Exam/ExamSessions.php'              => array( 'regrade' ),
		'src/Assignment/AssignmentService.php'   => array( 'do_grade' ),
		'src/Certificate/CertificateService.php' => array( 'issue', 'correct', 'revoke' ),
		'src/Access/GroupService.php'            => array( 'reinstate', 'change_owner' ),
		'src/Import/ImportService.php'           => array( 'rollback', 'discard' ),
		'src/Event/OutboxDispatcher.php'         => array( 'replay' ),
		'src/Ops/RepairService.php'              => array( 'reason' ),
	);

	/**
	 * Stub the sanitiser.
	 */
	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'sanitize_textarea_field' )->alias( static fn( $value ): string => trim( (string) $value ) );
	}

	/**
	 * Code of a rejected reason.
	 *
	 * @param string|null $reason Reason.
	 * @return CourseException|null
	 */
	private static function rejection( ?string $reason ): ?CourseException {
		try {
			Reason::require( $reason, 'reason' );
		} catch ( CourseException $e ) {
			return $e;
		}
		return null;
	}

	/**
	 * SUP-007: empty, null, nine characters (also padded with spaces) are
	 * rejected with `422 ccap_reason_required` and a field error; ten
	 * characters (also multibyte) pass and come back trimmed.
	 */
	public function test_SUP_007_minimum_ten_characters_after_trim(): void {
		foreach ( array( null, '', '          ', '123456789', '   123456789   ', "Ticket\n12" ) as $short ) {
			$e = self::rejection( $short );
			self::assertNotNull( $e, var_export( $short, true ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions -- Test message.
			self::assertSame( 'ccap_reason_required', $e->error_code );
			self::assertSame( 422, $e->status );
			self::assertSame( array( 'reason' => Reason::TOO_SHORT ), $e->data['errors'] );
			self::assertSame( array( 'min' => 10 ), $e->data['params'] );
		}
		self::assertSame( '1234567890', Reason::require( '  1234567890  ' ) );
		self::assertSame( 'Prüfungsäöü', Reason::require( 'Prüfungsäöü' ), 'characters, not bytes' );
		self::assertSame( 'Ticket 4711', Reason::require( 'Ticket 4711', 'other_field' ) );
		self::assertSame( array( 'other_field' => Reason::TOO_SHORT ), self::rejection_for( 'kurz', 'other_field' ) );
		self::assertFalse( Reason::valid( 'Ticket 47' ) );
		self::assertTrue( Reason::valid( 'Ticket 471' ) );
	}

	/**
	 * Field errors of a rejection for a given field.
	 *
	 * @param string $reason Reason.
	 * @param string $field  Field.
	 * @return array<string, string>
	 */
	private static function rejection_for( string $reason, string $field ): array {
		try {
			Reason::require( $reason, $field );
		} catch ( CourseException $e ) {
			return $e->data['errors'];
		}
		return array();
	}

	/**
	 * E-372: every correction entry point uses the shared validator (no own
	 * length check, no second message); the retention reason (E-245) uses
	 * `Reason::valid()`.
	 */
	public function test_E_372_every_correction_entry_point_uses_the_validator(): void {
		$root = self::root();
		foreach ( self::ENTRY_POINTS as $file => $methods ) {
			$code = (string) file_get_contents( $root . '/' . $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Source scan.
			foreach ( $methods as $method ) {
				self::assertSame( 1, preg_match( '/function ' . $method . '\(.*?\n\t}\n/s', $code, $body ), $file . '::' . $method );
				self::assertStringContainsString( 'Reason::require(', $body[0], $file . '::' . $method );
			}
		}
		$settings = (string) file_get_contents( $root . '/src/Settings/Settings.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Source scan.
		self::assertSame( 1, preg_match( '/function retention_reason\(.*?\n\t}\n/s', $settings, $body ) );
		self::assertStringContainsString( 'Reason::valid(', $body[0] );
		// R3-10 connector recovery (E-540…E-545): the destructive actions go through `RepairService::reason()`.
		$recovery = (string) file_get_contents( $root . '/src/Ops/ConnectorRecovery.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Source scan.
		foreach ( array( 'discard', 'pause', 'replay' ) as $method ) {
			self::assertSame( 1, preg_match( '/function ' . $method . '\(.*?\n\t}\n/s', $recovery, $body ), 'ConnectorRecovery::' . $method );
			self::assertStringContainsString( 'RepairService::reason(', $body[0], 'ConnectorRecovery::' . $method );
		}
		// No second, divergent message for the code in the screens.
		foreach ( array( 'Admin/LearnersScreen', 'Admin/GroupsScreen', 'Admin/CertificatesScreen', 'Admin/GradingArea', 'Admin/ImportScreen', 'Ops/OpsScreen' ) as $screen ) {
			$code = (string) file_get_contents( $root . '/src/' . $screen . '.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Source scan.
			self::assertStringContainsString( "'ccap_reason_required'", $code, $screen );
			self::assertStringContainsString( 'Reason::message()', $code, $screen );
		}
	}
}
