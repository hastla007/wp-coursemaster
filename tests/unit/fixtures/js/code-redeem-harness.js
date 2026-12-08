/**
 * PB-RV3-22: minimal DOM stand-in to run assets/js/code-redeem.js under node.
 * Usage: node code-redeem-harness.js <path to code-redeem.js>
 * Prints a JSON report of the field state after a rejected and a new attempt.
 */
'use strict';
const fs = require( 'fs' );

function el( tag, attrs ) {
	const node = {
		tagName: tag,
		attrs: Object.assign( {}, attrs || {} ),
		children: [],
		listeners: {},
		value: '',
		className: '',
		id: '',
		focused: 0,
		setAttribute( k, v ) { this.attrs[ k ] = String( v ); },
		getAttribute( k ) { return Object.prototype.hasOwnProperty.call( this.attrs, k ) ? this.attrs[ k ] : null; },
		removeAttribute( k ) { delete this.attrs[ k ]; },
		appendChild( c ) { this.children.push( c ); return c; },
		addEventListener( t, f ) { this.listeners[ t ] = f; },
		focus() { this.focused++; },
		submit() { this.posted = true; },
	};
	Object.defineProperty( node, 'textContent', {
		get() { return this._text || ''; },
		set( v ) { this._text = v; if ( '' === v ) { this.children = []; } },
	} );
	return node;
}

const live = el( 'div' );
const button = el( 'button' );
const field = el( 'input', { 'aria-describedby': 'ccap-code-hint' } );
const form = el( 'form', { 'data-ccap-rest': '/r', 'data-ccap-nonce': 'n', 'data-ccap-msg-busy': 'Busy', 'data-ccap-msg-error': 'Error' } );
form.elements = { ccap_code: field, ccap_key: { value: 'k' }, course_uid: { value: '' } };
form.querySelector = () => button;

const responses = [];
global.window = {
	JSON,
	fetch: () => Promise.resolve( responses.shift() ),
	crypto: { randomUUID: () => '00000000-0000-4000-8000-000000000000' },
};
global.document = {
	querySelector: () => form,
	getElementById: () => live,
	createElement: ( t ) => el( t ),
};

eval( fs.readFileSync( process.argv[ 2 ], 'utf8' ) ); // eslint-disable-line no-eval

function reply( ok, status, data ) {
	return { ok, status, json: () => Promise.resolve( data ) };
}
function submit() {
	form.listeners.submit( { preventDefault() {} } );
	return new Promise( ( r ) => setTimeout( r, 10 ) );
}

( async () => {
	const report = {};
	field.value = 'BAD';
	responses.push( reply( false, 400, { code: 'ccap_code_invalid', message: 'Wrong code' } ) );
	await submit();
	const p = live.children[ 0 ];
	report.rejected = {
		invalid: field.getAttribute( 'aria-invalid' ),
		describedby: field.getAttribute( 'aria-describedby' ),
		errorId: p.id,
		errorRole: p.getAttribute( 'role' ),
		focused: field.focused,
	};
	field.value = 'GOOD';
	responses.push( reply( true, 200, { status: 'redeemed' } ) );
	await submit();
	report.next = {
		invalid: field.getAttribute( 'aria-invalid' ),
		describedby: field.getAttribute( 'aria-describedby' ),
	};
	process.stdout.write( JSON.stringify( report ) );
} )();
