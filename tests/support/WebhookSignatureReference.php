<?php
/**
 * Reference signer/verifier for the webhook signature contract (test only; R3-12, E-583).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Support;

/**
 * Implements `docs/api/webhook-signature.v1.json` so the vectors are proven
 * executable. Not shipped: the transport belongs to a Pro connector.
 */
final class WebhookSignatureReference {

	public const TOLERANCE = 300;

	/**
	 * Signature header for a body, one `v1` per secret.
	 *
	 * @param string[] $secrets   Active secrets (rotation: two).
	 * @phpstan-param list<string> $secrets
	 * @param int      $timestamp Unix seconds.
	 * @param string   $body      Raw body.
	 * @return string
	 */
	public static function sign( array $secrets, int $timestamp, string $body ): string {
		$parts = array( 't=' . $timestamp );
		foreach ( $secrets as $secret ) {
			$parts[] = 'v1=' . hash_hmac( 'sha256', $timestamp . '.' . $body, $secret );
		}
		return implode( ',', $parts );
	}

	/**
	 * Verify a header: `valid`, `bad_format`, `signature_mismatch` or `timestamp_out_of_tolerance`.
	 *
	 * @param string   $header  Header value.
	 * @param string   $body    Raw body.
	 * @param string[] $secrets Valid secrets of the receiver.
	 * @phpstan-param list<string> $secrets
	 * @param int      $now     Receiver clock.
	 * @return string
	 */
	public static function verify( string $header, string $body, array $secrets, int $now ): string {
		$timestamp  = null;
		$signatures = array();
		foreach ( explode( ',', $header ) as $part ) {
			$pair = explode( '=', trim( $part ), 2 );
			if ( 2 !== count( $pair ) ) {
				return 'bad_format';
			}
			if ( 't' === $pair[0] && 1 === preg_match( '/^\d{1,12}$/', $pair[1] ) ) {
				$timestamp = (int) $pair[1];
			} elseif ( 'v1' === $pair[0] ) {
				if ( 1 !== preg_match( '/^[0-9a-f]{64}$/', $pair[1] ) ) {
					return 'bad_format';
				}
				$signatures[] = $pair[1];
			}
		}
		if ( null === $timestamp || array() === $signatures ) {
			return 'bad_format';
		}
		if ( abs( $now - $timestamp ) > self::TOLERANCE ) {
			return 'timestamp_out_of_tolerance';
		}
		foreach ( $secrets as $secret ) {
			$expected = hash_hmac( 'sha256', $timestamp . '.' . $body, $secret );
			foreach ( $signatures as $given ) {
				if ( hash_equals( $expected, $given ) ) {
					return 'valid';
				}
			}
		}
		return 'signature_mismatch';
	}
}
