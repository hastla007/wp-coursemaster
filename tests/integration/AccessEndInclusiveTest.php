<?php
/**
 * E-371 / GRANT-014: the access end is inclusive (`now <= valid_until`).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Access\AccessRules;
use CourseCaptain\Access\ContentGate;
use CourseCaptain\Access\GrantService;
use CourseCaptain\Access\GrantTransitions as S;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Learner\LearnerQueries;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Relations;
use CourseCaptain\Storage\Database;

/**
 * Exact boundary second with a fixed clock: at `valid_until` access is
 * granted, one second later it is not, independent of the expiry cron.
 *
 * @group E-371
 * @group GRANT-014
 * @group R1-14
 */
final class AccessEndInclusiveTest extends SchemaTestCase {

	/**
	 * Last valid second.
	 */
	private const END = '2031-03-31 23:59:59';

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
	 * Setup.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		$this->admin   = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->learner = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->course  = (int) wp_insert_post(
			array(
				'post_type'   => 'ccap_course',
				'post_status' => 'publish',
				'post_title'  => 'Boundary',
				'post_author' => $this->admin,
			)
		);
		PolicyService::flush();
	}

	/**
	 * Database whose clock stands at END + offset seconds.
	 *
	 * @param int $offset Offset.
	 * @return Database
	 */
	private static function clock_at( int $offset ): Database {
		$time = (int) strtotime( self::END . ' UTC' ) + $offset;
		return new Database( $GLOBALS['wpdb'], static fn(): int => $time );
	}

	/**
	 * Manual grant ending at END.
	 *
	 * @return int
	 */
	private function grant(): int {
		return GrantService::current()->grant_manual( Actor::user( $this->admin ), $this->learner, $this->course, wp_generate_uuid4(), 'Ticket 4711: boundary test', array( 'valid_until' => self::END ) );
	}

	/**
	 * GRANT-014: gate and learner view at `now = valid_until` and `+ 1 s`,
	 * expiry cron not run.
	 */
	public function test_GRANT_014_gate_and_learner_view_at_the_boundary_second(): void {
		$this->grant();
		$actor = Actor::user( $this->learner );

		self::assertSame( 'ok', ( new Relations( self::clock_at( -1 ) ) )->effective_access( $this->learner, $this->course, 0, 'view' ) );
		self::assertSame( 'ok', ( new Relations( self::clock_at( 0 ) ) )->effective_access( $this->learner, $this->course, 0, 'view' ), 'now = valid_until: access' );
		self::assertSame( 'expired', ( new Relations( self::clock_at( 1 ) ) )->effective_access( $this->learner, $this->course, 0, 'view' ), 'now = valid_until + 1 s: no access' );

		$course = $this->course;
		$view   = static fn( int $offset ): array => ( new LearnerQueries( self::clock_at( $offset ), ContentGate::current() ) )->access_state( $actor, $course );
		self::assertSame( 'active', $view( 0 )['state'], 'learner view (REST my courses) at the last second' );
		self::assertSame( self::END, $view( 0 )['valid_until'] );
		self::assertSame( 'expired', $view( 1 )['state'] );
	}

	/**
	 * GRANT-014: the expiry cron ends the grant only after the last second;
	 * access never depends on it.
	 */
	public function test_GRANT_014_expiry_cron_at_the_boundary_second(): void {
		$grant  = $this->grant();
		$status = static fn(): string => (string) Database::current()->scalar( Database::current()->prepare( 'SELECT status FROM `' . Database::current()->table( 'ccap_grant' ) . '` WHERE id = %d', $grant ) );
		$cron   = static function ( int $offset ): int {
			$db = self::clock_at( $offset );
			return ( new GrantService( $db, PolicyService::instance(), new Relations( $db ) ) )->expire_due();
		};

		self::assertSame( 0, $cron( 0 ), 'nothing to expire at valid_until' );
		self::assertSame( S::ACTIVE, $status() );
		self::assertSame( 1, $cron( 1 ) );
		self::assertSame( S::EXPIRED, $status() );
	}

	/**
	 * E-371 applies to the free access window of a course as well.
	 */
	public function test_E_371_free_access_window_is_inclusive(): void {
		AccessRules::current()->add_free( Actor::user( $this->admin ), $this->course, 0, null, self::END );
		self::assertTrue( ( new Relations( self::clock_at( 0 ) ) )->free_rule( $this->course, 0 ) );
		self::assertFalse( ( new Relations( self::clock_at( 1 ) ) )->free_rule( $this->course, 0 ) );
	}
}
