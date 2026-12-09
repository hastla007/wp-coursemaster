<?php
/**
 * Domain error of the course model.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Course;

use CourseCaptain\Policy\Decision;
use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Carries a machine-readable error code (`ccap_*`, R0-19) and an HTTP status.
 */
final class CourseException extends RuntimeException {

	/**
	 * Constructor.
	 *
	 * @param string               $error_code `ccap_*` code.
	 * @param string               $message    English message for logs.
	 * @param int                  $status     HTTP status for entry points.
	 * @param array<string, mixed> $data       Machine-readable details (`retry_after`, `bucket`, …).
	 */
	public function __construct( public readonly string $error_code, string $message, public readonly int $status = 409, public readonly array $data = array() ) {
		parent::__construct( $message );
	}

	/**
	 * Throw when a policy decision denies (entry points map code/status).
	 *
	 * @param Decision $decision Decision.
	 * @param string   $message  English log message.
	 * @return void
	 * @throws CourseException When denied.
	 */
	public static function unless_allowed( Decision $decision, string $message ): void {
		if ( ! $decision->allowed ) {
			// PB-RV2-04: a content lock carries its contract reason (R0-19 §3.2) into the error format.
			$data = Decision::CONTENT_LOCKED === $decision->code ? array( 'reason' => Decision::locked_reason( $decision->reason ) ) : array();
			throw new CourseException( $decision->code, $message, $decision->status(), $data ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: machine code and status for the entry point.
		}
	}
}
