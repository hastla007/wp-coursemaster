<?php
/**
 * Connector detail of "System status > Integrations": health, failed
 * events, recovery actions (R0-34 §3.2 Nr. 4/5, §4; R3-10).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Ops;

use CourseCaptain\Connector\ConnectorRegistry;
use CourseCaptain\Connector\ConnectorSettings;
use CourseCaptain\Connector\FlowOwnership;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Policy\Actor;

defined( 'ABSPATH' ) || exit;

/**
 * Reading needs `ccap_view_system_status` (#22, checked by the page);
 * forms are only rendered for `ccap_manage_integrations` (#20), discard
 * and reconcile additionally for `ccap_run_maintenance` (#23). Every form
 * carries a nonce per action **and** connector
 * (`ccap_integration_<action>_<id>`, R0-07 delta of R0-34 §8), a request
 * key against double submits and – where the catalog asks for it – a
 * reason and a confirmation. The page shows metadata only: no event
 * contents, no error texts, no user references.
 */
final class ConnectorScreen {

	/**
	 * Actions: op => [connector action, reason required, confirmation required].
	 *
	 * @var array<string, array{0: string, 1: bool, 2: bool}>
	 */
	public const OPS = array(
		'integration_retry'         => array( 'retry', false, false ),
		'integration_discard'       => array( 'discard', true, true ),
		'integration_pause'         => array( 'pause', true, true ),
		'integration_resume'        => array( 'resume', false, false ),
		'integration_reconcile'     => array( 'reconcile', false, true ),
		// R3-12 (IA-03, E-584): replay from a date and for some types, with reason and confirmation.
		'integration_replay'        => array( 'replay', true, true ),
		// R3-17 (E-259, E-644): accept or withdraw the takeover of one Course Captain flow.
		'integration_flow_accept'   => array( 'flow_accept', false, true ),
		'integration_flow_withdraw' => array( 'flow_withdraw', false, false ),
		// R3-14 (K-11, SET-127): settings the connector declares, shown only while it is registered.
		'integration_settings'      => array( 'settings', false, false ),
	);

	public const RECONCILE_TRANSIENT = 'ccap_reconcile_';
	public const REPLAY_TRANSIENT    = 'ccap_replay_';

	/**
	 * Nonce action of an operation for one connector.
	 *
	 * @param string $op Operation (key of {@see self::OPS}).
	 * @param string $id Connector ID.
	 * @return string
	 */
	public static function nonce_action( string $op, string $id ): string {
		return 'ccap_integration_' . ( self::OPS[ $op ][0] ?? 'unknown' ) . '_' . $id;
	}

	/**
	 * Testable core of the admin-post handler for connector recovery actions.
	 *
	 * @param string                                                      $op      Operation.
	 * @param array<string, mixed>                                        $post    Unslashed POST data.
	 * @param int                                                         $user_id Current user.
	 * @param array{op: string, area: string, result: string, count: int} $out     Result skeleton.
	 * @return array{op: string, area: string, result: string, count: int, connector?: string}
	 */
	public static function process( string $op, array $post, int $user_id, array $out ): array {
		$id               = isset( $post['connector'] ) ? sanitize_key( (string) $post['connector'] ) : '';
		$out['area']      = 'integrations';
		$out['connector'] = $id;
		if ( ! isset( self::OPS[ $op ] ) || 1 !== preg_match( ConnectorRegistry::ID_PATTERN, $id ) ) {
			$out['result'] = 'ccap_not_found';
			return $out;
		}
		if ( false === wp_verify_nonce( (string) ( $post['_wpnonce'] ?? '' ), self::nonce_action( $op, $id ) ) ) {
			$out['result'] = 'ccap_invalid_nonce';
			return $out;
		}
		$actor = Actor::user( $user_id );
		if ( $user_id <= 0 || ! user_can( $user_id, ConnectorRegistry::MANAGE_CAP ) ) {
			$out['result'] = 'ccap_forbidden';
			return $out;
		}
		if ( self::OPS[ $op ][2] && empty( $post['confirm'] ) ) {
			$out['result'] = 'ccap_confirmation_required';
			return $out;
		}
		$reason   = isset( $post['reason'] ) ? sanitize_textarea_field( (string) $post['reason'] ) : '';
		$key      = isset( $post['request_key'] ) ? sanitize_text_field( (string) $post['request_key'] ) : '';
		$delivery = isset( $post['delivery'] ) && '' !== (string) $post['delivery'] ? absint( $post['delivery'] ) : null;
		$service  = ConnectorRecovery::current();
		try {
			switch ( self::OPS[ $op ][0] ) {
				case 'retry':
					$out['count'] = $service->retry( $actor, $id, $delivery, $key )['count'];
					break;
				case 'discard':
					$out['count'] = $service->discard( $actor, $id, $delivery, $reason, $key )['count'];
					break;
				case 'pause':
					$out['result'] = 'updated' === $service->pause( $actor, $id, $reason, $key )['code'] ? 'integration_paused' : 'unchanged';
					break;
				case 'resume':
					$out['result'] = 'updated' === $service->resume( $actor, $id, $key )['code'] ? 'integration_resumed' : 'unchanged';
					break;
				case 'reconcile':
					$last   = get_transient( self::RECONCILE_TRANSIENT . $user_id );
					$after  = ! empty( $post['continue'] ) && is_array( $last ) && ( $last['connector'] ?? '' ) === $id ? (int) ( $last['next'] ?? 0 ) : 0;
					$result = $service->reconcile( $actor, $id, isset( $post['reference'] ) ? sanitize_text_field( (string) $post['reference'] ) : '', $after, $key );
					set_transient( self::RECONCILE_TRANSIENT . $user_id, array( 'connector' => $id ) + $result, 10 * MINUTE_IN_SECONDS );
					$out['result'] = 'reconcile_done';
					$out['count']  = $result['checked'];
					break;
				case 'settings':
					$input         = isset( $post['settings'] ) && is_array( $post['settings'] ) ? $post['settings'] : array();
					$saved         = ConnectorSettings::save( $actor, $id, $input );
					$out['result'] = 'updated' === $saved['code'] ? 'integration_settings_saved' : 'unchanged';
					$out['count']  = count( $saved['changed'] );
					break;
				case 'flow_accept':
				case 'flow_withdraw':
					$flow          = isset( $post['flow'] ) ? sanitize_text_field( (string) $post['flow'] ) : '';
					$code          = 'flow_accept' === self::OPS[ $op ][0] ? FlowOwnership::accept( $actor, $id, $flow )['code'] : FlowOwnership::withdraw( $actor, $id, $flow )['code'];
					$out['result'] = 'updated' !== $code ? 'unchanged' : ( 'flow_accept' === self::OPS[ $op ][0] ? 'flow_accepted' : 'flow_withdrawn' );
					break;
				case 'replay':
					$last   = get_transient( self::REPLAY_TRANSIENT . $user_id );
					$resume = ! empty( $post['continue'] ) && is_array( $last ) && ( $last['connector'] ?? '' ) === $id && ! empty( $last['next'] );
					$since  = $resume ? (string) $last['since'] : ( isset( $post['since'] ) ? sanitize_text_field( (string) $post['since'] ) : '' );
					$types  = $resume ? (array) $last['types'] : array_map( 'sanitize_text_field', explode( ',', isset( $post['types'] ) ? (string) $post['types'] : '' ) );
					$all    = $resume ? ! empty( $last['include_delivered'] ) : ! empty( $post['include_delivered'] );
					$result = $service->replay( $actor, $id, $since, array_values( array_map( 'strval', $types ) ), $all, $reason, $resume ? (int) $last['next'] : 0, $key );
					set_transient(
						self::REPLAY_TRANSIENT . $user_id,
						array(
							'connector'         => $id,
							'types'             => array_values( array_filter( array_map( 'trim', array_map( 'strval', $types ) ) ) ),
							'include_delivered' => $all,
						) + $result,
						10 * MINUTE_IN_SECONDS
					);
					$out['result'] = 'replay_done';
					$out['count']  = $result['created'] + $result['reset'];
					break;
			}
		} catch ( CourseException $e ) {
			$out['result'] = $e->error_code;
		}
		return $out;
	}

	/**
	 * Detail page of one connector.
	 *
	 * @param Actor                $actor   Viewer (#22 checked by the caller).
	 * @param string               $id      Connector ID.
	 * @param array<string, mixed> $request GET parameters.
	 * @return string
	 */
	public static function detail( Actor $actor, string $id, array $request ): string {
		$back    = '<p><a href="' . esc_url(
			add_query_arg(
				array(
					'page' => OpsScreen::SLUG,
					'area' => 'integrations',
				),
				admin_url( 'admin.php' )
			)
		) . '">' . esc_html__( 'Back to all integrations', 'course-captain' ) . '</a></p>';
		$service = ConnectorRecovery::current();
		try {
			$health = $service->health( $actor, $id );
			$list   = $service->failures( $actor, $id, max( 1, absint( $request['paged'] ?? 1 ) ) );
		} catch ( CourseException $e ) {
			return $back . '<p>' . esc_html__( 'The connector was not found.', 'course-captain' ) . '</p>';
		}
		$record  = (array) ConnectorRegistry::instance()->status( $id );
		$texts   = IntegrationStatus::texts( $record );
		$manage  = $actor->user_id > 0 && user_can( $actor->user_id, ConnectorRegistry::MANAGE_CAP );
		$maint   = $manage && RepairService::can( $actor );
		$metrics = is_array( $health['metrics'] ) ? $health['metrics'] : null;
		$limits  = $health['thresholds'];

		/* translators: 1: connector name, 2: connector ID */
		$html  = $back . '<h2>' . esc_html( sprintf( __( 'Connector %1$s (%2$s)', 'course-captain' ), (string) ( $record['label'] ?? $id ), $id ) ) . '</h2>';
		$html .= '<p><strong>' . esc_html( $texts['badge'] ) . '</strong> <code>' . esc_html( $health['state'] . '/' . $health['state_reason'] ) . '</code> ' . esc_html( $texts['text'] ) . '</p>';
		$next  = IntegrationHelp::next_step( (string) $health['state'], (string) $health['state_reason'] );
		if ( null !== $next ) {
			$html .= '<p><strong>' . esc_html__( 'Next step:', 'course-captain' ) . '</strong> ' . esc_html( $next ) . '</p>';
		}
		$html .= '<p class="description">' . esc_html__( 'Only technical metadata is shown here: no event contents, no error texts and no personal data.', 'course-captain' ) . '</p>';

		$rows = array(
			__( 'State since', 'course-captain' )       => (string) ( $health['state_since'] ?? '-' ),
			__( 'Delivery', 'course-captain' )          => $health['halted'] ? __( 'stopped (paused or failed)', 'course-captain' ) : ( $health['enabled'] ? __( 'running', 'course-captain' ) : __( 'not enabled', 'course-captain' ) ),
			/* translators: 1: date and time, 2: role */
			__( 'Paused', 'course-captain' )            => is_array( $health['paused'] ) ? sprintf( __( 'since %1$s by %2$s', 'course-captain' ), $health['paused']['since'], $health['paused']['by_role'] ) : __( 'no', 'course-captain' ),
			__( 'Last success', 'course-captain' )      => null === $health['last_success_at'] ? __( 'None yet', 'course-captain' ) : $health['last_success_at'] . ' (' . human_time_diff( time() - (int) $health['last_success_age'], time() ) . ')',
			/* translators: 1: current value, 2: threshold */
			__( 'Failures in a row', 'course-captain' ) => sprintf( __( '%1$d (fails at %2$d)', 'course-captain' ), $health['streak'], $limits['consecutive_failures'] ),
			/* translators: 1: current value, 2: threshold */
			__( 'Failed tests in a row', 'course-captain' ) => sprintf( __( '%1$d (fails at %2$d)', 'course-captain' ), $health['test_streak'], $limits['failed_tests'] ),
		);
		if ( null !== $metrics ) {
			/* translators: 1: current value, 2: threshold */
			$rows[ __( 'New failed events in the last hour', 'course-captain' ) ] = sprintf( __( '%1$d (fails at %2$d)', 'course-captain' ), (int) $metrics['fresh_dead_letters'], $limits['dead_letters_per_hour'] );
			$classes = array();
			foreach ( (array) $metrics['by_error_class'] as $class => $count ) {
				$classes[] = $class . ': ' . (int) $count;
			}
			$rows[ __( 'Failed events', 'course-captain' ) ] = (string) (int) $metrics['dead_letters'] . ( array() === $classes ? '' : ' (' . implode( ', ', $classes ) . ')' );
			/* translators: 1: waiting, 2: waiting for a retry, 3: oldest waiting since, 4: next attempt */
			$rows[ __( 'Waiting events', 'course-captain' ) ] = sprintf( __( '%1$d, of which %2$d wait for a retry; oldest %3$s; next attempt %4$s', 'course-captain' ), (int) $metrics['pending'], (int) $metrics['retry_wait'], (string) ( $metrics['oldest_pending_at'] ?? '-' ), (string) ( $metrics['next_attempt_at'] ?? '-' ) );
		}
		$html .= '<table class="widefat striped"><caption class="screen-reader-text">' . esc_html__( 'Connector health', 'course-captain' ) . '</caption><tbody>';
		foreach ( $rows as $label => $value ) {
			$html .= '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
		}
		$html .= '</tbody></table>';

		$html .= self::last_error( $health['last_failure'] );
		$html .= self::partner_checks( $id );
		$html .= self::settings( $id, $manage );
		$html .= self::flows( $id, $manage );
		$html .= self::failures_table( $id, $list, $manage, $maint );
		if ( $manage ) {
			$html .= self::actions( $id, $health, $maint, $list['total'] );
		}
		$html .= '<h3>' . esc_html__( 'Support export', 'course-captain' ) . '</h3>' . OpsScreen::integration_export_form( $id );
		return $html;
	}

	/**
	 * Last error in plain language with the next step (R0-34 §3.3; SEAM-105).
	 *
	 * @param array<string, mixed>|null $failure Last failure (metadata).
	 * @return string
	 */
	private static function last_error( ?array $failure ): string {
		if ( null === $failure || empty( $failure['error_class'] ) ) {
			return '';
		}
		$help  = IntegrationHelp::error( (string) $failure['error_class'] );
		$retry = array(
			IntegrationHelp::RETRY_AUTO      => __( 'Temporary error: Course Captain retries automatically; a manual retry can help now.', 'course-captain' ),
			IntegrationHelp::RETRY_AFTER_FIX => __( 'A retry only helps after the cause was fixed.', 'course-captain' ),
			IntegrationHelp::RETRY_NEVER     => __( 'A retry of the same event gives the same result.', 'course-captain' ),
		)[ $help['retry'] ];
		$html  = '<h3>' . esc_html__( 'Last error', 'course-captain' ) . '</h3>';
		$html .= '<p><strong>' . esc_html( $help['label'] ) . '</strong> <code>' . esc_html( $help['class'] ) . '</code> ' . esc_html( $help['text'] ) . '</p>';
		$html .= '<p><strong>' . esc_html__( 'What to do:', 'course-captain' ) . '</strong> ' . esc_html( $help['next_step'] ) . ' ' . esc_html( $retry ) . '</p>';
		/* translators: 1: date and time, 2: error code, 3: error ID, 4: correlation ID */
		$html .= '<p class="description">' . esc_html( sprintf( __( 'At %1$s, code %2$s, error ID %3$s, correlation ID %4$s. Give the support the error ID or the correlation ID.', 'course-captain' ), (string) ( $failure['at'] ?? '-' ), (string) ( $failure['error_code'] ?? '-' ), (string) ( $failure['ref'] ?? '-' ), (string) ( $failure['correlation_id'] ?? '-' ) ) ) . '</p>';
		return $html;
	}

	/**
	 * R3-14: partner checks contributed by the connector (empty without one).
	 *
	 * @param string $id Connector ID.
	 * @return string
	 */
	private static function partner_checks( string $id ): string {
		$checks = ConnectorSettings::checks( $id );
		if ( array() === $checks ) {
			return '';
		}
		$labels = array(
			'good'        => __( 'Good', 'course-captain' ),
			'recommended' => __( 'Recommended', 'course-captain' ),
			'critical'    => __( 'Critical', 'course-captain' ),
		);
		$html   = '<h3>' . esc_html__( 'Partner diagnosis', 'course-captain' ) . '</h3><p class="description">' . esc_html__( 'These checks come from the connector and describe the partner plugin. Course Captain shows them only while the connector is active.', 'course-captain' ) . '</p>';
		$html  .= '<table class="widefat striped"><caption class="screen-reader-text">' . esc_html__( 'Partner diagnosis', 'course-captain' ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Check', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Result', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Details', 'course-captain' ) . '</th></tr></thead><tbody>';
		foreach ( $checks as $check ) {
			$html .= '<tr><td>' . esc_html( $check['label'] ) . ' <code>' . esc_html( $check['id'] ) . '</code></td><td><strong>' . esc_html( $labels[ $check['status'] ] ) . '</strong></td><td>' . esc_html( $check['detail'] ) . '</td></tr>';
		}
		return $html . '</tbody></table>';
	}

	/**
	 * R3-14: settings form of a configurable connector (read-only without #20).
	 *
	 * @param string $id     Connector ID.
	 * @param bool   $manage Viewer has #20.
	 * @return string
	 */
	private static function settings( string $id, bool $manage ): string {
		$info = ConnectorSettings::inspect( $id );
		if ( array() === $info['fields'] && array() === $info['dropped'] ) {
			return '';
		}
		$values = ConnectorSettings::values( $id );
		$html   = '<h3>' . esc_html__( 'Connector settings', 'course-captain' ) . '</h3>';
		if ( array() !== $info['dropped'] ) {
			/* translators: %s: comma-separated field keys */
			$html .= '<p class="notice notice-warning inline">' . esc_html( sprintf( __( 'The connector declared settings that Course Captain cannot show: %s. Update the connector.', 'course-captain' ), implode( ', ', $info['dropped'] ) ) ) . '</p>';
		}
		if ( array() === $info['fields'] ) {
			return $html;
		}
		if ( ! $manage ) {
			$html .= '<table class="widefat striped"><caption class="screen-reader-text">' . esc_html__( 'Connector settings', 'course-captain' ) . '</caption><tbody>';
			foreach ( $info['fields'] as $key => $field ) {
				$html .= '<tr><th scope="row">' . esc_html( $field['label'] ) . '</th><td>' . esc_html( self::shown( $id, $key, $field, $values[ $key ] ) ) . '</td></tr>';
			}
			return $html . '</tbody></table>';
		}
		$dom   = 'ccap-connector-settings-' . $id;
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ccap-ops-form"><input type="hidden" name="action" value="' . esc_attr( OpsScreen::ACTION ) . '"><input type="hidden" name="op" value="integration_settings"><input type="hidden" name="connector" value="' . esc_attr( $id ) . '">' . wp_nonce_field( self::nonce_action( 'integration_settings', $id ), '_wpnonce', true, false );
		$html .= '<table class="form-table" role="presentation"><tbody>';
		foreach ( $info['fields'] as $key => $field ) {
			$fid   = $dom . '-' . str_replace( '_', '-', $key );
			$name  = 'settings[' . $key . ']';
			$desc  = '' === $field['description'] ? '' : ' aria-describedby="' . esc_attr( $fid ) . '-desc"';
			$value = $values[ $key ];
			$html .= '<tr><th scope="row">' . ( in_array( $field['type'], array( 'set', 'bool' ), true ) || ! empty( $field['secret'] ) ? esc_html( $field['label'] ) : '<label for="' . esc_attr( $fid ) . '">' . esc_html( $field['label'] ) . '</label>' ) . '</th><td>';
			if ( ! empty( $field['secret'] ) ) {
				/* translators: %s: PHP constant name */
				$html .= '<p>' . esc_html( self::shown( $id, $key, $field, $value ) ) . '</p><p class="description">' . esc_html( sprintf( __( 'Secrets are only read from the constant %s in wp-config.php and are never shown or stored.', 'course-captain' ), ConnectorSettings::constant_name( $id, $key ) ) ) . '</p>';
			} elseif ( 'bool' === $field['type'] ) {
				$html .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="0"><input type="checkbox" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( true, (bool) $value, false ) . $desc . '> <label for="' . esc_attr( $fid ) . '">' . esc_html( $field['label'] ) . '</label>';
			} elseif ( 'enum' === $field['type'] ) {
				$html .= '<select id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '"' . $desc . '>';
				foreach ( $field['labels'] as $option => $text ) {
					$html .= '<option value="' . esc_attr( (string) $option ) . '"' . selected( (string) $value, (string) $option, false ) . '>' . esc_html( $text ) . '</option>';
				}
				$html .= '</select>';
			} elseif ( 'set' === $field['type'] ) {
				$html .= '<fieldset' . $desc . '><legend class="screen-reader-text">' . esc_html( $field['label'] ) . '</legend><input type="hidden" name="' . esc_attr( $name ) . '[]" value="">';
				foreach ( $field['labels'] as $option => $text ) {
					$oid   = $fid . '-' . str_replace( array( '_', '.' ), '-', (string) $option );
					$html .= '<input type="checkbox" id="' . esc_attr( $oid ) . '" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( (string) $option ) . '"' . checked( true, in_array( (string) $option, (array) $value, true ), false ) . '> <label for="' . esc_attr( $oid ) . '">' . esc_html( $text ) . '</label><br>';
				}
				$html .= '</fieldset>';
			} elseif ( 'text' === $field['type'] || 'host_list' === $field['type'] ) {
				$html .= '<textarea id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" rows="3" cols="60"' . $desc . '>' . esc_textarea( is_array( $value ) ? implode( "\n", array_map( 'strval', $value ) ) : (string) $value ) . '</textarea>';
			} else {
				$type  = array(
					'int'   => 'number',
					'email' => 'email',
					'url'   => 'url',
				)[ $field['type'] ] ?? 'text';
				$range = ( isset( $field['min'] ) ? ' min="' . (int) $field['min'] . '"' : '' ) . ( isset( $field['max'] ) && 'int' === $field['type'] ? ' max="' . (int) $field['max'] . '"' : '' );
				$html .= '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" class="regular-text"' . $range . $desc . '>';
			}
			if ( '' !== $field['description'] ) {
				$html .= '<p class="description" id="' . esc_attr( $fid ) . '-desc">' . esc_html( $field['description'] ) . '</p>';
			}
			$html .= '</td></tr>';
		}
		return $html . '</tbody></table><p><button class="button button-primary">' . esc_html__( 'Save connector settings', 'course-captain' ) . '</button></p></form>';
	}

	/**
	 * Read-only text of a value (secrets only as set / not set).
	 *
	 * @param string               $id    Connector ID.
	 * @param string               $key   Field key.
	 * @param array<string, mixed> $field Field.
	 * @param mixed                $value Value.
	 * @return string
	 */
	private static function shown( string $id, string $key, array $field, $value ): string {
		if ( ! empty( $field['secret'] ) ) {
			return defined( ConnectorSettings::constant_name( $id, $key ) ) ? __( 'set in wp-config.php', 'course-captain' ) : __( 'not set', 'course-captain' );
		}
		if ( 'bool' === $field['type'] ) {
			return $value ? __( 'yes', 'course-captain' ) : __( 'no', 'course-captain' );
		}
		if ( 'enum' === $field['type'] ) {
			return (string) ( $field['labels'][ (string) $value ] ?? $value );
		}
		if ( is_array( $value ) ) {
			$texts = array();
			foreach ( $value as $item ) {
				$texts[] = (string) ( $field['labels'][ (string) $item ] ?? $item );
			}
			return array() === $texts ? '-' : implode( ', ', $texts );
		}
		return '' === (string) $value ? '-' : (string) $value;
	}

	/**
	 * R3-17 (E-259): flows the connector can take over, with state and effect.
	 *
	 * @param string $id     Connector ID.
	 * @param bool   $manage Viewer has #20.
	 * @return string
	 */
	private static function flows( string $id, bool $manage ): string {
		$claims = FlowOwnership::claims( ConnectorRegistry::instance(), $id );
		if ( array() === $claims ) {
			return '';
		}
		$states = array(
			'proposed' => __( 'offered, not accepted', 'course-captain' ),
			'accepted' => __( 'accepted', 'course-captain' ),
			'rejected' => __( 'not possible', 'course-captain' ),
		);
		$html   = '<h3>' . esc_html__( 'Takeover of Course Captain flows', 'course-captain' ) . '</h3><p class="description">' . esc_html__( 'Course Captain performs these flows itself unless you accept the takeover. Even then Course Captain only stays silent for an occurrence the connector confirmed; while the connector is missing, disabled, incompatible, paused or failed, Course Captain performs the flow again.', 'course-captain' ) . '</p>';
		$html  .= '<table class="widefat striped"><caption class="screen-reader-text">' . esc_html__( 'Takeover of Course Captain flows', 'course-captain' ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Flow', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'State', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Performed by', 'course-captain' ) . '</th>' . ( $manage ? '<th scope="col">' . esc_html__( 'Action', 'course-captain' ) . '</th>' : '' ) . '</tr></thead><tbody>';
		foreach ( $claims as $claim ) {
			$state = $states[ $claim['state'] ] ?? $claim['state'];
			if ( null !== $claim['since'] ) {
				/* translators: 1: state, 2: date and time, 3: role */
				$state = sprintf( __( '%1$s since %2$s by %3$s', 'course-captain' ), $state, $claim['since'], (string) $claim['by_role'] );
			}
			$html .= '<tr><td>' . esc_html( FlowOwnership::label( $claim['flow'] ) ) . ' <code>' . esc_html( $claim['flow'] ) . '</code></td><td>' . esc_html( $state ) . '</td><td>' . esc_html( $claim['effective'] ? __( 'Connector', 'course-captain' ) : __( 'Course Captain', 'course-captain' ) ) . ' <code>' . esc_html( $claim['reason'] ) . '</code></td>';
			if ( $manage ) {
				$action = '';
				if ( 'accepted' === $claim['state'] ) {
					$action = self::form( 'integration_flow_withdraw', $id, __( 'Course Captain performs it again', 'course-captain' ), __( 'Course Captain sends this message itself again from the next check on. Occurrences the connector already confirmed are not sent twice.', 'course-captain' ), array( 'flow' => $claim['flow'] ) );
				} elseif ( 'proposed' === $claim['state'] && 'not_accepted' === $claim['reason'] ) {
					$action = self::form( 'integration_flow_accept', $id, __( 'Let the connector perform it', 'course-captain' ), __( 'Course Captain no longer sends this message for occurrences the connector confirms. If the connector is missing or fails, Course Captain sends it itself.', 'course-captain' ), array( 'flow' => $claim['flow'] ) );
				}
				$html .= '<td>' . $action . '</td>';
			}
			$html .= '</tr>';
		}
		return $html . '</tbody></table>';
	}

	/**
	 * Failed-event list (metadata only, paged).
	 *
	 * @param string               $id     Connector ID.
	 * @param array<string, mixed> $failed {@see ConnectorRecovery::failures()}.
	 * @param bool                 $manage Viewer has #20.
	 * @param bool                 $maint  Viewer has #20 and #23.
	 * @return string
	 */
	private static function failures_table( string $id, array $failed, bool $manage, bool $maint ): string {
		$html = '<h3>' . esc_html__( 'Failed events', 'course-captain' ) . '</h3>';
		if ( array() === $failed['items'] ) {
			return $html . '<p>' . esc_html__( 'There are no failed events for this connector.', 'course-captain' ) . '</p>';
		}
		$html .= '<table class="widefat striped"><caption class="screen-reader-text">' . esc_html__( 'Failed events', 'course-captain' ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Event', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Status', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Error class', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Attempts', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Created / last attempt', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Correlation ID', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Person affected', 'course-captain' ) . '</th>' . ( $manage ? '<th scope="col">' . esc_html__( 'Actions', 'course-captain' ) . '</th>' : '' ) . '</tr></thead><tbody>';
		foreach ( $failed['items'] as $item ) {
			/* translators: 1: automatic attempts, 2: manual retries */
			$attempts = sprintf( __( '%1$d automatic, %2$d manual', 'course-captain' ), $item['attempts'], $item['manual_retries'] );
			$html    .= '<tr><td>' . esc_html( $item['event_type'] ) . ' <code>' . esc_html( substr( $item['event_id'], 0, 8 ) ) . '</code> #' . esc_html( (string) $item['delivery_id'] ) . '</td><td>' . esc_html( $item['status'] ) . '</td><td>' . esc_html( IntegrationHelp::error( $item['error_class'] )['label'] ) . ' <code>' . esc_html( $item['error_class'] ) . '</code></td><td>' . esc_html( $attempts ) . '</td><td>' . esc_html( (string) $item['created_at'] . ' / ' . (string) $item['last_attempt_at'] ) . '</td><td><code>' . esc_html( (string) ( $item['correlation_id'] ?? '-' ) ) . '</code></td><td>' . esc_html( $item['has_person'] ? __( 'yes', 'course-captain' ) : __( 'no', 'course-captain' ) ) . '</td>';
			if ( $manage ) {
				$html .= '<td>';
				if ( $item['manual_retries'] < ConnectorRecovery::MAX_MANUAL_RETRIES ) {
					$html .= self::form( 'integration_retry', $id, __( 'Retry', 'course-captain' ), __( 'Delivers this event again with the same event ID.', 'course-captain' ), array( 'delivery' => (string) $item['delivery_id'] ) );
				}
				if ( $maint ) {
					$html .= self::form( 'integration_discard', $id, __( 'Discard', 'course-captain' ), __( 'Marks this event as discarded for the connector. The event stays in the log.', 'course-captain' ), array( 'delivery' => (string) $item['delivery_id'] ) );
				}
				$html .= '</td>';
			}
			$html .= '</tr>';
		}
		$html .= '</tbody></table>';
		if ( $failed['pages'] > 1 ) {
			$links = array();
			$last  = min( (int) $failed['pages'], 20 );
			for ( $page = 1; $page <= $last; $page++ ) {
				$url     = add_query_arg(
					array(
						'page'      => OpsScreen::SLUG,
						'area'      => 'integrations',
						'connector' => $id,
						'paged'     => $page,
					),
					admin_url( 'admin.php' )
				);
				$links[] = $page === $failed['page'] ? '<span aria-current="page">' . (int) $page . '</span>' : '<a href="' . esc_url( $url ) . '">' . (int) $page . '</a>';
			}
			$html .= '<nav aria-label="' . esc_attr__( 'Failed events: pages', 'course-captain' ) . '"><p>' . implode( ' ', $links ) . '</p></nav>';
		}
		return $html;
	}

	/**
	 * Connector-wide actions.
	 *
	 * @param string               $id     Connector ID.
	 * @param array<string, mixed> $health Health report.
	 * @param bool                 $maint  Viewer has #23.
	 * @param int                  $failed Failed events.
	 * @return string
	 */
	private static function actions( string $id, array $health, bool $maint, int $failed ): string {
		$html = '<h3>' . esc_html__( 'Repair', 'course-captain' ) . '</h3>';
		if ( ! $health['enabled'] ) {
			if ( $maint && $failed > 0 ) {
				/* translators: %s: number of failed events */
				$html .= self::form( 'integration_discard', $id, __( 'Discard all failed events', 'course-captain' ), sprintf( _n( '%s failed event is marked as discarded. The event stays in the log.', '%s failed events are marked as discarded. The events stay in the log.', $failed, 'course-captain' ), number_format_i18n( $failed ) ) );
			}
			return $html . '<p>' . esc_html__( 'The connector is not enabled; delivery and reconcile are not available.', 'course-captain' ) . '</p>';
		}
		if ( $failed > 0 ) {
			/* translators: %s: number of failed events */
			$html .= self::form( 'integration_retry', $id, __( 'Retry all failed events', 'course-captain' ), sprintf( _n( '%s failed event is delivered again with the same event ID (at most 1,000 per run, at most 5 manual retries per event). Fix the cause first.', '%s failed events are delivered again with the same event ID (at most 1,000 per run, at most 5 manual retries per event). Fix the cause first.', $failed, 'course-captain' ), number_format_i18n( $failed ) ) );
			if ( $maint ) {
				/* translators: %s: number of failed events */
				$html .= self::form( 'integration_discard', $id, __( 'Discard all failed events', 'course-captain' ), sprintf( _n( '%s failed event is marked as discarded. The event stays in the log.', '%s failed events are marked as discarded. The events stay in the log.', $failed, 'course-captain' ), number_format_i18n( $failed ) ) );
			}
		}
		if ( is_array( $health['paused'] ) ) {
			$html .= self::form( 'integration_resume', $id, __( 'Resume delivery', 'course-captain' ), __( 'Waiting events are delivered again in their order.', 'course-captain' ) );
		} else {
			$html .= self::form( 'integration_pause', $id, __( 'Pause delivery', 'course-captain' ), __( 'No events are sent to the connector until you resume. New events wait; waiting events are discarded after 30 days. Commands of the connector (for example revocations) keep working.', 'course-captain' ) );
		}
		if ( ConnectorRegistry::FAILED === $health['state'] ) {
			$html .= '<p>' . esc_html__( 'Delivery is stopped while the connector is failed. After fixing the cause, run the connection test; a successful test restarts the delivery.', 'course-captain' ) . '</p>';
		}
		$html .= OpsScreen::connector_form( 'connector_test', $id, __( 'Test connection', 'course-captain' ), __( 'Runs the connection test of the connector without personal data.', 'course-captain' ) );
		if ( $maint && in_array( 'grant_source', (array) ( ConnectorRegistry::instance()->status( $id )['connector']['capabilities'] ?? array() ), true ) ) {
			$last  = get_transient( self::RECONCILE_TRANSIENT . get_current_user_id() );
			$extra = array();
			if ( is_array( $last ) && ( $last['connector'] ?? '' ) === $id ) {
				/* translators: 1: checked references, 2: created, 3: changed, 4: unchanged or stale, 5: errors */
				$html .= '<p role="status">' . esc_html( sprintf( __( 'Last reconcile run: %1$d checked, %2$d access rights created, %3$d changed, %4$d unchanged, %5$d errors.', 'course-captain' ), (int) $last['checked'], (int) $last['created'], (int) $last['changed'], (int) $last['no_change'] + (int) $last['stale'], (int) $last['errors'] ) ) . '</p>';
				if ( ! empty( $last['next'] ) ) {
					$extra['continue'] = '1';
				}
			}
			$html .= self::form( 'integration_reconcile', $id, isset( $extra['continue'] ) ? __( 'Continue reconcile', 'course-captain' ) : __( 'Reconcile with the source', 'course-captain' ), __( 'Asks the connector for the current state of its source objects (one reference or up to 200 known references per run) and corrects the access rights. Already applied states are not applied twice.', 'course-captain' ), $extra );
		}
		if ( $maint && ! is_array( $health['paused'] ) && in_array( 'event_subscriber', (array) ( ConnectorRegistry::instance()->status( $id )['connector']['capabilities'] ?? array() ), true ) ) {
			$last  = get_transient( self::REPLAY_TRANSIENT . get_current_user_id() );
			$extra = array();
			if ( is_array( $last ) && ( $last['connector'] ?? '' ) === $id ) {
				/* translators: 1: checked events, 2: new deliveries, 3: deliveries sent again, 4: skipped for missing privacy release, 5: start date */
				$html .= '<p role="status">' . esc_html( sprintf( __( 'Last replay: %1$d events checked, %2$d new deliveries, %3$d sent again, %4$d skipped without privacy release (from %5$s).', 'course-captain' ), (int) $last['scanned'], (int) $last['created'], (int) $last['reset'], (int) $last['privacy_skipped'], (string) $last['since'] ) ) . '</p>';
				if ( ! empty( $last['next'] ) ) {
					$extra['continue'] = '1';
				}
			}
			$html .= self::form( 'integration_replay', $id, isset( $extra['continue'] ) ? __( 'Continue replay', 'course-captain' ) : __( 'Replay events', 'course-captain' ), __( 'Delivers stored events from the given date to the connector again, with their original event IDs, so the connector can ignore duplicates. Events whose privacy class is not released are skipped. At most 10,000 events per run.', 'course-captain' ), $extra );
		}
		return $html;
	}

	/**
	 * Action form for one connector.
	 *
	 * @param string                $op     Operation.
	 * @param string                $id     Connector ID.
	 * @param string                $button Button text.
	 * @param string                $effect Effect in plain text.
	 * @param array<string, string> $hidden Additional hidden fields.
	 * @return string
	 */
	private static function form( string $op, string $id, string $button, string $effect, array $hidden = array() ): string {
		$dom  = 'ccap-' . str_replace( '_', '-', $op ) . '-' . $id . ( isset( $hidden['delivery'] ) ? '-' . $hidden['delivery'] : '' ) . ( isset( $hidden['flow'] ) ? '-' . str_replace( array( '.', '_' ), '-', $hidden['flow'] ) : '' );
		$html = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ccap-ops-form"><input type="hidden" name="action" value="' . esc_attr( OpsScreen::ACTION ) . '"><input type="hidden" name="op" value="' . esc_attr( $op ) . '"><input type="hidden" name="connector" value="' . esc_attr( $id ) . '"><input type="hidden" name="request_key" value="' . esc_attr( wp_generate_uuid4() ) . '">' . wp_nonce_field( self::nonce_action( $op, $id ), '_wpnonce', true, false );
		foreach ( $hidden as $name => $value ) {
			$html .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
		}
		$html .= '<p id="' . esc_attr( $dom ) . '-effect">' . esc_html( $effect ) . '</p>';
		if ( 'integration_replay' === $op && ! isset( $hidden['continue'] ) ) {
			$html .= '<p><label for="' . esc_attr( $dom ) . '-since">' . esc_html__( 'From date (UTC)', 'course-captain' ) . '</label> <input type="date" id="' . esc_attr( $dom ) . '-since" name="since" required></p>';
			$html .= '<p><label for="' . esc_attr( $dom ) . '-types">' . esc_html__( 'Event types (optional, comma separated, for example grant.*)', 'course-captain' ) . '</label> <input type="text" id="' . esc_attr( $dom ) . '-types" name="types" maxlength="500"></p>';
			$html .= '<p><input type="checkbox" id="' . esc_attr( $dom ) . '-delivered" name="include_delivered" value="1"> <label for="' . esc_attr( $dom ) . '-delivered">' . esc_html__( 'Also send events again that were already delivered successfully', 'course-captain' ) . '</label></p>';
		}
		if ( 'integration_reconcile' === $op && ! isset( $hidden['continue'] ) ) {
			$html .= '<p><label for="' . esc_attr( $dom ) . '-reference">' . esc_html__( 'Source reference (optional, otherwise all known references)', 'course-captain' ) . '</label> <input type="text" id="' . esc_attr( $dom ) . '-reference" name="reference" maxlength="191"></p>';
		}
		if ( self::OPS[ $op ][1] ) {
			$html .= '<p><label for="' . esc_attr( $dom ) . '-reason">' . esc_html__( 'Reason (required, at least 10 characters)', 'course-captain' ) . '</label><br><textarea id="' . esc_attr( $dom ) . '-reason" name="reason" rows="2" cols="60" required minlength="10" maxlength="500" aria-describedby="' . esc_attr( $dom ) . '-hint"></textarea><br><span id="' . esc_attr( $dom ) . '-hint" class="description">' . esc_html__( 'Ticket number and cause. No health data, passwords or payment data.', 'course-captain' ) . '</span></p>';
		}
		if ( self::OPS[ $op ][2] ) {
			$html .= '<p><input type="checkbox" id="' . esc_attr( $dom ) . '-confirm" name="confirm" value="1" required> <label for="' . esc_attr( $dom ) . '-confirm">' . esc_html__( 'I have read the effect and want to continue.', 'course-captain' ) . '</label></p>';
		}
		return $html . '<p><button class="button" aria-describedby="' . esc_attr( $dom ) . '-effect">' . esc_html( $button ) . '</button></p></form>';
	}
}
