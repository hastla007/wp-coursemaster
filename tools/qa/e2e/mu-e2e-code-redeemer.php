<?php
/**
 * R3-13 live E2E (test site only, copied to wp-content/mu-plugins by
 * redeem-a11y.sh): a neutral code redeemer `e2e-codes` (capabilities
 * `grant_source` + `code_redeemer`, source type `fake`) so the learning
 * area offers the "Redeem code" screen. Codes come from the option
 * `ccap_e2e_codes` (`{code: course_id}` grants that course through the
 * connector's own client; `{code: "pending"}` answers pending), set by
 * `live-setup.php redeemer`. Unknown codes answer `ccap_code_invalid`.
 * FLOW-205: the filter `ccap_e2e_source_command` (used by `live-setup.php
 * source`) sends `grant.revoke|suspend|resume` for the source reference of a
 * redeemed code through the same client, as a shop does on a refund.
 * Not a product connector; the Woo/Voucher connectors live in captain-pro.
 *
 * @package CourseCaptain
 */

add_action(
	'course_captain_register_connectors_v1',
	static function ( $registry ): void {
		$connector = new class() implements \CourseCaptain\Connector\CodeRedeemer {

			/**
			 * Client of the registry.
			 *
			 * @var \CourseCaptain\Connector\ConnectorClient|null
			 */
			public $client = null;

			/**
			 * Source (adapter and mapper).
			 *
			 * @var \CourseCaptain\Access\FakeSource
			 */
			private $source;

			/**
			 * Constructor.
			 */
			public function __construct() {
				$this->source = new \CourseCaptain\Access\FakeSource();
			}

			/**
			 * ID.
			 *
			 * @return string
			 */
			public function id(): string {
				return 'e2e-codes';
			}

			/**
			 * Label.
			 *
			 * @return string
			 */
			public function label(): string {
				return 'E2E Codes';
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
			 * @return \CourseCaptain\Connector\PartnerDetection
			 */
			public function detect_partner(): \CourseCaptain\Connector\PartnerDetection {
				return \CourseCaptain\Connector\PartnerDetection::active( '1.0.0' );
			}

			/**
			 * Capabilities.
			 *
			 * @return list<string>
			 */
			public function capabilities(): array {
				return array( 'grant_source', 'code_redeemer' );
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
			 * @return \CourseCaptain\Access\GrantSourceAdapter
			 */
			public function grant_source_adapter(): \CourseCaptain\Access\GrantSourceAdapter {
				return $this->source;
			}

			/**
			 * Mapper.
			 *
			 * @return \CourseCaptain\Access\SourceStatusMapper
			 */
			public function source_status_mapper(): \CourseCaptain\Access\SourceStatusMapper {
				return $this->source;
			}

			/**
			 * Redeem.
			 *
			 * @param int                  $user_id Learner.
			 * @param string               $code    Code.
			 * @param array<string, mixed> $context Context.
			 * @return array<string, mixed>|\WP_Error
			 */
			public function redeem_code( int $user_id, string $code, array $context ) {
				$codes     = (array) get_option( 'ccap_e2e_codes', array() );
				$code      = strtoupper( $code );
				$target    = $codes[ $code ] ?? null;
				$reference = 'e2e:' . strtolower( $code ) . ':' . $user_id;
				if ( 'pending' === $target ) {
					return array(
						'status'           => 'pending',
						'code'             => 'created',
						'source_reference' => $reference,
					);
				}
				if ( ! is_int( $target ) || null === $this->client ) {
					return new \WP_Error(
						'ccap_code_invalid',
						'unknown code',
						array(
							'status' => 422,
							'reason' => 'unknown',
						)
					);
				}
				// A redemption takes a moment at a real partner; the double-submit check relies on it.
				usleep( 400000 );
				$result = $this->client->command(
					array(
						'command'         => 'grant.create',
						'schema_version'  => '1.0',
						'idempotency_key' => 'e2e-' . md5( $user_id . '|' . $code ),
						'payload'         => array(
							'source_type'      => 'fake',
							'source_reference' => $reference,
							'user_id'          => $user_id,
							'course_id'        => (int) ( $context['course_id'] ?? 0 ) > 0 ? (int) $context['course_id'] : $target,
						),
					)
				);
				if ( ! is_array( $result ) ) {
					return $result instanceof \WP_Error ? $result : new \WP_Error( 'ccap_partner_error', 'no client', array( 'status' => 502 ) );
				}
				return array(
					'status'           => 'redeemed',
					'code'             => 'duplicate' === ( $result['code'] ?? '' ) ? 'duplicate' : 'created',
					'source_reference' => $reference,
				);
			}
		};
		$client = $registry->register( $connector );
		if ( $client instanceof \CourseCaptain\Connector\ConnectorClient ) {
			$connector->client = $client;
			add_filter(
				'ccap_e2e_source_command',
				static function ( $result, string $command, int $user_id, string $code ) use ( $client ) {
					unset( $result );
					return $client->command(
						array(
							'command'         => $command,
							'schema_version'  => '1.0',
							'idempotency_key' => 'e2e-' . $command . '-' . md5( $user_id . '|' . strtoupper( $code ) ),
							'payload'         => array(
								'source_type'      => 'fake',
								'source_reference' => 'e2e:' . strtolower( $code ) . ':' . $user_id,
								'reason_code'      => 'e2e_refund',
							),
						)
					);
				},
				10,
				4
			);
		}
	}
);
