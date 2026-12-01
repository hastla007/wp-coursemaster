<?php
/**
 * R3-14 (Free-core part): connector settings and partner diagnosis hosted
 * by the core – visible only with a registered connector (R0-04 K-11,
 * R0-27 SET-127), validated, rights- and nonce-checked, audited without
 * values, secrets only from constants (E-87), errors isolated.
 * Test catalogue CST-001…CST-010, documented in docs/r3/R3-14-nachweis.md.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Connector\ConnectorRegistry;
use CourseCaptain\Connector\ConnectorSettings;
use CourseCaptain\Contract\Api;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Kernel\UninstallManifest;
use CourseCaptain\Ops\AuditView;
use CourseCaptain\Ops\ConnectorScreen;
use CourseCaptain\Ops\Diagnostics;
use CourseCaptain\Ops\OpsScreen;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Storage\Database;
use CourseCaptain\Tests\Support\FakeConfigurableConnector;
use CourseCaptain\Tests\Support\FakeConnector;

/**
 * Real options and audit table; the partner is a test double.
 *
 * @group R3-14
 * @group connectors
 */
final class ConnectorSettingsTest extends SchemaTestCase {

	private const ID     = 'fake-partner';
	private const CANARY = 'secret-canary';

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
		ConnectorRegistry::reset();
		delete_option( ConnectorSettings::OPTION );
		$this->admin = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		PolicyService::flush();
	}

	/**
	 * Clean up.
	 */
	public function tear_down(): void {
		ConnectorRegistry::reset();
		remove_all_actions( 'course_captain_connector_settings_changed' );
		delete_option( ConnectorSettings::OPTION );
		parent::tear_down();
	}

	/**
	 * A field set as a partner connector would declare it.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function fields(): array {
		return array(
			'sync_mode'   => array(
				'type'    => 'enum',
				'default' => 'auto',
				'values'  => array( 'auto', 'manual' ),
				'labels'  => array(
					'auto'   => 'Automatic',
					'manual' => 'Manual',
				),
				'label'   => 'Sync mode',
			),
			'enabled_log' => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => 'Write a partner log',
			),
			'batch_size'  => array(
				'type'        => 'int',
				'default'     => 50,
				'min'         => 1,
				'max'         => 200,
				'label'       => 'Batch size',
				'description' => 'Objects per reconcile run.',
			),
			'notify'      => array(
				'type'    => 'email',
				'default' => '',
				'label'   => 'Notification address',
			),
			'api_secret'  => array(
				'type'    => 'string',
				'default' => '',
				'secret'  => true,
				'label'   => 'API secret',
			),
		);
	}

	/**
	 * Register a connector (optionally as a fresh request).
	 *
	 * @param object $connector Connector.
	 * @return void
	 */
	private static function register( object $connector ): void {
		ConnectorRegistry::reset();
		self::assertNotInstanceOf( \WP_Error::class, ConnectorRegistry::instance()->register( $connector ) );
	}

	/**
	 * Detail page as the given user.
	 *
	 * @param int    $user User.
	 * @param string $id   Connector.
	 * @return string
	 */
	private static function page( int $user, string $id = self::ID ): string {
		wp_set_current_user( $user );
		return OpsScreen::html(
			array(
				'area'      => 'integrations',
				'connector' => $id,
			)
		);
	}

	/**
	 * Settings POST.
	 *
	 * @param array<string, mixed> $settings Values.
	 * @param string               $id       Connector.
	 * @return array<string, mixed>
	 */
	private function post( array $settings, string $id = self::ID ): array {
		wp_set_current_user( $this->admin );
		return array(
			'op'        => 'integration_settings',
			'connector' => $id,
			'settings'  => $settings,
			'_wpnonce'  => wp_create_nonce( ConnectorScreen::nonce_action( 'integration_settings', $id ) ),
		);
	}

	/**
	 * Audit rows of an action.
	 *
	 * @param string $action Action.
	 * @return list<array<string, mixed>>
	 */
	private static function audits( string $action ): array {
		$db = Database::current();
		return $db->rows( $db->prepare( 'SELECT * FROM `' . $db->table( 'ccap_audit_log' ) . '` WHERE action = %s ORDER BY id', $action ) );
	}

	/**
	 * CST-001 (SET-127, K-11): without a connector – or with one that does
	 * not declare settings – nothing is shown or accepted; stored values of
	 * a missing connector stay untouched.
	 *
	 * @group CST-001
	 */
	public function test_CST_001_hidden_without_connector(): void {
		update_option( ConnectorSettings::OPTION, array( self::ID => array( 'sync_mode' => 'manual' ) ), false );
		self::assertSame( array(), ConnectorSettings::fields( self::ID ) );
		self::assertSame( array(), ConnectorSettings::values( self::ID ) );
		self::assertSame( array(), ConnectorSettings::checks( self::ID ) );
		self::assertSame( 'ccap_not_found', OpsScreen::process( $this->post( array( 'sync_mode' => 'auto' ) ), $this->admin )['result'] );
		self::assertSame( array( 'sync_mode' => 'manual' ), ConnectorSettings::stored( self::ID ), 'kept while the connector is missing' );

		self::register( new FakeConnector() );
		$html = self::page( $this->admin, 'fake-shop' );
		self::assertStringNotContainsString( 'Connector settings', $html );
		self::assertStringNotContainsString( 'Partner diagnosis', $html );
		self::assertStringNotContainsString( 'integration_settings', $html );
		self::assertSame( 'ccap_not_found', OpsScreen::process( $this->post( array(), 'fake-shop' ), $this->admin )['result'] );
		self::assertFalse( get_option( ConnectorSettings::OPTION . '_unexpected', false ) );
	}

	/**
	 * CST-002: a configurable connector gets its form with labelled fields,
	 * nonce per connector, stored values and defaults; the secret is never
	 * printed and only reported as set / not set.
	 *
	 * @group CST-002
	 */
	public function test_CST_002_form_rendered_while_registered(): void {
		self::register( new FakeConfigurableConnector( self::ID, self::fields() ) );
		$html = self::page( $this->admin );
		self::assertStringContainsString( 'Connector settings', $html );
		self::assertStringContainsString( 'name="op" value="integration_settings"', $html );
		self::assertStringContainsString( wp_create_nonce( ConnectorScreen::nonce_action( 'integration_settings', self::ID ) ), $html );
		self::assertStringContainsString( '<label for="ccap-connector-settings-fake-partner-batch-size">Batch size</label>', $html );
		self::assertStringContainsString( 'aria-describedby="ccap-connector-settings-fake-partner-batch-size-desc"', $html );
		self::assertStringContainsString( 'value="50"', $html );
		self::assertStringContainsString( '<option value="auto" selected=\'selected\'>Automatic</option>', $html );
		self::assertStringContainsString( 'COURSE_CAPTAIN_FAKE_PARTNER_API_SECRET', $html );
		self::assertStringContainsString( 'not set', $html );
		self::assertStringNotContainsString( 'name="settings[api_secret]"', $html, 'no input for a secret' );
		self::assertSame(
			array(
				'sync_mode'   => 'auto',
				'enabled_log' => false,
				'batch_size'  => 50,
				'notify'      => '',
				'api_secret'  => '',
			),
			ConnectorSettings::values( self::ID )
		);
		self::assertTrue( ( new Api() )->supports( ConnectorSettings::FEATURE ) );
		self::assertTrue( ( new Api() )->supports( ConnectorSettings::FEATURE_DX ) );
	}

	/**
	 * CST-003: saving valid values stores them (not autoloaded), audits the
	 * changed keys without values, fires the change action; the same values
	 * again are `unchanged`.
	 *
	 * @group CST-003
	 */
	public function test_CST_003_save_audit_unchanged(): void {
		self::register( new FakeConfigurableConnector( self::ID, self::fields() ) );
		$seen = array();
		add_action(
			'course_captain_connector_settings_changed',
			static function ( string $id, array $changed ) use ( &$seen ): void {
				$seen[] = array( $id, $changed );
			},
			10,
			2
		);
		$values = array(
			'sync_mode'   => 'manual',
			'enabled_log' => '1',
			'batch_size'  => '120',
			'notify'      => 'ops@example.org',
			'api_secret'  => self::CANARY,
		);
		$out    = OpsScreen::process( $this->post( $values ), $this->admin );
		self::assertSame( array( 'integration_settings_saved', 4 ), array( $out['result'], $out['count'] ) );
		self::assertSame(
			array(
				'sync_mode'   => 'manual',
				'enabled_log' => true,
				'batch_size'  => 120,
				'notify'      => 'ops@example.org',
				'api_secret'  => '',
			),
			ConnectorSettings::values( self::ID )
		);
		self::assertArrayNotHasKey( 'api_secret', ConnectorSettings::stored( self::ID ), 'secrets are never stored' );
		$autoload = (string) $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( "SELECT autoload FROM {$GLOBALS['wpdb']->options} WHERE option_name = %s", ConnectorSettings::OPTION ) );
		self::assertContains( $autoload, array( 'no', 'off' ), 'not autoloaded' );
		$audit = self::audits( 'integration.settings_changed' );
		self::assertCount( 1, $audit );
		self::assertSame( array( 'sync_mode', 'enabled_log', 'batch_size', 'notify' ), json_decode( (string) $audit[0]['context'], true )['keys'] );
		self::assertStringNotContainsString( 'ops@example.org', (string) $audit[0]['context'] );
		self::assertSame( array( array( self::ID, array( 'sync_mode', 'enabled_log', 'batch_size', 'notify' ) ) ), $seen );

		self::assertSame( 'unchanged', OpsScreen::process( $this->post( $values ), $this->admin )['result'] );
		self::assertCount( 1, self::audits( 'integration.settings_changed' ) );
		$html = self::page( $this->admin );
		self::assertStringContainsString( 'value="120"', $html );
		self::assertStringNotContainsString( self::CANARY, $html );
		self::assertArrayHasKey( 'integration.settings_changed', AuditView::registry() );
	}

	/**
	 * CST-004: one invalid field rejects the whole save; nothing is stored,
	 * nothing audited.
	 *
	 * @group CST-004
	 */
	public function test_CST_004_invalid_values_rejected(): void {
		self::register( new FakeConfigurableConnector( self::ID, self::fields() ) );
		foreach (
			array(
				array( 'batch_size' => '500' ),
				array( 'batch_size' => '1; DROP TABLE' ),
				array( 'sync_mode' => 'sometimes' ),
				array( 'notify' => 'not-an-address' ),
			) as $bad
		) {
			self::assertSame( 'ccap_invalid_param', OpsScreen::process( $this->post( $bad + array( 'sync_mode' => 'manual' ) ), $this->admin )['result'], (string) wp_json_encode( $bad ) );
		}
		try {
			ConnectorSettings::save( Actor::user( $this->admin ), self::ID, array( 'batch_size' => '0' ) );
			self::fail( 'expected ccap_invalid_param' );
		} catch ( CourseException $e ) {
			self::assertSame( array( 'ccap_invalid_param', array( 'batch_size' ) ), array( $e->error_code, $e->data['fields'] ) );
		}
		self::assertSame( array(), ConnectorSettings::stored( self::ID ) );
		self::assertSame( array(), self::audits( 'integration.settings_changed' ) );
	}

	/**
	 * CST-005 (rights): only #20 writes; #22 reads the values without a
	 * form; nonce bound to connector and action; connector actors never.
	 *
	 * @group CST-005
	 */
	public function test_CST_005_rights_and_nonces(): void {
		self::register( new FakeConfigurableConnector( self::ID, self::fields() ) );
		ConnectorRegistry::instance()->register( new FakeConfigurableConnector( 'other-partner', self::fields() ) );
		$support = (int) self::factory()->user->create( array( 'role' => 'ccap_support' ) );
		$learner = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$post    = $this->post( array( 'sync_mode' => 'manual' ) );
		foreach ( array( $support, $learner ) as $user ) {
			wp_set_current_user( $user );
			$post['_wpnonce'] = wp_create_nonce( ConnectorScreen::nonce_action( 'integration_settings', self::ID ) );
			self::assertSame( 'ccap_forbidden', OpsScreen::process( $post, $user )['result'] );
		}
		wp_set_current_user( $this->admin );
		$post['_wpnonce'] = wp_create_nonce( ConnectorScreen::nonce_action( 'integration_settings', 'other-partner' ) );
		self::assertSame( 'ccap_invalid_nonce', OpsScreen::process( $post, $this->admin )['result'], 'nonce bound to the connector' );
		$post['_wpnonce'] = wp_create_nonce( ConnectorScreen::nonce_action( 'integration_pause', self::ID ) );
		self::assertSame( 'ccap_invalid_nonce', OpsScreen::process( $post, $this->admin )['result'], 'nonce bound to the action' );
		try {
			ConnectorSettings::save( Actor::connector( self::ID ), self::ID, array( 'sync_mode' => 'manual' ) );
			self::fail( 'connector actors must not change operator settings' );
		} catch ( CourseException $e ) {
			self::assertSame( 'ccap_forbidden', $e->error_code );
		}
		self::assertSame( array(), ConnectorSettings::stored( self::ID ) );

		$html = self::page( $support );
		self::assertStringContainsString( 'Connector settings', $html );
		self::assertStringContainsString( 'Automatic', $html );
		self::assertStringNotContainsString( 'integration_settings', $html, '#22 reads only' );
		self::assertSame( 'updated', ConnectorSettings::save( Actor::cli(), self::ID, array( 'sync_mode' => 'manual' ) )['code'], 'CLI passes' );
	}

	/**
	 * CST-006: unregistering the connector hides the form and keeps the
	 * values; registering again shows them; a field the new version no
	 * longer declares stays stored.
	 *
	 * @group CST-006
	 */
	public function test_CST_006_values_survive_missing_connector(): void {
		self::register( new FakeConfigurableConnector( self::ID, self::fields() ) );
		ConnectorSettings::save(
			Actor::cli(),
			self::ID,
			array(
				'sync_mode'  => 'manual',
				'batch_size' => '7',
			)
		);
		ConnectorRegistry::reset();
		self::assertStringContainsString( 'The connector was not found.', self::page( $this->admin ) );
		self::assertSame( 'manual', ConnectorSettings::stored( self::ID )['sync_mode'] );

		$fields = self::fields();
		unset( $fields['batch_size'] );
		self::register( new FakeConfigurableConnector( self::ID, $fields ) );
		self::assertSame( 'manual', ConnectorSettings::values( self::ID )['sync_mode'] );
		self::assertArrayNotHasKey( 'batch_size', ConnectorSettings::values( self::ID ) );
		ConnectorSettings::save( Actor::cli(), self::ID, array( 'sync_mode' => 'auto' ) );
		self::assertSame( 7, ConnectorSettings::stored( self::ID )['batch_size'], 'undeclared key kept' );
		self::assertContains( ConnectorSettings::OPTION, UninstallManifest::OPTIONS );
	}

	/**
	 * CST-007: invalid definitions are dropped and named; objects, closures,
	 * unknown types, bad keys, invalid defaults and non-string secrets never
	 * reach the form; an exception in `settings_fields()` is isolated.
	 *
	 * @group CST-007
	 */
	public function test_CST_007_invalid_definitions_and_isolation(): void {
		$fields    = self::fields() + array(
			'Bad-Key'   => array(
				'type'    => 'bool',
				'default' => false,
				'label'   => 'Bad key',
			),
			'closure'   => array(
				'type'     => 'string',
				'default'  => '',
				'label'    => 'Closure',
				'sanitize' => static fn( $v ) => $v,
			),
			'unknown'   => array(
				'type'    => 'object',
				'default' => array(),
				'label'   => 'Object',
			),
			'bad_def'   => array(
				'type'    => 'int',
				'default' => 999,
				'max'     => 10,
				'label'   => 'Bad default',
			),
			'no_label'  => array(
				'type'    => 'bool',
				'default' => true,
			),
			'secret_nr' => array(
				'type'    => 'int',
				'default' => 0,
				'secret'  => true,
				'label'   => 'Numeric secret',
			),
			'html'      => array(
				'type'    => 'string',
				'default' => '',
				'label'   => '<script>alert(1)</script>Shop <b>name</b>',
			),
		);
		$connector = new FakeConfigurableConnector( self::ID, $fields );
		self::register( $connector );
		$info = ConnectorSettings::inspect( self::ID );
		self::assertSame( array( 'sync_mode', 'enabled_log', 'batch_size', 'notify', 'api_secret', 'html' ), array_keys( $info['fields'] ) );
		self::assertSame( array( 'bad-key', 'closure', 'unknown', 'bad_def', 'no_label', 'secret_nr' ), $info['dropped'] );
		$html = self::page( $this->admin );
		self::assertStringContainsString( 'Course Captain cannot show: bad-key, closure', $html );
		self::assertStringNotContainsString( '<script>alert(1)</script>', $html );
		self::assertStringContainsString( 'Shop name', $html );

		$connector->throws = array( 'settings_fields' );
		self::assertSame( array(), ConnectorSettings::fields( self::ID ) );
		$html = self::page( $this->admin );
		self::assertStringContainsString( 'Connector fake-partner', str_replace( 'Fake partner (fake-partner)', 'fake-partner', $html ) );
		self::assertStringNotContainsString( self::CANARY, $html );
	}

	/**
	 * CST-008 (secret, E-87): read from the constant only, reported as set,
	 * never printed, never in the diagnostics package.
	 *
	 * @group CST-008
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_CST_008_secret_from_constant(): void {
		define( 'COURSE_CAPTAIN_FAKE_PARTNER_API_SECRET', self::CANARY . '-value' );
		self::register( new FakeConfigurableConnector( self::ID, self::fields() ) );
		self::assertSame( self::CANARY . '-value', ConnectorSettings::values( self::ID )['api_secret'] );
		$html = self::page( $this->admin );
		self::assertStringContainsString( 'set in wp-config.php', $html );
		self::assertStringNotContainsString( self::CANARY, $html );
		$package = (string) wp_json_encode( Diagnostics::current()->build( Actor::user( $this->admin ) ) );
		self::assertStringNotContainsString( self::CANARY, $package );
		self::assertStringContainsString( '"settings_keys":["sync_mode","enabled_log","batch_size","notify","api_secret"]', $package );
	}

	/**
	 * CST-009 (partner diagnosis): normalized checks (closed status list,
	 * plain text, limits), shown only while registered; diagnostics package
	 * with ID and status only; a failing `diagnostics()` becomes one critical
	 * line without its message.
	 *
	 * @group CST-009
	 */
	public function test_CST_009_partner_diagnosis(): void {
		$checks = array(
			array(
				'id'     => 'order_storage',
				'status' => 'good',
				'label'  => 'Order storage compatible',
				'detail' => 'High-performance order storage <em>on</em>',
			),
			array(
				'id'     => 'orphan_mappings',
				'status' => 'recommended',
				'label'  => 'Two products point to deleted courses',
				'detail' => 'person@example.org',
			),
			array(
				'id'     => 'bad status',
				'status' => 'good',
				'label'  => 'Dropped: bad ID',
			),
			array(
				'id'     => 'odd',
				'status' => 'fatal',
				'label'  => 'Dropped: unknown status',
			),
			'not an array',
		);
		for ( $i = 0; $i < 30; $i++ ) {
			$checks[] = array(
				'id'     => 'extra_' . $i,
				'status' => 'critical',
				'label'  => 'Extra ' . $i,
			);
		}
		$connector = new FakeConfigurableConnector( self::ID, array(), $checks );
		self::register( $connector );
		$out = ConnectorSettings::checks( self::ID );
		self::assertCount( ConnectorSettings::MAX_CHECKS, $out );
		self::assertSame( array( 'order_storage', 'good', 'Order storage compatible', 'High-performance order storage on' ), array_values( $out[0] ) );
		self::assertSame( 'extra_0', $out[2]['id'] );
		$html = self::page( $this->admin );
		self::assertStringContainsString( 'Partner diagnosis', $html );
		self::assertStringContainsString( 'Recommended', $html );
		self::assertStringNotContainsString( '<em>on</em>', $html );
		self::assertStringNotContainsString( 'Connector settings', $html, 'no settings declared' );

		$package = Diagnostics::current()->build( Actor::user( $this->admin ) );
		$entry   = $package['connectors']['registered'][0];
		self::assertSame(
			array(
				'id'     => 'order_storage',
				'status' => 'good',
			),
			$entry['partner_checks'][0]
		);
		self::assertStringNotContainsString( 'person@example.org', (string) wp_json_encode( $package ) );

		$connector->throws = array( 'diagnostics' );
		$out               = ConnectorSettings::checks( self::ID );
		self::assertSame( array( 'diagnostics_failed', 'critical' ), array( $out[0]['id'], $out[0]['status'] ) );
		self::assertStringNotContainsString( self::CANARY, self::page( $this->admin ) );

		ConnectorRegistry::reset();
		self::assertSame( array(), ConnectorSettings::checks( self::ID ) );
	}

	/**
	 * CST-010: a set field (checkboxes with an empty marker) and a host
	 * list (one per line); untouched fields keep their value.
	 *
	 * @group CST-010
	 */
	public function test_CST_010_set_and_list_fields(): void {
		self::register(
			new FakeConfigurableConnector(
				self::ID,
				array(
					'channels' => array(
						'type'    => 'set',
						'default' => array( 'mail' ),
						'values'  => array( 'mail', 'notice', 'webhook' ),
						'label'   => 'Channels',
					),
					'hosts'    => array(
						'type'    => 'host_list',
						'default' => array(),
						'label'   => 'Allowed hosts',
					),
				)
			)
		);
		$html = self::page( $this->admin );
		self::assertStringContainsString( 'name="settings[channels][]" value=""', $html );
		self::assertStringContainsString( '<legend class="screen-reader-text">Channels</legend>', $html );
		$out = OpsScreen::process(
			$this->post(
				array(
					'channels' => array( '', 'notice', 'webhook' ),
					'hosts'    => "shop.example.org\napi.example.org",
				)
			),
			$this->admin
		);
		self::assertSame( 'integration_settings_saved', $out['result'] );
		self::assertSame( array( 'notice', 'webhook' ), ConnectorSettings::values( self::ID )['channels'] );
		self::assertSame( array( 'shop.example.org', 'api.example.org' ), ConnectorSettings::values( self::ID )['hosts'] );
		self::assertSame( 'integration_settings_saved', OpsScreen::process( $this->post( array( 'channels' => array( '' ) ) ), $this->admin )['result'] );
		self::assertSame( array(), ConnectorSettings::values( self::ID )['channels'], 'nothing ticked' );
		self::assertSame( array( 'shop.example.org', 'api.example.org' ), ConnectorSettings::values( self::ID )['hosts'], 'not sent = kept' );
		self::assertSame( 'ccap_invalid_param', OpsScreen::process( $this->post( array( 'channels' => array( 'sms' ) ) ), $this->admin )['result'] );
	}
}
