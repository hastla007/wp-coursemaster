<?php
/**
 * SUITE-109 / SEAM-105: admin diagnostics of the integrations – plain-
 * language error help with the next step, support export of one
 * integration (R0-34 §5) without personal data, audit of the connection
 * test (IA-02), permissions/IDOR of the new paths, CLI equivalents and
 * the accessible markup of the detail page.
 *
 * Test catalogue DIA-001…DIA-008, documented in
 * docs/r3/SUITE-109-SEAM-105-nachweis.md.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Access\GrantService;
use CourseCaptain\Connector\ConnectorClient;
use CourseCaptain\Connector\ConnectorHealth;
use CourseCaptain\Connector\ConnectorRegistry;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Event\OutboxDispatcher;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Ops\ConnectorRecovery;
use CourseCaptain\Ops\ConnectorScreen;
use CourseCaptain\Ops\Diagnostics;
use CourseCaptain\Ops\IntegrationHelp;
use CourseCaptain\Ops\OpsCommand;
use CourseCaptain\Ops\OpsScreen;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Roles;
use CourseCaptain\Storage\Database;
use CourseCaptain\Tests\Support\FakeConnector;

/**
 * Real tables; the connector is the test double `FakeConnector`.
 *
 * @group SUITE-109
 * @group connectors
 */
final class IntegrationDiagnosticsTest extends SchemaTestCase {

	private const CANARY_MAIL   = '@canary-diag.test';
	private const CANARY_ERROR  = 'Bearer sk_live_diag_canary';
	private const CANARY_REASON = 'Ticket 9911 canary-reason-text';
	private const CLASSES       = array( 'incompatible_contract', 'not_configured', 'auth_failed', 'timeout', 'network', 'rate_limited', 'partner_error', 'validation', 'hold_mode', 'internal', 'retention', 'conflict', 'not_allowed' );

	/**
	 * Admin (#20, #22, #23).
	 *
	 * @var int
	 */
	private int $admin;

	/**
	 * Support (#22 only).
	 *
	 * @var int
	 */
	private int $support;

	/**
	 * Learner.
	 *
	 * @var int
	 */
	private int $learner;

	/**
	 * Course.
	 *
	 * @var int
	 */
	private int $course;

	/**
	 * Fixture.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		ConnectorRegistry::reset();
		delete_option( ConnectorHealth::PAUSE_OPTION );
		delete_option( ConnectorRegistry::AUDIT_DAMP_OPTION );
		$this->admin   = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->support = (int) self::factory()->user->create( array( 'role' => Roles::SUPPORT ) );
		$this->learner = (int) self::factory()->user->create(
			array(
				'role'       => 'subscriber',
				'user_email' => 'learner' . wp_rand( 1000, 99999 ) . self::CANARY_MAIL,
			)
		);
		$this->course  = (int) wp_insert_post(
			array(
				'post_type'   => 'ccap_course',
				'post_status' => 'publish',
				'post_title'  => 'Diagnostics course',
				'post_author' => $this->admin,
			)
		);
		PolicyService::flush();
	}

	/**
	 * Clean up.
	 */
	public function tear_down(): void {
		ConnectorRegistry::reset();
		remove_all_actions( 'course_captain_register_connectors_v1' );
		delete_option( ConnectorHealth::PAUSE_OPTION );
		delete_option( ConnectorRegistry::AUDIT_DAMP_OPTION );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Register and enable a connector.
	 *
	 * @param FakeConnector $connector Connector.
	 * @return ConnectorClient
	 */
	private function connect( FakeConnector $connector ): ConnectorClient {
		$client = ConnectorRegistry::instance()->register( $connector );
		self::assertInstanceOf( ConnectorClient::class, $client );
		ConnectorRegistry::instance()->enable( Actor::cli(), $connector->id );
		return $client;
	}

	/**
	 * Traffic with a personal source reference, an accepted command and
	 * failed deliveries carrying a canary error text.
	 *
	 * @param FakeConnector   $fake   Connector.
	 * @param ConnectorClient $client Client.
	 * @param int             $grants Additional manual grants (each creates deliveries).
	 * @return void
	 */
	private function traffic( FakeConnector $fake, ConnectorClient $client, int $grants = 1 ): void {
		$command = $client->command(
			array(
				'command'         => 'grant.create',
				'schema_version'  => '1.0',
				'idempotency_key' => 'diag-order-' . wp_rand( 1000, 999999 ),
				'correlation_id'  => wp_generate_uuid4(),
				'payload'         => array(
					'source_type'      => 'fake',
					'source_reference' => 'order:buyer' . self::CANARY_MAIL,
					'user_id'          => $this->learner,
					'course_id'        => $this->course,
				),
			)
		);
		self::assertIsArray( $command );
		OutboxDispatcher::current()->dispatch();
		for ( $i = 0; $i < $grants; $i++ ) {
			GrantService::current()->grant_manual( Actor::user( $this->admin ), (int) self::factory()->user->create( array( 'user_email' => 'g' . $i . wp_rand( 100, 99999 ) . self::CANARY_MAIL ) ), $this->course, wp_generate_uuid4(), 'Test fixture: manual grant' );
		}
		$db    = Database::current();
		$table = $db->table( 'ccap_outbox_delivery' );
		$db->execute( $db->prepare( "UPDATE `{$table}` SET status = 'dead', attempts = 8, last_error_class = 'validation', last_error = %s, next_attempt_at = %s WHERE subscriber_id = %s AND status IN ('pending', 'dispatching')", self::CANARY_ERROR . ' user:' . $this->learner . ' ' . self::CANARY_MAIL, $db->now( -60 ), 'connector:' . $fake->id ) );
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
	 * Assert that an output carries no personal data, secrets or free text.
	 *
	 * @param string $output Output.
	 * @param string $what   Label.
	 * @return void
	 */
	private function assertClean( string $output, string $what ): void {
		$needles = array( self::CANARY_MAIL, self::CANARY_ERROR, self::CANARY_REASON, 'sk_live', 'user:' . $this->learner, '"payload"', '"reason":' );
		if ( str_starts_with( ltrim( $output ), '{' ) ) {
			// Packages never carry the domain in plain text (admin pages link to it).
			$needles[] = (string) wp_parse_url( (string) home_url(), PHP_URL_HOST );
		}
		foreach ( $needles as $needle ) {
			self::assertStringNotContainsString( $needle, $output, $what . ' leaks ' . $needle );
		}
	}

	/**
	 * DIA-001 (R0-34 §3.3 "Allgemein", SEAM-105): every error class of the
	 * contract has a label, an explanation, a next step and a retry hint;
	 * unknown classes count as `internal`; every disturbed state has a next
	 * step, a healthy one none.
	 *
	 * @group DIA-001
	 */
	public function test_DIA_001_error_help_catalogue(): void {
		$labels = array();
		foreach ( self::CLASSES as $class ) {
			$help = IntegrationHelp::error( $class );
			self::assertSame( $class, $help['class'] );
			foreach ( array( 'label', 'text', 'next_step' ) as $key ) {
				self::assertNotSame( '', trim( $help[ $key ] ), $class . ' ' . $key );
			}
			self::assertContains( $help['retry'], array( IntegrationHelp::RETRY_AUTO, IntegrationHelp::RETRY_AFTER_FIX, IntegrationHelp::RETRY_NEVER ) );
			$labels[] = $help['label'];
		}
		self::assertEqualsCanonicalizing( self::CLASSES, array_keys( IntegrationHelp::RETRY ), 'every class has a retry rule' );
		self::assertCount( count( self::CLASSES ), array_unique( $labels ), 'labels are distinct' );
		self::assertSame( 'internal', IntegrationHelp::error( 'Bearer <script>' )['class'], 'unknown class falls back' );
		self::assertSame( IntegrationHelp::RETRY_AUTO, IntegrationHelp::error( 'timeout' )['retry'] );
		self::assertSame( IntegrationHelp::RETRY_AFTER_FIX, IntegrationHelp::error( 'validation' )['retry'] );
		self::assertSame( IntegrationHelp::RETRY_NEVER, IntegrationHelp::error( 'retention' )['retry'] );

		foreach ( array( 'failed/auth_failed', 'failed/dead_letter_threshold', 'failed/consecutive_failures', 'failed/health_check_failed', 'degraded/paused_by_admin', 'degraded/dead_letters_present', 'degraded/queue_stale', 'degraded/retries_pending', 'active_compatible/not_enabled', 'active_incompatible/version_too_low', 'active_incompatible/version_too_high', 'active_incompatible/connector_contract_mismatch', 'active_incompatible/contract_major_mismatch', 'inactive/plugin_inactive' ) as $pair ) {
			list( $state, $reason ) = explode( '/', $pair );
			self::assertNotEmpty( IntegrationHelp::next_step( $state, $reason ), $pair );
		}
		self::assertNull( IntegrationHelp::next_step( 'connected', 'ok' ) );
		self::assertNull( IntegrationHelp::next_step( 'not_installed', 'not_found' ) );
	}

	/**
	 * DIA-002 (de_DE "du", de_DE_formal "Sie"): the help is translated in both German variants.
	 *
	 * @group DIA-002
	 */
	public function test_DIA_002_translations(): void {
		$switcher = $GLOBALS['wp_locale_switcher'];
		$property = new \ReflectionProperty( $switcher, 'available_languages' );
		$before   = $property->getValue( $switcher );
		$property->setValue( $switcher, array_values( array_unique( array_merge( (array) $before, array( 'de_DE', 'de_DE_formal' ) ) ) ) );
		try {
			foreach ( array(
				'de_DE'        => '/\b(du|dein|deine|prüfe|erneuere)\b/iu',
				'de_DE_formal' => '/\b(Sie|Ihr|Ihre)\b/u',
			) as $locale => $address ) {
				self::assertTrue( switch_to_locale( $locale ) );
				foreach ( self::CLASSES as $class ) {
					$help = IntegrationHelp::error( $class );
					foreach ( array( 'label', 'text', 'next_step' ) as $key ) {
						$english = $help[ $key ];
						restore_previous_locale();
						$source = IntegrationHelp::error( $class )[ $key ];
						switch_to_locale( $locale );
						self::assertNotSame( $source, $english, $locale . ' ' . $class . ' ' . $key . ' is translated' );
					}
				}
				$auth = IntegrationHelp::error( 'auth_failed' )['next_step'];
				self::assertMatchesRegularExpression( $address, $auth, $locale . ' form of address' );
				self::assertNotNull( IntegrationHelp::next_step( 'failed', 'consecutive_failures' ) );
				restore_previous_locale();
			}
		} finally {
			$property->setValue( $switcher, $before );
		}
	}

	/**
	 * DIA-003 (SEAM-105, R0-34 §3.2/§3.3, a11y): detail page and provider
	 * overview show the last error in plain language with code, next step
	 * and retry hint; the support export form is labelled; no leak.
	 *
	 * @group DIA-003
	 */
	public function test_DIA_003_admin_view(): void {
		$fake   = new FakeConnector();
		$client = $this->connect( $fake );
		$this->traffic( $fake, $client );
		ConnectorRegistry::instance()->record_failure( 'fake-shop', 'auth_failed', 'ccap_temporarily_unavailable', 'grant.created', wp_generate_uuid4() );
		wp_set_current_user( $this->support );
		$html = ConnectorScreen::detail( Actor::user( $this->support ), 'fake-shop', array() );
		$help = IntegrationHelp::error( 'auth_failed' );
		self::assertStringContainsString( esc_html( $help['label'] ), $html );
		self::assertStringContainsString( '<code>auth_failed</code>', $html, 'code stays next to the label' );
		self::assertStringContainsString( esc_html( $help['next_step'] ), $html );
		self::assertStringContainsString( esc_html( (string) IntegrationHelp::next_step( 'failed', 'auth_failed' ) ), $html );
		self::assertStringContainsString( esc_html( IntegrationHelp::error( 'validation' )['label'] ) . ' <code>validation</code>', $html, 'failed events show the translated class' );
		self::assertStringContainsString( 'name="action" value="' . OpsScreen::EXPORT_ACTION . '"', $html, '#22 may export' );
		self::assertStringNotContainsString( 'integration_retry', $html, 'support has no actions' );
		self::assertMatchesRegularExpression( '/aria-describedby="(ccap-ops-export-fake-shop-effect)".*/s', $html );
		self::assertStringContainsString( 'id="ccap-ops-export-fake-shop-effect"', $html, 'described-by target exists' );
		self::assertSame( substr_count( $html, '<table' ), substr_count( $html, '<caption' ), 'every table has a caption' );
		self::assertSame( 0, preg_match( '/<th(?=[\s>])(?![^>]*scope=)[^>]*>/', $html ), 'every header cell has a scope' );
		self::assertStringContainsString( 'It contains no names, email addresses, user IDs', $html, 'the export form says what is left out' );
		$this->assertClean( $html, 'detail page' );

		$overview = OpsScreen::html(
			array(
				'page' => OpsScreen::SLUG,
				'area' => 'integrations',
			)
		);
		self::assertStringContainsString( esc_html( $help['label'] ) . '</strong> <code>auth_failed</code>', $overview );
		self::assertStringContainsString( esc_html( (string) IntegrationHelp::next_step( 'failed', 'auth_failed' ) ), $overview );
		$this->assertClean( $overview, 'overview' );
	}

	/**
	 * DIA-004 (R0-34 §5, E-688, SUITE-109): the support export of one
	 * integration carries the specified sections, metadata only, bounded,
	 * and is audited.
	 *
	 * @group DIA-004
	 */
	public function test_DIA_004_support_export_content(): void {
		$fake   = new FakeConnector();
		$client = $this->connect( $fake );
		$this->traffic( $fake, $client, 30 );
		ConnectorRecovery::current()->pause( Actor::user( $this->admin ), 'fake-shop', self::CANARY_REASON );
		ConnectorRecovery::current()->resume( Actor::user( $this->admin ), 'fake-shop' );
		ConnectorRegistry::instance()->test( Actor::user( $this->admin ), 'fake-shop' );
		ConnectorRegistry::instance()->record_success( 'fake-shop', 'inbound', 'grant.create:buyer' . self::CANARY_MAIL . ' user:' . $this->learner, wp_generate_uuid4() );

		$before  = count( self::audits( 'diagnostics_exported' ) );
		$package = Diagnostics::current()->export_integration( Actor::user( $this->support ), 'fake-shop' );
		$data    = json_decode( $package['body'], true );
		self::assertIsArray( $data );
		self::assertSame( array( 'manifest', 'versions', 'environment', 'health', 'integrations' ), array_keys( $data ) );
		self::assertSame( 'integration', $data['manifest']['scope'] );
		self::assertSame( 'fake-shop', $data['manifest']['provider_id'] );
		self::assertSame( array( 'versions', 'environment', 'health', 'integrations' ), array_keys( $data['manifest']['sections'] ) );
		self::assertMatchesRegularExpression( '/^course-captain-diagnose-fake-shop-\d{8}T\d{6}Z\.json$/', $package['filename'] );
		self::assertLessThanOrEqual( Diagnostics::INTEGRATION_MAX + 4096, $package['bytes'] );
		foreach ( $data['health'] as $check ) {
			self::assertContains( $check['id'], Diagnostics::INTEGRATION_CHECKS );
		}
		self::assertCount( 1, $data['integrations'] );
		$entry = $data['integrations'][0];
		self::assertSame( 'fake-shop', $entry['provider_id'] );
		foreach ( array( 'contract', 'connector', 'state', 'state_reason', 'queue', 'privacy', 'last_error', 'last_success', 'last_failure', 'help', 'failures', 'status_history', 'actions_history', 'ownership_claims' ) as $key ) {
			self::assertArrayHasKey( $key, $entry, $key );
		}
		self::assertArrayNotHasKey( 'skipped', $entry, 'A-field only for #20' );
		$total = ConnectorRecovery::current()->failures( Actor::cli(), 'fake-shop' )['total'];
		self::assertGreaterThan( Diagnostics::INTEGRATION_FAILURES, $total, 'fixture has more failures than the cap' );
		self::assertCount( Diagnostics::INTEGRATION_FAILURES, $entry['failures'], 'at most 50 failed events' );
		self::assertSame( array( 'delivery_id', 'event_id', 'event_type', 'schema_version', 'object_type', 'status', 'error_class', 'attempts', 'manual_retries', 'created_at', 'last_attempt_at', 'correlation_id', 'has_person' ), array_keys( $entry['failures'][0] ) );
		self::assertSame( 'validation', $entry['failures'][0]['error_class'] );
		self::assertContains( $entry['help']['retry'], array( 'auto', 'after_fix', 'never', null ) );
		self::assertSame( 'grant.create:<email> user:<id>', $entry['last_success']['ref'], 'personal parts of a partner key are replaced, the rest stays' );

		$actions = array_column( $entry['actions_history'], 'action' );
		self::assertContains( 'integration_paused', $actions );
		self::assertContains( 'integration_resumed', $actions );
		self::assertContains( 'integration_tested', $actions );
		self::assertLessThanOrEqual( Diagnostics::INTEGRATION_HISTORY, count( $entry['actions_history'] ) );
		foreach ( $entry['actions_history'] as $row ) {
			self::assertArrayNotHasKey( 'reason', $row );
			self::assertArrayNotHasKey( 'ids', $row );
			self::assertContains( $row['actor_type'], array( 'user', 'system', 'connector' ) );
		}
		$this->assertClean( $package['body'], 'integration package' );

		$audits = self::audits( 'diagnostics_exported' );
		self::assertCount( $before + 1, $audits );
		$last = end( $audits );
		self::assertSame( 'integration', $last['object_type'] );
		self::assertSame( 'fake-shop', $last['object_id'] );
		$context = json_decode( (string) $last['context'], true );
		self::assertSame( 'integration', $context['scope'] );
		self::assertSame( $package['sha256'], $context['sha256'] );

		// The second export lists the first one in the action history.
		$again = json_decode( Diagnostics::current()->export_integration( Actor::user( $this->admin ), 'fake-shop' )['body'], true );
		self::assertContains( 'diagnostics_exported', array_column( $again['integrations'][0]['actions_history'], 'action' ) );
		self::assertArrayHasKey( 'skipped', $again['integrations'][0], '#20 sees A-fields' );

		// A partner without connector can be exported as well.
		$woo = Diagnostics::current()->integration( Actor::user( $this->support ), 'woocommerce' );
		self::assertSame( 'woocommerce', $woo['integrations'][0]['provider_id'] );
		self::assertSame( array(), $woo['integrations'][0]['failures'] );
	}

	/**
	 * DIA-005 (R0-07, R0-34 §2.5/§4.4 SR-4): permissions and IDOR of the
	 * export paths; refused requests write no audit entry.
	 *
	 * @group DIA-005
	 */
	public function test_DIA_005_export_permissions(): void {
		$this->connect( new FakeConnector() );
		$this->connect( new FakeConnector( 'other-shop' ) );
		$before = count( self::audits( 'diagnostics_exported' ) );
		foreach ( array( Actor::user( $this->learner ), Actor::connector( 'fake-shop' ), Actor::user( 0 ) ) as $actor ) {
			try {
				Diagnostics::current()->export_integration( $actor, 'fake-shop' );
				self::fail( 'viewer without #22 must be refused' );
			} catch ( CourseException $e ) {
				self::assertSame( 'ccap_forbidden', $e->error_code );
			}
		}
		foreach ( array( 'no-such-shop', 'Bad_ID', '../x' ) as $id ) {
			try {
				Diagnostics::current()->export_integration( Actor::user( $this->admin ), $id );
				self::fail( 'unknown integration ' . $id );
			} catch ( CourseException $e ) {
				self::assertSame( 'ccap_not_found', $e->error_code );
			}
		}

		// admin-post core: nonce per integration, then the capability.
		wp_set_current_user( $this->admin );
		$nonce = wp_create_nonce( OpsScreen::EXPORT_ACTION . '_fake-shop' );
		self::assertSame( 'ccap_invalid_nonce', OpsScreen::integration_export( array( 'connector' => 'fake-shop' ), $this->admin ) );
		self::assertSame(
			'ccap_invalid_nonce',
			OpsScreen::integration_export(
				array(
					'connector' => 'other-shop',
					'_wpnonce'  => $nonce,
				),
				$this->admin
			),
			'a nonce of one integration does not open another'
		);
		wp_set_current_user( $this->learner );
		self::assertSame(
			'ccap_forbidden',
			OpsScreen::integration_export(
				array(
					'connector' => 'fake-shop',
					'_wpnonce'  => wp_create_nonce( OpsScreen::EXPORT_ACTION . '_fake-shop' ),
				),
				$this->learner
			)
		);
		self::assertCount( $before, self::audits( 'diagnostics_exported' ), 'refusals are not audited as exports' );

		wp_set_current_user( $this->support );
		$ok = OpsScreen::integration_export(
			array(
				'connector' => 'fake-shop',
				'_wpnonce'  => wp_create_nonce( OpsScreen::EXPORT_ACTION . '_fake-shop' ),
			),
			$this->support
		);
		self::assertIsArray( $ok );
		self::assertSame( 'fake-shop', json_decode( $ok['body'], true )['manifest']['provider_id'] );
		wp_set_current_user( $this->support );
		self::assertSame(
			'ccap_not_found',
			OpsScreen::integration_export(
				array(
					'connector' => 'gone-shop',
					'_wpnonce'  => wp_create_nonce( OpsScreen::EXPORT_ACTION . '_gone-shop' ),
				),
				$this->support
			)
		);
		self::assertTrue( has_action( 'admin_post_' . OpsScreen::EXPORT_ACTION ) !== false, 'handler registered' );
		self::assertFalse( has_action( 'admin_post_nopriv_' . OpsScreen::EXPORT_ACTION ), 'never for anonymous visitors' );
	}

	/**
	 * DIA-006 (IA-02, R0-34 §4.3): every connection test is audited with
	 * result and error class; a rate-limited attempt is not.
	 *
	 * @group DIA-006
	 */
	public function test_DIA_006_connection_test_audit(): void {
		$fake = new FakeConnector();
		$this->connect( $fake );
		$before = count( self::audits( 'integration_tested' ) );
		self::assertTrue( ConnectorRegistry::instance()->test( Actor::user( $this->admin ), 'fake-shop' )['ok'] );
		$fake->health = array(
			'ok'          => false,
			'error_class' => 'auth_failed',
		);
		$result       = ConnectorRegistry::instance()->test( Actor::cli(), 'fake-shop' );
		self::assertFalse( $result['ok'] );
		$rows = array_slice( self::audits( 'integration_tested' ), $before );
		self::assertCount( 2, $rows );
		self::assertSame( 'integration', $rows[0]['object_type'] );
		self::assertSame( 'fake-shop', $rows[0]['object_id'] );
		self::assertSame( 'user', $rows[0]['actor_type'] );
		self::assertSame(
			array(
				'ok'          => true,
				'error_class' => null,
			),
			json_decode( (string) $rows[0]['context'], true )
		);
		self::assertSame( 'system', $rows[1]['actor_type'] );
		self::assertSame(
			array(
				'ok'          => false,
				'error_class' => 'auth_failed',
			),
			json_decode( (string) $rows[1]['context'], true )
		);

		for ( $i = 1; $i < ConnectorRegistry::TESTS_PER_HOUR; $i++ ) {
			ConnectorRegistry::instance()->test( Actor::user( $this->admin ), 'fake-shop' );
		}
		$count = count( self::audits( 'integration_tested' ) );
		try {
			ConnectorRegistry::instance()->test( Actor::user( $this->admin ), 'fake-shop' );
			self::fail( 'limited' );
		} catch ( CourseException $e ) {
			self::assertSame( 'ccap_rate_limited', $e->error_code );
		}
		self::assertCount( $count, self::audits( 'integration_tested' ), 'no audit without a test run' );
		try {
			ConnectorRegistry::instance()->test( Actor::user( $this->support ), 'fake-shop' );
			self::fail( '#22 may not test' );
		} catch ( CourseException $e ) {
			self::assertSame( 'ccap_forbidden', $e->error_code );
		}
		self::assertArrayHasKey( 'integration_tested', \CourseCaptain\Ops\AuditView::registry() );
	}

	/**
	 * DIA-007 (WP-CLI equivalents): `diagnostics --integration=<id>` and the
	 * help lines of `integrations health`.
	 *
	 * @group DIA-007
	 */
	public function test_DIA_007_cli(): void {
		$fake   = new FakeConnector();
		$client = $this->connect( $fake );
		$this->traffic( $fake, $client );
		ConnectorRegistry::instance()->record_failure( 'fake-shop', 'timeout', 'ccap_temporarily_unavailable', 'grant.created', wp_generate_uuid4() );
		$out = OpsCommand::execute( 'diagnostics', array(), array( 'integration' => 'fake-shop' ), Actor::cli() );
		self::assertSame( 0, $out['exit'] );
		$data = json_decode( implode( "\n", $out['lines'] ), true );
		self::assertSame( 'fake-shop', $data['manifest']['provider_id'] );
		$this->assertClean( implode( "\n", $out['lines'] ), 'CLI package' );
		$missing = OpsCommand::execute( 'diagnostics', array(), array( 'integration' => 'nope-shop' ), Actor::cli() );
		self::assertSame( 1, $missing['exit'] );
		self::assertStringContainsString( 'ccap_not_found', $missing['lines'][0] );

		$health = implode( "\n", OpsCommand::execute( 'integrations health', array( 'fake-shop' ), array(), Actor::cli() )['lines'] );
		self::assertStringContainsString( 'Last error: Timeout (timeout)', $health );
		self::assertStringContainsString( 'retry: auto', $health );
		self::assertStringContainsString( 'What to do: ' . IntegrationHelp::error( 'timeout' )['next_step'], $health );
		self::assertStringContainsString( 'Next step: ', $health );
		$this->assertClean( $health, 'CLI health' );
		$json = OpsCommand::execute( 'integrations health', array( 'fake-shop' ), array( 'format' => 'json' ), Actor::cli() );
		self::assertIsArray( json_decode( $json['lines'][0], true ), 'JSON format unchanged' );
	}

	/**
	 * DIA-008 (IA-04 "safe retry", regression): retry stays idempotent per
	 * request key, needs #20, is refused for a connector that cannot
	 * exchange and is audited once.
	 *
	 * @group DIA-008
	 */
	public function test_DIA_008_safe_retry(): void {
		$fake   = new FakeConnector();
		$client = $this->connect( $fake );
		$this->traffic( $fake, $client );
		$key    = wp_generate_uuid4();
		$before = count( self::audits( 'delivery_retried' ) );
		try {
			ConnectorRecovery::current()->retry( Actor::user( $this->support ), 'fake-shop', null, $key );
			self::fail( '#22 may not retry' );
		} catch ( CourseException $e ) {
			self::assertSame( 'ccap_forbidden', $e->error_code );
		}
		$first  = ConnectorRecovery::current()->retry( Actor::user( $this->admin ), 'fake-shop', null, $key );
		$second = ConnectorRecovery::current()->retry( Actor::user( $this->admin ), 'fake-shop', null, $key );
		self::assertGreaterThan( 0, $first['count'] );
		self::assertSame( $first, $second, 'same request key, same result, no second effect' );
		self::assertCount( $before + 1, self::audits( 'delivery_retried' ) );
		self::assertSame( 0, ConnectorRecovery::current()->retry( Actor::user( $this->admin ), 'fake-shop', null, wp_generate_uuid4() )['count'], 'nothing failed any more' );
		ConnectorRegistry::instance()->disable( Actor::cli(), 'fake-shop', 'Ticket 1 switch off' );
		try {
			ConnectorRecovery::current()->retry( Actor::user( $this->admin ), 'fake-shop', null, wp_generate_uuid4() );
			self::fail( 'not enabled' );
		} catch ( CourseException $e ) {
			self::assertSame( 'ccap_integration_state_invalid', $e->error_code );
		}
	}
}
