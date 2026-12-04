/**
 * External dependencies
 */
import apiFetch from '@wordpress/api-fetch';
/**
 * Internal dependencies
 */
import { productDetailsQuery } from '../product-details-query';
import { reportOrderAttributionSummaryQuery } from '../report-order-attribution-summary-query';
import { reportOrdersQuery } from '../report-orders-query';
import { reportVisitorsQuery } from '../report-visitors-query';

jest.mock( '@wordpress/api-fetch' );
jest.mock( '@automattic/jetpack-premium-analytics-sdk', () => ( {
	toBucketStamp: ( raw: string, zone: string ) => `${ raw } in ${ zone }`,
} ) );
jest.mock( '../../utils/report-timezone', () => ( {
	resolveReportTimeZone: () => 'Asia/Taipei',
} ) );

const mockApiFetch = apiFetch as jest.MockedFunction< typeof apiFetch >;

const PERIOD = { from: '2026-06-01', to: '2026-06-07', interval: 'day' };

afterEach( () => {
	jest.resetAllMocks();
} );

describe( 'reportVisitorsQuery', () => {
	// A report is normalized under a zone, so the same zone has to key its cache entry.
	it( 'keys the query by the site zone and normalizes the response under it', async () => {
		mockApiFetch.mockResolvedValue( {
			data: [
				{
					time_interval: '2026-06-15',
					date_start: '2026-06-15T00:00:00+08:00',
					date_end: '2026-06-15T23:59:59+08:00',
					active_sessions: '3',
					visitors: '2',
				},
			],
			summary: { date_start: '', date_end: '', active_sessions: '3', visitors: '2' },
		} );

		const query = reportVisitorsQuery( PERIOD );
		const queryFn = query.queryFn as () => Promise< unknown >;

		expect( query.queryKey ).toContain( 'Asia/Taipei' );
		await expect( queryFn() ).resolves.toMatchObject( {
			data: [ { date_start: '2026-06-15T00:00:00+08:00 in Asia/Taipei' } ],
		} );
	} );
} );

describe( 'reportOrderAttributionSummaryQuery', () => {
	it( 'reads both periods from the by-product endpoint when product filters are present', async () => {
		mockApiFetch.mockResolvedValue( { view: 'device', order_by: 'net_sales', data: [] } );

		const query = reportOrderAttributionSummaryQuery( {
			...PERIOD,
			compare_from: '2026-05-25',
			compare_to: '2026-05-31',
			view: 'device',
			filters: [ { key: 'product_type', value: [ 'booking' ], compare: 'IN' } ],
		} );
		const queryFn = query.queryFn as () => Promise< unknown >;

		await queryFn();

		const paths = mockApiFetch.mock.calls.map(
			( [ options ] ) => ( options as { path: string } ).path
		);

		expect( paths ).toHaveLength( 2 );
		expect( paths[ 0 ] ).toContain( '/order-attribution-by-product/device/summary' );
		expect( paths[ 1 ] ).toContain( '/order-attribution-by-product/device/summary' );
	} );
} );

describe( 'productDetailsQuery', () => {
	it( 'keys the query by the products listed, in id order, and stays idle without any', async () => {
		mockApiFetch.mockResolvedValue( [
			{
				id: 7,
				permalink: 'https://shop.test/hat/',
				images: [ { src: 'hat.jpg', alt: '' } ],
			},
		] );

		expect( productDetailsQuery( [] ) ).toMatchObject( { enabled: false } );

		const query = productDetailsQuery( [ 9, 7 ] );
		const queryFn = query.queryFn as () => Promise< unknown >;

		expect( query.queryKey ).toEqual( [ 'products', 'details', [ 7, 9 ] ] );
		await expect( queryFn() ).resolves.toEqual( {
			7: { image: { url: 'hat.jpg', alt: '' }, permalink: 'https://shop.test/hat/' },
		} );
		expect( ( mockApiFetch.mock.calls[ 0 ][ 0 ] as { path: string } ).path ).toContain(
			'include=7%2C9'
		);
	} );

	it( 'fails instead of caching a failed products request as no products', async () => {
		mockApiFetch.mockRejectedValue( new Error( 'rest_forbidden' ) );

		const queryFn = productDetailsQuery( [ 7 ] ).queryFn as () => Promise< unknown >;

		await expect( queryFn() ).rejects.toThrow( 'rest_forbidden' );
	} );
} );

describe( 'reportOrdersQuery', () => {
	const BOOKINGS = [ { key: 'product_type', value: [ 'booking' ], compare: 'IN' as const } ];
	const PLAIN_KEY = [
		'reports',
		'orders',
		'2026-06-01',
		'2026-06-07',
		'day',
		undefined,
		[],
		'Asia/Taipei',
	];

	it.each( [
		[ 'no options', PERIOD, undefined, PLAIN_KEY ],
		[ 'an empty field list', PERIOD, { reportFields: [] }, PLAIN_KEY ],
		[
			'product filters',
			{ ...PERIOD, filters: BOOKINGS },
			undefined,
			[
				'reports',
				'orders',
				'2026-06-01',
				'2026-06-07',
				'day',
				undefined,
				BOOKINGS,
				'Asia/Taipei',
			],
		],
		[ 'a provider', PERIOD, { provider: 'wpcom' }, [ ...PLAIN_KEY, { provider: 'wpcom' } ] ],
		[
			'fields in any order',
			PERIOD,
			{ reportFields: [ 'total_sales', 'orders_no' ] },
			[ ...PLAIN_KEY, { reportFields: [ 'orders_no', 'total_sales' ] } ],
		],
		[
			'both',
			PERIOD,
			{ provider: 'auto', reportFields: [ 'orders_no' ] },
			[ ...PLAIN_KEY, { provider: 'auto', reportFields: [ 'orders_no' ] } ],
		],
	] )( 'keys a request with %s', ( _, params, options, key ) => {
		expect( reportOrdersQuery( params, options ).queryKey ).toStrictEqual( key );
	} );

	it( 'requests the report with its options', async () => {
		mockApiFetch.mockResolvedValue( { data: [], summary: {} } );

		const query = reportOrdersQuery( PERIOD, { provider: 'auto', reportFields: [ 'orders_no' ] } );
		await ( query.queryFn as () => Promise< unknown > )();

		const { path } = mockApiFetch.mock.calls[ 0 ][ 0 ] as { path: string };
		expect( decodeURIComponent( path ) ).toContain( 'provider=auto&report_fields=orders_no' );
	} );
} );
