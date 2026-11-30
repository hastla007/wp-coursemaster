// R3-13: keyboard walkthrough and accessibility checks of the "Redeem code" screen on a live
// site (started by redeem-a11y.sh) in the browser of CCAP_E2E_BROWSER (default chromium), with
// the neutral E2E code redeemer (mu-e2e-code-redeemer.php) as the connected plugin.
//
//   1. My learning → header link "Redeem code" by keyboard only (skip link, Tab, Enter).
//   2. Screen checks: DOM checks, field checks (label, hint), keyboard walk (visible focus, DOM
//      order), axe-core (AXE_PATH), no horizontal scrolling at 320/390 px.
//   3. With JavaScript (progressive enhancement, REST R-52): an invalid code → alert in the live
//      region, focus back on the field, no navigation; a pending code → warning; a valid code →
//      success and course link, the link opens the course room with "Access active".
//   4. Double submit with JavaScript: Enter and a click in quick succession → exactly one
//      request to R-52, one success message.
//   5. Without JavaScript: the same form posts (PRG) – the result is focused (`#ccap-redeem-result`),
//      a code redeemed before answers "already redeemed"; checks run on the result page too.
//   6. The course room of a course without access links to the screen for that course.
// redeem-a11y.sh then runs the outbox/mail queue and checks exactly one mail per unlocked course.
//
// Env: CCAP_E2E_URL, CCAP_E2E_PASS, CCAP_E2E_SETUP, CCAP_E2E_COURSE_B_UID, CCAP_E2E_OUT
// (redeem-a11y.json), AXE_PATH.
const { launch, where, shot, submitLogin } = require( './lib' );
const fs = require( 'fs' );
const path = require( 'path' );
const { AXE, domChecks, fieldChecks, focusWalk, overflow, runAxe } = require( './a11y-checks' );

const BASE = process.env.CCAP_E2E_URL;
const OUT = process.env.CCAP_E2E_OUT || '';
const SETUP = JSON.parse( process.env.CCAP_E2E_SETUP || '{}' );
const COURSE_B = process.env.CCAP_E2E_COURSE_B_UID || '';
const area = ( p ) => BASE + '/?course_captain_app=' + encodeURIComponent( p || '' );
const report = [];

function record( entry ) {
	report.push( entry );
	console.log( ( entry.problems.length ? 'FAIL ' : 'ok   ' ) + entry.page + ( entry.problems.length ? ': ' + entry.problems.join( '; ' ) : '' ) );
}

async function login( page, user ) {
	await page.goto( BASE + '/wp-login.php' );
	await page.fill( '#user_login', user );
	await page.fill( '#user_pass', process.env.CCAP_E2E_PASS );
	await submitLogin( page );
	if ( page.url().includes( 'wp-login.php' ) ) {
		throw new Error( 'login failed: ' + user );
	}
}

// Full a11y check of the loaded page. A page without JavaScript is checked as a static copy:
// axe-core and the focus walk need script execution (same HTML in a script-enabled page with
// every network request blocked, so nothing of the page's own scripts runs).
async function check( original, label ) {
	await shot( original, label );
	let page = original;
	if ( original.context()._ccapNoJs ) {
		await staticPage.setContent( await original.content(), { waitUntil: 'domcontentloaded' } );
		page = staticPage;
		label += ' (static copy)';
	}
	const problems = await page.evaluate( domChecks, null );
	const fields = await page.evaluate( fieldChecks, '#ccap-main' );
	problems.push( ...fields.problems );
	const walk = await focusWalk( page, '#ccap-main', 40 );
	problems.push( ...walk.problems );
	const mobile = {};
	for ( const width of [ 320, 390 ] ) {
		await page.setViewportSize( { width, height: 800 } );
		mobile[ width ] = await overflow( page );
		if ( mobile[ width ] > 0 ) {
			problems.push( 'horizontal scrolling at ' + width + ' px: ' + mobile[ width ] + ' px' );
		}
	}
	await page.setViewportSize( { width: 1280, height: 900 } );
	problems.push( ...( await axe( page ) ) );
	return { page: label, problems, stops: walk.stops, fields: fields.stats, mobile };
}

let staticPage = null;
async function axe( page ) {
	if ( ! page.context()._ccapNoJs ) {
		return runAxe( page, null );
	}
	const html = await page.content();
	await staticPage.setContent( html, { waitUntil: 'domcontentloaded' } );
	return ( await runAxe( staticPage, null ) ).map( ( v ) => 'static copy: ' + v );
}

async function result( page ) {
	return page.evaluate( () => {
		const r = document.getElementById( 'ccap-redeem-result' );
		return { text: r.textContent.trim(), alert: !! r.querySelector( '[role=alert]' ), link: ( r.querySelector( 'a' ) || {} ).href || '' };
	} );
}

( async () => {
	const browser = await launch();
	try {
		// --- With JavaScript -------------------------------------------------------------------
		const ctx = await browser.newContext( { viewport: { width: 1280, height: 900 } } );
		const page = await ctx.newPage();
		page.setDefaultTimeout( 20000 );
		const errors = [];
		const posts = [];
		page.on( 'request', ( r ) => {
			if ( 'POST' === r.method() && /codes%2Fredeem|codes\/redeem/.test( r.url() ) ) {
				posts.push( r.headers()[ 'idempotency-key' ] || '' );
			}
		} );
		await login( page, 'cc_e2e_ina' );
		// Script errors of the learning area only: after the login a subscriber lands on core's
		// profile screen, whose own scripts are not part of this check.
		page.on( 'pageerror', ( e ) => {
			if ( ! page.url().includes( '/wp-admin/' ) && ! String( e.stack || '' ).includes( '/wp-admin/' ) ) {
				errors.push( String( e.stack || e ).slice( 0, 400 ) );
			}
		} );

		// 1. Keyboard only from "My learning" to the screen.
		{
			const problems = [];
			await page.goto( area( '' ) );
			// WordPress' toolbar (shown to logged-in people) brings its own skip link first.
			let first = '';
			for ( let i = 0; i < 3 && 'ccap-skip' !== first; i++ ) {
				await page.keyboard.press( 'Tab' );
				first = await page.evaluate( () => document.activeElement.className );
			}
			if ( 'ccap-skip' !== first ) {
				problems.push( 'skip link of the learning area is not among the first stops (' + first + ')' );
			}
			let found = false;
			for ( let i = 0; i < 15 && ! found; i++ ) {
				await page.keyboard.press( 'Tab' );
				found = await page.evaluate( () => 'ccap-redeem-link' === document.activeElement.className );
			}
			if ( ! found ) {
				problems.push( 'header link "Redeem code" not reachable by Tab' );
			} else {
				await Promise.all( [ page.waitForNavigation(), page.keyboard.press( 'Enter' ) ] );
			}
			if ( ! page.url().includes( 'code-einloesen' ) ) {
				problems.push( 'Enter on the header link did not open the screen: ' + page.url() );
			}
			record( { page: 'keyboard: My learning → Redeem code', problems } );
		}

		// 2. Screen checks.
		record( await check( page, 'redeem screen (JS)' ) );

		// 3. JS: invalid, pending, valid.
		{
			const problems = [];
			const url = page.url();
			await page.focus( '#ccap-code' );
			await page.keyboard.type( 'WRONG-0000' );
			await page.keyboard.press( 'Enter' );
			await page.waitForFunction( () => /\S/.test( document.getElementById( 'ccap-redeem-result' ).textContent ) && 'true' !== document.querySelector( '.ccap-redeem-form' ).getAttribute( 'aria-busy' ) );
			let r = await result( page );
			if ( ! r.alert || ! /cannot be redeemed/.test( r.text ) ) {
				problems.push( 'invalid code: no alert with the error text (' + r.text + ')' );
			}
			if ( page.url() !== url ) {
				problems.push( 'invalid code navigated away' );
			}
			if ( 'ccap-code' !== await page.evaluate( () => document.activeElement.id ) ) {
				problems.push( 'focus not back on the code field after an error' );
			}
			await page.fill( '#ccap-code', 'E2E-PEND-0001' );
			await page.keyboard.press( 'Enter' );
			await page.waitForFunction( () => /confirmed/.test( document.getElementById( 'ccap-redeem-result' ).textContent ) );
			r = await result( page );
			if ( r.alert ) {
				problems.push( 'pending answer shown as an alert' );
			}
			await page.fill( '#ccap-code', 'E2E-GRANT-0001' );
			await page.keyboard.press( 'Enter' );
			await page.waitForFunction( () => !! document.querySelector( '#ccap-redeem-result a' ) );
			r = await result( page );
			if ( ! /has been redeemed/.test( r.text ) || ! r.link.includes( SETUP.course_a_uid ) ) {
				problems.push( 'valid code: no success text or course link (' + r.text + ' ' + r.link + ')' );
			}
			if ( '' !== await page.inputValue( '#ccap-code' ) ) {
				problems.push( 'code field not cleared after success' );
			}
			if ( 3 !== posts.length || posts[ 1 ] !== posts[ 2 ] || posts[ 0 ] !== posts[ 1 ] ) {
				problems.push( 'expected three requests with the same key before the first success, got ' + JSON.stringify( posts ) );
			}
			await shot( page, 'redeem success (JS)' );
			problems.push( ...( await axe( page ) ).map( ( v ) => 'after success: ' + v ) );
			await page.focus( '#ccap-redeem-result a' );
			await Promise.all( [ page.waitForNavigation(), page.keyboard.press( 'Enter' ) ] );
			const state = await page.evaluate( () => ( document.querySelector( '.ccap-state' ) || {} ).textContent || '' );
			if ( ! /Access active/.test( state ) ) {
				problems.push( 'course room after redemption: ' + state );
			}
			record( { page: 'JS: invalid → pending → redeemed → course room', problems } );
		}

		// 4. JS double submit.
		{
			const problems = [];
			await page.goto( area( 'code-einloesen' ) );
			const before = posts.length;
			await page.fill( '#ccap-code', 'E2E-GRANT-0002' );
			await page.keyboard.press( 'Enter' );
			// The button is aria-disabled while the request runs (it keeps the focus); force the click like an impatient person.
			await page.click( '.ccap-redeem-form button[type=submit]', { force: true } );
			await page.keyboard.press( 'Enter' );
			await page.waitForFunction( () => !! document.querySelector( '#ccap-redeem-result a' ) );
			if ( 1 !== posts.length - before ) {
				problems.push( 'double submit sent ' + ( posts.length - before ) + ' requests' );
			}
			const r = await result( page );
			if ( ! /has been redeemed/.test( r.text ) ) {
				problems.push( 'double submit: ' + r.text );
			}
			record( { page: 'JS: double submit → one request', problems } );
		}
		if ( errors.length ) {
			record( { page: 'JS errors', problems: errors } );
		}
		await ctx.close();

		// --- Without JavaScript ----------------------------------------------------------------
		const nctx = await browser.newContext( { viewport: { width: 1280, height: 900 }, javaScriptEnabled: false } );
		nctx._ccapNoJs = true;
		const sctx = await browser.newContext( { viewport: { width: 1280, height: 900 } } );
		staticPage = await sctx.newPage();
		await staticPage.route( '**/*', ( route ) => route.abort() );
		const np = await nctx.newPage();
		np.setDefaultTimeout( 20000 );
		await login( np, 'cc_e2e_ina' );
		{
			const problems = [];
			await np.goto( area( 'code-einloesen' ) );
			await np.fill( '#ccap-code', 'WRONG-0001' );
			await Promise.all( [ np.waitForNavigation(), np.press( '#ccap-code', 'Enter' ) ] );
			if ( ! np.url().includes( 'ccap_status=done' ) || ! np.url().endsWith( '#ccap-redeem-result' ) ) {
				problems.push( 'no PRG redirect to the result: ' + np.url() );
			}
			let r = await result( np );
			if ( ! r.alert || ! /cannot be redeemed/.test( r.text ) ) {
				problems.push( 'no-JS invalid code: ' + r.text );
			}
			// The browser focuses the fragment target while it finishes the navigation; allow it a moment.
			let focused = '';
			for ( let i = 0; i < 20 && 'ccap-redeem-result' !== focused; i++ ) {
				focused = await np.evaluate( () => document.activeElement.id );
				if ( 'ccap-redeem-result' !== focused ) {
					await np.waitForTimeout( 100 );
				}
			}
			if ( 'ccap-redeem-result' !== focused ) {
				problems.push( 'result not focused after the post' );
			}
			const again = await check( np, 'redeem screen with error (no JS)' );
			problems.push( ...again.problems );
			await np.fill( '#ccap-code', ' e2e-grant-0001 ' );
			await Promise.all( [ np.waitForNavigation(), np.click( '.ccap-redeem-form button[type=submit]' ) ] );
			r = await result( np );
			if ( ! /already redeemed/.test( r.text ) || ! r.link.includes( SETUP.course_a_uid ) ) {
				problems.push( 'no-JS repeated code: ' + r.text );
			}
			const unlocked = await np.evaluate( () => ( document.querySelector( '.ccap-redeemed' ) || {} ).textContent || '' );
			if ( ! /Access active/.test( unlocked ) ) {
				problems.push( 'unlocked courses list: ' + unlocked );
			}
			await shot( np, 'redeem duplicate (no JS)' );
			problems.push( ...( await axe( np ) ).map( ( v ) => 'duplicate page: ' + v ) );
			record( { page: 'no JS: error and repeated code (PRG)', problems } );
		}
		await nctx.close();
		await sctx.close();

		// 6. Course room hint for a course without access (Mia has C-A only; C-B has no grant for her).
		const mctx = await browser.newContext( { viewport: { width: 1280, height: 900 } } );
		const mp = await mctx.newPage();
		await login( mp, 'cc_e2e_mia' );
		{
			const problems = [];
			await mp.goto( area( 'kurs/' + COURSE_B ) );
			const hint = await mp.evaluate( () => ( document.querySelector( '.ccap-code-hint a' ) || {} ).href || '' );
			if ( ! hint.includes( 'code-einloesen' ) || ! hint.includes( COURSE_B ) ) {
				problems.push( 'course room without access has no code link for the course: ' + hint );
			}
			await mp.goto( hint );
			const target = await mp.evaluate( () => ( document.querySelector( '.ccap-redeem-target' ) || {} ).textContent || '' );
			if ( '' === target ) {
				problems.push( 'screen opened for a course does not name the course' );
			}
			record( { page: 'course room → screen for that course', problems } );
		}
		await mctx.close();
	} catch ( e ) {
		record( { page: 'run', problems: [ 'error: ' + e.message ] } );
	} finally {
		await browser.close();
	}
	const failed = report.filter( ( r ) => r.problems.length );
	console.log( 'redeem a11y [' + where() + '] (' + ( AXE ? 'axe-core ' + AXE.replace( /.*\//, '' ) + ' + DOM checks' : 'DOM checks, axe-core not available' ) + '): ' + ( report.length - failed.length ) + '/' + report.length + ' checks ok' );
	if ( OUT ) {
		fs.writeFileSync( path.join( OUT, 'redeem-a11y.json' ), JSON.stringify( { axe: !! AXE, report }, null, 1 ) );
	}
	process.exitCode = failed.length ? 1 : 0;
} )();
