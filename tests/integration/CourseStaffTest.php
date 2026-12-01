<?php
/**
 * Course team (R0-07 B-2/B-3, #24; audit R0-13 §4.1).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Admin\AdminUi;
use CourseCaptain\Admin\CourseTeamScreen;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Course\CourseStaff;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Ops\AuditView;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService as P;
use CourseCaptain\Storage\Database;

/**
 * STF-001…STF-010: who may change and read the team, validation, immediate
 * effect on the policy relations, audit without plain user IDs, REST read
 * without e-mail addresses, admin form.
 *
 * @group mehrtrainer-lernziele
 */
final class CourseStaffTest extends SchemaTestCase {

	/**
	 * Fixture world.
	 *
	 * @var PolicyFixtures
	 */
	private PolicyFixtures $f;

	/**
	 * Activate and build fixtures.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		$this->f = new PolicyFixtures();
		P::flush();
	}

	/**
	 * Expect a domain error.
	 *
	 * @param callable $call   Call.
	 * @param string   $code   Error code.
	 * @param string   $reason Validation reason ('' = not checked).
	 * @return void
	 */
	private static function assertFails( callable $call, string $code, string $reason = '' ): void {
		try {
			$call();
			self::fail( 'expected ' . $code );
		} catch ( CourseException $e ) {
			self::assertSame( $code, $e->error_code );
			if ( '' !== $reason ) {
				self::assertSame( $reason, $e->data['errors'][0]['reason'] ?? '' );
			}
		}
	}

	/**
	 * Staff rows of a user on a course.
	 *
	 * @param int $user   User.
	 * @param int $course Course.
	 * @return int
	 */
	private static function rows( int $user, int $course ): int {
		$db = Database::current();
		return (int) $db->scalar( $db->prepare( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_course_staff' ) . '` WHERE user_id = %d AND course_id = %d', $user, $course ) );
	}

	/**
	 * STF-001 (#24): only holders of `ccap_assign_staff` change the team;
	 * authors, trainers, support and learners get 403, unknown courses 404.
	 *
	 * @group STF-001
	 */
	public function test_STF_001_only_assign_staff_may_change(): void {
		$service = CourseStaff::current();
		foreach ( array( $this->f->au2, $this->f->tut, $this->f->sup, $this->f->l1, $this->f->editor ) as $user ) {
			self::assertFails( fn() => $service->assign( Actor::user( $user ), $this->f->course_a, $this->f->trb, 'trainer' ), 'ccap_forbidden' );
		}
		self::assertFails( fn() => $service->assign( Actor::user( $this->f->mgr ), 999999, $this->f->trb, 'trainer' ), 'ccap_not_found' );
		self::assertFails( fn() => $service->assign( Actor::user( $this->f->mgr ), $this->f->module_a1, $this->f->trb, 'trainer' ), 'ccap_not_found' );
		self::assertSame( 0, self::rows( $this->f->trb, $this->f->course_b ) );
		self::assertGreaterThan( 0, $service->assign( Actor::user( $this->f->mgr ), $this->f->course_b, $this->f->trb, 'trainer' ) );
		self::assertGreaterThan( 0, $service->assign( Actor::user( $this->f->adm ), $this->f->course_b, $this->f->tut, 'trainer' ) );
		self::assertSame( 1, self::rows( $this->f->trb, $this->f->course_b ) );
	}

	/**
	 * STF-002: the account must carry the rights of the staff role; no
	 * duplicates; authors only for the whole course; the owner is not
	 * stored; unknown roles and accounts are rejected.
	 *
	 * @group STF-002
	 */
	public function test_STF_002_validation(): void {
		$service = CourseStaff::current();
		$mgr     = Actor::user( $this->f->mgr );
		self::assertFails( fn() => $service->assign( $mgr, $this->f->course_a, $this->f->l1, 'trainer' ), 'ccap_validation_failed', 'role_missing' );
		self::assertFails( fn() => $service->assign( $mgr, $this->f->course_a, $this->f->tut, 'author' ), 'ccap_validation_failed', 'role_missing' );
		self::assertFails( fn() => $service->assign( $mgr, $this->f->course_a, $this->f->tut, 'trainer' ), 'ccap_validation_failed', 'exists' );
		self::assertFails( fn() => $service->assign( $mgr, $this->f->course_a, $this->f->au2, 'lead' ), 'ccap_validation_failed', 'unknown' );
		self::assertFails( fn() => $service->assign( $mgr, $this->f->course_a, 999999, 'trainer' ), 'ccap_validation_failed', 'unknown' );
		self::assertFails( fn() => $service->assign( $mgr, $this->f->course_a, $this->f->au2, 'author', $this->f->group_1 ), 'ccap_validation_failed', 'author_whole_course' );
		self::assertFails( fn() => $service->assign( $mgr, $this->f->course_b, $this->f->au2, 'author' ), 'ccap_validation_failed', 'owner' );
		// GRP-1 is not linked to C-B.
		self::assertFails( fn() => $service->assign( $mgr, $this->f->course_b, $this->f->tut, 'trainer', $this->f->group_1 ), 'ccap_validation_failed', 'not_linked' );
		self::assertSame( 0, self::rows( $this->f->au2, $this->f->course_a ) );
	}

	/**
	 * STF-003 (B-2, M-03, RBAC-005): an author entry gives the edit right on
	 * the course at once, a trainer entry does not; removing it takes the
	 * right away immediately (P-11).
	 *
	 * @group STF-003
	 * @group RBAC-005
	 */
	public function test_STF_003_author_entry_gives_edit_right(): void {
		$service = CourseStaff::current();
		$mgr     = Actor::user( $this->f->mgr );
		$au2     = Actor::user( $this->f->au2 );
		self::assertFalse( P::instance()->decide( $au2, P::EDIT_COURSE, array( $this->f->course_a ) )->allowed );
		$id = $service->assign( $mgr, $this->f->course_a, $this->f->au2, 'author' );
		self::assertTrue( P::instance()->decide( $au2, P::EDIT_COURSE, array( $this->f->course_a ) )->allowed );
		self::assertTrue( user_can( $this->f->au2, 'edit_post', $this->f->course_a ) );
		self::assertFalse( P::instance()->decide( Actor::user( $this->f->tut ), P::EDIT_COURSE, array( $this->f->course_a ) )->allowed );
		$service->remove( $mgr, $this->f->course_a, $id );
		self::assertFalse( P::instance()->decide( $au2, P::EDIT_COURSE, array( $this->f->course_a ) )->allowed );
	}

	/**
	 * STF-004 (B-3, RBAC-007): a trainer limited to a group sees only the
	 * learners of that group; removing the assignment denies at once.
	 *
	 * @group STF-004
	 * @group RBAC-007
	 */
	public function test_STF_004_trainer_scope_and_removal(): void {
		$db = Database::current();
		$db->insert(
			'ccap_group_course',
			array(
				'group_id'  => $this->f->group_1,
				'course_id' => $this->f->course_b,
			)
		);
		$this->f->seat( $this->f->group_1, $this->f->x, 'active' );
		$service = CourseStaff::current();
		$mgr     = Actor::user( $this->f->mgr );
		$tut     = Actor::user( $this->f->tut );
		self::assertSame( array( $this->f->group_1 => 'GRP-1' ), $service->course_groups( $this->f->course_b ) );
		$id = $service->assign( $mgr, $this->f->course_b, $this->f->tut, 'trainer', $this->f->group_1 );
		self::assertTrue( P::instance()->decide( $tut, P::VIEW_LEARNER, array( $this->f->x, $this->f->course_b ) )->allowed );
		self::assertFalse( P::instance()->decide( $tut, P::VIEW_LEARNER, array( $this->f->l1, $this->f->course_b ) )->allowed );
		// Removing an entry of another course is 404 (no oracle), nothing changes.
		self::assertFails( fn() => $service->remove( $mgr, $this->f->course_a, $id ), 'ccap_not_found' );
		self::assertFails( fn() => $service->remove( Actor::user( $this->f->trb ), $this->f->course_b, $id ), 'ccap_forbidden' );
		$service->remove( $mgr, $this->f->course_b, $id );
		self::assertFalse( P::instance()->decide( $tut, P::VIEW_LEARNER, array( $this->f->x, $this->f->course_b ) )->allowed );
		self::assertSame( 0, self::rows( $this->f->tut, $this->f->course_b ) );
	}

	/**
	 * STF-005 (R0-13 §4.1, D12): both changes are audited as
	 * `staff_assigned`/`staff_removed` with pseudonyms, never plain IDs,
	 * and the audit view knows both actions.
	 *
	 * @group STF-005
	 */
	public function test_STF_005_audit(): void {
		$service = CourseStaff::current();
		$mgr     = Actor::user( $this->f->mgr );
		$id      = $service->assign( $mgr, $this->f->course_b, $this->f->tut, 'trainer' );
		$service->remove( $mgr, $this->f->course_b, $id );
		$db   = Database::current();
		$rows = $db->rows( "SELECT action, actor_ref, subject_ref, subject_user_id, context FROM `{$db->table( 'ccap_audit_log' )}` WHERE action IN ('staff_assigned','staff_removed') ORDER BY id" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name.
		self::assertSame( array( 'staff_assigned', 'staff_removed' ), array_column( $rows, 'action' ) );
		foreach ( $rows as $row ) {
			self::assertNotEmpty( $row['actor_ref'] );
			self::assertNotEmpty( $row['subject_ref'] );
			self::assertNull( $row['subject_user_id'] );
			self::assertSame( 'trainer', json_decode( (string) $row['context'], true )['role'] );
		}
		self::assertArrayHasKey( 'staff_assigned', AuditView::registry() );
		self::assertArrayHasKey( 'staff_removed', AuditView::registry() );
	}

	/**
	 * STF-006: who reads the team – managers, everyone who may edit the
	 * course and members; learners and other trainers get 403.
	 *
	 * @group STF-006
	 */
	public function test_STF_006_read_rights(): void {
		$service = CourseStaff::current();
		$team    = $service->team( Actor::user( $this->f->adm ), $this->f->course_a );
		self::assertSame( $this->f->adm, $team['owner']['user_id'] ?? 0 );
		self::assertEqualsCanonicalizing( array( $this->f->tut, $this->f->trb ), array_column( $team['members'], 'user_id' ) );
		self::assertSame( 'GRP-1', array_values( array_filter( $team['members'], fn( array $m ): bool => $m['user_id'] === $this->f->trb ) )[0]['group_name'] );
		foreach ( array( $this->f->mgr, $this->f->tut, $this->f->trb ) as $user ) {
			self::assertTrue( $service->can_view( Actor::user( $user ), $this->f->course_a ) );
		}
		// Owner of C-B reads its team; C-A stays closed for au2, learners and trainers of other courses.
		self::assertTrue( $service->can_view( Actor::user( $this->f->au2 ), $this->f->course_b ) );
		self::assertFails( fn() => $service->team( Actor::user( $this->f->au2 ), $this->f->course_a ), 'ccap_forbidden' );
		self::assertFails( fn() => $service->team( Actor::user( $this->f->l1 ), $this->f->course_a ), 'ccap_forbidden' );
		self::assertFails( fn() => $service->team( Actor::user( $this->f->tut ), $this->f->course_b ), 'ccap_forbidden' );
		self::assertFails( fn() => $service->team( Actor::user( $this->f->adm ), 999999 ), 'ccap_not_found' );
	}

	/**
	 * STF-007 (E-81): REST read `GET /courses/{id}/staff` – 401 without
	 * login, 403/404 as the service, display names only, never e-mail,
	 * never cached.
	 *
	 * @group STF-007
	 */
	public function test_STF_007_rest_read(): void {
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core hook under test.
		$get = fn( int $course ): \WP_REST_Response => rest_do_request( new \WP_REST_Request( 'GET', '/course-captain/v1/courses/' . $course . '/staff' ) );
		wp_set_current_user( 0 );
		self::assertSame( 401, $get( $this->f->course_a )->get_status() );
		wp_set_current_user( $this->f->l1 );
		self::assertSame( 403, $get( $this->f->course_a )->get_status() );
		wp_set_current_user( $this->f->mgr );
		self::assertSame( 404, $get( 999999 )->get_status() );
		$response = $get( $this->f->course_a );
		self::assertSame( 200, $response->get_status() );
		self::assertSame( 'private, no-store', $response->get_headers()['Cache-Control'] ?? '' );
		$data = (array) $response->get_data();
		self::assertCount( 2, $data['members'] );
		$json = (string) wp_json_encode( $data );
		foreach ( array( $this->f->tut, $this->f->trb, $this->f->adm ) as $user ) {
			self::assertStringNotContainsString( (string) get_userdata( $user )->user_email, $json );
		}
		self::assertSame( array( 'id', 'user_id', 'display_name', 'role', 'group_id', 'group_name', 'assigned_at' ), array_keys( $data['members'][0] ) );
	}

	/**
	 * STF-008: admin form – nonce, confirmation for removal, readable
	 * result codes; no write without the right.
	 *
	 * @group STF-008
	 */
	public function test_STF_008_admin_form(): void {
		$post = function ( string $op, array $fields ): array {
			return $fields + array(
				'op'       => $op,
				'object'   => $this->f->course_b,
				'_wpnonce' => wp_create_nonce( AdminUi::nonce_action( CourseTeamScreen::ACTION, $op, $this->f->course_b ) ),
			);
		};
		wp_set_current_user( $this->f->mgr );
		self::assertSame( 'ccap_invalid_nonce', CourseTeamScreen::process( array( '_wpnonce' => 'x' ) + $post( 'staff_add', array() ), $this->f->mgr )['result'] );
		self::assertSame(
			'ok',
			CourseTeamScreen::process(
				$post(
					'staff_add',
					array(
						'user' => $this->f->tut,
						'role' => 'trainer',
					)
				),
				$this->f->mgr
			)['result']
		);
		self::assertSame(
			'ccap_staff_exists',
			CourseTeamScreen::process(
				$post(
					'staff_add',
					array(
						'user' => $this->f->tut,
						'role' => 'trainer',
					)
				),
				$this->f->mgr
			)['result']
		);
		$id = (int) CourseStaff::current()->members( $this->f->course_b )[0]['id'];
		self::assertSame( 'ccap_confirmation_required', CourseTeamScreen::process( $post( 'staff_remove', array( 'staff' => $id ) ), $this->f->mgr )['result'] );
		self::assertSame( 1, self::rows( $this->f->tut, $this->f->course_b ) );
		wp_set_current_user( $this->f->tut );
		self::assertSame(
			'ccap_forbidden',
			CourseTeamScreen::process(
				$post(
					'staff_remove',
					array(
						'staff'   => $id,
						'confirm' => '1',
					)
				),
				$this->f->tut
			)['result']
		);
		wp_set_current_user( $this->f->mgr );
		self::assertSame(
			'ok',
			CourseTeamScreen::process(
				$post(
					'staff_remove',
					array(
						'staff'   => $id,
						'confirm' => '1',
					)
				),
				$this->f->mgr
			)['result']
		);
		self::assertSame( 0, self::rows( $this->f->tut, $this->f->course_b ) );
	}

	/**
	 * STF-009: screen and editor panel – managers get the forms, members
	 * only the list, others a refusal; no e-mail address in the markup.
	 *
	 * @group STF-009
	 */
	public function test_STF_009_screen_html(): void {
		wp_set_current_user( $this->f->mgr );
		$html = CourseTeamScreen::html( array( 'course' => $this->f->course_a ), $this->f->mgr );
		self::assertStringContainsString( 'name="op" value="staff_add"', $html );
		self::assertStringContainsString( 'name="op" value="staff_remove"', $html );
		self::assertStringContainsString( 'GRP-1', $html );
		self::assertStringNotContainsString( (string) get_userdata( $this->f->tut )->user_email, $html );
		wp_set_current_user( $this->f->tut );
		$html = CourseTeamScreen::html( array( 'course' => $this->f->course_a ), $this->f->tut );
		self::assertStringNotContainsString( 'staff_add', $html );
		self::assertStringContainsString( (string) get_userdata( $this->f->trb )->display_name, $html );
		wp_set_current_user( $this->f->l1 );
		self::assertStringNotContainsString( '<table', CourseTeamScreen::html( array( 'course' => $this->f->course_a ), $this->f->l1 ) );
		wp_set_current_user( $this->f->adm );
		$box = CourseTeamScreen::box_html( $this->f->adm, $this->f->course_a );
		self::assertStringContainsString( 'page=' . CourseTeamScreen::SLUG, $box );
		self::assertStringContainsString( (string) get_userdata( $this->f->tut )->display_name, $box );
	}

	/**
	 * STF-010 (R0-31 RT-20): erasing an account removes its team entries;
	 * the course team shows a deleted account no longer.
	 *
	 * @group STF-010
	 */
	public function test_STF_010_account_deletion_removes_entries(): void {
		CourseStaff::current()->assign( Actor::user( $this->f->mgr ), $this->f->course_b, $this->f->tut, 'trainer' );
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $this->f->tut );
		self::assertSame( 0, self::rows( $this->f->tut, $this->f->course_b ) );
		self::assertSame( 0, self::rows( $this->f->tut, $this->f->course_a ) );
	}
}
