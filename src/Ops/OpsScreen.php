<?php
/**
 * Admin page "System status" with safe repair actions (R0-13 §2.1, §3;
 * R0-30 S-22 `course-captain-status`, M-3; R0-34 §3).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Ops;

use CourseCaptain\Admin\EditorScreens;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Support\Reason;

defined( 'ABSPATH' ) || exit;

/**
 * Reading needs `ccap_view_system_status` (#22), every action button
 * `ccap_run_maintenance` (#23) and is only rendered for it. Actions are
 * admin-post forms (work without JavaScript) with one nonce per action,
 * a request key against double submits, a mandatory reason where the
 * catalog asks for one and a confirmation checkbox for destructive actions.
 */
final class OpsScreen {

	public const SLUG   = 'course-captain-status';
	public const ACTION = 'ccap_ops';
	public const AREAS  = array( 'status', 'jobs', 'integrations', 'diagnostics' );

	/** Admin-post action of the support export of one integration (SUITE-109). */
	public const EXPORT_ACTION = 'ccap_ops_integration_export';

	/**
	 * Actions: op => [area, reason required, confirmation required].
	 *
	 * @var array<string, array{0: string, 1: bool, 2: bool}>
	 */
	public const OPS = array(
		'migration_retry'   => array( 'status', false, false ),
		'storage_recheck'   => array( 'status', false, false ),
		'outbox_retry'      => array( 'jobs', false, false ),
		'outbox_discard'    => array( 'jobs', true, true ),
		'held_release'      => array( 'jobs', true, true ),
		'held_discard'      => array( 'jobs', true, true ),
		'cache_flush'       => array( 'jobs', false, false ),
		// R3-01: operator opt-in/opt-out of a registered connector (`ccap_manage_integrations`).
		'connector_enable'  => array( 'integrations', false, true ),
		'connector_disable' => array( 'integrations', false, true ),
		'connector_test'    => array( 'integrations', false, false ),
	);

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action(
			'admin_menu',
			static function (): void {
				add_submenu_page( EditorScreens::MENU, __( 'System status', 'course-captain' ), __( 'System status', 'course-captain' ), OpsStatus::CAP, self::SLUG, array( self::class, 'render' ) );
			},
			21
		);
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'admin_post_ccap_ops_diagnostics', array( self::class, 'handle_diagnostics' ) );
		add_action( 'admin_post_' . self::EXPORT_ACTION, array( self::class, 'handle_integration_export' ) );
	}

	/**
	 * Page output.
	 *
	 * @return void
	 */
	public static function render(): void {
		echo self::html( $_GET ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.Security.NonceVerification.Recommended -- Escaped while building; read-only view parameters.
	}

	/**
	 * Admin-post entry point of all repair actions.
	 *
	 * @return void
	 */
	public static function handle(): void {
		$out = self::process( wp_unslash( $_POST ), get_current_user_id() ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in process().
		$url = add_query_arg(
			array(
				'page'            => self::SLUG,
				'area'            => $out['area'],
				'ccap_ops'        => $out['op'],
				'ccap_ops_result' => $out['result'],
				'ccap_ops_count'  => $out['count'],
			) + ( isset( $out['connector'] ) && '' !== $out['connector'] ? array( 'connector' => $out['connector'] ) : array() ),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Admin-post download of the diagnostics package.
	 *
	 * @return void
	 */
	public static function handle_diagnostics(): void {
		check_admin_referer( 'ccap_ops_diagnostics' );
		try {
			$package = Diagnostics::current()->export( Actor::user( get_current_user_id() ) );
		} catch ( CourseException $e ) {
			wp_die( esc_html__( 'You are not allowed to export diagnostics.', 'course-captain' ), '', array( 'response' => (int) $e->status ) );
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $package['filename'] . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $package['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download, not HTML.
		exit;
	}

	/**
	 * Admin-post download of the support package of one integration
	 * (R0-34 §5; SUITE-109, SEAM-105).
	 *
	 * @return void
	 */
	public static function handle_integration_export(): void {
		$result = self::integration_export( wp_unslash( $_POST ), get_current_user_id() ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in integration_export().
		if ( is_string( $result ) ) {
			wp_die( esc_html( 'ccap_invalid_nonce' === $result ? __( 'The form has expired. Reload the page and try again.', 'course-captain' ) : ( 'ccap_not_found' === $result ? __( 'The integration was not found.', 'course-captain' ) : __( 'You are not allowed to export diagnostics.', 'course-captain' ) ) ), '', array( 'response' => 'ccap_invalid_nonce' === $result ? 400 : ( 'ccap_not_found' === $result ? 404 : 403 ) ) );
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $result['filename'] . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $result['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download, not HTML.
		exit;
	}

	/**
	 * Testable core of the integration support export: nonce per
	 * integration, `ccap_view_system_status`, audit in the package builder.
	 *
	 * @param array<string, mixed> $post    Unslashed POST data.
	 * @param int                  $user_id Current user.
	 * @return array{filename: string, body: string, sha256: string, bytes: int}|string Package or error code.
	 */
	public static function integration_export( array $post, int $user_id ) {
		$id = isset( $post['connector'] ) ? sanitize_key( (string) $post['connector'] ) : '';
		if ( '' === $id || false === wp_verify_nonce( (string) ( $post['_wpnonce'] ?? '' ), self::EXPORT_ACTION . '_' . $id ) ) {
			return 'ccap_invalid_nonce';
		}
		if ( $user_id <= 0 ) {
			return 'ccap_forbidden';
		}
		try {
			return Diagnostics::current()->export_integration( Actor::user( $user_id ), $id );
		} catch ( CourseException $e ) {
			return $e->error_code;
		}
	}

	/**
	 * Form for the support export of one integration.
	 *
	 * @param string $id Provider ID.
	 * @return string
	 */
	public static function integration_export_form( string $id ): string {
		$dom = 'ccap-ops-export-' . $id;
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ccap-ops-form"><input type="hidden" name="action" value="' . esc_attr( self::EXPORT_ACTION ) . '"><input type="hidden" name="connector" value="' . esc_attr( $id ) . '">' . wp_nonce_field( self::EXPORT_ACTION . '_' . $id, '_wpnonce', true, false ) . '<p id="' . esc_attr( $dom ) . '-effect">' . esc_html__( 'A JSON file for the support with versions, state, contract, the newest failed events and the action history of this integration. It contains no names, email addresses, user IDs, event contents, reasons or secrets. The download is recorded in the audit log.', 'course-captain' ) . '</p><p><button class="button" aria-describedby="' . esc_attr( $dom ) . '-effect">' . esc_html__( 'Download support export', 'course-captain' ) . '</button></p></form>';
	}

	/**
	 * Testable core of the admin-post handler.
	 *
	 * @param array<string, mixed> $post    Unslashed POST data.
	 * @param int                  $user_id Current user.
	 * @return array{op: string, area: string, result: string, count: int, connector?: string}
	 */
	public static function process( array $post, int $user_id ): array {
		$op  = isset( $post['op'] ) ? sanitize_key( (string) $post['op'] ) : '';
		$out = array(
			'op'     => $op,
			'area'   => self::OPS[ $op ][0] ?? 'status',
			'result' => 'ok',
			'count'  => 0,
		);
		// R3-10: connector recovery (nonce per action and connector, `ccap_manage_integrations`).
		if ( isset( ConnectorScreen::OPS[ $op ] ) ) {
			return ConnectorScreen::process( $op, $post, $user_id, $out );
		}
		if ( ! isset( self::OPS[ $op ] ) ) {
			$out['result'] = 'ccap_not_found';
			return $out;
		}
		if ( false === wp_verify_nonce( (string) ( $post['_wpnonce'] ?? '' ), 'ccap_ops_' . $op ) ) {
			$out['result'] = 'ccap_invalid_nonce';
			return $out;
		}
		$actor = Actor::user( $user_id );
		if ( str_starts_with( $op, 'connector_' ) ) {
			return self::connector_op( $op, $post, $actor, $out );
		}
		if ( ! RepairService::can( $actor ) ) {
			$out['result'] = 'ccap_forbidden';
			return $out;
		}
		if ( self::OPS[ $op ][2] && empty( $post['confirm'] ) ) {
			$out['result'] = 'ccap_confirmation_required';
			return $out;
		}
		$reason  = isset( $post['reason'] ) ? sanitize_textarea_field( (string) $post['reason'] ) : '';
		$key     = isset( $post['request_key'] ) ? sanitize_text_field( (string) $post['request_key'] ) : '';
		$service = RepairService::current();
		try {
			switch ( $op ) {
				case 'migration_retry':
					$run           = $service->retry_migration( $actor, null, $key );
					$out['result'] = in_array( $run['status'], array( 'done', 'none' ), true ) ? 'ok' : 'migration_' . sanitize_key( $run['status'] );
					break;
				case 'storage_recheck':
					$out['result'] = 'storage_' . sanitize_key( $service->recheck_storage( $actor, $key )['state'] );
					break;
				case 'outbox_retry':
					$out['count'] = $service->retry_deliveries( $actor, $key )['count'];
					break;
				case 'outbox_discard':
					$out['count'] = $service->discard_deliveries( $actor, $reason, $key )['count'];
					break;
				case 'held_release':
					$out['count'] = $service->release_held( $actor, $reason, $key )['count'];
					break;
				case 'held_discard':
					$out['count'] = $service->discard_held( $actor, $reason, $key )['count'];
					break;
				case 'cache_flush':
					$service->flush_cache( $actor, absint( $post['user'] ?? 0 ), absint( $post['course'] ?? 0 ) );
					break;
			}
		} catch ( CourseException $e ) {
			$out['result'] = $e->error_code;
		}
		return $out;
	}

	/**
	 * Connector opt-in, opt-out and connection test (R3-01; the registry checks `ccap_manage_integrations`).
	 *
	 * @param string                                                      $op    Action.
	 * @param array<string, mixed>                                        $post  POST data.
	 * @param Actor                                                       $actor Actor.
	 * @param array{op: string, area: string, result: string, count: int} $out   Result skeleton.
	 * @return array{op: string, area: string, result: string, count: int}
	 */
	private static function connector_op( string $op, array $post, Actor $actor, array $out ): array {
		$id       = isset( $post['connector'] ) ? sanitize_key( (string) $post['connector'] ) : '';
		$registry = \CourseCaptain\Connector\ConnectorRegistry::instance();
		if ( self::OPS[ $op ][2] && empty( $post['confirm'] ) ) {
			$out['result'] = 'ccap_confirmation_required';
			return $out;
		}
		try {
			if ( 'connector_enable' === $op ) {
				$registry->enable( $actor, $id );
				$out['count'] = 1;
			} elseif ( 'connector_disable' === $op ) {
				$registry->disable( $actor, $id, isset( $post['reason'] ) ? sanitize_textarea_field( (string) $post['reason'] ) : '' );
				$out['count'] = 1;
			} else {
				$out['result'] = $registry->test( $actor, $id )['ok'] ? 'connector_test_ok' : 'connector_test_failed';
			}
		} catch ( CourseException $e ) {
			$out['result'] = $e->error_code;
		}
		return $out;
	}

	/**
	 * Page HTML.
	 *
	 * @param array<string, mixed> $request Raw request (GET).
	 * @return string
	 * @throws CourseException Without `ccap_view_system_status`.
	 */
	public static function html( array $request ): string {
		$actor = Actor::user( get_current_user_id() );
		OpsStatus::assert_can_view( $actor );
		$area = isset( $request['area'] ) ? sanitize_key( (string) $request['area'] ) : 'status';
		$area = in_array( $area, self::AREAS, true ) ? $area : 'status';
		$html = '<div class="wrap"><h1>' . esc_html__( 'System status', 'course-captain' ) . '</h1>' . self::nav( $area ) . self::notice( $request );
		switch ( $area ) {
			case 'jobs':
				$html .= self::jobs( $actor );
				break;
			case 'integrations':
				$connector = isset( $request['connector'] ) ? sanitize_key( (string) $request['connector'] ) : '';
				$html     .= '' === $connector ? self::integrations( $actor, isset( $request['filter'] ) && 'all' === $request['filter'] ) : ConnectorScreen::detail( $actor, $connector, $request );
				break;
			case 'diagnostics':
				$html .= self::diagnostics();
				break;
			default:
				$html .= self::status( $actor );
		}
		return $html . '</div>';
	}

	/**
	 * Area navigation (R0-30 M-3: links, not an ARIA tab widget).
	 *
	 * @param string $current Current area.
	 * @return string
	 */
	private static function nav( string $current ): string {
		$labels = array(
			'status'       => __( 'Status', 'course-captain' ),
			'jobs'         => __( 'Jobs', 'course-captain' ),
			'integrations' => __( 'Integrations', 'course-captain' ),
			'diagnostics'  => __( 'Diagnostics', 'course-captain' ),
		);
		$html   = '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'System status: areas', 'course-captain' ) . '">';
		foreach ( $labels as $area => $label ) {
			$url   = add_query_arg(
				array(
					'page' => self::SLUG,
					'area' => $area,
				),
				admin_url( 'admin.php' )
			);
			$html .= '<a class="nav-tab' . ( $area === $current ? ' nav-tab-active" aria-current="page' : '' ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
		}
		return $html . '</nav>';
	}

	/**
	 * Result notice after an action.
	 *
	 * @param array<string, mixed> $request Request.
	 * @return string
	 */
	private static function notice( array $request ): string {
		if ( empty( $request['ccap_ops_result'] ) ) {
			return '';
		}
		$code     = sanitize_key( (string) $request['ccap_ops_result'] );
		$count    = absint( $request['ccap_ops_count'] ?? 0 );
		$messages = array(
			'ccap_invalid_nonce'             => __( 'The form has expired. Reload the page and try again.', 'course-captain' ),
			'ccap_forbidden'                 => __( 'You are not allowed to run this action.', 'course-captain' ),
			'ccap_confirmation_required'     => __( 'This action needs a confirmation. Tick the confirmation box and submit again.', 'course-captain' ),
			'ccap_reason_required'           => Reason::message(),
			'ccap_not_found'                 => __( 'The user, course or action was not found.', 'course-captain' ),
			'ccap_idempotency_conflict'      => __( 'This form was already used for another action. Reload the page.', 'course-captain' ),
			'ccap_request_in_progress'       => __( 'The action is still running. Reload the page in a moment.', 'course-captain' ),
			'ccap_incompatible_contract'     => __( 'The connector does not fit this Course Captain version or its plugin is not active. It stays switched off.', 'course-captain' ),
			'connector_test_failed'          => __( 'The connection test failed. See the last error of the connector.', 'course-captain' ),
			'ccap_integration_state_invalid' => __( 'This action is not possible in the current state of the connector (for example not enabled, or retried too often).', 'course-captain' ),
			'ccap_resource_busy'             => __( 'Another run for this connector is still active. Try again in a moment.', 'course-captain' ),
			'ccap_invalid_param'             => __( 'The entered value is not valid.', 'course-captain' ),
			'ccap_rate_limited'              => __( 'Too many connection tests for this connector. Try again in an hour.', 'course-captain' ),
			'ccap_conflict'                  => __( 'Another connector already performs this flow. End the takeover there first.', 'course-captain' ),
		);
		$infos    = array(
			'connector_test_ok'          => __( 'The connection test was successful.', 'course-captain' ),
			'integration_paused'         => __( 'The delivery to the connector is paused.', 'course-captain' ),
			'integration_resumed'        => __( 'The delivery to the connector runs again.', 'course-captain' ),
			'flow_accepted'              => __( 'The connector now performs this flow for occurrences it confirms.', 'course-captain' ),
			'flow_withdrawn'             => __( 'Course Captain performs this flow itself again.', 'course-captain' ),
			'integration_settings_saved' => __( 'The connector settings were saved.', 'course-captain' ),
			'unchanged'                  => __( 'Nothing to do: the connector was already in this state.', 'course-captain' ),
		);
		if ( isset( $infos[ $code ] ) ) {
			$text = $infos[ $code ];
			$type = 'success';
		} elseif ( 'replay_done' === $code ) {
			/* translators: %d: number of deliveries queued again */
			$text = sprintf( __( 'Replay finished. Deliveries queued: %d.', 'course-captain' ), $count );
			$type = 'success';
		} elseif ( 'reconcile_done' === $code ) {
			/* translators: %d: number of checked source references */
			$text = sprintf( __( 'Reconcile finished. Checked source references: %d.', 'course-captain' ), $count );
			$type = 'success';
		} elseif ( 'ok' === $code ) {
			/* translators: %d: number of affected entries */
			$text = sprintf( __( 'Done. Affected entries: %d.', 'course-captain' ), $count );
			$type = 'success';
		} elseif ( str_starts_with( $code, 'storage_' ) ) {
			/* translators: %s: self test result, e.g. "blocked" */
			$text = sprintf( __( 'The storage self test ran again. Result: %s.', 'course-captain' ), self::storage_label( substr( $code, 8 ) ) );
			$type = in_array( $code, array( 'storage_ok', 'storage_private' ), true ) ? 'success' : 'error';
		} elseif ( str_starts_with( $code, 'migration_' ) ) {
			/* translators: %s: migration result */
			$text = sprintf( __( 'The database update did not finish (result: %s). See the status below.', 'course-captain' ), substr( $code, 10 ) );
			$type = 'error';
		} else {
			$text = $messages[ $code ] ?? __( 'The action failed.', 'course-captain' );
			$type = 'error';
		}
		return '<div class="notice notice-' . esc_attr( $type ) . '" role="status"><p>' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * Area "Status": check list and migration.
	 *
	 * @param Actor $actor Viewer.
	 * @return string
	 */
	private static function status( Actor $actor ): string {
		$report = OpsStatus::report( $actor );
		$html   = '<h2>' . esc_html__( 'Checks', 'course-captain' ) . '</h2>';
		/* translators: %s: overall status word */
		$html .= '<p role="status">' . esc_html( sprintf( __( 'Overall: %s', 'course-captain' ), OpsStatus::status_label( $report['overall'] ) ) ) . '</p>';
		$html .= '<table class="widefat striped"><caption class="screen-reader-text">' . esc_html__( 'Checks', 'course-captain' ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Status', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Check', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Result', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'What to do', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'IDs', 'course-captain' ) . '</th></tr></thead><tbody>';
		foreach ( $report['checks'] as $check ) {
			$html .= '<tr class="ccap-ops-' . esc_attr( $check['status'] ) . '"><td>' . esc_html( OpsStatus::status_label( $check['status'] ) ) . '</td><td>' . esc_html( $check['id'] ) . '</td><td>' . esc_html( $check['label'] ) . '</td><td>' . esc_html( $check['hint'] ) . '</td><td><code>' . esc_html( implode( ', ', $check['ids'] ) ) . '</code></td></tr>';
		}
		$html .= '</tbody></table>';

		$migration = $report['migration'];
		$html     .= '<h2>' . esc_html__( 'Database update', 'course-captain' ) . '</h2>';
		/* translators: 1: state, 2: stored schema version, 3: code schema version */
		$html   .= '<p>' . esc_html( sprintf( __( 'State: %1$s. Schema: %2$s (code %3$s).', 'course-captain' ), (string) $migration['state'], (string) ( $migration['stored_version'] ?? '-' ), (string) $migration['code_version'] ) ) . '</p>';
		$problem = array();
		foreach ( (array) $migration['steps'] as $id => $step ) {
			if ( 'done' !== $step['status'] ) {
				$problem[] = '<li><code>' . esc_html( (string) $id ) . '</code> ' . esc_html( $step['status'] . ( null === $step['blocked_reason'] ? '' : ' / ' . $step['blocked_reason'] ) ) . ( null === $step['last_error'] ? '' : ': ' . esc_html( mb_substr( Diagnostics::scrub( (string) $step['last_error'] ), 0, 300 ) ) ) . '</li>';
			}
		}
		if ( array() !== $problem ) {
			$html .= '<ul>' . implode( '', $problem ) . '</ul>';
		}
		if ( RepairService::can( $actor ) && in_array( $migration['state'], array( 'failed', 'blocked', 'pending' ), true ) ) {
			$html .= self::form( 'migration_retry', __( 'Retry now', 'course-captain' ), __( 'Runs the database update immediately, ignores the waiting time and tries a blocked step again (like "wp course-captain migrate").', 'course-captain' ) );
		}
		return $html . self::storage( $actor );
	}

	/**
	 * Storage self test (R0-10 §4.4): cached result only (no request while
	 * rendering) and "Check again" for #23.
	 *
	 * @param Actor $actor Viewer.
	 * @return string
	 */
	private static function storage( Actor $actor ): string {
		$test = StorageSelfTest::cached();
		$html = '<h2>' . esc_html__( 'Storage self test', 'course-captain' ) . '</h2>';
		if ( null === $test ) {
			$html .= '<p>' . esc_html__( 'The self test has not run yet or its result has expired.', 'course-captain' ) . '</p>';
		} else {
			$labels = array(
				'protected' => __( 'Protected files', 'course-captain' ),
				'packages'  => __( 'Packages and exports', 'course-captain' ),
			);
			/* translators: 1: overall result, 2: date and time of the check */
			$html .= '<p>' . esc_html( sprintf( __( 'Result: %1$s (checked %2$s).', 'course-captain' ), self::storage_label( $test['state'] ), wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), $test['checked_at'] ) ) ) . '</p><ul>';
			foreach ( $test['folders'] as $kind => $state ) {
				$html .= '<li>' . esc_html( ( $labels[ $kind ] ?? $kind ) . ': ' . self::storage_label( $state ) ) . '</li>';
			}
			$html .= '<li>' . esc_html( __( 'Scripts in the media folder', 'course-captain' ) . ': ' . self::storage_label( $test['scripts'] ) ) . '</li></ul>';
			if ( 'exposed' === $test['state'] || 'unknown' === $test['state'] ) {
				$html .= '<p>' . esc_html( 'exposed' === $test['scripts'] ? StorageSelfTest::nginx_media_rule() : StorageSelfTest::nginx_rule() ) . '</p>';
			}
		}
		if ( RepairService::can( $actor ) ) {
			$html .= self::form( 'storage_recheck', __( 'Check again', 'course-captain' ), __( 'Places a harmless test file in each storage folder, requests it over HTTP and removes it again. The result replaces the cached one.', 'course-captain' ) );
		}
		return $html;
	}

	/**
	 * Words for a self test result.
	 *
	 * @param string $state private|ok|exposed|unknown.
	 * @return string
	 */
	private static function storage_label( string $state ): string {
		$labels = array(
			'private' => __( 'outside the web root', 'course-captain' ),
			'ok'      => __( 'blocked', 'course-captain' ),
			'exposed' => __( 'reachable from the web (critical)', 'course-captain' ),
			'unknown' => __( 'could not be checked', 'course-captain' ),
		);
		return $labels[ $state ] ?? __( 'could not be checked', 'course-captain' );
	}

	/**
	 * Area "Jobs": deliveries, held mails, cache.
	 *
	 * @param Actor $actor Viewer.
	 * @return string
	 */
	private static function jobs( Actor $actor ): string {
		$report = OpsStatus::report( $actor );
		$can    = RepairService::can( $actor );
		$html   = '<h2>' . esc_html__( 'Internal deliveries', 'course-captain' ) . '</h2><table class="widefat striped"><caption class="screen-reader-text">' . esc_html__( 'Deliveries by status', 'course-captain' ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Status', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Number', 'course-captain' ) . '</th></tr></thead><tbody>';
		foreach ( $report['outbox'] as $status => $count ) {
			$html .= '<tr><td><code>' . esc_html( (string) $status ) . '</code></td><td>' . esc_html( number_format_i18n( $count ) ) . '</td></tr>';
		}
		$html .= '</tbody></table>';
		foreach ( $report['checks'] as $check ) {
			if ( 'H-27' === $check['id'] && array() !== $check['ids'] ) {
				$html .= '<p>' . esc_html( $check['label'] ) . ' <code>' . esc_html( implode( ', ', $check['ids'] ) ) . '</code></p>';
			}
		}
		if ( $can && $report['outbox']['dead'] > 0 ) {
			$html .= self::form( 'outbox_retry', __( 'Retry dead letters', 'course-captain' ), __( 'Delivers the events again with the same event ID. Fix the cause first.', 'course-captain' ) );
			/* translators: %s: number of dead letters */
			$html .= self::form( 'outbox_discard', __( 'Discard dead letters', 'course-captain' ), sprintf( _n( '%s dead letter is marked as discarded and no longer delivered. The event stays in the log.', '%s dead letters are marked as discarded and no longer delivered. The events stay in the log.', (int) $report['outbox']['dead'], 'course-captain' ), number_format_i18n( (int) $report['outbox']['dead'] ) ) );
		}

		$notes = $report['notifications'];
		$html .= '<h2>' . esc_html__( 'Messages', 'course-captain' ) . '</h2>';
		/* translators: 1: held, 2: failed in 24 h, 3: unknown, 4: waiting */
		$html .= '<p>' . esc_html( sprintf( __( 'Held: %1$s · failed in 24 hours: %2$s · outcome unknown: %3$s · waiting: %4$s', 'course-captain' ), number_format_i18n( (int) $notes['held'] ), number_format_i18n( (int) $notes['failed'] ), number_format_i18n( (int) $notes['unknown'] ), number_format_i18n( (int) $notes['queued'] ) ) ) . '</p>';
		if ( $can && $notes['held'] > 0 ) {
			/* translators: %s: number of held messages */
			$html .= self::form( 'held_release', __( 'Send held messages', 'course-captain' ), sprintf( _n( '%s held message is sent. Only do this if the site identity is confirmed (same site).', '%s held messages are sent. Only do this if the site identity is confirmed (same site).', (int) $notes['held'], 'course-captain' ), number_format_i18n( (int) $notes['held'] ) ) );
			/* translators: %s: number of held messages */
			$html .= self::form( 'held_discard', __( 'Discard held messages', 'course-captain' ), sprintf( _n( '%s held message is discarded and never sent.', '%s held messages are discarded and never sent.', (int) $notes['held'], 'course-captain' ), number_format_i18n( (int) $notes['held'] ) ) );
		}

		if ( $can ) {
			$html .= '<h2>' . esc_html__( 'Cache', 'course-captain' ) . '</h2>';
			$html .= self::form( 'cache_flush', __( 'Empty cache', 'course-captain' ), __( 'Starts a new cache generation. Access decisions are never cached, so this is always safe. Optionally limit it to one user or course.', 'course-captain' ) );
		}
		return $html;
	}

	/**
	 * Area "Integrations" (read-only, R0-34 §3).
	 *
	 * @param Actor $actor Viewer.
	 * @param bool  $all   Show all known partners.
	 * @return string
	 */
	private static function integrations( Actor $actor, bool $all ): string {
		$records = IntegrationStatus::all( $actor, ! $all );
		$html    = '<p>' . esc_html__( 'Here you see which plugins Course Captain detects and whether a data exchange is set up. Course Captain does not install or activate other plugins.', 'course-captain' ) . '</p>';
		$base    = array(
			'page' => self::SLUG,
			'area' => 'integrations',
		);
		$html   .= '<p><a href="' . esc_url( add_query_arg( $base, admin_url( 'admin.php' ) ) ) . '"' . ( $all ? '' : ' aria-current="page"' ) . '>' . esc_html__( 'Only detected', 'course-captain' ) . '</a> | <a href="' . esc_url( add_query_arg( $base + array( 'filter' => 'all' ), admin_url( 'admin.php' ) ) ) . '"' . ( $all ? ' aria-current="page"' : '' ) . '>' . esc_html__( 'All known', 'course-captain' ) . '</a></p>';
		if ( array() === $records ) {
			return $html . '<p>' . esc_html__( 'No partner plugin is installed. Course Captain works without them.', 'course-captain' ) . '</p>';
		}
		$html      .= '<table class="widefat striped"><caption class="screen-reader-text">' . esc_html__( 'Integrations', 'course-captain' ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Name', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'State', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Version found / required', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Contract', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Privacy class', 'course-captain' ) . '</th></tr></thead><tbody>';
		$connectors = array();
		foreach ( $records as $record ) {
			$texts   = IntegrationStatus::texts( $record );
			$partner = (array) $record['partner'];
			$privacy = isset( $record['connector'] ) ? self::privacy_text( (string) ( $record['privacy']['class'] ?? 'IK-0' ) ) : __( 'No personal data. Course Captain only checks version and contract.', 'course-captain' );
			$html   .= '<tr><td>' . esc_html( (string) $record['label'] ) . '</td><td><strong>' . esc_html( $texts['badge'] ) . '</strong> <code>' . esc_html( $record['state'] . '/' . $record['state_reason'] ) . '</code><br>' . esc_html( $texts['text'] ) . '</td><td>' . esc_html( (string) ( $partner['version'] ?? '-' ) . ' / ' . ( '' === (string) $partner['required'] ? '-' : (string) $partner['required'] ) ) . '</td><td>' . esc_html( (string) ( $partner['contract_version'] ?? $record['course']['contract_version'] ?? '-' ) ) . '</td><td>' . esc_html( $privacy ) . '</td></tr>';
			if ( isset( $record['connector'] ) ) {
				$connectors[] = $record;
			}
		}
		$html .= '</tbody></table>';
		return $html . self::providers( $actor, ! $all ) . self::connectors( $actor, $connectors );
	}

	/**
	 * Suite provider status (R3-16, E-587): state, contract versions, last
	 * accepted event, last command received and last error with correlation
	 * ID per provider – only data Course Captain stores itself.
	 *
	 * @param Actor $actor         Viewer (#22).
	 * @param bool  $detected_only Only detected partners.
	 * @return string
	 */
	private static function providers( Actor $actor, bool $detected_only ): string {
		$records = ProviderStatus::all( $actor, $detected_only );
		if ( array() === $records ) {
			return '';
		}
		$none  = esc_html__( 'None', 'course-captain' );
		$html  = '<h2>' . esc_html__( 'Suite provider status', 'course-captain' ) . '</h2><p class="description">' . esc_html__( 'Only what Course Captain records itself: no data is read from the partner plugins.', 'course-captain' ) . '</p>';
		$html .= '<table class="widefat striped"><caption class="screen-reader-text">' . esc_html__( 'Suite provider status', 'course-captain' ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Provider', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'State', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Contract version', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Last accepted event', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Last command received', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Last error and correlation ID', 'course-captain' ) . '</th></tr></thead><tbody>';
		foreach ( $records as $record ) {
			$contract = $record['contract'];
			/* translators: %s: contract version of Course Captain */
			$lines = array( sprintf( __( 'Course Captain %s', 'course-captain' ), (string) $contract['course'] ) );
			if ( null !== $contract['connector_range'] ) {
				/* translators: %s: supported contract range of the connector */
				$lines[] = sprintf( __( 'Connector supports %s', 'course-captain' ), (string) $contract['connector_range'] );
			}
			if ( null !== $contract['partner'] ) {
				/* translators: %s: contract version published by the partner plugin */
				$lines[] = sprintf( __( 'Partner contract %s', 'course-captain' ), (string) $contract['partner'] );
			}
			$event   = $record['last_accepted_event'];
			$inbound = $record['last_inbound'];
			$error   = $record['last_error'];
			$html   .= '<tr><td>' . esc_html( (string) $record['label'] ) . ' <code>' . esc_html( (string) $record['provider_id'] ) . '</code></td>';
			$next    = IntegrationHelp::next_step( (string) $record['state'], (string) $record['state_reason'] );
			$html   .= '<td>' . esc_html( (string) $record['state_label'] ) . ' <code>' . esc_html( $record['state'] . '/' . $record['state_reason'] ) . '</code>' . ( null === $next ? '' : '<br>' . esc_html( $next ) ) . '</td>';
			$html   .= '<td>' . implode( '<br>', array_map( 'esc_html', $lines ) ) . '</td>';
			$html   .= '<td>' . ( is_array( $event ) ? esc_html( (string) $event['at'] . ' · ' . $event['event_type'] . ' ' . $event['schema_version'] ) . '<br><code>' . esc_html( (string) ( $event['correlation_id'] ?? '-' ) ) . '</code>' : $none ) . '</td>';
			$html   .= '<td>' . ( is_array( $inbound ) ? esc_html( (string) $inbound['at'] . ' · ' . $inbound['command'] . ( null === $inbound['result'] ? '' : ' · ' . $inbound['result'] ) ) . '<br><code>' . esc_html( (string) ( $inbound['correlation_id'] ?? '-' ) ) . '</code>' : $none ) . '</td>';
			$help    = is_array( $error ) ? IntegrationHelp::error( (string) $error['error_class'] ) : null;
			$html   .= '<td>' . ( is_array( $error ) && null !== $help ? '<strong>' . esc_html( $help['label'] ) . '</strong> <code>' . esc_html( (string) $error['error_class'] ) . '</code> ' . esc_html( $help['text'] ) . '<br>' . esc_html( (string) $error['at'] . ' · ' . (string) $error['error_code'] . ' · ' . (string) $error['error_id'] ) . '<br><code>' . esc_html( (string) ( $error['correlation_id'] ?? '-' ) ) . '</code>' : $none ) . '</td></tr>';
		}
		return $html . '</tbody></table>';
	}

	/**
	 * Connector details (R3-01, R3-16 basis): contract, last accepted
	 * exchange, last error with correlation ID; actions only with
	 * `ccap_manage_integrations`.
	 *
	 * @param Actor                      $actor   Viewer.
	 * @param list<array<string, mixed>> $records Connector records.
	 * @return string
	 */
	private static function connectors( Actor $actor, array $records ): string {
		$rejected = \CourseCaptain\Connector\ConnectorRegistry::instance()->rejected();
		if ( array() === $records && array() === $rejected ) {
			return '';
		}
		$manage = $actor->user_id > 0 && user_can( $actor->user_id, \CourseCaptain\Connector\ConnectorRegistry::MANAGE_CAP );
		$html   = '<h2>' . esc_html__( 'Connectors', 'course-captain' ) . '</h2><table class="widefat striped"><caption class="screen-reader-text">' . esc_html__( 'Connectors', 'course-captain' ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Connector', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Contract', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Last accepted exchange', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Last error', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Actions', 'course-captain' ) . '</th></tr></thead><tbody>';
		foreach ( $records as $record ) {
			$id      = (string) $record['provider_id'];
			$success = is_array( $record['last_success'] ?? null ) ? $record['last_success'] : null;
			$failure = is_array( $record['last_failure'] ?? null ) ? $record['last_failure'] : null;
			$html   .= '<tr><td>' . esc_html( (string) $record['label'] ) . ' <code>' . esc_html( $id ) . '</code> ' . esc_html( (string) ( $record['connector']['version'] ?? '' ) ) . '</td>';
			$html   .= '<td>' . esc_html( (string) $record['connector']['contract_range'] ) . ' / ' . esc_html( (string) $record['course']['contract_version'] ) . '</td>';
			$html   .= '<td>' . ( null === $success ? esc_html__( 'None yet', 'course-captain' ) : esc_html( (string) $success['at'] . ' · ' . (string) $success['kind'] . ' · ' . (string) $success['ref'] ) . ( null === $success['correlation_id'] ? '' : '<br><code>' . esc_html( (string) $success['correlation_id'] ) . '</code>' ) ) . '</td>';
			$html   .= '<td>' . ( null === $failure ? esc_html__( 'None', 'course-captain' ) : esc_html( (string) ( $failure['at'] ?? '' ) . ' · ' . (string) ( $failure['error_class'] ?? '' ) . ' · ' . (string) ( $failure['error_code'] ?? '' ) . ' · ' . (string) ( $failure['ref'] ?? '' ) ) . ( empty( $failure['correlation_id'] ) ? '' : '<br><code>' . esc_html( (string) $failure['correlation_id'] ) . '</code>' ) ) . '</td><td>';
			$html   .= '<p><a href="' . esc_url(
				add_query_arg(
					array(
						'page'      => self::SLUG,
						'area'      => 'integrations',
						'connector' => $id,
					),
					admin_url( 'admin.php' )
				)
			) . '">' . esc_html__( 'Health and failed events', 'course-captain' ) . '</a></p>';
			if ( $manage ) {
				if ( 'active_compatible' === $record['state'] ) {
					$html .= self::connector_form( 'connector_enable', $id, __( 'Enable connector', 'course-captain' ), __( 'The connector may then create, suspend and revoke access from its own source and receive access events.', 'course-captain' ) );
				} elseif ( ! empty( $record['opt_in']['enabled'] ) ) {
					$html .= self::connector_form( 'connector_test', $id, __( 'Test connection', 'course-captain' ), __( 'Runs the connection test of the connector without personal data.', 'course-captain' ) );
					$html .= self::connector_form( 'connector_disable', $id, __( 'Disable connector', 'course-captain' ), __( 'No further data exchange. Existing access stays in place.', 'course-captain' ) );
				}
			}
			$html .= '</td></tr>';
		}
		foreach ( $rejected as $entry ) {
			/* translators: %s: reason code */
			$text  = sprintf( __( 'Registration rejected (%s). The connector is never called.', 'course-captain' ), $entry['error_class'] );
			$html .= '<tr><td><code>' . esc_html( $entry['id'] ) . '</code></td><td>-</td><td>-</td><td>' . esc_html( $text ) . '</td><td></td></tr>';
		}
		return $html . '</tbody></table>';
	}

	/**
	 * Small action form for one connector.
	 *
	 * @param string $op     Action.
	 * @param string $id     Connector ID.
	 * @param string $button Button text.
	 * @param string $effect Effect in plain text.
	 * @return string
	 */
	public static function connector_form( string $op, string $id, string $button, string $effect ): string {
		$dom   = 'ccap-ops-' . str_replace( '_', '-', $op ) . '-' . $id;
		$html  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ccap-ops-form"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="op" value="' . esc_attr( $op ) . '"><input type="hidden" name="connector" value="' . esc_attr( $id ) . '">' . wp_nonce_field( 'ccap_ops_' . $op, '_wpnonce', true, false );
		$html .= '<p id="' . esc_attr( $dom ) . '-effect">' . esc_html( $effect ) . '</p>';
		if ( self::OPS[ $op ][2] ) {
			$html .= '<p><input type="checkbox" id="' . esc_attr( $dom ) . '-confirm" name="confirm" value="1" required> <label for="' . esc_attr( $dom ) . '-confirm">' . esc_html__( 'I have read the effect and want to continue.', 'course-captain' ) . '</label></p>';
		}
		return $html . '<p><button class="button" aria-describedby="' . esc_attr( $dom ) . '-effect">' . esc_html( $button ) . '</button></p></form>';
	}

	/**
	 * Privacy class text (R0-34 §2.4).
	 *
	 * @param string $privacy_class Class.
	 * @return string
	 */
	private static function privacy_text( string $privacy_class ): string {
		return match ( $privacy_class ) {
			'IK-1'  => __( 'Pseudonymous user reference and access status.', 'course-captain' ),
			'IK-2'  => __( 'Learning progress (completions, milestones), pseudonymous.', 'course-captain' ),
			'IK-3'  => __( 'Exam results or certificate status, pseudonymous.', 'course-captain' ),
			default => __( 'No personal data. Course Captain only checks version and contract.', 'course-captain' ),
		};
	}

	/**
	 * Area "Diagnostics".
	 *
	 * @return string
	 */
	private static function diagnostics(): string {
		$html  = '<p>' . esc_html__( 'The diagnostics package helps the technical operator or the Course Captain support without an account on this site. It contains versions, settings of the environment, check results, failed jobs and imports with error codes.', 'course-captain' ) . '</p>';
		$html .= '<p>' . esc_html__( 'Never included: names, email addresses, logins, user IDs, IP addresses, answers, course contents, audit entries, secrets, tokens, file paths and the domain in plain text. Error messages are redacted.', 'course-captain' ) . '</p>';
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ccap_ops_diagnostics">' . wp_nonce_field( 'ccap_ops_diagnostics', '_wpnonce', true, false ) . '<button class="button button-primary">' . esc_html__( 'Download diagnostics package', 'course-captain' ) . '</button></form>';
		return $html;
	}

	/**
	 * Action form.
	 *
	 * @param string $op     Action.
	 * @param string $button Button text.
	 * @param string $effect Effect in plain text.
	 * @return string
	 */
	private static function form( string $op, string $button, string $effect ): string {
		$id    = 'ccap-ops-' . str_replace( '_', '-', $op );
		$html  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ccap-ops-form"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="op" value="' . esc_attr( $op ) . '"><input type="hidden" name="request_key" value="' . esc_attr( wp_generate_uuid4() ) . '">' . wp_nonce_field( 'ccap_ops_' . $op, '_wpnonce', true, false );
		$html .= '<p id="' . esc_attr( $id ) . '-effect">' . esc_html( $effect ) . '</p>';
		if ( 'cache_flush' === $op ) {
			$html .= '<p><label for="' . esc_attr( $id ) . '-user">' . esc_html__( 'User ID (optional)', 'course-captain' ) . '</label> <input type="number" min="0" id="' . esc_attr( $id ) . '-user" name="user"> <label for="' . esc_attr( $id ) . '-course">' . esc_html__( 'Course ID (optional)', 'course-captain' ) . '</label> <input type="number" min="0" id="' . esc_attr( $id ) . '-course" name="course"></p>';
		}
		if ( self::OPS[ $op ][1] ) {
			$html .= '<p><label for="' . esc_attr( $id ) . '-reason">' . esc_html__( 'Reason (required, at least 10 characters)', 'course-captain' ) . '</label><br><textarea id="' . esc_attr( $id ) . '-reason" name="reason" rows="2" cols="60" required minlength="10" maxlength="500" aria-describedby="' . esc_attr( $id ) . '-hint"></textarea><br><span id="' . esc_attr( $id ) . '-hint" class="description">' . esc_html__( 'Ticket number and cause. No health data, passwords or payment data.', 'course-captain' ) . '</span></p>';
		}
		if ( self::OPS[ $op ][2] ) {
			$html .= '<p><input type="checkbox" id="' . esc_attr( $id ) . '-confirm" name="confirm" value="1" required> <label for="' . esc_attr( $id ) . '-confirm">' . esc_html__( 'I have read the effect and want to continue.', 'course-captain' ) . '</label></p>';
		}
		return $html . '<p><button class="button' . ( self::OPS[ $op ][2] ? '' : ' button-primary' ) . '" aria-describedby="' . esc_attr( $id ) . '-effect">' . esc_html( $button ) . '</button></p></form>';
	}
}
