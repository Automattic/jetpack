/**
 * External dependencies
 */
import { useReport } from '@automattic/jetpack-premium-analytics-sdk';
import apiFetch from '@wordpress/api-fetch';
/**
 * Internal dependencies
 */
import { useReportCustomersByDate } from '../use-report-customers-by-date';

jest.mock( '@wordpress/api-fetch' );
jest.mock( '@automattic/jetpack-premium-analytics-sdk', () => ( {
	toBucketStamp: ( raw: string ) => raw,
	useReport: jest.fn(),
} ) );
jest.mock( '../../utils/report-timezone', () => ( { resolveReportTimeZone: () => 'UTC' } ) );

const mockUseReport = useReport as jest.Mock;
const mockApiFetch = apiFetch as jest.MockedFunction< typeof apiFetch >;

const PERIOD = { from: '2026-06-01', to: '2026-06-07', interval: 'day' };
const PLAIN_KEY = [
	'reports',
	'customers',
	'by-date',
	'2026-06-01',
	'2026-06-07',
	'day',
	undefined,
	'UTC',
];

afterEach( () => {
	jest.resetAllMocks();
} );

describe( 'useReportCustomersByDate', () => {
	it.each( [
		[ 'Store performance, with no options', undefined, PLAIN_KEY, {} ],
		[
			'a widget that names its source and fields',
			{ enabled: false, provider: 'auto' as const, reportFields: [ 'new_customers' ] },
			[ ...PLAIN_KEY, { provider: 'auto', reportFields: [ 'new_customers' ] } ],
			{ provider: 'auto', report_fields: 'new_customers' },
		],
	] )( 'requests the report for %s', async ( _, options, key, sent ) => {
		mockApiFetch.mockResolvedValue( { summary: {}, data: [] } );

		useReportCustomersByDate( PERIOD, options );

		const [ factory, , reportOptions ] = mockUseReport.mock.calls[ 0 ];
		const query = factory( PERIOD, 'primary' );
		await query.queryFn();

		const { path } = mockApiFetch.mock.calls[ 0 ][ 0 ] as { path: string };
		expect( query.queryKey ).toStrictEqual( key );
		expect( Object.fromEntries( new URLSearchParams( path.split( '?' )[ 1 ] ) ) ).toEqual( {
			...PERIOD,
			...sent,
		} );
		expect( reportOptions.enabled ).toBe( options?.enabled );
	} );
} );
