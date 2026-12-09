<?php
/**
 * Test double of a connector with operator settings and partner checks (R3-14).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Support;

use CourseCaptain\Connector\ConfigurableConnector;
use CourseCaptain\Connector\DiagnosticConnector;
use CourseCaptain\Connector\PartnerDetection;
use RuntimeException;

/**
 * Neutral partner connector without capabilities; fields and checks are
 * set by the test, `throws` makes a method fail (error isolation).
 */
final class FakeConfigurableConnector implements ConfigurableConnector, DiagnosticConnector {

	/**
	 * Methods that throw (`settings_fields`, `diagnostics`).
	 *
	 * @var list<string>
	 */
	public array $throws = array();

	/**
	 * Constructor.
	 *
	 * @param string                              $id     ID.
	 * @param array<string, array<string, mixed>> $fields Settings fields.
	 * @param list<array<string, mixed>>          $checks Partner checks.
	 */
	public function __construct( public string $id = 'fake-partner', public array $fields = array(), public array $checks = array() ) {
	}

	/**
	 * ID.
	 *
	 * @return string
	 */
	public function id(): string {
		return $this->id;
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label(): string {
		return 'Fake partner';
	}

	/**
	 * Version.
	 *
	 * @return string
	 */
	public function version(): string {
		return '1.0.0';
	}

	/**
	 * Contract range.
	 *
	 * @return string
	 */
	public function contract_range(): string {
		return '>=0.1 <2.0';
	}

	/**
	 * Partner detection.
	 *
	 * @return PartnerDetection
	 */
	public function detect_partner(): PartnerDetection {
		return PartnerDetection::active( '2.0.0' );
	}

	/**
	 * Capabilities.
	 *
	 * @return list<string>
	 */
	public function capabilities(): array {
		return array();
	}

	/**
	 * Health check.
	 *
	 * @return array<string, mixed>
	 */
	public function health_check(): array {
		return array( 'ok' => true );
	}

	/**
	 * Settings fields.
	 *
	 * @return array<string, array<string, mixed>>
	 * @throws RuntimeException When told to.
	 */
	public function settings_fields(): array {
		if ( in_array( 'settings_fields', $this->throws, true ) ) {
			throw new RuntimeException( 'settings secret-canary' );
		}
		return $this->fields;
	}

	/**
	 * Partner checks.
	 *
	 * @return list<array<string, mixed>>
	 * @throws RuntimeException When told to.
	 */
	public function diagnostics(): array {
		if ( in_array( 'diagnostics', $this->throws, true ) ) {
			throw new RuntimeException( 'diagnostics secret-canary' );
		}
		return $this->checks;
	}
}
