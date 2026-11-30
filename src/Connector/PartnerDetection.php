<?php
/**
 * Result of a partner detection (R0-19 §6, R0-34 §2.3).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Connector;

defined( 'ABSPATH' ) || exit;

/**
 * `missing` → `not_installed`, `installed` → `inactive`, `active` → the
 * handshake decides. A connector without a partner plugin (for example
 * outgoing webhooks) reports `standalone()`.
 *
 * @api
 * @since 0.1.0
 */
final class PartnerDetection {

	public const MISSING   = 'missing';
	public const INSTALLED = 'installed';
	public const ACTIVE    = 'active';

	/**
	 * Constructor.
	 *
	 * @param string      $detected `missing|installed|active`.
	 * @param string|null $version  Partner version from its documented version API.
	 */
	private function __construct( public readonly string $detected, public readonly ?string $version ) {
	}

	/**
	 * Partner plugin not present.
	 *
	 * @return self
	 */
	public static function missing(): self {
		return new self( self::MISSING, null );
	}

	/**
	 * Partner plugin installed but not active.
	 *
	 * @return self
	 */
	public static function installed(): self {
		return new self( self::INSTALLED, null );
	}

	/**
	 * Partner plugin active with the given version.
	 *
	 * @param string $version Version from the documented API (constant/function).
	 * @return self
	 */
	public static function active( string $version ): self {
		return new self( self::ACTIVE, '' === $version ? null : substr( $version, 0, 32 ) );
	}

	/**
	 * Connector without partner plugin.
	 *
	 * @return self
	 */
	public static function standalone(): self {
		return new self( self::ACTIVE, null );
	}
}
