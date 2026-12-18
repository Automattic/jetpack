/**
 * External dependencies
 */
import { render } from '@testing-library/react';
/**
 * Internal dependencies
 */
import PaymentStatusRender from '../render';
import type { ReactNode } from 'react';

const mockDonut = jest.fn();
const mockUseReportOrders = jest.fn();

jest.mock( '@automattic/jetpack-premium-analytics-sdk', () => ( {
	Donut: ( props: unknown ) => {
		mockDonut( props );
		return <div />;
	},
	describeError: () => ( {} ),
	useWidgetRootContext: () => ( {
		reportParams: { from: '2026-11-01', to: '2026-11-30', interval: 'day' },
	} ),
	WidgetRoot: ( { children }: { children: ReactNode } ) => <>{ children }</>,
} ) );

jest.mock( '../../../src/reports', () => ( {
	PAYMENT_STATUS_FILTERS: jest.requireActual( '../../../src/reports/utils/order-filters' )
		.PAYMENT_STATUS_FILTERS,
	useReportOrders: ( ...args: unknown[] ) => mockUseReportOrders( ...args ),
} ) );

const UNSUPPORTED = 'This data isn’t available for your store.';
const CONNECT = 'Connect Jetpack to WordPress.com to see this data.';

const loaded = ( unsupportedFields: string[] ) => ( {
	primary: {
		data: {
			summary: { paid_net_sales: 120, unpaid_net_sales: 15 },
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
const failed = ( code: string ) => ( {
	...loaded( [] ),
	primary: { data: undefined },
	hasData: false,
	isError: true,
	error: { code, status: 422 },
} );

beforeEach( () => {
	mockDonut.mockClear();
	mockUseReportOrders.mockReset();
} );

it.each( [
	[
		'a source that serves both fields',
		loaded( [ 'cogs_amount' ] ),
		[ 120, 15 ],
		undefined,
		false,
	],
	[ 'unsupported paid sales', loaded( [ 'paid_net_sales' ] ), [], UNSUPPORTED, false ],
	[ 'unsupported unpaid sales', loaded( [ 'unpaid_net_sales' ] ), [], UNSUPPORTED, false ],
	[
		'a filter the local source refuses',
		failed( 'unsupported_parameter' ),
		[],
		UNSUPPORTED,
		false,
	],
	[ 'a missing connection', failed( 'needs_connection' ), [], CONNECT, false ],
	[ 'another failure', failed( 'local_unavailable' ), [], undefined, true ],
] )( 'shows %s', ( _, report, values, description, isError ) => {
	mockUseReportOrders.mockReturnValue( report );

	render( <PaymentStatusRender attributes={ {} } /> );

	const props = mockDonut.mock.lastCall[ 0 ];
	expect( props.segments.map( ( { value }: { value: number } ) => value ) ).toEqual( values );
	expect( props.empty?.description ).toBe( description );
	expect( props.status.isError ).toBe( isError );
} );

it( 'reads both fields by status, from the source the site allows', () => {
	mockUseReportOrders.mockReturnValue( loaded( [] ) );

	render( <PaymentStatusRender attributes={ {} } /> );

	const [ params, options ] = mockUseReportOrders.mock.lastCall;
	// The local source splits these statuses into paid and unpaid, so a missing one drops its orders.
	expect( params ).toMatchObject( {
		date_type: 'created',
		filters: [
			{
				key: 'status',
				value: [ 'wc-pending', 'wc-processing', 'wc-on-hold', 'wc-completed', 'wc-refunded' ],
				compare: 'IN',
			},
		],
	} );
	expect( options ).toEqual( {
		provider: 'auto',
		reportFields: [ 'paid_net_sales', 'unpaid_net_sales' ],
	} );
} );
