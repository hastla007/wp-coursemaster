<?php
/**
 * Registration of the example connector.
 *
 * @package AcmeCourseConnector
 */

declare(strict_types=1);

namespace AcmeCourseConnector;

use CourseCaptain\Connector\ConnectorClient;
use CourseCaptain\Connector\ConnectorRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Hook callback for `course_captain_register_connectors_v1`.
 *
 * This class implements no Course Captain interface, so the plugin file can
 * load it even when Course Captain is missing. The connector class itself is
 * loaded only inside the callback, when the interfaces exist.
 */
final class Bootstrap {

	/**
	 * Client bound to the connector ID (null until registered or when the
	 * registration was rejected).
	 *
	 * @var ConnectorClient|null
	 */
	private static ?ConnectorClient $client = null;

	/**
	 * Register the connector.
	 *
	 * A rejected registration (`ccap_validation_failed` with `reason`
	 * `invalid_id`, `duplicate_id` or `invalid_capabilities`) never throws;
	 * Course Captain lists it in System status > Integrations and in the
	 * diagnostics package.
	 *
	 * @param ConnectorRegistry $registry Registry of this request.
	 * @return void
	 */
	public static function register( ConnectorRegistry $registry ): void {
		require_once __DIR__ . '/AcmeConnector.php';
		$client       = $registry->register( new AcmeConnector() );
		self::$client = $client instanceof ConnectorClient ? $client : null;
	}

	/**
	 * Client for commands, queries and flow claims (`command()`, `query()`,
	 * `claim_flow()`); null when not registered.
	 *
	 * @return ConnectorClient|null
	 */
	public static function client(): ?ConnectorClient {
		return self::$client;
	}
}
