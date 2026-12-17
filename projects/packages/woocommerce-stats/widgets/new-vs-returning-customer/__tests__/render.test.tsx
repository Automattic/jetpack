/**
 * External dependencies
 */
import { render } from '@testing-library/react';
/**
 * Internal dependencies
 */
import NewVsReturningCustomerRender from '../render';
import type { ReactNode } from 'react';

const mockDonut = jest.fn();
const mockUseReportCustomersByDate = jest.fn();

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
	useReportCustomersByDate: ( ...args: unknown[] ) => mockUseReportCustomersByDate( ...args ),
} ) );

const UNSUPPORTED = 'This data isn’t available for your store.';
const CONNECT = 'Connect Jetpack to WordPress.com to see this data.';

const loaded = ( unsupportedFields: string[] ) => ( {
	primary: {
		data: {
			summary: { new_customers: 3, returning_customers: 5 },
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
	mockUseReportCustomersByDate.mockReset();
} );

it.each( [
	[ 'a source that serves both counts', loaded( [ 'total_orders' ] ), [ 5, 3 ], undefined, false ],
	[ 'unsupported new customers', loaded( [ 'new_customers' ] ), [], UNSUPPORTED, false ],
	[
		'unsupported returning customers',
		loaded( [ 'returning_customers' ] ),
		[],
		UNSUPPORTED,
		false,
	],
	[ 'a refusal by the local source', failed( 'unsupported_fields' ), [], UNSUPPORTED, false ],
	[ 'a missing connection', failed( 'needs_connection' ), [], CONNECT, false ],
	[ 'another failure', failed( 'local_unavailable' ), [], undefined, true ],
] )( 'shows %s', ( _, report, values, description, isError ) => {
	mockUseReportCustomersByDate.mockReturnValue( report );

	render( <NewVsReturningCustomerRender attributes={ {} } /> );

	const props = mockDonut.mock.lastCall[ 0 ];
	expect( props.segments.map( ( { value }: { value: number } ) => value ) ).toEqual( values );
	expect( props.empty?.description ).toBe( description );
	expect( props.status.isError ).toBe( isError );
} );

it.each( [
	[ 'states the total of customers who are both new and returning', 3, 5, 6 ],
	[ 'leaves the total out for a period with only refunds, so it reads as empty', 0, 0, undefined ],
] )( '%s', ( _, newCustomers, returningCustomers, total ) => {
	const summary = {
		new_customers: newCustomers,
		returning_customers: returningCustomers,
		total_customers: 6,
	};
	mockUseReportCustomersByDate.mockReturnValue( {
		...loaded( [] ),
		primary: { data: { summary, data: [] } },
		comparison: { data: { summary: { ...summary, total_customers: 4 } } },
		hasComparison: true,
	} );

	render( <NewVsReturningCustomerRender attributes={ {} } /> );

	expect( mockDonut.mock.lastCall[ 0 ] ).toMatchObject( { total, previousTotal: 4 } );
} );

it( 'reads the counts from the source the site allows', () => {
	mockUseReportCustomersByDate.mockReturnValue( loaded( [] ) );

	render( <NewVsReturningCustomerRender attributes={ {} } /> );

	expect( mockUseReportCustomersByDate.mock.lastCall[ 1 ] ).toEqual( {
		provider: 'auto',
		reportFields: [ 'new_customers', 'returning_customers', 'total_customers' ],
	} );
} );
