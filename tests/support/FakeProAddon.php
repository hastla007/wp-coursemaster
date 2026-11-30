<?php
/**
 * Test double of a paid add-on that only uses the public contract (R3-11).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Support;

use CourseCaptain\Connector\ConnectorClient;
use CourseCaptain\Connector\ConnectorRegistry;
use CourseCaptain\Connector\ContractRange;
use WP_Error;

/**
 * Behaves like an add-on build of a given age (R0-39 §2.2 handshake):
 * on `course_captain_loaded_v1` it checks `course_captain_contract_version()`
 * against its own contract range and `course_captain_supports()` for each
 * feature it needs; only then it registers its connector on
 * `course_captain_register_connectors_v1`. Otherwise it stays in the free
 * fallback ("A", R0-39 §3.3) and touches nothing. A build that skips its own
 * check (`$self_check = false`) registers anyway, so the core handshake has
 * to stop it. No add-on code from the real add-on is used here.
 */
final class FakeProAddon {

	/**
	 * `not_loaded`, `active` or `fallback`.
	 *
	 * @var string
	 */
	public string $state = 'not_loaded';

	/**
	 * Why the add-on fell back (`contract`, `feature:<key>`, `core_missing`).
	 *
	 * @var string
	 */
	public string $reason = '';

	/**
	 * Client or rejection of the connector registration.
	 *
	 * @var ConnectorClient|WP_Error|null
	 */
	public ConnectorClient|WP_Error|null $client = null;

	/**
	 * Constructor.
	 *
	 * @param string             $contract_range Contract range of this build.
	 * @param string[]           $requires       Feature keys this build needs.
	 * @param FakeConnector|null $connector      Connector it brings.
	 * @param bool               $self_check     Whether the build checks the contract itself.
	 */
	public function __construct(
		public string $contract_range,
		public array $requires = array( 'connectors.v1' ),
		public ?FakeConnector $connector = null,
		public bool $self_check = true,
	) {}

	/**
	 * "Activate the plugin": hook into the public extension points.
	 *
	 * @return void
	 */
	public function load(): void {
		add_action( 'course_captain_loaded_v1', array( $this, 'on_loaded' ) );
		add_action( 'course_captain_register_connectors_v1', array( $this, 'on_register' ) );
	}

	/**
	 * "Deactivate the plugin": no add-on code runs any more.
	 *
	 * @return void
	 */
	public function unload(): void {
		remove_action( 'course_captain_loaded_v1', array( $this, 'on_loaded' ) );
		remove_action( 'course_captain_register_connectors_v1', array( $this, 'on_register' ) );
		$this->state  = 'not_loaded';
		$this->client = null;
	}

	/**
	 * Handshake of the add-on (R0-39 §2.2 point 2).
	 *
	 * @param mixed $api `CourseCaptain\Contract\Api` (unused: the functions are the documented way).
	 * @return void
	 */
	public function on_loaded( $api = null ): void {
		unset( $api );
		if ( ! function_exists( 'course_captain_contract_version' ) || ! function_exists( 'course_captain_supports' ) ) {
			$this->fallback( 'core_missing' );
			return;
		}
		if ( $this->self_check && ! ContractRange::satisfies( $this->contract_range, course_captain_contract_version() ) ) {
			$this->fallback( 'contract' );
			return;
		}
		foreach ( $this->requires as $feature ) {
			if ( $this->self_check && ! course_captain_supports( $feature ) ) {
				$this->fallback( 'feature:' . $feature );
				return;
			}
		}
		$this->state  = 'active';
		$this->reason = '';
	}

	/**
	 * Connector registration (only when the handshake passed, or without self check).
	 *
	 * @param ConnectorRegistry $registry Registry.
	 * @return void
	 */
	public function on_register( ConnectorRegistry $registry ): void {
		if ( null === $this->connector || ( 'active' !== $this->state && $this->self_check ) ) {
			return;
		}
		$this->connector->range = $this->contract_range;
		$this->client           = $registry->register( $this->connector );
	}

	/**
	 * Free fallback.
	 *
	 * @param string $reason Reason.
	 * @return void
	 */
	private function fallback( string $reason ): void {
		$this->state  = 'fallback';
		$this->reason = $reason;
	}
}
