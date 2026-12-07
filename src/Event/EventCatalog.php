<?php
/**
 * Public event catalogue v1, envelope rules and schema evolution (R0-19 §1.4, §5.1, §5.3, §9 CT-06/CT-12; R3-12).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Event;

defined( 'ABSPATH' ) || exit;

/**
 * The closed list of event types that connectors may subscribe to, with the
 * payload keys the core emits today. It is the machine-readable contract
 * behind `docs/api/events.v1.json` and `docs/api/event-envelope.v1.schema.json`
 * (snapshot tests, E-581).
 *
 * Evolution rules ({@see self::evolution()}, R0-19 §1.4, E-582):
 * - Minor (`1.0 → 1.1`): additive only – new payload keys (consumers MUST
 *   ignore unknown keys), required → optional is not allowed.
 * - Major (`2.0`): removing or renaming a key, changing its meaning, the
 *   object type or adding a privacy tag. A new major is produced in
 *   parallel to the old one until the deprecation period ends (§1.5).
 * - Envelope fields change only with the contract major.
 *
 * Pure: no WordPress calls, usable in unit tests.
 *
 * @api
 * @since 0.1.0
 */
final class EventCatalog {

	/**
	 * Catalogue version: 1.1 = `grant.*` 1.1 with `course_uid` and `reason`
	 * (R3-07 follow-up of Course Pro, E-830; additive).
	 */
	public const VERSION = '1.1';

	/** Privacy tags of R0-19 §5.1. */
	public const PRIVACY_TAGS = array( 'personal_ref', 'access_state', 'learning_progress', 'assessment_result', 'certificate' );

	/** Object types of the envelope (R0-19 §5.1 plus `seat`/`assignment_submission` of the built core). */
	public const OBJECT_TYPES = array( 'grant', 'course', 'seat', 'exam_session', 'course_completion', 'certificate', 'assignment_submission' );

	/** Keys that must never appear in a payload, at any depth (CT-06 negative list, R0-17). */
	public const FORBIDDEN_KEYS = array( 'email', 'user_email', 'mail', 'name', 'display_name', 'first_name', 'last_name', 'login', 'user_login', 'password', 'pass', 'answer', 'answers', 'response', 'token', 'secret', 'api_key', 'ip', 'ip_address', 'address', 'phone', 'iban', 'card', 'payment' );

	/** Event types that only the internal outbox sees (E-290); never delivered to connectors. */
	public const INTERNAL_TYPES = array( 'assignment.submitted', 'assignment.returned', 'assignment.graded' );

	/**
	 * Envelope fields v1: name => [JSON type, nullable].
	 *
	 * @var array<string, array{0: string, 1: bool}>
	 */
	public const ENVELOPE = array(
		'event_id'         => array( 'string', false ),
		'event_type'       => array( 'string', false ),
		'schema_version'   => array( 'string', false ),
		'contract_version' => array( 'string', false ),
		'source_plugin'    => array( 'string', false ),
		'source_version'   => array( 'string', false ),
		'site_id'          => array( 'integer', false ),
		'occurred_at'      => array( 'string', false ),
		'object_type'      => array( 'string', false ),
		'object_id'        => array( 'string', false ),
		'object_version'   => array( 'integer', false ),
		'course_uid'       => array( 'string', true ),
		'user_ref'         => array( 'string', true ),
		'actor_type'       => array( 'string', false ),
		'actor_ref'        => array( 'string', true ),
		'correlation_id'   => array( 'string', false ),
		'causation_id'     => array( 'string', true ),
		'idempotency_key'  => array( 'string', false ),
		'privacy_tags'     => array( 'array', false ),
		'payload'          => array( 'object', false ),
	);

	private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

	/**
	 * Public event types v1.
	 *
	 * @return array<string, array{schema_version: string, object_type: string, privacy_tags: list<string>, payload: list<string>, optional: list<string>, stability: string}>
	 */
	public static function types(): array {
		// 1.1 (E-830): `course_uid` (UUID or null) and `reason` (reason code of the transition or null) added.
		$grant = array(
			'schema_version' => '1.1',
			'object_type'    => 'grant',
			'privacy_tags'   => array( 'personal_ref', 'access_state' ),
			'payload'        => array( 'status', 'scopes', 'module_id', 'valid_until', 'source_type', 'source_revision', 'course_uid', 'reason' ),
			'optional'       => array(),
			'stability'      => 'stable',
		);
		$group = array(
			'schema_version' => '1.0',
			'object_type'    => 'seat',
			'privacy_tags'   => array(),
			'payload'        => array( 'status', 'seats' ),
			'optional'       => array(),
			'stability'      => 'experimental',
		);
		$seat  = array(
			'schema_version' => '1.0',
			'object_type'    => 'seat',
			'privacy_tags'   => array( 'personal_ref' ),
			'payload'        => array( 'seat_id' ),
			'optional'       => array(),
			'stability'      => 'experimental',
		);
		$exam  = array(
			'schema_version' => '1.0',
			'object_type'    => 'exam_session',
			'privacy_tags'   => array( 'personal_ref', 'assessment_result' ),
			'payload'        => array( 'session_uid', 'mode', 'points_milli', 'max_points_milli', 'evaluation_no', 'evidence_eligible' ),
			'optional'       => array(),
			'stability'      => 'stable',
		);
		$cert  = array(
			'schema_version' => '1.0',
			'object_type'    => 'certificate',
			'privacy_tags'   => array( 'personal_ref', 'certificate' ),
			'optional'       => array(),
			'stability'      => 'stable',
		);
		$out   = array(
			'access.changed'        => array(
				'schema_version' => '1.0',
				'object_type'    => 'course',
				'privacy_tags'   => array( 'personal_ref', 'access_state' ),
				'payload'        => array( 'has_access' ),
				'optional'       => array(),
				'stability'      => 'stable',
			),
			'certificate.corrected' => $cert + array( 'payload' => array( 'revision_no', 'supersedes_revision_no' ) ),
			'certificate.issued'    => $cert + array( 'payload' => array( 'certificate_uid', 'revision_no', 'evidence_type', 'evidence_ref', 'valid_until' ) ),
			'certificate.revoked'   => $cert + array( 'payload' => array( 'reason' ) ),
			'course.completed'      => array(
				'schema_version' => '1.0',
				'object_type'    => 'course_completion',
				'privacy_tags'   => array( 'personal_ref', 'learning_progress' ),
				'payload'        => array( 'completed_at', 'course_revision_no', 'rule_version', 'reason_code', 'evidence' ),
				'optional'       => array(),
				'stability'      => 'stable',
			),
			'exam.failed'           => $exam,
			'exam.passed'           => $exam,
			'exam.reevaluated'      => array(
				'payload'   => array_merge( $exam['payload'], array( 'passed_old', 'passed' ) ),
				'stability' => 'experimental',
			) + $exam,
		);
		foreach ( array( 'activated', 'created', 'expired', 'extended', 'failed', 'rescheduled', 'resumed', 'retried', 'revoked', 'suspended' ) as $name ) {
			$out[ 'grant.' . $name ] = $grant;
		}
		foreach ( array( 'created', 'owner_changed', 'reinstated', 'seats_changed', 'status_changed' ) as $name ) {
			$out[ 'group.' . $name ] = $group;
		}
		foreach ( array( 'claimed', 'invited', 'removed' ) as $name ) {
			$out[ 'seat.' . $name ] = $seat;
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Catalogue entry of a type, or null (unknown or internal).
	 *
	 * @param string $event_type Event type.
	 * @return array{schema_version: string, object_type: string, privacy_tags: list<string>, payload: list<string>, optional: list<string>, stability: string}|null
	 */
	public static function get( string $event_type ): ?array {
		return self::types()[ $event_type ] ?? null;
	}

	/**
	 * Whether connectors may receive this type (closed catalogue, E-581).
	 *
	 * @param string $event_type Event type.
	 * @return bool
	 */
	public static function is_public( string $event_type ): bool {
		return null !== self::get( $event_type );
	}

	/**
	 * Whether a subscription pattern (`grant.*` or exact) matches a type.
	 *
	 * @param string $pattern    Pattern.
	 * @param string $event_type Event type.
	 * @return bool
	 */
	public static function matches( string $pattern, string $event_type ): bool {
		return $pattern === $event_type || ( str_ends_with( $pattern, '*' ) && str_starts_with( $event_type, substr( $pattern, 0, -1 ) ) );
	}

	/**
	 * Contract violations of one envelope (CT-06): envelope fields and types,
	 * catalogue type and schema major, declared payload keys only, required
	 * keys present, privacy tags as declared, no forbidden keys.
	 *
	 * @param array<string, mixed> $envelope Envelope.
	 * @return list<string> Empty when valid.
	 */
	public static function validate( array $envelope ): array {
		$errors = array();
		foreach ( self::ENVELOPE as $field => [ $type, $nullable ] ) {
			if ( ! array_key_exists( $field, $envelope ) ) {
				$errors[] = 'missing:' . $field;
				continue;
			}
			$value = $envelope[ $field ];
			if ( null === $value ) {
				if ( ! $nullable ) {
					$errors[] = 'null:' . $field;
				}
				continue;
			}
			$ok = match ( $type ) {
				'integer' => is_int( $value ),
				'array'   => is_array( $value ) && array_is_list( $value ),
				'object'  => is_array( $value ) && ( array() === $value || ! array_is_list( $value ) ),
				default   => is_string( $value ),
			};
			if ( ! $ok ) {
				$errors[] = 'type:' . $field;
			}
		}
		foreach ( array_diff( array_keys( $envelope ), array_keys( self::ENVELOPE ) ) as $extra ) {
			$errors[] = 'unknown_envelope_field:' . $extra;
		}
		if ( array() !== $errors ) {
			return $errors;
		}
		$formats = array(
			'event_id'         => self::UUID,
			'event_type'       => '/^[a-z]+(\.[a-z_]+)+$/',
			'schema_version'   => '/^\d+\.\d+$/',
			'contract_version' => '/^\d+\.\d+\.\d+$/',
			'source_plugin'    => '/^course-captain$/',
			'occurred_at'      => '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/',
			'correlation_id'   => self::UUID,
			'actor_type'       => '/^(user|system|connector)$/',
		);
		foreach ( $formats as $field => $pattern ) {
			if ( 1 !== preg_match( $pattern, (string) $envelope[ $field ] ) ) {
				$errors[] = 'format:' . $field;
			}
		}
		foreach ( array(
			'course_uid'   => self::UUID,
			'causation_id' => self::UUID,
			'user_ref'     => '/^user:\d+$/',
			'actor_ref'    => '/^[a-z]+(:[a-z]+)?:[a-z0-9-]{1,48}$/',
		) as $field => $pattern ) {
			if ( null !== $envelope[ $field ] && 1 !== preg_match( $pattern, (string) $envelope[ $field ] ) ) {
				$errors[] = 'format:' . $field;
			}
		}
		if ( '' === $envelope['object_id'] || strlen( $envelope['object_id'] ) > 191 || ! in_array( $envelope['object_type'], self::OBJECT_TYPES, true ) ) {
			$errors[] = 'format:object';
		}
		if ( $envelope['object_version'] < 0 || $envelope['site_id'] < 1 || '' === $envelope['idempotency_key'] || strlen( $envelope['idempotency_key'] ) > 191 ) {
			$errors[] = 'format:version_site_key';
		}
		$entry = self::get( (string) $envelope['event_type'] );
		if ( null === $entry ) {
			return array_merge( $errors, array( 'unknown_type:' . $envelope['event_type'] ) );
		}
		if ( strtok( (string) $envelope['schema_version'], '.' ) !== strtok( $entry['schema_version'], '.' ) ) {
			$errors[] = 'schema_major';
		}
		if ( $entry['object_type'] !== $envelope['object_type'] ) {
			$errors[] = 'object_type';
		}
		$tags = $envelope['privacy_tags'];
		sort( $tags );
		$declared = $entry['privacy_tags'];
		sort( $declared );
		if ( $tags !== $declared ) {
			$errors[] = 'privacy_tags';
		}
		$payload = (array) $envelope['payload'];
		foreach ( array_diff( $entry['payload'], array_keys( $payload ) ) as $missing ) {
			$errors[] = 'payload_missing:' . $missing;
		}
		foreach ( array_diff( array_keys( $payload ), $entry['payload'], $entry['optional'] ) as $undeclared ) {
			$errors[] = 'payload_undeclared:' . $undeclared;
		}
		foreach ( self::forbidden_keys( $payload ) as $key ) {
			$errors[] = 'payload_forbidden:' . $key;
		}
		return $errors;
	}

	/**
	 * Forbidden keys anywhere in a structure.
	 *
	 * @param array<mixed> $data Data.
	 * @return list<string>
	 */
	public static function forbidden_keys( array $data ): array {
		$out = array();
		foreach ( $data as $key => $value ) {
			if ( is_string( $key ) && in_array( strtolower( $key ), self::FORBIDDEN_KEYS, true ) ) {
				$out[] = $key;
			}
			if ( is_array( $value ) ) {
				$out = array_merge( $out, self::forbidden_keys( $value ) );
			}
		}
		return $out;
	}

	/**
	 * Snapshot of the contract (`docs/api/events.v1.json`).
	 *
	 * @return array{catalog_version: string, envelope: array<string, array{type: string, nullable: bool}>, privacy_tags: list<string>, internal_types: list<string>, events: array<string, array<string, mixed>>}
	 */
	public static function export(): array {
		$envelope = array();
		foreach ( self::ENVELOPE as $field => [ $type, $nullable ] ) {
			$envelope[ $field ] = array(
				'type'     => $type,
				'nullable' => $nullable,
			);
		}
		return array(
			'catalog_version' => self::VERSION,
			'envelope'        => $envelope,
			'privacy_tags'    => self::PRIVACY_TAGS,
			'internal_types'  => self::INTERNAL_TYPES,
			'events'          => self::types(),
		);
	}

	/**
	 * JSON Schema (draft 2020-12) of the envelope with one payload rule per
	 * type (`docs/api/event-envelope.v1.schema.json`, for partners).
	 *
	 * @return array<string, mixed>
	 */
	public static function json_schema(): array {
		$properties = array();
		foreach ( self::ENVELOPE as $field => [ $type, $nullable ] ) {
			$properties[ $field ] = array( 'type' => $nullable ? array( $type, 'null' ) : $type );
		}
		$properties['event_id']['format']        = 'uuid';
		$properties['correlation_id']['format']  = 'uuid';
		$properties['event_type']['enum']        = array_keys( self::types() );
		$properties['object_type']['enum']       = self::OBJECT_TYPES;
		$properties['actor_type']['enum']        = array( 'user', 'system', 'connector' );
		$properties['schema_version']['pattern'] = '^\\d+\\.\\d+$';
		$properties['privacy_tags']['items']     = array( 'enum' => self::PRIVACY_TAGS );
		$rules                                   = array();
		foreach ( self::types() as $name => $entry ) {
			$rules[] = array(
				'if'   => array( 'properties' => array( 'event_type' => array( 'const' => $name ) ) ),
				'then' => array(
					'properties' => array(
						'object_type'    => array( 'const' => $entry['object_type'] ),
						'schema_version' => array( 'pattern' => '^' . strtok( $entry['schema_version'], '.' ) . '\\.' ),
						'payload'        => array( 'required' => $entry['payload'] ),
					),
				),
			);
		}
		return array(
			'$schema'              => 'https://json-schema.org/draft/2020-12/schema',
			'$id'                  => 'urn:course-captain:schema:event-envelope:v1',
			'title'                => 'Course Captain event envelope v1',
			'description'          => 'Consumers MUST ignore unknown payload keys (minor versions are additive) and deduplicate on event_id.',
			'type'                 => 'object',
			'required'             => array_keys( self::ENVELOPE ),
			'additionalProperties' => false,
			'properties'           => $properties,
			'allOf'                => $rules,
		);
	}

	/**
	 * Schema evolution check between two catalogue snapshots (CT-12, E-582).
	 * Each finding names the type, the rule and whether it breaks consumers
	 * (`breaking`) or is an undeclared additive change (`undeclared`: needs a
	 * minor bump of the type's `schema_version`).
	 *
	 * @param array<string, mixed> $before_snapshot Previous snapshot ({@see self::export()}).
	 * @param array<string, mixed> $after_snapshot  Current snapshot.
	 * @return list<array{type: string, rule: string, severity: string}>
	 */
	public static function evolution( array $before_snapshot, array $after_snapshot ): array {
		$out = array();
		foreach ( array_diff( array_keys( (array) ( $before_snapshot['envelope'] ?? array() ) ), array_keys( (array) ( $after_snapshot['envelope'] ?? array() ) ) ) as $field ) {
			$out[] = self::finding( '*', 'envelope_field_removed:' . $field, 'breaking' );
		}
		$old_events = (array) ( $before_snapshot['events'] ?? array() );
		$new_events = (array) ( $after_snapshot['events'] ?? array() );
		foreach ( $old_events as $type => $before ) {
			$type   = (string) $type;
			$before = (array) $before;
			if ( ! isset( $new_events[ $type ] ) ) {
				$out[] = self::finding( $type, 'type_removed', 'breaking' );
				continue;
			}
			$after                     = (array) $new_events[ $type ];
			[ $old_major, $old_minor ] = array_map( 'intval', explode( '.', (string) $before['schema_version'] . '.0' ) );
			[ $new_major, $new_minor ] = array_map( 'intval', explode( '.', (string) $after['schema_version'] . '.0' ) );
			if ( $new_major !== $old_major ) {
				$out[] = self::finding( $type, 'major_changed', 'breaking' );
				continue;
			}
			if ( $new_minor < $old_minor ) {
				$out[] = self::finding( $type, 'minor_decreased', 'breaking' );
			}
			if ( $before['object_type'] !== $after['object_type'] ) {
				$out[] = self::finding( $type, 'object_type_changed', 'breaking' );
			}
			if ( array() !== array_diff( (array) $after['privacy_tags'], (array) $before['privacy_tags'] ) ) {
				$out[] = self::finding( $type, 'privacy_tag_added', 'breaking' );
			}
			$old_keys = array_merge( (array) $before['payload'], (array) $before['optional'] );
			$new_keys = array_merge( (array) $after['payload'], (array) $after['optional'] );
			foreach ( array_diff( $old_keys, $new_keys ) as $key ) {
				$out[] = self::finding( $type, 'payload_key_removed:' . $key, 'breaking' );
			}
			foreach ( array_intersect( (array) $before['payload'], (array) $after['optional'] ) as $key ) {
				$out[] = self::finding( $type, 'payload_key_now_optional:' . $key, 'breaking' );
			}
			if ( 'stable' === $before['stability'] && 'stable' !== $after['stability'] ) {
				$out[] = self::finding( $type, 'stability_lowered', 'breaking' );
			}
			$added = array_diff( $new_keys, $old_keys );
			if ( array() !== $added && $new_minor <= $old_minor ) {
				$out[] = self::finding( $type, 'payload_key_added_without_minor:' . implode( ',', $added ), 'undeclared' );
			}
		}
		return $out;
	}

	/**
	 * One evolution finding.
	 *
	 * @param string $type     Event type.
	 * @param string $rule     Rule.
	 * @param string $severity `breaking|undeclared`.
	 * @return array{type: string, rule: string, severity: string}
	 */
	private static function finding( string $type, string $rule, string $severity ): array {
		return array(
			'type'     => $type,
			'rule'     => $rule,
			'severity' => $severity,
		);
	}
}
