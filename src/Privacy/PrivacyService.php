<?php
/**
 * Personal data export and erasure via the WordPress privacy tools
 * (R0-31 §2.1 RT-01…RT-45, R0-17 §5; R0-05 GM-102, GM-103, GM-172, GM-173).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Privacy;

use CourseCaptain\Activity\ExternalMedia;
use CourseCaptain\Assignment\AssignmentService;
use CourseCaptain\Certificate\CertificateService;
use CourseCaptain\Event\AuditIdentity;
use CourseCaptain\Event\AuditLog;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Settings\Settings;
use CourseCaptain\Storage\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Every own table is classified (GM-173). Export groups contain only the
 * person's own rows, never hashes or tokens. The eraser removes learning
 * data, favorites, answers, exam attempts, certificates (RT-09/RT-10:
 * deleted, verification then `ccap_not_found`), manual/group grants, staff
 * assignments, locks, accommodations, notifications and assignment
 * submissions; seats are released (address and token emptied); owned
 * groups lose their owner (GM-102); private learning notes are deleted
 * (R2-01, E-397). Grants of purchase sources
 * ({@see \CourseCaptain\Access\PurchaseSources::all()}) are pseudonymised instead of deleted
 * (R0-09 §7, R0-31 RT-13): running ones end as `revoked`
 * (`account_deleted`, grant event and outbox), then `user_id = NULL` and
 * `subject_ref` = HMAC of the user ID with the site secret; the retention
 * step RT-13 deletes them after `grant_history_deleted_accounts_years`.
 * All other grants are deleted with their events (RT-14). Audit rows are kept (hash chain,
 * R0-13 §4.4) but only carry pseudonyms; the eraser deletes the pseudonym
 * mapping (D12, RT-23), so the chain stays verifiable and the entries can
 * no longer be linked to the person. The erasure itself is audited without
 * the person's ID. Outbox events keep their place (open deliveries, for
 * example the `account_deleted` revocations, still reach the partners) but
 * lose the reference `user:<id>` in column and envelope (R0-17 §5.2,
 * R0-31 RT-27, E-683); the inbox stores no person reference at all.
 */
final class PrivacyService {

	public const EXPORTER = 'course-captain';
	public const ERASER   = 'course-captain';

	/**
	 * Core purchase sources whose grant history is kept pseudonymised after
	 * an erasure (R0-09 §7 "Kaufquellen (`woo_order`, `voucher`)"); other
	 * sources (`manual`, `group_seat`, `workflow`, self-enrollment, …) are
	 * deleted at once (RT-14). The erasure reads the registry
	 * {@see \CourseCaptain\Access\PurchaseSources::all()}, where connectors
	 * add their own purchase sources (filter `course_captain_purchase_sources`).
	 *
	 * @deprecated 0.1.0 Use \CourseCaptain\Access\PurchaseSources::all().
	 */
	public const PURCHASE_SOURCES = \CourseCaptain\Access\PurchaseSources::CORE;

	/**
	 * Classification of all own tables: personal (exported/erased), content, system.
	 *
	 * @var array<string, string>
	 */
	public const CLASSIFICATION = array(
		'ccap_lease'                 => 'system',
		'ccap_migration_step'        => 'system',
		'ccap_source_map'            => 'content',
		'ccap_course_module'         => 'content',
		'ccap_course_relation'       => 'content',
		'ccap_course_revision'       => 'content',
		'ccap_question'              => 'content',
		'ccap_question_revision'     => 'content',
		'ccap_question_tag'          => 'content',
		'ccap_answer'                => 'content',
		'ccap_module_question'       => 'content',
		'ccap_activity_question'     => 'content',
		'ccap_media'                 => 'content',
		'ccap_content_media'         => 'content',
		'ccap_exam_rule'             => 'content',
		'ccap_exam_blueprint'        => 'content',
		'ccap_exam_variant'          => 'content',
		'ccap_exam_variant_question' => 'content',
		'ccap_exam_session'          => 'personal',
		'ccap_exam_session_question' => 'personal',
		'ccap_attempt'               => 'personal',
		'ccap_attempt_answer'        => 'personal',
		'ccap_question_progress'     => 'personal',
		'ccap_activity_progress'     => 'personal',
		'ccap_course_progress'       => 'personal',
		'ccap_favorite'              => 'personal',
		'ccap_collection'            => 'personal',
		'ccap_collection_item'       => 'personal',
		'ccap_group'                 => 'personal',
		'ccap_group_course'          => 'content',
		'ccap_seat'                  => 'personal',
		'ccap_grant'                 => 'personal',
		'ccap_grant_event'           => 'personal',
		'ccap_access_rule'           => 'content',
		'ccap_assignment_submission' => 'personal',
		'ccap_assignment_file'       => 'personal',
		'ccap_assignment_grade'      => 'personal',
		'ccap_certificate'           => 'personal',
		'ccap_inbox_event'           => 'system',
		'ccap_integration'           => 'system',
		'ccap_outbox_event'          => 'system',
		'ccap_outbox_delivery'       => 'system',
		'ccap_import_batch'          => 'system',
		'ccap_import_item_log'       => 'system',
		'ccap_import_issue'          => 'system',
		'ccap_audit_log'             => 'personal',
		'ccap_audit_identity'        => 'personal',
		'ccap_override'              => 'content',
		'ccap_rate_limit'            => 'system',
		'ccap_request_idempotency'   => 'personal',
		'ccap_course_staff'          => 'personal',
		'ccap_learner_lock'          => 'personal',
		'ccap_accommodation'         => 'personal',
		'ccap_notification'          => 'personal',
		'ccap_reset_journal'         => 'personal',
		'ccap_note'                  => 'personal',
		'ccap_counter'               => 'system',
		'ccap_certificate_number'    => 'system',
	);

	/**
	 * PRIV-001 (R0-17 §7, T-42): registry of every column that names a
	 * person (`user_id`, `*_user_id`, `*_email`, `actor_id`) with its eraser
	 * rule and its export group (`''` = not exported: no own data of the
	 * person, or only a reference to whoever acted). A schema scan in
	 * `tests/unit/PersonalColumnScanTest.php` fails for a new column that is
	 * missing here. Rules: `delete` (rows of the person are deleted),
	 * `null` (the column is cleared by {@see self::erase_user()}, the row
	 * stays), `pseudonymise` (purchase grants, RT-13), `detach` (seat or
	 * group loses the person, the row stays), `audit_identity`
	 * ({@see AuditIdentity::erase()}, D12), `service` (deleted by the
	 * owning service: assignments, certificates).
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	public const PERSON_COLUMNS = array(
		'ccap_question.author_user_id'        => array( 'null', '' ),
		'ccap_exam_session.user_id'           => array( 'delete', 'cc-exams' ),
		'ccap_attempt.user_id'                => array( 'delete', 'cc-answers' ),
		'ccap_question_progress.user_id'      => array( 'delete', 'cc-questions' ),
		'ccap_activity_progress.user_id'      => array( 'delete', 'cc-activity' ),
		'ccap_course_progress.user_id'        => array( 'delete', 'cc-progress' ),
		'ccap_favorite.user_id'               => array( 'delete', 'cc-favorite' ),
		'ccap_collection.user_id'             => array( 'delete', 'cc-collections' ),
		'ccap_group.owner_user_id'            => array( 'detach', '' ),
		'ccap_seat.user_id'                   => array( 'detach', 'cc-seats' ),
		'ccap_seat.invite_email'              => array( 'detach', 'cc-invitations' ),
		'ccap_grant.user_id'                  => array( 'pseudonymise', 'cc-grants' ),
		'ccap_grant_event.actor_id'           => array( 'null', '' ),
		'ccap_assignment_submission.user_id'  => array( 'service', 'cc-submissions' ),
		'ccap_certificate.user_id'            => array( 'service', 'cc-certificates' ),
		'ccap_audit_log.actor_user_id'        => array( 'audit_identity', '' ),
		'ccap_audit_log.subject_user_id'      => array( 'audit_identity', '' ),
		'ccap_audit_identity.user_id'         => array( 'audit_identity', '' ),
		'ccap_override.user_id'               => array( 'null', '' ),
		'ccap_request_idempotency.user_id'    => array( 'delete', '' ),
		'ccap_course_staff.user_id'           => array( 'delete', '' ),
		'ccap_learner_lock.user_id'           => array( 'delete', '' ),
		'ccap_accommodation.user_id'          => array( 'delete', '' ),
		'ccap_notification.recipient_user_id' => array( 'delete', 'cc-notifications' ),
		'ccap_reset_journal.user_id'          => array( 'delete', '' ),
		'ccap_reset_journal.actor_user_id'    => array( 'null', '' ),
		'ccap_note.user_id'                   => array( 'delete', 'cc-notes' ),
	);

	/**
	 * Export groups: id → [label, table, user column, columns].
	 *
	 * @var array<string, array{0: string, 1: string, 2: string, 3: list<string>}>
	 */
	private const GROUPS = array(
		'cc-progress'      => array( 'Course progress', 'ccap_course_progress', 'user_id', array( 'course_id', 'status', 'completion_ratio', 'mastery_ratio', 'started_at', 'completed_at' ) ),
		'cc-activity'      => array( 'Activity progress', 'ccap_activity_progress', 'user_id', array( 'activity_id', 'course_id', 'activity_type', 'status', 'completed_at', 'last_access_at' ) ),
		'cc-questions'     => array( 'Question learning state', 'ccap_question_progress', 'user_id', array( 'question_id', 'attempts', 'correct_count', 'wrong_count', 'streak', 'learn_status', 'due_at', 'last_answered_at' ) ),
		'cc-answers'       => array( 'Learning answers', 'ccap_attempt', 'user_id', array( 'question_id', 'course_id', 'context', 'is_correct', 'self_assessment', 'created_at' ) ),
		'cc-favorite'      => array( 'Favorites', 'ccap_favorite', 'user_id', array( 'question_id', 'context', 'created_at' ) ),
		'cc-collections'   => array( 'Collections', 'ccap_collection', 'user_id', array( 'course_id', 'name', 'created_at' ) ),
		'cc-exams'         => array( 'Exam attempts', 'ccap_exam_session', 'user_id', array( 'course_id', 'mode', 'status', 'started_at', 'submitted_at', 'points_milli', 'max_points_milli', 'passed' ) ),
		// R3-06 (E-688): with the source reference (order ID, redemption key …); addresses in it are masked.
		'cc-grants'        => array( 'Course access', 'ccap_grant', 'user_id', array( 'course_id', 'module_id', 'status', 'source_type', 'source_id', 'valid_from', 'valid_until', 'created_at' ) ),
		'cc-seats'         => array( 'Group seats', 'ccap_seat', 'user_id', array( 'group_id', 'status', 'invited_at', 'claimed_at', 'removed_at' ) ),
		'cc-notifications' => array( 'Notifications', 'ccap_notification', 'recipient_user_id', array( 'type', 'status', 'created_at', 'sent_at' ) ),
		// R2-01 (E-397): private learning notes with their full text; only in the export of the author.
		'cc-notes'         => array( 'Learning notes', 'ccap_note', 'user_id', array( 'uid', 'course_id', 'lesson_id', 'body', 'created_at', 'updated_at' ) ),
	);

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter(
			'wp_privacy_personal_data_exporters',
			static function ( array $exporters ): array {
				$exporters[ self::EXPORTER ] = array(
					'exporter_friendly_name' => __( 'Course Captain', 'course-captain' ),
					'callback'               => array( self::class, 'export' ),
				);
				return $exporters;
			}
		);
		add_filter(
			'wp_privacy_personal_data_erasers',
			static function ( array $erasers ): array {
				$erasers[ self::ERASER ] = array(
					'eraser_friendly_name' => __( 'Course Captain', 'course-captain' ),
					'callback'             => array( self::class, 'erase' ),
				);
				return $erasers;
			}
		);
		add_action( 'delete_user', array( self::class, 'on_delete_user' ) );
		// Second pass after the account row is gone (CON-014): rows a parallel request wrote
		// between the first pass and the deletion are erased too.
		add_action( 'deleted_user', array( self::class, 'on_deleted_user' ) );
		// MS-018 (R0-25 MS-R-14): a network-wide account deletion erases on every site with own tables.
		add_action( 'wpmu_delete_user', array( self::class, 'on_network_delete_user' ) );
		add_action( 'admin_init', array( self::class, 'policy_text' ) );
	}

	/**
	 * WordPress exporter callback.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array{data: list<array<string, mixed>>, done: bool}
	 */
	public static function export( $email, $page = 1 ): array {
		unset( $page );
		$user = get_user_by( 'email', (string) $email );
		if ( ! $user instanceof \WP_User ) {
			return array(
				'data' => self::invitations( (string) $email ),
				'done' => true,
			);
		}
		$db   = Database::current();
		$data = array();
		foreach ( self::GROUPS as $group => $def ) {
			list( $label, $table, $column, $columns ) = $def;
			$rows                                     = $db->rows( $db->prepare( 'SELECT id, `' . implode( '`, `', $columns ) . '` FROM `' . $db->table( $table ) . "` WHERE `{$column}` = %d ORDER BY id LIMIT 5000", (int) $user->ID ) );
			foreach ( $rows as $row ) {
				$item = array();
				foreach ( $columns as $col ) {
					$value  = null === $row[ $col ] ? '' : (string) $row[ $col ];
					$item[] = array(
						'name'  => $col,
						'value' => 'source_id' === $col ? self::mask_reference( $value ) : $value,
					);
				}
				$data[] = array(
					'group_id'    => $group,
					'group_label' => $label,
					'item_id'     => $group . '-' . (int) $row['id'],
					'data'        => $item,
				);
			}
		}
		$prefs = get_user_option( 'course_captain_notification_prefs', (int) $user->ID );
		if ( is_array( $prefs ) ) {
			$data[] = array(
				'group_id'    => 'cc-notification-prefs',
				'group_label' => 'Notification preferences',
				'item_id'     => 'cc-notification-prefs',
				'data'        => array(
					array(
						'name'  => 'optout',
						'value' => implode( ', ', array_map( 'strval', (array) ( $prefs['optout'] ?? array() ) ) ),
					),
				),
			);
		}
		$data = array_merge( $data, self::confirmations( $db, (int) $user->ID ) );
		// Certificates with their snapshot data, without hashes or tokens (R0-29 CF-12).
		// Assignment versions with text, return comments, file metadata and evaluations (R0-08 §2.5).
		$data = array_merge( $data, AssignmentService::export_items( $db, (int) $user->ID ), CertificateService::current()->export_items( (int) $user->ID ), self::invitations( (string) $user->user_email ) );
		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Confirmations given at self-enrollment (SET-CC-03 / SET-CC-17): kind,
	 * time, text version and the confirmed text, per grant.
	 *
	 * @param Database $db      Database.
	 * @param int      $user_id User.
	 * @return list<array<string, mixed>>
	 */
	private static function confirmations( Database $db, int $user_id ): array {
		$out = array();
		foreach ( $db->rows( $db->prepare( 'SELECT id, course_id, meta FROM `' . $db->table( 'ccap_grant' ) . '` WHERE user_id = %d AND meta IS NOT NULL ORDER BY id LIMIT 5000', $user_id ) ) as $row ) {
			foreach ( \CourseCaptain\Access\EnrollmentConfirmations::from_meta( (string) $row['meta'] ) as $kind => $record ) {
				$item = array(
					array(
						'name'  => 'course_id',
						'value' => (string) $row['course_id'],
					),
					array(
						'name'  => 'confirmation',
						'value' => $kind,
					),
				);
				foreach ( array( 'confirmed_at', 'version', 'text', 'locale', 'min_age' ) as $field ) {
					if ( isset( $record[ $field ] ) && is_scalar( $record[ $field ] ) ) {
						$item[] = array(
							'name'  => $field,
							'value' => (string) $record[ $field ],
						);
					}
				}
				$out[] = array(
					'group_id'    => 'cc-enrollment-confirmations',
					'group_label' => 'Enrollment confirmations',
					'item_id'     => 'cc-enrollment-confirmations-' . (int) $row['id'] . '-' . $kind,
					'data'        => $item,
				);
			}
		}
		return $out;
	}

	/**
	 * WordPress eraser callback.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
	 */
	public static function erase( $email, $page = 1 ): array {
		unset( $page );
		$user    = get_user_by( 'email', (string) $email );
		$removed = self::erase_invitations( (string) $email ) > 0;
		if ( $user instanceof \WP_User ) {
			$removed = self::erase_user( (int) $user->ID ) > 0 || $removed;
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => true,
			'messages'       => array( __( 'Course Captain keeps the audit log (tamper protection) and course content.', 'course-captain' ) ),
			'done'           => true,
		);
	}

	/**
	 * Account deletion (GM-102).
	 *
	 * @param mixed $user_id User.
	 * @return void
	 */
	public static function on_delete_user( $user_id ): void {
		$user = get_userdata( (int) $user_id );
		if ( $user instanceof \WP_User ) {
			self::erase_invitations( (string) $user->user_email );
		}
		self::erase_user( (int) $user_id );
	}

	/**
	 * Second pass after the account row is gone (R0-09 R-12, ID-014): a join
	 * that committed between the first pass and the deletion of the account
	 * row leaves no seat or grant behind. Idempotent; without such rows it
	 * changes nothing and writes no audit entry.
	 *
	 * @param mixed $user_id User.
	 * @return void
	 */
	public static function on_deleted_user( $user_id ): void {
		self::erase_user( (int) $user_id );
	}

	/**
	 * Network-wide account deletion (MS-018, R0-25 MS-R-14 and MS-R-07):
	 * `wpmu_delete_user` fires neither `delete_user` nor `deleted_user` per
	 * site (only `deleted_user` once on the current site), so the eraser and
	 * the invitation cleanup run here on every site that has Course Captain
	 * tables (schema version stored), also where the plugin is deactivated.
	 * Removing a user from one site alone erases nothing.
	 *
	 * @param mixed $user_id User.
	 * @return void
	 */
	public static function on_network_delete_user( $user_id ): void {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 || ! is_multisite() ) {
			return;
		}
		$user    = get_userdata( $user_id );
		$email   = $user instanceof \WP_User ? (string) $user->user_email : '';
		$current = get_current_blog_id();
		foreach ( get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) as $site_id ) {
			$site_id = (int) $site_id;
			if ( false === get_blog_option( $site_id, \CourseCaptain\Storage\Migrator::DB_VERSION, false ) ) {
				continue;
			}
			if ( $site_id === $current ) {
				// The current site also gets `deleted_user` afterwards (second pass, CON-014).
				self::erase_invitations( $email );
				self::erase_user( $user_id );
				continue;
			}
			switch_to_blog( $site_id );
			try {
				self::erase_invitations( $email );
				self::erase_user( $user_id );
			} catch ( \Throwable $e ) {
				// Another site's failure never blocks the account deletion; it is logged without personal data.
				\CourseCaptain\Ops\Log::write(
					'error',
					'privacy.network_erase_failed',
					array(
						'site'  => $site_id,
						'error' => get_class( $e ),
					)
				);
			} finally {
				restore_current_blog();
			}
		}
	}

	/**
	 * Remove all personal rows of a user.
	 *
	 * @param int $user_id User.
	 * @return int Rows affected.
	 */
	public static function erase_user( int $user_id ): int {
		if ( $user_id <= 0 ) {
			return 0;
		}
		$db     = Database::current();
		$count  = self::end_purchase_grants( $db, $user_id );
		$count += $db->transaction(
			static function ( Database $db ) use ( $user_id ): int {
				$n = 0;
				// RT-13: purchase grants keep their history pseudonymised (before the grants of the user are deleted).
				$n  += self::pseudonymise_grants( $db, $user_id );
				$del = static function ( string $table, string $column ) use ( $db, $user_id, &$n ): void {
					$n += $db->execute( $db->prepare( 'DELETE FROM `' . $db->table( $table ) . "` WHERE `{$column}` = %d", $user_id ) );
				};
				// Children first where no cascading key exists.
				$n += $db->execute( $db->prepare( 'DELETE i FROM `' . $db->table( 'ccap_collection_item' ) . '` i JOIN `' . $db->table( 'ccap_collection' ) . '` c ON c.id = i.collection_id WHERE c.user_id = %d', $user_id ) );
				$n += $db->execute( $db->prepare( 'DELETE a FROM `' . $db->table( 'ccap_attempt_answer' ) . '` a JOIN `' . $db->table( 'ccap_attempt' ) . '` t ON t.id = a.attempt_id WHERE t.user_id = %d', $user_id ) );
				$n += $db->execute( $db->prepare( 'DELETE q FROM `' . $db->table( 'ccap_exam_session_question' ) . '` q JOIN `' . $db->table( 'ccap_exam_session' ) . '` s ON s.id = q.session_id WHERE s.user_id = %d', $user_id ) );
				$n += $db->execute( $db->prepare( 'DELETE e FROM `' . $db->table( 'ccap_grant_event' ) . '` e JOIN `' . $db->table( 'ccap_grant' ) . '` g ON g.id = e.grant_id WHERE g.user_id = %d', $user_id ) );
				foreach ( array( 'ccap_course_progress', 'ccap_activity_progress', 'ccap_question_progress', 'ccap_attempt', 'ccap_favorite', 'ccap_collection', 'ccap_exam_session', 'ccap_grant', 'ccap_course_staff', 'ccap_learner_lock', 'ccap_accommodation', 'ccap_request_idempotency', 'ccap_reset_journal', 'ccap_note' ) as $table ) {
					$del( $table, 'user_id' );
				}
				$del( 'ccap_notification', 'recipient_user_id' );
				// B-4 / MED-030: submissions with evaluations, file rows and the files themselves.
				$n += AssignmentService::erase( $db, $user_id );
				// RT-09/RT-10: without `keep_evidence_on_erasure` (not yet registered) certificates are deleted.
				$n += CertificateService::erase( $db, $user_id );
				$n += $db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_seat' ) . "` SET status = IF(status = 'active', 'removed', status), removed_at = COALESCE(removed_at, %s), user_id = NULL, invite_email = NULL, claim_token_hash = NULL WHERE user_id = %d", $db->now(), $user_id ) );
				$n += $db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_group' ) . '` SET owner_user_id = 0 WHERE owner_user_id = %d', $user_id ) );
				// PRIV-001/PRIV-003: references to the person as author or actor are cleared, the rows stay.
				foreach ( self::PERSON_COLUMNS as $key => $rule ) {
					if ( 'null' === $rule[0] && 'ccap_grant_event.actor_id' !== $key ) {
						$ref = explode( '.', $key, 2 );
						$n  += $db->execute( $db->prepare( 'UPDATE `' . $db->table( $ref[0] ) . "` SET `{$ref[1]}` = NULL WHERE `{$ref[1]}` = %d", $user_id ) );
					}
				}
				// R0-17 §5.2, RT-27 (E-683): outbox events lose the reference to the person.
				$n += self::neutralise_outbox( $db, $user_id );
				// D12/RT-23: the audit pseudonym loses its link to the person; the hash chain stays valid.
				$n += AuditIdentity::erase( $db, $user_id );
				return $n;
			}
		);
		// Per-site notification preferences (user option, R1-21).
		if ( false !== get_user_option( 'course_captain_notification_prefs', $user_id ) ) {
			delete_user_option( $user_id, 'course_captain_notification_prefs' );
			++$count;
		}
		if ( $count > 0 ) {
			AuditLog::write(
				$db,
				Actor::cron(),
				'personal_data_erased',
				'user',
				hash( 'sha256', 'user:' . $user_id . '|' . wp_salt( 'auth' ) ),
				null,
				array( 'rows' => $count )
			);
			\CourseCaptain\Cache\CacheStore::bump_user( $user_id );
			// A later restore of an older DB is detected through the epoch (E-92 detection part, R1-23).
			\CourseCaptain\Kernel\SiteIdentity::bump_epoch();
			do_action( 'course_captain_policy_changed' );
		}
		return $count;
	}

	/**
	 * Source reference for the export (E-688): unchanged, except that an
	 * email address inside it (a foreign source might use one) is masked.
	 *
	 * @param string $reference Source reference.
	 * @return string
	 */
	public static function mask_reference( string $reference ): string {
		return (string) preg_replace_callback(
			'/[^\s@:|]+@[^\s@:|]+\.[^\s@:|]+/',
			static fn( array $m ): string => \CourseCaptain\Access\GroupService::mask_email( $m[0] ),
			$reference
		);
	}

	/**
	 * Neutralise the person reference of outbox events (column `user_ref`
	 * and the stored envelope); the events and their deliveries stay.
	 *
	 * @param Database $db      Database.
	 * @param int      $user_id User.
	 * @return int Events changed.
	 */
	private static function neutralise_outbox( Database $db, int $user_id ): int {
		$table = $db->table( 'ccap_outbox_event' );
		$ref   = 'user:' . $user_id;
		$n     = 0;
		foreach ( $db->rows( $db->prepare( "SELECT id, payload FROM `{$table}` WHERE user_ref = %s", $ref ) ) as $row ) {
			$envelope = json_decode( (string) $row['payload'], true );
			if ( is_array( $envelope ) && array_key_exists( 'user_ref', $envelope ) ) {
				$envelope['user_ref'] = null;
			}
			$n += $db->execute( $db->prepare( "UPDATE `{$table}` SET user_ref = NULL, payload = %s WHERE id = %d", is_array( $envelope ) ? (string) wp_json_encode( $envelope ) : (string) $row['payload'], (int) $row['id'] ) );
		}
		return $n;
	}

	/**
	 * Pseudonym of a deleted account in the grant history (`ccap_grant.subject_ref`,
	 * R0-09 §7: HMAC-SHA-256 with the site secret, not a plain hash of the ID).
	 *
	 * @param int $user_id User.
	 * @return string 64 hex characters.
	 */
	public static function grant_subject_ref( int $user_id ): string {
		return hash_hmac( 'sha256', 'course-captain-grant-subject|' . $user_id, \CourseCaptain\Access\ProtectedStorage::secret() );
	}

	/**
	 * R0-09 §7: running grants of purchase sources end as `revoked`
	 * (`account_deleted`) through the grant service (event, outbox, cache).
	 *
	 * @param Database $db      Database.
	 * @param int      $user_id User.
	 * @return int Ended grants.
	 */
	private static function end_purchase_grants( Database $db, int $user_id ): int {
		$sources = \CourseCaptain\Access\PurchaseSources::sql_list();
		$ids     = array_map( 'intval', array_column( $db->rows( $db->prepare( 'SELECT id FROM `' . $db->table( 'ccap_grant' ) . "` WHERE user_id = %d AND source_type IN ({$sources}) AND status IN ('pending_claim', 'pending_confirmation', 'active', 'suspended') ORDER BY id", $user_id ) ), 'id' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated registry list ([a-z0-9_]).
		$count   = 0;
		foreach ( $ids as $id ) {
			try {
				$count += 'revoked' === \CourseCaptain\Access\GrantService::current()->transition( Actor::cron(), $id, 'revoked', 'account_deleted' ) ? 1 : 0;
			} catch ( \Throwable $e ) {
				// The pseudonymisation below still ends the grant; the erasure never waits (RR-8).
				unset( $e );
			}
		}
		return $count;
	}

	/**
	 * RT-13 / R0-09 §7: grants of purchase sources lose the user ID
	 * (`user_id = NULL`, `subject_ref` = {@see self::grant_subject_ref()});
	 * a grant still running ends as `revoked` (`account_deleted`). Ended
	 * grants keep their state (`ccap_grant_event` is append-only and an
	 * ended grant has no further transition, R0-09 §2). The retention period
	 * starts with the erasure (`updated_at`). The person's ID also leaves
	 * the events (`actor_id`) and `granted_by` of all grants. Nothing of
	 * this enters the audit chain (D12).
	 *
	 * @param Database $db      Database.
	 * @param int      $user_id User.
	 * @return int Pseudonymised grants.
	 */
	private static function pseudonymise_grants( Database $db, int $user_id ): int {
		$grants  = $db->table( 'ccap_grant' );
		$sources = \CourseCaptain\Access\PurchaseSources::sql_list();
		$ids     = array_map( 'intval', array_column( $db->rows( $db->prepare( "SELECT id FROM `{$grants}` WHERE user_id = %d AND source_type IN ({$sources}) ORDER BY id", $user_id ) ), 'id' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated registry list ([a-z0-9_]).
		$now     = $db->now();
		if ( array() !== $ids ) {
			$in = implode( ',', $ids );
			foreach ( $db->rows( "SELECT id, status FROM `{$grants}` WHERE id IN ({$in}) AND status IN ('pending_claim', 'pending_confirmation', 'active', 'suspended')" ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integer list.
				$db->insert(
					'ccap_grant_event',
					array(
						'grant_id'    => (int) $row['id'],
						'event_type'  => 'status_changed',
						'from_status' => (string) $row['status'],
						'to_status'   => 'revoked',
						'reason_code' => 'account_deleted',
						'actor_type'  => 'system',
						'occurred_at' => $now,
						'created_at'  => $now,
					)
				);
			}
			$db->execute( "UPDATE `{$grants}` SET revocation_reason = 'account_deleted', status = 'revoked' WHERE id IN ({$in}) AND status IN ('pending_claim', 'pending_confirmation', 'active', 'suspended')" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integer list, no values.
			$db->execute( $db->prepare( "UPDATE `{$grants}` SET user_id = NULL, subject_ref = %s, granted_by = IF(granted_by = %d, NULL, granted_by), row_version = row_version + 1, updated_at = %s WHERE id IN ({$in})", self::grant_subject_ref( $user_id ), $user_id, $now ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integer list.
		}
		$db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_grant_event' ) . '` SET actor_id = NULL WHERE actor_id = %d', $user_id ) );
		$db->execute( $db->prepare( "UPDATE `{$grants}` SET granted_by = NULL WHERE granted_by = %d", $user_id ) );
		return count( $ids );
	}

	/**
	 * Invitations of an address without an account (GM-103), address masked for nobody else.
	 *
	 * @param string $email Email.
	 * @return list<array<string, mixed>>
	 */
	private static function invitations( string $email ): array {
		if ( '' === $email ) {
			return array();
		}
		$db  = Database::current();
		$out = array();
		foreach ( $db->rows( $db->prepare( 'SELECT id, group_id, status, invited_at FROM `' . $db->table( 'ccap_seat' ) . '` WHERE invite_email = %s', strtolower( $email ) ) ) as $row ) {
			$out[] = array(
				'group_id'    => 'cc-invitations',
				'group_label' => 'Group invitations',
				'item_id'     => 'cc-invitations-' . (int) $row['id'],
				'data'        => array(
					array(
						'name'  => 'group_id',
						'value' => (string) $row['group_id'],
					),
					array(
						'name'  => 'status',
						'value' => (string) $row['status'],
					),
					array(
						'name'  => 'invited_at',
						'value' => (string) $row['invited_at'],
					),
				),
			);
		}
		return $out;
	}

	/**
	 * Remove invitation addresses (and tokens) of an email.
	 *
	 * @param string $email Email.
	 * @return int
	 */
	private static function erase_invitations( string $email ): int {
		if ( '' === $email ) {
			return 0;
		}
		$db = Database::current();
		return $db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_seat' ) . "` SET invite_email = NULL, claim_token_hash = NULL, status = IF(status = 'invited', 'removed', status), removed_at = IF(status = 'removed', COALESCE(removed_at, %s), removed_at) WHERE invite_email = %s", $db->now(), strtolower( $email ) ) );
	}

	/**
	 * Suggested privacy policy text with the effective retention values (RR-7).
	 *
	 * @return void
	 */
	public static function policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content( __( 'Course Captain', 'course-captain' ), wp_kses_post( self::policy_html() ) );
	}

	/**
	 * Policy text (GM-176, J-15/E-880): every period comes from the effective
	 * `privacy.retention` value of its own sub-key (SET-CC-02), no links.
	 * Sections for external videos follow `privacy.external_media_mode`;
	 * invitation addresses and groups only appear while groups are relevant
	 * ({@see self::groups_relevant()}). A text proposal that the operator
	 * still has to have checked legally (NR1-01 J-15).
	 *
	 * @return string
	 */
	public static function policy_html(): string {
		$p    = RetentionPolicy::effective();
		$text = sprintf(
			/* translators: 1: years learning answers are kept (e.g. "2 years"), 2: years exam attempts are kept, 3: years certificates are kept, 4: years ended access records are kept, 5: years of the audit log, 6: days of the notification log (e.g. "90 days") */
			__( 'Course Captain stores learning progress, answers, exam attempts, certificates, course access and group memberships of logged-in learners. Learning answers are kept for %1$s after the end of a course, exam attempts for %2$s, certificates for %3$s, ended access records for %4$s, the audit log for %5$s and the notification log for %6$s. An exam attempt on which a certificate is based is kept as long as the certificate. Personal data can be exported and erased with the WordPress privacy tools; logged-in learners can request an export or erasure themselves.', 'course-captain' ),
			self::years( $p['raw_answers_years_after_course_end'] ),
			self::years( $p['exam_attempts_years'] ),
			self::years( $p['certificates_years'] ),
			self::years( $p['ended_grants_years'] ),
			self::years( $p['audit_log_years'] ),
			self::days( $p['notification_log_days'] )
		);
		// R2-01 (E-397): notes are private to their author.
		$notes = __( 'Learners can write private notes on lessons. Only the learner who wrote a note can read it; administrators and trainers do not see notes in Course Captain. Notes are kept until the learner deletes them or the account is erased, and they are part of the personal data export.', 'course-captain' );
		// R1-46 / R2-06 (RT-45, E-289): assignment submissions with their files.
		$assignments = sprintf(
			/* translators: %s: years assignment submissions are kept after the end of a course (e.g. "2 years") */
			__( 'Learners can submit assignments as text or files. A submission, its files, feedback and grade can be seen by the learner and by the trainers, authors and course managers of the course who grade it. Submissions and their files are kept for %s after the end of a course and are part of the personal data export and erasure.', 'course-captain' ),
			self::years( $p['raw_answers_years_after_course_end'] )
		);
		$parts = array( $text, $assignments, $notes, self::media_text(), self::storage_text() );
		if ( self::groups_relevant() ) {
			// GM-103 / RT-15: invitation addresses; RT-17 / RT-18, GR-7, E-81: group owner and seats.
			$parts[] = sprintf(
				/* translators: %s: days an invitation address is kept after the invitation expired (e.g. "30 days") */
				__( 'Learners can be invited to a group by email address. Course Captain stores the invitation address with the invitation; the invitation link itself is stored only as a hash value. The address is deleted when the invitation is accepted or withdrawn, and %s after an invitation that was not accepted has expired. Invitations for addresses without an account are part of the personal data export and erasure.', 'course-captain' ),
				self::days( $p['invite_email_days_after_expiry'] )
			);
			$parts[] = sprintf(
				/* translators: 1: days a freed place is kept (e.g. "365 days"), 2: years an ended group is kept (e.g. "3 years") */
				__( 'A group has an owner who manages its places, invitations and group link. Course Captain stores which person holds which place and when the place was assigned or freed. The owner sees the members of the group with shortened email addresses and the status of their places, but never their learning progress or results. Freed places are kept for %1$s, ended groups for %2$s.', 'course-captain' ),
				self::days( $p['removed_seats_days'] ),
				self::years( $p['closed_groups_years'] )
			);
		}
		return implode( '', array_map( static fn( string $part ): string => '<p>' . esc_html( $part ) . '</p>', $parts ) );
	}

	/**
	 * Section on external videos for the current `privacy.external_media_mode` (MC-1…MC-5).
	 *
	 * @return string
	 */
	private static function media_text(): string {
		$mode = ExternalMedia::mode();
		if ( ExternalMedia::LINK_ONLY === $mode ) {
			return __( 'Lessons can refer to videos of external services such as YouTube or Vimeo. They are shown only as links; a connection to the video service is made only when a learner opens such a link.', 'course-captain' );
		}
		if ( ExternalMedia::CLICK_TO_LOAD === $mode ) {
			return __( 'Lessons can contain videos of external services such as YouTube or Vimeo. Such a video is loaded only after the learner clicks on it or has agreed in the consent tool of the website; only then does the browser transfer at least the IP address to the video service. If learners choose to always load videos of a service, this choice is stored in their browser without personal data. YouTube videos are embedded in the privacy-enhanced mode, Vimeo videos with the “do not track” option.', 'course-captain' );
		}
		return __( 'Lessons can contain videos of external services such as YouTube or Vimeo. Such a video is loaded as soon as the lesson is opened; the browser of the learner then transfers at least the IP address to the video service without prior consent. YouTube videos are embedded in the privacy-enhanced mode, Vimeo videos with the “do not track” option.', 'course-captain' );
	}

	/**
	 * Section on own cookies and browser storage (PB-RV2-02/03, R0-31 §4,
	 * PRIV-018): the marker cookie `ccap_exam_purge` and the offline exam
	 * buffer in `localStorage` always; the known-device cookie `ccap_device`
	 * only while the login limit is active and `hardening.known_device` is on
	 * (E-242), with its configured lifetime.
	 *
	 * @return string
	 */
	private static function storage_text(): string {
		$text = __( 'During an exam, answers that could not be sent yet because the connection was lost are kept in the local storage of the browser until they are sent; when the learner logs out, Course Captain sets the cookie “ccap_exam_purge” without personal data for at most 30 days, which makes the browser delete such answers on this device.', 'course-captain' );
		try {
			$device = (bool) Settings::get( 'hardening.known_device' ) && 'active' === ( \CourseCaptain\Security\Hardening::states()['login_limit'] ?? '' );
		} catch ( \Throwable $e ) {
			unset( $e );
			$device = false;
		}
		if ( $device ) {
			$text .= ' ' . sprintf(
				/* translators: %s: lifetime of the cookie (e.g. "180 days") */
				__( 'After a successful login, Course Captain sets the cookie “ccap_device” for %s. It contains the account number, its expiry time and a signature and marks the device as known, so that limits against failed logins from other addresses do not lock the person out on this device.', 'course-captain' ),
				self::days( \CourseCaptain\Settings\BusinessRules::known_device_days() )
			);
		}
		return $text;
	}

	/**
	 * Whether groups are relevant: switched on for the site or at least one group exists (course overrides, purchases).
	 *
	 * @return bool
	 */
	private static function groups_relevant(): bool {
		try {
			if ( true === Settings::get( 'enrollment.groups_enabled' ) ) {
				return true;
			}
		} catch ( \Throwable $e ) {
			unset( $e );
		}
		$db = Database::current();
		return null !== $db->scalar( 'SELECT 1 FROM `' . $db->table( 'ccap_group' ) . '` LIMIT 1' );
	}

	/**
	 * "n years" in the current language.
	 *
	 * @param int|string|null $value Years.
	 * @return string
	 */
	private static function years( int|string|null $value ): string {
		$n = (int) $value;
		/* translators: %d: number of years */
		return sprintf( _n( '%d year', '%d years', $n, 'course-captain' ), $n );
	}

	/**
	 * "n days" in the current language.
	 *
	 * @param int|string|null $value Days.
	 * @return string
	 */
	private static function days( int|string|null $value ): string {
		$n = (int) $value;
		/* translators: %d: number of days */
		return sprintf( _n( '%d day', '%d days', $n, 'course-captain' ), $n );
	}
}
