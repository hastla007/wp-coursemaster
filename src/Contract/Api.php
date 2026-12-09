<?php
/**
 * Object passed to `course_captain_loaded_v1`.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Contract;

defined( 'ABSPATH' ) || exit;

/**
 * Version handshake for extensions (R0-19 §1.6).
 *
 * @api
 * @since 1.0.0
 */
final class Api {

	/**
	 * Neutral seams for extensions (P2, E-833), additive to {@see self::features()}:
	 * certificate number scheme (SET-CC-08), certificate template filter
	 * `course_captain_certificate_template_v1`, results read API
	 * ({@see self::results()}), event catalogue 1.1 (`grant.*` with
	 * `course_uid`/`reason`), connector query `grant`, admin menu action
	 * `course_captain_admin_menu_built_v1`, learner read API
	 * ({@see self::learners()}, E-885).
	 */
	private const SEAM_FEATURES = array( 'certificates.number_scheme.v1', 'certificates.template.v1', 'results.v1', 'events.catalog.1_1', 'connectors.grant_query.v1', 'admin.menu_built.v1', 'learners.v1' );

	/**
	 * Contract version (SemVer, not the plugin version; R0-19 §1.1 V-01).
	 *
	 * @return string
	 */
	public function contract_version(): string {
		return COURSE_CAPTAIN_CONTRACT_VERSION;
	}

	/**
	 * Whether a feature key is supported. Unknown keys return false.
	 *
	 * @param string $feature Feature key, e.g. "events.v1".
	 * @return bool
	 */
	public function supports( string $feature ): bool {
		return in_array( $feature, self::features(), true ) || in_array( $feature, self::SEAM_FEATURES, true );
	}

	/**
	 * Read-only results of a course for extensions (Pro gradebook K-05,
	 * feature `results.v1`, E-828). Rights are checked per course and call.
	 *
	 * @return Results
	 */
	public function results(): Results {
		return Results::current();
	}

	/**
	 * Read-only courses and progress of one learner for extensions
	 * (Customer 360 of Support Captain Pro, feature `learners.v1`, E-885).
	 * Rights are checked on every call (E-886).
	 *
	 * @return Learners
	 */
	public function learners(): Learners {
		return Learners::current();
	}

	/**
	 * Feature keys supported by this build. Unknown keys are unsupported.
	 *
	 * Later tasks add their keys here (for example `certificates`); keys that
	 * need the paid add-on are never listed in Free (E-38).
	 *
	 * @return list<string>
	 */
	private static function features(): array {
		// SET-CC-01: add-on register fields and settings hint lines (docking points, contract v1).
		// R3-01: connector contract v1 (registry, commands, queries, event subscribers).
		// R3-17: capability `flow_owner` of the connector contract (handover of native flows).
		// R3-06: source-bound seat groups in the `grants` query (E-687).
		return array( 'certificates', 'settings.fields.v1', 'settings.hints.v1', 'connectors.v1', 'connectors.flow_owner.v1', 'connectors.source_groups.v1' );
	}
}
