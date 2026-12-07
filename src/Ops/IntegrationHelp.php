<?php
/**
 * Plain-language help for integration errors and states: what happened,
 * what to do next and whether a retry helps (R0-34 §3.3 "Allgemein";
 * SUITE-109, SEAM-105).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Ops;

use CourseCaptain\Connector\ConnectorHealth;

defined( 'ABSPATH' ) || exit;

/**
 * One translated entry per error class of the connector contract (R0-19 §6,
 * {@see ConnectorHealth::error_class()}) and one next step per integration
 * state. Unknown classes fall back to `internal`, like everywhere else.
 * The texts never contain error texts of the partner, payloads or persons;
 * the class code is shown next to them by the caller.
 *
 * `retry` tells the operator what a manual retry does:
 * - `auto`: temporary; Course Captain retries by itself, a manual retry may help now.
 * - `after_fix`: a retry only helps after the cause was fixed.
 * - `never`: a retry of the same event gives the same result; discard it or replay later.
 */
final class IntegrationHelp {

	public const RETRY_AUTO      = 'auto';
	public const RETRY_AFTER_FIX = 'after_fix';
	public const RETRY_NEVER     = 'never';

	/**
	 * Retry behaviour per error class.
	 *
	 * @var array<string, string>
	 */
	public const RETRY = array(
		'timeout'               => self::RETRY_AUTO,
		'network'               => self::RETRY_AUTO,
		'rate_limited'          => self::RETRY_AUTO,
		'partner_error'         => self::RETRY_AUTO,
		'hold_mode'             => self::RETRY_AUTO,
		'auth_failed'           => self::RETRY_AFTER_FIX,
		'not_configured'        => self::RETRY_AFTER_FIX,
		'incompatible_contract' => self::RETRY_AFTER_FIX,
		'validation'            => self::RETRY_AFTER_FIX,
		'internal'              => self::RETRY_AFTER_FIX,
		'conflict'              => self::RETRY_AFTER_FIX,
		'not_allowed'           => self::RETRY_AFTER_FIX,
		'retention'             => self::RETRY_NEVER,
	);

	/**
	 * Help for one error class.
	 *
	 * @param string $error_class Error class (unknown values count as `internal`).
	 * @return array{class: string, label: string, text: string, next_step: string, retry: string}
	 */
	public static function error( string $error_class ): array {
		$class = ConnectorHealth::error_class( $error_class );
		switch ( $class ) {
			case 'timeout':
				$label = __( 'Timeout', 'course-captain' );
				$text  = __( 'The partner did not answer in time.', 'course-captain' );
				$next  = __( 'Course Captain retries automatically. If this happens often, check the load of the partner system.', 'course-captain' );
				break;
			case 'network':
				$label = __( 'Network error', 'course-captain' );
				$text  = __( 'The connection to the partner could not be established.', 'course-captain' );
				$next  = __( 'Course Captain retries automatically. If it lasts, check that the partner system is reachable.', 'course-captain' );
				break;
			case 'rate_limited':
				$label = __( 'Too many requests', 'course-captain' );
				$text  = __( 'The partner temporarily accepts no further requests.', 'course-captain' );
				$next  = __( 'Wait; Course Captain retries automatically later. No action is needed.', 'course-captain' );
				break;
			case 'partner_error':
				$label = __( 'Partner reports an error', 'course-captain' );
				$text  = __( 'The partner plugin or the connector reported an error while processing.', 'course-captain' );
				$next  = __( 'Look for the correlation ID in the log of the partner plugin. After fixing the cause, retry the failed events.', 'course-captain' );
				break;
			case 'hold_mode':
				$label = __( 'Held back', 'course-captain' );
				$text  = __( 'Outgoing messages are held for the whole site (hold mode).', 'course-captain' );
				$next  = __( 'Check the site identity under System status and release the held messages. The events wait until then.', 'course-captain' );
				break;
			case 'auth_failed':
				$label = __( 'Login failed', 'course-captain' );
				$text  = __( 'The partner rejected the login or the key of the connector.', 'course-captain' );
				$next  = __( 'Check or renew the key in the settings of the connector, then run the connection test.', 'course-captain' );
				break;
			case 'not_configured':
				$label = __( 'Setup incomplete', 'course-captain' );
				$text  = __( 'The connector is missing settings it needs for the exchange.', 'course-captain' );
				$next  = __( 'Complete the settings of the connector, then run the connection test.', 'course-captain' );
				break;
			case 'incompatible_contract':
				$label = __( 'Not compatible', 'course-captain' );
				$text  = __( 'The versions of Course Captain, connector and partner plugin do not fit together.', 'course-captain' );
				$next  = __( 'Update the partner plugin or the connector to a compatible version, then run the connection test. Waiting events are kept.', 'course-captain' );
				break;
			case 'validation':
				$label = __( 'Data rejected', 'course-captain' );
				$text  = __( 'The partner rejected the data of this event as not valid.', 'course-captain' );
				$next  = __( 'A retry without a change gives the same result. Clarify the cause with the support of the partner plugin, then retry or discard the events.', 'course-captain' );
				break;
			case 'conflict':
				$label = __( 'Conflict', 'course-captain' );
				$text  = __( 'The partner has a different state for this object than Course Captain.', 'course-captain' );
				$next  = __( 'Run the reconcile with the source, then retry the failed events.', 'course-captain' );
				break;
			case 'not_allowed':
				$label = __( 'Not allowed', 'course-captain' );
				$text  = __( 'The partner does not allow this action for the connector.', 'course-captain' );
				$next  = __( 'Check the rights of the connector in the partner plugin, then retry the failed events.', 'course-captain' );
				break;
			case 'retention':
				$label = __( 'Waited too long', 'course-captain' );
				$text  = __( 'The event waited longer than the retention period and was not delivered.', 'course-captain' );
				$next  = __( 'A retry is not useful. Discard the event; if it is still in the log, a replay from its date delivers it again.', 'course-captain' );
				break;
			default:
				$label = __( 'Internal error', 'course-captain' );
				$text  = __( 'An unexpected error occurred in Course Captain or in the connector.', 'course-captain' );
				$next  = __( 'Download the support export of this integration and give it to the support together with the correlation ID.', 'course-captain' );
		}
		return array(
			'class'     => $class,
			'label'     => $label,
			'text'      => $text,
			'next_step' => $next,
			'retry'     => self::RETRY[ $class ] ?? self::RETRY_AFTER_FIX,
		);
	}

	/**
	 * Next step for an integration state, or null when nothing is to do.
	 *
	 * @param string $state  State.
	 * @param string $reason State reason.
	 * @return string|null
	 */
	public static function next_step( string $state, string $reason ): ?string {
		switch ( $state . '/' . $reason ) {
			case 'inactive/plugin_inactive':
				return __( 'To exchange data again, activate the plugin under Plugins.', 'course-captain' );
			case 'active_incompatible/version_too_low':
				return __( 'Update the plugin to the required version, then run the connection test.', 'course-captain' );
			case 'active_incompatible/version_too_high':
				return __( 'Update Course Captain or the connector to a version that supports this plugin version.', 'course-captain' );
			case 'active_incompatible/contract_major_mismatch':
			case 'active_incompatible/connector_contract_mismatch':
				return __( 'Update the connector or Course Captain so that the contract versions fit. Waiting events are kept.', 'course-captain' );
			case 'active_compatible/not_enabled':
				return __( 'Check the privacy class and the events, then enable the connector.', 'course-captain' );
			case 'degraded/retries_pending':
				return __( 'Course Captain retries automatically. Act only if this lasts longer.', 'course-captain' );
			case 'degraded/queue_stale':
				return __( 'Check that the WordPress scheduled tasks (WP-Cron or a server cron job) run regularly.', 'course-captain' );
			case 'degraded/dead_letters_present':
				return __( 'Fix the cause (see the error class of the failed events), then retry or discard the failed events.', 'course-captain' );
			case 'degraded/paused_by_admin':
				return __( 'Resume the delivery as soon as possible; waiting events are discarded after 30 days.', 'course-captain' );
			case 'failed/auth_failed':
				return __( 'Check or renew the key in the settings of the connector, then run the connection test.', 'course-captain' );
		}
		if ( 'failed' === $state ) {
			return __( 'Fix the cause, then run the connection test; a successful test restarts the delivery. If you need help, give the support the error ID or the support export of this integration.', 'course-captain' );
		}
		return null;
	}
}
