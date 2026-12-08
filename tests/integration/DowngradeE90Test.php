<?php
/**
 * R3-11: downgrade by one minor without restore (E-90, R0-37 §6.2, MIG-019).
 *
 * These tests assert the documented E-90 behaviour. They need the E-90
 * compatibility mode (newer schema + compatible code runs normally, E-520).
 * Should it regress, they fail with messages that start with
 * "E-90 not merged?" – they are not skipped on purpose.
 * The refusal cases without E-90 cover that already hold today are in
 * UpgradeCompatibilityTest::test_UPG_005_newer_schema_without_e90_cover_is_never_touched.
 *
 * Test catalogue E90-001…E90-003, documented in docs/r3/R3-11-nachweis.md.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Ops\HealthChecks;
use CourseCaptain\Ops\MigrateCommand;
use CourseCaptain\Storage\Database;
use CourseCaptain\Storage\MigrationTrigger;
use CourseCaptain\Storage\Migrator;
use CourseCaptain\Storage\Schema;
use CourseCaptain\Storage\StepLog;

/**
 * The plugin files go back one minor (code = `Schema::VERSION`) while the
 * database keeps the next newer schema (one more table, one more nullable
 * column, an unknown running backfill). Real tables.
 *
 * @group R3-11
 * @group E-90
 * @group MIG-019
 */
final class DowngradeE90Test extends SchemaTestCase {

	use CompatFixture;

	private const PENDING = 'E-90 not merged? ';

	/**
	 * Fixture.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->install_fixture();
	}

	/**
	 * Clean up.
	 */
	public function tear_down(): void {
		$this->remove_fixture_hooks();
		parent::tear_down();
	}

	/**
	 * Schema options as stored.
	 *
	 * @return list<mixed>
	 */
	private static function markers(): array {
		wp_cache_delete( 'alloptions', 'options' );
		return array( get_option( Migrator::DB_VERSION ), get_option( Migrator::COMPAT_MIN ), get_option( Migrator::FINGERPRINT ) );
	}

	/**
	 * E90-001 (MIG-019 a: Expand only, one minor): the newer release set
	 * `course_captain_schema_compat_min` to this code's version. The code
	 * runs normally – background jobs, REST writes, deliveries – with an
	 * informational (not critical) health result and CLI exit code 0. It
	 * never migrates: no DDL, version marker, compatibility mark,
	 * fingerprint and the unknown steps of the newer code stay exactly as
	 * that code left them (so its return finds its own state and runs the
	 * verify pass, R0-37 §6.2); rows written meanwhile carry NULL in the
	 * newer column.
	 *
	 * @group E90-001
	 * @group REC-025
	 */
	public function test_E90_001_one_minor_expand_only_runs_normally(): void {
		$this->manual_grant();
		$next = '1.' . ( (int) explode( '.', Schema::VERSION )[1] + 1 ) . '.0';
		self::leave_newer_schema( $next, Schema::VERSION );
		$markers = self::markers();
		$steps   = ( new StepLog( Database::current() ) )->all();
		$ddl     = self::ddl_counter();

		foreach ( array( MigrationTrigger::CONTEXT_CRON, MigrationTrigger::CONTEXT_ADMIN, MigrationTrigger::CONTEXT_CLI, MigrationTrigger::CONTEXT_FRONTEND ) as $context ) {
			$status = Migrator::for_current_site()->run( $context )['status'];
			self::assertNotContains( $status, array( 'done', 'failed', 'partial' ), $context . ': no migration against a newer schema' );
		}
		self::assertSame( 0, $ddl(), 'no DDL' );
		self::assertTrue( Plugin::schema_ready(), self::PENDING . 'E-90: background jobs run on a compatible newer schema' );
		self::assertNotSame( 'critical', HealthChecks::test_migration( Migrator::for_current_site() )['status'], self::PENDING . 'E-90: Site Health shows an info, not an error' );
		self::assertSame( 0, MigrateCommand::execute( Migrator::for_current_site(), array() )['exit'], self::PENDING . 'E-90: nothing to do is not a failure' );

		$migrator = Migrator::for_current_site();
		$migrator->on_request();
		wp_set_current_user( $this->learner );
		$created = self::compat_rest( 'POST', $this->notes_path(), array( 'body' => 'Written by the older code' ) );
		wp_set_current_user( 0 );
		remove_filter( 'rest_pre_dispatch', array( $migrator, 'filter_rest_maintenance' ), 5 );
		self::assertSame( 201, $created->get_status(), self::PENDING . 'E-90: REST writes work' );
		self::assertSame( 1, self::count_rows( 'ccap_note', "body = 'Written by the older code' AND future_flag IS NULL" ), 'the newer column stays NULL (verify pass of the newer code finds it)' );

		$this->manual_grant( (int) self::factory()->user->create() );
		Plugin::run_outbox_dispatch();
		self::assertSame( 0, self::count_rows( 'ccap_outbox_delivery', "status = 'pending'" ), self::PENDING . 'E-90: deliveries run' );

		self::assertSame( $markers, self::markers(), 'version marker, compatibility mark and fingerprint untouched' );
		self::assertSame( $steps, ( new StepLog( Database::current() ) )->all(), 'unknown steps of the newer code ignored and untouched (R0-16 R-B)' );
		self::assertSame( 0, $ddl() );
	}

	/**
	 * E90-002 (MIG-019 b/c and a missing mark): with a Contract step, two
	 * minors ahead, or without a readable compatibility mark the code
	 * refuses writes with `503 ccap_maintenance` and
	 * `details.reason = schema_newer` (R0-37 §6.2) – no guess in favour of
	 * writes.
	 *
	 * @group E90-002
	 */
	public function test_E90_002_refusal_names_schema_newer(): void {
		$cases = array(
			'(b) contract step' => array( self::newer_minor( 1 ), self::newer_minor( 1 ) ),
			'(c) two minors'    => array( self::newer_minor( 2 ), self::newer_minor( 1 ) ),
			'mark missing'      => array( self::newer_minor( 1 ), null ),
			'mark malformed'    => array( self::newer_minor( 1 ), 'latest' ),
		);
		foreach ( $cases as $name => [ $version, $compat ] ) {
			self::leave_newer_schema( $version, (string) $compat );
			if ( null === $compat ) {
				delete_option( Migrator::COMPAT_MIN );
			}
			self::assertFalse( Plugin::schema_ready(), $name );
			$migrator = Migrator::for_current_site();
			$migrator->on_request();
			wp_set_current_user( $this->learner );
			$response = self::compat_rest( 'POST', $this->notes_path(), array( 'body' => 'x' ) );
			wp_set_current_user( 0 );
			remove_filter( 'rest_pre_dispatch', array( $migrator, 'filter_rest_maintenance' ), 5 );
			$data = (array) $response->get_data();
			self::assertSame( array( 503, 'ccap_maintenance' ), array( $response->get_status(), $data['code'] ?? '' ), $name );
			self::assertSame( 'schema_newer', $data['data']['details']['reason'] ?? null, self::PENDING . $name . ': E-90 names the reason schema_newer' );
			self::assertSame( 1, MigrateCommand::execute( Migrator::for_current_site(), array() )['exit'], $name );

			self::drop_future();
			Database::current()->execute( 'ALTER TABLE `' . Database::current()->table( 'ccap_note' ) . '` DROP COLUMN future_flag' );
			Database::current()->execute( 'DELETE FROM `' . Database::current()->table( 'ccap_migration_step' ) . "` WHERE step_id = 'core:0099_future_backfill'" );
		}
	}

	/**
	 * E90-003 (downgrade, then re-upgrade): after a period on the older
	 * code the newer code comes back. Simulated from this code's side by
	 * treating the current schema as "newer" for an older code: rows that
	 * the older code wrote are complete in the old columns, the newer code
	 * finds its markers unchanged, and running the migration again with the
	 * matching code repeats no data step (MIG-019 re-upgrade).
	 *
	 * @group E90-003
	 */
	public function test_E90_003_reupgrade_after_downgrade(): void {
		$this->manual_grant();
		$next = '1.' . ( (int) explode( '.', Schema::VERSION )[1] + 1 ) . '.0';
		self::leave_newer_schema( $next, Schema::VERSION );
		$this->write_note( 'During the downgrade' );
		$markers = self::markers();
		$done    = array_filter( ( new StepLog( Database::current() ) )->all(), static fn( array $row ): bool => 'backfill' === (string) $row['kind'] && StepLog::DONE === (string) $row['status'] );
		self::assertTrue( Plugin::schema_ready(), self::PENDING . 'E-90: the older code ran normally' );

		// The newer code returns: its markers are as it left them.
		self::assertSame( $markers, self::markers() );
		// Emulate its arrival with this code as "newer code": drop the probe structure and go back to this schema.
		self::drop_future();
		Database::current()->execute( 'ALTER TABLE `' . Database::current()->table( 'ccap_note' ) . '` DROP COLUMN future_flag' );
		Database::current()->execute( 'DELETE FROM `' . Database::current()->table( 'ccap_migration_step' ) . "` WHERE step_id = 'core:0099_future_backfill'" );
		update_option( Migrator::DB_VERSION, Schema::db_version(), true );
		delete_option( Migrator::FINGERPRINT );
		$result = Migrator::for_current_site()->run( MigrationTrigger::CONTEXT_CRON );
		self::assertContains( $result['status'], array( 'none', 'done' ), (string) $result['error'] );
		$after = array_filter( ( new StepLog( Database::current() ) )->all(), static fn( array $row ): bool => 'backfill' === (string) $row['kind'] && StepLog::DONE === (string) $row['status'] );
		self::assertSame( array_column( $done, 'attempts', 'step_id' ), array_column( $after, 'attempts', 'step_id' ), 'no data step twice' );
		self::assertSame( 1, self::count_rows( 'ccap_note', "body = 'During the downgrade'" ) );
		self::assertTrue( Plugin::schema_ready() );
	}
}
