<?php
/**
 * SET-CC-03 (E-383) and SET-CC-17 (E-386): neutral confirmations at
 * self-enrollment — consent to start at once (right of withdrawal) and a
 * minimum age — off by default, required when on, stored with time and
 * text version, in the audit and in the personal data export; filter for
 * an add-on checkout text; settings export/import and WP-CLI.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Access\EnrollmentConfirmations;
use CourseCaptain\Access\SelfEnrollment;
use CourseCaptain\Activity\ActivityService;
use CourseCaptain\Admin\SettingsScreen;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Course\CoursePublisher;
use CourseCaptain\Course\CourseStructure;
use CourseCaptain\Course\ObjectIdentity;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Learner\LearningArea;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Privacy\PrivacyService;
use CourseCaptain\Question\QuestionRepository;
use CourseCaptain\Question\QuestionTypes;
use CourseCaptain\Settings\Settings;
use CourseCaptain\Settings\SettingsCommand;
use CourseCaptain\Settings\SettingsSchema;
use CourseCaptain\Settings\SettingsTransfer;
use CourseCaptain\Storage\Database;
use CourseCaptain\Tests\Support\A11yDom;

/**
 * Confirmations at self-enrollment (core form, REST, settings, privacy export).
 *
 * @group SET-CC
 * @group SET-CC-03
 * @group SET-CC-17
 */
final class SettingsEnrollmentConfirmationsTest extends SchemaTestCase {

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
	 * Published course with one module (one lesson, one question); self-enrollment on.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		delete_option( Settings::OPTION_PREFIX . 'enrollment' );
		$this->admin   = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->learner = (int) self::factory()->user->create(
			array(
				'role'       => 'subscriber',
				'user_email' => 'confirm-' . wp_generate_password( 8, false ) . '@example.org',
			)
		);
		$this->course  = $this->post( 'ccap_course', 0, 'C-Confirm' );
		PolicyService::flush();
		$admin  = Actor::user( $this->admin );
		$module = $this->post( 'ccap_module', 0, 'M' );
		CourseStructure::current()->assign_module( $admin, $this->course, $module );
		ActivityService::current()->define( $admin, $this->post( 'ccap_lesson', $module, 'L' ), 'lesson', array() );
		$repo = QuestionRepository::current();
		$id   = $repo->create(
			$admin,
			array(
				'question_type' => QuestionTypes::SINGLE,
				'question_text' => 'Q ' . wp_generate_password( 6, false ),
				'answers'       => array(
					array(
						'key'     => 'A',
						'text'    => 'a',
						'correct' => true,
					),
					array(
						'key'  => 'B',
						'text' => 'b',
					),
				),
			)
		);
		$repo->publish( $admin, $id );
		$repo->add_to_pool( $admin, $module, $id );
		CoursePublisher::current()->publish( $admin, $this->course );
		self::set( array( 'self_enrollment' => true ) );
		PolicyService::flush();
	}

	/**
	 * Cleanup.
	 */
	public function tear_down(): void {
		remove_all_filters( EnrollmentConfirmations::FILTER );
		wp_set_current_user( 0 );
		parent::tear_down();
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
	 * Save `enrollment.*` values.
	 *
	 * @param array<string, mixed> $values Values.
	 * @return array<string, mixed>
	 */
	private static function set( array $values ): array {
		return Settings::save( Actor::cli(), 'enrollment', $values, array_keys( $values ), Settings::rev( 'enrollment' ) );
	}

	/**
	 * Course UID.
	 *
	 * @return string
	 */
	private function uid(): string {
		return ( new ObjectIdentity( Database::current() ) )->ensure( get_post( $this->course ) );
	}

	/**
	 * `ccap_status` of a redirect.
	 *
	 * @param string $location URL.
	 * @return string
	 */
	private static function status_of( string $location ): string {
		parse_str( (string) wp_parse_url( $location, PHP_URL_QUERY ), $query );
		return (string) ( $query['ccap_status'] ?? '' );
	}

	/**
	 * Self-enrollment grants of a user.
	 *
	 * @param int $user User.
	 * @return list<array<string, mixed>>
	 */
	private static function grants( int $user ): array {
		$db = Database::current();
		return $db->rows( $db->prepare( 'SELECT * FROM `' . $db->table( 'ccap_grant' ) . '` WHERE user_id = %d AND source_type = %s ORDER BY id', $user, SelfEnrollment::SOURCE ) );
	}

	/**
	 * Form post of the course room.
	 *
	 * @param array<string, string> $extra Extra fields.
	 * @return array<string, string>
	 */
	private function form( array $extra = array() ): array {
		return array(
			'ccap_do'  => 'enroll',
			'_wpnonce' => wp_create_nonce( LearningArea::ENROLL_NONCE . ':' . $this->course ),
		) + $extra;
	}

	/**
	 * Expect the confirmation error with the missing parameters.
	 *
	 * @param callable $call    Call.
	 * @param array    $missing Missing parameters.
	 * @phpstan-param list<string> $missing
	 */
	private static function assertConfirmationRequired( callable $call, array $missing ): void {
		try {
			$call();
			self::fail( 'confirmation required' );
		} catch ( CourseException $e ) {
			self::assertSame( 'ccap_validation_failed', $e->error_code );
			self::assertSame( 422, $e->status );
			self::assertSame( 'confirmation_required', $e->data['reason'] );
			self::assertSame( $missing, array_keys( $e->data['errors'] ) );
		}
	}

	/**
	 * Both off by default: no boxes, enrollment without confirmations, no meta.
	 */
	public function test_SET_CC_03_17_off_by_default(): void {
		$fields = SettingsSchema::fields()['enrollment'];
		self::assertFalse( $fields['withdrawal_consent']['default'] );
		self::assertSame( '', $fields['withdrawal_consent_text']['default'] );
		self::assertNull( $fields['min_age']['default'], 'E-386: no age limit by default' );
		foreach ( array( 'withdrawal_consent', 'withdrawal_consent_text', 'min_age' ) as $field ) {
			self::assertSame( 'unreviewed', $fields[ $field ]['legal_review'], $field . ' marked unreviewed' );
		}
		self::assertSame( array(), EnrollmentConfirmations::required() );
		$actor = Actor::user( $this->learner );
		wp_set_current_user( $this->learner );
		$room = LearningArea::page( $actor, 'kurs/' . $this->uid() );
		self::assertStringContainsString( 'value="enroll"', $room );
		self::assertStringNotContainsString( 'ccap-enroll-confirmations', $room );
		self::assertSame( 'enrolled', self::status_of( LearningArea::handle_post( $actor, 'kurs/' . $this->uid(), $this->form() ) ) );
		$grants = self::grants( $this->learner );
		self::assertCount( 1, $grants );
		self::assertNull( $grants[0]['meta'] );
	}

	/**
	 * E-383: the consent box is required when on; time, text and text
	 * version land in the grant, the audit entry and the privacy export.
	 */
	public function test_SET_CC_03_withdrawal_consent_required_and_stored(): void {
		self::set( array( 'withdrawal_consent' => true ) );
		$actor = Actor::user( $this->learner );
		wp_set_current_user( $this->learner );
		$standard = EnrollmentConfirmations::standard_text( EnrollmentConfirmations::WITHDRAWAL );
		$room     = LearningArea::page( $actor, 'kurs/' . $this->uid() );
		self::assertStringContainsString( '<legend>Required confirmations</legend>', $room );
		self::assertStringContainsString( 'name="confirm_withdrawal" value="1" required', $room );
		self::assertStringContainsString( esc_html( $standard ), $room );
		self::assertStringNotContainsString( 'confirm_min_age', $room );
		self::assertSame( array(), A11yDom::document_problems( $room ) );

		// Without the box: nothing created, the room marks the box.
		self::assertSame( 'confirmation_required', self::status_of( LearningArea::handle_post( $actor, 'kurs/' . $this->uid(), $this->form() ) ) );
		self::assertSame( array(), self::grants( $this->learner ) );
		$room = LearningArea::page( $actor, 'kurs/' . $this->uid(), 'confirmation_required' );
		self::assertStringContainsString( 'role="alert">Please tick the required confirmations to enroll.', $room );
		self::assertStringContainsString( 'aria-invalid="true"', $room );
		self::assertSame( array(), A11yDom::document_problems( $room ) );
		self::assertConfirmationRequired( fn() => SelfEnrollment::current()->enroll( $actor, $this->course, array( 'confirm_withdrawal' => '0' ) ), array( 'confirm_withdrawal' ) );

		// With the box.
		$before = Database::current()->now();
		self::assertSame( 'enrolled', self::status_of( LearningArea::handle_post( $actor, 'kurs/' . $this->uid(), $this->form( array( 'confirm_withdrawal' => '1' ) ) ) ) );
		$grants = self::grants( $this->learner );
		self::assertCount( 1, $grants );
		$records = EnrollmentConfirmations::from_meta( $grants[0]['meta'] );
		self::assertSame( array( 'withdrawal' ), array_keys( $records ) );
		self::assertSame( $standard, $records['withdrawal']['text'] );
		self::assertSame( EnrollmentConfirmations::version( $standard ), $records['withdrawal']['version'] );
		self::assertMatchesRegularExpression( '/^sha256:[0-9a-f]{16}$/', $records['withdrawal']['version'] );
		self::assertGreaterThanOrEqual( $before, $records['withdrawal']['confirmed_at'] );
		self::assertSame( 'en_US', $records['withdrawal']['locale'] );

		// Audit entry names the text version.
		$db    = Database::current();
		$audit = $db->row( $db->prepare( 'SELECT context FROM `' . $db->table( 'ccap_audit_log' ) . "` WHERE action = 'grant.self_enrolled' AND object_id = %s", (string) $grants[0]['id'] ) );
		self::assertNotNull( $audit );
		self::assertSame( array( 'withdrawal' => $records['withdrawal']['version'] ), json_decode( (string) $audit['context'], true )['confirmations'] );

		// Personal data export.
		$export = PrivacyService::export( (string) get_userdata( $this->learner )->user_email );
		$items  = array_values( array_filter( $export['data'], static fn( array $item ): bool => 'cc-enrollment-confirmations' === $item['group_id'] ) );
		self::assertCount( 1, $items );
		$values = array_column( $items[0]['data'], 'value', 'name' );
		self::assertSame( 'withdrawal', $values['confirmation'] );
		self::assertSame( (string) $this->course, $values['course_id'] );
		self::assertSame( $records['withdrawal']['confirmed_at'], $values['confirmed_at'] );
		self::assertSame( $records['withdrawal']['version'], $values['version'] );
		self::assertSame( $standard, $values['text'] );

		// A repeated request returns the existing grant without asking again.
		self::assertFalse( SelfEnrollment::current()->enroll( $actor, $this->course )['created'] );

		// Own text = new version; the add-on filter wins and gets kind, course and context.
		self::set( array( 'withdrawal_consent_text' => 'Ich will sofort beginnen.' ) );
		self::assertSame( 'Ich will sofort beginnen.', EnrollmentConfirmations::text( EnrollmentConfirmations::WITHDRAWAL, $this->course ) );
		$seen = array();
		add_filter(
			EnrollmentConfirmations::FILTER,
			static function ( $text, $kind, $course, $context ) use ( &$seen ) {
				$seen[] = array( $kind, $course, $context );
				return 'checkout' === $context ? 'Kassentext des Add-ons' : $text;
			},
			10,
			4
		);
		self::assertSame( 'Kassentext des Add-ons', EnrollmentConfirmations::text( EnrollmentConfirmations::WITHDRAWAL, $this->course, 'checkout' ) );
		self::assertSame( array( 'withdrawal', $this->course, 'checkout' ), $seen[0] );
		$other = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		SelfEnrollment::current()->enroll( Actor::user( $other ), $this->course, array( 'confirm_withdrawal' => true ) );
		$record = EnrollmentConfirmations::from_meta( self::grants( $other )[0]['meta'] )['withdrawal'];
		self::assertSame( 'Ich will sofort beginnen.', $record['text'] );
		self::assertNotSame( $records['withdrawal']['version'], $record['version'], 'changed text = new version' );

		// REST: 422 without, 200 with the confirmation.
		$third = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $third );
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Core hook under test.
		$response = rest_do_request( new \WP_REST_Request( 'POST', '/course-captain/v1/courses/' . $this->uid() . '/enrollment' ) );
		self::assertSame( 422, $response->get_status() );
		self::assertSame( 'ccap_validation_failed', $response->get_data()['code'] );
		self::assertSame( 'confirmation_required', $response->get_data()['data']['reason'] ?? $response->get_data()['reason'] ?? null, (string) wp_json_encode( $response->get_data() ) );
		$request = new \WP_REST_Request( 'POST', '/course-captain/v1/courses/' . $this->uid() . '/enrollment' );
		$request->set_param( 'confirm_withdrawal', true );
		$response = rest_do_request( $request );
		self::assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		self::assertTrue( $response->get_data()['created'] );
		self::assertArrayHasKey( 'withdrawal', EnrollmentConfirmations::from_meta( self::grants( $third )[0]['meta'] ) );
	}

	/**
	 * E-386: minimum age set by the operator; both confirmations together.
	 */
	public function test_SET_CC_17_min_age_confirmation(): void {
		foreach ( array( 0, 100, 'x' ) as $bad ) {
			try {
				self::set( array( 'min_age' => $bad ) );
				self::fail( 'min_age 1–99 only' );
			} catch ( CourseException $e ) {
				self::assertSame( 'ccap_validation_failed', $e->error_code );
				self::assertArrayHasKey( 'min_age', $e->data['fields'] );
			}
		}
		self::set( array( 'min_age' => 16 ) );
		self::assertSame( array( 'min_age' ), EnrollmentConfirmations::required() );
		$actor = Actor::user( $this->learner );
		wp_set_current_user( $this->learner );
		$room = LearningArea::page( $actor, 'kurs/' . $this->uid() );
		self::assertStringContainsString( 'name="confirm_min_age" value="1" required', $room );
		self::assertStringContainsString( 'I am at least 16 years old or have the consent of a parent or guardian.', $room );
		self::assertSame( array(), A11yDom::document_problems( $room ) );
		self::assertConfirmationRequired( fn() => SelfEnrollment::current()->enroll( $actor, $this->course ), array( 'confirm_min_age' ) );

		self::set( array( 'withdrawal_consent' => true ) );
		self::assertSame( array( 'withdrawal', 'min_age' ), EnrollmentConfirmations::required() );
		self::assertConfirmationRequired( fn() => SelfEnrollment::current()->enroll( $actor, $this->course, array( 'confirm_min_age' => '1' ) ), array( 'confirm_withdrawal' ) );
		self::assertSame( array(), self::grants( $this->learner ) );
		SelfEnrollment::current()->enroll(
			$actor,
			$this->course,
			array(
				'confirm_min_age'    => '1',
				'confirm_withdrawal' => '1',
			)
		);
		$records = EnrollmentConfirmations::from_meta( self::grants( $this->learner )[0]['meta'] );
		self::assertSame( array( 'withdrawal', 'min_age' ), array_keys( $records ) );
		self::assertSame( 16, $records['min_age']['min_age'] );
		self::assertSame( 'I am at least 16 years old or have the consent of a parent or guardian.', $records['min_age']['text'] );
		self::assertSame( EnrollmentConfirmations::version( $records['min_age']['text'] ), $records['min_age']['version'] );
		$export = PrivacyService::export( (string) get_userdata( $this->learner )->user_email );
		$kinds  = array();
		foreach ( $export['data'] as $item ) {
			if ( 'cc-enrollment-confirmations' === $item['group_id'] ) {
				$kinds[] = array_column( $item['data'], 'value', 'name' )['confirmation'];
			}
		}
		self::assertSame( array( 'withdrawal', 'min_age' ), $kinds );

		// Empty again = no limit.
		self::set( array( 'min_age' => null ) );
		self::assertSame( array( 'withdrawal' ), EnrollmentConfirmations::required() );
	}

	/**
	 * Settings tab: the three fields with the "unreviewed – legal review"
	 * marking; export/import and WP-CLI through the register.
	 */
	public function test_SET_CC_03_17_settings_tab_export_import_cli(): void {
		$html = SettingsScreen::html( array( 'tab' => 'enrollment' ), $this->admin );
		foreach ( array( 'withdrawal_consent', 'withdrawal_consent_text', 'min_age' ) as $field ) {
			self::assertStringContainsString( 'name="_fields[]" value="' . $field . '"', $html );
			self::assertMatchesRegularExpression( '/id="ccap-field-enrollment-' . str_replace( '_', '-', $field ) . '-legal"[^>]*>.*?<strong class="ccap-unreviewed">unreviewed<\/strong> – legal review needed/s', $html, $field );
		}
		self::assertStringContainsString( 'Confirmations at self-enrollment', $html );
		self::assertSame( array(), A11yDom::fragment_problems( $html ) );
		$doc = (string) file_get_contents( dirname( __DIR__, 2 ) . '/docs/EINSTELLUNGEN.md' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Handbook.
		self::assertStringContainsString( '| `enrollment.withdrawal_consent` | Ask for consent to start at once (right of withdrawal) (ungeprüft – Rechtsprüfung) |', $doc );
		self::assertStringContainsString( '| `enrollment.min_age` | Minimum age for self-enrollment (ungeprüft – Rechtsprüfung) |', $doc );

		$admin = Actor::user( $this->admin );
		self::set(
			array(
				'withdrawal_consent'      => true,
				'withdrawal_consent_text' => 'Text A',
				'min_age'                 => 14,
			)
		);
		$file = SettingsTransfer::export( $admin );
		self::assertTrue( $file['tabs']['enrollment']['values']['withdrawal_consent'] );
		self::assertSame( 'Text A', $file['tabs']['enrollment']['values']['withdrawal_consent_text'] );
		self::assertSame( 14, $file['tabs']['enrollment']['values']['min_age'] );
		self::set(
			array(
				'withdrawal_consent'      => false,
				'withdrawal_consent_text' => '',
				'min_age'                 => null,
			)
		);
		SettingsTransfer::import(
			$admin,
			SettingsTransfer::parse( (string) wp_json_encode( $file ) ),
			array(
				'apply' => true,
				'tabs'  => array( 'enrollment' ),
			)
		);
		self::assertTrue( Settings::get( 'enrollment.withdrawal_consent' ) );
		self::assertSame( 'Text A', Settings::get( 'enrollment.withdrawal_consent_text' ) );
		self::assertSame( 14, Settings::get( 'enrollment.min_age' ) );

		$cli = SettingsCommand::execute( 'set', array( 'enrollment.min_age', '18' ), array(), Actor::cli() );
		self::assertSame( 0, $cli['exit'], implode( "\n", $cli['lines'] ) );
		self::assertSame( 18, Settings::get( 'enrollment.min_age' ) );
		$cli = SettingsCommand::execute( 'set', array( 'enrollment.min_age', '120' ), array(), Actor::cli() );
		self::assertSame( 1, $cli['exit'] );
		self::assertSame( 18, Settings::get( 'enrollment.min_age' ), 'nothing saved' );
		$cli = SettingsCommand::execute( 'set', array( 'enrollment.withdrawal_consent', 'false' ), array(), Actor::cli() );
		self::assertSame( 0, $cli['exit'], implode( "\n", $cli['lines'] ) );
		self::assertFalse( Settings::get( 'enrollment.withdrawal_consent' ) );
	}
}
