/**
 * External dependencies
 */
import { useReport } from '@automattic/jetpack-premium-analytics-sdk';
import apiFetch from '@wordpress/api-fetch';
/**
 * Internal dependencies
 */
import { useReportProducts } from '../use-report-products';

jest.mock( '@wordpress/api-fetch' );
jest.mock( '@automattic/jetpack-premium-analytics-sdk', () => ( { useReport: jest.fn() } ) );

const mockUseReport = useReport as jest.Mock;
const mockApiFetch = apiFetch as jest.MockedFunction< typeof apiFetch >;

const PERIOD = { from: '2026-06-01', to: '2026-06-07', interval: 'day' };
const PLAIN_KEY = [
	'reports',
	'products',
	'2026-06-01',
	'2026-06-07',
	undefined,
	5,
	undefined,
	undefined,
	undefined,
];

afterEach( () => {
	jest.resetAllMocks();
} );

describe( 'useReportProducts', () => {
	it.each( [
		[ 'Top performing bookings, with no options', undefined, PLAIN_KEY, {} ],
		[
			'a widget that names its source and fields',
			{ enabled: false, provider: 'auto' as const, reportFields: [ 'product_name' ] },
			[ ...PLAIN_KEY, { provider: 'auto', reportFields: [ 'product_name' ] } ],
			{ provider: 'auto', report_fields: 'product_name' },
		],
	] )( 'requests the report for %s', async ( _, options, key, sent ) => {
		mockApiFetch.mockResolvedValue( { summary: {}, data: [] } );

		useReportProducts( PERIOD, 5, options );

		const [ factory, , reportOptions ] = mockUseReport.mock.calls[ 0 ];
		const query = factory( PERIOD, 'primary' );
		await query.queryFn();

		const { path } = mockApiFetch.mock.calls[ 0 ][ 0 ] as { path: string };
		expect( query.queryKey ).toStrictEqual( key );
		expect( Object.fromEntries( new URLSearchParams( path.split( '?' )[ 1 ] ) ) ).toEqual( {
			from: PERIOD.from,
			to: PERIOD.to,
			limit: '5',
			...sent,
		} );
		expect( reportOptions.enabled ).toBe( options?.enabled );
	} );
} );
