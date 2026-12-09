/**
 * External dependencies
 */
import apiFetch from '@wordpress/api-fetch';
/**
 * Internal dependencies
 */
// This import pulls @jetpack-premium-analytics/data into woo's Jest program, so a woo test
// failure can originate in Premium Analytics source with nothing in this package to say so.
import { resetForcedStateQueries } from '../../../../premium-analytics/packages/widgets-toolkit/src/stories/mocks/register-report-mocks';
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

export type WooReportMockState =
	'error' | 'error-retryable' | 'loading' | 'empty' | 'needs-connection';

export type WooReportPath = ( typeof WOO_REPORT_PATHS )[ keyof typeof WOO_REPORT_PATHS ];

const mockStateOverrides = new Map< string, WooReportMockState >();

// Fragments some request has actually matched since they were forced. A forced state the widget
// never asks for is the failure this set exists to catch.
const matchedOverrides = new Set< string >();

const queryOf = ( requestPath: string ) =>
	new URLSearchParams( requestPath.split( '?' )[ 1 ] ?? '' );

// Matched at the end of the path, so forcing `coupons/` leaves `coupons/by-date` alone.
const requestsPath = ( requestPath: string, fragment: string ) =>
	requestPath.split( '?' )[ 0 ].endsWith( fragment );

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
			return Promise.reject( {
				code: 'needs_connection',
				message: 'Connect this site to WordPress.com to see this report.',
				data: { status: 503 },
			} );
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
		const respond = reportResponders.get(
			requestPath.slice( REPORTS_PATH.length ).split( '?' )[ 0 ]
		);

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
