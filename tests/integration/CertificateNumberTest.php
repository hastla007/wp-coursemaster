<?php
/**
 * SET-CC-08: certificate number scheme (E-384, E-820…E-823).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Certificate\CertificateNumber;
use CourseCaptain\Certificate\CertificateService;
use CourseCaptain\Certificate\CertificateSnapshot;
use CourseCaptain\Course\CourseException;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Settings\Settings;
use CourseCaptain\Storage\Database;
use CourseCaptain\Storage\StorageException;
use CourseCaptain\Tests\Support\CertificateFixture;
use CourseCaptain\Tests\Support\RaceRunner;

/**
 * Real tables (the counter row lock needs real transactions).
 *
 * @group SET-CC-08
 * @group P2
 */
final class CertificateNumberTest extends SchemaTestCase {

	use CertificateFixture;

	/**
	 * Course and certificate manager.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->create_certificate_course();
	}

	/**
	 * Rows of a table.
	 *
	 * @param string $table Table.
	 * @param string $where Condition.
	 * @return int
	 */
	private static function count_rows( string $table, string $where = '1=1' ): int {
		$db = Database::current();
		return (int) $db->scalar( 'SELECT COUNT(*) FROM `' . $db->table( $table ) . '` WHERE ' . $where );
	}

	/**
	 * E-820/E-821: placeholders, padding and validation (pure functions).
	 */
	public function test_format_and_validation(): void {
		self::assertSame( 'CERT-2027-0042', CertificateNumber::format( 'CERT-{YEAR}-{SEQ:4}', '2027', 42 ) );
		self::assertSame( 'Z/12345', CertificateNumber::format( 'Z/{SEQ:3}', '2027', 12345 ), 'longer numbers are never cut' );
		self::assertSame( '7#2027', CertificateNumber::format( '{SEQ}#{YEAR}', '2027', 7 ) );
		self::assertSame( 'certificate_no:2027', CertificateNumber::counter( 'A-{YEAR}-{SEQ}', '2027' ) );
		self::assertSame( 'certificate_no', CertificateNumber::counter( 'A-{SEQ}', '2027' ) );
		foreach ( array( '', '{SEQ}', 'CERT-{YEAR}-{SEQ:4}', 'a.b_c/d#e-{SEQ:9}' ) as $ok ) {
			self::assertTrue( CertificateNumber::valid( $ok ), $ok );
		}
		foreach ( array( 'CERT', '{YEAR}', '{SEQ}-{SEQ}', '{YEAR}{YEAR}{SEQ}', 'A {SEQ}', '{SEQ:0}', '{SEQ:10}', '{seq}', '{MONTH}-{SEQ}', '<b>{SEQ}', str_repeat( 'A', 36 ) . '{SEQ}' ) as $bad ) {
			self::assertFalse( CertificateNumber::valid( $bad ), $bad );
		}
		self::assertTrue( CertificateNumber::legacy( 'CC-7F3A-91D2' ) );
		self::assertFalse( CertificateNumber::legacy( 'CC-2027-0001X' ) );
	}

	/**
	 * E-820: the setting is validated by the register (form, CLI, import)
	 * with the rule `number_scheme`; a valid value is stored.
	 */
	public function test_setting_rule(): void {
		try {
			$this->certificate_settings( array( 'number_scheme' => 'CERT-{YEAR}' ) );
			self::fail( 'scheme without {SEQ} must be rejected' );
		} catch ( CourseException $e ) {
			self::assertSame( 'ccap_validation_failed', $e->error_code );
			self::assertSame( 'number_scheme', $e->data['fields']['number_scheme'] ?? null );
		}
		self::assertSame( '', Settings::get( 'certificates.number_scheme' ) );
		$this->certificate_settings( array( 'number_scheme' => 'CERT-{YEAR}-{SEQ:4}' ) );
		self::assertSame( 'CERT-{YEAR}-{SEQ:4}', Settings::get( 'certificates.number_scheme' ) );
		self::assertSame( 'CERT-' . wp_date( 'Y' ) . '-0001', CertificateNumber::example( 'CERT-{YEAR}-{SEQ:4}' ) );
	}

	/**
	 * E-384/E-822/E-823: without a scheme nothing changes (UID number, no
	 * counter); with a scheme numbers run without gaps, are stored once,
	 * survive corrections and revocation, and changing the scheme never
	 * touches issued certificates; verification shows the number.
	 */
	public function test_numbers_issue_correct_revoke_and_scheme_change(): void {
		$first   = $this->issue_for( $this->learner_with_completion( 'Anna Alt' )['progress'] );
		$legacy  = self::certificate_snapshot( $first['certificate_uid'] );
		$hash_v1 = (string) self::certificate_row( $first['certificate_uid'] )['snapshot_hash'];
		self::assertSame( CertificateSnapshot::display_id( $first['certificate_uid'] ), $legacy['display_id'], 'default: number from the UID' );
		self::assertSame( 0, self::count_rows( 'ccap_counter', "name LIKE 'certificate\\_no%'" ), 'no certificate counter (the audit chain anchor lives here too, PB-RV1-01)' );
		self::assertSame( 0, self::count_rows( 'ccap_certificate_number' ) );

		$this->certificate_settings( array( 'number_scheme' => 'CERT-{YEAR}-{SEQ:4}' ) );
		$year    = (string) wp_date( 'Y' );
		$numbers = array();
		$uids    = array();
		$users   = array();
		foreach ( array( 'Berta', 'Carl', 'Dora' ) as $name ) {
			$learner   = $this->learner_with_completion( $name );
			$users[]   = $learner['user'];
			$issued    = $this->issue_for( $learner['progress'] );
			$uids[]    = $issued['certificate_uid'];
			$numbers[] = (string) self::certificate_snapshot( $issued['certificate_uid'] )['display_id'];
			$again     = $this->issue_for( (int) self::certificate_row( $issued['certificate_uid'] )['evidence_id'] );
			self::assertFalse( $again['created'], 'idempotent per evidence' );
		}
		self::assertSame( array( "CERT-{$year}-0001", "CERT-{$year}-0002", "CERT-{$year}-0003" ), $numbers, 'idempotent repeats draw no number' );
		self::assertSame( 3, self::count_rows( 'ccap_certificate_number' ) );
		self::assertSame( $uids[1], CertificateNumber::uid_of( Database::current(), "CERT-{$year}-0002" ) );
		self::assertSame( $legacy, self::certificate_snapshot( $first['certificate_uid'] ), 'the older certificate keeps its number' );
		self::assertSame( $hash_v1, (string) self::certificate_row( $first['certificate_uid'] )['snapshot_hash'] );

		$service = CertificateService::current();
		$manager = Actor::user( $this->manager );
		$service->correct( $manager, $uids[0], 'Tippfehler im Namen korrigiert', array( 'holder_name' => 'Berta Neu' ) );
		self::assertSame( "CERT-{$year}-0001", self::certificate_snapshot( $uids[0] )['display_id'], 'a correction keeps the number' );
		self::assertSame( 2, (int) self::certificate_row( $uids[0] )['revision_no'] );
		$service->revoke( $manager, $uids[1], 'issued_in_error', 'Irrtümlich ausgestellt im Test' );

		$verify = $service->verify( CertificateService::token( $uids[2], 1 ) );
		self::assertSame( "CERT-{$year}-0003", $verify['display_id'] );
		self::assertSame( 'revoked', $service->verify( CertificateService::token( $uids[1], 1 ) )['status'] );

		// Erasure of a holder (R0-17) frees no number.
		\CourseCaptain\Privacy\PrivacyService::erase_user( $users[0] );
		self::assertSame( 3, self::count_rows( 'ccap_certificate_number' ) );
		self::assertSame( $uids[0], CertificateNumber::uid_of( Database::current(), "CERT-{$year}-0001" ) );

		// Scheme change: issued numbers stay, the next number continues and never repeats one.
		$this->certificate_settings( array( 'number_scheme' => 'CERT-{YEAR}-{SEQ:4}X' ) );
		$this->certificate_settings( array( 'number_scheme' => 'CERT-{YEAR}-{SEQ:4}' ) );
		$next = $this->issue_for( $this->learner_with_completion( 'Emil' )['progress'] );
		self::assertSame( "CERT-{$year}-0004", self::certificate_snapshot( $next['certificate_uid'] )['display_id'], 'revoked numbers are not given out again' );
		self::assertSame( "CERT-{$year}-0003", self::certificate_snapshot( $uids[2] )['display_id'] );
	}

	/**
	 * E-822: a number that already exists (other scheme with the same text)
	 * is skipped; numbers in the old UID format are never generated; with
	 * `{YEAR}` every year has its own counter.
	 */
	public function test_collisions_are_skipped_and_counters_per_year(): void {
		$db = Database::current();
		$this->certificate_settings( array( 'number_scheme' => 'N-{SEQ}' ) );
		$a = $this->issue_for( $this->learner_with_completion()['progress'] );
		self::assertSame( 'N-1', self::certificate_snapshot( $a['certificate_uid'] )['display_id'] );
		// Another scheme that produced "N-2" earlier (simulated: number stored for another certificate).
		$db->insert_values(
			'ccap_certificate_number',
			array(
				'certificate_no'  => 'N-2',
				'certificate_uid' => $db->uuid(),
				'counter'         => 'certificate_no:1999',
				'seq'             => 2,
				'scheme'          => 'N-{SEQ}',
				'created_at'      => $db->now(),
			)
		);
		$b = $this->issue_for( $this->learner_with_completion()['progress'] );
		self::assertSame( 'N-3', self::certificate_snapshot( $b['certificate_uid'] )['display_id'], 'existing number skipped' );
		self::assertSame( '3', $db->scalar( 'SELECT value FROM `' . $db->table( 'ccap_counter' ) . "` WHERE name = 'certificate_no'" ) );

		$plan = array(
			'scheme'  => 'CC-7F3A-{SEQ:4}',
			'year'    => '2027',
			'counter' => 'certificate_no',
		);
		self::assertTrue( CertificateNumber::valid( $plan['scheme'] ) );
		$number = $db->transaction( static fn( Database $tx ): string => CertificateNumber::assign( $tx, $plan, 9998, $tx->uuid() ) );
		self::assertSame( 'CC-7F3A-10000', $number, '9999 is skipped: CC-7F3A-9999 has the old UID format' );

		$this->certificate_settings( array( 'number_scheme' => 'Y{YEAR}-{SEQ}' ) );
		$c = $this->issue_for( $this->learner_with_completion()['progress'] );
		self::assertSame( 'Y' . wp_date( 'Y' ) . '-1', self::certificate_snapshot( $c['certificate_uid'] )['display_id'], 'own counter per year' );
	}

	/**
	 * E-822: a failed issuance gives its number back (rollback of the
	 * counter), so numbers have no gaps; the unique keys reject a second
	 * number for the same certificate and a duplicate number.
	 */
	public function test_rollback_gives_the_number_back_and_unique_keys(): void {
		$this->certificate_settings( array( 'number_scheme' => 'R-{SEQ}' ) );
		$db   = Database::current();
		$fail = static function (): void {
			throw new StorageException( 'simulated failure after numbering' );
		};
		add_action( 'course_captain_certificate_test_after_number', $fail );
		$plan = CertificateNumber::plan( $db );
		self::assertNotNull( $plan );
		try {
			$db->transaction(
				static function ( Database $tx ) use ( $plan ): void {
					$value = CertificateNumber::lock( $tx, $plan );
					CertificateNumber::assign( $tx, $plan, $value, $tx->uuid() );
					do_action( 'course_captain_certificate_test_after_number' );
				}
			);
			self::fail( 'expected the simulated failure' );
		} catch ( StorageException $e ) {
			self::assertSame( 'simulated failure after numbering', $e->getMessage() );
		}
		remove_action( 'course_captain_certificate_test_after_number', $fail );
		self::assertSame( 0, self::count_rows( 'ccap_certificate_number' ) );
		$ok = $this->issue_for( $this->learner_with_completion()['progress'] );
		self::assertSame( 'R-1', self::certificate_snapshot( $ok['certificate_uid'] )['display_id'], 'no gap after a rollback' );

		$uid = $ok['certificate_uid'];
		foreach ( array(
			array( 'R-99', $uid ),
			array( 'R-1', $db->uuid() ),
		) as [ $number, $owner ] ) {
			$failed = false;
			$quiet  = $db->wpdb()->suppress_errors( true );
			try {
				$db->insert_values(
					'ccap_certificate_number',
					array(
						'certificate_no'  => $number,
						'certificate_uid' => $owner,
						'counter'         => 'manual',
						'seq'             => 99,
						'scheme'          => 'R-{SEQ}',
						'created_at'      => $db->now(),
					)
				);
			} catch ( StorageException $e ) {
				$failed = $e->is_duplicate();
			}
			$db->wpdb()->suppress_errors( $quiet );
			self::assertTrue( $failed, 'unique key rejects ' . $number );
		}
	}

	/**
	 * E-822 under real concurrency: N processes issue at the same moment
	 * (each for its own evidence, every evidence twice); every certificate
	 * gets exactly one number, numbers are unique and run 1…N without gaps.
	 * Needs pcntl/posix (otherwise skipped; the row lock is covered by the
	 * deterministic tests above).
	 *
	 * @group race
	 */
	public function test_parallel_issuance_unique_numbers(): void {
		if ( ! RaceRunner::available() ) {
			self::markTestSkipped( 'pcntl/posix required.' );
		}
		$this->certificate_settings( array( 'number_scheme' => 'P-{SEQ}' ) );
		$n         = RaceRunner::n( 6 );
		$manager   = $this->manager;
		$jobs      = array();
		$evidences = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$evidences[] = $this->learner_with_completion( 'Race ' . $i )['progress'];
		}
		foreach ( $evidences as $i => $evidence ) {
			foreach ( array( 'a', 'b' ) as $copy ) {
				$jobs[ $i . $copy ] = static fn(): array => CertificateService::current()->issue( Actor::user( $manager ), CertificateService::EVIDENCE_COURSE, $evidence, 'Parallel im Test' );
			}
		}
		$results = RaceRunner::run( 'SET-CC-08-numbers', $jobs, 60 );
		foreach ( $results as $name => $result ) {
			self::assertTrue( $result['ok'], $name . ': ' . ( $result['error'] ?? '' ) );
		}
		$db  = Database::current();
		$nos = array_map( 'strval', (array) $db->wpdb()->get_col( 'SELECT certificate_no FROM `' . $db->table( 'ccap_certificate_number' ) . '` ORDER BY seq' ) );
		$exp = array();
		for ( $i = 1; $i <= $n; $i++ ) {
			$exp[] = 'P-' . $i;
		}
		self::assertSame( $exp, $nos );
		self::assertSame( (string) $n, $db->scalar( 'SELECT COUNT(DISTINCT certificate_uid) FROM `' . $db->table( 'ccap_certificate' ) . "` WHERE evidence_type = 'course_completion'" ) );
	}
}
