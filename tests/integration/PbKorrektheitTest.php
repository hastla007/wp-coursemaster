<?php
/**
 * Review findings 01.12.2026, slice "pb-korrektheit": audit hash chain under
 * concurrency (PB-RV1-01), group CAS results (PB-RV1-02/-03/-04), group
 * overview queries, detail by ID, pagination and dates (PB-RV3-03/-13/-19).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Access\GroupService;
use CourseCaptain\Admin\GroupsScreen;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Event\AuditChain;
use CourseCaptain\Event\AuditLog;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Settings\Settings;
use CourseCaptain\Storage\Database;

/**
 * Real tables.
 *
 * @group PB-RV1
 * @group PB-RV3
 */
final class PbKorrektheitTest extends SchemaTestCase {

	/**
	 * Admin.
	 *
	 * @var int
	 */
	private int $admin;

	/**
	 * Learners.
	 *
	 * @var list<int>
	 */
	private array $learners = array();

	/**
	 * Course.
	 *
	 * @var int
	 */
	private int $course;

	/**
	 * Query filters added by a test.
	 *
	 * @var list<\Closure>
	 */
	private array $filters = array();

	/**
	 * Fixtures.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		$this->admin = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		for ( $i = 0; $i < 3; $i++ ) {
			$this->learners[] = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		}
		$this->course = (int) wp_insert_post(
			array(
				'post_type'   => 'ccap_course',
				'post_status' => 'publish',
				'post_title'  => 'Course PB',
				'post_author' => $this->admin,
			)
		);
		PolicyService::flush();
		wp_set_current_user( $this->admin );
	}

	/**
	 * Remove the query filters.
	 */
	public function tear_down(): void {
		foreach ( $this->filters as $filter ) {
			remove_filter( 'query', $filter );
		}
		$this->filters = array();
		parent::tear_down();
	}

	/**
	 * Group with members.
	 *
	 * @param int $members Members.
	 * @return array{0: int, 1: list<int>} Group and seats.
	 */
	private function group( int $members ): array {
		Settings::save( Actor::user( $this->admin ), 'enrollment', array( 'groups_enabled' => true ), array( 'groups_enabled' ), Settings::rev( 'enrollment' ) );
		$service = GroupService::current();
		$group   = $service->create( Actor::user( $this->admin ), $this->admin, 'Team PB', 10, array( array( 'course_id' => $this->course ) ), wp_generate_uuid4() );
		$seats   = array();
		for ( $i = 0; $i < $members; $i++ ) {
			$invite = $service->invite( Actor::user( $this->admin ), $group, 'pb' . $i . '@example.org' );
			self::assertIsArray( $invite );
			PolicyService::flush();
			$seats[] = $service->claim( Actor::user( $this->learners[ $i ] ), $invite['token'] );
		}
		PolicyService::flush();
		return array( $group, $seats );
	}

	/**
	 * Simulate a parallel writer without the group lock (rename, claim
	 * policy): right before the CAS on `ccap_group` that sets `$column`, the
	 * row's `row_version` is raised.
	 *
	 * @param string $column Column the CAS sets first.
	 * @param int    $times  How many CAS attempts lose (-1 = all).
	 * @return void
	 */
	private function interfere( string $column, int $times ): void {
		$table  = $GLOBALS['wpdb']->prefix . 'ccap_group';
		$left   = $times;
		$busy   = false;
		$filter = static function ( $query ) use ( &$left, &$busy, $table, $column ) {
			if ( $busy || 0 === $left || ! is_string( $query ) || ! str_starts_with( $query, "UPDATE `{$table}` SET `{$column}` = " ) || 1 !== preg_match( '/WHERE `id` = (\d+) AND `row_version` = /', $query, $m ) ) {
				return $query;
			}
			$busy = true;
			--$left;
			$GLOBALS['wpdb']->query( "UPDATE `{$table}` SET row_version = row_version + 1 WHERE id = " . (int) $m[1] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Test seam.
			$busy = false;
			return $query;
		};
		add_filter( 'query', $filter );
		$this->filters[] = $filter;
	}

	/**
	 * Stop interfering.
	 *
	 * @return void
	 */
	private function stop_interfering(): void {
		foreach ( $this->filters as $filter ) {
			remove_filter( 'query', $filter );
		}
		$this->filters = array();
	}

	/**
	 * Expect a CourseException code.
	 *
	 * @param callable $call Call.
	 * @param string   $code Code.
	 * @return void
	 */
	private static function assertRejected( callable $call, string $code ): void {
		try {
			$call();
			self::fail( 'expected ' . $code );
		} catch ( CourseException $e ) {
			self::assertSame( $code, $e->error_code );
		}
	}

	/**
	 * Group row.
	 *
	 * @param int $group Group.
	 * @return array<string, mixed>
	 */
	private static function group_row( int $group ): array {
		$db = Database::current();
		return (array) $db->row( $db->prepare( 'SELECT * FROM `' . $db->table( 'ccap_group' ) . '` WHERE id = %d', $group ) );
	}

	/**
	 * Count rows.
	 *
	 * @param string $table Table without prefix.
	 * @param string $where Condition (trusted SQL).
	 * @return int
	 */
	private static function count_rows( string $table, string $where ): int {
		$db = Database::current();
		return (int) $db->scalar( 'SELECT COUNT(*) FROM `' . $db->table( $table ) . '` WHERE ' . $where ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Trusted test SQL.
	}

	/**
	 * Statuses of the seat grants of a group.
	 *
	 * @param array $seats Seats.
	 * @phpstan-param list<int> $seats
	 * @return list<string>
	 */
	private static function grant_statuses( array $seats ): array {
		$db = Database::current();
		return array_map( 'strval', $db->wpdb()->get_col( 'SELECT status FROM `' . $db->table( 'ccap_grant' ) . '` WHERE seat_id IN (' . implode( ',', array_map( 'intval', $seats ) ) . ') ORDER BY id' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Integer IDs.
	}

	/**
	 * PB-RV1-01: an audit write inside a transaction whose REPEATABLE-READ
	 * snapshot predates a parallel write chains onto the newest committed
	 * row (chain lock + locking read), so the chain still verifies.
	 *
	 * @group PB-RV1-01
	 */
	public function test_PB_RV1_01_chain_survives_parallel_write_and_old_snapshot(): void {
		$db = Database::current();
		AuditLog::write( $db, Actor::cron(), 'test.first', 'test', '1' );
		$base  = $GLOBALS['wpdb'];
		$other = new \wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$other->set_prefix( $base->base_prefix );
		$other->suppress_errors( true );
		if ( is_multisite() ) {
			$other->set_blog_id( get_current_blog_id() );
		}
		$parallel = new Database( $other );
		$audit    = $db->table( 'ccap_audit_log' );
		$db->transaction(
			static function ( Database $tx ) use ( $parallel, $audit ): void {
				// Consistent read: fixes this transaction's snapshot before the parallel write.
				self::assertSame( '1', $tx->scalar( "SELECT COUNT(*) FROM `{$audit}`" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name.
				AuditLog::write( $parallel, Actor::cron(), 'test.parallel', 'test', '2' );
				AuditLog::write( $tx, Actor::cron(), 'test.old_snapshot', 'test', '3' );
			}
		);
		$other->close();
		$result = AuditChain::verify( $db );
		self::assertSame( 3, $result['epochs'][ AuditLog::EPOCH ]['rows'] );
		self::assertTrue( $result['epochs'][ AuditLog::EPOCH ]['ok'], 'no false chain break, broken at ' . $result['epochs'][ AuditLog::EPOCH ]['broken_at'] );
		self::assertSame( 1, self::count_rows( 'ccap_counter', "name = 'audit_chain:2'" ), 'anchor row of the chain lock' );
	}

	/**
	 * PB-RV1-02: a lost CAS on the group status (parallel rename/claim policy)
	 * is retried with the new version; when it keeps losing, `ccap_conflict`
	 * comes before any seat grant changes.
	 *
	 * @group PB-RV1-02
	 */
	public function test_PB_RV1_02_status_cas_retried_or_conflict_before_grants(): void {
		list( $group, $seats ) = $this->group( 2 );
		$service               = GroupService::current();
		$events                = self::count_rows( 'ccap_outbox_event', "event_type = 'group.status_changed'" );

		$this->interfere( 'status', 1 );
		$service->set_status( Actor::user( $this->admin ), $group, 'suspended' );
		$this->stop_interfering();
		self::assertSame( 'suspended', self::group_row( $group )['status'], 'retried after one lost CAS' );
		self::assertSame( array( 'suspended', 'suspended' ), self::grant_statuses( $seats ) );

		$this->interfere( 'status', -1 );
		self::assertRejected( fn() => $service->set_status( Actor::user( $this->admin ), $group, 'active' ), 'ccap_conflict' );
		$this->stop_interfering();
		self::assertSame( 'suspended', self::group_row( $group )['status'] );
		self::assertSame( array( 'suspended', 'suspended' ), self::grant_statuses( $seats ), 'grants untouched on conflict' );
		self::assertSame( $events + 1, self::count_rows( 'ccap_outbox_event', "event_type = 'group.status_changed'" ), 'no event for the lost change' );
	}

	/**
	 * PB-RV1-03: reducing seats stores the new count before any seat ends;
	 * a lost CAS ends nobody and reports nothing. The same for a source group
	 * that grows (`sync_source_group`).
	 *
	 * @group PB-RV1-03
	 */
	public function test_PB_RV1_03_seat_cas_checked_before_seats_end(): void {
		list( $group, $seats ) = $this->group( 2 );
		$service               = GroupService::current();
		$events                = self::count_rows( 'ccap_outbox_event', "event_type = 'group.seats_changed'" );

		$this->interfere( 'seats', -1 );
		self::assertRejected( fn() => $service->reduce_seats( Actor::user( $this->admin ), $group, 1 ), 'ccap_conflict' );
		$this->stop_interfering();
		self::assertSame( '10', (string) self::group_row( $group )['seats'] );
		self::assertSame( 2, self::count_rows( 'ccap_seat', 'group_id = ' . $group . " AND status = 'active'" ), 'no member removed' );
		self::assertSame( array( 'active', 'active' ), self::grant_statuses( $seats ) );
		self::assertSame( $events, self::count_rows( 'ccap_outbox_event', "event_type = 'group.seats_changed'" ) );

		$this->interfere( 'seats', 1 );
		self::assertCount( 1, $service->reduce_seats( Actor::user( $this->admin ), $group, 1 ) );
		$this->stop_interfering();
		self::assertSame( '1', (string) self::group_row( $group )['seats'], 'retried after one lost CAS' );
		self::assertSame( 1, self::count_rows( 'ccap_seat', 'group_id = ' . $group . " AND status = 'active'" ) );

		// Source group grows: no audit entry and no event without the stored change.
		$spec = array(
			'owner_user_id' => $this->learners[0],
			'name'          => 'Source PB',
			'seats'         => 2,
			'targets'       => array(
				array(
					'course_id' => $this->course,
					'module_id' => 0,
					'scopes'    => 'all',
				),
			),
			'target_status' => 'active',
			'reason_code'   => 'source_active',
			'valid_until'   => null,
		);
		self::assertSame( 'created', $service->sync_source_group( Actor::cron(), 'lifecycle', 'pb:line1', $spec ) );
		$source = (int) Database::current()->scalar( 'SELECT id FROM `' . Database::current()->table( 'ccap_group' ) . "` WHERE source_id = 'pb:line1'" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Constant SQL.
		$this->interfere( 'seats', -1 );
		self::assertRejected( fn() => $service->sync_source_group( Actor::cron(), 'lifecycle', 'pb:line1', array( 'seats' => 3 ) + $spec ), 'ccap_conflict' );
		$this->stop_interfering();
		self::assertSame( '2', (string) self::group_row( $source )['seats'] );
		self::assertSame( 0, self::count_rows( 'ccap_audit_log', "action = 'group.seats_changed'" ), 'no audit entry for the lost change' );
		self::assertSame( 'changed', $service->sync_source_group( Actor::cron(), 'lifecycle', 'pb:line1', array( 'seats' => 3 ) + $spec ) );
		self::assertSame( '3', (string) self::group_row( $source )['seats'] );
	}

	/**
	 * PB-RV1-04: a lost CAS on the group link gives `ccap_conflict`, no
	 * token, no audit entry; the stored link stays the old one.
	 *
	 * @group PB-RV1-04
	 */
	public function test_PB_RV1_04_rotate_link_conflict_returns_no_token(): void {
		list( $group ) = $this->group( 0 );
		$service       = GroupService::current();
		$service->set_claim_policy( Actor::user( $this->admin ), $group, 'transferable' );
		$first = $service->rotate_link( Actor::user( $this->admin ), $group );
		self::assertSame( hash( 'sha256', $first ), self::group_row( $group )['join_token_hash'] );
		$audits = self::count_rows( 'ccap_audit_log', "action = 'group.token_rotated'" );

		$this->interfere( 'join_token_hash', 1 );
		self::assertRejected( fn() => $service->rotate_link( Actor::user( $this->admin ), $group ), 'ccap_conflict' );
		$this->stop_interfering();
		self::assertSame( hash( 'sha256', $first ), self::group_row( $group )['join_token_hash'], 'old link unchanged' );
		self::assertSame( $audits, self::count_rows( 'ccap_audit_log', "action = 'group.token_rotated'" ), 'no audit entry' );
	}

	/**
	 * Group rows written directly (fast fixture for many groups).
	 *
	 * @param int         $count       Number of groups.
	 * @param string|null $valid_until Group end (UTC).
	 * @return list<int> IDs, oldest first.
	 */
	private function bulk_groups( int $count, ?string $valid_until = null ): array {
		$db  = Database::current();
		$ids = array();
		for ( $i = 1; $i <= $count; $i++ ) {
			$ids[] = $db->insert(
				'ccap_group',
				array(
					'uid'           => $db->uuid(),
					'owner_user_id' => $this->admin,
					'name'          => sprintf( 'Bulk %03d', $i ),
					'seats'         => 5,
					'claim_policy'  => 'transferable',
					'valid_until'   => $valid_until,
				),
				array( 'created_at', 'updated_at' )
			);
		}
		return $ids;
	}

	/**
	 * PB-RV3-03: the overview needs a fixed number of queries for a whole
	 * page (grouped figures), with the same figures as the per-group
	 * methods; the detail loads one group by ID (`overview_one`).
	 *
	 * @group PB-RV3-03
	 */
	public function test_PB_RV3_03_overview_queries_do_not_grow_with_groups(): void {
		list( $group, $seats ) = $this->group( 2 );
		$service               = GroupService::current();
		$service->invite( Actor::user( $this->admin ), $group, 'open@example.org' );
		$service->remove_seat( Actor::user( $this->admin ), $group, $seats[1] );
		$actor = Actor::user( $this->admin );
		$count = static function () use ( $service, $actor ): int {
			$queries = 0;
			$counter = static function ( $query ) use ( &$queries ) {
				++$queries;
				return $query;
			};
			add_filter( 'query', $counter );
			$service->overview( $actor );
			remove_filter( 'query', $counter );
			return $queries;
		};
		wp_cache_flush();
		$few = $count();
		$this->bulk_groups( 12 );
		wp_cache_flush();
		$many = $count();
		self::assertSame( $few, $many, 'queries independent of the number of groups' );
		self::assertLessThanOrEqual( 8, $many );

		$one = $service->overview_one( $actor, $group );
		self::assertIsArray( $one );
		self::assertSame( $service->occupied( $group ), $one['seats_used'] );
		self::assertSame( 2, $one['seats_used'], 'one member and one open invitation' );
		self::assertSame( 1, $one['invites_open'] );
		self::assertSame( 1, $one['seats_ended'] );
		self::assertSame( array( $this->course ), $one['courses'] );
		self::assertSame( $one, array_values( array_filter( $service->overview( $actor ), static fn( array $r ): bool => $r['id'] === $group ) )[0] );
		self::assertStringContainsString( '2 of 10 used (1 open invitation)', GroupsScreen::html( array( 'group' => $group ), $this->admin ), 'singular via _n() (PB-RV3-24, GroupsScreen part)' );
		self::assertNull( $service->overview_one( $actor, 999999 ) );
		self::assertRejected( fn() => $service->overview_one( Actor::user( $this->learners[0] ), $group ), 'ccap_forbidden' );
	}

	/**
	 * PB-RV3-13: groups beyond the first page stay reachable: the detail
	 * loads by ID and the overview is paginated (50 per page).
	 *
	 * @group PB-RV3-13
	 */
	public function test_PB_RV3_13_old_groups_reachable_and_overview_paginated(): void {
		$ids    = $this->bulk_groups( GroupService::OVERVIEW_PAGE + 3 );
		$oldest = $ids[0];
		$actor  = Actor::user( $this->admin );
		self::assertSame( GroupService::OVERVIEW_PAGE + 3, GroupService::current()->overview_total( $actor ) );
		self::assertCount( GroupService::OVERVIEW_PAGE, GroupService::current()->overview( $actor ) );
		self::assertSame( array( $ids[2], $ids[1], $oldest ), array_column( GroupService::current()->overview( $actor, '', 2 ), 'id' ) );

		$detail = GroupsScreen::html( array( 'group' => $oldest ), $this->admin );
		self::assertStringNotContainsString( 'This group does not exist.', $detail );
		self::assertStringContainsString( 'Bulk 001', $detail );

		$first = GroupsScreen::html( array(), $this->admin );
		self::assertStringNotContainsString( 'Bulk 001', $first );
		self::assertStringContainsString( 'Page 1 of 2', $first );
		self::assertStringContainsString( 'paged=2', $first );
		$second = GroupsScreen::html( array( 'paged' => '2' ), $this->admin );
		self::assertStringContainsString( 'Bulk 001', $second );
		self::assertStringContainsString( 'Page 2 of 2', $second );
		self::assertStringContainsString( 'Bulk 001', GroupsScreen::html( array( 'paged' => '99' ), $this->admin ), 'a page beyond the end shows the last one' );
	}

	/**
	 * PB-RV3-19: "Valid until" is shown in the site's time zone and formats
	 * (overview and detail), not as the raw UTC value.
	 *
	 * @group PB-RV3-19
	 */
	public function test_PB_RV3_19_valid_until_localised(): void {
		update_option( 'timezone_string', 'Europe/Berlin' );
		update_option( 'date_format', 'd.m.Y' );
		update_option( 'time_format', 'H:i' );
		list( $group ) = $this->bulk_groups( 1, '2026-12-31 23:59:59' );
		$overview      = GroupsScreen::html( array(), $this->admin );
		$detail        = GroupsScreen::html( array( 'group' => $group ), $this->admin );
		foreach ( array( $overview, $detail ) as $html ) {
			self::assertStringContainsString( '01.01.2027 00:59', $html );
			self::assertStringNotContainsString( '2026-12-31 23:59:59', $html );
		}
	}
}
