<?php
/**
 * Uninstall manifest of the Free core.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Kernel;

use CourseCaptain\Policy\Relations;
use CourseCaptain\Policy\Roles;
use CourseCaptain\Storage\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Exact list of everything Course Captain Free may store (R0-16 §2.5).
 *
 * Uninstall deletes only names from this manifest, never a wildcard over the
 * plugin prefix, so that data of other plugins with a similar prefix, including
 * the paid add-on, survives (INV-C-026, R0-39 FG-10). A CI scan (REC-020)
 * fails when code uses an own key that is missing here.
 *
 * Roles come from `Policy\Roles` (R1-03); tables come from `Storage\Schema` (R1-02).
 */
final class UninstallManifest {

	/** Option holding the "General" settings tab (R0-27 §2.1). */
	public const GENERAL_SETTINGS_OPTION = 'course_captain_settings_general';

	/** Key inside the general tab values that enables data deletion (E-89). */
	public const DELETE_DATA_KEY = 'delete_data_on_uninstall';

	/**
	 * Exact option names (R0-27 §2.1, §2.7; R0-37 §4.3; R0-39 FG-11).
	 *
	 * @var list<string>
	 */
	public const OPTIONS = array(
		// Settings, one option per tab (R0-27 §2.1).
		'course_captain_settings_version',
		'course_captain_settings_general',
		'course_captain_settings_display',
		'course_captain_settings_learning',
		'course_captain_settings_enrollment',
		'course_captain_settings_advanced',
		'course_captain_settings_exams',
		'course_captain_settings_roles',
		'course_captain_settings_certificates',
		'course_captain_settings_emails',
		'course_captain_settings_privacy',
		'course_captain_settings_hardening',
		'course_captain_role_grants',
		// System state (R0-27 §2.7, R0-37 §4.3).
		'course_captain_db_version',
		'course_captain_schema_fingerprint',
		'course_captain_schema_compat_min',
		'course_captain_backfill_open',
		'course_captain_lock_migration',
		'course_captain_fk_issues',
		'course_captain_migration_bootstrap_lock',
		'course_captain_migration_failed',
		// Counter of runs without GET_LOCK (R1-40, R0-21 §2.5).
		'course_captain_named_lock_unavailable',
		// Maintenance window log (E-173) and auto-update deferral start (E-174), R1-40 O-3.
		'course_captain_maintenance_window',
		'course_captain_auto_update_deferred_since',
		'course_captain_cron_state',
		'course_captain_lock_import',
		'course_captain_lock_retention',
		'course_captain_storage_secret',
		'course_captain_storage_layout',
		'course_captain_import_drop_state',
		// One-time quarantine of legacy media (R1-18, GM-128).
		'course_captain_media_quarantine',
		'course_captain_cache_generation',
		'course_captain_hardening_state',
		'course_captain_retention_state',
		'course_captain_audit_reseal',
		'course_captain_rewrite_version',
		'course_captain_installation_uuid',
		'course_captain_site_identity',
		// State epoch for restore detection (R1-23, R0-17 §5.5).
		'course_captain_state_epoch',
		'course_captain_setup_state',
		'course_captain_slug_history',
		'course_captain_integrations',
		// Connector pause and alert state (R3-10).
		'course_captain_connector_pause',
		'course_captain_connector_alerts',
		// Damper of the connector status audit (R3-16, AB-9).
		'course_captain_connector_status_audit',
		// Accepted flow takeovers of connectors (R3-17, E-259).
		'course_captain_flow_handover',
		// Operator settings of connectors (R3-14).
		'course_captain_connector_settings',
		'course_captain_extensions_seen',
		// Notifications (R1-21): mail state (template errors).
		'course_captain_mail_state',
		// Since when a raised log level is active (SET-CC-22, falls back after 7 days).
		'course_captain_log_level_since',
		// Base certificate template versions (R1-44, R0-29 CF-04).
		'course_captain_certificate_templates',
		'course_captain_setting_locks',
		// Starter content state (R1-18, GM-189).
		'course_captain_starter_state',
		// Solution media exist on this site (E-376, MED-005).
		'course_captain_solution_media',
	);

	/**
	 * Option families with a dynamic suffix (R0-27 §2.1). Uninstall expands
	 * them to exact names via {@see self::DYNAMIC_OPTION_SUFFIXES}.
	 *
	 * @var list<string>
	 */
	public const OPTION_PREFIXES = array(
		'course_captain_settings_undo_',
		'course_captain_mail_template_',
	);

	/**
	 * Known suffixes per dynamic option family.
	 *
	 * @var array<string, list<string>>
	 */
	public const DYNAMIC_OPTION_SUFFIXES = array(
		'course_captain_settings_undo_' => array(
			'general',
			'display',
			'learning',
			'enrollment',
			'advanced',
			'exams',
			'roles',
			'certificates',
			'emails',
			'privacy',
			'hardening',
		),
		// Mail types R1 (R0-27 §3.2).
		'course_captain_mail_template_' => array(
			'access_granted',
			'seat_invitation',
			'seat_claimed',
			'course_completed',
			'certificate_issued',
			'certificate_corrected',
			'certificate_revoked',
			'attempt_voided',
			'attempt_annulled',
			'access_transferred',
			'grading_completed',
			'access_expired',
			'test_mail',
			'assignment_submitted',
			'assignment_returned',
			'assignment_graded',
		),
	);

	/**
	 * Exact transient names: the cached storage self test (R0-10 §4.4) and the
	 * cached connector notices (PB-RV3-09).
	 *
	 * @var list<string>
	 */
	public const TRANSIENTS = array( 'course_captain_storage_selftest', 'course_captain_connector_notices' );

	/**
	 * Network-wide user meta keys: only the legacy keys written before
	 * E-369 (MS-R-05). The plugin no longer reads or writes them through the
	 * user-meta API; the backfill `core:0006_user_option_site_scope` copies
	 * them into per-site user options. They are deleted on uninstall only
	 * once every site agreed (MS-R-13).
	 *
	 * @var list<string>
	 */
	public const USER_META = array( 'ccap_notice_state', 'ccap_certificate_name_public' );

	/**
	 * Per-site user options (stored as `<blog prefix><name>` user meta, MS-R-05).
	 *
	 * @var list<string>
	 */
	public const USER_OPTIONS = array(
		// Opt-out per informational mail type (R0-27 §3.7, RT-32).
		'course_captain_notification_prefs',
		// Self-service data export job (GM-175).
		'course_captain_data_export',
		// Hidden hint lines of the settings (SET-CC-01).
		'course_captain_hints_dismissed',
		// Snoozed/dismissed admin notices (GM-140; per site since E-369).
		'course_captain_notice_state',
		// Certificates whose verification page shows the holder name (per site since E-369).
		'course_captain_certificate_name_public',
	);

	/**
	 * Post meta keys (R1-04).
	 *
	 * @var list<string>
	 */
	public const POST_META = array(
		'_ccap_activity_settings',
		'_ccap_activity_type',
		'_ccap_activity_uid',
		'_ccap_cache_gen',
		'_ccap_completion_rule',
		'_ccap_copied_from_uid',
		'_ccap_current_revision_id',
		// Enrollment closed (E-108, UI-F2).
		'_ccap_enrollment',
		'_ccap_language',
		'_ccap_listing',
		'_ccap_protected_course',
		'_ccap_protected_origin',
		// Rights information of a course (R0-10 §2.1, UI-F8).
		'_ccap_rights',
		'_ccap_seo_index',
		'_ccap_settings',
		'_ccap_settings_undo',
		// Marks WordPress data requests filed through the self-service (GM-174).
		'_ccap_self_service',
	);

	/**
	 * Own post types (R1-04); posts are deleted with revisions and meta (R0-16 §2.5 step 5).
	 *
	 * @var list<string>
	 */
	public const POST_TYPES = Relations::POST_TYPES;

	/**
	 * Own roles (R1-03).
	 *
	 * @var list<string>
	 */
	public const ROLES = Roles::ALL;

	/**
	 * Own post types.
	 *
	 * @return list<string>
	 */
	public static function post_types(): array {
		return self::POST_TYPES;
	}

	/**
	 * Exact transient names.
	 *
	 * @return list<string>
	 */
	public static function transients(): array {
		return self::TRANSIENTS;
	}

	/**
	 * Legacy network-wide user meta keys (deleted only, see {@see self::USER_META}).
	 *
	 * @return list<string>
	 */
	public static function user_meta(): array {
		return self::USER_META;
	}

	/**
	 * Per-site user options.
	 *
	 * @return list<string>
	 */
	public static function user_options(): array {
		return self::USER_OPTIONS;
	}

	/**
	 * Post meta keys.
	 *
	 * @return list<string>
	 */
	public static function post_meta(): array {
		return self::POST_META;
	}

	/**
	 * Own tables without the site prefix, children first.
	 *
	 * @return list<string>
	 */
	public static function tables(): array {
		return Schema::drop_order();
	}

	/**
	 * Own roles.
	 *
	 * @return list<string>
	 */
	public static function roles(): array {
		return self::ROLES;
	}

	/**
	 * Every exact option name including the expanded dynamic families.
	 *
	 * @return list<string>
	 */
	public static function all_option_names(): array {
		$names = self::OPTIONS;
		foreach ( self::DYNAMIC_OPTION_SUFFIXES as $prefix => $suffixes ) {
			foreach ( $suffixes as $suffix ) {
				$names[] = $prefix . $suffix;
			}
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * Whether a key is covered by the manifest (exact name or registered prefix).
	 *
	 * @param string $key Option, transient, meta or cron key.
	 * @return bool
	 */
	public static function covers( string $key ): bool {
		$exact = array_merge(
			self::all_option_names(),
			self::transients(),
			self::user_meta(),
			self::user_options(),
			self::post_meta(),
			CronHooks::ALL,
			Capabilities::PRIMITIVE
		);
		if ( in_array( $key, $exact, true ) ) {
			return true;
		}
		foreach ( self::OPTION_PREFIXES as $prefix ) {
			if ( str_starts_with( $key, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The manifest as array, as passed to the `course_captain_uninstall` action.
	 *
	 * @return array<string, list<string>>
	 */
	public static function to_array(): array {
		return array(
			'options'      => self::all_option_names(),
			'transients'   => self::transients(),
			'user_meta'    => self::user_meta(),
			'user_options' => self::user_options(),
			'post_meta'    => self::post_meta(),
			'post_types'   => self::post_types(),
			'tables'       => self::tables(),
			'roles'        => self::roles(),
			'capabilities' => Capabilities::PRIMITIVE,
			'cron_hooks'   => CronHooks::ALL,
		);
	}
}
