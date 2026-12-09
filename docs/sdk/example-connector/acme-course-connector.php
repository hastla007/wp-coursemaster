<?php
/**
 * Plugin Name:       Acme Course Connector (Course Captain SDK example)
 * Description:       Minimal example connector for the Course Captain connector contract v1. Receives grant events and keeps their metadata. Not for production use.
 * Version:           1.0.0
 * Requires at least: 7.0
 * Requires PHP:      8.5
 * Requires Plugins:  course-captain
 * Author:            Example
 * License:           GPL-2.0-or-later
 * Text Domain:       acme-course-connector
 *
 * The example lives in the Course Captain repository under
 * docs/sdk/example-connector/ and is not part of the Course Captain ZIP.
 * tests/integration/SdkExampleConnectorTest.php loads it, so it cannot
 * silently drift away from the contract.
 *
 * @package AcmeCourseConnector
 */

declare(strict_types=1);

namespace AcmeCourseConnector;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.0.0';

require_once __DIR__ . '/src/Bootstrap.php';

// Course Captain fires this action once per request, right after
// `course_captain_loaded_v1`. Without Course Captain nothing happens and no
// Course Captain class is touched.
add_action( 'course_captain_register_connectors_v1', array( Bootstrap::class, 'register' ) );
