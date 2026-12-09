<?php
/**
 * Course team screen and panel in the course editor (R0-07 B-2/B-3, #24).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Admin;

use CourseCaptain\Course\CourseException;
use CourseCaptain\Course\CourseStaff;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\Relations;

defined( 'ABSPATH' ) || exit;

/**
 * The course editor shows the team (owner, authors, trainers with their
 * group scope) in a side panel with a link to the team screen. The screen
 * lists the same entries and, with `ccap_assign_staff`, offers forms to add
 * an author or trainer and to remove an entry (with confirmation). Writes
 * go through {@see CourseStaff} (rights, audit, immediate effect).
 */
final class CourseTeamScreen {

	public const SLUG   = 'course-captain-team';
	public const ACTION = 'ccap_course_team_admin';
	public const OPS    = array( 'staff_add', 'staff_remove' );
	public const BOX    = 'ccap-course-team';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action(
			'admin_menu',
			static function (): void {
				// Hidden page (no menu entry); opened from the course editor.
				AdminUi::hidden_page_title( add_submenu_page( '', __( 'Course team', 'course-captain' ), '', 'read', self::SLUG, array( self::class, 'render' ) ), __( 'Course team', 'course-captain' ) );
			},
			20
		);
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'add_meta_boxes', array( self::class, 'meta_box' ) );
	}

	/**
	 * Screen URL.
	 *
	 * @param int $course_id Course.
	 * @return string
	 */
	public static function url( int $course_id ): string {
		return add_query_arg(
			array(
				'page'   => self::SLUG,
				'course' => $course_id,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Side panel in the course editor.
	 *
	 * @return void
	 */
	public static function meta_box(): void {
		add_meta_box( self::BOX, __( 'Course team', 'course-captain' ), array( self::class, 'render_box' ), Relations::COURSE_TYPE, 'side', 'default' );
	}

	/**
	 * Panel output.
	 *
	 * @param \WP_Post $post Course.
	 * @return void
	 */
	public static function render_box( \WP_Post $post ): void {
		echo self::box_html( get_current_user_id(), (int) $post->ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped while building.
	}

	/**
	 * Panel HTML.
	 *
	 * @param int $user_id   Viewer.
	 * @param int $course_id Course.
	 * @return string
	 */
	public static function box_html( int $user_id, int $course_id ): string {
		$actor   = Actor::user( $user_id );
		$service = CourseStaff::current();
		try {
			$team = $service->team( $actor, $course_id );
		} catch ( CourseException $e ) {
			return '<p>' . esc_html__( 'Save the course first to set up its team.', 'course-captain' ) . '</p>';
		}
		$html = '<ul>';
		if ( null !== $team['owner'] ) {
			/* translators: %s: display name */
			$html .= '<li>' . esc_html( sprintf( __( '%s (owner)', 'course-captain' ), $team['owner']['display_name'] ) ) . '</li>';
		}
		foreach ( $team['members'] as $member ) {
			$html .= '<li>' . esc_html( $member['display_name'] . ' (' . self::member_label( $member ) . ')' ) . '</li>';
		}
		$html .= '</ul>';
		if ( array() === $team['members'] ) {
			$html .= '<p class="description">' . esc_html__( 'No further authors or trainers yet.', 'course-captain' ) . '</p>';
		}
		$link = $service->can_manage( $actor, $course_id ) ? __( 'Manage course team', 'course-captain' ) : __( 'Show course team', 'course-captain' );
		return $html . '<p><a href="' . esc_url( self::url( $course_id ) ) . '">' . esc_html( $link ) . '</a></p>';
	}

	/**
	 * Admin-post entry point.
	 *
	 * @return void
	 */
	public static function handle(): void {
		$out = self::process( wp_unslash( $_POST ), get_current_user_id() ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in process().
		wp_safe_redirect( add_query_arg( 'ccap_result', $out['result'], self::url( $out['course'] ) ) );
		exit;
	}

	/**
	 * Testable core of the handler.
	 *
	 * @param array<string, mixed> $post    Unslashed POST data.
	 * @param int                  $user_id Actor.
	 * @return array{op: string, course: int, result: string}
	 * @throws CourseException Never; domain errors become the result code.
	 */
	public static function process( array $post, int $user_id ): array {
		$op     = sanitize_key( (string) ( $post['op'] ?? '' ) );
		$course = absint( $post['object'] ?? 0 );
		$out    = array(
			'op'     => $op,
			'course' => $course,
			'result' => 'ok',
		);
		if ( ! in_array( $op, self::OPS, true ) ) {
			$out['result'] = 'ccap_not_found';
			return $out;
		}
		if ( ! AdminUi::verify( self::ACTION, $post ) ) {
			$out['result'] = 'ccap_invalid_nonce';
			return $out;
		}
		$actor   = Actor::user( $user_id );
		$service = CourseStaff::current();
		try {
			if ( 'staff_add' === $op ) {
				$service->assign( $actor, $course, absint( $post['user'] ?? 0 ), sanitize_key( (string) ( $post['role'] ?? '' ) ), absint( $post['group'] ?? 0 ) );
			} else {
				if ( empty( $post['confirm'] ) ) {
					throw new CourseException( 'ccap_confirmation_required', 'confirm', 422 );
				}
				$service->remove( $actor, $course, absint( $post['staff'] ?? 0 ) );
			}
		} catch ( CourseException $e ) {
			$reason        = (string) ( $e->data['errors'][0]['reason'] ?? '' );
			$out['result'] = 'ccap_validation_failed' === $e->error_code && '' !== $reason ? 'ccap_staff_' . $reason : $e->error_code;
		}
		return $out;
	}

	/**
	 * Page output.
	 *
	 * @return void
	 */
	public static function render(): void {
		echo self::html( wp_unslash( $_GET ), get_current_user_id() ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.EscapeOutput.OutputNotEscaped -- Read-only view; escaped while building.
	}

	/**
	 * Page HTML.
	 *
	 * @param array<string, mixed> $request GET.
	 * @param int                  $user_id Viewer.
	 * @return string
	 */
	public static function html( array $request, int $user_id ): string {
		$course  = absint( $request['course'] ?? 0 );
		$actor   = Actor::user( $user_id );
		$service = CourseStaff::current();
		$html    = '<div class="wrap"><h1>' . esc_html__( 'Course team', 'course-captain' ) . '</h1>';
		try {
			$team = $service->team( $actor, $course );
		} catch ( CourseException $e ) {
			$text = 'ccap_not_found' === $e->error_code ? __( 'This course does not exist.', 'course-captain' ) : __( 'You are not allowed to see the team of this course.', 'course-captain' );
			return $html . '<p>' . esc_html( $text ) . '</p></div>';
		}
		$can   = $service->can_manage( $actor, $course );
		$html .= AdminUi::notice(
			sanitize_key( (string) ( $request['ccap_result'] ?? '' ) ),
			array(
				'ccap_confirmation_required'     => __( 'Please confirm the action (tick the confirmation box).', 'course-captain' ),
				'ccap_staff_unknown'             => __( 'Please choose an account and a role.', 'course-captain' ),
				'ccap_staff_role_missing'        => __( 'This account cannot take this role: give it the role "Course Author" or "Course Trainer" first.', 'course-captain' ),
				'ccap_staff_exists'              => __( 'This account already has this role in the course.', 'course-captain' ),
				'ccap_staff_owner'               => __( 'The owner of the course may already edit it.', 'course-captain' ),
				'ccap_staff_author_whole_course' => __( 'Authors always work on the whole course; only trainers can be limited to a group.', 'course-captain' ),
				'ccap_staff_not_linked'          => __( 'This group is not linked to the course.', 'course-captain' ),
			),
			__( 'Course team saved. The change applies at once.', 'course-captain' )
		);
		$edit  = current_user_can( 'edit_post', $course ) ? (string) get_edit_post_link( $course, 'raw' ) : '';
		if ( '' !== $edit ) {
			$html .= '<p><a href="' . esc_url( $edit ) . '">' . esc_html__( 'Back to the course', 'course-captain' ) . '</a></p>';
		}
		/* translators: %s: course */
		$html .= '<h2>' . esc_html( sprintf( __( 'Team of %s', 'course-captain' ), (string) get_the_title( $course ) ) ) . '</h2>';
		$html .= '<p>' . esc_html__( 'Authors may edit the course content. Trainers see the learners, progress and results of the course and grade submissions; a trainer limited to a group sees only the learners of that group. Publishing needs the right to publish courses in addition.', 'course-captain' ) . '</p>';
		$html .= self::table( $team, $can, $course );
		if ( ! $can ) {
			return $html . '<p>' . esc_html__( 'You may view the team but not change it.', 'course-captain' ) . '</p></div>';
		}
		return $html . self::add_form( $course, $service->course_groups( $course ) ) . '</div>';
	}

	/**
	 * Team table.
	 *
	 * @param array{owner: array{user_id: int, display_name: string}|null, members: list<array{id: int, user_id: int, display_name: string, role: string, group_id: int, group_name: string, assigned_at: string}>} $team Team.
	 * @param bool                                                                                                                                                                                                  $can    Viewer may change it.
	 * @param int                                                                                                                                                                                                   $course Course.
	 * @return string
	 */
	private static function table( array $team, bool $can, int $course ): string {
		$html = '<table class="widefat striped"><caption class="screen-reader-text">' . esc_html__( 'Course team', 'course-captain' ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Name', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Role in the course', 'course-captain' ) . '</th><th scope="col">' . esc_html__( 'Assigned since (UTC)', 'course-captain' ) . '</th>' . ( $can ? '<th scope="col">' . esc_html__( 'Actions', 'course-captain' ) . '</th>' : '' ) . '</tr></thead><tbody>';
		if ( null !== $team['owner'] ) {
			$html .= '<tr><th scope="row">' . esc_html( $team['owner']['display_name'] ) . '</th><td>' . esc_html__( 'owner (may edit the course)', 'course-captain' ) . '</td><td>–</td>' . ( $can ? '<td>–</td>' : '' ) . '</tr>';
		}
		foreach ( $team['members'] as $member ) {
			$id    = (int) $member['id'];
			$html .= '<tr><th scope="row">' . esc_html( '' === $member['display_name'] ? __( '(deleted account)', 'course-captain' ) : $member['display_name'] ) . '</th><td>' . esc_html( self::member_label( $member ) ) . '</td><td>' . esc_html( $member['assigned_at'] ) . '</td>';
			if ( $can ) {
				$html .= '<td>' . AdminUi::form( self::ACTION, 'staff_remove', $course, '<input type="hidden" name="staff" value="' . $id . '"><p><label for="ccap-staff-del-' . $id . '"><input type="checkbox" id="ccap-staff-del-' . $id . '" name="confirm" value="1"> ' . esc_html__( 'Confirm: remove from the team', 'course-captain' ) . '</label></p>', __( 'Remove', 'course-captain' ) ) . '</td>';
			}
			$html .= '</tr>';
		}
		return $html . '</tbody></table>';
	}

	/**
	 * Form to add a team member.
	 *
	 * @param int                $course Course.
	 * @param array<int, string> $groups Groups linked to the course.
	 * @return string
	 */
	private static function add_form( int $course, array $groups ): string {
		$candidates = CourseStaff::candidates( 'author' ) + CourseStaff::candidates( 'trainer' );
		asort( $candidates );
		$fields = '<p><label for="ccap-staff-user">' . esc_html__( 'Account', 'course-captain' ) . '</label> <select id="ccap-staff-user" name="user"><option value="0">' . esc_html__( '— choose an account —', 'course-captain' ) . '</option>';
		foreach ( $candidates as $id => $name ) {
			$fields .= '<option value="' . (int) $id . '">' . esc_html( $name ) . '</option>';
		}
		$fields .= '</select></p>';
		$fields .= '<p><label for="ccap-staff-role">' . esc_html__( 'Role in the course', 'course-captain' ) . '</label> <select id="ccap-staff-role" name="role"><option value="trainer">' . esc_html__( 'trainer', 'course-captain' ) . '</option><option value="author">' . esc_html__( 'author', 'course-captain' ) . '</option></select></p>';
		$fields .= '<p><label for="ccap-staff-group">' . esc_html__( 'Learners (trainers only)', 'course-captain' ) . '</label> <select id="ccap-staff-group" name="group"><option value="0">' . esc_html__( 'all learners of the course', 'course-captain' ) . '</option>';
		foreach ( $groups as $id => $name ) {
			/* translators: %s: group name */
			$fields .= '<option value="' . (int) $id . '">' . esc_html( sprintf( __( 'only group %s', 'course-captain' ), $name ) ) . '</option>';
		}
		$fields .= '</select></p>';
		$hint    = '<p class="description">' . esc_html__( 'Only accounts with the role "Course Author" (for authors) or "Course Trainer" (for trainers) can be added. The change is recorded in the audit log.', 'course-captain' ) . '</p>';
		return '<h3>' . esc_html__( 'Add to the team', 'course-captain' ) . '</h3>' . $hint . AdminUi::form( self::ACTION, 'staff_add', $course, $fields, __( 'Add to the team', 'course-captain' ), '1' );
	}

	/**
	 * Role label of an entry, with group scope.
	 *
	 * @param array{role: string, group_id: int, group_name: string} $member Entry.
	 * @return string
	 */
	private static function member_label( array $member ): string {
		$role = 'author' === $member['role'] ? __( 'author', 'course-captain' ) : __( 'trainer', 'course-captain' );
		if ( 0 === $member['group_id'] ) {
			return $role;
		}
		/* translators: 1: role in the course, 2: group name */
		return sprintf( __( '%1$s, group %2$s', 'course-captain' ), $role, '' === $member['group_name'] ? '#' . $member['group_id'] : $member['group_name'] );
	}
}
