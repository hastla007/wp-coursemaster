<?php
/**
 * R3-19: static financial invariants of the core and structure of the
 * financial fixtures (R0-40 §1.2 FIN-INV-01…04, §6.6 FIN-050/FIN-053).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Unit;

use CourseCaptain\Connector\ContractRange;
use CourseCaptain\Event\EventCatalog;
use CourseCaptain\Tests\Support\FinancialFixtures;

/**
 * No WordPress needed.
 *
 * @group R3-19
 * @group financial
 */
final class FinancialInvariantsTest extends TestCase {

	/**
	 * Calls the core never makes (FIN-INV-01…03, FIN-050).
	 */
	private const FORBIDDEN_CALLS = array(
		'/wpac_record_/i',
		'/wpac_v1_record/i',
		'#/reinstatements#',
		'/\bwc_create_refund\s*\(/',
		'/\bwc_create_order\s*\(/',
		'/->\s*api_v1\s*->/',
		'/redemptions\s*->\s*refund\s*\(/',
		'/\bvcap\s*\(\s*\)/',
	);

	/**
	 * Payload/envelope keys that would carry money or voucher data (FIN-INV-04).
	 */
	private const MONEY = '/^(amount|price|total|subtotal|currency|tax|vat|payment|payment_method|gateway|coupon|coupon_code|voucher_code|redemption_code|code|code_hint|balance|commission|refund_amount|value)$/i';

	/**
	 * FIN-050 (core side): no ledger call of a partner anywhere in the core;
	 * captain-pro runs the same guard over its add-on.
	 *
	 * @group FIN-050
	 */
	public function test_FIN_050_core_never_books_money(): void {
		$root  = dirname( __DIR__, 2 );
		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . '/src', \FilesystemIterator::SKIP_DOTS ) );
		$hits  = array();
		$count = 0;
		foreach ( $files as $file ) {
			if ( 'php' !== $file->getExtension() ) {
				continue;
			}
			++$count;
			$code = (string) file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Source scan.
			foreach ( self::FORBIDDEN_CALLS as $pattern ) {
				if ( 1 === preg_match( $pattern, $code ) ) {
					$hits[] = substr( $file->getPathname(), strlen( $root ) + 1 ) . ' ' . $pattern;
				}
			}
		}
		self::assertGreaterThan( 100, $count, 'the scan saw the core' );
		self::assertSame( array(), $hits );
		// The guard finds what it is meant to find.
		foreach ( array( 'wpac_record_sale( $o );', "do_action( 'wpac_v1_record_refund' );", 'wc_create_refund( $args );', 'vcap()->api_v1->get();', '$r->redemptions->refund( $k );', 'POST /wpac/v1/reinstatements' ) as $sample ) {
			self::assertNotSame( array(), array_filter( self::FORBIDDEN_CALLS, static fn( string $p ): bool => 1 === preg_match( $p, $sample ) ), $sample );
		}
	}

	/**
	 * FIN-053: no event of the public catalogue (envelope and payload of
	 * every type, required and optional) has a field for an amount, a
	 * currency, tax, a payment method, a code or a voucher value.
	 *
	 * @group FIN-053
	 */
	public function test_FIN_053_event_schemas_carry_no_money(): void {
		$keys = array_keys( EventCatalog::ENVELOPE );
		foreach ( EventCatalog::types() as $type => $spec ) {
			foreach ( array_merge( (array) $spec['payload'], (array) $spec['optional'] ) as $key ) {
				$keys[] = $type . ':' . $key;
			}
		}
		self::assertGreaterThan( 50, count( $keys ) );
		$money = array_filter( $keys, static fn( string $key ): bool => 1 === preg_match( self::MONEY, (string) preg_replace( '/^[^:]+:/', '', $key ) ) );
		self::assertSame( array(), array_values( $money ) );
	}

	/**
	 * FES-005: every fixture is valid and names its FIN cases; the
	 * catalogue covers the R3-19 targets of R0-40 §6; invalid fixtures are
	 * recognised.
	 *
	 * @group FES-005
	 */
	public function test_FES_005_fixtures_are_valid_and_cover_the_r3_19_targets(): void {
		$names = FinancialFixtures::names();
		self::assertGreaterThanOrEqual( 13, count( $names ) );
		$covered = array();
		$ids     = array();
		foreach ( $names as $name ) {
			$fixture = FinancialFixtures::load( $name );
			$ids[]   = $fixture['id'];
			$covered = array_merge( $covered, (array) $fixture['fin'] );
		}
		self::assertSame( count( $ids ), count( array_unique( $ids ) ), 'unique fixture IDs' );
		// R0-40 §6: the I rows with target R3-19 (FIN-050/FIN-053 are the two tests above; E rows and FIN-002/FIN-043 see the evidence).
		foreach ( array( 'FIN-001', 'FIN-005', 'FIN-006', 'FIN-007', 'FIN-016', 'FIN-024', 'FIN-027', 'FIN-031', 'FIN-032', 'FIN-040', 'FIN-041', 'FIN-042', 'FIN-044', 'FIN-045' ) as $case ) {
			self::assertContains( $case, $covered, $case . ' has a fixture' );
		}
		$bad    = array(
			'id'       => 'X-1',
			'title'    => '',
			'fin'      => array( 'FIN-1' ),
			'partners' => array( 'Shop' => array( 'profile' => 'bank' ) ),
			'users'    => array( 'learner' ),
			'courses'  => array( 'a' ),
			'steps'    => array(
				array( 'do' => 'teleport' ),
				array(
					'do'     => 'change',
					'expect' => array( 'magic' => 1 ),
				),
				array(
					'do'   => 'resend',
					'step' => 'nope',
				),
				array(
					'do'     => 'command',
					'expect' => array( 'access' => array( '@user:ghost' => true ) ),
					'value'  => '@course:z',
				),
			),
		);
		$errors = FinancialFixtures::errors( $bad );
		foreach ( array( 'title missing', 'id must match FX-NN', 'invalid FIN reference', 'invalid partner Shop', 'step 0: unknown step type', 'step 1: unknown expectation magic', 'step 2: resend of an unknown step', 'step 3: unknown @course:z' ) as $error ) {
			self::assertContains( $error, $errors );
		}
	}

	/**
	 * FES-006 (E-660): `ContractRange::below()` tells a too old version
	 * from a too new one; invalid input counts as too old (fail-closed).
	 *
	 * @group FES-006
	 * @group E-660
	 */
	public function test_FES_006_range_below(): void {
		$cases = array(
			array( '>=1.1.0', '1.0.9', true ),
			array( '>=1.1.0', '1.1.0', false ),
			array( '>=1.1.0 <2.0', '2.0.0', false ),
			array( '^1.1', '1.0.0', true ),
			array( '^1.1', '2.3.0', false ),
			array( '~1.2', '1.1.9', true ),
			array( '>1.0', '1.0.0', true ),
			array( '=1.4.0', '1.3.0', true ),
			array( '=1.4.0', '1.5.0', false ),
			array( '<2.0', '0.1.0', false ),
			array( 'nonsense', '1.0.0', true ),
			array( '>=1.0', 'v-one', true ),
		);
		foreach ( $cases as [ $range, $version, $below ] ) {
			self::assertSame( $below, ContractRange::below( $range, $version ), $range . ' ' . $version );
		}
	}
}
