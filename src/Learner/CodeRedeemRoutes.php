<?php
/**
 * R-52 `POST /me/codes/redeem`: the single learner entry point for access
 * codes (R0-19 §2.3 R-52, §3.4; R0-40 §3; E-279, E-46; R3-04).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Learner;

use CourseCaptain\Connector\CodeRedeemer;
use CourseCaptain\Connector\ConnectorRegistry;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Course\ObjectIdentity;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Security\ClientIp;
use CourseCaptain\Storage\Database;
use CourseCaptain\Storage\RateLimiter;
use Throwable;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Neutral core part of the code redemption (E-430 pattern, E-500): the
 * route exists only while a connector with the capability `code_redeemer`
 * is registered, and answers `404 ccap_feature_unavailable` while none is
 * compatible and enabled. The core checks login (cookie + nonce), the
 * mandatory `Idempotency-Key` (UUID, `ccap_request_idempotency`, 7 days),
 * the fail-closed rate limit `code_redeem` (10 per account, 30 per IP and
 * hour; a broken counter store blocks with `503 ccap_temporarily_unavailable`
 * `reason: limiter_unavailable`, E-46) and maps the redeemer's result to
 * `{status: redeemed|pending, code: created|duplicate, grant_uids[],
 * course_uid}`. The code itself is never stored, only hashed for the
 * idempotency check. Partner protocol, saga and grants belong to the
 * redeemer (Pro, E-53).
 *
 * Only `redeemed` answers are stored for the idempotency key; a rejected or
 * still `pending` redemption releases the key, so the client repeats with
 * the same key (the redeemer is idempotent per learner, code and target).
 */
final class CodeRedeemRoutes {

	public const ROUTE    = '/me/codes/redeem';
	public const BUCKET   = 'code_redeem';
	public const PER_USER = 10;
	public const PER_IP   = 30;

	private const SCOPE = 'code_redeem';
	private const DAYS  = 7;
	private const UUID  = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

	/**
	 * Register R-52 when a code redeemer is registered.
	 *
	 * @return void
	 */
	public static function routes(): void {
		if ( array() === self::redeemers( false ) ) {
			return;
		}
		register_rest_route(
			LearnerRoutes::NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => static function ( \WP_REST_Request $request ) {
					try {
						$result   = self::redeem( Actor::user( get_current_user_id() ), (string) $request->get_param( 'code' ), self::optional( $request->get_param( 'course_uid' ) ), self::idempotency_key( $request ) );
						$response = new \WP_REST_Response( $result );
						$response->header( 'Cache-Control', 'private, no-store' );
						return $response;
					} catch ( CourseException $e ) {
						return new WP_Error( $e->error_code, $e->getMessage(), array( 'status' => $e->status ) + $e->data );
					}
				},
				'permission_callback' => array( LearnerRoutes::class, 'logged_in' ),
				'args'                => array(
					'code'       => array(
						'type'      => 'string',
						'required'  => true,
						'minLength' => 1,
						'maxLength' => 300,
					),
					'course_uid' => array(
						'type'    => 'string',
						'pattern' => '^[0-9a-f-]{36}$',
					),
				),
			)
		);
	}

	/**
	 * Redeem a code for the current learner.
	 *
	 * @param Actor       $actor      Learner.
	 * @param string      $code       Code as entered.
	 * @param string|null $course_uid Course the learner wants to unlock.
	 * @param string      $key        Idempotency key (UUID).
	 * @return array{status: string, code: string, grant_uids: list<string>, course_uid: string|null}
	 * @throws CourseException `ccap_auth_required` 401, `ccap_idempotency_key_required` 428, `ccap_feature_unavailable` 404, `ccap_not_found` 404, `ccap_rate_limited` 429, `ccap_temporarily_unavailable` 503, `ccap_code_*` and other redeemer errors.
	 */
	public static function redeem( Actor $actor, string $code, ?string $course_uid, string $key ): array {
		if ( $actor->user_id <= 0 ) {
			throw new CourseException( 'ccap_auth_required', 'Please log in.', 401 );
		}
		if ( 1 !== preg_match( self::UUID, $key ) ) {
			throw new CourseException( 'ccap_idempotency_key_required', 'Idempotency key required.', 428 );
		}
		$code = trim( $code );
		if ( '' === $code || strlen( $code ) > 300 ) {
			throw new CourseException( 'ccap_code_invalid', 'Invalid code.', 422, array( 'reason' => 'invalid_request' ) );
		}
		$registry = ConnectorRegistry::instance();
		$enabled  = self::redeemers( true );
		$id       = $enabled[0] ?? '';
		$redeemer = $registry->get( $id );
		if ( ! $redeemer instanceof CodeRedeemer ) {
			throw new CourseException( 'ccap_feature_unavailable', 'Code redemption is not available.', 404 );
		}
		$db        = Database::current();
		$course_id = 0;
		if ( null !== $course_uid ) {
			$course_id = (int) ( new ObjectIdentity( $db ) )->post_id_of( 'course', $course_uid );
			if ( $course_id <= 0 || 'publish' !== get_post_status( $course_id ) ) {
				throw new CourseException( 'ccap_not_found', 'Unknown course.', 404 );
			}
		}
		$done = self::claim( $actor, $key, hash( 'sha256', $code . "\n" . (string) $course_uid ) );
		if ( null !== $done ) {
			return $done;
		}
		try {
			self::rate_limit( $actor );
			$context   = array(
				'course_id'      => $course_id,
				'course_uid'     => $course_uid,
				'correlation_id' => wp_generate_uuid4(),
			);
			$outcome   = $registry->guard( $id, 'redeem_code', static fn() => $redeemer->redeem_code( $actor->user_id, $code, $context ), null );
			$reference = is_array( $outcome ) && is_string( $outcome['source_reference'] ?? null ) ? $outcome['source_reference'] : '';
			if ( $outcome instanceof WP_Error ) {
				$data  = (array) $outcome->get_error_data();
				$extra = array_intersect_key( $data, array_flip( array( 'reason', 'retry_after', 'partner_code', 'bucket' ) ) );
				$code_ = 1 === preg_match( '/^ccap_[a-z_]{1,60}$/', (string) $outcome->get_error_code() ) ? (string) $outcome->get_error_code() : 'ccap_partner_error';
				throw new CourseException( $code_, 'Code not redeemed.', (int) ( $data['status'] ?? 502 ), $extra );
			}
			if ( ! is_array( $outcome ) || '' === $reference || ! in_array( $outcome['status'] ?? null, array( 'redeemed', 'pending' ), true ) ) {
				throw new CourseException(
					'ccap_temporarily_unavailable',
					'Code redemption failed.',
					503,
					array(
						'reason'      => 'partner_unavailable',
						'retry_after' => 30,
					)
				);
			}
			$type     = (string) $registry->guard( $id, 'source_type', static fn(): string => $redeemer->grant_source_adapter()->source_type(), '' );
			$grants   = $db->rows( $db->prepare( 'SELECT uid, course_id FROM `' . $db->table( 'ccap_grant' ) . '` WHERE source_type = %s AND source_id = %s AND user_id = %d ORDER BY source_line, id', $type, $reference, $actor->user_id ) );
			$identity = new ObjectIdentity( $db );
			$response = array(
				'status'     => (string) $outcome['status'],
				'code'       => 'duplicate' === ( $outcome['code'] ?? '' ) ? 'duplicate' : 'created',
				'grant_uids' => array_values( array_map( static fn( array $g ): string => (string) $g['uid'], $grants ) ),
				'course_uid' => null !== $course_uid ? $course_uid : ( array() === $grants ? null : $identity->uid_of( 'course', (int) $grants[0]['course_id'] ) ),
			);
		} catch ( CourseException $e ) {
			self::release( $actor, $key );
			throw $e;
		}
		if ( 'redeemed' === $response['status'] ) {
			self::complete( $actor, $key, $response );
		} else {
			self::release( $actor, $key );
		}
		return $response;
	}

	/**
	 * IDs of registered code redeemers (registration order).
	 *
	 * @param bool $enabled Only compatible and operator-enabled ones.
	 * @return list<string>
	 */
	public static function redeemers( bool $enabled ): array {
		$registry = ConnectorRegistry::instance();
		$out      = array();
		foreach ( $registry->all() as $id => $connector ) {
			if ( ! $connector instanceof CodeRedeemer || ! in_array( 'code_redeemer', $registry->handshake( $id )['capabilities'], true ) ) {
				continue;
			}
			if ( ! $enabled || $registry->exchange_allowed( $id ) ) {
				$out[] = (string) $id;
			}
		}
		return $out;
	}

	/**
	 * Rate limit `code_redeem` per account and IP, fail-closed (E-46).
	 *
	 * @param Actor $actor Learner.
	 * @return void
	 * @throws CourseException `ccap_rate_limited` 429 or `ccap_temporarily_unavailable` 503 (`limiter_unavailable`).
	 */
	private static function rate_limit( Actor $actor ): void {
		$db      = Database::current();
		$limited = null;
		try {
			RateLimiter::hit( $db, self::BUCKET, $actor->user_id, HOUR_IN_SECONDS, self::PER_USER, time() );
			RateLimiter::hit( $db, self::BUCKET . '_ip', (int) sprintf( '%u', crc32( ClientIp::rate_key() ) ), HOUR_IN_SECONDS, self::PER_IP, time() );
			return;
		} catch ( CourseException $e ) {
			$limited = 'ccap_rate_limited' === $e->error_code ? $e->data : null;
		} catch ( Throwable $e ) {
			unset( $e );
		}
		if ( null !== $limited ) {
			throw new CourseException( 'ccap_rate_limited', 'Rate limit reached.', 429, array( 'bucket' => self::BUCKET ) + $limited ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: machine details for the entry point.
		}
		throw new CourseException(
			'ccap_temporarily_unavailable',
			'Rate limit store unavailable.',
			503,
			array(
				'reason'      => 'limiter_unavailable',
				'retry_after' => 30,
			)
		);
	}

	/**
	 * Claim the idempotency key: null for a new request, the stored response for a repeat.
	 *
	 * @param Actor  $actor Learner.
	 * @param string $key   Key.
	 * @param string $hash  Request hash.
	 * @return array{status: string, code: string, grant_uids: list<string>, course_uid: string|null}|null
	 * @throws CourseException `ccap_idempotency_conflict`, `ccap_request_in_progress`.
	 */
	private static function claim( Actor $actor, string $key, string $hash ): ?array {
		$db    = Database::current();
		$table = $db->table( 'ccap_request_idempotency' );
		$db->execute( $db->prepare( "DELETE FROM `{$table}` WHERE user_id = %d AND scope = %s AND idem_key = %s AND status_code = 0 AND created_at < %s", $actor->user_id, self::SCOPE, $key, $db->now( -300 ) ) );
		$inserted = $db->execute( $db->prepare( "INSERT IGNORE INTO `{$table}` (user_id, scope, idem_key, request_hash, status_code, created_at, expires_at) VALUES (%d, %s, %s, %s, 0, %s, %s)", $actor->user_id, self::SCOPE, $key, $hash, $db->now(), $db->now( self::DAYS * DAY_IN_SECONDS ) ) );
		if ( 1 === $inserted ) {
			return null;
		}
		$row = (array) $db->row( $db->prepare( "SELECT request_hash, status_code, response FROM `{$table}` WHERE user_id = %d AND scope = %s AND idem_key = %s", $actor->user_id, self::SCOPE, $key ) );
		if ( ! hash_equals( (string) ( $row['request_hash'] ?? '' ), $hash ) ) {
			throw new CourseException( 'ccap_idempotency_conflict', 'The request key was used for another request.', 409 );
		}
		$response = json_decode( (string) ( $row['response'] ?? '' ), true );
		if ( 200 !== (int) ( $row['status_code'] ?? 0 ) || ! is_array( $response ) ) {
			throw new CourseException( 'ccap_request_in_progress', 'The request is still in progress.', 409, array( 'retry_after' => 2 ) );
		}
		return array(
			'status'     => (string) ( $response['status'] ?? 'redeemed' ),
			'code'       => 'duplicate',
			'grant_uids' => array_values( array_map( 'strval', (array) ( $response['grant_uids'] ?? array() ) ) ),
			'course_uid' => isset( $response['course_uid'] ) ? (string) $response['course_uid'] : null,
		);
	}

	/**
	 * Store the response of a key.
	 *
	 * @param Actor                $actor    Learner.
	 * @param string               $key      Key.
	 * @param array<string, mixed> $response Response.
	 * @return void
	 */
	private static function complete( Actor $actor, string $key, array $response ): void {
		$db = Database::current();
		$db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_request_idempotency' ) . '` SET status_code = 200, response = %s, resource = %s WHERE user_id = %d AND scope = %s AND idem_key = %s', (string) wp_json_encode( $response ), 'code_redeem', $actor->user_id, self::SCOPE, $key ) );
	}

	/**
	 * Release a key (rejected or still pending request; the client may repeat with it).
	 *
	 * @param Actor  $actor Learner.
	 * @param string $key   Key.
	 * @return void
	 */
	private static function release( Actor $actor, string $key ): void {
		$db = Database::current();
		$db->execute( $db->prepare( 'DELETE FROM `' . $db->table( 'ccap_request_idempotency' ) . '` WHERE user_id = %d AND scope = %s AND idem_key = %s AND status_code = 0', $actor->user_id, self::SCOPE, $key ) );
	}

	/**
	 * Idempotency key from the header `Idempotency-Key` or the parameter.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return string
	 */
	private static function idempotency_key( \WP_REST_Request $request ): string {
		$header = trim( (string) $request->get_header( 'idempotency_key' ) );
		return '' !== $header ? $header : (string) $request->get_param( 'idempotency_key' );
	}

	/**
	 * Optional string parameter.
	 *
	 * @param mixed $value Value.
	 * @return string|null
	 */
	private static function optional( $value ): ?string {
		return is_string( $value ) && '' !== $value ? $value : null;
	}
}
