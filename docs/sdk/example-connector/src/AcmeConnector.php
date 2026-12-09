<?php
/**
 * The example connector.
 *
 * @package AcmeCourseConnector
 */

declare(strict_types=1);

namespace AcmeCourseConnector;

use CourseCaptain\Connector\ConfigurableConnector;
use CourseCaptain\Connector\ConnectorSettings;
use CourseCaptain\Connector\DiagnosticConnector;
use CourseCaptain\Connector\EventSubscriber;
use CourseCaptain\Connector\PartnerDetection;
use CourseCaptain\Event\PermanentDeliveryError;

defined( 'ABSPATH' ) || exit;

/**
 * Event subscriber with settings and partner checks.
 *
 * - Capability `event_subscriber`: receives `grant.*` events (schema major 1)
 *   through the Course Captain outbox, at least once, ordered by
 *   `object_version` per object.
 * - `ConfigurableConnector`: one normal setting and one secret (read by
 *   Course Captain from a constant, never stored).
 * - `DiagnosticConnector`: read-only checks for the connector page.
 *
 * Instead of calling a partner system it keeps the metadata of the last
 * events in its own option (no personal data: no `user_ref`, no payload).
 */
final class AcmeConnector implements EventSubscriber, ConfigurableConnector, DiagnosticConnector {

	public const ID          = 'acme-example';
	public const OPTION      = 'acme_course_connector_state';
	public const MAX_OBJECTS = 500;

	/**
	 * Stable ID (`^[a-z0-9][a-z0-9-]{0,47}$`).
	 *
	 * @return string
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * Display name (translated).
	 *
	 * @return string
	 */
	public function label(): string {
		return __( 'Acme example connector', 'acme-course-connector' );
	}

	/**
	 * SemVer of this connector.
	 *
	 * @return string
	 */
	public function version(): string {
		return VERSION;
	}

	/**
	 * Supported Course Captain contract versions (0.1.x today, 1.x after the
	 * first release). Outside the range the connector is
	 * `active_incompatible` and never called again.
	 *
	 * @return string
	 */
	public function contract_range(): string {
		return '>=0.1 <2.0';
	}

	/**
	 * No partner plugin: the example stands alone. A real connector checks
	 * the documented version API of its partner, for example
	 * `defined( 'WC_VERSION' ) ? PartnerDetection::active( WC_VERSION, '>=8.0.0 <12.0' ) : PartnerDetection::missing()`.
	 *
	 * @return PartnerDetection
	 */
	public function detect_partner(): PartnerDetection {
		return PartnerDetection::standalone();
	}

	/**
	 * Capabilities.
	 *
	 * @return list<string>
	 */
	public function capabilities(): array {
		return array( 'event_subscriber' );
	}

	/**
	 * Connection test (System status > Integrations, `wp course-captain integrations test`).
	 *
	 * @return array<string, mixed>
	 */
	public function health_check(): array {
		return array( 'ok' => true );
	}

	/**
	 * Subscribed events: type or prefix with `*` => accepted schema major.
	 *
	 * @return array<string, string>
	 */
	public function subscribed_events(): array {
		return array( 'grant.*' => '1' );
	}

	/**
	 * Handle one envelope (v1).
	 *
	 * Return normally on success. Throw PermanentDeliveryError when a retry
	 * cannot help (the delivery ends as `failed` at once); any other
	 * exception is retried with backoff and ends as dead letter after the
	 * last attempt.
	 *
	 * @param array<string, mixed> $envelope Event envelope v1.
	 * @return void
	 * @throws PermanentDeliveryError When the envelope has no event ID.
	 */
	public function handle( array $envelope ): void {
		$event_id = (string) ( $envelope['event_id'] ?? '' );
		if ( '' === $event_id ) {
			throw new PermanentDeliveryError( 'missing_event_id' );
		}
		$state = self::state();

		// At least once: the same event can arrive again (retry, replay).
		if ( in_array( $event_id, array_column( $state['log'], 'event_id' ), true ) ) {
			return;
		}

		// Ordered per object, but a replay can bring an older version: drop it.
		$object  = (string) ( $envelope['object_type'] ?? '' ) . ':' . (string) ( $envelope['object_id'] ?? '' );
		$version = (int) ( $envelope['object_version'] ?? 0 );
		if ( isset( $state['versions'][ $object ] ) && $version < $state['versions'][ $object ] ) {
			return;
		}

		// A real connector would call its partner here. Unknown envelope
		// fields must be ignored (minor versions are additive).
		$state['versions'][ $object ] = $version;
		$state['log'][]               = array(
			'event_id'       => $event_id,
			'event_type'     => (string) ( $envelope['event_type'] ?? '' ),
			'schema_version' => (string) ( $envelope['schema_version'] ?? '' ),
			'occurred_at'    => (string) ( $envelope['occurred_at'] ?? '' ),
			'correlation_id' => (string) ( $envelope['correlation_id'] ?? '' ),
		);

		$limit             = (int) ( ConnectorSettings::values( self::ID )['log_limit'] ?? 20 );
		$state['log']      = array_slice( $state['log'], -max( 1, $limit ) );
		$state['versions'] = array_slice( $state['versions'], -self::MAX_OBJECTS, null, true );
		update_option( self::OPTION, $state, false );
	}

	/**
	 * Settings fields, shown by Course Captain on the connector page.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function settings_fields(): array {
		return array(
			'log_limit' => array(
				'type'    => 'int',
				'default' => 20,
				'min'     => 1,
				'max'     => 100,
				'label'   => __( 'Events kept in the log', 'acme-course-connector' ),
			),
			'api_key'   => array(
				'type'        => 'string',
				'default'     => '',
				'secret'      => true,
				'label'       => __( 'API key', 'acme-course-connector' ),
				'description' => __( 'Set the constant COURSE_CAPTAIN_ACME_EXAMPLE_API_KEY in wp-config.php.', 'acme-course-connector' ),
			),
		);
	}

	/**
	 * Read-only partner checks without personal data.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function diagnostics(): array {
		$key = (string) ( ConnectorSettings::values( self::ID )['api_key'] ?? '' );
		return array(
			array(
				'id'     => 'api_key',
				'status' => '' === $key ? 'recommended' : 'good',
				'label'  => '' === $key ? __( 'No API key is set.', 'acme-course-connector' ) : __( 'An API key is set.', 'acme-course-connector' ),
			),
			array(
				'id'     => 'events_received',
				'status' => 'good',
				/* translators: %d: number of events in the log. */
				'label'  => sprintf( __( 'Events in the log: %d', 'acme-course-connector' ), count( self::state()['log'] ) ),
			),
		);
	}

	/**
	 * Stored state: `log` (metadata of the last events) and `versions`
	 * (newest `object_version` per object).
	 *
	 * @return array{log: list<array<string, string>>, versions: array<string, int>}
	 */
	public static function state(): array {
		$raw = get_option( self::OPTION, array() );
		$raw = is_array( $raw ) ? $raw : array();
		return array(
			'log'      => is_array( $raw['log'] ?? null ) ? array_values( $raw['log'] ) : array(),
			'versions' => is_array( $raw['versions'] ?? null ) ? $raw['versions'] : array(),
		);
	}
}
