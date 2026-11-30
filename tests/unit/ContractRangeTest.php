<?php
/**
 * R3-01: version handshake ranges (R0-19 §1.6, CT-08).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Unit;

use CourseCaptain\Connector\ContractRange;

/**
 * Pure range evaluation.
 *
 * @group R3-01
 * @group CT-08
 */
final class ContractRangeTest extends TestCase {

	/**
	 * Ranges and versions.
	 *
	 * @return array<string, array{0: string, 1: string, 2: bool}>
	 */
	public static function cases(): array {
		return array(
			'lower bound ok'          => array( '>=0.1 <2.0', '0.1.0', true ),
			'upper bound exclusive'   => array( '>=1.0 <2.0', '2.0.0', false ),
			'below lower bound'       => array( '>=1.0 <2.0', '0.9.9', false ),
			'caret major'             => array( '^1.2', '1.9.0', true ),
			'caret major excludes 2'  => array( '^1.2', '2.0.0', false ),
			'caret zero minor'        => array( '^0.1', '0.1.5', true ),
			'caret zero excludes 0.2' => array( '^0.1', '0.2.0', false ),
			'tilde'                   => array( '~1.2', '1.2.9', true ),
			'tilde excludes minor'    => array( '~1.2', '1.3.0', false ),
			'exact'                   => array( '1.0.0', '1.0.0', true ),
			'exact other'             => array( '=1.0', '1.0.1', false ),
			'pre-release suffix'      => array( '>=1.0', '1.0.0-beta.1', true ),
			'future major'            => array( '>=2.0', '0.1.0', false ),
			'invalid range'           => array( 'latest', '1.0.0', false ),
			'empty range'             => array( '', '1.0.0', false ),
			'invalid version'         => array( '>=1.0', 'one', false ),
			'injection attempt'       => array( '>=1.0; DROP', '1.0.0', false ),
		);
	}

	/**
	 * Evaluation.
	 *
	 * @dataProvider cases
	 * @param string $range    Range.
	 * @param string $version  Version.
	 * @param bool   $expected Expected.
	 */
	public function test_satisfies( string $range, string $version, bool $expected ): void {
		self::assertSame( $expected, ContractRange::satisfies( $range, $version ) );
	}

	/**
	 * Syntax check.
	 */
	public function test_valid(): void {
		self::assertTrue( ContractRange::valid( '>=0.1 <2.0' ) );
		self::assertTrue( ContractRange::valid( '^1.0' ) );
		self::assertFalse( ContractRange::valid( '>= 1.0' ) );
		self::assertFalse( ContractRange::valid( str_repeat( '>=1.0 ', 20 ) ) );
	}
}
