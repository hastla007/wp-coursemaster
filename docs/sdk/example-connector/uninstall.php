<?php
/**
 * Uninstall: the connector removes its own data. Course Captain deletes
 * only its own options (including the stored connector settings).
 *
 * @package AcmeCourseConnector
 */

declare(strict_types=1);

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'acme_course_connector_state' );
