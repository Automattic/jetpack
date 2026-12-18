import { getScriptData } from '@automattic/jetpack-script-data';
import { isChunkLoadError, recoverFromChunkLoad } from './chunk-recovery';
import { findDashboardFrame, namesDashboardOrigin } from './dashboard-frame';
import { detectDomInterference } from './dom-interference';
import { hasExtensionFrame, isRaisedInExtension } from './extension-frame';
import { maskEmails } from './mask-emails';
import { redactQuery, routePathname, stripUrlCredentials } from './redact-query';
import type { DashboardFrame } from './dashboard-frame';

export type ReportSource = 'boundary' | 'error' | 'module' | 'unhandledrejection';

interface ThrownDetails {
	message: string;
	name?: string;
	stack?: string;
}

const ENDPOINT = 'https://public-api.wordpress.com/rest/v1.1/js-error';
const BUDGET_KEY = 'jetpack-premium-analytics-error-budget';
const HOUR_MS = 3_600_000;
const HOURLY_LIMIT = 10;
const PAGE_LIMIT = 3;
const MESSAGE_LIMIT = 1000;
const TRACE_LIMIT = 8000;
const NAME_LIMIT = 100;
const ABSOLUTE_URL = /https?:\/\/[^\s'")]+/gi;

// A path with a query, of any scheme or none: an admin URL written relative, or a
// protocol-relative one. Without this only the page's own live query would be caught.
const PATH_QUERY = /\/[^\s'"()?#]*[?#][^\s'")]*/g;

// A file with a query and no path in front of it, which the pattern above cannot match because it
// requires the leading slash: `admin.php?page=x&_wpnonce=y` as code or a person writes it. The
// extension is what separates one from a sentence that happens to end in a question mark.
const FILE_QUERY = /[A-Za-z0-9_-]+\.[A-Za-z0-9]{1,8}[?#][^\s'")]*/g;

// How Chrome, Firefox and Safari each word a request that got no response.
const NETWORK_FAILURE =
	/^(?:Failed to fetch|NetworkError when attempting to fetch resource\.?|Load failed)$/;

interface ErrorProperties {
	source: ReportSource;
	version: string;
	route: string;
	module: string;
	widget: string;
	error_name: string;
	dom_interference: string;
	component_stack: string;
	query: string;
}

interface ErrorPayload {
	feature: 'jetpack_stats';
	severity: 'error';
	message: string;
	trace?: string;
	url: string;
	blog_id?: number;
	tags?: string[];
	properties?: Partial< ErrorProperties >;
	extra?: { line?: number; column?: number };
}

const seen = new Set< string >();
let pageCount = 0;
let stoppedHour: number | null = null;
const warnedStatuses = new Set< number >();

// A fetch wrapper can hand the rejection of our own request to a second promise nobody catches.
const ownRequestFailures = new WeakSet< object >();

/**
 * Clears the dedupe set, the page counter, the stop flag and the warned statuses.
 */
export function resetErrorReporterForTests(): void {
	seen.clear();
	pageCount = 0;
	stoppedHour = null;
	warnedStatuses.clear();
}

/**
 * Pulls the fields a report needs out of anything that can be thrown.
 *
 * @param error - The thrown value.
 * @return The message, plus the name and stack when the value has them.
 */
function describeThrown( error: unknown ): ThrownDetails {
	if ( ( typeof error !== 'object' && typeof error !== 'function' ) || error === null ) {
		const text = String( error );
		return { message: text.trim() === '' ? 'Non-error thrown' : text };
	}

	const { message, name, stack } = error as Record< string, unknown >;

	return {
		message: typeof message === 'string' && message !== '' ? message : 'Non-error thrown',
		name: typeof name === 'string' && name !== '' ? name : undefined,
		stack: typeof stack === 'string' ? stack : undefined,
	};
}

/**
 * Cuts an absolute URL at its first query or hash, keeping a trailing stack position.
 *
 * Credentials go with them. The email pattern catches those of a named host by chance, and never
 * those of an IP address or `localhost`.
 *
 * @param url - A URL or path found in free text.
 * @return The URL without its credentials, query string or hash.
 */
function redactUrl( url: string ): string {
	const clean = stripUrlCredentials( url );
	const cut = clean.search( /[?#]/ );
	if ( cut === -1 ) {
		return clean;
	}

	const position = /(?::\d+){1,2}$/.exec( clean )?.[ 0 ] ?? '';
	return `${ clean.slice( 0, cut ) }${ clean[ cut ] }[redacted]${ position }`;
}

/**
 * Removes query strings, hashes and email addresses from free text, then caps its length.
 *
 * @param text  - A message, stack or component stack.
 * @param limit - The longest text the endpoint should receive.
 * @return The text, safe to send.
 */
function sanitizeText( text: string, limit: number ): string {
	const { search, hash } = window.location;
	let clean = text;

	if ( search ) {
		clean = clean.split( search ).join( '?[redacted]' );
	}
	if ( hash ) {
		clean = clean.split( hash ).join( '#[redacted]' );
	}

	const redacted = clean
		.replace( ABSOLUTE_URL, redactUrl )
		.replace( PATH_QUERY, redactUrl )
		.replace( FILE_QUERY, redactUrl );

	// Truncation comes last, so it cannot cut a redaction in half.
	return maskEmails( redacted ).slice( 0, limit );
}

/**
 * Drops the members whose value is undefined.
 *
 * @param members - The candidate members.
 * @return The members that have a value, or undefined when none do.
 */
function definedMembers< T extends Record< string, unknown > >(
	members: T
): Partial< T > | undefined {
	const entries = Object.entries( members ).filter( ( [ , value ] ) => value !== undefined );
	return entries.length > 0 ? ( Object.fromEntries( entries ) as Partial< T > ) : undefined;
}

/**
 * Reads the report count of the current hour from the stored budget record.
 *
 * @param raw  - The stored value, if any.
 * @param hour - The current hour bucket.
 * @return The count, or 0 when the record is absent, corrupt or from another hour.
 */
function storedCount( raw: string | null, hour: number ): number {
	let record: { hour?: unknown; count?: unknown } | null = null;
	try {
		record = JSON.parse( raw ?? 'null' );
	} catch {
		// A corrupt record counts as absent so the next write repairs it.
	}

	const count = record?.count;
	return record?.hour === hour &&
		typeof count === 'number' &&
		Number.isInteger( count ) &&
		count >= 0
		? count
		: 0;
}

/**
 * Spends one report from the budget, which is stored per browser and falls back to a per-page cap.
 *
 * @param hour - The current hour bucket.
 * @return Whether a report may be sent.
 */
function spendBudget( hour: number ): boolean {
	if ( stoppedHour === hour ) {
		return false;
	}

	try {
		const count = storedCount( window.localStorage.getItem( BUDGET_KEY ), hour );

		if ( count >= HOURLY_LIMIT ) {
			return false;
		}

		window.localStorage.setItem( BUDGET_KEY, JSON.stringify( { hour, count: count + 1 } ) );
		return true;
	} catch {
		return pageCount++ < PAGE_LIMIT;
	}
}

/**
 * Stops reporting for the rest of the hour, in storage and in memory.
 *
 * @param hour - The hour bucket to stop in.
 */
function stopForHour( hour: number ): void {
	stoppedHour = hour;
	try {
		window.localStorage.setItem( BUDGET_KEY, JSON.stringify( { hour, count: HOURLY_LIMIT } ) );
	} catch {
		// The in-memory flag already stops this page.
	}
}

/**
 * Names a refused report in the console, once per status per page load and never in production.
 *
 * Once per status rather than once per page: the first refusal would otherwise hide a later one of
 * another kind, and they call for different fixes.
 *
 * @param status - The HTTP status the endpoint answered.
 */
function warnRefused( status: number ): void {
	if ( warnedStatuses.has( status ) || process.env.NODE_ENV === 'production' ) {
		return;
	}

	warnedStatuses.add( status );
	// eslint-disable-next-line no-console -- Zero reports otherwise looks exactly like a healthy dashboard.
	console.warn( `Premium Analytics error reporting: the endpoint answered ${ status }.` );
}

/**
 * Handles the endpoint's answer: name any refusal, and stop reporting for the rest of the hour.
 *
 * @param response - The endpoint's response.
 * @param hour     - The current hour bucket.
 */
function handleResponse( response: Response, hour: number ): void {
	if ( response.ok ) {
		return;
	}

	warnRefused( response.status );
	stopForHour( hour );
}

/**
 * Builds the payload for the js-error endpoint. Only top-level keys the endpoint keeps are allowed.
 *
 * @param details              - The message, name and stack of the thrown value.
 * @param message              - The sanitized message, which also keys the dedupe set.
 * @param source               - Where the error was caught.
 * @param frame                - The first dashboard frame of the stack, if any.
 * @param extra                - Extra context from the caller.
 * @param extra.componentStack - The React component stack of a boundary catch.
 * @param extra.module         - The module id a failed import was asked for.
 * @return The payload object.
 */
function buildPayload(
	details: ThrownDetails,
	message: string,
	source: ReportSource,
	frame: DashboardFrame | null,
	extra?: { componentStack?: string; module?: string }
): ErrorPayload {
	const { name, stack } = details;
	const data = getScriptData();
	const { search } = window.location;
	const chunkLoad = isChunkLoadError( details.message, name );
	const domInterference = detectDomInterference();
	// Each marks an error that may not be our bug, so a search on this feature can exclude it.
	const tags = [
		...( chunkLoad ? [ 'chunk-load' ] : [] ),
		...( domInterference ? [ 'dom-interference' ] : [] ),
		...( hasExtensionFrame( stack ) ? [ 'browser-extension' ] : [] ),
	];

	return {
		feature: 'jetpack_stats',
		severity: 'error',
		message,
		trace: stack === undefined ? undefined : sanitizeText( stack, TRACE_LIMIT ),
		url: window.location.origin + window.location.pathname,
		blog_id: data?.site?.wpcom?.blog_id,
		...( tags.length > 0 ? { tags } : {} ),
		properties: definedMembers( {
			source,
			// Not the top-level `jetpack_version`, which conventionally carries the plugin version.
			version: data?.premium_analytics?.error_reporting?.version,
			route: routePathname( new URLSearchParams( search ).get( 'p' ) ?? '/' ),
			module: extra?.module ?? frame?.path,
			widget: frame?.widget,
			error_name: name === undefined ? undefined : sanitizeText( name, NAME_LIMIT ),
			dom_interference: domInterference,
			component_stack:
				source === 'boundary' && typeof extra?.componentStack === 'string'
					? sanitizeText( extra.componentStack, TRACE_LIMIT )
					: undefined,
			query: redactQuery( search ),
		} ),
		extra: definedMembers( { line: frame?.line, column: frame?.column } ),
	} satisfies ErrorPayload;
}

/**
 * Posts one report, unless it duplicates one already sent or the budget is spent.
 *
 * @param details              - The message, name and stack of the thrown value.
 * @param source               - Where the error was caught.
 * @param frame                - The first dashboard frame of the stack, if any.
 * @param extra                - Extra context from the caller.
 * @param extra.componentStack - The React component stack of a boundary catch.
 * @param extra.module         - The module id a failed import was asked for.
 */
function send(
	details: ThrownDetails,
	source: ReportSource,
	frame: DashboardFrame | null,
	extra?: { componentStack?: string; module?: string }
): void {
	const message = sanitizeText( details.message, MESSAGE_LIMIT );
	const key = `${ message }\n${ frame?.url ?? '' }`;
	const hour = Math.floor( Date.now() / HOUR_MS );
	if ( seen.has( key ) || ! spendBudget( hour ) ) {
		return;
	}
	seen.add( key );

	window
		.fetch( ENDPOINT, {
			method: 'POST',
			body: new URLSearchParams( {
				error: JSON.stringify( buildPayload( details, message, source, frame, extra ) ),
			} ),
			keepalive: true,
			credentials: 'omit',
		} )
		.then( response => handleResponse( response, hour ) )
		.catch( failure => {
			if ( typeof failure === 'object' && failure !== null ) {
				ownRequestFailures.add( failure );
			}
		} );
}

/**
 * Whether a rejection is a cancellation, or one our code already handled that a browser extension
 * surfaced again.
 *
 * @param error   - The thrown value.
 * @param details - Its message, name and stack.
 * @param source  - Where the error was caught.
 * @return Whether to drop it.
 */
function isHandledElsewhere(
	error: unknown,
	details: ThrownDetails,
	source: ReportSource
): boolean {
	if ( source !== 'unhandledrejection' ) {
		return false;
	}

	// The stack is taken where `abort()` ran, so an extension that re-raises the abort of a cancelled
	// query leaves no frame of its own to check for.
	if ( details.name === 'AbortError' ) {
		return true;
	}

	if ( typeof error === 'object' && error !== null && ownRequestFailures.has( error ) ) {
		return true;
	}

	// A request we left uncaught still reaches us from every reader without such an extension.
	return NETWORK_FAILURE.test( details.message ) && isRaisedInExtension( details.stack );
}

/**
 * Sends one caught error to WordPress.com's JS error log, at most once per page and within a budget.
 *
 * A failed module load also reloads the page. The report goes first, and `keepalive` carries it
 * through the navigation.
 *
 * @param error                - The thrown value.
 * @param source               - Where the error was caught.
 * @param extra                - Extra context from the caller.
 * @param extra.componentStack - The React component stack of a boundary catch.
 * @param extra.module         - The module id a failed import was asked for.
 */
export function reportError(
	error: unknown,
	source: ReportSource,
	extra?: { componentStack?: string; module?: string }
): void {
	try {
		const config = getScriptData()?.premium_analytics?.error_reporting;
		if ( ! config?.enabled ) {
			return;
		}

		const details = describeThrown( error );
		if ( isHandledElsewhere( error, details, source ) ) {
			return;
		}

		const frame = findDashboardFrame( details.stack, config.script_origins );
		const chunkLoad = isChunkLoadError( details.message, details.name );

		// A module that never loaded leaves no frame of ours to find: the browser raises the
		// failure from its own loader, so the stack is the message line alone or nothing at all.
		// The module it names is then the only thing that makes the failure ours.
		const ours =
			frame !== null ||
			( chunkLoad && namesDashboardOrigin( details.message, config.script_origins ) );

		// A boundary catch and a failed module import are raised by our own code about our own
		// code, so neither needs a stack frame to prove it belongs to the dashboard.
		const attributed = source === 'boundary' || source === 'module';

		if ( ! attributed && ! ours ) {
			return;
		}

		send( details, source, frame, extra );

		// Outside `send`, so a report the dedupe or the budget dropped still leaves a working page.
		if ( chunkLoad ) {
			recoverFromChunkLoad();
		}
	} catch {
		// A reporter failure must never become a second error.
	}
}
