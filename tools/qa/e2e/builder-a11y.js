// R2-04 (Gate D-2, E-393): keyboard walkthrough of the builder on a live site (started by
// builder-a11y.sh) in the browser of CCAP_E2E_BROWSER (default chromium), as the Course
// Manager `cc_e2e_author`. Everything below is done with the keyboard (Tab, Enter, Space,
// typing, Enter on "Save"); no pointer, no dragging (WCAG 2.1.1, 2.5.7):
//
//   1. course editor (course A): the module list shows "Move up"/"Move down" per module; Tab
//      from a position field reaches them in DOM order; Enter moves the module, focus stays on
//      the button, the live region announces "… moved to position 2 of n"; at the edge the
//      region says "already in the first position"; "Save" stores it and the order survives a reload;
//   2. lesson editor (quiz lesson): a question is created in the "Questions of this lesson"
//      panel by typing (text, answers with "*") and saving; the refreshed panel lists it as
//      published; a second one is moved above it with the keyboard and saved;
//   3. module editor: the lessons panel moves a lesson with the keyboard (announcement);
//   4. question bank: the created question is edited (new version, keyboard submit), the
//      version list offers compare and restore; compare opens with Enter; "Duplicate question"
//      with Enter creates a draft copy;
//   5. preview as learner opened from the lesson editor's tools panel with Enter jumps to the
//      lesson, which lists its questions as switched-off forms.
// Every builder panel and page: DOM checks (headings, names, unique IDs), field checks (labels,
// aria-describedby targets, no positive tabindex), focus walk (visible focus, DOM order) and
// axe-core (WCAG 2.0/2.1/2.2 A+AA tags) when AXE_PATH points to axe.min.js.
//
// Env: CCAP_E2E_URL, CCAP_E2E_PASS, CCAP_E2E_SETUP, CCAP_E2E_BUILDER (live-setup.php `builder`
// JSON), CCAP_E2E_OUT (optional: builder-a11y.json with the report), AXE_PATH (optional).
const fs = require( 'fs' );
const path = require( 'path' );
const { launch, contextOptions, where, shot, recorder, assert, login } = require( './lib' );
const { AXE, domChecks, fieldChecks, focusWalk, runAxe } = require( './a11y-checks' );

const BASE = process.env.CCAP_E2E_URL;
const OUT = process.env.CCAP_E2E_OUT || '';
const SETUP = JSON.parse( process.env.CCAP_E2E_SETUP || '{}' );
const BUILDER = JSON.parse( process.env.CCAP_E2E_BUILDER || '{}' );
const { step, results } = recorder( 'r2-04-builder' );
const report = { where: where(), axe: !! AXE, pages: {} };
const edit = ( id ) => BASE + '/wp-admin/post.php?post=' + id + '&action=edit';

async function openMetaBoxes( page ) {
	const toggle = page.getByRole( 'button', { name: 'Meta Boxes' } );
	await toggle.waitFor( { timeout: 60000 } );
	if ( ( await toggle.getAttribute( 'aria-expanded' ) ) !== 'true' ) {
		await toggle.press( 'Enter' );
	}
}

async function editor( page, id, box ) {
	await page.goto( edit( id ) );
	await openMetaBoxes( page );
	await page.locator( box ).waitFor( { timeout: 30000 } );
	// The reorder script marks the document once it runs (move buttons become visible).
	await page.waitForFunction( () => document.documentElement.classList.contains( 'ccap-reorder-js' ), null, { timeout: 30000 } );
}

// "Save" of the block editor with the keyboard (focus the button, Enter; Ctrl+S only saves a
// post whose own fields changed, the panels are meta boxes); waits for the meta box save and
// the panel refresh.
async function saveWithKeyboard( page ) {
	const waits = [
		page.waitForResponse( ( r ) => r.url().includes( 'meta-box-loader=1' ), { timeout: 60000 } ),
		page.waitForResponse( ( r ) => r.url().includes( 'admin-ajax.php' ) && String( r.request().postData() || '' ).includes( 'ccap_editor_flash' ), { timeout: 60000 } ),
	];
	await page.locator( '.editor-header__settings' ).getByRole( 'button', { name: 'Save', exact: true } ).focus();
	await page.keyboard.press( 'Enter' );
	const responses = await Promise.all( waits );
	assert( responses.every( ( r ) => r.status() < 400 ), 'save requests ok' );
	await page.waitForTimeout( 300 );
}

// Checks of one scope; problems collected in the report.
async function check( page, label, scope, opts ) {
	const o = opts || {};
	await shot( page, label );
	const problems = await page.evaluate( domChecks, scope );
	const fields = await page.evaluate( fieldChecks, scope );
	problems.push( ...fields.problems );
	// Pages: Tab from the top of the page; block editor panels: from the first control of the
	// panel (the editor canvas comes first in the tab order and is not part of this check).
	if ( ! o.panel && page.url().includes( '#' ) ) {
		// A fragment moves the start of the tab order to its target; the walk covers the whole page.
		await page.goto( page.url().split( '#' )[ 0 ] );
	}
	const walk = o.panel ? await panelWalk( page, scope, o.walk || 40 ) : await focusWalk( page, scope, o.walk || 40 );
	problems.push( ...walk.problems );
	const stops = walk.stops;
	problems.push( ...( await runAxe( page, scope ) ) );
	report.pages[ label ] = { problems, stops };
	assert( 0 === problems.length, label + ': ' + problems.join( '; ' ) );
}

// Tab through a panel starting at its first focusable control: visible focus on every stop,
// order follows the DOM, ends when the focus leaves the panel.
async function panelWalk( page, scope, max ) {
	const problems = [];
	const stops = [];
	const first = page.locator( scope ).locator( 'a[href], button:visible, input:not([type=hidden]):visible, select:visible, textarea:visible' ).first();
	await first.focus();
	await page.evaluate( () => {
		window.ccapPrev = null;
	} );
	for ( let i = 0; i < max; i++ ) {
		await page.evaluate( () => new Promise( ( r ) => requestAnimationFrame( () => requestAnimationFrame( r ) ) ) );
		const f = await page.evaluate( ( s ) => {
			const el = document.activeElement;
			if ( ! el || ! el.closest( s ) ) {
				return null;
			}
			const st = getComputedStyle( el );
			const prev = window.ccapPrev;
			const forward = ! prev || !! ( prev.compareDocumentPosition( el ) & Node.DOCUMENT_POSITION_FOLLOWING );
			window.ccapPrev = el;
			return {
				what: el.tagName + ( el.id ? '#' + el.id : '' ) + ( el.name ? '[' + el.name + ']' : '' ) + ' "' + ( el.textContent || '' ).trim().slice( 0, 30 ) + '"',
				focus: ( 'none' !== st.outlineStyle && parseFloat( st.outlineWidth ) > 0 ) || 'none' !== st.boxShadow,
				forward,
			};
		}, scope );
		if ( ! f ) {
			break;
		}
		stops.push( f.what );
		if ( ! f.focus ) {
			problems.push( 'no visible focus on ' + f.what );
		}
		if ( ! f.forward ) {
			problems.push( 'tab order goes backwards at ' + f.what );
		}
		await page.keyboard.press( 'Tab' );
	}
	if ( 0 === stops.length ) {
		problems.push( 'no focusable control in ' + scope );
	}
	return { problems, stops };
}

const activeText = ( page ) => page.evaluate( () => ( document.activeElement && document.activeElement.textContent || '' ).trim() );
const statusText = ( page, box ) => page.locator( box + ' [data-ccap-reorder-status]' ).first().textContent();
const rowTitles = ( page, box ) => page.locator( box + ' [data-ccap-row]' ).evaluateAll( ( rows ) => rows.map( ( r ) => r.getAttribute( 'data-ccap-title' ) ) );

// Tab from the position field of row `index` to the button whose text starts with `label`.
async function tabToMove( page, box, index, label ) {
	await page.locator( box + ' [data-ccap-row]' ).nth( index ).locator( '[data-ccap-pos]' ).focus();
	for ( let i = 0; i < 3; i++ ) {
		await page.keyboard.press( 'Tab' );
		if ( ( await activeText( page ) ).startsWith( label ) ) {
			return;
		}
	}
	throw new Error( 'Tab did not reach "' + label + '" in ' + box );
}

async function waitStatus( page, box, pattern ) {
	await page.waitForFunction( ( [ b, p ] ) => new RegExp( p ).test( ( document.querySelector( b + ' [data-ccap-reorder-status]' ) || {} ).textContent || '' ), [ box, pattern.source ], { timeout: 5000 } );
	return statusText( page, box );
}

( async () => {
	const browser = await launch();
	const page = await browser.newPage( contextOptions( browser, { viewport: { width: 1400, height: 1000 } } ) );
	const errors = [];
	page.on( 'pageerror', ( e ) => errors.push( String( e.stack || e ) ) );
	let question = 0;
	try {
		await step( 'author logs in (Course Manager)', async () => {
			await login( page, 'cc_e2e_author' );
		} );

		const COURSE = '#ccap-course-structure';
		await step( 'course editor: move a module with the keyboard, announced, saved with the keyboard', async () => {
			await editor( page, SETUP.course_a, COURSE );
			const before = await rowTitles( page, COURSE );
			assert( before.length >= 2, 'course A has at least two modules' );
			await tabToMove( page, COURSE, 0, 'Move up' );
			await page.keyboard.press( 'Enter' );
			assert( /already in the first position/.test( await waitStatus( page, COURSE, /first position/ ) ), 'edge announced' );
			await page.keyboard.press( 'Tab' );
			assert( ( await activeText( page ) ).startsWith( 'Move down' ), 'Tab reaches "Move down"' );
			await page.keyboard.press( 'Enter' );
			const text = await waitStatus( page, COURSE, /moved to position 2 of/ );
			assert( text.includes( before[ 0 ] ), 'announcement names the module: ' + text );
			assert( ( await activeText( page ) ).startsWith( 'Move down' ), 'focus stays on the pressed button' );
			const after = await rowTitles( page, COURSE );
			assert( after[ 0 ] === before[ 1 ] && after[ 1 ] === before[ 0 ], 'rows swapped' );
			await check( page, 'course structure panel', COURSE, { walk: 30, panel: true } );
			await saveWithKeyboard( page );
			await page.reload();
			await openMetaBoxes( page );
			await page.locator( COURSE ).waitFor();
			const saved = await rowTitles( page, COURSE );
			assert( saved[ 0 ] === before[ 1 ] && saved[ 1 ] === before[ 0 ], 'order kept after reload: ' + saved.join( ' | ' ) );
		} );

		const LQ = '#ccap-lesson-questions';
		await step( 'lesson editor: create two questions by typing, reorder them with the keyboard', async () => {
			await editor( page, BUILDER.lesson, LQ );
			await check( page, 'lesson questions panel (empty)', LQ, { walk: 30, panel: true } );
			for ( const [ text, answers ] of [ [ 'R2-04: Welche Farbe hat der Himmel?', [ '*Blau', 'Grün', 'Rot' ] ], [ 'R2-04: Welche Zahl ist gerade?', [ 'Drei', '*Vier' ] ] ] ) {
				await page.locator( '#ccap-lq-new-text' ).focus();
				await page.keyboard.type( text );
				await page.keyboard.press( 'Tab' );
				// Tab order: question text → answers.
				assert( 'ccap-lq-new-choices' === ( await page.evaluate( () => document.activeElement.id ) ), 'Tab from the text reaches the answers' );
				for ( const [ i, a ] of answers.entries() ) {
					await page.keyboard.type( a );
					if ( i < answers.length - 1 ) {
						await page.keyboard.press( 'Enter' );
					}
				}
				await saveWithKeyboard( page );
				await page.locator( LQ + ' [data-ccap-row]', { hasText: text } ).waitFor( { timeout: 15000 } );
			}
			const rows = page.locator( LQ + ' [data-ccap-row]' );
			assert( 2 === ( await rows.count() ), 'two questions listed' );
			assert( /published/.test( await rows.nth( 1 ).innerText() ), 'created question is published' );
			await tabToMove( page, LQ, 1, 'Move up' );
			await page.keyboard.press( 'Enter' );
			const text = await waitStatus( page, LQ, /moved to position 1 of 2/ );
			assert( text.includes( 'gerade' ), 'announcement names the question: ' + text );
			await saveWithKeyboard( page );
			await page.waitForFunction( ( b ) => /gerade/.test( ( document.querySelector( b + ' [data-ccap-row]' ) || {} ).textContent || '' ), LQ, { timeout: 15000 } );
			const href = await rows.nth( 0 ).locator( 'a' ).getAttribute( 'href' );
			question = parseInt( new URL( href, BASE ).searchParams.get( 'question' ), 10 );
			assert( question > 0, 'question link' );
			await check( page, 'lesson questions panel (two questions)', LQ, { walk: 40, panel: true } );
			await check( page, 'lesson tools panel', '#ccap-builder-tools', { walk: 10, panel: true } );
		} );

		const ML = '#ccap-module-lessons';
		await step( 'module editor: move a lesson with the keyboard', async () => {
			await editor( page, BUILDER.module, ML );
			const before = await rowTitles( page, ML );
			assert( before.length >= 2, 'module has lessons' );
			const last = before.length - 1;
			await tabToMove( page, ML, last, 'Move up' );
			await page.keyboard.press( 'Enter' );
			const text = await waitStatus( page, ML, /moved to position/ );
			assert( text.includes( before[ last ] ) && text.includes( 'position ' + last + ' of ' + before.length ), text );
			await check( page, 'module lessons panel', ML, { walk: 30, panel: true } );
		} );

		const WRAP = '#wpbody-content .wrap';
		await step( 'question bank: new version, compare and duplicate with the keyboard', async () => {
			await page.goto( BASE + '/wp-admin/admin.php?page=course-captain-questions&action=edit&question=' + question );
			await page.locator( '#ccap-q-text' ).focus();
			await page.keyboard.press( 'End' );
			await page.keyboard.type( ' (überarbeitet)' );
			// "Save and publish" is the next button after "Save draft".
			await page.locator( '#ccap-question-form button[value="save_publish"]' ).focus();
			await Promise.all( [ page.waitForNavigation(), page.keyboard.press( 'Enter' ) ] );
			await page.locator( '.notice-success' ).first().waitFor();
			const compare = page.getByRole( 'link', { name: 'Compare version 1 with the newest version' } );
			await compare.focus();
			await Promise.all( [ page.waitForNavigation(), page.keyboard.press( 'Enter' ) ] );
			await page.locator( '#ccap-q-compare' ).waitFor();
			assert( /1 part changed/.test( await page.locator( WRAP ).innerText() ), 'one part changed' );
			await check( page, 'question editor with versions and compare', WRAP, { walk: 120 } );
			await page.getByRole( 'button', { name: 'Duplicate question' } ).focus();
			await Promise.all( [ page.waitForNavigation(), page.keyboard.press( 'Space' ) ] );
			assert( /Copy created as a draft/.test( await page.locator( WRAP ).innerText() ), 'duplicate created' );
			assert( new URL( page.url() ).searchParams.get( 'question' ) !== String( question ), 'editor of the copy' );
		} );

		await step( 'preview as learner from the lesson tools panel (Enter), jumps to the lesson', async () => {
			await editor( page, BUILDER.lesson, '#ccap-builder-tools' );
			const link = page.locator( '#ccap-builder-tools a', { hasText: 'Preview as learner' } ).first();
			await link.focus();
			await Promise.all( [ page.waitForNavigation(), page.keyboard.press( 'Enter' ) ] );
			assert( page.url().endsWith( '#ccap-pv-lesson-' + BUILDER.lesson ), 'anchor of the lesson: ' + page.url() );
			const lesson = page.locator( '#ccap-pv-lesson-' + BUILDER.lesson );
			await lesson.waitFor();
			assert( /2 questions in this lesson/.test( await lesson.innerText() ), 'questions of the lesson listed' );
			await check( page, 'preview as learner', WRAP, { walk: 60 } );
		} );
		assert( 0 === errors.length, 'no script errors: ' + errors.join( ' | ' ) );
	} catch ( e ) {
		results.push( 'FAIL ' + e.message );
		process.exitCode = 1;
		await shot( page, 'failure' );
	} finally {
		await browser.close();
		console.log( results.join( '\n' ) );
		console.log( 'axe-core: ' + ( AXE ? 'yes' : 'no (AXE_PATH not set)' ) + ', ' + report.where );
		if ( OUT ) {
			fs.writeFileSync( path.join( OUT, 'builder-a11y.json' ), JSON.stringify( Object.assign( report, { results } ), null, 2 ) );
		}
	}
} )();
