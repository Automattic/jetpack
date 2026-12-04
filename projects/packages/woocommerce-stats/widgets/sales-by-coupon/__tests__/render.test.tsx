/**
 * External dependencies
 */
import { render } from '@testing-library/react';
/**
 * Internal dependencies
 */
import SalesByCouponRender from '../render';
import type { ReactNode } from 'react';

const mockColumns = jest.fn();
const mockUseReportCoupons = jest.fn();

jest.mock( '@automattic/jetpack-premium-analytics-sdk', () => ( {
	Columns: ( props: unknown ) => {
		mockColumns( props );
		return <div />;
	},
	describeError: () => ( {} ),
	useWidgetRootContext: () => ( {
		reportParams: { from: '2026-11-01', to: '2026-11-30', interval: 'day' },
	} ),
	WidgetRoot: ( { children }: { children: ReactNode } ) => <>{ children }</>,
} ) );

jest.mock( '../../../src/reports', () => ( {
	useReportCoupons: ( ...args: unknown[] ) => mockUseReportCoupons( ...args ),
} ) );

const report = ( data: unknown, extra: Record< string, unknown > = {} ) => ( {
	primary: { data },
	comparison: { data: undefined },
	hasComparison: false,
	isLoading: false,
	isFetching: false,
	hasData: true,
	isError: false,
	error: null,
	refetch: jest.fn(),
	...extra,
} );

const coupons = ( codes: string[] ) => ( {
	summary: { total_sales: 999 },
	data: codes.map( ( coupon_code, i ) => ( { coupon_code, total_sales: 100 - i } ) ),
} );

beforeEach( () => {
	mockColumns.mockClear();
	mockUseReportCoupons.mockReset();
} );

describe( 'SalesByCouponRender', () => {
	it( 'takes Other from a summary of every coupon outside the top three', () => {
		mockUseReportCoupons.mockImplementation( ( params, options ) =>
			options
				? report( { summary: { total_sales: 42 }, data: [] } )
				: report( coupons( [ 'A', 'B', 'C', 'D', 'E' ] ) )
		);

		render( <SalesByCouponRender attributes={ {} } /> );

		expect( mockUseReportCoupons ).toHaveBeenLastCalledWith(
			expect.objectContaining( {
				filters: [ { key: 'coupon_code', value: [ 'A', 'B', 'C' ], compare: 'NOT IN' } ],
			} ),
			{ enabled: true }
		);
		expect( mockColumns.mock.lastCall[ 0 ].columns.at( -1 ) ).toMatchObject( {
			label: 'Other',
			value: 42,
		} );
	} );

	it( 'skips the Other request with three coupons or fewer, and waits for it otherwise', () => {
		mockUseReportCoupons.mockImplementation( ( params, options ) =>
			options ? report( undefined ) : report( coupons( [ 'A', 'B', 'C' ] ) )
		);
		render( <SalesByCouponRender attributes={ {} } /> );
		expect( mockUseReportCoupons ).toHaveBeenLastCalledWith( expect.anything(), {
			enabled: false,
		} );
		expect( mockColumns.mock.lastCall[ 0 ].status.isLoading ).toBe( false );

		mockUseReportCoupons.mockImplementation( ( params, options ) =>
			options
				? report( undefined, { isLoading: true } )
				: report( coupons( [ 'A', 'B', 'C', 'D' ] ) )
		);
		render( <SalesByCouponRender attributes={ {} } /> );
		expect( mockColumns.mock.lastCall[ 0 ].status.isLoading ).toBe( true );
	} );
} );
