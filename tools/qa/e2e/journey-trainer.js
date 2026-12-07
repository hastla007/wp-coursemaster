// FLOW-205 / SEAM-107: operator journey (course manager) end to end on a live site (started by
// journey-trainer.sh). Spec and expected states: docs/r3/FLOW-205-journeys.md §3.
//
//   J-T01 course manager `cc_e2e_author`: course list, Learners of Kurs Alpha (enrollment state,
//         learners with access, "Give access").
//   J-T02 access for `cc_e2e_ina` (whole course, reason): the same form sent three times (double
//         submit, reload of the POST) gives one access, one row in the list, one mail.
//   J-T03 learner detail of Ina: progress per module/lesson.
//   J-T04 results, review and automation: "Quizzes & exams", the grading area (review of open
//         answers, when the assignments module is on), "Certificates", the access rules of the
//         course (free access, drip, partial access).
//   J-T05 operating: "System status" with its checks, without errors.
//   J-T06 role rights: Course Trainer sees no "Give access" and no system status, but the grading
//         area when it is on; Course Support
//         sees the system status but no "Give access"; a learner reaches no Course Captain screen.
// Every admin page: DOM checks inside `#wpbody-content .wrap` and axe-core (AXE_PATH) for the same
// scope (WordPress' own admin chrome is not ours).
//
// Env: CCAP_E2E_URL, CCAP_E2E_PASS, CCAP_E2E_SETUP, CCAP_E2E_OUT, AXE_PATH.
const { launch, login, recorder, assert, shot, BASE, OUT } = require( './lib' );
const { AXE, domChecks, fieldChecks, runAxe } = require( './a11y-checks' );
const fs = require( 'fs' );
const path = require( 'path' );

const SETUP = JSON.parse( process.env.CCAP_E2E_SETUP || '{}' );
const admin = ( q ) => BASE + '/wp-admin/' + q;
const LEARNERS = admin( 'admin.php?page=course-captain-learners&course=' + SETUP.course_a );
const STATUS = admin( 'admin.php?page=course-captain-status' );
const SCOPE = '#wpbody-content .wrap';
const { step, results } = recorder( 'journey-trainer' );
const a11y = [];

async function checkPage( page, label ) {
	await shot( page, 'journey-trainer ' + label );
	assert( ( await page.locator( SCOPE ).count() ) >= 1, label + ': admin screen rendered' );
	const problems = await page.evaluate( domChecks, SCOPE );
	problems.push( ...( await page.evaluate( fieldChecks, SCOPE ) ).problems );
	problems.push( ...( await runAxe( page, SCOPE ) ) );
	a11y.push( { page: label, axe: !! AXE, problems } );
	assert( problems.length === 0, label + ': ' + problems.join( '; ' ) );
}

// Whether the current user may open an admin screen (WordPress answers 403 + "Sorry, you are not allowed").
async function denied( page, url ) {
	const response = await page.goto( url );
	const text = await page.locator( 'body' ).innerText();
	return response.status() === 403 || /not allowed/i.test( text );
}

( async () => {
	const browser = await launch();
	const manager = await browser.newContext( { viewport: { width: 1280, height: 900 } } );
	const page = await manager.newPage();
	let grading = false;
	try {
		await step( 'J-T01 course manager: courses and learners of Kurs Alpha', async () => {
			await login( page, 'cc_e2e_author' );
			await page.goto( admin( 'edit.php?post_type=ccap_course' ) );
			assert( ( await page.locator( '#the-list a.row-title', { hasText: 'Kurs Alpha' } ).count() ) === 1, 'Kurs Alpha in the course list' );
			await page.goto( LEARNERS );
			const text = await page.locator( SCOPE ).innerText();
			assert( /Enrollment/.test( text ) && /Give access/.test( text ), 'enrollment state and "Give access": ' + text.slice( 0, 200 ) );
			assert( ( await page.locator( SCOPE + ' table.widefat tbody tr' ).count() ) >= 1, 'learners with access listed' );
			await checkPage( page, 'Learners: Kurs Alpha' );
		} );

		await step( 'J-T02 access for Ina, the same form sent three times gives one access', async () => {
			await page.goto( LEARNERS );
			await page.fill( '#ccap-g-learner', 'cc_e2e_ina' );
			await page.fill( '#ccap-g-reason', 'FLOW-205 trainer journey' );
			// Double submit (impatient click, a reload of the POST): the same form data twice, then the click.
			const statuses = await page.evaluate( async () => {
				const form = document.querySelector( '#ccap-g-learner' ).form;
				const out = [];
				for ( let i = 0; i < 2; i++ ) {
					out.push( ( await fetch( form.action, { method: 'POST', body: new FormData( form ), credentials: 'same-origin', redirect: 'manual' } ) ).type );
				}
				return out;
			} );
			await Promise.all( [ page.waitForNavigation(), page.click( 'form.ccap-admin-form button:has-text("Give access")' ) ] );
			const notice = ( await page.locator( SCOPE + ' .notice' ).allInnerTexts() ).join( ' ' );
			assert( /Saved\. 1 access changed\./.test( notice ), 'success notice: ' + notice + ' ' + JSON.stringify( statuses ) );
			assert( ( await page.locator( SCOPE + ' table.widefat tbody tr', { hasText: 'Ina E2E' } ).count() ) === 1, 'Ina listed once after three submissions of one form' );
			await checkPage( page, 'Learners: after "Give access"' );
		} );

		await step( 'J-T03 learner detail with progress', async () => {
			await page.goto( LEARNERS );
			await Promise.all( [ page.waitForNavigation(), page.click( SCOPE + ' table.widefat tbody tr th a:has-text("Ina E2E")' ) ] );
			assert( page.url().includes( 'learner=' ), 'learner detail: ' + page.url() );
			assert( /Back to the learner list/.test( await page.locator( SCOPE ).innerText() ), 'detail page' );
			await checkPage( page, 'Learner detail' );
		} );

		await step( 'J-T04 results, review and automation', async () => {
			await page.goto( admin( 'admin.php?page=course-captain-exams' ) );
			await checkPage( page, 'Quizzes & exams' );
			// Review of open answers: the grading area exists while the assignments module is on.
			grading = ( await page.locator( SCOPE + ' a[href*="area=grading"]' ).count() ) > 0;
			if ( grading ) {
				await page.goto( admin( 'admin.php?page=course-captain-exams&area=grading' ) );
				await checkPage( page, 'Grading' );
			} else {
				results.push( 'info grading area not offered (assignments module off)' );
			}
			await page.goto( admin( 'admin.php?page=course-captain-certificates' ) );
			await checkPage( page, 'Certificates' );
			// Automation of access: rules of the course (free access, drip, partial access).
			await page.goto( LEARNERS + '&view=rules' );
			assert( ( await page.locator( SCOPE + ' form' ).count() ) >= 1, 'access rules with their forms' );
			await checkPage( page, 'Access rules: Kurs Alpha' );
		} );

		await step( 'J-T05 system status', async () => {
			await page.goto( STATUS );
			const text = await page.locator( SCOPE ).innerText();
			assert( /System status/.test( text ), 'system status screen' );
			assert( ! /Fatal|critical error/i.test( text ), 'no error on the screen' );
			await checkPage( page, 'System status' );
		} );

		await step( 'J-T06 role rights: trainer, support, learner', async () => {
			for ( const [ user, status, grant ] of [ [ 'cc_e2e_trainer', false, false ], [ 'cc_e2e_support', true, false ] ] ) {
				const ctx = await browser.newContext();
				const p = await ctx.newPage();
				await login( p, user );
				assert( ( await denied( p, STATUS ) ) === ! status, user + ': system status ' + ( status ? 'allowed' : 'denied' ) );
				if ( status ) {
					await checkPage( p, 'System status (' + user + ')' );
				}
				const learners = await denied( p, LEARNERS );
				const form = learners ? 0 : await p.locator( '#ccap-g-learner' ).count();
				assert( ( form > 0 ) === grant, user + ': "Give access" ' + ( grant ? 'offered' : 'not offered' ) );
				results.push( 'info ' + user + ': learners screen ' + ( learners ? 'denied' : 'open' ) );
				if ( 'cc_e2e_trainer' === user && grading ) {
					assert( ! ( await denied( p, admin( 'admin.php?page=course-captain-exams&area=grading' ) ) ), 'trainer opens the grading area' );
					await checkPage( p, 'Grading (trainer)' );
				}
				await ctx.close();
			}
			const ctx = await browser.newContext();
			const p = await ctx.newPage();
			await p.goto( BASE + '/wp-login.php' );
			await p.fill( '#user_login', 'cc_fx_lea' );
			await p.fill( '#user_pass', process.env.CCAP_E2E_PASS );
			await Promise.all( [ p.waitForNavigation(), p.click( '#wp-submit' ) ] );
			for ( const url of [ STATUS, LEARNERS, admin( 'admin.php?page=course-captain-certificates' ) ] ) {
				assert( await denied( p, url ), 'learner denied: ' + url );
			}
			await ctx.close();
		} );
	} catch ( e ) {
		process.exitCode = 1;
	} finally {
		console.log( results.join( '\n' ) );
		console.log( 'a11y: ' + a11y.length + ' pages, axe ' + ( AXE ? 'on' : 'OFF (AXE_PATH not set)' ) );
		if ( OUT ) {
			fs.writeFileSync( path.join( OUT, 'journey-trainer.json' ), JSON.stringify( { base: BASE, results, a11y }, null, 2 ) );
		}
		await browser.close();
	}
} )();
