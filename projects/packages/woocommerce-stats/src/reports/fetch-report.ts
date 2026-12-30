/**
 * External dependencies
 */
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';

const REPORTS_PATH = '/jetpack/v4/woocommerce-stats/proxy/v2/analytics/reports';

// A JSON-serializable query value: scalars, arrays of scalars, or an array of flat
// records such as `filters`.
type ReportParamScalar = string | number | boolean | undefined | null;
type ReportParamValue =
	| ReportParamScalar
	| ReportParamScalar[]
	| Record< string, ReportParamScalar | ReportParamScalar[] >[];

export type ReportRequestParams = Record< string, ReportParamValue >;

export type ReportRequestOptions = {
	/** A provider this package registers, or `auto` to follow the site setting. */
	provider?: 'auto' | 'wpcom' | 'local';
	/** The contract fields the caller reads, checked against the report's contract. */
	reportFields?: readonly string[];
};

/** Where a report came from, and the contract fields that source does not serve. */
export type ReportMeta = {
	/** The provider that served the report, which may be one another plugin registered; null when the response does not say. */
	provider: string | null;
	/** The report's contract as `id@version`; null when the response does not say. */
	contract: string | null;
	unsupportedFields: string[];
};

type ReportWithMeta< TResponse > = { body: TResponse; meta: ReportMeta };

// Final whatever their status: the site is not set up, or the provider broke the contract.
const FINAL_ERROR_CODES = [ 'local_unavailable', 'needs_connection', 'contract_violation' ];
// No source on the site can serve the request; a connection would not change that.
const UNSUPPORTED_CODES = [ 'unsupported_fields', 'unsupported_parameter', 'unsupported_provider' ];
const TEMPORARY_CLIENT_STATUSES = [ 408, 429 ];
// The dashboard's `shouldRetryApiError` reads the same key; see `ReportQuery` in the SDK.
const NO_RETRY = Symbol.for( 'jetpack-premium-analytics.no-retry' );

/**
 * The options with their fields deduplicated and sorted, so the same set gives the same URL and key.
 *
 * @param options - The request options.
 * @return The options, or undefined when they ask for nothing.
 */
export function normalizeReportOptions(
	options?: ReportRequestOptions
): ReportRequestOptions | undefined {
	if ( ! options?.provider && ! options?.reportFields?.length ) {
		return undefined;
	}

	const fields = new Set(
		( options?.reportFields ?? [] )
			.flatMap( field => field.split( ',' ) )
			.map( field => field.trim() )
			.filter( Boolean )
	);
	const normalized: ReportRequestOptions = {};

	if ( options?.provider ) {
		normalized.provider = options.provider;
	}
	// The server answers an empty `report_fields` with a 422, and its absence means every field.
	if ( fields.size ) {
		normalized.reportFields = [ ...fields ].sort();
	}

	return Object.keys( normalized ).length ? normalized : undefined;
}

/**
 * Why the site refused a report: it needs a connection, or none of its sources serves the request.
 * Reads the error's `refusal` as `refusalMessage()` does, and its code.
 *
 * @param error - The error a report request threw.
 * @return The refusal, or null for any other error.
 */
export function getReportRefusal( error: unknown ): 'needs-connection' | 'unsupported' | null {
	if ( ! isPlainErrorBody( error ) ) {
		return null;
	}

	const refusal = isPlainErrorBody( error.data ) ? error.data.refusal : undefined;
	const code = typeof error.code === 'string' ? error.code : '';
	if ( refusal === 'connection' || code === 'needs_connection' ) {
		return 'needs-connection';
	}
	return refusal === 'source' || UNSUPPORTED_CODES.includes( code ) ? 'unsupported' : null;
}

function isFinalReportError( error: Record< string, unknown > ): boolean {
	if ( typeof error.code === 'string' && FINAL_ERROR_CODES.includes( error.code ) ) {
		return true;
	}

	const status = [ error, error.data, error.response ]
		.map( source => ( isPlainErrorBody( source ) ? source.status : undefined ) )
		.find( value => typeof value === 'number' );

	return (
		typeof status === 'number' &&
		status >= 400 &&
		status < 500 &&
		! TEMPORARY_CLIENT_STATUSES.includes( status )
	);
}

function cleanQueryParams( params?: ReportRequestParams ) {
	if ( ! params ) {
		return undefined;
	}

	const cleaned = Object.fromEntries(
		Object.entries( params ).filter( ( [ , value ] ) => value !== undefined && value !== null )
	) as ReportRequestParams;

	return Object.keys( cleaned ).length ? cleaned : undefined;
}

// Shape-checked, not `instanceof`: a `Response` from another realm fails that check.
function isResponse( value: unknown ): value is Response {
	return (
		typeof value === 'object' &&
		value !== null &&
		'status' in value &&
		typeof value.status === 'number' &&
		'json' in value &&
		typeof value.json === 'function'
	);
}

function isPlainErrorBody( body: unknown ): body is Record< string, unknown > {
	return typeof body === 'object' && body !== null && ! Array.isArray( body );
}

async function parseJson( response: Response ): Promise< unknown > {
	try {
		return await response.json();
	} catch {
		// The shape apiFetch throws for the same failure.
		throw {
			code: 'invalid_json',
			message: __( 'The response is not a valid JSON response.', 'jetpack-woocommerce-stats-pkg' ),
		};
	}
}

/**
 * Turn a failed `Response` into the error to throw, with its HTTP status attached.
 *
 * A body that is not a REST error, such as an HTML page, has no status in it, and the
 * dashboard's retry and error handling read the status.
 *
 * @param response     - The failed response.
 * @param wrapBareBody - Whether to wrap a body that is not an object, so it keeps the status too.
 * @return The error value to throw.
 */
async function toError( response: Response, wrapBareBody: boolean ): Promise< unknown > {
	let body: unknown;
	try {
		body = await parseJson( response );
	} catch ( parseError ) {
		body = parseError;
	}

	if ( ! isPlainErrorBody( body ) ) {
		return wrapBareBody ? { body, status: response.status } : body;
	}

	return 'status' in body ? body : { ...body, status: response.status };
}

type FetchedReport< TResponse > = { body: TResponse; headers?: Headers };

/**
 * Request through apiFetch without its parse step, so a failure keeps its HTTP status.
 *
 * @param path         - REST path of the request, query string included.
 * @param wrapBareBody - Whether an error body that is not an object is wrapped to keep its status.
 * @return The parsed response body, with the headers when apiFetch handed back a `Response`.
 */
async function fetchPreservingStatus< TResponse >(
	path: string,
	wrapBareBody = false
): Promise< FetchedReport< TResponse > > {
	let result: unknown;

	try {
		result = await apiFetch( { path, parse: false } );
	} catch ( thrown ) {
		// A network error or an abort has no status to add.
		if ( ! isResponse( thrown ) ) {
			throw thrown;
		}

		const error = await toError( thrown, wrapBareBody );

		// apiFetch only refreshes a stale nonce when it parses the response itself.
		if ( isPlainErrorBody( error ) && error.code === 'rest_cookie_invalid_nonce' ) {
			return { body: ( await apiFetch( { path } ) ) as TResponse };
		}

		throw error;
	}

	// A middleware that resolves plain data, as a mock does, has already parsed it.
	if ( ! isResponse( result ) ) {
		return { body: result as TResponse };
	}

	return {
		body: ( result.status === 204 ? null : await parseJson( result ) ) as TResponse,
		headers: result.headers,
	};
}

function readMeta( { body, headers }: FetchedReport< unknown > ): ReportMeta {
	const unsupported = isPlainErrorBody( body ) ? body.unsupported_fields : undefined;

	return {
		provider: headers?.get( 'X-Jetpack-Report-Provider' ) ?? null,
		contract: headers?.get( 'X-Jetpack-Report-Contract' ) ?? null,
		unsupportedFields: Array.isArray( unsupported )
			? unsupported.filter( ( field ): field is string => typeof field === 'string' )
			: [],
	};
}

/**
 * Fetch a WooCommerce report through the package's proxy.
 *
 * With options, a failure no retry can heal is marked so the dashboard does not retry it.
 *
 * @param endpoint - Report endpoint below `analytics/reports`, e.g. `orders/by-date`.
 * @param params   - Query params of the report request.
 * @param options  - Where to read the report from, and the fields the caller reads.
 * @return The report response.
 */
export async function fetchReport< TResponse = unknown >(
	endpoint: string,
	params?: ReportRequestParams,
	options?: ReportRequestOptions
): Promise< TResponse > {
	return ( await requestReport< TResponse >( endpoint, params, options ) ).body;
}

/**
 * Fetch a report as `fetchReport` does, with the source that served it.
 *
 * @param endpoint - Report endpoint below `analytics/reports`, e.g. `orders/by-date`.
 * @param params   - Query params of the report request.
 * @param options  - Where to read the report from, and the fields the caller reads.
 * @return The report response and its meta.
 */
export async function fetchReportWithMeta< TResponse = unknown >(
	endpoint: string,
	params?: ReportRequestParams,
	options?: ReportRequestOptions
): Promise< ReportWithMeta< TResponse > > {
	const fetched = await requestReport< TResponse >( endpoint, params, options );

	return { body: fetched.body, meta: readMeta( fetched ) };
}

async function requestReport< TResponse >(
	endpoint: string,
	params?: ReportRequestParams,
	options?: ReportRequestOptions
): Promise< FetchedReport< TResponse > > {
	const path = `${ REPORTS_PATH }/${ endpoint.replace( /^\/+/, '' ) }`;
	const normalized = normalizeReportOptions( options );
	const query = cleanQueryParams(
		normalized
			? {
					...params,
					// Only the options that are set, so an unset one keeps a value in `params`.
					...( normalized.provider && { provider: normalized.provider } ),
					...( normalized.reportFields && { report_fields: normalized.reportFields.join( ',' ) } ),
				}
			: params
	);
	const url = query ? addQueryArgs( path, query ) : path;

	if ( ! normalized ) {
		return fetchPreservingStatus< TResponse >( url );
	}

	try {
		return await fetchPreservingStatus< TResponse >( url, true );
	} catch ( error ) {
		if ( isPlainErrorBody( error ) && isFinalReportError( error ) ) {
			// Marked in place, so an `Error` keeps its message and prototype.
			( error as Record< symbol, unknown > )[ NO_RETRY ] = true;
		}
		throw error;
	}
}
