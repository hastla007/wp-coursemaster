<?php
/**
 * E-482: desired-grant contract of the reconciler — target `expired`,
 * opt-in `reactivate` and `sync_valid_until`, no second end.
 *
 * Test catalogue SDG-001…SDG-005, documented in docs/r3/R3-20-nachweis.md.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Access\GrantReconciler;
use CourseCaptain\Access\GrantService;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Relations;
use CourseCaptain\Storage\Database;
use CourseCaptain\Tests\Support\LifecycleSource;

/**
 * Real tables and the real reconciler; the source is the test-only
 * {@see LifecycleSource}.
 *
 * @group R3-20
 * @group E-482
 */
final class SourceDesiredGrantsTest extends SchemaTestCase {

	/**
	 * End date used by the fixture (UTC).
	 */
	private const END = '2030-06-30 12:00:00';

	/**
	 * Admin.
	 *
	 * @var int
	 */
	private int $admin;

	/**
	 * Learner.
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
				'post_title'  => 'Lifecycle course',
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
	 * Grant events of a source object: `type:from>to:reason`.
	 *
	 * @param string $reference Reference.
	 * @return list<string>
	 */
	private function events( string $reference ): array {
		$db   = Database::current();
		$rows = $db->rows( $db->prepare( 'SELECT e.event_type, e.from_status, e.to_status, e.reason_code FROM `' . $db->table( 'ccap_grant_event' ) . '` e JOIN `' . $db->table( 'ccap_grant' ) . "` g ON g.id = e.grant_id WHERE g.source_type = 'lifecycle' AND g.source_id = %s ORDER BY e.id", $reference ) );
		return array_map( static fn( array $r ): string => $r['event_type'] . ':' . (string) $r['from_status'] . '>' . (string) $r['to_status'] . ':' . $r['reason_code'], $rows );
	}

	/**
	 * Outbox event types of the grants of a source object.
	 *
	 * @return list<string>
	 */
	private function outbox(): array {
		$db = Database::current();
		return array_column( $db->rows( 'SELECT event_type FROM `' . $db->table( 'ccap_outbox_event' ) . "` WHERE event_type LIKE 'grant.%' ORDER BY id" ), 'event_type' );
	}

	/**
	 * Effective view access of the learner.
	 *
	 * @return bool
	 */
	private function access(): bool {
		PolicyService::flush();
		return 'ok' === ( new Relations( Database::current() ) )->effective_access( $this->learner, $this->course, 0, 'view' );
	}

	/**
	 * SDG-001: without the opt-in keys a mapper behaves as before; the new
	 * target `expired` ends a grant (outbox `grant.expired`), `active` on
	 * an ended grant is refused (`ignored`, E-29), and first states that
	 * end or suspend create nothing.
	 *
	 * @group SDG-001
	 */
	public function test_SDG_001_target_expired_without_opt_in_keys(): void {
		self::assertSame( 1, $this->change( 'a', array( 'status' => 'running' ) )['created'] );
		self::assertTrue( $this->access() );

		self::assertSame( 1, $this->change( 'a', array( 'status' => 'lapsed' ) )['changed'] );
		self::assertSame( array( 'expired@1' ), $this->grants( 'a' ) );
		self::assertFalse( $this->access() );
		self::assertContains( 'grant.expired', $this->outbox() );

		$back = $this->change( 'a', array( 'status' => 'running' ) );
		self::assertSame( array( 0, 0, 1 ), array( $back['created'], $back['changed'], $back['ignored'] ), 'no reactivation without opt-in (E-29)' );
		self::assertSame( array( 'expired@1' ), $this->grants( 'a' ) );
		self::assertFalse( $this->access() );

		// The end date of an existing grant is not taken over without `sync_valid_until`.
		$this->change( 'b', array( 'status' => 'running' ) );
		self::assertSame(
			0,
			$this->change(
				'b',
				array(
					'status' => 'ending',
					'end'    => self::END,
				)
			)['changed']
		);
		self::assertNull( $this->grant( 'b' )['valid_until'] );

		foreach ( array( 'paused', 'lapsed', 'withdrawn' ) as $status ) {
			$result = $this->change( 'first-' . $status, array( 'status' => $status ) );
			self::assertSame( 0, $result['created'], $status );
			self::assertSame( array(), $this->grants( 'first-' . $status ), $status );
		}

		self::assertSame(
			array(
				'created:>active:source_running',
				'status_changed:active>expired:source_lapsed',
				'ignored:expired>active:source_running',
			),
			$this->events( 'a' )
		);
	}

	/**
	 * SDG-002: an ended grant is never ended again — `expired`/`revoked`
	 * on an `expired` or `revoked` grant changes and logs nothing.
	 *
	 * @group SDG-002
	 */
	public function test_SDG_002_no_second_end(): void {
		$this->change( 'a', array( 'status' => 'running' ) );
		$this->change( 'a', array( 'status' => 'lapsed' ) );
		$before = $this->events( 'a' );
		foreach ( array( 'withdrawn', 'lapsed' ) as $status ) {
			$result = $this->change( 'a', array( 'status' => $status ) );
			self::assertSame( array( 0, 0, 0 ), array( $result['created'], $result['changed'], $result['ignored'] ), $status );
		}
		self::assertSame( array( 'expired@1' ), $this->grants( 'a' ) );
		self::assertSame( $before, $this->events( 'a' ), 'no ignored noise' );

		$this->change( 'b', array( 'status' => 'running' ) );
		$this->change( 'b', array( 'status' => 'withdrawn' ) );
		self::assertSame( 'source_withdrawn', $this->grant( 'b' )['revocation_reason'] );
		self::assertSame( 0, $this->change( 'b', array( 'status' => 'lapsed' ) )['changed'] );
		self::assertSame( array( 'revoked@1' ), $this->grants( 'b' ) );
		self::assertCount( 2, $this->events( 'b' ) );
	}

	/**
	 * SDG-003: `reactivate` turns `active` on an ended grant into a new
	 * source revision (E-29, reason `reactivated`); the ended revision
	 * stays; the end date of the target is carried over.
	 *
	 * @group SDG-003
	 */
	public function test_SDG_003_reactivate_as_new_revision(): void {
		$this->source->reactivate = true;
		$this->change( 'a', array( 'status' => 'running' ) );
		$this->change( 'a', array( 'status' => 'lapsed' ) );

		$back = $this->change( 'a', array( 'status' => 'running' ) );
		self::assertSame( array( 1, 0 ), array( $back['created'], $back['ignored'] ) );
		self::assertSame( array( 'expired@1', 'active@2' ), $this->grants( 'a' ) );
		self::assertTrue( $this->access() );
		self::assertSame( '3', (string) $this->grant( 'a' )['source_seq'], 'source revision stored as source_seq' );

		$this->change( 'a', array( 'status' => 'withdrawn' ) );
		self::assertSame( array( 'expired@1', 'revoked@2' ), $this->grants( 'a' ) );
		self::assertFalse( $this->access() );

		$this->change(
			'a',
			array(
				'status' => 'ending',
				'end'    => self::END,
			)
		);
		self::assertSame( array( 'expired@1', 'revoked@2', 'active@3' ), $this->grants( 'a' ) );
		self::assertSame( self::END, $this->grant( 'a' )['valid_until'] );
		self::assertSame(
			array(
				'created:>active:source_running',
				'status_changed:active>expired:source_lapsed',
				'created:>active:reactivated',
				'status_changed:active>revoked:source_withdrawn',
				'created:>active:reactivated',
			),
			$this->events( 'a' )
		);

		// A stale revision does not reactivate (source_seq).
		$db = Database::current();
		$db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_grant' ) . "` SET source_seq = 99 WHERE source_type = 'lifecycle' AND source_id = %s", 'a' ) );
		self::assertTrue( $this->change( 'a', array( 'status' => 'withdrawn' ) )['stale'] );
		self::assertSame( 'active', $this->grant( 'a' )['status'] );
	}

	/**
	 * SDG-004: `sync_valid_until` lets the source own the end date of an
	 * `active`/`suspended` grant, also back to open; event `extended`,
	 * outbox `grant.extended`; a manual extension (locked end) wins.
	 *
	 * @group SDG-004
	 */
	public function test_SDG_004_source_owned_end_date(): void {
		$this->source->sync_end = true;
		$this->change( 'a', array( 'status' => 'running' ) );
		self::assertNull( $this->grant( 'a' )['valid_until'] );

		$ending = $this->change(
			'a',
			array(
				'status' => 'ending',
				'end'    => self::END,
			)
		);
		self::assertSame( 1, $ending['changed'] );
		self::assertSame( array( 'active', self::END ), array( $this->grant( 'a' )['status'], $this->grant( 'a' )['valid_until'] ) );
		self::assertTrue( $this->access(), 'access until the end' );
		self::assertContains( 'grant.extended', $this->outbox() );

		// Same end again: nothing.
		self::assertSame( 0, $this->change( 'a', array( 'status' => 'ending' ) )['changed'] );

		// Withdrawn cancellation: open again.
		self::assertSame( 1, $this->change( 'a', array( 'status' => 'running' ) )['changed'] );
		self::assertNull( $this->grant( 'a' )['valid_until'] );

		// Suspended → active with an end: status and end in one reconcile.
		$this->change( 'a', array( 'status' => 'paused' ) );
		self::assertSame( 'suspended', $this->grant( 'a' )['status'] );
		$resume = $this->change(
			'a',
			array(
				'status' => 'ending',
				'end'    => '2031-01-31 00:00:00',
			)
		);
		self::assertSame( 1, $resume['changed'] );
		self::assertSame( array( 'active', '2031-01-31 00:00:00' ), array( $this->grant( 'a' )['status'], $this->grant( 'a' )['valid_until'] ) );

		self::assertSame(
			array(
				'created:>active:source_running',
				'extended:active>active:source_ending',
				'extended:active>active:source_running',
				'status_changed:active>suspended:source_paused',
				'status_changed:suspended>active:source_ending',
				'extended:active>active:source_ending',
			),
			$this->events( 'a' )
		);

		// A manual extension locks the end against the source (G-14).
		GrantService::current()->extend( Actor::user( $this->admin ), (int) $this->grant( 'a' )['id'], '2035-12-31 00:00:00', 'Goodwill extension' );
		self::assertSame( 0, $this->change( 'a', array( 'status' => 'running' ) )['changed'] );
		self::assertSame( '2035-12-31 00:00:00', $this->grant( 'a' )['valid_until'] );
	}

	/**
	 * SDG-005: `GrantService::source_validity()` only moves the end of an
	 * `active`/`suspended`, unlocked grant and reports whether it changed;
	 * an unknown source status changes nothing (K-02).
	 *
	 * @group SDG-005
	 */
	public function test_SDG_005_source_validity_guards_and_unknown_status(): void {
		$service = GrantService::current();
		$actor   = Actor::connector( 'lifecycle' );
		$this->change( 'a', array( 'status' => 'running' ) );
		$id = (int) $this->grant( 'a' )['id'];

		self::assertTrue( $service->source_validity( $actor, $id, self::END, 'source_ending' ) );
		self::assertFalse( $service->source_validity( $actor, $id, self::END, 'source_ending' ), 'unchanged end' );
		self::assertTrue( $service->source_validity( $actor, $id, null, 'source_running' ) );
		self::assertFalse( $service->source_validity( $actor, 999999, self::END, 'source_ending' ), 'unknown grant' );

		$this->change( 'a', array( 'status' => 'lapsed' ) );
		self::assertFalse( $service->source_validity( $actor, $id, self::END, 'source_ending' ), 'ended grant' );
		self::assertNull( $this->grant( 'a' )['valid_until'] );

		$events = $this->events( 'a' );
		$result = $this->change( 'a', array( 'status' => 'awaiting_review' ) );
		self::assertTrue( $result['no_change'] );
		self::assertSame( $events, $this->events( 'a' ) );
		self::assertSame( array( 'expired@1' ), $this->grants( 'a' ) );
	}
}
