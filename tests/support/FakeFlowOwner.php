<?php
/**
 * Test double of a workflow engine that takes over Course Captain flows (R3-17).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Support;

use CourseCaptain\Connector\ConnectorClient;
use CourseCaptain\Connector\FlowOwnerConnector;
use CourseCaptain\Connector\FlowOwnership;
use CourseCaptain\Connector\PartnerDetection;
use CourseCaptain\Event\PermanentDeliveryError;
use RuntimeException;
use WP_Error;

/**
 * Capabilities `event_subscriber` and `flow_owner`. On every delivery it
 * claims the flow of the event (or declines, ignores, fails) and "sends"
 * its own message only for the outcomes `claimed`/`already_claimed`,
 * deduplicated by event ID like a real workflow run (W5).
 */
final class FakeFlowOwner implements FlowOwnerConnector {

	/**
	 * Client handed out by the registry.
	 *
	 * @var ConnectorClient|null
	 */
	public ?ConnectorClient $client = null;

	/**
	 * `claim`, `decline`, `ignore` (receive only), `throw` (retryable), `permanent`.
	 *
	 * @var string
	 */
	public string $mode = 'claim';

	/**
	 * Messages the workflow sent: `flow:event_id` (deduplicated).
	 *
	 * @var list<string>
	 */
	public array $sent = array();

	/**
	 * Claim outcomes (or error codes) in order.
	 *
	 * @var list<string>
	 */
	public array $outcomes = array();

	/**
	 * Received event IDs.
	 *
	 * @var list<string>
	 */
	public array $received = array();

	/**
	 * Constructor.
	 *
	 * @param string                $id           ID.
	 * @param string                $range        Contract range.
	 * @param array<string, string> $flows        Declared flows.
	 * @param string[]              $capabilities Capabilities.
	 * @param array<string, string> $events       Subscribed events.
	 * @param string                $partner      `missing|installed|active`.
	 * @param string                $required     Partner version range the connector needs (R3-19, E-660; empty = none).
	 */
	public function __construct(
		public string $id = 'workflow-captain',
		public string $range = '>=0.1 <2.0',
		public array $flows = array( 'mail.access_granted' => '1' ),
		public array $capabilities = array( 'event_subscriber', 'flow_owner' ),
		public array $events = array( 'access.changed' => '1' ),
		public string $partner = 'active',
		public string $required = '',
	) {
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
		return 'Fake Workflow';
	}

	/**
	 * Version.
	 *
	 * @return string
	 */
	public function version(): string {
		return '2.0.0';
	}

	/**
	 * Contract range.
	 *
	 * @return string
	 */
	public function contract_range(): string {
		return $this->range;
	}

	/**
	 * Partner detection.
	 *
	 * @return PartnerDetection
	 */
	public function detect_partner(): PartnerDetection {
		return match ( $this->partner ) {
			'missing'   => PartnerDetection::missing(),
			'installed' => PartnerDetection::installed(),
			default     => PartnerDetection::active( '2.0.0', $this->required ),
		};
	}

	/**
	 * Capabilities.
	 *
	 * @return list<string>
	 */
	public function capabilities(): array {
		return array_values( $this->capabilities );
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
	 * Subscribed events.
	 *
	 * @return array<string, string>
	 */
	public function subscribed_events(): array {
		return $this->events;
	}

	/**
	 * Declared flows.
	 *
	 * @return array<string, string>
	 */
	public function owned_flows(): array {
		return $this->flows;
	}

	/**
	 * Delivery: claim the flow of the event and "send" once.
	 *
	 * @param array<string, mixed> $envelope Envelope.
	 * @return void
	 * @throws RuntimeException      In mode `throw`.
	 * @throws PermanentDeliveryError In mode `permanent`.
	 */
	public function handle( array $envelope ): void {
		if ( 'throw' === $this->mode ) {
			throw new RuntimeException( 'workflow engine busy' );
		}
		if ( 'permanent' === $this->mode ) {
			throw new PermanentDeliveryError( 'recipe broken' );
		}
		$event            = (string) ( $envelope['event_id'] ?? '' );
		$this->received[] = $event;
		if ( 'ignore' === $this->mode ) {
			return;
		}
		foreach ( array_keys( $this->flows ) as $flow ) {
			if ( ( FlowOwnership::FLOWS[ $flow ]['event'] ?? '' ) === ( $envelope['event_type'] ?? '' ) ) {
				$this->run( $flow, $event, 'decline' === $this->mode ? 'decline' : 'take' );
			}
		}
	}

	/**
	 * Claim one occurrence and act on the outcome.
	 *
	 * @param string $flow     Flow.
	 * @param string $event    Event ID.
	 * @param string $decision Decision.
	 * @return string Outcome or error code.
	 */
	public function run( string $flow, string $event, string $decision = 'take' ): string {
		$result = null === $this->client ? new WP_Error( 'no_client' ) : $this->client->claim_flow( $flow, $event, $decision );
		$code   = $result instanceof WP_Error ? (string) $result->get_error_code() : (string) $result['outcome'];
		if ( in_array( $code, array( 'claimed', 'already_claimed' ), true ) && ! in_array( $flow . ':' . $event, $this->sent, true ) ) {
			$this->sent[] = $flow . ':' . $event;
		}
		$this->outcomes[] = $code;
		return $code;
	}
}
