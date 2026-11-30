<?php
/**
 * Test double of a partner connector (R3-01 contract tests).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Support;

use CourseCaptain\Access\FakeSource;
use CourseCaptain\Access\GrantSourceAdapter;
use CourseCaptain\Access\SourceStatusMapper;
use CourseCaptain\Connector\EventSubscriber;
use CourseCaptain\Connector\GrantSourceConnector;
use CourseCaptain\Connector\PartnerDetection;
use CourseCaptain\Event\PermanentDeliveryError;
use RuntimeException;

/**
 * Configurable connector with the capabilities `grant_source` (FakeSource,
 * source type `fake`) and `event_subscriber`. Each method can be told to
 * throw, so the tests can prove error isolation.
 */
final class FakeConnector implements GrantSourceConnector, EventSubscriber {

	/**
	 * Source objects.
	 *
	 * @var FakeSource
	 */
	public FakeSource $source;

	/**
	 * Received envelopes.
	 *
	 * @var list<array<string, mixed>>
	 */
	public array $received = array();

	/**
	 * Methods that throw (`detect_partner`, `handle`, `subscribed_events`, `health_check`, `id`, `snapshot` …).
	 *
	 * @var list<string>
	 */
	public array $throws = array();

	/**
	 * `handle` throws a permanent error.
	 *
	 * @var bool
	 */
	public bool $permanent = false;

	/**
	 * Result of `health_check()` (R3-10: e.g. `{ok: false, error_class: auth_failed}`).
	 *
	 * @var array<string, mixed>
	 */
	public array $health = array( 'ok' => true );

	/**
	 * Detected partner version (R3-11: partner updates between requests).
	 *
	 * @var string
	 */
	public string $partner_version = '4.5.6';

	/**
	 * Constructor.
	 *
	 * @param string                $id           ID.
	 * @param string                $range        Contract range.
	 * @param string                $partner      `missing|installed|active`.
	 * @param string[]              $capabilities Capabilities.
	 * @param array<string, string> $events       Subscribed events.
	 */
	public function __construct(
		public string $id = 'fake-shop',
		public string $range = '>=0.1 <2.0',
		public string $partner = 'active',
		public array $capabilities = array( 'grant_source', 'event_subscriber' ),
		public array $events = array( 'grant.*' => '1' ),
	) {
		$this->source = new FakeSource();
	}

	/**
	 * Throw when configured.
	 *
	 * @param string $method Method.
	 * @return void
	 * @throws RuntimeException When configured.
	 */
	private function maybe_throw( string $method ): void {
		if ( in_array( $method, $this->throws, true ) ) {
			throw new RuntimeException( esc_html( 'boom in ' . $method . ' secret@example.org' ) );
		}
	}

	/**
	 * ID.
	 *
	 * @return string
	 */
	public function id(): string {
		$this->maybe_throw( 'id' );
		return $this->id;
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label(): string {
		return 'Fake Shop';
	}

	/**
	 * Version.
	 *
	 * @return string
	 */
	public function version(): string {
		return '1.2.3';
	}

	/**
	 * Contract range.
	 *
	 * @return string
	 */
	public function contract_range(): string {
		$this->maybe_throw( 'contract_range' );
		return $this->range;
	}

	/**
	 * Partner detection.
	 *
	 * @return PartnerDetection
	 */
	public function detect_partner(): PartnerDetection {
		$this->maybe_throw( 'detect_partner' );
		return match ( $this->partner ) {
			'missing'   => PartnerDetection::missing(),
			'installed' => PartnerDetection::installed(),
			default     => PartnerDetection::active( $this->partner_version ),
		};
	}

	/**
	 * Capabilities.
	 *
	 * @return list<string>
	 */
	public function capabilities(): array {
		return $this->capabilities;
	}

	/**
	 * Health check.
	 *
	 * @return array<string, mixed>
	 */
	public function health_check(): array {
		$this->maybe_throw( 'health_check' );
		return $this->health;
	}

	/**
	 * Adapter.
	 *
	 * @return GrantSourceAdapter
	 */
	public function grant_source_adapter(): GrantSourceAdapter {
		$this->maybe_throw( 'adapter' );
		if ( in_array( 'snapshot', $this->throws, true ) ) {
			return new class() implements GrantSourceAdapter {
				/**
				 * Source type.
				 *
				 * @return string
				 */
				public function source_type(): string {
					return 'fake';
				}

				/**
				 * Contract version.
				 *
				 * @return string
				 */
				public function contract_version(): string {
					return '1.0.0';
				}

				/**
				 * Snapshot.
				 *
				 * @param string $reference Reference.
				 * @return array<string, mixed>|null
				 * @throws RuntimeException For every reference (partner down).
				 */
				public function snapshot( string $reference ): ?array {
					if ( '' === $reference ) {
						return null;
					}
					throw new RuntimeException( esc_html( 'partner down ' . $reference ) );
				}
			};
		}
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
		$this->maybe_throw( 'subscribed_events' );
		return $this->events;
	}

	/**
	 * Handle an envelope.
	 *
	 * @param array<string, mixed> $envelope Envelope.
	 * @return void
	 * @throws PermanentDeliveryError When configured as permanent.
	 */
	public function handle( array $envelope ): void {
		if ( $this->permanent ) {
			throw new PermanentDeliveryError( 'rejected' );
		}
		$this->maybe_throw( 'handle' );
		$this->received[] = $envelope;
	}
}
