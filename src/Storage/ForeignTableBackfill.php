<?php
/**
 * Backfill step over a WordPress core table (R0-37 §4.4, E-369).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Optional extension of {@see BackfillStep} for steps whose rows live in a
 * WordPress core table (for example `usermeta`) instead of an own `ccap_*`
 * table. The engine then uses the full table name and the ascending integer
 * key column given here for the cursor; all other rules of
 * {@see BackfillStep} (natural idempotency, one transaction per batch,
 * immutable checksum) apply unchanged.
 */
interface ForeignTableBackfill extends BackfillStep {

	/**
	 * Full table name including the WordPress prefix.
	 *
	 * @param Database $db Database access.
	 * @return string
	 */
	public function source_table( Database $db ): string;

	/**
	 * Ascending integer primary key column used as cursor.
	 *
	 * @return string
	 */
	public function key_column(): string;
}
