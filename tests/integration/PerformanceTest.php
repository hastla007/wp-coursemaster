<?php
/**
 * R1-22: query budgets, constancy rule, scan rule and job backlog (R0-14 §1.1, §2.3, NFR-002/003/009).
 *
 * Profile `ci` (R-CI): checks query counts and invariants, not wall times.
 * `CCAP_PERF_REPORT=<file>` appends one JSON line per measurement.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Access\GrantService;
use CourseCaptain\Activity\ActivityProgress;
use CourseCaptain\Activity\ActivityService;
use CourseCaptain\Course\CoursePublisher;
use CourseCaptain\Course\CourseStructure;
use CourseCaptain\Event\Outbox;
use CourseCaptain\Event\OutboxDispatcher;
use CourseCaptain\Exam\ExamRules;
use CourseCaptain\Exam\ExamSessions;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Learner\LearnerQueries;
use CourseCaptain\Learning\AnswerService;
use CourseCaptain\Learning\SmartTrainer;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Question\QuestionRepository;
use CourseCaptain\Question\QuestionTypes;
use CourseCaptain\Question\Randomizer;
use CourseCaptain\Storage\Database;

/**
 * Performance gates on the real DB.
 *
 * @group R1-22
 */
final class PerformanceTest extends SchemaTestCase {

	/**
	 * Ceilings (own queries per request, measured cold: policy memo and
	 * non-persistent object cache empty, as a new request without persistent
	 * object cache, R0-14 §1.1). Values equal to the R0-14 budget are the
	 * budget; OP-04 and OP-06 are above their budget as an approved deviation
	 * (E-388: the current values are the regression limit; list in
	 * docs/r1/R1-22-nachweis.md §4 A-5). Lowering them is welcome; raising
	 * them needs a new decision.
	 */
	private const CEILING = array(
		'OP-01' => 15, // Budget 15; measured 9 (23.11.2026; 16.11.: 21).
		'OP-03' => 10, // Budget 10; measured 10 (16.11.: 23).
		'OP-04' => 16, // Budget 8 – deviation E-388 (idempotency 2, rate limit 1, attempt + answer rows, progress 3 writes/reads); measured 16 cold (16.11.: 26–28 with warm caches).
		'OP-05' => 15, // Budget 15; measured 15 (16.11.: 22–23).
		'OP-06' => 8,  // Budget 6 – deviation E-388: 6 with the revision in the object cache, +2 cold (revision for the immediate evaluation); 16.11.: 12 with warm caches.
		'OP-07' => 10, // Budget 20; measured 8–9.
	);

	/**
	 * R0-14 §1.1 budgets (own queries).
	 */
	private const BUDGET = array(
		'OP-01' => 15,
		'OP-03' => 10,
		'OP-04' => 8,
		'OP-05' => 15,
		'OP-06' => 6,
		'OP-07' => 20,
	);

	/**
	 * Admin.
	 *
	 * @var int
	 */
	private int $admin;

	/**
	 * Setup.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		$this->admin = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		PolicyService::flush();
	}

	/**
	 * Count queries (all and own tables) of one call.
	 *
	 * @param callable $call Call.
	 * @return array{all: int, own: int, selects: list<string>, sql: list<string>, ms: float}
	 */
	private static function measure( callable $call ): array {
		$stats   = array(
			'all'     => 0,
			'own'     => 0,
			'selects' => array(),
			'sql'     => array(),
		);
		$counter = static function ( $sql ) use ( &$stats ) {
			++$stats['all'];
			if ( false !== strpos( (string) $sql, 'ccap_' ) ) {
				++$stats['own'];
				$stats['sql'][] = (string) $sql;
				if ( 0 === stripos( ltrim( (string) $sql ), 'SELECT' ) ) {
					$stats['selects'][] = (string) $sql;
				}
			}
			return $sql;
		};
		add_filter( 'query', $counter );
		$t0 = microtime( true );
		$call();
		$stats['ms'] = round( ( microtime( true ) - $t0 ) * 1000, 1 );
		remove_filter( 'query', $counter );
		return $stats;
	}

	/**
	 * Start of a new request without persistent object cache (R0-14 §1.1):
	 * no memoized policy decisions, empty object cache.
	 *
	 * @return void
	 */
	private static function cold(): void {
		PolicyService::flush();
		wp_cache_flush();
	}

	/**
	 * Append a measurement line.
	 *
	 * @param string               $op   Operation.
	 * @param array<string, mixed> $data Data.
	 * @return void
	 */
	private static function report( string $op, array $data ): void {
		$file = (string) getenv( 'CCAP_PERF_REPORT' );
		if ( '' !== $file ) {
			unset( $data['selects'], $data['sql'] );
			file_put_contents( $file, wp_json_encode( array( 'op' => $op ) + $data ) . "\n", FILE_APPEND ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
	}

	/**
	 * Published post.
	 *
	 * @param string $type   Type.
	 * @param int    $parent_id Parent.
	 * @return int
	 */
	private function post( string $type, int $parent_id = 0 ): int {
		return (int) wp_insert_post(
			array(
				'post_type'    => $type,
				'post_status'  => 'publish',
				'post_parent'  => $parent_id,
				'post_title'   => $type . ' ' . wp_generate_password( 4, false ),
				'post_content' => 'content',
				'post_author'  => $this->admin,
			)
		);
	}

	/**
	 * Published course with one module, two lessons and `$questions` questions.
	 *
	 * @param int $questions Questions in the pool.
	 * @return array{course: int, module: int, questions: list<int>}
	 */
	private function course( int $questions = 0 ): array {
		$admin  = Actor::user( $this->admin );
		$course = $this->post( 'ccap_course' );
		$module = $this->post( 'ccap_module' );
		CourseStructure::current()->assign_module( $admin, $course, $module );
		foreach ( array( 1, 2 ) as $n ) {
			ActivityService::current()->define( $admin, $this->post( 'ccap_lesson', $module ), 'lesson', array() );
			unset( $n );
		}
		$ids  = array();
		$repo = QuestionRepository::current();
		for ( $i = 0; $i < $questions; $i++ ) {
			$q = $repo->create(
				$admin,
				array(
					'question_type' => QuestionTypes::SINGLE,
					'question_text' => 'Q' . $i,
					'answers'       => array(
						array(
							'key'     => 'A',
							'text'    => 'a',
							'correct' => true,
						),
						array(
							'key'  => 'B',
							'text' => 'b',
						),
					),
				)
			);
			$repo->publish( $admin, $q );
			$repo->add_to_pool( $admin, $module, $q );
			$ids[] = $q;
		}
		CoursePublisher::current()->publish( $admin, $course );
		return array(
			'course'    => $course,
			'module'    => $module,
			'questions' => $ids,
		);
	}

	/**
	 * Active grant.
	 *
	 * @param int $user   User.
	 * @param int $course Course.
	 * @return void
	 */
	private static function grant( int $user, int $course ): void {
		$db = Database::current();
		$db->insert(
			'ccap_grant',
			array(
				'uid'         => $db->uuid(),
				'user_id'     => $user,
				'course_id'   => $course,
				'status'      => 'active',
				'source_type' => 'manual',
				'source_id'   => $db->uuid(),
			),
			array( 'created_at', 'updated_at' )
		);
	}

	/**
	 * Exam rule with `$count` questions from the module.
	 *
	 * @param array{course: int, module: int, questions: list<int>} $c     Course.
	 * @param int                                                   $count Questions.
	 * @return int
	 */
	private function rule( array $c, int $count ): int {
		$admin = Actor::user( $this->admin );
		$rule  = ExamRules::current()->create(
			$admin,
			$c['course'],
			'v' . $count,
			array(
				'min_ratio' => array(
					'num' => 1,
					'den' => 2,
				),
			),
			3600
		);
		ExamRules::current()->set_blueprint( $admin, $rule, $c['module'], $count );
		ExamRules::current()->publish( $admin, $rule );
		return $rule;
	}

	/**
	 * NFR-002 constancy rule for OP-01 (My learning): own queries must not grow with the number of courses.
	 *
	 * @group NFR-002
	 * @group GM-142
	 */
	public function test_OP_01_my_learning_constancy(): void {
		$learner = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$counts  = array();
		$have    = 0;
		foreach ( array( 1, 5, 20 ) as $n ) {
			for ( ; $have < $n; $have++ ) {
				self::grant( $learner, $this->course()['course'] );
			}
			PolicyService::flush();
			wp_cache_flush();
			$m            = self::measure( static fn() => LearnerQueries::current()->my_courses( Actor::user( $learner ) ) );
			$counts[ $n ] = $m['own'];
			self::report( 'OP-01', array( 'n' => $n ) + $m );
		}
		self::assertLessThanOrEqual( self::CEILING['OP-01'], $counts[1], 'OP-01 ceiling' );
		self::assertSame( $counts[5], $counts[20], 'no N+1: ' . wp_json_encode( $counts ) );
		self::assertLessThanOrEqual( self::BUDGET['OP-01'], max( $counts ), 'OP-01 R0-14 budget: ' . wp_json_encode( $counts ) );
	}

	/**
	 * NFR-002 constancy rule inside one course (B-4, 23.11.2026): "My learning" builds the course room of the
	 * last used course; its queries must not grow with modules and lessons (before: one query per lesson and
	 * three per module).
	 *
	 * @group NFR-002
	 */
	public function test_OP_01_course_room_constancy(): void {
		$learner = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$admin   = Actor::user( $this->admin );
		$counts  = array();
		foreach ( array( 1, 4 ) as $size ) {
			$course  = $this->post( 'ccap_course' );
			$lessons = array();
			for ( $m = 0; $m < $size; $m++ ) {
				$module = $this->post( 'ccap_module' );
				CourseStructure::current()->assign_module( $admin, $course, $module );
				for ( $l = 0; $l < $size * 3; $l++ ) {
					$lesson = $this->post( 'ccap_lesson', $module );
					ActivityService::current()->define( $admin, $lesson, 'lesson', array() );
					$lessons[] = $lesson;
				}
			}
			CoursePublisher::current()->publish( $admin, $course );
			self::grant( $learner, $course );
			PolicyService::flush();
			foreach ( $lessons as $i => $lesson ) {
				if ( 0 === $i % 2 ) {
					ActivityProgress::current()->interact( Actor::user( $learner ), $course, $lesson, 'position' );
				}
			}
			self::cold();
			$m = self::measure( static fn() => LearnerQueries::current()->course( Actor::user( $learner ), $course ) );
			self::cold();
			$r               = self::measure( static fn() => LearnerQueries::current()->resume( Actor::user( $learner ), $course ) );
			$counts[ $size ] = array( $m['own'], $r['own'] );
			self::report( 'OP-01-room', array( 'n' => $size ) + $m );
		}
		self::assertSame( $counts[1], $counts[4], '1 module / 3 lessons vs. 4 modules / 48 lessons: ' . wp_json_encode( $counts ) );
	}

	/**
	 * OP-03/OP-04 budgets (smart trainer next/answer) with a large pool.
	 *
	 * @group NFR-002
	 */
	public function test_OP_03_04_trainer_budgets(): void {
		$c       = $this->course( 60 );
		$learner = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		self::grant( $learner, $c['course'] );
		self::cold();
		$next = null;
		$m    = self::measure(
			static function () use ( $learner, $c, &$next ) {
				$next = SmartTrainer::current()->next( Actor::user( $learner ), $c['course'] );
			}
		);
		self::report( 'OP-03', $m );
		self::assertNotNull( $next );
		self::assertLessThanOrEqual( self::CEILING['OP-03'], $m['own'], 'OP-03 ceiling' );
		self::assertLessThanOrEqual( self::BUDGET['OP-03'], $m['own'], 'OP-03 R0-14 budget' );
		self::cold();
		$answer = self::measure( static fn() => AnswerService::current()->answer( Actor::user( $learner ), (string) $next['token'], array( 'A' ), wp_generate_uuid4() ) );
		self::report( 'OP-04', $answer );
		self::assertLessThanOrEqual( self::CEILING['OP-04'], $answer['own'], 'OP-04 regression limit (budget 8, deviation E-388)' );
		$writes = count( array_filter( $answer['sql'], static fn( string $sql ): bool => 1 === preg_match( '/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b/i', $sql ) ) );
		self::assertLessThanOrEqual( 7, $writes, 'OP-04 writes: idempotency 2, rate limit 1, progress row 2, attempt 2' );
	}

	/**
	 * NFR-002 constancy rule for OP-03: the smart trainer reads the pools of all unlocked modules
	 * with one query (before: gate and candidate query per module).
	 *
	 * @group NFR-002
	 */
	public function test_OP_03_trainer_constancy_over_modules(): void {
		$admin   = Actor::user( $this->admin );
		$learner = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$counts  = array();
		foreach ( array( 1, 4 ) as $size ) {
			$c = $this->course( 5 );
			for ( $m = 1; $m < $size; $m++ ) {
				$module = $this->post( 'ccap_module' );
				CourseStructure::current()->assign_module( $admin, $c['course'], $module );
				foreach ( $c['questions'] as $q ) {
					QuestionRepository::current()->add_to_pool( $admin, $module, $q );
				}
			}
			CoursePublisher::current()->publish( $admin, $c['course'] );
			self::grant( $learner, $c['course'] );
			self::cold();
			$counts[ $size ] = self::measure( static fn() => SmartTrainer::current()->next( Actor::user( $learner ), $c['course'] ) )['own'];
		}
		self::assertSame( $counts[1], $counts[4], '1 vs. 4 modules: ' . wp_json_encode( $counts ) );
	}

	/**
	 * OP-05/06/07 exam start, saveAnswer and submit; submit must not query per question (constancy 5 vs. 30).
	 *
	 * @group NFR-002
	 * @group GM-187
	 */
	public function test_OP_05_06_07_exam_constancy(): void {
		$c       = $this->course( 30 );
		$learner = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		self::grant( $learner, $c['course'] );
		PolicyService::flush();
		$counts = array();
		foreach ( array( 5, 30 ) as $size ) {
			$rule    = $this->rule( $c, $size );
			$session = 0;
			self::cold();
			$start = self::measure(
				static function () use ( $learner, $rule, &$session ) {
					$session = ExamSessions::current()->start( Actor::user( $learner ), $rule, null, wp_generate_uuid4(), new Randomizer( 'p' ) );
				}
			);
			self::cold();
			$save = self::measure( static fn() => ExamSessions::current()->save_answer( Actor::user( $learner ), $session, 1, array( 'A' ) ) );
			// Same request type with the revision already in the object cache: within the R0-14 budget.
			PolicyService::flush();
			$again = self::measure( static fn() => ExamSessions::current()->save_answer( Actor::user( $learner ), $session, 1, array( 'B' ) ) );
			self::assertLessThanOrEqual( self::BUDGET['OP-06'], $again['own'], 'OP-06 budget with cached revision' );
			self::cold();
			$submit          = self::measure( static fn() => ExamSessions::current()->submit( Actor::user( $learner ), $session ) );
			$counts[ $size ] = array(
				'start'  => $start['own'],
				'save'   => $save['own'],
				'submit' => $submit['own'],
			);
			self::report( 'OP-05', array( 'n' => $size ) + $start );
			self::report( 'OP-06', array( 'n' => $size ) + $save );
			self::report( 'OP-07', array( 'n' => $size ) + $submit );
		}
		self::assertLessThanOrEqual( self::CEILING['OP-05'], $counts[30]['start'], 'OP-05 ceiling' );
		self::assertLessThanOrEqual( $counts[5]['start'] + 2, $counts[30]['start'], 'start independent of size (one multi-row INSERT): ' . wp_json_encode( $counts ) );
		self::assertLessThanOrEqual( self::CEILING['OP-06'], $counts[30]['save'], 'OP-06 ceiling' );
		self::assertLessThanOrEqual( self::CEILING['OP-07'], $counts[30]['submit'], 'OP-07 ceiling' );
		self::assertSame( $counts[5]['save'], $counts[30]['save'], 'saveAnswer independent of size' );
		self::assertLessThanOrEqual( $counts[5]['submit'] + 2, $counts[30]['submit'], 'submit without per-question queries: ' . wp_json_encode( $counts ) );
		foreach ( array( 5, 30 ) as $size ) {
			self::assertLessThanOrEqual( self::BUDGET['OP-05'], $counts[ $size ]['start'], 'OP-05 R0-14 budget: ' . wp_json_encode( $counts ) );
			self::assertLessThanOrEqual( self::BUDGET['OP-07'], $counts[ $size ]['submit'], 'OP-07 R0-14 budget: ' . wp_json_encode( $counts ) );
		}
		self::assertSame( $counts[5]['start'], $counts[30]['start'], 'OP-05 constancy (5 vs. 30 questions)' );
	}

	/**
	 * NFR-003 scan rule: own SELECTs of the hot paths use an index (no `type = ALL` on seeded tables).
	 *
	 * @group NFR-003
	 */
	public function test_NFR_003_no_full_scans_on_hot_paths(): void {
		$c       = $this->course( 30 );
		$learner = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		self::grant( $learner, $c['course'] );
		$db = Database::current();
		// Seed volume into the large tables (profile ci: 20 000 progress rows, 5 000 grants).
		$rows = array();
		for ( $u = 1; $u <= 400; $u++ ) {
			foreach ( $c['questions'] as $i => $q ) {
				if ( $i < 50 ) {
					$rows[] = $db->prepare( '(%d, %d, 1, %s, %s)', 100000 + $u, $q, 'secure', $db->now( 86400 ) );
				}
			}
		}
		foreach ( array_chunk( $rows, 1000 ) as $chunk ) {
			$db->execute( 'INSERT IGNORE INTO `' . $db->table( 'ccap_question_progress' ) . '` (user_id, question_id, algorithm_version, learn_status, due_at) VALUES ' . implode( ',', $chunk ) );
		}
		$grants = array();
		for ( $u = 1; $u <= 5000; $u++ ) {
			$grants[] = $db->prepare( '(%s, %d, %d, %s, %s, %s, %s, %s)', $db->uuid(), 200000 + $u, $c['course'], 'active', 'manual', $db->uuid(), $db->now(), $db->now() );
		}
		foreach ( array_chunk( $grants, 1000 ) as $chunk ) {
			$db->execute( 'INSERT INTO `' . $db->table( 'ccap_grant' ) . '` (uid, user_id, course_id, status, source_type, source_id, created_at, updated_at) VALUES ' . implode( ',', $chunk ) );
		}
		$db->execute( 'ANALYZE TABLE `' . $db->table( 'ccap_question_progress' ) . '`, `' . $db->table( 'ccap_grant' ) . '`' );
		PolicyService::flush();
		$selects = array();
		foreach ( array(
			static fn() => LearnerQueries::current()->my_courses( Actor::user( $learner ) ),
			static fn() => SmartTrainer::current()->next( Actor::user( $learner ), $c['course'] ),
			static fn() => SmartTrainer::current()->summary( Actor::user( $learner ), $c['course'] ),
		) as $call ) {
			$selects = array_merge( $selects, self::measure( $call )['selects'] );
		}
		$large = array( $db->table( 'ccap_question_progress' ), $db->table( 'ccap_grant' ) );
		$scans = array();
		foreach ( array_unique( $selects ) as $sql ) {
			foreach ( $db->rows( 'EXPLAIN ' . $sql ) as $plan ) {
				if ( 'ALL' === strtoupper( (string) ( $plan['type'] ?? '' ) ) && in_array( (string) $plan['table'], $large, true ) ) {
					$scans[] = $plan['table'] . ': ' . substr( $sql, 0, 160 );
				}
			}
		}
		self::report(
			'NFR-003',
			array(
				'selects' => array(),
				'scans'   => $scans,
				'checked' => count( array_unique( $selects ) ),
			)
		);
		self::assertSame( array(), $scans, 'full table scans on large tables' );
	}

	/**
	 * NFR-009 job backlog: 2 000 outbox events are drained in bounded runs, each within its time budget.
	 *
	 * @group NFR-009
	 */
	public function test_NFR_009_outbox_backlog(): void {
		add_filter(
			'course_captain_internal_subscribers',
			static fn( array $s ): array => $s + array( 'perf' => array( 'perf.*' ) )
		);
		add_filter(
			'course_captain_internal_subscriber_handlers',
			static fn( array $h ): array => $h + array( 'perf' => static fn(): bool => true )
		);
		$db = Database::current();
		for ( $i = 0; $i < 2000; $i++ ) {
			Outbox::record( $db, 'perf.tick', 'perf', 'p' . $i, 1, array() );
		}
		$runs  = 0;
		$times = array();
		while ( $runs < 50 ) {
			++$runs;
			$t0      = microtime( true );
			$done    = OutboxDispatcher::current()->dispatch();
			$times[] = microtime( true ) - $t0;
			if ( 0 === (int) $db->scalar( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_outbox_delivery' ) . "` WHERE status IN ('pending','dispatching')" ) ) {
				break;
			}
			unset( $done );
		}
		self::report(
			'NFR-009',
			array(
				'events' => 2000,
				'runs'   => $runs,
				'max_s'  => round( max( $times ), 2 ),
			)
		);
		self::assertSame( 0, (int) $db->scalar( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_outbox_delivery' ) . "` WHERE status IN ('pending','dispatching')" ), 'backlog drained' );
		self::assertLessThan( 20.0, max( $times ), 'each run within its 20 s budget (RB-02)' );
	}

	/**
	 * Gate C-6 time protocol (R0-14 §2.3 Nr. 2 analog, NFR-001/NFR-018):
	 * OP-01, OP-03…OP-08 repeated 60 times each in-process (no HTTP, empty
	 * runtime cache per call, no persistent object cache) on the `ci` data
	 * volume (20 000 progress rows, 5 000 grants); p50/p95 per OP against
	 * the R0-14 §1.1 budgets. Load run, not part of the suite: runs only
	 * with `CCAP_PERF_P95=1`; results go to `CCAP_PERF_REPORT`. Time budgets
	 * are a release gate on R-M only (E-60); this local run is indicative.
	 *
	 * @group NFR-001
	 * @group NFR-018
	 * @group GM-187
	 * @group load
	 */
	public function test_NFR_001_local_p95_protocol(): void {
		if ( '1' !== (string) getenv( 'CCAP_PERF_P95' ) ) {
			self::markTestSkipped( 'Load run: set CCAP_PERF_P95=1.' );
		}
		$runs    = 60;
		$budget  = array(
			'OP-01' => array( 150, 700 ),
			'OP-03' => array( 80, 300 ),
			'OP-04' => array( 80, 300 ),
			'OP-05' => array( 250, 800 ),
			'OP-06' => array( 60, 250 ),
			'OP-07' => array( 300, 1000 ),
			'OP-08' => array( 100, 400 ),
		);
		$db      = Database::current();
		$courses = array();
		for ( $i = 0; $i < 20; $i++ ) {
			$courses[] = $this->course( 0 === $i ? 60 : 0 );
		}
		$c    = $courses[0];
		$rule = $this->rule( $c, 30 );
		// Volume (profile ci): 20 000 question progress rows, 5 000 grants of other users.
		$rows = array();
		for ( $u = 1; $u <= 400; $u++ ) {
			foreach ( array_slice( $c['questions'], 0, 50 ) as $q ) {
				$rows[] = $db->prepare( '(%d, %d, 1, %s, %s)', 100000 + $u, $q, 'secure', $db->now( 86400 ) );
			}
		}
		foreach ( array_chunk( $rows, 1000 ) as $chunk ) {
			$db->execute( 'INSERT IGNORE INTO `' . $db->table( 'ccap_question_progress' ) . '` (user_id, question_id, algorithm_version, learn_status, due_at) VALUES ' . implode( ',', $chunk ) );
		}
		$grants = array();
		for ( $u = 1; $u <= 5000; $u++ ) {
			$grants[] = $db->prepare( '(%s, %d, %d, %s, %s, %s, %s, %s)', $db->uuid(), 200000 + $u, $c['course'], 'active', 'manual', $db->uuid(), $db->now(), $db->now() );
		}
		foreach ( array_chunk( $grants, 1000 ) as $chunk ) {
			$db->execute( 'INSERT INTO `' . $db->table( 'ccap_grant' ) . '` (uid, user_id, course_id, status, source_type, source_id, created_at, updated_at) VALUES ' . implode( ',', $chunk ) );
		}
		$db->execute( 'ANALYZE TABLE `' . $db->table( 'ccap_question_progress' ) . '`, `' . $db->table( 'ccap_grant' ) . '`' );

		// One learner per run (one running exam session per learner and form).
		$learners = array();
		for ( $i = 0; $i < $runs; $i++ ) {
			$learner = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
			foreach ( $courses as $course ) {
				self::grant( $learner, $course['course'] );
			}
			$learners[] = $learner;
		}
		$times = array_fill_keys( array_keys( $budget ), array() );
		$clock = static function ( string $op, callable $call ) use ( &$times ) {
			PolicyService::flush();
			wp_cache_flush();
			$t0             = hrtime( true );
			$result         = $call();
			$times[ $op ][] = ( hrtime( true ) - $t0 ) / 1e6;
			return $result;
		};
		foreach ( $learners as $learner ) {
			$actor = Actor::user( $learner );
			$clock( 'OP-01', static fn() => LearnerQueries::current()->my_courses( $actor ) );
			$next = $clock( 'OP-03', static fn() => SmartTrainer::current()->next( $actor, $c['course'] ) );
			self::assertIsArray( $next );
			$clock( 'OP-04', static fn() => AnswerService::current()->answer( $actor, (string) $next['token'], array( 'A' ), wp_generate_uuid4() ) );
			$session = (int) $clock( 'OP-05', static fn() => ExamSessions::current()->start( $actor, $rule, null, wp_generate_uuid4(), new Randomizer( 'p' . $learner ) ) );
			$clock( 'OP-06', static fn() => ExamSessions::current()->save_answer( $actor, $session, 1, array( 'A' ) ) );
			$clock( 'OP-07', static fn() => ExamSessions::current()->submit( $actor, $session ) );
			$clock( 'OP-08', static fn() => SmartTrainer::current()->summary( $actor, $c['course'] ) );
		}
		$over = array();
		foreach ( $times as $op => $list ) {
			sort( $list );
			$p50 = $list[ (int) floor( 0.50 * ( count( $list ) - 1 ) ) ];
			$p95 = $list[ (int) floor( 0.95 * ( count( $list ) - 1 ) ) ];
			self::report(
				$op . '/time',
				array(
					'runs'       => count( $list ),
					'p50_ms'     => round( $p50, 1 ),
					'p95_ms'     => round( $p95, 1 ),
					'max_ms'     => round( (float) end( $list ), 1 ),
					'budget_p50' => $budget[ $op ][0],
					'budget_p95' => $budget[ $op ][1],
				)
			);
			if ( $p95 > $budget[ $op ][1] ) {
				$over[] = $op . ' p95 ' . round( $p95 ) . ' ms > ' . $budget[ $op ][1] . ' ms';
			}
		}
		self::assertSame( array(), $over, 'p95 within the R0-14 §1.1 budgets (indicative locally, E-60)' );
	}

	/**
	 * NFR-019 local load run (R0-14 §5): 1 000 manual grants for one course
	 * (admin path), then the outbox backlog is drained in bounded runs.
	 * Records p50/p95 per grant, total time and drain runs. Load run, not
	 * part of the suite: runs only with `CCAP_PERF_P95=1`. The group with
	 * 1 000 seats and parallel L1 learning requests need R-M (E-192).
	 *
	 * @group NFR-019
	 * @group load
	 */
	public function test_NFR_019_bulk_grants_local(): void {
		if ( '1' !== (string) getenv( 'CCAP_PERF_P95' ) ) {
			self::markTestSkipped( 'Load run: set CCAP_PERF_P95=1.' );
		}
		$c     = $this->course( 5 );
		$users = array();
		for ( $i = 0; $i < 1000; $i++ ) {
			$users[] = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		}
		$admin = Actor::user( $this->admin );
		$times = array();
		$t0    = microtime( true );
		foreach ( $users as $user ) {
			$s       = hrtime( true );
			$id      = GrantService::current()->grant_manual( $admin, $user, $c['course'], wp_generate_uuid4(), 'Bulk enrolment load run' );
			$times[] = ( hrtime( true ) - $s ) / 1e6;
			self::assertGreaterThan( 0, $id );
		}
		$total = microtime( true ) - $t0;
		$db    = Database::current();
		$open  = static fn(): int => (int) $db->scalar( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_outbox_delivery' ) . "` WHERE status IN ('pending','dispatching')" );
		$queue = $open();
		$runs  = 0;
		$max   = 0.0;
		while ( $open() > 0 && $runs < 200 ) {
			++$runs;
			$s = microtime( true );
			OutboxDispatcher::current()->dispatch();
			$max = max( $max, microtime( true ) - $s );
		}
		sort( $times );
		self::report(
			'NFR-019',
			array(
				'grants'      => count( $times ),
				'p50_ms'      => round( $times[ (int) floor( 0.5 * ( count( $times ) - 1 ) ) ], 1 ),
				'p95_ms'      => round( $times[ (int) floor( 0.95 * ( count( $times ) - 1 ) ) ], 1 ),
				'total_s'     => round( $total, 1 ),
				'outbox_open' => $queue,
				'drain_runs'  => $runs,
				'drain_max_s' => round( $max, 2 ),
			)
		);
		self::assertSame( 1000, (int) $db->scalar( $db->prepare( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_grant' ) . "` WHERE course_id = %d AND status = 'active'", $c['course'] ) ) );
		self::assertSame( 0, $open(), 'outbox backlog drained' );
		self::assertLessThan( 20.0, $max, 'each drain run within its budget' );
	}

	/**
	 * SEAM-109 metrics (E-840): the operating metrics stay within their own
	 * query budget (`Metrics::QUERY_BUDGET`) and use the same number of
	 * queries on an empty site and on the `ci` volume (12 000 grants and
	 * grant events, 11 000 audit rows, 1 500 deliveries); no own SELECT
	 * scans a seeded table (scan rule R0-14 §1.1, NFR-002/NFR-003).
	 *
	 * @group SEAM-109
	 * @group NFR-002
	 * @group NFR-003
	 */
	public function test_SEAM_109_metrics_query_budget_and_scan_rule(): void {
		$db    = Database::current();
		$c     = $this->course( 0 );
		$small = self::measure( static fn() => \CourseCaptain\Ops\Metrics::collect( $db ) );

		$now  = $db->now();
		$rows = array();
		for ( $u = 1; $u <= 12000; $u++ ) {
			$status = 0 === $u % 50 ? 'pending_confirmation' : 'active';
			$rows[] = $db->prepare( '(%s, %d, %d, %s, %s, %s, %s, %s)', $db->uuid(), 300000 + $u, $c['course'], $status, 'perf', 'src-' . $u, $db->now( - ( $u % 900 ) * 3600 ), $now );
		}
		foreach ( array_chunk( $rows, 1000 ) as $chunk ) {
			$db->execute( 'INSERT INTO `' . $db->table( 'ccap_grant' ) . '` (uid, user_id, course_id, status, source_type, source_id, created_at, updated_at) VALUES ' . implode( ',', $chunk ) );
		}
		$db->execute( 'INSERT INTO `' . $db->table( 'ccap_grant_event' ) . "` (grant_id, event_type, from_status, to_status, occurred_at, created_at) SELECT id, 'created', NULL, 'active', created_at, created_at FROM `" . $db->table( 'ccap_grant' ) . "` WHERE status = 'active'" );
		$audit = array();
		for ( $i = 1; $i <= 11000; $i++ ) {
			$audit[] = $db->prepare( '(%s, %s, %s, %s, %s)', 0 === $i % 10 ? 'job_retried' : 'question_saved', 'perf', (string) $i, str_repeat( 'a', 64 ), $db->now( - ( $i % 20 ) * DAY_IN_SECONDS ) );
		}
		foreach ( array_chunk( $audit, 1000 ) as $chunk ) {
			$db->execute( 'INSERT INTO `' . $db->table( 'ccap_audit_log' ) . '` (action, object_type, object_id, row_hash, created_at) VALUES ' . implode( ',', $chunk ) );
		}
		for ( $i = 0; $i < 1500; $i++ ) {
			Outbox::record( $db, 'perf.tick', 'perf', 'm' . $i, 1, array() );
		}
		$db->execute( 'ANALYZE TABLE `' . $db->table( 'ccap_grant' ) . '`, `' . $db->table( 'ccap_grant_event' ) . '`, `' . $db->table( 'ccap_audit_log' ) . '`, `' . $db->table( 'ccap_outbox_delivery' ) . '`' );

		$large  = self::measure( static fn() => \CourseCaptain\Ops\Metrics::collect( $db ) );
		$report = \CourseCaptain\Ops\Metrics::collect( $db );
		$tables = array( $db->table( 'ccap_grant' ), $db->table( 'ccap_grant_event' ), $db->table( 'ccap_audit_log' ), $db->table( 'ccap_outbox_delivery' ) );
		$scans  = array();
		foreach ( array_unique( $large['selects'] ) as $sql ) {
			foreach ( $db->rows( 'EXPLAIN ' . $sql ) as $plan ) {
				if ( 'ALL' === strtoupper( (string) ( $plan['type'] ?? '' ) ) && in_array( (string) $plan['table'], $tables, true ) ) {
					$scans[] = $plan['table'] . ': ' . substr( $sql, 0, 160 );
				}
			}
		}
		self::report(
			'SEAM-109',
			array(
				'own_empty' => $small['own'],
				'own_ci'    => $large['own'],
				'ms_ci'     => $large['ms'],
				'scans'     => $scans,
			)
		);
		self::assertLessThanOrEqual( \CourseCaptain\Ops\Metrics::QUERY_BUDGET, $large['own'], 'metrics query budget' );
		self::assertSame( $small['own'] + 2, $large['own'], 'independent of the volume: only the activation lookup (grants in the window) and the orphan ID list (orphans exist) are added' );
		self::assertSame( array(), $scans, 'no full table scans of seeded tables' );
		self::assertLessThanOrEqual( \CourseCaptain\Ops\Metrics::SAMPLE_GRANTS, $report['metrics'][0]['value']['count'] + $report['metrics'][5]['value']['waiting'], 'bounded sample of the newest grants' );
		self::assertGreaterThan( 0, $report['metrics'][0]['value']['count'] );
		self::assertSame( 'warn', $report['metrics'][1]['status'], 'pending grants older than 27 h are orphaned' );
	}
}
