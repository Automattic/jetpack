/**
 * Internal dependencies
 */
import { buildSalesByCouponColumns } from '../build-sales-by-coupon-columns';

const row = ( coupon_code: string, total_sales: number ) => ( { coupon_code, total_sales } );

describe( 'buildSalesByCouponColumns', () => {
	const items = [
		row( 'A', 300 ),
		row( 'B', 200 ),
		row( 'C', 100 ),
		row( 'D', 50 ),
		row( 'E', 75 ),
	];

	it( 'tops the ranking and takes Other from its own summary, not the sum of the rest', () => {
		// D and E add up to 125, but one order used both: Other's summary counts it once.
		expect(
			buildSalesByCouponColumns( items, [ row( 'A', 250 ), row( 'X', 999 ) ], 3, {
				value: 110,
				previousValue: 40,
			} )
		).toEqual( [
			{ label: 'A', value: 300, previousValue: 250 },
			{ label: 'B', value: 200, previousValue: 0 },
			{ label: 'C', value: 100, previousValue: 0 },
			{ label: 'Other', value: 110, previousValue: 40 },
		] );
	} );

	it( "leaves Other's comparison empty until it arrives", () => {
		expect( buildSalesByCouponColumns( items, [], 3, { value: 110 } )[ 3 ] ).toEqual( {
			label: 'Other',
			value: 110,
			previousValue: undefined,
		} );
	} );

	it( 'leaves Other out until its summary arrives, and carries no comparison while it is off', () => {
		expect( buildSalesByCouponColumns( [], undefined, 3 ) ).toEqual( [] );
		expect( buildSalesByCouponColumns( items, undefined, 3, undefined ) ).toEqual( [
			{ label: 'A', value: 300, previousValue: undefined },
			{ label: 'B', value: 200, previousValue: undefined },
			{ label: 'C', value: 100, previousValue: undefined },
		] );
	} );
} );
