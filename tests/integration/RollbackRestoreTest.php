<?php
/**
 * R1-23 O-6 rest: rollback R-C (REC-009) and partial restore of a course
 * through the package path (REC-017); R0-16 §2.2, §2.4, §4.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Access\GrantService;
use CourseCaptain\Activity\ActivityProgress;
use CourseCaptain\Course\CoursePublisher;
use CourseCaptain\Exam\ExamRules;
use CourseCaptain\Exam\ExamSessions;
use CourseCaptain\Import\ImportService;
use CourseCaptain\Import\PackageExporter;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Learning\AnswerService;
use CourseCaptain\Learning\SmartTrainer;
use CourseCaptain\Ops\HealthChecks;
use CourseCaptain\Ops\MigrateCommand;
use CourseCaptain\Ops\RestoreCheck;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Question\QuestionRepository;
use CourseCaptain\Question\Randomizer;
use CourseCaptain\Storage\Database;
use CourseCaptain\Storage\MigrationTrigger;
use CourseCaptain\Storage\Migrator;
use CourseCaptain\Storage\Schema;

/**
 * Real tables. A "backup" is a copy of every own table's rows and every own
 * option (the database part of a stage-A backup, R0-16 §1.2; files are not
 * touched by these scenarios); a "restore" puts the database back as a whole:
 * tables and columns that the backup did not have are gone, rows and options
 * are those of the backup (RecoveryTest pattern).
 *
 * @group R1-23
 * @group OPS-07
 */
final class RollbackRestoreTest extends SchemaTestCase {

	use CompatFixture;

	private const SYSTEM = 'rec-017-source';

	/**
	 * Scratch directory.
	 *
	 * @var string
	 */
	private string $dir = '';

	/**
	 * Fixture.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->install_fixture();
		$this->dir = get_temp_dir() . 'ccap-rec-' . wp_generate_password( 6, false, false );
		wp_mkdir_p( $this->dir );
	}

	/**
	 * Clean up.
	 */
	public function tear_down(): void {
		foreach ( (array) glob( $this->dir . '/*' ) as $file ) {
			wp_delete_file( (string) $file );
		}
		if ( is_dir( $this->dir ) ) {
			rmdir( $this->dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Test scratch dir.
		}
		$this->remove_fixture_hooks();
		parent::tear_down();
	}

	/**
	 * Own tables that exist now.
	 *
	 * @return list<string> Names without prefix.
	 */
	private static function own_tables(): array {
		$db = Database::current();
		return array_values( array_filter( Schema::drop_order(), static fn( string $t ): bool => null !== $db->scalar( $db->prepare( 'SHOW TABLES LIKE %s', $db->table( $t ) ) ) ) );
	}

	/**
	 * "Backup" of the database part.
	 *
	 * @return array{rows: array<string, list<array<string, mixed>>>, options: array<string, mixed>}
	 */
	private static function backup(): array {
		$db   = Database::current();
		$rows = array();
		foreach ( self::own_tables() as $table ) {
			$rows[ $table ] = $db->rows( 'SELECT * FROM `' . $db->table( $table ) . '` ORDER BY 1' );
		}
		wp_cache_delete( 'alloptions', 'options' );
		$options = array();
		foreach ( self::own_options() as $name ) {
			$options[ $name ] = get_option( $name );
		}
		return array(
			'rows'    => $rows,
			'options' => $options,
		);
	}

	/**
	 * "Restore" of the database part as a whole (same place).
	 *
	 * @param array{rows: array<string, list<array<string, mixed>>>, options: array<string, mixed>} $backup Backup.
	 * @return void
	 */
	private static function restore( array $backup ): void {
		$db   = Database::current();
		$wpdb = $db->wpdb();
		// Structure of the backup: what the newer release added does not exist in it.
		self::drop_future();
		$columns = array_column( $db->rows( 'SHOW COLUMNS FROM `' . $db->table( 'ccap_note' ) . '`' ), 'Field' );
		if ( in_array( 'future_flag', $columns, true ) ) {
			$db->execute( 'ALTER TABLE `' . $db->table( 'ccap_note' ) . '` DROP COLUMN future_flag' );
		}
		$db->execute( 'SET FOREIGN_KEY_CHECKS = 0' );
		foreach ( array_keys( $backup['rows'] ) as $table ) {
			$db->execute( 'DELETE FROM `' . $db->table( $table ) . '`' );
		}
		foreach ( $backup['rows'] as $table => $rows ) {
			$generated = array_column( $db->rows( "SHOW COLUMNS FROM `{$db->table( $table )}` WHERE Extra LIKE '%GENERATED%'" ), 'Field' );
			foreach ( $rows as $row ) {
				$row = array_diff_key( $row, array_flip( $generated ) );
				// Explicit %s: core's field types would cast columns such as `object_id` to integers.
				$wpdb->insert( $db->table( $table ), $row, array_fill( 0, count( $row ), '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
		$db->execute( 'SET FOREIGN_KEY_CHECKS = 1' );
		foreach ( self::own_options() as $name ) {
			if ( ! array_key_exists( $name, $backup['options'] ) ) {
				delete_option( $name );
			}
		}
		foreach ( $backup['options'] as $name => $value ) {
			update_option( $name, $value );
		}
		wp_cache_flush();
		PolicyService::flush();
	}

	/**
	 * Checksum and row count of every own table (data unchanged = equal).
	 *
	 * @return array<string, string>
	 */
	private static function fingerprint(): array {
		$db  = Database::current();
		$out = array();
		foreach ( self::own_tables() as $table ) {
			$out[ $table ] = (string) ( $db->rows( 'CHECKSUM TABLE `' . $db->table( $table ) . '`' )[0]['Checksum'] ?? '' ) . '/' . $db->scalar( 'SELECT COUNT(*) FROM `' . $db->table( $table ) . '`' );
		}
		return $out;
	}

	/**
	 * Status per backup-check area.
	 *
	 * @return array<string, string>
	 */
	private static function backup_check(): array {
		return array_column( RestoreCheck::run()['checks'], 'status', 'id' );
	}

	/**
	 * REC-009 (R0-16 §2.2 R-C): an upgrade with a Contract step, then the
	 * restore of the database from before the upgrade plus the older ZIP.
	 * Expected: `backup-check` as before the upgrade (schema `ok`, no
	 * "schema newer"), normal operation, data of the backup.
	 * Counter-check: the older ZIP alone (no restore) → maintenance notice
	 * naming the reason, no migration, no DDL, no data change, writes refused.
	 *
	 * @group REC-009
	 */
	public function test_REC_009_rollback_with_contract_step_needs_restore(): void {
		$this->manual_grant();
		$this->write_note( 'Before the upgrade' );
		$baseline = self::backup_check();
		self::assertSame( 'ok', $baseline['schema'], 'baseline: schema current' );
		self::assertSame( 'good', HealthChecks::test_migration( Migrator::for_current_site() )['status'] );
		$backup = self::backup();
		$data   = self::fingerprint();

		// U-7 done, the newer release migrates with a Contract step (compatibility mark above this code) and writes.
		$next = '1.' . ( (int) explode( '.', Schema::VERSION )[1] + 1 ) . '.0';
		self::leave_newer_schema( $next, $next );
		$db = Database::current();
		$db->execute( $db->prepare( 'INSERT INTO `' . $db->table( 'ccap_note' ) . '` (uid, user_id, course_id, lesson_id, body, future_flag, created_at, updated_at) VALUES (%s, %d, %d, %d, %s, 1, %s, %s)', $db->uuid(), $this->learner, $this->course, $this->lesson, 'Written by the newer release', $db->now(), $db->now() ) );

		// Counter-check: only the older ZIP, no restore.
		$health = HealthChecks::test_migration( Migrator::for_current_site() );
		self::assertSame( 'critical', $health['status'], 'notice' );
		self::assertStringContainsString( 'maintenance mode', $health['label'] );
		self::assertStringContainsString( 'restore database and files together', $health['description'] );
		self::assertSame( 'fail', self::backup_check()['schema'], 'backup-check names the newer schema' );
		$before = self::fingerprint();
		$ddl    = self::ddl_counter();
		foreach ( array( MigrationTrigger::CONTEXT_CRON, MigrationTrigger::CONTEXT_ADMIN, MigrationTrigger::CONTEXT_CLI, MigrationTrigger::CONTEXT_FRONTEND ) as $context ) {
			self::assertNotContains( Migrator::for_current_site()->run( $context )['status'], array( 'done', 'failed', 'partial' ), $context . ': no action' );
		}
		self::assertSame( 1, MigrateCommand::execute( Migrator::for_current_site(), array() )['exit'], 'CLI refuses' );
		self::assertFalse( Plugin::schema_ready(), 'background jobs stay off' );
		$migrator = Migrator::for_current_site();
		$migrator->on_request();
		wp_set_current_user( $this->learner );
		$refused = self::compat_rest( 'POST', $this->notes_path(), array( 'body' => 'must not be written' ) );
		wp_set_current_user( 0 );
		remove_filter( 'rest_pre_dispatch', array( $migrator, 'filter_rest_maintenance' ), 5 );
		self::assertSame( 503, $refused->get_status() );
		self::assertSame( 0, $ddl(), 'no DDL' );
		self::assertSame( $before, self::fingerprint(), 'no data change' );

		// R-C: restore database (and files) of the backup, older ZIP stays.
		self::restore( $backup );
		self::assertSame( $data, self::fingerprint(), 'data of the backup; the newer release\'s rows are gone' );
		self::assertSame( $baseline, self::backup_check(), 'backup-check as before the upgrade' );
		self::assertSame( 'ok', self::backup_check()['schema'], 'no "schema newer"' );
		$health = HealthChecks::test_migration( Migrator::for_current_site() );
		self::assertSame( 'good', $health['status'], (string) $health['label'] );
		self::assertTrue( Plugin::schema_ready() );
		$ddl = self::ddl_counter();
		self::assertContains( Migrator::for_current_site()->run( MigrationTrigger::CONTEXT_CRON )['status'], array( 'none', 'done' ) );
		self::assertSame( 0, $ddl(), 'the restored schema needs no migration' );
		$migrator = Migrator::for_current_site();
		$migrator->on_request();
		wp_set_current_user( $this->learner );
		$written = self::compat_rest( 'POST', $this->notes_path(), array( 'body' => 'After the rollback' ) );
		wp_set_current_user( 0 );
		remove_filter( 'rest_pre_dispatch', array( $migrator, 'filter_rest_maintenance' ), 5 );
		self::assertSame( 201, $written->get_status(), 'normal operation' );
		self::assertSame( 1, self::count_rows( 'ccap_note', "body = 'Before the upgrade'" ) );
	}

	/**
	 * Question record of the package.
	 *
	 * @param string $id   Source ID.
	 * @param string $text Text.
	 * @return array<string, mixed>
	 */
	private static function question( string $id, string $text ): array {
		return PackageExporter::sealed(
			array(
				'source_id' => $id,
				'revision'  => array(
					'question_type' => 'single_choice',
					'text_html'     => $text,
					'settings'      => (object) array(),
				),
				'answers'   => array(
					array(
						'key'       => 'A',
						'text_html' => 'right',
						'correct'   => true,
					),
					array(
						'key'       => 'B',
						'text_html' => 'wrong',
						'correct'   => false,
					),
				),
				'tags'      => array(),
			)
		);
	}

	/**
	 * Records of the upstream course: version 1 or 2 (Q-1 corrected, lesson L-2 removed).
	 *
	 * @param int $version Version.
	 * @return array<string, list<array<string, mixed>>>
	 */
	private static function records( int $version ): array {
		$lessons = array(
			PackageExporter::sealed(
				array(
					'source_id'     => 'L-1',
					'title'         => 'Lesson 1',
					'body_html'     => '<p>First</p>',
					'activity_type' => 'lesson',
					'settings'      => (object) array(),
				)
			),
		);
		if ( 1 === $version ) {
			$lessons[] = PackageExporter::sealed(
				array(
					'source_id'     => 'L-2',
					'title'         => 'Lesson 2',
					'body_html'     => '<p>Second</p>',
					'activity_type' => 'lesson',
					'settings'      => (object) array(),
				)
			);
		}
		return array(
			'questions' => array( self::question( 'Q-1', 1 === $version ? 'What is A?' : 'What is A (changed)?' ), self::question( 'Q-2', 'What is B?' ) ),
			'lessons'   => $lessons,
			'modules'   => array(
				PackageExporter::sealed(
					array(
						'source_id'     => 'M-1',
						'title'         => 'Module 1',
						'summary'       => '',
						'lessons'       => array_map(
							static fn( array $l, int $i ): array => array(
								'lesson' => $l['source_id'],
								'sort'   => $i,
							),
							$lessons,
							array_keys( $lessons )
						),
						'question_pool' => array(
							array(
								'question' => 'Q-1',
								'sort'     => 1,
							),
							array(
								'question' => 'Q-2',
								'sort'     => 2,
							),
						),
					)
				),
			),
			'courses'   => array(
				PackageExporter::sealed(
					array(
						'source_id'        => 'C-1',
						'title'            => 'Restored course',
						'slug'             => 'rec-017-course',
						'summary'          => '',
						'description_html' => '<p>About</p>',
						'modules'          => array(
							array(
								'module'   => 'M-1',
								'sort'     => 10,
								'required' => true,
							),
						),
					)
				),
			),
		);
	}

	/**
	 * Import a package completely; returns the preview plan.
	 *
	 * @param string $file Package.
	 * @return array<string, array<string, int>>
	 */
	private function import( string $file ): array {
		$service = ImportService::current();
		$admin   = Actor::user( $this->admin );
		$batch   = $service->upload( $admin, $file );
		self::assertSame( 'validated', $service->validate( $admin, $batch )['status'] );
		$plan = $service->preview( $admin, $batch )['plan'];
		$service->approve( $admin, $batch );
		$service->run( $admin, $batch );
		self::assertSame( 'published', $service->get( $batch )['status'] );
		return $plan;
	}

	/**
	 * Object of a source ID.
	 *
	 * @param string $type   Type.
	 * @param string $source Source ID.
	 * @return int
	 */
	private static function object( string $type, string $source ): int {
		$db = Database::current();
		return (int) $db->scalar( $db->prepare( 'SELECT object_id FROM `' . $db->table( 'ccap_source_map' ) . '` WHERE source_system = %s AND object_type = %s AND source_id = %s', self::SYSTEM, $type, $source ) );
	}

	/**
	 * Current revision of a question.
	 *
	 * @param int $question Question.
	 * @return int
	 */
	private static function current_revision( int $question ): int {
		$db = Database::current();
		return (int) $db->scalar( $db->prepare( 'SELECT current_revision_id FROM `' . $db->table( 'ccap_question' ) . '` WHERE id = %d', $question ) );
	}

	/**
	 * Learning data and exam state of a learner (must stay byte-equal).
	 *
	 * @param int $user Learner.
	 * @return array<string, list<array<string, mixed>>>
	 */
	private static function learning_data( int $user ): array {
		$db  = Database::current();
		$out = array();
		foreach ( array( 'ccap_activity_progress', 'ccap_course_progress', 'ccap_question_progress', 'ccap_attempt', 'ccap_exam_session' ) as $table ) {
			$out[ $table ] = $db->rows( $db->prepare( 'SELECT * FROM `' . $db->table( $table ) . '` WHERE user_id = %d ORDER BY id', $user ) );
		}
		$out['ccap_exam_session_question'] = $db->rows( $db->prepare( 'SELECT q.* FROM `' . $db->table( 'ccap_exam_session_question' ) . '` q JOIN `' . $db->table( 'ccap_exam_session' ) . '` s ON s.id = q.session_id WHERE s.user_id = %d ORDER BY q.id', $user ) );
		return $out;
	}

	/**
	 * REC-017 (R0-16 §2.4): partial restore of one course through the
	 * package path. The course comes from a package source; a learner has
	 * progress and a running exam. The restore copy (same installation, the
	 * database of the backup) exports the course; on live the course was
	 * changed upstream in the meantime (question changed, lesson removed).
	 * Importing the copy's export on live: the old question revision is
	 * reactivated (known hash, no third revision), the removed lesson is back,
	 * a new course revision exists, learning data and the running exam's
	 * snapshot stay unchanged and the exam is still submitted on its snapshot.
	 *
	 * The restore copy is the database of the backup; because that state is
	 * byte-equal to live at backup time, its export is taken from live at
	 * that moment (one database per test run).
	 *
	 * @group REC-017
	 */
	public function test_REC_017_partial_restore_of_a_course_via_package(): void {
		$admin = Actor::user( $this->admin );
		$this->import( PackageExporter::write( self::records( 1 ), self::SYSTEM, 'Upstream v1', $this->dir . '/v1.zip' ) );
		$course = self::object( 'course', 'C-1' );
		$module = self::object( 'module', 'M-1' );
		$q1     = self::object( 'question', 'Q-1' );
		$rev1   = self::current_revision( $q1 );
		$crev1  = (int) CoursePublisher::current()->current_revision( $course )['id'];
		self::assertGreaterThan( 0, $q1 * $rev1 * $crev1 );

		// Learner: access, lesson progress, a practice answer, a running exam on revision 1.
		GrantService::current()->grant_manual( $admin, $this->learner, $course, wp_generate_uuid4(), 'Test fixture: manual grant rec-017' );
		PolicyService::flush();
		$learner = Actor::user( $this->learner );
		ActivityProgress::current()->interact( $learner, $course, self::object( 'lesson', 'L-1' ), 'confirm' );
		$next = SmartTrainer::current()->next( $learner, $course );
		self::assertNotNull( $next );
		AnswerService::current()->answer( $learner, (string) $next['token'], array( 'A' ), wp_generate_uuid4() );
		$rule = ExamRules::current()->create(
			$admin,
			$course,
			'rec-017',
			array(
				'min_ratio' => array(
					'num' => 1,
					'den' => 2,
				),
			),
			3600
		);
		ExamRules::current()->set_blueprint( $admin, $rule, $module, 2 );
		ExamRules::current()->publish( $admin, $rule );
		$session = ExamSessions::current()->start( $learner, $rule, null, wp_generate_uuid4(), new Randomizer( 'rec-017' ) );
		ExamSessions::current()->save_answer( $learner, $session, 1, array( 'A' ) );
		$snapshot = Database::current()->rows( Database::current()->prepare( 'SELECT question_id, revision_id FROM `' . Database::current()->table( 'ccap_exam_session_question' ) . '` WHERE session_id = %d ORDER BY position', $session ) );
		self::assertContains( $rev1, array_map( 'intval', array_column( $snapshot, 'revision_id' ) ), 'the snapshot holds revision 1 of Q-1' );

		// Backup = restore copy; its export of the course. The content came from a package source, so it is
		// foreign and needs the confirmed opt-in (E-66, R0-16 §2.4 Nr. 2); the exam rule is local and stays out.
		$copy    = PackageExporter::collect( $admin, array( $course ), true );
		$records = array_intersect_key( $copy['records'], array_flip( array( 'courses', 'modules', 'lessons', 'questions' ) ) );
		$package = PackageExporter::write( $records, self::SYSTEM, 'Restore copy', $this->dir . '/copy.zip', PackageExporter::RECORDS_PER_FILE, $copy['media'], true, $copy['export'], $copy['warnings'] );

		// Live: the course changes upstream.
		$this->import( PackageExporter::write( self::records( 2 ), self::SYSTEM, 'Upstream v2', $this->dir . '/v2.zip' ) );
		$rev2  = self::current_revision( $q1 );
		$crev2 = (int) CoursePublisher::current()->current_revision( $course )['id'];
		self::assertNotSame( $rev1, $rev2 );
		self::assertNotSame( $crev1, $crev2 );
		self::assertSame( 'What is A (changed)?', QuestionRepository::current()->revision( $rev2 )['question_text'] );
		$learning   = self::learning_data( $this->learner );
		$revisions  = (int) Database::current()->scalar( Database::current()->prepare( 'SELECT COUNT(*) FROM `' . Database::current()->table( 'ccap_question_revision' ) . '` WHERE question_id = %d', $q1 ) );
		$course_ids = array( $course, $module, self::object( 'lesson', 'L-1' ), self::object( 'lesson', 'L-2' ), $q1 );

		// Partial restore: import the copy's export on live.
		$plan = $this->import( $package );
		self::assertSame( array( 'update' => 1 ), array_intersect_key( $plan['questions'], array( 'update' => 1 ) ), 'Q-1 goes back: ' . wp_json_encode( $plan ) );
		self::assertSame( $rev1, self::current_revision( $q1 ), 'old question revision reactivated (known hash)' );
		self::assertSame( $revisions, (int) Database::current()->scalar( Database::current()->prepare( 'SELECT COUNT(*) FROM `' . Database::current()->table( 'ccap_question_revision' ) . '` WHERE question_id = %d', $q1 ) ), 'no new question revision' );
		$crev3 = (int) CoursePublisher::current()->current_revision( $course )['id'];
		self::assertNotContains( $crev3, array( $crev1, $crev2 ), 'new course revision' );
		self::assertSame( 'publish', get_post_status( self::object( 'lesson', 'L-2' ) ), 'removed lesson restored' );
		self::assertSame( $course_ids, array( self::object( 'course', 'C-1' ), self::object( 'module', 'M-1' ), self::object( 'lesson', 'L-1' ), self::object( 'lesson', 'L-2' ), self::object( 'question', 'Q-1' ) ), 'same objects (same source IDs), no copies' );
		self::assertSame( 1, (int) Database::current()->scalar( "SELECT COUNT(*) FROM `{$GLOBALS['wpdb']->posts}` WHERE post_type = 'ccap_course' AND post_title = 'Restored course'" ), 'one course' );
		self::assertSame( $learning, self::learning_data( $this->learner ), 'learning data and the running exam snapshot unchanged' );

		// The running exam ends on its own snapshot.
		$result = ExamSessions::current()->submit( $learner, $session );
		self::assertContains( (string) ( $result['status'] ?? '' ), array( 'submitted', 'evaluated', 'passed', 'failed' ), (string) wp_json_encode( $result ) );
		self::assertSame( $snapshot, Database::current()->rows( Database::current()->prepare( 'SELECT question_id, revision_id FROM `' . Database::current()->table( 'ccap_exam_session_question' ) . '` WHERE session_id = %d ORDER BY position', $session ) ) );
	}
}
