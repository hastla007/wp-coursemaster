// R2-07: author productivity and course change, measured with scripted reference flows on a
// live site (started by author-productivity.sh) in the browser of CCAP_E2E_BROWSER (default
// chromium). Every flow is done with the keyboard only (Tab/Shift+Tab to reach a control,
// Enter/Space to activate it, typing); an address is opened directly only where a person
// would pick a menu entry or a bookmark (counted as `direct`). action-meter.js counts the
// work per flow; the report compares it with the R1 baseline (`flow-author.js`, metered the
// same way by the runner) and with the thresholds in author-productivity-thresholds.json.
//
//   F1 template:  Course Manager creates a course from the template "Structured course",
//                 renames it, replaces the placeholder of the first lesson (module link →
//                 lesson link → canvas), goes back to the course and publishes it (revision 1).
//   F2 duplicate: duplicates the F1 course from the course list (row action), changes a lesson
//                 of the copy, publishes the copy (revision 1); then changes the lesson again
//                 and publishes the change with "Publish a new revision when saving"
//                 (revision 2, course change of a published course).
//   F3 questions: in a quiz lesson creates a question without a marked answer (slip: the
//                 panel says it is incomplete), completes it in the full editor (Save and
//                 publish, back to the lesson), creates a second question, moves it up with the
//                 keyboard; edits the second one (version 2), compares version 1, restores it
//                 as draft and publishes it again, duplicates the question. Reference (R1 path):
//                 the same question created in the full question editor of the question bank.
//   F4 notes:     learner tries to add an empty note (slip: error), writes two notes in two
//                 lessons, searches them on "My notes", deletes one.
//
// Per flow: wall time, page loads, direct opens, activations (≙ clicks), keystrokes (of them
// Tab), pointer actions (0 = keyboard only), validation messages seen (expected slips and
// unexpected ones), plugin focus stops without visible focus, and per screen DOM/field checks +
// axe-core (WCAG 2.0/2.1/2.2 A+AA) when AXE_PATH is set.
//
// Env: CCAP_E2E_URL, CCAP_E2E_PASS, CCAP_E2E_SETUP, CCAP_E2E_BUILDER, CCAP_E2E_OUT (report:
// productivity.json + productivity.md), CCAP_E2E_RUN (run number), CCAP_E2E_SHOTS (screenshots,
// first run only), AXE_PATH (optional).
const fs = require( 'fs' );
const path = require( 'path' );
const { launch, where, assert, login } = require( './lib' );
const { AXE, domChecks, fieldChecks, runAxe } = require( './a11y-checks' );
const meter = require( './action-meter' );

const BASE = process.env.CCAP_E2E_URL;
const OUT = process.env.CCAP_E2E_OUT || '';
const RUN = parseInt( process.env.CCAP_E2E_RUN || '1', 10 );
const SHOTS = 1 === RUN ? process.env.CCAP_E2E_SHOTS || '' : '';
const SETUP = JSON.parse( process.env.CCAP_E2E_SETUP || '{}' );
const BUILDER = JSON.parse( process.env.CCAP_E2E_BUILDER || '{}' );
const edit = ( id ) => BASE + '/wp-admin/post.php?post=' + id + '&action=edit';
const tag = 'R2-07 #' + RUN;

const report = { run: RUN, where: where(), axe: !! AXE, flows: {}, screens: {} };
let flow = null;

// ---------------------------------------------------------------------------------------------
// Keyboard helpers (all counted by the meter).

// Whether `target` (a Locator, also inside the canvas iframe) has the keyboard focus.
const focused = ( target ) => target.evaluate( ( el ) => {
	const d = el.ownerDocument;
	if ( d.activeElement !== el ) {
		return false;
	}
	const frame = d.defaultView.frameElement;
	return ! frame || frame.ownerDocument.activeElement === frame;
} ).catch( () => false );

// Plugin control under the focus without a visible focus indicator (recorded, not fatal here;
// the report lists them).
async function focusVisible( page ) {
	return page.evaluate( () => {
		const el = document.activeElement;
		if ( ! el || 'IFRAME' === el.tagName || el === document.body ) {
			return null;
		}
		// Plugin controls only (WordPress core's own controls are not part of this review).
		let own = false;
		for ( let n = el; n && n !== document.body; n = n.parentElement ) {
			if ( /^ccap/.test( n.id || '' ) || /(^|\s)ccap-/.test( n.className && n.className.baseVal === undefined ? n.className : '' ) ) {
				own = true;
				break;
			}
		}
		if ( ! own ) {
			return null;
		}
		const st = getComputedStyle( el );
		const ok = ( 'none' !== st.outlineStyle && parseFloat( st.outlineWidth ) > 0 ) || 'none' !== st.boxShadow;
		return ok ? null : el.tagName + ( el.id ? '#' + el.id : '' ) + ' "' + ( el.getAttribute( 'aria-label' ) || el.textContent || '' ).trim().slice( 0, 40 ) + '"';
	} ).catch( () => null );
}

// Tab (or Shift+Tab with back) until `target` has the focus; fails after `max` presses.
async function tabTo( page, target, opts ) {
	const o = Object.assign( { back: false, max: 160 }, opts || {} );
	await target.waitFor( { state: 'attached', timeout: 30000 } );
	for ( let i = 0; i <= o.max; i++ ) {
		if ( await focused( target ) ) {
			return i;
		}
		await page.keyboard.press( o.back ? 'Shift+Tab' : 'Tab' );
		const bad = await meter.quiet( () => focusVisible( page ) );
		if ( bad && ! flow.focus.includes( bad ) ) {
			flow.focus.push( bad );
		}
	}
	throw new Error( 'keyboard: ' + ( o.back ? 'Shift+Tab' : 'Tab' ) + ' did not reach ' + target );
}

// Activate the focused link/button that navigates; waits for the new page.
async function enterAndLoad( page, key ) {
	await Promise.all( [ page.waitForNavigation( { timeout: 60000 } ), page.keyboard.press( key || 'Enter' ) ] );
}

// Replace the text of the focused field/block (Ctrl+A, type).
async function replaceText( page, text ) {
	await page.keyboard.press( 'Control+A' );
	await page.keyboard.type( text );
}

// ---------------------------------------------------------------------------------------------
// Block editor.

async function editorReady( page, box ) {
	await page.getByRole( 'button', { name: 'Meta Boxes' } ).waitFor( { timeout: 60000 } );
	await meter.quiet( async () => {
		// The meta box pane is open for this author from the first visit on (the toggle's state is
		// a per-user preference; flow-author.js and builder-a11y.js open it the same way).
		const toggle = page.getByRole( 'button', { name: 'Meta Boxes' } );
		if ( 'true' !== ( await toggle.getAttribute( 'aria-expanded' ) ) ) {
			await toggle.press( 'Enter' );
		}
	} );
	if ( box ) {
		await page.locator( box ).waitFor( { timeout: 30000 } );
	}
	await page.waitForFunction( () => document.documentElement.classList.contains( 'ccap-reorder-js' ), null, { timeout: 30000 } ).catch( () => {} );
}

// Waits of a block editor save with meta boxes (post request, meta box form, panel refresh).
function saveWaits( page ) {
	return [
		page.waitForResponse( ( r ) => /wp\/v2\/|wp%2Fv2%2F/.test( r.url() ) && [ 'POST', 'PUT' ].includes( r.request().method() ), { timeout: 60000 } ),
		page.waitForResponse( ( r ) => r.url().includes( 'meta-box-loader=1' ), { timeout: 60000 } ),
		page.waitForResponse( ( r ) => r.url().includes( 'admin-ajax.php' ) && String( r.request().postData() || '' ).includes( 'ccap_editor_flash' ), { timeout: 60000 } ),
	];
}

async function settle( page, waits ) {
	const responses = await Promise.all( waits );
	assert( responses.every( ( r ) => r.status() < 400 ), 'save requests ok: ' + responses.map( ( r ) => r.status() ).join( ',' ) );
	await page.waitForTimeout( 400 );
	await observe( page );
}

// Ctrl+S in the editor (the post itself changed).
async function saveShortcut( page ) {
	const waits = saveWaits( page );
	await page.keyboard.press( 'Control+S' );
	await settle( page, waits );
}

const header = ( page, name ) => page.locator( '.editor-header__settings' ).getByRole( 'button', { name, exact: true } );

// "Save" (published post) or "Save draft" in the header, reached with Shift+Tab… from the
// current focus is long; a person goes to the top of the editor: Tab from the canvas title
// backwards is the short way. Here: Shift+Tab until the button.
async function saveButton( page, name ) {
	await tabTo( page, header( page, name ), { back: true } );
	const waits = saveWaits( page );
	await page.keyboard.press( 'Enter' );
	await settle( page, waits );
}

// Course editor: the publish panel names the published revision (the panel may sit in the
// hidden settings sidebar while the post-publish panel is shown).
async function published( page, n ) {
	await page.waitForFunction( ( t ) => ( ( document.querySelector( '#ccap-course-publish' ) || {} ).textContent || '' ).includes( t ), 'Published revision: ' + n, { timeout: 20000 } );
}

// Header "Publish" → publish panel → "Publish".
async function publishCourse( page ) {
	await tabTo( page, header( page, 'Publish' ), { back: true } );
	await page.keyboard.press( 'Enter' );
	const confirm = page.locator( '.editor-post-publish-panel' ).getByRole( 'button', { name: 'Publish', exact: true } );
	await confirm.waitFor( { timeout: 15000 } );
	await tabTo( page, confirm );
	const waits = saveWaits( page );
	await page.keyboard.press( 'Enter' );
	await settle( page, waits );
	// The post-publish panel keeps the focus; "Close panel" returns to the editor.
	const close = page.locator( '.editor-post-publish-panel' ).getByRole( 'button', { name: /^Close/ } ).first();
	await tabTo( page, close, { back: true } );
	await page.keyboard.press( 'Enter' );
	await page.locator( '.editor-post-publish-panel' ).waitFor( { state: 'detached', timeout: 10000 } );
}

const canvasTitle = ( page ) => page.frameLocator( 'iframe[name="editor-canvas"]' ).getByRole( 'textbox', { name: 'Add title' } );

// Title and the first paragraph of the post: Tab to the title (from the top), type, ArrowDown
// into the first block, replace its text.
async function rewritePost( page, title, body ) {
	await tabTo( page, canvasTitle( page ) );
	if ( title ) {
		await replaceText( page, title );
	}
	if ( body ) {
		await page.keyboard.press( 'End' );
		await page.keyboard.press( 'ArrowDown' );
		await replaceText( page, body );
	}
}

// ---------------------------------------------------------------------------------------------
// Observation and checks.

const ERROR_SELECTOR = '.components-notice.is-error, .notice-error, .ccap-error, [role=alert]';

// Validation and error messages on the page now (new ones are added to the flow).
async function observe( page ) {
	const texts = await meter.quiet( () => page.evaluate( ( sel ) => {
		const visible = ( el ) => !! ( el.offsetWidth || el.offsetHeight || el.getClientRects().length );
		const out = [];
		for ( const el of document.querySelectorAll( sel ) ) {
			// Without the screen reader prefix of block editor notices.
			const t = ( el.textContent || '' ).replace( /\s+/g, ' ' ).trim().replace( /^(Error|Success|Warning) notice\s*/, '' );
			if ( t && visible( el ) && ! out.includes( t ) ) {
				out.push( t.slice( 0, 220 ) );
			}
		}
		// Blockers of the course check (validation panel).
		for ( const li of document.querySelectorAll( '.ccap-validation li' ) ) {
			const t = li.textContent.replace( /\s+/g, ' ' ).trim();
			if ( /^Blocker/i.test( t ) ) {
				out.push( t.slice( 0, 220 ) );
			}
		}
		return out;
	}, ERROR_SELECTOR ).catch( () => [] ) );
	for ( const t of texts ) {
		if ( flow.seen.includes( t ) ) {
			continue;
		}
		flow.seen.push( t );
		( flow.expect.some( ( re ) => re.test( t ) ) ? flow.expected : flow.unexpected ).push( t );
	}
}

// DOM/field checks + axe of a screen (not counted; once per screen and run).
async function check( page, label, scope ) {
	await meter.quiet( async () => {
		const problems = await page.evaluate( domChecks, scope );
		problems.push( ...( await page.evaluate( fieldChecks, scope ) ).problems );
		problems.push( ...( await runAxe( page, scope ) ) );
		report.screens[ label ] = { flow: flow.name, scope, problems };
	} );
}

async function shot( page, name, locator ) {
	if ( ! SHOTS ) {
		return;
	}
	await meter.quiet( async () => {
		fs.mkdirSync( SHOTS, { recursive: true } );
		const file = path.join( SHOTS, name + '.png' );
		if ( locator ) {
			await locator.scrollIntoViewIfNeeded().catch( () => {} );
		}
		await page.screenshot( { path: file, fullPage: false } ).catch( () => {} );
	} );
}

// ---------------------------------------------------------------------------------------------
// Flows.

async function runFlow( page, name, expect, fn ) {
	flow = { name, expect, seen: [], expected: [], unexpected: [], focus: [], steps: [], ok: false };
	const count = meter.begin();
	const t0 = Date.now();
	const step = async ( label, f ) => {
		const s0 = Date.now();
		const before = Object.assign( {}, count );
		await f();
		flow.steps.push( { step: label, ms: Date.now() - s0, keys: count.keys - before.keys, activations: count.activations - before.activations } );
	};
	try {
		await fn( step );
		flow.ok = true;
	} catch ( e ) {
		flow.error = String( e.message || e ).split( '\n' )[ 0 ];
		await meter.quiet( () => page.screenshot( { path: path.join( OUT || '.', 'failure-' + name + '-run' + RUN + '.png' ) } ).catch( () => {} ) );
	}
	const ms = Date.now() - t0;
	report.flows[ name ] = Object.assign( { ok: flow.ok, error: flow.error || '', ms }, meter.snapshot(), {
		keyboard_only: flow.ok && 0 === count.pointer,
		expected_errors: flow.expected,
		unexpected_errors: flow.unexpected,
		focus_not_visible: flow.focus,
		steps: flow.steps,
	} );
	console.log( ( flow.ok ? 'ok   ' : 'FAIL ' ) + name + ' (' + ms + ' ms, ' + count.activations + ' activations, ' + count.keys + ' keys)' + ( flow.error ? ': ' + flow.error : '' ) );
	return flow.ok;
}

async function f1Template( page, state ) {
	return runFlow( page, 'F1-template', [], async ( step ) => {
		await step( 'templates page, "Create course" of "Structured course"', async () => {
			await page.goto( BASE + '/wp-admin/admin.php?page=course-captain-templates' );
			await check( page, 'Course templates', '#wpbody-content .wrap' );
			await shot( page, 'f1-templates' );
			await tabTo( page, page.getByRole( 'button', { name: 'Create course' } ).first() );
			await enterAndLoad( page );
			await editorReady( page, '#ccap-course-structure' );
			// D-1: the success message is visible in the block editor.
			await page.locator( '.components-notice.is-success', { hasText: 'created from the template' } ).waitFor( { timeout: 15000 } );
			state.f1 = await page.evaluate( () => window.wp.data.select( 'core/editor' ).getCurrentPostId() );
			await observe( page );
			await shot( page, 'f1-editor-after-template' );
		} );
		await step( 'rename the course, save (Ctrl+S)', async () => {
			await rewritePost( page, 'Projektstart (' + tag + ')' );
			await saveShortcut( page );
			await check( page, 'Course editor: modules panel', '#ccap-course-structure' );
			await check( page, 'Course editor: publish panel', '#ccap-course-publish' );
		} );
		await step( 'module link → first lesson → replace title and placeholder text, save', async () => {
			await tabTo( page, page.locator( '#ccap-course-structure a' ).first() );
			await enterAndLoad( page );
			await editorReady( page, '#ccap-module-lessons' );
			await check( page, 'Module editor: lessons panel', '#ccap-module-lessons' );
			await tabTo( page, page.locator( '#ccap-module-lessons tbody a' ).first() );
			await enterAndLoad( page );
			await editorReady( page, '#ccap-builder-tools' );
			await rewritePost( page, 'Worum es geht', 'Dieser Kurs zeigt, wie ein Projekt im Team startet.' );
			await saveShortcut( page );
			await check( page, 'Lesson editor: tools panel', '#ccap-builder-tools' );
		} );
		await step( 'back to the course (tools panel link), publish (revision 1)', async () => {
			await tabTo( page, page.locator( '#ccap-builder-tools a', { hasText: 'Edit course' } ).first() );
			await enterAndLoad( page );
			await editorReady( page, '#ccap-course-publish' );
			await publishCourse( page );
			await published( page, 1 );
		} );
	} );
}

async function f2Duplicate( page, state ) {
	const blocker = [];
	return runFlow( page, 'F2-duplicate', blocker, async ( step ) => {
		assert( state.f1 > 0, 'F1 course exists' );
		const changeLesson = async ( text ) => {
			await tabTo( page, page.locator( '#ccap-course-structure a', { hasText: 'Main part' } ) );
			await enterAndLoad( page );
			await editorReady( page, '#ccap-module-lessons' );
			await tabTo( page, page.locator( '#ccap-module-lessons tbody a' ).first() );
			await enterAndLoad( page );
			await editorReady( page, '#ccap-builder-tools' );
			await rewritePost( page, null, text );
			await saveShortcut( page );
			await tabTo( page, page.locator( '#ccap-builder-tools a', { hasText: 'Edit course' } ).first() );
			await enterAndLoad( page );
			await editorReady( page, '#ccap-course-publish' );
		};
		await step( 'course list, row action "Duplicate" of the F1 course', async () => {
			await page.goto( BASE + '/wp-admin/edit.php?post_type=ccap_course' );
			const link = page.locator( '#post-' + state.f1 + ' .ccap_duplicate_course a' );
			await tabTo( page, link );
			await shot( page, 'f2-course-list-duplicate', link );
			await check( page, 'Course list with "Duplicate"', '#the-list' );
			await enterAndLoad( page );
			await editorReady( page, '#ccap-course-structure' );
			await page.locator( '.components-notice.is-success', { hasText: 'duplicated as a draft' } ).waitFor( { timeout: 15000 } );
			state.f2 = await page.evaluate( () => window.wp.data.select( 'core/editor' ).getCurrentPostId() );
			assert( state.f2 !== state.f1, 'editor of the copy' );
			await observe( page );
		} );
		await step( 'change a lesson of the copy (module → lesson), back to the course', async () => {
			await changeLesson( 'Kopie: angepasster Text für die zweite Gruppe (' + tag + ').' );
		} );
		await step( 'publish the copy (revision 1)', async () => {
			await publishCourse( page );
			await published( page, 1 );
		} );
		await step( 'course change: lesson again, "Publish a new revision when saving", Save (revision 2)', async () => {
			await changeLesson( 'Korrigierter Text nach Rückmeldung (' + tag + ').' );
			await check( page, 'Course editor: draft changes and revisions', '#ccap-course-publish' );
			await shot( page, 'f2-course-change-panel', page.locator( '#ccap-course-publish' ) );
			await tabTo( page, page.locator( 'input[name=ccap_publish_revision]' ) );
			await page.keyboard.press( 'Space' );
			await saveButton( page, 'Save' );
			await published( page, 2 );
		} );
	} );
}

async function f3Questions( page, state ) {
	const LQ = '#ccap-lesson-questions';
	return runFlow( page, 'F3-questions', [ /not complete yet/ ], async ( step ) => {
		const quick = async ( text, answers ) => {
			await tabTo( page, page.locator( '#ccap-lq-new-text' ) );
			await page.keyboard.type( text );
			await page.keyboard.press( 'Tab' );
			for ( const [ i, a ] of answers.entries() ) {
				await page.keyboard.type( a );
				if ( i < answers.length - 1 ) {
					await page.keyboard.press( 'Enter' );
				}
			}
			await saveButton( page, 'Save' );
			await page.locator( LQ + ' [data-ccap-row]', { hasText: text } ).waitFor( { timeout: 15000 } );
		};
		const q1 = 'Welche Aussage über Meilensteine trifft zu? (' + tag + ')';
		const q2 = 'Wer legt die Projektziele fest? (' + tag + ')';
		await step( 'lesson editor: quick question without a marked answer (slip), message', async () => {
			await page.goto( edit( BUILDER.lesson ) );
			await editorReady( page, LQ );
			await check( page, 'Lesson editor: questions panel (empty)', LQ );
			await quick( q1, [ 'Sie markieren wichtige Zwischenergebnisse', 'Sie ersetzen den Zeitplan' ] );
			assert( flow.expected.length > 0, 'incomplete question reported' );
			assert( /do not see it yet/.test( await page.locator( LQ + ' [data-ccap-row]', { hasText: q1 } ).innerText() ), 'draft in the list' );
		} );
		await step( 'complete it in the full editor (mark the answer, Save and publish), back to the lesson', async () => {
			await tabTo( page, page.locator( LQ + ' [data-ccap-row] a', { hasText: q1 } ) );
			await enterAndLoad( page );
			await page.locator( '#ccap-question-form' ).waitFor();
			await check( page, 'Question editor', '#wpbody-content .wrap' );
			await tabTo( page, page.locator( '#ccap-question-form input[type=checkbox][name*="correct"], #ccap-question-form input[type=radio][name*="correct"]' ).first() );
			await page.keyboard.press( 'Space' );
			await tabTo( page, page.locator( '#ccap-question-form button[value="save_publish"]' ) );
			await enterAndLoad( page );
			await observe( page );
			await page.locator( '.notice-success' ).first().waitFor();
			await tabTo( page, page.locator( '#wpbody-content a', { hasText: /Back to the editor you came from/ } ).first() );
			await enterAndLoad( page );
			await editorReady( page, LQ );
			assert( ! /do not see it yet/.test( await page.locator( LQ + ' [data-ccap-row]', { hasText: q1 } ).innerText() ), 'question 1 published' );
		} );
		await step( 'second question by typing (quick form), saved', async () => {
			await quick( q2, [ '*Das Projektteam mit der Auftraggeberin', 'Nur die Projektleitung' ] );
			assert( ! /do not see it yet/.test( await page.locator( LQ + ' [data-ccap-row]', { hasText: q2 } ).innerText() ), 'question 2 published' );
		} );
		await step( 'question 2 moved up with the keyboard, saved', async () => {
			await tabTo( page, page.locator( LQ + ' [data-ccap-row]', { hasText: q2 } ).getByRole( 'button', { name: /^Move up/ } ) );
			await page.keyboard.press( 'Enter' );
			await page.waitForFunction( ( b ) => /moved to position 1/.test( ( document.querySelector( b + ' [data-ccap-reorder-status]' ) || {} ).textContent || '' ), LQ, { timeout: 5000 } );
			await saveButton( page, 'Save' );
			await page.waitForFunction( ( [ b, t ] ) => ( ( document.querySelector( b + ' [data-ccap-row]' ) || {} ).textContent || '' ).includes( t ), [ LQ, 'Projektziele' ], { timeout: 15000 } );
			await check( page, 'Lesson editor: questions panel (two questions)', LQ );
			await shot( page, 'f3-lesson-questions', page.locator( LQ ) );
		} );
		await step( 'edit question 2 (version 2), compare version 1, restore it as draft, publish', async () => {
			await tabTo( page, page.locator( LQ + ' [data-ccap-row] a', { hasText: q2 } ) );
			await enterAndLoad( page );
			await tabTo( page, page.locator( '#ccap-q-text' ) );
			await page.keyboard.press( 'End' );
			await page.keyboard.type( ' – mit Begründung' );
			await tabTo( page, page.locator( '#ccap-question-form button[value="save_publish"]' ) );
			await enterAndLoad( page );
			await observe( page );
			await tabTo( page, page.getByRole( 'link', { name: 'Compare version 1 with the newest version' } ) );
			await enterAndLoad( page );
			await page.locator( '#ccap-q-compare' ).waitFor();
			assert( /1 part changed/.test( await page.locator( '#wpbody-content .wrap' ).innerText() ), 'one part changed' );
			await check( page, 'Question editor: versions and compare', '#wpbody-content .wrap' );
			await shot( page, 'f3-question-compare', page.locator( '#ccap-q-compare' ) );
			await tabTo( page, page.getByRole( 'button', { name: 'Restore version 1 as draft' } ) );
			await enterAndLoad( page );
			await observe( page );
			await page.locator( '.notice-success', { hasText: 'older version is now the draft' } ).waitFor();
			await tabTo( page, page.locator( '#ccap-question-form button[value="save_publish"]' ) );
			await enterAndLoad( page );
			await observe( page );
			await page.locator( '.notice-success' ).first().waitFor();
		} );
		await step( 'duplicate the question', async () => {
			await tabTo( page, page.getByRole( 'button', { name: 'Duplicate question' } ) );
			await enterAndLoad( page, 'Space' );
			await page.locator( '.notice-success', { hasText: 'Copy created as a draft' } ).waitFor();
		} );
	} );
}

// Reference: the same question created in the full editor of the question bank (path before
// R2-04: no quick form in the lesson; attaching to the lesson was not possible there at all).
async function f3Reference( page ) {
	return runFlow( page, 'F3-reference-full-editor', [], async ( step ) => {
		await step( 'question bank → new question → type, module, text, two answers, mark correct, Save and publish', async () => {
			await page.goto( BASE + '/wp-admin/admin.php?page=course-captain-questions&action=new&module=' + BUILDER.module );
			// Step 1 of 2: kind of question (radio group: Tab into it, Space selects the first type).
			await tabTo( page, page.getByRole( 'radio' ).first() );
			await page.keyboard.press( 'Space' );
			await tabTo( page, page.getByRole( 'button', { name: /^Next/ } ) );
			await enterAndLoad( page );
			await page.locator( '#ccap-question-form' ).waitFor();
			await tabTo( page, page.locator( '#ccap-q-text' ) );
			await page.keyboard.type( 'Wer legt die Projektziele fest? (' + tag + ', Referenz)' );
			const answers = page.locator( '#ccap-question-form input[type=text][name^="answers["]' );
			for ( const [ i, a ] of [ 'Das Projektteam mit der Auftraggeberin', 'Nur die Projektleitung' ].entries() ) {
				await tabTo( page, answers.nth( i ) );
				await page.keyboard.type( a );
			}
			await tabTo( page, page.locator( '#ccap-question-form input[type=checkbox][name*="correct"], #ccap-question-form input[type=radio][name*="correct"]' ).first() );
			await page.keyboard.press( 'Space' );
			await tabTo( page, page.locator( '#ccap-question-form button[value="save_publish"]' ) );
			await enterAndLoad( page );
			await observe( page );
			await page.locator( '.notice-success' ).first().waitFor();
		} );
	} );
}

async function f4Notes( page ) {
	const lesson = ( id ) => BASE + '/?course_captain_app=' + encodeURIComponent( 'kurs/' + SETUP.course_a_uid + '/lektion/' + id );
	return runFlow( page, 'F4-notes', [ /The note is empty/ ], async ( step ) => {
		const add = async ( text ) => {
			await tabTo( page, page.locator( '#ccap-note-new' ) );
			if ( text ) {
				await page.keyboard.type( text );
			}
			await tabTo( page, page.getByRole( 'button', { name: 'Add note' } ) );
			await enterAndLoad( page );
			await observe( page );
		};
		await step( 'lesson 1: "Add note" with an empty field (slip), then a note', async () => {
			await page.goto( lesson( SETUP.lesson_a_01 ) );
			await check( page, 'Lesson page: notes panel (empty)', '.ccap-notes' );
			await add( '' );
			assert( flow.expected.length > 0, 'empty note reported' );
			await add( 'Meilenstein-Plan bis Freitag mit dem Team abstimmen (' + tag + ')' );
			await page.locator( '.ccap-note-list li', { hasText: tag } ).first().waitFor();
			await check( page, 'Lesson page: notes panel (one note)', '.ccap-notes' );
			await shot( page, 'f4-lesson-notes', page.locator( '.ccap-notes' ) );
		} );
		await step( 'next lesson (link "Next"), second note', async () => {
			await tabTo( page, page.getByRole( 'link', { name: /^Next:/ } ) );
			await enterAndLoad( page );
			await add( 'Rückfrage zur Rollenverteilung notieren (' + tag + ')' );
		} );
		await step( '"All my notes and search": search, open result count', async () => {
			await tabTo( page, page.getByRole( 'link', { name: 'All my notes and search' } ) );
			await enterAndLoad( page );
			const field = page.getByRole( 'searchbox' ).or( page.locator( 'input[name=ccap_q]' ) ).first();
			await tabTo( page, field );
			await page.keyboard.type( 'Meilenstein' );
			await enterAndLoad( page );
			assert( /\d+ notes? found/.test( await page.locator( 'main' ).innerText() ), 'result count announced' );
			await page.locator( 'main article', { hasText: 'Meilenstein-Plan bis Freitag mit dem Team abstimmen (' + tag + ')' } ).waitFor();
			await check( page, 'My notes: search result', 'main' );
			await shot( page, 'f4-my-notes-search' );
		} );
		await step( 'delete the found note ("Delete this note" → "Delete note")', async () => {
			const article = page.locator( 'main article', { hasText: tag } ).first();
			await tabTo( page, article.locator( 'summary', { hasText: 'Delete this note' } ) );
			await page.keyboard.press( 'Enter' );
			await tabTo( page, article.getByRole( 'button', { name: 'Delete note' } ) );
			await enterAndLoad( page );
			await observe( page );
			await page.locator( '[role=status]', { hasText: 'deleted' } ).waitFor();
		} );
	} );
}

( async () => {
	const browser = await launch();
	const context = await browser.newContext( { viewport: { width: 1280, height: 860 } } );
	const page = meter.attach( await context.newPage() );
	const errors = [];
	page.on( 'pageerror', ( e ) => errors.push( String( e.stack || e ).split( '\n' )[ 0 ] ) );
	page.on( 'dialog', ( d ) => {
		report.dialogs = ( report.dialogs || [] ).concat( d.message() );
		d.dismiss().catch( () => {} );
	} );
	const state = {};
	let ok = true;
	try {
		await meter.quiet( () => login( page, 'cc_e2e_author' ) );
		ok = ( await f1Template( page, state ) ) && ok;
		ok = ( await f2Duplicate( page, state ) ) && ok;
		ok = ( await f3Questions( page, state ) ) && ok;
		ok = ( await f3Reference( page ) ) && ok;
		await meter.quiet( async () => {
			await context.clearCookies();
			await login( page, 'cc_e2e_mia' );
		} );
		ok = ( await f4Notes( page ) ) && ok;
	} catch ( e ) {
		ok = false;
		report.error = String( e.message || e );
		console.log( 'FAIL ' + report.error );
	} finally {
		report.page_errors = errors.filter( ( e ) => /course-captain/.test( e ) );
		report.core_page_errors = [ ...new Set( errors ) ].length;
		await browser.close();
	}
	const problems = Object.entries( report.screens ).filter( ( [ , s ] ) => s.problems.length );
	for ( const [ label, s ] of problems ) {
		console.log( 'a11y ' + label + ': ' + s.problems.join( '; ' ) );
	}
	console.log( 'screens checked: ' + Object.keys( report.screens ).length + ', with findings: ' + problems.length + ', axe-core: ' + ( AXE ? 'yes' : 'no (AXE_PATH not set)' ) );
	if ( OUT ) {
		fs.writeFileSync( path.join( OUT, 'productivity-run' + RUN + '.json' ), JSON.stringify( report, null, 1 ) );
	}
	process.exitCode = ok && 0 === problems.length && 0 === report.page_errors.length ? 0 : 1;
} )();
