<?php
/**
 * Neutral partner connector for the R3-19 contract suite.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Support;

use CourseCaptain\Access\GrantSourceAdapter;
use CourseCaptain\Access\SourceStatusMapper;
use CourseCaptain\Connector\ConnectorClient;
use CourseCaptain\Connector\ContextAwareSubscriber;
use CourseCaptain\Connector\DeliveryContext;
use CourseCaptain\Connector\GrantSourceConnector;
use CourseCaptain\Connector\PartnerDetection;
use RuntimeException;

/**
 * One partner of a financial fixture (`tests/fixtures/financial/*.json`):
 * a shop, a voucher system or an affiliate system, reduced to what the
 * Course Captain contract v1 sees. It owns a {@see FinancialSource}
 * (profile `voucher|order|affiliate`), talks to the core only through its
 * {@see ConnectorClient} and, as an event subscriber, deduplicates on
 * `event_id` like a real consumer (R0-19 §5.1): `$applied` counts every
 * delivery per event ID, `$effects` lists the event IDs it acted on once.
 *
 * No partner code, no money: amounts in a fixture stay in the fixture.
 */
final class FinancialPartner implements GrantSourceConnector, ContextAwareSubscriber {

	/**
	 * Grant source of the partner.
	 *
	 * @var FinancialSource
	 */
	public FinancialSource $source;

	/**
	 * Client returned by the registry (set on registration).
	 *
	 * @var ConnectorClient|null
	 */
	public ?ConnectorClient $client = null;

	/**
	 * Every delivery: `{event_id, event_type, delivery_id, attempt, redelivery}`.
	 *
	 * @var list<array<string, mixed>>
	 */
	public array $received = array();

	/**
	 * Deliveries per event ID.
	 *
	 * @var array<string, int>
	 */
	public array $applied = array();

	/**
	 * Event IDs the partner acted on (once each).
	 *
	 * @var list<string>
	 */
	public array $effects = array();

	/**
	 * Envelopes as received (for payload checks).
	 *
	 * @var list<array<string, mixed>>
	 */
	public array $envelopes = array();

	/**
	 * Next deliveries fail (transient) while > 0.
	 *
	 * @var int
	 */
	public int $fail_deliveries = 0;

	/**
	 * Detected partner version.
	 *
	 * @var string
	 */
	public string $partner_version = '2.0.0';

	/**
	 * Partner version range the connector needs ('' = not checked, E-660).
	 *
	 * @var string
	 */
	public string $partner_required = '';

	/**
	 * Partner plugin state `active|installed|missing`.
	 *
	 * @var string
	 */
	public string $partner = 'active';

	/**
	 * Constructor.
	 *
	 * @param string                $id           Connector ID.
	 * @param string                $profile      `voucher|order|affiliate`.
	 * @param string[]              $capabilities Capabilities.
	 * @param string                $range        Contract range.
	 * @param array<string, string> $events       Subscribed events.
	 */
	public function __construct(
		public string $id,
		string $profile,
		public array $capabilities = array( 'grant_source', 'event_subscriber' ),
		public string $range = '>=0.1 <2.0',
		public array $events = array( 'grant.*' => '1' ),
	) {
		$this->source = new FinancialSource( $profile );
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
		return 'Financial partner ' . $this->id;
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
		return $this->range;
	}

	/**
	 * Partner detection (with the minimum partner version, E-660).
	 *
	 * @return PartnerDetection
	 */
	public function detect_partner(): PartnerDetection {
		return match ( $this->partner ) {
			'missing'   => PartnerDetection::missing(),
			'installed' => PartnerDetection::installed(),
			default     => PartnerDetection::active( $this->partner_version, $this->partner_required ),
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
		return $this->source->fail_snapshot ? array(
			'ok'          => false,
			'error_class' => 'partner_error',
		) : array( 'ok' => true );
	}

	/**
	 * Adapter.
	 *
	 * @return GrantSourceAdapter
	 */
	public function grant_source_adapter(): GrantSourceAdapter {
		return $this->source;
	}

	/**
	 * Mapper.
	 *
	 * @return SourceStatusMapper
	 */
	public function source_status_mapper(): SourceStatusMapper {
		return $this->source;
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
	 * Handle without context (not used by the dispatcher for this class).
	 *
	 * @param array<string, mixed> $envelope Envelope.
	 * @return void
	 */
	public function handle( array $envelope ): void {
		$this->handle_delivery( $envelope, new DeliveryContext( 0, (string) ( $envelope['event_id'] ?? '' ), 'connector:' . $this->id, 1, 0 ) );
	}

	/**
	 * Handle one delivery; dedupe on `event_id`.
	 *
	 * @param array<string, mixed> $envelope Envelope.
	 * @param DeliveryContext      $context  Context.
	 * @return void
	 * @throws RuntimeException While deliveries are set to fail.
	 */
	public function handle_delivery( array $envelope, DeliveryContext $context ): void {
		if ( $this->fail_deliveries > 0 ) {
			--$this->fail_deliveries;
			throw new RuntimeException( 'partner endpoint down' );
		}
		$event_id                   = (string) ( $envelope['event_id'] ?? '' );
		$this->received[]           = array(
			'event_id'    => $event_id,
			'event_type'  => (string) ( $envelope['event_type'] ?? '' ),
			'delivery_id' => $context->delivery_id,
			'attempt'     => $context->attempt,
			'redelivery'  => $context->is_redelivery(),
		);
		$this->applied[ $event_id ] = ( $this->applied[ $event_id ] ?? 0 ) + 1;
		if ( 1 === $this->applied[ $event_id ] ) {
			$this->effects[]   = $event_id;
			$this->envelopes[] = $envelope;
		}
	}
}
