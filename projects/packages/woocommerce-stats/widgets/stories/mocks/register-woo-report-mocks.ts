/**
 * External dependencies
 */
import apiFetch from '@wordpress/api-fetch';
import { date } from '@wordpress/date';
import { getQueryArgs } from '@wordpress/url';
/**
 * Internal dependencies
 */
// This import pulls @jetpack-premium-analytics/data into woo's Jest program, so a woo test
// failure can originate in Premium Analytics source with nothing in this package to say so.
import { resetForcedStateQueries } from '../../../../premium-analytics/packages/widgets-toolkit/src/stories/mocks/register-report-mocks';
// What the store serves itself: `Local_Report_Test` holds the local handlers to this same file.
import localReports from '../../../tests/fixtures/local-reports.json';
// The refusals the proxy answers: `Api_Proxy_Controller_Test` holds the proxy to this same file.
import refusals from '../../../tests/fixtures/report-refusals.json';
import { storyReportParams } from '../story-report-params';
import {
	buildBookingsByDateResponse,
	buildCouponsByDateResponse,
	buildCouponsResponse,
	buildCustomersByDateResponse,
	buildCustomersNewReturningResponse,
	buildOrderAttributionByProductDeviceResponse,
	buildOrderAttributionDeviceResponse,
	buildOrderAttributionUtmResponse,
	buildOrdersByDateResponse,
	buildProductDetailsResponse,
	buildProductsResponse,
	buildSessionsByConversionRateResponse,
	buildSessionsByDeviceResponse,
	buildVisitorsByDateResponse,
	buildVisitorsByLocationResponse,
} from './data';
import { resolveProviders, type Provider } from './site-providers';
import type { APIFetchMiddleware, APIFetchOptions } from '@wordpress/api-fetch';

const REPORTS_FRAGMENT = 'analytics/reports/';
const REPORTS_PATH = `/jetpack/v4/woocommerce-stats/proxy/v2/${ REPORTS_FRAGMENT }`;
const WC_REST_PATH = '/wc/v3/';
const WC_PRODUCTS_PATH = `${ WC_REST_PATH }products`;

/**
 * The report each mocked endpoint answers, as the path fragment that identifies it.
 *
 * `forceWooReportState` matches the end of the request path, so a story names its report from here
 * rather than typing a fragment that no request ends with.
 */
export const WOO_REPORT_PATHS = {
	bookingsByDate: `${ REPORTS_FRAGMENT }bookings/by-date`,
	// The coupons fetcher requests this path with its trailing slash.
	coupons: `${ REPORTS_FRAGMENT }coupons/`,
	couponsByDate: `${ REPORTS_FRAGMENT }coupons/by-date`,
	customersByDate: `${ REPORTS_FRAGMENT }customers/by-date`,
	customersNewReturning: `${ REPORTS_FRAGMENT }customers/new-returning`,
	orderAttributionByProductDevice: `${ REPORTS_FRAGMENT }order-attribution-by-product/device/summary`,
	orderAttributionCampaign: `${ REPORTS_FRAGMENT }order-attribution/campaign/summary`,
	orderAttributionChannel: `${ REPORTS_FRAGMENT }order-attribution/channel/summary`,
	orderAttributionDevice: `${ REPORTS_FRAGMENT }order-attribution/device/summary`,
	orderAttributionSource: `${ REPORTS_FRAGMENT }order-attribution/source/summary`,
	ordersByDate: `${ REPORTS_FRAGMENT }orders/by-date`,
	ordersByProductType: `${ REPORTS_FRAGMENT }orders-by-product-type/by-date`,
	products: `${ REPORTS_FRAGMENT }products`,
	sessionsByConversionRate: `${ REPORTS_FRAGMENT }sessions/by-conversion-rate`,
	sessionsByDate: `${ REPORTS_FRAGMENT }sessions/by-date`,
	sessionsByDevice: `${ REPORTS_FRAGMENT }sessions/by-device`,
	sessionsByLocation: `${ REPORTS_FRAGMENT }sessions/by-location`,
} as const;

const subPathOf = ( reportPath: string ) => reportPath.slice( REPORTS_FRAGMENT.length );

const reportResponders = new Map< string, ( query: URLSearchParams ) => unknown >( [
	[ subPathOf( WOO_REPORT_PATHS.bookingsByDate ), buildBookingsByDateResponse ],
	[ subPathOf( WOO_REPORT_PATHS.coupons ), buildCouponsResponse ],
	[ subPathOf( WOO_REPORT_PATHS.couponsByDate ), buildCouponsByDateResponse ],
	[ subPathOf( WOO_REPORT_PATHS.customersByDate ), buildCustomersByDateResponse ],
	// Reads any product_type filter as the bookings one, the only filtered caller.
	[
		subPathOf( WOO_REPORT_PATHS.customersNewReturning ),
		query => buildCustomersNewReturningResponse( query, { productTypeShare: BOOKINGS_SHARE } ),
	],
	[
		subPathOf( WOO_REPORT_PATHS.orderAttributionByProductDevice ),
		buildOrderAttributionByProductDeviceResponse,
	],
	[
		subPathOf( WOO_REPORT_PATHS.orderAttributionCampaign ),
		buildOrderAttributionUtmResponse( 'campaign' ),
	],
	[
		subPathOf( WOO_REPORT_PATHS.orderAttributionChannel ),
		buildOrderAttributionUtmResponse( 'channel' ),
	],
	[ subPathOf( WOO_REPORT_PATHS.orderAttributionDevice ), buildOrderAttributionDeviceResponse ],
	[
		subPathOf( WOO_REPORT_PATHS.orderAttributionSource ),
		buildOrderAttributionUtmResponse( 'source' ),
	],
	[ subPathOf( WOO_REPORT_PATHS.ordersByDate ), buildOrdersByDateResponse ],
	// Assumes the bookings product_type filter, the only caller; it does not read the filter it is given.
	[
		subPathOf( WOO_REPORT_PATHS.ordersByProductType ),
		query => buildOrdersByDateResponse( query, { share: BOOKINGS_SHARE } ),
	],
	[ subPathOf( WOO_REPORT_PATHS.products ), buildProductsResponse ],
	// Assumes any product_type filter is the bookings one, the only filter a caller sends.
	[
		subPathOf( WOO_REPORT_PATHS.sessionsByConversionRate ),
		query =>
			buildSessionsByConversionRateResponse( query, {
				filtered: { share: BOOKINGS_SHARE, rates: BOOKINGS_FUNNEL_RATES },
			} ),
	],
	[ subPathOf( WOO_REPORT_PATHS.sessionsByDate ), buildVisitorsByDateResponse ],
	[ subPathOf( WOO_REPORT_PATHS.sessionsByDevice ), buildSessionsByDeviceResponse ],
	[ subPathOf( WOO_REPORT_PATHS.sessionsByLocation ), buildVisitorsByLocationResponse ],
] );

/** The bookings subset's share of the store's order volume. */
const BOOKINGS_SHARE = 0.28;

// Fewer sessions start a booking, and more of those finish, so the bookings funnel reads differently.
const BOOKINGS_FUNNEL_RATES = { cart: 0.07, checkout: 0.62, purchase: 0.7 };

/** Days of history a limited report answers for on each plan; `null` is all of it. */
const PLAN_HISTORY_DAYS = {
	free: 30,
	paid: null,
} as const;

// The reports a plan limits. Every other report answers for any window on every plan.
const PLAN_LIMITED_REPORT_PATHS: readonly string[] = [
	WOO_REPORT_PATHS.sessionsByConversionRate,
	WOO_REPORT_PATHS.sessionsByDate,
];

export type WooReportMockPlan = keyof typeof PLAN_HISTORY_DAYS;

const UNLIMITED_PLAN: WooReportMockPlan = 'paid';

let mockPlan: WooReportMockPlan = UNLIMITED_PLAN;

const DEFAULT_PROVIDERS: readonly Provider[] = [ 'wpcom' ];

let mockProviders = DEFAULT_PROVIDERS;

let mockIsConnected = true;

const DAY_MS = 24 * 60 * 60 * 1000;

// Whether the mocked store's today is the site's real day, or the last day of the fixed windows.
let mockFollowsRealDay = false;

export type WooReportMockState =
	'error' | 'error-retryable' | 'loading' | 'empty' | 'needs-connection';

export type WooReportPath = ( typeof WOO_REPORT_PATHS )[ keyof typeof WOO_REPORT_PATHS ];

const mockStateOverrides = new Map< string, WooReportMockState >();

// Fragments some request has actually matched since they were forced. A forced state the widget
// never asks for is the failure this set exists to catch.
const matchedOverrides = new Set< string >();

const queryOf = ( requestPath: string ) =>
	new URLSearchParams( requestPath.split( '?' )[ 1 ] ?? '' );

// A copy per request: the report client marks the error it is handed.
const refusalOf = ( code: keyof typeof refusals ) => ( {
	...refusals[ code ],
	data: { ...refusals[ code ].data },
} );

// Matched at the end of the path, so forcing `coupons/` leaves `coupons/by-date` alone.
const requestsPath = ( requestPath: string, fragment: string ) =>
	requestPath.split( '?' )[ 0 ].endsWith( fragment );

/**
 * The first day a plan covers, counting its days of history back from the mocked store's today.
 *
 * @param {number} days - The days of history, today included.
 * @return {string} The day, as `YYYY-MM-DD`.
 */
function firstPlanDay( days: number ): string {
	if ( ! mockFollowsRealDay ) {
		return storyReportParams( { days } ).from.slice( 0, 10 );
	}

	// The site's day, read from the settings the date controls count their presets from.
	const today = Date.parse( date( 'Y-m-d' ) );

	return new Date( today - ( days - 1 ) * DAY_MS ).toISOString().slice( 0, 10 );
}

/**
 * The refusal the mocked store's plan owes a request: a limited report, asked for a window that
 * starts before the first day the plan covers.
 *
 * @param {string} requestPath - The request path, query string included.
 * @return {object|undefined} The error body, or undefined when the plan covers the request.
 */
function planRefusal( requestPath: string ): object | undefined {
	const days = PLAN_HISTORY_DAYS[ mockPlan ];
	const from = queryOf( requestPath ).get( 'from' );

	if (
		days === null ||
		! from ||
		! PLAN_LIMITED_REPORT_PATHS.some( reportPath => requestsPath( requestPath, reportPath ) )
	) {
		return undefined;
	}

	const earliestDate = firstPlanDay( days );

	if ( from.slice( 0, 10 ) >= earliestDate ) {
		return undefined;
	}

	const refusal = refusalOf( 'jetpack_stats_requires_plan' );

	return {
		...refusal,
		message: `This store's plan covers the last ${ days } days of this report, from ${ earliestDate }.`,
		data: { ...refusal.data, earliest_date: earliestDate },
	};
}

// The params the proxy reads for itself, which no provider has to cover.
const PROXY_PARAMS = [ 'provider', 'report_fields', 'force_refresh', '_locale' ];

const subPathOfRequest = ( requestPath: string ) =>
	requestPath.slice( REPORTS_PATH.length ).split( '?' )[ 0 ];

/**
 * Whether the mocked store covers a report request from its own data: the report, every field it
 * names and every param. A request that names no field asks for the whole report.
 *
 * @param {string} requestPath - The request path, query string included.
 * @return {boolean} Whether the store covers it.
 */
function isCoveredLocally( requestPath: string ): boolean {
	const capability = new Map( Object.entries( localReports ) ).get(
		subPathOfRequest( requestPath )
	);
	const query = queryOf( requestPath );
	const fields = query.get( 'report_fields' )?.split( ',' );

	return (
		!! capability &&
		!! fields &&
		fields.every( field => capability.fields.includes( field ) ) &&
		[ ...query.keys() ]
			// The filters arrive as `filters[0][key]`; the store declares them as `filters`.
			.map( param => ( param.startsWith( 'filters[' ) ? 'filters' : param ) )
			.every( param => PROXY_PARAMS.includes( param ) || capability.params.includes( param ) )
	);
}

/**
 * The provider that answers a report request on the mocked site, chosen as the proxy does: by what
 * each one covers, never by whether it is ready.
 *
 * @param {string} requestPath - The request path, query string included.
 * @return {Provider|undefined} The provider, or undefined when none covers the request.
 */
function providerFor( requestPath: string ): Provider | undefined {
	const requested = queryOf( requestPath ).get( 'provider' );

	if ( requested === null ) {
		return 'wpcom';
	}

	const providers =
		requested === 'auto'
			? mockProviders
			: ( [ 'local', 'wpcom' ] as const ).filter( name => name === requested );

	return providers.find( provider => provider === 'wpcom' || isCoveredLocally( requestPath ) );
}

/**
 * The refusal the mocked site owes a report request.
 *
 * @param {string}             requestPath - The request path, query string included.
 * @param {Provider|undefined} provider    - The provider that answers it.
 * @return {object|undefined} The error body, or undefined when the site serves the report.
 */
function refusalFor( requestPath: string, provider: Provider | undefined ): object | undefined {
	if ( ! provider ) {
		return refusalOf( 'unsupported_provider' );
	}
	if ( provider === 'local' ) {
		return undefined;
	}
	// WordPress.com decides the plan refusal, so a site without a connection never gets to it.
	if ( ! mockIsConnected ) {
		return refusalOf(
			queryOf( requestPath ).has( 'provider' ) ? 'needs_connection' : 'no_connection'
		);
	}

	return planRefusal( requestPath );
}

/** One report the story on screen requested, as the toolbar's "Data served by" lists it. */
type ServedReport = {
	report: string;
	period: string;
	/** The fields it named, or null when it asked for the whole report. */
	fields: string | null;
	/** What else it asked for, such as `interval=day` or `fulfillment_status = fulfilled`. */
	params: string[];
	provider: Provider | null;
	/** Why the site refused it, or null when it served it. */
	refusal: string | null;
};

// Read by manager.mjs.
const SERVED_REPORTS_EVENT = 'jetpack/mocked-site/served-reports';

const servedReports = new Map< string, ServedReport >();

/**
 * Tells the toolbar which reports the story requested. Outside Storybook there is no channel.
 *
 * @return {void}
 */
function emitServedReports(): void {
	(
		globalThis as {
			__STORYBOOK_ADDONS_CHANNEL__?: { emit: ( event: string, reports: ServedReport[] ) => void };
		}
	 ).__STORYBOOK_ADDONS_CHANNEL__?.emit( SERVED_REPORTS_EVENT, [ ...servedReports.values() ] );
}

// The params the toolbar's list shows in a column of their own, or not at all.
const LISTED_ELSEWHERE = [ 'from', 'to', ...PROXY_PARAMS ];

type RequestedFilter = { key: string; compare?: string; value: string | string[] };

/**
 * What a report request asks for besides its fields and its period, one entry per param or filter.
 *
 * @param {string} requestPath - The request path, query string included.
 * @return {string[]} The entries, such as `interval=day` and `fulfillment_status = fulfilled`.
 */
function paramsOf( requestPath: string ): string[] {
	const { filters = {}, ...params } = getQueryArgs( requestPath );
	const listOf = ( value: unknown ) => [ value ].flat().join( ', ' );

	return [
		...Object.entries( params )
			.filter( ( [ name ] ) => ! LISTED_ELSEWHERE.includes( name ) )
			.map( ( [ name, value ] ) => `${ name }=${ listOf( value ) }` ),
		...Object.values( filters as Record< string, RequestedFilter > ).map(
			( { key, compare = '=', value } ) => `${ key } ${ compare } ${ listOf( value ) }`
		),
	];
}

/**
 * Notes who answered a report request, for the toolbar.
 *
 * @param {string}             requestPath - The request path, query string included.
 * @param {Provider|undefined} provider    - The provider that answered it.
 * @param {object|undefined}   refusal     - The refusal it got, if any.
 * @return {void}
 */
function noteServedReport(
	requestPath: string,
	provider: Provider | undefined,
	refusal: object | undefined
): void {
	const query = queryOf( requestPath );
	const report = subPathOfRequest( requestPath );
	const period = [ 'from', 'to' ]
		.map( bound => query.get( bound )?.slice( 0, 10 ) )
		.filter( Boolean )
		.join( ' – ' );

	// By the whole request: two can read one report and period from different providers.
	servedReports.set( requestPath, {
		report,
		period,
		fields: query.get( 'report_fields' )?.replaceAll( ',', ', ' ) ?? null,
		params: paramsOf( requestPath ),
		provider: provider ?? null,
		refusal: ( refusal as { data: { refusal: string } } | undefined )?.data.refusal ?? null,
	} );
	emitServedReports();
}

/**
 * Forgets the reports the last story requested and drops the cache, so the next one asks again.
 *
 * @return {void}
 */
function resetServedReports(): void {
	servedReports.clear();
	emitServedReports();
	resetForcedStateQueries();
}

/**
 * The response a forced state owes a request, if any override matches its path.
 *
 * @param {string} requestPath - The request path, query string included.
 * @return {Promise<unknown>|undefined} The forced response, or undefined when none is forced.
 */
function forcedResponse( requestPath: string ): Promise< unknown > | undefined {
	// The four states behave as the toolkit's `register-report-mocks.ts` does, which documents them.
	for ( const [ fragment, state ] of mockStateOverrides ) {
		if ( ! requestsPath( requestPath, fragment ) ) {
			continue;
		}
		matchedOverrides.add( fragment );
		if ( state === 'loading' ) {
			return new Promise< never >( () => {} );
		}
		if ( state === 'empty' ) {
			// The store's own endpoints answer with a collection, the reports with a report.
			return Promise.resolve(
				requestPath.startsWith( WC_REST_PATH ) ? [] : { summary: {}, data: [] }
			);
		}
		if ( state === 'needs-connection' ) {
			return Promise.reject( refusalOf( 'needs_connection' ) );
		}
		if ( state === 'error-retryable' ) {
			return Promise.reject( {
				code: 'no_connection',
				message: 'Mocked connection failure for Storybook.',
				data: { status: 403 },
			} );
		}
		return Promise.reject( {
			error: 'unauthorized',
			message: 'Mocked error response for Storybook.',
			status: 403,
		} );
	}

	return undefined;
}

const wooReportMocksMiddleware: APIFetchMiddleware = async ( options: APIFetchOptions, next ) => {
	const requestPath = options.path ?? options.url ?? '';
	const forced = forcedResponse( requestPath );

	if ( forced !== undefined ) {
		return forced;
	}

	if ( requestPath.startsWith( WC_PRODUCTS_PATH ) ) {
		const include = queryOf( requestPath ).get( 'include' );

		return include ? buildProductDetailsResponse( include ) : next( options );
	}

	if ( requestPath.startsWith( REPORTS_PATH ) ) {
		const provider = providerFor( requestPath );
		const refusal = refusalFor( requestPath, provider );

		noteServedReport( requestPath, provider, refusal );

		if ( refusal ) {
			return Promise.reject( refusal );
		}

		const respond = reportResponders.get( subPathOfRequest( requestPath ) );

		if ( respond ) {
			return respond( queryOf( requestPath ) );
		}
	}

	// An unrouted report sub-path falls through too, so a later endpoint is one entry and
	// registration order decides nothing.
	return next( options );
};

let registered = false;

/**
 * Registers the store-report mocking `apiFetch` middleware, once however often it is called.
 *
 * @return {void}
 */
export function registerWooReportMocks(): void {
	if ( registered ) {
		return;
	}
	registered = true;
	apiFetch.use( wooReportMocksMiddleware );
}

/**
 * Forces every request whose path ends with `pathFragment` into a state, or clears it with `null`.
 *
 * @param {string}                  pathFragment - The end of the request path, query string excluded.
 * @param {WooReportMockState|null} state        - The forced state, or `null` to clear.
 * @return {void}
 */
export function setWooReportMockState(
	pathFragment: string,
	state: WooReportMockState | null
): void {
	if ( state === null ) {
		mockStateOverrides.delete( pathFragment );
	} else {
		matchedOverrides.delete( pathFragment );
		mockStateOverrides.set( pathFragment, state );
	}
	resetForcedStateQueries();
}

/**
 * Sets the plan of the mocked store, or restores the one with no limit with `null`.
 *
 * @param {WooReportMockPlan|null} plan - The plan, or `null` to restore.
 * @return {void}
 */
export function setWooReportMockPlan( plan: WooReportMockPlan | null ): void {
	const nextPlan = plan ?? UNLIMITED_PLAN;

	// A story's `beforeEach` runs again on every control change: only a new plan drops the cache.
	if ( nextPlan === mockPlan ) {
		return;
	}

	mockPlan = nextPlan;
	resetServedReports();
}

/**
 * Says whether the mocked site is connected to WordPress.com.
 *
 * @param {boolean} isConnected - Whether the site is connected.
 * @return {void}
 */
function setMockIsConnected( isConnected: boolean ): void {
	if ( isConnected === mockIsConnected ) {
		return;
	}

	mockIsConnected = isConnected;
	resetServedReports();
}

/**
 * Sets the providers the mocked site reads a `provider=auto` report from.
 *
 * @param {Provider[]} providers - The providers, in order of preference.
 * @return {void}
 */
function setMockProviders( providers: readonly Provider[] ): void {
	if ( providers.join() === mockProviders.join() ) {
		return;
	}

	mockProviders = providers;
	resetServedReports();
}

const isMockPlan = ( value: unknown ): value is WooReportMockPlan =>
	typeof value === 'string' && Object.hasOwn( PLAN_HISTORY_DAYS, value );

type MockedSiteContext = {
	id?: string;
	globals: Record< string, unknown >;
	viewMode?: string;
};

let mockedStoryId: string | undefined;

/**
 * Story `beforeEach` that gives the mocked store the plan, the connection and the data source of the
 * toolbar's "Site" controls. The controls show on stories tagged `mocked-site`, and only a story
 * viewed on its own follows them.
 *
 * @param {MockedSiteContext} context - The story context, read for its id, globals and view mode.
 * @return {Function} Cleanup restoring a connected store on the plan with no limit.
 */
export function withMockedSite( { id, globals, viewMode }: MockedSiteContext ): () => void {
	const isOwnStory = viewMode === 'story';
	const plan = isOwnStory ? globals.sitePlan : undefined;

	setWooReportMockPlan( isMockPlan( plan ) ? plan : null );
	setMockIsConnected( ! isOwnStory || globals.siteConnection !== 'disconnected' );
	setMockProviders( isOwnStory ? resolveProviders( globals ) : DEFAULT_PROVIDERS );

	// A docs page keeps its cache: its stories are on screen together.
	if ( isOwnStory && id !== mockedStoryId ) {
		mockedStoryId = id;
		resetServedReports();
	}

	return () => {
		setWooReportMockPlan( null );
		setMockIsConnected( true );
		setMockProviders( DEFAULT_PROVIDERS );
	};
}

/**
 * Says which day the mocked store takes as today.
 *
 * @param {boolean} followsRealDay - The site's real day, or the last day of the fixed windows.
 * @return {void}
 */
function setMockFollowsRealDay( followsRealDay: boolean ): void {
	if ( followsRealDay === mockFollowsRealDay ) {
		return;
	}

	mockFollowsRealDay = followsRealDay;
	resetForcedStateQueries();
}

/**
 * Story `beforeEach` for a story whose date controls pick the window: the mocked store's today is
 * the site's real day there, where the other stories end their fixed windows on it.
 *
 * @return {Function} Cleanup restoring the last day of the fixed windows.
 */
export function withRealToday(): () => void {
	setMockFollowsRealDay( true );

	return () => setMockFollowsRealDay( false );
}

const MATCH_TIMEOUT_MS = 1000;
const MATCH_POLL_MS = 20;

/**
 * Waits for a request to match a forced fragment, up to the match timeout.
 *
 * @param {string} pathFragment - The forced fragment.
 * @return {Promise<boolean>} Whether a request matched it in time.
 */
async function requestMatched( pathFragment: string ): Promise< boolean > {
	const deadline = Date.now() + MATCH_TIMEOUT_MS;

	while ( ! matchedOverrides.has( pathFragment ) && Date.now() < deadline ) {
		await new Promise( resolve => setTimeout( resolve, MATCH_POLL_MS ) );
	}

	return matchedOverrides.has( pathFragment );
}

type ForcedWooReportStateHooks = {
	beforeEach: () => () => void;
	afterEach: () => Promise< void >;
};

/**
 * Story hooks, spread into a story, that force every listed report into one state, for a widget
 * that reads several reports.
 *
 * `afterEach` fails the story when any forced report matched no request, because that report then
 * rendered as `Default` does: without this, forcing a report the widget does not request is a
 * silent pass.
 *
 * @param {WooReportPath[]}    reportPaths - The reports to force, from `WOO_REPORT_PATHS`.
 * @param {WooReportMockState} state       - The forced state.
 * @return {ForcedWooReportStateHooks} The story's `beforeEach` and `afterEach`.
 */
export function forceWooReportStates(
	reportPaths: readonly WooReportPath[],
	state: WooReportMockState
): ForcedWooReportStateHooks {
	return {
		beforeEach: () => {
			reportPaths.forEach( reportPath => setWooReportMockState( reportPath, state ) );

			return () => reportPaths.forEach( reportPath => setWooReportMockState( reportPath, null ) );
		},
		afterEach: async () => {
			const matched = await Promise.all( reportPaths.map( requestMatched ) );
			const unmatched = reportPaths.filter( ( _reportPath, index ) => ! matched[ index ] );

			if ( unmatched.length > 0 ) {
				throw new Error(
					`No request matched the forced report ${
						unmatched.length === 1 ? 'path' : 'paths'
					} "${ unmatched.join(
						'", "'
					) }", so this story rendered its default state. Force the report the widget actually requests.`
				);
			}
		},
	};
}

/**
 * Story hooks, spread into a story, that force one report into a state.
 *
 * @param {WooReportPath}      reportPath - The report to force, from `WOO_REPORT_PATHS`.
 * @param {WooReportMockState} state      - The forced state.
 * @return {ForcedWooReportStateHooks} The story's `beforeEach` and `afterEach`.
 */
export function forceWooReportState(
	reportPath: WooReportPath,
	state: WooReportMockState
): ForcedWooReportStateHooks {
	return forceWooReportStates( [ reportPath ], state );
}
