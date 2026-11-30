<?php
/**
 * Learner notices for access changes that come from a source (R3-13, E-601).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Learner;

use CourseCaptain\Policy\Actor;
use CourseCaptain\Storage\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Shown on "My learning" (all courses) and in the course room (this course)
 * when a connector (shop, voucher, source-bound group) changed a grant of
 * the learner: waiting for confirmation, paused because of a payment
 * dispute, ended by a refund, chargeback or cancellation, confirmed,
 * resumed or restored.
 *
 * Derived on every page view from `ccap_grant_event` (events with
 * `actor_type = connector`), nothing is stored and nothing is sent:
 * - **one notice per course** – the newest connector event of the course
 *   decides; an event that needs no notice (for example a direct grant)
 *   ends older notices;
 * - **never contradicting the course state** – a notice is shown only when
 *   the grant still has the announced status and the access state of the
 *   course (the label of "My learning") matches it: "being confirmed" only
 *   while the state is `pending`, "paused" only while `suspended`, "ended"
 *   only without access, "active again" only with access. Access through
 *   another grant therefore hides an "ended" notice;
 * - **time window** – waiting and paused notices stay while the state
 *   lasts; ended notices for 30 days, positive ones for 7 days.
 * The texts never contain amounts, order numbers or partner details.
 */
final class GrantNotices {

	/** Days an "ended" notice stays visible. */
	public const ENDED_DAYS = 30;

	/** Days a positive notice ("confirmed", "active again") stays visible. */
	public const POSITIVE_DAYS = 7;

	/** Connector events read per page view. */
	private const LIMIT = 200;

	/**
	 * Reason codes of a new revision after an end (E-29, E-462).
	 *
	 * @var list<string>
	 */
	private const REACTIVATION = array( 'reactivated', 'refund_reversed', 'reinstated' );

	/**
	 * Notices of a learner.
	 *
	 * @param Actor $actor  Learner.
	 * @param int   $course Only this course (0 = all).
	 * @return list<array{course_id: int, course_uid: string, title: string, kind: string, tone: string, at: string}>
	 */
	public static function for_learner( Actor $actor, int $course = 0 ): array {
		if ( $actor->user_id <= 0 ) {
			return array();
		}
		$db    = Database::current();
		$where = $course > 0 ? $db->prepare( ' AND g.course_id = %d', $course ) : '';
		$rows  = $db->rows(
			$db->prepare(
				'SELECT e.id, e.event_type, e.from_status, e.to_status, e.reason_code, e.created_at, g.course_id, g.status AS grant_status FROM `' . $db->table( 'ccap_grant_event' ) . '` e JOIN `' . $db->table( 'ccap_grant' ) . "` g ON g.id = e.grant_id WHERE g.user_id = %d{$where} AND e.actor_type = 'connector' AND e.event_type IN ('created', 'status_changed') ORDER BY e.id DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Prepared fragment.
				$actor->user_id,
				self::LIMIT
			)
		);
		$now   = time();
		$seen  = array();
		$out   = array();
		foreach ( $rows as $row ) {
			$id = (int) $row['course_id'];
			if ( isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$kind        = self::kind( (string) $row['event_type'], null === $row['from_status'] ? null : (string) $row['from_status'], (string) $row['to_status'], (string) $row['reason_code'] );
			if ( null === $kind || (string) $row['grant_status'] !== (string) $row['to_status'] || 'publish' !== get_post_status( $id ) ) {
				continue;
			}
			$tone = self::tone( $kind );
			$age  = $now - (int) strtotime( (string) $row['created_at'] . ' UTC' );
			if ( ( 'ended' === $tone && $age > self::ENDED_DAYS * DAY_IN_SECONDS ) || ( 'positive' === $tone && $age > self::POSITIVE_DAYS * DAY_IN_SECONDS ) ) {
				continue;
			}
			if ( ! self::consistent( $tone, $kind, LearnerQueries::current()->access_state( $actor, $id )['state'] ) ) {
				continue;
			}
			$out[] = array(
				'course_id'  => $id,
				'course_uid' => LearningArea::course_uid( $id ),
				'title'      => wp_strip_all_tags( (string) get_the_title( $id ) ),
				'kind'       => $kind,
				'tone'       => $tone,
				'at'         => (string) $row['created_at'],
			);
		}
		return $out;
	}

	/**
	 * Notice kind of a connector grant event (pure).
	 *
	 * @param string      $event  `created` or `status_changed`.
	 * @param string|null $from   Previous status.
	 * @param string      $to     New status.
	 * @param string      $reason Reason code.
	 * @return string|null `pending`, `confirmed`, `resumed`, `reactivated`, `suspended_dispute`, `suspended_group`, `suspended`, `revoked_chargeback`, `revoked_refund`, `revoked_cancelled`, `revoked_group`, `revoked`, `failed` or null (no notice).
	 */
	public static function kind( string $event, ?string $from, string $to, string $reason ): ?string {
		$reason = strtolower( $reason );
		switch ( $to ) {
			case 'pending_confirmation':
			case 'pending_claim':
				return 'pending';
			case 'active':
				if ( 'created' === $event ) {
					return in_array( $reason, self::REACTIVATION, true ) ? 'reactivated' : null;
				}
				if ( 'suspended' === $from ) {
					return 'resumed';
				}
				return null !== $from && ( str_starts_with( $from, 'pending' ) || 'failed' === $from ) ? 'confirmed' : null;
			case 'suspended':
				if ( str_contains( $reason, 'disput' ) || str_contains( $reason, 'chargeback' ) ) {
					return 'suspended_dispute';
				}
				return str_starts_with( $reason, 'group_' ) ? 'suspended_group' : 'suspended';
			case 'revoked':
				if ( str_contains( $reason, 'chargeback' ) ) {
					return 'revoked_chargeback';
				}
				if ( str_contains( $reason, 'refund' ) ) {
					return 'revoked_refund';
				}
				if ( str_contains( $reason, 'cancel' ) || str_contains( $reason, 'void' ) ) {
					return 'revoked_cancelled';
				}
				return str_starts_with( $reason, 'group_' ) ? 'revoked_group' : 'revoked';
			case 'failed':
				return 'failed';
		}
		return null;
	}

	/**
	 * Tone of a kind: `waiting`, `paused`, `ended` or `positive`.
	 *
	 * @param string $kind Kind.
	 * @return string
	 */
	public static function tone( string $kind ): string {
		if ( 'pending' === $kind ) {
			return 'waiting';
		}
		if ( str_starts_with( $kind, 'suspended' ) ) {
			return 'paused';
		}
		return in_array( $kind, array( 'confirmed', 'resumed', 'reactivated' ), true ) ? 'positive' : 'ended';
	}

	/**
	 * Whether a notice fits the access state of the course ("My learning" label).
	 *
	 * @param string $tone  Tone.
	 * @param string $kind  Kind.
	 * @param string $state Access state (`active`, `limited`, `pending`, `suspended`, `expired`, `not_granted`).
	 * @return bool
	 */
	public static function consistent( string $tone, string $kind, string $state ): bool {
		unset( $kind );
		$map = array(
			'waiting'  => array( 'pending' ),
			'paused'   => array( 'suspended' ),
			'ended'    => array( 'not_granted', 'expired' ),
			'positive' => array( 'active', 'limited' ),
		);
		return in_array( $state, $map[ $tone ] ?? array(), true );
	}

	/**
	 * Text of a notice.
	 *
	 * @param string $kind  Kind.
	 * @param string $title Course title.
	 * @return string
	 */
	public static function text( string $kind, string $title ): string {
		switch ( $kind ) {
			case 'pending':
				/* translators: %s: course title */
				return sprintf( __( 'Your access to “%s” is being confirmed. You can start as soon as the confirmation arrives; you do not need to buy or redeem anything again.', 'course-captain' ), $title );
			case 'confirmed':
				/* translators: %s: course title */
				return sprintf( __( 'Your access to “%s” has been confirmed. You can start learning now.', 'course-captain' ), $title );
			case 'resumed':
				/* translators: %s: course title */
				return sprintf( __( 'Your access to “%s” is active again. You can continue where you left off.', 'course-captain' ), $title );
			case 'reactivated':
				/* translators: %s: course title */
				return sprintf( __( 'Your access to “%s” has been restored. Your learning progress has been kept.', 'course-captain' ), $title );
			case 'suspended_dispute':
				/* translators: %s: course title */
				return sprintf( __( 'Your access to “%s” is paused because the payment is being checked. Your learning progress is kept. The access resumes automatically once the check is complete.', 'course-captain' ), $title );
			case 'suspended_group':
				/* translators: %s: course title */
				return sprintf( __( 'Your access to “%s” through your group is paused. Your learning progress is kept. Please contact the person who manages your group.', 'course-captain' ), $title );
			case 'suspended':
				/* translators: %s: course title */
				return sprintf( __( 'Your access to “%s” is paused. Your learning progress is kept. Please contact the course provider if you have questions.', 'course-captain' ), $title );
			case 'revoked_chargeback':
				/* translators: %s: course title */
				return sprintf( __( 'Your access to “%s” has ended because the payment was reversed. Your learning progress is kept.', 'course-captain' ), $title );
			case 'revoked_refund':
				/* translators: %s: course title */
				return sprintf( __( 'Your access to “%s” has ended because the purchase was refunded. Your learning progress is kept.', 'course-captain' ), $title );
			case 'revoked_cancelled':
				/* translators: %s: course title */
				return sprintf( __( 'Your access to “%s” has ended because the order or the code was cancelled. Your learning progress is kept.', 'course-captain' ), $title );
			case 'revoked_group':
				/* translators: %s: course title */
				return sprintf( __( 'Your access to “%s” through your group has ended. Your learning progress is kept. Please contact the person who manages your group.', 'course-captain' ), $title );
			case 'failed':
				/* translators: %s: course title */
				return sprintf( __( 'Your access to “%s” could not be confirmed. Please try again or contact the course provider.', 'course-captain' ), $title );
		}
		/* translators: %s: course title */
		return sprintf( __( 'Your access to “%s” has ended. Your learning progress is kept. Please contact the course provider if you think this is a mistake.', 'course-captain' ), $title );
	}

	/**
	 * Notices as HTML (empty without notices).
	 *
	 * @param Actor $actor  Learner.
	 * @param int   $course Only this course (0 = all, with course links).
	 * @return string
	 */
	public static function html( Actor $actor, int $course = 0 ): string {
		$notices = self::for_learner( $actor, $course );
		if ( array() === $notices ) {
			return '';
		}
		$classes = array(
			'waiting'  => 'ccap-warning',
			'paused'   => 'ccap-warning',
			'ended'    => 'ccap-error',
			'positive' => 'ccap-status',
		);
		$id      = 0 === $course ? 'ccap-notices-heading' : 'ccap-notices-heading-course';
		$html    = '<section class="ccap-notices" aria-labelledby="' . $id . '"><h2 id="' . $id . '">' . esc_html__( 'Updates on your access', 'course-captain' ) . '</h2><ul>';
		foreach ( $notices as $notice ) {
			$html .= '<li class="ccap-notice ' . esc_attr( $classes[ $notice['tone'] ] ?? 'ccap-status' ) . '" data-ccap-notice="' . esc_attr( $notice['kind'] ) . '">' . esc_html( self::text( $notice['kind'], $notice['title'] ) );
			if ( 0 === $course ) {
				/* translators: %s: course title */
				$html .= ' <a href="' . esc_url( LearningArea::url( 'kurs/' . $notice['course_uid'] ) ) . '">' . esc_html( sprintf( __( 'Open “%s”', 'course-captain' ), $notice['title'] ) ) . '</a>';
			}
			$html .= '</li>';
		}
		return $html . '</ul></section>';
	}
}
