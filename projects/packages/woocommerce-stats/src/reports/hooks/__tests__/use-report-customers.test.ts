/**
 * External dependencies
 */
import { useReport } from '@automattic/jetpack-premium-analytics-sdk';
import apiFetch from '@wordpress/api-fetch';
/**
 * Internal dependencies
 */
import { useReportCustomers } from '../use-report-customers';

jest.mock( '@wordpress/api-fetch' );
jest.mock( '@automattic/jetpack-premium-analytics-sdk', () => ( { useReport: jest.fn() } ) );

const mockUseReport = useReport as jest.Mock;
const mockApiFetch = apiFetch as jest.MockedFunction< typeof apiFetch >;

const PERIOD = { from: '2026-10-01', to: '2026-10-31', interval: 'day' };
const PLAIN_KEY = [
	'reports',
	'customers',
	'new-returning',
	'2026-10-01',
	'2026-10-31',
	undefined,
	undefined,
];

afterEach( () => {
	jest.resetAllMocks();
} );

describe( 'useReportCustomers', () => {
	it.each( [
		[ 'no options', undefined, PLAIN_KEY, {} ],
		[
			'a source and fields',
			{ provider: 'auto' as const, reportFields: [ 'new_customer_sales' ] },
			[ ...PLAIN_KEY, { provider: 'auto', reportFields: [ 'new_customer_sales' ] } ],
			{ provider: 'auto', report_fields: 'new_customer_sales' },
		],
	] )( 'requests the report with %s', async ( _, options, key, sent ) => {
		mockApiFetch.mockResolvedValue( { summary: {}, data: [] } );

		useReportCustomers( PERIOD, options );

		const [ factory ] = mockUseReport.mock.calls[ 0 ];
		const query = factory( PERIOD, 'primary' );
		await query.queryFn();

		const { path } = mockApiFetch.mock.calls[ 0 ][ 0 ] as { path: string };
		expect( query.queryKey ).toStrictEqual( key );
		expect( Object.fromEntries( new URLSearchParams( path.split( '?' )[ 1 ] ) ) ).toEqual( {
			from: PERIOD.from,
			to: PERIOD.to,
			...sent,
		} );
	} );
} );
