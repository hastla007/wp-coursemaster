// FLOW-205 / SEAM-106: learner journey end to end on a live site (started by journey-learner.sh).
// Account `cc_e2e_ina` (no access at the start), the neutral E2E code redeemer as the "shop".
// Spec and expected states: docs/r3/FLOW-205-journeys.md §2.
//
//   J-L01 My learning without any course: empty state, link to "Redeem code".
//   J-L02 a pending code: "will be confirmed" message, still no access (state pending).
//   J-L03 a valid code for Kurs Alpha: success, course room "Access active".
//   J-L04 lesson L-A-01 completed, learning question answered.
//   J-L05 exam ER-A: started, answers saved, one answer while offline (buffered, notice), back
//         online re-sent; the attempt is left and resumed via "Continue exam" (same attempt,
//         answers kept), then submitted: "Passed".
//   J-L06 certificate issued (outbox), listed and opened.
//   J-L07 refund at the shop (`grant.revoke` of the source): the course room no longer shows
//         "Access active", My learning keeps the course out of the active list, the certificate
//         stays verifiable (record of the passed exam, R0-08).
// Every page of the journey: DOM checks (a11y-checks.js) and axe-core when AXE_PATH is set; no
// horizontal scrolling at 390 px on the learner pages of J-L01…J-L03.
//
// Env: CCAP_E2E_URL, CCAP_E2E_PASS, CCAP_E2E_SETUP, CCAP_E2E_CLI, CCAP_E2E_DISPATCH, CCAP_E2E_OUT,
// AXE_PATH.
const { launch, login, api, area, recorder, assert, shot, BASE, OUT } = require( './lib' );
const { AXE, domChecks, overflow, runAxe } = require( './a11y-checks' );
const { execSync } = require( 'child_process' );
const crypto = require( 'crypto' );
const fs = require( 'fs' );
const path = require( 'path' );

const SETUP = JSON.parse( process.env.CCAP_E2E_SETUP || '{}' );
const LEARNER = 'cc_e2e_ina';
const { step, results } = recorder( 'journey-learner' );
const a11y = [];

// Correct option letters of a fixture question key (R0-05 §2.3, as live-smoke.js).
function correctLetters( key, multi ) {
	if ( ! multi ) {
		return [ 'A' ];
	}
	if ( key === 'A2-015' || key === 'A3-009' ) {
		return [ 'A', 'B', 'C', 'D', 'E' ];
	}
	return [ 'A', 'B', 'C' ].slice( 0, 2 + ( parseInt( key.slice( -1 ), 10 ) % 2 ) );
}

function cli( command ) {
	return JSON.parse( execSync( process.env.CCAP_E2E_CLI + ' ' + command ).toString() );
}

// DOM checks + axe of the current page; problems fail the step.
async function checkPage( page, label, opts ) {
	await shot( page, 'journey-learner ' + label );
	const problems = await page.evaluate( domChecks, null );
	problems.push( ...( await runAxe( page ) ) );
	if ( opts && opts.phone ) {
		const px = await overflow( page );
		if ( px > 0 ) {
			problems.push( 'horizontal scrolling ' + px + ' px' );
		}
	}
	a11y.push( { page: label, axe: !! AXE, problems } );
	assert( problems.length === 0, label + ': ' + problems.join( '; ' ) );
}

async function courseState( page ) {
	await page.goto( area( 'kurs/' + SETUP.course_a_uid ) );
	return page.evaluate( () => ( document.querySelector( '.ccap-state' ) || {} ).textContent || '' );
}

( async () => {
	const browser = await launch();
	const context = await browser.newContext( { viewport: { width: 390, height: 844 } } );
	const page = await context.newPage();
	let nonce = '';
	let session = '';
	try {
		await step( 'J-L01 My learning without a course', async () => {
			nonce = await login( page, LEARNER );
			await page.goto( area( '' ) );
			assert( ( await page.locator( 'main a', { hasText: 'Kurs Alpha' } ).count() ) === 0, 'no course before the redemption' );
			assert( ( await page.locator( 'a[href*="code-einloesen"]' ).count() ) >= 1, 'link to "Redeem code"' );
			await checkPage( page, 'My learning (empty)', { phone: true } );
		} );

		await step( 'J-L02 pending code: message, no access yet', async () => {
			await page.goto( area( 'code-einloesen' ) );
			await checkPage( page, 'Redeem code', { phone: true } );
			await page.fill( '#ccap-code', 'E2E-PEND-0001' );
			await page.keyboard.press( 'Enter' );
			await page.waitForFunction( () => /confirmed/.test( document.getElementById( 'ccap-redeem-result' ).textContent ) );
			assert( ( await page.locator( '#ccap-redeem-result [role=alert]' ).count() ) === 0, 'pending is no error' );
			await checkPage( page, 'Redeem code (pending)', { phone: true } );
			assert( ! /Access active/.test( await courseState( page ) ), 'pending gives no access' );
		} );

		await step( 'J-L03 valid code: access active', async () => {
			await page.goto( area( 'code-einloesen' ) );
			await page.fill( '#ccap-code', 'E2E-GRANT-0001' );
			await page.keyboard.press( 'Enter' );
			await page.waitForFunction( () => !! document.querySelector( '#ccap-redeem-result a' ) );
			const state = await courseState( page );
			assert( /Access active/.test( state ), 'course room: ' + state );
			await checkPage( page, 'Course room (access active)', { phone: true } );
			await page.goto( area( '' ) );
			assert( ( await page.locator( 'main a', { hasText: 'Kurs Alpha' } ).count() ) === 1, 'My learning lists Kurs Alpha' );
			await checkPage( page, 'My learning (one course)', { phone: true } );
		} );

		await page.setViewportSize( { width: 1280, height: 900 } );

		await step( 'J-L04 lesson completed, learning question answered', async () => {
			await page.goto( area( 'kurs/' + SETUP.course_a_uid + '/lektion/' + SETUP.lesson_a_01 ) );
			await checkPage( page, 'Lesson L-A-01' );
			const r = await api( page, nonce, 'PUT', '/courses/' + SETUP.course_a_uid + '/lessons/' + SETUP.lesson_a_01 + '/progress', { kind: 'confirm' } );
			assert( r.status === 200 && r.data.status === 'completed', 'lesson completed: ' + r.status + ' ' + JSON.stringify( r.data ) );
			const q = await api( page, nonce, 'GET', '/courses/' + SETUP.course_a_uid + '/next-question' );
			assert( q.status === 200 && q.data && q.data.token, 'next question ' + q.status );
			const key = ( q.data.question.text.match( /([AB]\d-\d{3})/ ) || [] )[ 1 ];
			let answer = { known: true };
			if ( q.data.question.type !== 'open_text' ) {
				const letters = correctLetters( key, q.data.question.type === 'multi_choice' );
				answer = q.data.question.options.filter( ( o ) => letters.some( ( l ) => o.text.startsWith( 'Antwort ' + l + ' ' ) ) ).map( ( o ) => o.key );
			}
			const a = await api( page, nonce, 'POST', '/answers', { token: q.data.token, answer, idempotency_key: crypto.randomUUID() } );
			assert( a.status === 200 && a.data.correct === true, 'answer correct: ' + a.status + ' ' + JSON.stringify( a.data ) );
		} );

		await step( 'J-L05 exam: offline answer, resume, submit', async () => {
			const pool = cli( 'release-rights ' + SETUP.rule_er_a );
			assert( Object.keys( pool.withheld ).length === 0, 'rights released: ' + JSON.stringify( pool ) );
			await page.goto( area( 'kurs/' + SETUP.course_a_uid ) );
			await Promise.all( [ page.waitForNavigation(), page.click( 'form button:has-text("Start exam")' ) ] );
			session = ( page.url().match( /pruefung%2F(\d+)|pruefung\/(\d+)/ ) || [] ).slice( 1 ).find( Boolean );
			assert( session, 'exam room: ' + page.url() );
			await checkPage( page, 'Exam room' );
			const storeKey = 'ccap_exam_' + await page.getAttribute( 'form.ccap-exam-form', 'data-ccap-session' );
			const sections = page.locator( 'section.ccap-question' );
			const total = await sections.count();
			assert( total === pool.expected, total + ' questions, expected ' + pool.expected );
			const open = [];
			const choice = [];
			for ( let i = 0; i < total; i++ ) {
				const s = sections.nth( i );
				const key = ( ( await s.locator( '.ccap-qtext' ).innerText() ).match( /([AB]\d-\d{3})/ ) || [] )[ 1 ];
				const position = await s.getAttribute( 'data-ccap-position' );
				if ( ( await s.locator( 'input[type=checkbox][name^="answer"], input[type=radio]' ).count() ) === 0 ) {
					open.push( position );
					continue;
				}
				choice.push( { s, key, position, multi: ( await s.locator( 'input[type=checkbox][name^="answer"]' ).count() ) > 0 } );
			}
			const answerOne = async ( c ) => {
				for ( const letter of correctLetters( c.key, c.multi ) ) {
					await c.s.locator( 'li', { hasText: 'Antwort ' + letter + ' zu ' + c.key } ).locator( 'input' ).check();
				}
			};
			// Offline: the first single-choice answer stays in the browser and the notice is shown.
			const single = choice.find( ( c ) => ! c.multi );
			assert( single, 'a single-choice question' );
			await context.setOffline( true );
			await answerOne( single );
			await page.waitForSelector( '#ccap-offline', { state: 'visible' } );
			const buffered = await page.evaluate( ( k ) => Object.keys( JSON.parse( window.localStorage.getItem( k ) || '{}' ) ).length, storeKey );
			assert( buffered === 1, 'one answer buffered offline, got ' + buffered );
			// The notice is fixed at the bottom; the page gets room below it (the end of the form,
			// "Submit exam", is never covered) and focused fields scroll above it. Checked at the end
			// of the page, where only that room lies under the notice.
			await page.evaluate( () => window.scrollTo( 0, document.documentElement.scrollHeight ) );
			const covered = await page.evaluate( () => {
				const bar = document.getElementById( 'ccap-offline' ).getBoundingClientRect();
				return [ ...document.querySelectorAll( 'main a, main button, main input' ) ].filter( ( el ) => {
					const r = el.getBoundingClientRect();
					return r.height > 0 && r.bottom > bar.top && r.top < bar.bottom;
				} ).length;
			} );
			assert( covered === 0, covered + ' controls under the offline notice at the end of the page' );
			await checkPage( page, 'Exam room (offline notice)' );
			await context.setOffline( false );
			await page.waitForFunction( ( k ) => null === window.localStorage.getItem( k ), storeKey, { timeout: 20000 } );
			for ( const c of choice.filter( ( x ) => x !== single ) ) {
				await answerOne( c );
			}
			await Promise.all( [ page.waitForNavigation(), page.click( 'button.ccap-button[name=ccap_do][value=save]' ) ] );
			const checked = await page.locator( 'section.ccap-question input:checked' ).count();
			// Leave and resume: same attempt, answers kept.
			await page.goto( area( '' ) );
			await page.goto( area( 'kurs/' + SETUP.course_a_uid ) );
			assert( ( await page.locator( 'a', { hasText: 'Continue exam' } ).count() ) === 1, '"Continue exam" offered' );
			await checkPage( page, 'Course room (exam running)' );
			await Promise.all( [ page.waitForNavigation(), page.click( 'a:has-text("Continue exam")' ) ] );
			assert( page.url().includes( session ), 'same attempt resumed' );
			assert( ( await page.locator( 'section.ccap-question input:checked' ).count() ) === checked, 'answers kept (' + checked + ')' );
			for ( const position of open ) {
				await Promise.all( [ page.waitForNavigation(), page.click( 'button[name=ccap_reveal][value="' + position + '"]' ) ] );
				await page.check( '#ccap-q-' + position + '-known-1' );
				await Promise.all( [ page.waitForNavigation(), page.click( 'button.ccap-button[name=ccap_do][value=save]' ) ] );
			}
			await page.check( '#ccap-confirm' );
			await Promise.all( [ page.waitForNavigation(), page.click( 'button.ccap-button[name=ccap_do][value=submit]' ) ] );
			const result = await page.locator( 'main h2' ).allInnerTexts();
			assert( result.includes( 'Passed' ), 'result: ' + JSON.stringify( result ) );
			await checkPage( page, 'Exam result' );
		} );

		let certificate = null;
		await step( 'J-L06 certificate issued and opened', async () => {
			execSync( process.env.CCAP_E2E_DISPATCH, { stdio: 'inherit' } );
			const c = await api( page, nonce, 'GET', '/me/certificates' );
			assert( c.status === 200 && Array.isArray( c.data ) && c.data.length === 1 && c.data[ 0 ].status === 'valid', 'one valid certificate: ' + JSON.stringify( c.data ) );
			certificate = c.data[ 0 ];
			await page.goto( certificate.view_url );
			await checkPage( page, 'Certificate' );
		} );

		await step( 'J-L07 refund at the shop: access ends, certificate stays', async () => {
			const out = cli( 'source grant.revoke ' + LEARNER + ' E2E-GRANT-0001' );
			assert( out && out.code && out.code !== 'unchanged', 'revoke through the source: ' + JSON.stringify( out ) );
			execSync( process.env.CCAP_E2E_DISPATCH, { stdio: 'inherit' } );
			const state = await courseState( page );
			assert( ! /Access active/.test( state ), 'course room after the refund: ' + state );
			await checkPage( page, 'Course room (access ended)' );
			await page.goto( area( '' ) );
			await checkPage( page, 'My learning (after refund)' );
			const again = cli( 'source grant.revoke ' + LEARNER + ' E2E-GRANT-0001' );
			assert( again && again.code !== 'created', 'replayed refund changes nothing: ' + JSON.stringify( again ) );
			const c = await api( page, nonce, 'GET', '/me/certificates' );
			assert( c.status === 200 && c.data.length === 1, 'certificate still listed: ' + JSON.stringify( c.data ) );
			results.push( 'info certificate status after the refund: ' + c.data[ 0 ].status );
		} );
	} catch ( e ) {
		process.exitCode = 1;
	} finally {
		console.log( results.join( '\n' ) );
		console.log( 'a11y: ' + a11y.length + ' pages, axe ' + ( AXE ? 'on' : 'OFF (AXE_PATH not set)' ) );
		if ( OUT ) {
			fs.writeFileSync( path.join( OUT, 'journey-learner.json' ), JSON.stringify( { base: BASE, results, a11y }, null, 2 ) );
		}
		await browser.close();
	}
} )();
