/**
 * External dependencies
 */
import { useReport } from '@automattic/jetpack-premium-analytics-sdk';
/**
 * Internal dependencies
 */
import { reportOrdersQuery } from '../../queries/report-orders-query';
import { useReportOrders } from '../use-report-orders';

jest.mock( '@automattic/jetpack-premium-analytics-sdk', () => ( { useReport: jest.fn() } ) );
jest.mock( '../../queries/report-orders-query', () => ( {
	reportOrdersQuery: jest.fn( () => ( { queryKey: [ 'orders' ] } ) ),
} ) );

const mockUseReport = useReport as jest.Mock;
const mockOrdersQuery = reportOrdersQuery as jest.Mock;

const PERIOD = { from: '2026-06-01', to: '2026-06-07', interval: 'day' };

afterEach( () => {
	jest.clearAllMocks();
} );

describe( 'useReportOrders', () => {
	it( 'builds both periods with the request options, and leaves `enabled` to useReport', () => {
		useReportOrders( PERIOD, { enabled: false, provider: 'auto', reportFields: [ 'orders_no' ] } );

		const [ factory, , options ] = mockUseReport.mock.calls[ 0 ];
		factory( PERIOD, 'primary' );
		factory( { ...PERIOD, from: '2026-05-25' }, 'comparison' );

		expect( options ).toMatchObject( { enabled: false } );
		expect( mockOrdersQuery.mock.calls.map( ( [ , requestOptions ] ) => requestOptions ) ).toEqual(
			[
				{ provider: 'auto', reportFields: [ 'orders_no' ] },
				{ provider: 'auto', reportFields: [ 'orders_no' ] },
			]
		);
	} );
} );
