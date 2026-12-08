<?php
/**
 * Groups, seats, invitations and claims (R0-09 §1.2, §4).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Access;

use CourseCaptain\Course\CourseException;
use CourseCaptain\Event\AuditLog;
use CourseCaptain\Event\Outbox;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Relations;
use CourseCaptain\Storage\Database;
use CourseCaptain\Storage\NamedLock;
use CourseCaptain\Support\Reason;

defined( 'ABSPATH' ) || exit;

/**
 * Seats are assigned under `group-seats:<id>` (≤ 2 s wait) with a recount
 * after insert. Tokens are 256 bit, only their SHA-256 hash is stored.
 * Removed/expired seats are never revived; a new seat is a new row.
 * Seat grants are created in the same transaction as the seat.
 */
final class GroupService {

	private const LOCK_WAIT   = 2;
	private const TOKEN_BYTES = 32;

	/** Attempts of a CAS on lock-protected group fields (PB-RV1-02/-03). */
	private const CAS_RETRIES = 3;

	/** Groups per overview page (PB-RV3-13). */
	public const OVERVIEW_PAGE = 50;

	/**
	 * Constructor.
	 *
	 * @param Database      $db        Database access.
	 * @param PolicyService $policy    Policy.
	 * @param Relations     $relations Relations.
	 * @param GrantService  $grants    Grants.
	 */
	public function __construct( private Database $db, private PolicyService $policy, private Relations $relations, private GrantService $grants ) {
	}

	/**
	 * Instance for the current site.
	 *
	 * @return self
	 */
	public static function current(): self {
		$db = Database::current();
		return new self( $db, PolicyService::instance(), new Relations( $db ), GrantService::current() );
	}

	/**
	 * Create a group manually (E-17), idempotent per `request_key`.
	 *
	 * @param Actor                                                         $actor        Actor (`ccap_manage_groups`).
	 * @param int                                                           $owner        Owner account.
	 * @param string                                                        $name         Name (sanitized: no links/addresses).
	 * @param int                                                           $seats        Seats ≥ 1.
	 * @param list<array{course_id: int, module_id?: int, scopes?: string}> $targets Targets.
	 * @param string                                                        $request_key  UUID.
	 * @param array<string, mixed>                                          $options      `valid_until`, `claim_policy`, `reason`.
	 * @return int Group ID.
	 * @throws CourseException On invalid input or missing rights.
	 */
	public function create( Actor $actor, int $owner, string $name, int $seats, array $targets, string $request_key, array $options = array() ): int {
		if ( $actor->user_id <= 0 || ! user_can( $actor->user_id, 'ccap_manage_groups' ) ) {
			throw new CourseException( 'ccap_forbidden', 'Not allowed to create groups.', 403 );
		}
		$name = self::sanitize_name( $name );
		// SET-CC-P1: without an explicit choice a new group starts with `enrollment.claim_policy`.
		$policy = (string) ( $options['claim_policy'] ?? \CourseCaptain\Settings\Settings::get( 'enrollment.claim_policy' ) );
		if ( '' === $name || $seats < 1 || array() === $targets || false === get_userdata( $owner ) || ! in_array( $policy, array( 'transferable', 'invited_address_only' ), true ) ) {
			throw new CourseException( 'ccap_invalid_param', 'Invalid group data.', 422 );
		}
		foreach ( $targets as $target ) {
			if ( null === $this->relations->post( (int) $target['course_id'], Relations::COURSE_TYPE ) ) {
				throw new CourseException( 'ccap_not_found', 'Unknown course.', 404 );
			}
		}
		$table    = $this->db->table( 'ccap_group' );
		$existing = $this->db->scalar( $this->db->prepare( "SELECT id FROM `{$table}` WHERE source_type = 'manual' AND source_id = %s", $request_key ) );
		if ( null !== $existing ) {
			return (int) $existing;
		}
		$id = $this->db->transaction(
			function ( Database $db ) use ( $owner, $name, $seats, $targets, $request_key, $options, $policy, $actor ): int {
				$group = $db->insert(
					'ccap_group',
					array(
						'uid'           => $db->uuid(),
						'owner_user_id' => $owner,
						'name'          => $name,
						'seats'         => $seats,
						'claim_policy'  => $policy,
						'valid_until'   => $options['valid_until'] ?? null,
						'source_type'   => 'manual',
						'source_id'     => $request_key,
						'reason'        => $options['reason'] ?? null,
					),
					array( 'created_at', 'updated_at' )
				);
				foreach ( $targets as $target ) {
					$db->insert(
						'ccap_group_course',
						array(
							'group_id'  => $group,
							'course_id' => (int) $target['course_id'],
							'module_id' => (int) ( $target['module_id'] ?? 0 ),
							'scopes'    => (string) ( $target['scopes'] ?? 'all' ),
						)
					);
				}
				$this->group_event( $group, 'group.created', $actor );
				return $group;
			}
		);
		AuditLog::write( $this->db, $actor, 'group.created', 'group', (string) $id, (string) ( $options['reason'] ?? '' ), array( 'seats' => $seats ) );
		return $id;
	}

	/**
	 * Invite an address (personal token `cci_`), if a seat is free.
	 *
	 * @param Actor  $actor    Owner or manager (M-15, write).
	 * @param int    $group_id Group.
	 * @param string $email    Address (communication only, never identity).
	 * @return array{seat_id: int, token: string}|null Null when no seat is free (no mail).
	 * @throws CourseException On missing rights or invalid address.
	 */
	public function invite( Actor $actor, int $group_id, string $email ): ?array {
		CourseException::unless_allowed( $this->policy->decide( $actor, PolicyService::MANAGE_GROUP, array( $group_id ), array( 'write' => true ) ), 'Not allowed to manage this group.' );
		$email = sanitize_email( $email );
		if ( ! is_email( $email ) ) {
			throw new CourseException( 'ccap_invalid_param', 'Invalid address.', 422 );
		}
		return $this->locked(
			$group_id,
			function () use ( $group_id, $email, $actor ): ?array {
				$group = (array) $this->relations->row( 'ccap_group', $group_id );
				if ( $this->occupied( $group_id ) >= (int) $group['seats'] ) {
					return null;
				}
				$token = self::token( 'cci' );
				$seat  = $this->db->transaction(
					function ( Database $db ) use ( $group_id, $email, $token, $actor ): int {
						$seat = $db->insert(
							'ccap_seat',
							array(
								'group_id'         => $group_id,
								'invite_email'     => $email,
								'status'           => 'invited',
								'claim_token_hash' => hash( 'sha256', $token ),
								'invited_at'       => $db->now(),
								'claim_expires_at' => $db->now( \CourseCaptain\Settings\BusinessRules::invite_valid_days() * DAY_IN_SECONDS ),
							),
							array( 'created_at', 'updated_at' )
						);
						$this->seat_event( $group_id, $seat, 'seat.invited', $actor, 0 );
						return $seat;
					}
				);
				return array(
					'seat_id' => $seat,
					'token'   => $token,
				);
			}
		);
	}

	/**
	 * New group link (`ccg_`), the old one is invalid at once (§4.7).
	 *
	 * @param Actor $actor    Owner or manager.
	 * @param int   $group_id Group.
	 * @return string Raw token (shown once).
	 * @throws CourseException When the group only accepts invited addresses.
	 */
	public function rotate_link( Actor $actor, int $group_id ): string {
		CourseException::unless_allowed( $this->policy->decide( $actor, PolicyService::MANAGE_GROUP, array( $group_id ), array( 'write' => true ) ), 'Not allowed to manage this group.' );
		$group = (array) $this->relations->row( 'ccap_group', $group_id );
		if ( 'invited_address_only' === $group['claim_policy'] ) {
			throw new CourseException( 'ccap_invalid_param', 'Group links are disabled for invited addresses only.', 409 );
		}
		$token = self::token( 'ccg' );
		// PB-RV1-04: a lost CAS (parallel rename or policy change) must not hand out a link that was never stored.
		if ( ! $this->db->compare_and_swap( 'ccap_group', $group_id, (int) $group['row_version'], array( 'join_token_hash' => hash( 'sha256', $token ) ) ) ) {
			throw new CourseException( 'ccap_conflict', 'Concurrent change, please retry.', 409 );
		}
		do_action( 'course_captain_policy_changed' );
		AuditLog::write( $this->db, $actor, 'group.token_rotated', 'group', (string) $group_id );
		return $token;
	}

	/**
	 * Claim a seat with a personal invitation or the group link (§4.3).
	 *
	 * @param Actor  $actor Learner.
	 * @param string $token Raw token.
	 * @return int Seat ID (existing active seat on repeated claims).
	 * @throws CourseException With `ccap_claim_used`, `ccap_group_full`, `ccap_group_busy` etc.
	 */
	public function claim( Actor $actor, string $token ): int {
		$decision = $this->policy->decide( $actor, PolicyService::CLAIM_SEAT, array(), array( 'token' => $token ) );
		$target   = $this->relations->claim_target( $token );
		$group_id = (int) ( $target['group']['id'] ?? 0 );
		if ( 0 !== $group_id ) {
			$member = $this->active_seat( $group_id, $actor->user_id );
			if ( null !== $member ) {
				return $member;
			}
		}
		if ( ! $decision->allowed ) {
			throw self::claim_refused( $decision ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: machine code for the entry point.
		}
		return $this->locked(
			$group_id,
			function () use ( $actor, $token, $group_id ): int {
				// Re-resolve under the lock (§4.3 step 3).
				$target = $this->relations->claim_target( $token );
				$group  = (array) $target['group'];
				$member = $this->active_seat( $group_id, $actor->user_id );
				if ( null !== $member ) {
					return $member;
				}
				$seat = $target['seat'];
				return $this->db->transaction(
					function ( Database $db ) use ( $actor, $token, $group, $seat, $group_id ): int {
						// R-1 parent row (CON-001/CON-006): serialises the claims of one group in the DB, so
						// the recount below sees every older committed seat even when GET_LOCK is unavailable.
						$db->scalar( $db->prepare( 'SELECT id FROM `' . $db->table( 'ccap_group' ) . '` WHERE id = %d FOR UPDATE', $group_id ) );
						// Second tab of the same account after the row lock (CON-002): existing membership.
						$member = $this->active_seat( $group_id, $actor->user_id );
						if ( null !== $member ) {
							return $member;
						}
						// R0-09 R-12 / ID-014: the account is checked inside the transaction. The share lock
						// keeps a parallel account deletion waiting until this join has committed; the
						// deletion's second pass (`deleted_user`) then removes the seat and its grants.
						$users = $db->wpdb()->users;
						if ( null === $db->scalar( $db->prepare( "SELECT ID FROM `{$users}` WHERE ID = %d LOCK IN SHARE MODE", $actor->user_id ) ) ) {
							throw new CourseException( 'ccap_forbidden', 'The account no longer exists.', 403 );
						}
						// ID-014 on multisite: `wp_delete_user()` keeps the network account and only removes the
						// site role (MS-R-14), between its first and second erase pass. The share lock on the
						// role row orders this join before that removal (the second pass then erases the seat)
						// or lets it see the removal (refused) — also when a deadlock retry repeats this unit.
						if ( is_multisite() && ! is_super_admin( $actor->user_id ) ) {
							$meta = $db->wpdb()->usermeta;
							if ( null === $db->scalar( $db->prepare( "SELECT umeta_id FROM `{$meta}` WHERE user_id = %d AND meta_key = %s LOCK IN SHARE MODE", $actor->user_id, $db->wpdb()->get_blog_prefix() . 'capabilities' ) ) ) {
								throw new CourseException( 'ccap_forbidden', 'The account is not a member of this site.', 403 );
							}
						}
						$now = $db->now();
						if ( null !== $seat ) {
							$rows = $db->execute(
								$db->prepare(
									'UPDATE `' . $db->table( 'ccap_seat' ) . "` SET status = 'active', user_id = %d, invite_email = NULL, claimed_at = %s, updated_at = %s WHERE id = %d AND status = 'invited' AND claim_token_hash = %s AND claim_expires_at > %s",
									$actor->user_id,
									$now,
									$now,
									(int) $seat['id'],
									hash( 'sha256', $token ),
									$now
								)
							);
							if ( 1 !== $rows ) {
								throw new CourseException( 'ccap_claim_used', 'Invitation already used or expired.', 409 );
							}
							$seat_id = (int) $seat['id'];
						} else {
							$seat_id = $db->insert(
								'ccap_seat',
								array(
									'group_id'   => $group_id,
									'user_id'    => $actor->user_id,
									'status'     => 'active',
									'claimed_at' => $now,
								),
								array( 'created_at', 'updated_at' )
							);
							// Recount after insert; older rows win (§4.3 step 6).
							$older = (int) $db->scalar(
								$db->prepare(
									'SELECT COUNT(*) FROM `' . $db->table( 'ccap_seat' ) . "` WHERE group_id = %d AND id < %d AND (status = 'active' OR (status = 'invited' AND claim_expires_at > %s))",
									$group_id,
									$seat_id,
									$now
								)
							);
							if ( $older >= (int) $group['seats'] ) {
								throw new CourseException( 'ccap_group_full', 'No free seat.', 409 );
							}
						}
						$this->seat_grants( $group, $seat_id, $actor->user_id, $actor );
						$this->seat_event( $group_id, $seat_id, 'seat.claimed', $actor, $actor->user_id );
						return $seat_id;
					}
				);
			}
		);
	}

	/**
	 * Exception for a refused claim (RBAC-054/055 codes).
	 *
	 * @param \CourseCaptain\Policy\Decision $decision Denial.
	 * @return CourseException
	 */
	private static function claim_refused( \CourseCaptain\Policy\Decision $decision ): CourseException {
		if ( '' === $decision->reason ) {
			return new CourseException( $decision->code, 'Claim refused.', $decision->status() );
		}
		$status = 'group_not_active' === $decision->reason ? 409 : $decision->status();
		return new CourseException( 'ccap_' . $decision->reason, 'Claim refused.', $status );
	}

	/**
	 * Free a seat (§4.4): seat `removed`, its grants `revoked`.
	 *
	 * @param Actor  $actor    Owner or manager.
	 * @param int    $group_id Group.
	 * @param int    $seat_id  Seat.
	 * @param string $reason  Reason code.
	 * @return void
	 * @throws CourseException 404 for seats of other groups.
	 */
	public function remove_seat( Actor $actor, int $group_id, int $seat_id, string $reason = 'group_member_removed' ): void {
		CourseException::unless_allowed( $this->policy->decide( $actor, PolicyService::MANAGE_GROUP, array( $group_id ), array( 'write' => true ) ), 'Not allowed to manage this group.' );
		$seat = $this->relations->row( 'ccap_seat', $seat_id );
		if ( null === $seat || (int) $seat['group_id'] !== $group_id ) {
			throw new CourseException( 'ccap_not_found', 'Unknown seat.', 404 );
		}
		$this->locked( $group_id, fn() => $this->end_seat( $actor, $seat, $reason ) );
	}

	/**
	 * Reduce seats (§4.4, GM-101): open invitations (newest first), then
	 * members (last joined first). `dry_run` returns the affected seats only.
	 *
	 * @param Actor $actor    Manager.
	 * @param int   $group_id Group.
	 * @param int   $seats    New number of seats.
	 * @param bool  $dry_run  Preview only.
	 * @return list<int> Affected seat IDs.
	 * @throws CourseException On invalid input.
	 */
	public function reduce_seats( Actor $actor, int $group_id, int $seats, bool $dry_run = false ): array {
		if ( $actor->user_id <= 0 || ! user_can( $actor->user_id, 'ccap_manage_groups' ) ) {
			throw new CourseException( 'ccap_forbidden', 'Not allowed to manage groups.', 403 );
		}
		if ( $seats < 0 ) {
			throw new CourseException( 'ccap_invalid_param', 'Invalid number of seats.', 422 );
		}
		return $this->locked( $group_id, fn(): array => $this->shrink( $actor, $group_id, $seats, $dry_run ) );
	}

	/**
	 * Change the group status (§4.5) and pass it on to the seat grants.
	 *
	 * @param Actor  $actor    Manager.
	 * @param int    $group_id Group.
	 * @param string $status   active|suspended|revoked.
	 * @return void
	 * @throws CourseException On invalid transitions.
	 */
	public function set_status( Actor $actor, int $group_id, string $status ): void {
		if ( $actor->user_id <= 0 || ! user_can( $actor->user_id, 'ccap_manage_groups' ) ) {
			throw new CourseException( 'ccap_forbidden', 'Not allowed to manage groups.', 403 );
		}
		$group = $this->relations->row( 'ccap_group', $group_id );
		if ( null === $group || 'revoked' === $group['status'] || ! in_array( $status, array( 'active', 'suspended', 'revoked' ), true ) ) {
			throw new CourseException( 'ccap_conflict', 'Invalid group transition.', 409 );
		}
		$this->locked( $group_id, fn() => $this->apply_status( $actor, $group_id, $status ) );
	}

	/**
	 * Reinstate an ended group (owner decision D11, R0-09 §4.8, E-29).
	 *
	 * Only administrators (`ccap_manage_groups` and `manage_options`), with a
	 * reason. Under the group lock (L3) the group becomes `active` with
	 * `source_revision + 1` (CAS, outbox `group.reinstated`); afterwards every
	 * seat grant that ended with `group_revoked` in the old revision on a seat
	 * that is still `active` gets a new grant revision (G-15 via
	 * {@see GrantService::reactivate()}, which takes the chain lock L4 itself:
	 * order L3 → L4 → DB-TX, no lock inside an open transaction). A grant is
	 * only renewed while it is still valid: its own end when it was set
	 * individually (`valid_until_locked`), else the group's end. Removed seats
	 * stay removed; open invitations work again until their deadline.
	 *
	 * @param Actor  $actor    Administrator.
	 * @param int    $group_id Ended group.
	 * @param string $reason   Reason (required, audited).
	 * @return array{revision: int, grants: int, skipped: int} New revision, renewed grants, grants left ended because their validity is over.
	 * @throws CourseException `ccap_forbidden`, `ccap_reason_required`, `ccap_not_found`, `ccap_conflict`.
	 */
	public function reinstate( Actor $actor, int $group_id, string $reason ): array {
		if ( $actor->user_id <= 0 || ! user_can( $actor->user_id, 'ccap_manage_groups' ) || ! user_can( $actor->user_id, 'manage_options' ) ) {
			throw new CourseException( 'ccap_forbidden', 'Only administrators can reinstate a group.', 403 );
		}
		$reason = Reason::require( $reason );
		if ( null === $this->relations->row( 'ccap_group', $group_id ) ) {
			throw new CourseException( 'ccap_not_found', 'Unknown group.', 404 );
		}
		$result = $this->locked( $group_id, fn(): array => $this->reinstate_locked( $actor, $group_id ) );
		AuditLog::write( $this->db, $actor, 'group.reinstated', 'group', (string) $group_id, $reason, $result );
		PolicyService::flush();
		\CourseCaptain\Cache\CacheStore::bump_content();
		return $result;
	}

	/**
	 * Change the validity (GF-05): seat grants take the new end unless
	 * their end was set individually (`valid_until_locked`, R0-09 §3.3).
	 *
	 * @param Actor       $actor       Manager (#11).
	 * @param int         $group_id    Group.
	 * @param string|null $valid_until New end (UTC `Y-m-d H:i:s`) or null (unlimited).
	 * @return int Number of seat grants that took the new end.
	 * @throws CourseException `ccap_forbidden`, `ccap_not_found`, `ccap_invalid_param`, `ccap_conflict`.
	 */
	public function set_validity( Actor $actor, int $group_id, ?string $valid_until ): int {
		$group = $this->managed( $actor, $group_id );
		if ( null !== $valid_until && 1 !== preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $valid_until ) ) {
			throw new CourseException( 'ccap_invalid_param', 'Invalid end date.', 422 );
		}
		return $this->locked(
			$group_id,
			function () use ( $actor, $group, $group_id, $valid_until ): int {
				if ( ! $this->db->compare_and_swap( 'ccap_group', $group_id, (int) $group['row_version'], array( 'valid_until' => $valid_until ) ) ) {
					throw new CourseException( 'ccap_conflict', 'Concurrent change, please retry.', 409 );
				}
				$grants = $this->db->table( 'ccap_grant' );
				$seats  = $this->db->table( 'ccap_seat' );
				$count  = $this->db->execute(
					$this->db->prepare(
						"UPDATE `{$grants}` g JOIN `{$seats}` s ON s.id = g.seat_id SET g.valid_until = " . ( null === $valid_until ? 'NULL' : $this->db->prepare( '%s', $valid_until ) ) . ", g.row_version = g.row_version + 1, g.updated_at = %s WHERE s.group_id = %d AND g.source_type = 'group_seat' AND g.valid_until_locked = 0 AND g.status IN ('pending', 'active', 'suspended')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Value prepared above.
						$this->db->now(),
						$group_id
					)
				);
				AuditLog::write( $this->db, $actor, 'group.validity_changed', 'group', (string) $group_id, null, array( 'valid_until' => $valid_until, 'grants' => $count ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				\CourseCaptain\Cache\CacheStore::bump_content();
				return $count;
			}
		);
	}

	/**
	 * Change the owner (GF-07): reason mandatory, the old owner loses access
	 * at once, the group link stops working (the new owner creates a new one).
	 *
	 * @param Actor  $actor    Manager (#11).
	 * @param int    $group_id Group.
	 * @param int    $owner    New owner.
	 * @param string $reason   Reason.
	 * @return void
	 * @throws CourseException `ccap_reason_required`, `ccap_invalid_param`, `ccap_conflict`.
	 */
	public function change_owner( Actor $actor, int $group_id, int $owner, string $reason ): void {
		$group  = $this->managed( $actor, $group_id );
		$reason = Reason::require( $reason );
		if ( false === get_userdata( $owner ) || (int) $group['owner_user_id'] === $owner ) {
			throw new CourseException( 'ccap_invalid_param', 'Invalid owner.', 422 );
		}
		$this->db->transaction(
			function ( Database $db ) use ( $group, $group_id, $owner, $actor ): void {
				if ( ! $db->compare_and_swap(
					'ccap_group',
					$group_id,
					(int) $group['row_version'],
					array(
						'owner_user_id'   => $owner,
						'join_token_hash' => null,
					)
				) ) {
					throw new CourseException( 'ccap_conflict', 'Concurrent change, please retry.', 409 );
				}
				$this->group_event( $group_id, 'group.owner_changed', $actor );
			}
		);
		AuditLog::write( $this->db, $actor, 'group.owner_changed', 'group', (string) $group_id, $reason, array( 'previous_owner' => (int) $group['owner_user_id'], 'owner' => $owner ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		PolicyService::flush();
		do_action( 'course_captain_policy_changed' );
	}

	/**
	 * Source-bound group of a grant source (R0-40 §2.2 group product, R0-09 RF-04; R3-02, E-462).
	 *
	 * Generic extension point for {@see GrantReconciler}: a source position
	 * that sells seats is a group (`source_type`, `source_id` =
	 * `{reference}:{line}`), not a grant. Idempotent and state-based:
	 * creates the group on the first `active` state, follows seats (reduction
	 * after §4.4), status (§4.5, passed on to the seat grants), owner (E-117,
	 * audited) and reinstates an ended group as a new source revision only
	 * with `reactivate` (E-29). Only system/connector actors; the reconciler
	 * has already checked the source isolation.
	 *
	 * Spec: `owner_user_id`, `name`, `seats`, `targets` (list of `course_id`,
	 * `module_id`, `scopes`), `target_status` active|suspended|revoked,
	 * `reason_code`, `valid_until`, optional `reactivate`.
	 *
	 * @param Actor                $actor       System or connector actor.
	 * @param string               $source_type Source type (not `manual`).
	 * @param string               $source_id   `{reference}:{line}`.
	 * @param array<string, mixed> $spec        Desired group.
	 * @return string created|changed|unchanged
	 * @throws CourseException `ccap_forbidden` for user actors, `ccap_invalid_param` for an invalid source key.
	 */
	public function sync_source_group( Actor $actor, string $source_type, string $source_id, array $spec ): string {
		if ( ! $actor->is_system() ) {
			throw new CourseException( 'ccap_forbidden', 'Only a grant source may synchronise its groups.', 403 );
		}
		if ( 'manual' === $source_type || 1 !== preg_match( '/^[a-z0-9_]{1,32}$/', $source_type ) || '' === $source_id || strlen( $source_id ) > 191 ) {
			throw new CourseException( 'ccap_invalid_param', 'Invalid group source.', 422 );
		}
		$status = (string) ( $spec['target_status'] ?? '' );
		if ( ! in_array( $status, array( 'active', 'suspended', 'revoked' ), true ) ) {
			return 'unchanged';
		}
		$seats = max( 0, (int) ( $spec['seats'] ?? 0 ) );
		$owner = (int) ( $spec['owner_user_id'] ?? 0 );
		$table = $this->db->table( 'ccap_group' );
		$id    = $this->db->scalar( $this->db->prepare( "SELECT id FROM `{$table}` WHERE source_type = %s AND source_id = %s", $source_type, $source_id ) );
		if ( null === $id ) {
			return 'active' === $status ? $this->create_source_group( $actor, $source_type, $source_id, $owner, $seats, $spec ) : 'unchanged';
		}
		$group_id = (int) $id;
		return $this->locked(
			$group_id,
			function () use ( $actor, $group_id, $status, $seats, $owner, $spec ): string {
				$group   = (array) $this->relations->row( 'ccap_group', $group_id );
				$changed = false;
				if ( 'revoked' === $group['status'] ) {
					if ( 'active' !== $status || empty( $spec['reactivate'] ) || $seats < 1 ) {
						return 'unchanged';
					}
					$this->reinstate_locked( $actor, $group_id );
					AuditLog::write( $this->db, $actor, 'group.reinstated', 'group', (string) $group_id, (string) ( $spec['reason_code'] ?? '' ) );
					$changed = true;
				} elseif ( 'revoked' === $status ) {
					$this->apply_status( $actor, $group_id, 'revoked' );
					return 'changed';
				}
				$group = (array) $this->relations->row( 'ccap_group', $group_id );
				if ( $owner > 0 && (int) $group['owner_user_id'] !== $owner && false !== get_userdata( $owner ) ) {
					$this->db->transaction(
						function ( Database $db ) use ( $group, $group_id, $owner, $actor ): void {
							if ( ! $db->compare_and_swap(
								'ccap_group',
								$group_id,
								(int) $group['row_version'],
								array(
									'owner_user_id'   => $owner,
									'join_token_hash' => null,
								)
							) ) {
								throw new CourseException( 'ccap_conflict', 'Concurrent change, please retry.', 409 );
							}
							$this->group_event( $group_id, 'group.owner_changed', $actor );
						}
					);
					AuditLog::write( $this->db, $actor, 'group.owner_changed', 'group', (string) $group_id, 'source_subject_changed', array( 'previous_owner' => (int) $group['owner_user_id'], 'owner' => $owner ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
					$changed = true;
					$group   = (array) $this->relations->row( 'ccap_group', $group_id );
				}
				if ( $seats !== (int) $group['seats'] ) {
					if ( $seats < (int) $group['seats'] ) {
						$this->shrink( $actor, $group_id, $seats, false );
					} else {
						$this->update_group_locked( $group_id, array( 'seats' => $seats ) );
						$this->db->transaction( fn() => $this->group_event( $group_id, 'group.seats_changed', $actor ) );
					}
					AuditLog::write( $this->db, $actor, 'group.seats_changed', 'group', (string) $group_id, (string) ( $spec['reason_code'] ?? '' ), array( 'seats' => $seats ) );
					$changed = true;
					$group   = (array) $this->relations->row( 'ccap_group', $group_id );
				}
				if ( $status !== $group['status'] ) {
					$this->apply_status( $actor, $group_id, $status );
					$changed = true;
				}
				return $changed ? 'changed' : 'unchanged';
			}
		);
	}

	/**
	 * First state of a source-bound group.
	 *
	 * @param Actor                $actor       Actor.
	 * @param string               $source_type Source type.
	 * @param string               $source_id   Source key.
	 * @param int                  $owner       Owner.
	 * @param int                  $seats       Seats.
	 * @param array<string, mixed> $spec        Desired group.
	 * @return string created|unchanged
	 */
	private function create_source_group( Actor $actor, string $source_type, string $source_id, int $owner, int $seats, array $spec ): string {
		$targets = array();
		foreach ( (array) ( $spec['targets'] ?? array() ) as $target ) {
			if ( is_array( $target ) && null !== $this->relations->post( (int) ( $target['course_id'] ?? 0 ), Relations::COURSE_TYPE ) ) {
				$targets[ (int) $target['course_id'] . ':' . (int) ( $target['module_id'] ?? 0 ) ] = $target;
			}
		}
		$name = self::sanitize_name( (string) ( $spec['name'] ?? '' ) );
		if ( $seats < 1 || $owner <= 0 || false === get_userdata( $owner ) || array() === $targets ) {
			return 'unchanged';
		}
		$policy = (string) \CourseCaptain\Settings\Settings::get( 'enrollment.claim_policy' );
		$id     = $this->db->transaction(
			function ( Database $db ) use ( $owner, $name, $seats, $targets, $source_type, $source_id, $spec, $policy, $actor ): int {
				$group = $db->insert(
					'ccap_group',
					array(
						'uid'           => $db->uuid(),
						'owner_user_id' => $owner,
						'name'          => '' === $name ? $source_type . ' ' . $source_id : $name,
						'seats'         => $seats,
						'claim_policy'  => in_array( $policy, array( 'transferable', 'invited_address_only' ), true ) ? $policy : 'transferable',
						'valid_until'   => isset( $spec['valid_until'] ) ? (string) $spec['valid_until'] : null,
						'source_type'   => $source_type,
						'source_id'     => $source_id,
						'reason'        => isset( $spec['reason_code'] ) ? (string) $spec['reason_code'] : null,
					),
					array( 'created_at', 'updated_at' )
				);
				foreach ( $targets as $target ) {
					$db->insert(
						'ccap_group_course',
						array(
							'group_id'  => $group,
							'course_id' => (int) $target['course_id'],
							'module_id' => (int) ( $target['module_id'] ?? 0 ),
							'scopes'    => (string) ( $target['scopes'] ?? 'all' ),
						)
					);
				}
				$this->group_event( $group, 'group.created', $actor );
				return $group;
			}
		);
		AuditLog::write( $this->db, $actor, 'group.created', 'group', (string) $id, (string) ( $spec['reason_code'] ?? '' ), array( 'seats' => $seats ) );
		do_action( 'course_captain_policy_changed' );
		return 'created';
	}

	/**
	 * `claim_policy` of a group (GF-08); `invited_address_only` disables the
	 * group link (its hash is removed, a later switch back needs a new link).
	 *
	 * @param Actor  $actor    Owner (M-15) or manager.
	 * @param int    $group_id Group.
	 * @param string $policy   transferable|invited_address_only.
	 * @return void
	 * @throws CourseException On invalid input or missing rights.
	 */
	public function set_claim_policy( Actor $actor, int $group_id, string $policy ): void {
		CourseException::unless_allowed( $this->policy->decide( $actor, PolicyService::MANAGE_GROUP, array( $group_id ), array( 'write' => true ) ), 'Not allowed to manage this group.' );
		if ( ! in_array( $policy, array( 'transferable', 'invited_address_only' ), true ) ) {
			throw new CourseException( 'ccap_invalid_param', 'Invalid claim policy.', 422 );
		}
		$group = (array) $this->relations->row( 'ccap_group', $group_id );
		if ( $policy === $group['claim_policy'] ) {
			return;
		}
		$change = array( 'claim_policy' => $policy );
		if ( 'invited_address_only' === $policy ) {
			$change['join_token_hash'] = null;
		}
		if ( ! $this->db->compare_and_swap( 'ccap_group', $group_id, (int) $group['row_version'], $change ) ) {
			throw new CourseException( 'ccap_conflict', 'Concurrent change, please retry.', 409 );
		}
		AuditLog::write( $this->db, $actor, 'group.policy_changed', 'group', (string) $group_id, null, array( 'claim_policy' => $policy ) );
		do_action( 'course_captain_policy_changed' );
	}

	/**
	 * Rename a group (GF-14, name sanitized like SEAT-021).
	 *
	 * @param Actor  $actor    Owner (M-15) or manager.
	 * @param int    $group_id Group.
	 * @param string $name     New name.
	 * @return string Stored name.
	 * @throws CourseException On invalid input or missing rights.
	 */
	public function rename( Actor $actor, int $group_id, string $name ): string {
		CourseException::unless_allowed( $this->policy->decide( $actor, PolicyService::MANAGE_GROUP, array( $group_id ), array( 'write' => true ) ), 'Not allowed to manage this group.' );
		$name = self::sanitize_name( $name );
		if ( '' === $name ) {
			throw new CourseException( 'ccap_invalid_param', 'Invalid group name.', 422 );
		}
		$group = (array) $this->relations->row( 'ccap_group', $group_id );
		if ( ! $this->db->compare_and_swap( 'ccap_group', $group_id, (int) $group['row_version'], array( 'name' => $name ) ) ) {
			throw new CourseException( 'ccap_conflict', 'Concurrent change, please retry.', 409 );
		}
		AuditLog::write( $this->db, $actor, 'group.renamed', 'group', (string) $group_id );
		return $name;
	}

	/**
	 * Groups overview for managers (A-10, §1.4 figures), one page, newest
	 * first. Figures for the whole page come from one grouped query per table
	 * (PB-RV3-03), owners from one primed user query.
	 *
	 * @param Actor  $actor    Manager (#11).
	 * @param string $status   Filter (empty = all).
	 * @param int    $page     Page (1-based, PB-RV3-13).
	 * @param int    $per_page Groups per page (1…500).
	 * @return list<array{id: int, name: string, owner: string, status: string, seats_total: int, seats_used: int, invites_open: int, seats_ended: int, valid_until: string|null, claim_policy: string, courses: list<int>}>
	 * @throws CourseException `ccap_forbidden`.
	 */
	public function overview( Actor $actor, string $status = '', int $page = 1, int $per_page = self::OVERVIEW_PAGE ): array {
		$this->assert_manager( $actor );
		$table    = $this->db->table( 'ccap_group' );
		$per_page = max( 1, min( 500, $per_page ) );
		$offset   = ( max( 1, $page ) - 1 ) * $per_page;
		$rows     = $this->db->rows( $this->db->prepare( "SELECT * FROM `{$table}` " . $this->overview_where( $status ) . ' ORDER BY id DESC LIMIT %d OFFSET %d', $per_page, $offset ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Where clause prepared in overview_where().
		return $this->overview_rows( $rows );
	}

	/**
	 * Number of groups in the overview (for its pagination, PB-RV3-13).
	 *
	 * @param Actor  $actor  Manager (#11).
	 * @param string $status Filter (empty = all).
	 * @return int
	 * @throws CourseException `ccap_forbidden`.
	 */
	public function overview_total( Actor $actor, string $status = '' ): int {
		$this->assert_manager( $actor );
		return (int) $this->db->scalar( 'SELECT COUNT(*) FROM `' . $this->db->table( 'ccap_group' ) . '` ' . $this->overview_where( $status ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Where clause prepared in overview_where().
	}

	/**
	 * One group with the figures of the overview, loaded by ID (detail view;
	 * PB-RV3-03/-13: no longer searched in the first overview page).
	 *
	 * @param Actor $actor    Manager (#11).
	 * @param int   $group_id Group.
	 * @return array{id: int, name: string, owner: string, status: string, seats_total: int, seats_used: int, invites_open: int, seats_ended: int, valid_until: string|null, claim_policy: string, courses: list<int>}|null
	 * @throws CourseException `ccap_forbidden`.
	 */
	public function overview_one( Actor $actor, int $group_id ): ?array {
		$this->assert_manager( $actor );
		$rows = $this->overview_rows( $this->db->rows( $this->db->prepare( 'SELECT * FROM `' . $this->db->table( 'ccap_group' ) . '` WHERE id = %d', $group_id ) ) );
		return $rows[0] ?? null;
	}

	/**
	 * Only group managers (#11) see the overview.
	 *
	 * @param Actor $actor Actor.
	 * @return void
	 * @throws CourseException `ccap_forbidden`.
	 */
	private function assert_manager( Actor $actor ): void {
		if ( $actor->user_id <= 0 || ! user_can( $actor->user_id, 'ccap_manage_groups' ) ) {
			throw new CourseException( 'ccap_forbidden', 'Not allowed to manage groups.', 403 );
		}
	}

	/**
	 * Status filter of the overview.
	 *
	 * @param string $status Filter (empty or unknown = all).
	 * @return string Prepared `WHERE …` or ''.
	 */
	private function overview_where( string $status ): string {
		return in_array( $status, array( 'active', 'suspended', 'revoked' ), true ) ? $this->db->prepare( 'WHERE status = %s', $status ) : '';
	}

	/**
	 * Overview entries for group rows: seat figures in one `GROUP BY` query,
	 * courses in one query, owners primed with one user query (PB-RV3-03).
	 *
	 * @param list<array<string, mixed>> $rows Rows of `ccap_group`.
	 * @return list<array{id: int, name: string, owner: string, status: string, seats_total: int, seats_used: int, invites_open: int, seats_ended: int, valid_until: string|null, claim_policy: string, courses: list<int>}>
	 */
	private function overview_rows( array $rows ): array {
		if ( array() === $rows ) {
			return array();
		}
		$ids     = array_map( static fn( array $row ): int => (int) $row['id'], $rows );
		$in      = implode( ',', $ids );
		$figures = array();
		// Same definitions as occupied(): active seats plus open, unexpired invitations.
		foreach ( $this->db->rows( $this->db->prepare( "SELECT group_id, SUM(status = 'active' OR (status = 'invited' AND claim_expires_at > %s)) AS used, SUM(status = 'invited' AND claim_expires_at > %s) AS invites, SUM(status = 'removed' AND user_id IS NOT NULL) AS ended FROM `" . $this->db->table( 'ccap_seat' ) . "` WHERE group_id IN ({$in}) GROUP BY group_id", $this->db->now(), $this->db->now() ) ) as $figure ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integer IDs.
			$figures[ (int) $figure['group_id'] ] = $figure;
		}
		$courses = array();
		foreach ( $this->db->rows( 'SELECT group_id, course_id FROM `' . $this->db->table( 'ccap_group_course' ) . "` WHERE group_id IN ({$in}) ORDER BY id" ) as $course ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Integer IDs.
			$courses[ (int) $course['group_id'] ][] = (int) $course['course_id'];
		}
		cache_users( array_values( array_unique( array_map( static fn( array $row ): int => (int) $row['owner_user_id'], $rows ) ) ) );
		$out = array();
		foreach ( $rows as $row ) {
			$id    = (int) $row['id'];
			$owner = get_userdata( (int) $row['owner_user_id'] );
			$out[] = array(
				'id'           => $id,
				'name'         => (string) $row['name'],
				'owner'        => $owner instanceof \WP_User ? (string) $owner->display_name : '',
				'status'       => (string) $row['status'],
				'seats_total'  => (int) $row['seats'],
				'seats_used'   => (int) ( $figures[ $id ]['used'] ?? 0 ),
				'invites_open' => (int) ( $figures[ $id ]['invites'] ?? 0 ),
				'seats_ended'  => (int) ( $figures[ $id ]['ended'] ?? 0 ),
				'valid_until'  => null === $row['valid_until'] ? null : (string) $row['valid_until'],
				'claim_policy' => (string) $row['claim_policy'],
				'courses'      => $courses[ $id ] ?? array(),
			);
		}
		return $out;
	}

	/**
	 * Members and seats (GF-15): status, display name, masked address; never
	 * learning results (GR-7). The full address only for the owner (SEAT-017).
	 *
	 * @param Actor $actor    Owner (M-15) or manager.
	 * @param int   $group_id Group.
	 * @return list<array{seat_id: int, status: string, name: string, address: string, since: string|null}>
	 * @throws CourseException 404 without rights.
	 */
	public function members( Actor $actor, int $group_id ): array {
		CourseException::unless_allowed( $this->policy->decide( $actor, PolicyService::MANAGE_GROUP, array( $group_id ) ), 'Not allowed to view this group.' );
		$group = (array) $this->relations->row( 'ccap_group', $group_id );
		$owner = (int) $group['owner_user_id'] === $actor->user_id;
		$out   = array();
		foreach ( $this->db->rows( $this->db->prepare( 'SELECT id, user_id, invite_email, status, invited_at, claimed_at, claim_expires_at FROM `' . $this->db->table( 'ccap_seat' ) . "` WHERE group_id = %d AND status IN ('invited', 'active') ORDER BY id", $group_id ) ) as $seat ) {
			$user  = null === $seat['user_id'] ? null : get_userdata( (int) $seat['user_id'] );
			$email = (string) ( $seat['invite_email'] ?? '' );
			$out[] = array(
				'seat_id' => (int) $seat['id'],
				'status'  => 'invited' === $seat['status'] && (string) $seat['claim_expires_at'] <= $this->db->now() ? 'expired' : (string) $seat['status'],
				'name'    => $user instanceof \WP_User ? (string) $user->display_name : '',
				'address' => '' === $email ? '' : ( $owner ? $email : self::mask_email( $email ) ),
				'since'   => null === ( $seat['claimed_at'] ?? $seat['invited_at'] ) ? null : (string) ( $seat['claimed_at'] ?? $seat['invited_at'] ),
			);
		}
		return $out;
	}

	/**
	 * Invitation preview (R0-09 §1.2 "Vorschau", R0-19 R-31): changes
	 * nothing; group name, owner display name, course titles, whether a
	 * seat is free, the deadline, whether the invitation is bound to
	 * another address (masked, E-81) and whether the viewer is already a
	 * member or has the courses from another source (§4.3 Doppelzugang).
	 *
	 * @param Actor  $actor Viewer (logged in).
	 * @param string $token Raw token.
	 * @return array{group: array{uid: string, name: string, status: string}, owner_name: string, course_titles: list<string>, course_ids: list<int>, seats_free: bool, bound_to_other_address: bool, invite_email_masked: string|null, expires_at: string|null, active: bool, already_member: bool, access_elsewhere: bool, personal: bool}
	 * @throws CourseException `ccap_invalid_token` (422) unknown/used/replaced, `ccap_invite_expired` (410).
	 */
	public function preview( Actor $actor, string $token ): array {
		$target = $this->relations->claim_target( $token );
		$group  = $target['group'];
		$seat   = $target['seat'];
		if ( null === $group ) {
			throw new CourseException( 'ccap_invalid_token', 'Unknown invitation.', 422 );
		}
		$id     = (int) $group['id'];
		$now    = $this->db->now();
		$member = $actor->user_id > 0 && null !== $this->active_seat( $id, $actor->user_id );
		if ( null !== $seat && ! $member ) {
			if ( 'invited' !== $seat['status'] ) {
				throw new CourseException( 'ccap_invalid_token', 'Invitation used.', 422 );
			}
			if ( null !== $seat['claim_expires_at'] && (string) $seat['claim_expires_at'] <= $now ) {
				throw new CourseException( 'ccap_invite_expired', 'Invitation expired.', 410 );
			}
		}
		$active  = 'active' === $group['status'] && ( null === $group['valid_until'] || (string) $group['valid_until'] >= $now ) && ( null === $group['valid_from'] || (string) $group['valid_from'] <= $now );
		$account = $actor->user_id > 0 ? get_userdata( $actor->user_id ) : false;
		$email   = null === $seat ? '' : (string) ( $seat['invite_email'] ?? '' );
		$other   = '' !== $email && ( false === $account || 0 !== strcasecmp( (string) $account->user_email, $email ) );
		$ids     = array_map( 'intval', $this->db->wpdb()->get_col( $this->db->prepare( 'SELECT course_id FROM `' . $this->db->table( 'ccap_group_course' ) . '` WHERE group_id = %d ORDER BY id', $id ) ) );
		$titles  = array();
		$access  = false;
		foreach ( array_unique( $ids ) as $course ) {
			$post = $this->relations->post( $course, Relations::COURSE_TYPE );
			if ( null === $post ) {
				continue;
			}
			$titles[] = wp_strip_all_tags( $post->post_title );
			$access   = $access || ( $actor->user_id > 0 && 'ok' === $this->relations->effective_access( $actor->user_id, $course, 0, 'view' ) );
		}
		$owner = get_userdata( (int) $group['owner_user_id'] );
		return array(
			'group'                  => array(
				'uid'    => (string) $group['uid'],
				'name'   => (string) $group['name'],
				'status' => (string) $group['status'],
			),
			'owner_name'             => $owner instanceof \WP_User ? (string) $owner->display_name : '',
			'course_titles'          => $titles,
			'course_ids'             => array_values( array_unique( $ids ) ),
			// A personal invitation already holds its seat.
			'seats_free'             => null !== $seat || $this->occupied( $id ) < (int) $group['seats'],
			'bound_to_other_address' => $other && 'invited_address_only' === $group['claim_policy'],
			'invite_email_masked'    => $other ? self::mask_email( $email ) : null,
			'expires_at'             => null !== $seat ? ( null === $seat['claim_expires_at'] ? null : (string) $seat['claim_expires_at'] ) : ( null === $group['valid_until'] ? null : (string) $group['valid_until'] ),
			'active'                 => $active,
			'already_member'         => $member,
			'access_elsewhere'       => ! $member && $access,
			'personal'               => null !== $seat,
		);
	}

	/**
	 * Groups the actor owns (R0-11 L-18 "Meine Gruppen"), newest first.
	 *
	 * @param Actor $actor Owner.
	 * @return list<array{id: int, uid: string, name: string, status: string, seats_total: int, seats_used: int, invites_open: int, claim_policy: string, valid_until: string|null, has_link: bool, courses: list<string>}>
	 */
	public function owned( Actor $actor ): array {
		if ( $actor->user_id <= 0 ) {
			return array();
		}
		$out = array();
		foreach ( $this->db->rows( $this->db->prepare( 'SELECT * FROM `' . $this->db->table( 'ccap_group' ) . '` WHERE owner_user_id = %d ORDER BY id DESC LIMIT 200', $actor->user_id ) ) as $row ) {
			$id = (int) $row['id'];
			if ( ! $this->policy->decide( $actor, PolicyService::MANAGE_GROUP, array( $id ) )->allowed ) {
				continue;
			}
			$titles = array();
			foreach ( $this->db->wpdb()->get_col( $this->db->prepare( 'SELECT course_id FROM `' . $this->db->table( 'ccap_group_course' ) . '` WHERE group_id = %d ORDER BY id', $id ) ) as $course ) {
				$post = $this->relations->post( (int) $course, Relations::COURSE_TYPE );
				if ( null !== $post ) {
					$titles[] = wp_strip_all_tags( $post->post_title );
				}
			}
			$out[] = array(
				'id'           => $id,
				'uid'          => (string) $row['uid'],
				'name'         => (string) $row['name'],
				'status'       => (string) $row['status'],
				'seats_total'  => (int) $row['seats'],
				'seats_used'   => $this->occupied( $id ),
				'invites_open' => (int) $this->db->scalar( $this->db->prepare( 'SELECT COUNT(*) FROM `' . $this->db->table( 'ccap_seat' ) . "` WHERE group_id = %d AND status = 'invited' AND claim_expires_at > %s", $id, $this->db->now() ) ),
				'claim_policy' => (string) $row['claim_policy'],
				'valid_until'  => null === $row['valid_until'] ? null : (string) $row['valid_until'],
				'has_link'     => null !== $row['join_token_hash'],
				'courses'      => array_values( array_unique( $titles ) ),
			);
		}
		return $out;
	}

	/**
	 * Whether an address is already in a group: an active member with this
	 * account or invitation address, or an open invitation to it (R0-19
	 * R-35 `already_member`).
	 *
	 * @param int    $group_id Group.
	 * @param string $email    Address.
	 * @return bool
	 */
	public function has_address( int $group_id, string $email ): bool {
		$seats = $this->db->table( 'ccap_seat' );
		$users = $this->db->wpdb()->users;
		return null !== $this->db->scalar(
			$this->db->prepare(
				"SELECT 1 FROM `{$seats}` s LEFT JOIN `{$users}` u ON u.ID = s.user_id WHERE s.group_id = %d AND ((s.status = 'active' AND (s.invite_email = %s OR u.user_email = %s)) OR (s.status = 'invited' AND s.invite_email = %s AND s.claim_expires_at > %s)) LIMIT 1",
				$group_id,
				$email,
				$email,
				$email,
				$this->db->now()
			)
		);
	}

	/**
	 * Masked address (E-81): first character and domain.
	 *
	 * @param string $email Address.
	 * @return string
	 */
	public static function mask_email( string $email ): string {
		$at = strpos( $email, '@' );
		if ( false === $at || 0 === $at ) {
			return '***';
		}
		return mb_substr( $email, 0, 1 ) . '***' . substr( $email, $at );
	}

	/**
	 * Group row a manager (#11) may change.
	 *
	 * @param Actor $actor    Actor.
	 * @param int   $group_id Group.
	 * @return array<string, mixed>
	 * @throws CourseException `ccap_forbidden`, `ccap_not_found`, `ccap_conflict` (revoked).
	 */
	private function managed( Actor $actor, int $group_id ): array {
		if ( $actor->user_id <= 0 || ! user_can( $actor->user_id, 'ccap_manage_groups' ) ) {
			throw new CourseException( 'ccap_forbidden', 'Not allowed to manage groups.', 403 );
		}
		$group = $this->relations->row( 'ccap_group', $group_id );
		if ( null === $group ) {
			throw new CourseException( 'ccap_not_found', 'Unknown group.', 404 );
		}
		if ( 'revoked' === $group['status'] ) {
			throw new CourseException( 'ccap_conflict', 'An ended group is read-only.', 409 );
		}
		return $group;
	}

	/**
	 * Expire open invitations after their deadline (cron, SEAT-007).
	 *
	 * @return int Number of expired invitations.
	 */
	public function expire_invitations(): int {
		$table = $this->db->table( 'ccap_seat' );
		return $this->db->execute(
			$this->db->prepare( "UPDATE `{$table}` SET status = 'expired', claim_token_hash = NULL, updated_at = %s WHERE status = 'invited' AND claim_expires_at <= %s", $this->db->now(), $this->db->now() )
		);
	}

	/**
	 * Read-only lookup of a source-bound group (R3-06, E-687): the group
	 * that {@see self::sync_source_group()} keeps for `source_type` and
	 * `source_id` (`{reference}:{line}`), or null. Always read fresh from
	 * the database (no K1/K2 cache: the caller compares it with partner
	 * state, a stale copy would cause a wrong diff). No personal data
	 * except the owner's user ID, which the source itself supplied.
	 *
	 * @param string $source_type Source type (not `manual`).
	 * @param string $source_id   Source key `{reference}:{line}`.
	 * @return array{group_uid: string, status: string, seats: int, occupied: int, owner_user_id: int, valid_from: string|null, valid_until: string|null, source_id: string, source_revision: int, targets: list<array{course_id: int, module_id: int, scopes: string}>}|null
	 */
	public function find_by_source( string $source_type, string $source_id ): ?array {
		if ( 'manual' === $source_type || 1 !== preg_match( '/^[a-z0-9_]{1,32}$/', $source_type ) || '' === $source_id || strlen( $source_id ) > 191 ) {
			return null;
		}
		$row = $this->db->row( $this->db->prepare( 'SELECT id, uid, status, seats, owner_user_id, valid_from, valid_until, source_id, source_revision FROM `' . $this->db->table( 'ccap_group' ) . '` WHERE source_type = %s AND source_id = %s', $source_type, $source_id ) );
		if ( null === $row ) {
			return null;
		}
		$targets = array();
		foreach ( $this->db->rows( $this->db->prepare( 'SELECT course_id, module_id, scopes FROM `' . $this->db->table( 'ccap_group_course' ) . '` WHERE group_id = %d ORDER BY id', (int) $row['id'] ) ) as $target ) {
			$targets[] = array(
				'course_id' => (int) $target['course_id'],
				'module_id' => (int) $target['module_id'],
				'scopes'    => (string) $target['scopes'],
			);
		}
		return array(
			'group_uid'       => (string) $row['uid'],
			'status'          => (string) $row['status'],
			'seats'           => (int) $row['seats'],
			'occupied'        => $this->occupied( (int) $row['id'] ),
			'owner_user_id'   => (int) $row['owner_user_id'],
			'valid_from'      => null === $row['valid_from'] ? null : (string) $row['valid_from'],
			'valid_until'     => null === $row['valid_until'] ? null : (string) $row['valid_until'],
			'source_id'       => (string) $row['source_id'],
			'source_revision' => (int) $row['source_revision'],
			'targets'         => $targets,
		);
	}

	/**
	 * Source-bound groups of one source reference (all lines `{reference}:*`).
	 *
	 * @param string $source_type Source type.
	 * @param string $reference   Source reference.
	 * @return list<array<string, mixed>> Entries of {@see self::find_by_source()}.
	 */
	public function find_by_reference( string $source_type, string $reference ): array {
		if ( '' === $reference || strlen( $reference ) > 190 ) {
			return array();
		}
		$out = array();
		foreach ( $this->db->rows( $this->db->prepare( 'SELECT source_id FROM `' . $this->db->table( 'ccap_group' ) . '` WHERE source_type = %s AND source_id LIKE %s ORDER BY id', $source_type, $this->db->wpdb()->esc_like( $reference . ':' ) . '%' ) ) as $row ) {
			$group = $this->find_by_source( $source_type, (string) $row['source_id'] );
			if ( null !== $group ) {
				$out[] = $group;
			}
		}
		return $out;
	}

	/**
	 * Occupied seats: active + open, unexpired invitations (§4.1).
	 *
	 * @param int $group_id Group.
	 * @return int
	 */
	public function occupied( int $group_id ): int {
		return (int) $this->db->scalar(
			$this->db->prepare(
				'SELECT COUNT(*) FROM `' . $this->db->table( 'ccap_seat' ) . "` WHERE group_id = %d AND (status = 'active' OR (status = 'invited' AND claim_expires_at > %s))",
				$group_id,
				$this->db->now()
			)
		);
	}

	/**
	 * Group name without links, addresses or domains (GS:521-531 behaviour).
	 *
	 * @param string $name Raw name.
	 * @return string
	 */
	public static function sanitize_name( string $name ): string {
		$name = sanitize_text_field( $name );
		$name = (string) preg_replace( '~(https?://\S+|www\.\S+|\S+@\S+|\b[\w-]+(\.[\w-]+)*\.[a-z]{2,}\b)~iu', '', $name );
		return mb_substr( trim( (string) preg_replace( '/\s+/u', ' ', $name ) ), 0, 190 );
	}

	/**
	 * Seat reduction under the group lock (§4.4): open invitations (newest
	 * first), then members (last joined first).
	 *
	 * @param Actor $actor    Actor.
	 * @param int   $group_id Group.
	 * @param int   $seats    New number of seats.
	 * @param bool  $dry_run  Preview only.
	 * @return list<int> Affected seat IDs.
	 */
	private function shrink( Actor $actor, int $group_id, int $seats, bool $dry_run ): array {
		$table    = $this->db->table( 'ccap_seat' );
		$rows     = $this->db->rows(
			$this->db->prepare(
				"SELECT * FROM `{$table}` WHERE group_id = %d AND (status = 'active' OR (status = 'invited' AND claim_expires_at > %s)) ORDER BY (status = 'active'), COALESCE(claimed_at, invited_at) DESC, id DESC",
				$group_id,
				$this->db->now()
			)
		);
		$excess   = max( 0, count( $rows ) - $seats );
		$affected = array_slice( $rows, 0, $excess );
		if ( ! $dry_run ) {
			// PB-RV1-03: the new seat count is stored before any seat ends.
			$this->update_group_locked( $group_id, array( 'seats' => $seats ) );
			foreach ( $affected as $seat ) {
				$this->end_seat( $actor, $seat, 'group_seats_reduced' );
			}
			$this->db->transaction( fn() => $this->group_event( $group_id, 'group.seats_changed', $actor ) );
		}
		return array_map( static fn( array $s ): int => (int) $s['id'], $affected );
	}

	/**
	 * Change fields of a group row that only change under the group lock
	 * (`seats`, `status`; PB-RV1-02/-03). Writers without the lock (rename,
	 * claim policy, link) also raise `row_version`, so a lost CAS re-reads the
	 * version and tries again; after {@see self::CAS_RETRIES} lost attempts the
	 * caller gets `ccap_conflict` before anything else changed.
	 *
	 * @param int                  $group_id Group.
	 * @param array<string, mixed> $data     Column => value.
	 * @return void
	 * @throws CourseException `ccap_conflict`.
	 */
	private function update_group_locked( int $group_id, array $data ): void {
		$table = $this->db->table( 'ccap_group' );
		for ( $attempt = 1; $attempt <= self::CAS_RETRIES; $attempt++ ) {
			$version = $this->db->scalar( $this->db->prepare( "SELECT row_version FROM `{$table}` WHERE id = %d", $group_id ) );
			if ( null === $version ) {
				break;
			}
			if ( $this->db->compare_and_swap( 'ccap_group', $group_id, (int) $version, $data ) ) {
				return;
			}
		}
		throw new CourseException( 'ccap_conflict', 'Concurrent change, please retry.', 409 );
	}

	/**
	 * Group status under the group lock (§4.5), passed on to the seat grants.
	 *
	 * @param Actor  $actor    Actor.
	 * @param int    $group_id Group.
	 * @param string $status   active|suspended|revoked.
	 * @return void
	 */
	private function apply_status( Actor $actor, int $group_id, string $status ): void {
		// PB-RV1-02: the group status is stored before any seat grant follows it.
		$this->update_group_locked( $group_id, array( 'status' => $status ) );
		$grants = $this->db->rows(
			$this->db->prepare(
				'SELECT g.id, g.status, g.manual_override FROM `' . $this->db->table( 'ccap_grant' ) . '` g JOIN `' . $this->db->table( 'ccap_seat' ) . "` s ON s.id = g.seat_id WHERE s.group_id = %d AND s.status = 'active' AND g.source_type = 'group_seat'",
				$group_id
			)
		);
		foreach ( $grants as $grant ) {
			if ( null !== $grant['manual_override'] && 'revoked' !== $status ) {
				continue;
			}
			$map = array(
				'suspended' => array( GrantTransitions::SUSPENDED, 'group_suspended' ),
				'active'    => array( GrantTransitions::ACTIVE, 'group_resumed' ),
				'revoked'   => array( GrantTransitions::REVOKED, 'group_revoked' ),
			);
			$this->grants->transition( $actor, (int) $grant['id'], $map[ $status ][0], $map[ $status ][1] );
		}
		$this->db->transaction( fn() => $this->group_event( $group_id, 'group.status_changed', $actor ) );
	}

	/**
	 * Reinstatement under the group lock (§4.8): new source revision, seat
	 * grants ended with `group_revoked` in the old revision are renewed while
	 * still valid.
	 *
	 * @param Actor $actor    Actor.
	 * @param int   $group_id Ended group.
	 * @return array{revision: int, grants: int, skipped: int}
	 * @throws CourseException `ccap_conflict` when the group is not ended.
	 */
	private function reinstate_locked( Actor $actor, int $group_id ): array {
		// Re-read under the lock: a parallel reinstatement must not create a second revision.
		$group = (array) $this->relations->row( 'ccap_group', $group_id );
		if ( 'revoked' !== ( $group['status'] ?? '' ) ) {
			throw new CourseException( 'ccap_conflict', 'Only an ended group can be reinstated.', 409 );
		}
		$old      = (int) $group['source_revision'];
		$revision = $old + 1;
		$this->db->transaction(
			function ( Database $db ) use ( $group, $group_id, $revision, $actor ): void {
				if ( ! $db->compare_and_swap(
					'ccap_group',
					$group_id,
					(int) $group['row_version'],
					array(
						'status'          => 'active',
						'source_revision' => $revision,
					)
				) ) {
					throw new CourseException( 'ccap_conflict', 'Concurrent change, please retry.', 409 );
				}
				$this->group_event( $group_id, 'group.reinstated', $actor );
			}
		);
		$ended   = $this->db->rows(
			$this->db->prepare(
				'SELECT g.id, g.valid_until, g.valid_until_locked FROM `' . $this->db->table( 'ccap_grant' ) . '` g JOIN `' . $this->db->table( 'ccap_seat' ) . "` s ON s.id = g.seat_id WHERE s.group_id = %d AND s.status = 'active' AND s.user_id IS NOT NULL AND g.source_type = 'group_seat' AND g.status = 'revoked' AND g.revocation_reason = 'group_revoked' AND g.source_revision = %d ORDER BY g.id",
				$group_id,
				$old
			)
		);
		$now     = $this->db->now();
		$renewed = 0;
		$skipped = 0;
		foreach ( $ended as $grant ) {
			$until = 1 === (int) $grant['valid_until_locked'] ? $grant['valid_until'] : $group['valid_until'];
			if ( null !== $until && (string) $until < $now ) {
				++$skipped;
				continue;
			}
			$this->grants->reactivate( $actor, (int) $grant['id'], 'reinstated', null === $until ? null : (string) $until );
			++$renewed;
		}
		return array(
			'revision' => $revision,
			'grants'   => $renewed,
			'skipped'  => $skipped,
		);
	}

	/**
	 * Seat grants for every group target (G-03, `group_seat`).
	 *
	 * @param array<string, mixed> $group   Group row.
	 * @param int                  $seat_id Seat.
	 * @param int                  $user_id Learner.
	 * @param Actor                $actor   Actor.
	 * @return void
	 */
	private function seat_grants( array $group, int $seat_id, int $user_id, Actor $actor ): void {
		$targets = $this->db->rows( $this->db->prepare( 'SELECT course_id, module_id, scopes FROM `' . $this->db->table( 'ccap_group_course' ) . '` WHERE group_id = %d ORDER BY id', (int) $group['id'] ) );
		foreach ( $targets as $target ) {
			$this->grants->create(
				array(
					'user_id'         => $user_id,
					'course_id'       => (int) $target['course_id'],
					'module_id'       => (int) $target['module_id'],
					'scopes'          => (string) $target['scopes'],
					'source_type'     => 'group_seat',
					'source_id'       => (string) $group['uid'],
					'source_line'     => (string) $seat_id,
					'source_revision' => (int) $group['source_revision'],
					'seat_id'         => $seat_id,
					'status'          => GrantTransitions::ACTIVE,
					'valid_until'     => $group['valid_until'],
					'renewal_mode'    => 'parallel',
				),
				$actor,
				'seat_claimed'
			);
		}
	}

	/**
	 * End a seat and revoke its grants.
	 *
	 * @param Actor                $actor  Actor.
	 * @param array<string, mixed> $seat   Seat row.
	 * @param string               $reason Reason code.
	 * @return void
	 */
	private function end_seat( Actor $actor, array $seat, string $reason ): void {
		$now = $this->db->now();
		$this->db->execute(
			$this->db->prepare(
				'UPDATE `' . $this->db->table( 'ccap_seat' ) . "` SET status = 'removed', removed_at = %s, invite_email = NULL, claim_token_hash = NULL, updated_at = %s WHERE id = %d AND status IN ('invited', 'active')",
				$now,
				$now,
				(int) $seat['id']
			)
		);
		$grants = $this->db->rows( $this->db->prepare( 'SELECT id FROM `' . $this->db->table( 'ccap_grant' ) . "` WHERE seat_id = %d AND status NOT IN ('revoked', 'expired')", (int) $seat['id'] ) );
		foreach ( $grants as $grant ) {
			$this->grants->transition( $actor, (int) $grant['id'], GrantTransitions::REVOKED, $reason );
		}
		$this->db->transaction( fn() => $this->seat_event( (int) $seat['group_id'], (int) $seat['id'], 'seat.removed', $actor, (int) ( $seat['user_id'] ?? 0 ) ) );
		do_action( 'course_captain_policy_changed' );
	}

	/**
	 * Active seat of a user in a group.
	 *
	 * @param int $group_id Group.
	 * @param int $user_id  User.
	 * @return int|null
	 */
	private function active_seat( int $group_id, int $user_id ): ?int {
		$id = $this->db->scalar( $this->db->prepare( 'SELECT id FROM `' . $this->db->table( 'ccap_seat' ) . "` WHERE group_id = %d AND user_id = %d AND status = 'active'", $group_id, $user_id ) );
		return null === $id ? null : (int) $id;
	}

	/**
	 * Run under the group lock (≤ 2 s, else `ccap_group_busy`).
	 *
	 * @template T
	 * @param int           $group_id Group.
	 * @param callable(): T $work  Work.
	 * @return T
	 * @throws CourseException When the lock is busy.
	 */
	private function locked( int $group_id, callable $work ) {
		$lock  = NamedLock::for_key( $this->db, 'group-seats:' . $group_id );
		$state = $lock->acquire( self::LOCK_WAIT );
		if ( NamedLock::BUSY === $state ) {
			throw new CourseException( 'ccap_group_busy', 'Group is busy, please retry.', 409 );
		}
		try {
			// Without GET_LOCK the recount after insert keeps the limit (SEAT-006).
			return $work();
		} finally {
			$lock->release();
			do_action( 'course_captain_policy_changed' );
		}
	}

	/**
	 * New token: 256 bit, base64url with type prefix (§1.2).
	 *
	 * @param string $prefix cci|ccg.
	 * @return string
	 */
	private static function token( string $prefix ): string {
		return $prefix . '_' . rtrim( strtr( base64_encode( random_bytes( self::TOKEN_BYTES ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Token encoding.
	}

	/**
	 * Outbox event of a group.
	 *
	 * @param int    $group_id Group.
	 * @param string $type     Event type.
	 * @param Actor  $actor    Actor.
	 * @return void
	 */
	private function group_event( int $group_id, string $type, Actor $actor ): void {
		$group = (array) $this->relations->row( 'ccap_group', $group_id );
		Outbox::record(
			$this->db,
			$type,
			'seat',
			(string) $group['uid'],
			(int) $group['row_version'] + 1,
			array(
				'status' => $group['status'],
				'seats'  => (int) $group['seats'],
			),
			array(
				'actor_type' => $actor->is_system() ? 'system' : 'user',
				'actor_ref'  => $actor->key(),
			)
		);
	}

	/**
	 * Outbox event of a seat (never an address).
	 *
	 * @param int    $group_id Group.
	 * @param int    $seat_id  Seat.
	 * @param string $type     Event type.
	 * @param Actor  $actor    Actor.
	 * @param int    $user_id  Learner (0 before claim).
	 * @return void
	 */
	private function seat_event( int $group_id, int $seat_id, string $type, Actor $actor, int $user_id ): void {
		$group = (array) $this->relations->row( 'ccap_group', $group_id );
		Outbox::record(
			$this->db,
			$type,
			'seat',
			(string) $group['uid'],
			$seat_id,
			array( 'seat_id' => $seat_id ),
			array(
				'user_id'      => $user_id,
				'actor_type'   => $actor->is_system() ? 'system' : 'user',
				'actor_ref'    => $actor->key(),
				'privacy_tags' => array( 'personal_ref' ),
			)
		);
	}
}
