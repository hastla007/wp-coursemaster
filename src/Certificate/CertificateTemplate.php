<?php
/**
 * Template seam for add-on certificate designs (Pro K-05/K-06; E-825…E-827).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Certificate;

use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * Filter `course_captain_certificate_template_v1( ?array $template, array $context )`
 * (stable): an add-on (the certificate designer of Course Pro) may hand over
 * the template of a new certificate. The core keeps everything that makes a
 * certificate trustworthy:
 *
 * - It is asked once per first issuance, before the transaction. Corrections,
 *   verification, revocation and every certificate already issued never ask
 *   again: they keep `template_uid`, `version`, `kind` and `definition_hash`
 *   of their snapshot (and the column `template_version`).
 * - `null` (default, or no add-on, or the add-on is off/frozen), an
 *   exception or an invalid answer → the core base template
 *   ({@see CertificateService::template()}, kind `base`); issuance never fails
 *   because of the filter (E-825).
 * - The core computes `definition_hash` itself from the canonical JSON of
 *   `definition`; a different `definition_hash` in the answer is a rejection.
 *   The definition itself is not stored by the core (the add-on keeps its
 *   versions); the snapshot freezes `template_uid`, `version`, `kind` and the
 *   hash.
 * - Logo and signature image are frozen at issuance as reference plus
 *   SHA-256 of the file and alt text (`issuer.logo`, `assets[] {role:
 *   signature}`); a renderer must show an image only while the file still
 *   matches the hash (E-827).
 * - Dynamic fields only from the whitelist {@see self::FIELDS}; their values
 *   are resolved from the snapshot at issuance and again on every correction
 *   (`fields[] {key, label, value}`), so a printed value never differs from
 *   the certified data (E-826). An unknown key rejects the whole template.
 * - Rendering: renderer slot `course_captain_certificate_renderers` per
 *   `kind`; without a renderer (add-on off) the core base layout shows the
 *   same snapshot with a hint (CR-4).
 *
 * @api
 * @since 0.1.0
 */
final class CertificateTemplate {

	public const FILTER = 'course_captain_certificate_template_v1';

	/** Dynamic fields (whitelist): key => source in the snapshot. */
	public const FIELDS = array(
		'holder_name'        => 'holder.display_name',
		'course_title'       => 'course.title',
		'issuer_name'        => 'issuer.name',
		'issued_on'          => 'issued_at (site date, Y-m-d)',
		'valid_until'        => 'valid_until (Y-m-d or empty)',
		'certificate_number' => 'display_id',
		'evaluated_on'       => 'evidence.evaluated_at (site date, Y-m-d)',
		'score'              => 'evidence.points / evidence.max_points (points)',
		'score_percent'      => 'evidence.points / evidence.max_points (whole percent)',
		'course_language'    => 'locale.content',
	);

	/** Most dynamic fields per template. */
	public const MAX_FIELDS = 20;

	/** Longest field label. */
	public const MAX_LABEL = 80;

	/** Largest definition (canonical JSON, bytes). */
	public const MAX_DEFINITION = 65536;

	/**
	 * Template of a new certificate: the add-on's answer or the base template.
	 *
	 * @param array{template_uid: string, version: int, kind: string, definition_hash: string, definition: array<string, mixed>} $base    Base template.
	 * @param array{course_id: int, course_uid: string, evidence_type: string, locale: string}                                   $context Context (no personal data).
	 * @return array{template_uid: string, version: int, kind: string, definition_hash: string, definition: array<string, mixed>}
	 */
	public static function for_issue( array $base, array $context ): array {
		if ( ! has_filter( self::FILTER ) ) {
			return $base;
		}
		try {
			/**
			 * Template of a new certificate (Pro certificate designer, K-05/K-06).
			 *
			 * @since 0.1.0
			 * @param array<string, mixed>|null $template Null = core base template.
			 * @param array<string, mixed>      $context  `course_id`, `course_uid`, `evidence_type`, `locale`.
			 */
			$answer = apply_filters( 'course_captain_certificate_template_v1', null, $context );
		} catch ( Throwable $e ) {
			unset( $e );
			return $base;
		}
		$template = is_array( $answer ) ? self::normalize( $answer, $base ) : null;
		return $template ?? $base;
	}

	/**
	 * Validate an add-on answer.
	 *
	 * @param array<string, mixed>                                                                                               $answer Answer.
	 * @param array{template_uid: string, version: int, kind: string, definition_hash: string, definition: array<string, mixed>} $base   Base template (for the issuer defaults).
	 * @return array{template_uid: string, version: int, kind: string, definition_hash: string, definition: array<string, mixed>}|null
	 */
	public static function normalize( array $answer, array $base ): ?array {
		$uid     = $answer['template_uid'] ?? null;
		$version = $answer['version'] ?? null;
		$kind    = $answer['kind'] ?? null;
		$def     = $answer['definition'] ?? null;
		if ( ! is_string( $uid ) || 1 !== preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $uid )
			|| ! is_int( $version ) || $version < 1
			|| ! is_string( $kind ) || 1 !== preg_match( '/^[a-z][a-z0-9_-]{1,31}$/', $kind ) || 'base' === $kind
			|| ! is_array( $def ) ) {
			return null;
		}
		$json = CertificateSnapshot::canonical_json( $def );
		if ( strlen( $json ) > self::MAX_DEFINITION ) {
			return null;
		}
		$hash = 'sha256:' . hash( 'sha256', $json );
		if ( isset( $answer['definition_hash'] ) && $answer['definition_hash'] !== $hash ) {
			return null;
		}
		$fields = array();
		$list   = $answer['fields'] ?? array();
		if ( ! is_array( $list ) || ! array_is_list( $list ) || count( $list ) > self::MAX_FIELDS ) {
			return null;
		}
		foreach ( $list as $field ) {
			$key   = is_array( $field ) ? ( $field['key'] ?? null ) : null;
			$label = is_array( $field ) ? ( $field['label'] ?? '' ) : null;
			if ( ! is_string( $key ) || ! isset( self::FIELDS[ $key ] ) || ! is_string( $label ) || mb_strlen( $label ) > self::MAX_LABEL ) {
				return null;
			}
			$fields[] = array(
				'key'   => $key,
				'label' => sanitize_text_field( $label ),
			);
		}
		$text = static fn( string $key, int $max ): ?string => isset( $answer[ $key ] ) ? ( is_string( $answer[ $key ] ) && mb_strlen( $answer[ $key ] ) <= $max ? $answer[ $key ] : null ) : '';
		$name = $text( 'issuer_name', 120 );
		$foot = $text( 'footer_text', 500 );
		$sign = $text( 'signature_label', 120 );
		$logo = $answer['logo_id'] ?? 0;
		$img  = $answer['signature_image_id'] ?? 0;
		if ( null === $name || null === $foot || null === $sign || ! is_int( $logo ) || $logo < 0 || ! is_int( $img ) || $img < 0 ) {
			return null;
		}
		return array(
			'template_uid'    => $uid,
			'version'         => $version,
			'kind'            => $kind,
			'definition_hash' => $hash,
			// What the core prints and freezes (same keys as the base template plus the extras).
			'definition'      => array(
				'issuer_name'        => '' !== $name ? sanitize_text_field( $name ) : (string) ( $base['definition']['issuer_name'] ?? '' ),
				'footer_text'        => sanitize_textarea_field( $foot ),
				'logo_id'            => $logo,
				'signature_label'    => sanitize_text_field( $sign ),
				'signature_image_id' => $img,
				'fields'             => $fields,
			),
		);
	}

	/**
	 * Frozen image of the snapshot: reference, SHA-256 of the file, alt text.
	 *
	 * @param int $attachment_id Attachment.
	 * @return array{attachment_id: int, sha256: string|null, alt: string}|null Null when it is no image.
	 */
	public static function frozen_image( int $attachment_id ): ?array {
		if ( $attachment_id <= 0 || ! wp_attachment_is_image( $attachment_id ) ) {
			return null;
		}
		$file = get_attached_file( $attachment_id );
		return array(
			'attachment_id' => $attachment_id,
			'sha256'        => is_string( $file ) && is_readable( $file ) ? (string) hash_file( 'sha256', $file ) : null,
			'alt'           => (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
		);
	}

	/**
	 * Values of the dynamic fields from the snapshot (issuance and correction).
	 *
	 * Entries outside the whitelist (none are written by the core) stay as they are.
	 *
	 * @param array<string, mixed> $snapshot Snapshot.
	 * @param array<mixed>         $fields   `[{key, label, value?}]`.
	 * @return list<array<string, mixed>>
	 */
	public static function resolve_fields( array $snapshot, array $fields ): array {
		$out = array();
		foreach ( $fields as $field ) {
			$field = (array) $field;
			$key   = (string) ( $field['key'] ?? '' );
			if ( ! isset( self::FIELDS[ $key ] ) ) {
				$out[] = $field;
				continue;
			}
			$out[] = array(
				'key'   => $key,
				'label' => (string) ( $field['label'] ?? '' ),
				'value' => self::value( $snapshot, $key ),
			);
		}
		return $out;
	}

	/**
	 * Value of one whitelisted field.
	 *
	 * @param array<string, mixed> $snapshot Snapshot.
	 * @param string               $key      Field key.
	 * @return string
	 */
	private static function value( array $snapshot, string $key ): string {
		$evidence = (array) ( $snapshot['evidence'] ?? array() );
		$points   = $evidence['points'] ?? null;
		$max      = $evidence['max_points'] ?? null;
		$date     = static fn( $iso ): string => is_string( $iso ) && '' !== $iso ? CertificateService::site_date( gmdate( 'Y-m-d H:i:s', (int) strtotime( $iso ) ) ) : '';
		$num      = static fn( int $milli ): string => rtrim( rtrim( number_format( $milli / 1000, 3, '.', '' ), '0' ), '.' );
		switch ( $key ) {
			case 'holder_name':
				return (string) ( $snapshot['holder']['display_name'] ?? '' );
			case 'course_title':
				return (string) ( $snapshot['course']['title'] ?? '' );
			case 'issuer_name':
				return (string) ( $snapshot['issuer']['name'] ?? '' );
			case 'issued_on':
				return $date( $snapshot['issued_at'] ?? '' );
			case 'valid_until':
				return (string) ( $snapshot['valid_until'] ?? '' );
			case 'certificate_number':
				return (string) ( $snapshot['display_id'] ?? '' );
			case 'evaluated_on':
				return $date( $evidence['evaluated_at'] ?? '' );
			case 'score':
				return is_int( $points ) && is_int( $max ) ? $num( $points ) . ' / ' . $num( $max ) : '';
			case 'score_percent':
				return is_int( $points ) && is_int( $max ) && $max > 0 ? (string) intdiv( $points * 100, $max ) : '';
			case 'course_language':
				return (string) ( $snapshot['locale']['content'] ?? '' );
		}
		return '';
	}
}
