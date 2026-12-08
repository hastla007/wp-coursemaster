<?php
/**
 * J-15 (NR1-01, E-880…E-882): the suggested privacy policy text shows every
 * period with the configured `privacy.retention` value of its own sub-key,
 * describes external videos per `privacy.external_media_mode` and has
 * sections on invitation addresses and groups only while groups are relevant.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Privacy\PrivacyService;
use CourseCaptain\Privacy\RetentionPolicy;
use CourseCaptain\Settings\Settings;
use CourseCaptain\Settings\SettingsSchema;
use CourseCaptain\Storage\Database;

/**
 * Real tables and options.
 *
 * @group J-15
 * @group SET-CC-02
 */
final class PrivacyPolicyTextTest extends SchemaTestCase {

	/**
	 * Fixture: register defaults.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		foreach ( array_keys( SettingsSchema::TABS ) as $tab ) {
			delete_option( Settings::OPTION_PREFIX . $tab );
			delete_option( Settings::UNDO_PREFIX . $tab );
		}
		delete_option( Settings::VERSION_OPTION );
		$db = Database::current();
		$db->execute( 'DELETE FROM `' . $db->table( 'ccap_group' ) . '`' );
	}

	/**
	 * Remove filters.
	 */
	public function tear_down(): void {
		remove_all_filters( RetentionPolicy::FILTER );
		parent::tear_down();
	}

	/**
	 * Save retention sub-keys as `system:cli`.
	 *
	 * @param array<string, mixed> $values Sub-keys.
	 * @return void
	 */
	private static function set_retention( array $values ): void {
		$retention = array_merge( (array) Settings::get( 'privacy.retention' ), $values );
		Settings::save( Actor::cli(), 'privacy', array( 'retention' => $retention, Settings::RETENTION_REASON_FIELD => 'Test fixture' ), array( 'retention' ), Settings::rev( 'privacy' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short input.
	}

	/**
	 * Groups on for the site.
	 *
	 * @return void
	 */
	private static function groups_on(): void {
		Settings::save( Actor::cli(), 'enrollment', array( 'groups_enabled' => true ), array( 'groups_enabled' ), Settings::rev( 'enrollment' ) );
	}

	/**
	 * Every shown period follows its own sub-key: change one setting at a
	 * time and find the value in the sentence of that period (the former text
	 * showed the certificate period for exam attempts and ended access).
	 */
	public function test_every_period_follows_its_setting(): void {
		self::groups_on();
		$cases = array(
			'raw_answers_years_after_course_end' => array( 4, array( 'Learning answers are kept for 4 years after the end of a course', 'Submissions and their files are kept for 4 years after the end of a course' ) ),
			'exam_attempts_years'                => array( 7, array( 'exam attempts for 7 years,' ) ),
			'certificates_years'                 => array( 13, array( 'certificates for 13 years,' ) ),
			'ended_grants_years'                 => array( 9, array( 'ended access records for 9 years,' ) ),
			'audit_log_years'                    => array( 6, array( 'the audit log for 6 years and' ) ),
			'notification_log_days'              => array( 45, array( 'the notification log for 45 days.' ) ),
			'invite_email_days_after_expiry'     => array( 21, array( 'and 21 days after an invitation that was not accepted has expired' ) ),
			'removed_seats_days'                 => array( 400, array( 'Freed places are kept for 400 days,' ) ),
			'closed_groups_years'                => array( 5, array( 'ended groups for 5 years.' ) ),
		);
		foreach ( $cases as $key => $case ) {
			$before = PrivacyService::policy_html();
			foreach ( $case[1] as $phrase ) {
				self::assertStringNotContainsString( $phrase, $before, $key );
			}
			self::set_retention( array( $key => $case[0] ) );
			$after = PrivacyService::policy_html();
			foreach ( $case[1] as $phrase ) {
				self::assertStringContainsString( $phrase, $after, $key );
			}
		}
		// All changed values together: no period borrows another one.
		$text = PrivacyService::policy_html();
		self::assertStringContainsString( 'exam attempts for 7 years, certificates for 13 years, ended access records for 9 years, the audit log for 6 years and the notification log for 45 days.', $text );
		self::assertSame( 0, preg_match_all( '/<a\s|https?:\/\//i', $text ) );
	}

	/**
	 * Defaults (exam attempts, certificates, ended access 10 years each) and
	 * singular forms; the filter `course_captain_retention_days` wins here too.
	 */
	public function test_defaults_singular_and_filter(): void {
		$text = PrivacyService::policy_html();
		self::assertStringContainsString( 'Learning answers are kept for 2 years after the end of a course, exam attempts for 10 years, certificates for 10 years, ended access records for 10 years, the audit log for 4 years and the notification log for 90 days. An exam attempt on which a certificate is based is kept as long as the certificate.', $text );
		self::set_retention(
			array(
				'raw_answers_years_after_course_end' => 1,
				'exam_attempts_years'                => 1,
				'ended_grants_years'                 => 1,
			)
		);
		$text = PrivacyService::policy_html();
		self::assertStringContainsString( 'Learning answers are kept for 1 year after the end of a course, exam attempts for 1 year, certificates for 10 years, ended access records for 1 year,', $text );
		add_filter( RetentionPolicy::FILTER, static fn( $value, string $key ) => 'certificates_years' === $key ? 20 : $value, 10, 2 );
		self::assertStringContainsString( 'certificates for 20 years,', PrivacyService::policy_html() );
	}

	/**
	 * External videos: one section in every mode, its content follows the mode.
	 */
	public function test_external_video_section_follows_mode(): void {
		$text = PrivacyService::policy_html();
		self::assertStringContainsString( 'Such a video is loaded as soon as the lesson is opened', $text );
		self::assertStringContainsString( 'without prior consent', $text );

		Settings::save( Actor::cli(), 'privacy', array( 'external_media_mode' => 'click_to_load' ), array( 'external_media_mode' ), Settings::rev( 'privacy' ) );
		$text = PrivacyService::policy_html();
		self::assertStringContainsString( 'loaded only after the learner clicks on it or has agreed in the consent tool', $text );
		self::assertStringNotContainsString( 'as soon as the lesson is opened', $text );

		Settings::save( Actor::cli(), 'privacy', array( 'external_media_mode' => 'link_only' ), array( 'external_media_mode' ), Settings::rev( 'privacy' ) );
		$text = PrivacyService::policy_html();
		self::assertStringContainsString( 'They are shown only as links', $text );
		self::assertStringNotContainsString( 'privacy-enhanced mode', $text );
		self::assertSame( 1, substr_count( $text, 'YouTube or Vimeo' ) );
	}

	/**
	 * Invitation addresses and groups only appear while groups are relevant:
	 * switched on for the site, or an existing group (course override, purchase).
	 */
	public function test_group_sections_only_when_relevant(): void {
		$text = PrivacyService::policy_html();
		self::assertStringNotContainsString( 'invited to a group by email address', $text );
		self::assertStringNotContainsString( 'A group has an owner', $text );

		self::groups_on();
		$text = PrivacyService::policy_html();
		self::assertStringContainsString( 'invited to a group by email address', $text );
		self::assertStringContainsString( 'The address is deleted when the invitation is accepted or withdrawn, and 30 days after', $text );
		self::assertStringContainsString( 'A group has an owner who manages its places', $text );
		self::assertStringContainsString( 'never their learning progress or results', $text );
		self::assertStringContainsString( 'Freed places are kept for 365 days, ended groups for 3 years.', $text );

		Settings::save( Actor::cli(), 'enrollment', array( 'groups_enabled' => false ), array( 'groups_enabled' ), Settings::rev( 'enrollment' ) );
		self::assertStringNotContainsString( 'A group has an owner', PrivacyService::policy_html() );

		Database::current()->insert(
			'ccap_group',
			array(
				'uid'        => wp_generate_uuid4(),
				'name'       => 'G',
				'status'     => 'active',
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
				'updated_at' => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		$text = PrivacyService::policy_html();
		self::assertStringContainsString( 'invited to a group by email address', $text );
		self::assertStringContainsString( 'A group has an owner', $text );
	}

	/**
	 * PB-RV2-02/03 (R0-31 §4, PRIV-018, E-242): the text names the own cookies
	 * and the exam buffer in the local storage; `ccap_device` only while the
	 * known-device cookie is actually issued, with its configured lifetime.
	 *
	 * @group PB-RV2-02
	 * @group PB-RV2-03
	 */
	public function test_PB_RV2_02_cookies_and_local_storage(): void {
		$text = PrivacyService::policy_html();
		self::assertStringContainsString( 'ccap_exam_purge', $text );
		self::assertStringContainsString( 'local storage', $text );
		self::assertStringNotContainsString( 'ccap_device', $text, 'hardening not confirmed: no device cookie' );

		$admin  = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$values = array_fill_keys( \CourseCaptain\Security\Hardening::FEATURES, 'auto' ) + array( 'known_device_days' => 30 );
		Settings::save( Actor::user( $admin ), 'hardening', $values, array_keys( $values ), Settings::rev( 'hardening' ) );
		self::assertSame( 'active', \CourseCaptain\Security\Hardening::states()['login_limit'] );
		self::assertStringContainsString( '“ccap_device” for 30 days', PrivacyService::policy_html() );

		$values = array( 'known_device' => false );
		Settings::save( Actor::user( $admin ), 'hardening', $values, array_keys( $values ), Settings::rev( 'hardening' ) );
		self::assertStringNotContainsString( 'ccap_device', PrivacyService::policy_html() );
	}
}
