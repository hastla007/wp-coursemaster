<?php
/**
 * Event subscriber that also receives the delivery context (R3-12, E-583).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Connector;

defined( 'ABSPATH' ) || exit;

/**
 * Optional extension of {@see EventSubscriber} (additive, contract v1): the
 * dispatcher calls `handle_delivery()` instead of `handle()` and passes the
 * stable delivery ID, the attempt and whether an operator re-sent the event.
 * Transports that need a delivery ID (signed webhooks, R0-19 §5.7,
 * `docs/api/webhook-signature.v1.json`) implement this interface; the
 * free core ships no such transport (E-38, E-430).
 *
 * @api
 * @since 0.1.0
 */
interface ContextAwareSubscriber extends EventSubscriber {

	/**
	 * Handle one envelope with its delivery context. Same error contract as
	 * {@see EventSubscriber::handle()}.
	 *
	 * @param array<string, mixed> $envelope Event envelope v1.
	 * @param DeliveryContext      $context  Delivery context.
	 * @return void
	 */
	public function handle_delivery( array $envelope, DeliveryContext $context ): void;
}
