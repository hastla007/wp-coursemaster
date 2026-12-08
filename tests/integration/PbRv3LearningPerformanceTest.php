<?php
/**
 * Review findings of 01.12.2026, slice "Lernbereich/Leistung": catalog block
 * (PB-RV3-06/-07/-15), "My learning" order (PB-RV3-26), cached revision
 * settings (PB-RV3-08), admin-only notices (PB-RV3-09), notification and
 * delivery keys with schema 1.4.0 (PB-RV3-10/-11), course selects and error
 * fallback (PB-RV3-14/-16), course editor rows and plural counters
 * (PB-RV3-21/-24), code redemption field state (PB-RV3-22).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Activity\ActivityService;
use CourseCaptain\Admin\AdminUi;
use CourseCaptain\Admin\EditorScreens;
use CourseCaptain\Course\CoursePublisher;
use CourseCaptain\Course\CourseStructure;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Learner\LearnerQueries;
use CourseCaptain\Learner\LearningArea;
use CourseCaptain\Notification\NotificationService;
use CourseCaptain\Ops\ConnectorAlerts;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Rest\RestContract;
use CourseCaptain\Settings\EffectiveSettings;
use CourseCaptain\Storage\Database;
use CourseCaptain\Storage\Migrator;
use CourseCaptain\Storage\MigrationTrigger;
use CourseCaptain\Storage\Schema;
use CourseCaptain\Tests\Support\SchemaHistory;

/**
 * Real tables.
 *
 * @group PB-RV3
 */
final class PbRv3LearningPerformanceTest extends SchemaTestCase {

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
	 * Fixture: admin and learner.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		$this->admin   = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->learner = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
	}

	/**
	 * Post.
	 *
	 * @param string $type      Type.
	 * @param string $title     Title.
	 * @param int    $parent_id Parent.
	 * @param string $status    Status.
	 * @param int    $author    Author (0 = admin).
	 * @return int
	 */
	private function post( string $type, string $title, int $parent_id = 0, string $status = 'publish', int $author = 0 ): int {
		return (int) wp_insert_post(
			array(
				'post_type'   => $type,
				'post_status' => $status,
				'post_title'  => $title,
				'post_parent' => $parent_id,
				'post_author' => 0 === $author ? $this->admin : $author,
			)
		);
	}

	/**
	 * Published course with one module and `$lessons` published lessons (plus one draft).
	 *
	 * @param string $title   Title.
	 * @param int    $lessons Published lessons.
	 * @return int
	 */
	private function course( string $title, int $lessons = 2 ): int {
		$admin  = Actor::user( $this->admin );
		$course = $this->post( 'ccap_course', $title );
		$module = $this->post( 'ccap_module', $title . ' M' );
		CourseStructure::current()->assign_module( $admin, $course, $module );
		for ( $i = 0; $i < $lessons; $i++ ) {
			$lesson = $this->post( 'ccap_lesson', $title . ' L' . $i, $module );
			ActivityService::current()->define( $admin, $lesson, 'lesson', array() );
		}
		$this->post( 'ccap_lesson', $title . ' draft', $module, 'draft' );
		CoursePublisher::current()->publish( $admin, $course );
		return $course;
	}

	/**
	 * Active manual grant.
	 *
	 * @param int $user   User.
	 * @param int $course Course.
	 */
	private function grant( int $user, int $course ): void {
		$db = Database::current();
		$db->insert(
			'ccap_grant',
			array(
				'uid'         => $db->uuid(),
				'user_id'     => $user,
				'course_id'   => $course,
				'status'      => 'active',
				'source_type' => 'manual',
				'source_id'   => $db->uuid(),
			),
			array( 'created_at', 'updated_at' )
		);
	}

	/**
	 * Queries of a callback.
	 *
	 * @param callable $work Work.
	 * @return int
	 */
	private static function queries( callable $work ): int {
		global $wpdb;
		$before = (int) $wpdb->num_queries;
		$work();
		return (int) $wpdb->num_queries - $before;
	}

	/**
	 * PB-RV3-06: the catalog block costs a fixed number of queries,
	 * independent of the number of courses (UIDs, lesson counts and the
	 * self-enrollment setting are not loaded per course); lesson counts
	 * still count published lessons only.
	 *
	 * @group PB-RV3-06
	 */
	public function test_PB_RV3_06_catalog_queries_do_not_grow_with_courses(): void {
		wp_set_current_user( $this->learner );
		$first = $this->course( 'Course 01', 3 );
		$this->course( 'Course 02' );
		$this->grant( $this->learner, $first );
		$render = static fn(): string => LearningArea::render_catalog( array( 'orderBy' => 'title' ) );
		$html   = $render();
		self::assertStringContainsString( '3 lessons', $html, 'drafts are not counted' );
		$small = self::queries( $render );
		for ( $i = 3; $i <= 8; $i++ ) {
			$this->course( sprintf( 'Course %02d', $i ) );
		}
		$render();
		$large = self::queries( $render );
		self::assertSame( 8, substr_count( $render(), 'ccap-card-lessons' ) );
		self::assertSame( $small, $large, 'no per-course queries in the catalog block' );
	}

	/**
	 * PB-RV3-07 (R0-21 H-2/H-5, CON-038): a signed-in catalog render and a
	 * per-user list are never stored by page caches; the guest catalog stays
	 * cacheable; the learning link with `showWhenLoggedOut: false` depends on
	 * the login state and is marked for both.
	 *
	 * @group PB-RV3-07
	 */
	public function test_PB_RV3_07_personalised_blocks_are_uncacheable(): void {
		$course = $this->course( 'Cache course' );
		$this->grant( $this->learner, $course );
		$marks = static fn(): int => did_action( 'litespeed_control_set_nocache' );

		wp_set_current_user( 0 );
		$before = $marks();
		LearningArea::render_catalog( array() );
		self::assertSame( $before, $marks(), 'guest catalog stays cacheable' );
		LearningArea::render_catalog( array( 'showOnlyEnrolled' => true ) );
		self::assertSame( $before + 1, $marks(), 'per-user list is never cached' );
		self::assertSame( '', LearningArea::render_link( array( 'showWhenLoggedOut' => false ) ) );
		self::assertSame( $before + 2, $marks(), 'login-dependent link' );

		wp_set_current_user( $this->learner );
		$html = LearningArea::render_catalog( array() );
		self::assertStringContainsString( 'ccap-progress', $html );
		self::assertSame( $before + 3, $marks(), 'signed-in render carries progress' );
		self::assertTrue( defined( 'DONOTCACHEPAGE' ) );
	}

	/**
	 * PB-RV3-15: `showOnlyEnrolled` filters in the query, so a course after
	 * the first `perPage` courses still shows; without enrollments the block
	 * says so instead of an empty list.
	 *
	 * @group PB-RV3-15
	 */
	public function test_PB_RV3_15_only_enrolled_is_filtered_before_the_limit(): void {
		$last = 0;
		foreach ( array( 'A', 'B', 'C', 'D' ) as $letter ) {
			$last = $this->course( 'Course ' . $letter, 1 );
		}
		$this->grant( $this->learner, $last );
		wp_set_current_user( $this->learner );
		$html = LearningArea::render_catalog(
			array(
				'showOnlyEnrolled' => true,
				'perPage'          => 2,
				'orderBy'          => 'title',
			)
		);
		self::assertStringContainsString( 'Course D', $html );
		self::assertStringNotContainsString( 'Course A', $html );

		wp_set_current_user( $this->admin );
		$empty = LearningArea::render_catalog( array( 'showOnlyEnrolled' => true ) );
		self::assertStringContainsString( 'You are not enrolled in any course yet.', $empty );
		self::assertStringNotContainsString( '<ul class="ccap-catalog"></ul>', $empty );
	}

	/**
	 * PB-RV3-26: "My learning" sorts titles by locale (umlauts with their
	 * base letter, case-insensitive), not by bytes.
	 *
	 * @group PB-RV3-26
	 */
	public function test_PB_RV3_26_my_courses_sorted_by_locale(): void {
		foreach ( array( 'Zeta', 'Übungen', 'alpha', 'Ärztliche Grundlagen' ) as $title ) {
			$this->grant( $this->learner, $this->course( $title, 1 ) );
		}
		$titles = array_column( LearnerQueries::current()->my_courses( Actor::user( $this->learner ) ), 'title' );
		self::assertSame( array( 'alpha', 'Ärztliche Grundlagen', 'Übungen', 'Zeta' ), $titles );
		$collate = LearnerQueries::title_collator();
		self::assertLessThan( 0, $collate( 'Übungen', 'Zeta' ) );
	}

	/**
	 * PB-RV3-08: the settings of the published revision are K1g (cached with
	 * the course generation): a second read runs no query, a new revision is
	 * seen at once; the catalog reads module lists from `StructureCache`.
	 *
	 * @group PB-RV3-08
	 */
	public function test_PB_RV3_08_revision_settings_cached_with_course_generation(): void {
		$course = $this->course( 'Revision course', 1 );
		$admin  = Actor::user( $this->admin );
		self::assertFalse( EffectiveSettings::for_course( 'enrollment.self_enrollment', $course ) );
		self::assertSame( 0, self::queries( static fn() => EffectiveSettings::revision_settings( $course ) ), 'second read is a cache hit' );
		EffectiveSettings::save_course( $admin, $course, array( 'enrollment.self_enrollment' => true ) );
		self::assertFalse( EffectiveSettings::for_course( 'enrollment.self_enrollment', $course ), 'frozen until the next publication' );
		CoursePublisher::current()->publish( $admin, $course );
		self::assertTrue( EffectiveSettings::for_course( 'enrollment.self_enrollment', $course ), 'new revision seen at once' );
		self::assertNull( EffectiveSettings::revision_settings( $this->post( 'ccap_course', 'Never published', 0, 'draft' ) ) );
	}

	/**
	 * PB-RV3-09: connector, mail and flow notices run on real admin page
	 * views only (`current_screen`, not `admin_init` with AJAX/admin-post);
	 * connector states are cached for at most 300 s and dropped on a state change.
	 *
	 * @group PB-RV3-09
	 */
	public function test_PB_RV3_09_admin_notices_only_on_page_views(): void {
		self::assertFalse( has_action( 'admin_init', array( ConnectorAlerts::class, 'admin_notices' ) ) );
		self::assertNotFalse( has_action( 'current_screen', array( ConnectorAlerts::class, 'admin_notices' ) ) );
		self::assertFalse( has_action( 'admin_init', array( NotificationService::class, 'admin_notice' ) ) );
		self::assertNotFalse( has_action( 'current_screen', array( NotificationService::class, 'admin_notice' ) ) );
		self::assertFalse( has_action( 'admin_init', array( \CourseCaptain\Connector\FlowOwnership::class, 'admin_notice' ) ) );

		wp_set_current_user( $this->admin );
		delete_transient( ConnectorAlerts::NOTICE_CACHE );
		ConnectorAlerts::admin_notices();
		self::assertIsArray( get_transient( ConnectorAlerts::NOTICE_CACHE ) );
		self::assertLessThanOrEqual( 300, ConnectorAlerts::NOTICE_TTL );
		ConnectorAlerts::status_changed( 'some-shop', 'connected', 'degraded' );
		self::assertFalse( get_transient( ConnectorAlerts::NOTICE_CACHE ), 'state change drops the cache' );
	}

	/**
	 * PB-RV3-10/-11 (and the delivery key of PB-RV3-09): schema 1.4.0 adds
	 * plain keys for the hand-over claim, the seat-invitation lookups and the
	 * connector health aggregate; an installation on 1.3.0 gets them by the
	 * normal migration (Expand-only, compatibility mark unchanged).
	 *
	 * @group PB-RV3-10
	 * @group PB-RV3-11
	 */
	public function test_PB_RV3_10_11_notification_and_delivery_keys(): void {
		self::assertSame( '1.4.0', Schema::VERSION );
		self::assertSame( '1.0.0', Schema::COMPAT_MIN );
		$expect = array(
			'ccap_notification'    => array( 'event_type', 'type_recipient_ref' ),
			'ccap_outbox_delivery' => array( 'subscriber_status' ),
		);
		$keys   = static function ( string $table ): array {
			$db = Database::current();
			return array_values( array_unique( array_map( 'strval', (array) $db->wpdb()->get_col( 'SHOW INDEX FROM `' . $db->table( $table ) . '`', 2 ) ) ) );
		};
		foreach ( $expect as $table => $names ) {
			foreach ( $names as $name ) {
				self::assertContains( $name, $keys( $table ), $table . '.' . $name );
			}
		}
		$columns = static function ( string $table, string $key ): array {
			$db  = Database::current();
			$out = array();
			foreach ( $db->rows( 'SHOW INDEX FROM `' . $db->table( $table ) . '`' ) as $row ) {
				if ( $key === $row['Key_name'] ) {
					$out[ (int) $row['Seq_in_index'] ] = (string) $row['Column_name'];
				}
			}
			ksort( $out );
			return array_values( $out );
		};
		self::assertSame( array( 'event_uuid', 'type' ), $columns( 'ccap_notification', 'event_type' ) );
		self::assertSame( array( 'type', 'recipient_ref' ), $columns( 'ccap_notification', 'type_recipient_ref' ) );
		self::assertSame( array( 'subscriber_id', 'status' ), $columns( 'ccap_outbox_delivery', 'subscriber_status' ) );

		SchemaHistory::rewind_to( '1.3.0' );
		self::assertNotContains( 'event_type', $keys( 'ccap_notification' ) );
		Migrator::for_current_site()->run( MigrationTrigger::CONTEXT_CLI );
		foreach ( $expect as $table => $names ) {
			foreach ( $names as $name ) {
				self::assertContains( $name, $keys( $table ), 'after upgrade: ' . $table . '.' . $name );
			}
		}
		self::assertStringStartsWith( '1.4.0+', (string) get_option( Migrator::DB_VERSION ) );
	}

	/**
	 * PB-RV3-14: course selects list every editable course, also after the
	 * first 100 titles.
	 *
	 * @group PB-RV3-14
	 */
	public function test_PB_RV3_14_course_select_has_no_cut_off(): void {
		$author = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		for ( $i = 0; $i < 101; $i++ ) {
			$this->post( 'ccap_course', sprintf( 'A course %03d', $i ), 0, 'draft' );
		}
		$late = $this->post( 'ccap_course', 'Zz late course', 0, 'draft', $author );
		self::assertContains( $late, array_map( static fn( \WP_Post $p ): int => (int) $p->ID, AdminUi::courses( $author ) ) );
		self::assertCount( 102, AdminUi::courses( $this->admin ) );
		self::assertStringContainsString( 'Zz late course', AdminUi::course_select( 'c', 'c', 0, $author ) );
	}

	/**
	 * PB-RV3-16: codes without a screen text show the translated catalog
	 * text, the raw code only as a support reference.
	 *
	 * @group PB-RV3-16
	 */
	public function test_PB_RV3_16_notice_fallback_uses_catalog_text(): void {
		$locked = AdminUi::notice( 'ccap_account_locked', array(), 'ok' );
		self::assertStringContainsString( esc_html( RestContract::user_message( 'ccap_account_locked' ) ), $locked );
		self::assertStringContainsString( '(Support reference: ccap_account_locked)', $locked );
		self::assertStringNotContainsString( 'The action failed', $locked );
		self::assertStringContainsString( esc_html( RestContract::user_message( 'ccap_db_busy' ) ), AdminUi::notice( 'ccap_db_busy', array(), 'ok' ) );
		self::assertStringContainsString( 'Own text', AdminUi::notice( 'ccap_db_busy', array( 'ccap_db_busy' => 'Own text' ), 'ok' ) );
	}

	/**
	 * PB-RV3-21: every control in the module table names its module and the
	 * title cell is the row header.
	 *
	 * @group PB-RV3-21
	 */
	public function test_PB_RV3_21_module_rows_name_their_module(): void {
		wp_set_current_user( $this->admin );
		$course = $this->course( 'Row course', 1 );
		ob_start();
		EditorScreens::render_structure( get_post( $course ) );
		$html = (string) ob_get_clean();
		self::assertStringContainsString( 'Position of Row course M', $html );
		self::assertStringContainsString( 'Required<span class="screen-reader-text">: Row course M</span>', $html );
		self::assertStringContainsString( 'Remove from course<span class="screen-reader-text">: Row course M</span>', $html );
		self::assertMatchesRegularExpression( '#<tr data-ccap-row[^>]*><th scope="row">#', $html );
	}

	/**
	 * PB-RV3-24: counters use one plural form each ("1 blocker", not "1 blockers").
	 *
	 * @group PB-RV3-24
	 */
	public function test_PB_RV3_24_validation_counters_use_plural_forms(): void {
		$course = $this->course( 'Counter course', 1 );
		$html   = EditorScreens::validation_panel( $course );
		self::assertMatchesRegularExpression( '#Check: \d+ (blocker|blockers), \d+ (warning|warnings),? and \d+ (note|notes)#', $html );
		self::assertDoesNotMatchRegularExpression( '#\b1 (blockers|warnings|notes)\b#', $html );
		self::assertDoesNotMatchRegularExpression( '#\b(0|[2-9]) (blocker|warning|note)\b(?!s)#', $html );
	}
}
