<?php
/**
 * Test-only code redeemer for the core entry point R-52 (E-500, E-501).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Support;

use CourseCaptain\Access\FakeSource;
use CourseCaptain\Access\GrantSourceAdapter;
use CourseCaptain\Access\SourceStatusMapper;
use CourseCaptain\Connector\CodeRedeemer;
use CourseCaptain\Connector\ConnectorClient;
use CourseCaptain\Connector\PartnerDetection;
use RuntimeException;
use WP_Error;

/**
 * Neutral redeemer with the capabilities `grant_source` + `code_redeemer`
 * (source type `fake`). Codes are configured in `$codes`:
 * - `grant`   → grants the course of the context (or `$default_course`)
 *   through its own {@see ConnectorClient} and answers `redeemed`;
 * - `pending` → answers `pending` without a grant;
 * - `throw`   → throws (isolated by the core);
 * - `broken`  → answers garbage;
 * - a {@see WP_Error} → returned as is.
 * Unknown codes answer `422 ccap_code_invalid` (`reason: unknown`). Every
 * call is recorded in `$calls`.
 */
final class FakeCodeRedeemer implements CodeRedeemer {

	/**
	 * Source objects (unused by redemption, required by the contract).
	 *
	 * @var FakeSource
	 */
	public FakeSource $source;

	/**
	 * Client returned by the registry.
	 *
	 * @var ConnectorClient|null
	 */
	public ?ConnectorClient $client = null;

	/**
	 * Configured codes.
	 *
	 * @var array<string, string|WP_Error>
	 */
	public array $codes = array();

	/**
	 * Recorded calls: `{user_id, code, context}`.
	 *
	 * @var list<array<string, mixed>>
	 */
	public array $calls = array();

	/**
	 * Course granted when the context names none.
	 *
	 * @var int
	 */
	public int $default_course = 0;

	/**
	 * Per-instance salt of the command keys (the inbox outlives a test).
	 *
	 * @var string
	 */
	private string $salt;

	/**
	 * Constructor.
	 *
	 * @param string   $id           ID.
	 * @param string[] $capabilities Capabilities.
	 */
	public function __construct(
		public string $id = 'fake-codes',
		public array $capabilities = array( 'grant_source', 'code_redeemer' ),
	) {
		$this->source = new FakeSource();
		$this->salt   = bin2hex( random_bytes( 4 ) );
	}

	/**
	 * ID.
	 *
	 * @return string
	 */
	public function id(): string {
		return $this->id;
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label(): string {
		return 'Fake Codes';
	}

	/**
	 * Version.
	 *
	 * @return string
	 */
	public function version(): string {
		return '1.0.0';
	}

	/**
	 * Contract range.
	 *
	 * @return string
	 */
	public function contract_range(): string {
		return '>=0.1 <2.0';
	}

	/**
	 * Partner detection.
	 *
	 * @return PartnerDetection
	 */
	public function detect_partner(): PartnerDetection {
		return PartnerDetection::active( '1.0.0' );
	}

	/**
	 * Capabilities.
	 *
	 * @return list<string>
	 */
	public function capabilities(): array {
		return array_values( $this->capabilities );
	}

	/**
	 * Health check.
	 *
	 * @return array<string, mixed>
	 */
	public function health_check(): array {
		return array( 'ok' => true );
	}

	/**
	 * Adapter.
	 *
	 * @return GrantSourceAdapter
	 */
	public function grant_source_adapter(): GrantSourceAdapter {
		return $this->source;
	}

	/**
	 * Mapper.
	 *
	 * @return SourceStatusMapper
	 */
	public function source_status_mapper(): SourceStatusMapper {
		return $this->source;
	}

	/**
	 * Redeem a code.
	 *
	 * @param int                  $user_id Learner.
	 * @param string               $code    Code.
	 * @param array<string, mixed> $context Context.
	 * @return array<string, mixed>|WP_Error
	 * @throws RuntimeException For codes configured as `throw`.
	 */
	public function redeem_code( int $user_id, string $code, array $context ) {
		$this->calls[] = array(
			'user_id' => $user_id,
			'code'    => $code,
			'context' => $context,
		);
		$answer        = $this->codes[ $code ] ?? null;
		if ( $answer instanceof WP_Error ) {
			return $answer;
		}
		$reference = 'code:' . strtolower( $code ) . ':' . $user_id;
		switch ( $answer ) {
			case 'grant':
				$result = $this->client?->command(
					array(
						'command'         => 'grant.create',
						'schema_version'  => '1.0',
						'idempotency_key' => 'redeem-' . md5( $this->salt . '|' . $user_id . '|' . $code ),
						'payload'         => array(
							'source_type'      => 'fake',
							'source_reference' => $reference,
							'user_id'          => $user_id,
							'course_id'        => (int) ( $context['course_id'] ?? 0 ) > 0 ? (int) $context['course_id'] : $this->default_course,
						),
					)
				);
				if ( ! is_array( $result ) ) {
					return $result instanceof WP_Error ? $result : new WP_Error( 'ccap_partner_error', 'no client', array( 'status' => 502 ) );
				}
				return array(
					'status'           => 'redeemed',
					'code'             => 'duplicate' === ( $result['code'] ?? '' ) ? 'duplicate' : 'created',
					'source_reference' => $reference,
				);
			case 'pending':
				return array(
					'status'           => 'pending',
					'code'             => 'created',
					'source_reference' => $reference,
				);
			case 'throw':
				throw new RuntimeException( esc_html( 'partner down for ' . $code ) );
			case 'broken':
				return array( 'status' => 'whatever' );
		}
		return new WP_Error(
			'ccap_code_invalid',
			'unknown code',
			array(
				'status' => 422,
				'reason' => 'unknown',
			)
		);
	}
}
