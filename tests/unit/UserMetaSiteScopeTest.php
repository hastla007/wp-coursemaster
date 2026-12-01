<?php
/**
 * MS-008 (R0-25 §4, MS-R-05): no fixed Course Captain user-meta key outside
 * the declared exception list.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Unit;

use CourseCaptain\Kernel\UninstallManifest;
use CourseCaptain\Tests\Support\StorageKeyScanner;

/**
 * Static check of `src/`, `course-captain.php` and `uninstall.php`.
 *
 * @group MS-008
 * @group R1-02
 */
final class UserMetaSiteScopeTest extends TestCase {

	/**
	 * Call of a user-meta function; group 1 is the key argument.
	 */
	private const PATTERN = '/\b(?:get|update|add|delete)_user_meta\(\s*[^,()]+(?:\([^()]*\))?[^,()]*,\s*([^,)]+)/';

	/**
	 * Fixed user-meta keys allowed by MS-R-05: only the WordPress profile
	 * language `locale` (network-wide core key). Since E-369 there are no
	 * Course Captain exceptions: the former network meta `ccap_notice_state`
	 * and `ccap_certificate_name_public` are per-site user options; the
	 * legacy keys are only listed for the uninstall (`UninstallManifest::USER_META`)
	 * and moved by a backfill, never used with the user-meta API.
	 *
	 * @return list<string>
	 */
	private static function allowed(): array {
		return array( 'locale' );
	}

	/**
	 * MS-008: every `get|update|add|delete_user_meta()` call in the plugin
	 * names a literal key or a class constant of the same file, and the key
	 * is on the exception list; dynamic keys are reported, too.
	 *
	 * @group MS-008
	 */
	public function test_MS_008_no_fixed_user_meta_outside_exceptions(): void {
		$root       = self::root();
		$violations = array();
		$seen       = array();
		foreach ( StorageKeyScanner::php_files( array( $root . '/course-captain.php', $root . '/uninstall.php', $root . '/src' ) ) as $file ) {
			$code = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Source scan.
			preg_match_all( self::PATTERN, $code, $calls );
			foreach ( $calls[1] as $argument ) {
				$key = self::resolve( trim( $argument ), $code );
				if ( null === $key ) {
					$violations[] = substr( $file, strlen( $root ) + 1 ) . ': dynamic user-meta key ' . trim( $argument );
					continue;
				}
				$seen[ $key ] = true;
				if ( ! in_array( $key, self::allowed(), true ) ) {
					$violations[] = substr( $file, strlen( $root ) + 1 ) . ': user meta ' . $key . ' (use update_user_option, MS-R-05)';
				}
			}
		}
		self::assertSame( array(), $violations );
		foreach ( array_keys( $seen ) as $key ) {
			self::assertContains( $key, self::allowed() );
		}
	}

	/**
	 * E-369: notice state and public holder name are per-site user options
	 * (uninstalled per site), no longer allowed as fixed user meta.
	 *
	 * @group MS-008
	 * @group E-369
	 */
	public function test_E_369_former_network_meta_is_site_scoped(): void {
		foreach ( array( 'ccap_notice_state', 'ccap_certificate_name_public' ) as $legacy ) {
			self::assertNotContains( $legacy, self::allowed() );
			self::assertContains( $legacy, UninstallManifest::user_meta(), 'legacy key still removed on uninstall' );
		}
		self::assertContains( 'course_captain_notice_state', UninstallManifest::user_options() );
		self::assertContains( 'course_captain_certificate_name_public', UninstallManifest::user_options() );
		$root = self::root();
		foreach ( array( '/src/Admin/Notices.php', '/src/Certificate/CertificateService.php' ) as $file ) {
			$code = (string) file_get_contents( $root . $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Source scan.
			self::assertDoesNotMatchRegularExpression( '/\\b(?:get|update|add|delete)_user_meta\\(/', $code, $file );
			self::assertMatchesRegularExpression( '/\\b(?:get|update)_user_option\\(/', $code, $file );
		}
	}

	/**
	 * The scanner flags a fixed key that is not on the list (negative check).
	 *
	 * @group MS-008
	 */
	public function test_MS_008_resolver(): void {
		$code = "<?php class X { public const META = 'ccap_x'; }";
		self::assertSame( 'ccap_learning_mode', self::resolve( "'ccap_learning_mode'", $code ) );
		self::assertSame( 'ccap_x', self::resolve( 'self::META', $code ) );
		self::assertNull( self::resolve( '$key', $code ) );
		self::assertNotContains( 'ccap_learning_mode', self::allowed() );
		// The call pattern finds a fixed key (scanner works without plugin hits).
		preg_match_all( self::PATTERN, "update_user_meta( \$user_id, 'ccap_notice_state', \$state );", $calls );
		self::assertSame( array( "'ccap_notice_state'" ), array_map( 'trim', $calls[1] ) );
	}

	/**
	 * Key of a call argument: literal string or `self::`/`static::` constant
	 * defined in the same file; null when dynamic.
	 *
	 * @param string $argument Argument source.
	 * @param string $code     File source.
	 * @return string|null
	 */
	private static function resolve( string $argument, string $code ): ?string {
		if ( 1 === preg_match( '/^([\'"])([^\'"]+)\1$/', $argument, $m ) ) {
			return $m[2];
		}
		if ( 1 === preg_match( '/^(?:self|static)::([A-Z0-9_]+)$/', $argument, $m )
			&& 1 === preg_match( '/const\s+' . $m[1] . '\s*=\s*([\'"])([^\'"]+)\1/', $code, $c ) ) {
			return $c[2];
		}
		return null;
	}
}
