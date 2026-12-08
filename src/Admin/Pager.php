<?php
/**
 * Accessible page navigation of the admin lists (PB-RV3-01/02/04/05).
 *
 * @package CourseCaptain
 */

declare(strict_types=1);

namespace CourseCaptain\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Lists of the admin screens page in SQL (`LIMIT`/`OFFSET`, `COUNT(*)`)
 * and show this navigation below the table: a status line with the
 * shown range and the total ("no silent truncation"), previous/next
 * links with words, the first, the last and the nearby page numbers
 * with an accessible name each and `aria-current="page"` on the current
 * page. A page number beyond the last page shows the last page.
 */
final class Pager {

	/**
	 * Requested page (1-based) from a request value.
	 *
	 * @param mixed $raw Request value (`paged`).
	 * @return int
	 */
	public static function requested( $raw ): int {
		return max( 1, is_scalar( $raw ) ? absint( $raw ) : 1 );
	}

	/**
	 * Number of pages (at least 1).
	 *
	 * @param int $total Total rows.
	 * @param int $per   Rows per page.
	 * @return int
	 */
	public static function pages( int $total, int $per ): int {
		return max( 1, (int) ceil( max( 0, $total ) / max( 1, $per ) ) );
	}

	/**
	 * Page clamped to the existing pages (a page beyond the end shows the last page).
	 *
	 * @param int $page  Requested page.
	 * @param int $total Total rows.
	 * @param int $per   Rows per page.
	 * @return int
	 */
	public static function clamp( int $page, int $total, int $per ): int {
		return min( max( 1, $page ), self::pages( $total, $per ) );
	}

	/**
	 * SQL offset of a page.
	 *
	 * @param int $page Page (1-based, clamped).
	 * @param int $per  Rows per page.
	 * @return int
	 */
	public static function offset( int $page, int $per ): int {
		return ( max( 1, $page ) - 1 ) * max( 1, $per );
	}

	/**
	 * Navigation below a list; empty when everything fits on one page.
	 *
	 * @param string               $label Accessible name of the navigation (e.g. "Question pages").
	 * @param int                  $page  Current page (clamped).
	 * @param int                  $total Total rows.
	 * @param int                  $per   Rows per page.
	 * @param array<string, mixed> $args  Query arguments of the list (filters, `page` slug); `paged` is added.
	 * @return string
	 */
	public static function nav( string $label, int $page, int $total, int $per, array $args ): string {
		$pages = self::pages( $total, $per );
		if ( $pages <= 1 ) {
			return '';
		}
		$page  = self::clamp( $page, $total, $per );
		$first = self::offset( $page, $per ) + 1;
		$last  = min( $total, $page * $per );
		$url   = static fn( int $p ): string => esc_url( add_query_arg( array( 'paged' => $p ) + $args, admin_url( 'admin.php' ) ) );
		/* translators: 1: page, 2: pages */
		$status = sprintf( __( 'Page %1$d of %2$d', 'course-captain' ), $page, $pages ) . ' · ' . sprintf( /* translators: 1: first shown entry, 2: last shown entry, 3: number of entries */ __( 'Entries %1$d to %2$d of %3$d', 'course-captain' ), $first, $last, $total );
		$html   = '<nav class="ccap-pager" aria-label="' . esc_attr( $label ) . '"><p><span class="ccap-pager-status">' . esc_html( $status ) . '</span></p><ul class="ccap-pager-links" style="list-style:none;margin:0;padding:0;display:flex;flex-wrap:wrap;gap:.5em">';
		if ( $page > 1 ) {
			$html .= '<li><a class="button" rel="prev" href="' . $url( $page - 1 ) . '">' . esc_html__( 'Previous page', 'course-captain' ) . '</a></li>';
		}
		$shown = array_unique( array_filter( array( 1, $page - 2, $page - 1, $page, $page + 1, $page + 2, $pages ), static fn( int $p ): bool => $p >= 1 && $p <= $pages ) );
		sort( $shown );
		$prev = 0;
		foreach ( $shown as $p ) {
			if ( $p > $prev + 1 ) {
				$html .= '<li aria-hidden="true">…</li>';
			}
			/* translators: %d: page number */
			$name  = sprintf( __( 'Page %d', 'course-captain' ), $p );
			$html .= $p === $page
				? '<li><a class="button button-primary" aria-current="page" aria-label="' . esc_attr( $name ) . '" href="' . $url( $p ) . '">' . (int) $p . '</a></li>'
				: '<li><a class="button" aria-label="' . esc_attr( $name ) . '" href="' . $url( $p ) . '">' . (int) $p . '</a></li>';
			$prev  = $p;
		}
		if ( $page < $pages ) {
			$html .= '<li><a class="button" rel="next" href="' . $url( $page + 1 ) . '">' . esc_html__( 'Next page', 'course-captain' ) . '</a></li>';
		}
		return $html . '</ul></nav>';
	}
}
