<?php
/**
 * WP-CLI `wp course-captain status|cache flush|outbox|integrations|diagnostics [--integration=<id>]|audit verify|metrics`
 * (R0-19 §4.7; R0-21 §3.7; R0-13 §2.1, §2.2).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Ops;

use CourseCaptain\Course\CourseException;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Storage\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Actor `system:cli`. Exit code 0 = ok, 1 = error or a failing check.
 * Writing outbox commands need `--yes` (or the interactive confirmation)
 * and write audit entries; discarding needs `--reason`.
 *
 * `cache flush --user=<id>`: WP-CLI consumes `--user` as its global
 * parameter (current user); the command therefore takes the target user
 * from the current user when no own `user` option arrives.
 */
final class OpsCommand {

	/**
	 * Register the commands when WP-CLI is loaded.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( ! ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\WP_CLI' ) ) ) {
			return;
		}
		foreach ( array( 'status', 'cache flush', 'outbox status', 'outbox retry', 'outbox discard', 'integrations status', 'integrations providers', 'integrations enable', 'integrations disable', 'integrations test', 'integrations health', 'integrations failures', 'integrations retry', 'integrations discard', 'integrations pause', 'integrations resume', 'integrations reconcile', 'integrations replay', 'integrations flows', 'diagnostics', 'backup-check', 'audit verify', 'metrics' ) as $command ) {
			\WP_CLI::add_command(
				'course-captain ' . $command,
				static function ( array $args, array $assoc ) use ( $command ): void {
					self::invoke( $command, $args, $assoc );
				}
			);
		}
	}

	/**
	 * WP-CLI entry point.
	 *
	 * @param string                $command Sub-command.
	 * @param array<int, string>    $args    Positional arguments.
	 * @param array<string, string> $assoc   Options.
	 * @return void
	 */
	public static function invoke( string $command, array $args, array $assoc ): void {
		if ( 'cache flush' === $command && ! isset( $assoc['user'] ) && get_current_user_id() > 0 ) {
			$assoc['user'] = (string) get_current_user_id();
		}
		if ( in_array( $command, array( 'outbox retry', 'outbox discard' ), true ) && ! isset( $assoc['yes'] ) ) {
			\WP_CLI::confirm( 'outbox retry' === $command ? 'Retry all dead letters?' : 'Discard all dead letters?' );
			$assoc['yes'] = '';
		}
		if ( in_array( $command, array( 'integrations retry', 'integrations discard', 'integrations pause', 'integrations reconcile', 'integrations replay' ), true ) && ! isset( $assoc['yes'] ) ) {
			\WP_CLI::confirm( 'Run "' . $command . '" for connector ' . sanitize_key( (string) ( $args[0] ?? '' ) ) . '?' );
			$assoc['yes'] = '';
		}
		$out = self::execute( $command, $args, $assoc, Actor::cli() );
		foreach ( $out['lines'] as $line ) {
			\WP_CLI::line( $line );
		}
		\WP_CLI::halt( $out['exit'] );
	}

	/**
	 * Testable core.
	 *
	 * @param string                $command Sub-command.
	 * @param array<int, string>    $args    Positional arguments (connector ID for `integrations enable|disable|test`).
	 * @param array<string, string> $assoc   Options.
	 * @param Actor                 $actor   Actor.
	 * @return array{exit: int, lines: list<string>}
	 */
	public static function execute( string $command, array $args, array $assoc, Actor $actor ): array {
		$json = 'json' === ( $assoc['format'] ?? 'text' );
		try {
			switch ( $command ) {
				case 'status':
					$report = OpsStatus::report( $actor );
					$data   = array(
						'overall' => $report['overall'],
						'checks'  => $report['checks'],
					);
					$lines  = array( 'Overall: ' . $report['overall'] );
					foreach ( $report['checks'] as $check ) {
						$lines[] = sprintf( '%-5s %-4s %s%s', $check['id'], $check['status'], $check['label'], array() === $check['ids'] ? '' : ' [' . implode( ', ', $check['ids'] ) . ']' );
					}
					return self::out( 'fail' === $report['overall'] ? 1 : 0, $json, $data, $lines );
				case 'cache flush':
					$result = RepairService::current()->flush_cache( $actor, (int) ( $assoc['user'] ?? 0 ), (int) ( $assoc['course'] ?? 0 ) );
					return self::out( 0, $json, $result, array( 'Success: cache generation renewed (' . implode( ', ', $result['scope'] ) . ').' ) );
				case 'outbox status':
					$counts = OpsStatus::outbox_counts( Database::current() );
					$lines  = array();
					foreach ( $counts as $status => $count ) {
						$lines[] = $status . ': ' . $count;
					}
					return self::out( 0, $json, $counts, $lines );
				case 'outbox retry':
				case 'outbox discard':
					if ( ! isset( $assoc['yes'] ) ) {
						return self::out( 1, $json, array( 'error' => 'ccap_confirmation_required' ), array( 'Error: add --yes to confirm.' ) );
					}
					$service = RepairService::current();
					$result  = 'outbox retry' === $command ? $service->retry_deliveries( $actor ) : $service->discard_deliveries( $actor, (string) ( $assoc['reason'] ?? '' ) );
					return self::out( 0, $json, $result, array( 'Success: ' . $result['count'] . ' deliveries ' . ( 'outbox retry' === $command ? 'queued again.' : 'discarded.' ) ) );
				case 'integrations status':
					$records = IntegrationStatus::all( $actor, isset( $assoc['detected'] ) );
					$lines   = array();
					foreach ( $records as $record ) {
						$lines[] = sprintf( '%-18s %s/%s %s', $record['provider_id'], $record['state'], $record['state_reason'], (string) ( $record['partner']['version'] ?? $record['partner']['contract_version'] ?? '' ) );
					}
					return self::out( 0, $json, $records, $lines );
				case 'integrations providers':
					// R3-16 (E-587): the same provider records as the admin page and `GET /integrations`.
					$records = ProviderStatus::all( $actor, ! isset( $assoc['all'] ) );
					$lines   = array();
					foreach ( $records as $record ) {
						$event   = is_array( $record['last_accepted_event'] ) ? $record['last_accepted_event']['at'] . ' ' . $record['last_accepted_event']['event_type'] : '-';
						$error   = is_array( $record['last_error'] ) ? $record['last_error']['error_class'] . ' ' . (string) ( $record['last_error']['correlation_id'] ?? '-' ) : '-';
						$lines[] = sprintf( '%-18s %s/%s contract=%s range=%s last_event=%s last_error=%s', $record['provider_id'], $record['state'], $record['state_reason'], $record['contract']['course'], (string) ( $record['contract']['connector_range'] ?? $record['contract']['required'] ?? '-' ), $event, $error );
					}
					return self::out( 0, $json, $records, $lines );
				case 'integrations enable':
				case 'integrations disable':
				case 'integrations test':
					// R3-01: operator opt-in/opt-out and connection test of a registered connector.
					$id       = (string) ( $args[0] ?? '' );
					$registry = \CourseCaptain\Connector\ConnectorRegistry::instance();
					if ( 'integrations enable' === $command ) {
						$tags   = '' === (string) ( $assoc['privacy-tags'] ?? '' ) ? array() : array_map( 'trim', explode( ',', (string) $assoc['privacy-tags'] ) );
						$record = $registry->enable( $actor, $id, $tags );
						return self::out( 0, $json, $record, array( 'Success: ' . $id . ' enabled (' . $record['state'] . '/' . $record['state_reason'] . ').' ) );
					}
					if ( 'integrations disable' === $command ) {
						$registry->disable( $actor, $id, (string) ( $assoc['reason'] ?? '' ) );
						return self::out( 0, $json, array( 'connector' => $id ), array( 'Success: ' . $id . ' disabled; existing access stays in place.' ) );
					}
					$test = $registry->test( $actor, $id );
					return self::out( $test['ok'] ? 0 : 1, $json, $test, array( $test['ok'] ? 'Success: connection test passed.' : 'Error: connection test failed (' . (string) $test['error_class'] . ').' ) );
				case 'integrations flows':
					// R3-17 (E-259, E-644): list, accept or withdraw flow takeovers of a connector.
					$id   = sanitize_key( (string) ( $args[0] ?? '' ) );
					$note = '';
					if ( isset( $assoc['accept'] ) ) {
						$note = 'Success: ' . \CourseCaptain\Connector\FlowOwnership::accept( $actor, $id, (string) $assoc['accept'] )['code'] . '.';
					} elseif ( isset( $assoc['withdraw'] ) ) {
						$note = 'Success: ' . \CourseCaptain\Connector\FlowOwnership::withdraw( $actor, $id, (string) $assoc['withdraw'] )['code'] . '.';
					} else {
						\CourseCaptain\Connector\ConnectorRegistry::assert_cap( $actor, \CourseCaptain\Connector\ConnectorRegistry::VIEW_CAP );
					}
					$claims = \CourseCaptain\Connector\FlowOwnership::claims( \CourseCaptain\Connector\ConnectorRegistry::instance(), $id );
					$lines  = '' === $note ? array() : array( $note );
					foreach ( $claims as $claim ) {
						$lines[] = sprintf( '%-24s %-9s %-10s %s%s', $claim['flow'], $claim['state'], $claim['effective'] ? 'connector' : 'course', $claim['reason'], null === $claim['since'] ? '' : ' since ' . $claim['since'] . ' by ' . $claim['by_role'] );
					}
					if ( array() === $claims ) {
						$lines[] = 'No flow takeover declared or accepted for ' . $id . '.';
					}
					return self::out( 0, $json, $claims, $lines );
				case 'integrations health':
				case 'integrations failures':
				case 'integrations retry':
				case 'integrations discard':
				case 'integrations pause':
				case 'integrations resume':
				case 'integrations reconcile':
				case 'integrations replay':
					// R3-10/R3-12: connector health and recovery (metadata only, audited actions).
					return self::recovery( $command, sanitize_key( (string) ( $args[0] ?? '' ) ), $assoc, $actor, $json );
				case 'backup-check':
					// Read only (R0-16 §1.4): exit 1 on fail, 2 on warn; `--full` hashes every file.
					$report = RestoreCheck::run( isset( $assoc['full'] ) );
					$lines  = array( 'Overall: ' . $report['status'] );
					foreach ( $report['checks'] as $check ) {
						$lines[] = sprintf( '%-12s %-4s %s', $check['id'], $check['status'], $check['message'] );
						foreach ( $check['items'] as $item ) {
							$lines[] = '  - ' . $item;
						}
					}
					return self::out(
						array(
							'ok'   => 0,
							'warn' => 2,
						)[ $report['status'] ] ?? 1,
						$json,
						$report,
						$lines
					);
				case 'metrics':
					// SEAM-109 (E-840…E-845): read only; exit 2 when a metric is above its threshold.
					$report = Metrics::report( $actor );
					$lines  = array( 'Overall: ' . $report['overall'] . ' (window ' . $report['window_days'] . ' days, ' . $report['generated_at'] . ')' );
					foreach ( $report['metrics'] as $metric ) {
						$lines[] = sprintf( '%-5s %-4s %s [threshold: %s; %s]%s', $metric['id'], $metric['status'], $metric['label'], $metric['threshold'], $metric['basis'], array() === $metric['ids'] ? '' : ' [' . implode( ', ', $metric['ids'] ) . ']' );
					}
					return self::out( 'warn' === $report['overall'] ? 2 : 0, $json, $report, $lines );
				case 'audit verify':
					// D12/RT-23: read only; exit 1 when a chain epoch is broken or a user ID is left.
					$report = \CourseCaptain\Event\AuditChain::verify( Database::current() );
					$lines  = array( 'Audit chain: ' . ( $report['ok'] ? 'ok' : 'BROKEN' ) . ' (' . $report['rows'] . ' entries, ' . $report['mappings'] . ' pseudonyms)' );
					foreach ( $report['epochs'] as $epoch => $stats ) {
						$lines[] = sprintf( 'epoch %d: %d entries, %s', $epoch, $stats['rows'], $stats['ok'] ? 'ok' : 'broken at ID ' . $stats['broken_at'] );
					}
					$lines[] = sprintf( 'legacy (not yet re-sealed): %d entries, %d mismatches, %d pseudonymised by erasure', $report['legacy']['rows'], $report['legacy']['mismatches'], $report['legacy']['erased'] );
					$lines[] = 'user IDs left in pseudonymised entries: ' . $report['personal_refs'];
					return self::out( $report['ok'] ? 0 : 1, $json, $report, $lines );
				case 'diagnostics':
					// SUITE-109 (R0-34 §5): `--integration=<id>` limits the package to one integration.
					$package = isset( $assoc['integration'] ) ? Diagnostics::current()->export_integration( $actor, sanitize_key( (string) $assoc['integration'] ) ) : Diagnostics::current()->export( $actor );
					if ( isset( $assoc['output'] ) && '' !== $assoc['output'] ) {
						Diagnostics::write_file( (string) $assoc['output'], $package['body'] );
						return array(
							'exit'  => 0,
							'lines' => array( 'Success: written ' . $package['bytes'] . ' bytes, sha256 ' . $package['sha256'] . '.' ),
						);
					}
					return array(
						'exit'  => 0,
						'lines' => array( $package['body'] ),
					);
			}
		} catch ( CourseException $e ) {
			return self::out( 1, $json, array( 'error' => $e->error_code ), array( 'Error: ' . $e->error_code . ' ' . $e->getMessage() ) );
		}
		return self::out( 1, $json, array( 'error' => 'ccap_not_found' ), array( 'Error: unknown command.' ) );
	}

	/**
	 * `integrations health|failures|retry|discard|pause|resume|reconcile|replay <id>` (R3-10, R3-12).
	 *
	 * @param string                $command Sub-command.
	 * @param string                $id      Connector ID.
	 * @param array<string, string> $assoc   Options.
	 * @param Actor                 $actor   Actor.
	 * @param bool                  $json    JSON format.
	 * @return array{exit: int, lines: list<string>}
	 * @throws CourseException From the recovery service.
	 */
	private static function recovery( string $command, string $id, array $assoc, Actor $actor, bool $json ): array {
		$service  = ConnectorRecovery::current();
		$delivery = isset( $assoc['delivery'] ) && '' !== (string) $assoc['delivery'] ? absint( $assoc['delivery'] ) : null;
		$key      = (string) ( $assoc['request-key'] ?? '' );
		if ( in_array( $command, array( 'integrations retry', 'integrations discard', 'integrations pause', 'integrations reconcile', 'integrations replay' ), true ) && ! isset( $assoc['yes'] ) ) {
			return self::out( 1, $json, array( 'error' => 'ccap_confirmation_required' ), array( 'Error: add --yes to confirm.' ) );
		}
		switch ( $command ) {
			case 'integrations health':
				$health = $service->health( $actor, $id );
				$m      = is_array( $health['metrics'] ) ? $health['metrics'] : array();
				$lines  = array(
					sprintf( 'State: %s/%s since %s%s', $health['state'], $health['state_reason'], (string) $health['state_since'], $health['halted'] ? ' (delivery stopped)' : '' ),
					'Paused: ' . ( is_array( $health['paused'] ) ? 'since ' . $health['paused']['since'] . ' by ' . $health['paused']['by_role'] : 'no' ),
					'Last success: ' . ( $health['last_success_at'] ?? 'none' ),
					sprintf( 'Failures in a row: %d/%d, failed tests in a row: %d/%d', $health['streak'], $health['thresholds']['consecutive_failures'], $health['test_streak'], $health['thresholds']['failed_tests'] ),
					sprintf( 'Failed events: %d (new in window: %d/%d), waiting: %d, retry wait: %d', (int) ( $m['dead_letters'] ?? 0 ), (int) ( $m['fresh_dead_letters'] ?? 0 ), $health['thresholds']['dead_letters_per_hour'], (int) ( $m['pending'] ?? 0 ), (int) ( $m['retry_wait'] ?? 0 ) ),
				);
				// SEAM-105: the same plain-language help as the admin page.
				if ( is_array( $health['last_failure'] ) && ! empty( $health['last_failure']['error_class'] ) ) {
					$help    = IntegrationHelp::error( (string) $health['last_failure']['error_class'] );
					$lines[] = sprintf( 'Last error: %s (%s) at %s, correlation %s, retry: %s', $help['label'], $help['class'], (string) ( $health['last_failure']['at'] ?? '-' ), (string) ( $health['last_failure']['correlation_id'] ?? '-' ), $help['retry'] );
					$lines[] = 'What to do: ' . $help['next_step'];
				}
				$next = IntegrationHelp::next_step( (string) $health['state'], (string) $health['state_reason'] );
				if ( null !== $next ) {
					$lines[] = 'Next step: ' . $next;
				}
				return self::out( 0, $json, $health, $lines );
			case 'integrations failures':
				$list  = $service->failures( $actor, $id, max( 1, absint( $assoc['page'] ?? 1 ) ) );
				$lines = array( sprintf( 'Failed events: %d (page %d of %d)', $list['total'], $list['page'], $list['pages'] ) );
				foreach ( $list['items'] as $item ) {
					$lines[] = sprintf( '#%d %s %s %s attempts=%d manual=%d last=%s correlation=%s person=%s', $item['delivery_id'], $item['event_type'], $item['status'], $item['error_class'], $item['attempts'], $item['manual_retries'], (string) $item['last_attempt_at'], (string) ( $item['correlation_id'] ?? '-' ), $item['has_person'] ? 'yes' : 'no' );
				}
				return self::out( 0, $json, $list, $lines );
			case 'integrations retry':
				$result = $service->retry( $actor, $id, $delivery, $key );
				return self::out( 0, $json, $result, array( 'Success: ' . $result['count'] . ' events queued again' . ( $result['skipped'] > 0 ? '; ' . $result['skipped'] . ' reached the manual retry limit.' : '.' ) ) );
			case 'integrations discard':
				$result = $service->discard( $actor, $id, $delivery, (string) ( $assoc['reason'] ?? '' ), $key );
				return self::out( 0, $json, $result, array( 'Success: ' . $result['count'] . ' events discarded.' ) );
			case 'integrations pause':
				$result = $service->pause( $actor, $id, (string) ( $assoc['reason'] ?? '' ), $key );
				return self::out( 0, $json, $result, array( 'updated' === $result['code'] ? 'Success: delivery to ' . $id . ' paused.' : 'Success: already paused.' ) );
			case 'integrations resume':
				$result = $service->resume( $actor, $id, $key );
				return self::out( 0, $json, $result, array( 'updated' === $result['code'] ? 'Success: delivery to ' . $id . ' resumed.' : 'Success: not paused.' ) );
			case 'integrations replay':
				// R3-12 (IA-03, E-584): same event IDs; delivered ones only with --include-delivered.
				$types  = '' === (string) ( $assoc['types'] ?? '' ) ? array() : array_map( 'trim', explode( ',', (string) $assoc['types'] ) );
				$result = $service->replay( $actor, $id, (string) ( $assoc['since'] ?? '' ), $types, isset( $assoc['include-delivered'] ), (string) ( $assoc['reason'] ?? '' ), absint( $assoc['after'] ?? 0 ), $key );
				$lines  = array( sprintf( 'Success: %d events checked from %s%s, %d new deliveries, %d sent again, %d skipped without privacy release, %d unchanged (correlation %s).', $result['scanned'], $result['since'], $result['clamped'] ? ' (limited to the retention)' : '', $result['created'], $result['reset'], $result['privacy_skipped'], $result['unchanged'], $result['correlation_id'] ) );
				if ( null !== $result['next'] ) {
					$lines[] = 'More events remain: run again with --after=' . $result['next'] . '.';
				}
				return self::out( 0, $json, $result, $lines );
			default:
				$result = $service->reconcile( $actor, $id, (string) ( $assoc['reference'] ?? '' ), absint( $assoc['after'] ?? 0 ), $key );
				$lines  = array( sprintf( 'Success: %d checked, %d created, %d changed, %d stale, %d unchanged, %d errors (correlation %s).', $result['checked'], $result['created'], $result['changed'], $result['stale'], $result['no_change'], $result['errors'], $result['correlation_id'] ) );
				if ( null !== $result['next'] ) {
					$lines[] = 'More references remain: run again with --after=' . $result['next'] . '.';
				}
				return self::out( $result['errors'] > 0 ? 1 : 0, $json, $result, $lines );
		}
	}

	/**
	 * Output as text lines or one JSON line.
	 *
	 * @param int   $code  Exit code.
	 * @param bool  $json  JSON format.
	 * @param mixed $data  Data for JSON.
	 * @param array $lines Text lines.
	 * @phpstan-param list<string> $lines
	 * @return array{exit: int, lines: list<string>}
	 */
	private static function out( int $code, bool $json, $data, array $lines ): array {
		return array(
			'exit'  => $code,
			'lines' => $json ? array( (string) wp_json_encode( $data ) ) : $lines,
		);
	}
}
