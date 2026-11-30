<?php
/**
 * Maps a source snapshot to desired grants (pure, R0-19 §5.8).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Access;

defined( 'ABSPATH' ) || exit;

/**
 * Desired grant (array): `source_line`, `course_id`, `module_id`,
 * `scopes`, `user_id`, `target_status` (active|pending|suspended|expired|revoked|failed),
 * `reason_code`, `valid_until`; optional `reactivate` and
 * `sync_valid_until` ({@see GrantReconciler}). An unknown source status
 * means `no_change = true`: change nothing (K-02).
 *
 * Optional (R3-02, E-462): desired-grant keys `reactivate_after` and
 * `reactivate_reason`; result key `groups` with source-bound seat groups
 * (`source_line`, `owner_user_id`, `name`, `seats`, `targets`,
 * `target_status` active|suspended|revoked, `reason_code`, `valid_until`,
 * `reactivate`), see {@see GrantReconciler}.
 */
interface SourceStatusMapper {

	/**
	 * Desired grants of a snapshot.
	 *
	 * @param array<string, mixed> $snapshot Snapshot.
	 * @return array{grants: list<array<string, mixed>>, no_change: bool, groups?: list<array<string, mixed>>}
	 */
	public function desired_grants( array $snapshot ): array;
}
