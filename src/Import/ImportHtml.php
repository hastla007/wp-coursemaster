<?php
/**
 * HTML filter of imported fields and its dry-run diff (R0-10 §3.2 V6, IMP-016, E-378).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Import;

defined( 'ABSPATH' ) || exit;

/**
 * - {@see filter()} is the allowlist the import writes with: the post
 *   allowlist of WordPress without iframe, script, style, form, input and
 *   without `style` attributes; URLs only `https` and `mailto`.
 * - {@see removed()} counts, per kind, what that filter removes from one
 *   HTML string: `script`, `style`, `iframe` and other `element`s, event
 *   handler attributes (`on*`), other `attribute`s and `url`s with a
 *   forbidden protocol (`javascript:`, `data:`, `http:` …). Only counts are
 *   reported, never the removed content (R0-38 §2.2: no large or unsafe
 *   text in the report).
 * - {@see findings()} applies this to the HTML fields of one record, with
 *   the same field choice as the writer ({@see ImportService}).
 */
final class ImportHtml {

	/**
	 * Allowed URL protocols of imported HTML.
	 */
	public const PROTOCOLS = array( 'https', 'mailto' );

	/**
	 * Kinds of removed parts in report order.
	 */
	public const KINDS = array( 'script', 'iframe', 'style', 'element', 'event_handler', 'attribute', 'url' );

	/**
	 * At most this many field pointers per finding.
	 */
	private const MAX_FIELDS = 20;

	/**
	 * Allowlist (cached per request).
	 *
	 * @var array<string, array<mixed>>|null
	 */
	private static ?array $allowed = null;

	/**
	 * Allowed tags and attributes of imported HTML.
	 *
	 * @return array<string, array<mixed>>
	 */
	public static function allowed(): array {
		if ( null === self::$allowed ) {
			$allowed = wp_kses_allowed_html( 'post' );
			unset( $allowed['iframe'], $allowed['script'], $allowed['style'], $allowed['form'], $allowed['input'] );
			$out = array();
			foreach ( $allowed as $tag => $attrs ) {
				$attrs = is_array( $attrs ) ? $attrs : array();
				unset( $attrs['style'] );
				$out[ (string) $tag ] = $attrs;
			}
			self::$allowed = $out;
		}
		return self::$allowed;
	}

	/**
	 * Filter imported HTML.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function filter( string $html ): string {
		return wp_kses( $html, self::allowed(), self::PROTOCOLS );
	}

	/**
	 * What the filter removes from one HTML string, as counts per kind.
	 *
	 * @param string $html HTML.
	 * @return array<string, int> Kind → count; empty when nothing is removed.
	 */
	public static function removed( string $html ): array {
		$counts = array();
		if ( ! str_contains( $html, '<' ) ) {
			return $counts;
		}
		$allowed = self::allowed();
		$uris    = wp_kses_uri_attributes();
		preg_match_all( '#<([a-zA-Z][a-zA-Z0-9:-]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>#', $html, $tags, PREG_SET_ORDER );
		foreach ( $tags as $tag ) {
			$name = strtolower( $tag[1] );
			if ( ! isset( $allowed[ $name ] ) ) {
				$kind            = in_array( $name, array( 'script', 'iframe', 'style' ), true ) ? $name : 'element';
				$counts[ $kind ] = ( $counts[ $kind ] ?? 0 ) + 1;
				continue;
			}
			$attrs = array_change_key_case( $allowed[ $name ] );
			preg_match_all( '#([^\s=/"\'>]+)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+))?#', $tag[2], $found, PREG_SET_ORDER );
			foreach ( $found as $attr ) {
				$attr_name = strtolower( $attr[1] );
				$kind      = null;
				if ( str_starts_with( $attr_name, 'on' ) ) {
					$kind = 'event_handler';
				} elseif ( ! isset( $attrs[ $attr_name ] ) && ! ( str_starts_with( $attr_name, 'data-' ) && isset( $attrs['data-*'] ) ) ) {
					$kind = 'attribute';
				} elseif ( isset( $attr[2] ) && in_array( $attr_name, $uris, true ) ) {
					$value = html_entity_decode( trim( $attr[2], '"\'' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
					if ( wp_kses_bad_protocol( $value, self::PROTOCOLS ) !== $value ) {
						$kind = 'url';
					}
				}
				if ( null !== $kind ) {
					$counts[ $kind ] = ( $counts[ $kind ] ?? 0 ) + 1;
				}
			}
		}
		return self::ordered( $counts );
	}

	/**
	 * HTML-filter finding of one record (dry run, E-378).
	 *
	 * @param string               $entity Entity.
	 * @param array<string, mixed> $record Record.
	 * @return array{removed: array<string, int>, fields: list<string>}|null Null when nothing would be removed.
	 */
	public static function findings( string $entity, array $record ): ?array {
		$total  = array();
		$fields = array();
		foreach ( self::fields( $entity, $record ) as $pointer => $html ) {
			$removed = self::removed( $html );
			if ( array() === $removed ) {
				continue;
			}
			if ( count( $fields ) < self::MAX_FIELDS ) {
				$fields[] = $pointer;
			}
			foreach ( $removed as $kind => $count ) {
				$total[ $kind ] = ( $total[ $kind ] ?? 0 ) + $count;
			}
		}
		return array() === $total ? null : array(
			'removed' => self::ordered( $total ),
			'fields'  => $fields,
		);
	}

	/**
	 * HTML fields the import filters, by JSON pointer (same choice as the writer).
	 *
	 * @param string               $entity Entity.
	 * @param array<string, mixed> $record Record.
	 * @return array<string, string>
	 */
	public static function fields( string $entity, array $record ): array {
		$out = array();
		switch ( $entity ) {
			case 'questions':
				$revision = is_array( $record['revision'] ?? null ) ? $record['revision'] : array();
				foreach ( array( 'text_html', 'feedback_correct', 'feedback_incorrect' ) as $field ) {
					if ( isset( $revision[ $field ] ) && is_scalar( $revision[ $field ] ) ) {
						$out[ '/revision/' . $field ] = (string) $revision[ $field ];
					}
				}
				foreach ( array_values( (array) ( $record['answers'] ?? array() ) ) as $i => $answer ) {
					if ( is_array( $answer ) && isset( $answer['text_html'] ) && is_scalar( $answer['text_html'] ) ) {
						$out[ '/answers/' . $i . '/text_html' ] = (string) $answer['text_html'];
					}
				}
				break;
			case 'flashcards':
				foreach ( array( 'front_html', 'back_html', 'explanation_html' ) as $field ) {
					if ( isset( $record[ $field ] ) && is_scalar( $record[ $field ] ) ) {
						$out[ '/' . $field ] = (string) $record[ $field ];
					}
				}
				break;
			case 'courses':
			case 'modules':
			case 'lessons':
				$field = isset( $record['body_html'] ) ? 'body_html' : 'description_html';
				if ( isset( $record[ $field ] ) && is_scalar( $record[ $field ] ) ) {
					$out[ '/' . $field ] = (string) $record[ $field ];
				}
				break;
		}
		return $out;
	}

	/**
	 * Short readable summary of removed parts (counts by kind, no content).
	 *
	 * @param array<string, mixed> $removed Kind → count.
	 * @return string
	 */
	public static function summary( array $removed ): string {
		$parts = array();
		foreach ( self::ordered( array_map( 'intval', $removed ) ) as $kind => $n ) {
			switch ( $kind ) {
				case 'script':
					/* translators: %s: number of removed script elements */
					$parts[] = sprintf( _n( '%s script', '%s scripts', $n, 'course-captain' ), number_format_i18n( $n ) );
					break;
				case 'iframe':
					/* translators: %s: number of removed embedded frames (iframe) */
					$parts[] = sprintf( _n( '%s embedded frame', '%s embedded frames', $n, 'course-captain' ), number_format_i18n( $n ) );
					break;
				case 'style':
					/* translators: %s: number of removed style blocks */
					$parts[] = sprintf( _n( '%s style block', '%s style blocks', $n, 'course-captain' ), number_format_i18n( $n ) );
					break;
				case 'element':
					/* translators: %s: number of removed other HTML elements (forms, objects …) */
					$parts[] = sprintf( _n( '%s other element', '%s other elements', $n, 'course-captain' ), number_format_i18n( $n ) );
					break;
				case 'event_handler':
					/* translators: %s: number of removed event handler attributes (onclick …) */
					$parts[] = sprintf( _n( '%s event handler', '%s event handlers', $n, 'course-captain' ), number_format_i18n( $n ) );
					break;
				case 'attribute':
					/* translators: %s: number of removed other attributes (style …) */
					$parts[] = sprintf( _n( '%s other attribute', '%s other attributes', $n, 'course-captain' ), number_format_i18n( $n ) );
					break;
				case 'url':
					/* translators: %s: number of removed unsafe link targets (javascript: …) */
					$parts[] = sprintf( _n( '%s unsafe link target', '%s unsafe link targets', $n, 'course-captain' ), number_format_i18n( $n ) );
					break;
			}
		}
		return implode( ', ', $parts );
	}

	/**
	 * Counts in report order, zero counts dropped.
	 *
	 * @param array<string, int> $counts Kind → count.
	 * @return array<string, int>
	 */
	private static function ordered( array $counts ): array {
		$out = array();
		foreach ( self::KINDS as $kind ) {
			if ( ( $counts[ $kind ] ?? 0 ) > 0 ) {
				$out[ $kind ] = (int) $counts[ $kind ];
			}
		}
		return $out;
	}
}
