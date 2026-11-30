<?php
/**
 * R3-06 (R3.3 shared integration gate, free-core part): what the core must
 * guarantee for "Free alone", "shop alone", "voucher alone", "both
 * together" and "both deactivated", across refund after course start,
 * backup restore, privacy and the learner/admin status of every grant
 * state – with neutral partner doubles only (no Pro code, E-680).
 *
 * The partners are {@see FinancialPartner} doubles registered under the
 * catalogue IDs `woocommerce` (profile `order`, source `fin_order`) and
 * `voucher-captain` (profile `voucher`, source `fin_voucher`); they talk to
 * the core only through the connector contract v1. The real connectors
 * repeat the scenarios in captain-pro (`course.commerce`).
 * Catalogue IGT-001…IGT-008, documented in docs/r3/R3-06-nachweis.md.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Access\GrantService;
use CourseCaptain\Access\SelfEnrollment;
use CourseCaptain\Activity\ActivityProgress;
use CourseCaptain\Activity\ActivityService;
use CourseCaptain\Admin\LearnersScreen;
use CourseCaptain\Certificate\CertificateService;
use CourseCaptain\Connector\ConnectorClient;
use CourseCaptain\Connector\ConnectorHealth;
use CourseCaptain\Connector\ConnectorRegistry;
use CourseCaptain\Course\CoursePublisher;
use CourseCaptain\Course\CourseStructure;
use CourseCaptain\Event\OutboxDispatcher;
use CourseCaptain\Exam\ExamRules;
use CourseCaptain\Exam\ExamSessions;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Learner\GrantNotices;
use CourseCaptain\Learner\LearnerQueries;
use CourseCaptain\Ops\ConnectorRecovery;
use CourseCaptain\Ops\IntegrationStatus;
use CourseCaptain\Ops\OpsStatus;
use CourseCaptain\Ops\ProviderStatus;
use CourseCaptain\Ops\SourceReview;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Relations;
use CourseCaptain\Privacy\PrivacyService;
use CourseCaptain\Question\QuestionRepository;
use CourseCaptain\Question\QuestionTypes;
use CourseCaptain\Question\Randomizer;
use CourseCaptain\Settings\Settings;
use CourseCaptain\Storage\Database;
use CourseCaptain\Tests\Support\FinancialPartner;

/**
 * Real tables; partners are test doubles.
 *
 * @group R3-06
 * @group connectors
 */
final class IntegrationGateTest extends SchemaTestCase {

	private const SHOP    = 'woocommerce';
	private const VOUCHER = 'voucher-captain';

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
	 * Email of the learner (unique: schema tests commit).
	 *
	 * @var string
	 */
	private string $email = '';

	/**
	 * Learning course with one module, two lessons and three questions.
	 *
	 * @var int
	 */
	private int $course;

	/**
	 * Module of the learning course.
	 *
	 * @var int
	 */
	private int $module;

	/**
	 * Lessons of the learning course.
	 *
	 * @var list<int>
	 */
	private array $lessons = array();

	/**
	 * Partners by ID.
	 *
	 * @var array<string, FinancialPartner>
	 */
	private array $partners = array();

	/**
	 * Outbound HTTP requests before the test.
	 *
	 * @var int
	 */
	private int $http = 0;

	/**
	 * Learning course; no connector registered.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		ConnectorRegistry::reset();
		delete_option( ConnectorHealth::PAUSE_OPTION );
		$this->email   = 'gate-' . wp_generate_password( 8, false ) . '@example.org';
		$this->admin   = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->learner = (int) self::factory()->user->create(
			array(
				'role'         => 'subscriber',
				'display_name' => 'Gate Lernende',
				'user_email'   => $this->email,
			)
		);
		$this->course  = $this->post( 'ccap_course', 0, 'Gate course' );
		$admin         = Actor::user( $this->admin );
		$this->module  = $this->post( 'ccap_module', 0, 'Gate module' );
		CourseStructure::current()->assign_module( $admin, $this->course, $this->module );
		for ( $i = 0; $i < 2; $i++ ) {
			$lesson = $this->post( 'ccap_lesson', $this->module, 'Gate lesson ' . $i );
			ActivityService::current()->define( $admin, $lesson, 'lesson', array() );
			$this->lessons[] = $lesson;
		}
		$repo = QuestionRepository::current();
		for ( $i = 0; $i < 3; $i++ ) {
			$id = $repo->create(
				$admin,
				array(
					'question_type' => QuestionTypes::SINGLE,
					'question_text' => 'Gate Q ' . $i . wp_generate_password( 6, false ),
					'answers'       => array(
						array(
							'key'     => 'A',
							'text'    => 'right',
							'correct' => true,
						),
						array(
							'key'  => 'B',
							'text' => 'wrong',
						),
					),
				)
			);
			$repo->publish( $admin, $id );
			$repo->add_to_pool( $admin, $this->module, $id );
		}
		CoursePublisher::current()->publish( $admin, $this->course );
		Settings::save( $admin, 'certificates', array( 'auto_issue' => true ), array( 'auto_issue' ), Settings::rev( 'certificates' ) );
		PolicyService::flush();
		$this->http = count( $GLOBALS['ccap_test_http_requests'] ?? array() );
	}

	/**
	 * Clean up.
	 */
	public function tear_down(): void {
		ConnectorRegistry::reset();
		delete_option( ConnectorHealth::PAUSE_OPTION );
		remove_all_filters( 'course_captain_purchase_sources' );
		parent::tear_down();
	}

	/**
	 * IGT-001 (konzept 32.3 Nr. 4 „Free bleibt ohne beide vollständig
	 * nutzbar“, W12, FG-05): without any connector the whole learning path
	 * runs – self-enrolment and manual enrolment, lessons, exam, automatic
	 * certificate, verification – and the integration surface stays
	 * passive: no connector, no integration row, no connector delivery, no
	 * inbox row, no outbound HTTP request, no redeem route, the
	 * integration area says that Course Captain works without partners.
	 *
	 * @group IGT-001
	 * @group FG-05
	 */
	public function test_IGT_001_standalone_free_learning_path(): void {
		$admin = Actor::user( $this->admin );
		Settings::save( $admin, 'enrollment', array( 'self_enrollment' => true ), array( 'self_enrollment' ), Settings::rev( 'enrollment' ) );
		$learner = Actor::user( $this->learner );
		$self    = SelfEnrollment::current()->enroll( $learner, $this->course );
		self::assertTrue( $self['created'] );
		$other  = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$manual = GrantService::current()->grant_manual( $admin, $other, $this->course, wp_generate_uuid4(), 'IGT-001 manual enrolment' );
		self::assertGreaterThan( 0, $manual );
		PolicyService::flush();

		$rule = $this->rule();
		foreach ( array( $this->learner, $other ) as $user ) {
			$this->take_exam( $user, $rule );
			OutboxDispatcher::current()->dispatch();
			foreach ( $this->lessons as $lesson ) {
				ActivityProgress::current()->interact( Actor::user( $user ), $this->course, $lesson, 'confirm' );
			}
		}
		OutboxDispatcher::current()->dispatch();

		foreach ( array( $this->learner, $other ) as $user ) {
			$certs = $this->certificates( $user );
			self::assertCount( 1, $certs, 'one certificate per learner (completion adds none, CRT-001)' );
			self::assertSame( 'valid', CertificateService::current()->verify( CertificateService::token( (string) $certs[0]['certificate_uid'], 1 ) )['status'] );
			self::assertSame( 'completed', (string) self::scalar( 'SELECT status FROM `%t` WHERE user_id = ' . $user . ' AND course_id = ' . $this->course, 'ccap_course_progress' ) );
		}
		self::assertSame( 'active', LearnerQueries::current()->access_state( $learner, $this->course )['state'] );

		// The integration surface stays passive.
		self::assertSame( array(), ConnectorRegistry::instance()->all() );
		self::assertSame( 0, self::rows( 'ccap_integration' ) );
		self::assertSame( 0, self::rows( 'ccap_inbox_event' ) );
		self::assertSame( 0, self::rows( 'ccap_outbox_delivery', "subscriber_id LIKE 'connector:%'" ) );
		self::assertSame( 0, self::rows( 'ccap_grant', "source_type NOT IN ('free_enrollment', 'manual')" ) );
		self::assertSame( $this->http, count( $GLOBALS['ccap_test_http_requests'] ?? array() ), 'no outbound request' );
		self::assertArrayNotHasKey( '/course-captain/v1/me/codes/redeem', rest_get_server()->get_routes(), 'no redeem route without a redeemer' );
		self::assertSame( array(), IntegrationStatus::all( Actor::cli(), true, array() ), 'no partner detected' );
		self::assertSame( array(), ProviderStatus::all( Actor::cli(), true ) );
		foreach ( IntegrationStatus::all( Actor::cli(), false, array() ) as $record ) {
			self::assertSame( 'partner', $record['kind'], 'catalogue entries only, no connector' );
			self::assertSame( 'not_installed', $record['state'] );
		}
		self::assertSame( array(), array_values( array_filter( OpsStatus::report( Actor::cli() )['checks'], static fn( array $c ): bool => 'fail' === $c['status'] ) ), 'system status without failures' );
	}

	/**
	 * IGT-002 (R3-FIRST-105, konzept 32.2 „Doppelquellen-Schutz“, FIN-055,
	 * CORE-04, GRANT-010): shop alone, voucher alone (direct course
	 * redemption, E-305/E-680), both together for the same learner and
	 * course. One source object gives one grant per line and target however
	 * often it is reported; two independent sources give two grants but one
	 * access, one entry in "My learning" and one `access.changed`; ending
	 * one source keeps the access through the other; ending the second
	 * ends it.
	 *
	 * @group IGT-002
	 * @group FIN-055
	 * @group COMMERCE-07
	 */
	public function test_IGT_002_shop_alone_voucher_alone_and_both(): void {
		$learner = Actor::user( $this->learner );

		// Shop alone.
		$this->partners( array( self::SHOP => 'order' ) );
		$a = $this->course_named( 'Shop only' );
		$this->sync( self::SHOP, 'o-1', $this->order( 'paid', array( $a ) ) );
		self::assertTrue( $this->has_access( $a ) );
		$this->sync( self::SHOP, 'o-1', $this->order( 'paid', array( $a ) ), 'o-1-again', true );
		self::assertSame( 1, self::rows( 'ccap_grant', "source_type = 'fin_order' AND course_id = " . $a ) );
		$this->sync( self::SHOP, 'o-1', array( 'status' => 'refunded' ) );
		self::assertFalse( $this->has_access( $a ) );

		// Voucher alone (no shop connector registered).
		$this->partners( array( self::VOUCHER => 'voucher' ) );
		$b = $this->course_named( 'Voucher only' );
		$this->sync( self::VOUCHER, 'rk-1', $this->order( 'reserved', array( $b ) ) );
		self::assertSame( 'pending', LearnerQueries::current()->access_state( $learner, $b )['state'] );
		self::assertFalse( $this->has_access( $b ) );
		$this->sync( self::VOUCHER, 'rk-1', array( 'status' => 'committed' ) );
		self::assertTrue( $this->has_access( $b ) );
		self::assertSame( 1, self::rows( 'ccap_grant', "source_type = 'fin_voucher' AND course_id = " . $b ) );

		// Both together for the same course.
		$this->partners(
			array(
				self::SHOP    => 'order',
				self::VOUCHER => 'voucher',
			)
		);
		$c = $this->course_named( 'Shop and voucher' );
		$this->sync( self::SHOP, 'o-2', $this->order( 'paid', array( $c ) ) );
		$changed = $this->events( 'access.changed', $c );
		self::assertSame( 1, $changed );
		$this->sync( self::VOUCHER, 'rk-2', $this->order( 'committed', array( $c ) ) );
		self::assertSame( 2, self::rows( 'ccap_grant', "status = 'active' AND course_id = " . $c ), 'two independent grants (FIN-055)' );
		self::assertSame( $changed, $this->events( 'access.changed', $c ), 'a second source does not change the access (GRANT-010)' );
		self::assertSame( array( $c ), array_values( array_intersect( array( $c ), array_column( LearnerQueries::current()->my_courses( $learner ), 'course_id' ) ) ) );
		self::assertCount( 1, array_filter( LearnerQueries::current()->my_courses( $learner ), static fn( array $row ): bool => $row['course_id'] === $c ), 'one entry in "My learning"' );

		// Hook storm and backfill from both partners change nothing.
		for ( $i = 0; $i < 3; $i++ ) {
			$this->sync( self::SHOP, 'o-2', array(), 'o-2-storm-' . $i, true );
			$this->sync( self::VOUCHER, 'rk-2', array(), 'rk-2-storm-' . $i, true );
		}
		foreach ( array( self::SHOP, self::VOUCHER ) as $id ) {
			ConnectorRecovery::current()->reconcile( Actor::user( $this->admin ), $id, '', 0, wp_generate_uuid4() );
		}
		self::assertSame( 2, self::rows( 'ccap_grant', 'course_id = ' . $c ) );
		self::assertSame( 2, $this->events( 'grant.created', $c ) );

		// The voucher is voided: the shop grant keeps the access.
		$this->sync( self::VOUCHER, 'rk-2', array( 'status' => 'voided' ) );
		self::assertTrue( $this->has_access( $c ) );
		self::assertSame( $changed, $this->events( 'access.changed', $c ) );
		self::assertSame( array(), GrantNotices::for_learner( $learner, $c ), 'no "ended" notice while access remains' );
		// The order is refunded too: now the access ends, once.
		$this->sync( self::SHOP, 'o-2', array( 'status' => 'refunded' ) );
		self::assertFalse( $this->has_access( $c ) );
		self::assertSame( $changed + 1, $this->events( 'access.changed', $c ) );
		self::assertSame( 'revoked_refund', GrantNotices::for_learner( $learner, $c )[0]['kind'] ?? null );
	}

	/**
	 * IGT-003 (konzept 32.2 „Woo-Kauf mit Gutschein als Zahlung“,
	 * COMMERCE-07, FIN-INV-06, FIN-027): a shop order paid partly with a
	 * voucher. The voucher partner books a payment redemption without a
	 * course target, the shop order is the only authoritative source: one
	 * grant, one `grant.created`, one `access.changed` – with duplicate
	 * webhooks of both partners, a replay of the same key and a batch
	 * reconcile. The full refund ends this one grant; the voucher side
	 * restores its balance itself and nothing changes in the core.
	 *
	 * @group IGT-003
	 * @group COMMERCE-07
	 * @group FIN-027
	 */
	public function test_IGT_003_combined_order_without_double_grant(): void {
		$this->partners(
			array(
				self::SHOP    => 'order',
				self::VOUCHER => 'voucher',
			)
		);
		$c = $this->course_named( 'Combined order' );
		// Voucher pays part of order o-3: a redemption without course target.
		$this->sync( self::VOUCHER, 'pay-o-3', $this->order( 'reserved', array() ) );
		$this->sync( self::VOUCHER, 'pay-o-3', array( 'status' => 'committed' ) );
		$this->sync( self::SHOP, 'o-3', $this->order( 'paid', array( $c ) ) );
		for ( $i = 0; $i < 3; $i++ ) {
			$this->sync( self::SHOP, 'o-3', array(), 'o-3-webhook-' . $i, true );
			$this->sync( self::VOUCHER, 'pay-o-3', array(), 'pay-o-3-webhook-' . $i, true );
		}
		$this->sync( self::SHOP, 'o-3', array(), 'o-3-webhook-0', true );
		foreach ( array( self::SHOP, self::VOUCHER ) as $id ) {
			ConnectorRecovery::current()->reconcile( Actor::user( $this->admin ), $id, '', 0, wp_generate_uuid4() );
			ConnectorRecovery::current()->reconcile( Actor::user( $this->admin ), $id, self::VOUCHER === $id ? 'pay-o-3' : 'o-3', 0, wp_generate_uuid4() );
		}
		self::assertSame( 1, self::rows( 'ccap_grant', 'course_id = ' . $c ), 'exactly one grant' );
		self::assertSame( 0, self::rows( 'ccap_grant', "source_type = 'fin_voucher'" ) );
		self::assertSame( 1, $this->events( 'grant.created', $c ) );
		self::assertSame( 1, $this->events( 'access.changed', $c ) );
		self::assertTrue( $this->has_access( $c ) );

		// Full refund: one revocation, the voucher partner books its balance back without the core.
		$this->sync( self::SHOP, 'o-3', array( 'status' => 'refunded' ) );
		$this->sync( self::VOUCHER, 'pay-o-3', array( 'status' => 'released' ) );
		self::assertFalse( $this->has_access( $c ) );
		self::assertSame( 1, $this->events( 'grant.revoked', $c ) );
		self::assertSame( 0, self::rows( 'ccap_grant', "source_type = 'fin_voucher'" ) );
	}

	/**
	 * IGT-004 (konzept 32.3 Nr. 4 „beide deaktiviert“ und „Version
	 * inkompatibel“, ACCESS-09, Z-6, E-620, E-660, CT-08/CT-09): both
	 * partners with grants and open deliveries. (a) Both add-ons and
	 * partner plugins deactivated: no grant changes, no grant event, no
	 * skipped delivery, the access stays, the integration area shows both
	 * partners as inactive. (b) Partner versions incompatible: commands
	 * rejected without effect, deliveries held. (c) Operator opt-out of
	 * both: grants stay, open deliveries end as skipped (IA-07). (d) A
	 * partner reinstalled without data: the batch reconcile never revokes,
	 * with `keep_and_flag` it marks for review. (e) Back: connected again,
	 * no duplicate, the review marks clear.
	 *
	 * @group IGT-004
	 * @group ACCESS-09
	 * @group E-660
	 */
	public function test_IGT_004_both_deactivated_or_incompatible(): void {
		$admin = Actor::user( $this->admin );
		$this->partners(
			array(
				self::SHOP    => 'order',
				self::VOUCHER => 'voucher',
			)
		);
		$x = $this->course_named( 'Both off X' );
		$y = $this->course_named( 'Both off Y' );
		$this->sync( self::SHOP, 'o-4', $this->order( 'paid', array( $x ) ) );
		$this->sync( self::VOUCHER, 'rk-4', $this->order( 'committed', array( $x, $y ) ) );
		$grants = $this->grant_states();
		$events = self::rows( 'ccap_grant_event' );
		$open   = self::rows( 'ccap_outbox_delivery', "subscriber_id LIKE 'connector:%' AND status = 'pending'" );
		self::assertGreaterThan( 0, $open );

		// (a) Both deactivated: nothing registers.
		$this->next_request( array() );
		$stats = OutboxDispatcher::current()->dispatch();
		self::assertSame( 0, $stats['skipped'], 'E-620: absent connectors hold their deliveries' );
		self::assertSame( 0, ConnectorRegistry::instance()->sync_all() );
		GrantService::current()->expire_due();
		GrantService::current()->fail_stale_pending();
		self::assertSame( $grants, $this->grant_states(), 'no silent mass revocation (Z-6)' );
		self::assertSame( $events, self::rows( 'ccap_grant_event' ) );
		self::assertSame( $open, self::rows( 'ccap_outbox_delivery', "subscriber_id LIKE 'connector:%' AND status = 'pending'" ) );
		self::assertTrue( $this->has_access( $x ) );
		self::assertTrue( $this->has_access( $y ) );
		$status = array();
		foreach ( IntegrationStatus::all(
			Actor::cli(),
			true,
			array(
				self::SHOP    => false,
				self::VOUCHER => false,
			)
		) as $record ) {
			$status[ $record['provider_id'] ] = $record['state'] . '/' . $record['state_reason'];
		}
		self::assertSame( 'inactive/plugin_inactive', $status[ self::SHOP ] ?? null );
		self::assertSame( 'inactive/plugin_inactive', $status[ self::VOUCHER ] ?? null );

		// (b) Partners updated to incompatible versions (E-660).
		foreach ( array( self::SHOP, self::VOUCHER ) as $id ) {
			$this->partners[ $id ]->partner_required = '>=9.0.0';
		}
		$this->next_request( array( self::SHOP, self::VOUCHER ) );
		foreach ( array( self::SHOP, self::VOUCHER ) as $id ) {
			$record = ConnectorRegistry::instance()->status( $id );
			self::assertSame( array( 'active_incompatible', 'version_too_low' ), array( $record['state'], $record['state_reason'] ) );
		}
		$this->partners[ self::SHOP ]->source->change( 'o-4', array( 'status' => 'refunded' ) );
		$client = $this->partners[ self::SHOP ]->client;
		self::assertInstanceOf( ConnectorClient::class, $client );
		$refused = $client->command( $this->sync_envelope( self::SHOP, 'o-4', 'igt-o-4-refund-while-incompatible' ) );
		self::assertInstanceOf( \WP_Error::class, $refused );
		self::assertSame( 'ccap_incompatible_contract', $refused->get_error_code() );
		self::assertSame( 0, OutboxDispatcher::current()->dispatch()['skipped'] );
		self::assertSame( $grants, $this->grant_states() );
		self::assertSame( $open, self::rows( 'ccap_outbox_delivery', "subscriber_id LIKE 'connector:%' AND status = 'pending'" ) );

		// (c) Compatible again, then the operator opts out of both.
		foreach ( array( self::SHOP, self::VOUCHER ) as $id ) {
			$this->partners[ $id ]->partner_required = '';
		}
		$this->partners[ self::SHOP ]->source->change( 'o-4', array( 'status' => 'paid' ) );
		$this->next_request( array( self::SHOP, self::VOUCHER ) );
		foreach ( array( self::SHOP, self::VOUCHER ) as $id ) {
			ConnectorRegistry::instance()->disable( $admin, $id, 'IGT-004 opt-out' );
		}
		self::assertGreaterThan( 0, OutboxDispatcher::current()->dispatch()['skipped'] );
		self::assertSame( $grants, $this->grant_states(), 'an opt-out never revokes' );
		self::assertSame( $events, self::rows( 'ccap_grant_event' ) );

		// (d) Re-enabled, but the shop partner was reinstalled without its orders.
		Settings::save( $admin, 'enrollment', array( 'source_disabled_policy' => 'keep_and_flag' ), array( 'source_disabled_policy' ), Settings::rev( 'enrollment' ) );
		$kept                         = $this->partners[ self::SHOP ];
		$this->partners[ self::SHOP ] = new FinancialPartner( self::SHOP, 'order' );
		$this->partners(
			array(
				self::SHOP    => 'order',
				self::VOUCHER => 'voucher',
			)
		);
		$result = ConnectorRecovery::current()->reconcile( $admin, self::SHOP, '', 0, wp_generate_uuid4() );
		self::assertSame( 0, (int) ( $result['changed'] ?? 0 ) );
		self::assertSame( $grants, $this->grant_states(), 'a partner without the order revokes nothing' );
		self::assertSame( 1, SourceReview::open_items( Database::current() )['count'], 'the shop grant is marked for review' );

		// (e) The data is back: the mark clears, no duplicate, the held deliveries arrive.
		$this->partners[ self::SHOP ] = $kept;
		$this->partners(
			array(
				self::SHOP    => 'order',
				self::VOUCHER => 'voucher',
			)
		);
		ConnectorRecovery::current()->reconcile( $admin, self::SHOP, '', 0, wp_generate_uuid4() );
		self::assertSame( 0, SourceReview::open_items( Database::current() )['count'] );
		$this->sync( self::SHOP, 'o-4', array(), 'o-4-back', true );
		$this->sync( self::VOUCHER, 'rk-4', array(), 'rk-4-back', true );
		self::assertSame( $grants, $this->grant_states() );
		self::assertSame( 'connected', ConnectorRegistry::instance()->status( self::SHOP )['state'] );
	}

	/**
	 * IGT-005 (konzept 32.3 Nr. 4 „Refund nach Kursbeginn“, Go/No-Go „keine
	 * Löschung historischer Lernnachweise“, CORE-06 through the connector
	 * contract, FIN-024): bought through the shop, lesson done, exam passed,
	 * certificate issued, second lesson started – then the order is
	 * refunded by `source.sync`. The grant ends (`order_refunded`, one
	 * `grant.revoked`, one `access.changed`), progress, attempt and
	 * certificate stay byte-identical, the certificate still verifies, the
	 * learner sees "ended because refunded" and still has the certificate.
	 * The refund is reversed: a new revision `refund_reversed`, the learner
	 * continues where they left off.
	 *
	 * @group IGT-005
	 * @group CORE-06
	 * @group FIN-024
	 */
	public function test_IGT_005_refund_after_course_start_keeps_history(): void {
		$this->partners( array( self::SHOP => 'order' ) );
		$learner = Actor::user( $this->learner );
		$this->sync( self::SHOP, 'o-5', $this->order( 'paid', array( $this->course ) ) );
		ActivityProgress::current()->interact( $learner, $this->course, $this->lessons[0], 'confirm' );
		$this->take_exam( $this->learner, $this->rule() );
		OutboxDispatcher::current()->dispatch();
		$certs = $this->certificates( $this->learner );
		self::assertCount( 1, $certs );
		$token   = CertificateService::token( (string) $certs[0]['certificate_uid'], 1 );
		$history = $this->history();
		self::assertNotSame( array(), $history['ccap_activity_progress'] );
		$changed = $this->events( 'access.changed', $this->course );

		$this->sync( self::SHOP, 'o-5', array( 'status' => 'refunded' ) );
		OutboxDispatcher::current()->dispatch();
		self::assertFalse( $this->has_access( $this->course ) );
		self::assertSame( 1, $this->events( 'grant.revoked', $this->course ) );
		self::assertSame( $changed + 1, $this->events( 'access.changed', $this->course ) );
		self::assertSame( 'order_refunded', (string) self::scalar( "SELECT revocation_reason FROM `%t` WHERE source_type = 'fin_order'", 'ccap_grant' ) );
		self::assertSame( $history, $this->history(), 'progress, attempts and certificate unchanged' );
		self::assertSame( 'valid', CertificateService::current()->verify( $token )['status'] );
		self::assertCount( 1, CertificateService::current()->mine( $learner ) );
		self::assertSame( 0, $this->events( 'certificate.revoked', $this->course ) );
		self::assertSame( 'revoked_refund', GrantNotices::for_learner( $learner, $this->course )[0]['kind'] ?? null );
		self::assertSame( 'not_granted', LearnerQueries::current()->access_state( $learner, $this->course )['state'] );

		// The refund is reversed at the partner.
		$this->sync( self::SHOP, 'o-5', array( 'status' => 'paid' ) );
		self::assertTrue( $this->has_access( $this->course ) );
		self::assertSame( array( '1', '2' ), array_column( Database::current()->rows( 'SELECT source_revision FROM `' . Database::current()->table( 'ccap_grant' ) . "` WHERE source_type = 'fin_order' ORDER BY source_revision" ), 'source_revision' ) );
		self::assertSame( 'reactivated', GrantNotices::for_learner( $learner, $this->course )[0]['kind'] ?? null );
		self::assertSame( $history, $this->history(), 'the learner continues where they left off' );
		self::assertCount( 1, $this->certificates( $this->learner ), 'no second certificate' );
	}

	/**
	 * IGT-006 (konzept 32.3 Nr. 4 „Backup-Restore“, R0-16, REC-016,
	 * IA-05/E-543, Go/No-Go „kein verlorener Kauf-/Einlösezustand“): a
	 * database backup is taken while the order is paid and the voucher
	 * reserved; afterwards the order is refunded and the voucher committed.
	 * The backup is restored (connector state rolled back). Redelivered
	 * old commands are duplicates, the operator's reconcile per connector
	 * brings the partner state back exactly once: the refund revokes once,
	 * the commit activates once, a second reconcile changes nothing, a late
	 * redelivery of the lost commands changes nothing.
	 *
	 * @group IGT-006
	 * @group REC-016
	 */
	public function test_IGT_006_backup_restore_then_reconcile(): void {
		$admin = Actor::user( $this->admin );
		$this->partners(
			array(
				self::SHOP    => 'order',
				self::VOUCHER => 'voucher',
			)
		);
		$a = $this->course_named( 'Restore A' );
		$b = $this->course_named( 'Restore B' );
		$this->sync( self::SHOP, 'o-6', $this->order( 'paid', array( $a ) ) );
		$this->sync( self::VOUCHER, 'rk-6', $this->order( 'reserved', array( $b ) ) );
		$backup = $this->snapshot_tables();

		$this->sync( self::SHOP, 'o-6', array( 'status' => 'refunded' ) );
		$this->sync( self::VOUCHER, 'rk-6', array( 'status' => 'committed' ) );
		$after = $this->grant_states();
		self::assertSame( array( 'revoked', 'active' ), array( $after[ 'fin_order|o-6|' . $a ], $after[ 'fin_voucher|rk-6|' . $b ] ) );

		// Restore the backup.
		$this->restore_tables( $backup );
		$restored = $this->grant_states();
		self::assertSame( array( 'active', 'pending_confirmation' ), array( $restored[ 'fin_order|o-6|' . $a ], $restored[ 'fin_voucher|rk-6|' . $b ] ) );
		self::assertTrue( $this->has_access( $a ), 'the restored state is stale' );

		// Old commands that the partner sends again are duplicates.
		$old                   = $this->sync_envelope( self::SHOP, 'o-6', 'igt-o-6-r1' );
		$old['object_version'] = 1;
		$client                = $this->partners[ self::SHOP ]->client;
		self::assertInstanceOf( ConnectorClient::class, $client );
		self::assertSame( 'duplicate', $client->command( $old )['code'] ?? null );

		// Operator recovery: reconcile each connector.
		$events = self::rows( 'ccap_grant_event' );
		ConnectorRecovery::current()->reconcile( $admin, self::SHOP, '', 0, wp_generate_uuid4() );
		ConnectorRecovery::current()->reconcile( $admin, self::VOUCHER, '', 0, wp_generate_uuid4() );
		self::assertSame( $after, $this->grant_states(), 'partner state restored exactly' );
		self::assertSame( $events + 2, self::rows( 'ccap_grant_event' ), 'one transition each' );
		self::assertFalse( $this->has_access( $a ) );
		self::assertTrue( $this->has_access( $b ) );
		self::assertSame( 1, self::rows( 'ccap_grant', "source_type = 'fin_voucher'" ), 'no double grant' );

		// A second run and the late redelivery of the lost commands change nothing.
		$second = ConnectorRecovery::current()->reconcile( $admin, self::SHOP, '', 0, wp_generate_uuid4() );
		self::assertSame( 0, (int) ( $second['changed'] ?? 0 ) );
		$this->sync( self::SHOP, 'o-6', array(), 'o-6-r2', true );
		$this->sync( self::VOUCHER, 'rk-6', array(), 'rk-6-r2', true );
		self::assertSame( $after, $this->grant_states() );
		self::assertSame( $events + 2, self::rows( 'ccap_grant_event' ) );
	}

	/**
	 * IGT-007 (R3-FIRST-106 Datenschutz, R0-17 §5.2, RT-13, RT-27, DK-07,
	 * DK-12, FIN-INV-04): a learner with grants from both partners (running
	 * and ended) and open deliveries. The export lists every grant with
	 * course, status, source type and source reference (E-688; an address
	 * inside a reference is masked) and no money;
	 * the erasure ends the running purchase grants (`account_deleted`,
	 * reported to the partners), keeps them pseudonymised, and leaves no
	 * personal reference in inbox, outbox and deliveries: the outbox
	 * reference `user:<id>` is neutralised (F-1, E-683), name and address
	 * never were there, and what the partners receive afterwards carries
	 * no reference to the person.
	 *
	 * @group IGT-007
	 * @group PRIV-001
	 * @group RT-13
	 */
	public function test_IGT_007_privacy_export_and_erasure_with_two_sources(): void {
		add_filter(
			'course_captain_purchase_sources',
			static function ( array $sources ): array {
				return array_merge( $sources, array( 'fin_order', 'fin_voucher' ) );
			}
		);
		$this->partners(
			array(
				self::SHOP    => 'order',
				self::VOUCHER => 'voucher',
			)
		);
		$x = $this->course_named( 'Privacy X' );
		$y = $this->course_named( 'Privacy Y' );
		$z = $this->course_named( 'Privacy Z' );
		$this->sync( self::SHOP, 'o-7', $this->order( 'paid', array( $x ) ) );
		$this->sync( self::VOUCHER, 'rk-7', $this->order( 'committed', array( $y ) ) );
		$this->sync( self::SHOP, 'o-7b', $this->order( 'paid', array( $z ) ) );
		$this->sync( self::SHOP, 'o-7b', array( 'status' => 'refunded' ) );
		$other = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->partners[ self::SHOP ]->source->change(
			'o-7-other',
			array(
				'user_id' => $other,
				'status'  => 'paid',
				'lines'   => array(
					array(
						'line'    => '1',
						'targets' => array( $x ),
					),
				),
			)
		);
		$this->sync( self::SHOP, 'o-7-other', array(), 'o-7-other-r1', true );
		self::assertGreaterThan( 0, self::rows( 'ccap_outbox_delivery', "subscriber_id LIKE 'connector:%' AND status = 'pending'" ) );

		// Export.
		$db = Database::current();
		$db->insert(
			'ccap_grant',
			array(
				'uid'         => $db->uuid(),
				'user_id'     => $this->learner,
				'course_id'   => $z,
				'status'      => 'expired',
				'source_type' => 'legacy_shop',
				'source_id'   => 'buyer.name@example.org:7',
			),
			array( 'created_at', 'updated_at' )
		);
		$data   = PrivacyService::export( $this->email )['data'];
		$grants = array_values( array_filter( $data, static fn( array $item ): bool => 'cc-grants' === $item['group_id'] ) );
		self::assertCount( 4, $grants );
		$refs = array();
		foreach ( $grants as $item ) {
			$fields = array_column( $item['data'], 'value', 'name' );
			$refs[ $fields['source_type'] . '|' . $fields['source_id'] ] = true;
		}
		foreach ( array( 'fin_order|o-7', 'fin_voucher|rk-7', 'fin_order|o-7b', 'legacy_shop|b***@example.org:7' ) as $expected ) {
			self::assertArrayHasKey( $expected, $refs, 'source reference in the export (E-688)' );
		}
		$json = (string) wp_json_encode( $grants );
		self::assertStringNotContainsString( 'buyer.name@', $json, 'an address in a reference is masked' );
		self::assertDoesNotMatchRegularExpression( '/amount|price|currency|coupon|voucher_code/i', $json );

		// Erasure.
		$personal = array( $this->email, 'Gate Lernende' );
		self::assertTrue( PrivacyService::erase( $this->email )['items_removed'] );
		$ref  = PrivacyService::grant_subject_ref( $this->learner );
		$kept = Database::current()->rows( 'SELECT source_type, source_id, user_id, subject_ref, status, revocation_reason FROM `' . Database::current()->table( 'ccap_grant' ) . "` WHERE source_type IN ('fin_order', 'fin_voucher') AND (user_id IS NULL OR user_id = " . $this->learner . ') ORDER BY id' );
		self::assertCount( 3, $kept, 'purchase grants are kept pseudonymised (RT-13)' );
		foreach ( $kept as $row ) {
			self::assertNull( $row['user_id'] );
			self::assertSame( $ref, $row['subject_ref'] );
			self::assertSame( 'revoked', $row['status'] );
		}
		self::assertSame( array( 'account_deleted', 'account_deleted', 'order_refunded' ), array( $kept[0]['revocation_reason'], $kept[1]['revocation_reason'], $kept[2]['revocation_reason'] ) );
		self::assertSame( 1, self::rows( 'ccap_grant', 'user_id = ' . $other ), 'the other buyer is untouched' );
		self::assertSame( 0, self::rows( 'ccap_grant', "source_type = 'legacy_shop'" ), 'an unregistered source is deleted (RT-14)' );

		self::assertSame( 0, self::rows( 'ccap_outbox_event', "user_ref = 'user:" . $this->learner . "'" ), 'outbox references neutralised (R0-17 §5.2, RT-27)' );
		self::assertGreaterThan( 0, self::rows( 'ccap_outbox_event', "user_ref = 'user:" . $other . "'" ), 'only the erased person' );
		foreach ( array( 'ccap_inbox_event', 'ccap_outbox_event', 'ccap_outbox_delivery' ) as $table ) {
			$dump = (string) wp_json_encode( Database::current()->rows( 'SELECT * FROM `' . Database::current()->table( $table ) . '`' ) );
			foreach ( $personal as $needle ) {
				self::assertStringNotContainsString( $needle, $dump, $table );
			}
			self::assertStringNotContainsString( '"user:' . $this->learner . '"', $dump, $table );
		}

		// What the partners receive afterwards.
		OutboxDispatcher::current()->dispatch();
		$revoked = 0;
		foreach ( array( self::SHOP, self::VOUCHER ) as $id ) {
			foreach ( $this->partners[ $id ]->envelopes as $envelope ) {
				self::assertNotSame( 'user:' . $this->learner, $envelope['user_ref'] ?? null, $id );
				$revoked += 'grant.revoked' === $envelope['event_type'] && 'revoked' === ( $envelope['payload']['status'] ?? '' ) ? 1 : 0;
			}
		}
		self::assertGreaterThanOrEqual( 2, $revoked, 'the partners learn that the running grants ended' );
	}

	/**
	 * IGT-008 (R3-FIRST-107, R0-34, R3-13 E-601, H-29): one learner with a
	 * voucher grant in each state – pending, active, expired, revoked,
	 * failed. The learner sees the matching access state and notice per
	 * course; the operator sees the state on the course access list
	 * (pending/active/expired), the ended and failed accesses of the course
	 * with reason in a separate list and in the learner's access history
	 * (F-2, E-684), the failed grant in the system status (H-29). Support
	 * and recovery: the partner confirms the failed redemption later, the
	 * reconcile of that reference activates it, the status check is ok.
	 *
	 * @group IGT-008
	 * @group H-29
	 */
	public function test_IGT_008_status_matrix_learner_and_admin(): void {
		$this->partners( array( self::VOUCHER => 'voucher' ) );
		$learner = Actor::user( $this->learner );
		$courses = array();
		foreach ( array( 'pending', 'active', 'expired', 'revoked', 'failed' ) as $state ) {
			$courses[ $state ] = $this->course_named( 'Status ' . $state );
		}
		$this->sync( self::VOUCHER, 'rk-p', $this->order( 'reserved', array( $courses['pending'] ) ) );
		$this->sync( self::VOUCHER, 'rk-a', $this->order( 'reserved', array( $courses['active'] ) ) );
		$this->sync( self::VOUCHER, 'rk-a', array( 'status' => 'committed' ) );
		$this->sync( self::VOUCHER, 'rk-e', $this->order( 'committed', array( $courses['expired'] ) ) );
		$this->sync( self::VOUCHER, 'rk-r', $this->order( 'committed', array( $courses['revoked'] ) ) );
		$this->sync( self::VOUCHER, 'rk-r', array( 'status' => 'voided' ) );
		$this->sync( self::VOUCHER, 'rk-f', $this->order( 'reserved', array( $courses['failed'] ) ) );
		$this->sync( self::VOUCHER, 'rk-f', array( 'status' => 'timed_out' ) );
		$db = Database::current();
		$db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_grant' ) . '` SET valid_until = %s WHERE course_id = %d', $db->now( -60 ), $courses['expired'] ) );
		self::assertSame( 1, GrantService::current()->expire_due() );
		PolicyService::flush();

		// Learner: access state and notice per course.
		$expected = array(
			'pending' => array( 'pending', 'pending' ),
			'active'  => array( 'active', 'confirmed' ),
			'expired' => array( 'expired', null ),
			'revoked' => array( 'not_granted', 'revoked_cancelled' ),
			'failed'  => array( 'not_granted', 'failed' ),
		);
		$notices  = array();
		foreach ( GrantNotices::for_learner( $learner ) as $notice ) {
			$notices[ $notice['course_id'] ] = $notice['kind'];
		}
		$listed = array();
		foreach ( LearnerQueries::current()->my_courses( $learner ) as $row ) {
			$listed[ $row['course_id'] ] = $row['access']['state'];
		}
		foreach ( $expected as $state => [ $access, $notice ] ) {
			self::assertSame( $access, LearnerQueries::current()->access_state( $learner, $courses[ $state ] )['state'], $state );
			self::assertSame( $access, $listed[ $courses[ $state ] ] ?? null, $state . ' in "My learning"' );
			self::assertSame( $notice, $notices[ $courses[ $state ] ] ?? null, $state . ' notice' );
		}
		self::assertStringContainsString( 'could not be confirmed', GrantNotices::html( $learner, $courses['failed'] ) );

		// Operator: course access list, ended/failed list and access history.
		$labels = array(
			'pending' => 'waiting for confirmation',
			'active'  => 'active',
			'expired' => 'expired',
		);
		foreach ( $labels as $state => $label ) {
			self::assertStringContainsString( '<td>' . $label . '</td>', LearnersScreen::html( array( 'course' => $courses[ $state ] ), $this->admin ), $state );
		}
		foreach ( array(
			'revoked' => array( 'ended', 'voucher_voided' ),
			'failed'  => array( 'failed', 'pending_timeout' ),
		) as $state => [ $label, $reason ] ) {
			$page = LearnersScreen::html( array( 'course' => $courses[ $state ] ), $this->admin );
			self::assertStringContainsString( 'Ended or failed accesses', $page, $state );
			self::assertStringContainsString( 'learner=' . $this->learner, $page, $state . ': link to the learner' );
			self::assertStringContainsString( '<code>' . $reason . '</code>', $page, $state );
			$detail = LearnersScreen::html(
				array(
					'course'  => $courses[ $state ],
					'learner' => $this->learner,
				),
				$this->admin
			);
			self::assertStringContainsString( 'Access history', $detail, $state );
			self::assertStringContainsString( '<td>' . $label . '</td>', $detail, $state );
			self::assertStringContainsString( '<code>' . $reason . '</code>', $detail, $state );
			self::assertStringContainsString( 'fin_voucher', $detail, $state );
		}
		$h29 = $this->check( 'H-29' );
		self::assertSame( 'warn', $h29['status'] );
		$failed_uid = (string) $db->scalar( $db->prepare( 'SELECT uid FROM `' . $db->table( 'ccap_grant' ) . '` WHERE course_id = %d', $courses['failed'] ) );
		self::assertContains( 'grant:' . $failed_uid, $h29['ids'] );

		// Support and recovery: the partner confirms the redemption late, the operator reconciles it.
		$this->partners[ self::VOUCHER ]->source->change( 'rk-f', array( 'status' => 'committed' ) );
		ConnectorRecovery::current()->reconcile( Actor::user( $this->admin ), self::VOUCHER, 'rk-f', 0, wp_generate_uuid4() );
		PolicyService::flush();
		self::assertSame( 'active', LearnerQueries::current()->access_state( $learner, $courses['failed'] )['state'] );
		self::assertSame( 'confirmed', GrantNotices::for_learner( $learner, $courses['failed'] )[0]['kind'] ?? null );
		self::assertSame( 'ok', $this->check( 'H-29' )['status'] );
	}

	/**
	 * IGT-009 (E-687, captain-pro PR #55 `FrozenMapper::stored_group()`):
	 * the source-bound seat group of an order line is readable through the
	 * connector's own `grants` query – no partner reads `ccap_group`
	 * directly. Only the own source type and reference, fresh values after
	 * a seat reduction, nothing for other connectors or unknown
	 * references; feature `connectors.source_groups.v1`.
	 *
	 * @group IGT-009
	 * @group E-687
	 */
	public function test_IGT_009_source_group_lookup_through_the_query(): void {
		$this->partners(
			array(
				self::SHOP    => 'order',
				self::VOUCHER => 'voucher',
			)
		);
		self::assertTrue( ( new \CourseCaptain\Contract\Api() )->supports( 'connectors.source_groups.v1' ) );
		$c     = $this->course_named( 'Group seats' );
		$owner = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->partners[ self::SHOP ]->source->change(
			'o-9',
			array(
				'user_id' => $owner,
				'status'  => 'paid',
				'lines'   => array(
					array(
						'line'           => '2',
						'qty'            => 2,
						'seats_per_item' => 5,
						'targets'        => array( $c ),
					),
				),
			)
		);
		$this->sync( self::SHOP, 'o-9', array(), 'o-9-r1', true );
		$client = $this->partners[ self::SHOP ]->client;
		self::assertInstanceOf( ConnectorClient::class, $client );
		$answer = $client->query( 'grants', array( 'source_reference' => 'o-9' ) );
		self::assertIsArray( $answer );
		self::assertCount( 1, $answer['groups'] );
		$group = $answer['groups'][0];
		self::assertSame( array( '2', 'active', 10, 0, 'user:' . $owner, 1 ), array( $group['source_line'], $group['status'], $group['seats'], $group['occupied'], $group['owner_ref'], $group['source_revision'] ) );
		self::assertSame(
			array(
				array(
					'course_id' => $c,
					'module_id' => 0,
					'scopes'    => 'all',
				),
			),
			$group['targets']
		);
		self::assertSame( $group['group_uid'], \CourseCaptain\Access\GroupService::current()->find_by_source( 'fin_order', 'o-9:2' )['group_uid'] ?? null );

		// Seat reduction: the next read is fresh.
		$this->partners[ self::SHOP ]->source->change(
			'o-9',
			array(
				'lines' => array(
					array(
						'line'           => '2',
						'qty'            => 2,
						'refunded_qty'   => 1,
						'seats_per_item' => 5,
						'targets'        => array( $c ),
					),
				),
			)
		);
		$this->sync( self::SHOP, 'o-9', array(), 'o-9-r2', true );
		self::assertSame( 5, $client->query( 'grants', array( 'source_reference' => 'o-9' ) )['groups'][0]['seats'] );

		// Isolation: other connector, unknown reference, prefix of another reference, invalid source type.
		$voucher = $this->partners[ self::VOUCHER ]->client;
		self::assertInstanceOf( ConnectorClient::class, $voucher );
		self::assertSame( array(), $voucher->query( 'grants', array( 'source_reference' => 'o-9' ) )['groups'] );
		self::assertSame( array(), $client->query( 'grants', array( 'source_reference' => 'o-' ) )['groups'] );
		self::assertSame( array(), $client->query( 'grants', array( 'source_reference' => 'o-99' ) )['groups'] );
		self::assertNull( \CourseCaptain\Access\GroupService::current()->find_by_source( 'manual', 'o-9:2' ) );
		self::assertNull( \CourseCaptain\Access\GroupService::current()->find_by_source( 'fin_order', 'o-9:3' ) );
	}

	// ------------------------------------------------------------------
	// Helpers.
	// ------------------------------------------------------------------

	/**
	 * One check of the system status.
	 *
	 * @param string $id Check ID.
	 * @return array<string, mixed>
	 */
	private function check( string $id ): array {
		foreach ( OpsStatus::report( Actor::cli() )['checks'] as $check ) {
			if ( $id === $check['id'] ) {
				return $check;
			}
		}
		self::fail( 'no check ' . $id );
	}

	/**
	 * Envelope of `source.sync` for the current revision.
	 *
	 * @param string $id  Connector ID.
	 * @param string $ref Reference.
	 * @param string $key Idempotency key.
	 * @return array<string, mixed>
	 */
	private function sync_envelope( string $id, string $ref, string $key ): array {
		$source = $this->partners[ $id ]->source;
		return array(
			'command'         => 'source.sync',
			'schema_version'  => '1.0',
			'idempotency_key' => $key,
			'object_version'  => $source->revision( $ref ),
			'payload'         => array(
				'source_type'      => $source->source_type(),
				'source_reference' => $ref,
			),
		);
	}

	/**
	 * Grant states: `source_type|source_id|course_id` → status of the newest revision.
	 *
	 * @return array<string, string>
	 */
	private function grant_states(): array {
		$db  = Database::current();
		$out = array();
		foreach ( $db->rows( 'SELECT source_type, source_id, course_id, status FROM `' . $db->table( 'ccap_grant' ) . '` ORDER BY source_revision, id' ) as $row ) {
			$out[ $row['source_type'] . '|' . $row['source_id'] . '|' . $row['course_id'] ] = (string) $row['status'];
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Tables of the connector state (a database backup).
	 *
	 * @return array<string, list<array<string, mixed>>>
	 */
	private function snapshot_tables(): array {
		$db  = Database::current();
		$out = array();
		foreach ( array( 'ccap_grant', 'ccap_grant_event', 'ccap_inbox_event', 'ccap_outbox_event', 'ccap_outbox_delivery' ) as $table ) {
			$out[ $table ] = $db->rows( 'SELECT * FROM `' . $db->table( $table ) . '` ORDER BY id' );
		}
		return $out;
	}

	/**
	 * Restore the tables of a backup (rows replaced as a restore would).
	 *
	 * @param array<string, list<array<string, mixed>>> $backup Backup.
	 * @return void
	 */
	private function restore_tables( array $backup ): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->query( 'SET FOREIGN_KEY_CHECKS = 0' );
		foreach ( $backup as $table => $rows ) {
			$name = Database::current()->table( $table );
			$wpdb->query( "DELETE FROM `{$name}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table.
			foreach ( $rows as $row ) {
				$wpdb->insert( $name, $row );
			}
		}
		$wpdb->query( 'SET FOREIGN_KEY_CHECKS = 1' );
		// phpcs:enable
		\CourseCaptain\Cache\CacheStore::bump_user( $this->learner );
		PolicyService::flush();
	}

	/**
	 * Learning history of the learner (progress, attempts, certificates).
	 *
	 * @return array<string, list<array<string, mixed>>>
	 */
	private function history(): array {
		$db  = Database::current();
		$out = array();
		foreach ( array( 'ccap_activity_progress', 'ccap_exam_session', 'ccap_certificate' ) as $table ) {
			$out[ $table ] = $db->rows( $db->prepare( 'SELECT * FROM `' . $db->table( $table ) . '` WHERE user_id = %d ORDER BY id', $this->learner ) );
		}
		return $out;
	}

	/**
	 * Register partners for a new request and enable them (operator opt-in).
	 *
	 * @param array<string, string> $profiles Connector ID → profile; existing doubles are kept.
	 * @return void
	 */
	private function partners( array $profiles ): void {
		foreach ( $profiles as $id => $profile ) {
			if ( ! isset( $this->partners[ $id ] ) ) {
				$this->partners[ $id ] = new FinancialPartner( $id, $profile );
			}
		}
		$this->next_request( array_keys( $profiles ) );
		foreach ( array_keys( $profiles ) as $id ) {
			ConnectorRegistry::instance()->enable( Actor::cli(), $id );
		}
	}

	/**
	 * A new request in which only the given partners are active.
	 *
	 * @param string[] $ids Connector IDs.
	 * @return void
	 */
	private function next_request( array $ids ): void {
		ConnectorRegistry::reset();
		foreach ( $ids as $id ) {
			$client = ConnectorRegistry::instance()->register( $this->partners[ $id ] );
			self::assertInstanceOf( ConnectorClient::class, $client );
			$this->partners[ $id ]->client = $client;
		}
		PolicyService::flush();
	}

	/**
	 * Change a partner object and send `source.sync`.
	 *
	 * @param string               $id     Connector ID.
	 * @param string               $ref    Reference.
	 * @param array<string, mixed> $fields Changed fields (empty: resend the current state).
	 * @param string               $key    Idempotency key (default per revision).
	 * @param bool                 $resend Resend the current revision instead of changing.
	 * @return array<string, mixed> Command result.
	 */
	private function sync( string $id, string $ref, array $fields, string $key = '', bool $resend = false ): array {
		$partner = $this->partners[ $id ];
		$version = $resend ? $partner->source->revision( $ref ) : $partner->source->change( $ref, $fields );
		$client  = $partner->client;
		self::assertInstanceOf( ConnectorClient::class, $client );
		$result = $client->command(
			array(
				'command'         => 'source.sync',
				'schema_version'  => '1.0',
				'idempotency_key' => 'igt-' . ( '' === $key ? $ref . '-r' . $version : $key ),
				'object_version'  => $version,
				'payload'         => array(
					'source_type'      => $partner->source->source_type(),
					'source_reference' => $ref,
				),
			)
		);
		self::assertIsArray( $result, $id . ' ' . $ref . ': ' . ( $result instanceof \WP_Error ? $result->get_error_code() : '' ) );
		PolicyService::flush();
		return $result;
	}

	/**
	 * Fields of a source object for the learner.
	 *
	 * @param string $status  Status.
	 * @param int[]  $courses Target courses (one line each).
	 * @return array<string, mixed>
	 */
	private function order( string $status, array $courses ): array {
		$lines = array();
		foreach ( $courses as $i => $course ) {
			$lines[] = array(
				'line'    => (string) ( $i + 1 ),
				'targets' => array( $course ),
			);
		}
		return array(
			'user_id' => $this->learner,
			'status'  => $status,
			'lines'   => $lines,
		);
	}

	/**
	 * A plain published course.
	 *
	 * @param string $title Title.
	 * @return int
	 */
	private function course_named( string $title ): int {
		$id = $this->post( 'ccap_course', 0, $title );
		PolicyService::flush();
		return $id;
	}

	/**
	 * Published post.
	 *
	 * @param string $type      Type.
	 * @param int    $parent_id Parent.
	 * @param string $title     Title.
	 * @return int
	 */
	private function post( string $type, int $parent_id, string $title ): int {
		return (int) wp_insert_post(
			array(
				'post_type'    => $type,
				'post_status'  => 'publish',
				'post_parent'  => $parent_id,
				'post_author'  => $this->admin,
				'post_title'   => $title,
				'post_content' => 'content',
			)
		);
	}

	/**
	 * Published exam rule (3 questions, pass 2/3).
	 *
	 * @return int
	 */
	private function rule(): int {
		$rules = ExamRules::current();
		$admin = Actor::user( $this->admin );
		$rule  = $rules->create(
			$admin,
			$this->course,
			'g' . wp_generate_password( 4, false ),
			array(
				'min_ratio' => array(
					'num' => 2,
					'den' => 3,
				),
			),
			600
		);
		$rules->set_blueprint( $admin, $rule, $this->module, 3 );
		$rules->publish( $admin, $rule );
		return $rule;
	}

	/**
	 * Take an exam with all answers right.
	 *
	 * @param int $user User.
	 * @param int $rule Rule.
	 * @return int Session.
	 */
	private function take_exam( int $user, int $rule ): int {
		$sessions = ExamSessions::current();
		$actor    = Actor::user( $user );
		$session  = $sessions->start( $actor, $rule, null, wp_generate_uuid4(), new Randomizer( '20300115' ) );
		foreach ( array( 1, 2, 3 ) as $position ) {
			$sessions->save_answer( $actor, $session, $position, array( 'A' ) );
		}
		self::assertTrue( $sessions->submit( $actor, $session )['passed'] );
		return $session;
	}

	/**
	 * Certificates of a user.
	 *
	 * @param int $user User.
	 * @return list<array<string, mixed>>
	 */
	private function certificates( int $user ): array {
		$db = Database::current();
		return $db->rows( $db->prepare( 'SELECT * FROM `' . $db->table( 'ccap_certificate' ) . '` WHERE user_id = %d ORDER BY id', $user ) );
	}

	/**
	 * Effective access of the learner.
	 *
	 * @param int $course Course.
	 * @return bool
	 */
	private function has_access( int $course ): bool {
		PolicyService::flush();
		return 'ok' === ( new Relations( Database::current() ) )->effective_access( $this->learner, $course, 0, 'view' );
	}

	/**
	 * Outbox events of a type for one course (grant events through their grant, others through the course).
	 *
	 * @param string $type   Event type.
	 * @param int    $course Course.
	 * @return int
	 */
	private function events( string $type, int $course ): int {
		$db = Database::current();
		if ( str_starts_with( $type, 'grant.' ) ) {
			return (int) $db->scalar( $db->prepare( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_outbox_event' ) . '` e JOIN `' . $db->table( 'ccap_grant' ) . "` g ON g.uid = e.object_id WHERE e.object_type = 'grant' AND e.event_type = %s AND g.course_id = %d", $type, $course ) );
		}
		$uid = (string) $db->scalar( $db->prepare( 'SELECT uid FROM `' . $db->table( 'ccap_source_map' ) . "` WHERE object_type = 'course' AND object_id = %d", $course ) );
		return (int) $db->scalar( $db->prepare( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_outbox_event' ) . '` WHERE event_type = %s AND (object_id = %s OR course_uid = %s)', $type, $uid, $uid ) );
	}

	/**
	 * Count rows.
	 *
	 * @param string $table Table.
	 * @param string $where Condition.
	 * @return int
	 */
	private static function rows( string $table, string $where = '1=1' ): int {
		$db = Database::current();
		return (int) $db->scalar( 'SELECT COUNT(*) FROM `' . $db->table( $table ) . "` WHERE {$where}" );
	}

	/**
	 * Scalar with `%t` = table.
	 *
	 * @param string $sql   SQL.
	 * @param string $table Table.
	 * @return mixed
	 */
	private static function scalar( string $sql, string $table ) {
		$db = Database::current();
		return $db->scalar( str_replace( '%t', $db->table( $table ), $sql ) );
	}
}
