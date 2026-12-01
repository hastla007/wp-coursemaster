<?php
/**
 * R3-17: Workflow Captain fallback and responsibility boundaries – native
 * flows stay intact when the flow owner is missing, expired, disabled,
 * incompatible or failing; handover only after operator acceptance and a
 * per-occurrence claim; never a double or lost mail.
 *
 * Test catalogue FLW-001…FLW-012, documented in docs/r3/R3-17-nachweis.md.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Access\GrantService;
use CourseCaptain\Connector\ConnectorClient;
use CourseCaptain\Connector\ConnectorHealth;
use CourseCaptain\Connector\ConnectorRegistry;
use CourseCaptain\Connector\FlowOwnership;
use CourseCaptain\Contract\Api;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Event\OutboxDispatcher;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Notification\NotificationService;
use CourseCaptain\Ops\ConnectorScreen;
use CourseCaptain\Ops\OpsCommand;
use CourseCaptain\Ops\OpsScreen;
use CourseCaptain\Ops\ProviderStatus;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Roles;
use CourseCaptain\Storage\Database;
use CourseCaptain\Tests\Support\FakeFlowOwner;
use WP_Error;

/**
 * Real tables and the real send queue; mails go into a sink; the flow owner is a test double.
 *
 * @group R3-17
 * @group connectors
 */
final class FlowHandoverTest extends SchemaTestCase {

	private const WF = 'workflow-captain';

	/**
	 * Admin.
	 *
	 * @var int
	 */
	private int $admin;

	/**
	 * Course.
	 *
	 * @var int
	 */
	private int $course;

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
		delete_option( ConnectorHealth::PAUSE_OPTION );
		delete_option( FlowOwnership::OPTION );
		$this->admin  = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->course = (int) wp_insert_post(
			array(
				'post_type'   => 'ccap_course',
				'post_status' => 'publish',
				'post_title'  => 'Handover course',
				'post_author' => $this->admin,
			)
		);
		PolicyService::flush();
		$this->sink = array();
		add_filter( 'pre_wp_mail', array( $this, 'catch_mail' ), 10, 2 );
	}

	/**
	 * Clean up.
	 */
	public function tear_down(): void {
		remove_filter( 'pre_wp_mail', array( $this, 'catch_mail' ), 10 );
		ConnectorRegistry::reset();
		remove_all_actions( 'course_captain_register_connectors_v1' );
		delete_option( ConnectorHealth::PAUSE_OPTION );
		delete_option( FlowOwnership::OPTION );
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
	 * Register (a new request when $fresh) and optionally enable a flow owner.
	 *
	 * @param FakeFlowOwner $owner  Connector.
	 * @param bool          $enable Operator opt-in.
	 * @param bool          $fresh  Simulate a new request (registry reset).
	 * @return FakeFlowOwner
	 */
	private function connect( FakeFlowOwner $owner, bool $enable = true, bool $fresh = false ): FakeFlowOwner {
		if ( $fresh ) {
			ConnectorRegistry::reset();
		}
		$client = ConnectorRegistry::instance()->register( $owner );
		self::assertInstanceOf( ConnectorClient::class, $client );
		$owner->client = $client;
		if ( $enable ) {
			ConnectorRegistry::instance()->enable( Actor::cli(), $owner->id );
		}
		return $owner;
	}

	/**
	 * Connected and accepted flow owner for `mail.access_granted`.
	 *
	 * @param string $mode Mode of the double.
	 * @return FakeFlowOwner
	 */
	private function handed_over( string $mode = 'claim' ): FakeFlowOwner {
		$owner       = $this->connect( new FakeFlowOwner() );
		$owner->mode = $mode;
		self::assertSame( 'updated', FlowOwnership::accept( Actor::cli(), self::WF, 'mail.access_granted' )['code'] );
		return $owner;
	}

	/**
	 * Manual grant for a new learner (fires `access.changed` → mail `access_granted`).
	 *
	 * @return int Learner.
	 */
	private function grant(): int {
		$user = (int) self::factory()->user->create( array( 'user_email' => 'flw-' . strtolower( wp_generate_password( 8, false ) ) . '@example.org' ) );
		GrantService::current()->grant_manual( Actor::user( $this->admin ), $user, $this->course, wp_generate_uuid4(), 'Test fixture: manual grant' );
		return $user;
	}

	/**
	 * Make every waiting delivery and mail row due now.
	 *
	 * @return void
	 */
	private static function due(): void {
		$db = Database::current();
		$db->execute( 'UPDATE `' . $db->table( 'ccap_outbox_delivery' ) . "` SET next_attempt_at = NULL WHERE status = 'pending'" );
		$db->execute( 'UPDATE `' . $db->table( 'ccap_notification' ) . "` SET next_attempt_at = NULL WHERE status IN ('queued', 'retry_wait')" );
	}

	/**
	 * Dispatch the outbox, then run the send queue.
	 *
	 * @return void
	 */
	private static function pump(): void {
		self::due();
		for ( $i = 0; $i < 3; $i++ ) {
			OutboxDispatcher::current()->dispatch();
		}
		NotificationService::current()->process_queue();
	}

	/**
	 * `access_granted` rows.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function rows(): array {
		$db = Database::current();
		return $db->rows( 'SELECT * FROM `' . $db->table( 'ccap_notification' ) . "` WHERE type = 'access_granted' ORDER BY id" );
	}

	/**
	 * Event ID of the only `access_granted` row.
	 *
	 * @return string
	 */
	private static function event_id(): string {
		$rows = self::rows();
		self::assertCount( 1, $rows );
		return (string) $rows[0]['event_uuid'];
	}

	/**
	 * Delivery status of the flow owner for an event.
	 *
	 * @param string $event Event ID.
	 * @return string|null
	 */
	private static function delivery( string $event ): ?string {
		$db = Database::current();
		return $db->scalar( $db->prepare( 'SELECT status FROM `' . $db->table( 'ccap_outbox_delivery' ) . '` WHERE event_uuid = %s AND subscriber_id = %s', $event, 'connector:' . self::WF ) );
	}

	/**
	 * Expect a CourseException code.
	 *
	 * @param callable $call Call.
	 * @param string   $code Code.
	 * @return CourseException
	 */
	private static function rejected( callable $call, string $code ): CourseException {
		try {
			$call();
		} catch ( CourseException $e ) {
			self::assertSame( $code, $e->error_code );
			return $e;
		}
		self::fail( 'expected ' . $code );
	}

	/**
	 * FLW-001: without acceptance the core performs the flow natively even
	 * though a flow owner is connected (supplementary mode); the owner gets
	 * the event, but cannot claim; the declaration shows as "proposed".
	 *
	 * @group FLW-001
	 */
	public function test_FLW_001_native_by_default(): void {
		$owner = $this->connect( new FakeFlowOwner() );
		$this->grant();
		self::pump();
		self::assertCount( 1, $this->sink, 'native mail' );
		$row = self::rows()[0];
		self::assertSame( 'sent', $row['status'] );
		self::assertNull( $row['reason_code'], 'no takeover involved' );
		self::assertCount( 1, $owner->received, 'supplementary: the owner still receives the event' );
		self::assertSame( array( 'ccap_integration_state_invalid' ), $owner->outcomes );
		self::assertSame( array(), $owner->sent );
		$claims = FlowOwnership::claims( ConnectorRegistry::instance(), self::WF );
		self::assertSame( 'proposed', $claims[0]['state'] );
		self::assertSame( 'not_accepted', $claims[0]['reason'] );
		self::assertFalse( $claims[0]['effective'] );
		self::assertNull( FlowOwnership::decision( 'mail.access_granted' )['owner'] );
		self::assertTrue( ( new Api() )->supports( 'connectors.flow_owner.v1' ) );
	}

	/**
	 * FLW-002: handover on – the owner claims, the core stays silent; replays
	 * of the delivery and repeated claims never send twice on either side.
	 *
	 * @group FLW-002
	 */
	public function test_FLW_002_handover_on_exactly_once(): void {
		$owner = $this->handed_over();
		$this->grant();
		self::pump();
		self::assertCount( 0, $this->sink, 'no native mail' );
		$row = self::rows()[0];
		self::assertSame( 'suppressed', $row['status'] );
		self::assertSame( FlowOwnership::REASON_HANDED, $row['reason_code'] );
		self::assertSame( 'connector:' . self::WF, $row['lock_owner'] );
		$event = (string) $row['event_uuid'];
		self::assertSame( array( 'mail.access_granted:' . $event ), $owner->sent );
		self::assertSame( array( 'claimed' ), $owner->outcomes );
		// Replay of the delivery (at-least-once) and a direct repeat: idempotent.
		OutboxDispatcher::current()->replay( Actor::user( $this->admin ), $event, true, 'Ticket 1: replay test' );
		self::pump();
		self::assertSame( 'already_claimed', $owner->run( 'mail.access_granted', $event ) );
		self::assertSame( array( 'mail.access_granted:' . $event ), $owner->sent );
		self::assertCount( 0, $this->sink );
		self::assertCount( 1, self::rows(), 'one row per occurrence' );
		$result = $owner->client->claim_flow( 'mail.access_granted', $event );
		self::assertIsArray( $result );
		self::assertSame( 'connector', $result['owner'] );
		self::assertSame( '1.0', $result['schema_version'] );
		// Diagnostics and audit.
		$claims = FlowOwnership::claims( ConnectorRegistry::instance(), self::WF );
		self::assertSame( 'accepted', $claims[0]['state'] );
		self::assertTrue( $claims[0]['effective'] );
		self::assertSame( 'cli', $claims[0]['by_role'] );
		$record = ProviderStatus::one( Actor::cli(), self::WF );
		self::assertSame( $claims, $record['ownership_claims'] );
		$db = Database::current();
		self::assertSame( 1, (int) $db->scalar( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_audit_log' ) . "` WHERE action = 'integration.flow_accepted'" ) );
		self::assertSame( 'unchanged', FlowOwnership::accept( Actor::cli(), self::WF, 'mail.access_granted' )['code'] );
	}

	/**
	 * FLW-003: handover off mid-flight – a waiting occurrence is sent natively
	 * right after the withdrawal; the owner can no longer claim it.
	 *
	 * @group FLW-003
	 */
	public function test_FLW_003_withdraw_mid_flight(): void {
		$owner = $this->handed_over( 'ignore' );
		$this->grant();
		self::pump();
		self::assertCount( 0, $this->sink, 'waits for the claim' );
		$row = self::rows()[0];
		self::assertSame( 'retry_wait', $row['status'] );
		self::assertSame( FlowOwnership::REASON_PENDING, $row['reason_code'] );
		self::assertSame( 0, (int) $row['attempts'], 'waiting is no attempt' );
		self::assertNotFalse( wp_next_scheduled( \CourseCaptain\Kernel\CronHooks::TASK_CONTINUE, array( NotificationService::TASK, 0 ) ) );
		$out = FlowOwnership::withdraw( Actor::cli(), self::WF, 'mail.access_granted' );
		self::assertSame( array( 'mail.access_granted' ), $out['withdrawn'] );
		self::assertNull( self::rows()[0]['next_attempt_at'], 'due right away' );
		NotificationService::current()->process_queue();
		self::assertCount( 1, $this->sink, 'native mail after the withdrawal' );
		self::assertSame( 'sent', self::rows()[0]['status'] );
		self::assertSame( 'ccap_integration_state_invalid', $owner->run( 'mail.access_granted', self::event_id() ) );
		self::assertSame( array(), $owner->sent );
		self::assertSame( 'unchanged', FlowOwnership::withdraw( Actor::cli(), self::WF, 'mail.access_granted' )['code'] );
	}

	/**
	 * FLW-004: the flow owner disappears (licence expired, add-on deactivated:
	 * nothing registers) → native fallback; when it comes back its pending
	 * delivery arrives, but the claim says `native` – no second mail.
	 *
	 * @group FLW-004
	 */
	public function test_FLW_004_owner_missing_or_expired(): void {
		$owner = $this->handed_over( 'throw' );
		$this->grant();
		self::pump();
		self::assertCount( 0, $this->sink );
		$event = self::event_id();
		self::assertSame( 'pending', self::delivery( $event ), 'retry pending' );
		// Next request: the Pro add-on is gone (licence expired).
		ConnectorRegistry::reset();
		self::pump();
		self::assertCount( 1, $this->sink, 'native fallback' );
		$row = self::rows()[0];
		self::assertSame( 'sent', $row['status'] );
		self::assertSame( 'fallback:not_registered', $row['reason_code'] );
		self::assertSame( 'pending', self::delivery( $event ), 'the enabled but absent connector keeps its delivery (E-620)' );
		self::assertSame( 'not_registered', FlowOwnership::claims( ConnectorRegistry::instance(), self::WF )[0]['reason'] );
		// The add-on returns (licence renewed): the delivery arrives, the claim is refused.
		$owner->mode = 'claim';
		$this->connect( $owner, false, true );
		self::pump();
		self::assertSame( 'delivered', self::delivery( $event ) );
		self::assertSame( 'native', end( $owner->outcomes ) );
		self::assertSame( array(), $owner->sent );
		self::assertCount( 1, $this->sink, 'still one mail' );
		// New occurrences are handed over again without a new acceptance.
		$this->grant();
		self::pump();
		self::assertCount( 1, $this->sink );
		self::assertCount( 1, $owner->sent );
	}

	/**
	 * FLW-005: the operator disables the connector → every acceptance ends
	 * (audited), native flows run; after re-enabling the flow is only
	 * "proposed" again.
	 *
	 * @group FLW-005
	 */
	public function test_FLW_005_disable_ends_handover(): void {
		$owner = $this->handed_over( 'ignore' );
		$this->grant();
		self::pump();
		self::assertCount( 0, $this->sink );
		ConnectorRegistry::instance()->disable( Actor::cli(), self::WF, 'Switching back' );
		self::assertSame( array(), FlowOwnership::accepted() );
		NotificationService::current()->process_queue();
		self::assertCount( 1, $this->sink, 'native mail after the opt-out' );
		$db = Database::current();
		self::assertSame( 1, (int) $db->scalar( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_audit_log' ) . "` WHERE action = 'integration.flow_withdrawn' AND context LIKE '%disabled%'" ) );
		ConnectorRegistry::instance()->enable( Actor::cli(), self::WF );
		$claims = FlowOwnership::claims( ConnectorRegistry::instance(), self::WF );
		self::assertSame( 'proposed', $claims[0]['state'] );
		$this->grant();
		self::pump();
		self::assertCount( 2, $this->sink, 'still native until accepted again' );
		self::assertSame( array(), $owner->sent );
		self::rejected( fn() => FlowOwnership::accept( Actor::cli(), self::WF, 'mail.access_expired' ), 'ccap_integration_state_invalid' );
	}

	/**
	 * FLW-006: version handshake – a connector update to an incompatible
	 * contract range or flow major falls back natively mid-flight; minors
	 * are tolerated; invalid declarations never reject the registration
	 * but are listed; `flow_owner` needs the interface and `event_subscriber`.
	 *
	 * @group FLW-006
	 */
	public function test_FLW_006_version_handshake(): void {
		$owner = $this->handed_over( 'ignore' );
		$this->grant();
		self::pump();
		self::assertCount( 0, $this->sink );
		// Update of the connector to a contract range that excludes this core.
		$owner->range = '>=0.2 <2.0';
		$this->connect( $owner, false, true );
		self::assertSame( 'incompatible', FlowOwnership::decision( 'mail.access_granted' )['reason'] );
		self::due();
		NotificationService::current()->process_queue();
		self::assertCount( 1, $this->sink );
		self::assertSame( 'fallback:incompatible', self::rows()[0]['reason_code'] );
		// Back to a compatible range, but the flow major changed.
		$owner->range = '>=0.1 <2.0';
		$owner->flows = array( 'mail.access_granted' => '2' );
		$this->connect( $owner, false, true );
		self::assertSame( 'incompatible_flow_version', FlowOwnership::decision( 'mail.access_granted' )['reason'] );
		$this->grant();
		self::pump();
		self::assertCount( 2, $this->sink );
		// A minor of the flow contract is fine.
		$owner->flows = array(
			'mail.access_granted'  => '1.4',
			'mail.seat_invitation' => '1',
			'mail.nonsense'        => '1',
			'Bad Key!'             => '1',
		);
		$this->connect( $owner, false, true );
		self::assertSame( 'ok', FlowOwnership::decision( 'mail.access_granted' )['reason'] );
		$declared = FlowOwnership::declared( ConnectorRegistry::instance(), self::WF );
		self::assertSame( array( 'mail.access_granted' ), $declared['flows'] );
		self::assertSame( 'native_only', $declared['ignored']['mail.seat_invitation'] );
		self::assertSame( 'unknown_flow', $declared['ignored']['mail.nonsense'] );
		self::assertSame( 'invalid_key', $declared['ignored']['badkey'] );
		$states = array_column( FlowOwnership::claims( ConnectorRegistry::instance(), self::WF ), 'state', 'flow' );
		self::assertSame( 'rejected', $states['mail.seat_invitation'] );
		self::rejected( fn() => FlowOwnership::accept( Actor::cli(), self::WF, 'mail.seat_invitation' ), 'ccap_invalid_param' );
		// Registration rules.
		$registry = ConnectorRegistry::instance();
		$bad      = $registry->register( new FakeFlowOwner( 'wf-no-events', '>=0.1 <2.0', array(), array( 'flow_owner' ) ) );
		self::assertInstanceOf( WP_Error::class, $bad );
		self::assertSame( 'invalid_capabilities', $bad->get_error_data()['reason'] ?? $registry->rejected()[0]['error_class'] );
		$plain = new \CourseCaptain\Tests\Support\FakeConnector( 'plain-shop', '>=0.1 <2.0', 'active', array( 'event_subscriber', 'flow_owner' ) );
		self::assertInstanceOf( WP_Error::class, $registry->register( $plain ) );
		// Partner of the owner deactivated → native.
		$owner->partner = 'installed';
		$this->connect( $owner, false, true );
		self::assertSame( 'partner_inactive', FlowOwnership::decision( 'mail.access_granted' )['reason'] );
	}

	/**
	 * FLW-006 with R3-19 (E-660): a partner version outside the range the
	 * flow owner declares (`active_incompatible/version_too_low|high`) is
	 * an incompatible owner, too – the core falls back natively mid-flight
	 * with `fallback:incompatible` and resumes waiting once the range fits.
	 *
	 * @group FLW-006
	 */
	public function test_FLW_006_partner_version_range_falls_back(): void {
		$owner = $this->handed_over( 'ignore' );
		$this->grant();
		self::pump();
		self::assertCount( 0, $this->sink );
		// Partner 2.0.0 is too old for the owner.
		$owner->required = '>=2.1.0 <3.0';
		$this->connect( $owner, false, true );
		$shake = ConnectorRegistry::instance()->handshake( self::WF );
		self::assertSame( ConnectorRegistry::ACTIVE_INCOMPATIBLE, $shake['state'] );
		self::assertSame( 'version_too_low', $shake['reason'] );
		self::assertSame( 'incompatible', FlowOwnership::decision( 'mail.access_granted' )['reason'] );
		self::assertNull( FlowOwnership::decision( 'mail.access_granted' )['owner'] );
		$claims = array_column( FlowOwnership::claims( ConnectorRegistry::instance(), self::WF ), null, 'flow' );
		self::assertSame( 'accepted', $claims['mail.access_granted']['state'] );
		self::assertFalse( $claims['mail.access_granted']['effective'] );
		self::assertSame( 'incompatible', $claims['mail.access_granted']['reason'] );
		self::due();
		NotificationService::current()->process_queue();
		self::assertCount( 1, $this->sink );
		self::assertSame( 'fallback:incompatible', self::rows()[0]['reason_code'] );
		// Partner 2.0.0 is too new for the owner: the next mail is native, too.
		$owner->required = '>=1.0 <2.0';
		$this->connect( $owner, false, true );
		$shake = ConnectorRegistry::instance()->handshake( self::WF );
		self::assertSame( 'version_too_high', $shake['reason'] );
		self::assertSame( 'incompatible', FlowOwnership::decision( 'mail.access_granted' )['reason'] );
		$this->grant();
		self::pump();
		self::assertCount( 2, $this->sink );
		self::assertSame( 'fallback:incompatible', self::rows()[1]['reason_code'] );
		// A fitting range makes the accepted takeover effective again.
		$owner->required = '>=2.0 <3.0';
		$this->connect( $owner, false, true );
		self::assertSame( 'ok', FlowOwnership::decision( 'mail.access_granted' )['reason'] );
	}

	/**
	 * FLW-007: retry after failure – a failing delivery keeps the core
	 * waiting; the retry succeeds and claims; a permanently failed delivery
	 * makes the core send at once, and a late claim is refused.
	 *
	 * @group FLW-007
	 */
	public function test_FLW_007_retry_and_dead_delivery(): void {
		$owner = $this->handed_over( 'throw' );
		$this->grant();
		self::pump();
		$event = self::event_id();
		self::assertSame( 'pending', self::delivery( $event ) );
		self::assertSame( 'retry_wait', self::rows()[0]['status'] );
		$owner->mode = 'claim';
		self::pump();
		self::assertSame( 'delivered', self::delivery( $event ) );
		self::assertSame( array( 'claimed' ), $owner->outcomes );
		self::assertCount( 0, $this->sink, 'no native mail after the successful retry' );
		// Permanent failure of the next occurrence.
		$owner->mode = 'permanent';
		$this->grant();
		self::pump();
		self::assertCount( 1, $this->sink, 'native mail once the delivery failed for good' );
		$rows = self::rows();
		self::assertSame( 'fallback:delivery_failed', $rows[1]['reason_code'] );
		$owner->mode = 'claim';
		self::assertSame( 'native', $owner->run( 'mail.access_granted', (string) $rows[1]['event_uuid'] ) );
		self::assertCount( 1, $owner->sent );
	}

	/**
	 * FLW-008: decline hands the occurrence back at once; grace expiry and
	 * a missing delivery row also send natively; a late claim is refused.
	 *
	 * @group FLW-008
	 */
	public function test_FLW_008_decline_grace_and_no_delivery(): void {
		$owner = $this->handed_over( 'decline' );
		$this->grant();
		self::pump();
		self::assertSame( array( 'declined' ), $owner->outcomes );
		self::assertCount( 1, $this->sink );
		self::assertSame( 'fallback:declined', self::rows()[0]['reason_code'] );
		// Grace: delivered but never claimed.
		$owner->mode = 'ignore';
		$this->grant();
		self::pump();
		self::assertCount( 1, $this->sink );
		$db  = Database::current();
		$row = self::rows()[1];
		$db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_notification' ) . '` SET created_at = %s WHERE id = %d', $db->now( -FlowOwnership::GRACE - 60 ), (int) $row['id'] ) );
		self::pump();
		self::assertCount( 2, $this->sink );
		self::assertSame( 'fallback:grace_expired', self::rows()[1]['reason_code'] );
		self::assertSame( 'native', $owner->run( 'mail.access_granted', (string) $row['event_uuid'] ) );
		// No delivery row for the owner (event recorded before the subscription existed).
		$owner->events = array();
		$this->connect( $owner, false, true );
		self::assertSame( 'not_subscribed', FlowOwnership::decision( 'mail.access_granted' )['reason'] );
		$owner->events = array( 'access.changed' => '1' );
		$this->connect( $owner, false, true );
		$db->execute( $db->prepare( 'DELETE FROM `' . $db->table( 'ccap_outbox_delivery' ) . '` WHERE subscriber_id = %s', 'connector:' . self::WF ) );
		$user = $this->grant();
		$db->execute( $db->prepare( 'DELETE FROM `' . $db->table( 'ccap_outbox_delivery' ) . '` WHERE subscriber_id = %s', 'connector:' . self::WF ) );
		self::pump();
		self::assertCount( 3, $this->sink );
		self::assertSame( 'fallback:no_delivery', self::rows()[2]['reason_code'] );
		self::assertGreaterThan( 0, $user );
		self::assertCount( 0, $owner->sent );
	}

	/**
	 * FLW-009: pause and `failed` halt the owner → native; a claim before the
	 * native subscriber ran creates the row and wins; a row the core is
	 * sending or may have sent (`unknown`) cannot be claimed.
	 *
	 * @group FLW-009
	 */
	public function test_FLW_009_pause_races_and_unknown(): void {
		$owner = $this->handed_over( 'ignore' );
		// Claim before the internal subscriber created the row.
		$this->grant();
		$db    = Database::current();
		$event = (string) $db->scalar( $db->prepare( 'SELECT event_uuid FROM `' . $db->table( 'ccap_outbox_delivery' ) . '` WHERE subscriber_id = %s ORDER BY id DESC LIMIT 1', 'connector:' . self::WF ) );
		self::assertSame( array(), self::rows() );
		self::assertSame( 'claimed', $owner->run( 'mail.access_granted', $event ) );
		self::pump();
		self::assertCount( 1, self::rows(), 'the native subscriber adds no second row' );
		self::assertCount( 0, $this->sink );
		// Native lease running → claim refused; `unknown` → refused.
		$this->grant();
		self::pump();
		$row = self::rows()[1];
		$db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_notification' ) . "` SET status = 'sending', lock_owner = 'x', locked_until = %s WHERE id = %d", $db->now( 600 ), (int) $row['id'] ) );
		self::assertSame( 'native', $owner->run( 'mail.access_granted', (string) $row['event_uuid'] ) );
		$db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_notification' ) . "` SET status = 'unknown' WHERE id = %d", (int) $row['id'] ) );
		self::assertSame( 'native', $owner->run( 'mail.access_granted', (string) $row['event_uuid'] ) );
		// Pause → halted → native.
		\CourseCaptain\Ops\ConnectorRecovery::current()->pause( Actor::cli(), self::WF, 'Maintenance of the workflow engine' );
		ConnectorRegistry::reset();
		$this->connect( $owner, false );
		self::assertSame( 'halted', FlowOwnership::decision( 'mail.access_granted' )['reason'] );
		$this->grant();
		self::pump();
		self::assertCount( 1, $this->sink );
		self::assertSame( 'fallback:halted', self::rows()[2]['reason_code'] );
		self::assertSame( 'ccap_integration_state_invalid', $owner->run( 'mail.access_granted', (string) self::rows()[2]['event_uuid'] ) );
		self::assertSame( array( 'mail.access_granted:' . $event ), $owner->sent );
	}

	/**
	 * FLW-010: claim validation – unknown flow, bad event ID, wrong event,
	 * unknown event, decision; other connectors cannot claim; second owner
	 * of the same flow is a conflict.
	 *
	 * @group FLW-010
	 */
	public function test_FLW_010_claim_validation_and_single_owner(): void {
		$owner = $this->handed_over( 'ignore' );
		$this->grant();
		self::pump();
		$event  = self::event_id();
		$client = $owner->client;
		self::assertInstanceOf( ConnectorClient::class, $client );
		foreach (
			array(
				array( 'mail.nonsense', $event, 'take', 'ccap_invalid_param' ),
				array( 'mail.access_granted', 'not-a-uuid', 'take', 'ccap_invalid_param' ),
				array( 'mail.access_granted', $event, 'maybe', 'ccap_invalid_param' ),
				array( 'mail.access_granted', wp_generate_uuid4(), 'take', 'ccap_not_found' ),
			) as $case
		) {
			$result = $client->claim_flow( $case[0], $case[1], $case[2] );
			self::assertInstanceOf( WP_Error::class, $result );
			self::assertSame( $case[3], $result->get_error_code() );
			self::assertArrayHasKey( 'correlation_id', (array) $result->get_error_data() );
		}
		$grant_event = (string) Database::current()->scalar( 'SELECT event_uuid FROM `' . Database::current()->table( 'ccap_outbox_event' ) . "` WHERE event_type = 'grant.created' ORDER BY id DESC LIMIT 1" );
		$mismatch    = $client->claim_flow( 'mail.access_granted', $grant_event );
		self::assertInstanceOf( WP_Error::class, $mismatch );
		self::assertSame( 'event_mismatch', $mismatch->get_error_data()['reason'] ?? null );
		// A second flow owner.
		$other   = $this->connect( new FakeFlowOwner( 'other-flows' ) );
		$foreign = $other->client->claim_flow( 'mail.access_granted', $event );
		self::assertInstanceOf( WP_Error::class, $foreign );
		self::assertSame( 'not_accepted', $foreign->get_error_data()['reason'] );
		self::rejected( fn() => FlowOwnership::accept( Actor::cli(), 'other-flows', 'mail.access_granted' ), 'ccap_conflict' );
		self::assertSame( 'claimed', $owner->run( 'mail.access_granted', $event ) );
		self::assertSame( 'suppressed', self::rows()[0]['status'] );
	}

	/**
	 * FLW-011: rights, CLI and admin – acceptance only with #20 (never a
	 * connector actor), CLI list/accept/withdraw, admin detail with forms
	 * for #20 only, nonce per action and connector, notices (E-259).
	 *
	 * @group FLW-011
	 */
	public function test_FLW_011_rights_cli_admin(): void {
		$this->connect( new FakeFlowOwner() );
		$support = (int) self::factory()->user->create( array( 'role' => Roles::SUPPORT ) );
		$learner = (int) self::factory()->user->create();
		foreach ( array( Actor::user( $support ), Actor::user( $learner ), Actor::connector( self::WF ) ) as $actor ) {
			self::rejected( fn() => FlowOwnership::accept( $actor, self::WF, 'mail.access_granted' ), 'ccap_forbidden' );
			self::rejected( fn() => FlowOwnership::withdraw( $actor, self::WF, 'mail.access_granted' ), 'ccap_forbidden' );
		}
		self::rejected( fn() => FlowOwnership::accept( Actor::cli(), 'nope', 'mail.access_granted' ), 'ccap_not_found' );
		// CLI.
		$list = OpsCommand::execute( 'integrations flows', array( self::WF ), array(), Actor::cli() );
		self::assertSame( 0, $list['exit'] );
		self::assertStringContainsString( 'mail.access_granted', $list['lines'][0] );
		self::assertStringContainsString( 'proposed', $list['lines'][0] );
		$accept = OpsCommand::execute( 'integrations flows', array( self::WF ), array( 'accept' => 'mail.access_granted' ), Actor::cli() );
		self::assertSame( 'Success: updated.', $accept['lines'][0] );
		$json = OpsCommand::execute( 'integrations flows', array( self::WF ), array( 'format' => 'json' ), Actor::cli() );
		$data = json_decode( $json['lines'][0], true );
		self::assertTrue( $data[0]['effective'] );
		// Admin: support sees, but has no forms.
		wp_set_current_user( $support );
		$html = OpsScreen::html(
			array(
				'area'      => 'integrations',
				'connector' => self::WF,
			)
		);
		self::assertStringContainsString( 'mail.access_granted', $html );
		self::assertStringNotContainsString( 'integration_flow_withdraw', $html );
		wp_set_current_user( $this->admin );
		$html = OpsScreen::html(
			array(
				'area'      => 'integrations',
				'connector' => self::WF,
			)
		);
		self::assertStringContainsString( 'integration_flow_withdraw', $html );
		$post = array(
			'op'        => 'integration_flow_withdraw',
			'connector' => self::WF,
			'flow'      => 'mail.access_granted',
			'_wpnonce'  => wp_create_nonce( ConnectorScreen::nonce_action( 'integration_flow_accept', self::WF ) ),
		);
		self::assertSame( 'ccap_invalid_nonce', OpsScreen::process( $post, $this->admin )['result'], 'nonce per action' );
		$post['_wpnonce'] = wp_create_nonce( ConnectorScreen::nonce_action( 'integration_flow_withdraw', self::WF ) );
		self::assertSame( 'ccap_forbidden', OpsScreen::process( $post, $support )['result'] );
		self::assertSame( 'flow_withdrawn', OpsScreen::process( $post, $this->admin )['result'] );
		self::assertSame( 'unchanged', OpsScreen::process( $post, $this->admin )['result'] );
		$accept = array(
			'op'        => 'integration_flow_accept',
			'connector' => self::WF,
			'flow'      => 'mail.access_granted',
			'_wpnonce'  => wp_create_nonce( ConnectorScreen::nonce_action( 'integration_flow_accept', self::WF ) ),
		);
		self::assertSame( 'ccap_confirmation_required', OpsScreen::process( $accept, $this->admin )['result'] );
		$accept['confirm'] = '1';
		self::assertSame( 'flow_accepted', OpsScreen::process( $accept, $this->admin )['result'] );
		// Notices (E-259): handed over, then fallback once the connector is gone.
		\CourseCaptain\Admin\Notices::reset();
		FlowOwnership::admin_notice();
		$notices = \CourseCaptain\Admin\Notices::visible( $this->admin );
		self::assertArrayHasKey( 'ccap_flow_handover', $notices );
		ConnectorRegistry::reset();
		\CourseCaptain\Admin\Notices::reset();
		FlowOwnership::admin_notice();
		$notices = \CourseCaptain\Admin\Notices::visible( $this->admin );
		self::assertArrayHasKey( 'ccap_flow_fallback', $notices );
		self::assertArrayNotHasKey( 'ccap_flow_handover', $notices );
		self::assertContains( FlowOwnership::OPTION, \CourseCaptain\Kernel\UninstallManifest::OPTIONS );
		self::assertFalse( wp_load_alloptions()[ FlowOwnership::OPTION ] ?? false, 'not autoloaded' );
	}

	/**
	 * FLW-012: the responsibility boundary – only the closed list can be
	 * handed over; every handover-capable flow is a real mail type whose
	 * triggering event is public; native-only flows are never in the list.
	 *
	 * @group FLW-012
	 */
	public function test_FLW_012_boundary_catalogue(): void {
		foreach ( FlowOwnership::FLOWS as $flow => $def ) {
			self::assertTrue( \CourseCaptain\Notification\NotificationTypes::exists( $def['mail'] ), $flow );
			self::assertTrue( \CourseCaptain\Notification\NotificationTypes::is_wired( $def['mail'] ), $flow );
			self::assertTrue( \CourseCaptain\Notification\NotificationTypes::is_informational( $def['mail'] ), $flow . ' is informational (required notices stay native)' );
			self::assertTrue( \CourseCaptain\Event\EventCatalog::is_public( $def['event'] ), $flow );
			self::assertContains( $def['event'], NotificationService::EVENTS, $flow );
			self::assertSame( $flow, FlowOwnership::flow_for_mail( $def['mail'] ) );
			self::assertArrayNotHasKey( $flow, FlowOwnership::NATIVE_ONLY );
			self::assertNotSame( $flow, FlowOwnership::label( $flow ), 'translated label' );
		}
		foreach ( \CourseCaptain\Notification\NotificationTypes::all() as $type ) {
			if ( null === FlowOwnership::flow_for_mail( $type ) ) {
				self::assertArrayHasKey( 'mail.' . $type, FlowOwnership::NATIVE_ONLY, $type . ' has a documented native reason' );
			}
		}
		self::assertSame( 'mail.access_granted', FlowOwnership::flow_for_mail( 'access_granted' ) );
		self::assertNull( FlowOwnership::flow_for_mail( 'seat_invitation' ) );
	}
}
