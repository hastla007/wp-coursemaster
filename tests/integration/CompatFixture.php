<?php
/**
 * Shared fixture of the R3-11 compatibility tests.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Access\GrantService;
use CourseCaptain\Activity\ActivityService;
use CourseCaptain\Connector\ConnectorClient;
use CourseCaptain\Connector\ConnectorRegistry;
use CourseCaptain\Course\CoursePublisher;
use CourseCaptain\Course\CourseStructure;
use CourseCaptain\Course\ObjectIdentity;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Learning\Notes;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Storage\Database;
use CourseCaptain\Storage\Migrator;
use CourseCaptain\Storage\Schema;
use CourseCaptain\Tests\Support\FakeConnector;

/**
 * Installed plugin with one published course (one module, one lesson),
 * an administrator and a learner. Real tables (SchemaTestCase).
 */
trait CompatFixture {

	/**
	 * Administrator.
	 *
	 * @var int
	 */
	private int $admin = 0;

	/**
	 * Learner.
	 *
	 * @var int
	 */
	private int $learner = 0;

	/**
	 * Course.
	 *
	 * @var int
	 */
	private int $course = 0;

	/**
	 * Lesson.
	 *
	 * @var int
	 */
	private int $lesson = 0;

	/**
	 * Activate and build the course.
	 *
	 * @return void
	 */
	private function install_fixture(): void {
		Plugin::activate( false );
		ConnectorRegistry::reset();
		$tag           = strtolower( wp_generate_password( 8, false ) );
		$this->admin   = (int) self::factory()->user->create(
			array(
				'role'       => 'administrator',
				'user_email' => 'r311-admin-' . $tag . '@example.org',
			)
		);
		$this->learner = (int) self::factory()->user->create(
			array(
				'role'       => 'subscriber',
				'user_email' => 'r311-learner-' . $tag . '@example.org',
			)
		);
		$admin         = Actor::user( $this->admin );
		$this->course  = $this->compat_post( 'ccap_course', 'Compat course' );
		$module        = $this->compat_post( 'ccap_module', 'Compat module' );
		CourseStructure::current()->assign_module( $admin, $this->course, $module );
		$this->lesson = $this->compat_post( 'ccap_lesson', 'Compat lesson', $module );
		ActivityService::current()->define( $admin, $this->lesson, 'lesson', array(), array( 'type' => 'manual_confirm' ) );
		CoursePublisher::current()->publish( $admin, $this->course );
		PolicyService::flush();
	}

	/**
	 * Remove hooks of the fixture.
	 *
	 * @return void
	 */
	private function remove_fixture_hooks(): void {
		ConnectorRegistry::reset();
		remove_all_actions( 'course_captain_register_connectors_v1' );
		remove_all_actions( 'course_captain_connector_status_changed' );
		remove_all_actions( 'course_captain_loaded_v1' );
		wp_set_current_user( 0 );
		self::drop_future();
	}

	/**
	 * Published post.
	 *
	 * @param string $type   Post type.
	 * @param string $title  Title.
	 * @param int    $parent_id Parent.
	 * @return int
	 */
	private function compat_post( string $type, string $title, int $parent_id = 0 ): int {
		return (int) wp_insert_post(
			array(
				'post_type'    => $type,
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => $title . ' text.',
				'post_parent'  => $parent_id,
				'post_author'  => $this->admin,
			)
		);
	}

	/**
	 * Manual grant through the service (events, outbox).
	 *
	 * @param int|null $user User (default learner).
	 * @return int Grant ID.
	 */
	private function manual_grant( ?int $user = null ): int {
		$id = GrantService::current()->grant_manual( Actor::user( $this->admin ), $user ?? $this->learner, $this->course, wp_generate_uuid4(), 'Test fixture: manual grant r311' );
		PolicyService::flush();
		return $id;
	}

	/**
	 * Note of the learner through the service.
	 *
	 * @param string $body Body.
	 * @return void
	 */
	private function write_note( string $body ): void {
		Notes::current()->create( Actor::user( $this->learner ), $this->course, $this->lesson, $body );
	}

	/**
	 * Legacy inbox row as the 1.0.0/1.1.0 schema stored it (no command columns).
	 *
	 * @param string $event_id Event ID.
	 * @return void
	 */
	private static function legacy_inbox_row( string $event_id ): void {
		$db = Database::current();
		$db->insert_values(
			'ccap_inbox_event',
			array(
				'connector_id'     => 'legacy',
				'event_id'         => $event_id,
				'contract_version' => '1.0',
				'event_type'       => 'order.changed',
				'payload'          => '{}',
				'payload_hash'     => str_repeat( 'b', 64 ),
				'occurred_at'      => $db->now(),
				'received_at'      => $db->now(),
			)
		);
	}

	/**
	 * Count rows.
	 *
	 * @param string $table Table.
	 * @param string $where Condition (literal, test-owned).
	 * @return int
	 */
	private static function count_rows( string $table, string $where = '1=1' ): int {
		$db = Database::current();
		return (int) $db->scalar( 'SELECT COUNT(*) FROM `' . $db->table( $table ) . '` WHERE ' . $where );
	}

	/**
	 * Register (and enable) a connector.
	 *
	 * @param FakeConnector $connector Connector.
	 * @param bool          $enable    Operator opt-in.
	 * @return ConnectorClient
	 */
	private function connect_fake( FakeConnector $connector, bool $enable = true ): ConnectorClient {
		$client = ConnectorRegistry::instance()->register( $connector );
		self::assertInstanceOf( ConnectorClient::class, $client );
		if ( $enable ) {
			ConnectorRegistry::instance()->enable( Actor::cli(), $connector->id );
		}
		return $client;
	}

	/**
	 * `grant.create` command of the fake source.
	 *
	 * @param string   $key       Idempotency key.
	 * @param string   $reference Source reference.
	 * @param int|null $user      Learner (default fixture learner).
	 * @return array<string, mixed>
	 */
	private function grant_command( string $key, string $reference = 'order:311', ?int $user = null ): array {
		return array(
			'command'         => 'grant.create',
			'schema_version'  => '1.0',
			'idempotency_key' => 'r311-' . $key,
			'payload'         => array(
				'source_type'      => 'fake',
				'source_reference' => $reference,
				'user_id'          => $user ?? $this->learner,
				'course_id'        => $this->course,
			),
		);
	}

	/**
	 * REST call as the given user.
	 *
	 * @param string               $method Method.
	 * @param string               $path   Path below the namespace.
	 * @param array<string, mixed> $params Parameters.
	 * @return \WP_REST_Response
	 */
	private static function compat_rest( string $method, string $path, array $params = array() ): \WP_REST_Response {
		$request = new \WP_REST_Request( $method, '/course-captain/v1' . $path );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_do_request( $request );
	}

	/**
	 * Notes REST path of the fixture lesson.
	 *
	 * @return string
	 */
	private function notes_path(): string {
		return '/courses/' . ( new ObjectIdentity( Database::current() ) )->ensure( get_post( $this->course ) ) . '/lessons/' . $this->lesson . '/notes';
	}

	/**
	 * Count CREATE/ALTER TABLE statements from now on.
	 *
	 * @return \Closure(): int
	 */
	private static function ddl_counter(): \Closure {
		$count = 0;
		add_filter(
			'query',
			static function ( $query ) use ( &$count ) {
				if ( 1 === preg_match( '/^\s*(CREATE|ALTER|DROP)\s+TABLE/i', (string) $query ) ) {
					++$count;
				}
				return $query;
			}
		);
		return static function () use ( &$count ): int {
			return $count;
		};
	}

	/**
	 * Schema version `$steps` minors after `Schema::VERSION` (the simulated
	 * later release follows every schema bump; 1.4.0 = PB-RV3-10).
	 *
	 * @param int $steps Minors ahead.
	 * @return string
	 */
	private static function newer_minor( int $steps ): string {
		$parts = explode( '.', Schema::VERSION );
		return $parts[0] . '.' . ( (int) $parts[1] + $steps ) . '.0';
	}

	/**
	 * A newer schema left by a later release (one more table, one more
	 * nullable column, unknown steps), as R0-37 §6.2 describes it.
	 *
	 * @param string $version    Stored version.
	 * @param string $compat_min Stored compatibility mark.
	 * @return void
	 */
	private static function leave_newer_schema( string $version, string $compat_min ): void {
		$db = Database::current();
		$db->execute( 'CREATE TABLE `' . $db->table( 'ccap_r311_future' ) . "` (id bigint(20) unsigned NOT NULL AUTO_INCREMENT, PRIMARY KEY (id)) ENGINE=InnoDB COMMENT='" . Schema::OWNER_COMMENT . "'" );
		$db->execute( 'ALTER TABLE `' . $db->table( 'ccap_note' ) . '` ADD COLUMN future_flag tinyint(1) NULL' );
		$db->insert_values(
			'ccap_migration_step',
			array(
				'step_id'     => 'core:0099_future_backfill',
				'module'      => 'core',
				'kind'        => 'backfill',
				'status'      => 'running',
				'checksum'    => str_repeat( 'f', 40 ),
				'released_in' => self::newer_minor( 1 ), // Newer than Schema::VERSION.
			)
		);
		update_option( Migrator::DB_VERSION, $version . '+feedfacefeed', true );
		update_option( Migrator::COMPAT_MIN, $compat_min, true );
		update_option( Migrator::FINGERPRINT, 'fingerprint-of-' . $version, true );
	}

	/**
	 * Drop the probe table of a newer schema.
	 *
	 * @return void
	 */
	private static function drop_future(): void {
		$db = Database::current();
		$db->execute( 'DROP TABLE IF EXISTS `' . $db->table( 'ccap_r311_future' ) . '`' );
	}
}
