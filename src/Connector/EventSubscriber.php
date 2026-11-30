<?php
/**
 * Connector with the capability `event_subscriber` (R0-19 §5.7).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Connector;

defined( 'ABSPATH' ) || exit;

/**
 * Receives outbox events (envelope v1, R0-19 §5.1) at least once, in
 * `object_version` order per object. Consumers MUST deduplicate on
 * `event_id` and drop older `object_version`s. Events whose
 * `privacy_tags` go beyond `personal_ref`/`access_state` reach the
 * subscriber only after the operator granted those classes (E-120).
 *
 * @api
 * @since 0.1.0
 */
interface EventSubscriber {

	/**
	 * Subscribed event types (`grant.*` suffix wildcard allowed) => accepted schema major, e.g. `['grant.*' => '1']`.
	 *
	 * @return array<string, string>
	 */
	public function subscribed_events(): array;

	/**
	 * Handle one envelope. Return normally on success; throw
	 * {@see \CourseCaptain\Event\PermanentDeliveryError} for errors a retry
	 * cannot fix; any other exception is retried with backoff.
	 *
	 * @param array<string, mixed> $envelope Event envelope v1.
	 * @return void
	 */
	public function handle( array $envelope ): void;
}
