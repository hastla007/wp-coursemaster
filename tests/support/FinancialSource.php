<?php
/**
 * Neutral financial grant source for the R3-19 contract suite.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Support;

use CourseCaptain\Access\GrantSourceAdapter;
use CourseCaptain\Access\SourceStatusMapper;
use RuntimeException;

/**
 * Adapter and mapper in one for the fixtures under
 * `tests/fixtures/financial/` (R3-19). It plays a partner ledger without
 * money: the core sees only the partner state of one source object.
 *
 * Profiles (neutral re-statements of R0-40, no partner code):
 *
 * - `voucher` (source type `fin_voucher`, R0-40 §3, E-502): one object is
 *   one redemption key; `reserved`/`committing` → `pending`
 *   (`voucher_reserved`), `committed` → `active` (`voucher_committed`),
 *   `lost` → `revoked` (`voucher_reservation_lost`), `released` →
 *   `revoked` (`released`), `cancelled` → `revoked` (`voucher_cancelled`),
 *   `voided` → `revoked` (`voucher_voided`), `timed_out` → `failed`
 *   (`pending_timeout`), `partner_unavailable` → `failed`
 *   (`partner_unavailable`); anything else (e.g. `reactivated`) → no change.
 * - `order` (source type `fin_order`, R0-40 §4.2/§4.3, E-462/E-466):
 *   `pending`/`on_hold` → no grant (E-293), `paid` → `active`
 *   (`order_paid`, `reactivate` only after a refund or cancellation →
 *   `refund_reversed`), `refunded` → `revoked` (`order_refunded`),
 *   `cancelled` → `revoked` (`order_cancelled`), `disputed` → `suspended`
 *   (`payment_disputed`), `dispute_won` → `active` (`dispute_won`),
 *   `chargeback_lost` → `revoked` (`chargeback_lost`). A line with
 *   `refund: full` → `revoked` (`item_refunded`); `refund: amount` changes
 *   nothing (FR-05). A line with `seats_per_item` is a seat group with
 *   `seats_per_item × (qty − refunded_qty)` seats (R0-09 RF-04).
 * - `affiliate` (source type `fin_affiliate`): no grants at all; used by a
 *   partner that only books its own (money) events.
 *
 * `$fail_snapshot` simulates a partner outage (the adapter throws).
 */
final class FinancialSource implements GrantSourceAdapter, SourceStatusMapper {

	public const SOURCE_TYPES = array(
		'voucher'   => 'fin_voucher',
		'order'     => 'fin_order',
		'affiliate' => 'fin_affiliate',
	);

	private const VOUCHER = array(
		'reserved'            => array( 'pending', 'voucher_reserved' ),
		'committing'          => array( 'pending', 'voucher_reserved' ),
		'committed'           => array( 'active', 'voucher_committed' ),
		'lost'                => array( 'revoked', 'voucher_reservation_lost' ),
		'released'            => array( 'revoked', 'released' ),
		'cancelled'           => array( 'revoked', 'voucher_cancelled' ),
		'voided'              => array( 'revoked', 'voucher_voided' ),
		'timed_out'           => array( 'failed', 'pending_timeout' ),
		'partner_unavailable' => array( 'failed', 'partner_unavailable' ),
	);

	private const ORDER = array(
		'pending'         => null,
		'on_hold'         => null,
		'paid'            => array( 'active', 'order_paid' ),
		'refunded'        => array( 'revoked', 'order_refunded' ),
		'cancelled'       => array( 'revoked', 'order_cancelled' ),
		'disputed'        => array( 'suspended', 'payment_disputed' ),
		'dispute_won'     => array( 'active', 'dispute_won' ),
		'chargeback_lost' => array( 'revoked', 'chargeback_lost' ),
	);

	/** Revocation reasons a source may undo as a new revision (E-29, E-466). */
	public const REVERSIBLE = array( 'item_refunded', 'order_refunded', 'order_cancelled' );

	/**
	 * Source objects by reference.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $objects = array();

	/**
	 * Partner outage: `snapshot()` throws.
	 *
	 * @var bool
	 */
	public bool $fail_snapshot = false;

	/**
	 * Constructor.
	 *
	 * @param string $profile `voucher|order|affiliate`.
	 * @throws RuntimeException For an unknown profile.
	 */
	public function __construct( public readonly string $profile ) {
		if ( ! isset( self::SOURCE_TYPES[ $profile ] ) ) {
			throw new RuntimeException( esc_html( 'unknown profile ' . $profile ) );
		}
	}

	/**
	 * Change a source object (merge) and raise its revision.
	 *
	 * @param string               $reference Reference.
	 * @param array<string, mixed> $fields    Changed fields (`user_id`, `status`, `lines` …).
	 * @return int New revision.
	 */
	public function change( string $reference, array $fields ): int {
		$current                     = $this->objects[ $reference ] ?? array(
			'source_type' => $this->source_type(),
			'reference'   => $reference,
			'revision'    => 0,
			'lines'       => array(),
		);
		$next                        = array_merge( $current, $fields );
		$next['revision']            = (int) $current['revision'] + 1;
		$this->objects[ $reference ] = $next;
		return $next['revision'];
	}

	/**
	 * Current revision of an object (0 = unknown).
	 *
	 * @param string $reference Reference.
	 * @return int
	 */
	public function revision( string $reference ): int {
		return (int) ( $this->objects[ $reference ]['revision'] ?? 0 );
	}

	/**
	 * Source type.
	 *
	 * @return string
	 */
	public function source_type(): string {
		return self::SOURCE_TYPES[ $this->profile ];
	}

	/**
	 * Contract version.
	 *
	 * @return string
	 */
	public function contract_version(): string {
		return '1.0.0';
	}

	/**
	 * Snapshot.
	 *
	 * @param string $reference Reference.
	 * @return array<string, mixed>|null
	 * @throws RuntimeException While the partner is down.
	 */
	public function snapshot( string $reference ): ?array {
		if ( $this->fail_snapshot ) {
			throw new RuntimeException( 'partner temporarily unavailable' );
		}
		return $this->objects[ $reference ] ?? null;
	}

	/**
	 * Desired grants (and seat groups) of a snapshot.
	 *
	 * @param array<string, mixed> $snapshot Snapshot.
	 * @return array{grants: list<array<string, mixed>>, no_change: bool, groups?: list<array<string, mixed>>}
	 */
	public function desired_grants( array $snapshot ): array {
		$status = (string) ( $snapshot['status'] ?? '' );
		$map    = 'voucher' === $this->profile ? self::VOUCHER : ( 'order' === $this->profile ? self::ORDER : array() );
		if ( ! array_key_exists( $status, $map ) ) {
			return array(
				'grants'    => array(),
				'no_change' => true,
			);
		}
		$grants = array();
		$groups = array();
		$user   = (int) ( $snapshot['user_id'] ?? 0 );
		foreach ( (array) ( $snapshot['lines'] ?? array() ) as $line ) {
			$entry = $map[ $status ];
			if ( null === $entry ) {
				continue;
			}
			[ $target, $reason ] = $entry;
			if ( 'full' === ( $line['refund'] ?? 'none' ) && 'active' === $target ) {
				$target = 'revoked';
				$reason = 'item_refunded';
			}
			if ( isset( $line['seats_per_item'] ) ) {
				$seats    = (int) $line['seats_per_item'] * max( 0, (int) ( $line['qty'] ?? 1 ) - (int) ( $line['refunded_qty'] ?? 0 ) );
				$groups[] = array(
					'source_line'   => (string) $line['line'],
					'owner_user_id' => $user,
					'name'          => 'Seats ' . (string) $line['line'],
					'seats'         => $seats,
					'targets'       => self::targets( $line ),
					'target_status' => 'active' === $target && $seats < 1 ? 'revoked' : $target,
					'reason_code'   => 'active' === $target && $seats < 1 ? 'item_refunded' : $reason,
					'valid_until'   => null,
					'reactivate'    => 'active' === $target,
				);
				continue;
			}
			foreach ( self::targets( $line ) as $course ) {
				$grant = array(
					'source_line'   => (string) $line['line'],
					'course_id'     => (int) $course['course_id'],
					'module_id'     => (int) $course['module_id'],
					'scopes'        => (string) $course['scopes'],
					'user_id'       => $user,
					'target_status' => $target,
					'reason_code'   => $reason,
					'valid_until'   => null,
				);
				if ( 'order' === $this->profile && 'active' === $target ) {
					$grant['reactivate']        = true;
					$grant['reactivate_after']  = self::REVERSIBLE;
					$grant['reactivate_reason'] = 'refund_reversed';
				}
				$grants[] = $grant;
			}
		}
		$out = array(
			'grants'    => $grants,
			'no_change' => false,
		);
		if ( array() !== $groups ) {
			$out['groups'] = $groups;
		}
		return $out;
	}

	/**
	 * Targets of a line.
	 *
	 * @param array<string, mixed> $line Line.
	 * @return list<array{course_id: int, module_id: int, scopes: string}>
	 */
	private static function targets( array $line ): array {
		$out = array();
		foreach ( (array) ( $line['targets'] ?? array() ) as $target ) {
			$out[] = array(
				'course_id' => (int) ( is_array( $target ) ? ( $target['course_id'] ?? 0 ) : $target ),
				'module_id' => (int) ( is_array( $target ) ? ( $target['module_id'] ?? 0 ) : 0 ),
				'scopes'    => (string) ( is_array( $target ) ? ( $target['scopes'] ?? 'all' ) : 'all' ),
			);
		}
		return $out;
	}
}
