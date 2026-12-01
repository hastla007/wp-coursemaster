<?php
/**
 * Connector that contributes partner checks to the diagnosis (R3-14).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Connector;

defined( 'ABSPATH' ) || exit;

/**
 * Optional interface (contract feature `connectors.diagnostics.v1`,
 * additive to the connector contract v1). Partner checks – for example the
 * state of a shop, the order storage or orphaned product mappings – are
 * contributed by the connector and shown on its connector page only while
 * the connector is registered (R0-04 K-11: diagnosis entries come from the
 * adapter, the core ships none). The core normalizes every entry (closed
 * status list, plain text, length limits, at most
 * {@see ConnectorSettings::MAX_CHECKS} entries) and never passes it on to
 * a third party; the diagnostics package only carries ID and status.
 *
 * @api
 * @since 0.1.0
 */
interface DiagnosticConnector extends Connector {

	/**
	 * Read-only partner checks without personal data:
	 * `list<{id: string, status: good|recommended|critical, label: string, detail?: string}>`.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function diagnostics(): array;
}
