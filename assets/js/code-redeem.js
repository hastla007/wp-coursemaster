/**
 * "Redeem code" (R3-13, E-600): progressive enhancement of the server-rendered
 * form of the learning area.
 *
 * - Without this script the form posts to the learning area (nonce, PRG).
 * - With it, a submit calls `POST /me/codes/redeem` (R-52) with the cookie,
 *   the REST nonce and the form's `Idempotency-Key`, and writes the result
 *   into the live region `#ccap-redeem-result` (texts come from the page,
 *   error texts from the error envelope in the learner's language).
 * - While a request runs the button is marked busy and further submits are
 *   ignored (no second request). After a redeemed code the key is replaced,
 *   so the next code is a new request; a rejected or pending answer keeps
 *   the key (the route released it, a retry is the same request).
 * - A network error, an expired REST nonce or a missing route falls back to
 *   the plain form post, so the learner never ends up without a result.
 * - A rejected code marks the field `aria-invalid` and links the error text
 *   through `aria-describedby` before the field gets the focus; the next
 *   attempt resets both. The result region is the only live region (no
 *   `role="alert"` inside it, PB-RV3-22).
 */
( function () {
	'use strict';
	var form = document.querySelector( 'form.ccap-redeem-form[data-ccap-rest]' );
	if ( ! form || 'function' !== typeof window.fetch || ! window.JSON ) {
		return;
	}
	var live = document.getElementById( 'ccap-redeem-result' );
	var button = form.querySelector( 'button[type=submit]' );
	var field = form.elements.ccap_code;
	var busy = false;
	var fallback = false;
	var ERROR_ID = 'ccap-redeem-error';

	function msg( key ) {
		return form.getAttribute( 'data-ccap-msg-' + key ) || '';
	}

	function uuid() {
		if ( window.crypto && 'function' === typeof window.crypto.randomUUID ) {
			return window.crypto.randomUUID();
		}
		var b = new Uint8Array( 16 );
		window.crypto.getRandomValues( b );
		b[ 6 ] = ( b[ 6 ] & 15 ) | 64;
		b[ 8 ] = ( b[ 8 ] & 63 ) | 128;
		var h = Array.prototype.map.call( b, function ( x ) {
			return ( x + 256 ).toString( 16 ).slice( 1 );
		} ).join( '' );
		return h.slice( 0, 8 ) + '-' + h.slice( 8, 12 ) + '-' + h.slice( 12, 16 ) + '-' + h.slice( 16, 20 ) + '-' + h.slice( 20 );
	}

	var hint = field.getAttribute( 'aria-describedby' ) || '';
	hint = hint.replace( ERROR_ID, '' ).trim();

	function invalid( on ) {
		if ( on ) {
			field.setAttribute( 'aria-invalid', 'true' );
			field.setAttribute( 'aria-describedby', ( ERROR_ID + ' ' + hint ).trim() );
			return;
		}
		field.removeAttribute( 'aria-invalid' );
		if ( hint ) {
			field.setAttribute( 'aria-describedby', hint );
		} else {
			field.removeAttribute( 'aria-describedby' );
		}
	}

	function show( cls, text, courseUid, error ) {
		live.textContent = '';
		var p = document.createElement( 'p' );
		p.className = cls;
		if ( error ) {
			p.id = ERROR_ID;
		}
		p.textContent = text;
		live.appendChild( p );
		if ( courseUid && /^[0-9a-f-]{36}$/.test( courseUid ) ) {
			var a = document.createElement( 'a' );
			a.className = 'ccap-button';
			a.href = form.getAttribute( 'data-ccap-course-url' ).replace( '__CCAP_COURSE__', courseUid );
			a.textContent = msg( 'link' );
			var wrap = document.createElement( 'p' );
			wrap.appendChild( a );
			live.appendChild( wrap );
		}
	}

	function done() {
		busy = false;
		button.removeAttribute( 'aria-disabled' );
		form.removeAttribute( 'aria-busy' );
	}

	function plainPost() {
		fallback = true;
		done();
		form.submit();
	}

	form.addEventListener( 'submit', function ( event ) {
		if ( fallback ) {
			return;
		}
		event.preventDefault();
		if ( busy ) {
			return;
		}
		var code = field.value.trim();
		if ( '' === code ) {
			field.focus();
			return;
		}
		busy = true;
		invalid( false );
		// aria-disabled instead of disabled: the button keeps the focus (A11Y-003).
		button.setAttribute( 'aria-disabled', 'true' );
		form.setAttribute( 'aria-busy', 'true' );
		show( 'ccap-status', msg( 'busy' ), '', false );
		var body = { code: code };
		if ( form.elements.course_uid && form.elements.course_uid.value ) {
			body.course_uid = form.elements.course_uid.value;
		}
		var url = form.getAttribute( 'data-ccap-rest' );
		url += ( url.indexOf( '?' ) === -1 ? '?' : '&' ) + '_locale=user';
		window.fetch( url, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': form.getAttribute( 'data-ccap-nonce' ),
				'Idempotency-Key': form.elements.ccap_key.value,
			},
			body: JSON.stringify( body ),
		} ).then( function ( response ) {
			return response.json().catch( function () {
				return null;
			} ).then( function ( data ) {
				return { ok: response.ok, status: response.status, data: data || {} };
			} );
		} ).then( function ( res ) {
			var code_ = String( res.data.code || '' );
			if ( ! res.ok && ( 403 === res.status && /nonce|cookie/.test( code_ ) || 404 === res.status && 'rest_no_route' === code_ ) ) {
				plainPost();
				return;
			}
			done();
			if ( res.ok ) {
				if ( 'pending' === res.data.status ) {
					show( 'ccap-warning', msg( 'pending' ), res.data.course_uid, false );
					return;
				}
				show( 'ccap-status', msg( 'duplicate' === res.data.code ? 'duplicate' : 'redeemed' ), res.data.course_uid, false );
				form.elements.ccap_key.value = uuid();
				field.value = '';
				return;
			}
			var text = 'ccap_request_in_progress' === code_ ? msg( 'progress' ) : String( res.data.message || msg( 'error' ) );
			show( 'ccap-error', text, '', true );
			invalid( true );
			field.focus();
		} ).catch( plainPost );
	} );
}() );
