<?php
/**
 * Connector that can take over native Course Captain flows (R3-17).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Connector;

defined( 'ABSPATH' ) || exit;

/**
 * Capability `flow_owner` (contract feature `connectors.flow_owner.v1`,
 * additive to the connector contract v1). A connector, typically a
 * workflow engine such as Workflow Captain, declares which native flows of
 * the core it **can** take over. Declaring alone changes nothing: a flow is
 * handed over only while
 *
 * 1. the flow key is in the closed core list {@see FlowOwnership::FLOWS}
 *    with the flow contract major {@see FlowOwnership::FLOW_MAJOR},
 * 2. the operator accepted the takeover for this connector (E-259, visible
 *    in the admin, switchable off at any time),
 * 3. the connector is registered, compatible, enabled, neither paused nor
 *    `failed`, and receives the triggering event of the flow.
 *
 * Even then the core suppresses its own action only after the connector
 * claimed the single occurrence with {@see ConnectorClient::claim_flow()}
 * (durable acceptance, compare-and-set on the core row). Whatever the
 * connector does not claim – because it is missing, expired, disabled,
 * incompatible, failing or simply late – the core performs natively; an
 * occurrence the core already performed can no longer be claimed.
 *
 * The free core ships no flow owner (E-430, E-570).
 *
 * @api
 * @since 0.1.0
 */
interface FlowOwnerConnector extends Connector, EventSubscriber {

	/**
	 * Flows the connector can take over: flow key => flow contract major,
	 * e.g. `['mail.access_granted' => '1']`. Unknown keys, native-only keys
	 * and other majors are ignored and listed in the diagnostics; they never
	 * reject the registration.
	 *
	 * @return array<string, string>
	 */
	public function owned_flows(): array;
}
