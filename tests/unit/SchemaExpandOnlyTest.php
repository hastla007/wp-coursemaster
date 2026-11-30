<?php
/**
 * E-90 / R0-37 §6.2: every schema step since 1.0.0 is Expand-only, so code
 * of every released schema version ≥ `Schema::COMPAT_MIN` can run on the
 * current schema (MIG-019 a).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Tests\Unit;

use CourseCaptain\Storage\Schema;

/**
 * Compares the current definition with frozen snapshots of the released
 * schema versions (`tests/unit/fixtures/db-schema/<version>.json`, taken
 * from `Schema::tables()`, `foreign_keys()` and `generated_columns()` of the
 * last commit of that version).
 *
 * Expand-only means for code of an older version: every table, column
 * (same definition), key, foreign key and generated column it knows is
 * still there; new columns in its tables are nullable or have a default
 * (its INSERTs leave them out); new keys in its tables are plain keys (no
 * new uniqueness it does not know about); new foreign keys only on new
 * columns; new generated columns only in new tables.
 *
 * @group E-90
 * @group MIG-019
 */
final class SchemaExpandOnlyTest extends TestCase {

	/**
	 * Released schema versions with a snapshot.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function releases(): array {
		return array(
			'1.0.0 (R1)'       => array( '1.0.0' ),
			'1.1.0 (R2 notes)' => array( '1.1.0' ),
		);
	}

	/**
	 * Every step from a released version to the current one is Expand-only.
	 *
	 * @dataProvider releases
	 * @param string $version Released schema version.
	 */
	public function test_current_schema_only_expands_released_version( string $version ): void {
		$old = self::snapshot( $version );
		self::assertSame( $version, $old['version'] );
		self::assertTrue( version_compare( Schema::VERSION, $version, '>=' ) );
		self::assertSame( array(), self::contract_changes( $old ), 'Contract change against ' . $version . ': raise Schema::COMPAT_MIN (R0-37 §6.2)' );
	}

	/**
	 * With only Expand steps since 1.0.0 the compatibility mark stays at the
	 * first release; every released version is at least the mark.
	 */
	public function test_compat_min_stays_at_first_release(): void {
		self::assertSame( '1.0.0', Schema::COMPAT_MIN );
		foreach ( $this->releases() as $release ) {
			self::assertTrue( version_compare( $release[0], Schema::COMPAT_MIN, '>=' ), $release[0] );
		}
	}

	/**
	 * The checker itself finds Contract changes (no vacuous pass).
	 */
	public function test_checker_detects_contract_changes(): void {
		$old = self::snapshot( '1.1.0' );

		$dropped = $old;
		unset( $dropped['tables']['ccap_note'] );
		self::assertNotSame( array(), self::contract_changes( $old, $dropped ) );

		$changed = $old;
		$changed['tables']['ccap_note']['columns']['body'] = 'varchar(100) NOT NULL';
		self::assertNotSame( array(), self::contract_changes( $old, $changed ) );

		$required = $old;
		$required['tables']['ccap_note']['columns']['required'] = 'int(10) unsigned NOT NULL';
		self::assertNotSame( array(), self::contract_changes( $old, $required ) );

		$unique                                  = $old;
		$unique['tables']['ccap_note']['keys'][] = 'UNIQUE KEY user_body (user_id,lesson_id)';
		self::assertNotSame( array(), self::contract_changes( $old, $unique ) );

		$optional = $old;
		$optional['tables']['ccap_note']['columns']['optional'] = 'int(10) unsigned NULL';
		$optional['tables']['ccap_note']['keys'][]              = 'KEY optional (optional)';
		self::assertSame( array(), self::contract_changes( $old, $optional ) );
	}

	/**
	 * Decision table of {@see Schema::downgrade_mode()} (R0-37 §6.2).
	 */
	public function test_downgrade_mode_decision_table(): void {
		$cases = array(
			// Stored version, compat mark, code version, expected.
			array( null, '1.0.0', '1.1.0', null ),
			array( '1.1.0+aaaaaaaaaaaa', '1.0.0', '1.1.0', null ),
			array( '1.0.0+aaaaaaaaaaaa', '1.0.0', '1.1.0', null ),
			array( '1.2.0+aaaaaaaaaaaa', '1.0.0', '1.1.0', Schema::NEWER_COMPATIBLE ),
			array( '1.2.0+aaaaaaaaaaaa', '1.1.0', '1.1.0', Schema::NEWER_COMPATIBLE ),
			array( '1.2.0+aaaaaaaaaaaa', '1.2.0', '1.1.0', Schema::NEWER ),
			array( '99.0.0+abcdefabcdef', '99.0.0', '1.2.0', Schema::NEWER ),
			array( '1.10.0+aaaaaaaaaaaa', '1.10.0', '1.9.0', Schema::NEWER ),
			array( '1.10.0+aaaaaaaaaaaa', '1.2.0', '1.9.0', Schema::NEWER_COMPATIBLE ),
			array( '1.10.0+aaaaaaaaaaaa', '1.2.0', '1.10.0', null ),
			array( '1.2.0+aaaaaaaaaaaa', null, '1.1.0', Schema::NEWER ),
			array( '1.2.0+aaaaaaaaaaaa', false, '1.1.0', Schema::NEWER ),
			array( '1.2.0+aaaaaaaaaaaa', '', '1.1.0', Schema::NEWER ),
			array( '1.2.0+aaaaaaaaaaaa', 'garbage', '1.1.0', Schema::NEWER ),
			array( '1.2.0', '1.0.0', '1.1.0', Schema::NEWER_COMPATIBLE ),
		);
		foreach ( $cases as $i => $case ) {
			self::assertSame( $case[3], Schema::downgrade_mode( $case[0], $case[1], $case[2] ), 'case ' . $i );
		}
		self::assertNull( Schema::downgrade_mode( Schema::db_version(), Schema::COMPAT_MIN ), 'own version is not newer' );
	}

	/**
	 * Contract changes of a definition against the released snapshot `$old`.
	 *
	 * @param array<string, mixed>      $old     Released snapshot.
	 * @param array<string, mixed>|null $current Definition; default the current schema.
	 * @return list<string>
	 */
	private static function contract_changes( array $old, ?array $current = null ): array {
		$new        = $current ?? self::current();
		$violations = array();
		foreach ( $old['tables'] as $table => $definition ) {
			if ( ! isset( $new['tables'][ $table ] ) ) {
				$violations[] = "table {$table} removed";
				continue;
			}
			$columns = $new['tables'][ $table ]['columns'];
			foreach ( $definition['columns'] as $column => $type ) {
				if ( ( $columns[ $column ] ?? null ) !== $type ) {
					$violations[] = "column {$table}.{$column} changed or removed";
				}
			}
			foreach ( array_diff_key( $columns, $definition['columns'] ) as $column => $type ) {
				if ( 1 === preg_match( '/\bNOT NULL\b/i', $type ) && 1 !== preg_match( '/\bDEFAULT\b|\bAUTO_INCREMENT\b/i', $type ) ) {
					$violations[] = "new column {$table}.{$column} is NOT NULL without default";
				}
			}
			foreach ( array_diff( $definition['keys'], $new['tables'][ $table ]['keys'] ) as $key ) {
				$violations[] = "key of {$table} changed or removed: {$key}";
			}
			foreach ( array_diff( $new['tables'][ $table ]['keys'], $definition['keys'] ) as $key ) {
				if ( ! str_starts_with( $key, 'KEY ' ) ) {
					$violations[] = "new unique or primary key in {$table}: {$key}";
				}
			}
		}
		foreach ( $old['foreign_keys'] as $fk ) {
			if ( ! in_array( $fk, $new['foreign_keys'], true ) ) {
				$violations[] = 'foreign key changed or removed: ' . $fk['table'] . '.' . $fk['column'];
			}
		}
		foreach ( $new['foreign_keys'] as $fk ) {
			if ( ! in_array( $fk, $old['foreign_keys'], true ) && isset( $old['tables'][ $fk['table'] ]['columns'][ $fk['column'] ] ) ) {
				$violations[] = 'new foreign key on a known column: ' . $fk['table'] . '.' . $fk['column'];
			}
		}
		foreach ( $old['generated_columns'] as $id => $generated ) {
			if ( ( $new['generated_columns'][ $id ] ?? null ) !== $generated ) {
				$violations[] = "generated column {$id} changed or removed";
			}
		}
		foreach ( array_diff_key( $new['generated_columns'], $old['generated_columns'] ) as $id => $generated ) {
			if ( isset( $old['tables'][ $generated['table'] ] ) ) {
				$violations[] = "new generated column {$id} in a known table";
			}
		}
		return $violations;
	}

	/**
	 * Current definition in snapshot form.
	 *
	 * @return array<string, mixed>
	 */
	private static function current(): array {
		return (array) json_decode(
			(string) json_encode( // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- No WordPress in the unit suite.
				array(
					'version'           => Schema::VERSION,
					'tables'            => Schema::tables(),
					'foreign_keys'      => Schema::foreign_keys(),
					'generated_columns' => Schema::generated_columns(),
				)
			),
			true
		);
	}

	/**
	 * Released snapshot.
	 *
	 * @param string $version Version.
	 * @return array<string, mixed>
	 */
	private static function snapshot( string $version ): array {
		$file = __DIR__ . '/fixtures/db-schema/' . $version . '.json';
		self::assertFileExists( $file );
		$data = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local fixture.
		self::assertIsArray( $data );
		return $data;
	}
}
