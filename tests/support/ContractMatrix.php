<?php
/**
 * Contract ranges a connector or add-on build may declare (R3-11 handshake matrix).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Support;

/**
 * Shared by the unit test (core contract bump simulation over
 * `ContractRange`) and the integration test (registry verdict for the
 * running contract), so both read the same table. The handshake is purely
 * `ContractRange::satisfies( range, running contract )`; evaluating a range
 * against a hypothetical core version is therefore the same as running a
 * core with that contract version (E-621).
 */
final class ContractMatrix {

	/**
	 * Running contract of this build (COURSE_CAPTAIN_CONTRACT_VERSION).
	 */
	public const RUNNING = '0.1.0';

	/**
	 * Hypothetical core contract bumps.
	 */
	public const BUMPS = array( '0.1.0', '0.1.1', '0.2.0', '1.0.0', '1.1.0', '2.0.0' );

	/**
	 * Case => [declared range, kind, expected verdict per core contract version in BUMPS].
	 *
	 * Kinds: `current` (built for the running contract), `older` (built for
	 * an older core only), `newer` (needs a newer core), `invalid`.
	 *
	 * @return array<string, array{range: string, kind: string, verdict: array<string, bool>}>
	 */
	public static function cases(): array {
		$rows = array(
			// Range                        kind       0.1.0  0.1.1  0.2.0  1.0.0  1.1.0  2.0.0.
			'caret current minor'         => array( '^0.1', 'current', array( true, true, false, false, false, false ) ),
			'bounded to next major'       => array( '>=0.1 <2.0', 'current', array( true, true, true, true, true, false ) ),
			'tilde current minor'         => array( '~0.1.0', 'current', array( true, true, false, false, false, false ) ),
			'exact current'               => array( '=0.1.0', 'current', array( true, false, false, false, false, false ) ),
			'open lower bound'            => array( '>=0.1', 'current', array( true, true, true, true, true, true ) ),
			'older core only'             => array( '^0.0.5', 'older', array( false, false, false, false, false, false ) ),
			'older bounded below current' => array( '>=0.0.1 <0.1', 'older', array( false, false, false, false, false, false ) ),
			'newer minor'                 => array( '>=0.2', 'newer', array( false, false, true, true, true, true ) ),
			'next major caret'            => array( '^1.0', 'newer', array( false, false, false, true, true, false ) ),
			'far future'                  => array( '>=2.0 <3.0', 'newer', array( false, false, false, false, false, true ) ),
			'keyword'                     => array( 'latest', 'invalid', array( false, false, false, false, false, false ) ),
			'empty'                       => array( '', 'invalid', array( false, false, false, false, false, false ) ),
			'space after operator'        => array( '>= 0.1', 'invalid', array( false, false, false, false, false, false ) ),
		);
		$out  = array();
		foreach ( $rows as $name => [ $range, $kind, $verdicts ] ) {
			$out[ $name ] = array(
				'range'   => $range,
				'kind'    => $kind,
				'verdict' => array_combine( self::BUMPS, $verdicts ),
			);
		}
		return $out;
	}
}
