/**
 * Unit and integration tests for the CodeVitals posting tool.
 *
 * CodeVitals is append-only with no rollback, so these tests pin the contract
 * that keeps bad data out: checkSanityRange must fail closed on anything it
 * cannot positively confirm is in range, postToCodeVitals must not let a
 * rejected value into the payload, and the CLI must actually run when invoked
 * directly (even from a path with a space). Run with `pnpm test:unit`
 * (node's built-in runner — no Docker, no token, no network).
 */

import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { inspect } from 'node:util';
import {
	buildSummary,
	finalizeMeasurement,
	parseServerTiming,
	resolveResultsGit,
	assertCaptureComplete,
	assertExpectedUrl,
	assertResourceCountSettled,
	isStuckSettingsProbe,
	settleOrThrow,
	trackPendingRequests,
	summarizeResources,
	waitForResourceCountIdle,
} from './measure-lcp.js';
import {
	checkSanityRange,
	dashboardDeltas,
	exitCodeForError,
	extractScenarioMetrics,
	isDirectInvocation,
	pairedCommitTimestampMs,
	postToCodeVitals,
	redactToken,
	REGISTERED_CODEVITALS_KEYS,
	resolveDedupEnabled,
	resolvePostTimestamp,
	VALIDATION_FAILED_EXIT_CODE,
} from './post-to-codevitals.js';
import {
	getGitInfo,
	resolveCommitTimestampEnv,
	shouldFailBuildOnPostError,
} from './run-performance-tests.js';
import { DASHBOARD_DELTA_METRICS, SANITY_RANGES, SCENARIOS } from './scenarios.js';

const SCRIPTS_DIR = path.dirname( fileURLToPath( import.meta.url ) );
const LCP_KEY = 'wp-admin-dashboard-connection-sim-largestContentfulPaint';
const TTFB_KEY = 'wp-admin-dashboard-connection-sim-timeToFirstByte';
const FCP_KEY = 'wp-admin-dashboard-connection-sim-firstContentfulPaint';
const FORMS_LCP_KEY = 'forms-responses-connection-sim-largestContentfulPaint';
const FORMS_TTFB_KEY = 'forms-responses-connection-sim-timeToFirstByte';
const FORMS_FCP_KEY = 'forms-responses-connection-sim-firstContentfulPaint';
const FORMS_DECODED_KEY = 'forms-responses-connection-sim-decodedBytesKB';
const MJ_LCP_KEY = 'my-jetpack-connection-sim-largestContentfulPaint';
const MJ_TTFB_KEY = 'my-jetpack-connection-sim-timeToFirstByte';
const MJ_FCP_KEY = 'my-jetpack-connection-sim-firstContentfulPaint';
const MJ_DECODED_KEY = 'my-jetpack-connection-sim-decodedBytesKB';
const FORMS_TBT_KEY = 'forms-responses-connection-sim-loadBlockingTime-staging';
const MJ_TBT_KEY = 'my-jetpack-connection-sim-loadBlockingTime-staging';

/**
 * Build the nested per-field summary the multi-metric jetpackConnected scenario reads.
 * The poster reads summary.<field>.median for each metrics-array entry; the flat
 * top-level `median` mirrors LCP for the legacy metricKey path and older readers.
 */
function jetpackSummary( { lcp = 120, ttfb = 150, fcp = 400 } = {} ) {
	return {
		decodedBytesKB: { median: 4210 },
		tbt: { median: 0 },
		wpTotal: { median: 100 },
		wpMemoryUsage: { median: 20971520 },
		wpDbQueries: { median: 42 },
		median: lcp, // flat LCP mirror (backward-compat)
		lcp: { median: lcp },
		ttfb: { median: ttfb },
		fcp: { median: fcp },
	};
}

function formsSummary( { lcp = 300, ttfb = 200, fcp = 500, decodedBytesKB = 8229, tbt = 0 } = {} ) {
	return {
		wpTotal: { median: 100 },
		wpMemoryUsage: { median: 20971520 },
		wpDbQueries: { median: 42 },
		median: lcp,
		lcp: { median: lcp },
		ttfb: { median: ttfb },
		fcp: { median: fcp },
		decodedBytesKB: { median: decodedBytesKB },
		tbt: { median: tbt },
	};
}

function myJetpackSummary( {
	lcp = 640,
	ttfb = 220,
	fcp = 560,
	decodedBytesKB = 5860,
	tbt = 0,
} = {} ) {
	return {
		wpTotal: { median: 100 },
		wpMemoryUsage: { median: 20971520 },
		wpDbQueries: { median: 42 },
		median: lcp,
		lcp: { median: lcp },
		ttfb: { median: ttfb },
		fcp: { median: fcp },
		decodedBytesKB: { median: decodedBytesKB },
		tbt: { median: tbt },
	};
}

/**
 * Write a results fixture and return its path. `median` is the LCP median (kept as the
 * first positional arg so existing single-arg call sites read the same); TTFB and FCP
 * default to in-range values so the two new metrics post cleanly unless overridden. Pass
 * `forms` and/or `myJetpack` (objects of field overrides) to also include those measurements;
 * omit both and only `jetpackConnected` is written, exactly as before.
 */
function writeResults(
	median,
	{
		ttfb = 150,
		fcp = 400,
		hash = 'testhash',
		branch = 'trunk',
		forms = null,
		myJetpack = null,
	} = {}
) {
	const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'cv-results-' ) );
	const file = path.join( dir, 'results.json' );
	const measurements = {
		jetpackConnected: { summary: jetpackSummary( { lcp: median, ttfb, fcp } ) },
	};
	if ( forms ) {
		measurements.formsResponses = { summary: formsSummary( forms ) };
	}
	if ( myJetpack ) {
		measurements.myJetpack = { summary: myJetpackSummary( myJetpack ) };
	}
	fs.writeFileSync( file, JSON.stringify( { git: { hash, branch }, measurements } ) );
	return file;
}

/** Run a function with console output suppressed to keep test output readable. */
async function silenced( fn ) {
	const orig = { log: console.log, error: console.error, warn: console.warn };
	console.log = () => {};
	console.error = () => {};
	console.warn = () => {};
	try {
		return await fn();
	} finally {
		Object.assign( console, orig );
	}
}

// --- checkSanityRange (the guard) ---

test( 'in-range typed value passes', () => {
	assert.equal( checkSanityRange( 'lcp', 120 ).ok, true );
} );

test( 'range boundaries are inclusive', () => {
	assert.equal( checkSanityRange( 'lcp', 100 ).ok, true ); // min
	assert.equal( checkSanityRange( 'lcp', 60000 ).ok, true ); // max
} );

test( 'out-of-range value is rejected', () => {
	assert.equal( checkSanityRange( 'lcp', 99 ).ok, false ); // below min
	assert.equal( checkSanityRange( 'lcp', 60001 ).ok, false ); // above max
} );

test( 'decodedBytesKB range is enforced at its boundaries', () => {
	// The range VALUES (1000/51200) are data, not shared logic: a transposed or mistyped bound
	// passes every field-agnostic checkSanityRange test above yet ships silently to the
	// append-only store. Pin this metric's own boundaries so a wrong bound fails a test instead.
	assert.equal( checkSanityRange( 'decodedBytesKB', 1000 ).ok, true ); // min, inclusive
	assert.equal( checkSanityRange( 'decodedBytesKB', 51200 ).ok, true ); // max, inclusive
	assert.equal( checkSanityRange( 'decodedBytesKB', 999 ).ok, false ); // below min
	assert.equal( checkSanityRange( 'decodedBytesKB', 51201 ).ok, false ); // above max
	assert.equal( checkSanityRange( 'decodedBytesKB', 8229 ).ok, true ); // the measured value
} );

test( 'a typed metric with no range row fails closed (typo / forgotten row)', () => {
	assert.equal( checkSanityRange( 'lcpp', 120 ).ok, false ); // typo
	assert.equal( checkSanityRange( 'LCP', 120 ).ok, false ); // case mismatch, lookup is exact
} );

test( 'a type naming an inherited Object property fails closed, not posted unchecked', () => {
	// SANITY_RANGES is a plain object, so SANITY_RANGES.constructor (and toString/valueOf/
	// hasOwnProperty) is a truthy inherited value with undefined min/max. A plain `! range`
	// check would let it through and the value would post unchecked. The lookup must be
	// own-property-only.
	assert.equal( checkSanityRange( 'constructor', 999999 ).ok, false );
	assert.equal( checkSanityRange( 'toString', 999999 ).ok, false );
	assert.equal( checkSanityRange( 'valueOf', 999999 ).ok, false );
	assert.equal( checkSanityRange( 'hasOwnProperty', 999999 ).ok, false );
} );

test( 'non-finite values are rejected, including on min-0 ranges', () => {
	assert.equal( checkSanityRange( 'tbt', null ).ok, false ); // null coerces to 0; must not pass
	assert.equal( checkSanityRange( 'cls', null ).ok, false );
	assert.equal( checkSanityRange( 'lcp', NaN ).ok, false );
	assert.equal( checkSanityRange( 'lcp', Infinity ).ok, false );
	assert.equal( checkSanityRange( 'lcp', undefined ).ok, false );
} );

test( 'numeric strings are rejected rather than posted as strings', () => {
	assert.equal( checkSanityRange( 'lcp', '120' ).ok, false );
} );

test( 'a finite untyped legacy entry passes unchecked', () => {
	assert.equal( checkSanityRange( undefined, 999999 ).ok, true );
} );

test( 'a non-finite value is rejected even for an untyped legacy entry', () => {
	assert.equal( checkSanityRange( undefined, null ).ok, false );
	assert.equal( checkSanityRange( undefined, NaN ).ok, false );
} );

// --- extractScenarioMetrics ---

test( 'explicit metricKey yields one typed entry', () => {
	const entries = extractScenarioMetrics(
		{ metricKey: 'wp-admin-lcp', metricType: 'lcp' },
		{ median: 120 }
	);
	assert.deepEqual( entries, [ { key: 'wp-admin-lcp', value: 120, type: 'lcp' } ] );
} );

test( 'legacy prefix yields five untyped entries', () => {
	const entries = extractScenarioMetrics(
		{ metricPrefix: 'bar' },
		{ median: 1, mean: 2, min: 3, max: 4, stdDev: 5 }
	);
	assert.equal( entries.length, 5 );
	assert.deepEqual( entries[ 0 ], { key: 'bar_ms', value: 1 } );
	assert.equal(
		entries.every( e => e.type === undefined ),
		true
	);
} );

// --- extractScenarioMetrics: the metrics array path ---

test( 'a metrics array yields one typed entry per element, each from its own summary field', () => {
	const entries = extractScenarioMetrics(
		{
			key: 'multi',
			metrics: [
				{ field: 'lcp', codevitalsKey: 'k-lcp', type: 'lcp' },
				{ field: 'ttfb', codevitalsKey: 'k-ttfb', type: 'ttfb' },
				{ field: 'fcp', codevitalsKey: 'k-fcp', type: 'fcp' },
			],
		},
		{
			median: 120, // flat mirror — must NOT be read by the array path
			lcp: { median: 120 },
			ttfb: { median: 150 },
			fcp: { median: 400 },
		}
	);
	assert.deepEqual( entries, [
		{ key: 'k-lcp', value: 120, type: 'lcp' },
		{ key: 'k-ttfb', value: 150, type: 'ttfb' },
		{ key: 'k-fcp', value: 400, type: 'fcp' },
	] );
} );

test( 'a metrics-array entry missing its type fails closed (never posted unchecked)', () => {
	// Same fail-closed invariant as the single-metricKey path: a keyed metric with no type
	// would post any finite value to the append-only store, so extraction must throw instead.
	assert.throws(
		() =>
			extractScenarioMetrics(
				{
					key: 'multi',
					metrics: [
						{ field: 'lcp', codevitalsKey: 'k-lcp', type: 'lcp' },
						{ field: 'ttfb', codevitalsKey: 'k-ttfb' }, // no type
					],
				},
				{ lcp: { median: 120 }, ttfb: { median: 150 } }
			),
		err => {
			assert.equal( err.name, 'ValidationError' );
			assert.match( err.message, /no type/ );
			assert.equal( exitCodeForError( err ), VALIDATION_FAILED_EXIT_CODE );
			return true;
		}
	);
} );

test( 'a metrics-array entry missing its codevitalsKey fails closed (never posts under "undefined")', () => {
	// Same fail-closed invariant as the type guard: an entry with no key would post its value
	// under the literal key "undefined" — a permanent garbage point checkSanityRange can't
	// catch (it only inspects the value). Extraction must throw before any post.
	assert.throws(
		() =>
			extractScenarioMetrics(
				{
					key: 'multi',
					metrics: [
						{ field: 'lcp', codevitalsKey: 'k-lcp', type: 'lcp' },
						{ field: 'ttfb', type: 'ttfb' }, // no codevitalsKey
					],
				},
				{ lcp: { median: 120 }, ttfb: { median: 150 } }
			),
		err => {
			assert.equal( err.name, 'ValidationError' );
			assert.match( err.message, /no codevitalsKey/ );
			assert.equal( exitCodeForError( err ), VALIDATION_FAILED_EXIT_CODE );
			return true;
		}
	);
} );

test( 'a metrics array that repeats a CodeVitals key fails closed at extraction', () => {
	// A within-scenario duplicate key would post one value then clobber it. It is a config
	// bug (value-independent), so it must fail closed at extraction — before any value is
	// even read — not depend on the loop-level guard, which a skipped sanity check can bypass.
	assert.throws(
		() =>
			extractScenarioMetrics(
				{
					key: 'multi',
					metrics: [
						{ field: 'lcp', codevitalsKey: 'dup-key', type: 'lcp' },
						{ field: 'ttfb', codevitalsKey: 'dup-key', type: 'ttfb' }, // same key
					],
				},
				{ lcp: { median: 120 }, ttfb: { median: 150 } }
			),
		err => {
			assert.equal( err.name, 'ValidationError' );
			assert.match( err.message, /[Dd]uplicate/ );
			assert.equal( exitCodeForError( err ), VALIDATION_FAILED_EXIT_CODE );
			return true;
		}
	);
} );

test( 'a metrics-array entry with a missing summary field reads undefined (fails closed later, no crash)', () => {
	// A field absent from the summary (e.g. the browser never captured it) must yield
	// undefined — not crash on summary.<field>.median — so checkSanityRange rejects it.
	const entries = extractScenarioMetrics(
		{
			key: 'multi',
			metrics: [
				{ field: 'lcp', codevitalsKey: 'k-lcp', type: 'lcp' },
				{ field: 'ttfb', codevitalsKey: 'k-ttfb', type: 'ttfb' },
			],
		},
		{ lcp: { median: 120 } } // no ttfb block
	);
	assert.deepEqual( entries[ 1 ], { key: 'k-ttfb', value: undefined, type: 'ttfb' } );
	assert.equal( checkSanityRange( entries[ 1 ].type, entries[ 1 ].value ).ok, false );
} );

test( 'a keyed scenario without a metricType is rejected, not posted unchecked', () => {
	// Without this guard the entry would emit type:undefined and pass the range
	// check as a "legacy" metric — posting any finite value to an append-only store.
	assert.throws(
		() => extractScenarioMetrics( { key: 'future', metricKey: 'future-key' }, { median: 999999 } ),
		/metricKey but no metricType/
	);
} );

test( 'an empty metrics array is rejected as a misconfiguration, not silently dropped', () => {
	// metrics:[] passes Array.isArray and would map to nothing: fail-closed while it is
	// the only posting scenario, but a SILENT drop (green build) once a sibling posting
	// scenario contributes a valid key. Reject the config shape outright — as a
	// ValidationError (exit 2), since --allow-codevitals-failure must not suppress it.
	assert.throws(
		() => extractScenarioMetrics( { key: 'future', metrics: [] }, { lcp: { median: 100 } } ),
		err => {
			assert.equal( err.name, 'ValidationError' );
			assert.match( err.message, /declares an empty metrics array/ );
			assert.equal( exitCodeForError( err ), VALIDATION_FAILED_EXIT_CODE );
			return true;
		}
	);
} );

test( 'a null metrics[] entry maps to the validation exit code, not a suppressible TypeError', () => {
	// Without the shape guard, metric.codevitalsKey on null throws a raw TypeError →
	// exit 1 (suppressible), escaping the exit-2 contract its sibling guards honor.
	let err;
	try {
		extractScenarioMetrics( { key: 'future', metrics: [ null ] }, { lcp: { median: 100 } } );
	} catch ( e ) {
		err = e;
	}
	assert.equal( err?.name, 'ValidationError' );
	assert.match( err.message, /non-object metrics\[\] entry/ );
	assert.equal( exitCodeForError( err ), VALIDATION_FAILED_EXIT_CODE );
} );

test( 'a posting scenario with no metric selector at all is rejected, not posted under undefined_* keys', () => {
	// Without this guard the legacy branch builds keys from an undefined prefix and posts
	// five finite summary stats under literal "undefined_*" keys — untyped (unchecked) and
	// with a green build. The only fail-open extraction shape; must throw like its siblings,
	// as a ValidationError (exit 2) that --allow-codevitals-failure cannot suppress.
	assert.throws(
		() =>
			extractScenarioMetrics(
				{ key: 'future' },
				{ median: 100, mean: 100, min: 90, max: 110, stdDev: 5 }
			),
		err => {
			assert.equal( err.name, 'ValidationError' );
			assert.match( err.message, /no metrics\[\], metricKey, or metricPrefix/ );
			assert.equal( exitCodeForError( err ), VALIDATION_FAILED_EXIT_CODE );
			return true;
		}
	);
} );

test( 'a scenario misconfiguration maps to the validation exit code, a transport error to 1', () => {
	let configError;
	try {
		extractScenarioMetrics( { key: 'future', metricKey: 'future-key' }, { median: 1 } );
	} catch ( e ) {
		configError = e;
	}
	// A keyed-without-metricType config error is local bad data: it must always fail
	// the build (the validation code), exactly like an out-of-range metric — never a
	// suppressible transport exit 1. Otherwise --allow-codevitals-failure could mask it.
	assert.equal( configError?.name, 'ValidationError' );
	assert.equal( exitCodeForError( configError ), VALIDATION_FAILED_EXIT_CODE );
	assert.equal( exitCodeForError( new Error( 'CodeVitals API error (500)' ) ), 1 );
} );

test( 'every posted keyed metric declares a type with a matching sanity range', () => {
	// Config contract for the real SCENARIOS: any scenario that posts a keyed metric — via a
	// single metricKey OR a metrics array — must declare a type that has a SANITY_RANGES row,
	// or it would post unchecked (or throw at extraction). Covers both the legacy single-key
	// shape and the metrics array, so neither can regress the fail-closed rule.
	const posted = SCENARIOS.filter(
		s => s.postToCodeVitals && ( s.metricKey || Array.isArray( s.metrics ) )
	);
	assert.ok( posted.length > 0, 'expected at least one posted keyed scenario' );
	for ( const scenario of posted ) {
		// Normalize both shapes to a list of { key, type } to assert on uniformly.
		const keyed = Array.isArray( scenario.metrics )
			? scenario.metrics.map( m => ( { key: m.codevitalsKey, type: m.type } ) )
			: [ { key: scenario.metricKey, type: scenario.metricType } ];
		for ( const { key, type } of keyed ) {
			const label = `${ scenario.key ?? key } → ${ key }`;
			assert.ok(
				typeof key === 'string' && key.trim(),
				`metric on scenario "${ scenario.key }" must declare a non-empty codevitalsKey`
			);
			assert.ok( type, `metric "${ label }" must declare a type` );
			assert.ok(
				SANITY_RANGES[ type ],
				`metric "${ label }" type "${ type }" needs a SANITY_RANGES row`
			);
		}
	}
} );

test( 'every expected registered key is posted by a scenario or Dashboard delta', () => {
	const scenarioKeys = SCENARIOS.filter( scenario => scenario.postToCodeVitals ).flatMap(
		scenario => extractScenarioMetrics( scenario, {} ).map( ( { key } ) => key )
	);
	const postedKeys = new Set( [
		...scenarioKeys,
		...DASHBOARD_DELTA_METRICS.map( ( { codevitalsKey } ) => codevitalsKey ),
	] );
	for ( const key of REGISTERED_CODEVITALS_KEYS ) {
		assert.ok( postedKeys.has( key ), `No scenario or Dashboard delta posts "${ key }"` );
	}
} );

test( 'the jetpackConnected scenario posts LCP, TTFB and FCP to their production keys', () => {
	const scenario = SCENARIOS.find( s => s.key === 'jetpackConnected' );
	assert.ok( Array.isArray( scenario.metrics ), 'jetpackConnected must use the metrics array' );
	assert.deepEqual(
		scenario.metrics
			.filter( m => ! m.codevitalsKey.endsWith( '-staging' ) )
			.map( m => ( {
				field: m.field,
				codevitalsKey: m.codevitalsKey,
				type: m.type,
			} ) ),
		[
			{ field: 'lcp', codevitalsKey: LCP_KEY, type: 'lcp' },
			{ field: 'ttfb', codevitalsKey: TTFB_KEY, type: 'ttfb' },
			{ field: 'fcp', codevitalsKey: FCP_KEY, type: 'fcp' },
		]
	);
} );

/**
 * Pin Forms fields, types and keys so a dropped or renamed key fails here
 * before a live post changes the append-only store.
 */
test( 'the formsResponses scenario retains production keys and adds staging TBT', () => {
	const scenario = SCENARIOS.find( s => s.key === 'formsResponses' );
	assert.ok( scenario, 'formsResponses scenario must exist' );
	assert.ok( Array.isArray( scenario.metrics ), 'formsResponses must use the metrics array' );
	assert.deepEqual(
		scenario.metrics
			.filter( m => m.field === 'tbt' || ! m.codevitalsKey.endsWith( '-staging' ) )
			.map( m => ( {
				field: m.field,
				codevitalsKey: m.codevitalsKey,
				type: m.type,
			} ) ),
		[
			{ field: 'lcp', codevitalsKey: FORMS_LCP_KEY, type: 'lcp' },
			{ field: 'ttfb', codevitalsKey: FORMS_TTFB_KEY, type: 'ttfb' },
			{ field: 'fcp', codevitalsKey: FORMS_FCP_KEY, type: 'fcp' },
			{ field: 'decodedBytesKB', codevitalsKey: FORMS_DECODED_KEY, type: 'decodedBytesKB' },
			{ field: 'tbt', codevitalsKey: FORMS_TBT_KEY, type: 'tbt' },
		]
	);
	// The page-navigation contract measure-lcp.js reads: a target path + a hydration selector.
	// The path pins the responses-inbox route (`p=%2Fresponses%2Finbox`); without it a bare page
	// URL server-redirects to the forms LIST, so this asserts the route stays on the inbox.
	assert.equal(
		scenario.path,
		'/wp-admin/admin.php?page=jetpack-forms-responses-wp-admin&p=%2Fresponses%2Finbox'
	);
	assert.ok( scenario.waitForSelector, 'formsResponses must declare a waitForSelector' );
	// measure-lcp.js fails the run if the final URL does not contain this, so a redirect to the
	// wrong tab cannot quietly populate the responses keys from the forms list.
	assert.equal( scenario.expectUrlIncludes, '/responses/inbox' );
	// A resource-count floor so a partial capture can't post an undercounted decodedBytesKB.
	// The 64-resource floor leaves room below a typical 91-resource load.
	// A capture can pass the floor before all resources arrive, as the resource-settling tests show.
	assert.equal( scenario.minResourceCount, 64 );
	assert.throws(
		() => assertCaptureComplete( { totalRequests: 63 }, scenario ),
		/Incomplete capture: 63 resources < expected minimum 64/
	);
	assert.doesNotThrow( () => assertCaptureComplete( { totalRequests: 64 }, scenario ) );
} );

/**
 * Pin My Jetpack fields, types and keys so a dropped or renamed key fails here
 * before a live post changes the append-only store.
 */
test( 'the myJetpack scenario retains production keys and adds staging TBT', () => {
	const scenario = SCENARIOS.find( s => s.key === 'myJetpack' );
	assert.ok( scenario, 'myJetpack scenario must exist' );
	assert.ok( Array.isArray( scenario.metrics ), 'myJetpack must use the metrics array' );
	assert.deepEqual(
		scenario.metrics
			.filter( m => m.field === 'tbt' || ! m.codevitalsKey.endsWith( '-staging' ) )
			.map( m => ( {
				field: m.field,
				codevitalsKey: m.codevitalsKey,
				type: m.type,
			} ) ),
		[
			{ field: 'lcp', codevitalsKey: MJ_LCP_KEY, type: 'lcp' },
			{ field: 'ttfb', codevitalsKey: MJ_TTFB_KEY, type: 'ttfb' },
			{ field: 'fcp', codevitalsKey: MJ_FCP_KEY, type: 'fcp' },
			{ field: 'decodedBytesKB', codevitalsKey: MJ_DECODED_KEY, type: 'decodedBytesKB' },
			{ field: 'tbt', codevitalsKey: MJ_TBT_KEY, type: 'tbt' },
		]
	);
	// The page-navigation contract measure-lcp.js reads: a target path + a hydration selector.
	// The selector is the AdminPage frame that appears only after React renders MyJetpackScreen
	// into the (initially empty) container, so a run measures the rendered app, not the shell.
	assert.equal( scenario.path, '/wp-admin/admin.php?page=my-jetpack' );
	assert.equal(
		scenario.waitForSelector,
		'#my-jetpack-container .jp-admin-page, #my-jetpack-dashboard-wp-admin-app .jp-admin-page'
	);
	// A weak guard on its own: My Jetpack is a single-slug SPA, so every view keeps
	// `page=my-jetpack` — even the not-connected redirect to `&step=onboarding`. What actually
	// stops a wrong-view post is the `.jp-admin-page` selector above (OnboardingScreen renders
	// without AdminPage, so it never matches). expectUrlIncludes only catches a redirect that
	// leaves My Jetpack entirely.
	assert.equal( scenario.expectUrlIncludes, 'page=my-jetpack' );
	// A resource-count floor so a partial capture can't post an undercounted decodedBytesKB.
	// Pin the exact value (siblings pin every field by equality) so a later edit toward the
	// ~90-resource load can't erode the margin silently, and exercise the real guard at the
	// boundary: one below the floor must throw, the floor itself must not.
	assert.equal( scenario.minResourceCount, 64 );
	assert.throws(
		() => assertCaptureComplete( { totalRequests: 63 }, scenario ),
		/Incomplete capture: 63 resources < expected minimum 64/
	);
	assert.doesNotThrow( () => assertCaptureComplete( { totalRequests: 64 }, scenario ) );
} );

test( 'Settings extracts four typed staging metrics and rejects wrong routes or partial captures', () => {
	const scenario = SCENARIOS.find( s => s.key === 'jetpackSettings' );
	const summary = {
		lcp: { median: 400 },
		ttfb: { median: 60 },
		fcp: { median: 200 },
		decodedBytesKB: { median: 6800 },
	};
	assert.deepEqual(
		extractScenarioMetrics( scenario, summary ),
		[
			[ 'largestContentfulPaint', 'lcp', 400 ],
			[ 'timeToFirstByte', 'ttfb', 60 ],
			[ 'firstContentfulPaint', 'fcp', 200 ],
			[ 'decodedBytesKB', 'decodedBytesKB', 6800 ],
		].map( ( [ suffix, type, value ] ) => ( {
			key: `jetpack-settings-connection-sim-${ suffix }-staging`,
			type,
			value,
		} ) )
	);
	assert.equal( scenario.optional, true );
	assert.equal( scenario.path, '/wp-admin/admin.php?page=jetpack-settings#/settings' );
	assert.equal(
		scenario.waitForSelector,
		'.jp-settings-container .jp-form-settings-card:has(input[type="checkbox"])'
	);
	assert.equal( scenario.expectUrlIncludes, 'page=jetpack-settings' );
	assert.doesNotThrow( () =>
		assertExpectedUrl(
			'http://localhost/wp-admin/admin.php?page=jetpack-settings#/settings',
			scenario.expectUrlIncludes,
			scenario.expectUrlHash
		)
	);
	assert.throws(
		() =>
			assertExpectedUrl(
				'http://localhost/wp-admin/admin.php?page=my-jetpack#/settings',
				scenario.expectUrlIncludes,
				scenario.expectUrlHash
			),
		/Wrong page: expected URL to include/
	);
	for ( const hash of [ '', '#/security', '#/settings-other' ] ) {
		assert.throws(
			() =>
				assertExpectedUrl(
					`http://localhost/?page=jetpack${ hash }`,
					null,
					scenario.expectUrlHash
				),
			/Wrong page: expected hash/
		);
	}
	assert.throws(
		() => assertCaptureComplete( { totalRequests: 73 }, scenario ),
		/Incomplete capture/
	);
	assert.doesNotThrow( () => assertCaptureComplete( { totalRequests: 74 }, scenario ) );
} );

test( 'every scenario declares an explicit failure policy; the Dashboard stays required', () => {
	// A missing `optional` flag makes the scenario required, so its failure blocks all posting.
	for ( const scenario of SCENARIOS ) {
		assert.equal(
			typeof scenario.optional,
			'boolean',
			`${ scenario.key } must declare a boolean optional flag`
		);
		// isBaseline was the dead predecessor of this flag; a remnant means a bad rebase.
		assert.ok(
			! ( 'isBaseline' in scenario ),
			`${ scenario.key } must not carry the removed isBaseline field`
		);
	}
	// Guard against accidentally demoting the baseline: the wp-admin Dashboard is the one
	// required scenario, whose failure reds the build and suppresses ALL posting.
	assert.equal( SCENARIOS.find( s => s.key === 'jetpackConnected' ).optional, false );
	// A failure in Forms or My Jetpack must still allow the Dashboard metrics to post.
	assert.equal( SCENARIOS.find( s => s.key === 'formsResponses' ).optional, true );
	assert.equal( SCENARIOS.find( s => s.key === 'myJetpack' ).optional, true );
	assert.ok(
		SCENARIOS.some( s => s.optional === false ),
		'at least one required scenario must exist — an all-optional run set can never red the build for a real outage'
	);
	// Scenario identity must be unambiguous: resolveScenarioSet matches by cliName and the
	// results file keys by scenario key, so a duplicate of either would make selection or
	// outcome classification silently pick a winner.
	const keys = SCENARIOS.map( s => s.key );
	assert.equal( new Set( keys ).size, keys.length, 'scenario keys must be unique' );
	const cliNames = SCENARIOS.map( s => s.cliName );
	assert.equal( new Set( cliNames ).size, cliNames.length, 'scenario cliNames must be unique' );
} );

test( 'the poster fails closed on an errored REQUIRED scenario — a red run cannot post survivors', async () => {
	// The runner never posts after a required failure (it exits first), but the direct
	// `pnpm report` entrypoint reads the same saved artifact — and measure-lcp writes it
	// before applying the non-zero exit. Posting the optional survivors from that red run
	// would set up duplicate trend points when the red build is retried, so the poster
	// itself must enforce the required side of the retry-safety invariant.
	const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'cv-red-required-' ) );
	const file = path.join( dir, 'results.json' );
	fs.writeFileSync(
		file,
		JSON.stringify( {
			git: { hash: 'h', branch: 'trunk' },
			measurements: {
				jetpackConnected: { error: 'All iterations failed' },
				formsResponses: { summary: formsSummary() },
			},
		} )
	);
	const origFetch = global.fetch;
	let fetchCalled = false;
	global.fetch = async () => {
		fetchCalled = true;
		return { ok: true, status: 200, json: async () => ( {} ), text: async () => '' };
	};
	try {
		await assert.rejects(
			silenced( () =>
				postToCodeVitals( file, {
					dryRun: false,
					codeVitalsUrl: 'https://codevitals.test',
					codeVitalsToken: 'tok',
				} )
			),
			/Required scenario "Jetpack \(connected sim\)" has no usable measurement/
		);
	} finally {
		global.fetch = origFetch;
	}
	assert.equal( fetchCalled, false, 'survivors from a red required run must never reach fetch' );
} );

test( 'a targeted optional-run artifact (required scenario absent, not errored) still posts', async () => {
	// SCENARIO=forms-responses writes only the forms key: the required Dashboard is absent
	// because it was never selected, which is NOT a failure. The required-side guard above
	// keys on a present-but-unusable measurement, so targeted runs keep working.
	const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'cv-targeted-opt-' ) );
	const file = path.join( dir, 'results.json' );
	fs.writeFileSync(
		file,
		JSON.stringify( {
			git: { hash: 'h', branch: 'trunk' },
			measurements: { formsResponses: { summary: formsSummary() } },
		} )
	);
	const result = await silenced( () => postToCodeVitals( file, { dryRun: true } ) );
	assert.equal( result.validationFailed, false );
	assert.equal( Object.keys( result.payload.metrics ).length, 8 );
	assert.equal( result.payload.metrics[ FORMS_LCP_KEY ], 300 );
} );

test( 'the skip warning carries the optional suffix for optional scenarios only', async () => {
	// An inverted ternary (or reading the wrong loop variable) would mislabel a skipped
	// required scenario as optional in the build log — assert both sides of the suffix.
	const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'cv-warn-suffix-' ) );
	const file = path.join( dir, 'results.json' );
	fs.writeFileSync(
		file,
		JSON.stringify( {
			git: { hash: 'h', branch: 'trunk' },
			measurements: {
				jetpackConnected: { summary: jetpackSummary() },
				formsResponses: { error: 'boom' }, // optional, present-but-failed: the failure wording
				// myJetpack absent: unselected — warned with the not-in-run-set wording instead
			},
		} )
	);
	const warns = [];
	const origWarn = console.warn;
	const origLog = console.log;
	console.warn = ( ...args ) => warns.push( args.join( ' ' ) );
	console.log = () => {};
	let result;
	try {
		result = await postToCodeVitals( file, { dryRun: true } );
	} finally {
		console.warn = origWarn;
		console.log = origLog;
	}
	assert.equal( result.validationFailed, false );
	const formsWarn = warns.find( w => w.includes( 'Forms responses' ) );
	assert.ok( formsWarn, 'expected a skip warning for the errored optional scenario' );
	assert.ok( formsWarn.includes( 'measurement failed (error: boom' ) );
	assert.ok( formsWarn.includes( 'optional scenario — its keys skip this build' ) );
	const myJetpackWarn = warns.find( w => w.includes( 'My Jetpack' ) );
	assert.ok( myJetpackWarn, 'expected a skip warning for the absent scenario' );
	assert.ok( myJetpackWarn.includes( 'not in this results file' ) );
	assert.ok( ! myJetpackWarn.includes( 'measurement failed' ) );
	// The required Dashboard measured fine here, so no warning may name it at all.
	assert.equal(
		warns.find( w => w.includes( 'Jetpack (connected sim)' ) ),
		undefined,
		'a measured required scenario must not be warned about'
	);
} );

test( 'a stale artifact with an optional PARTIAL summary hits the atomic gate: nothing posts, no fetch', async () => {
	// The poster-side backstop for the partial-summary case. measure-lcp now converts a
	// summary missing a posted field into a scenario error before the artifact is written,
	// so a NORMAL run never produces this shape — but a stale or hand-saved artifact can
	// still reach `pnpm report` with one. The truthy-but-incomplete summary passes the
	// required-side guard (it keys on error/no-summary), the missing median reads as
	// undefined, its sanity check fails, and the pre-existing ATOMIC gate refuses the whole
	// post (exit-2 class): fail closed, never post a survivor subset from ambiguous data.
	const partialForms = formsSummary();
	delete partialForms.ttfb;
	const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'cv-partial-optional-' ) );
	const file = path.join( dir, 'results.json' );
	fs.writeFileSync(
		file,
		JSON.stringify( {
			git: { hash: 'h', branch: 'trunk' },
			measurements: {
				jetpackConnected: { summary: jetpackSummary() },
				formsResponses: { summary: partialForms },
			},
		} )
	);
	const origFetch = global.fetch;
	let fetchCalled = false;
	global.fetch = async () => {
		fetchCalled = true;
		return { ok: true, status: 200, json: async () => ( {} ), text: async () => '' };
	};
	let result;
	try {
		result = await silenced( () =>
			postToCodeVitals( file, {
				dryRun: false,
				codeVitalsUrl: 'https://codevitals.test',
				codeVitalsToken: 'tok',
			} )
		);
	} finally {
		global.fetch = origFetch;
	}
	assert.equal( result.validationFailed, true );
	assert.equal( result.posted, false );
	assert.equal( fetchCalled, false, 'the atomic gate must stop the POST before fetch' );
} );

// --- redactToken (keeps the token out of logs and errors) ---

test( 'redactToken strips the exact token and any token query param', () => {
	assert.equal(
		redactToken( 'prefix token=abc123 suffix', 'abc123' ),
		'prefix token=REDACTED suffix'
	);
	assert.equal(
		redactToken( 'https://h/api/log?token=zzz&n=1' ),
		'https://h/api/log?token=REDACTED&n=1'
	);
	assert.equal( redactToken( 'no secret in here', 'abc123' ), 'no secret in here' );
} );

// --- postToCodeVitals (the accumulation loop + exit semantics) ---

function dashboardPair() {
	return {
		jetpackConnected: { summary: jetpackSummary() },
		'jetpackConnected-noJetpack': {
			summary: {
				...jetpackSummary( { lcp: 100, ttfb: 80, fcp: 100 } ),
				decodedBytesKB: { median: 500 },
				wpTotal: { median: 75 },
				wpMemoryUsage: { median: 16777216 },
				wpDbQueries: { median: 25 },
			},
		},
	};
}

test( 'Dashboard overhead subtracts the control median for all eight fields', () => {
	assert.deepEqual( dashboardDeltas( dashboardPair() ), {
		validationFailed: false,
		metrics: {
			'wp-admin-dashboard-jetpackOverhead-largestContentfulPaint-staging': 20,
			'wp-admin-dashboard-jetpackOverhead-timeToFirstByte-staging': 70,
			'wp-admin-dashboard-jetpackOverhead-firstContentfulPaint-staging': 300,
			'wp-admin-dashboard-jetpackOverhead-decodedBytesKB-staging': 3710,
			'wp-admin-dashboard-jetpackOverhead-loadBlockingTime-staging': 0,
			'wp-admin-dashboard-jetpackOverhead-wp-total-staging': 25,
			'wp-admin-dashboard-jetpackOverhead-wp-memory-usage-staging': 4194304,
			'wp-admin-dashboard-jetpackOverhead-wp-db-queries-staging': 17,
		},
	} );
} );

test( 'Dashboard overhead preserves negative values', () => {
	const pair = dashboardPair();
	[ pair.jetpackConnected, pair[ 'jetpackConnected-noJetpack' ] ] = [
		pair[ 'jetpackConnected-noJetpack' ],
		pair.jetpackConnected,
	];
	pair.jetpackConnected.summary.decodedBytesKB.median = 2000;
	pair[ 'jetpackConnected-noJetpack' ].summary.tbt.median = 15;
	const { metrics, validationFailed } = dashboardDeltas( pair );
	assert.equal( validationFailed, false );
	assert.deepEqual( Object.values( metrics ), [ -20, -70, -300, -2210, -15, -25, -4194304, -17 ] );
} );

test( 'Dashboard overhead skips and logs either unavailable side or a field below its sample floor', async () => {
	const warnings = [];
	await silenced( () => {
		console.warn = message => warnings.push( message );
		for ( const side of Object.keys( dashboardPair() ) ) {
			for ( const unavailable of [ undefined, { error: 'capture failed' }, {} ] ) {
				const pair = dashboardPair();
				pair[ side ] = unavailable;
				assert.deepEqual( dashboardDeltas( pair ).metrics, {} );
			}
			const pair = dashboardPair();
			pair[ side ].summary = buildSummary(
				[
					{ lcp: 120, metrics: { tbt: 10 } },
					{ lcp: 120, metrics: { tbt: null } },
				],
				2
			);
			assert.deepEqual( Object.keys( dashboardDeltas( pair ).metrics ), [
				'wp-admin-dashboard-jetpackOverhead-largestContentfulPaint-staging',
			] );
		}
	} );
	assert.equal( warnings.length, 62 );
	assert.ok(
		warnings.every( message => /skipping Dashboard delta.*sample floor/.test( message ) )
	);
} );

test( 'Dashboard deltas reject out-of-range absolute inputs, including connected decoded size', async () => {
	for ( const [ field, value ] of [
		[ 'lcp', 60101 ],
		[ 'decodedBytesKB', 999 ],
	] ) {
		const pair = dashboardPair();
		pair.jetpackConnected.summary[ field ].median = value;
		const errors = [];
		const result = await silenced( () => {
			console.error = message => errors.push( message );
			return dashboardDeltas( pair );
		} );
		assert.equal( result.validationFailed, true );
		assert.equal( Object.keys( result.metrics ).length, 7 );
		assert.ok( errors.some( message => /input to.*jetpackOverhead.*outside/.test( message ) ) );
	}
} );

test( 'Dashboard deltas have no additional bounds on differences of valid absolute inputs', () => {
	const pair = dashboardPair();
	pair.jetpackConnected.summary.lcp.median = SANITY_RANGES.lcp.max;
	const result = dashboardDeltas( pair );
	assert.equal( result.validationFailed, false );
	assert.equal(
		result.metrics[ 'wp-admin-dashboard-jetpackOverhead-largestContentfulPaint-staging' ],
		59900
	);
} );

test( 'dry-run posts all six Dashboard absolutes into the payload, nothing rejected', async () => {
	const file = writeResults( 120, { ttfb: 150, fcp: 400 } );
	const result = await silenced( () => postToCodeVitals( file, { dryRun: true } ) );
	assert.equal( result.posted, false ); // dry run never posts
	assert.equal( result.validationFailed, false );
	// All three production keys, each from its own summary field; LCP unchanged.
	assert.equal( result.payload.metrics[ LCP_KEY ], 120 );
	assert.equal( result.payload.metrics[ TTFB_KEY ], 150 );
	assert.equal( result.payload.metrics[ FCP_KEY ], 400 );
	assert.equal( Object.keys( result.payload.metrics ).length, 6 );
} );

test( 'dry-run with both scenarios present posts 14 keys, including zero Forms staging TBT', async () => {
	const file = writeResults( 120, { forms: { decodedBytesKB: 8229 } } );
	const result = await silenced( () => postToCodeVitals( file, { dryRun: true } ) );
	assert.equal( result.validationFailed, false );
	assert.equal( result.payload.metrics[ FORMS_LCP_KEY ], 300 );
	assert.equal( result.payload.metrics[ FORMS_TTFB_KEY ], 200 );
	assert.equal( result.payload.metrics[ FORMS_FCP_KEY ], 500 );
	assert.equal( result.payload.metrics[ FORMS_DECODED_KEY ], 8229 );
	assert.equal( result.payload.metrics[ FORMS_TBT_KEY ], 0 );
	assert.equal( Object.keys( result.payload.metrics ).length, 14 );
} );

test( 'dry-run with all five scenarios posts 11 production keys and 29 staging keys', async () => {
	const file = writeResults( 120, {
		forms: { decodedBytesKB: 8229 },
		myJetpack: { lcp: 640, ttfb: 220, fcp: 560, decodedBytesKB: 5860, tbt: 120 },
	} );
	const results = JSON.parse( fs.readFileSync( file, 'utf8' ) );
	results.measurements[ 'jetpackConnected-noJetpack' ] = { summary: jetpackSummary() };
	results.measurements.jetpackSettings = {
		summary: formsSummary( { lcp: 1060, ttfb: 327, fcp: 684, decodedBytesKB: 6782 } ),
	};
	fs.writeFileSync( file, JSON.stringify( results ) );
	const result = await silenced( () => postToCodeVitals( file, { dryRun: true } ) );
	assert.equal( result.validationFailed, false );
	assert.equal( result.payload.metrics[ MJ_LCP_KEY ], 640 );
	assert.equal( result.payload.metrics[ MJ_TTFB_KEY ], 220 );
	assert.equal( result.payload.metrics[ MJ_FCP_KEY ], 560 );
	assert.equal( result.payload.metrics[ MJ_DECODED_KEY ], 5860 );
	assert.equal( result.payload.metrics[ MJ_TBT_KEY ], 120 );
	assert.deepEqual(
		Object.entries( result.payload.metrics ).filter( ( [ key ] ) =>
			key.startsWith( 'jetpack-settings-' )
		),
		[
			[ 'jetpack-settings-connection-sim-largestContentfulPaint-staging', 1060 ],
			[ 'jetpack-settings-connection-sim-timeToFirstByte-staging', 327 ],
			[ 'jetpack-settings-connection-sim-firstContentfulPaint-staging', 684 ],
			[ 'jetpack-settings-connection-sim-decodedBytesKB-staging', 6782 ],
		]
	);
	assert.equal( Object.keys( result.payload.metrics ).length, 40 );
	assert.equal(
		Object.keys( result.payload.metrics ).filter( key => ! key.endsWith( '-staging' ) ).length,
		11
	);
	assert.equal(
		Object.keys( result.payload.metrics ).filter( key => key.endsWith( '-staging' ) ).length,
		29
	);
} );

test( 'dry-run adds six staging control keys and preserves all connected keys', async () => {
	const file = writeResults( 120, { forms: { tbt: 75 }, myJetpack: { tbt: 120 } } );
	const baseline = await silenced( () => postToCodeVitals( file, { dryRun: true } ) );
	const data = JSON.parse( fs.readFileSync( file, 'utf8' ) );
	data.measurements[ 'jetpackConnected-noJetpack' ] = {
		summary: {
			...jetpackSummary( { lcp: 160, ttfb: 80, fcp: 140 } ),
			wpTotal: { median: 75 },
			wpMemoryUsage: { median: 16777216 },
			wpDbQueries: { median: 25 },
		},
	};
	fs.writeFileSync( file, JSON.stringify( data ) );
	const result = await silenced( () => postToCodeVitals( file, { dryRun: true } ) );
	assert.equal( result.posted, false );
	assert.equal( result.validationFailed, false );
	assert.deepEqual(
		Object.fromEntries(
			Object.entries( result.payload.metrics ).filter(
				( [ key ] ) => ! key.includes( 'jetpackOverhead' )
			)
		),
		{
			...baseline.payload.metrics,
			'wp-admin-dashboard-noJetpack-largestContentfulPaint-staging': 160,
			'wp-admin-dashboard-noJetpack-timeToFirstByte-staging': 80,
			'wp-admin-dashboard-noJetpack-firstContentfulPaint-staging': 140,
			'wp-admin-dashboard-noJetpack-wp-total-staging': 75,
			'wp-admin-dashboard-noJetpack-wp-memory-usage-staging': 16777216,
			'wp-admin-dashboard-noJetpack-wp-db-queries-staging': 25,
		}
	);
	assert.equal( Object.keys( result.payload.metrics ).length, 36 );
} );

test( 'a live run with an out-of-range Forms decodedBytesKB posts nothing and never calls fetch', async () => {
	// The append-only guarantee end to end: one out-of-range decoded value (52000 > max 51200)
	// fails its sanity check, the per-run atomic gate commits to posting nothing, and fetch is
	// never reached — so not even jetpackConnected's good timing metrics land. Proves the bad
	// bundle size cannot reach the store, and documents that the gate is per-run (a Forms failure
	// also withholds the Dashboard series for that commit).
	const file = writeResults( 120, { forms: { decodedBytesKB: 52000 } } );
	const origFetch = global.fetch;
	let fetchCalled = false;
	global.fetch = async () => {
		fetchCalled = true;
		return { ok: true, status: 200, json: async () => ( { ok: true } ), text: async () => '' };
	};
	let result;
	try {
		result = await silenced( () =>
			postToCodeVitals( file, {
				dryRun: false,
				codeVitalsUrl: 'https://codevitals.test',
				codeVitalsToken: 'tok',
			} )
		);
	} finally {
		global.fetch = origFetch;
	}
	assert.equal(
		fetchCalled,
		false,
		'an out-of-range decoded value must suppress the entire live POST'
	);
	assert.equal( result.posted, false );
	assert.equal( result.validationFailed, true );
} );

test( 'per-type sanity: one out-of-range metric is rejected, the survivors stay visible in the dry-run payload', async () => {
	// Each metric is checked against its OWN type: 15000 is out of TTFB's range [10,10000]
	// but INSIDE the lcp [100,60000] and fcp [50,30000] ranges, so this only fails if the
	// check really selected the ttfb row — a value out of range for every type would pass
	// vacuously. LCP and FCP survive into the dry-run payload, so CI diagnostics show
	// exactly which metrics passed. (A live run with validationFailed posts NOTHING — see
	// the atomic-post test below — so the partial payload is diagnostic-only.) The
	// rejected key must never reach the payload.
	const file = writeResults( 120, { ttfb: 15000, fcp: 400 } );
	const result = await silenced( () => postToCodeVitals( file, { dryRun: true } ) );
	assert.equal( result.validationFailed, true ); // ttfb failed its range
	assert.equal( result.payload.metrics[ LCP_KEY ], 120 ); // still posts
	assert.equal( result.payload.metrics[ FCP_KEY ], 400 ); // still posts
	assert.ok(
		! Object.prototype.hasOwnProperty.call( result.payload.metrics, TTFB_KEY ),
		'the out-of-range TTFB key must not appear in the payload'
	);
} );

test( 'a duplicate key within a scenario metrics array fails closed through the posting path', async () => {
	// End-to-end (not just at extraction): a scenario whose metrics array repeats a key must
	// exit 2 before anything posts, so the append-only store can't get a clobbered value.
	const dup = {
		key: 'dupArray',
		name: 'Dup Array',
		postToCodeVitals: true,
		metrics: [
			{ field: 'lcp', codevitalsKey: 'dup-array-key', type: 'lcp' },
			{ field: 'fcp', codevitalsKey: 'dup-array-key', type: 'fcp' }, // same key, twice
		],
	};
	SCENARIOS.push( dup );
	const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'cv-duparr-' ) );
	const file = path.join( dir, 'results.json' );
	fs.writeFileSync(
		file,
		JSON.stringify( {
			git: { hash: 'h', branch: 'trunk' },
			measurements: {
				jetpackConnected: { summary: jetpackSummary() },
				dupArray: { summary: { lcp: { median: 120 }, fcp: { median: 400 } } },
			},
		} )
	);
	let err;
	try {
		await silenced( () => postToCodeVitals( file, { dryRun: true } ) );
	} catch ( e ) {
		err = e;
	} finally {
		SCENARIOS.pop();
		fs.rmSync( dir, { recursive: true, force: true } );
	}
	assert.ok( err, 'a duplicate key within a metrics array should reject' );
	assert.equal( err.name, 'ValidationError' );
	assert.equal( exitCodeForError( err ), VALIDATION_FAILED_EXIT_CODE );
	assert.match( err.message, /[Dd]uplicate/ );
} );

test( 'backward-compat: a legacy single metricKey scenario still posts unchanged', async () => {
	const legacy = {
		key: 'legacyKeyed',
		name: 'Legacy Keyed',
		postToCodeVitals: true,
		metricKey: 'legacy-single-key',
		metricType: 'lcp',
	};
	SCENARIOS.push( legacy );
	const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'cv-legacy-' ) );
	const file = path.join( dir, 'results.json' );
	fs.writeFileSync(
		file,
		JSON.stringify( {
			git: { hash: 'h', branch: 'trunk' },
			measurements: {
				jetpackConnected: { summary: jetpackSummary() },
				legacyKeyed: { summary: { median: 250 } }, // flat summary.median, the legacy contract
			},
		} )
	);
	let result;
	try {
		result = await silenced( () => postToCodeVitals( file, { dryRun: true } ) );
	} finally {
		SCENARIOS.pop();
		fs.rmSync( dir, { recursive: true, force: true } );
	}
	assert.equal( result.validationFailed, false );
	assert.equal( result.payload.metrics[ 'legacy-single-key' ], 250 ); // read from flat summary.median
	assert.equal( result.payload.metrics[ LCP_KEY ], 120 ); // the array-path scenario still posts too
} );

test( 'a dry run never calls fetch, even with a malformed URL and a token set', async () => {
	const file = writeResults( 120 );
	const origFetch = global.fetch;
	// Poison fetch: a dry run must short-circuit before any network call.
	global.fetch = async () => {
		throw new Error( 'fetch must not be called during a dry run' );
	};
	try {
		const result = await silenced( () =>
			postToCodeVitals( file, {
				dryRun: true,
				codeVitalsUrl: 'http://[::1', // malformed; must not even be constructed
				codeVitalsToken: 'tok-dry',
			} )
		);
		assert.equal( result.posted, false );
		assert.equal( result.payload.metrics[ LCP_KEY ], 120 );
	} finally {
		global.fetch = origFetch;
	}
} );

test( 'an out-of-range metric is skipped and flags validationFailed', async () => {
	const file = writeResults( 70000 );
	const result = await silenced( () => postToCodeVitals( file, { dryRun: true } ) );
	assert.equal( result.posted, false );
	assert.equal( result.validationFailed, true ); // the only metric was rejected
} );

test( 'a non-finite metric is rejected through the posting path', async () => {
	const file = writeResults( null );
	const result = await silenced( () => postToCodeVitals( file, { dryRun: true } ) );
	assert.equal( result.validationFailed, true );
} );

test( 'a mixed valid/invalid run keeps the valid metric and excludes the rejected key from the payload', async () => {
	const extra = {
		key: 'extraMetric',
		name: 'Extra Metric',
		postToCodeVitals: true,
		metricKey: 'extra-metric-key',
		metricType: 'extratype',
	};
	SANITY_RANGES.extratype = { min: 0, max: 1000 };
	SCENARIOS.push( extra );
	const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'cv-mixed-dry-' ) );
	const file = path.join( dir, 'results.json' );
	fs.writeFileSync(
		file,
		JSON.stringify( {
			git: { hash: 'h', branch: 'trunk' },
			measurements: {
				jetpackConnected: { summary: jetpackSummary() }, // valid LCP/TTFB/FCP → stay in payload
				extraMetric: { summary: { median: 99999 } }, // outside [0,1000] → rejected, excluded
			},
		} )
	);
	let result;
	try {
		result = await silenced( () => postToCodeVitals( file, { dryRun: true } ) );
	} finally {
		SCENARIOS.pop();
		delete SANITY_RANGES.extratype;
		fs.rmSync( dir, { recursive: true, force: true } );
	}
	assert.equal( result.validationFailed, true );
	assert.equal( result.payload.metrics[ LCP_KEY ], 120 ); // the valid metric is kept
	assert.ok(
		! Object.prototype.hasOwnProperty.call( result.payload.metrics, 'extra-metric-key' ),
		'the rejected metric key must not appear in the payload'
	);
} );

test( 'two scenarios posting the same CodeVitals key fail closed as a validation error', async () => {
	// CodeVitals appends to a per-key trend, so two scenarios writing the same key would
	// silently clobber one with the other and post a coin-flip survivor. That must fail
	// closed (exit 2), not slip through with validationFailed:false.
	const dup = {
		key: 'dupMetric',
		name: 'Dup Metric',
		postToCodeVitals: true,
		metricKey: LCP_KEY, // collides with the real lcp scenario's key
		metricType: 'lcp',
	};
	SCENARIOS.push( dup );
	const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'cv-dup-' ) );
	const file = path.join( dir, 'results.json' );
	fs.writeFileSync(
		file,
		JSON.stringify( {
			git: { hash: 'h', branch: 'trunk' },
			measurements: {
				jetpackConnected: { summary: jetpackSummary() },
				dupMetric: { summary: { median: 130 } },
			},
		} )
	);
	let err;
	try {
		await silenced( () => postToCodeVitals( file, { dryRun: true } ) );
	} catch ( e ) {
		err = e;
	} finally {
		SCENARIOS.pop();
		fs.rmSync( dir, { recursive: true, force: true } );
	}
	assert.ok( err, 'a duplicate key should reject' );
	assert.equal( err.name, 'ValidationError' );
	assert.equal( exitCodeForError( err ), VALIDATION_FAILED_EXIT_CODE );
	assert.match( err.message, /[Dd]uplicate/ );
} );

test( 'a missing results file is a validation failure (exit 2), not a suppressible exit 1', async () => {
	await assert.rejects(
		() => silenced( () => postToCodeVitals( '/no/such/results.json', { dryRun: true } ) ),
		err => {
			assert.match( err.message, /Results file not found/ );
			// Pre-POST data failures must use the always-fatal data-integrity code.
			assert.equal( exitCodeForError( err ), VALIDATION_FAILED_EXIT_CODE );
			return true;
		}
	);
} );

test( 'a results file that is not valid JSON fails closed as a validation error (exit 2)', async () => {
	const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'cv-badjson-' ) );
	const file = path.join( dir, 'results.json' );
	fs.writeFileSync( file, '{ this is not valid json,,,' );
	try {
		await assert.rejects(
			() => silenced( () => postToCodeVitals( file, { dryRun: true } ) ),
			err => {
				assert.match( err.message, /not valid JSON/ );
				assert.equal( err.name, 'ValidationError' ); // not a raw SyntaxError
				assert.equal( exitCodeForError( err ), VALIDATION_FAILED_EXIT_CODE );
				return true;
			}
		);
	} finally {
		fs.rmSync( dir, { recursive: true, force: true } );
	}
} );

test( 'a results file with no measurements object fails closed as a validation error', async () => {
	const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'cv-noshape-' ) );
	const file = path.join( dir, 'results.json' );
	fs.writeFileSync( file, JSON.stringify( { git: { hash: 'h', branch: 'trunk' } } ) ); // no measurements
	try {
		await assert.rejects(
			() => silenced( () => postToCodeVitals( file, { dryRun: true } ) ),
			err => {
				assert.equal( err.name, 'ValidationError' ); // not a raw TypeError crash
				assert.equal( exitCodeForError( err ), VALIDATION_FAILED_EXIT_CODE );
				return true;
			}
		);
	} finally {
		fs.rmSync( dir, { recursive: true, force: true } );
	}
} );

test( 'a required measurement with no summary fails closed, not a TypeError crash', async () => {
	const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'cv-nosummary-' ) );
	const file = path.join( dir, 'results.json' );
	// Measurement present, no error, but no summary object — must not crash on summary.median.
	// Since the scenario is REQUIRED, the poster's required-side guard fails closed directly
	// (it used to skip and fall through to the empty-payload guard's "No metrics to post").
	fs.writeFileSync(
		file,
		JSON.stringify( {
			git: { hash: 'h', branch: 'trunk' },
			measurements: { jetpackConnected: {} },
		} )
	);
	try {
		await assert.rejects(
			() => silenced( () => postToCodeVitals( file, { dryRun: true } ) ),
			err => {
				assert.match(
					err.message,
					/Required scenario "Jetpack \(connected sim\)" has no usable measurement \(no summary\)/
				);
				assert.equal( exitCodeForError( err ), VALIDATION_FAILED_EXIT_CODE );
				return true;
			}
		);
	} finally {
		fs.rmSync( dir, { recursive: true, force: true } );
	}
} );

// --- live POST branch (fetch stubbed; never touches the network) ---

test( 'a post rejects an invalid receipt count', async t => {
	const file = writeResults( 120 );
	for ( const [ label, body, received ] of [
		[ 'null response', null, 'null' ],
		[ 'missing count', {}, 'no count' ],
		[ 'string count', { count: '3' }, 'a string count' ],
		[ 'count below expected', { count: 2 }, '2' ],
		[ 'zero count', { count: 0 }, '0' ],
		[ 'negative count', { count: -1 }, '-1' ],
	] ) {
		await t.test( label, async subtest => {
			subtest.mock.method( global, 'fetch', async () => ( {
				ok: true,
				json: async () => body,
			} ) );
			await assert.rejects(
				silenced( () =>
					postToCodeVitals( file, {
						codeVitalsUrl: 'https://codevitals.test',
						codeVitalsToken: 'tok',
					} )
				),
				{
					message:
						`CodeVitals receipt expected 3 stored rows, received ${ received }. ` +
						'The post was sent and rows may already be stored. Check the series before re-running.',
				}
			);
		} );
	}
} );

test( 'a receipt above the expected count succeeds with a warning', async t => {
	const file = writeResults( 120 );
	t.mock.method( global, 'fetch', async () => ( {
		ok: true,
		json: async () => ( { count: 6 } ),
	} ) );
	const warnings = [];
	const result = await silenced( () => {
		console.warn = message => warnings.push( message );
		return postToCodeVitals( file, {
			codeVitalsUrl: 'https://codevitals.test',
			codeVitalsToken: 'tok',
		} );
	} );
	assert.equal( result.posted, true );
	assert.deepEqual(
		warnings.filter( message => message.startsWith( 'Warning: CodeVitals receipt' ) ),
		[
			'Warning: CodeVitals receipt expected 3 stored rows, received 6. ' +
				'REGISTERED_CODEVITALS_KEYS may be missing a key registered on CodeVitals.',
		]
	);
} );

test( 'a live run with no registered keys fails before posting', async t => {
	const file = writeResults( 120 );
	const results = JSON.parse( fs.readFileSync( file, 'utf8' ) );
	results.measurements = { jetpackSettings: { summary: formsSummary() } };
	fs.writeFileSync( file, JSON.stringify( results ) );
	const fetch = t.mock.method( global, 'fetch', async () => {
		throw new Error( 'Unexpected fetch for results with no registered keys' );
	} );
	await assert.rejects(
		silenced( () =>
			postToCodeVitals( file, { codeVitalsUrl: 'https://codevitals.test', codeVitalsToken: 'tok' } )
		),
		{
			name: 'ValidationError',
			message:
				'No measured keys are in REGISTERED_CODEVITALS_KEYS. No post was sent to CodeVitals.',
		}
	);
	assert.equal( fetch.mock.callCount(), 0 );
} );

test( 'a receipt counts only the registered keys measured when an optional scenario fails', async t => {
	const file = writeResults( 120, { forms: {}, myJetpack: {} } );
	const results = JSON.parse( fs.readFileSync( file, 'utf8' ) );
	results.measurements.myJetpack = { error: 'All iterations failed' };
	fs.writeFileSync( file, JSON.stringify( results ) );
	let count = 7;
	t.mock.method( global, 'fetch', async () => ( { ok: true, json: async () => ( { count } ) } ) );
	const config = { codeVitalsUrl: 'https://codevitals.test', codeVitalsToken: 'tok' };
	const logs = [];
	const result = await silenced( () => {
		console.log = message => logs.push( message );
		return postToCodeVitals( file, config );
	} );
	assert.equal( result.posted, true );
	assert.ok( logs.includes( 'Sent 14 keys. CodeVitals stored 7.' ) );

	count = 11;
	const warnings = [];
	const above = await silenced( () => {
		console.warn = message => warnings.push( message );
		return postToCodeVitals( file, config );
	} );
	assert.equal( above.posted, true );
	assert.equal(
		warnings.filter( message => message.includes( 'expected 7 stored rows, received 11' ) ).length,
		1
	);
} );

test( 'a live POST carries Dashboard deltas and the existing absolutes together', async () => {
	const file = writeResults( 120 );
	const data = JSON.parse( fs.readFileSync( file, 'utf8' ) );
	data.measurements = dashboardPair();
	fs.writeFileSync( file, JSON.stringify( data ) );
	const origFetch = global.fetch;
	let sentUrl, sentInit;
	let postCount = 0;
	global.fetch = async ( u, init ) => {
		postCount++;
		sentUrl = u;
		sentInit = init;
		return { ok: true, status: 200, json: async () => ( { count: 3 } ), text: async () => '' };
	};
	try {
		const result = await silenced( () =>
			postToCodeVitals( file, {
				dryRun: false,
				codeVitalsUrl: 'https://codevitals.test',
				codeVitalsToken: 'tok-success',
			} )
		);
		assert.equal( result.posted, true );
		assert.equal( sentInit.method, 'POST' );
		assert.match( String( sentUrl ), /\/api\/log\?token=tok-success$/ );
		const sentMetrics = JSON.parse( sentInit.body ).metrics;
		assert.equal( sentMetrics[ LCP_KEY ], 120 );
		assert.equal( sentMetrics[ TTFB_KEY ], 150 );
		assert.equal( sentMetrics[ FCP_KEY ], 400 );
		assert.equal( postCount, 1 );
		assert.equal( Object.keys( sentMetrics ).length, 20 );
		for ( const scenario of SCENARIOS.filter( s => Object.hasOwn( data.measurements, s.key ) ) ) {
			for ( const { field, codevitalsKey } of scenario.metrics ) {
				assert.equal(
					sentMetrics[ codevitalsKey ],
					data.measurements[ scenario.key ].summary[ field ].median
				);
			}
		}
		assert.deepEqual(
			Object.fromEntries(
				Object.entries( sentMetrics ).filter( ( [ key ] ) => key.includes( 'jetpackOverhead' ) )
			),
			dashboardDeltas( data.measurements ).metrics
		);
	} finally {
		global.fetch = origFetch;
	}
} );

test( 'Dashboard TBT below its sample floor skips only its delta and still posts production keys', async () => {
	const file = writeResults( 120, { forms: {}, myJetpack: {} } );
	const data = JSON.parse( fs.readFileSync( file, 'utf8' ) );
	Object.assign( data.measurements, dashboardPair() );
	const scenario = SCENARIOS.find( s => s.key === 'jetpackConnected' );
	const metrics = Object.fromEntries(
		Object.entries( jetpackSummary() )
			.filter( ( [ , value ] ) => Number.isFinite( value?.median ) )
			.map( ( [ field, value ] ) => [ field, value.median ] )
	);
	data.measurements.jetpackConnected = finalizeMeasurement(
		scenario,
		Array.from( { length: 5 }, ( _, i ) => ( {
			lcp: 120,
			metrics: { ...metrics, tbt: i < 2 ? 10 : null },
		} ) ),
		5,
		'http://fixture.test/wp-admin/'
	);
	assert.equal( data.measurements.jetpackConnected.summary.tbt, undefined );
	fs.writeFileSync( file, JSON.stringify( data ) );
	const origFetch = global.fetch;
	let sentMetrics;
	global.fetch = async ( _, init ) => {
		sentMetrics = JSON.parse( init.body ).metrics;
		return { ok: true, json: async () => ( { count: 11 } ) };
	};
	const warnings = [];
	try {
		const result = await silenced( () => {
			console.warn = message => warnings.push( message );
			return postToCodeVitals( file, {
				codeVitalsUrl: 'https://codevitals.test',
				codeVitalsToken: 'tok',
			} );
		} );
		assert.equal( result.posted, true );
		assert.equal( result.validationFailed, false );
		assert.equal(
			Object.keys( sentMetrics ).filter( key => ! key.endsWith( '-staging' ) ).length,
			11
		);
		assert.equal(
			Object.keys( sentMetrics ).filter( key => key.includes( 'jetpackOverhead' ) ).length,
			7
		);
		assert.equal(
			sentMetrics[ 'wp-admin-dashboard-jetpackOverhead-loadBlockingTime-staging' ],
			undefined
		);
		assert.equal(
			warnings.filter( message => /skipping Dashboard delta/.test( message ) ).length,
			1
		);
	} finally {
		global.fetch = origFetch;
	}
} );

test( 'an OK response with an unparseable body is a transport failure (exit 1) and leaks no token', async () => {
	const file = writeResults( 120 );
	const origFetch = global.fetch;
	// HTTP 200 but the body is not JSON; response.json() rejects with a token-bearing
	// error. This must surface as a transport/API failure (exit 1, suppressible), with
	// the token scrubbed from the message, the cause chain, and util.inspect.
	global.fetch = async () => ( {
		ok: true,
		status: 200,
		json: async () => {
			throw new Error( 'Unexpected token < for token=tok-json-500' );
		},
		text: async () => '<html>',
	} );
	let err;
	try {
		await silenced( () =>
			postToCodeVitals( file, {
				dryRun: false,
				codeVitalsUrl: 'https://codevitals.test',
				codeVitalsToken: 'tok-json-500',
			} )
		);
	} catch ( e ) {
		err = e;
	} finally {
		global.fetch = origFetch;
	}
	assert.ok( err, 'an unparseable OK body should reject' );
	assert.match( err.message, /invalid JSON/ );
	assert.equal( exitCodeForError( err ), 1 ); // post reached transport; not a local-data failure
	assert.ok(
		! inspect( err, { depth: 5 } ).includes( 'tok-json-500' ),
		'token must not survive anywhere in the error'
	);
} );

test( 'a non-http(s) CODEVITALS_URL fails closed as a validation error (exit 2), never reaching fetch', async () => {
	const file = writeResults( 120 );
	const origFetch = global.fetch;
	// A file:/ftp:/etc. base parses fine but must never reach fetch: a wrong scheme is a
	// local CODEVITALS_URL misconfiguration, so it has to exit 2 (unsuppressible), not the
	// generic exit 1 a fetch rejection would produce (which --allow-codevitals-failure hides).
	global.fetch = async () => {
		throw new Error( 'fetch must not be called for a non-http(s) URL' );
	};
	try {
		await assert.rejects(
			() =>
				silenced( () =>
					postToCodeVitals( file, {
						dryRun: false,
						codeVitalsUrl: 'file:///tmp/codevitals',
						codeVitalsToken: 'tok-file',
					} )
				),
			err => {
				assert.equal( err.name, 'ValidationError' );
				assert.equal( exitCodeForError( err ), VALIDATION_FAILED_EXIT_CODE );
				assert.match( err.message, /http\(s\)/ );
				return true;
			}
		);
	} finally {
		global.fetch = origFetch;
	}
} );

test( 'a non-OK CodeVitals response throws without leaking the token, even from the body', async () => {
	const file = writeResults( 120 );
	const origFetch = global.fetch;
	// A hostile/echoing error body that includes the token query param must still
	// be scrubbed everywhere, not just in the top-level message.
	global.fetch = async () => ( {
		ok: false,
		status: 500,
		text: async () => 'boom for token=tok-secret-500',
	} );
	try {
		await assert.rejects(
			() =>
				silenced( () =>
					postToCodeVitals( file, {
						dryRun: false,
						codeVitalsUrl: 'https://codevitals.test',
						codeVitalsToken: 'tok-secret-500',
					} )
				),
			err => {
				assert.match( err.message, /CodeVitals API error \(500\)/ );
				assert.ok( ! err.message.includes( 'tok-secret-500' ), 'message must be scrubbed' );
				assert.ok(
					! ( err.cause?.message ?? '' ).includes( 'tok-secret-500' ),
					'cause must be scrubbed'
				);
				assert.ok(
					! inspect( err, { depth: 5 } ).includes( 'tok-secret-500' ),
					'util.inspect must be scrubbed'
				);
				return true;
			}
		);
	} finally {
		global.fetch = origFetch;
	}
} );

test( 'a malformed CODEVITALS_URL leaks the token into neither the error nor the logs', async () => {
	const file = writeResults( 120 );
	const captured = [];
	const orig = { log: console.log, error: console.error, warn: console.warn };
	console.log = () => {};
	console.warn = () => {};
	console.error = ( ...a ) => captured.push( a.join( ' ' ) );
	let thrownErr;
	try {
		await postToCodeVitals( file, {
			dryRun: false,
			codeVitalsUrl: 'http://[::1', // malformed on purpose
			codeVitalsToken: 'tok-must-not-leak',
		} );
	} catch ( e ) {
		thrownErr = e;
	} finally {
		Object.assign( console, orig );
	}
	assert.ok(
		! thrownErr.message.includes( 'tok-must-not-leak' ),
		'token must not be in the thrown message'
	);
	assert.ok(
		! captured.join( '\n' ).includes( 'tok-must-not-leak' ),
		'token must not be in console output'
	);
	// A malformed base is local config, not a network outage: it must use the always-fatal
	// data-integrity code so --allow-codevitals-failure can never suppress it.
	assert.equal( thrownErr.name, 'ValidationError' );
	assert.equal( exitCodeForError( thrownErr ), VALIDATION_FAILED_EXIT_CODE );
} );

test( 'a token-bearing upstream error is redacted in the message, the cause, and util.inspect', async () => {
	const file = writeResults( 120 );
	const origFetch = global.fetch;
	// Simulate an upstream (e.g. undici) error that echoes the full request URL,
	// token included, in its message AND in a nested cause.
	global.fetch = async u => {
		const inner = new Error( `connect to ${ String( u ) } refused` );
		throw new Error( `request to ${ String( u ) } failed`, { cause: inner } );
	};
	let err;
	try {
		await silenced( () =>
			postToCodeVitals( file, {
				dryRun: false,
				codeVitalsUrl: 'https://codevitals.test',
				codeVitalsToken: 'tok-cause-leak',
			} )
		);
	} catch ( e ) {
		err = e;
	} finally {
		global.fetch = origFetch;
	}
	assert.ok( err, 'the live post should reject' );
	assert.ok( ! err.message.includes( 'tok-cause-leak' ), 'token must not be in the message' );
	assert.ok(
		! ( err.cause?.message ?? '' ).includes( 'tok-cause-leak' ),
		'token must not be in the cause message'
	);
	assert.ok(
		! inspect( err, { depth: 5 } ).includes( 'tok-cause-leak' ),
		'token must not survive in util.inspect of the whole error'
	);
} );

test( 'a token on a custom error property (and nested cause) is scrubbed too', async () => {
	const file = writeResults( 120 );
	const origFetch = global.fetch;
	// Native fetch never does this, but a non-native client might stash the
	// token-bearing URL on a custom field instead of (or besides) the message.
	global.fetch = async u => {
		const inner = new Error( 'socket closed' );
		inner.url = String( u ); // token-bearing, on a nested cause
		const outer = new Error( 'request failed', { cause: inner } );
		outer.requestUrl = String( u ); // token-bearing, on the top-level error
		throw outer;
	};
	let err;
	try {
		await silenced( () =>
			postToCodeVitals( file, {
				dryRun: false,
				codeVitalsUrl: 'https://codevitals.test',
				codeVitalsToken: 'tok-on-prop',
			} )
		);
	} catch ( e ) {
		err = e;
	} finally {
		global.fetch = origFetch;
	}
	assert.ok( err, 'the live post should reject' );
	assert.ok(
		! inspect( err, { depth: 5 } ).includes( 'tok-on-prop' ),
		'token must not survive on any custom property across the cause chain'
	);
} );

test( 'a token-bearing primitive string cause is scrubbed too', async () => {
	const file = writeResults( 120 );
	const origFetch = global.fetch;
	// `Error.cause` accepts any value. A non-native client may throw
	// `new Error( msg, { cause: someUrl } )` where the cause is a plain string, not an
	// Error. cause is non-enumerable, so this must be caught by the chain walk, not the
	// own-property pass — the gap this regression test pins.
	global.fetch = async u => {
		throw new Error( 'request failed', { cause: `connect to ${ String( u ) } refused` } );
	};
	let err;
	try {
		await silenced( () =>
			postToCodeVitals( file, {
				dryRun: false,
				codeVitalsUrl: 'https://codevitals.test',
				codeVitalsToken: 'tok-string-cause',
			} )
		);
	} catch ( e ) {
		err = e;
	} finally {
		global.fetch = origFetch;
	}
	assert.ok( err, 'the live post should reject' );
	assert.ok(
		! inspect( err, { depth: 5 } ).includes( 'tok-string-cause' ),
		'token must not survive in a primitive string cause'
	);
} );

test( 'a native abort (DOMException with a getter-only message) does not crash redaction', async () => {
	const file = writeResults( 120 );
	const origFetch = global.fetch;
	// A real fetch timeout rejects with a DOMException whose `message` is getter-only;
	// scrubbing it must not throw a TypeError out of the catch (it carries no token).
	global.fetch = async () => {
		throw new DOMException( 'This operation was aborted', 'AbortError' );
	};
	let err;
	try {
		await silenced( () =>
			postToCodeVitals( file, {
				dryRun: false,
				codeVitalsUrl: 'https://codevitals.test',
				codeVitalsToken: 'tok-abort',
			} )
		);
	} catch ( e ) {
		err = e;
	} finally {
		global.fetch = origFetch;
	}
	assert.ok( err, 'the live post should reject' );
	// The intended timeout message, not "Cannot set property message" from a failed write.
	assert.match( err.message, /timed out/ );
} );

// A response-body reader (json()/text()) that never settles on its own — only the fetch
// abort signal rejects it, the way undici aborts an in-flight body read. Proves the live-POST
// timer stays armed ACROSS the body read: if the production code cleared it after headers (the
// old shape), abort never fires, this hangs, and the per-test timeout fails instead of hanging
// forever. Mirrors dedupFetchStub's stallBodyUntilAbort for the live-POST path.
function bodyStallsUntilAbort( init ) {
	return new Promise( ( resolve, reject ) => {
		const abort = () => {
			const err = new Error( 'The operation was aborted' );
			err.name = 'AbortError';
			reject( err );
		};
		if ( init?.signal?.aborted ) {
			abort();
		} else {
			init?.signal?.addEventListener( 'abort', abort, { once: true } );
		}
	} );
}

test(
	'live POST body read stays bounded: a stalled OK json() body aborts to a timeout, not a hang',
	{ timeout: 20000 },
	async () => {
		// The live POST used to clear its abort timer right after fetch() resolved, leaving
		// response.json() unbounded — a server that sends 200 headers then stalls the body would
		// hang past the 30s timeout (undici's ~300s default at best). The timer now stays armed
		// through the body read, so the stalled json() aborts. postTimeoutMs=50 stands in for the
		// 30s production timer; the per-test timeout turns a reverted fix into a clean failure.
		const file = writeResults( 120 );
		const origFetch = global.fetch;
		global.fetch = async ( url, init ) => ( {
			ok: true,
			status: 200,
			text: async () => '',
			json: () => bodyStallsUntilAbort( init ),
		} );
		let err;
		try {
			await silenced( () =>
				postToCodeVitals( file, {
					dryRun: false,
					codeVitalsUrl: 'https://codevitals.test',
					codeVitalsToken: 'tok-stall-ok',
					postTimeoutMs: 50,
				} )
			);
		} catch ( e ) {
			err = e;
		} finally {
			global.fetch = origFetch;
		}
		assert.ok( err, 'a stalled OK body must abort, not hang' );
		assert.match( err.message, /timed out/, 'a body-read abort is a timeout, not "invalid JSON"' );
	}
);

test(
	'live POST body read stays bounded: a stalled non-OK text() body aborts to a timeout, not a hang',
	{ timeout: 20000 },
	async () => {
		// Same regression guard on the error branch: a non-OK response reads response.text() for
		// the error message, and that read must be bounded by the same armed timer. A 500 whose
		// body stalls aborts cleanly instead of hanging.
		const file = writeResults( 120 );
		const origFetch = global.fetch;
		global.fetch = async ( url, init ) => ( {
			ok: false,
			status: 500,
			json: async () => ( {} ),
			text: () => bodyStallsUntilAbort( init ),
		} );
		let err;
		try {
			await silenced( () =>
				postToCodeVitals( file, {
					dryRun: false,
					codeVitalsUrl: 'https://codevitals.test',
					codeVitalsToken: 'tok-stall-err',
					postTimeoutMs: 50,
				} )
			);
		} catch ( e ) {
			err = e;
		} finally {
			global.fetch = origFetch;
		}
		assert.ok( err, 'a stalled error body must abort, not hang' );
		assert.match( err.message, /timed out/ );
	}
);

test( 'a sanity-check failure suppresses the live POST entirely (atomic per-run posting)', async () => {
	// Posting valid metrics from a failed run would duplicate them when the build is retried.
	const extra = {
		key: 'extraMetric',
		name: 'Extra Metric',
		postToCodeVitals: true,
		metricKey: 'extra-metric-key',
		metricType: 'extratype',
	};
	SANITY_RANGES.extratype = { min: 0, max: 1000 };
	SCENARIOS.push( extra );
	const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'cv-mixed-' ) );
	const file = path.join( dir, 'results.json' );
	fs.writeFileSync(
		file,
		JSON.stringify( {
			git: { hash: 'h', branch: 'trunk' },
			measurements: {
				jetpackConnected: { summary: jetpackSummary() }, // valid LCP/TTFB/FCP survivors
				extraMetric: { summary: { median: 99999 } }, // outside [0,1000] → skipped, flags validationFailed
			},
		} )
	);
	const origFetch = global.fetch;
	let fetchCalls = 0;
	global.fetch = async () => {
		fetchCalls++;
		return { ok: true, status: 200, json: async () => ( {} ) };
	};
	let result;
	try {
		result = await silenced( () =>
			postToCodeVitals( file, {
				dryRun: false,
				codeVitalsUrl: 'https://codevitals.test',
				codeVitalsToken: 'tok-mixed',
			} )
		);
	} finally {
		global.fetch = origFetch;
		SCENARIOS.pop();
		delete SANITY_RANGES.extratype;
		fs.rmSync( dir, { recursive: true, force: true } );
	}
	assert.equal( fetchCalls, 0, 'a run with a validation failure must never reach fetch' );
	assert.equal( result.posted, false );
	// main() maps this to the always-fatal data-integrity exit 2, which
	// --allow-codevitals-failure can never suppress.
	assert.equal( result.validationFailed, true );
} );

// --- isDirectInvocation (the run-when-direct guard) ---

test( 'isDirectInvocation: a file matches itself', () => {
	const real = fileURLToPath( import.meta.url );
	assert.equal( isDirectInvocation( real, real ), true );
} );

test( 'isDirectInvocation: a non-existent invocation path is not a direct run', () => {
	assert.equal( isDirectInvocation( fileURLToPath( import.meta.url ), '/no/such/path' ), false );
} );

test( 'isDirectInvocation: a missing argv is not a direct run', () => {
	assert.equal( isDirectInvocation( fileURLToPath( import.meta.url ), undefined ), false );
} );

// --- CLI end to end (R2-C regression: must run from a path with a space) ---

test( 'the CLI runs main() when invoked directly from a path containing a space', () => {
	const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'cv has space-' ) );
	fs.copyFileSync(
		path.join( SCRIPTS_DIR, 'post-to-codevitals.js' ),
		path.join( dir, 'post-to-codevitals.js' )
	);
	fs.copyFileSync( path.join( SCRIPTS_DIR, 'scenarios.js' ), path.join( dir, 'scenarios.js' ) );
	// Declare the temp copy as ESM. Without this, a `.js` file with `import` only
	// runs as a module on Node versions where syntax detection is on by default
	// (22.7+); on the lower half of this package's >=20.11 range it throws
	// "Cannot use import statement outside a module" and the test fails spuriously.
	fs.writeFileSync( path.join( dir, 'package.json' ), '{ "type": "module" }' );
	const results = writeResults( 120 );
	try {
		const out = execFileSync( 'node', [ path.join( dir, 'post-to-codevitals.js' ), '--dry-run' ], {
			encoding: 'utf8',
			env: { ...process.env, RESULTS_PATH: results },
		} );
		assert.match( out, /DRY RUN/ ); // empty output would mean main() was skipped
		assert.match( out, new RegExp( LCP_KEY ) );
	} finally {
		fs.rmSync( dir, { recursive: true, force: true } );
	}
} );

test( 'the CLI exits with the validation code on an out-of-range dry run', () => {
	const results = writeResults( 70000 ); // LCP far outside [100, 60000]
	const env = { ...process.env, RESULTS_PATH: results };
	delete env.CODEVITALS_TOKEN; // a dry run needs no token; prove it still fails closed
	let status, output;
	try {
		execFileSync( 'node', [ path.join( SCRIPTS_DIR, 'post-to-codevitals.js' ), '--dry-run' ], {
			encoding: 'utf8',
			env,
			stdio: [ 'ignore', 'pipe', 'pipe' ],
		} );
		status = 0;
	} catch ( err ) {
		status = err.status;
		output = `${ err.stdout ?? '' }${ err.stderr ?? '' }`;
	}
	// CI keys on the exit code; an out-of-range metric must use the data-integrity
	// code (not a generic 1) so the runner can never suppress it.
	assert.equal( status, VALIDATION_FAILED_EXIT_CODE );
	assert.match( output, /Sanity check failed/ );
} );

test( 'the CLI exits with the validation code when there are no metrics to post', () => {
	const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'cv-empty-' ) );
	const file = path.join( dir, 'results.json' );
	// A well-formed results file with no usable measurements: nothing posts. This is a
	// local data-integrity failure, so it must exit 2 (unsuppressible), not a generic 1.
	fs.writeFileSync(
		file,
		JSON.stringify( { git: { hash: 'h', branch: 'trunk' }, measurements: {} } )
	);
	const env = { ...process.env, RESULTS_PATH: file };
	delete env.CODEVITALS_TOKEN;
	let status, output;
	try {
		execFileSync( 'node', [ path.join( SCRIPTS_DIR, 'post-to-codevitals.js' ), '--dry-run' ], {
			encoding: 'utf8',
			env,
			stdio: [ 'ignore', 'pipe', 'pipe' ],
		} );
		status = 0;
	} catch ( err ) {
		status = err.status;
		output = `${ err.stdout ?? '' }${ err.stderr ?? '' }`;
	} finally {
		fs.rmSync( dir, { recursive: true, force: true } );
	}
	assert.equal( status, VALIDATION_FAILED_EXIT_CODE );
	assert.match( output, /No metrics to post/ );
} );

// --- run-performance-tests.js: the build-fail decision (cross-file contract) ---
// The poster sets the exit code; the runner decides whether it fails the build.
// These pin that the validation/outage split survives a future runner refactor.

test( 'shouldFailBuildOnPostError: a validation failure (exit 2) is always fatal', () => {
	const validation = { status: VALIDATION_FAILED_EXIT_CODE };
	// Even with --allow-codevitals-failure set, local bad data must fail the build.
	assert.equal( shouldFailBuildOnPostError( validation, true ), true );
	assert.equal( shouldFailBuildOnPostError( validation, false ), true );
} );

test( 'shouldFailBuildOnPostError: a transport failure is suppressible only with the flag', () => {
	assert.equal( shouldFailBuildOnPostError( { status: 1 }, true ), false ); // outage tolerated
	assert.equal( shouldFailBuildOnPostError( { status: 1 }, false ), true ); // fatal by default
	assert.equal( shouldFailBuildOnPostError( undefined, true ), false ); // unknown exit, flag set
	assert.equal( shouldFailBuildOnPostError( undefined, false ), true );
} );

// --- resolvePostTimestamp (stamp commit time, not build time) ---

test( 'resolvePostTimestamp prefers the results commit time over env and build time', () => {
	const ts = resolvePostTimestamp(
		{ git: { timestamp: 1700000000000 } },
		{ commitTimestampMs: '1600000000000' }
	);
	assert.equal( ts, 1700000000000 );
} );

test( 'resolvePostTimestamp falls back to the env commit time (numeric string ok)', () => {
	const ts = resolvePostTimestamp( { git: {} }, { commitTimestampMs: '1600000000000' } );
	assert.equal( ts, 1600000000000 );
} );

test( 'resolvePostTimestamp drops the env commit time when the results file names a different commit', async () => {
	const before = Date.now();
	// A stale results file (hash but no timestamp) plus an inherited env pair for a
	// DIFFERENT commit: the env timestamp must not stamp the results-file hash, so the
	// poster falls back to build time (with the warning) instead of mixing provenance.
	const ts = await silenced( () =>
		resolvePostTimestamp(
			{ git: { hash: 'results-hash' } },
			{ gitHash: 'env-hash', commitTimestampMs: '1600000000000' }
		)
	);
	assert.notEqual( ts, 1600000000000, 'the mismatched env timestamp is not posted' );
	assert.ok( ts >= before && ts <= Date.now() + 1000, 'falls back to build time' );
} );

test( 'resolvePostTimestamp keeps the env commit time when it matches the posted hash', () => {
	// Same hash on both sides (the normal runner handoff): the env pair is provenance-safe.
	assert.equal(
		resolvePostTimestamp(
			{ git: { hash: 'same-hash' } },
			{ gitHash: 'same-hash', commitTimestampMs: '1600000000000' }
		),
		1600000000000
	);
} );

test( 'resolvePostTimestamp rejects non-positive / non-numeric values and uses build time', async () => {
	const before = Date.now();
	// git.timestamp 0 and a non-numeric env value are both invalid → build-time fallback.
	const ts = await silenced( () =>
		resolvePostTimestamp( { git: { timestamp: 0 } }, { commitTimestampMs: 'not-a-number' } )
	);
	assert.ok( ts >= before && ts <= Date.now() + 1000, 'falls back to the current time' );
	// A negative epoch must never be posted, even if present.
	const fromNegative = await silenced( () =>
		resolvePostTimestamp( { git: { timestamp: -5 } }, {} )
	);
	assert.ok( fromNegative > 0, 'a negative timestamp is rejected in favour of build time' );
} );

test( 'resolvePostTimestamp rejects unit errors (epoch seconds, micro/nanoseconds) as implausible', async () => {
	const before = Date.now();
	// A 10-digit epoch-*seconds* value (e.g. 1700000000) would post as 1970-01-20 if taken
	// as ms. It must be rejected, not silently backdated into the append-only trend.
	const fromSeconds = await silenced( () =>
		resolvePostTimestamp( { git: { timestamp: 1700000000 } }, {} )
	);
	assert.notEqual( fromSeconds, 1700000000, 'epoch-seconds value is not posted verbatim' );
	assert.ok(
		fromSeconds >= before && fromSeconds <= Date.now() + 1000,
		'an epoch-seconds value falls back to build time'
	);
	// Micro/nanosecond magnitudes are far in the future and equally implausible as ms.
	const fromMicros = await silenced( () =>
		resolvePostTimestamp( { git: {} }, { commitTimestampMs: '1700000000000000' } )
	);
	assert.ok(
		fromMicros >= before && fromMicros <= Date.now() + 1000,
		'a microsecond-magnitude value falls back to build time'
	);
	// A real epoch-ms value at the window edges is still accepted unchanged.
	assert.equal(
		resolvePostTimestamp( { git: { timestamp: 1_000_000_000_000 } }, {} ),
		1_000_000_000_000,
		'a plausible epoch-ms value passes through'
	);
} );

test( 'a dry-run payload is stamped with the commit time from the results file', async () => {
	const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'cv-ts-' ) );
	const file = path.join( dir, 'results.json' );
	fs.writeFileSync(
		file,
		JSON.stringify( {
			git: { hash: 'h', branch: 'trunk', timestamp: 1700000000000 },
			measurements: { jetpackConnected: { summary: jetpackSummary() } },
		} )
	);
	try {
		const result = await silenced( () => postToCodeVitals( file, { dryRun: true } ) );
		assert.equal( result.payload.timestamp, 1700000000000 );
	} finally {
		fs.rmSync( dir, { recursive: true, force: true } );
	}
} );

// --- assertCaptureComplete (content-completeness guard for the bundle-size capture) ---

test( 'assertCaptureComplete throws when the resource count is below the scenario floor', () => {
	// A partial/truncated capture (here 12 resources against a floor of 40) must fail the
	// iteration so its undercounted decodedBytesKB never reaches the append-only key.
	assert.throws(
		() => assertCaptureComplete( { totalRequests: 12 }, { minResourceCount: 40 } ),
		/Incomplete capture: 12 resources < expected minimum 40/
	);
} );

test( 'assertCaptureComplete passes at and above the floor', () => {
	// Inclusive floor (== is fine), and the real ~80-resource load clears it comfortably.
	assert.doesNotThrow( () =>
		assertCaptureComplete( { totalRequests: 40 }, { minResourceCount: 40 } )
	);
	assert.doesNotThrow( () =>
		assertCaptureComplete( { totalRequests: 81 }, { minResourceCount: 40 } )
	);
} );

test( 'assertCaptureComplete is a no-op for a scenario without a floor (e.g. the Dashboard)', () => {
	// The Dashboard scenario declares no minResourceCount, so the guard never fires for it.
	assert.doesNotThrow( () => assertCaptureComplete( { totalRequests: 3 }, {} ) );
} );

// --- assertExpectedUrl (wrong-page guard for a targeted scenario) ---

test( 'assertExpectedUrl passes when the final URL contains the expected route', () => {
	// The pinned inbox route survives, so the iteration proceeds and posts to the responses keys.
	assert.doesNotThrow( () =>
		assertExpectedUrl(
			'http://localhost:8083/wp-admin/admin.php?page=jetpack-forms-responses-wp-admin&p=/responses/inbox',
			'/responses/inbox'
		)
	);
} );

test( 'assertExpectedUrl decodes a percent-encoded route before matching', () => {
	// page.url() often returns the route still percent-encoded (%2F). The guard decodes first, so
	// the encoded form must match the same way the decoded form does.
	assert.doesNotThrow( () =>
		assertExpectedUrl(
			'http://localhost:8083/wp-admin/admin.php?page=jetpack-forms-responses-wp-admin&p=%2Fresponses%2Finbox',
			'/responses/inbox'
		)
	);
} );

test( 'assertExpectedUrl throws when a redirect strips the expected route', () => {
	// The concrete threat: class-dashboard.php redirects the bare page URL to the forms LIST, which
	// drops the pinned `p`. The final URL no longer contains the inbox route, so the run fails
	// closed instead of posting forms-list bytes to the responses-inbox keys.
	assert.throws(
		() =>
			assertExpectedUrl(
				'http://localhost:8083/wp-admin/admin.php?page=jetpack-forms-responses-wp-admin',
				'/responses/inbox'
			),
		/Wrong page: expected URL to include "\/responses\/inbox"/
	);
} );

test( 'assertExpectedUrl fails closed on an undecodable URL rather than throwing an opaque URIError', () => {
	// A malformed percent-sequence (%E0%A4%A) makes decodeURIComponent throw. The guard catches it
	// and re-throws as a wrong-page error, so the iteration still fails closed (no post) with a
	// message that names the URL instead of an opaque URIError.
	assert.throws(
		() => assertExpectedUrl( 'http://localhost:8083/x?p=%E0%A4%A', '/responses/inbox' ),
		/Wrong page: could not decode final URL/
	);
} );

test( 'assertExpectedUrl is a no-op when the scenario declares no expected route', () => {
	// The Dashboard scenario declares no expectUrlIncludes, so the guard never fires for it —
	// even a totally unrelated URL is accepted.
	assert.doesNotThrow( () => assertExpectedUrl( 'http://localhost:8083/anything', null ) );
} );

// --- summarizeResources (the decodedBytesKB source aggregation) ---

test( 'summarizeResources sums decodedBodySize across every resource, including warm-cache zero-transfer ones', () => {
	// The core contract of the whole metric: a cached resource reports transferSize 0 but keeps its
	// real decodedBodySize, and it MUST still count toward the bundle size — that is the entire
	// reason the metric reads decoded bytes instead of transfer size.
	const stats = summarizeResources( [
		{ initiatorType: 'script', transferSize: 0, decodedBodySize: 900 * 1024 },
		{ initiatorType: 'script', transferSize: 5 * 1024, decodedBodySize: 100 * 1024 },
	] );
	assert.equal( stats.totalDecodedBodySizeKB, 1000 ); // 900 + 100, cache-independent
	assert.equal( stats.totalTransferSizeKB, 5 ); // only the uncached transfer counts
	assert.equal( stats.totalRequests, 2 );
} );

test( 'summarizeResources treats missing/zero sizes as 0 and a missing initiatorType as "other"', () => {
	// Cross-origin resources without Timing-Allow-Origin report 0 sizes, and entries can arrive with
	// fields absent. Both must contribute 0 bytes (never NaN) and bucket under 'other'.
	const stats = summarizeResources( [
		{ initiatorType: 'link', transferSize: 0, decodedBodySize: 0 },
		{}, // no fields at all
	] );
	assert.equal( stats.totalDecodedBodySizeKB, 0 );
	assert.equal( stats.totalTransferSizeKB, 0 );
	assert.equal( stats.totalRequests, 2 );
	assert.equal( stats.byType.link, 1 );
	assert.equal( stats.byType.other, 1 );
} );

test( 'summarizeResources buckets requests by initiatorType', () => {
	const stats = summarizeResources( [
		{ initiatorType: 'script', decodedBodySize: 1024 },
		{ initiatorType: 'script', decodedBodySize: 1024 },
		{ initiatorType: 'css', decodedBodySize: 1024 },
	] );
	assert.deepEqual( stats.byType, { script: 2, css: 1 } );
} );

test( 'summarizeResources rounds KB to the nearest integer', () => {
	// 1536 bytes = 1.5 KB rounds to 2; the posted metric is whole KB.
	const stats = summarizeResources( [ { initiatorType: 'img', decodedBodySize: 1536 } ] );
	assert.equal( stats.totalDecodedBodySizeKB, 2 );
} );

test( 'summarizeResources returns coherent zeros for an empty capture (never NaN)', () => {
	// An empty resource list is the degenerate capture the minResourceCount floor rejects; the
	// summariser itself must still return zeros, not NaN, so the floor is what fails the iteration.
	assert.deepEqual( summarizeResources( [] ), {
		totalRequests: 0,
		totalTransferSizeKB: 0,
		totalDecodedBodySizeKB: 0,
		byType: {},
	} );
} );

// --- buildSummary: per-field aggregation ---

test( 'buildSummary aggregates every field into its own block and mirrors LCP flat', () => {
	// Each field gets a nested { median, mean, min, max, stdDev } block, and the LCP block is
	// ALSO mirrored flat on the summary root so the poster's legacy metricKey path and older
	// readers of summary.median keep working. TTFB/FCP are aggregated for the first time here.
	const results = [
		{ lcp: 100, metrics: { lcp: 100, ttfb: 50, fcp: 200 } },
		{ lcp: 200, metrics: { lcp: 200, ttfb: 70, fcp: 400 } },
		{ lcp: 300, metrics: { lcp: 300, ttfb: 90, fcp: 600 } },
	];
	const summary = buildSummary( results, 3 );

	// Nested per-field blocks (what the multi-metric poster path reads: summary.<field>.median).
	assert.deepEqual( summary.lcp, { median: 200, mean: 200, min: 100, max: 300, stdDev: 82 } );
	assert.equal( summary.ttfb.median, 70 );
	assert.equal( summary.fcp.median, 400 );
	assert.equal( summary.fcp.min, 200 );
	assert.equal( summary.fcp.max, 600 );

	// Flat top-level mirror of LCP (backward-compat) — byte-for-byte the old LCP-only summary.
	assert.equal( summary.median, 200 );
	assert.equal( summary.mean, 200 );
	assert.equal( summary.min, 100 );
	assert.equal( summary.max, 300 );
	assert.equal( summary.stdDev, 82 );

	// Iteration counters preserved.
	assert.equal( summary.successfulIterations, 3 );
	assert.equal( summary.totalIterations, 3 );
} );

test( 'buildSummary flat LCP mirror matches the old LCP-only summary exactly', () => {
	// Pins that LCP stays byte-for-byte: same value source (r.lcp), same rounding, same number.
	const lcpValues = [ 111, 222, 333, 444 ];
	const results = lcpValues.map( lcp => ( { lcp, metrics: { lcp, ttfb: 40, fcp: 300 } } ) );
	const summary = buildSummary( results, 4 );
	assert.equal( summary.median, 278 ); // (222+333)/2 = 277.5 → round 278
	assert.equal( summary.min, 111 );
	assert.equal( summary.max, 444 );
	assert.equal( summary.lcp.median, summary.median ); // nested and flat agree
} );

test( 'buildSummary omits a field with no finite samples so the poster fails closed', () => {
	// A field the browser never captured (all null) must be omitted — not a fabricated 0 —
	// so extractScenarioMetrics reads undefined and checkSanityRange rejects it downstream.
	const results = [
		{ lcp: 100, metrics: { lcp: 100, ttfb: null, fcp: 200 } },
		{ lcp: 200, metrics: { lcp: 200, ttfb: null, fcp: 400 } },
	];
	const summary = buildSummary( results, 2 );
	assert.equal( summary.ttfb, undefined, 'no finite TTFB sample → omitted, not 0' );
	assert.ok( summary.lcp && summary.fcp, 'fields with samples are still aggregated' );
	assert.equal( summary.median, 150 ); // flat LCP mirror still present
} );

test( 'buildSummary drops individual non-finite samples before aggregating a field', () => {
	// A field present on some iterations but null on others aggregates only the finite ones.
	const results = [
		{ lcp: 100, metrics: { lcp: 100, ttfb: 60, fcp: 200 } },
		{ lcp: 200, metrics: { lcp: 200, ttfb: null, fcp: 400 } }, // ttfb missing this run
		{ lcp: 300, metrics: { lcp: 300, ttfb: 80, fcp: 600 } },
	];
	const summary = buildSummary( results, 3 );
	assert.equal( summary.ttfb.median, 70 ); // median of [60, 80], the null dropped
	assert.equal( summary.ttfb.min, 60 );
	assert.equal( summary.ttfb.max, 80 );
} );

test( 'buildSummary omits a field whose finite samples miss a strict majority of iterations', () => {
	// A field captured on only a minority of runs (here TTFB on 1 of 3) is too thin to post:
	// a lone sample would land as a full "median" (stdDev 0) in the append-only store. Below
	// the strict-majority floor the field is omitted so the poster fails closed instead. LCP/FCP,
	// captured on every run, still aggregate with their real values.
	const results = [
		{ lcp: 100, metrics: { lcp: 100, ttfb: 60, fcp: 200 } },
		{ lcp: 200, metrics: { lcp: 200, ttfb: null, fcp: 400 } },
		{ lcp: 300, metrics: { lcp: 300, ttfb: null, fcp: 600 } },
	];
	const summary = buildSummary( results, 3 );
	assert.equal( summary.ttfb, undefined, '1 of 3 finite TTFB → below strict majority → omitted' );
	assert.equal( summary.lcp.median, 200, 'majority-covered LCP still aggregates its real median' );
	assert.equal( summary.fcp.median, 400, 'majority-covered FCP still aggregates its real median' );
	assert.equal( summary.median, 200, 'flat LCP mirror unaffected' );
} );

test( 'buildSummary strict-majority floor: even-count 1-of-2 is omitted, but single-iteration 1-of-1 is kept', () => {
	// finite*2 > n. The even-count edge (1 of 2) must NOT post — that is the case a ceil(n/2)
	// floor would have let through. A single-iteration run (1 of 1) must still post, or
	// ITERATIONS=1 could never report a metric.
	const twoRuns = [
		{ lcp: 100, metrics: { lcp: 100, ttfb: 60, fcp: 200 } },
		{ lcp: 200, metrics: { lcp: 200, ttfb: null, fcp: 400 } }, // ttfb finite on only 1 of 2
	];
	const twoSummary = buildSummary( twoRuns, 2 );
	assert.equal(
		twoSummary.ttfb,
		undefined,
		'1 of 2 finite TTFB → not a strict majority → omitted'
	);
	assert.ok( twoSummary.lcp && twoSummary.fcp, 'fields finite on both runs still aggregate' );

	const oneRun = [ { lcp: 150, metrics: { lcp: 150, ttfb: 55, fcp: 300 } } ];
	const oneSummary = buildSummary( oneRun, 1 );
	assert.equal(
		oneSummary.ttfb.median,
		55,
		'1 of 1 finite TTFB → kept (single-iteration runs work)'
	);
	assert.equal( oneSummary.median, 150, 'single-iteration LCP still mirrored flat' );
} );

test( 'Server-Timing captures ms, bytes and count without inventing template metrics', () => {
	const header =
		'cache;desc="hit, warm; \\"quoted\\"", wp-total;dur=123.456, wp-memory-usage;dur=20971520, wp-db-queries;dur=42';
	const metrics = parseServerTiming( header );
	assert.deepEqual( metrics, { wpTotal: 123.456, wpMemoryUsage: 20971520, wpDbQueries: 42 } );
	const summary = buildSummary( [ { lcp: 200, metrics } ], 1 );
	assert.equal( summary.wpTotal.median, 123 );
	assert.equal( summary.wpMemoryUsage.median, 20971520 );
	assert.equal( summary.wpDbQueries.median, 42 );
} );

test( 'Server-Timing rejects missing, duplicate and invalid durations', () => {
	assert.throws( () => parseServerTiming( '"' + '\\"'.repeat( 4096 ) ), /exceeds 4096/ );
	const suffix = ', wp-memory-usage;dur=20971520, wp-db-queries;dur=42';
	for ( const header of [ null, '', 'wp-total;dur=10' ] ) {
		assert.throws( () => parseServerTiming( header ), /Missing Server-Timing/ );
	}
	for ( const value of [ '', '-1', 'NaN', 'Infinity', '1e3', '"10"', '12ms' ] ) {
		assert.throws(
			() => parseServerTiming( `wp-total;dur=${ value }${ suffix }` ),
			/Invalid Server-Timing/
		);
	}
	for ( const total of [
		'wp-total',
		'wp-total;dur=10;dur=20',
		'wp-total;dur=10, wp-total;dur=20',
	] ) {
		assert.throws( () => parseServerTiming( total + suffix ), /Invalid Server-Timing/ );
	}
	assert.throws(
		() => parseServerTiming( 'wp-total;dur=10' + suffix.replace( '42', '42.5' ) ),
		/Invalid Server-Timing/
	);
} );

test( 'dry payload carries exactly twelve typed staging backend keys with integer bytes and counts', async () => {
	const file = writeResults( 120, { forms: {}, myJetpack: {} } );
	const data = JSON.parse( fs.readFileSync( file, 'utf8' ) );
	data.measurements[ 'jetpackConnected-noJetpack' ] = { summary: jetpackSummary() };
	fs.writeFileSync( file, JSON.stringify( data ) );
	const result = await silenced( () => postToCodeVitals( file, { dryRun: true } ) );
	assert.equal( result.posted, false );
	assert.equal( result.validationFailed, false );
	const prefixes = [
		'wp-admin-dashboard-connection-sim',
		'forms-responses-connection-sim',
		'my-jetpack-connection-sim',
		'wp-admin-dashboard-noJetpack',
	];
	for ( const prefix of prefixes ) {
		assert.equal( result.payload.metrics[ `${ prefix }-wp-total-staging` ], 100 );
		assert.equal( result.payload.metrics[ `${ prefix }-wp-memory-usage-staging` ], 20971520 );
		assert.equal( result.payload.metrics[ `${ prefix }-wp-db-queries-staging` ], 42 );
	}
	assert.equal( Object.keys( result.payload.metrics ).length, 36 );
	assert.ok(
		! Object.keys( result.payload.metrics ).some( key =>
			/wp-(before-template|template)/.test( key )
		)
	);
	const backendScenarios = SCENARIOS.filter( scenario =>
		scenario.metrics.some( metric =>
			[ 'wpTotal', 'wpMemoryUsage', 'wpDbQueries' ].includes( metric.field )
		)
	);
	assert.deepEqual(
		backendScenarios.map( scenario => scenario.key ),
		[ 'jetpackConnected', 'formsResponses', 'myJetpack', 'jetpackConnected-noJetpack' ]
	);
	for ( const scenario of backendScenarios ) {
		for ( const [ field, unit ] of [
			[ 'wpTotal', 'ms' ],
			[ 'wpMemoryUsage', 'bytes' ],
			[ 'wpDbQueries', 'count' ],
		] ) {
			assert.equal( scenario.metrics.find( metric => metric.field === field ).unit, unit );
		}
	}
	for ( const key of [ 'formsResponses', 'myJetpack' ] ) {
		const scenario = SCENARIOS.find( s => s.key === key );
		assert.equal( scenario.metrics.find( metric => metric.field === 'tbt' ).unit, 'ms' );
	}
} );

test( 'a zero median for every backend type refuses the dry payload', async () => {
	for ( const field of [ 'wpTotal', 'wpMemoryUsage', 'wpDbQueries' ] ) {
		const summary = jetpackSummary();
		summary[ field ].median = 0;
		const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'cv-backend-zero-' ) );
		const file = path.join( dir, 'results.json' );
		fs.writeFileSync( file, JSON.stringify( { measurements: { jetpackConnected: { summary } } } ) );
		try {
			const result = await silenced( () => postToCodeVitals( file, { dryRun: true } ) );
			assert.equal( result.validationFailed, true, field );
			assert.equal( result.posted, false, field );
		} finally {
			fs.rmSync( dir, { recursive: true } );
		}
	}
} );

test( 'missing backend summary refuses the whole live post before any network call', async () => {
	const summary = jetpackSummary();
	delete summary.wpMemoryUsage;
	const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'cv-server-timing-' ) );
	const file = path.join( dir, 'results.json' );
	fs.writeFileSync( file, JSON.stringify( { measurements: { jetpackConnected: { summary } } } ) );
	const originalFetch = global.fetch;
	let fetched = false;
	global.fetch = async () => {
		fetched = true;
		throw new Error( 'unexpected fetch' );
	};
	try {
		const result = await silenced( () => postToCodeVitals( file, { dryRun: false } ) );
		assert.equal( result.validationFailed, true );
		assert.equal( result.posted, false );
		assert.equal( fetched, false );
	} finally {
		global.fetch = originalFetch;
		fs.rmSync( dir, { recursive: true } );
	}
} );

test( 'buildSummary aggregates decodedBytesKB from the per-iteration metrics block', () => {
	// Identical resource loads give the same whole-KB decoded size, so the median is exact to that precision.
	const results = [
		{ lcp: 100, metrics: { lcp: 100, ttfb: 50, fcp: 200, decodedBytesKB: 5600 } },
		{ lcp: 200, metrics: { lcp: 200, ttfb: 70, fcp: 400, decodedBytesKB: 5602 } },
		{ lcp: 300, metrics: { lcp: 300, ttfb: 90, fcp: 600, decodedBytesKB: 5601 } },
	];
	const summary = buildSummary( results, 3 );
	assert.deepEqual( summary.decodedBytesKB, {
		median: 5601,
		mean: 5601,
		min: 5600,
		max: 5602,
		stdDev: 1,
	} );
	// The timing fields and the flat LCP mirror are unaffected by the added field.
	assert.equal( summary.lcp.median, 200 );
	assert.equal( summary.median, 200 );
} );

test( 'buildSummary omits decodedBytesKB when no iteration captured it (fail closed)', () => {
	// A run where the resource payload was never captured (all undefined) must omit the field,
	// not fabricate a 0, so the poster's sanity check rejects it rather than posting a bogus
	// bundle size to the append-only store.
	const results = [
		{ lcp: 100, metrics: { lcp: 100, ttfb: 50, fcp: 200 } },
		{ lcp: 200, metrics: { lcp: 200, ttfb: 70, fcp: 400 } },
	];
	const summary = buildSummary( results, 2 );
	assert.equal( summary.decodedBytesKB, undefined, 'no decoded sample → omitted, not 0' );
} );

// --- commit-time plumbing: getGitInfo reads the producer side (real temp git repo) ---

/**
 * Make a throwaway git repo with one commit and return its dir. `body` becomes the
 * commit message body (used to exercise Upstream-Ref parsing). Caller removes the dir.
 */
function initTempGitRepo( body = '' ) {
	const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'cv-git-' ) );
	const git = args => execFileSync( 'git', args, { cwd: dir, stdio: 'pipe' } );
	git( [ 'init', '-q', '-b', 'trunk' ] );
	git( [ 'config', 'user.email', 't@example.com' ] );
	git( [ 'config', 'user.name', 'Test' ] );
	git( [ 'config', 'commit.gpgsign', 'false' ] );
	fs.writeFileSync( path.join( dir, 'file.txt' ), 'x' );
	git( [ 'add', '-A' ] );
	git( [ 'commit', '-q', '-m', 'subject', ...( body ? [ '-m', body ] : [] ) ] );
	return dir;
}

test( 'getGitInfo: plain commit → hash is mirror HEAD and committedAtMs is %ct × 1000', () => {
	const savedCommit = process.env.GIT_COMMIT;
	delete process.env.GIT_COMMIT; // don't let the host env override hash selection
	const dir = initTempGitRepo();
	try {
		const head = execFileSync( 'git', [ 'rev-parse', 'HEAD' ], { cwd: dir, stdio: 'pipe' } )
			.toString()
			.trim();
		const ct = Number(
			execFileSync( 'git', [ 'show', '-s', '--format=%ct', 'HEAD' ], { cwd: dir, stdio: 'pipe' } )
				.toString()
				.trim()
		);
		const info = getGitInfo( dir );
		assert.equal( info.hash, head );
		assert.equal( info.mirrorHash, head );
		assert.equal( info.branch, 'trunk' );
		assert.equal( info.committedAtMs, ct * 1000, 'commit time is epoch seconds × 1000' );
	} finally {
		if ( savedCommit === undefined ) {
			delete process.env.GIT_COMMIT;
		} else {
			process.env.GIT_COMMIT = savedCommit;
		}
		fs.rmSync( dir, { recursive: true, force: true } );
	}
} );

for ( const length of [ 40, 64 ] ) {
	test( `getGitInfo: a ${ length }-character Upstream-Ref hash wins over the mirror hash`, () => {
		const savedCommit = process.env.GIT_COMMIT;
		delete process.env.GIT_COMMIT;
		const upstream = 'a'.repeat( length );
		const dir = initTempGitRepo(
			`Upstream-Ref: Automattic/jetpack@${ upstream }\nOther-Trailer: value`
		);
		try {
			const head = execFileSync( 'git', [ 'rev-parse', 'HEAD' ], { cwd: dir, stdio: 'pipe' } )
				.toString()
				.trim();
			const info = getGitInfo( dir );
			assert.equal( info.hash, upstream, 'hash comes from the Upstream-Ref, not mirror HEAD' );
			assert.equal( info.mirrorHash, head, 'mirrorHash still tracks the real checkout' );
			assert.ok( info.committedAtMs > 0 );
		} finally {
			if ( savedCommit === undefined ) {
				delete process.env.GIT_COMMIT;
			} else {
				process.env.GIT_COMMIT = savedCommit;
			}
			fs.rmSync( dir, { recursive: true, force: true } );
		}
	} );
}

for ( const length of [ 41, 65 ] ) {
	test( `getGitInfo: a ${ length }-character Upstream-Ref hash falls back to mirror HEAD`, () => {
		const savedCommit = process.env.GIT_COMMIT;
		delete process.env.GIT_COMMIT;
		const dir = initTempGitRepo( `Upstream-Ref: Automattic/jetpack@${ 'a'.repeat( length ) }` );
		try {
			const head = execFileSync( 'git', [ 'rev-parse', 'HEAD' ], { cwd: dir, stdio: 'pipe' } )
				.toString()
				.trim();
			assert.equal( getGitInfo( dir ).hash, head );
		} finally {
			if ( savedCommit === undefined ) {
				delete process.env.GIT_COMMIT;
			} else {
				process.env.GIT_COMMIT = savedCommit;
			}
			fs.rmSync( dir, { recursive: true, force: true } );
		}
	} );
}

test( 'getGitInfo: a non-git directory degrades to unknown hash and null commit time', () => {
	const savedCommit = process.env.GIT_COMMIT;
	delete process.env.GIT_COMMIT;
	const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'cv-nogit-' ) );
	try {
		const info = getGitInfo( dir );
		assert.equal( info.hash, 'unknown' );
		assert.equal( info.mirrorHash, 'unknown' );
		assert.equal(
			info.committedAtMs,
			null,
			'no git metadata → null, so the poster build-time falls back'
		);
	} finally {
		if ( savedCommit === undefined ) {
			delete process.env.GIT_COMMIT;
		} else {
			process.env.GIT_COMMIT = savedCommit;
		}
		fs.rmSync( dir, { recursive: true, force: true } );
	}
} );

// --- resolveCommitTimestampEnv (GIT_COMMIT + GIT_COMMIT_TIMESTAMP_MS are a paired override) ---

test( 'resolveCommitTimestampEnv: paired override honored, lone timestamp dropped, source surfaced', () => {
	const headInfo = { committedAtMs: 1700000000000 };

	// Paired override (both env vars set): the caller-supplied timestamp wins, no warning.
	const paired = resolveCommitTimestampEnv( headInfo, {
		GIT_COMMIT: 'deadbeef',
		GIT_COMMIT_TIMESTAMP_MS: '1600000000000',
	} );
	assert.equal( paired.value, '1600000000000' );
	assert.equal( paired.warn, false );

	// Lone GIT_COMMIT_TIMESTAMP_MS (no hash override) is orphaned → dropped for HEAD time,
	// so it can't stamp HEAD's hash with an unrelated time. This is R4-IMPORTANT-1.
	const lone = resolveCommitTimestampEnv( headInfo, { GIT_COMMIT_TIMESTAMP_MS: '999' } );
	assert.equal( lone.value, '1700000000000', 'a lone timestamp does not win over HEAD time' );
	assert.equal( lone.warn, false );

	// Empty-string timestamp counts as absent, not a paired override.
	const empty = resolveCommitTimestampEnv( headInfo, {
		GIT_COMMIT: 'deadbeef',
		GIT_COMMIT_TIMESTAMP_MS: '',
	} );
	assert.equal( empty.value, '1700000000000' );

	// Hash override with no paired timestamp gets HEAD time but flags the provenance split.
	const hashOnly = resolveCommitTimestampEnv( headInfo, { GIT_COMMIT: 'deadbeef' } );
	assert.equal( hashOnly.value, '1700000000000' );
	assert.equal( hashOnly.warn, true, 'an unpaired hash override warns about the split' );

	// No env at all: plain HEAD time, no warning.
	const plain = resolveCommitTimestampEnv( headInfo, {} );
	assert.equal( plain.value, '1700000000000' );
	assert.equal( plain.warn, false );

	// No HEAD metadata and no paired override → null (caller unsets so the poster falls
	// back to build time); a lone orphaned timestamp is still not trusted here.
	assert.equal( resolveCommitTimestampEnv( { committedAtMs: null }, {} ).value, null );
	assert.equal(
		resolveCommitTimestampEnv( { committedAtMs: null }, { GIT_COMMIT_TIMESTAMP_MS: '999' } ).value,
		null,
		'a lone timestamp is dropped even when there is no HEAD time to fall back to'
	);
} );

test( 'resolveResultsGit: the dominant channel pairs the commit time with GIT_COMMIT', () => {
	// Paired (hash + time): both are written, as a coherent pair.
	assert.deepEqual(
		resolveResultsGit( {
			GIT_COMMIT: 'deadbeef',
			GIT_BRANCH: 'trunk',
			GIT_COMMIT_TIMESTAMP_MS: '1600000000000',
		} ),
		{ hash: 'deadbeef', branch: 'trunk', timestamp: 1600000000000 }
	);
	// Lone GIT_COMMIT_TIMESTAMP_MS (no hash): the stale time is DROPPED so it can't be
	// written into results.git.timestamp and backdate the trend (the poster prefers this
	// value over its own guarded env fallback). This is R6-IMPORTANT-1, the dominant channel.
	assert.deepEqual( resolveResultsGit( { GIT_COMMIT_TIMESTAMP_MS: '1600000000000' } ), {
		hash: 'unknown',
		branch: 'unknown',
		timestamp: undefined,
	} );
	// Hash override with no paired time: hash written, time omitted (poster build-time falls back).
	assert.equal( resolveResultsGit( { GIT_COMMIT: 'deadbeef' } ).timestamp, undefined );
	// Paired but non-numeric time → dropped, not NaN.
	assert.equal(
		resolveResultsGit( { GIT_COMMIT: 'deadbeef', GIT_COMMIT_TIMESTAMP_MS: 'nope' } ).timestamp,
		undefined
	);
} );

test( 'pairedCommitTimestampMs: the env timestamp is trusted only when paired with GIT_COMMIT', () => {
	// Paired override (both set): the env timestamp is carried into config.
	assert.equal(
		pairedCommitTimestampMs( { GIT_COMMIT: 'deadbeef', GIT_COMMIT_TIMESTAMP_MS: '1600000000000' } ),
		'1600000000000'
	);
	// Lone GIT_COMMIT_TIMESTAMP_MS (no hash override) is dropped — it can't backdate a
	// direct `pnpm report` run by stamping the results-file hash with an inherited time.
	assert.equal(
		pairedCommitTimestampMs( { GIT_COMMIT_TIMESTAMP_MS: '1600000000000' } ),
		undefined
	);
	// Nothing set: undefined (resolvePostTimestamp uses results.git.timestamp / build time).
	assert.equal( pairedCommitTimestampMs( {} ), undefined );
} );

// --- cross-commit dedup (gitaudit evolution read; fetch stubbed, no network) ---

const DEDUP_CONFIG = {
	dryRun: false,
	codeVitalsUrl: 'https://codevitals.test',
	codeVitalsToken: 'tok-dedup',
	dedupBaseUrl: 'https://gitaudit.test',
	dedupRepo: 'Automattic/jetpack',
	dedupMetricId: '58',
};

/**
 * A fetch stub that answers the dedup evolution GET ({ data: [...] }) and records
 * whether the live POST was reached. Branches on the URL: the evolution read
 * contains `/perf/evolution/`, the post contains `/api/log`.
 */
function dedupFetchStub( {
	evolutionHashes = [],
	evolutionStatus = 200,
	throwOnEvolution = false,
	rejectBody = false, // headers arrive OK but json() rejects synchronously (truncated body)
	stallBodyUntilAbort = false, // headers arrive OK but json() settles only when init.signal aborts
	evolutionBody, // when set, returned verbatim from the evolution json() (for bad-shape tests)
} ) {
	const calls = { evolution: 0, post: 0, evolutionUrl: null };
	const fetchImpl = async ( u, init ) => {
		if ( String( u ).includes( '/perf/evolution/' ) ) {
			calls.evolution++;
			calls.evolutionUrl = String( u );
			if ( throwOnEvolution ) {
				throw new Error( 'network down' );
			}
			return {
				ok: evolutionStatus >= 200 && evolutionStatus < 300,
				status: evolutionStatus,
				json: async () => {
					if ( rejectBody ) {
						throw new Error( 'body read failed' );
					}
					if ( stallBodyUntilAbort ) {
						// Never settle on our own: only the abort signal rejects this, the way
						// undici aborts an in-flight body read. This passes ONLY if the abort
						// timer is still armed across json() — if the production code cleared it
						// after the headers (the reverted-fix shape), abort never fires, this
						// promise hangs, and the test times out (the regression we want to catch).
						return new Promise( ( resolve, reject ) => {
							const abort = () => {
								const err = new Error( 'The operation was aborted' );
								err.name = 'AbortError';
								reject( err );
							};
							if ( init?.signal?.aborted ) {
								abort();
							} else {
								init?.signal?.addEventListener( 'abort', abort, { once: true } );
							}
						} );
					}
					return evolutionBody !== undefined
						? evolutionBody
						: { data: evolutionHashes.map( h => ( { hash: h, measuredAt: '2026-01-01' } ) ) };
				},
				text: async () => '',
			};
		}
		calls.post++;
		return { ok: true, status: 200, json: async () => ( { count: 3 } ), text: async () => '' };
	};
	return { fetchImpl, calls };
}

test( 'resolveDedupEnabled: dedup is opt-in (off by default) and an explicit opt-out always wins', () => {
	const noEnv = {};
	// Default: OFF, the safe default until the dedup read and write backends match.
	assert.equal( resolveDedupEnabled( [], noEnv ), false );
	// Opt in by flag or a truthy env value.
	assert.equal( resolveDedupEnabled( [ '--dedup' ], noEnv ), true );
	assert.equal( resolveDedupEnabled( [], { CODEVITALS_ENABLE_DEDUP: '1' } ), true );
	assert.equal( resolveDedupEnabled( [], { CODEVITALS_ENABLE_DEDUP: 'true' } ), true );
	// A non-truthy env value does not enable.
	assert.equal( resolveDedupEnabled( [], { CODEVITALS_ENABLE_DEDUP: '0' } ), false );
	assert.equal( resolveDedupEnabled( [], { CODEVITALS_ENABLE_DEDUP: 'no' } ), false );
	// Opt-out wins over opt-in, whichever side it comes from.
	assert.equal( resolveDedupEnabled( [ '--dedup', '--no-dedup' ], noEnv ), false );
	assert.equal( resolveDedupEnabled( [ '--dedup' ], { CODEVITALS_SKIP_DEDUP: '1' } ), false );
	assert.equal(
		resolveDedupEnabled( [], { CODEVITALS_ENABLE_DEDUP: '1', CODEVITALS_SKIP_DEDUP: 'yes' } ),
		false
	);
} );

test( 'dedup skips the post when the commit hash already has metrics', async () => {
	const file = writeResults( 120 ); // git.hash = 'testhash'
	const { fetchImpl, calls } = dedupFetchStub( { evolutionHashes: [ 'testhash' ] } );
	const origFetch = global.fetch;
	global.fetch = fetchImpl;
	try {
		const result = await silenced( () => postToCodeVitals( file, DEDUP_CONFIG ) );
		assert.equal( result.posted, false );
		assert.equal( result.skipped, true );
		assert.equal( calls.evolution, 1 );
		assert.equal( calls.post, 0, 'must not POST when the hash is already present' );
	} finally {
		global.fetch = origFetch;
	}
} );

test( 'dedup proceeds with the post when the hash is not yet present', async () => {
	const file = writeResults( 120 );
	const { fetchImpl, calls } = dedupFetchStub( { evolutionHashes: [ 'someoneelse' ] } );
	const origFetch = global.fetch;
	global.fetch = fetchImpl;
	try {
		const result = await silenced( () => postToCodeVitals( file, DEDUP_CONFIG ) );
		assert.equal( result.posted, true );
		assert.equal( calls.post, 1 );
	} finally {
		global.fetch = origFetch;
	}
} );

test( 'dedup fails open (still posts) when the read endpoint throws', async () => {
	const file = writeResults( 120 );
	const { fetchImpl, calls } = dedupFetchStub( { throwOnEvolution: true } );
	const origFetch = global.fetch;
	global.fetch = fetchImpl;
	try {
		const result = await silenced( () => postToCodeVitals( file, DEDUP_CONFIG ) );
		assert.equal( result.posted, true, 'a flaky dedup read must never block a post' );
		assert.equal( calls.post, 1 );
	} finally {
		global.fetch = origFetch;
	}
} );

test( 'dedup fails open on a non-OK read status', async () => {
	const file = writeResults( 120 );
	const { fetchImpl, calls } = dedupFetchStub( { evolutionStatus: 500 } );
	const origFetch = global.fetch;
	global.fetch = fetchImpl;
	try {
		const result = await silenced( () => postToCodeVitals( file, DEDUP_CONFIG ) );
		assert.equal( result.posted, true );
		assert.equal( calls.post, 1 );
	} finally {
		global.fetch = origFetch;
	}
} );

test( 'dedup fails open (still posts) when the response body read fails', async () => {
	// Headers arrive OK but json() rejects — a truncated/stalled body, or a server that
	// answers headers then dies. The abort timer stays armed across the body read (so a
	// real stall is bounded by the 15s abort, not undici's ~300s default), and the
	// rejection is caught and turned into a fail-open. The post must still happen.
	const file = writeResults( 120 );
	const { fetchImpl, calls } = dedupFetchStub( { rejectBody: true } );
	const origFetch = global.fetch;
	global.fetch = fetchImpl;
	try {
		const result = await silenced( () => postToCodeVitals( file, DEDUP_CONFIG ) );
		assert.equal( result.posted, true, 'a failed body read must never block a post' );
		assert.equal( calls.post, 1 );
	} finally {
		global.fetch = origFetch;
	}
} );

test(
	'dedup body read stays bounded: a body that hangs until abort still fails open and posts',
	{ timeout: 20000 },
	async () => {
		// The regression guard for the round-2 body-read fix: the abort timer must stay
		// armed across response.json(). The stub's json() never settles on its own — only
		// the AbortController signal rejects it — so this passes only if the timer is still
		// live during the body read. dedupTimeoutMs=50 stands in for the 15s production
		// timer; the per-test timeout turns a reverted fix (timer cleared after headers,
		// abort never fires, json() hangs) into a clean failure instead of a hang. The
		// budget is deliberately wide (~400x the 50ms abort) so a cold `node --test`
		// warmup can't false-fail correct code; only a genuine hang reaches 20s.
		const file = writeResults( 120 );
		const { fetchImpl, calls } = dedupFetchStub( { stallBodyUntilAbort: true } );
		const origFetch = global.fetch;
		global.fetch = fetchImpl;
		try {
			const result = await silenced( () =>
				postToCodeVitals( file, { ...DEDUP_CONFIG, dedupTimeoutMs: 50 } )
			);
			assert.equal( result.posted, true, 'a stalled body read must abort and fail open, not hang' );
			assert.equal( calls.post, 1 );
		} finally {
			global.fetch = origFetch;
		}
	}
);

test( 'dedup makes no read call when skipDedup is set', async () => {
	const file = writeResults( 120 );
	const { fetchImpl, calls } = dedupFetchStub( { evolutionHashes: [ 'testhash' ] } );
	const origFetch = global.fetch;
	global.fetch = fetchImpl;
	try {
		const result = await silenced( () =>
			postToCodeVitals( file, { ...DEDUP_CONFIG, skipDedup: true } )
		);
		assert.equal( calls.evolution, 0, 'no dedup read when skipDedup is set' );
		assert.equal( result.posted, true );
	} finally {
		global.fetch = origFetch;
	}
} );

test( 'dedup is skipped (no read) when dedupBaseUrl is unset, as in the other live-post tests', async () => {
	const file = writeResults( 120 );
	const { fetchImpl, calls } = dedupFetchStub( { evolutionHashes: [ 'testhash' ] } );
	const origFetch = global.fetch;
	global.fetch = fetchImpl;
	try {
		// No dedupBaseUrl → dedup is inert, so existing live-post tests keep making a
		// single POST call and never hit the evolution endpoint.
		const result = await silenced( () =>
			postToCodeVitals( file, {
				dryRun: false,
				codeVitalsUrl: 'https://codevitals.test',
				codeVitalsToken: 'tok-no-dedup-config',
			} )
		);
		assert.equal( calls.evolution, 0 );
		assert.equal( result.posted, true );
	} finally {
		global.fetch = origFetch;
	}
} );

test( 'dedup queries the configured metric / repo / branch (endpoint identity)', async () => {
	// A wrong metric id, repo, or branch would silently query the wrong series and
	// never find a real duplicate. Pin the URL the read actually hits.
	const file = writeResults( 120 ); // git.branch = 'trunk'
	const { fetchImpl, calls } = dedupFetchStub( { evolutionHashes: [ 'someoneelse' ] } );
	const origFetch = global.fetch;
	global.fetch = fetchImpl;
	try {
		await silenced( () => postToCodeVitals( file, DEDUP_CONFIG ) );
		const u = calls.evolutionUrl;
		assert.ok( u, 'the evolution endpoint should have been queried' );
		assert.match(
			u,
			/^https:\/\/gitaudit\.test\/api\/repos\/Automattic\/jetpack\/perf\/evolution\/58\b/
		);
		assert.match( u, /[?&]branch=trunk\b/ );
		assert.match( u, /[?&]limit=200\b/ );
	} finally {
		global.fetch = origFetch;
	}
} );

test( 'dedup is bypassed for an unknown hash (still posts, no read)', async () => {
	// A results file with hash:'unknown' can't be deduped; it must skip the read and
	// still post (fail open), matching the pre-existing "post unknown" behaviour.
	const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'cv-unknownhash-' ) );
	const file = path.join( dir, 'results.json' );
	fs.writeFileSync(
		file,
		JSON.stringify( {
			git: { hash: 'unknown', branch: 'trunk' },
			measurements: { jetpackConnected: { summary: jetpackSummary() } },
		} )
	);
	const { fetchImpl, calls } = dedupFetchStub( { evolutionHashes: [ 'unknown' ] } );
	const origFetch = global.fetch;
	global.fetch = fetchImpl;
	try {
		const result = await silenced( () => postToCodeVitals( file, DEDUP_CONFIG ) );
		assert.equal( calls.evolution, 0, 'no read for an unknown hash' );
		assert.equal( result.posted, true );
	} finally {
		global.fetch = origFetch;
		fs.rmSync( dir, { recursive: true, force: true } );
	}
} );

test( 'dedup fails open on an unexpected (non-{data:[]}) read body', async () => {
	const file = writeResults( 120 );
	// 200 OK but the body isn't the expected { data: [...] } shape (e.g. an HTML/SPA
	// response or an API change). Must fail open and post, not throw.
	const { fetchImpl, calls } = dedupFetchStub( { evolutionBody: { unexpected: 'shape' } } );
	const origFetch = global.fetch;
	global.fetch = fetchImpl;
	try {
		const result = await silenced( () => postToCodeVitals( file, DEDUP_CONFIG ) );
		assert.equal( result.posted, true );
		assert.equal( calls.post, 1 );
	} finally {
		global.fetch = origFetch;
	}
} );

test( 'a dry run makes no dedup read even when dedup is fully configured', async () => {
	// Pins the ordering: the dry-run early return must precede the dedup block, so the
	// token-free CI smoke test never touches the network even with dedupBaseUrl set.
	const file = writeResults( 120 );
	const { fetchImpl, calls } = dedupFetchStub( { evolutionHashes: [ 'testhash' ] } );
	const origFetch = global.fetch;
	global.fetch = fetchImpl;
	try {
		const result = await silenced( () =>
			postToCodeVitals( file, { ...DEDUP_CONFIG, dryRun: true } )
		);
		assert.equal( calls.evolution, 0, 'a dry run must not hit the dedup endpoint' );
		assert.equal( calls.post, 0 );
		assert.equal( result.posted, false );
	} finally {
		global.fetch = origFetch;
	}
} );

// --- Forms readiness selector and resource settling ---

/**
 * Fake Playwright page for waitForResourceCountIdle. `counts` is the sequence
 * performance.getEntriesByType('resource').length returns on successive polls; the
 * last value is repeated once the sequence is exhausted. waitForTimeout is a no-op
 * so the test doesn't actually sleep. `polls()` reports how many times the count
 * was read, so a test can pin WHERE the loop stopped, not just that it stopped.
 */
function fakeResourcePage( counts ) {
	let i = 0;
	return {
		evaluate: async () => counts[ Math.min( i++, counts.length - 1 ) ],
		waitForTimeout: async () => {},
		polls: () => i,
	};
}

test( 'waitForResourceCountIdle settles via early stability, not the deadline fallback', async () => {
	// Count climbs 10→40→90 then holds; five equal polls (stableChecks) settle it. Pinning the
	// exact poll count (3 climbing + 5 stable = 8) and settled:true distinguishes a working
	// stability detector from a broken one that only returns because the cap expired — a
	// disabled stability branch would read far past 8 polls and report settled:false.
	const page = fakeResourcePage( [ 10, 40, 90, 90, 90, 90, 90, 90, 90, 90 ] );
	const result = await waitForResourceCountIdle( page, {
		intervalMs: 0,
		stableChecks: 5,
		maxWaitMs: 5000,
	} );
	assert.equal( result.settled, true, 'must reach genuine stability, not the cap' );
	assert.equal( result.count, 90, 'must report the stable count it observed' );
	assert.equal( page.polls(), 8, 'must stop at the 5th stable read, not poll to the cap' );
} );

test( 'waitForResourceCountIdle resets its stability streak when the count moves again', async () => {
	// Four equal reads of 50 (one short of stableChecks:5) then movement to 80: the streak must
	// reset instead of counting the pre-movement reads toward stability, then five equal reads
	// of 80 settle it. Total polls: 1×50-first + 4×50-stable + 1×80-first + 5×80-stable = 11.
	const page = fakeResourcePage( [ 50, 50, 50, 50, 50, 80, 80, 80, 80, 80, 80, 80 ] );
	const result = await waitForResourceCountIdle( page, {
		intervalMs: 0,
		stableChecks: 5,
		maxWaitMs: 5000,
	} );
	assert.equal( result.settled, true );
	assert.equal( result.count, 80, 'must settle on the post-movement count, not the plateau' );
	assert.equal( page.polls(), 11, 'the 4-read plateau must not count toward the new streak' );
} );

test( 'waitForResourceCountIdle caps at maxWaitMs and reports it did NOT settle', async () => {
	// A count that increases every poll models a page that keeps streaming (or a buggy
	// stub); the maxWait cap must return rather than loop forever, and must say so via
	// settled:false — measure-lcp.js turns that into a failed iteration (fail closed)
	// instead of capturing a still-loading page. A never-delivered request is the real
	// stuck case: it never adds a resource entry, so the count would instead go flat —
	// this test pins the harder "never flat" bound.
	let polls = 0;
	const page = {
		evaluate: async () => ++polls, // strictly increasing: never stable
		waitForTimeout: async () => {},
	};
	const start = Date.now();
	const result = await waitForResourceCountIdle( page, {
		intervalMs: 0,
		stableChecks: 5,
		maxWaitMs: 50,
	} );
	assert.equal( result.settled, false, 'cap expiry must be reported, not disguised as a settle' );
	assert.ok( polls > 0, 'it should have polled at least once' );
	// The deadline must bound the loop: returning takes ~maxWaitMs, not multiples of it.
	assert.ok( Date.now() - start < 2000, 'must return near maxWaitMs, not far past it' );
} );

test( 'assertResourceCountSettled fails a capped-out settle and passes a clean one', () => {
	// The fail-closed gate measure-lcp.js applies to both settle sites (warm-up navigation and
	// measured reload): a capped-out settle must throw (failing the iteration before capture),
	// a genuine settle must not. The message must stay neutral about WHICH signal was active —
	// settled:false can mean a moving count OR a stuck in-flight request, and the result cannot
	// distinguish them, so claiming "count still changing" would misreport the stuck-request case.
	assert.throws(
		() => assertResourceCountSettled( { settled: false, count: 55 }, 'measured reload' ),
		/never settled during measured reload.*resources or in-flight requests.*completed count 55/
	);
	assert.doesNotThrow( () =>
		assertResourceCountSettled( { settled: true, count: 91 }, 'measured reload' )
	);
} );

test( 'settleOrThrow threads the in-flight ledger into the settle', async () => {
	// Pins the exact one-line regression the round-3 review proved survivable: dropping
	// `pendingCount` from a settle call site left the whole suite green while silently
	// reverting the in-flight guarantee. Through settleOrThrow (the seam both production call
	// sites use), a never-clearing pending request MUST fail the settle even though the
	// completed count is flat — quiet from the count's point of view.
	const page = { evaluate: async () => 89, waitForTimeout: async () => {} };
	await assert.rejects(
		settleOrThrow(
			page,
			{ count: () => 1 }, // a request that never finishes
			'measured reload',
			{ intervalMs: 0, stableChecks: 5, maxWaitMs: 50 }
		),
		/never settled during measured reload/
	);
	// And the same flat count with an idle ledger settles cleanly.
	await assert.doesNotReject(
		settleOrThrow( page, { count: () => 0 }, 'warm-up navigation', {
			intervalMs: 0,
			stableChecks: 5,
			maxWaitMs: 5000,
		} )
	);
	// The ledger cannot be overridden through the tuning overrides.
	await assert.rejects(
		settleOrThrow( page, { count: () => 1 }, 'measured reload', {
			intervalMs: 0,
			stableChecks: 5,
			maxWaitMs: 50,
			pendingCount: () => 0, // must lose to the real ledger
		} ),
		/never settled/
	);
} );

test( 'an in-flight request holds the settle open even while the completed count is flat', async () => {
	// The completed-resource count cannot see an in-flight request (an entry appears only at
	// responseEnd), so a flat count during a slow legitimate response would otherwise settle
	// early and capture before that response lands. With pendingCount wired in, polls made
	// while a request is in flight must not count toward stability: here the count is flat at
	// 89 throughout, pending is 1 for the first 3 polls, so settling must take 3 + 5 polls —
	// settling at poll 6 (ignoring pending) would reproduce the exact live fail-open this
	// guards against.
	let poll = 0;
	const page = {
		evaluate: async () => {
			poll += 1;
			return 89;
		},
		waitForTimeout: async () => {},
	};
	const pendingByPoll = [ 1, 1, 1 ]; // then 0 forever
	const result = await waitForResourceCountIdle( page, {
		intervalMs: 0,
		stableChecks: 5,
		maxWaitMs: 5000,
		pendingCount: () => pendingByPoll[ poll - 1 ] || 0,
	} );
	assert.equal( result.settled, true );
	assert.equal( result.count, 89 );
	assert.equal( poll, 8, 'the 3 in-flight polls must not have counted toward stability' );
} );

test( 'a request that never finishes (other than the excluded probe) fails the settle closed', async () => {
	// A non-excluded request stuck in flight forever must hold the settle open until the
	// deadline and be reported as settled:false — assertResourceCountSettled then fails the
	// iteration instead of capturing a page still waiting on a legitimate response.
	const page = {
		evaluate: async () => 89, // completed count flat: quiet from the count's point of view
		waitForTimeout: async () => {},
	};
	const result = await waitForResourceCountIdle( page, {
		intervalMs: 0,
		stableChecks: 5,
		maxWaitMs: 50,
		pendingCount: () => 1, // never clears
	} );
	assert.equal( result.settled, false );
	assert.throws( () => assertResourceCountSettled( result, 'measured reload' ) );
} );

test( 'documents the accepted residual: a quiet-gap settle at or above the floor still passes', async () => {
	// Accepted residual risk, on record: when NOTHING is in flight and the page has not yet
	// issued its next resource wave, the settle sees genuine quiet and reports settled at a
	// count that can clear the 64 floor (here 70 of an eventual 91). networkidle has this exact
	// window too (its 500ms quiet can fall in the same gap) — this is parity, not a new hole.
	// In this window the working defense is the settle's ~1s-quiet requirement (double
	// networkidle's 500ms); minResourceCount catches captures below 64, and the decodedBytesKB
	// SANITY range is far too wide to catch an undercount (NOT a backstop here). If this test
	// starts failing, the settle got stricter and this documentation should be updated, not the
	// settle loosened.
	const page = fakeResourcePage( [ 70, 70, 70, 70, 70, 70, 91 ] );
	const result = await waitForResourceCountIdle( page, {
		intervalMs: 0,
		stableChecks: 5,
		maxWaitMs: 5000,
		pendingCount: () => 0, // nothing in flight: the gap is invisible to the ledger too
	} );
	assert.equal( result.settled, true );
	assert.equal( result.count, 70, 'settles at the plateau, never seeing the later resources' );
	const forms = SCENARIOS.find( s => s.key === 'formsResponses' );
	assert.doesNotThrow(
		() => assertCaptureComplete( { totalRequests: 70 }, forms ),
		'70 >= the 64 floor: the floor does not catch this case, by design'
	);
} );

test( 'isStuckSettingsProbe matches only the settings OPTIONS probe', () => {
	const req = ( method, url ) => ( { method: () => method, url: () => url } );
	// The real fixture shape: OPTIONS via the encoded rest_route form (with extra params).
	assert.equal(
		isStuckSettingsProbe(
			req(
				'OPTIONS',
				'http://localhost:8083/index.php?rest_route=%2Fwp%2Fv2%2Fsettings&_locale=user'
			)
		),
		true
	);
	// Pretty-permalink shape, with and without a trailing slash.
	assert.equal(
		isStuckSettingsProbe( req( 'OPTIONS', 'http://localhost:8083/wp-json/wp/v2/settings' ) ),
		true
	);
	assert.equal(
		isStuckSettingsProbe( req( 'OPTIONS', 'http://localhost:8083/wp-json/wp/v2/settings/' ) ),
		true
	);
	// Same URL but a real data request: never excluded.
	assert.equal(
		isStuckSettingsProbe( req( 'GET', 'http://localhost:8083/wp-json/wp/v2/settings' ) ),
		false
	);
	// Other OPTIONS probes: never excluded — any of them getting stuck must fail the iteration.
	assert.equal(
		isStuckSettingsProbe(
			req( 'OPTIONS', 'http://localhost:8083/index.php?rest_route=%2Fwp%2Fv2%2Ffeedback' )
		),
		false
	);
	// The exact-route boundary (round-4 review, empirically driven through the settle): adjacent
	// routes and URLs merely CARRYING the string must never be excluded — the match is the
	// decoded route compared exactly, not a substring.
	assert.equal(
		isStuckSettingsProbe(
			req( 'OPTIONS', 'http://localhost:8083/wp-json/wp/v2/settings/autosaves' )
		),
		false,
		'a child route must not be excluded'
	);
	assert.equal(
		isStuckSettingsProbe( req( 'OPTIONS', 'http://localhost:8083/wp-json/wp/v2/settings-extra' ) ),
		false,
		'a sibling route sharing the prefix must not be excluded'
	);
	assert.equal(
		isStuckSettingsProbe(
			req( 'OPTIONS', 'http://localhost:8083/index.php?rest_route=%2Fwp%2Fv2%2Fsettings%2Fchild' )
		),
		false,
		'a child route in rest_route form must not be excluded'
	);
	assert.equal(
		isStuckSettingsProbe(
			req( 'OPTIONS', 'http://localhost:8083/wp-json/wp/v2/feedback?next=%2Fwp%2Fv2%2Fsettings' )
		),
		false,
		'the settings string in an unrelated query value must not be excluded'
	);
	// A non-URL or malformed value must not throw — and must stay in the ledger (fail closed).
	assert.equal( isStuckSettingsProbe( req( 'OPTIONS', 'not a url' ) ), false );
	assert.equal( isStuckSettingsProbe( req( 'OPTIONS', 'http://x/%E0%A4%A' ) ), false );
} );

test( 'trackPendingRequests counts in-flight requests, skips excluded ones, and detaches cleanly', () => {
	// Fake Playwright page event surface: on/off registries keyed by event name.
	const handlers = {};
	const page = {
		on: ( event, fn ) => {
			( handlers[ event ] ||= [] ).push( fn );
		},
		off: ( event, fn ) => {
			handlers[ event ] = ( handlers[ event ] || [] ).filter( h => h !== fn );
		},
	};
	const emit = ( event, arg ) => ( handlers[ event ] || [] ).forEach( fn => fn( arg ) );
	const excluded = { id: 'stuck' };
	const tracker = trackPendingRequests( page, r => r === excluded );

	const a = { id: 'a' };
	const b = { id: 'b' };
	emit( 'request', a );
	emit( 'request', b );
	emit( 'request', excluded ); // the stuck probe: never enters the ledger
	assert.equal( tracker.count(), 2 );
	emit( 'requestfinished', a );
	assert.equal( tracker.count(), 1 );
	// Navigations abort outstanding requests as requestfailed — must also clear the ledger.
	emit( 'requestfailed', b );
	assert.equal( tracker.count(), 0 );
	// Removing something never added (the excluded probe finishing) is a harmless no-op.
	emit( 'requestfinished', excluded );
	assert.equal( tracker.count(), 0 );

	tracker.dispose();
	emit( 'request', { id: 'after-dispose' } );
	assert.equal( tracker.count(), 0, 'a disposed tracker must not keep counting' );
} );

test( 'formsResponses waits on the visible layout, not the 0-height mount point', () => {
	const forms = SCENARIOS.find( s => s.key === 'formsResponses' );
	assert.ok( forms, 'formsResponses scenario must exist' );
	// The mount point #jetpack-forms-responses-wp-admin-app.boot-layout-container computes to
	// height 0 post-#49272 (content moved into a position:absolute child), so a *visible*-state
	// wait on it never resolves. The selector must instead target the rendered .boot-layout.
	assert.equal(
		forms.waitForSelector,
		'#jetpack-forms-responses-wp-admin-app .boot-layout',
		'forms selector must target the rendered layout, not the 0-height container'
	);
} );

test( 'formsResponses opts out of networkidle so a stuck request cannot blackhole it', () => {
	const forms = SCENARIOS.find( s => s.key === 'formsResponses' );
	assert.equal( forms.loadState, 'load' );
	// The scenarios that measure a settled page keep the default (undefined → 'networkidle').
	assert.equal( SCENARIOS.find( s => s.key === 'jetpackConnected' ).loadState, undefined );
	assert.equal( SCENARIOS.find( s => s.key === 'myJetpack' ).loadState, undefined );
} );

test( 'staging TBT above 500 ms is accepted within the existing sanity range', async () => {
	const file = writeResults( 120, { forms: { tbt: 750 }, myJetpack: { tbt: 9999 } } );
	const result = await silenced( () => postToCodeVitals( file, { dryRun: true } ) );
	assert.equal( result.validationFailed, false );
	assert.equal( result.payload.metrics[ FORMS_TBT_KEY ], 750 );
	assert.equal( result.payload.metrics[ MJ_TBT_KEY ], 9999 );
} );

test( 'out-of-range staging TBT rejects the entire dry payload without clipping', async () => {
	const file = writeResults( 120, { forms: { tbt: 10001 } } );
	const result = await silenced( () => postToCodeVitals( file, { dryRun: true } ) );
	assert.equal( result.validationFailed, true );
	assert.equal( result.posted, false );
	assert.equal( result.payload.metrics[ FORMS_TBT_KEY ], undefined );
} );
