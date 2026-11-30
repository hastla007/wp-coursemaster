<?php
/**
 * Command and query gateway of one registered connector (R0-19 §4.1, R3-01).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Connector;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Handed out by {@see ConnectorRegistry::register()} and bound to that
 * connector's ID: a connector can only act as itself. Neither method
 * throws; failures come back as `WP_Error` with `data.status`,
 * `data.error_class`, `data.retryable` and `data.correlation_id`.
 *
 * @api
 * @since 0.1.0
 */
final class ConnectorClient {

	/**
	 * Constructor (only the registry creates clients).
	 *
	 * @param ConnectorRegistry $registry     Registry.
	 * @param string            $connector_id Bound connector ID.
	 * @internal
	 */
	public function __construct( private ConnectorRegistry $registry, private string $connector_id ) {
	}

	/**
	 * Connector ID this client acts for.
	 *
	 * @return string
	 */
	public function connector_id(): string {
		return $this->connector_id;
	}

	/**
	 * Send a versioned command (envelope {@see CommandProcessor}); idempotent per `idempotency_key`.
	 *
	 * @param array<string, mixed> $command Command envelope v1.
	 * @return array<string, mixed>|WP_Error
	 */
	public function command( array $command ) {
		return ( new CommandProcessor( $this->registry ) )->execute( $this->connector_id, $command );
	}

	/**
	 * Run a read query (`contract`, `grants`, `command`).
	 *
	 * @param string               $query Query name.
	 * @param array<string, mixed> $args  Arguments.
	 * @return array<string, mixed>|WP_Error
	 */
	public function query( string $query, array $args = array() ) {
		return ( new QueryService( $this->registry ) )->run( $this->connector_id, $query, $args );
	}

	/**
	 * Claim (`take`) or hand back (`decline`) one occurrence of a flow this
	 * connector took over (R3-17, capability `flow_owner`). Act only on the
	 * outcomes `claimed` and `already_claimed`; on `native` the core acted
	 * or acts itself, on `no_action` there is nothing to do. Idempotent.
	 *
	 * @param string $flow     Flow key out of {@see FlowOwnership::FLOWS}, e.g. `mail.access_granted`.
	 * @param string $event_id Event ID of the triggering event (from the delivered envelope).
	 * @param string $decision `take` (default) or `decline`.
	 * @return array<string, mixed>|WP_Error `{schema_version, flow, event_id, outcome, owner, correlation_id}`.
	 */
	public function claim_flow( string $flow, string $event_id, string $decision = 'take' ) {
		return FlowOwnership::claim( $this->registry, $this->connector_id, $flow, $event_id, $decision );
	}
}
