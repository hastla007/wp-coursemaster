<?php
/**
 * SET-CC-P1…P6, review round of 30.11.2026 (docs/r1/SET-CC-pruefphase.md):
 * one test per finding that was fixed.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Admin\RetentionPreview;
use CourseCaptain\Admin\SettingsBackup;
use CourseCaptain\Admin\SettingsFields;
use CourseCaptain\Admin\SettingsScreen;
use CourseCaptain\Certificate\CertificatePages;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Settings\Settings;
use CourseCaptain\Settings\SettingsCommand;
use CourseCaptain\Settings\SettingsSchema;
use CourseCaptain\Settings\SettingsTransfer;
use CourseCaptain\Storage\Database;
use CourseCaptain\Tests\Support\A11yDom;

/**
 * Real tables.
 *
 * @group SET-CC
 * @group SET-CC-P
 */
final class SettingsPruefphaseTest extends SchemaTestCase {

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
		foreach ( array_keys( SettingsSchema::TABS ) as $tab ) {
			delete_option( Settings::OPTION_PREFIX . $tab );
			delete_option( Settings::UNDO_PREFIX . $tab );
		}
		RetentionPreview::flush();
	}

	/**
	 * Latest audit row of an action.
	 *
	 * @param string $action Action.
	 * @return array<string, mixed>
	 */
	private static function last_audit( string $action ): array {
		$db = Database::current();
		return (array) $db->row( $db->prepare( 'SELECT * FROM `' . $db->table( 'ccap_audit_log' ) . '` WHERE action = %s ORDER BY id DESC LIMIT 1', $action ) );
	}

	/**
	 * Retention period above its default (with the E-245 reason).
	 *
	 * @return void
	 */
	private static function extend_retention(): void {
		$retention                        = (array) Settings::get( 'privacy.retention' );
		$retention['exam_attempts_years'] = 15;
		Settings::save( Actor::cli(), 'privacy', array( 'retention' => $retention, Settings::RETENTION_REASON_FIELD => 'Fixture: longer retention' ), array( 'retention' ), Settings::rev( 'privacy' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short input.
		RetentionPreview::flush();
	}

	/**
	 * P1-01: resetting a tab shortens retention periods (RC-23, data is
	 * deleted by the next run) – the confirmation page names the risk and no
	 * longer claims that attempts are unaffected; the audit keeps the
	 * confirmed risk; WP-CLI needs `--confirm` like a single reset.
	 *
	 * @group SET-CC-P1
	 */
	public function test_P1_01_tab_reset_shows_and_requires_its_risks(): void {
		self::extend_retention();
		$page = SettingsScreen::html(
			array(
				'tab'         => 'privacy',
				'ccap_result' => 'reset_confirm',
			),
			$this->admin
		);
		self::assertStringContainsString( 'data-ccap-risk="RC-23"', $page );
		self::assertStringContainsString( 'Shorten retention periods?', $page );
		self::assertStringContainsString( 'data deleted by shorter retention periods cannot be restored', $page );
		self::assertStringNotContainsString( 'learning progress, access, groups, attempts and certificates', $page );
		// P5-02: the changed part of the object is listed with its own label, not all 22 values under the first label.
		self::assertMatchesRegularExpression( '#<p>This 1 setting gets its default value again:</p><ul><li>[^<:]+: 15[^<]*→ 10[^<]*</li></ul>#', $page );
		self::assertStringNotContainsString( '4, 10, 180', $page );
		self::assertSame( array(), A11yDom::fragment_problems( $page ) );

		// WP-CLI: without --confirm nothing changes.
		$cli = SettingsCommand::execute( 'reset', array( 'privacy' ), array( 'yes' => '' ), Actor::cli() );
		self::assertSame( 1, $cli['exit'] );
		self::assertStringContainsString( 'ccap_confirmation_required RC-23', $cli['lines'][0] );
		self::assertSame( 15, Settings::get( 'privacy.retention' )['exam_attempts_years'] );

		// Admin screen: the confirmed reset records the risk.
		$out = SettingsScreen::process_reset(
			array(
				'tab'      => 'privacy',
				'confirm'  => '1',
				'_wpnonce' => wp_create_nonce( 'ccap_settings_reset_privacy' ),
			),
			$this->admin
		);
		self::assertSame( 'reset', $out['result'] );
		self::assertSame( 10, Settings::get( 'privacy.retention' )['exam_attempts_years'] );
		$context = json_decode( (string) self::last_audit( 'settings_reset' )['context'], true );
		self::assertSame( array( 'RC-23' ), $context['confirmed_risks'] );

		// WP-CLI with --confirm.
		self::extend_retention();
		$cli = SettingsCommand::execute( 'reset', array( 'privacy' ), array( 'yes' => '', 'confirm' => '' ), Actor::cli() ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short options.
		self::assertSame( 0, $cli['exit'] );
		self::assertSame( 10, Settings::get( 'privacy.retention' )['exam_attempts_years'] );
		$context = json_decode( (string) self::last_audit( 'settings_reset' )['context'], true );
		self::assertSame( array( 'RC-23' ), $context['confirmed_risks'] );
		self::assertSame( 'cli', $context['context'] );

		// A reset without risks keeps the plain page and needs no --confirm.
		Settings::save( Actor::cli(), 'exams', array( 'shuffle_answers' => false ), array( 'shuffle_answers' ), Settings::rev( 'exams' ) );
		$page = SettingsScreen::html(
			array(
				'tab'         => 'exams',
				'ccap_result' => 'reset_confirm',
			),
			$this->admin
		);
		self::assertStringNotContainsString( 'data-ccap-risk', $page );
		self::assertStringContainsString( 'learning progress, access, groups, attempts and certificates', $page );
		self::assertSame( 0, SettingsCommand::execute( 'reset', array( 'exams' ), array( 'yes' => '' ), Actor::cli() )['exit'] );
	}

	/**
	 * P1-02: `settings set <tab.field> '<partial JSON object>'` reset the
	 * sub-keys it did not name to their defaults; now they keep their value.
	 * P5-01 (part): a mistyped sub-key is reported instead of "unchanged".
	 *
	 * @group SET-CC-P1
	 * @group SET-CC-P5
	 */
	public function test_P1_02_cli_partial_object_keeps_other_sub_keys(): void {
		$actor = Actor::cli();
		self::assertSame( 0, SettingsCommand::execute( 'set', array( 'hardening.login_limits.account_ip', '7' ), array(), $actor )['exit'] );
		$out = SettingsCommand::execute( 'set', array( 'hardening.login_limits', '{"ip":4}' ), array(), $actor );
		self::assertSame( 0, $out['exit'] );
		self::assertSame(
			array(
				'ip'         => 4,
				'account_ip' => 7,
				'account'    => 30,
			),
			Settings::get( 'hardening.login_limits' )
		);

		$out = SettingsCommand::execute( 'set', array( 'hardening.login_limits', '{"ip_fails":3}' ), array(), $actor );
		self::assertSame( 1, $out['exit'] );
		self::assertStringContainsString( 'unknown sub-key ip_fails of hardening.login_limits', $out['lines'][0] );
		self::assertSame( 4, Settings::get( 'hardening.login_limits' )['ip'] );

		// Resetting one object field still restores every sub-key.
		self::assertSame( 0, SettingsCommand::execute( 'reset', array( 'hardening.login_limits' ), array(), $actor )['exit'] );
		self::assertSame( 5, Settings::get( 'hardening.login_limits' )['account_ip'] );
	}

	/**
	 * P5-01: WP-CLI names the field and the sub-key that are wrong (it named
	 * the field of the command even when a rule reported another one, and
	 * only "invalid" for objects).
	 *
	 * @group SET-CC-P5
	 */
	public function test_P5_01_cli_error_names_the_wrong_field(): void {
		$actor = Actor::cli();
		$out   = SettingsCommand::execute( 'set', array( 'general.legal_links.terms', 'javascript:alert(1)' ), array(), $actor );
		self::assertSame( 1, $out['exit'] );
		self::assertStringContainsString( 'general.legal_links.terms: url.', $out['lines'][0] );

		$out = SettingsCommand::execute( 'set', array( 'general.legal_links', '{"imprint":"ftp://example.org/x"}' ), array(), $actor );
		self::assertStringContainsString( 'general.legal_links.imprint: url.', $out['lines'][0] );

		$out = SettingsCommand::execute( 'set', array( 'certificates.language', 'fixed' ), array(), $actor );
		self::assertSame( 1, $out['exit'] );
		self::assertStringContainsString( 'certificates.fixed_locale: locale.', $out['lines'][0] );
		self::assertStringContainsString( 'set certificates.fixed_locale first', $out['lines'][0] );
	}

	/**
	 * P3-01: the standalone certificate pages (public verification, holder
	 * list and print view) have no theme footer; they now link the legal
	 * texts like the learning area (hidden when printing). Which links are
	 * required is a legal question for the operator (legal review).
	 *
	 * @group SET-CC-P3
	 */
	public function test_P3_01_certificate_pages_link_the_legal_texts(): void {
		$page = CertificatePages::verification_page( 'no-such-token', 'p3-01-a' );
		self::assertStringNotContainsString( 'Legal information', $page['html'], 'no links set: no footer' );

		Settings::save(
			Actor::cli(),
			'general',
			array(
				'legal_links' => array(
					'imprint'    => 'https://example.org/impressum',
					'terms'      => '',
					'withdrawal' => '',
					'privacy'    => 'https://example.org/datenschutz',
				),
			),
			array( 'legal_links' ),
			Settings::rev( 'general' )
		);
		$page = CertificatePages::verification_page( 'no-such-token', 'p3-01-b' );
		self::assertSame( 404, $page['status'] );
		self::assertMatchesRegularExpression( '#</main><div class="ccap-noprint ccap-page-footer"><footer class="ccap-footer"><nav aria-label="Legal information">#', $page['html'] );
		self::assertStringContainsString( '<a href="https://example.org/impressum">Imprint</a>', $page['html'] );
		self::assertStringContainsString( '<a href="https://example.org/datenschutz">Privacy policy</a>', $page['html'] );
		self::assertStringContainsString( '@media print{.ccap-noprint{display:none}', $page['html'] );

		wp_set_current_user( $this->admin );
		$list = CertificatePages::list_page( Actor::user( $this->admin ) );
		self::assertStringContainsString( 'https://example.org/impressum', $list['html'] );
		$view = CertificatePages::certificate_page( Actor::user( $this->admin ), 'unknown-uid' );
		self::assertStringContainsString( 'https://example.org/impressum', $view['html'] );
	}

	/**
	 * P4-01: the import preview built the risk text without values, so the
	 * RC-23 confirmation for shorter retention periods named nothing that
	 * would be deleted ("the next run deletes: ."). P5-03: a changed object
	 * is listed by its changed sub-keys, not as two full JSON objects.
	 *
	 * @group SET-CC-P4
	 * @group SET-CC-P5
	 */
	public function test_P4_01_import_preview_names_what_a_shorter_period_deletes(): void {
		$file = SettingsTransfer::export( Actor::cli() );
		self::extend_retention();
		wp_set_current_user( $this->admin );
		self::assertSame( 'preview', SettingsBackup::process( array( '_wpnonce' => wp_create_nonce( SettingsBackup::IMPORT ) ), (string) wp_json_encode( $file ), $this->admin ) );
		$html  = SettingsBackup::html( array( 'ccap_result' => 'preview' ), $this->admin );
		$label = SettingsFields::ui( 'privacy', 'retention.exam_attempts_years' )['label'];
		self::assertStringContainsString( 'retention.exam_attempts_years: 15 → 10', $html );
		self::assertStringNotContainsString( '"audit_log_years":4', $html, 'no full object dump' );
		self::assertMatchesRegularExpression( '#the next run deletes: ' . preg_quote( esc_html( $label ), '#' ) . ': [^<]+\.#', $html );
		self::assertStringNotContainsString( 'the next run deletes: .', $html );
		self::assertSame( array(), A11yDom::fragment_problems( $html ) );
	}

	/**
	 * P5-05: the retention preview table (SET-CC-02, four columns) made the
	 * privacy tab scroll sideways at 320 px (browser run settings-a11y.sh:
	 * 68 px); it now scrolls in its own named, focusable region.
	 *
	 * @group SET-CC-P5
	 */
	public function test_P5_05_retention_preview_scrolls_in_its_own_region(): void {
		$html = SettingsScreen::html( array( 'tab' => 'privacy' ), $this->admin );
		self::assertMatchesRegularExpression( '#<div class="ccap-table-scroll" role="region" tabindex="0" aria-label="What the next run would delete[^"]*"><table class="widefat striped ccap-retention-preview">#', $html );
		self::assertSame( array(), A11yDom::fragment_problems( $html ) );
	}
}
