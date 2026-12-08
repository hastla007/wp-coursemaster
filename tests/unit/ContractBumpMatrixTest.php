<?php
/**
 * R3-11: core contract version bump simulation and upgrade-matrix guard (E-621, E-622).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Unit;

use CourseCaptain\Connector\ContractRange;
use CourseCaptain\Storage\Schema;
use CourseCaptain\Tests\Support\ContractMatrix;
use CourseCaptain\Tests\Support\SchemaHistory;

/**
 * The handshake is `ContractRange::satisfies( declared range, running
 * contract )` and nothing else (ConnectorRegistry::handshake(), add-on
 * handshake R0-39 §2.2). Evaluating every declared range of the matrix
 * against hypothetical core contract versions is therefore the bump
 * simulation: which builds keep working when the core moves on.
 *
 * @group R3-11
 * @group CT-08
 */
final class ContractBumpMatrixTest extends TestCase {

	/**
	 * Every (case, core version) pair.
	 *
	 * @return array<string, array{0: string, 1: string, 2: bool}>
	 */
	public static function pairs(): array {
		$out = array();
		foreach ( ContractMatrix::cases() as $name => $case ) {
			foreach ( $case['verdict'] as $core => $expected ) {
				$out[ $name . ' @ core ' . $core ] = array( $case['range'], (string) $core, $expected );
			}
		}
		return $out;
	}

	/**
	 * CB-001: verdict of each declared range against each simulated core contract.
	 *
	 * @dataProvider pairs
	 * @param string $range    Declared range.
	 * @param string $core     Simulated core contract version.
	 * @param bool   $expected Compatible.
	 */
	public function test_CB_001_bump_verdict( string $range, string $core, bool $expected ): void {
		self::assertSame( $expected, ContractRange::satisfies( $range, $core ), "range '{$range}' against core contract {$core}" );
	}

	/**
	 * CB-002: the matrix is anchored at the running contract; every
	 * `current` build is compatible today, no `older`/`newer`/`invalid`
	 * build is.
	 */
	public function test_CB_002_running_contract_column(): void {
		self::assertSame( ContractMatrix::RUNNING, COURSE_CAPTAIN_CONTRACT_VERSION, 'update ContractMatrix::RUNNING and the verdict columns with a contract bump' );
		foreach ( ContractMatrix::cases() as $name => $case ) {
			self::assertSame( 'current' === $case['kind'], $case['verdict'][ ContractMatrix::RUNNING ], $name );
		}
	}

	/**
	 * CB-003: bump rules the connectors can rely on (E-621):
	 * a PATCH bump keeps every range that is compatible today except an
	 * exact pin; in 0.x a MINOR bump is breaking for `^`/`~` (SemVer §4),
	 * so builds that want to survive it must declare `>=0.1 <2.0`; a MAJOR
	 * bump breaks every bounded range.
	 */
	public function test_CB_003_bump_rules(): void {
		foreach ( ContractMatrix::cases() as $name => $case ) {
			if ( 'current' !== $case['kind'] ) {
				continue;
			}
			$exact = str_starts_with( $case['range'], '=' );
			self::assertSame( ! $exact, $case['verdict']['0.1.1'], $name . ': PATCH bump' );
		}
		self::assertFalse( ContractRange::satisfies( '^0.1', '0.2.0' ), '0.x MINOR bump breaks ^0.1' );
		self::assertTrue( ContractRange::satisfies( '>=0.1 <2.0', '0.2.0' ), 'bounded range survives the 0.x MINOR bump' );
		self::assertTrue( ContractRange::satisfies( '^1.0', '1.1.0' ), '1.x MINOR bump keeps ^1.0' );
		self::assertFalse( ContractRange::satisfies( '>=0.1 <2.0', '2.0.0' ), 'MAJOR bump ends the bounded range' );
	}

	/**
	 * UM-001: the upgrade matrix grows with the schema – the newest
	 * released version in `SchemaHistory` is the code's schema, versions are
	 * ascending and every compatibility mark is not newer than its release
	 * (E-90: Expand-only releases keep the mark of their predecessor).
	 */
	public function test_UM_001_schema_history_matches_code(): void {
		self::assertSame( Schema::VERSION, SchemaHistory::latest(), 'add the new schema version with its delta to tests/support/SchemaHistory.php' );
		self::assertSame( Schema::COMPAT_MIN, SchemaHistory::RELEASES[ SchemaHistory::latest() ]['compat_min'] );
		$previous = '0.0.0';
		foreach ( SchemaHistory::RELEASES as $version => $delta ) {
			self::assertTrue( version_compare( (string) $version, $previous, '>' ), (string) $version );
			self::assertTrue( version_compare( $delta['compat_min'], (string) $version, '<=' ), (string) $version );
			foreach ( array_keys( $delta['keys'] ) as $table ) {
				self::assertNotContains( $table, $delta['tables'], 'keys of a new table come with the table' );
			}
			$previous = (string) $version;
		}
		self::assertSame( array( '1.0.0', '1.1.0', '1.2.0', '1.3.0', '1.4.0' ), SchemaHistory::versions() );
	}
}
