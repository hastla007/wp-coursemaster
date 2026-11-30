<?php
/**
 * Test double of a signed-webhook transport (R3-12 contract tests, E-583).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Support;

use CourseCaptain\Connector\Connector;
use CourseCaptain\Connector\ContextAwareSubscriber;
use CourseCaptain\Connector\DeliveryContext;
use CourseCaptain\Connector\PartnerDetection;

/**
 * Builds the HTTP request a webhook connector would send (no network): raw
 * JSON body, `X-CC-Signature`, `X-CC-Event-Id`, `X-CC-Delivery-Id`. Proves
 * that the core's extension point carries everything the signing contract
 * in `docs/api/webhook-signature.v1.json` needs. Not shipped (Pro, E-38).
 */
final class FakeWebhookConnector implements Connector, ContextAwareSubscriber {

	/**
	 * Requests "sent": `{headers, body}`.
	 *
	 * @var list<array{headers: array<string, string>, body: string}>
	 */
	public array $requests = array();

	/**
	 * Unique event IDs the receiver applied (dedupe on `event_id`).
	 *
	 * @var array<string, int>
	 */
	public array $applied = array();

	/**
	 * Constructor.
	 *
	 * @param string[] $secrets Active secrets (rotation: two).
	 * @phpstan-param list<string> $secrets
	 * @param int      $clock   Sender clock.
	 */
	public function __construct( public array $secrets = array( 'test-secret-current-0001-not-real' ), public int $clock = 1795000000 ) {
	}

	/**
	 * ID.
	 *
	 * @return string
	 */
	public function id(): string {
		return 'fake-webhook';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label(): string {
		return 'Fake Webhook';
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
	 * Standalone transport.
	 *
	 * @return PartnerDetection
	 */
	public function detect_partner(): PartnerDetection {
		return PartnerDetection::standalone();
	}

	/**
	 * Capabilities.
	 *
	 * @return list<string>
	 */
	public function capabilities(): array {
		return array( 'event_subscriber' );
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
	 * Subscriptions.
	 *
	 * @return array<string, string>
	 */
	public function subscribed_events(): array {
		return array( 'grant.*' => '1' );
	}

	/**
	 * Fallback without context (never used by the dispatcher for this class).
	 *
	 * @param array<string, mixed> $envelope Envelope.
	 * @return void
	 */
	public function handle( array $envelope ): void {
		$this->send( $envelope, 0 );
	}

	/**
	 * Build and "send" the signed request.
	 *
	 * @param array<string, mixed> $envelope Envelope.
	 * @param DeliveryContext      $context  Context.
	 * @return void
	 */
	public function handle_delivery( array $envelope, DeliveryContext $context ): void {
		$this->send( $envelope, $context->delivery_id );
	}

	/**
	 * Signed request; the receiver side deduplicates on the event ID.
	 *
	 * @param array<string, mixed> $envelope    Envelope.
	 * @param int                  $delivery_id Delivery ID.
	 * @return void
	 */
	private function send( array $envelope, int $delivery_id ): void {
		$body                 = (string) wp_json_encode( $envelope );
		$this->requests[]     = array(
			'headers' => array(
				'Content-Type'     => 'application/json',
				'X-CC-Signature'   => WebhookSignatureReference::sign( $this->secrets, $this->clock, $body ),
				'X-CC-Event-Id'    => (string) $envelope['event_id'],
				'X-CC-Delivery-Id' => (string) $delivery_id,
			),
			'body'    => $body,
		);
		$id                   = (string) $envelope['event_id'];
		$this->applied[ $id ] = ( $this->applied[ $id ] ?? 0 ) + 1;
	}
}
