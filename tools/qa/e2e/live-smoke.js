// R1-18 live E2E smoke against a running site (started by tools/qa/e2e/live-smoke.sh).
// R0-11 Flow 2 (E-730: the exam first checks that Q-A3-010 with rights status `unknown` is held back
// from the draw, cancels that attempt, releases the rights via live-setup.php and then takes the full
// exam; the question count always comes from the drawn session). CCAP_E2E_LEARNER picks the account (default U-L1 `cc_fx_lea`), CCAP_E2E_DEVICE=mobile
// runs it in phone emulation (lib.js phone(): 390 px, touch, mobile UA; every page without horizontal
// scrolling) – live-flows.sh uses `cc_e2e_mia` for that. Learner: login → My learning → course room C-A → lesson L-A-01
// completed → learning question answered → exam ER-A started, answered, reloaded,
// submitted → certificate issued (outbox), opened by the learner → verified as guest.
// The fixture's correct answer is always option "Antwort A" (multi: A, B[, C]) in the
// source (R0-05 §2.3); delivery shuffles, so options are chosen by their text.
const { launch, phone, submitLogin } = require( './lib' );
const { execSync } = require( 'child_process' );
const crypto = require( 'crypto' );

const BASE = process.env.CCAP_E2E_URL;
const SETUP = JSON.parse( process.env.CCAP_E2E_SETUP || '{}' );
const area = ( p ) => BASE + '/?course_captain_app=' + encodeURIComponent( p );
const rest = ( p ) => BASE + '/?rest_route=' + encodeURIComponent( '/course-captain/v1' + p );
const results = [];
const LEARNER = process.env.CCAP_E2E_LEARNER || 'cc_fx_lea';
const MOBILE = 'mobile' === process.env.CCAP_E2E_DEVICE;

async function step( name, fn ) {
	try {
		await fn();
		results.push( 'ok   ' + name );
	} catch ( e ) {
		results.push( 'FAIL ' + name + ': ' + e.message );
		throw e;
	}
}

function assert( cond, message ) {
	if ( ! cond ) {
		throw new Error( message );
	}
}

// Correct option letters of a fixture question key (R0-05 §2.3, NeutralFixture::answers()).
function correctLetters( key, multi ) {
	if ( ! multi ) {
		return [ 'A' ];
	}
	if ( key === 'A2-015' || key === 'A3-009' ) {
		return [ 'A', 'B', 'C', 'D', 'E' ];
	}
	return [ 'A', 'B', 'C' ].slice( 0, 2 + ( parseInt( key.slice( -1 ), 10 ) % 2 ) );
}

// E-730: draw state of ER-A from live-setup.php (`exam-pool` / `release-rights`).
function examPool( command ) {
	return JSON.parse( execSync( process.env.CCAP_E2E_CLI + ' ' + command + ' ' + SETUP.rule_er_a ).toString() );
}

// Questions of the running attempt (session API): as many as `pool.expected`, none of the withheld
// ones, and the exam room shows exactly these. Returns their number.
async function drawnQuestions( page, nonce, session, pool ) {
	const view = await api( page, nonce, 'GET', '/exam-sessions/' + session );
	assert( view.status === 200 && Array.isArray( view.data.questions ), 'exam session ' + view.status );
	const drawn = view.data.questions.length;
	assert( drawn > 0 && drawn === pool.expected, 'drawn ' + drawn + ' questions, expected ' + pool.expected + ' (planned ' + pool.planned + ', withheld ' + JSON.stringify( pool.withheld ) + ')' );
	const keys = view.data.questions.map( ( q ) => ( String( q.question.text ).match( /([AB]\d-\d{3})/ ) || [] )[ 1 ] );
	const leaked = keys.filter( ( k ) => k && Object.prototype.hasOwnProperty.call( pool.withheld, k ) );
	assert( leaked.length === 0, 'no withheld question drawn: ' + leaked.join( ',' ) );
	const sections = page.locator( 'section.ccap-question' );
	assert( ( await sections.count() ) === drawn, drawn + ' questions in the exam room, got ' + ( await sections.count() ) );
	const texts = await sections.locator( '.ccap-qtext' ).allInnerTexts();
	assert( ! texts.some( ( t ) => Object.keys( pool.withheld ).some( ( k ) => t.includes( k ) ) ), 'no withheld question shown in the exam room' );
	return drawn;
}

async function api( page, nonce, method, path, body ) {
	return page.evaluate( async ( args ) => {
		const r = await fetch( args.url, {
			method: args.method,
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': args.nonce, 'Content-Type': 'application/json' },
			body: args.body ? JSON.stringify( args.body ) : undefined,
		} );
		return { status: r.status, data: await r.json().catch( () => null ) };
	}, { url: rest( path ), method, nonce, body } );
}

( async () => {
	const browser = await launch();
	const learner = await browser.newContext( MOBILE ? phone( browser ) : {} );
	const page = await learner.newPage();
	const overflow = [];
	// Phone: no page of the flow may scroll sideways (R1-16, A11Y-050).
	page.on( 'load', async () => {
		if ( MOBILE ) {
			const px = await page.evaluate( () => document.documentElement.scrollWidth - document.documentElement.clientWidth ).catch( () => 0 );
			if ( px > 0 ) {
				overflow.push( page.url() + ' (' + px + ' px)' );
			}
		}
	} );
	let nonce = '';
	let session = '';
	let verifyUrl = '';
	try {
		await step( 'learner logs in', async () => {
			await page.goto( BASE + '/wp-login.php' );
			await page.fill( '#user_login', LEARNER );
			await page.fill( '#user_pass', process.env.CCAP_E2E_PASS );
			await submitLogin( page );
			nonce = await page.evaluate( async ( u ) => ( await fetch( u, { credentials: 'same-origin' } ) ).text(), BASE + '/wp-admin/admin-ajax.php?action=rest-nonce' );
			assert( /^[0-9a-f]{10}$/.test( nonce ), 'REST nonce for the logged-in learner' );
		} );

		await step( 'My learning lists Kurs Alpha', async () => {
			await page.goto( area( '' ) );
			assert( ( await page.title() ).length > 0, 'document title' );
			const link = page.locator( 'main a', { hasText: 'Kurs Alpha' } );
			assert( ( await link.count() ) === 1, 'one link to Kurs Alpha' );
			await Promise.all( [ page.waitForNavigation(), link.click() ] );
		} );

		await step( 'course room shows modules, lessons and the exam', async () => {
			assert( ( await page.locator( 'h1' ).innerText() ) === 'Kurs Alpha', 'course heading' );
			assert( ( await page.locator( '#lesson-' + SETUP.lesson_a_01 ).count() ) === 1, 'lesson L-A-01 listed' );
			assert( ( await page.locator( 'form button', { hasText: 'Start exam' } ).count() ) === 1, 'start form for ER-A' );
		} );

		await step( 'lesson L-A-01 completed', async () => {
			const r = await api( page, nonce, 'PUT', '/courses/' + SETUP.course_a_uid + '/lessons/' + SETUP.lesson_a_01 + '/progress', { kind: 'confirm' } );
			assert( r.status === 200, 'progress PUT ' + r.status + ' ' + JSON.stringify( r.data ) );
			assert( r.data.status === 'completed', 'lesson completed: ' + JSON.stringify( r.data ) );
		} );

		await step( 'learning question answered (no solution before, result after)', async () => {
			const q = await api( page, nonce, 'GET', '/courses/' + SETUP.course_a_uid + '/next-question' );
			assert( q.status === 200 && q.data && q.data.token, 'next question ' + q.status );
			assert( ! /is_correct|correct_ids/.test( JSON.stringify( q.data.question ) ), 'no solution in the delivery (GM-017)' );
			const key = ( q.data.question.text.match( /([AB]\d-\d{3})/ ) || [] )[ 1 ];
			const multi = q.data.question.type === 'multi_choice';
			let answer;
			if ( q.data.question.type === 'open_text' ) {
				answer = { known: true };
			} else {
				const letters = correctLetters( key, multi );
				answer = q.data.question.options.filter( ( o ) => letters.some( ( l ) => o.text.startsWith( 'Antwort ' + l + ' ' ) ) ).map( ( o ) => o.key );
			}
			const a = await api( page, nonce, 'POST', '/answers', { token: q.data.token, answer, idempotency_key: crypto.randomUUID() } );
			assert( a.status === 200 && a.data.correct === true, 'answer evaluated as correct: ' + a.status + ' ' + JSON.stringify( a.data ) );
		} );

		// E-730 / R0-10 §2.2: the fixture imports Q-A3-010 with rights status `unknown`; the core holds
		// it back, so the draw of ER-A is one question short (reduced, never evidence, R0-08 §4.1).
		// The first run (U-L1) checks that against the drawn session, cancels the attempt and releases
		// the rights (as the delivery golden masters do); then the full exam can lead to the certificate.
		const released = MOBILE && Object.keys( examPool( 'exam-pool' ).withheld ).length === 0;
		if ( released ) {
			results.push( 'skip exam draw hold-back: rights already released by the desktop run (U-L1)' );
		}
		await step( released ? 'rights of the fixture already released' : 'exam draw holds back the question with unclear rights, then rights released', async () => {
			if ( released ) {
				return;
			}
			let pool = examPool( 'exam-pool' );
			assert( pool.withheld[ 'A3-010' ] === 'unknown', 'fixture: Q-A3-010 withheld with rights status unknown: ' + JSON.stringify( pool ) );
			assert( pool.expected < pool.planned, 'draw shorter than the blueprint: ' + JSON.stringify( pool ) );
			await page.goto( area( 'kurs/' + SETUP.course_a_uid ) );
			await Promise.all( [ page.waitForNavigation(), page.click( 'form button:has-text("Start exam")' ) ] );
			const held = ( page.url().match( /pruefung%2F(\d+)|pruefung\/(\d+)/ ) || [] ).slice( 1 ).find( Boolean );
			assert( held, 'redirected to the exam room: ' + page.url() );
			await drawnQuestions( page, nonce, held, pool );
			const abort = await api( page, nonce, 'POST', '/exam-sessions/' + held + '/abort' );
			assert( abort.status === 200 && abort.data.status === 'cancelled', 'attempt cancelled: ' + abort.status + ' ' + JSON.stringify( abort.data ) );
			pool = examPool( 'release-rights' );
			assert( Object.keys( pool.withheld ).length === 0 && pool.expected === pool.planned, 'after the release the full blueprint is deliverable: ' + JSON.stringify( pool ) );
		} );

		// @group GM-027
		// @group GM-028
		await step( 'exam started, answered, reloaded and submitted', async () => {
			await page.goto( area( 'kurs/' + SETUP.course_a_uid ) );
			await Promise.all( [ page.waitForNavigation(), page.click( 'form button:has-text("Start exam")' ) ] );
			session = ( page.url().match( /pruefung%2F(\d+)|pruefung\/(\d+)/ ) || [] ).slice( 1 ).find( Boolean );
			assert( session, 'redirected to the exam room: ' + page.url() );
			// E-730: the number of questions comes from the drawn session and the pool state, not a
			// constant (exam held back Q-A3-010 before; rights are released in the step above).
			const pool = examPool( 'exam-pool' );
			assert( Object.keys( pool.withheld ).length === 0 && pool.expected === pool.planned, 'rights released, full draw expected: ' + JSON.stringify( pool ) );
			const drawn = await drawnQuestions( page, nonce, session, pool );
			const sections = page.locator( 'section.ccap-question' );
			assert( ( await page.locator( '.ccap-feedback, .ccap-correct, .ccap-wrong' ).count() ) === 0, 'no feedback while running (GM-028)' );
			const open = [];
			for ( let i = 0; i < drawn; i++ ) {
				const s = sections.nth( i );
				const key = ( ( await s.locator( '.ccap-qtext' ).innerText() ).match( /([AB]\d-\d{3})/ ) || [] )[ 1 ];
				const boxes = s.locator( 'input[type=checkbox][name^="answer"], input[type=radio]' );
				if ( ( await boxes.count() ) === 0 ) {
					open.push( i + 1 );
					continue;
				}
				const multi = ( await s.locator( 'input[type=checkbox][name^="answer"]' ).count() ) > 0;
				for ( const letter of correctLetters( key, multi ) ) {
					await s.locator( 'li', { hasText: 'Antwort ' + letter + ' zu ' + key } ).locator( 'input' ).check();
				}
			}
			await Promise.all( [ page.waitForNavigation(), page.click( 'button.ccap-button[name=ccap_do][value=save]' ) ] );
			const checked = await page.locator( 'section.ccap-question input:checked' ).count();
			await page.reload();
			assert( ( await page.locator( 'section.ccap-question input:checked' ).count() ) === checked && checked >= 25, 'answers kept after reload (' + checked + ')' );
			await page.goto( area( 'kurs/' + SETUP.course_a_uid ) );
			assert( ( await page.locator( 'a', { hasText: 'Continue exam' } ).count() ) === 1, 'course room offers "Continue exam" (resume, GM-027)' );
			await page.click( 'a:has-text("Continue exam")' );
			assert( page.url().includes( session ), 'same attempt resumed' );
			// Open questions in the form (finding F-4 closed): "Show model answer", then the self-assessment.
			for ( const position of open ) {
				await Promise.all( [ page.waitForNavigation(), page.click( 'button[name=ccap_reveal][value="' + position + '"]' ) ] );
				assert( ( await page.locator( '#ccap-q-' + position + ' .ccap-model-answer' ).count() ) === 1, 'model answer shown for ' + position );
				await page.check( '#ccap-q-' + position + '-known-1' );
				await Promise.all( [ page.waitForNavigation(), page.click( 'button.ccap-button[name=ccap_do][value=save]' ) ] );
			}
			const state = await api( page, nonce, 'GET', '/exam-sessions/' + session );
			assert( state.data.questions.every( ( q ) => q.answered ), 'all ' + drawn + ' questions answered: ' + state.data.questions.filter( ( q ) => ! q.answered ).map( ( q ) => q.position ).join( ',' ) );
			await page.check( '#ccap-confirm' );
			await Promise.all( [ page.waitForNavigation(), page.click( 'button.ccap-button[name=ccap_do][value=submit]' ) ] );
			const result = await page.locator( 'main h2' ).allInnerTexts();
			assert( result.includes( 'Passed' ), 'result page says Passed: ' + JSON.stringify( result ) );
		} );

		await step( 'certificate issued and listed for the learner', async () => {
			execSync( process.env.CCAP_E2E_DISPATCH, { stdio: 'inherit' } );
			const c = await api( page, nonce, 'GET', '/me/certificates' );
			assert( c.status === 200 && Array.isArray( c.data ) && c.data.length === 1, 'one certificate: ' + JSON.stringify( c.data ) );
			assert( c.data[ 0 ].course_title === 'Kurs Alpha' && c.data[ 0 ].status === 'valid', 'certificate of Kurs Alpha, valid: ' + JSON.stringify( c.data[ 0 ] ) );
			await page.goto( c.data[ 0 ].view_url );
			verifyUrl = await page.locator( '.ccap-verify a' ).getAttribute( 'href' );
			assert( verifyUrl && verifyUrl.startsWith( BASE ), 'verification link on the certificate page: ' + verifyUrl );
		} );

		await step( 'guest verifies the certificate', async () => {
			const guest = await browser.newContext();
			const g = await guest.newPage();
			const response = await g.goto( verifyUrl );
			assert( response.status() === 200, 'verification page 200, got ' + response.status() );
			const text = await g.locator( 'body' ).innerText();
			assert( text.includes( 'Kurs Alpha' ), 'course named on the verification page' );
			assert( ( await g.locator( '.ccap-status' ).count() ) === 1, 'status shown' );
			assert( ! text.includes( LEARNER ) && ! text.includes( 'fixture.test' ) && ! text.includes( 'example.test' ), 'no login or address on the public page' );
			const bad = await g.goto( verifyUrl.replace( /[0-9a-f]{4}$/, '0000' ) );
			assert( ! ( await g.locator( 'body' ).innerText() ).includes( 'Kurs Alpha' ), 'a wrong token reveals nothing (' + bad.status() + ')' );
			await guest.close();
		} );

		await step( 'My learning shows progress', async () => {
			await page.goto( area( '' ) );
			const value = await page.locator( 'progress' ).first().getAttribute( 'value' );
			assert( parseInt( value, 10 ) > 0, 'progress > 0 (' + value + ')' );
		} );

		if ( MOBILE ) {
			await step( 'phone: no horizontal scrolling on any page of the flow', async () => {
				await page.waitForTimeout( 200 );
				assert( overflow.length === 0, 'horizontal overflow: ' + overflow.join( ', ' ) );
			} );
		}
	} catch ( e ) {
		process.exitCode = 1;
	} finally {
		console.log( ( MOBILE ? '[mobile ' + LEARNER + ']\n' : '' ) + results.join( '\n' ) );
		await browser.close();
	}
} )();
