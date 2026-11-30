<?php
/**
 * Applies the difference between desired and stored grants (R0-19 §5.8, R0-09 R-04).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Access;

use CourseCaptain\Ops\SourceReview;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Storage\Database;
use CourseCaptain\Storage\NamedLock;

defined( 'ABSPATH' ) || exit;

/**
 * Under the source lock `grant-source:<type>:<reference>`: stale source
 * revisions are ignored (`source_seq`), `revoked → active` never happens
 * automatically (E-29), manual decisions are only overridden by
 * revocation (GrantService), revocation only touches this source. A
 * source without snapshot changes no grant; with the operator policy
 * `keep_and_flag` its open grants are marked for review (ACCESS-09).
 *
 * Opt-in keys of a desired grant (E-482, free-core contract extension):
 * - `reactivate` (bool): an `active` target on an ended (`expired`/`revoked`)
 *   grant creates a new source revision (E-29, R0-40 §2.4) instead of
 *   being ignored;
 * - `sync_valid_until` (bool): the source owns the end date; an existing
 *   `active`/`suspended` grant takes over `valid_until` (also `null`)
 *   unless an operator locked it by a manual extension.
 * An ended grant is never ended again (`revoked`/`expired` on an ended
 * grant changes nothing and logs nothing).
 *
 * Opt-in keys added with R3-02 (E-462, all optional, without them the
 * behaviour is unchanged):
 * - `reactivate_after` (list of reason codes): `reactivate` only renews a
 *   grant whose `revocation_reason` is in the list (e.g. a reversed refund),
 *   so a manual or foreign revocation is never undone by the source;
 * - `reactivate_reason` (string): reason code of the new revision
 *   (default `reactivated`, e.g. `refund_reversed`);
 * - mapper result key `groups`: source-bound seat groups, applied through
 *   {@see GroupService::sync_source_group()} with `source_id` =
 *   `{reference}:{source_line}` (R0-40 §2.2 group products, R0-09 RF-04).
 *
 * Target `failed` (R3-04, E-503): a pending grant whose source gave up
 * (e.g. a reservation that timed out, partner unavailable) ends as `failed` (G-06);
 * a missing grant is never created as `failed`, a `failed` grant stays
 * `failed` against a later `revoked` (no `ignored` noise).
 */
final class GrantReconciler {

	/**
	 * Constructor.
	 *
	 * @param Database          $db     Database access.
	 * @param GrantService      $grants Grants.
	 * @param GroupService|null $groups Groups (source-bound seat groups, default for the current site).
	 */
	public function __construct( private Database $db, private GrantService $grants, private ?GroupService $groups = null ) {
	}

	/**
	 * Instance for the current site.
	 *
	 * @return self
	 */
	public static function current(): self {
		return new self( Database::current(), GrantService::current() );
	}

	/**
	 * Reconcile one source object.
	 *
	 * @param GrantSourceAdapter $adapter         Adapter.
	 * @param SourceStatusMapper $mapper          Mapper.
	 * @param string             $reference       Source reference.
	 * @param string|null        $source_event_id External event ID (dedupe in events).
	 * @param Actor|null         $actor           Acting connector (R3-19: `connector:<connector id>`); default: derived from the source type.
	 * @return array{created: int, changed: int, ignored: int, stale: bool, no_change: bool}
	 * @throws \CourseCaptain\Course\CourseException From the grant and group services.
	 */
	public function reconcile( GrantSourceAdapter $adapter, SourceStatusMapper $mapper, string $reference, ?string $source_event_id = null, ?Actor $actor = null ): array {
		$result = array(
			'created'   => 0,
			'changed'   => 0,
			'ignored'   => 0,
			'stale'     => false,
			'no_change' => false,
		);
		$type   = $adapter->source_type();
		// R3-19 (E-661): events name the acting connector; a source type may contain `_`
		// (`woo_order`), which the envelope's `actor_ref` (`[a-z0-9-]`) does not allow.
		$actor ??= Actor::connector( str_replace( '_', '-', $type ) );
		// R0-09 R-04: read the source only under the grant-source lock, so a slow
		// callback cannot apply an older snapshot after a parallel refund.
		$lock = NamedLock::for_key( $this->db, 'grant-source:' . $type . ':' . $reference );
		$lock->acquire( 10 );
		try {
			$snapshot = $adapter->snapshot( $reference );
			if ( null === $snapshot ) {
				// ACCESS-09: never a revocation; the operator policy may mark the grants for review.
				SourceReview::source_missing( $this->db, $actor, $type, $reference );
				$result['no_change'] = true;
				return $result;
			}
			SourceReview::source_back( $this->db, $actor, $type, $reference );
			$revision = (int) ( $snapshot['revision'] ?? 0 );
			$table    = $this->db->table( 'ccap_grant' );
			$seen     = $this->db->scalar( $this->db->prepare( "SELECT MAX(source_seq) FROM `{$table}` WHERE source_type = %s AND source_id = %s", $type, $reference ) );
			if ( null !== $seen && $revision <= (int) $seen ) {
				$result['stale'] = true;
				return $result;
			}
			$desired = $mapper->desired_grants( $snapshot );
			if ( $desired['no_change'] ) {
				$result['no_change'] = true;
				return $result;
			}
			foreach ( $desired['grants'] as $grant ) {
				$current = $this->db->row(
					$this->db->prepare(
						"SELECT id, status, valid_until, valid_until_locked, revocation_reason FROM `{$table}` WHERE source_type = %s AND source_id = %s AND source_line = %s AND course_id = %d AND module_id = %d ORDER BY source_revision DESC LIMIT 1",
						$type,
						$reference,
						$grant['source_line'],
						$grant['course_id'],
						$grant['module_id']
					)
				);
				$target  = array(
					'active'    => GrantTransitions::ACTIVE,
					'pending'   => GrantTransitions::PENDING_CONFIRMATION,
					'suspended' => GrantTransitions::SUSPENDED,
					'expired'   => GrantTransitions::EXPIRED,
					'revoked'   => GrantTransitions::REVOKED,
					'failed'    => GrantTransitions::FAILED,
				)[ (string) $grant['target_status'] ] ?? null;
				if ( null === $target ) {
					continue;
				}
				if ( null === $current ) {
					if ( GrantTransitions::is_final( $target ) || GrantTransitions::SUSPENDED === $target || GrantTransitions::FAILED === $target || (int) $grant['user_id'] <= 0 ) {
						continue;
					}
					$this->grants->create(
						array(
							'user_id'       => (int) $grant['user_id'],
							'course_id'     => (int) $grant['course_id'],
							'module_id'     => (int) $grant['module_id'],
							'scopes'        => (string) $grant['scopes'],
							'source_type'   => $type,
							'source_id'     => $reference,
							'source_line'   => (string) $grant['source_line'],
							'source_seq'    => $revision,
							'source_plugin' => $type,
							'status'        => $target,
							'valid_until'   => $grant['valid_until'],
							'renewal_mode'  => 'parallel',
						),
						$actor,
						(string) $grant['reason_code'],
						$source_event_id
					);
					++$result['created'];
					continue;
				}
				$validity = ! empty( $grant['sync_valid_until'] );
				$until    = isset( $grant['valid_until'] ) ? (string) $grant['valid_until'] : null;
				if ( GrantTransitions::is_final( (string) $current['status'] ) ) {
					$after = isset( $grant['reactivate_after'] ) ? (array) $grant['reactivate_after'] : null;
					if ( GrantTransitions::ACTIVE === $target && ! empty( $grant['reactivate'] ) && (int) $grant['user_id'] > 0 && ( null === $after || in_array( (string) $current['revocation_reason'], $after, true ) ) ) {
						// E-29 / R0-40 §2.4: resumption after an end is a new source revision.
						$this->grants->reactivate( $actor, (int) $current['id'], (string) ( $grant['reactivate_reason'] ?? 'reactivated' ), $until );
						++$result['created'];
					} elseif ( ! GrantTransitions::is_final( $target ) ) {
						$outcome = $this->grants->transition( $actor, (int) $current['id'], $target, (string) $grant['reason_code'], false );
						++$result[ 'ignored' === $outcome ? 'ignored' : 'changed' ];
					}
					continue;
				}
				if ( GrantTransitions::FAILED === $current['status'] && GrantTransitions::REVOKED === $target ) {
					continue;
				}
				if ( $current['status'] !== $target ) {
					$outcome = $this->grants->transition( $actor, (int) $current['id'], $target, (string) $grant['reason_code'], false );
					if ( 'ignored' === $outcome ) {
						++$result['ignored'];
						continue;
					}
					++$result['changed'];
					if ( $validity && ! GrantTransitions::is_final( $target ) ) {
						$this->grants->source_validity( $actor, (int) $current['id'], $until, (string) $grant['reason_code'] );
					}
					continue;
				}
				if ( $validity && $current['valid_until'] !== $until && $this->grants->source_validity( $actor, (int) $current['id'], $until, (string) $grant['reason_code'] ) ) {
					++$result['changed'];
				}
			}
			foreach ( (array) ( $desired['groups'] ?? array() ) as $group ) {
				$this->groups ??= GroupService::current();
				$outcome        = $this->groups->sync_source_group( $actor, $type, substr( $reference . ':' . (string) $group['source_line'], 0, 191 ), (array) $group );
				if ( 'created' === $outcome ) {
					++$result['created'];
				} elseif ( 'changed' === $outcome ) {
					++$result['changed'];
				}
			}
			$this->db->execute( $this->db->prepare( "UPDATE `{$table}` SET source_seq = GREATEST(source_seq, %d) WHERE source_type = %s AND source_id = %s", $revision, $type, $reference ) );
			return $result;
		} finally {
			$lock->release();
		}
	}
}
