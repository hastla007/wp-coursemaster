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
 * A connector that needs a minimum partner version passes the partner range
 * as the second argument of `active()` (R3-19, E-660, additive in contract
 * 1.x): the registry then reports `active_incompatible/version_too_low`
 * (or `version_too_high`) when the detected version is outside that range
 * and never calls the connector for data exchange (R0-34 INT-003, FIN-044).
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
	 * @param string|null $required Partner version range the connector needs (null: not checked).
	 */
	private function __construct( public readonly string $detected, public readonly ?string $version, public readonly ?string $required = null ) {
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
	 * @param string $version  Version from the documented API (constant/function).
	 * @param string $required Optional partner version range the connector needs, e.g. `>=1.1.0 <2.0` ({@see ContractRange} syntax; since R3-19).
	 * @return self
	 */
	public static function active( string $version, string $required = '' ): self {
		return new self( self::ACTIVE, '' === $version ? null : substr( $version, 0, 32 ), '' === trim( $required ) ? null : substr( trim( $required ), 0, 64 ) );
	}

	/**
	 * Whether the detected partner version is inside the range the connector
	 * needs (always true without a declared range).
	 *
	 * @return bool
	 */
	public function version_supported(): bool {
		return null === $this->required || ( null !== $this->version && ContractRange::satisfies( $this->required, $this->version ) );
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
