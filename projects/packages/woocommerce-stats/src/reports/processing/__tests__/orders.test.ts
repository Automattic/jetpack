/**
 * Internal dependencies
 */
import { sanitizeReportOrdersResponse } from '../orders';

jest.mock( '@automattic/jetpack-premium-analytics-sdk', () => ( {
	toBucketStamp: ( raw: string ) => raw,
} ) );

const row = ( orders_no: string | null, average: string | null ) =>
	( {
		date_start: '2026-09-17T00:00:00+00:00',
		date_end: '2026-09-17T23:59:59+00:00',
		orders_no,
		average_order_value: average,
		avg_items: average,
	} ) as never;

describe( 'sanitizeReportOrdersResponse', () => {
	it.each( [
		[ 'reads 0 for a period with no orders', '0', '0', null ],
		[ 'reads null for a period with no orders', '0', null, null ],
		[ 'has a null order count', null, '0', null ],
		[ 'has orders', '2', '270.5', 270.5 ],
	] )( 'averages a summary and a bucket whose API %s', ( _, ordersNo, average, expected ) => {
		const { summary, data } = sanitizeReportOrdersResponse(
			{ summary: row( ordersNo, average ), data: [ row( ordersNo, average ) ] },
			'UTC'
		);

		expect(
			[ summary, data[ 0 ] ].flatMap( item => [ item.average_order_value, item.avg_items ] )
		).toEqual( [ expected, expected, expected, expected ] );
	} );

	it( 'leaves a field the source did not send absent, and keeps the source meta', () => {
		const meta = {
			provider: 'local',
			contract: 'orders.by_date@1',
			unsupportedFields: [ 'refunds' ],
		};
		const sanitized = sanitizeReportOrdersResponse(
			{ summary: row( '2', null ), data: [ row( '2', null ) ], meta } as never,
			'UTC'
		);

		for ( const item of [ sanitized.summary, sanitized.data[ 0 ] ] ) {
			expect( item ).toMatchObject( { orders_no: 2 } );
			expect( item ).not.toHaveProperty( 'refunds' );
			expect( item ).not.toHaveProperty( 'orders_value_gross' );
		}
		expect( sanitized.meta ).toBe( meta );
	} );

	it( 'keeps the cents of the coupon amount', () => {
		const { summary } = sanitizeReportOrdersResponse(
			{ summary: { ...( row( '1', '10' ) as object ), coupons: '12.50' }, data: [] } as never,
			'UTC'
		);

		expect( summary.coupons ).toBe( 12.5 );
	} );
} );
