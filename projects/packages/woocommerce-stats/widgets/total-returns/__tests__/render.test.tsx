/**
 * External dependencies
 */
import { render } from '@testing-library/react';
/**
 * Internal dependencies
 */
import TotalReturnsRender from '../render';
import type { ReactNode } from 'react';

const mockColumns = jest.fn();
const mockUseReportOrders = jest.fn();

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
	ORDERS_CHART_REQUEST: jest.requireActual( '../../../src/reports/utils/orders-request' )
		.ORDERS_CHART_REQUEST,
	useReportOrders: ( ...args: unknown[] ) => mockUseReportOrders( ...args ),
} ) );

const UNSUPPORTED = 'This data isn’t available for your store.';
const CONNECT = 'Connect Jetpack to WordPress.com to see this data.';

const loaded = ( unsupportedFields: string[] ) => ( {
	primary: {
		data: { summary: { total_sales: 100, refunds: 5 }, data: [], meta: { unsupportedFields } },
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
	mockColumns.mockClear();
	mockUseReportOrders.mockReset();
} );

it.each( [
	[ 'a source that serves both fields', loaded( [ 'total_items' ] ), 2, undefined, false ],
	[ 'unsupported refunds', loaded( [ 'refunds' ] ), 0, UNSUPPORTED, false ],
	[ 'unsupported sales', loaded( [ 'total_sales' ] ), 0, UNSUPPORTED, false ],
	[ 'a refusal by the local source', failed( 'unsupported_fields' ), 0, UNSUPPORTED, false ],
	[ 'a missing connection', failed( 'needs_connection' ), 0, CONNECT, false ],
	[ 'another failure', failed( 'local_unavailable' ), 2, undefined, true ],
] )( 'shows %s', ( _, report, columnCount, description, isError ) => {
	mockUseReportOrders.mockReturnValue( report );

	render( <TotalReturnsRender attributes={ {} } /> );

	const props = mockColumns.mock.lastCall[ 0 ];
	expect( props.columns ).toHaveLength( columnCount );
	expect( props.empty?.description ).toBe( description );
	expect( props.status.isError ).toBe( isError );
} );
