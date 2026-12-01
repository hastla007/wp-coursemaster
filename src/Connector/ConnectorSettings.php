<?php
/**
 * Settings and partner checks of connectors, hosted by the core (R3-14).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Connector;

use CourseCaptain\Course\CourseException;
use CourseCaptain\Event\AuditLog;
use CourseCaptain\Policy\Actor;
use CourseCaptain\Settings\SettingsSchema;
use CourseCaptain\Storage\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Settings bridge for connectors ({@see ConfigurableConnector}) and the
 * partner diagnosis ({@see DiagnosticConnector}).
 *
 * - Visible only while the connector is registered: without it
 *   {@see self::fields()} and {@see self::checks()} are empty and
 *   {@see self::save()} answers `ccap_not_found`; stored values are kept.
 * - Values are validated with {@see SettingsSchema::validate()}; one invalid
 *   field rejects the whole save (`ccap_invalid_param` with the field keys);
 *   a field that is not sent keeps its value.
 * - Writing needs `ccap_manage_integrations` (#20); system actors (CLI)
 *   pass, connector actors never (a connector cannot change its own
 *   operator settings).
 * - The audit entry `integration.settings_changed` names the changed keys,
 *   never the values.
 * - Secrets live only in constants (E-87) and are never stored or shown.
 */
final class ConnectorSettings {

	public const OPTION      = 'course_captain_connector_settings';
	public const FEATURE     = 'connectors.settings.v1';
	public const FEATURE_DX  = 'connectors.diagnostics.v1';
	public const KEY_PATTERN = '/^[a-z][a-z0-9_]{0,39}$/';
	public const TYPES       = array( 'bool', 'int', 'enum', 'set', 'string', 'text', 'email', 'url', 'host_list' );
	public const MAX_FIELDS  = 30;
	public const MAX_CHECKS  = 20;
	public const STATUSES    = array( 'good', 'recommended', 'critical' );

	/**
	 * Normalized fields of a registered connector (empty when it is missing
	 * or declares none).
	 *
	 * @param string $id Connector ID.
	 * @return array<string, array<string, mixed>>
	 */
	public static function fields( string $id ): array {
		return self::inspect( $id )['fields'];
	}

	/**
	 * Fields plus the keys of dropped definitions.
	 *
	 * @param string $id Connector ID.
	 * @return array{fields: array<string, array<string, mixed>>, dropped: list<string>}
	 */
	public static function inspect( string $id ): array {
		$out       = array(
			'fields'  => array(),
			'dropped' => array(),
		);
		$registry  = ConnectorRegistry::instance();
		$connector = $registry->get( $id );
		if ( ! $connector instanceof ConfigurableConnector ) {
			return $out;
		}
		$raw = $registry->guard( $id, 'settings_fields', static fn() => $connector->settings_fields(), array() );
		foreach ( is_array( $raw ) ? $raw : array() as $key => $def ) {
			$field = count( $out['fields'] ) < self::MAX_FIELDS ? self::normalize( (string) $key, $def ) : null;
			if ( null === $field ) {
				$out['dropped'][] = substr( sanitize_key( (string) $key ), 0, 40 );
				continue;
			}
			$out['fields'][ (string) $key ] = $field;
		}
		return $out;
	}

	/**
	 * Effective values for a registered connector: stored value, otherwise
	 * the default; secrets from their constant (empty string when unset).
	 *
	 * @param string $id Connector ID.
	 * @return array<string, mixed>
	 */
	public static function values( string $id ): array {
		$stored = self::stored( $id );
		$out    = array();
		foreach ( self::fields( $id ) as $key => $field ) {
			if ( ! empty( $field['secret'] ) ) {
				$const       = self::constant_name( $id, $key );
				$out[ $key ] = defined( $const ) ? (string) constant( $const ) : '';
				continue;
			}
			$out[ $key ] = $field['default'];
			if ( array_key_exists( $key, $stored ) ) {
				$value = SettingsSchema::validate( $field, $stored[ $key ] );
				if ( $value['ok'] ) {
					$out[ $key ] = $value['value'];
				}
			}
		}
		return $out;
	}

	/**
	 * Save values from the connector page.
	 *
	 * @param Actor                $actor Actor (#20).
	 * @param string               $id    Connector ID.
	 * @param array<string, mixed> $input Raw values by key (unslashed).
	 * @return array{code: string, changed: list<string>}
	 * @throws CourseException `ccap_forbidden`, `ccap_not_found`, `ccap_invalid_param`.
	 */
	public static function save( Actor $actor, string $id, array $input ): array {
		ConnectorRegistry::assert_cap( $actor, ConnectorRegistry::MANAGE_CAP );
		$fields = self::fields( $id );
		if ( array() === $fields ) {
			throw new CourseException( 'ccap_not_found', 'The connector has no settings or is not registered.', 404 );
		}
		$before  = self::values( $id );
		$next    = array();
		$invalid = array();
		foreach ( $fields as $key => $field ) {
			if ( ! empty( $field['secret'] ) ) {
				continue;
			}
			if ( ! array_key_exists( $key, $input ) ) {
				// Partial save: a field that was not sent keeps its current value.
				$next[ $key ] = $before[ $key ];
				continue;
			}
			$val = SettingsSchema::validate( $field, self::from_form( $field, $input[ $key ] ) );
			if ( ! $val['ok'] ) {
				$invalid[] = $key;
				continue;
			}
			$next[ $key ] = $val['value'];
		}
		if ( array() !== $invalid ) {
			throw new CourseException( 'ccap_invalid_param', 'Invalid connector settings.', 422, array( 'fields' => array_map( 'esc_html', $invalid ) ) );
		}
		$changed = array();
		foreach ( $next as $key => $value ) {
			if ( $before[ $key ] !== $value ) {
				$changed[] = $key;
			}
		}
		if ( array() === $changed ) {
			return array(
				'code'    => 'unchanged',
				'changed' => array(),
			);
		}
		$all = get_option( self::OPTION, array() );
		$all = is_array( $all ) ? $all : array();
		// Keys the connector no longer declares stay (a later version may declare them again).
		$all[ $id ] = array_merge( self::stored( $id ), $next );
		update_option( self::OPTION, $all, false );
		AuditLog::write( Database::current(), $actor, 'integration.settings_changed', 'integration', $id, null, array( 'keys' => $changed ) );
		/**
		 * Connector settings changed (R3-14). Values are not passed; read them with
		 * {@see ConnectorSettings::values()}.
		 *
		 * @since 0.1.0
		 * @param string       $id      Connector ID.
		 * @param list<string> $changed Changed keys.
		 */
		do_action( 'course_captain_connector_settings_changed', $id, $changed );
		return array(
			'code'    => 'updated',
			'changed' => $changed,
		);
	}

	/**
	 * Normalized partner checks of a registered connector.
	 *
	 * @param string $id Connector ID.
	 * @return list<array{id: string, status: string, label: string, detail: string}>
	 */
	public static function checks( string $id ): array {
		$registry  = ConnectorRegistry::instance();
		$connector = $registry->get( $id );
		if ( ! $connector instanceof DiagnosticConnector ) {
			return array();
		}
		$raw = $registry->guard( $id, 'diagnostics', static fn() => $connector->diagnostics(), null );
		if ( ! is_array( $raw ) ) {
			return array(
				array(
					'id'     => 'diagnostics_failed',
					'status' => 'critical',
					'label'  => __( 'The connector could not run its checks.', 'course-captain' ),
					'detail' => '',
				),
			);
		}
		$out = array();
		foreach ( $raw as $item ) {
			if ( count( $out ) >= self::MAX_CHECKS ) {
				break;
			}
			if ( ! is_array( $item ) || ! is_string( $item['id'] ?? null ) || 1 !== preg_match( self::KEY_PATTERN, $item['id'] ) || ! in_array( $item['status'] ?? null, self::STATUSES, true ) || ! is_string( $item['label'] ?? null ) ) {
				continue;
			}
			$label = self::plain( $item['label'], 200 );
			if ( '' === $label ) {
				continue;
			}
			$out[] = array(
				'id'     => $item['id'],
				'status' => (string) $item['status'],
				'label'  => $label,
				'detail' => is_string( $item['detail'] ?? null ) ? self::plain( $item['detail'], 500 ) : '',
			);
		}
		return $out;
	}

	/**
	 * Constant that holds a secret field (E-87).
	 *
	 * @param string $id  Connector ID.
	 * @param string $key Field key.
	 * @return string
	 */
	public static function constant_name( string $id, string $key ): string {
		return 'COURSE_CAPTAIN_' . strtoupper( str_replace( '-', '_', $id ) ) . '_' . strtoupper( $key );
	}

	/**
	 * Stored (raw) values of a connector, whether registered or not.
	 *
	 * @param string $id Connector ID.
	 * @return array<string, mixed>
	 */
	public static function stored( string $id ): array {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) && is_array( $all[ $id ] ?? null ) ? $all[ $id ] : array();
	}

	/**
	 * Turn a form value into the register shape.
	 *
	 * @param array<string, mixed> $field Field.
	 * @param mixed                $raw   Raw form value.
	 * @return mixed
	 */
	private static function from_form( array $field, $raw ) {
		switch ( $field['type'] ) {
			case 'bool':
				return is_scalar( $raw ) && '1' === (string) $raw;
			case 'int':
				return is_scalar( $raw ) && 1 === preg_match( '/^-?\d{1,18}$/', trim( (string) $raw ) ) ? (int) trim( (string) $raw ) : ( null === $raw || '' === $raw ? $field['default'] : 'invalid' );
			case 'set':
				// The form sends an empty marker so that "nothing ticked" arrives.
				return is_array( $raw ) ? array_values( array_filter( array_map( 'strval', array_filter( $raw, 'is_scalar' ) ), static fn( string $v ) => '' !== $v ) ) : array();
			case 'host_list':
				$lines = is_string( $raw ) ? preg_split( '/[\r\n,]+/', $raw ) : array();
				return array_values( array_filter( array_map( 'trim', is_array( $lines ) ? $lines : array() ), static fn( string $l ) => '' !== $l ) );
			default:
				return is_scalar( $raw ) ? (string) $raw : $raw;
		}
	}

	/**
	 * Normalize one field definition, null when it is not acceptable.
	 *
	 * @param string $key Key.
	 * @param mixed  $def Definition.
	 * @return array<string, mixed>|null
	 */
	private static function normalize( string $key, $def ): ?array {
		if ( 1 !== preg_match( self::KEY_PATTERN, $key ) || ! is_array( $def ) || self::has_object( $def ) ) {
			return null;
		}
		$type = $def['type'] ?? null;
		if ( ! in_array( $type, self::TYPES, true ) || ! array_key_exists( 'default', $def ) || ! is_string( $def['label'] ?? null ) || '' === self::plain( $def['label'], 120 ) ) {
			return null;
		}
		$field = array(
			'type'        => $type,
			'default'     => $def['default'],
			'label'       => self::plain( $def['label'], 120 ),
			'description' => is_string( $def['description'] ?? null ) ? self::plain( $def['description'], 500 ) : '',
			'secret'      => true === ( $def['secret'] ?? false ),
		);
		if ( $field['secret'] && 'string' !== $type ) {
			return null;
		}
		foreach ( array( 'min', 'max' ) as $rule ) {
			if ( isset( $def[ $rule ] ) ) {
				if ( ! is_int( $def[ $rule ] ) ) {
					return null;
				}
				$field[ $rule ] = $def[ $rule ];
			}
		}
		if ( in_array( $type, array( 'enum', 'set' ), true ) ) {
			$values = $def['values'] ?? null;
			if ( ! is_array( $values ) || array() === $values || count( $values ) > 50 || array() !== array_filter( $values, static fn( $v ) => ! is_string( $v ) || 1 !== preg_match( '/^[a-z0-9_.-]{1,64}$/', $v ) ) ) {
				return null;
			}
			$field['values'] = array_values( $values );
			$field['labels'] = array();
			foreach ( $field['values'] as $value ) {
				$text                      = is_array( $def['labels'] ?? null ) && is_string( $def['labels'][ $value ] ?? null ) ? self::plain( $def['labels'][ $value ], 120 ) : '';
				$field['labels'][ $value ] = '' === $text ? $value : $text;
			}
		}
		$check = SettingsSchema::validate( $field, $field['default'] );
		if ( ! $field['secret'] && ( ! $check['ok'] || $check['value'] !== $field['default'] ) ) {
			return null;
		}
		return $field;
	}

	/**
	 * Whether a definition carries an object or closure anywhere.
	 *
	 * @param array<mixed> $def Definition.
	 * @return bool
	 */
	private static function has_object( array $def ): bool {
		foreach ( $def as $value ) {
			if ( is_object( $value ) || ( is_array( $value ) && self::has_object( $value ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Plain text without markup, cut to a length.
	 *
	 * @param string $text Text.
	 * @param int    $max  Maximum characters.
	 * @return string
	 */
	private static function plain( string $text, int $max ): string {
		return mb_substr( trim( sanitize_text_field( wp_strip_all_tags( $text ) ) ), 0, $max );
	}
}
