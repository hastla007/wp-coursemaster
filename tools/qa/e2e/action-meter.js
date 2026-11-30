// R2-07: counts what a person would have to do for the steps of a Playwright script (author
// productivity, `author-productivity.sh`). Attach it to a page with `attach( page )`; every
// action of the script on that page (and on the locators of any page) is counted:
//
//   - activations (≙ clicks): pointer clicks, check/uncheck, tap, two per selectOption (open +
//     choose), one per fill (focus the field); Enter/Space on a button, link, summary,
//     checkbox or radio (keyboard activation);
//   - keys: every key press (a chord counts once), every typed character; fill() counts its
//     text as typed; Tab/Shift+Tab are also counted in `tabs`;
//   - pointer: actions that need a pointer or a script (click, fill, check, selectOption,
//     focus, …); 0 for a keyboard-only flow;
//   - direct: goto() (an address typed or a bookmark; counted once per call);
//   - loads: full page loads (`load` events of the main frame).
//
// Preloaded with `node -r ./action-meter.js script.js` and CCAP_E2E_METER_OUT=<file>, it counts
// every page of the script and writes the totals as JSON at exit (R1 baseline of
// `flow-author.js`, which is not changed for this).
const fs = require( 'fs' );

let active = null;
const KEYBOARD_ACTIVATION = /^(Enter|Space| )$/;

function counter() {
	return { activations: 0, keys: 0, tabs: 0, typed: 0, pointer: 0, direct: 0, loads: 0, paused: 0 };
}

const totals = counter();
let current = totals;
let paused = 0;
let depth = 0;

function add( key, n ) {
	if ( paused > 0 ) {
		return;
	}
	current[ key ] += n;
	if ( current !== totals ) {
		totals[ key ] += n;
	}
}

// Element under the keyboard focus (also inside the block editor's canvas iframe) is one that a
// key press activates.
async function focusActivates( page ) {
	return page.evaluate( () => {
		let el = document.activeElement;
		while ( el && 'IFRAME' === el.tagName && el.contentDocument ) {
			el = el.contentDocument.activeElement;
		}
		if ( ! el ) {
			return false;
		}
		const tag = el.tagName;
		const type = ( el.getAttribute( 'type' ) || '' ).toLowerCase();
		return 'BUTTON' === tag || ( 'A' === tag && el.hasAttribute( 'href' ) ) || 'SUMMARY' === tag || ( 'INPUT' === tag && [ 'checkbox', 'radio', 'submit', 'button' ].includes( type ) ) || 'button' === el.getAttribute( 'role' );
	} ).catch( () => false );
}

function wrap( obj, name, fn ) {
	const original = obj[ name ];
	if ( 'function' !== typeof original || original.ccapMeter ) {
		return;
	}
	// Calls made by Playwright inside a counted call (e.g. a method built on another) are not counted again.
	const wrapped = async function ( ...args ) {
		if ( 0 === depth ) {
			await fn.call( this, args );
		}
		depth++;
		try {
			return await original.apply( this, args );
		} finally {
			depth--;
		}
	};
	wrapped.ccapMeter = true;
	obj[ name ] = wrapped;
}

function textLength( v ) {
	return 'string' === typeof v ? [ ...v ].length : 0;
}

function patchLocator( proto ) {
	wrap( proto, 'click', () => add( 'activations', 1 ) || add( 'pointer', 1 ) );
	wrap( proto, 'dblclick', () => add( 'activations', 2 ) || add( 'pointer', 2 ) );
	wrap( proto, 'tap', () => add( 'activations', 1 ) || add( 'pointer', 1 ) );
	wrap( proto, 'check', () => add( 'activations', 1 ) || add( 'pointer', 1 ) );
	wrap( proto, 'uncheck', () => add( 'activations', 1 ) || add( 'pointer', 1 ) );
	wrap( proto, 'selectOption', () => add( 'activations', 2 ) || add( 'pointer', 2 ) );
	wrap( proto, 'focus', () => add( 'pointer', 1 ) );
	wrap( proto, 'fill', ( args ) => {
		add( 'activations', 1 );
		add( 'pointer', 1 );
		add( 'keys', textLength( args[ 0 ] ) );
		add( 'typed', textLength( args[ 0 ] ) );
	} );
	wrap( proto, 'press', ( args ) => {
		add( 'keys', 1 );
		if ( /^(Shift\+)?Tab$/.test( args[ 0 ] ) ) {
			add( 'tabs', 1 );
		}
		if ( KEYBOARD_ACTIVATION.test( args[ 0 ] ) ) {
			add( 'activations', 1 );
		}
		add( 'pointer', 1 ); // Pressing a key on a locator focuses it first.
	} );
	for ( const m of [ 'type', 'pressSequentially' ] ) {
		wrap( proto, m, ( args ) => {
			add( 'keys', textLength( args[ 0 ] ) );
			add( 'typed', textLength( args[ 0 ] ) );
			add( 'pointer', 1 );
		} );
	}
}

function attach( page ) {
	if ( page.ccapMeter ) {
		return page;
	}
	page.ccapMeter = true;
	patchLocator( Object.getPrototypeOf( page.locator( 'body' ) ) );
	const kb = page.keyboard;
	wrap( kb, 'press', async ( args ) => {
		add( 'keys', 1 );
		if ( /^(Shift\+)?Tab$/.test( args[ 0 ] ) ) {
			add( 'tabs', 1 );
		}
		if ( KEYBOARD_ACTIVATION.test( args[ 0 ] ) && ( await focusActivates( page ) ) ) {
			add( 'activations', 1 );
		}
	} );
	wrap( kb, 'type', ( args ) => add( 'keys', textLength( args[ 0 ] ) ) || add( 'typed', textLength( args[ 0 ] ) ) );
	wrap( kb, 'insertText', ( args ) => add( 'keys', textLength( args[ 0 ] ) ) || add( 'typed', textLength( args[ 0 ] ) ) );
	wrap( page, 'goto', () => add( 'direct', 1 ) );
	wrap( page, 'click', () => add( 'activations', 1 ) || add( 'pointer', 1 ) );
	wrap( page, 'check', () => add( 'activations', 1 ) || add( 'pointer', 1 ) );
	wrap( page, 'selectOption', () => add( 'activations', 2 ) || add( 'pointer', 2 ) );
	wrap( page, 'focus', () => add( 'pointer', 1 ) );
	wrap( page, 'fill', ( args ) => {
		add( 'activations', 1 );
		add( 'pointer', 1 );
		add( 'keys', textLength( args[ 1 ] ) );
		add( 'typed', textLength( args[ 1 ] ) );
	} );
	page.on( 'load', () => add( 'loads', 1 ) );
	return page;
}

// Count into a new counter (one per flow); returns it. Totals keep running.
function begin() {
	current = counter();
	return current;
}

// Run fn without counting (checks, screenshots, waiting on the server).
async function quiet( fn ) {
	paused++;
	try {
		return await fn();
	} finally {
		paused--;
	}
}

function snapshot() {
	return Object.assign( {}, current );
}

module.exports = { attach, begin, quiet, snapshot, totals };

// Preload mode (R1 baseline): count every page of the script.
if ( process.env.CCAP_E2E_METER_OUT && require.main !== module && ! active ) {
	active = true;
	const playwright = require( 'playwright' );
	for ( const engine of [ 'chromium', 'firefox', 'webkit' ] ) {
		const type = playwright[ engine ];
		const launch = type.launch.bind( type );
		type.launch = async ( ...args ) => {
			const browser = await launch( ...args );
			const newContext = browser.newContext.bind( browser );
			browser.newContext = async ( ...a ) => {
				const context = await newContext( ...a );
				context.on( 'page', attach );
				return context;
			};
			const newPage = browser.newPage.bind( browser );
			browser.newPage = async ( ...a ) => attach( await newPage( ...a ) );
			return browser;
		};
	}
	process.on( 'exit', () => {
		fs.writeFileSync( process.env.CCAP_E2E_METER_OUT, JSON.stringify( totals ) );
	} );
}
