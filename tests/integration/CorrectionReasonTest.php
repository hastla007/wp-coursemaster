<?php
/**
 * E-372 / SUP-007: correction actions without a reason of at least 10
 * characters are rejected without effect; the reason is in the audit.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Access\GrantService;
use CourseCaptain\Access\GrantTransitions as S;
use CourseCaptain\Access\GroupService;
use CourseCaptain\Admin\AdminUi;
use CourseCaptain\Admin\LearnersScreen;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Event\OutboxDispatcher;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Ops\RepairService;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\LearnerLock;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Progress\ProgressReset;
use CourseCaptain\Rest\RestContract;
use CourseCaptain\Settings\Settings;
use CourseCaptain\Storage\Database;
use CourseCaptain\Support\Reason;

/**
 * Real tables.
 *
 * @group E-372
 * @group SUP-007
 * @group R1-38
 */
final class CorrectionReasonTest extends SchemaTestCase {

	/**
	 * Nine characters after trim.
	 */
	private const SHORT = '   Ticket 47   ';

	/**
	 * Ten characters.
	 */
	private const OK = 'Ticket 471';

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
	 * Setup.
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
				'post_title'  => 'Reasons',
				'post_author' => $this->admin,
			)
		);
		PolicyService::flush();
	}

	/**
	 * Admin actor.
	 *
	 * @return Actor
	 */
	private function admin(): Actor {
		return Actor::user( $this->admin );
	}

	/**
	 * Exception of a callback (null when none).
	 *
	 * @param callable $call Callback.
	 * @return CourseException|null
	 */
	private static function error( callable $call ): ?CourseException {
		try {
			$call();
		} catch ( CourseException $e ) {
			return $e;
		}
		return null;
	}

	/**
	 * Assert the E-372 rejection.
	 *
	 * @param callable $call  Callback.
	 * @param string   $label Label.
	 * @return void
	 */
	private static function assertReasonRejected( callable $call, string $label ): void {
		$e = self::error( $call );
		self::assertNotNull( $e, $label );
		self::assertSame( 'ccap_reason_required', $e->error_code, $label );
		self::assertSame( 422, $e->status, $label );
		self::assertSame( array( Reason::TOO_SHORT ), array_values( $e->data['errors'] ), $label );
	}

	/**
	 * Audit rows of an action.
	 *
	 * @param string $action Action.
	 * @return list<array<string, mixed>>
	 */
	private static function audits( string $action ): array {
		$db = Database::current();
		return $db->rows( $db->prepare( 'SELECT object_id, reason, context FROM `' . $db->table( 'ccap_audit_log' ) . '` WHERE action = %s ORDER BY id', $action ) );
	}

	/**
	 * Learners screen form.
	 *
	 * @param string               $op     Operation.
	 * @param int                  $target Object.
	 * @param array<string, mixed> $data   Fields.
	 * @return string Result code.
	 */
	private function screen( string $op, int $target, array $data ): string {
		wp_set_current_user( $this->admin );
		$post = array(
			'op'       => $op,
			'object'   => $target,
			'course'   => $this->course,
			'_wpnonce' => wp_create_nonce( AdminUi::nonce_action( LearnersScreen::ACTION, $op, $target ) ),
		) + $data;
		return (string) LearnersScreen::process( $post, $this->admin )['result'];
	}

	/**
	 * Grant status.
	 *
	 * @param int $grant Grant.
	 * @return string
	 */
	private static function status( int $grant ): string {
		$db = Database::current();
		return (string) $db->scalar( $db->prepare( 'SELECT status FROM `' . $db->table( 'ccap_grant' ) . '` WHERE id = %d', $grant ) );
	}

	/**
	 * K-01, K-02 (incl. manual end), K-03, K-04: grant corrections.
	 */
	public function test_SUP_007_grant_corrections(): void {
		$grants = GrantService::current();
		self::assertReasonRejected( fn() => $grants->grant_manual( $this->admin(), $this->learner, $this->course, wp_generate_uuid4(), self::SHORT ), 'K-01 manual grant' );
		self::assertSame( 0, (int) Database::current()->scalar( 'SELECT COUNT(*) FROM `' . Database::current()->table( 'ccap_grant' ) . '`' ), 'no effect' );

		$grant = $grants->grant_manual( $this->admin(), $this->learner, $this->course, wp_generate_uuid4(), '  ' . self::OK . '  ', array( 'valid_until' => Database::current()->now( 86400 ) ) );
		self::assertSame( self::OK, self::audits( 'grant.manual_created' )[0]['reason'], 'trimmed reason in the audit' );

		self::assertReasonRejected( fn() => $grants->extend( $this->admin(), $grant, Database::current()->now( 2 * 86400 ), self::SHORT ), 'K-02 extend' );
		$grants->extend( $this->admin(), $grant, Database::current()->now( 2 * 86400 ), 'Ticket 4712: goodwill' );
		self::assertSame( 'Ticket 4712: goodwill', self::audits( 'grant.extended' )[0]['reason'] );

		self::assertSame( 'ccap_reason_required', $this->screen( 'suspend', $grant, array( 'reason' => self::SHORT ) ), 'K-04 suspend' );
		self::assertSame( S::ACTIVE, self::status( $grant ) );
		self::assertSame( 'ok', $this->screen( 'suspend', $grant, array( 'reason' => 'Ticket 4713: unpaid' ) ) );
		self::assertSame( 'Ticket 4713: unpaid', self::audits( 'grant.suspended_manually' )[0]['reason'] );
		self::assertSame( 'ccap_reason_required', $this->screen( 'resume', $grant, array( 'reason' => '' ) ), 'K-04 release' );
		self::assertSame( 'ok', $this->screen( 'resume', $grant, array( 'reason' => 'Ticket 4713: paid now' ) ) );

		self::assertSame(
			'ccap_reason_required',
			$this->screen(
				'revoke',
				$grant,
				array(
					'reason'  => self::SHORT,
					'confirm' => '1',
				)
			),
			'K-03 revoke'
		);
		self::assertSame( S::ACTIVE, self::status( $grant ) );

		// Manual end (G-10): end date in the past, reason in the audit.
		self::assertReasonRejected( fn() => $grants->extend( $this->admin(), $grant, Database::current()->now( -60 ), self::SHORT ), 'K-02 manual end' );
		self::assertSame( S::EXPIRED, $grants->extend( $this->admin(), $grant, Database::current()->now( -60 ), 'Ticket 4714: ended early' ) );
		$ended = self::audits( 'grant.extended' );
		self::assertSame( 'Ticket 4714: ended early', end( $ended )['reason'] );
		self::assertTrue( (bool) json_decode( (string) end( $ended )['context'], true )['ended'] );

		$other = $grants->grant_manual( $this->admin(), $this->learner, $this->course, wp_generate_uuid4(), self::OK );
		self::assertSame(
			'ok',
			$this->screen(
				'revoke',
				$other,
				array(
					'reason'  => 'Ticket 4715: fraud case',
					'confirm' => '1',
				)
			)
		);
		self::assertSame( 'Ticket 4715: fraud case', self::audits( 'grant.revoked_manually' )[0]['reason'] );
	}

	/**
	 * K-11 progress reset (staff; self-reset without reason) and K-12 lock/lift.
	 */
	public function test_SUP_007_progress_reset_and_learner_lock(): void {
		$reset = ProgressReset::current();
		self::assertReasonRejected( fn() => $reset->reset_course( $this->admin(), $this->learner, $this->course, self::SHORT ), 'K-11 reset' );
		self::assertSame( array(), self::audits( 'progress_reset' ) );
		self::assertSame(
			'ccap_reason_required',
			$this->screen(
				'reset',
				$this->learner,
				array(
					'reason'       => self::SHORT,
					'confirm_word' => 'RESET',
				)
			)
		);
		$reset->reset_course( $this->admin(), $this->learner, $this->course, self::OK );
		self::assertSame( self::OK, self::audits( 'progress_reset' )[0]['reason'] );

		$lock = LearnerLock::current();
		self::assertReasonRejected( fn() => $lock->lock( $this->admin(), $this->learner, 'abuse' ), 'K-12 lock without text' );
		self::assertReasonRejected( fn() => $lock->lock( $this->admin(), $this->learner, 'abuse', self::SHORT ), 'K-12 lock' );
		self::assertNull( $lock->active( $this->learner ) );
		$lock->lock( $this->admin(), $this->learner, 'abuse', 'Ticket 4716: spam posts' );
		self::assertSame( 'Ticket 4716: spam posts', self::audits( 'learner_locked' )[0]['reason'] );
		self::assertReasonRejected( fn() => $lock->lift( $this->admin(), $this->learner, self::SHORT ), 'K-12 lift' );
		self::assertNotNull( $lock->active( $this->learner ) );
		$lock->lift( $this->admin(), $this->learner, 'Ticket 4716: cleared' );
		self::assertSame( 'Ticket 4716: cleared', self::audits( 'learner_unlocked' )[0]['reason'] );
	}

	/**
	 * Group reinstatement, outbox replay of delivered events, held mails
	 * (K-16/K-17 follow-up), retention reason (E-245); REST problem body
	 * carries the field error.
	 */
	public function test_SUP_007_other_corrections_and_rest_body(): void {
		self::assertReasonRejected( fn() => GroupService::current()->reinstate( $this->admin(), 999999, self::SHORT ), 'group reinstatement' );
		self::assertReasonRejected( fn() => OutboxDispatcher::current()->replay( $this->admin(), wp_generate_uuid4(), true, self::SHORT ), 'outbox replay delivered' );
		self::assertReasonRejected( fn() => RepairService::current()->release_held( $this->admin(), self::SHORT ), 'release held mails' );
		self::assertReasonRejected( fn() => RepairService::current()->discard_held( $this->admin(), self::SHORT ), 'discard held mails' );
		self::assertNull( Settings::retention_reason( array( Settings::RETENTION_REASON_FIELD => self::SHORT ) ), 'E-245 retention reason' );
		self::assertSame( self::OK, Settings::retention_reason( array( Settings::RETENTION_REASON_FIELD => self::OK ) ) );

		$e    = self::error( static fn() => Reason::require( 'kurz' ) );
		$body = RestContract::problem(
			array(
				'code'    => $e->error_code,
				'message' => $e->getMessage(),
				'data'    => array( 'status' => $e->status ) + $e->data,
			),
			422,
			'req-1'
		);
		self::assertSame( 'ccap_reason_required', $body['code'] );
		self::assertSame( array( 'reason' => Reason::TOO_SHORT ), $body['errors'] );
		self::assertSame( array( 'min' => 10 ), $body['data']['params'] );
		self::assertSame( Reason::message(), $body['message'] );
	}
}
