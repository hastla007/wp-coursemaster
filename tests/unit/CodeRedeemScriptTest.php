<?php
/**
 * PB-RV3-22: the redeem script marks a rejected code on the field.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Unit;

/**
 * Runs `assets/js/code-redeem.js` under node with a minimal DOM stand-in
 * (`tests/unit/fixtures/js/code-redeem-harness.js`).
 *
 * @group PB-RV3-22
 */
final class CodeRedeemScriptTest extends TestCase {

	/**
	 * PB-RV3-22: after a rejected code the field is `aria-invalid` and names
	 * the error text in `aria-describedby` (next to the hint) before it gets
	 * the focus; the error text has no `role="alert"` inside the live region;
	 * the next attempt resets both attributes.
	 */
	public function test_PB_RV3_22_rejected_code_marks_the_field(): void {
		$node = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec -- The test runs the script under node.
		if ( '' === $node ) {
			self::markTestSkipped( 'node is not installed.' );
		}
		$root   = dirname( __DIR__, 2 );
		$output = (string) shell_exec( escapeshellarg( $node ) . ' ' . escapeshellarg( __DIR__ . '/fixtures/js/code-redeem-harness.js' ) . ' ' . escapeshellarg( $root . '/assets/js/code-redeem.js' ) . ' 2>&1' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec -- The test runs the script under node.
		$report = json_decode( $output, true );
		self::assertIsArray( $report, $output );
		self::assertSame(
			array(
				'invalid'     => 'true',
				'describedby' => 'ccap-redeem-error ccap-code-hint',
				'errorId'     => 'ccap-redeem-error',
				'errorRole'   => null,
				'focused'     => 1,
			),
			$report['rejected']
		);
		self::assertSame(
			array(
				'invalid'     => null,
				'describedby' => 'ccap-code-hint',
			),
			$report['next']
		);
	}
}
