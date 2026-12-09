<?php
/**
 * Alerting for registered connectors: admin notice, bundled admin mail,
 * Site Health detail (R0-34 §3.4, E-257; R3-10).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Ops;

use CourseCaptain\Admin\Notices;
use CourseCaptain\Connector\ConnectorRegistry;
use CourseCaptain\Kernel\CronHooks;
use CourseCaptain\Notification\OutboundMode;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * - **Admin notice** (bundle of {@see Notices}) for users with
 *   `ccap_view_system_status`: a connector in `failed`, a pause older than
 *   7 days (SR-5), dead letters older than 24 h. The notice code carries the
 *   state and its start, so a dismissed notice comes back with the next
 *   failure episode ("dismissible per state").
 * - **Mail** to the site admin when a connector changes to `failed` (E-257):
 *   bundled, at most one mail per 24 h per site; failures in between are
 *   collected and sent with the next hourly run after the 24 h. Only
 *   connector ID, state, error class/code and correlation ID and the link
 *   to the status page – no personal data, no payloads, no error texts.
 *   Outbound mode `off` and the hold mode send nothing, `catch` redirects
 *   to the catch address (E-85/E-86).
 * - The action `course_captain_connector_status_changed` stays the hook
 *   for the operator's own alerting.
 */
final class ConnectorAlerts {

	public const OPTION        = 'course_captain_connector_alerts';
	public const MAIL_INTERVAL = DAY_IN_SECONDS;
	public const PAUSE_REMIND  = 7 * DAY_IN_SECONDS;
	public const DEAD_REMIND   = DAY_IN_SECONDS;
	public const NOTICE_CACHE  = 'course_captain_connector_notices';
	public const NOTICE_TTL    = 300;

	/**
	 * Clock override (tests).
	 *
	 * @var int|null
	 */
	private static ?int $clock = null;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'course_captain_connector_status_changed', array( self::class, 'status_changed' ), 10, 3 );
		add_action( CronHooks::HOURLY, array( self::class, 'hourly' ), 20 );
		// PB-RV3-09: real admin page views only (`current_screen` does not fire for
		// admin-ajax.php/heartbeat or admin-post.php), states cached for at most 300 s.
		add_action( 'current_screen', array( self::class, 'admin_notices' ) );
	}

	/**
	 * Clock override (tests); null = real time.
	 *
	 * @param int|null $now Unix time.
	 * @return void
	 */
	public static function set_now( ?int $now ): void {
		self::$clock = $now;
	}

	/**
	 * A connector changed its state: queue a mail on `failed` and send when allowed.
	 *
	 * @param mixed $id   Connector ID.
	 * @param mixed $from Previous state.
	 * @param mixed $to   New state.
	 * @return void
	 */
	public static function status_changed( $id, $from, $to ): void {
		unset( $from );
		delete_transient( self::NOTICE_CACHE );
		if ( ConnectorRegistry::FAILED !== $to || ! is_string( $id ) || 1 !== preg_match( ConnectorRegistry::ID_PATTERN, $id ) ) {
			return;
		}
		$state              = self::state();
		$state['pending'][] = $id;
		$state['pending']   = array_values( array_unique( $state['pending'] ) );
		self::save( $state );
		self::flush();
	}

	/**
	 * Hourly: send a bundled mail that waited for the 24 h interval.
	 *
	 * @return void
	 */
	public static function hourly(): void {
		self::flush();
	}

	/**
	 * Send the pending mail when the interval allows it (never throws).
	 *
	 * @return array{sent: bool, connectors: list<string>, reason: string}
	 */
	public static function flush(): array {
		$state = self::state();
		$out   = array(
			'sent'       => false,
			'connectors' => array(),
			'reason'     => 'nothing_pending',
		);
		if ( array() === $state['pending'] ) {
			return $out;
		}
		$now = self::now();
		if ( $state['last_mail_at'] > 0 && $now - $state['last_mail_at'] < self::MAIL_INTERVAL ) {
			$out['reason'] = 'rate_limited';
			return $out;
		}
		$registry = ConnectorRegistry::instance();
		$lines    = array();
		foreach ( $state['pending'] as $id ) {
			$status = null === $registry->get( $id ) ? null : $registry->status( $id );
			if ( null === $status || ConnectorRegistry::FAILED !== $status['state'] ) {
				continue; // Recovered meanwhile: no alarm.
			}
			$failure             = is_array( $status['last_failure'] ) ? $status['last_failure'] : array();
			$out['connectors'][] = $id;
			$lines[]             = sprintf(
				/* translators: 1: connector ID, 2: state and reason, 3: error class, 4: error code, 5: correlation ID */
				__( '- %1$s: %2$s, error class %3$s, error code %4$s, process %5$s', 'course-captain' ),
				$id,
				$status['state'] . '/' . $status['state_reason'],
				(string) ( $failure['error_class'] ?? '-' ),
				(string) ( $failure['error_code'] ?? '-' ),
				(string) ( $failure['correlation_id'] ?? '-' )
			);
		}
		$state['pending'] = array();
		if ( array() === $lines ) {
			self::save( $state );
			$out['reason'] = 'recovered';
			return $out;
		}
		$mode = OutboundMode::current();
		if ( OutboundMode::OFF === $mode['mode'] || OutboundMode::is_held() ) {
			self::save( $state );
			Log::write( 'warning', 'connector.alert_suppressed', array( 'connectors' => implode( ',', $out['connectors'] ) ) );
			$out['reason'] = 'outbound_blocked';
			return $out;
		}
		$to   = OutboundMode::CATCH === $mode['mode'] ? $mode['catch_address'] : (string) get_option( 'admin_email' );
		$site = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
		/* translators: %s: site name */
		$subject = sprintf( __( '[%s] Course Captain: a connector needs attention', 'course-captain' ), $site );
		$body    = __( 'Course Captain stopped delivering events to the following connectors because they failed repeatedly. Course Captain itself keeps working; existing access stays in place.', 'course-captain' ) . "\n\n" . implode( "\n", $lines ) . "\n\n"
			/* translators: %s: link to the system status page */
			. sprintf( __( 'Details and repair actions: %s', 'course-captain' ), self::link() ) . "\n\n"
			. __( 'This message contains no personal data. Further alerts are bundled and sent at most once a day.', 'course-captain' );
		$sent = false;
		try {
			$sent = is_email( $to ) && wp_mail( $to, $subject, $body );
		} catch ( Throwable $e ) {
			unset( $e );
		}
		$state['last_mail_at'] = $now;
		self::save( $state );
		Log::write(
			$sent ? 'warning' : 'error',
			$sent ? 'connector.alert_mailed' : 'connector.alert_mail_failed',
			array( 'connectors' => implode( ',', $out['connectors'] ) )
		);
		$out['sent']   = $sent;
		$out['reason'] = $sent ? 'sent' : 'mail_failed';
		return $out;
	}

	/**
	 * Admin notices for viewers of the system status (`current_screen`).
	 * The connector states are cached for {@see self::NOTICE_TTL} seconds
	 * (dropped on every state change).
	 *
	 * @return void
	 */
	public static function admin_notices(): void {
		if ( ! current_user_can( ConnectorRegistry::VIEW_CAP ) || wp_doing_ajax() ) {
			return;
		}
		$notices = get_transient( self::NOTICE_CACHE );
		if ( ! is_array( $notices ) ) {
			$notices = self::notices();
			set_transient( self::NOTICE_CACHE, $notices, self::NOTICE_TTL );
		}
		foreach ( $notices as $code => $notice ) {
			if ( ! is_array( $notice ) ) {
				continue;
			}
			Notices::add( (string) $code, (string) ( $notice['severity'] ?? 'warning' ), (string) ( $notice['message'] ?? '' ) );
		}
	}

	/**
	 * Notices of the current connector states (testable).
	 *
	 * @return array<string, array{severity: string, message: string}>
	 */
	public static function notices(): array {
		$out      = array();
		$registry = ConnectorRegistry::instance();
		$now      = self::now();
		try {
			foreach ( array_keys( $registry->all() ) as $id ) {
				$status = $registry->status( (string) $id );
				if ( null === $status || ! $status['opt_in']['enabled'] ) {
					continue;
				}
				$since = (int) strtotime( (string) $status['state_since'] );
				if ( ConnectorRegistry::FAILED === $status['state'] ) {
					$out[ 'ccap_connector_' . $id . '_failed_' . $since ] = array(
						'severity' => 'warning',
						/* translators: 1: connector ID, 2: state reason */
						'message'  => sprintf( __( 'The connector %1$s failed (%2$s). Course Captain stopped delivering events to it until the cause is fixed. See System status > Integrations.', 'course-captain' ), $id, $status['state_reason'] ),
					);
				}
				$paused = is_array( $status['paused'] ) ? (int) strtotime( (string) $status['paused']['since'] ) : 0;
				if ( $paused > 0 && $now - $paused > self::PAUSE_REMIND ) {
					$out[ 'ccap_connector_' . $id . '_paused_' . $paused ] = array(
						'severity' => 'warning',
						/* translators: %s: connector ID */
						'message'  => sprintf( __( 'The connector %s has been paused for more than 7 days. Waiting events are discarded after 30 days.', 'course-captain' ), $id ),
					);
				}
				$oldest = is_array( $status['health'] ) && is_string( $status['health']['dead_oldest_at'] ?? null ) ? (int) strtotime( (string) $status['health']['dead_oldest_at'] ) : 0;
				if ( $oldest > 0 && $now - $oldest > self::DEAD_REMIND ) {
					$out[ 'ccap_connector_' . $id . '_dead_' . $oldest ] = array(
						'severity' => 'warning',
						/* translators: 1: number of events, 2: connector ID */
						'message'  => sprintf( _n( '%1$s event for the connector %2$s could not be delivered for more than 24 hours. Retry or discard it under System status > Integrations.', '%1$s events for the connector %2$s could not be delivered for more than 24 hours. Retry or discard them under System status > Integrations.', (int) $status['health']['dead_letters'], 'course-captain' ), number_format_i18n( (int) $status['health']['dead_letters'] ), $id ),
					);
				}
			}
		} catch ( Throwable $e ) {
			unset( $e );
		}
		return $out;
	}

	/**
	 * Stored alert state.
	 *
	 * @return array{last_mail_at: int, pending: list<string>}
	 */
	public static function state(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'last_mail_at' => (int) ( $stored['last_mail_at'] ?? 0 ),
			'pending'      => array_values( array_filter( array_map( 'strval', (array) ( $stored['pending'] ?? array() ) ), static fn( string $id ): bool => 1 === preg_match( ConnectorRegistry::ID_PATTERN, $id ) ) ),
		);
	}

	/**
	 * Store the alert state.
	 *
	 * @param array{last_mail_at: int, pending: list<string>} $state State.
	 * @return void
	 */
	private static function save( array $state ): void {
		update_option( self::OPTION, $state, false );
	}

	/**
	 * Link to the integrations area.
	 *
	 * @return string
	 */
	private static function link(): string {
		return add_query_arg(
			array(
				'page' => OpsScreen::SLUG,
				'area' => 'integrations',
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Current time.
	 *
	 * @return int
	 */
	private static function now(): int {
		return self::$clock ?? time();
	}
}
