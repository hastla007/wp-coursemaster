<?php
/**
 * PB-RV2-17: transfer rate limits count in `ccap_rate_limit` and fail closed
 * with `503 ccap_temporarily_unavailable` (`reason: limiter_unavailable`).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Course\CourseException;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Notification\MailTemplates;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Settings\SettingsTransfer;
use CourseCaptain\Storage\Database;

/**
 * Mail text transfer and settings import.
 *
 * @group PB-RV2-17
 */
final class RateLimitFailClosedTest extends SchemaTestCase {

	/**
	 * Admin.
	 *
	 * @var int
	 */
	private int $admin;

	/**
	 * Fixture.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		$this->admin = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin );
	}

	/**
	 * Run a call and return the error.
	 *
	 * @param callable $call Call.
	 * @return CourseException
	 */
	private static function error_of( callable $call ): CourseException {
		try {
			$call();
		} catch ( CourseException $e ) {
			return $e;
		}
		self::fail( 'expected a CourseException' );
	}

	/**
	 * Run a call while every query on `ccap_rate_limit` fails.
	 *
	 * @param callable $call Call.
	 * @return CourseException
	 */
	private static function with_broken_store( callable $call ): CourseException {
		$break = static fn( string $sql ): string => str_contains( $sql, 'ccap_rate_limit' ) ? 'SELECT * FROM ccap_missing_table_x' : $sql;
		add_filter( 'query', $break );
		$GLOBALS['wpdb']->suppress_errors( true );
		try {
			return self::error_of( $call );
		} finally {
			$GLOBALS['wpdb']->suppress_errors( false );
			remove_filter( 'query', $break );
		}
	}

	/**
	 * PB-RV2-17: the counters live in the table (bucket hash), not in transients;
	 * the eleventh transfer in an hour is `429 ccap_rate_limited` with the bucket.
	 */
	public function test_PB_RV2_17_counters_in_table(): void {
		$actor = Actor::user( $this->admin );
		for ( $i = 0; $i < MailTemplates::TRANSFER_PER_HOUR; $i++ ) {
			MailTemplates::export( $actor );
		}
		$e = self::error_of( static fn() => MailTemplates::export( $actor ) );
		self::assertSame( array( 'ccap_rate_limited', 429, MailTemplates::RATE_BUCKET ), array( $e->error_code, $e->status, $e->data['bucket'] ?? null ) );
		self::assertFalse( get_transient( MailTemplates::RATE_PREFIX . $this->admin ), 'no transient counter' );
		$db = Database::current();
		self::assertSame( '1', (string) $db->scalar( $db->prepare( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_rate_limit' ) . '` WHERE bucket_hash = %s', hash( 'sha256', MailTemplates::RATE_BUCKET . ':' . $this->admin ) ) ) );
	}

	/**
	 * PB-RV2-17 (E-46, troubleshooting §Ratenbegrenzung): a broken counter store
	 * blocks mail text exports/imports and settings imports with
	 * `503 ccap_temporarily_unavailable`, `reason: limiter_unavailable`.
	 */
	public function test_PB_RV2_17_broken_store_fails_closed(): void {
		$actor = Actor::user( $this->admin );
		$data  = SettingsTransfer::parse( (string) wp_json_encode( SettingsTransfer::export( $actor ) ) );
		$mails = MailTemplates::parse( (string) wp_json_encode( MailTemplates::export( $actor ) ) );
		$calls = array(
			'mail export'     => static fn() => MailTemplates::export( $actor ),
			'mail import'     => static fn() => MailTemplates::import( $actor, $mails ),
			'settings import' => static fn() => SettingsTransfer::import( $actor, $data, array( 'apply' => true ) ),
		);
		foreach ( $calls as $label => $call ) {
			$e = self::with_broken_store( $call );
			self::assertSame( array( 'ccap_temporarily_unavailable', 503, 'limiter_unavailable' ), array( $e->error_code, $e->status, $e->data['reason'] ?? null ), $label );
			self::assertSame( 30, $e->data['retry_after'] ?? null, $label );
		}
	}
}
