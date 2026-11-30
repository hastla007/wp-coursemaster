<?php
/**
 * Correlation and causation of the current unit of work (R0-19 §5.1, R3-01).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Event;

use Closure;

defined( 'ABSPATH' ) || exit;

/**
 * A connector command runs inside {@see self::run()}; every outbox event and
 * grant event written meanwhile carries the command's `correlation_id` and
 * `causation_id` (loop protection, R0-32 W5), unless the caller passes its
 * own. Scopes nest; the innermost wins and is restored afterwards.
 */
final class CorrelationContext {

	/**
	 * Stack of `{correlation_id, causation_id}`.
	 *
	 * @var list<array{correlation_id: string, causation_id: string|null}>
	 */
	private static array $stack = array();

	/**
	 * Run work with a correlation scope.
	 *
	 * @template T
	 * @param string      $correlation_id UUID of the process.
	 * @param string|null $causation_id   UUID of the triggering event/command, if any.
	 * @param Closure     $work           Unit of work.
	 * @phpstan-param Closure(): T $work
	 * @return T
	 */
	public static function run( string $correlation_id, ?string $causation_id, Closure $work ) {
		self::$stack[] = array(
			'correlation_id' => $correlation_id,
			'causation_id'   => $causation_id,
		);
		try {
			return $work();
		} finally {
			array_pop( self::$stack );
		}
	}

	/**
	 * Correlation ID of the innermost scope, or null outside a scope.
	 *
	 * @return string|null
	 */
	public static function correlation_id(): ?string {
		$top = end( self::$stack );
		return false === $top ? null : $top['correlation_id'];
	}

	/**
	 * Causation ID of the innermost scope, or null.
	 *
	 * @return string|null
	 */
	public static function causation_id(): ?string {
		$top = end( self::$stack );
		return false === $top ? null : $top['causation_id'];
	}
}
