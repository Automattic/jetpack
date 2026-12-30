/**
 * External dependencies
 */
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
/**
 * Internal dependencies
 */
import { fetchReportBookings } from '../../../../src/reports/api/report-bookings-fetch';
import { fetchReportConversionRate } from '../../../../src/reports/api/report-conversion-rate-fetch';
import { fetchReportCouponsByDate } from '../../../../src/reports/api/report-coupons-by-date-fetch';
import { fetchReportCoupons } from '../../../../src/reports/api/report-coupons-fetch';
import { fetchReportCustomersByDate } from '../../../../src/reports/api/report-customers-by-date-fetch';
import { fetchReportCustomers } from '../../../../src/reports/api/report-customers-fetch';
import { fetchReportOrders } from '../../../../src/reports/api/report-orders-fetch';
import { fetchReportProducts } from '../../../../src/reports/api/report-products-fetch';
import { fetchReportVisitorsByLocation } from '../../../../src/reports/api/report-visitors-by-location-fetch';
import {
	FULFILLED_ORDERS_FILTER,
	PAYMENT_STATUS_FILTERS,
	UNFULFILLED_ORDERS_FILTER,
} from '../../../../src/reports/utils/order-filters';
import {
	BOOKINGS_FILTER,
	PHYSICAL_PRODUCTS_FILTER,
} from '../../../../src/reports/utils/product-filters';
import refusals from '../../../../tests/fixtures/report-refusals.json';
import { storyReportParams } from '../../story-report-params';
import {
	forceWooReportState,
	forceWooReportStates,
	registerWooReportMocks,
	setWooReportMockPlan,
	setWooReportMockState,
	withMockedSite,
	withRealToday,
	WOO_REPORT_PATHS,
} from '../register-woo-report-mocks';
import type { APIFetchMiddleware } from '@wordpress/api-fetch';

const PROXY = '/jetpack/v4/woocommerce-stats/proxy/v2/';
const REPORTS = `${ PROXY }analytics/reports`;

const FELL_THROUGH = { fellThrough: true };

const fallThroughMiddleware: APIFetchMiddleware = async () => FELL_THROUGH;

// Registered before the mocks so the mock middleware runs ahead of it: `apiFetch.use` puts the
// newest middleware first.
apiFetch.use( fallThroughMiddleware );
registerWooReportMocks();

type ReportRow = Record< string, string | null >;
type OrdersResponse = { data: ReportRow[]; summary: ReportRow };
type ProductsResponse = { data: ReportRow[]; summary: ReportRow };
type VisitorsResponse = { data: ReportRow[]; summary: ReportRow };
type ProductDetail = { id: number; permalink: string; images: { src: string; alt: string }[] };
type SessionsResponse = {
	data: { device_type: string | null; active_sessions: string | null }[];
	summary: ReportRow;
};

type AttributionPeriod = { value: string | null; intervals: unknown[] };
type AttributionSummaryResponse = {
	data: { item: string; current_period: AttributionPeriod; previous_period: AttributionPeriod }[];
};

type AttributionByProductResponse = {
	data: { item: string; value: string | null; intervals: unknown[] }[];
};

const ORDERS_NUMERIC_FIELDS = [
	'average_order_value',
	'avg_items',
	'cogs_amount',
	'coupons',
	'orders_no',
	'orders_value_gross',
	'orders_value_net',
	'paid_orders_count',
	'paid_net_sales',
	'product_net_revenue',
	'profit_margin',
	'refunds',
	'total_items',
	'total_sales',
	'unpaid_orders_count',
	'unpaid_net_sales',
];

const request = async < T >( path: string ): Promise< T > =>
	( await apiFetch( { path, parse: false } ) ) as unknown as T;

const DAY_MS = 24 * 60 * 60 * 1000;

const STORY_PARAMS = storyReportParams( { withComparison: true } ) as Record< string, string >;

type ReportWindow = { from: string; to: string };

// The widgets request the comparison period as a window of its own, taken from `compare_from`
// and `compare_to`, so both windows reach the mock in the same shape.
const PRIMARY_WINDOW: ReportWindow = { from: STORY_PARAMS.from, to: STORY_PARAMS.to };
const COMPARISON_WINDOW: ReportWindow = {
	from: STORY_PARAMS.compare_from,
	to: STORY_PARAMS.compare_to,
};

const daysInWindow = ( { from, to }: ReportWindow ) =>
	Math.floor( ( Date.parse( to ) - Date.parse( from ) ) / DAY_MS ) + 1;

const reportPath = ( endpoint: string, params: Record< string, string > ) =>
	`${ REPORTS }/${ endpoint }?${ new URLSearchParams( params ) }`;

const ordersPath = ( reportWindow: ReportWindow ) =>
	reportPath( 'orders/by-date', { ...reportWindow, interval: STORY_PARAMS.interval } );

const productsPath = ( reportWindow: ReportWindow ) =>
	reportPath( 'products', { ...reportWindow, limit: '5' } );

const PRIMARY_ORDERS = ordersPath( PRIMARY_WINDOW );

// An entry with no responder leaves the widget fetching for real, which renders its error state.
it.each( Object.entries( WOO_REPORT_PATHS ) )(
	'answers the %s report path the stories force states on',
	async ( _report, reportFragment ) => {
		const response = await request(
			`${ PROXY }${ reportFragment }?${ new URLSearchParams( {
				...PRIMARY_WINDOW,
				...STORY_PARAMS,
			} ) }`
		);

		expect( response ).not.toBe( FELL_THROUGH );
	}
);

it( 'buckets the orders report by the requested interval', async () => {
	const daily = await request< OrdersResponse >( PRIMARY_ORDERS );
	const monthly = await request< OrdersResponse >(
		reportPath( 'orders/by-date', { from: '2026-08-01', to: '2026-10-31', interval: 'month' } )
	);

	expect( daily.data ).toHaveLength( daysInWindow( PRIMARY_WINDOW ) );
	expect( monthly.data ).toHaveLength( 3 );
	expect( monthly.data[ 0 ].time_interval ).toBe( '2026-08' );
} );

it( 'serves a different period for the comparison window', async () => {
	const primary = await request< OrdersResponse >( PRIMARY_ORDERS );
	const comparison = await request< OrdersResponse >( ordersPath( COMPARISON_WINDOW ) );

	expect( comparison.summary.total_items ).not.toBe( primary.summary.total_items );
	expect( Number( comparison.summary.total_items ) ).toBeLessThan(
		Number( primary.summary.total_items )
	);
} );

it( 'repeats a window exactly', async () => {
	const first = await request< OrdersResponse >( PRIMARY_ORDERS );
	const second = await request< OrdersResponse >( PRIMARY_ORDERS );

	expect( second ).toEqual( first );
} );

it( 'includes a bucket with no orders', async () => {
	const response = await request< OrdersResponse >( PRIMARY_ORDERS );
	const empty = response.data.find( row => row.orders_no === '0' );

	expect( empty ).toBeDefined();
	expect( empty?.average_order_value ).toBeNull();
	expect( empty?.avg_items ).toBeNull();
} );

it.each( [
	[ { from: '2026-10-01', to: '2026-10-30', interval: 'month' }, 1, 0 ],
	[ { from: '2026-10-01', to: '2026-10-02', interval: 'day' }, 2, 0 ],
	[ { from: '2026-10-01', to: '2026-10-03', interval: 'day' }, 3, 1 ],
] )(
	'empties a bucket of %o only where the window has room for one',
	async ( params, bucketCount, emptyCount ) => {
		const { data } = await request< OrdersResponse >( reportPath( 'orders/by-date', params ) );

		expect( data ).toHaveLength( bucketCount );
		expect( data.filter( row => row.orders_no === '0' ) ).toHaveLength( emptyCount );
	}
);

it( 'reports fewer bookings than orders for the same window', async () => {
	const orders = await request< OrdersResponse >( PRIMARY_ORDERS );
	const bookings = await request< OrdersResponse >(
		reportPath( 'orders-by-product-type/by-date', {
			...PRIMARY_WINDOW,
			interval: STORY_PARAMS.interval,
		} )
	);

	expect( Number( bookings.summary.orders_no ) ).toBeLessThan( Number( orders.summary.orders_no ) );
	expect( Number( bookings.summary.orders_no ) ).toBeGreaterThan( 0 );
	expect( bookings.data ).toHaveLength( orders.data.length );
} );

it( 'returns the report shape as strings', async () => {
	// Every numeric field of `summary` is a string, as the live endpoint sends it:
	// the sanitizers parse them, so a number here hides a parsing bug.
	const { summary, data } = await request< OrdersResponse >( PRIMARY_ORDERS );
	const withOrders = data.find( row => row.orders_no !== '0' );

	for ( const field of ORDERS_NUMERIC_FIELDS ) {
		expect( typeof summary[ field ] ).toBe( 'string' );
		expect( typeof withOrders?.[ field ] ).toBe( 'string' );
	}
} );

it( 'moves the margin and keeps total sales above net sales', async () => {
	const { data } = await request< OrdersResponse >( PRIMARY_ORDERS );
	const withOrders = data.filter( row => row.orders_no !== '0' );
	const margins = new Set( withOrders.map( row => row.profit_margin ) );

	expect( margins.size ).toBeGreaterThan( 1 );
	withOrders.forEach( row =>
		expect( Number( row.total_sales ) ).toBeGreaterThan( Number( row.orders_value_net ) )
	);
} );

describe( 'orders report filtered by order status', () => {
	const ordersParams = { ...PRIMARY_WINDOW, interval: STORY_PARAMS.interval };

	it( 'splits the store between fulfilled and unfulfilled orders', async () => {
		const store = await fetchReportOrders( ordersParams );
		const fulfilled = await fetchReportOrders( {
			...ordersParams,
			filters: [ FULFILLED_ORDERS_FILTER ],
		} );
		const unfulfilled = await fetchReportOrders( {
			...ordersParams,
			filters: [ UNFULFILLED_ORDERS_FILTER ],
		} );

		const storeOrders = Number( store.summary.orders_no );
		const fulfilledOrders = Number( fulfilled.summary.orders_no );
		const unfulfilledOrders = Number( unfulfilled.summary.orders_no );

		expect( unfulfilledOrders ).toBeGreaterThan( 0 );
		expect( unfulfilledOrders ).toBeLessThan( fulfilledOrders );
		// Each bucket rounds its own count, so the two sides sum to the store within a few orders.
		expect( Math.abs( fulfilledOrders + unfulfilledOrders - storeOrders ) ).toBeLessThan(
			store.data.length
		);
	} );

	it( 'adds pending orders to the unpaid revenue only for the payment status filter', async () => {
		const store = await fetchReportOrders( ordersParams );
		const withPending = await fetchReportOrders( {
			...ordersParams,
			filters: PAYMENT_STATUS_FILTERS,
		} );

		expect( Number( withPending.summary.unpaid_net_sales ) ).toBeGreaterThan(
			Number( store.summary.unpaid_net_sales )
		);
		expect( withPending.summary.paid_net_sales ).toBe( store.summary.paid_net_sales );
		expect( withPending.summary.refunds ).toBe( store.summary.refunds );
	} );
} );

it( 'ranks products by net revenue and honours `limit`', async () => {
	const { data } = await request< ProductsResponse >( productsPath( PRIMARY_WINDOW ) );
	const revenues = data.map( row => Number( row.product_net_revenue ) );

	expect( data ).toHaveLength( 5 );
	expect( revenues ).toEqual( [ ...revenues ].sort( ( a, b ) => b - a ) );
	data.forEach( row => expect( typeof row.product_net_revenue ).toBe( 'string' ) );
} );

it( 'ranks the products differently in an earlier window', async () => {
	const primary = await request< ProductsResponse >( productsPath( PRIMARY_WINDOW ) );
	const comparison = await request< ProductsResponse >( productsPath( COMPARISON_WINDOW ) );
	const ids = ( report: ProductsResponse ) => report.data.map( row => row.product_id );
	const earlier = ids( comparison );
	const later = ids( primary );

	// A leaderboard story needs a previous value to match and one to miss, so the two windows
	// must share some of their top products and differ in the rest.
	expect( later ).not.toEqual( earlier );
	expect( later.filter( id => earlier.includes( id ) ) ).not.toHaveLength( 0 );
	expect( later.filter( id => ! earlier.includes( id ) ) ).not.toHaveLength( 0 );
	expect( Number( comparison.summary.total_revenue ) ).toBeLessThan(
		Number( primary.summary.total_revenue )
	);
} );

describe( 'products report filtered by product type', () => {
	const BOOKING_TYPES = BOOKINGS_FILTER.value as string[];

	it( 'returns only bookable products for the bookings filter', async () => {
		const { data } = await fetchReportProducts( {
			...PRIMARY_WINDOW,
			limit: 5,
			filters: [ BOOKINGS_FILTER ],
		} );

		expect( data ).not.toHaveLength( 0 );
		data.forEach( row => expect( BOOKING_TYPES ).toContain( row.product_type ) );
	} );

	it( 'answers the physical filter exactly as it answers a request with no filter', async () => {
		const unfiltered = await fetchReportProducts( { ...PRIMARY_WINDOW, limit: 5 } );
		const physical = await fetchReportProducts( {
			...PRIMARY_WINDOW,
			limit: 5,
			filters: [ PHYSICAL_PRODUCTS_FILTER ],
		} );

		expect( physical ).toEqual( unfiltered );
		unfiltered.data.forEach( row => expect( BOOKING_TYPES ).not.toContain( row.product_type ) );
	} );
} );

describe( 'customers new-returning report', () => {
	const SALES_FIELDS = [ 'new_customer_sales', 'returning_customer_sales' ] as const;

	it( 'reads lower for both customer types in the comparison window, as strings', async () => {
		const primary = await fetchReportCustomers( PRIMARY_WINDOW );
		const comparison = await fetchReportCustomers( COMPARISON_WINDOW );

		for ( const field of SALES_FIELDS ) {
			expect( typeof primary.summary[ field ] ).toBe( 'string' );
			expect( Number( comparison.summary[ field ] ) ).toBeLessThan(
				Number( primary.summary[ field ] )
			);
		}
		expect( primary.data.map( row => row.customer_type ) ).toEqual( [ 'new', 'returning' ] );
		primary.data.forEach( row => {
			expect( typeof row.net_sales ).toBe( 'string' );
			expect( typeof row.orders_count ).toBe( 'string' );
		} );
	} );

	it( 'reports less revenue for the bookings filter than for the whole store', async () => {
		const store = await fetchReportCustomers( PRIMARY_WINDOW );
		const bookings = await fetchReportCustomers( {
			...PRIMARY_WINDOW,
			filters: [ BOOKINGS_FILTER ],
		} );

		for ( const field of SALES_FIELDS ) {
			expect( Number( bookings.summary[ field ] ) ).toBeLessThan(
				Number( store.summary[ field ] )
			);
			expect( Number( bookings.summary[ field ] ) ).toBeGreaterThan( 0 );
		}
	} );
} );

const couponParams = ( reportWindow: ReportWindow ) => ( {
	...reportWindow,
	interval: STORY_PARAMS.interval,
} );

it( 'reads lower with and without coupons in the comparison window, as strings', async () => {
	const primary = await fetchReportCouponsByDate( couponParams( PRIMARY_WINDOW ) );
	const comparison = await fetchReportCouponsByDate( couponParams( COMPARISON_WINDOW ) );

	expect( primary.data ).toHaveLength( daysInWindow( PRIMARY_WINDOW ) );
	for ( const field of [ 'sales_with_coupon', 'sales_without_coupon' ] as const ) {
		expect( typeof primary.summary[ field ] ).toBe( 'string' );
		expect( typeof primary.data[ 0 ][ field ] ).toBe( 'string' );
		expect( Number( comparison.summary[ field ] ) ).toBeLessThan(
			Number( primary.summary[ field ] )
		);
		expect( Number( comparison.summary[ field ] ) ).toBeGreaterThan( 0 );
	}
} );

describe( 'coupons report', () => {
	it( 'ranks more coupons than a widget charts by total sales, as strings', async () => {
		const { data } = await fetchReportCoupons( couponParams( PRIMARY_WINDOW ) );
		const sales = data.map( row => Number( row.total_sales ) );

		expect( data.length ).toBeGreaterThan( 3 );
		expect( sales ).toEqual( [ ...sales ].sort( ( a, b ) => b - a ) );
		data.forEach( row => {
			expect( typeof row.total_sales ).toBe( 'string' );
			expect( typeof row.orders_count ).toBe( 'string' );
		} );
	} );

	it( 'gives every coupon a different figure in the comparison window', async () => {
		const primary = await fetchReportCoupons( couponParams( PRIMARY_WINDOW ) );
		const comparison = await fetchReportCoupons( couponParams( COMPARISON_WINDOW ) );
		const earlier = new Map( comparison.data.map( row => [ row.coupon_code, row.total_sales ] ) );

		primary.data.forEach( row => {
			expect( earlier.has( row.coupon_code ) ).toBe( true );
			expect( earlier.get( row.coupon_code ) ).not.toBe( row.total_sales );
		} );
		expect( Number( comparison.summary.total_sales ) ).toBeLessThan(
			Number( primary.summary.total_sales )
		);
	} );
} );

it.each( [
	'attendance_status_booked',
	'attendance_status_checked_in',
	'attendance_status_no_show',
	'status_cancelled',
] as const )( 'reads %s lower in the comparison window, as a string', async field => {
	const params = { interval: STORY_PARAMS.interval };
	const primary = await fetchReportBookings( { ...PRIMARY_WINDOW, ...params } );
	const comparison = await fetchReportBookings( { ...COMPARISON_WINDOW, ...params } );

	expect( typeof primary.summary[ field ] ).toBe( 'string' );
	expect( typeof primary.data[ 0 ][ field ] ).toBe( 'string' );
	expect( Number( comparison.summary[ field ] ) ).toBeGreaterThan( 0 );
	expect( Number( comparison.summary[ field ] ) ).toBeLessThan(
		Number( primary.summary[ field ] )
	);
} );

describe( 'customers by date report', () => {
	const customersParams = ( reportWindow: ReportWindow ) => ( {
		...reportWindow,
		interval: STORY_PARAMS.interval,
	} );

	it( 'splits the customers of every bucket into new and returning, as strings', async () => {
		const { data, summary } = await fetchReportCustomersByDate( customersParams( PRIMARY_WINDOW ) );
		const rowTotal = data.reduce( ( total, row ) => total + Number( row.total_customers ), 0 );

		expect( data ).toHaveLength( daysInWindow( PRIMARY_WINDOW ) );
		[ summary, ...data ].forEach( row => {
			expect( typeof row.total_customers ).toBe( 'string' );
			expect( typeof row.new_customers ).toBe( 'string' );
			expect( typeof row.returning_customers ).toBe( 'string' );
			expect( Number( row.new_customers ) + Number( row.returning_customers ) ).toBe(
				Number( row.total_customers )
			);
		} );
		expect( Number( summary.total_customers ) ).toBe( rowTotal );
		expect( Number( summary.new_customers ) ).toBeGreaterThan( 0 );
	} );

	it( 'never counts more customers in a bucket than the orders report has orders', async () => {
		const customers = await fetchReportCustomersByDate( customersParams( PRIMARY_WINDOW ) );
		const orders = await fetchReportOrders( customersParams( PRIMARY_WINDOW ) );

		customers.data.forEach( ( row, index ) => {
			expect( row.orders_count ).toBe( orders.data[ index ].orders_no );
			expect( Number( row.total_customers ) ).toBeLessThanOrEqual( Number( row.orders_count ) );
		} );
		expect( customers.data.some( row => row.total_customers === '0' ) ).toBe( true );
		expect( customers.summary.total_net_sales ).toBe( orders.summary.orders_value_net );
	} );

	it( 'serves fewer customers of both types for the comparison window', async () => {
		const primary = await fetchReportCustomersByDate( customersParams( PRIMARY_WINDOW ) );
		const comparison = await fetchReportCustomersByDate( customersParams( COMPARISON_WINDOW ) );

		( [ 'new_customers', 'returning_customers' ] as const ).forEach( field =>
			expect( Number( comparison.summary[ field ] ) ).toBeLessThan(
				Number( primary.summary[ field ] )
			)
		);
	} );
} );

it( 'omits one requested product from the details response', async () => {
	// The deleted-product case: fewer products back than ids asked for.
	const products = await request< ProductDetail[] >(
		'/wc/v3/products?include=18%2C19%2C20&per_page=3'
	);

	expect( products ).toHaveLength( 2 );
	// The gap falls in the middle of the ranking, not at the end of the list.
	expect( products.map( product => product.id ) ).toEqual( [ 18, 20 ] );
	// Inline, so a story renders its thumbnails offline and on CI.
	expect( products[ 0 ].images[ 0 ].src ).toMatch( /^data:image\/svg\+xml,/ );
	expect( products[ 0 ].permalink ).toMatch( /^https:\/\// );
} );

it( 'answers a single-product request in full', async () => {
	const products = await request< ProductDetail[] >( '/wc/v3/products?include=18&per_page=1' );

	expect( products.map( product => product.id ) ).toEqual( [ 18 ] );
} );

it( 'breaks sessions down by device with a row carrying no device', async () => {
	// One row with `device_type: null`, and `summary.active_sessions` exceeding the rows' sum.
	const { data, summary } = await request< SessionsResponse >(
		reportPath( 'sessions/by-device', PRIMARY_WINDOW )
	);
	const rowTotal = data.reduce( ( total, row ) => total + Number( row.active_sessions ), 0 );

	expect( data.map( row => row.device_type ) ).toEqual( [ 'Mobile', 'Desktop', 'Tablet', null ] );
	expect( Number( summary.active_sessions ) ).toBeGreaterThan( rowTotal );
	data.forEach( row => expect( typeof row.active_sessions ).toBe( 'string' ) );
} );

it( 'states no sessions at all when every device row is zero', async () => {
	const { data, summary } = await request< SessionsResponse >(
		reportPath( 'sessions/by-device', { from: '2026-10-30', to: '2026-10-01' } )
	);

	expect( data.map( row => row.active_sessions ) ).toEqual( [ '0', '0', '0', '0' ] );
	expect( summary.active_sessions ).toBe( '0' );
} );

const visitorsPath = ( reportWindow: ReportWindow ) =>
	reportPath( 'sessions/by-date', { ...reportWindow, interval: STORY_PARAMS.interval } );

const STAMP = /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/;

it( 'buckets the visitors report and keeps visitors below sessions', async () => {
	const { data, summary } = await request< VisitorsResponse >( visitorsPath( PRIMARY_WINDOW ) );

	expect( data ).toHaveLength( daysInWindow( PRIMARY_WINDOW ) );
	expect( Number( summary.visitors ) ).toBeLessThan( Number( summary.active_sessions ) );
	data.forEach( row => {
		expect( typeof row.visitors ).toBe( 'string' );
		expect( row.date_start ).toMatch( STAMP );
		expect( row.date_end ).toMatch( STAMP );
	} );
	expect( typeof summary.active_sessions ).toBe( 'string' );
	expect( summary.date_start ).toMatch( STAMP );
	expect( summary.date_end ).toMatch( STAMP );
} );

it( 'serves fewer visitors for the comparison window', async () => {
	const primary = await request< VisitorsResponse >( visitorsPath( PRIMARY_WINDOW ) );
	const comparison = await request< VisitorsResponse >( visitorsPath( COMPARISON_WINDOW ) );

	expect( Number( comparison.summary.visitors ) ).toBeLessThan(
		Number( primary.summary.visitors )
	);
} );

describe( 'sessions by conversion rate report', () => {
	const FUNNEL_FIELDS = [
		'active_sessions',
		'with_cart_addition',
		'reached_checkout',
		'completed_checkout',
	] as const;

	const funnelParams = ( reportWindow: ReportWindow ) => ( {
		...reportWindow,
		interval: STORY_PARAMS.interval,
	} );

	it.each( [
		[ 'the store', undefined ],
		[ 'bookings', [ BOOKINGS_FILTER ] ],
	] )( 'never grows from one step to the next for %s', async ( _subset, filters ) => {
		const { data, summary } = await fetchReportConversionRate( {
			...funnelParams( PRIMARY_WINDOW ),
			filters,
		} );

		expect( data ).toHaveLength( daysInWindow( PRIMARY_WINDOW ) );
		[ summary, ...data ].forEach( row => {
			const steps = FUNNEL_FIELDS.map( field => row[ field ] );

			steps.forEach( step => expect( typeof step ).toBe( 'string' ) );
			expect( typeof row.visitors ).toBe( 'string' );
			expect( steps.map( Number ) ).toEqual( steps.map( Number ).sort( ( a, b ) => b - a ) );
			expect( Number( row.completed_checkout ) ).toBeGreaterThan( 0 );
		} );
	} );

	it( 'serves a smaller funnel for the comparison window', async () => {
		const primary = await fetchReportConversionRate( funnelParams( PRIMARY_WINDOW ) );
		const comparison = await fetchReportConversionRate( funnelParams( COMPARISON_WINDOW ) );

		FUNNEL_FIELDS.forEach( field =>
			expect( Number( comparison.summary[ field ] ) ).toBeLessThan(
				Number( primary.summary[ field ] )
			)
		);
	} );

	it( 'serves bookings a smaller funnel than the store', async () => {
		const store = await fetchReportConversionRate( funnelParams( PRIMARY_WINDOW ) );
		const bookings = await fetchReportConversionRate( {
			...funnelParams( PRIMARY_WINDOW ),
			filters: [ BOOKINGS_FILTER ],
		} );

		FUNNEL_FIELDS.forEach( field =>
			expect( Number( bookings.summary[ field ] ) ).toBeLessThan( Number( store.summary[ field ] ) )
		);
	} );
} );

it( 'splits order attribution by device and fills both periods from the query', async () => {
	const response = await request< AttributionSummaryResponse >(
		reportPath( 'order-attribution/device/summary', {
			...PRIMARY_WINDOW,
			interval: STORY_PARAMS.interval,
			view: 'device',
			compare_from: COMPARISON_WINDOW.from,
			compare_to: COMPARISON_WINDOW.to,
		} )
	);

	expect( response.data.map( row => row.item ) ).toEqual( [ 'Mobile', 'Desktop', 'Tablet', '' ] );
	response.data.forEach( row => {
		expect( typeof row.current_period.value ).toBe( 'string' );
		expect( Array.isArray( row.current_period.intervals ) ).toBe( true );
		expect( Number( row.previous_period.value ) ).toBeLessThan(
			Number( row.current_period.value )
		);
	} );
} );

it( 'gives a request whose comparison window equals its primary an identical previous period', async () => {
	const response = await request< AttributionSummaryResponse >(
		reportPath( 'order-attribution/device/summary', {
			...PRIMARY_WINDOW,
			interval: STORY_PARAMS.interval,
			view: 'device',
			compare_from: PRIMARY_WINDOW.from,
			compare_to: PRIMARY_WINDOW.to,
		} )
	);

	expect( response.data[ 0 ].previous_period.value ).toBe(
		response.data[ 0 ].current_period.value
	);
} );

const utmPath = ( view: string ) =>
	reportPath( `order-attribution/${ view }/summary`, {
		...PRIMARY_WINDOW,
		interval: STORY_PARAMS.interval,
		view,
		compare_from: COMPARISON_WINDOW.from,
		compare_to: COMPARISON_WINDOW.to,
	} );

it.each( [ 'campaign', 'channel', 'source' ] )(
	'ranks more %s values than the leaderboard shows, one of them unassigned',
	async view => {
		const { data } = await request< AttributionSummaryResponse >( utmPath( view ) );
		const values = data.map( row => Number( row.current_period.value ) );

		expect( data.length ).toBeGreaterThan( 4 );
		expect( values ).toEqual( [ ...values ].sort( ( a, b ) => b - a ) );
		expect( data.slice( 0, 4 ).map( row => row.item ) ).toContain( '' );
	}
);

it( 'gives a campaign first seen in the primary window a zero previous figure', async () => {
	const { data } = await request< AttributionSummaryResponse >( utmPath( 'campaign' ) );
	const newCampaign = data.find( row => row.item === 'autumn-sale' );

	expect( newCampaign?.previous_period.value ).toBe( '0.00' );
	expect( typeof newCampaign?.current_period.value ).toBe( 'string' );
	data
		.filter( row => row !== newCampaign )
		.forEach( row =>
			expect( Number( row.previous_period.value ) ).toBeLessThan(
				Number( row.current_period.value )
			)
		);
} );

it( 'answers the by-product attribution endpoint flat, one window at a time', async () => {
	const primary = await request< AttributionByProductResponse >(
		reportPath( 'order-attribution-by-product/device/summary', {
			...PRIMARY_WINDOW,
			interval: STORY_PARAMS.interval,
			view: 'device',
		} )
	);
	const comparison = await request< AttributionByProductResponse >(
		reportPath( 'order-attribution-by-product/device/summary', {
			...COMPARISON_WINDOW,
			interval: STORY_PARAMS.interval,
			view: 'device',
		} )
	);

	expect( primary.data[ 0 ] ).not.toHaveProperty( 'current_period' );
	expect( typeof primary.data[ 0 ].value ).toBe( 'string' );
	expect( Array.isArray( primary.data[ 0 ].intervals ) ).toBe( true );
	expect( Number( comparison.data[ 0 ].value ) ).toBeLessThan( Number( primary.data[ 0 ].value ) );
} );

describe( 'visitors by location report', () => {
	const locationParams = ( reportWindow: ReportWindow ) => ( {
		...reportWindow,
		interval: STORY_PARAMS.interval,
		group_by: 'country' as const,
		limit: 15,
	} );

	it( 'ranks countries by visitors as strings and honours `limit`', async () => {
		const { data, summary } = await fetchReportVisitorsByLocation(
			locationParams( PRIMARY_WINDOW )
		);
		const visitors = data.map( row => Number( row.visitors ) );

		expect( data ).toHaveLength( 15 );
		expect( visitors ).toEqual( [ ...visitors ].sort( ( a, b ) => b - a ) );
		data.forEach( row => expect( typeof row.visitors ).toBe( 'string' ) );
		expect( Number( summary?.visitors ) ).toBeGreaterThan(
			visitors.reduce( ( total, value ) => total + value, 0 )
		);
	} );

	it( 'serves fewer visitors and no row for a new country in the comparison window', async () => {
		const primary = await fetchReportVisitorsByLocation( locationParams( PRIMARY_WINDOW ) );
		const comparison = await fetchReportVisitorsByLocation( locationParams( COMPARISON_WINDOW ) );
		const codes = ( report: typeof primary ) => report.data.map( row => row.country_code );

		expect( Number( comparison.summary?.visitors ) ).toBeLessThan(
			Number( primary.summary?.visitors )
		);
		expect( codes( primary ) ).toContain( 'JP' );
		expect( codes( comparison ) ).not.toContain( 'JP' );
	} );
} );

it( 'falls through for a path it does not own', async () => {
	await expect( request( '/wp/v2/settings' ) ).resolves.toBe( FELL_THROUGH );
	await expect( request( `${ REPORTS }/taxes` ) ).resolves.toBe( FELL_THROUGH );
} );

describe( 'setWooReportMockState', () => {
	afterEach( () => {
		setWooReportMockState( 'orders/by-date', null );
		setWooReportMockState( 'products', null );
		setWooReportMockState( WOO_REPORT_PATHS.coupons, null );
	} );

	it( 'leaves a report alone when the forced path is only a prefix of its own', async () => {
		setWooReportMockState( WOO_REPORT_PATHS.coupons, 'error' );

		const params = couponParams( PRIMARY_WINDOW );

		await expect( fetchReportCoupons( params ) ).rejects.toMatchObject( { status: 403 } );
		await expect( fetchReportCouponsByDate( params ) ).resolves.toHaveProperty( 'data' );
	} );

	it( 'rejects with a 403 permission envelope for `error`', async () => {
		setWooReportMockState( 'orders/by-date', 'error' );

		await expect( request( PRIMARY_ORDERS ) ).rejects.toMatchObject( {
			error: 'unauthorized',
			status: 403,
		} );
	} );

	it( 'rejects with the proxy no_connection shape for `error-retryable`', async () => {
		setWooReportMockState( 'orders/by-date', 'error-retryable' );

		await expect( request( PRIMARY_ORDERS ) ).rejects.toMatchObject( {
			code: 'no_connection',
			data: { status: 403 },
		} );
	} );

	it( 'rejects with the refusal the proxy answers for `needs-connection`', async () => {
		setWooReportMockState( 'orders/by-date', 'needs-connection' );

		await expect( request( PRIMARY_ORDERS ) ).rejects.toEqual( refusals.needs_connection );
	} );

	it( 'resolves with no rows for `empty`', async () => {
		setWooReportMockState( 'orders/by-date', 'empty' );

		const response = await request< OrdersResponse >( PRIMARY_ORDERS );

		expect( response.data ).toEqual( [] );
		expect( response.summary ).toBeDefined();
	} );

	it( 'resolves with an empty collection for a store endpoint', async () => {
		// A story forcing `products` catches `/wc/v3/products` too, which reads an array.
		setWooReportMockState( 'products', 'empty' );

		await expect( request( '/wc/v3/products?include=18' ) ).resolves.toEqual( [] );
	} );

	it( 'never settles for `loading`', async () => {
		setWooReportMockState( 'orders/by-date', 'loading' );

		const pending = Symbol( 'pending' );
		const nextTask = new Promise( resolve => setTimeout( () => resolve( pending ), 0 ) );

		await expect( Promise.race( [ request( PRIMARY_ORDERS ), nextTask ] ) ).resolves.toBe(
			pending
		);
	} );

	it( 'stops forcing once cleared with null', async () => {
		setWooReportMockState( 'orders/by-date', 'error' );
		await expect( request( PRIMARY_ORDERS ) ).rejects.toMatchObject( { status: 403 } );

		setWooReportMockState( 'orders/by-date', null );

		const response = await request< OrdersResponse >( PRIMARY_ORDERS );
		expect( response.data ).toHaveLength( daysInWindow( PRIMARY_WINDOW ) );
	} );
} );

describe( 'setWooReportMockPlan', () => {
	afterEach( () => {
		setWooReportMockPlan( null );
	} );

	it( 'refuses a limited report only for a window that starts before the plan', async () => {
		setWooReportMockPlan( 'free' );

		await expect( request( visitorsPath( COMPARISON_WINDOW ) ) ).rejects.toMatchObject( {
			code: 'jetpack_stats_requires_plan',
			data: {
				...refusals.jetpack_stats_requires_plan.data,
				earliest_date: PRIMARY_WINDOW.from.slice( 0, 10 ),
			},
		} );
		await expect( request( visitorsPath( PRIMARY_WINDOW ) ) ).resolves.toHaveProperty( 'data' );
		await expect( request( ordersPath( COMPARISON_WINDOW ) ) ).resolves.toHaveProperty( 'data' );
	} );
} );

const REFUSED = 'jetpack_stats_requires_plan';

const outcomeOf = ( path: string ) =>
	request( path ).then(
		() => 'served',
		( error: { code?: string } ) => error.code
	);

describe( 'withMockedSite', () => {
	let restore = () => {};

	afterEach( () => restore() );

	it.each( [
		[
			'follows the toolbar plan on a story viewed on its own',
			{ sitePlan: 'free' },
			'story',
			REFUSED,
		],
		[ 'sets no limit on a docs page', { sitePlan: 'free' }, 'docs', 'served' ],
		[ 'sets no limit for a value that names no plan', { sitePlan: 'toString' }, 'story', 'served' ],
		[
			'follows the toolbar connection on a story viewed on its own',
			{ siteConnection: 'disconnected' },
			'story',
			'no_connection',
		],
		[ 'keeps the connection on a docs page', { siteConnection: 'disconnected' }, 'docs', 'served' ],
	] )( '%s', async ( _name, globals, viewMode, outcome ) => {
		restore = withMockedSite( { globals, viewMode } );

		await expect( outcomeOf( visitorsPath( COMPARISON_WINDOW ) ) ).resolves.toBe( outcome );

		restore();

		await expect( outcomeOf( visitorsPath( COMPARISON_WINDOW ) ) ).resolves.toBe( 'served' );
	} );

	it.each( [
		[ 'a report', PRIMARY_ORDERS, refusals.no_connection ],
		[
			'a report that names its provider',
			`${ PRIMARY_ORDERS }&provider=auto`,
			refusals.needs_connection,
		],
	] )(
		'refuses %s as the proxy does on a site without a connection',
		async ( _name, path, refusal ) => {
			restore = withMockedSite( {
				globals: { siteConnection: 'disconnected', siteDataSource: 'wpcom' },
				viewMode: 'story',
			} );

			await expect( request( path ) ).rejects.toEqual( refusal );
		}
	);

	describe( 'the data source', () => {
		const channel = { emit: jest.fn() };
		const scope = globalThis as { __STORYBOOK_ADDONS_CHANNEL__?: typeof channel };
		const LOCAL_FIELDS = '&report_fields=orders_no,total_sales';
		const AUTO_ORDERS = `${ ordersPath( COMPARISON_WINDOW ) }&provider=auto`;
		const AUTO_VISITORS = `${ visitorsPath( COMPARISON_WINDOW ) }&provider=auto`;

		beforeEach( () => {
			scope.__STORYBOOK_ADDONS_CHANNEL__ = channel;
		} );

		afterEach( () => {
			delete scope.__STORYBOOK_ADDONS_CHANNEL__;
		} );

		it.each( [
			[ 'a paid, connected site', {}, AUTO_ORDERS + LOCAL_FIELDS, 'wpcom', null ],
			[ 'a free site', { sitePlan: 'free' }, AUTO_ORDERS + LOCAL_FIELDS, 'local', null ],
			[ 'a free site', { sitePlan: 'free' }, AUTO_VISITORS, 'wpcom', 'plan' ],
			[
				'a disconnected site',
				{ siteConnection: 'disconnected' },
				AUTO_ORDERS + LOCAL_FIELDS,
				'local',
				null,
			],
			[
				'a disconnected site',
				{ siteConnection: 'disconnected' },
				AUTO_VISITORS,
				'wpcom',
				'connection',
			],
			[
				'a field the store lacks',
				{ sitePlan: 'free' },
				`${ AUTO_ORDERS }${ LOCAL_FIELDS },total_items_refunded`,
				'wpcom',
				null,
			],
			[ 'a whole report', { sitePlan: 'free' }, AUTO_ORDERS, 'wpcom', null ],
			[
				'a param the store lacks',
				{ sitePlan: 'free' },
				`${ AUTO_ORDERS }${ LOCAL_FIELDS }&status=completed`,
				'wpcom',
				null,
			],
			[
				'a site set to local',
				{ siteDataSource: 'local' },
				AUTO_ORDERS + LOCAL_FIELDS,
				'local',
				null,
			],
			[ 'a site set to local', { siteDataSource: 'local' }, AUTO_VISITORS, null, 'source' ],
			[
				'the payment status, which only WordPress.com reports',
				{ siteDataSource: 'local' },
				addQueryArgs( `${ AUTO_ORDERS }&report_fields=paid_net_sales,unpaid_net_sales`, {
					filters: PAYMENT_STATUS_FILTERS,
				} ),
				null,
				'source',
			],
			[
				'a site set to local',
				{ siteDataSource: 'local' },
				addQueryArgs( `${ productsPath( COMPARISON_WINDOW ) }&provider=auto`, {
					report_fields: 'product_id,product_name,product_net_revenue',
					filters: [ PHYSICAL_PRODUCTS_FILTER ],
				} ),
				'local',
				null,
			],
			[
				'a request without a provider',
				{ siteDataSource: 'local' },
				ordersPath( COMPARISON_WINDOW ) + LOCAL_FIELDS,
				'wpcom',
				null,
			],
		] )( 'of %s with %j: %s', async ( _name, globals, path, provider, refusal ) => {
			restore = withMockedSite( { id: path, globals, viewMode: 'story' } );

			await request( path ).catch( () => {} );

			expect( channel.emit ).toHaveBeenLastCalledWith( expect.any( String ), [
				expect.objectContaining( { provider, refusal } ),
			] );
		} );

		it( 'lists two requests for one report and period apart', async () => {
			const local = AUTO_ORDERS + LOCAL_FIELDS;
			const remote = `${ AUTO_ORDERS }&report_fields=total_items_refunded`;
			restore = withMockedSite( {
				id: 'two-requests',
				globals: { sitePlan: 'free' },
				viewMode: 'story',
			} );

			await request( local );
			await request( remote );

			expect( channel.emit ).toHaveBeenLastCalledWith( expect.any( String ), [
				expect.objectContaining( { fields: 'orders_no, total_sales', provider: 'local' } ),
				expect.objectContaining( { fields: 'total_items_refunded', provider: 'wpcom' } ),
			] );
		} );

		it( 'lists the filter that tells two requests for one report and period apart', async () => {
			const interval = `interval=${ STORY_PARAMS.interval }`;
			restore = withMockedSite( { id: 'two-filters', globals: {}, viewMode: 'story' } );

			await request( addQueryArgs( AUTO_ORDERS, { filters: [ FULFILLED_ORDERS_FILTER ] } ) );
			await request( addQueryArgs( AUTO_ORDERS, { filters: [ UNFULFILLED_ORDERS_FILTER ] } ) );

			expect( channel.emit ).toHaveBeenLastCalledWith( expect.any( String ), [
				expect.objectContaining( { params: [ interval, 'fulfillment_status = fulfilled' ] } ),
				expect.objectContaining( {
					params: [ interval, 'fulfillment_status IN unfulfilled, no_fulfillments' ],
				} ),
			] );
		} );
	} );
} );

describe( 'withRealToday', () => {
	const windowFrom = ( day: string ): ReportWindow => ( {
		from: `${ day }T00:00:00.000+00:00`,
		to: '2026-12-10T23:59:59.999+00:00',
	} );

	afterEach( () => {
		jest.useRealTimers();
		setWooReportMockPlan( null );
	} );

	it( 'counts the days of the plan back from the real day', async () => {
		jest.useFakeTimers( { now: Date.parse( '2026-12-10T12:00:00Z' ) } );
		setWooReportMockPlan( 'free' );

		const restore = withRealToday();

		await expect( outcomeOf( visitorsPath( windowFrom( '2026-11-11' ) ) ) ).resolves.toBe(
			'served'
		);
		await expect( outcomeOf( visitorsPath( windowFrom( '2026-11-10' ) ) ) ).resolves.toBe(
			REFUSED
		);

		restore();

		await expect( outcomeOf( visitorsPath( windowFrom( '2026-11-10' ) ) ) ).resolves.toBe(
			'served'
		);
	} );
} );

describe( 'forceWooReportState', () => {
	afterEach( () => {
		jest.useRealTimers();
		setWooReportMockState( WOO_REPORT_PATHS.ordersByDate, null );
	} );

	it( 'fails the story only when no request matched the forced report', async () => {
		const matched = forceWooReportState( WOO_REPORT_PATHS.ordersByDate, 'error' );
		const clearMatched = matched.beforeEach();
		await request( PRIMARY_ORDERS ).catch( () => {} );

		await expect( matched.afterEach() ).resolves.toBeUndefined();
		clearMatched();

		jest.useFakeTimers();
		const unmatched = forceWooReportState( WOO_REPORT_PATHS.ordersByDate, 'error' );
		unmatched.beforeEach();

		await Promise.all( [
			expect( unmatched.afterEach() ).rejects.toThrow( /No request matched/ ),
			jest.advanceTimersByTimeAsync( 1000 ),
		] );
	} );
} );

describe( 'forceWooReportStates', () => {
	const FORCED = [ WOO_REPORT_PATHS.ordersByDate, WOO_REPORT_PATHS.sessionsByDate ];
	const PRIMARY_VISITORS = visitorsPath( PRIMARY_WINDOW );

	afterEach( () => {
		jest.useRealTimers();
		FORCED.forEach( forced => setWooReportMockState( forced, null ) );
	} );

	it( 'forces every listed report and releases them all on cleanup', async () => {
		const clear = forceWooReportStates( FORCED, 'empty' ).beforeEach();

		await expect( request( PRIMARY_ORDERS ) ).resolves.toMatchObject( { data: [] } );
		await expect( request( PRIMARY_VISITORS ) ).resolves.toMatchObject( { data: [] } );

		clear();

		const visitors = await request< VisitorsResponse >( PRIMARY_VISITORS );
		expect( visitors.data ).toHaveLength( daysInWindow( PRIMARY_WINDOW ) );
	} );

	it( 'fails the story naming only the forced report no request matched', async () => {
		const hooks = forceWooReportStates( FORCED, 'error' );
		hooks.beforeEach();
		await request( PRIMARY_ORDERS ).catch( () => {} );

		jest.useFakeTimers();

		await Promise.all( [
			expect( hooks.afterEach() ).rejects.toThrow(
				`No request matched the forced report path "${ WOO_REPORT_PATHS.sessionsByDate }",`
			),
			jest.advanceTimersByTimeAsync( 1000 ),
		] );
	} );
} );
