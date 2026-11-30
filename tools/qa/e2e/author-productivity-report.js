// R2-07: report of author-productivity.sh. Reads the runs (productivity-run<N>.json), the R1
// baseline (baseline-r1/meter.json + timings.jsonl of flow-author.js), compares the medians
// with author-productivity-thresholds.json and writes productivity.md / productivity.json to
// the results directory. Exit code 1 when a threshold is exceeded, a flow failed, an
// unexpected validation message appeared, a flow needed the pointer, or a screen has
// accessibility findings.
//
// Usage: node author-productivity-report.js <results dir>
const fs = require( 'fs' );
const path = require( 'path' );

const OUT = process.argv[ 2 ];
const LIMITS = JSON.parse( fs.readFileSync( path.join( __dirname, 'author-productivity-thresholds.json' ), 'utf8' ) );
const runs = fs.readdirSync( OUT ).filter( ( f ) => /^productivity-run\d+\.json$/.test( f ) ).sort().map( ( f ) => JSON.parse( fs.readFileSync( path.join( OUT, f ), 'utf8' ) ) );
if ( ! runs.length ) {
	console.log( 'no runs in ' + OUT );
	process.exit( 1 );
}

const median = ( list ) => {
	const s = [ ...list ].sort( ( a, b ) => a - b );
	if ( ! s.length ) {
		return null;
	}
	return s.length % 2 ? s[ ( s.length - 1 ) / 2 ] : ( s[ s.length / 2 - 1 ] + s[ s.length / 2 ] ) / 2;
};
const KEYS = [ 'ms', 'loads', 'direct', 'activations', 'keys', 'tabs', 'typed', 'pointer' ];
const names = [ ...new Set( runs.flatMap( ( r ) => Object.keys( r.flows ) ) ) ];
const flows = {};
const failures = [];
for ( const name of names ) {
	const all = runs.map( ( r ) => r.flows[ name ] ).filter( Boolean );
	const ok = all.filter( ( f ) => f.ok );
	const m = Object.fromEntries( KEYS.map( ( k ) => [ k, median( ok.map( ( f ) => f[ k ] ) ) ] ) );
	const steps = {};
	for ( const f of ok ) {
		for ( const s of f.steps ) {
			( steps[ s.step ] = steps[ s.step ] || [] ).push( s );
		}
	}
	flows[ name ] = Object.assign( m, {
		runs: all.length,
		ok: ok.length,
		success_rate: all.length ? ok.length / all.length : 0,
		errors: all.filter( ( f ) => ! f.ok ).map( ( f ) => f.error ),
		expected_per_run: median( all.map( ( f ) => f.expected_errors.length ) ),
		expected_texts: [ ...new Set( all.flatMap( ( f ) => f.expected_errors ) ) ],
		unexpected: [ ...new Set( all.flatMap( ( f ) => f.unexpected_errors ) ) ],
		keyboard_only: ok.length > 0 && ok.every( ( f ) => f.keyboard_only ),
		focus_not_visible: [ ...new Set( all.flatMap( ( f ) => f.focus_not_visible ) ) ],
		steps: Object.entries( steps ).map( ( [ step, list ] ) => ( { step, ms: median( list.map( ( s ) => s.ms ) ), keys: median( list.map( ( s ) => s.keys ) ), activations: median( list.map( ( s ) => s.activations ) ) } ) ),
	} );
	const f = flows[ name ];
	const lim = ( LIMITS.flows || {} )[ name ];
	if ( f.ok < f.runs ) {
		failures.push( name + ': ' + ( f.runs - f.ok ) + ' of ' + f.runs + ' runs failed (' + f.errors.join( ' | ' ) + ')' );
	}
	if ( f.unexpected.length ) {
		failures.push( name + ': unexpected messages: ' + f.unexpected.join( ' | ' ) );
	}
	if ( ! f.keyboard_only ) {
		failures.push( name + ': not completed with the keyboard only' );
	}
	if ( f.focus_not_visible.length ) {
		failures.push( name + ': plugin controls without visible focus: ' + f.focus_not_visible.join( ', ' ) );
	}
	if ( lim && f.ok ) {
		for ( const [ k, max ] of Object.entries( lim ) ) {
			const key = k.replace( /^max_/, '' );
			if ( null !== f[ key ] && f[ key ] > max ) {
				failures.push( name + ': ' + key + ' ' + f[ key ] + ' > threshold ' + max );
			}
		}
	}
}
const screens = {};
for ( const r of runs ) {
	for ( const [ label, s ] of Object.entries( r.screens ) ) {
		screens[ label ] = screens[ label ] || { flow: s.flow, problems: [] };
		for ( const p of s.problems ) {
			if ( ! screens[ label ].problems.includes( p ) ) {
				screens[ label ].problems.push( p );
			}
		}
	}
}
for ( const [ label, s ] of Object.entries( screens ) ) {
	if ( s.problems.length ) {
		failures.push( 'a11y ' + label + ': ' + s.problems.join( '; ' ) );
	}
}
const pageErrors = [ ...new Set( runs.flatMap( ( r ) => r.page_errors || [] ) ) ];
if ( pageErrors.length ) {
	failures.push( 'plugin script errors: ' + pageErrors.join( ' | ' ) );
}

// R1 baseline: flow-author.js (Flow 1, course built from scratch), metered the same way.
let baseline = null;
const bdir = path.join( OUT, 'baseline-r1' );
if ( fs.existsSync( path.join( bdir, 'meter.json' ) ) ) {
	const meter = JSON.parse( fs.readFileSync( path.join( bdir, 'meter.json' ), 'utf8' ) );
	const lines = fs.existsSync( path.join( bdir, 'timings.jsonl' ) ) ? fs.readFileSync( path.join( bdir, 'timings.jsonl' ), 'utf8' ).trim().split( '\n' ).filter( Boolean ).map( ( l ) => JSON.parse( l ) ) : [];
	const author = lines.filter( ( l ) => 'flow1-author' === l.flow );
	baseline = Object.assign( {}, meter, {
		ms: author.reduce( ( a, l ) => a + l.ms, 0 ),
		steps: author.length,
		complete: author.some( ( l ) => /published as revision 1/.test( l.step ) ),
	} );
}

const s1 = ( ms ) => null === ms ? '–' : ( ms / 1000 ).toFixed( 1 ).replace( '.', ',' );
const n = ( v ) => null === v || undefined === v ? '–' : String( Math.round( v * 10 ) / 10 ).replace( '.', ',' );
const pct = ( a, b ) => ( a && b ? Math.round( ( 1 - a / b ) * 100 ) + ' %' : '–' );
const lines = [
	'# R2-07 · Autoren-Referenzflows – Ergebnis',
	'',
	'Läufe: ' + runs.length + ' · Browser: ' + runs[ 0 ].where + ' · axe-core: ' + ( runs[ 0 ].axe ? 'ja' : 'nein (AXE_PATH fehlt)' ) + ' · Werte: Median der erfolgreichen Läufe',
	'',
	'| Flow | erfolgreich | Zeit (s) | Seitenaufrufe | Direktaufrufe | Aktivierungen (≙ Klicks) | Tasten gesamt | davon Tab | getippte Zeichen | Zeigeraktionen | erwartete Meldungen (Fehlgriff) | unerwartete Meldungen | nur Tastatur |',
	'|---|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---|',
	...Object.entries( flows ).map( ( [ name, f ] ) => '| ' + name + ' | ' + f.ok + '/' + f.runs + ' | ' + s1( f.ms ) + ' | ' + n( f.loads ) + ' | ' + n( f.direct ) + ' | ' + n( f.activations ) + ' | ' + n( f.keys ) + ' | ' + n( f.tabs ) + ' | ' + n( f.typed ) + ' | ' + n( f.pointer ) + ' | ' + n( f.expected_per_run ) + ' | ' + f.unexpected.length + ' | ' + ( f.keyboard_only ? 'ja' : 'nein' ) + ' |' ),
];
if ( baseline ) {
	lines.push( '| R1-Basis: flow-author.js (Kurs von Grund auf, 3 Module/10 Lektionen) | ' + ( baseline.complete ? '1/1' : '0/1' ) + ' | ' + s1( baseline.ms ) + ' | ' + n( baseline.loads ) + ' | ' + n( baseline.direct ) + ' | ' + n( baseline.activations ) + ' | ' + n( baseline.keys ) + ' | ' + n( baseline.tabs ) + ' | ' + n( baseline.typed ) + ' | ' + n( baseline.pointer ) + ' | – | – | nein (Zeiger) |' );
}
lines.push( '' );
if ( baseline && flows[ 'F1-template' ] ) {
	const f = flows[ 'F1-template' ];
	lines.push( '**Vorlage statt Neuaufbau (F1 gegen R1-Flow 1):** Zeit −' + pct( f.ms, baseline.ms ) + ', Aktivierungen −' + pct( f.activations, baseline.activations ) + ', Seitenaufrufe −' + pct( f.loads, baseline.loads ) + ' bis zum veröffentlichten Kurs (Revision 1).', '' );
}
const f3 = flows[ 'F3-questions' ];
const ref = flows[ 'F3-reference-full-editor' ];
if ( f3 && ref && ref.steps.length ) {
	const quick = f3.steps.find( ( s ) => /quick form/.test( s.step ) );
	const full = ref.steps[ 0 ];
	if ( quick ) {
		lines.push( '**Frage in der Lektion (Schnellanlage) gegen vollen Frageneditor (R1-Weg):** ' + n( quick.keys ) + ' gegen ' + n( full.keys ) + ' Tasten, ' + n( quick.activations ) + ' gegen ' + n( full.activations ) + ' Aktivierungen, ' + s1( quick.ms ) + ' gegen ' + s1( full.ms ) + ' s; die Schnellanlage hängt die Frage zugleich an die Lektion (im R1-Weg nicht möglich).', '' );
	}
}
lines.push( '## Schritte (Median)', '' );
for ( const [ name, f ] of Object.entries( flows ) ) {
	lines.push( '**' + name + '**', '', '| Schritt | Zeit (s) | Tasten | Aktivierungen |', '|---|---:|---:|---:|', ...f.steps.map( ( s ) => '| ' + s.step + ' | ' + s1( s.ms ) + ' | ' + n( s.keys ) + ' | ' + n( s.activations ) + ' |' ), '' );
	if ( f.expected_texts.length ) {
		lines.push( 'Erwartete Meldungen: ' + f.expected_texts.map( ( t ) => '„' + t + '“' ).join( '; ' ), '' );
	}
}
lines.push( '## Barrierefreiheit (Bildschirme)', '', '| Bildschirm | Flow | Befunde |', '|---|---|---|', ...Object.entries( screens ).map( ( [ label, s ] ) => '| ' + label + ' | ' + s.flow + ' | ' + ( s.problems.length ? s.problems.join( '; ' ) : '0' ) + ' |' ), '' );
lines.push( '## Schwellen', '', failures.length ? 'NICHT eingehalten:\n\n' + failures.map( ( f ) => '- ' + f ).join( '\n' ) : 'Alle Schwellen eingehalten (author-productivity-thresholds.json), alle Flows erfolgreich, keine unerwarteten Meldungen, nur Tastatur, 0 A11y-Befunde.', '' );
const md = lines.join( '\n' );
fs.writeFileSync( path.join( OUT, 'productivity.md' ), md );
fs.writeFileSync( path.join( OUT, 'productivity.json' ), JSON.stringify( { runs: runs.length, where: runs[ 0 ].where, axe: runs[ 0 ].axe, flows, baseline, screens, failures }, null, 1 ) );
console.log( md );
process.exitCode = failures.length ? 1 : 0;
