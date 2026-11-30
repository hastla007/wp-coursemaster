<?php
/**
 * Test-only grant source for the opt-in keys of the desired-grant contract (E-482).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Support;

use CourseCaptain\Access\GrantSourceAdapter;
use CourseCaptain\Access\SourceStatusMapper;

/**
 * Adapter and mapper in one, source type `lifecycle`. One source object
 * (`reference`) holds a user, a neutral status, an optional end date and
 * a list of course IDs; every `put()` raises the revision.
 *
 * Statuses: `running` → active, `ending` → active with `valid_until` =
 * end, `paused` → suspended, `lapsed` → expired, `withdrawn` → revoked,
 * `waiting` → pending, `aborted` → failed (E-503), anything else → no
 * change (K-02). The opt-in keys are switched per
 * instance: `$reactivate` adds `reactivate: true` to `active` targets,
 * `$sync_end` adds `sync_valid_until: true` to `active` targets.
 *
 * R3-02 (E-462): `$reactivate_after`/`$reactivate_reason` are added to
 * `active` targets when set; a source object may carry `groups` (list of
 * desired source-bound seat groups), passed through as the mapper result
 * key `groups` whenever the status is known.
 */
final class LifecycleSource implements GrantSourceAdapter, SourceStatusMapper {

	/**
	 * Mark `active` targets with `reactivate`.
	 *
	 * @var bool
	 */
	public bool $reactivate = false;

	/**
	 * Mark `active` targets with `sync_valid_until`.
	 *
	 * @var bool
	 */
	public bool $sync_end = false;

	/**
	 * `reactivate_after` for `active` targets (null = key not sent).
	 *
	 * @var list<string>|null
	 */
	public ?array $reactivate_after = null;

	/**
	 * `reactivate_reason` for `active` targets (null = key not sent).
	 *
	 * @var string|null
	 */
	public ?string $reactivate_reason = null;

	/**
	 * Source objects by reference.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $objects = array();

	/**
	 * Set (fields of) a source object; raises its revision.
	 *
	 * @param string               $reference Reference.
	 * @param array<string, mixed> $fields    `user_id`, `status`, `end`, `courses`, `groups`.
	 * @return void
	 */
	public function put( string $reference, array $fields ): void {
		$current                     = $this->objects[ $reference ] ?? array(
			'source_type' => $this->source_type(),
			'reference'   => $reference,
			'revision'    => 0,
			'user_id'     => 0,
			'status'      => '',
			'end'         => null,
			'courses'     => array(),
			'groups'      => array(),
		);
		$next                        = array_merge( $current, $fields );
		$next['revision']            = (int) $current['revision'] + 1;
		$this->objects[ $reference ] = $next;
	}

	/**
	 * Source type.
	 *
	 * @return string
	 */
	public function source_type(): string {
		return 'lifecycle';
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
	 */
	public function snapshot( string $reference ): ?array {
		return $this->objects[ $reference ] ?? null;
	}

	/**
	 * Desired grants.
	 *
	 * @param array<string, mixed> $snapshot Snapshot.
	 * @return array{grants: list<array<string, mixed>>, no_change: bool, groups?: list<array<string, mixed>>}
	 */
	public function desired_grants( array $snapshot ): array {
		$status = (string) ( $snapshot['status'] ?? '' );
		$map    = array(
			'running'   => array( 'active', 'source_running', null ),
			'ending'    => array( 'active', 'source_ending', $snapshot['end'] ?? null ),
			'paused'    => array( 'suspended', 'source_paused', null ),
			'lapsed'    => array( 'expired', 'source_lapsed', null ),
			'withdrawn' => array( 'revoked', 'source_withdrawn', null ),
			'waiting'   => array( 'pending', 'source_waiting', null ),
			'aborted'   => array( 'failed', 'source_aborted', null ),
		);
		if ( ! isset( $map[ $status ] ) ) {
			return array(
				'grants'    => array(),
				'no_change' => true,
			);
		}
		[ $target, $reason, $until ] = $map[ $status ];
		$grants                      = array();
		foreach ( (array) $snapshot['courses'] as $course ) {
			$grant = array(
				'source_line'   => 'main',
				'course_id'     => (int) $course,
				'module_id'     => 0,
				'scopes'        => 'all',
				'user_id'       => (int) $snapshot['user_id'],
				'target_status' => $target,
				'reason_code'   => $reason,
				'valid_until'   => $until,
			);
			if ( 'active' === $target && $this->reactivate ) {
				$grant['reactivate'] = true;
			}
			if ( 'active' === $target && $this->sync_end ) {
				$grant['sync_valid_until'] = true;
			}
			if ( 'active' === $target && null !== $this->reactivate_after ) {
				$grant['reactivate_after'] = $this->reactivate_after;
			}
			if ( 'active' === $target && null !== $this->reactivate_reason ) {
				$grant['reactivate_reason'] = $this->reactivate_reason;
			}
			$grants[] = $grant;
		}
		$result = array(
			'grants'    => $grants,
			'no_change' => false,
		);
		if ( array() !== (array) ( $snapshot['groups'] ?? array() ) ) {
			$result['groups'] = array_values( (array) $snapshot['groups'] );
		}
		return $result;
	}
}
