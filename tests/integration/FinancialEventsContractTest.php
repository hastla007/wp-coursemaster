<?php
/**
 * R3-19: suite contract errors and duplicate financial events against the
 * real core (free-core acceptance, fixture-driven).
 *
 * Every JSON fixture under `tests/fixtures/financial/` is replayed by a
 * neutral driver: partners are {@see FinancialPartner} test doubles that
 * talk to the core only through the connector contract v1 (commands,
 * events, recovery tools). Catalogue FX-01…FX-13 plus FES-001…FES-004,
 * documented in docs/r3/R3-19-nachweis.md.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Integration;

use CourseCaptain\Access\GrantService;
use CourseCaptain\Access\GroupService;
use CourseCaptain\Connector\ConnectorClient;
use CourseCaptain\Connector\ConnectorHealth;
use CourseCaptain\Connector\ConnectorRegistry;
use CourseCaptain\Event\OutboxDispatcher;
use CourseCaptain\Kernel\Plugin;
use CourseCaptain\Ops\ConnectorRecovery;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Policy\PolicyService;
use CourseCaptain\Policy\Relations;
use CourseCaptain\Storage\Database;
use CourseCaptain\Tests\Support\FinancialFixtures;
use CourseCaptain\Tests\Support\FinancialPartner;
use CourseCaptain\Tests\Support\RaceRunner;
use WP_Error;

/**
 * Real tables; partners are test doubles.
 *
 * @group R3-19
 * @group connectors
 * @group financial
 */
final class FinancialEventsContractTest extends SchemaTestCase {

	private const REASON = 'R3-19 acceptance: replay after partner outage';

	/** Keys that would carry money or voucher data (FIN-INV-04, FIN-053). */
	private const MONEY = '/^(amount|amounts|price|prices|total|subtotal|currency|tax|taxes|vat|payment|payment_method|gateway|coupon|coupon_code|voucher_code|redemption_code|code_hint|balance|commission|refund_amount)$/i';

	/**
	 * Admin.
	 *
	 * @var int
	 */
	private int $admin;

	/**
	 * Per-run salt of references and keys (rows of other runs never match).
	 *
	 * @var string
	 */
	private string $salt = '';

	/**
	 * Users by alias.
	 *
	 * @var array<string, int>
	 */
	private array $users = array();

	/**
	 * Courses by alias.
	 *
	 * @var array<string, int>
	 */
	private array $courses = array();

	/**
	 * Partners by alias.
	 *
	 * @var array<string, FinancialPartner>
	 */
	private array $partners = array();

	/**
	 * Sent commands by step ID: `[alias, envelope]`.
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private array $sent = array();

	/**
	 * Fixture.
	 */
	public function set_up(): void {
		parent::set_up();
		Plugin::activate( false );
		ConnectorRegistry::reset();
		delete_option( ConnectorHealth::PAUSE_OPTION );
		$this->admin = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->salt  = substr( bin2hex( random_bytes( 4 ) ), 0, 6 );
		PolicyService::flush();
	}

	/**
	 * Clean up.
	 */
	public function tear_down(): void {
		ConnectorRegistry::reset();
		delete_option( ConnectorHealth::PAUSE_OPTION );
		parent::tear_down();
	}

	/**
	 * All fixtures.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function fixtures(): array {
		$out = array();
		foreach ( FinancialFixtures::names() as $name ) {
			$out[ $name ] = array( $name );
		}
		return $out;
	}

	/**
	 * FX-01…FX-13: replay one fixture against the real core.
	 *
	 * @dataProvider fixtures
	 * @param string $name Fixture.
	 */
	public function test_fixture( string $name ): void {
		$fixture = FinancialFixtures::load( $name );
		$this->arrange( $fixture );
		foreach ( (array) $fixture['steps'] as $index => $step ) {
			$label  = $fixture['id'] . ' step ' . $index . ( isset( $step['id'] ) ? ' (' . $step['id'] . ')' : '' ) . ' ' . $step['do'];
			$result = $this->step( $step );
			$this->verify( (array) ( $step['expect'] ?? array() ), $result, $label );
		}
		foreach ( $this->partners as $alias => $partner ) {
			foreach ( $partner->envelopes as $envelope ) {
				self::assertSame( array(), self::money_keys( $envelope ), $fixture['id'] . ': no money in events to ' . $alias . ' (FIN-INV-04)' );
			}
		}
		self::assertSame( array(), self::money_keys( $this->inbox_rows() ), $fixture['id'] . ': the inbox stores no money (R0-17, FIN-INV-07)' );
	}

	/**
	 * FES-001 (deterministic interleavings of the same command, CON-003):
	 * a second worker sees the first one's lease → `ccap_request_in_progress`
	 * (retryable, no effect); after the lease expired the command runs once;
	 * every later delivery is a `duplicate`.
	 *
	 * @group FES-001
	 */
	public function test_FES_001_interleaved_same_key(): void {
		$this->arrange(
			array(
				'partners' => array( 'shop' => array( 'profile' => 'order' ) ),
				'users'    => array( 'learner' ),
				'courses'  => array( 'a' ),
			)
		);
		$shop    = $this->partners['shop'];
		$ref     = $this->ref( 'o1' );
		$version = $shop->source->change(
			$ref,
			array(
				'user_id' => $this->users['learner'],
				'status'  => 'paid',
				'lines'   => array(
					array(
						'line'    => '1',
						'targets' => array( $this->courses['a'] ),
					),
				),
			)
		);
		$command = $this->sync_command( 'shop', $ref, $version, $this->key( 'o1-paid' ) );

		// Worker A has claimed the key and still holds the lease.
		$db = Database::current();
		$db->insert_values(
			'ccap_inbox_event',
			array(
				'connector_id'     => $shop->id,
				'event_id'         => $command['idempotency_key'],
				'contract_version' => '1.0',
				'event_type'       => 'source.sync',
				'correlation_id'   => wp_generate_uuid4(),
				'payload'          => '{}',
				'payload_hash'     => self::hash_of( $command ),
				'status'           => 'processing',
				'attempts'         => 1,
				'locked_until'     => $db->now( 60 ),
				'lock_owner'       => 'worker-a',
				'occurred_at'      => $db->now(),
				'received_at'      => $db->now(),
				'object_ref'       => 'fin_order:' . $ref,
				'object_version'   => $version,
			)
		);
		$busy = $this->send( 'shop', $command );
		self::assertInstanceOf( WP_Error::class, $busy );
		self::assertSame( 'ccap_request_in_progress', $busy->get_error_code() );
		self::assertTrue( $busy->get_error_data()['retryable'] );
		self::assertSame( 0, $this->rows_of( 'shop', $ref ), 'worker B changed nothing' );

		// Worker A crashed: the lease runs out, worker B takes over exactly once.
		$db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_inbox_event' ) . '` SET locked_until = %s WHERE connector_id = %s AND event_id = %s', $db->now( -1 ), $shop->id, $command['idempotency_key'] ) );
		$done = $this->send( 'shop', $command );
		self::assertIsArray( $done );
		self::assertSame( 'updated', $done['code'] );
		self::assertSame( 2, (int) $db->scalar( $db->prepare( 'SELECT attempts FROM `' . $db->table( 'ccap_inbox_event' ) . '` WHERE connector_id = %s AND event_id = %s', $shop->id, $command['idempotency_key'] ) ) );
		$again = $this->send( 'shop', $command );
		self::assertIsArray( $again );
		self::assertSame( array( 'duplicate', true ), array( $again['code'], $again['replayed'] ) );
		self::assertSame( 1, $this->rows_of( 'shop', $ref ) );
		self::assertSame( 1, $this->outbox_count( 'grant.created' ) );
	}

	/**
	 * FES-002 (deterministic interleaving of two partner steps, CORE-07,
	 * FIN-026/FIN-034): the newer partner state is applied first; the older
	 * step arrives late, whether it carries a smaller `object_version`
	 * (inbox: `stale`) or not (reconciler: revision already seen → `stale`).
	 * The end state is the newer one in both orders.
	 *
	 * @group FES-002
	 */
	public function test_FES_002_interleaved_partner_steps(): void {
		$this->arrange(
			array(
				'partners' => array( 'voucher' => array( 'profile' => 'voucher' ) ),
				'users'    => array( 'learner' ),
				'courses'  => array( 'a' ),
			)
		);
		$partner = $this->partners['voucher'];
		$lines   = array(
			array(
				'line'    => '0',
				'targets' => array( $this->courses['a'] ),
			),
		);
		foreach ( array( 'with_version', 'without_version' ) as $variant ) {
			$ref = $this->ref( 'rk-' . $variant );
			$r1  = $partner->source->change(
				$ref,
				array(
					'user_id' => $this->users['learner'],
					'status'  => 'reserved',
					'lines'   => $lines,
				)
			);
			self::assertSame( 'updated', $this->send( 'voucher', $this->sync_command( 'voucher', $ref, $r1, $this->key( $variant . '-r1' ) ) )['code'] );
			// Commit (r2) and void (r3) happen at the partner; the void message overtakes the commit message.
			$r2       = $partner->source->change( $ref, array( 'status' => 'committed' ) );
			$r3       = $partner->source->change( $ref, array( 'status' => 'voided' ) );
			$void     = $this->send( 'voucher', $this->sync_command( 'voucher', $ref, $r3, $this->key( $variant . '-r3' ) ) );
			$late     = $this->sync_command( 'voucher', $ref, $r2, $this->key( $variant . '-r2' ) );
			$expected = 'stale';
			if ( 'without_version' === $variant ) {
				unset( $late['object_version'] );
			}
			self::assertSame( 'updated', $void['code'] );
			$late_result = $this->send( 'voucher', $late );
			self::assertSame( $expected, $late_result['code'], $variant );
			$grant = $this->latest( 'voucher', $ref, '0', 'a' );
			self::assertSame( array( 'revoked', 'voucher_voided' ), array( $grant['status'], $grant['revocation_reason'] ), $variant );
			self::assertFalse( $this->access( 'learner', 'a' ) );
		}
		self::assertSame( 0, $this->outbox_count( 'grant.activated' ), 'the overtaken commit never activated anything' );
	}

	/**
	 * FES-003 (FIN-002, parallel, CON-003): N processes deliver the same
	 * partner message (same key) and N processes deliver the same partner
	 * state under different keys (hook storm) → one grant, one
	 * `grant.created`, one `grant.activated`. Multi-process; skipped without
	 * pcntl (FES-001/FES-002 cover the interleavings deterministically).
	 *
	 * @group FES-003
	 * @group race
	 */
	public function test_FES_003_parallel_duplicate_purchase_events(): void {
		if ( ! RaceRunner::available() ) {
			self::markTestSkipped( 'pcntl/posix required (deterministic interleavings: FES-001, FES-002).' );
		}
		$this->arrange(
			array(
				'partners' => array( 'shop' => array( 'profile' => 'order' ) ),
				'users'    => array( 'learner' ),
				'courses'  => array( 'a' ),
			)
		);
		$shop    = $this->partners['shop'];
		$ref     = $this->ref( 'race' );
		$version = $shop->source->change(
			$ref,
			array(
				'user_id' => $this->users['learner'],
				'status'  => 'paid',
				'lines'   => array(
					array(
						'line'    => '1',
						'targets' => array( $this->courses['a'] ),
					),
				),
			)
		);
		$n       = RaceRunner::n( 4 );
		$jobs    = array();
		for ( $i = 0; $i < $n; $i++ ) {
			foreach ( array(
				'same' => 'same',
				'hook' => 'hook-' . $i,
			) as $kind => $key ) {
				$command            = $this->sync_command( 'shop', $ref, $version, $this->key( $key ) );
				$jobs[ $kind . $i ] = static fn(): string => self::outcome( ( new \CourseCaptain\Connector\CommandProcessor( ConnectorRegistry::instance() ) )->execute( 'fin-shop', $command ) );
			}
		}
		$results  = RaceRunner::run( 'FES-003', $jobs );
		$outcomes = array();
		foreach ( $results as $result ) {
			$outcome              = ! empty( $result['ok'] ) ? (string) $result['value'] : 'failed:' . (string) ( $result['code'] ?? '' );
			$outcomes[ $outcome ] = ( $outcomes[ $outcome ] ?? 0 ) + 1;
		}
		self::assertSame( array(), array_diff( array_keys( $outcomes ), array( 'updated', 'duplicate', 'stale', 'unchanged', 'ccap_request_in_progress' ) ), (string) wp_json_encode( $results ) );
		self::assertSame( 1, $outcomes['updated'] ?? 0, 'exactly one process applied the state' );
		self::assertSame( 1, $this->rows_of( 'shop', $ref ) );
		self::assertSame( 1, $this->outbox_count( 'grant.created' ) );
		self::assertSame( 1, $this->outbox_count( 'grant.activated' ) );
		$this->purge_race_rows( $ref );
	}

	/**
	 * FES-004 (E-660, R0-34 INT-003, CT-08): handshake of the partner
	 * version range – inside, below, above, invalid range, no version – and
	 * the status texts; a connector without a declared range keeps the
	 * old behaviour (any partner version).
	 *
	 * @group FES-004
	 * @group E-660
	 */
	public function test_FES_004_partner_version_handshake(): void {
		$cases = array(
			array( '2.0.0', '', 'active_compatible', 'not_enabled' ),
			array( '1.1.0', '>=1.1.0', 'active_compatible', 'not_enabled' ),
			array( '1.0.9', '>=1.1.0', 'active_incompatible', 'version_too_low' ),
			array( '1.0.9-beta', '>=1.1.0 <2.0', 'active_incompatible', 'version_too_low' ),
			array( '2.0.0', '>=1.1.0 <2.0', 'active_incompatible', 'version_too_high' ),
			array( '1.4.0', '^1.1', 'active_compatible', 'not_enabled' ),
			array( '1.4.0', 'one-dot-one', 'active_incompatible', 'version_too_low' ),
			array( '', '>=1.1.0', 'active_incompatible', 'version_too_low' ),
		);
		foreach ( $cases as $i => [ $version, $required, $state, $reason ] ) {
			ConnectorRegistry::reset();
			$partner                   = new FinancialPartner( 'fin-hs' . $i, 'voucher' );
			$partner->partner_version  = $version;
			$partner->partner_required = $required;
			self::assertInstanceOf( ConnectorClient::class, ConnectorRegistry::instance()->register( $partner ) );
			$status = ConnectorRegistry::instance()->status( 'fin-hs' . $i );
			self::assertSame( array( $state, $reason ), array( $status['state'], $status['state_reason'] ), 'case ' . $i );
			if ( 'active_incompatible' === $state ) {
				self::assertSame( $required, $status['partner']['required'], 'the needed partner range is shown (R0-34 §2.1)' );
				self::assertSame( 'incompatible_contract', $status['error_class'] );
				$text = \CourseCaptain\Ops\IntegrationStatus::texts( $status );
				self::assertStringContainsString( (string) $required, $text['text'] );
			} else {
				self::assertSame( '>=0.1 <2.0', $status['partner']['required'], 'unchanged: the contract range' );
			}
		}
	}

	// ------------------------------------------------------------------
	// Driver.
	// ------------------------------------------------------------------

	/**
	 * Users, courses and partners of a fixture (registered and enabled).
	 *
	 * @param array<string, mixed> $fixture Fixture.
	 * @return void
	 */
	private function arrange( array $fixture ): void {
		foreach ( (array) ( $fixture['users'] ?? array() ) as $alias ) {
			$this->users[ (string) $alias ] = (int) self::factory()->user->create( array( 'role' => 'subscriber' ) );
		}
		foreach ( (array) ( $fixture['courses'] ?? array() ) as $alias ) {
			$this->courses[ (string) $alias ] = (int) wp_insert_post(
				array(
					'post_type'   => 'ccap_course',
					'post_status' => 'publish',
					'post_title'  => 'Financial course ' . $alias,
					'post_author' => $this->admin,
				)
			);
		}
		PolicyService::flush();
		foreach ( (array) $fixture['partners'] as $alias => $spec ) {
			$partner = new FinancialPartner(
				'fin-' . $alias,
				(string) $spec['profile'],
				isset( $spec['capabilities'] ) ? array_values( (array) $spec['capabilities'] ) : array( 'grant_source', 'event_subscriber' ),
				(string) ( $spec['contract_range'] ?? '>=0.1 <2.0' ),
				isset( $spec['events'] ) ? (array) $spec['events'] : array( 'grant.*' => '1' )
			);
			if ( isset( $spec['partner_required'] ) ) {
				$partner->partner_required = (string) $spec['partner_required'];
			}
			$this->partners[ (string) $alias ] = $partner;
		}
		$this->next_request();
		foreach ( $this->partners as $partner ) {
			ConnectorRegistry::instance()->enable( Actor::cli(), $partner->id );
		}
	}

	/**
	 * A new request: the registry is rebuilt, all partners register again.
	 *
	 * @return void
	 */
	private function next_request(): void {
		ConnectorRegistry::reset();
		foreach ( $this->partners as $partner ) {
			$client = ConnectorRegistry::instance()->register( $partner );
			self::assertInstanceOf( ConnectorClient::class, $client );
			$partner->client = $client;
		}
	}

	/**
	 * Run one step.
	 *
	 * @param array<string, mixed> $step Step.
	 * @return mixed Result (command result, recovery result, null).
	 */
	private function step( array $step ) {
		$alias = (string) ( $step['partner'] ?? '' );
		switch ( $step['do'] ) {
			case 'change':
				$partner = $this->partners[ $alias ];
				$ref     = $this->ref( (string) $step['ref'] );
				$version = $partner->source->change( $ref, $this->resolve( (array) $step['set'], $alias ) );
				if ( false === ( $step['send'] ?? true ) ) {
					return null;
				}
				$command = $this->sync_command( $alias, $ref, $version, $this->key( (string) ( $step['key'] ?? $step['ref'] . '-r' . $version ) ) );
				if ( isset( $step['payload'] ) ) {
					$command['payload'] += $this->resolve( (array) $step['payload'], $alias );
				}
				return $this->remember( $step, $alias, $command );
			case 'sync':
				$ref     = $this->ref( (string) $step['ref'] );
				$command = $this->sync_command( $alias, $ref, (int) $step['version'], $this->key( (string) $step['key'] ) );
				return $this->remember( $step, $alias, $command );
			case 'command':
				$command = $this->resolve( (array) $step['envelope'], $alias );
				if ( is_string( $command['idempotency_key'] ?? null ) ) {
					$command['idempotency_key'] = $this->key( $command['idempotency_key'] );
				}
				return $this->remember( $step, $alias, $command );
			case 'resend':
				[ $from, $command ] = $this->sent[ (string) $step['step'] ];
				foreach ( (array) ( $step['override'] ?? array() ) as $path => $value ) {
					$command = self::set_path( $command, (string) $path, $this->resolve( array( $value ), $from )[0] );
				}
				return $this->remember( $step, '' === $alias ? $from : $alias, $command );
			case 'manual_grant':
				return GrantService::current()->grant_manual( Actor::user( $this->admin ), $this->users[ (string) $step['user'] ], $this->courses[ (string) $step['course'] ], wp_generate_uuid4(), 'Test fixture: manual grant' );
			case 'manual_revoke':
				$grant = $this->latest( $alias, $this->ref( (string) $step['ref'] ), (string) $step['line'], (string) $step['course'] );
				return GrantService::current()->transition( Actor::user( $this->admin ), (int) $grant['id'], 'revoked', 'manual_revoke', true );
			case 'fill_group':
				$group = $this->group_row( $alias, (string) $step['ref'], (string) $step['line'] );
				$owner = (int) $group['owner_user_id'];
				for ( $i = 1; $i <= (int) $step['members']; $i++ ) {
					$invite = GroupService::current()->invite( Actor::user( $owner ), (int) $group['id'], 'fin-seat' . $i . '-' . $this->salt . '@example.org' );
					self::assertIsArray( $invite );
					$member                     = (int) self::factory()->user->create();
					$this->users[ 'seat' . $i ] = $member;
					GroupService::current()->claim( Actor::user( $member ), (string) $invite['token'] );
				}
				return null;
			case 'dispatch':
				for ( $i = 0; $i < 6; $i++ ) {
					if ( 0 === array_sum( OutboxDispatcher::current()->dispatch() ) ) {
						break;
					}
				}
				return null;
			case 'replay':
				return ConnectorRecovery::current()->replay( Actor::user( $this->admin ), $this->partners[ $alias ]->id, gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ), (array) ( $step['types'] ?? array() ), (bool) ( $step['include_delivered'] ?? false ), self::REASON );
			case 'retry':
				return ConnectorRecovery::current()->retry( Actor::user( $this->admin ), $this->partners[ $alias ]->id );
			case 'dead_letters':
				$db = Database::current();
				return $db->execute( $db->prepare( 'UPDATE `' . $db->table( 'ccap_outbox_delivery' ) . "` SET status = 'dead', attempts = 8, last_error_class = 'partner_error' WHERE subscriber_id = %s AND status IN ('pending','failed')", ConnectorRegistry::SUBSCRIBER_PREFIX . $this->partners[ $alias ]->id ) );
			case 'reconcile':
				return ConnectorRecovery::current()->reconcile( Actor::user( $this->admin ), $this->partners[ $alias ]->id, isset( $step['ref'] ) ? $this->ref( (string) $step['ref'] ) : '' );
			case 'request':
				foreach ( (array) ( $step['set'] ?? array() ) as $who => $props ) {
					foreach ( (array) $props as $prop => $value ) {
						if ( 'contract_range' === $prop ) {
							$this->partners[ $who ]->range = (string) $value;
						} else {
							$this->partners[ $who ]->{$prop} = $value;
						}
					}
				}
				$this->next_request();
				return null;
			case 'outage':
				if ( isset( $step['snapshot'] ) ) {
					$this->partners[ $alias ]->source->fail_snapshot = (bool) $step['snapshot'];
				}
				if ( isset( $step['deliveries'] ) ) {
					$this->partners[ $alias ]->fail_deliveries = (int) $step['deliveries'];
				}
				return null;
			case 'pause':
				return ConnectorRecovery::current()->pause( Actor::user( $this->admin ), $this->partners[ $alias ]->id, self::REASON );
			case 'resume':
				return ConnectorRecovery::current()->resume( Actor::user( $this->admin ), $this->partners[ $alias ]->id );
		}
		return null;
	}

	/**
	 * Send a command and remember it for `resend`.
	 *
	 * @param array<string, mixed> $step    Step.
	 * @param string               $alias   Partner alias.
	 * @param array<string, mixed> $command Command.
	 * @return array<string, mixed>|WP_Error
	 */
	private function remember( array $step, string $alias, array $command ) {
		if ( isset( $step['id'] ) ) {
			$this->sent[ (string) $step['id'] ] = array( $alias, $command );
		}
		return $this->send( $alias, $command );
	}

	/**
	 * Send a command through the partner's own client.
	 *
	 * @param string               $alias   Partner alias.
	 * @param array<string, mixed> $command Command.
	 * @return array<string, mixed>|WP_Error
	 */
	private function send( string $alias, array $command ) {
		$client = $this->partners[ $alias ]->client;
		self::assertInstanceOf( ConnectorClient::class, $client );
		return $client->command( $command );
	}

	/**
	 * `source.sync` envelope.
	 *
	 * @param string $alias   Partner alias.
	 * @param string $ref     Salted reference.
	 * @param int    $version Object version.
	 * @param string $key     Salted key.
	 * @return array<string, mixed>
	 */
	private function sync_command( string $alias, string $ref, int $version, string $key ): array {
		return array(
			'command'         => 'source.sync',
			'schema_version'  => '1.0',
			'idempotency_key' => $key,
			'object_version'  => $version,
			'payload'         => array(
				'source_type'      => $this->partners[ $alias ]->source->source_type(),
				'source_reference' => $ref,
			),
		);
	}

	/**
	 * Resolve placeholders: `@user:x`, `@course:x`, `@ref:x`, `@type`,
	 * `@type:alias`; course aliases inside `lines[].targets`; `user` → `user_id`.
	 *
	 * @param array<mixed> $data  Data.
	 * @param string       $alias Partner alias (for `@type`).
	 * @return array<mixed>
	 */
	private function resolve( array $data, string $alias ): array {
		$out = array();
		foreach ( $data as $key => $value ) {
			if ( 'user' === $key && is_string( $value ) ) {
				$out['user_id'] = $this->users[ $value ];
				continue;
			}
			if ( 'targets' === $key && is_array( $value ) ) {
				$out[ $key ] = array_map( fn( $course ) => is_string( $course ) ? $this->courses[ $course ] : $course, $value );
				continue;
			}
			$out[ $key ] = is_array( $value ) ? $this->resolve( $value, $alias ) : $this->placeholder( $value, $alias );
		}
		return $out;
	}

	/**
	 * One placeholder.
	 *
	 * @param mixed  $value Value.
	 * @param string $alias Partner alias.
	 * @return mixed
	 */
	private function placeholder( $value, string $alias ) {
		if ( ! is_string( $value ) || ! str_starts_with( $value, '@' ) ) {
			return $value;
		}
		if ( '@type' === $value ) {
			return $this->partners[ $alias ]->source->source_type();
		}
		[ $kind, $name ] = array_pad( explode( ':', substr( $value, 1 ), 2 ), 2, '' );
		return match ( $kind ) {
			'user'   => $this->users[ $name ],
			'course' => $this->courses[ $name ],
			'ref'    => $this->ref( $name ),
			'type'   => $this->partners[ $name ]->source->source_type(),
			default  => $value,
		};
	}

	/**
	 * Set a dotted path.
	 *
	 * @param array<string, mixed> $data  Data.
	 * @param string               $path  Path (`payload.user_id`).
	 * @param mixed                $value Value.
	 * @return array<string, mixed>
	 */
	private static function set_path( array $data, string $path, $value ): array {
		$parts = explode( '.', $path );
		$head  = array_shift( $parts );
		if ( array() === $parts ) {
			$data[ $head ] = $value;
			return $data;
		}
		$data[ $head ] = self::set_path( (array) ( $data[ $head ] ?? array() ), implode( '.', $parts ), $value );
		return $data;
	}

	/**
	 * Salted reference.
	 *
	 * @param string $ref Fixture reference.
	 * @return string
	 */
	private function ref( string $ref ): string {
		return $ref . '-' . $this->salt;
	}

	/**
	 * Salted idempotency key.
	 *
	 * @param string $key Fixture key.
	 * @return string
	 */
	private function key( string $key ): string {
		return $key . '-' . $this->salt;
	}

	// ------------------------------------------------------------------
	// Expectations.
	// ------------------------------------------------------------------

	/**
	 * Check the expectations of a step.
	 *
	 * @param array<string, mixed> $expect Expectations.
	 * @param mixed                $result Step result.
	 * @param string               $label  Label.
	 * @return void
	 */
	private function verify( array $expect, $result, string $label ): void {
		if ( isset( $expect['code'] ) ) {
			self::assertIsArray( $result, $label . ': ' . ( $result instanceof WP_Error ? $result->get_error_code() : 'no result' ) );
			self::assertSame( $expect['code'], $result['code'] ?? null, $label );
		}
		if ( isset( $expect['error'] ) ) {
			self::assertInstanceOf( WP_Error::class, $result, $label . ': ' . (string) wp_json_encode( $result ) );
			self::assertSame( $expect['error'], $result->get_error_code(), $label );
		}
		if ( isset( $expect['replayed'] ) ) {
			$replayed = $result instanceof WP_Error ? ( $result->get_error_data()['replayed'] ?? null ) : ( $result['replayed'] ?? null );
			self::assertSame( $expect['replayed'], $replayed, $label . ': replayed' );
		}
		if ( isset( $expect['retryable'] ) ) {
			self::assertInstanceOf( WP_Error::class, $result, $label );
			self::assertSame( $expect['retryable'], $result->get_error_data()['retryable'] ?? null, $label . ': retryable' );
		}
		if ( isset( $expect['reason'] ) ) {
			self::assertInstanceOf( WP_Error::class, $result, $label );
			self::assertSame( $expect['reason'], $result->get_error_data()['reason'] ?? null, $label . ': reason' );
		}
		foreach ( (array) ( $expect['result'] ?? array() ) as $key => $value ) {
			self::assertIsArray( $result, $label );
			self::assertSame( $value, $result[ $key ] ?? null, $label . ': result.' . $key );
		}
		foreach ( (array) ( $expect['grants'] ?? array() ) as $want ) {
			$grant = $this->latest( (string) $want['partner'], $this->ref( (string) $want['ref'] ), (string) $want['line'], (string) $want['course'] );
			self::assertNotSame( array(), $grant, $label . ': grant ' . (string) wp_json_encode( $want ) );
			self::assertSame( $want['status'], $grant['status'], $label . ': status ' . (string) wp_json_encode( $want ) );
			if ( isset( $want['reason'] ) ) {
				self::assertSame( $want['reason'], $this->last_reason( (int) $grant['id'] ), $label . ': reason ' . (string) wp_json_encode( $want ) );
			}
			if ( isset( $want['revision'] ) ) {
				self::assertSame( (int) $want['revision'], (int) $grant['source_revision'], $label . ': revision' );
			}
			if ( isset( $want['user'] ) ) {
				self::assertSame( $this->users[ (string) $want['user'] ], (int) $grant['user_id'], $label . ': user' );
			}
		}
		foreach ( (array) ( $expect['rows'] ?? array() ) as $where => $count ) {
			[ $alias, $ref ] = explode( ':', (string) $where, 2 );
			self::assertSame( (int) $count, $this->rows_of( $alias, $this->ref( $ref ) ), $label . ': rows ' . $where );
		}
		foreach ( (array) ( $expect['access'] ?? array() ) as $where => $has ) {
			[ $user, $course ] = explode( ':', (string) $where, 2 );
			self::assertSame( (bool) $has, $this->access( $user, $course ), $label . ': access ' . $where );
		}
		foreach ( (array) ( $expect['outbox'] ?? array() ) as $type => $count ) {
			self::assertSame( (int) $count, $this->outbox_count( (string) $type ), $label . ': outbox ' . $type );
		}
		foreach ( (array) ( $expect['grant_events'] ?? array() ) as $type => $count ) {
			self::assertSame( (int) $count, $this->grant_event_count( (string) $type ), $label . ': grant events ' . $type );
		}
		if ( isset( $expect['group'] ) ) {
			$want  = (array) $expect['group'];
			$group = $this->group_row( (string) $want['partner'], (string) $want['ref'], (string) $want['line'] );
			foreach ( array( 'seats', 'status' ) as $field ) {
				if ( isset( $want[ $field ] ) ) {
					self::assertSame( (string) $want[ $field ], (string) $group[ $field ], $label . ': group ' . $field );
				}
			}
			if ( isset( $want['occupied'] ) ) {
				self::assertSame( (int) $want['occupied'], GroupService::current()->occupied( (int) $group['id'] ), $label . ': group occupied' );
			}
		}
		foreach ( (array) ( $expect['partner'] ?? array() ) as $alias => $want ) {
			$partner = $this->partners[ (string) $alias ];
			if ( isset( $want['effects'] ) ) {
				self::assertCount( (int) $want['effects'], $partner->effects, $label . ': effects of ' . $alias );
			}
			if ( isset( $want['received'] ) ) {
				self::assertCount( (int) $want['received'], $partner->received, $label . ': deliveries to ' . $alias );
			}
			if ( isset( $want['max_per_event'] ) ) {
				self::assertSame( (int) $want['max_per_event'], array() === $partner->applied ? 0 : max( $partner->applied ), $label . ': deliveries per event of ' . $alias );
			}
			if ( ! empty( $want['stable_delivery_ids'] ) ) {
				$ids = array();
				foreach ( $partner->received as $row ) {
					$ids[ $row['event_id'] ][ $row['delivery_id'] ] = true;
				}
				foreach ( $ids as $event_id => $delivery_ids ) {
					self::assertCount( 1, $delivery_ids, $label . ': one delivery ID per event ' . $event_id );
				}
			}
			if ( isset( $want['types'] ) ) {
				$types = array_count_values( array_map( static fn( array $e ): string => (string) $e['event_type'], $partner->envelopes ) );
				ksort( $types );
				$expected = (array) $want['types'];
				ksort( $expected );
				self::assertSame( $expected, $types, $label . ': event types of ' . $alias );
			}
		}
		foreach ( (array) ( $expect['deliveries'] ?? array() ) as $alias => $want ) {
			$have = $this->deliveries( (string) $alias );
			foreach ( (array) $want as $status => $count ) {
				self::assertSame( (int) $count, $have[ $status ] ?? 0, $label . ': deliveries ' . $alias . ' ' . $status . ' ' . (string) wp_json_encode( $have ) );
			}
		}
		foreach ( (array) ( $expect['state'] ?? array() ) as $alias => $want ) {
			$status = (array) ConnectorRegistry::instance()->status( $this->partners[ (string) $alias ]->id );
			self::assertSame( $want, $status['state'] . '/' . $status['state_reason'], $label . ': state of ' . $alias );
		}
		foreach ( (array) ( $expect['inbox'] ?? array() ) as $alias => $want ) {
			$have = $this->inbox( (string) $alias );
			foreach ( (array) $want as $status => $count ) {
				self::assertSame( (int) $count, $have[ $status ] ?? 0, $label . ': inbox ' . $alias . ' ' . $status );
			}
		}
	}

	/**
	 * Newest revision of a grant of a partner source.
	 *
	 * @param string $alias  Partner alias.
	 * @param string $ref    Salted reference.
	 * @param string $line   Source line.
	 * @param string $course Course alias.
	 * @return array<string, mixed>
	 */
	private function latest( string $alias, string $ref, string $line, string $course ): array {
		$db = Database::current();
		return (array) $db->row( $db->prepare( 'SELECT * FROM `' . $db->table( 'ccap_grant' ) . '` WHERE source_type = %s AND source_id = %s AND source_line = %s AND course_id = %d ORDER BY source_revision DESC LIMIT 1', $this->partners[ $alias ]->source->source_type(), $ref, $line, $this->courses[ $course ] ) );
	}

	/**
	 * Reason code of the last effective grant event.
	 *
	 * @param int $grant_id Grant.
	 * @return string
	 */
	private function last_reason( int $grant_id ): string {
		$db = Database::current();
		return (string) $db->scalar( $db->prepare( 'SELECT reason_code FROM `' . $db->table( 'ccap_grant_event' ) . "` WHERE grant_id = %d AND event_type <> 'ignored' ORDER BY id DESC LIMIT 1", $grant_id ) );
	}

	/**
	 * Grant rows (all revisions) of a reference.
	 *
	 * @param string $alias Partner alias.
	 * @param string $ref   Salted reference.
	 * @return int
	 */
	private function rows_of( string $alias, string $ref ): int {
		$db = Database::current();
		return (int) $db->scalar( $db->prepare( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_grant' ) . '` WHERE source_type = %s AND source_id = %s', $this->partners[ $alias ]->source->source_type(), $ref ) );
	}

	/**
	 * Effective access.
	 *
	 * @param string $user   User alias.
	 * @param string $course Course alias.
	 * @return bool
	 */
	private function access( string $user, string $course ): bool {
		PolicyService::flush();
		return 'ok' === ( new Relations( Database::current() ) )->effective_access( $this->users[ $user ], $this->courses[ $course ], 0, 'view' );
	}

	/**
	 * Outbox events of one type about grants of this run's courses.
	 *
	 * @param string $type Event type.
	 * @return int
	 */
	private function outbox_count( string $type ): int {
		$db = Database::current();
		if ( array() === $this->courses ) {
			return 0;
		}
		$grants = 'SELECT uid FROM `' . $db->table( 'ccap_grant' ) . '` WHERE course_id IN (' . implode( ',', array_map( 'intval', $this->courses ) ) . ')';
		return (int) $db->scalar( $db->prepare( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_outbox_event' ) . "` WHERE event_type = %s AND object_type = 'grant' AND object_id IN ({$grants})", $type ) );
	}

	/**
	 * Grant events of one type for this run's courses.
	 *
	 * @param string $type Grant event type (`created`, `activated`, `ignored` …).
	 * @return int
	 */
	private function grant_event_count( string $type ): int {
		$db = Database::current();
		return (int) $db->scalar( $db->prepare( 'SELECT COUNT(*) FROM `' . $db->table( 'ccap_grant_event' ) . '` e JOIN `' . $db->table( 'ccap_grant' ) . '` g ON g.id = e.grant_id WHERE e.event_type = %s AND g.course_id IN (' . implode( ',', array_map( 'intval', $this->courses ) ) . ')', $type ) );
	}

	/**
	 * Source-bound group of a partner line.
	 *
	 * @param string $alias Partner alias.
	 * @param string $ref   Fixture reference.
	 * @param string $line  Line.
	 * @return array<string, mixed>
	 */
	private function group_row( string $alias, string $ref, string $line ): array {
		$db  = Database::current();
		$row = (array) $db->row( $db->prepare( 'SELECT * FROM `' . $db->table( 'ccap_group' ) . '` WHERE source_type = %s AND source_id = %s', $this->partners[ $alias ]->source->source_type(), $this->ref( $ref ) . ':' . $line ) );
		self::assertNotSame( array(), $row, 'group ' . $ref . ':' . $line );
		return $row;
	}

	/**
	 * Delivery rows of a partner by status.
	 *
	 * @param string $alias Partner alias.
	 * @return array<string, int>
	 */
	private function deliveries( string $alias ): array {
		$db   = Database::current();
		$rows = $db->rows( $db->prepare( 'SELECT status, COUNT(*) AS n FROM `' . $db->table( 'ccap_outbox_delivery' ) . '` WHERE subscriber_id = %s GROUP BY status', ConnectorRegistry::SUBSCRIBER_PREFIX . $this->partners[ $alias ]->id ) );
		return array_map( 'intval', array_column( $rows, 'n', 'status' ) );
	}

	/**
	 * Inbox rows of a partner by status.
	 *
	 * @param string $alias Partner alias.
	 * @return array<string, int>
	 */
	private function inbox( string $alias ): array {
		$db   = Database::current();
		$rows = $db->rows( $db->prepare( 'SELECT status, COUNT(*) AS n FROM `' . $db->table( 'ccap_inbox_event' ) . '` WHERE connector_id = %s AND event_id LIKE %s GROUP BY status', $this->partners[ $alias ]->id, '%-' . $this->salt ) );
		return array_map( 'intval', array_column( $rows, 'n', 'status' ) );
	}

	/**
	 * Inbox rows of this run (payload and result decoded).
	 *
	 * @return list<array<string, mixed>>
	 */
	private function inbox_rows(): array {
		$db  = Database::current();
		$out = array();
		foreach ( $db->rows( $db->prepare( 'SELECT payload, result FROM `' . $db->table( 'ccap_inbox_event' ) . '` WHERE event_id LIKE %s', '%-' . $this->salt ) ) as $row ) {
			$out[] = array(
				'payload' => json_decode( (string) $row['payload'], true ),
				'result'  => json_decode( (string) $row['result'], true ),
			);
		}
		return $out;
	}

	/**
	 * Keys of a structure that would carry money or voucher data.
	 *
	 * @param array<mixed> $data Data.
	 * @return list<string>
	 */
	private static function money_keys( array $data ): array {
		$out = array();
		foreach ( $data as $key => $value ) {
			if ( is_string( $key ) && 1 === preg_match( self::MONEY, $key ) ) {
				$out[] = $key;
			}
			if ( is_array( $value ) ) {
				$out = array_merge( $out, self::money_keys( $value ) );
			}
		}
		return $out;
	}

	/**
	 * Payload hash as the command processor computes it (for FES-001).
	 *
	 * @param array<string, mixed> $command Command.
	 * @return string
	 */
	private static function hash_of( array $command ): string {
		$payload = $command['payload'];
		ksort( $payload );
		return hash( 'sha256', (string) wp_json_encode( array( $command['command'], $payload, $command['object_version'] ?? null ) ) );
	}

	/**
	 * Outcome of a command for the race report.
	 *
	 * @param mixed $result Result.
	 * @return string
	 */
	private static function outcome( $result ): string {
		if ( $result instanceof WP_Error ) {
			return (string) $result->get_error_code();
		}
		return is_array( $result ) ? (string) ( $result['code'] ?? 'none' ) : 'none';
	}

	/**
	 * Remove the committed rows of the race test.
	 *
	 * @param string $ref Reference.
	 * @return void
	 */
	private function purge_race_rows( string $ref ): void {
		$db = Database::current();
		$db->execute( $db->prepare( 'DELETE FROM `' . $db->table( 'ccap_inbox_event' ) . '` WHERE connector_id = %s AND event_id LIKE %s', 'fin-shop', '%-' . $this->salt ) );
		$db->execute( $db->prepare( 'DELETE FROM `' . $db->table( 'ccap_grant' ) . '` WHERE source_type = %s AND source_id = %s', 'fin_order', $ref ) );
		$db->execute( 'COMMIT' );
	}
}
