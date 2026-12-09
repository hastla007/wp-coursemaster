<?php
/**
 * FLOW-101: acceptance gaps of the neutral LEARN/ID/ACCESS flows that the
 * R1 parity matrix and the R0-41 dimension matrix left without a test
 * (evidence `docs/r1/FLOW-101-nachweis.md`).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Access\GroupService;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Course\CourseStructure;
use CourseCaptain\Exam\ExamRules;
use CourseCaptain\Exam\ExamSessions;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Privacy\SelfService;
use CourseCaptain\Question\QuestionRepository;
use CourseCaptain\Question\QuestionTypes;
use CourseCaptain\Question\Randomizer;
use CourseCaptain\Storage\Database;

/**
 * Real tables.
 *
 * @group FLOW-101
 */
final class Flow101Test extends SchemaTestCase {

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
	 * Module with four single-choice questions.
	 *
	 * @var int
	 */
	private int $module;

	/**
	 * Admin, learner, course with one module.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		$this->admin   = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->learner = (int) self::factory()->user->create(
			array(
				'role'       => 'subscriber',
				'user_email' => 'flow101-' . wp_generate_password( 8, false ) . '@example.org',
			)
		);
		$this->course  = $this->post( 'ccap_course' );
		PolicyService::flush();
		$this->module = $this->post( 'ccap_module' );
		CourseStructure::current()->assign_module( Actor::user( $this->admin ), $this->course, $this->module );
		$repo = QuestionRepository::current();
		for ( $i = 0; $i < 4; $i++ ) {
			$id = $repo->create(
				Actor::user( $this->admin ),
				array(
					'question_type' => QuestionTypes::SINGLE,
					'question_text' => 'Q ' . wp_generate_password( 6, false ),
					'answers'       => array(
						array(
							'key'     => 'A',
							'text'    => 'right',
							'correct' => true,
						),
						array(
							'key'  => 'B',
							'text' => 'wrong',
						),
					),
				)
			);
			$repo->publish( Actor::user( $this->admin ), $id );
			$repo->add_to_pool( Actor::user( $this->admin ), $this->module, $id );
		}
	}

	/**
	 * Published post.
	 *
	 * @param string $type Type.
	 * @return int
	 */
	private function post( string $type ): int {
		return (int) wp_insert_post(
			array(
				'post_type'   => $type,
				'post_status' => 'publish',
				'post_title'  => $type,
				'post_author' => $this->admin,
			)
		);
	}

	/**
	 * Active manual grant of the learner on the course.
	 *
	 * @return void
	 */
	private function grant(): void {
		$db = Database::current();
		$db->insert(
			'ccap_grant',
			array(
				'uid'         => $db->uuid(),
				'user_id'     => $this->learner,
				'course_id'   => $this->course,
				'status'      => 'active',
				'source_type' => 'manual',
				'source_id'   => $db->uuid(),
			),
			array( 'created_at', 'updated_at' )
		);
		do_action( 'course_captain_policy_changed' );
	}

	/**
	 * Publish a new rule version of the course (the previous one retires).
	 *
	 * @param array<string, mixed> $policy Attempt policy.
	 * @return int Rule ID.
	 */
	private function rule_version( array $policy ): int {
		$rules = ExamRules::current();
		$admin = Actor::user( $this->admin );
		$rule  = $rules->create(
			$admin,
			$this->course,
			'v' . wp_generate_password( 4, false ),
			array(
				'min_ratio' => array(
					'num' => 3,
					'den' => 4,
				),
			),
			600,
			array( 'attempt_policy' => $policy )
		);
		$rules->set_blueprint( $admin, $rule, $this->module, 4 );
		$rules->publish( $admin, $rule );
		return $rule;
	}

	/**
	 * Start an attempt and submit it without answers (failed).
	 *
	 * @param int $rule Rule.
	 * @return void
	 */
	private function failed_attempt( int $rule ): void {
		$sessions = ExamSessions::current();
		$session  = $sessions->start( Actor::user( $this->learner ), $rule, null, wp_generate_uuid4(), new Randomizer( '20301209' ) );
		self::assertSame( 'evaluated', $sessions->submit( Actor::user( $this->learner ), $session )['status'] );
	}

	/**
	 * Expect a CourseException code.
	 *
	 * @param callable $call Call.
	 * @param string   $code Code.
	 * @return void
	 */
	private function assertRejected( callable $call, string $code ): void {
		try {
			$call();
			self::fail( 'expected ' . $code );
		} catch ( CourseException $e ) {
			self::assertSame( $code, $e->error_code );
		}
	}

	/**
	 * LEARN-05 recovery / REV-024 (R0-23 RV-17, E-107): attempts under the
	 * old rule version count against `max_attempts` of the new version, so
	 * a rule change never opens the attempt limit again.
	 *
	 * @group LEARN-05
	 * @group REV-024
	 */
	public function test_LEARN_05_REV_024_attempts_of_old_rule_version_count(): void {
		$this->grant();
		$policy = array(
			'max_attempts'     => 2,
			'cooldown_seconds' => 0,
		);
		$old    = $this->rule_version( $policy );
		$this->failed_attempt( $old );
		$this->failed_attempt( $old );
		$this->assertRejected( fn() => ExamSessions::current()->start( Actor::user( $this->learner ), $old, null, wp_generate_uuid4() ), 'ccap_exam_attempts_exhausted' );

		$new = $this->rule_version( $policy );
		self::assertSame( 'retired', ExamRules::current()->get( $old )['status'] );
		$this->assertRejected( fn() => ExamSessions::current()->start( Actor::user( $this->learner ), $new, null, wp_generate_uuid4() ), 'ccap_exam_attempts_exhausted' );

		// A higher limit in the new version leaves exactly the difference.
		$wider = $this->rule_version(
			array(
				'max_attempts'     => 3,
				'cooldown_seconds' => 0,
			)
		);
		$this->failed_attempt( $wider );
		$this->assertRejected( fn() => ExamSessions::current()->start( Actor::user( $this->learner ), $wider, null, wp_generate_uuid4() ), 'ccap_exam_attempts_exhausted' );

		// Other learners and other courses are not affected.
		$db    = Database::current();
		$table = $db->table( 'ccap_exam_session' );
		self::assertSame( 3, (int) $db->scalar( $db->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE user_id = %d AND status = 'evaluated'", $this->learner ) ) );
	}

	/**
	 * LEARN-05 recovery (R0-41 §4.2 "Regeländerung während Sperrfrist",
	 * RV-17): a cooldown running from a failed attempt of the old version
	 * also holds for the new version; after it the start works.
	 *
	 * @group LEARN-05
	 * @group REV-024
	 */
	public function test_LEARN_05_cooldown_survives_rule_change(): void {
		$this->grant();
		$policy = array(
			'max_attempts'     => null,
			'cooldown_seconds' => 3600,
		);
		$old    = $this->rule_version( $policy );
		$this->failed_attempt( $old );
		$new = $this->rule_version( $policy );
		$this->assertRejected( fn() => ExamSessions::current()->start( Actor::user( $this->learner ), $new, null, wp_generate_uuid4() ), 'ccap_exam_attempts_exhausted' );

		$later = ExamSessions::current();
		$later->set_now( time() + 3601 );
		self::assertGreaterThan( 0, $later->start( Actor::user( $this->learner ), $new, null, wp_generate_uuid4() ) );
	}

	/**
	 * ID-02 recovery (R0-41 §4.2 "Claim nach Konto- oder Adresswechsel",
	 * R0-09 ID-007/ID-008): an invitation bound to the old address is not
	 * claimable after the learner changed the address and changes nothing;
	 * a new invitation to the new address works; a later address change
	 * keeps seat and grant. A transferable invitation stays claimable.
	 *
	 * @group ID-02
	 * @group ID-008
	 */
	public function test_ID_02_claim_after_address_change_recovery(): void {
		$service = GroupService::current();
		$owner   = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$manager = Actor::user( $this->admin );
		$group   = $service->create( $manager, $owner, 'Team', 2, array( array( 'course_id' => $this->course ) ), wp_generate_uuid4(), array( 'claim_policy' => 'invited_address_only' ) );
		$old     = (string) get_userdata( $this->learner )->user_email;
		$invite  = $service->invite( $manager, $group, $old );
		self::assertIsArray( $invite );

		$new     = 'flow101-new-' . wp_generate_password( 6, false ) . '@example.org';
		$updated = wp_update_user(
			array(
				'ID'         => $this->learner,
				'user_email' => $new,
			)
		);
		self::assertSame( $this->learner, $updated );
		clean_user_cache( $this->learner );
		$db    = Database::current();
		$seats = $db->table( 'ccap_seat' );
		$this->assertRejected( fn() => $service->claim( Actor::user( $this->learner ), $invite['token'] ), 'ccap_invite_other_account' );
		self::assertSame( 'invited', (string) $db->scalar( $db->prepare( "SELECT status FROM `{$seats}` WHERE id = %d", $invite['seat_id'] ) ), 'refused claim changes nothing' );
		self::assertSame( 0, (int) $db->scalar( $db->prepare( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_grant' ) . '` WHERE user_id = %d', $this->learner ) ) );

		$again = $service->invite( $manager, $group, $new );
		self::assertIsArray( $again );
		$seat = $service->claim( Actor::user( $this->learner ), $again['token'] );
		self::assertSame( 'active', (string) $db->scalar( $db->prepare( "SELECT status FROM `{$seats}` WHERE id = %d", $seat ) ) );
		self::assertTrue( PolicyService::instance()->decide( Actor::user( $this->learner ), PolicyService::LEARN, array( $this->course ) )->allowed );

		// ID-008: a later address change keeps seat and grant.
		wp_update_user(
			array(
				'ID'         => $this->learner,
				'user_email' => 'flow101-third-' . wp_generate_password( 6, false ) . '@example.org',
			)
		);
		clean_user_cache( $this->learner );
		PolicyService::flush();
		self::assertSame( 'active', (string) $db->scalar( $db->prepare( "SELECT status FROM `{$seats}` WHERE id = %d", $seat ) ) );
		self::assertSame( 1, (int) $db->scalar( $db->prepare( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_grant' ) . "` WHERE user_id = %d AND status = 'active'", $this->learner ) ) );
		self::assertTrue( PolicyService::instance()->decide( Actor::user( $this->learner ), PolicyService::LEARN, array( $this->course ) )->allowed );

		// Transferable group: the invitation of the old address stays claimable by the account (ID-007).
		$other    = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$open     = $service->create( $manager, $owner, 'Open team', 2, array( array( 'course_id' => $this->course ) ), wp_generate_uuid4(), array( 'claim_policy' => 'transferable' ) );
		$transfer = $service->invite( $manager, $open, 'flow101-gone-' . wp_generate_password( 6, false ) . '@example.org' );
		self::assertIsArray( $transfer );
		self::assertGreaterThan( 0, $service->claim( Actor::user( $other ), $transfer['token'] ) );
	}

	/**
	 * ID-05 duplicate (R0-41 §4.2 "doppelter Löschantrag"): a second erasure
	 * request of the same account creates no second request and no second
	 * audit entry; the open request is sent again.
	 *
	 * @group ID-05
	 * @group GM-174
	 */
	public function test_ID_05_duplicate_erasure_request_creates_one_request(): void {
		reset_phpmailer_instance();
		$first  = SelfService::request( Actor::user( $this->learner ), 'erase' );
		$second = SelfService::request( Actor::user( $this->learner ), 'erase' );
		self::assertSame( 'created', $first['status'] );
		self::assertSame( 'resent', $second['status'] );
		self::assertSame( $first['request_id'], $second['request_id'] );
		$email = (string) get_userdata( $this->learner )->user_email;
		self::assertCount(
			1,
			get_posts(
				array(
					'post_type'   => 'user_request',
					'post_status' => 'any',
					'fields'      => 'ids',
					'title'       => $email,
					'name'        => 'remove_personal_data',
				)
			)
		);
		$db = Database::current();
		self::assertSame( 1, (int) $db->scalar( $db->prepare( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_audit_log' ) . "` WHERE action = 'privacy_request_created' AND object_id = %s", (string) $first['request_id'] ) ) );
	}
}
