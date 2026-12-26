/**
 * Internal dependencies
 */
import { sanitizeReportProductsResponse } from '../products';

describe( 'sanitizeReportProductsResponse', () => {
	it( 'parses the figures of the summary and of each product', () => {
		const { summary, data } = sanitizeReportProductsResponse( {
			summary: { total_orders: '4', total_revenue: '120.50' },
			data: [
				{
					product_id: '20',
					product_name: 'Hoodie',
					product_net_revenue: '50.25',
					orders_count: '3',
				},
			],
		} );

		expect( summary ).toMatchObject( { total_orders: 4, total_revenue: 120.5 } );
		expect( data[ 0 ] ).toMatchObject( {
			product_id: 20,
			product_net_revenue: 50.25,
			orders_count: 3,
		} );
	} );

	it( 'leaves a field the source did not send absent, and keeps the source meta', () => {
		const meta = {
			provider: 'local',
			contract: 'products@1',
			unsupportedFields: [ 'total_revenue', 'orders_count' ],
		};
		const sanitized = sanitizeReportProductsResponse( {
			summary: {},
			data: [ { product_id: '20', product_name: 'Hoodie', product_net_revenue: '50' } ],
			meta,
		} );

		expect( sanitized.summary ).toEqual( {} );
		expect( sanitized.data[ 0 ] ).not.toHaveProperty( 'orders_count' );
		expect( sanitized.data[ 0 ] ).not.toHaveProperty( 'total_quantity' );
		expect( sanitized.meta ).toBe( meta );
	} );
} );
