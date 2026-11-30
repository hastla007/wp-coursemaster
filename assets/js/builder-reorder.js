/**
 * Course Captain: keyboard reordering of the builder lists (R2-04, WCAG 2.5.7).
 *
 * Lists marked with `data-ccap-reorder` hold rows (`data-ccap-row`, title in
 * `data-ccap-title`) with a number field `data-ccap-pos`. Without JavaScript
 * the number fields set the order. With it, every row shows "Move up" and
 * "Move down" buttons: the row moves, the number fields are renumbered in
 * steps of `data-ccap-step` (default 10), focus stays on the pressed button
 * and the new position is announced in the list's polite live region
 * (`data-ccap-reorder-status`). Nothing is saved until the panel is saved.
 * Event delegation, so panels replaced after a background save keep working.
 */
( function ( doc, texts ) {
	'use strict';
	if ( ! doc || ! doc.documentElement || ! texts ) {
		return;
	}
	doc.documentElement.classList.add( 'ccap-reorder-js' );

	function format( text, values ) {
		var i = 0;
		return String( text ).replace( /%(\d+\$)?[sd]/g, function ( match, pos ) {
			var index = pos ? parseInt( pos, 10 ) - 1 : i++;
			return undefined === values[ index ] ? match : String( values[ index ] );
		} );
	}
	function rowsOf( body ) {
		return Array.prototype.filter.call( body.children, function ( el ) {
			return el.hasAttribute( 'data-ccap-row' );
		} );
	}
	function announce( list, message ) {
		var region = list.querySelector( '[data-ccap-reorder-status]' );
		if ( ! region ) {
			return;
		}
		region.textContent = '';
		window.setTimeout( function () {
			region.textContent = message;
		}, 60 );
	}
	function renumber( list, body ) {
		var step = parseInt( list.getAttribute( 'data-ccap-step' ) || '10', 10 ) || 10;
		rowsOf( body ).forEach( function ( row, i ) {
			var field = row.querySelector( '[data-ccap-pos]' );
			if ( field ) {
				field.value = String( ( i + 1 ) * step );
			}
		} );
	}

	doc.addEventListener( 'click', function ( event ) {
		var button = event.target && event.target.closest ? event.target.closest( '[data-ccap-move]' ) : null;
		if ( ! button ) {
			return;
		}
		var row = button.closest( '[data-ccap-row]' );
		var list = button.closest( '[data-ccap-reorder]' );
		if ( ! row || ! list ) {
			return;
		}
		event.preventDefault();
		var body = row.parentNode;
		var rows = rowsOf( body );
		var index = rows.indexOf( row );
		var up = 'up' === button.getAttribute( 'data-ccap-move' );
		var title = row.getAttribute( 'data-ccap-title' ) || texts.noName;
		if ( ( up && 0 === index ) || ( ! up && index === rows.length - 1 ) ) {
			announce( list, format( up ? texts.first : texts.last, [ title ] ) );
			return;
		}
		if ( up ) {
			body.insertBefore( row, rows[ index - 1 ] );
		} else {
			body.insertBefore( rows[ index + 1 ], row );
		}
		renumber( list, body );
		button.focus();
		announce( list, format( texts.moved, [ title, index + ( up ? 0 : 2 ), rows.length ] ) );
	} );
}( window.document, window.ccapBuilderReorder ) );
