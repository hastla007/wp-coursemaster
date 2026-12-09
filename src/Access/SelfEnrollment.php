<?php
/**
 * Free self-enrollment from the learning area (R0-11 L-02/Flow 2 F2.1,
 * R0-27 SET-070, R0-28 #19/INH-023/024, E-267, E-342 B-02).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Access;

use CourseCaptain\Course\CourseException;
use CourseCaptain\Event\AuditLog;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Relations;
use CourseCaptain\Settings\EffectiveSettings;
use CourseCaptain\Storage\Database;
use CourseCaptain\Storage\Lease;
use CourseCaptain\Storage\NamedLock;

defined( 'ABSPATH' ) || exit;

/**
 * Self-enrollment always creates a grant (INV-S-11): source
 * `free_enrollment`, `source_id` = learner ID, a new `source_revision`
 * after an ended grant of the same source (no revival, E-29). The
 * setting `enrollment.self_enrollment` is read at the time of the
 * request (class L, course override wins). Only published courses,
 * only logged-in learners with a role on the site and no learner lock.
 * A learner who already has full access gets no second grant; a
 * repeated request returns the existing grant (idempotent). Duration
 * from `enrollment.default_access_days` (empty = permanent).
 *
 * "Enrollment closed" (E-108 stage 1, R0-23 Δ-23-6, UI-F2): course meta
 * `_ccap_enrollment = closed` stops new self-enrollments at once
 * (`ccap_enrollment_closed`, 403); existing grants keep running until
 * they end. Live value, not frozen into the course revision.
 */
final class SelfEnrollment {

	/** Seconds to wait for the enrollment lock. */
	private const LOCK_WAIT = 10;

	/** Lease TTL without GET_LOCK (seconds). */
	private const LEASE_TTL = 30;

	public const SOURCE          = 'free_enrollment';
	public const ENROLLMENT_META = '_ccap_enrollment';

	/**
	 * Constructor.
	 *
	 * @param Database     $db        Database access.
	 * @param Relations    $relations Relations.
	 * @param GrantService $grants    Grants.
	 */
	public function __construct( private Database $db, private Relations $relations, private GrantService $grants ) {
	}

	/**
	 * Instance for the current site.
	 *
	 * @return self
	 */
	public static function current(): self {
		$db = Database::current();
		return new self( $db, new Relations( $db ), GrantService::current() );
	}

	/**
	 * Whether self-enrollment is switched on for a published course whose
	 * enrollment is not closed.
	 *
	 * @param int $course_id Course.
	 * @return bool
	 */
	public function open( int $course_id ): bool {
		$post = $this->relations->post( $course_id, Relations::COURSE_TYPE );
		return null !== $post && Relations::STATUS_PUBLISHED === Relations::course_status( $post ) && ! self::closed( $course_id ) && true === EffectiveSettings::for_course( 'enrollment.self_enrollment', $course_id );
	}

	/**
	 * Whether the enrollment of a course is closed (E-108).
	 *
	 * @param int $course_id Course.
	 * @return bool
	 */
	public static function closed( int $course_id ): bool {
		return 'closed' === get_post_meta( $course_id, self::ENROLLMENT_META, true );
	}

	/**
	 * Close or reopen the enrollment of a course (course editors, audited).
	 *
	 * @param Actor $actor     Editor of the course.
	 * @param int   $course_id Course.
	 * @param bool  $closed    Closed.
	 * @return bool Changed.
	 * @throws CourseException `ccap_not_found`, `ccap_forbidden`.
	 */
	public function set_closed( Actor $actor, int $course_id, bool $closed ): bool {
		if ( null === $this->relations->post( $course_id, Relations::COURSE_TYPE ) ) {
			throw new CourseException( 'ccap_not_found', 'Unknown course.', 404 );
		}
		if ( ! $actor->is_system() && ( $actor->user_id <= 0 || ! user_can( $actor->user_id, 'edit_post', $course_id ) ) ) {
			throw new CourseException( 'ccap_forbidden', 'Not allowed to change the enrollment of this course.', 403 );
		}
		if ( self::closed( $course_id ) === $closed ) {
			return false;
		}
		if ( $closed ) {
			update_post_meta( $course_id, self::ENROLLMENT_META, 'closed' );
		} else {
			delete_post_meta( $course_id, self::ENROLLMENT_META );
		}
		AuditLog::write( $this->db, $actor, $closed ? 'course_enrollment_closed' : 'course_enrollment_opened', 'course', (string) $course_id, null, array( 'course_id' => $course_id ) );
		\CourseCaptain\Cache\CacheStore::bump_content();
		PolicyService::flush();
		return true;
	}

	/**
	 * Whether the learner already has learning access to the whole course.
	 *
	 * @param Actor $actor     Learner.
	 * @param int   $course_id Course.
	 * @return bool
	 */
	public function enrolled( Actor $actor, int $course_id ): bool {
		return $actor->user_id > 0 && 'ok' === $this->relations->effective_access( $actor->user_id, $course_id, 0, 'view' );
	}

	/**
	 * Enroll the learner.
	 *
	 * Confirmations (SET-CC-03 / E-383, SET-CC-17 / E-386): when
	 * `enrollment.withdrawal_consent` is on or `enrollment.min_age` is set,
	 * a new enrollment needs `confirm_withdrawal` / `confirm_min_age`; they
	 * are stored in the grant (`meta.confirmations`) with time and text
	 * version. A returned existing grant needs none.
	 *
	 * @param Actor                $actor         Learner (self).
	 * @param int                  $course_id     Course.
	 * @param array<string, mixed> $confirmations `confirm_withdrawal`, `confirm_min_age`.
	 * @return array{grant_id: int, created: bool}
	 * @throws CourseException `ccap_auth_required`, `ccap_account_locked`, `ccap_not_found`, `ccap_enrollment_closed`, `ccap_forbidden` (`reason: self_enrollment_off`), `ccap_validation_failed` (`reason: confirmation_required`).
	 */
	public function enroll( Actor $actor, int $course_id, array $confirmations = array() ): array {
		if ( $actor->user_id <= 0 ) {
			throw new CourseException( 'ccap_auth_required', 'Login required.', 401 );
		}
		if ( ! user_can( $actor->user_id, 'read' ) || $this->relations->is_locked( $actor->user_id ) ) {
			throw new CourseException( 'ccap_account_locked', 'Learning access is locked.', 403 );
		}
		$post = $this->relations->post( $course_id, Relations::COURSE_TYPE );
		if ( null === $post || Relations::STATUS_PUBLISHED !== Relations::course_status( $post ) ) {
			throw new CourseException( 'ccap_not_found', 'Unknown course.', 404 );
		}
		$table  = $this->db->table( 'ccap_grant' );
		$source = (string) $actor->user_id;
		// Parallel enrollments of one learner in one course run one after another
		// (R0-21 §2.5, NFR-010); otherwise the second request reads the first grant's
		// revision and creates a second grant.
		$key   = 'self_enroll:' . $actor->user_id . ':' . $course_id;
		$lock  = NamedLock::for_key( $this->db, $key );
		$state = $lock->acquire( self::LOCK_WAIT );
		$lease = null;
		if ( NamedLock::UNAVAILABLE === $state ) {
			$lease = Lease::acquire( $this->db, $key, self::LEASE_TTL, false );
		}
		if ( NamedLock::BUSY === $state || ( NamedLock::UNAVAILABLE === $state && null === $lease ) ) {
			throw new CourseException( 'ccap_db_busy', 'Database busy.', 503, array( 'retry_after' => 2 ) );
		}
		try {
			// A running grant of this source is returned (also a suspended one: no way around a suspension).
			$existing = $this->db->row( $this->db->prepare( "SELECT id FROM `{$table}` WHERE source_type = %s AND source_id = %s AND course_id = %d AND module_id = 0 AND (status IN ('pending_claim', 'pending_confirmation', 'suspended') OR (status = 'active' AND (valid_until IS NULL OR valid_until >= %s))) ORDER BY source_revision DESC LIMIT 1", self::SOURCE, $source, $course_id, $this->db->now() ) );
			if ( null !== $existing ) {
				return array(
					'grant_id' => (int) $existing['id'],
					'created'  => false,
				);
			}
			if ( $this->enrolled( $actor, $course_id ) ) {
				return array(
					'grant_id' => 0,
					'created'  => false,
				);
			}
			if ( self::closed( $course_id ) ) {
				throw new CourseException( 'ccap_enrollment_closed', 'Enrollment for this course is closed.', 403, array( 'reason' => 'enrollment_closed' ) );
			}
			if ( ! $this->open( $course_id ) ) {
				throw new CourseException( 'ccap_forbidden', 'Self-enrollment is not available for this course.', 403, array( 'reason' => 'self_enrollment_off' ) );
			}
			$confirmed = EnrollmentConfirmations::collect( $confirmations, $course_id, $this->db->now() );
			$revision  = 1 + (int) $this->db->scalar( $this->db->prepare( "SELECT MAX(source_revision) FROM `{$table}` WHERE source_type = %s AND source_id = %s AND course_id = %d AND module_id = 0", self::SOURCE, $source, $course_id ) );
			$days      = EffectiveSettings::for_course( 'enrollment.default_access_days', $course_id );
			$result    = $this->grants->create(
				array(
					'user_id'         => $actor->user_id,
					'course_id'       => $course_id,
					'module_id'       => 0,
					'scopes'          => 'all',
					'source_type'     => self::SOURCE,
					'source_id'       => $source,
					'source_revision' => $revision,
					'status'          => GrantTransitions::ACTIVE,
					'duration_days'   => is_int( $days ) && $days > 0 ? $days : null,
					'renewal_mode'    => 'parallel',
					'meta'            => array() === $confirmed ? null : array( EnrollmentConfirmations::META_KEY => $confirmed ),
				),
				$actor,
				'self_enrolled'
			);
			if ( $result['created'] ) {
				$context = array( 'course_id' => $course_id );
				if ( array() !== $confirmed ) {
					// Kind => text version; the text itself stays in the grant (privacy export).
					$context['confirmations'] = array_map( static fn( array $record ): string => (string) $record['version'], $confirmed );
				}
				AuditLog::write( $this->db, $actor, 'grant.self_enrolled', 'grant', (string) $result['grant_id'], null, $context, $actor->user_id );
			}
			PolicyService::flush();
			return $result;
		} finally {
			$lock->release();
			$lease?->release();
		}
	}
}
