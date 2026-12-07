<?php
/**
 * R1-18 live E2E: load `cc-fixture-neutral-v1` into the test site and
 * prepare the reference flows (live-flows.sh).
 *
 * Usage: php tools/qa/e2e/live-setup.php <site dir> <command> [args]
 *
 * - `setup` (default, plugin active) loads the fixture, sets the fixed E2E
 *   password of `cc_fx_lea` and `cc_fx_ole` from CCAP_E2E_PASS (R0-05 §2.7:
 *   only E2E accounts get fixed test passwords), switches
 *   `certificates.auto_issue` on and prints the IDs as JSON.
 * - `dispatch` runs the outbox and the notification queue (what WP-Cron
 *   does on a real site).
 * - `users` creates the flow accounts with the E2E password: `cc_e2e_author`
 *   (Course Manager: Flow 1 author and Flow 3 group manager), `cc_e2e_mia`
 *   (learner with a manual grant on C-A: Flow 2 on the phone) and
 *   `cc_e2e_ina` (invited person of Flow 3, no access yet).
 * - `bank <course id> <module ids, comma separated>` creates the question
 *   bank and the exam rule of the reference course as the author through
 *   the domain services: 50 questions (40 single choice, 10 multiple
 *   choice; correct is always "Antwort A …" resp. "Antwort A/B …"), spread
 *   17/17/16 over the module pools, and a published exam rule "20 from 50"
 *   (7/7/6), pass mark 70 %, 30 minutes. There is no question bank or exam
 *   rule editor in the admin yet (R0-11 A-07/A-08, R1-05 A-5); this step
 *   stands in for it and is timed separately.
 * - `quiz <lesson id> <module id> [n]` attaches the first n (5) questions of
 *   the module pool to a quiz lesson as inline questions (no editor or
 *   service for that yet). A quiz with `source: module_pool` draws its
 *   questions from the module pool instead (UI-F5, `Question\QuizPool`).
 * - `uid <post id>` prints the object UID of a course.
 * - `exam-pool <rule id>` (E-730) prints what a draw of the rule delivers
 *   now: `planned` (blueprint total), `expected` (draw size without the
 *   questions the rights lock holds back) and `withheld` (fixture key →
 *   reason). `setup` prints the same for ER-A as `er_a`.
 * - `release-rights <rule id>` (E-730) releases Q-A3-010 and FC-A-07
 *   (`unknown`) as `licensed` overrides, as the delivery golden masters do
 *   (NeutralFixture::release_rights), and prints `exam-pool` afterwards.
 * - `redeemer` (R3-13, redeem-a11y.sh) stores the codes of the E2E code
 *   redeemer (`mu-e2e-code-redeemer.php`: C-A, C-B, one pending code) and
 *   enables it as the operator; prints the enabled redeemers and the UID of C-B.
 * - `builder <lesson id>` (R2-04, builder-a11y.js) creates a quiz lesson
 *   "R2-04 Quiz" without questions in the module of the given lesson and
 *   prints its ID and the module ID; the questions are then created in the
 *   lesson editor.
 * - `staff` (FLOW-205, journey-trainer.sh) creates `cc_e2e_trainer` (Course
 *   Trainer) and `cc_e2e_support` (Course Support) with the E2E password and
 *   prints their IDs (role rights of the operator journey).
 * - `source <command> <login> <code>` (FLOW-205, journey-learner.sh) lets the
 *   E2E code redeemer send `grant.revoke`, `grant.suspend` or `grant.resume`
 *   for the source reference of a redeemed code, as a shop does on a refund;
 *   prints the connector's answer.
 *
 * @package CourseCaptain
 */

use CourseCaptain\Exam\ExamRules;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Roles;
use CourseCaptain\Question\QuestionRepository;
use CourseCaptain\Question\QuestionTypes;
use CourseCaptain\Settings\Settings;
use CourseCaptain\Tests\Support\Fixtures\NeutralFixture;

if ( PHP_SAPI !== 'cli' || ! isset( $argv[1] ) ) {
	exit( 2 );
}
$_SERVER['HTTP_HOST'] = 'localhost';
require rtrim( $argv[1], '/' ) . '/wp-load.php';
$ccap_command = $argv[2] ?? 'setup';
if ( 'dispatch' === $ccap_command ) {
	\CourseCaptain\Event\OutboxDispatcher::current()->dispatch();
	\CourseCaptain\Event\OutboxDispatcher::current()->dispatch();
	// Mails of the notification queue (live-flows.sh captures wp_mail in a must-use plugin).
	\CourseCaptain\Notification\NotificationService::current()->process_queue();
	exit( 0 );
}
require_once dirname( __DIR__, 3 ) . '/tests/support/Fixtures/NeutralFixture.php';

/**
 * E-730: what the exam draw of a rule may deliver right now. `planned` is the blueprint total,
 * `expected` the number a draw yields (per blueprint at most the deliverable pool), `withheld` the
 * fixture keys of pool questions the delivery lock holds back (R0-10 §2.2) with their reason.
 *
 * @param int $rule_id Exam rule.
 * @return array{planned: int, expected: int, withheld: array<string, string>}
 */
function ccap_e2e_exam_pool( int $rule_id ): array {
	$repo = QuestionRepository::current();
	$gate = \CourseCaptain\Access\RightsGate::current();
	$out  = array(
		'planned'  => 0,
		'expected' => 0,
		'withheld' => array(),
	);
	foreach ( (array) ExamRules::current()->get( $rule_id )['blueprints'] as $blueprint ) {
		$module           = (int) $blueprint['module_id'];
		$count            = (int) $blueprint['question_count'];
		$all              = $repo->pool_revisions( $module, true, true );
		$out['planned']  += $count;
		$out['expected'] += min( $count, count( $repo->pool_revisions( $module, true ) ) );
		foreach ( $gate->questions( array_keys( $all ) ) as $question => $reason ) {
			$text = (string) ( $repo->revision( $all[ $question ] )['question_text'] ?? '' );
			$key  = preg_match( '/[AB]\d-\d{3}/', $text, $match ) ? $match[0] : 'id:' . $question;

			$out['withheld'][ $key ] = $reason;
		}
	}
	return $out;
}

if ( 'exam-pool' === $ccap_command ) {
	echo wp_json_encode( ccap_e2e_exam_pool( (int) ( $argv[3] ?? 0 ) ) );
	exit( 0 );
}

if ( 'release-rights' === $ccap_command ) {
	// E-730: Flow 2 first checks the hold-back of Q-A3-010 (`unknown`), then releases the fixture's
	// unclear items like the delivery golden masters do, so that the full exam can certify.
	if ( null !== \CourseCaptain\Access\RightsGate::current()->question( NeutralFixture::question( 'A3-010' ) ) ) {
		NeutralFixture::release_rights( array( 'users' => array( 'admin' => (int) get_user_by( 'login', 'cc_fx_admin' )->ID ) ) );
		\CourseCaptain\Cache\StructureCache::invalidate();
	}
	echo wp_json_encode( ccap_e2e_exam_pool( (int) ( $argv[3] ?? 0 ) ) );
	exit( 0 );
}

if ( 'uid' === $ccap_command ) {
	echo ( new \CourseCaptain\Course\ObjectIdentity( \CourseCaptain\Storage\Database::current() ) )->ensure( get_post( (int) ( $argv[3] ?? 0 ) ) );
	exit( 0 );
}

if ( 'redeemer' === $ccap_command ) {
	// R3-13 (redeem-a11y.sh): codes of the E2E redeemer (mu-e2e-code-redeemer.php) and its operator opt-in.
	update_option(
		'ccap_e2e_codes',
		array(
			'E2E-GRANT-0001' => (int) NeutralFixture::object( 'course', 'cc-fx-course-a' ),
			'E2E-GRANT-0002' => (int) NeutralFixture::object( 'course', 'cc-fx-course-b' ),
			'E2E-PEND-0001'  => 'pending',
		),
		false
	);
	\CourseCaptain\Connector\ConnectorRegistry::instance()->enable( Actor::cli(), 'e2e-codes' );
	echo wp_json_encode(
		array(
			'redeemers'    => \CourseCaptain\Learner\CodeRedeemRoutes::redeemers( true ),
			'course_b_uid' => ( new \CourseCaptain\Course\ObjectIdentity( \CourseCaptain\Storage\Database::current() ) )->ensure( get_post( (int) NeutralFixture::object( 'course', 'cc-fx-course-b' ) ) ),
		)
	);
	exit( 0 );
}

if ( 'users' === $ccap_command ) {
	$ccap_ids = array();
	foreach ( array(
		'author' => array( Roles::COURSE_MANAGER, 'author@example.test' ),
		'mia'    => array( 'subscriber', 'mia@example.test' ),
		'ina'    => array( 'subscriber', 'ina@example.test' ),
	) as $ccap_key => $ccap_def ) {
		$ccap_ids[ $ccap_key ] = (int) wp_insert_user(
			array(
				'user_login'   => 'cc_e2e_' . $ccap_key,
				'user_email'   => $ccap_def[1],
				'user_pass'    => (string) getenv( 'CCAP_E2E_PASS' ),
				'role'         => $ccap_def[0],
				'display_name' => ucfirst( $ccap_key ) . ' E2E',
			)
		);
	}
	PolicyService::flush();
	$ccap_admin = get_user_by( 'login', 'cc_fx_admin' );
	\CourseCaptain\Access\GrantService::current()->grant_manual( Actor::user( (int) $ccap_admin->ID ), $ccap_ids['mia'], (int) NeutralFixture::object( 'course', 'cc-fx-course-a' ), wp_generate_uuid4(), 'E2E mobile learner' );
	// The author starts the editor without the welcome guide (a per-user preference, not product state).
	update_user_meta( $ccap_ids['author'], $GLOBALS['wpdb']->get_blog_prefix() . 'persisted_preferences', array( 'core/edit-post' => array( 'welcomeGuide' => false ), 'core' => array( 'enableChoosePatternModal' => false ), '_modified' => gmdate( 'c' ) ) );
	echo wp_json_encode( $ccap_ids );
	exit( 0 );
}

if ( 'staff' === $ccap_command ) {
	// FLOW-205 (journey-trainer.sh): staff roles without the course manager's rights.
	$ccap_ids = array();
	foreach ( array(
		'trainer' => array( Roles::TRAINER, 'trainer@example.test' ),
		'support' => array( Roles::SUPPORT, 'support@example.test' ),
	) as $ccap_key => $ccap_def ) {
		$ccap_ids[ $ccap_key ] = (int) wp_insert_user(
			array(
				'user_login'   => 'cc_e2e_' . $ccap_key,
				'user_email'   => $ccap_def[1],
				'user_pass'    => (string) getenv( 'CCAP_E2E_PASS' ),
				'role'         => $ccap_def[0],
				'display_name' => ucfirst( $ccap_key ) . ' E2E',
			)
		);
	}
	PolicyService::flush();
	echo wp_json_encode( $ccap_ids );
	exit( 0 );
}

if ( 'source' === $ccap_command ) {
	// FLOW-205 (journey-learner.sh): the shop side of a refund through the E2E code redeemer.
	\CourseCaptain\Connector\ConnectorRegistry::instance()->boot();
	$ccap_user   = get_user_by( 'login', (string) ( $argv[4] ?? '' ) );
	$ccap_result = null;
	if ( false !== $ccap_user && in_array( $argv[3] ?? '', array( 'grant.revoke', 'grant.suspend', 'grant.resume' ), true ) ) {
		$ccap_result = apply_filters( 'ccap_e2e_source_command', null, (string) $argv[3], (int) $ccap_user->ID, (string) ( $argv[5] ?? '' ) );
	}
	echo wp_json_encode( $ccap_result instanceof \WP_Error ? array( 'error' => $ccap_result->get_error_code() ) : $ccap_result );
	exit( is_array( $ccap_result ) ? 0 : 1 );
}

if ( 'bank' === $ccap_command ) {
	$ccap_course  = (int) ( $argv[3] ?? 0 );
	$ccap_modules = array_map( 'intval', explode( ',', (string) ( $argv[4] ?? '' ) ) );
	$ccap_author  = Actor::user( (int) get_user_by( 'login', 'cc_e2e_author' )->ID );
	wp_set_current_user( $ccap_author->user_id );
	PolicyService::flush();
	$ccap_repo   = QuestionRepository::current();
	$ccap_counts = array( 17, 17, 16 );
	$ccap_n      = 0;
	foreach ( $ccap_modules as $ccap_i => $ccap_module ) {
		for ( $ccap_j = 0; $ccap_j < $ccap_counts[ $ccap_i ]; $ccap_j++ ) {
			++$ccap_n;
			$ccap_key   = sprintf( 'RK-Q-%03d', $ccap_n );
			$ccap_multi = 0 === $ccap_n % 5;
			$ccap_q     = $ccap_repo->create(
				$ccap_author,
				array(
					'question_type' => $ccap_multi ? QuestionTypes::MULTI : QuestionTypes::SINGLE,
					'question_text' => $ccap_key . ': ' . ( $ccap_multi ? 'Welche Aussagen treffen zu?' : 'Welche Aussage trifft zu?' ),
					'answers'       => array_map(
						static fn( string $l ): array => array(
							'key'     => $l,
							'text'    => 'Antwort ' . $l . ' zu ' . $ccap_key,
							'correct' => 'A' === $l || ( $ccap_multi && 'B' === $l ),
						),
						array( 'A', 'B', 'C', 'D' )
					),
				)
			);
			$ccap_repo->publish( $ccap_author, $ccap_q );
			$ccap_repo->add_to_pool( $ccap_author, $ccap_module, $ccap_q );
		}
	}
	$ccap_rules = ExamRules::current();
	$ccap_rule  = $ccap_rules->create(
		$ccap_author,
		$ccap_course,
		'rk-e2e-v1',
		array(
			'min_ratio' => array(
				'num' => 14,
				'den' => 20,
			),
		),
		1800
	);
	foreach ( array( 7, 7, 6 ) as $ccap_i => $ccap_count ) {
		$ccap_rules->set_blueprint( $ccap_author, $ccap_rule, $ccap_modules[ $ccap_i ], $ccap_count );
	}
	$ccap_rules->publish( $ccap_author, $ccap_rule );
	echo wp_json_encode(
		array(
			'questions' => $ccap_n,
			'rule_id'   => $ccap_rule,
			'rule_uid'  => (string) $ccap_rules->get( $ccap_rule )['uid'],
		)
	);
	exit( 0 );
}

if ( 'builder' === $ccap_command ) {
	$ccap_admin  = Actor::user( (int) get_user_by( 'login', 'cc_fx_admin' )->ID );
	$ccap_module = (int) wp_get_post_parent_id( (int) ( $argv[3] ?? 0 ) );
	$ccap_lesson = (int) wp_insert_post(
		array(
			'post_type'   => 'ccap_lesson',
			'post_status' => 'publish',
			'post_parent' => $ccap_module,
			'post_title'  => 'R2-04 Quiz',
			'menu_order'  => 999,
			'post_author' => $ccap_admin->user_id,
		)
	);
	wp_set_current_user( $ccap_admin->user_id );
	\CourseCaptain\Activity\ActivityService::current()->define( $ccap_admin, $ccap_lesson, 'quiz', array( 'source' => 'inline' ) );
	echo wp_json_encode(
		array(
			'lesson' => $ccap_lesson,
			'module' => $ccap_module,
		)
	);
	exit( 0 );
}

if ( 'quiz' === $ccap_command ) {
	// Inline questions of a quiz lesson: the first n questions of a module pool (the lesson
	// editor's "Questions of this lesson" panel does the same since R2-04; Flow 1 keeps this step).
	$ccap_lesson = (int) ( $argv[3] ?? 0 );
	$ccap_db     = \CourseCaptain\Storage\Database::current();
	foreach ( array_slice( QuestionRepository::current()->pool( (int) ( $argv[4] ?? 0 ) ), 0, (int) ( $argv[5] ?? 5 ) ) as $ccap_i => $ccap_q ) {
		$ccap_db->insert(
			'ccap_activity_question',
			array(
				'activity_id' => $ccap_lesson,
				'question_id' => $ccap_q,
				'sort_order'  => $ccap_i + 1,
			)
		);
	}
	\CourseCaptain\Cache\StructureCache::invalidate();
	echo wp_json_encode( array( 'inline' => count( \CourseCaptain\Question\QuestionPresenter::current()->inline_questions( $ccap_lesson ) ) ) );
	exit( 0 );
}

$ccap_dir = rtrim( $argv[1], '/' ) . '/ccap-fixture';
wp_mkdir_p( $ccap_dir );
$ccap_fx = NeutralFixture::load( $ccap_dir );
wp_set_password( (string) getenv( 'CCAP_E2E_PASS' ), $ccap_fx['users']['lea'] );
// U-L2 drives the exam room cases GM-050/GM-051 (tools/qa/e2e/exam-room.js).
wp_set_password( (string) getenv( 'CCAP_E2E_PASS' ), $ccap_fx['users']['ole'] );
Settings::save( Actor::user( $ccap_fx['users']['admin'] ), 'certificates', array( 'auto_issue' => true ), array( 'auto_issue' ), Settings::rev( 'certificates' ) );
echo wp_json_encode(
	array(
		'course_a_uid' => ( new \CourseCaptain\Course\ObjectIdentity( \CourseCaptain\Storage\Database::current() ) )->ensure( get_post( $ccap_fx['courses']['C-A'] ) ),
		'course_a'     => $ccap_fx['courses']['C-A'],
		'lesson_a_01'  => NeutralFixture::object( 'lesson', 'cc-fx-l-a-01' ),
		'rule_er_a'    => $ccap_fx['rules']['ER-A'],
		'er_a'         => ccap_e2e_exam_pool( (int) $ccap_fx['rules']['ER-A'] ),
	)
);
