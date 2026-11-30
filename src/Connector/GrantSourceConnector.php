<?php
/**
 * Connector with the capability `grant_source` (R0-19 §5.8, K-02).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Connector;

use CourseCaptain\Access\GrantSourceAdapter;
use CourseCaptain\Access\SourceStatusMapper;

defined( 'ABSPATH' ) || exit;

/**
 * The adapter's `source_type()` is the only grant source this connector may
 * write (`ccap_source_not_allowed` otherwise). Commands `source.sync` read
 * the source through the adapter and apply the mapper's desired grants
 * with the core reconciler.
 *
 * @api
 * @since 0.1.0
 */
interface GrantSourceConnector extends Connector {

	/**
	 * Read-only adapter of the partner's source objects.
	 *
	 * @return GrantSourceAdapter
	 */
	public function grant_source_adapter(): GrantSourceAdapter;

	/**
	 * Pure mapping of a source snapshot to desired grants.
	 *
	 * @return SourceStatusMapper
	 */
	public function source_status_mapper(): SourceStatusMapper;
}
