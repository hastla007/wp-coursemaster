<?php
/**
 * R3-12: pure contract rules – schema evolution, envelope validation,
 * webhook signature vectors (R0-19 §1.4, §5.1, §5.7, §9 CT-06/CT-11/CT-12).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Unit;

use CourseCaptain\Event\EventCatalog;
use CourseCaptain\Tests\Support\WebhookSignatureReference;

/**
 * No WordPress needed.
 *
 * @group R3-12
 */
final class EventContractTest extends TestCase {

	/**
	 * A valid envelope of `grant.activated`.
	 *
	 * @return array<string, mixed>
	 */
	private static function envelope(): array {
		return array(
			'event_id'         => '8c1f0a8e-5b5e-4c8e-9a43-2f1d8b7c6e11',
			'event_type'       => 'grant.activated',
			'schema_version'   => '1.1',
			'contract_version' => '0.1.0',
			'source_plugin'    => 'course-captain',
			'source_version'   => '0.1.0',
			'site_id'          => 1,
			'occurred_at'      => '2026-11-30T09:30:12.000Z',
			'object_type'      => 'grant',
			'object_id'        => '0f6d1c7e-2a1b-4d8e-8f00-6c2b9d1e4a77',
			'object_version'   => 1001,
			'course_uid'       => null,
			'user_ref'         => 'user:42',
			'actor_type'       => 'connector',
			'actor_ref'        => 'connector:fake-shop',
			'correlation_id'   => 'c0a8012e-7f3b-4a1c-9d2e-5b6a7c8d9e0f',
			'causation_id'     => null,
			'idempotency_key'  => 'grant.activated:0f6d1c7e-2a1b-4d8e-8f00-6c2b9d1e4a77:1001',
			'privacy_tags'     => array( 'personal_ref', 'access_state' ),
			'payload'          => array(
				'status'          => 'active',
				'scopes'          => 'all',
				'module_id'       => 0,
				'valid_until'     => null,
				'source_type'     => 'fake',
				'source_revision' => 1,
				'course_uid'      => null,
				'reason'          => 'paid',
			),
		);
	}

	/**
	 * EVU-001 (CT-06): a valid envelope passes; each contract violation is named.
	 *
	 * @group EVU-001
	 * @group CT-06
	 */
	public function test_EVU_001_envelope_validation(): void {
		self::assertSame( array(), EventCatalog::validate( self::envelope() ) );
		$cases = array(
			'missing:causation_id'           => static function ( array $e ): array {
				unset( $e['causation_id'] );
				return $e;
			},
			'unknown_envelope_field:email'   => static fn( array $e ): array => $e + array( 'email' => 'x@example.org' ),
			'format:event_id'                => static fn( array $e ): array => array( 'event_id' => 'not-a-uuid' ) + $e,
			'format:user_ref'                => static fn( array $e ): array => array( 'user_ref' => 'someone@example.org' ) + $e,
			'type:object_version'            => static fn( array $e ): array => array( 'object_version' => '3' ) + $e,
			'unknown_type:assignment.graded' => static fn( array $e ): array => array( 'event_type' => 'assignment.graded' ) + $e,
			'schema_major'                   => static fn( array $e ): array => array( 'schema_version' => '2.0' ) + $e,
			'object_type'                    => static fn( array $e ): array => array( 'object_type' => 'course' ) + $e,
			'privacy_tags'                   => static fn( array $e ): array => array( 'privacy_tags' => array( 'personal_ref' ) ) + $e,
			'payload_missing:status'         => static function ( array $e ): array {
				unset( $e['payload']['status'] );
				return $e;
			},
			'payload_undeclared:extra'       => static fn( array $e ): array => array( 'payload' => $e['payload'] + array( 'extra' => 1 ) ) + $e,
			'payload_forbidden:email'        => static fn( array $e ): array => array( 'payload' => $e['payload'] + array( 'meta' => array( 'email' => 'x@example.org' ) ) ) + $e,
		);
		foreach ( $cases as $expected => $mutate ) {
			self::assertContains( $expected, EventCatalog::validate( $mutate( self::envelope() ) ), $expected );
		}
		self::assertTrue( EventCatalog::is_public( 'course.completed' ) );
		self::assertFalse( EventCatalog::is_public( 'assignment.submitted' ), 'internal types are not public (E-290)' );
		foreach ( EventCatalog::INTERNAL_TYPES as $type ) {
			self::assertNull( EventCatalog::get( $type ) );
		}
	}

	/**
	 * EVU-002 (CT-12, R0-19 §1.4): schema evolution rules.
	 *
	 * @group EVU-002
	 * @group CT-12
	 */
	public function test_EVU_002_schema_evolution_rules(): void {
		$base = EventCatalog::export();
		self::assertSame( array(), EventCatalog::evolution( $base, $base ), 'no change, no finding' );

		$rule = static function ( array $before, callable $change ): array {
			$after = $change( $before );
			return array_map( static fn( array $f ): string => $f['severity'] . ':' . $f['type'] . ':' . $f['rule'], EventCatalog::evolution( $before, $after ) );
		};

		// Additive minor with bump: allowed.
		self::assertSame(
			array(),
			$rule(
				$base,
				static function ( array $s ): array {
					$s['events']['course.completed']['optional'][]     = 'certificate_uid';
					$s['events']['course.completed']['schema_version'] = '1.1';
					$s['events']['grant.audited']                      = $s['events']['grant.created'];
					return $s;
				}
			),
			'new optional key with minor bump and a new type are additive'
		);
		// Additive without bump: undeclared.
		self::assertSame(
			array( 'undeclared:course.completed:payload_key_added_without_minor:certificate_uid' ),
			$rule(
				$base,
				static function ( array $s ): array {
					$s['events']['course.completed']['optional'][] = 'certificate_uid';
					return $s;
				}
			)
		);
		// Breaking changes.
		$breaking = array(
			'breaking:grant.revoked:type_removed'         => static function ( array $s ): array {
				unset( $s['events']['grant.revoked'] );
				return $s;
			},
			'breaking:exam.passed:payload_key_removed:mode' => static function ( array $s ): array {
				$s['events']['exam.passed']['payload'] = array_values( array_diff( $s['events']['exam.passed']['payload'], array( 'mode' ) ) );
				return $s;
			},
			'breaking:exam.passed:payload_key_now_optional:mode' => static function ( array $s ): array {
				$s['events']['exam.passed']['payload']    = array_values( array_diff( $s['events']['exam.passed']['payload'], array( 'mode' ) ) );
				$s['events']['exam.passed']['optional'][] = 'mode';
				return $s;
			},
			'breaking:access.changed:object_type_changed' => static function ( array $s ): array {
				$s['events']['access.changed']['object_type'] = 'grant';
				return $s;
			},
			'breaking:access.changed:privacy_tag_added'   => static function ( array $s ): array {
				$s['events']['access.changed']['privacy_tags'][] = 'learning_progress';
				return $s;
			},
			'breaking:grant.created:major_changed'        => static function ( array $s ): array {
				$s['events']['grant.created']['schema_version'] = '2.0';
				return $s;
			},
			'breaking:certificate.issued:stability_lowered' => static function ( array $s ): array {
				$s['events']['certificate.issued']['stability'] = 'experimental';
				return $s;
			},
			'breaking:*:envelope_field_removed:causation_id' => static function ( array $s ): array {
				unset( $s['envelope']['causation_id'] );
				return $s;
			},
		);
		foreach ( $breaking as $expected => $change ) {
			self::assertContains( $expected, $rule( $base, $change ), $expected );
		}
		$newer = $base;
		$newer['events']['grant.created']['schema_version'] = '1.2';
		self::assertContains(
			'breaking:grant.created:minor_decreased',
			$rule(
				$newer,
				static function ( array $s ): array {
					$s['events']['grant.created']['schema_version'] = '1.1';
					return $s;
				}
			)
		);
		// Removing a privacy tag lowers the data class: allowed as minor.
		self::assertSame(
			array(),
			$rule(
				$base,
				static function ( array $s ): array {
					$s['events']['seat.claimed']['privacy_tags'] = array();
					return $s;
				}
			)
		);
	}

	/**
	 * EVU-003 (CT-11): the webhook signature vectors are consistent and executable.
	 *
	 * @group EVU-003
	 * @group CT-11
	 */
	public function test_EVU_003_webhook_signature_vectors(): void {
		$doc = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/docs/api/webhook-signature.v1.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Fixture.
		self::assertIsArray( $doc );
		self::assertSame( 'X-CC-Signature', $doc['signature_header'] );
		self::assertSame( WebhookSignatureReference::TOLERANCE, $doc['tolerance_seconds'] );
		self::assertGreaterThanOrEqual( 12, count( $doc['vectors'] ) );
		$seen = array();
		foreach ( $doc['vectors'] as $vector ) {
			self::assertContains( $vector['expect'], $doc['results'], $vector['id'] );
			self::assertSame( $vector['expect'], WebhookSignatureReference::verify( $vector['header'], $vector['body'], $vector['secrets'], $vector['now'] ), $vector['id'] . ': ' . $vector['description'] );
			$seen[ $vector['expect'] ] = true;
		}
		self::assertCount( 4, $seen, 'every result is covered by a vector' );
		// Signing reproduces the valid single-secret vector byte for byte.
		$first = $doc['vectors'][0];
		self::assertSame( $first['header'], WebhookSignatureReference::sign( $first['secrets'], $first['timestamp'], $first['body'] ) );
	}

	/**
	 * E-830 (R3-07 follow-up of Course Pro): catalogue 1.1 – every `grant.*`
	 * type is 1.1 with `course_uid` and `reason`; against the frozen 1.0
	 * catalogue (`tests/unit/fixtures/events/events-1.0.json`) the change is
	 * additive (no breaking and no undeclared finding), nothing else changed.
	 *
	 * @group EVU-003
	 * @group P2
	 */
	public function test_EVU_003_grant_events_1_1_are_additive(): void {
		$old = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/events/events-1.0.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Fixture.
		self::assertIsArray( $old );
		self::assertSame( '1.0', $old['catalog_version'] );
		self::assertSame( '1.1', EventCatalog::VERSION );
		self::assertSame( array(), EventCatalog::evolution( $old, EventCatalog::export() ) );
		foreach ( EventCatalog::types() as $type => $entry ) {
			$before = $old['events'][ $type ];
			if ( str_starts_with( $type, 'grant.' ) ) {
				self::assertSame( '1.1', $entry['schema_version'], $type );
				self::assertSame( array_merge( $before['payload'], array( 'course_uid', 'reason' ) ), $entry['payload'], $type );
				self::assertSame( $before['privacy_tags'], $entry['privacy_tags'], $type . ': no new privacy class' );
				continue;
			}
			self::assertSame( $before, $entry, $type . ' unchanged' );
		}
		$envelope                   = self::envelope();
		$envelope['event_type']     = 'grant.revoked';
		$envelope['object_type']    = 'grant';
		$envelope['schema_version'] = '1.1';
		$envelope['privacy_tags']   = array( 'personal_ref', 'access_state' );
		$envelope['payload']        = array(
			'status'          => 'revoked',
			'scopes'          => 'learn,exam',
			'module_id'       => 0,
			'valid_until'     => null,
			'source_type'     => 'manual',
			'source_revision' => 1,
		);
		self::assertSame( array( 'payload_missing:course_uid', 'payload_missing:reason' ), EventCatalog::validate( $envelope ) );
		$envelope['payload'] += array(
			'course_uid' => '7c9e6679-7425-40de-944b-e07fc1f90ae7',
			'reason'     => 'manual_revoked',
		);
		self::assertSame( array(), EventCatalog::validate( $envelope ) );
	}
}
