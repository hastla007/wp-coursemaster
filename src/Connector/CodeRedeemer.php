<?php
/**
 * Connector with the capability `code_redeemer` (R0-19 §5.7, R-52, R3-04).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Connector;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Redeems an access code that a learner enters in Course Captain
 * (`POST /me/codes/redeem`, R0-19 R-52; E-279: course vouchers are redeemed
 * only through Course Captain). The core owns the entry point (login,
 * nonce, `Idempotency-Key`, fail-closed rate limit `code_redeem`, error
 * envelope); the connector owns the partner protocol and writes grants
 * only through its own {@see ConnectorClient} and grant source, so a
 * code redeemer is always a {@see GrantSourceConnector} as well.
 *
 * The core calls a redeemer only when it is compatible and enabled by the
 * operator (E-433). The call is isolated: an exception becomes
 * `ccap_temporarily_unavailable` (E-500).
 *
 * @api
 * @since 0.1.0
 */
interface CodeRedeemer extends GrantSourceConnector {

	/**
	 * Redeem a code for a learner.
	 *
	 * `$context` keys (all optional): `course_id` (int) and `course_uid`
	 * (string) of the course the learner wants to unlock, `correlation_id`
	 * (UUID of the request).
	 *
	 * Success: `{status: redeemed|pending, code: created|duplicate,
	 * source_reference: string}`; `source_reference` is the reference of the
	 * grants of the redeemer's own grant source. Failure: `WP_Error` with a
	 * code of R0-19 §3.2/§3.4 (`ccap_code_*`, `ccap_rate_limited`,
	 * `ccap_temporarily_unavailable`, `ccap_partner_error` …) and
	 * `data.status`, optional `data.reason`, `data.retry_after`,
	 * `data.partner_code`.
	 *
	 * @param int                  $user_id Learner (logged in).
	 * @param string               $code    Code as entered (≤ 300 characters).
	 * @param array<string, mixed> $context Context.
	 * @return array<string, mixed>|WP_Error
	 */
	public function redeem_code( int $user_id, string $code, array $context );
}
