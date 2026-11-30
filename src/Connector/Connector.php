<?php
/**
 * Connector contract v1 (R0-19 §5.7, R3-01).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Connector;

defined( 'ABSPATH' ) || exit;

/**
 * A connector exchanges data between Course Captain and one partner plugin
 * (WooCommerce, Voucher Captain …). It registers on
 * `course_captain_register_connectors_v1`; the core calls it only after
 * the version handshake ({@see ContractRange}) succeeded and the operator
 * enabled it (Kap. 33). Every call into a connector is isolated: an
 * exception never reaches a core flow ({@see ConnectorRegistry}).
 *
 * The free core ships the contract and no connector (E-430).
 *
 * @api
 * @since 0.1.0
 */
interface Connector {

	/**
	 * Stable ID `^[a-z0-9][a-z0-9-]{0,47}$`, e.g. `woocommerce`, `voucher-captain`.
	 *
	 * @return string
	 */
	public function id(): string;

	/**
	 * Display name (already translated).
	 *
	 * @return string
	 */
	public function label(): string;

	/**
	 * SemVer of the connector code.
	 *
	 * @return string
	 */
	public function version(): string;

	/**
	 * Supported Course Captain contract range, e.g. `>=0.1 <2.0` or `^1.0`.
	 *
	 * @return string
	 */
	public function contract_range(): string;

	/**
	 * Partner detection through documented version APIs only (Kap. 33,
	 * never the plugin slug alone). Read-only: no option writes, no
	 * partner hooks.
	 *
	 * @return PartnerDetection
	 */
	public function detect_partner(): PartnerDetection;

	/**
	 * Capabilities out of {@see ConnectorRegistry::CAPABILITIES}
	 * (`grant_source`, `event_subscriber`, `code_redeemer`).
	 *
	 * @return list<string>
	 */
	public function capabilities(): array;

	/**
	 * Connection test without personal data: `{ok: bool, error_class?: string, message?: string}`.
	 *
	 * @return array<string, mixed>
	 */
	public function health_check(): array;
}
