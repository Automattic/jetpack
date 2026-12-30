/**
 * External dependencies
 */
import { useReport } from '@automattic/jetpack-premium-analytics-sdk';
import { renderHook } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import { removeFilter } from '@wordpress/hooks';
/**
 * Internal dependencies
 */
import refusals from '../../../../tests/fixtures/report-refusals.json';
import { getStorePerformanceMetrics } from '../../../../widgets/store-performance/metrics';
import {
	bookingsMetric,
	FILTER_NAMESPACE,
	registerBookingsMetric,
	STORE_PERFORMANCE_METRICS_FILTER,
	type StorePerformanceMetric,
} from '../bookings-metric';
import { bookingsReportQuery } from '../use-bookings-report';

jest.mock( '@automattic/jetpack-premium-analytics-sdk', () => ( {
	useReport: jest.fn(),
	toBucketStamp: ( raw: string ) => `stamp:${ raw }`,
} ) );
jest.mock( '@wordpress/api-fetch', () => jest.fn() );
jest.mock( '@wordpress/date', () => ( {
	getSettings: () => ( { timezone: { string: 'Europe/Madrid', offset: 1 } } ),
} ) );

const mockUseReport = useReport as jest.Mock;
const mockApiFetch = apiFetch as unknown as jest.Mock;
const PERIOD = { from: '2026-06-01', to: '2026-06-07', interval: 'day' };

const ids = ( metrics: StorePerformanceMetric[] ) => metrics.map( item => item.id );

afterEach( () => {
	jest.clearAllMocks();
	removeFilter( STORE_PERFORMANCE_METRICS_FILTER, FILTER_NAMESPACE );
} );

describe( 'registerBookingsMetric', () => {
	it( 'offers Bookings to Store performance after Orders', () => {
		registerBookingsMetric();

		expect( ids( getStorePerformanceMetrics() ) ).toEqual( [
			'net-sales',
			'orders',
			'bookings',
			'visitors',
			'conversion-rate',
			'customers',
			'items-sold',
		] );
	} );
} );

describe( 'bookingsMetric', () => {
	it( 'runs the bookings report under the dashboard params', () => {
		mockUseReport.mockReturnValue( { isError: false, error: null } );

		renderHook( () => bookingsMetric().useReport( PERIOD ) );

		expect( mockUseReport ).toHaveBeenCalledWith( bookingsReportQuery, PERIOD, expect.anything() );
	} );

	it.each( [
		[
			'no_connection',
			{
				icon: 'jpa/lock',
				badge: 'Connect',
				description: 'Connect Jetpack to WordPress.com to see this data.',
			},
		],
		[
			'jetpack_stats_requires_plan',
			{
				icon: 'jpa/lock',
				badge: 'Upgrade',
				description: "Your plan doesn't include this data. Upgrade to access it.",
			},
		],
		[ 'unsupported_provider', { description: 'This data isn’t available for your store.' } ],
	] as const )( 'words a %s refusal, as one object while it stands', ( code, message ) => {
		mockUseReport.mockImplementation( () => ( { isError: true, error: refusals[ code ] } ) );

		const { result, rerender } = renderHook( () => bookingsMetric().useReport( PERIOD ) );
		const first = result.current.message;
		rerender();

		expect( first ).toEqual( message );
		expect( result.current.message ).toBe( first );
	} );

	it.each( [
		[ 'a server failure', { code: 'invalid_json', status: 502 } ],
		[ 'an error with no data', { code: 'rest_forbidden', data: null } ],
		[ 'an offline request', new TypeError( 'Failed to fetch' ) ],
	] )( 'leaves %s without a message', ( _case, error ) => {
		mockUseReport.mockReturnValue( { isError: true, error } );

		const { result } = renderHook( () => bookingsMetric().useReport( PERIOD ) );

		expect( result.current.message ).toBeUndefined();
	} );
} );

describe( 'bookingsReportQuery', () => {
	it( 'asks the proxy for the orders of the booking products, in the site zone', async () => {
		mockApiFetch.mockResolvedValue( {
			summary: {
				date_start: '2026-06-01 00:00:00',
				date_end: '2026-06-07 23:59:59',
				orders_no: '7',
			},
			data: [
				{ date_start: '2026-06-01 00:00:00', date_end: '2026-06-01 23:59:59', orders_no: 'n/a' },
			],
		} );
		const query = bookingsReportQuery( PERIOD );

		expect( query.queryKey ).toEqual( [
			'store-performance-bookings',
			'2026-06-01',
			'2026-06-07',
			'day',
			undefined,
			'Europe/Madrid',
		] );
		expect( query.enabled ).toBe( true );
		expect( bookingsReportQuery( { ...PERIOD, from: '' } ).enabled ).toBe( false );

		const report = await query.queryFn?.();
		const path = mockApiFetch.mock.calls[ 0 ][ 0 ].path;
		expect( path ).toContain(
			'/woocommerce-stats/proxy/v2/analytics/reports/orders-by-product-type/by-date?'
		);
		expect( decodeURIComponent( path ) ).toContain( 'filters[0][key]=product_type' );
		expect( decodeURIComponent( path ) ).toContain( 'filters[0][value][0]=booking' );
		expect( report ).toEqual( {
			summary: {
				date_start: 'stamp:2026-06-01 00:00:00',
				date_end: 'stamp:2026-06-07 23:59:59',
				orders_no: 7,
			},
			data: [
				{
					date_start: 'stamp:2026-06-01 00:00:00',
					date_end: 'stamp:2026-06-01 23:59:59',
					orders_no: 0,
				},
			],
		} );
	} );
} );

describe( 'bookingsReportQuery fetch', () => {
	// A fetch `Response`, as far as the report reads one.
	const response = ( status: number, json: () => Promise< unknown > ) => ( { status, json } );
	const fetchReport = () => bookingsReportQuery( PERIOD ).queryFn?.();

	it( 'asks apiFetch for the raw response', async () => {
		mockApiFetch.mockResolvedValue( { summary: {}, data: [] } );

		await fetchReport();

		expect( mockApiFetch.mock.calls[ 0 ][ 0 ].parse ).toBe( false );
	} );

	it.each( [
		[
			'an error WordPress.com passed through',
			response( 403, async () => ( { error: 'unauthorized', message: 'No access.' } ) ),
			{ error: 'unauthorized', message: 'No access.', status: 403 },
		],
		[
			'an error whose body is not JSON',
			response( 502, async () => {
				throw new SyntaxError( 'Unexpected token <' );
			} ),
			{ code: 'invalid_json', status: 502 },
		],
	] )( 'keeps the status of %s', async ( _case, rejected, thrown ) => {
		mockApiFetch.mockRejectedValue( rejected );

		await expect( fetchReport() ).rejects.toMatchObject( thrown );
	} );

	it( 'lets apiFetch refresh a stale nonce and replay the request', async () => {
		mockApiFetch
			.mockRejectedValueOnce(
				response( 403, async () => ( { code: 'rest_cookie_invalid_nonce', message: 'Expired.' } ) )
			)
			.mockResolvedValueOnce( { summary: {}, data: [] } );

		await expect( fetchReport() ).resolves.toEqual( { summary: expect.anything(), data: [] } );
		expect( mockApiFetch.mock.calls[ 1 ][ 0 ] ).not.toHaveProperty( 'parse' );
	} );

	it( 'rethrows an error that carries no response', async () => {
		const offline = new TypeError( 'Failed to fetch' );
		mockApiFetch.mockRejectedValue( offline );

		await expect( fetchReport() ).rejects.toBe( offline );
	} );
} );
