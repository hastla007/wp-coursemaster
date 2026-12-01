<?php
/**
 * Connector with operator settings hosted by the core (R3-14).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Connector;

defined( 'ABSPATH' ) || exit;

/**
 * Optional interface (contract feature `connectors.settings.v1`, additive
 * to the connector contract v1, no capability string). A connector that
 * implements it declares its settings fields; the core renders them on the
 * connector page of "System status > Integrations" **only while the
 * connector is registered** (R0-04 K-11, R0-27 SET-127), validates them with
 * the rules of the settings register, stores them (option
 * `course_captain_connector_settings`, not autoloaded), audits changed keys
 * without values and hands the values back through
 * {@see ConnectorSettings::values()}. When the connector is missing the
 * stored values stay untouched and nothing is shown.
 *
 * Field keys follow `^[a-z][a-z0-9_]{0,39}$`; a definition has `type`
 * (`bool|int|enum|set|string|text|email|url|host_list`), `default`,
 * `label` and optionally `description`, `secret` (bool) and the type rules
 * of the register (`min`, `max`, `values`) plus `labels` (value => text) for `enum`/`set`. Secrets are never
 * stored by the core: they are read from the constant
 * `COURSE_CAPTAIN_<ID>_<KEY>` in `wp-config.php` (E-87) and never shown.
 * Invalid definitions are dropped and listed in the page; an exception
 * never reaches the page ({@see ConnectorRegistry::guard()}).
 *
 * @api
 * @since 0.1.0
 */
interface ConfigurableConnector extends Connector {

	/**
	 * Settings fields: key => definition.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function settings_fields(): array;
}
