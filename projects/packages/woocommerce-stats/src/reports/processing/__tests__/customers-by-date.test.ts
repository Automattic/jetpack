/**
 * Internal dependencies
 */
import { sanitizeReportCustomersByDateResponse } from '../customers-by-date';

jest.mock( '@automattic/jetpack-premium-analytics-sdk', () => ( {
	toBucketStamp: ( raw: string ) => raw,
} ) );

const bounds = {
	date_start: '2026-09-17T00:00:00+00:00',
	date_end: '2026-09-17T23:59:59+00:00',
};

describe( 'sanitizeReportCustomersByDateResponse', () => {
	it( 'parses counts and amounts, and repeats the total as `customers`', () => {
		const { summary, data } = sanitizeReportCustomersByDateResponse(
			{
				summary: { ...bounds, total_customers: '7', total_net_sales: '12.50' },
				data: [
					{ ...bounds, time_interval: '2026-09-17', total_customers: '7', net_sales: '12.50' },
				],
			},
			'UTC'
		);

		expect( summary ).toMatchObject( { total_customers: 7, customers: 7, total_net_sales: 12.5 } );
		expect( data[ 0 ] ).toMatchObject( { total_customers: 7, customers: 7, net_sales: 12.5 } );
	} );

	it( 'leaves a field the source did not send absent, and keeps the source meta', () => {
		const counts = { ...bounds, new_customers: '3', returning_customers: '0' };
		const meta = {
			provider: 'local',
			contract: 'customers.by_date@1',
			unsupportedFields: [ 'total_orders' ],
		};
		const sanitized = sanitizeReportCustomersByDateResponse(
			{ summary: counts, data: [ { ...counts, time_interval: '2026-09-17' } ], meta },
			'UTC'
		);

		for ( const item of [ sanitized.summary, sanitized.data[ 0 ] ] ) {
			expect( item ).toMatchObject( { new_customers: 3, returning_customers: 0 } );
			expect( item ).not.toHaveProperty( 'customers' );
			expect( item ).not.toHaveProperty( 'total_customers' );
			expect( item ).not.toHaveProperty( 'total_orders' );
		}
		expect( sanitized.meta ).toBe( meta );
	} );
} );
