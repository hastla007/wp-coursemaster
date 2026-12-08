<?php
/**
 * PB-RV2-16: the REST route table in `docs/API.md` §2 follows the route
 * snapshot `docs/api/routes.v1.json` (written by ApiContractTest).
 *
 * Usage:
 *   php8.5 tools/docs/api-routes-doc.php            print the table
 *   php8.5 tools/docs/api-routes-doc.php --write    rewrite the table in docs/API.md
 *   php8.5 tools/docs/api-routes-doc.php --check    exit 1 when the table is stale
 *
 * One row per route and method in snapshot order. The access column is
 * "öffentlich" for public routes, otherwise "angemeldet (Cookie +
 * `X-WP-Nonce`)"; a hand-written variant that starts with "öffentlich" resp.
 * "angemeldet" (for example with the M-11 rule) is kept. Parameters come
 * from the route schema (`*` = required); a hand-written cell that starts
 * with the generated list (for example with allowed values) is kept.
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

const CCAP_API_DOC_PUBLIC = 'öffentlich';
const CCAP_API_DOC_AUTH   = 'angemeldet (Cookie + `X-WP-Nonce`)';
const CCAP_API_DOC_HEAD   = '| Methode | Pfad | Zugriff | Schema-Parameter (* Pflicht) |';

/**
 * Table lines for the snapshot, keeping hand-written access additions.
 *
 * @param list<array{route: string, methods: list<string>, args: array<string, array{required?: bool}>|list<mixed>, public: bool}> $routes   Snapshot.
 * @param array<string, array{0: string, 1: string}>                                                                                $existing Access and parameter cells per "METHOD path".
 * @return list<string>
 */
function ccap_api_doc_rows( array $routes, array $existing ): array {
	$rows = array();
	foreach ( $routes as $route ) {
		$path = (string) preg_replace( '#^/course-captain/v1#', '', (string) $route['route'] );
		$base = $route['public'] ? CCAP_API_DOC_PUBLIC : CCAP_API_DOC_AUTH;
		$args = array();
		foreach ( (array) $route['args'] as $name => $spec ) {
			$args[] = '`' . $name . '`' . ( ! empty( $spec['required'] ) ? '*' : '' );
		}
		$params = array() === $args ? '–' : implode( ', ', $args );
		$prefix = $route['public'] ? CCAP_API_DOC_PUBLIC : 'angemeldet';
		foreach ( $route['methods'] as $method ) {
			$key    = $method . ' ' . $path;
			$access = isset( $existing[ $key ] ) && str_starts_with( $existing[ $key ][0], $prefix ) ? $existing[ $key ][0] : $base;
			$cell   = isset( $existing[ $key ] ) && str_starts_with( $existing[ $key ][1], $params ) ? $existing[ $key ][1] : $params;
			$rows[] = '| `' . $method . '` | `' . $path . '` | ' . $access . ' | ' . $cell . ' |';
		}
	}
	return $rows;
}

$root     = dirname( __DIR__, 2 );
$doc_path = $root . '/docs/API.md';
$routes   = json_decode( (string) file_get_contents( $root . '/docs/api/routes.v1.json' ), true );
$doc      = (string) file_get_contents( $doc_path );
$lines    = explode( "\n", $doc );
$start    = array_search( CCAP_API_DOC_HEAD, $lines, true );
if ( ! is_array( $routes ) || false === $start ) {
	fwrite( STDERR, "docs/API.md has no route table or the snapshot is unreadable.\n" );
	exit( 2 );
}
$end      = $start + 2;
$existing = array();
while ( isset( $lines[ $end ] ) && str_starts_with( $lines[ $end ], '| `' ) ) {
	$cells = explode( ' | ', trim( $lines[ $end ], '| ' ) );
	if ( 4 === count( $cells ) ) {
		$existing[ trim( $cells[0], '`' ) . ' ' . trim( $cells[1], '`' ) ] = array( $cells[2], $cells[3] );
	}
	++$end;
}
$rows = ccap_api_doc_rows( $routes, $existing );
$mode = $argv[1] ?? '';
if ( '--write' === $mode || '--check' === $mode ) {
	$fresh = implode( "\n", array_merge( array_slice( $lines, 0, $start + 2 ), $rows, array_slice( $lines, $end ) ) );
	if ( '--check' === $mode ) {
		if ( $fresh !== $doc ) {
			fwrite( STDERR, "The route table in docs/API.md is out of date with docs/api/routes.v1.json. Run: php8.5 tools/docs/api-routes-doc.php --write\n" );
			exit( 1 );
		}
		exit( 0 );
	}
	file_put_contents( $doc_path, $fresh );
	echo "written docs/API.md\n";
	exit( 0 );
}
echo implode( "\n", array_merge( array( CCAP_API_DOC_HEAD, '|---|---|---|---|' ), $rows ) ) . "\n";
