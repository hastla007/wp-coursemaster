<?php
/**
 * R3-13: purchase/redemption UX across plugin boundaries, free learner side
 * (E-600…E-604). End-to-end flows on the real learning area, registry,
 * command processor, reconciler, outbox and notification queue with the
 * test-only {@see FakeCodeRedeemer} (shop-like source `fake`) and
 * {@see LifecycleSource} (source-bound seat groups, reactivation).
 *
 * Test catalogue RUX-001…RUX-009, documented in docs/r3/R3-13-nachweis.md.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Access\GrantReconciler;
use CourseCaptain\Access\GrantService;
use CourseCaptain\Access\GroupService;
use CourseCaptain\Connector\ConnectorClient;
use CourseCaptain\Connector\ConnectorRegistry;
use CourseCaptain\Course\ObjectIdentity;
use CourseCaptain\Event\OutboxDispatcher;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Learner\CodeRedeemRoutes;
use CourseCaptain\Learner\CodeRedeemView;
use CourseCaptain\Learner\GrantNotices;
use CourseCaptain\Learner\GroupsView;
use CourseCaptain\Learner\LearningArea;
use CourseCaptain\Notification\NotificationService;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Storage\Database;
use CourseCaptain\Tests\Support\A11yDom;
use CourseCaptain\Tests\Support\FakeCodeRedeemer;
use CourseCaptain\Tests\Support\LifecycleSource;

/**
 * Mails go into a sink (`pre_wp_mail`), never out.
 *
 * @group R3-13
 * @group E-600
 */
final class RedeemUxFlowTest extends SchemaTestCase {

	/**
	 * Admin.
	 *
	 * @var int
	 */
	private int $admin;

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
	 * Redeemer.
	 *
	 * @var FakeCodeRedeemer
	 */
	private FakeCodeRedeemer $redeemer;

	/**
	 * Mail sink.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $sink = array();

	/**
	 * Fixture.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		ConnectorRegistry::reset();
		$tag                            = strtolower( wp_generate_password( 8, false ) );
		$this->admin                    = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->learner                  = (int) self::factory()->user->create(
			array(
				'role'       => 'subscriber',
				'user_email' => 'rux-' . $tag . '@example.org',
			)
		);
		$this->course                   = (int) wp_insert_post(
			array(
				'post_type'   => 'ccap_course',
				'post_status' => 'publish',
				'post_title'  => 'Voucher course',
				'post_author' => $this->admin,
			)
		);
		$this->redeemer                 = new FakeCodeRedeemer();
		$this->redeemer->default_course = $this->course;
		$this->sink                     = array();
		add_filter( 'pre_wp_mail', array( $this, 'catch_mail' ), 10, 2 );
		PolicyService::flush();
	}

	/**
	 * Clean up.
	 */
	public function tear_down(): void {
		remove_filter( 'pre_wp_mail', array( $this, 'catch_mail' ), 10 );
		ConnectorRegistry::reset();
		remove_all_actions( 'course_captain_register_connectors_v1' );
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Drop R-52 again.
		wp_dequeue_script( 'ccap-code-redeem' );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Mail sink.
	 *
	 * @param mixed                $value Short-circuit value.
	 * @param array<string, mixed> $atts  wp_mail attributes.
	 * @return bool
	 */
	public function catch_mail( $value, $atts ): bool {
		unset( $value );
		$this->sink[] = (array) $atts;
		return true;
	}

	/**
	 * Register (and enable) the redeemer.
	 *
	 * @param bool $enable Operator opt-in.
	 * @return void
	 */
	private function connect( bool $enable = true ): void {
		$client = ConnectorRegistry::instance()->register( $this->redeemer );
		self::assertInstanceOf( ConnectorClient::class, $client );
		$this->redeemer->client = $client;
		if ( $enable ) {
			ConnectorRegistry::instance()->enable( Actor::cli(), $this->redeemer->id );
		}
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Fresh REST server.
	}

	/**
	 * Deliver outbox events and send the queue; returns the mails of the learner so far.
	 *
	 * @return list<string> Subjects.
	 */
	private function mails(): array {
		OutboxDispatcher::current()->dispatch();
		NotificationService::current()->process_queue();
		$db = Database::current();
		self::assertSame( 0, (int) $db->scalar( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_notification' ) . "` WHERE status IN ('queued', 'retry')" ), 'queue drained' );
		return array_values( array_map( static fn( array $m ): string => (string) $m['subject'], $this->sink ) );
	}

	/**
	 * Notification rows of the learner by type.
	 *
	 * @return list<string>
	 */
	private function notification_types(): array {
		$db = Database::current();
		return array_map( 'strval', $db->wpdb()->get_col( $db->prepare( 'SELECT type FROM `' . $db->table( 'ccap_notification' ) . '` WHERE recipient_user_id = %d ORDER BY id', $this->learner ) ) );
	}

	/**
	 * UID of a course.
	 *
	 * @param int $course Course.
	 * @return string
	 */
	private function uid( int $course = 0 ): string {
		return (string) ( new ObjectIdentity( Database::current() ) )->uid_of( 'course', $course > 0 ? $course : $this->course );
	}

	/**
	 * Submit the no-JS form as the learner; returns the redirect target.
	 *
	 * @param string      $code   Code.
	 * @param string|null $key    Idempotency key of the form (null: new).
	 * @param bool        $course Send the course of the page.
	 * @param string|null $nonce  Nonce (null: valid).
	 * @return string
	 */
	private function submit( string $code, ?string $key = null, bool $course = true, ?string $nonce = null ): string {
		wp_set_current_user( $this->learner );
		return LearningArea::handle_post(
			Actor::user( $this->learner ),
			'code-einloesen',
			array(
				'_wpnonce'   => $nonce ?? wp_create_nonce( CodeRedeemView::NONCE ),
				'ccap_key'   => $key ?? wp_generate_uuid4(),
				'ccap_code'  => $code,
				'course_uid' => $course ? $this->uid() : '',
			)
		);
	}

	/**
	 * Body of a learning area page as the learner.
	 *
	 * @param string               $path  Path.
	 * @param array<string, mixed> $query Query.
	 * @param int                  $user  Viewer (0: learner).
	 * @return array{status: int, title: string, title_attr: string, body: string}
	 */
	private function view( string $path, array $query = array(), int $user = 0 ): array {
		$user = $user > 0 ? $user : $this->learner;
		wp_set_current_user( $user );
		PolicyService::flush();
		return LearningArea::resolve( Actor::user( $user ), $path, '', '', $query );
	}

	/**
	 * Notice kinds on "My learning".
	 *
	 * @param int $course Only this course.
	 * @return list<string>
	 */
	private function notices( int $course = 0 ): array {
		PolicyService::flush();
		return array_column( GrantNotices::for_learner( Actor::user( $this->learner ), $course ), 'kind' );
	}

	/**
	 * RUX-001 (E-600): the screen, its header link and the course-room hint
	 * exist only while a code redeemer is registered **and** enabled; the
	 * document passes the DOM accessibility checks; no-JS form with label,
	 * hint, nonce and an idempotency key; the script is enqueued only here.
	 *
	 * @group RUX-001
	 */
	public function test_RUX_001_screen_only_with_an_enabled_redeemer(): void {
		$actor                 = Actor::user( $this->learner );
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Fresh script queue (printed scripts are remembered per process).
		wp_set_current_user( $this->learner );
		foreach ( array( 'none', 'disabled' ) as $phase ) {
			if ( 'disabled' === $phase ) {
				$this->connect( false );
			}
			self::assertFalse( CodeRedeemView::available(), $phase );
			$page = $this->view( 'code-einloesen' );
			self::assertSame( 404, $page['status'], $phase );
			self::assertStringContainsString( 'This function is not available on this website.', $page['body'] );
			$home = LearningArea::page( $actor, '' );
			self::assertStringNotContainsString( 'ccap-redeem-link', $home, $phase );
			self::assertStringNotContainsString( 'ccap-code-hint', $this->view( 'kurs/' . $this->uid() )['body'], $phase );
		}

		ConnectorRegistry::instance()->enable( Actor::cli(), $this->redeemer->id );
		self::assertTrue( CodeRedeemView::available() );
		$home = LearningArea::page( $actor, '' );
		self::assertStringContainsString( 'class="ccap-redeem-link"', $home );
		self::assertStringNotContainsString( 'code-redeem.js', $home, 'script only on the screen' );
		$room = $this->view( 'kurs/' . $this->uid() )['body'];
		self::assertStringContainsString( 'ccap-code-hint', $room, 'course room offers the code for this course' );

		$document = LearningArea::page( $actor, 'code-einloesen', '', '', array( 'ccap_course' => $this->uid() ) );
		self::assertSame( array(), A11yDom::document_problems( $document ) );
		self::assertStringContainsString( 'assets/js/code-redeem.js', $document );
		$xpath = A11yDom::xpath( $document );
		self::assertSame( 1, $xpath->query( '//form[@class="ccap-redeem-form"][@method="post"]' )->length );
		self::assertSame( 1, $xpath->query( '//label[@for="ccap-code"]' )->length );
		self::assertSame( 'ccap-code-hint', $xpath->query( '//input[@id="ccap-code"]' )->item( 0 )->getAttribute( 'aria-describedby' ) );
		self::assertSame( 1, $xpath->query( '//input[@name="_wpnonce"]' )->length );
		self::assertMatchesRegularExpression( '/^[0-9a-f-]{36}$/', $xpath->query( '//input[@name="ccap_key"]' )->item( 0 )->getAttribute( 'value' ) );
		self::assertSame( $this->uid(), $xpath->query( '//input[@name="course_uid"]' )->item( 0 )->getAttribute( 'value' ) );
		self::assertSame( 'polite', $xpath->query( '//*[@id="ccap-redeem-result"]' )->item( 0 )->getAttribute( 'aria-live' ) );
		$form = $xpath->query( '//form[@class="ccap-redeem-form"]' )->item( 0 );
		foreach ( array_keys( CodeRedeemView::texts() ) as $key ) {
			self::assertNotSame( '', $form->getAttribute( 'data-ccap-msg-' . $key ), $key );
		}
		self::assertStringContainsString( 'Voucher course', $document, 'target course named' );

		// Access active: no code hint in the course room.
		GrantService::current()->grant_manual( Actor::user( $this->admin ), $this->learner, $this->course, wp_generate_uuid4(), 'Test fixture: manual grant' );
		self::assertStringNotContainsString( 'ccap-code-hint', $this->view( 'kurs/' . $this->uid() )['body'] );
		self::assertFileExists( dirname( __DIR__, 2 ) . '/assets/js/code-redeem.js' );
	}

	/**
	 * RUX-002 (E-600, E-279): no-JS redemption through the same service as
	 * R-52; PRG with a one-time message and the course link; the code is
	 * never stored or shown; the unlocked course appears with the same
	 * state as on "My learning"; exactly one access mail.
	 *
	 * @group RUX-002
	 */
	public function test_RUX_002_no_js_redeem_and_one_mail(): void {
		$this->connect();
		$this->redeemer->codes['GOOD-4711'] = 'grant';
		$location                           = $this->submit( 'GOOD-4711' );
		self::assertStringContainsString( 'ccap_status=done', $location );
		self::assertStringEndsWith( '#ccap-redeem-result', $location );
		self::assertCount( 1, $this->redeemer->calls, 'one redeemer call' );
		self::assertSame( $this->course, $this->redeemer->calls[0]['context']['course_id'] );

		$page = $this->view( 'code-einloesen', array( 'ccap_course' => $this->uid() ) )['body'];
		self::assertStringContainsString( 'Your code has been redeemed. You now have access to the course.', $page );
		self::assertStringContainsString( 'Go to the course “Voucher course”', $page );
		self::assertStringNotContainsString( 'GOOD-4711', $page, 'code never echoed' );
		self::assertStringContainsString( 'Courses unlocked with a code', $page );
		self::assertStringContainsString( 'Access active', $page );
		self::assertStringContainsString( 'tabindex="-1"></div>', $this->view( 'code-einloesen' )['body'], 'one-time message' );
		$home = $this->view( '' )['body'];
		self::assertStringContainsString( 'Access active', $home );
		self::assertSame( array(), $this->notices(), 'a direct grant needs no notice' );

		$db = Database::current();
		self::assertSame( 0, (int) $db->scalar( $db->prepare( 'SELECT COUNT(*) FROM `' . $db->wpdb()->options . '` WHERE option_value LIKE %s', '%GOOD-4711%' ) ), 'code not in options/transients' );
		self::assertCount( 1, $this->mails() );
		self::assertSame( array( 'access_granted' ), $this->notification_types() );

		// Errors: invalid code, expired nonce – translated text, no grant, no mail.
		$this->submit( 'NOPE-0000' );
		self::assertStringContainsString( 'This code cannot be redeemed. Please check your input.', $this->view( 'code-einloesen' )['body'] );
		$this->submit( 'GOOD-4711', null, true, 'invalid' );
		// PB-RV3-22: the error sits in the live region (no nested role=alert) and the field points at it.
		$body = $this->view( 'code-einloesen' )['body'];
		self::assertStringContainsString( '<p id="ccap-redeem-error" class="ccap-error">', $body );
		self::assertStringContainsString( 'aria-invalid="true" aria-describedby="ccap-redeem-error ccap-code-hint"', $body );
		self::assertStringNotContainsString( 'role="alert"', $body );
		self::assertCount( 2, $this->redeemer->calls, 'an invalid nonce never reaches the redeemer' );
		self::assertCount( 1, $this->mails() );
	}

	/**
	 * RUX-003 (E-600, E-500): double submit. The same form key twice (double
	 * click, reload of the post) reaches the redeemer once and answers
	 * `duplicate`; REST with the same key shares the stored answer; a new
	 * key for the same code is `duplicate` from the redeemer; a request still
	 * in progress gets its own text. One grant, one mail.
	 *
	 * @group RUX-003
	 */
	public function test_RUX_003_double_submit(): void {
		$this->connect();
		$this->redeemer->codes['GOOD-4711'] = 'grant';
		$key                                = wp_generate_uuid4();
		$this->submit( 'GOOD-4711', $key );
		$this->submit( 'GOOD-4711', $key );
		self::assertCount( 1, $this->redeemer->calls, 'second submit answered from the idempotency store' );
		$page = $this->view( 'code-einloesen' )['body'];
		self::assertStringContainsString( 'You have already redeemed this code.', $page );

		// The REST route (script path) with the same key shares the stored answer.
		wp_set_current_user( $this->learner );
		$rest = CodeRedeemRoutes::redeem( Actor::user( $this->learner ), 'GOOD-4711', $this->uid(), $key );
		self::assertSame( array( 'redeemed', 'duplicate' ), array( $rest['status'], $rest['code'] ) );
		self::assertCount( 1, $this->redeemer->calls );

		// New page load = new key: the redeemer itself recognises the code.
		$this->submit( 'GOOD-4711' );
		self::assertCount( 2, $this->redeemer->calls );
		self::assertStringContainsString( 'You have already redeemed this code.', $this->view( 'code-einloesen' )['body'] );

		// A parallel request with the same key that is still running.
		$db  = Database::current();
		$key = wp_generate_uuid4();
		$db->execute( $db->prepare( 'INSERT INTO `' . $db->table( 'ccap_request_idempotency' ) . "` (user_id, scope, idem_key, request_hash, status_code, created_at, expires_at) VALUES (%d, 'code_redeem', %s, %s, 0, %s, %s)", $this->learner, $key, hash( 'sha256', "GOOD-4711\n" . $this->uid() ), $db->now(), $db->now( 3600 ) ) );
		$this->submit( 'GOOD-4711', $key );
		self::assertStringContainsString( 'Your code is already being redeemed.', $this->view( 'code-einloesen' )['body'] );

		self::assertSame( 1, (int) $db->scalar( "SELECT COUNT(*) FROM `{$db->table( 'ccap_grant' )}` WHERE source_type = 'fake'" ) );
		self::assertCount( 1, $this->mails() );
	}

	/**
	 * RUX-004 (E-600, E-601, E-603): redeem → pending → active. The page and
	 * "My learning" agree (pending warning, state "Access pending", one
	 * notice); a repeat stays pending without a second grant; the
	 * confirmation flips both to active and sends exactly one mail, also
	 * when outbox deliveries are replayed or the source repeats itself.
	 *
	 * @group RUX-004
	 */
	public function test_RUX_004_redeem_pending_then_active(): void {
		$this->connect();
		$this->redeemer->codes['WAIT-0001'] = 'sync';
		$this->submit( 'WAIT-0001' );
		$page = $this->view( 'code-einloesen' )['body'];
		self::assertStringContainsString( 'Your code has been accepted and is being confirmed.', $page );
		self::assertStringContainsString( 'Access pending', $page, 'unlocked list shows the same state' );
		self::assertSame( array( 'pending' ), $this->notices() );
		$home = $this->view( '' )['body'];
		self::assertStringContainsString( 'Access pending', $home );
		self::assertSame( 1, substr_count( $home, 'data-ccap-notice=' ), 'one notice per course' );
		self::assertStringContainsString( 'is being confirmed', $home );
		self::assertSame( array(), $this->mails(), 'no mail while pending' );

		$this->submit( 'WAIT-0001' );
		self::assertStringContainsString( 'is being confirmed', $this->view( 'code-einloesen' )['body'] );
		$db = Database::current();
		self::assertSame( 1, (int) $db->scalar( "SELECT COUNT(*) FROM `{$db->table( 'ccap_grant' )}` WHERE source_type = 'fake'" ) );

		$reference = 'code:wait-0001:' . $this->learner;
		self::assertIsArray( $this->redeemer->advance( $reference, 'paid' ) );
		self::assertSame( array( 'confirmed' ), $this->notices() );
		$home = $this->view( '' )['body'];
		self::assertStringContainsString( 'Access active', $home );
		self::assertStringNotContainsString( 'Access pending', $home );
		self::assertStringContainsString( 'has been confirmed', $home );
		self::assertCount( 1, $this->mails() );

		// Replays: the same command again (inbox), the same revision again (stale), outbox redelivery.
		$this->redeemer->sync( $reference );
		self::assertTrue( GrantReconciler::current()->reconcile( $this->redeemer->source, $this->redeemer->source, $reference )['stale'] );
		$db->execute( 'UPDATE `' . $db->table( 'ccap_outbox_delivery' ) . "` SET status = 'pending', next_attempt_at = NULL WHERE subscriber_id = 'notification'" );
		self::assertCount( 1, $this->mails(), 'no second mail' );
		self::assertSame( array( 'access_granted' ), $this->notification_types() );

		// Redeeming again after confirmation: redeemed/duplicate, nothing new.
		$this->submit( 'WAIT-0001' );
		self::assertStringContainsString( 'You have already redeemed this code.', $this->view( 'code-einloesen' )['body'] );
		self::assertCount( 1, $this->mails() );
	}

	/**
	 * RUX-005 (E-601, E-603, E-136): payment dispute pauses and resumes the
	 * access without mails; the notice follows the state; activation,
	 * dispute and resumption before the outbox runs still give exactly one
	 * access mail (cause by correlation ID).
	 *
	 * @group RUX-005
	 */
	public function test_RUX_005_dispute_suspend_and_resume(): void {
		$this->connect();
		$this->redeemer->codes['WAIT-0002'] = 'sync';
		$this->submit( 'WAIT-0002' );
		$reference = 'code:wait-0002:' . $this->learner;
		// Everything happens before the first outbox run.
		$this->redeemer->advance( $reference, 'paid' );
		$this->redeemer->advance( $reference, 'disputed' );
		self::assertSame( array( 'suspended_dispute' ), $this->notices() );
		$home = $this->view( '' )['body'];
		self::assertStringContainsString( 'Access suspended', $home );
		self::assertStringContainsString( 'paused because the payment is being checked', $home );
		$room = $this->view( 'kurs/' . $this->uid() )['body'];
		self::assertStringContainsString( 'paused because the payment is being checked', $room );
		self::assertSame( 1, substr_count( $room, 'data-ccap-notice=' ) );
		$this->redeemer->advance( $reference, 'paid' );
		self::assertSame( array( 'resumed' ), $this->notices() );
		self::assertStringContainsString( 'is active again', $this->view( '' )['body'] );
		self::assertCount( 1, $this->mails(), 'exactly the activation mail, none for pause or resumption' );

		$this->redeemer->advance( $reference, 'disputed' );
		$this->redeemer->advance( $reference, 'paid' );
		self::assertCount( 1, $this->mails() );
		self::assertSame( array( 'access_granted' ), $this->notification_types() );
	}

	/**
	 * RUX-006 (E-601, E-29): refund ends the access with a notice and without
	 * a mail; access through another grant hides the "ended" notice (never
	 * contradicting the course state); a reversed refund restores the access
	 * with one notice and one mail; reason classification.
	 *
	 * @group RUX-006
	 */
	public function test_RUX_006_refund_revoke_and_reactivation(): void {
		$this->connect();
		$this->redeemer->codes['WAIT-0003'] = 'sync';
		$this->submit( 'WAIT-0003' );
		$reference = 'code:wait-0003:' . $this->learner;
		$this->redeemer->advance( $reference, 'paid' );
		self::assertCount( 1, $this->mails() );
		$this->redeemer->advance( $reference, 'refunded' );
		self::assertSame( array( 'revoked_refund' ), $this->notices() );
		$home = $this->view( '' )['body'];
		self::assertStringContainsString( 'No access', $home );
		self::assertStringContainsString( 'has ended because the purchase was refunded', $home );
		$room = $this->view( 'kurs/' . $this->uid() )['body'];
		self::assertStringContainsString( 'has ended because the purchase was refunded', $room );
		self::assertStringContainsString( 'ccap-code-hint', $room, 'the learner can redeem another code' );
		self::assertCount( 1, $this->mails(), 'no mail for the refund' );

		// Access through another grant: no "ended" notice next to "Access active".
		$manual = GrantService::current()->grant_manual( Actor::user( $this->admin ), $this->learner, $this->course, wp_generate_uuid4(), 'Test fixture: manual grant' );
		self::assertSame( array(), $this->notices() );
		GrantService::current()->transition( Actor::user( $this->admin ), $manual, 'revoked', 'admin_revoked', true );
		self::assertSame( array( 'revoked_refund' ), $this->notices(), 'the newest connector event decides again' );

		// Reversed refund (E-29, E-462): a new revision, one notice and one mail.
		$source                    = new LifecycleSource();
		$source->reactivate        = true;
		$source->reactivate_after  = array( 'source_withdrawn' );
		$source->reactivate_reason = 'refund_reversed';
		$second                    = (int) wp_insert_post(
			array(
				'post_type'   => 'ccap_course',
				'post_status' => 'publish',
				'post_title'  => 'Shop course',
			)
		);
		foreach ( array( 'running', 'withdrawn', 'running' ) as $status ) {
			$source->put(
				'order-1',
				array(
					'user_id' => $this->learner,
					'courses' => array( $second ),
					'status'  => $status,
				)
			);
			GrantReconciler::current()->reconcile( $source, $source, 'order-1' );
		}
		self::assertSame( array( 'reactivated' ), $this->notices( $second ) );
		self::assertStringContainsString( 'has been restored', $this->view( 'kurs/' . $this->uid( $second ) )['body'] );
		self::assertCount( 3, $this->mails(), 'voucher course, shop course, restored shop course' );
		self::assertSame( array( 'access_granted', 'access_granted', 'access_granted' ), $this->notification_types() );

		self::assertSame( 'revoked_chargeback', GrantNotices::kind( 'status_changed', 'active', 'revoked', 'chargeback_lost' ) );
		self::assertSame( 'revoked_refund', GrantNotices::kind( 'status_changed', 'suspended', 'revoked', 'item_refunded' ) );
		self::assertSame( 'revoked_cancelled', GrantNotices::kind( 'status_changed', 'active', 'revoked', 'voucher_voided' ) );
		self::assertSame( 'suspended_dispute', GrantNotices::kind( 'status_changed', 'active', 'suspended', 'payment_disputed' ) );
		self::assertSame( 'failed', GrantNotices::kind( 'status_changed', 'pending_confirmation', 'failed', 'pending_timeout' ) );
		self::assertNull( GrantNotices::kind( 'created', null, 'active', 'order_paid' ) );
		self::assertNull( GrantNotices::kind( 'status_changed', 'active', 'expired', 'validity_ended' ) );
	}

	/**
	 * RUX-007 (E-602, R0-40 §2.2): source-bound seat group. The owner sees
	 * where the places come from, read-only, and the change of the number
	 * of places; pause and end are explained; members get only the claim
	 * mail and a notice when the source pauses the group.
	 *
	 * @group RUX-007
	 */
	public function test_RUX_007_seat_group_from_a_source(): void {
		$owner  = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$source = new LifecycleSource();
		$group  = fn( string $status, int $seats ): array => array(
			'source_line'   => 'line1',
			'owner_user_id' => $owner,
			'name'          => 'Team seats',
			'seats'         => $seats,
			'targets'       => array( array( 'course_id' => $this->course ) ),
			'target_status' => $status,
			'reason_code'   => 'source_' . $status,
		);
		$apply  = function ( array $fields ) use ( $source ): void {
			$source->put( 'order-9', $fields );
			GrantReconciler::current()->reconcile( $source, $source, 'order-9' );
		};
		$apply(
			array(
				'user_id' => $owner,
				'courses' => array(),
				'status'  => 'running',
				'groups'  => array( $group( 'active', 5 ) ),
			)
		);
		$db  = Database::current();
		$id  = (int) $db->scalar( "SELECT id FROM `{$db->table( 'ccap_group' )}` WHERE source_type = 'lifecycle'" );
		$uid = (string) $db->scalar( $db->prepare( "SELECT uid FROM `{$db->table( 'ccap_group' )}` WHERE id = %d", $id ) );
		self::assertGreaterThan( 0, $id );
		self::assertSame( array(), GroupsView::source( $id, $uid ), 'source group without a change yet' );

		$list = $this->view( 'gruppen', array(), $owner )['body'];
		self::assertStringContainsString( 'Places from a purchase', $list );
		self::assertStringContainsString( '5 of 5 places free', $list );
		$detail = LearningArea::page( Actor::user( $owner ), 'gruppen/' . $uid );
		self::assertSame( array(), A11yDom::document_problems( $detail ) );
		self::assertStringContainsString( 'The places of this group come from a purchase.', $detail );
		self::assertStringNotContainsString( 'name="seats"', $detail, 'no way to change the number of places' );

		// A member joins: only the claim mail.
		$token = GroupService::current()->rotate_link( Actor::user( $owner ), $id );
		wp_set_current_user( $this->learner );
		GroupService::current()->claim( Actor::user( $this->learner ), $token );
		self::assertCount( 1, $this->mails() );
		self::assertSame( array( 'seat_claimed' ), $this->notification_types() );

		// The source reduces the places 5 → 3: shown read-only with date and numbers.
		$apply( array( 'groups' => array( $group( 'active', 3 ) ) ) );
		$detail = $this->view( 'gruppen/' . $uid, array(), $owner )['body'];
		self::assertStringContainsString( 'the number of places changed from 5 to 3', $detail );
		self::assertStringContainsString( 'open invitations were withdrawn first', $detail );
		self::assertStringContainsString( '2 of 3 places free', $detail );

		// The source pauses the group (dispute): owner and member see it, no mail.
		$apply( array( 'groups' => array( $group( 'suspended', 3 ) ) ) );
		$detail = $this->view( 'gruppen/' . $uid, array(), $owner )['body'];
		self::assertStringContainsString( 'The purchase of these places is paused', $detail );
		self::assertStringContainsString( 'This group is not active.', $detail );
		self::assertSame( array( 'suspended_group' ), $this->notices() );
		self::assertStringContainsString( 'Access suspended', $this->view( '' )['body'] );
		$apply( array( 'groups' => array( $group( 'active', 3 ) ) ) );
		self::assertSame( array( 'resumed' ), $this->notices() );
		$apply( array( 'groups' => array( $group( 'revoked', 3 ) ) ) );
		self::assertSame( array( 'revoked_group' ), $this->notices() );
		self::assertStringContainsString( 'The purchase of these places has ended', $this->view( 'gruppen/' . $uid, array(), $owner )['body'] );
		self::assertCount( 1, $this->mails(), 'no access mails for seat changes (N-03 only)' );

		// A group of the administration has no source note.
		$manual = GroupService::current()->create( Actor::user( $this->admin ), $owner, 'Admin team', 2, array( array( 'course_id' => $this->course ) ), wp_generate_uuid4() );
		self::assertNull( GroupsView::source( $manual, (string) $db->scalar( $db->prepare( "SELECT uid FROM `{$db->table( 'ccap_group' )}` WHERE id = %d", $manual ) ) ) );
	}

	/**
	 * RUX-008 (E-601): time windows and the failed end; notices never
	 * repeat for a course and are not shown to other learners.
	 *
	 * @group RUX-008
	 */
	public function test_RUX_008_windows_failed_and_isolation(): void {
		$this->connect();
		$this->redeemer->codes['WAIT-0004'] = 'sync';
		$this->submit( 'WAIT-0004' );
		$db     = Database::current();
		$events = $db->table( 'ccap_grant_event' );
		$db->execute( $db->prepare( "UPDATE `{$events}` SET created_at = %s", gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) ) );
		self::assertSame( array( 'pending' ), $this->notices(), 'waiting notices stay while the state lasts' );

		// The reservation is given up (E-503): failed, shown for 30 days.
		$grant = (int) $db->scalar( "SELECT id FROM `{$db->table( 'ccap_grant' )}` WHERE source_type = 'fake'" );
		GrantService::current()->transition( Actor::connector( 'fake-codes' ), $grant, 'failed', 'pending_timeout' );
		self::assertSame( array( 'failed' ), $this->notices() );
		self::assertStringContainsString( 'could not be confirmed', $this->view( '' )['body'] );
		$db->execute( $db->prepare( "UPDATE `{$events}` SET created_at = %s WHERE to_status = 'failed'", gmdate( 'Y-m-d H:i:s', time() - ( GrantNotices::ENDED_DAYS + 1 ) * DAY_IN_SECONDS ) ) );
		self::assertSame( array(), $this->notices(), 'ended notices expire' );

		// Another learner never sees them; a manual (non-connector) change is no notice.
		$other = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		self::assertSame( array(), GrantNotices::for_learner( Actor::user( $other ) ) );
		$manual = GrantService::current()->grant_manual( Actor::user( $this->admin ), $other, $this->course, wp_generate_uuid4(), 'Test fixture: manual grant' );
		GrantService::current()->transition( Actor::user( $this->admin ), $manual, 'suspended', 'admin', true );
		self::assertSame( array(), GrantNotices::for_learner( Actor::user( $other ) ) );
		self::assertSame( 'positive', GrantNotices::tone( 'reactivated' ) );
		self::assertFalse( GrantNotices::consistent( 'ended', 'revoked', 'active' ) );
		self::assertTrue( GrantNotices::consistent( 'paused', 'suspended', 'suspended' ) );
	}

	/**
	 * RUX-009 (E-603, NTF-008): one mail per grant state change from a
	 * connector, idempotent by event and correlation ID – repeated commands,
	 * replayed deliveries and repeated `record_event()` of the same envelope
	 * create no second row; two courses of one redemption give two mails.
	 *
	 * @group RUX-009
	 */
	public function test_RUX_009_mail_dedupe(): void {
		$this->connect();
		$second                             = (int) wp_insert_post(
			array(
				'post_type'   => 'ccap_course',
				'post_status' => 'publish',
				'post_title'  => 'Bundle course',
			)
		);
		$this->redeemer->codes['WAIT-0005'] = 'sync';
		$this->submit( 'WAIT-0005' );
		$reference = 'code:wait-0005:' . $this->learner;
		$lines     = array(
			array(
				'line'    => '1',
				'targets' => array( array( 'course_id' => $this->course ), array( 'course_id' => $second ) ),
			),
		);
		$this->redeemer->advance( $reference, 'pending', array( 'lines' => $lines ) );
		$this->redeemer->advance( $reference, 'paid' );
		self::assertCount( 2, $this->mails(), 'one mail per course' );

		$db       = Database::current();
		$envelope = json_decode( (string) $db->scalar( 'SELECT payload FROM `' . $db->table( 'ccap_outbox_event' ) . "` WHERE event_type = 'access.changed' ORDER BY id DESC LIMIT 1" ), true );
		self::assertIsArray( $envelope );
		self::assertSame( 0, NotificationService::current()->record_event( $envelope ), 'same envelope, no new row' );
		$correlations = array_values( array_unique( array_map( 'strval', $db->wpdb()->get_col( "SELECT correlation_id FROM `{$db->table( 'ccap_notification' )}` WHERE type = 'access_granted'" ) ) ) );
		self::assertCount( 1, $correlations, 'both mails carry the correlation of the confirming command' );
		self::assertSame( $correlations[0], (string) $envelope['correlation_id'] );

		$this->redeemer->sync( $reference );
		$db->execute( 'UPDATE `' . $db->table( 'ccap_outbox_delivery' ) . "` SET status = 'pending', next_attempt_at = NULL" );
		self::assertCount( 2, $this->mails() );
		self::assertSame( array( 'access_granted', 'access_granted' ), $this->notification_types() );
	}
}
