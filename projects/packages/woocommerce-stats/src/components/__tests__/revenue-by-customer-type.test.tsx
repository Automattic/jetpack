/**
 * External dependencies
 */
import { render } from '@testing-library/react';
/**
 * Internal dependencies
 */
import { RevenueByCustomerType } from '../revenue-by-customer-type';

const mockColumns = jest.fn();
const mockUseReportCustomers = jest.fn();

jest.mock( '@automattic/jetpack-premium-analytics-sdk', () => ( {
	Columns: ( props: unknown ) => {
		mockColumns( props );
		return null;
	},
	describeError: () => ( {} ),
	useWidgetRootContext: () => ( {
		reportParams: { from: '2026-10-01', to: '2026-10-31', interval: 'day' },
	} ),
} ) );

jest.mock( '../../reports', () => ( {
	useReportCustomers: ( ...args: unknown[] ) => mockUseReportCustomers( ...args ),
} ) );

const UNSUPPORTED = 'This data isn’t available for your store.';
const CONNECT = 'Connect Jetpack to WordPress.com to see this data.';
const BOOKINGS = { key: 'product_type', value: [ 'booking' ], compare: 'IN' as const };

const loaded = ( unsupportedFields: string[] ) => ( {
	primary: {
		data: {
			summary: { new_customer_sales: 120, returning_customer_sales: 300 },
			data: [],
			meta: { unsupportedFields },
		},
	},
	comparison: { data: undefined },
	hasComparison: false,
	isLoading: false,
	isFetching: false,
	hasData: true,
	isError: false,
	error: null,
	refetch: jest.fn(),
} );
const failed = ( code: string, status = 422 ) => ( {
	...loaded( [] ),
	primary: { data: undefined },
	hasData: false,
	isError: true,
	error: { code, status },
} );

beforeEach( () => {
	mockColumns.mockClear();
	mockUseReportCustomers.mockReset();
} );

it.each( [
	[
		'a source that serves both sales',
		loaded( [ 'new_customer_refunds' ] ),
		[ 300, 120 ],
		undefined,
		false,
	],
	[
		'unsupported new customer sales',
		loaded( [ 'new_customer_sales' ] ),
		[ 0, 0 ],
		UNSUPPORTED,
		false,
	],
	[
		'a refusal by the local source',
		failed( 'unsupported_parameter' ),
		[ 0, 0 ],
		UNSUPPORTED,
		false,
	],
	[ 'a missing connection', failed( 'needs_connection' ), [ 0, 0 ], CONNECT, false ],
	[ 'another failure', failed( 'contract_violation', 502 ), [ 0, 0 ], undefined, true ],
] )( 'shows %s', ( _, report, values, description, isError ) => {
	mockUseReportCustomers.mockReturnValue( report );

	render( <RevenueByCustomerType /> );

	const props = mockColumns.mock.lastCall[ 0 ];
	expect( props.columns.map( ( { value }: { value: number } ) => value ) ).toEqual( values );
	expect( props.empty?.description ).toBe( description );
	expect( props.status.isError ).toBe( isError );
} );

it.each( [
	[ 'the store', undefined ],
	[ 'bookings', [ BOOKINGS ] ],
] )( 'reads both sales of %s from the source the site allows', ( _, filters ) => {
	mockUseReportCustomers.mockReturnValue( loaded( [] ) );

	render( <RevenueByCustomerType filters={ filters } /> );

	const [ params, request ] = mockUseReportCustomers.mock.lastCall;
	expect( params.filters ).toBe( filters );
	expect( request ).toEqual( {
		provider: 'auto',
		reportFields: [ 'new_customer_sales', 'returning_customer_sales' ],
	} );
} );
