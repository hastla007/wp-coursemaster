<?php
/**
 * R3-11: upgrade compatibility – release path matrix 1.0.0 → 1.1.0 → 1.2.0
 * with data, every trigger, restore of an older backup, deactivation with
 * open work, schema newer than the code without E-90 cover.
 *
 * Test catalogue UPG-001…UPG-006, documented in docs/r3/R3-11-nachweis.md.
 * The E-90 downgrade cases are in DowngradeE90Test.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Connector\ConnectorClient;
use CourseCaptain\Connector\ConnectorRegistry;
use CourseCaptain\Course\ObjectIdentity;
use CourseCaptain\Event\OutboxDispatcher;
use CourseCaptain\Kernel\CronHooks;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Learner\LearningArea;
use CourseCaptain\Ops\HealthChecks;
use CourseCaptain\Ops\MigrateCommand;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Storage\Database;
use CourseCaptain\Storage\MigrationTrigger;
use CourseCaptain\Storage\Migrator;
use CourseCaptain\Storage\Schema;
use CourseCaptain\Storage\StepLog;
use CourseCaptain\Tests\Support\FakeConnector;
use CourseCaptain\Tests\Support\SchemaHistory;

/**
 * Real tables; older releases are emulated with SchemaHistory (current
 * definitions minus the newer deltas, version marker of that release).
 *
 * @group R3-11
 * @group MIG
 */
final class UpgradeCompatibilityTest extends SchemaTestCase {

	use CompatFixture;

	/**
	 * Tables whose rows must survive every path.
	 */
	private const DATA_TABLES = array( 'ccap_grant', 'ccap_grant_event', 'ccap_outbox_event', 'ccap_outbox_delivery', 'ccap_inbox_event', 'ccap_note', 'ccap_integration', 'ccap_audit_log' );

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
	 * Rows of the existing data tables, restricted to given columns.
	 *
	 * @param array<string, list<string>>|null $columns Columns per table (null = all present, without generated ones).
	 * @return array<string, array{columns: list<string>, rows: list<array<string, mixed>>}>
	 */
	private static function data( ?array $columns = null ): array {
		$db        = Database::current();
		$generated = array_column( Schema::generated_columns(), 'column' );
		$out       = array();
		$tables    = null === $columns ? self::DATA_TABLES : array_keys( $columns );
		foreach ( $tables as $table ) {
			if ( ! isset( self::inspector()->tables()[ $table ] ) ) {
				continue;
			}
			$cols          = $columns[ $table ] ?? array_values( array_diff( self::inspector()->columns( $table ), $generated ) );
			$out[ $table ] = array(
				'columns' => $cols,
				'rows'    => $db->rows( 'SELECT `' . implode( '`, `', $cols ) . '` FROM `' . $db->table( $table ) . '` ORDER BY 1' ),
			);
		}
		return $out;
	}

	/**
	 * The same projection again (columns of a snapshot).
	 *
	 * @param array<string, array{columns: list<string>, rows: list<array<string, mixed>>}> $snapshot Snapshot.
	 * @return array<string, array{columns: list<string>, rows: list<array<string, mixed>>}>
	 */
	private static function again( array $snapshot ): array {
		return self::data( array_map( static fn( array $t ): array => $t['columns'], $snapshot ) );
	}

	/**
	 * Note as the 1.1.0 code stored it.
	 *
	 * @param string $body Body.
	 * @return void
	 */
	private function legacy_note( string $body ): void {
		$db = Database::current();
		$db->insert(
			'ccap_note',
			array(
				'uid'       => $db->uuid(),
				'user_id'   => $this->learner,
				'course_id' => $this->course,
				'lesson_id' => $this->lesson,
				'body'      => $body,
			),
			array( 'created_at', 'updated_at' )
		);
	}

	/**
	 * Attempts per migration step.
	 *
	 * @return array<string, int>
	 */
	private static function attempts(): array {
		return array_map( static fn( array $row ): int => (int) $row['attempts'], ( new StepLog( Database::current() ) )->all() );
	}

	/**
	 * Attempts of the data steps (backfills); structure steps are
	 * re-checked idempotently on every version change by design.
	 *
	 * @return array<string, int>
	 */
	private static function backfill_attempts(): array {
		$rows = array_filter( ( new StepLog( Database::current() ) )->all(), static fn( array $row ): bool => 'backfill' === (string) $row['kind'] );
		return array_map( static fn( array $row ): int => (int) $row['attempts'], $rows );
	}

	/**
	 * Statuses of all steps.
	 *
	 * @return list<string>
	 */
	private static function step_statuses(): array {
		return array_values( array_unique( array_map( static fn( array $row ): string => (string) $row['status'], ( new StepLog( Database::current() ) )->all() ) ) );
	}

	/**
	 * MIG-016 / K-2: the current code against an older schema – reads
	 * answer 200, 404 or 503, never 500; the lesson page renders; a
	 * connector registers without fatal.
	 *
	 * @param string $stage Stage label.
	 * @return void
	 */
	private function assert_reads_survive( string $stage ): void {
		$db = Database::current();
		$db->wpdb()->suppress_errors( true );
		wp_set_current_user( $this->learner );
		$uid = ( new ObjectIdentity( $db ) )->ensure( get_post( $this->course ) );
		foreach ( array( $this->notes_path(), '/courses/' . $uid . '/progress', '/courses/' . $uid . '/lessons', '/health' ) as $path ) {
			$status = self::compat_rest( 'GET', $path )->get_status();
			self::assertContains( $status, array( 200, 404, 503 ), $stage . ': GET ' . $path . ' answered ' . $status );
		}
		$page = LearningArea::resolve( Actor::user( $this->learner ), 'kurs/' . $uid . '/lektion/' . $this->lesson );
		self::assertSame( 200, $page['status'], $stage . ': lesson page' );
		ConnectorRegistry::reset();
		ConnectorRegistry::instance()->register( new FakeConnector( 'k2-shop' ) );
		self::assertContains( ConnectorRegistry::instance()->status( 'k2-shop' )['state'], array( 'active_compatible' ), $stage );
		ConnectorRegistry::reset();
		wp_set_current_user( 0 );
		$db->wpdb()->suppress_errors( false );
	}

	/**
	 * UPG-001 (release path 1.0.0 → 1.1.0 → 1.2.0 with data): a site
	 * installed with 1.0.0 (grants, events, deliveries, legacy inbox rows)
	 * is updated to 1.1.0 (notes appear and are written) and then to the
	 * current code through the update hook and cron. Every row of every
	 * stage is unchanged in the columns it had; new columns are NULL on
	 * old rows; the K-2 read rules hold at each stage; afterwards notes,
	 * connector commands and integration rows work, and a second run is a
	 * no-op that leaves the integration rows alone.
	 *
	 * @group UPG-001
	 * @group MIG-016
	 * @group REC-023
	 */
	public function test_UPG_001_release_path_keeps_data(): void {
		$this->manual_grant();
		self::legacy_inbox_row( 'legacy-100-a' );
		SchemaHistory::rewind_to( '1.0.0' );
		self::assertArrayNotHasKey( 'ccap_note', self::inspector()->tables() );
		self::assertArrayNotHasKey( 'ccap_integration', self::inspector()->tables() );
		self::assertNotContains( 'object_ref', self::inspector()->columns( 'ccap_inbox_event' ) );
		self::assertFalse( Plugin::schema_ready(), '1.0.0 schema: W1 for the current code' );
		$this->assert_reads_survive( 'schema 1.0.0' );
		wp_set_current_user( $this->learner );
		Database::current()->wpdb()->suppress_errors( true );
		$unavailable = self::compat_rest( 'GET', $this->notes_path() );
		Database::current()->wpdb()->suppress_errors( false );
		self::assertSame( array( 503, 'ccap_temporarily_unavailable' ), array( $unavailable->get_status(), $unavailable->as_error()->get_error_code() ), 'K-2: notes before their table exists answer 503, not 500' );
		wp_set_current_user( 0 );
		$at_100 = self::data();
		self::assertGreaterThan( 0, count( $at_100['ccap_grant']['rows'] ) );

		// Release 1.1.0 updates the site (its own additive step) and writes notes.
		SchemaHistory::apply( '1.1.0' );
		self::assertArrayHasKey( 'ccap_note', self::inspector()->tables() );
		self::assertSame( $at_100, self::again( $at_100 ), '1.0.0 rows unchanged by the 1.1.0 step' );
		$this->legacy_note( 'Written with 1.1.0' );
		self::legacy_inbox_row( 'legacy-110-b' );
		$this->assert_reads_survive( 'schema 1.1.0' );
		$at_110 = self::data();

		// Current code: update hook schedules, cron migrates (T-2, T-5).
		$attempts = self::backfill_attempts();
		self::assertNotSame( array(), $attempts );
		$migrator = Migrator::for_current_site();
		$migrator->schedule_after_update();
		self::assertNotFalse( wp_next_scheduled( CronHooks::MIGRATE ) );
		$migrator->run_cron();

		self::assertTrue( Plugin::schema_ready(), 'migrated to ' . Schema::VERSION );
		self::assertSame( Schema::db_version(), get_option( Migrator::DB_VERSION ) );
		self::assertSame( Schema::COMPAT_MIN, get_option( Migrator::COMPAT_MIN ) );
		self::assertSame( array(), self::inspector()->drift( Schema::table_names() ) );
		self::assertSame( $at_110, self::again( $at_110 ), '1.0.0 and 1.1.0 rows unchanged by the upgrade' );
		self::assertSame( 0, self::count_rows( 'ccap_inbox_event', 'object_ref IS NOT NULL OR result IS NOT NULL' ), 'new columns NULL on old rows' );
		self::assertSame( $attempts, array_intersect_key( self::backfill_attempts(), $attempts ), 'no done data step ran again' );
		self::assertSame( array( StepLog::DONE ), self::step_statuses() );
		self::assertSame( 'ok', Migrator::for_current_site()->report()['state'] );
		self::assertSame( 'good', HealthChecks::test_migration( Migrator::for_current_site() )['status'] );

		// The new code works on the migrated data.
		wp_set_current_user( $this->learner );
		$notes = self::compat_rest( 'GET', $this->notes_path() );
		self::assertSame( 200, $notes->get_status() );
		self::assertStringContainsString( 'Written with 1.1.0', (string) wp_json_encode( $notes->get_data() ) );
		self::assertSame( 201, self::compat_rest( 'POST', $this->notes_path(), array( 'body' => 'Written with ' . Schema::VERSION ) )->get_status() );
		wp_set_current_user( 0 );
		$client = $this->connect_fake( new FakeConnector( 'upg-shop' ) );
		self::assertSame( 'created', $client->command( $this->grant_command( 'upg-001-a', 'order:upg', (int) self::factory()->user->create() ) )['code'] );
		self::assertSame( 1, self::count_rows( 'ccap_integration', "connector_id = 'upg-shop' AND opt_in = 1" ) );

		$at_120 = self::data();
		$again  = Migrator::for_current_site()->run( MigrationTrigger::CONTEXT_CLI );
		self::assertContains( $again['status'], array( 'none', 'done' ) );
		self::assertSame( array(), $again['dbdelta'] );
		self::assertSame( $at_120, self::data(), 'second run is a no-op (integration rows included)' );
	}

	/**
	 * UPG-002 (skipped release and every trigger): a 1.0.0 site updated
	 * straight to the current code migrates through each trigger –
	 * activation (T-1), admin (T-3), cron (T-5) and CLI – to a drift-free
	 * current schema without data loss; frontend requests only schedule
	 * (MIG-026). A stale version marker with the newer tables already in
	 * place (marker restored alone) migrates without touching their rows.
	 *
	 * @group UPG-002
	 * @group MIG-026
	 */
	public function test_UPG_002_skipped_release_every_trigger(): void {
		$this->manual_grant();
		self::legacy_inbox_row( 'legacy-200-a' );
		$triggers = array(
			'activation' => static function (): void {
				Plugin::activate( false );
			},
			'admin'      => static function (): void {
				Migrator::for_current_site()->maybe_run_in_admin();
			},
			'cron'       => static function (): void {
				Migrator::for_current_site()->run_cron();
			},
			'cli'        => static function (): void {
				self::assertSame( 0, MigrateCommand::execute( Migrator::for_current_site(), array() )['exit'] );
			},
		);
		foreach ( $triggers as $name => $trigger ) {
			SchemaHistory::rewind_to( '1.0.0' );
			$before = self::data();
			self::assertSame( MigrationTrigger::SCHEDULE, Migrator::for_current_site()->dispatch( MigrationTrigger::CONTEXT_FRONTEND ), $name . ': a frontend request only schedules' );
			self::assertFalse( Plugin::schema_ready(), $name );
			$trigger();
			self::assertTrue( Plugin::schema_ready(), $name . ': migrated' );
			self::assertSame( array(), self::inspector()->drift( Schema::table_names() ), $name );
			self::assertSame( $before, self::again( $before ), $name . ': data unchanged' );
		}

		// Only the version marker is old (e.g. options restored alone): tables and rows stay.
		$this->connect_fake( new FakeConnector( 'marker-shop' ) );
		$this->write_note( 'Before the stale marker' );
		$before = self::data();
		SchemaHistory::mark( '1.1.0' );
		$ddl    = self::ddl_counter();
		$result = Migrator::for_current_site()->run( MigrationTrigger::CONTEXT_CRON );
		self::assertSame( 'done', $result['status'], (string) $result['error'] );
		self::assertSame( 0, $ddl(), 'no DDL: the structure is already current' );
		self::assertSame( $before, self::data(), 'notes and integration rows untouched' );
	}

	/**
	 * Own options straight from the table.
	 *
	 * @return array<string, array{value: string, autoload: string}>
	 */
	private static function raw_options(): array {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name LIKE 'course\\_captain\\_%' OR option_name LIKE 'ccap\\_%'", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row['option_name'] ] = array(
				'value'    => (string) $row['option_value'],
				'autoload' => (string) $row['autoload'],
			);
		}
		return $out;
	}

	/**
	 * "Database backup" of the own tables (all columns but generated ones) and options.
	 *
	 * @return array{tables: array<string, list<array<string, mixed>>>, options: array<string, array{value: string, autoload: string}>}
	 */
	private static function backup(): array {
		$db        = Database::current();
		$generated = array_column( Schema::generated_columns(), 'column' );
		$tables    = array();
		foreach ( array_keys( self::inspector()->tables() ) as $table ) {
			if ( ! in_array( $table, Schema::table_names(), true ) ) {
				continue;
			}
			$cols             = array_values( array_diff( self::inspector()->columns( $table ), $generated ) );
			$tables[ $table ] = $db->rows( 'SELECT `' . implode( '`, `', $cols ) . '` FROM `' . $db->table( $table ) . '`' );
		}
		return array(
			'tables'  => $tables,
			'options' => self::raw_options(),
		);
	}

	/**
	 * Restore a backup taken at an older release into the current installation.
	 *
	 * @param array{tables: array<string, list<array<string, mixed>>>, options: array<string, array{value: string, autoload: string}>} $backup  Backup.
	 * @param string                                                                                                                   $version Release the backup was taken at.
	 * @return void
	 */
	private static function restore( array $backup, string $version ): void {
		global $wpdb;
		SchemaHistory::rewind_structure( $version );
		$db = Database::current();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->query( 'SET FOREIGN_KEY_CHECKS = 0' );
		foreach ( $backup['tables'] as $table => $rows ) {
			$db->execute( 'DELETE FROM `' . $db->table( $table ) . '`' );
			foreach ( $rows as $row ) {
				// Explicit formats: core maps some column names (e.g. `object_id`) to %d.
				$wpdb->insert( $db->table( $table ), $row, array_fill( 0, count( $row ), '%s' ) );
			}
		}
		$wpdb->query( 'SET FOREIGN_KEY_CHECKS = 1' );
		foreach ( array_diff( array_keys( self::raw_options() ), array_keys( $backup['options'] ) ) as $name ) {
			$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) );
		}
		foreach ( $backup['options'] as $name => $option ) {
			$wpdb->replace(
				$wpdb->options,
				array(
					'option_name'  => $name,
					'option_value' => $option['value'],
					'autoload'     => $option['autoload'],
				)
			);
		}
		// phpcs:enable
		wp_cache_flush();
	}

	/**
	 * UPG-003 (restore from a backup at an older schema, then upgrade,
	 * R0-16 R-C, MIG-021): a backup taken on 1.1.0 is restored into a site
	 * that already runs the current code with newer data. The site is in
	 * W1, the migration upgrades the restored structure again, the
	 * restored rows are exactly the backup and later rows are gone. The
	 * connector opt-in did not exist at backup time, so the connector is
	 * back to `active_compatible/not_enabled` (fail closed, E-623); after
	 * the operator enables it again, the partner's replay of a lost command
	 * recreates the lost grant once.
	 *
	 * @group UPG-003
	 * @group MIG-021
	 * @group REC-025
	 */
	public function test_UPG_003_restore_older_backup_then_upgrade(): void {
		$this->manual_grant();
		$this->write_note( 'In the backup' );
		SchemaHistory::rewind_to( '1.1.0' );
		$backup  = self::backup();
		$at_110  = self::data();
		$restore = self::raw_options();
		self::assertArrayNotHasKey( 'ccap_integration', $backup['tables'] );

		Migrator::for_current_site()->run( MigrationTrigger::CONTEXT_CRON );
		self::assertTrue( Plugin::schema_ready() );
		$this->write_note( 'After the backup' );
		$fake    = new FakeConnector( 'restore-shop' );
		$client  = $this->connect_fake( $fake );
		$late    = (int) self::factory()->user->create();
		$command = $this->grant_command( 'upg-003-a', 'order:restore', $late );
		self::assertSame( 'created', $client->command( $command )['code'] );

		self::restore( $backup, '1.1.0' );
		self::assertSame( $restore, self::raw_options(), 'options as in the backup' );
		self::assertFalse( Plugin::schema_ready(), 'restored 1.1.0 schema: W1' );
		self::assertSame( 'pending', Migrator::for_current_site()->report()['state'] );

		$result = Migrator::for_current_site()->run( MigrationTrigger::CONTEXT_ADMIN );
		self::assertSame( 'done', $result['status'], (string) $result['error'] );
		self::assertTrue( Plugin::schema_ready() );
		self::assertSame( array(), self::inspector()->drift( Schema::table_names() ) );
		self::assertSame( $at_110, self::again( $at_110 ), 'exactly the backup' );
		self::assertSame( 0, self::count_rows( 'ccap_note', "body = 'After the backup'" ) );
		self::assertSame( 0, self::count_rows( 'ccap_grant', "source_type = 'fake'" ), 'later grants are gone with the restore' );
		self::assertSame( 0, self::count_rows( 'ccap_integration' ) );

		ConnectorRegistry::reset();
		$client = ConnectorRegistry::instance()->register( $fake );
		self::assertInstanceOf( ConnectorClient::class, $client );
		self::assertSame( array( 'active_compatible', 'not_enabled' ), array( ConnectorRegistry::instance()->status( 'restore-shop' )['state'], ConnectorRegistry::instance()->status( 'restore-shop' )['state_reason'] ), 'E-623: opt-in not in the backup, fail closed' );
		self::assertSame( 'ccap_feature_unavailable', $client->command( $command )->get_error_code() );
		ConnectorRegistry::instance()->enable( Actor::cli(), 'restore-shop' );
		self::assertSame( 'created', $client->command( $command )['code'], 'the partner replay heals the lost grant' );
		self::assertSame( 'duplicate', $client->command( $command )['code'] );
		self::assertSame( 1, self::count_rows( 'ccap_grant', "source_type = 'fake' AND status = 'active' AND user_id = " . $late ) );
	}

	/**
	 * UPG-004 (deactivate/reactivate with open work, REC-018): pending
	 * outbox deliveries (internal and connector) and an inbox command left
	 * in `processing` by a request that died with the deactivation survive
	 * deactivation and reactivation; the reactivation plans cron again
	 * without running a migration step twice; afterwards every delivery
	 * arrives exactly once, the opt-in is still there, and the command
	 * replay after the lease is taken over without a second grant.
	 *
	 * @group UPG-004
	 * @group REC-018
	 */
	public function test_UPG_004_deactivate_reactivate_with_pending_outbox_and_inbox(): void {
		$fake   = new FakeConnector( 'deact-shop' );
		$client = $this->connect_fake( $fake );
		$this->manual_grant();
		$command = $this->grant_command( 'upg-004-a', 'order:deact', (int) self::factory()->user->create() );
		self::assertSame( 'created', $client->command( $command )['code'] );
		$db = Database::current();
		$db->execute( 'UPDATE `' . $db->table( 'ccap_inbox_event' ) . "` SET status = 'processing', result = NULL, lock_owner = 'dying-request', locked_until = '" . $db->now( 60 ) . "' WHERE event_id = 'r311-upg-004-a'" );
		$pending  = self::count_rows( 'ccap_outbox_delivery', "status = 'pending'" );
		$to_fake  = self::count_rows( 'ccap_outbox_delivery', "status = 'pending' AND subscriber_id = 'connector:deact-shop'" );
		$attempts = self::attempts();
		self::assertGreaterThan( 0, $to_fake );

		Plugin::deactivate();
		self::assertSame( array(), self::own_cron_events(), 'no cron while deactivated' );
		self::assertSame( $pending, self::count_rows( 'ccap_outbox_delivery', "status = 'pending'" ) );
		self::assertSame( 1, self::count_rows( 'ccap_inbox_event', "status = 'processing'" ) );

		Plugin::activate( false );
		self::assertContains( CronHooks::HOURLY, self::own_cron_events() );
		self::assertSame( $attempts, self::attempts(), 'no migration step twice' );
		self::assertTrue( Plugin::schema_ready() );

		ConnectorRegistry::reset();
		$client = ConnectorRegistry::instance()->register( $fake );
		self::assertInstanceOf( ConnectorClient::class, $client );
		self::assertSame( 'connected', ConnectorRegistry::instance()->status( 'deact-shop' )['state'], 'opt-in survives' );
		Plugin::run_outbox_dispatch();
		OutboxDispatcher::current()->dispatch();
		self::assertSame( 0, self::count_rows( 'ccap_outbox_delivery', "status IN ('pending', 'dispatching', 'skipped')" ) );
		self::assertCount( $to_fake, $fake->received, 'each connector delivery once' );
		OutboxDispatcher::current()->dispatch();
		self::assertCount( $to_fake, $fake->received );

		self::assertSame( 'ccap_request_in_progress', $client->command( $command )->get_error_code(), 'lease still held' );
		$db->execute( 'UPDATE `' . $db->table( 'ccap_inbox_event' ) . "` SET locked_until = '" . $db->now( -1 ) . "' WHERE event_id = 'r311-upg-004-a'" );
		self::assertSame( 'duplicate', $client->command( $command )['code'], 'taken over, the grant source key keeps it single' );
		self::assertSame( 1, self::count_rows( 'ccap_grant', "source_type = 'fake'" ) );
	}

	/**
	 * UPG-005 (rollback without E-90 cover, MIG-019 b/c, MIG-024): the
	 * plugin files are rolled back while the database stays on a newer
	 * schema that (b) contains a Contract step (`compat_min` = its own
	 * version) or (c) is two minors ahead. No trigger touches the schema
	 * (no DDL, version marker, mark and unknown steps unchanged), the CLI
	 * refuses with exit code 1, Site Health is critical, REST writes get
	 * 503, background delivery waits; the data stays as the newer code left it.
	 *
	 * @group UPG-005
	 * @group MIG-019
	 * @group MIG-024
	 */
	public function test_UPG_005_newer_schema_without_e90_cover_is_never_touched(): void {
		$this->manual_grant();
		$this->write_note( 'Written by the newer release' );
		$cases = array(
			'(b) contract step' => array( self::newer_minor( 1 ), self::newer_minor( 1 ) ),
			'(c) two minors'    => array( self::newer_minor( 2 ), self::newer_minor( 1 ) ),
		);
		foreach ( $cases as $name => [ $version, $compat ] ) {
			self::leave_newer_schema( $version, $compat );
			$before  = self::data();
			$steps   = ( new StepLog( Database::current() ) )->all();
			$options = array( get_option( Migrator::DB_VERSION ), get_option( Migrator::COMPAT_MIN ), get_option( Migrator::FINGERPRINT ) );
			$ddl     = self::ddl_counter();

			Plugin::activate( false );
			foreach ( array( MigrationTrigger::CONTEXT_CRON, MigrationTrigger::CONTEXT_ADMIN, MigrationTrigger::CONTEXT_CLI ) as $context ) {
				self::assertSame( 'newer', Migrator::for_current_site()->run( $context )['status'], $name . ' / ' . $context );
			}
			$cli = MigrateCommand::execute( Migrator::for_current_site(), array() );
			self::assertSame( array( 1, 'newer' ), array( $cli['exit'], $cli['status'] ), $name . ': downgrade refused' );
			self::assertSame( 0, $ddl(), $name . ': no DDL' );
			self::assertSame( $options, array( get_option( Migrator::DB_VERSION ), get_option( Migrator::COMPAT_MIN ), get_option( Migrator::FINGERPRINT ) ), $name );
			self::assertSame( $steps, ( new StepLog( Database::current() ) )->all(), $name . ': unknown steps untouched' );
			self::assertSame( 'critical', HealthChecks::test_migration( Migrator::for_current_site() )['status'], $name );
			self::assertFalse( Plugin::schema_ready(), $name );

			$migrator = Migrator::for_current_site();
			$migrator->on_request();
			wp_set_current_user( $this->learner );
			self::assertSame( 503, self::compat_rest( 'POST', $this->notes_path(), array( 'body' => 'x' ) )->get_status(), $name . ': writes refused' );
			self::assertSame( 200, self::compat_rest( 'GET', $this->notes_path() )->get_status(), $name . ': reads pass' );
			wp_set_current_user( 0 );
			remove_filter( 'rest_pre_dispatch', array( $migrator, 'filter_rest_maintenance' ), 5 );

			$pending = self::count_rows( 'ccap_outbox_delivery', "status = 'pending'" );
			Plugin::run_outbox_dispatch();
			self::assertSame( $pending, self::count_rows( 'ccap_outbox_delivery', "status = 'pending'" ), $name . ': no delivery against an unknown schema' );
			self::assertSame( $before, self::data(), $name . ': data as the newer code left it' );

			// Reset for the next case: the newer release's probe structure goes away.
			self::drop_future();
			Database::current()->execute( 'ALTER TABLE `' . Database::current()->table( 'ccap_note' ) . '` DROP COLUMN future_flag' );
			Database::current()->execute( 'DELETE FROM `' . Database::current()->table( 'ccap_migration_step' ) . "` WHERE step_id = 'core:0099_future_backfill'" );
			update_option( Migrator::DB_VERSION, Schema::db_version(), true );
			update_option( Migrator::COMPAT_MIN, Schema::COMPAT_MIN, true );
			delete_option( Migrator::FINGERPRINT );
		}
		self::assertContains( Migrator::for_current_site()->run( MigrationTrigger::CONTEXT_CLI )['status'], array( 'none', 'done' ), 're-installing the matching code brings the site back' );
		self::assertTrue( Plugin::schema_ready() );
	}

	/**
	 * UPG-006 (WordPress and runtime floor, MINVER-1): the requirement
	 * check is the same on the minimum (7.0) and the current (7.1) WordPress
	 * line; the CI rows M-U (7.0) and M-Z (7.1) run this whole class.
	 *
	 * @group UPG-006
	 * @group MINVER
	 */
	public function test_UPG_006_wordpress_floor_and_current_line(): void {
		$wp = (string) get_bloginfo( 'version' );
		self::assertTrue( version_compare( $wp, \CourseCaptain\Kernel\Requirements::MIN_WP, '>=' ), 'the suite runs on a supported WordPress (' . $wp . ')' );
		$header = (string) file_get_contents( dirname( __DIR__, 2 ) . '/course-captain.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Fixture.
		self::assertMatchesRegularExpression( '/Requires at least:\s+' . preg_quote( \CourseCaptain\Kernel\Requirements::MIN_WP, '/' ) . '\b/', $header );
		$ci = (string) file_get_contents( dirname( __DIR__, 2 ) . '/.github/workflows/ci.yml' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Fixture.
		self::assertMatchesRegularExpression( "/row: M-U[\\s\\S]*?wp: '" . preg_quote( \CourseCaptain\Kernel\Requirements::MIN_WP, '/' ) . "\\.\\d+'/", $ci, 'M-U runs the minimum WordPress line' );
		self::assertMatchesRegularExpression( "/row: M-Z[\\s\\S]*?wp: '7\\.1\\.\\d+'/", $ci, 'M-Z runs the current WordPress line' );
	}
}
