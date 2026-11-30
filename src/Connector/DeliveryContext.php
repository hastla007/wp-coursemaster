<?php
/**
 * Delivery metadata for event subscribers (R0-19 §5.7 `DeliveryContext`; R3-12, E-583).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Connector;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable facts about one delivery of one event to one subscriber. The
 * delivery ID is stable across automatic retries, manual retries and
 * replays (the row in `ccap_outbox_delivery` is reused), so a transport such
 * as a signed webhook can send it as `X-CC-Delivery-Id` next to the
 * `event_id`; consumers still deduplicate on `event_id`.
 *
 * @api
 * @since 0.1.0
 */
final class DeliveryContext {

	/**
	 * Constructor.
	 *
	 * @param int    $delivery_id    Stable delivery ID (`ccap_outbox_delivery.id`).
	 * @param string $event_id       Event ID (UUID, same as `$envelope['event_id']`).
	 * @param string $subscriber_id  Subscriber (`connector:<id>`).
	 * @param int    $attempt        Attempt number of this delivery (1 = first, resets after a manual retry or replay).
	 * @param int    $manual_retries Manual retries and replays so far (0 = automatic delivery only).
	 */
	public function __construct(
		public readonly int $delivery_id,
		public readonly string $event_id,
		public readonly string $subscriber_id,
		public readonly int $attempt,
		public readonly int $manual_retries,
	) {
	}

	/**
	 * Whether an operator triggered this delivery again (retry or replay).
	 *
	 * @return bool
	 */
	public function is_redelivery(): bool {
		return $this->manual_retries > 0;
	}
}
