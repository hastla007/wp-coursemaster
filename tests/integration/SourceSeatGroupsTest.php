<?php
/**
 * E-462: optional desired-grant keys `reactivate_after`/`reactivate_reason`
 * and the mapper result key `groups` (source-bound seat groups applied by
 * the reconciler through GroupService::sync_source_group()).
 *
 * Test catalogue SSG-001…SSG-006, documented in docs/r3/R3-02-nachweis.md.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Access\GrantReconciler;
use CourseCaptain\Access\GrantService;
use CourseCaptain\Access\GroupService;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Event\AuditIdentity;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Relations;
use CourseCaptain\Storage\Database;
use CourseCaptain\Tests\Support\LifecycleSource;

/**
 * Real tables, the real reconciler and group service; the source is the
 * test-only {@see LifecycleSource}.
 *
 * @group R3-02
 * @group E-462
 */
final class SourceSeatGroupsTest extends SchemaTestCase {

	/**
	 * Admin.
	 *
	 * @var int
	 */
	private int $admin;

	/**
	 * Learner (subject of the source object, group owner).
	 *
	 * @var int
	 */
	private int $learner;

	/**
	 * Course.
	 *
	 * @var int
	 */
	private int $course;

	/**
	 * Source under test.
	 *
	 * @var LifecycleSource
	 */
	private LifecycleSource $source;

	/**
	 * Fixture.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		$this->admin   = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->learner = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->course  = (int) wp_insert_post(
			array(
				'post_type'   => 'ccap_course',
				'post_status' => 'publish',
				'post_title'  => 'Seat course',
				'post_author' => $this->admin,
			)
		);
		$this->source  = new LifecycleSource();
		PolicyService::flush();
	}

	/**
	 * Change the source object and reconcile it.
	 *
	 * @param string               $reference Reference.
	 * @param array<string, mixed> $fields    Changed fields.
	 * @return array{created: int, changed: int, ignored: int, stale: bool, no_change: bool}
	 */
	private function change( string $reference, array $fields ): array {
		if ( null === $this->source->snapshot( $reference ) ) {
			$fields += array(
				'user_id' => $this->learner,
				'courses' => array( $this->course ),
			);
		}
		$this->source->put( $reference, $fields );
		return GrantReconciler::current()->reconcile( $this->source, $this->source, $reference );
	}

	/**
	 * Desired group of a source line.
	 *
	 * @param string               $status Target status.
	 * @param int                  $seats  Seats.
	 * @param array<string, mixed> $extra  Further keys.
	 * @return array<string, mixed>
	 */
	private function seat_group( string $status, int $seats, array $extra = array() ): array {
		return $extra + array(
			'source_line'   => 'line1',
			'owner_user_id' => $this->learner,
			'name'          => 'Team seats',
			'seats'         => $seats,
			'targets'       => array(
				array(
					'course_id' => $this->course,
					'module_id' => 0,
					'scopes'    => 'all',
				),
			),
			'target_status' => $status,
			'reason_code'   => 'source_' . $status,
			'valid_until'   => null,
		);
	}

	/**
	 * Row count.
	 *
	 * @param string $table Table without prefix.
	 * @param string $where Condition (trusted SQL).
	 * @return int
	 */
	private static function rows_in( string $table, string $where = '1=1' ): int {
		$db = Database::current();
		return (int) $db->scalar( 'SELECT COUNT(*) FROM `' . $db->table( $table ) . '` WHERE ' . $where );
	}

	/**
	 * Group row of a source line.
	 *
	 * @param string $source_id `{reference}:{line}`.
	 * @return array<string, mixed>
	 */
	private function group( string $source_id ): array {
		$db = Database::current();
		return (array) $db->row( $db->prepare( 'SELECT * FROM `' . $db->table( 'ccap_group' ) . "` WHERE source_type = 'lifecycle' AND source_id = %s", $source_id ) );
	}

	/**
	 * Grants of a source object as `status@revision`.
	 *
	 * @param string $reference Reference.
	 * @return list<string>
	 */
	private function grants( string $reference ): array {
		$db = Database::current();
		return array_map(
			static fn( array $row ): string => $row['status'] . '@' . $row['source_revision'],
			$db->rows( $db->prepare( 'SELECT status, source_revision FROM `' . $db->table( 'ccap_grant' ) . "` WHERE source_type = 'lifecycle' AND source_id = %s ORDER BY source_revision", $reference ) )
		);
	}

	/**
	 * Latest grant row of a source object.
	 *
	 * @param string $reference Reference.
	 * @return array<string, mixed>
	 */
	private function grant( string $reference ): array {
		$db = Database::current();
		return (array) $db->row( $db->prepare( 'SELECT * FROM `' . $db->table( 'ccap_grant' ) . "` WHERE source_type = 'lifecycle' AND source_id = %s ORDER BY source_revision DESC LIMIT 1", $reference ) );
	}

	/**
	 * Effective view access.
	 *
	 * @param int $user User.
	 * @return bool
	 */
	private function access( int $user ): bool {
		PolicyService::flush();
		return 'ok' === ( new Relations( Database::current() ) )->effective_access( $user, $this->course, 0, 'view' );
	}

	/**
	 * Audit rows of an action on a group.
	 *
	 * @param string $action   Action.
	 * @param int    $group_id Group.
	 * @return list<array<string, mixed>>
	 */
	private function audit( string $action, int $group_id ): array {
		$db = Database::current();
		return $db->rows( $db->prepare( 'SELECT reason, context FROM `' . $db->table( 'ccap_audit_log' ) . "` WHERE action = %s AND object_type = 'group' AND object_id = %s ORDER BY id", $action, (string) $group_id ) );
	}

	/**
	 * Members who claimed a seat of the group (in claim order).
	 *
	 * @param int $group_id Group.
	 * @param int $invited  Invitations.
	 * @param int $claimed  Of which claimed.
	 * @return list<int>
	 */
	private function fill( int $group_id, int $invited, int $claimed ): array {
		$members = array();
		for ( $i = 0; $i < $invited; $i++ ) {
			$invite = GroupService::current()->invite( Actor::user( $this->learner ), $group_id, 'seat' . $i . '@example.org' );
			self::assertIsArray( $invite );
			if ( $i < $claimed ) {
				$member = (int) self::factory()->user->create();
				GroupService::current()->claim( Actor::user( $member ), $invite['token'] );
				$members[] = $member;
			}
		}
		return $members;
	}

	/**
	 * SSG-001: `reactivate_after` limits `reactivate` to the listed
	 * revocation reasons; `reactivate_reason` names the new revision. A
	 * manual revocation is never undone by the source.
	 *
	 * @group SSG-001
	 */
	public function test_SSG_001_selective_reactivation(): void {
		$this->source->reactivate        = true;
		$this->source->reactivate_after  = array( 'source_withdrawn' );
		$this->source->reactivate_reason = 'source_restored';
		$this->change( 'a', array( 'status' => 'running' ) );
		$this->change( 'a', array( 'status' => 'withdrawn' ) );
		self::assertSame( 'source_withdrawn', $this->grant( 'a' )['revocation_reason'] );

		$back = $this->change( 'a', array( 'status' => 'running' ) );
		self::assertSame( 1, $back['created'] );
		self::assertSame( array( 'revoked@1', 'active@2' ), $this->grants( 'a' ) );
		self::assertTrue( $this->access( $this->learner ) );
		$db = Database::current();
		self::assertSame(
			'source_restored',
			$db->scalar( $db->prepare( 'SELECT reason_code FROM `' . $db->table( 'ccap_grant_event' ) . "` WHERE grant_id = %d AND event_type = 'created'", (int) $this->grant( 'a' )['id'] ) )
		);

		// Expired is not on the list: no reactivation.
		$this->change( 'a', array( 'status' => 'lapsed' ) );
		$again = $this->change( 'a', array( 'status' => 'running' ) );
		self::assertSame( array( 0, 1 ), array( $again['created'], $again['ignored'] ) );
		self::assertSame( array( 'revoked@1', 'expired@2' ), $this->grants( 'a' ) );

		// Manual revocation by an operator stays.
		$this->change( 'b', array( 'status' => 'running' ) );
		GrantService::current()->transition( Actor::user( $this->admin ), (int) $this->grant( 'b' )['id'], 'revoked', 'operator_revoked', true );
		$manual = $this->change( 'b', array( 'status' => 'running' ) );
		self::assertSame( 0, $manual['created'] );
		self::assertSame( array( 'revoked@1' ), $this->grants( 'b' ) );
		self::assertSame( 'operator_revoked', $this->grant( 'b' )['revocation_reason'] );

		// Without `reactivate_after` every ended grant is reactivated as before (E-482).
		$this->source->reactivate_after  = null;
		$this->source->reactivate_reason = null;
		self::assertSame( 1, $this->change( 'b', array( 'status' => 'running' ) )['created'] );
		self::assertSame( array( 'revoked@1', 'active@2' ), $this->grants( 'b' ) );
	}

	/**
	 * SSG-002: a `groups` entry creates one source-bound group on the first
	 * `active` state (key `{reference}:{line}`, owner, seats, targets);
	 * repeated syncs are idempotent; non-active first states and invalid
	 * specs create nothing.
	 *
	 * @group SSG-002
	 */
	public function test_SSG_002_group_created_once(): void {
		$first = $this->change(
			'g',
			array(
				'status' => 'running',
				'groups' => array( $this->seat_group( 'active', 3 ) ),
			)
		);
		self::assertSame( 2, $first['created'], 'grant of the subject and the group' );
		$group = $this->group( 'g:line1' );
		self::assertSame( 3, (int) $group['seats'] );
		self::assertSame( $this->learner, (int) $group['owner_user_id'] );
		self::assertSame( 'active', $group['status'] );
		self::assertSame( 'Team seats', $group['name'] );
		self::assertCount( 1, $this->audit( 'group.created', (int) $group['id'] ) );

		$repeat = $this->change( 'g', array( 'status' => 'running' ) );
		self::assertSame( array( 0, 0 ), array( $repeat['created'], $repeat['changed'] ) );
		self::assertSame( 1, self::rows_in( 'ccap_group', "source_type = 'lifecycle'" ) );

		$this->change(
			'h',
			array(
				'status' => 'running',
				'groups' => array(
					$this->seat_group( 'suspended', 3 ),
					$this->seat_group( 'active', 0, array( 'source_line' => 'zero' ) ),
					$this->seat_group( 'active', 2, array( 'source_line' => 'nowhere', 'targets' => array( array( 'course_id' => 999999 ) ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
					$this->seat_group( 'pending', 2, array( 'source_line' => 'unknown' ) ),
				),
			)
		);
		self::assertSame( 1, self::rows_in( 'ccap_group', "source_type = 'lifecycle'" ), 'no group from suspended, zero seats, unknown course or unknown status' );
	}

	/**
	 * SSG-003: fewer seats end open invitations first, then the last joined
	 * member (R0-09 §4.4); more seats only raise the limit; both audited
	 * as `group.seats_changed`.
	 *
	 * @group SSG-003
	 */
	public function test_SSG_003_seat_reduction(): void {
		$this->change(
			'g',
			array(
				'status' => 'running',
				'groups' => array( $this->seat_group( 'active', 4 ) ),
			)
		);
		$group_id = (int) $this->group( 'g:line1' )['id'];
		$members  = $this->fill( $group_id, 4, 3 );
		foreach ( $members as $member ) {
			self::assertTrue( $this->access( $member ) );
		}

		$fewer = $this->change( 'g', array( 'groups' => array( $this->seat_group( 'active', 2 ) ) ) );
		self::assertSame( 1, $fewer['changed'] );
		self::assertSame( 2, (int) $this->group( 'g:line1' )['seats'] );
		self::assertTrue( $this->access( $members[0] ) );
		self::assertTrue( $this->access( $members[1] ) );
		self::assertFalse( $this->access( $members[2] ), 'last joined loses the seat' );
		self::assertSame( 0, self::rows_in( 'ccap_seat', "group_id = {$group_id} AND status = 'invited'" ), 'open invitation ended first' );

		self::assertSame( 1, $this->change( 'g', array( 'groups' => array( $this->seat_group( 'active', 5 ) ) ) )['changed'] );
		self::assertSame( 5, (int) $this->group( 'g:line1' )['seats'] );
		self::assertFalse( $this->access( $members[2] ), 'more seats do not bring a removed member back' );
		$audit = $this->audit( 'group.seats_changed', $group_id );
		self::assertCount( 2, $audit );
		self::assertSame( 'source_active', $audit[0]['reason'] );
	}

	/**
	 * SSG-004: the group status is passed on to the seat grants; an ended
	 * group comes back only with `reactivate`, as a new source revision
	 * (E-29) that renews the seat grants.
	 *
	 * @group SSG-004
	 */
	public function test_SSG_004_status_and_reinstatement(): void {
		$this->change(
			'g',
			array(
				'status' => 'running',
				'groups' => array( $this->seat_group( 'active', 2 ) ),
			)
		);
		$group_id   = (int) $this->group( 'g:line1' )['id'];
		[ $member ] = $this->fill( $group_id, 1, 1 );
		self::assertTrue( $this->access( $member ) );

		self::assertSame( 1, $this->change( 'g', array( 'groups' => array( $this->seat_group( 'suspended', 2 ) ) ) )['changed'] );
		self::assertSame( 'suspended', $this->group( 'g:line1' )['status'] );
		self::assertFalse( $this->access( $member ) );

		$this->change( 'g', array( 'groups' => array( $this->seat_group( 'active', 2 ) ) ) );
		self::assertSame( 'active', $this->group( 'g:line1' )['status'] );
		self::assertTrue( $this->access( $member ) );

		$this->change( 'g', array( 'groups' => array( $this->seat_group( 'revoked', 2 ) ) ) );
		self::assertSame( 'revoked', $this->group( 'g:line1' )['status'] );
		self::assertFalse( $this->access( $member ) );
		self::assertSame( 0, $this->change( 'g', array( 'groups' => array( $this->seat_group( 'revoked', 2 ) ) ) )['changed'], 'no second end' );

		$plain = $this->change( 'g', array( 'groups' => array( $this->seat_group( 'active', 2 ) ) ) );
		self::assertSame( 0, $plain['changed'], 'no reinstatement without reactivate' );
		self::assertSame( 'revoked', $this->group( 'g:line1' )['status'] );

		$back = $this->change( 'g', array( 'groups' => array( $this->seat_group( 'active', 2, array( 'reactivate' => true ) ) ) ) );
		self::assertSame( 1, $back['changed'] );
		$group = $this->group( 'g:line1' );
		self::assertSame( 'active', $group['status'] );
		self::assertSame( 2, (int) $group['source_revision'] );
		self::assertTrue( $this->access( $member ) );
		self::assertCount( 1, $this->audit( 'group.reinstated', $group_id ) );
	}

	/**
	 * SSG-005: a changed subject of the source becomes the new owner, audited
	 * with `source_subject_changed`; an unknown user is ignored.
	 *
	 * @group SSG-005
	 */
	public function test_SSG_005_owner_change(): void {
		$this->change(
			'g',
			array(
				'status' => 'running',
				'groups' => array( $this->seat_group( 'active', 2 ) ),
			)
		);
		$group_id = (int) $this->group( 'g:line1' )['id'];
		$other    = (int) self::factory()->user->create();

		self::assertSame( 0, $this->change( 'g', array( 'groups' => array( $this->seat_group( 'active', 2, array( 'owner_user_id' => 999999 ) ) ) ) )['changed'] );
		self::assertSame( $this->learner, (int) $this->group( 'g:line1' )['owner_user_id'] );

		self::assertSame( 1, $this->change( 'g', array( 'groups' => array( $this->seat_group( 'active', 2, array( 'owner_user_id' => $other ) ) ) ) )['changed'] );
		self::assertSame( $other, (int) $this->group( 'g:line1' )['owner_user_id'] );
		$audit = $this->audit( 'group.owner_changed', $group_id );
		self::assertCount( 1, $audit );
		self::assertSame( 'source_subject_changed', $audit[0]['reason'] );
		$context = (array) json_decode( (string) $audit[0]['context'], true );
		self::assertSame( AuditIdentity::ref_for( Database::current(), $this->learner ), $context['previous_owner'], 'pseudonymised' );
		self::assertSame( AuditIdentity::ref_for( Database::current(), $other ), $context['owner'] );
	}

	/**
	 * SSG-006: only system/connector actors may sync source groups; the
	 * source type `manual` and invalid keys are refused; an unknown status
	 * changes nothing.
	 *
	 * @group SSG-006
	 */
	public function test_SSG_006_rights_and_guards(): void {
		$service = GroupService::current();
		$spec    = $this->seat_group( 'active', 2 );
		try {
			$service->sync_source_group( Actor::user( $this->admin ), 'lifecycle', 'x:line1', $spec );
			self::fail( 'user actor accepted' );
		} catch ( CourseException $e ) {
			self::assertSame( 'ccap_forbidden', $e->error_code );
			self::assertSame( 403, $e->status );
		}
		foreach ( array( array( 'manual', 'x:1' ), array( 'Bad-Type', 'x:1' ), array( 'lifecycle', '' ), array( 'lifecycle', str_repeat( 'x', 192 ) ) ) as [ $type, $id ] ) {
			try {
				$service->sync_source_group( Actor::cron(), $type, $id, $spec );
				self::fail( 'invalid source accepted: ' . $type );
			} catch ( CourseException $e ) {
				self::assertSame( 'ccap_invalid_param', $e->error_code );
				self::assertSame( 422, $e->status );
			}
		}
		self::assertSame( 'unchanged', $service->sync_source_group( Actor::cron(), 'lifecycle', 'x:1', array( 'target_status' => 'pending' ) + $spec ) );
		self::assertSame( 0, self::rows_in( 'ccap_group', "source_type = 'lifecycle'" ) );
		self::assertSame( 'created', $service->sync_source_group( Actor::cron(), 'lifecycle', 'x:1', $spec ) );
		self::assertSame( 'unchanged', $service->sync_source_group( Actor::cron(), 'lifecycle', 'x:1', $spec ) );
	}
}
