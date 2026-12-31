/**
 * External dependencies
 */
import { render } from '@testing-library/react';
/**
 * Internal dependencies
 */
import TopPerformingProductsRender from '../render';
import type { ReactNode } from 'react';

const mockLeaderboard = jest.fn();
const mockUseReportProducts = jest.fn();

jest.mock( '@automattic/jetpack-premium-analytics-sdk', () => ( {
	Leaderboard: ( props: unknown ) => {
		mockLeaderboard( props );
		return <div />;
	},
	describeError: () => ( {} ),
	useWidgetRootContext: () => ( {
		reportParams: { from: '2026-11-01', to: '2026-11-30', interval: 'day' },
	} ),
	WidgetRoot: ( { children }: { children: ReactNode } ) => <>{ children }</>,
} ) );

jest.mock( '../../../src/reports', () => ( {
	PHYSICAL_PRODUCTS_FILTER: { key: 'product_type', value: [ 'simple' ], compare: 'IN' },
	useProductDetails: () => ( { primary: { data: undefined }, isFetching: false } ),
	useReportProducts: ( ...args: unknown[] ) => mockUseReportProducts( ...args ),
} ) );

const UNSUPPORTED = 'This data isn’t available for your store.';
const CONNECT = 'Connect Jetpack to WordPress.com to see this data.';

const loaded = ( unsupportedFields: string[] ) => ( {
	primary: {
		data: {
			summary: {},
			data: [ { product_id: 20, product_name: 'Hoodie', product_net_revenue: 50 } ],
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
	mockLeaderboard.mockClear();
	mockUseReportProducts.mockReset();
} );

it.each( [
	[
		'a source that serves the rows',
		loaded( [ 'total_revenue' ] ),
		[ 'Hoodie' ],
		undefined,
		false,
	],
	[ 'an unsupported product name', loaded( [ 'product_name' ] ), [], UNSUPPORTED, false ],
	[ 'a refusal by the local source', failed( 'unsupported_parameter' ), [], UNSUPPORTED, false ],
	[ 'a missing connection', failed( 'needs_connection' ), [], CONNECT, false ],
	[
		'a source refusal past the provider choice',
		{
			...failed( 'local_unavailable' ),
			error: {
				code: 'local_unavailable',
				message: 'WooCommerce cannot apply this date type to its products report on this site.',
				data: { status: 503, refusal: 'source' },
				status: 503,
			},
		},
		[],
		UNSUPPORTED,
		false,
	],
	[ 'another failure', failed( 'local_unavailable' ), [], undefined, true ],
] )( 'shows %s', ( _, report, labels, description, isError ) => {
	mockUseReportProducts.mockReturnValue( report );

	render( <TopPerformingProductsRender attributes={ {} } /> );

	const props = mockLeaderboard.mock.lastCall[ 0 ];
	expect( props.rows.map( ( { label }: { label: string } ) => label ) ).toEqual( labels );
	expect( props.empty?.description ).toBe( description );
	expect( props.status.isError ).toBe( isError );
} );

it( 'reads the rows it shows from the source the site allows', () => {
	mockUseReportProducts.mockReturnValue( loaded( [] ) );

	render( <TopPerformingProductsRender attributes={ {} } /> );

	expect( mockUseReportProducts.mock.lastCall[ 2 ] ).toEqual( {
		provider: 'auto',
		reportFields: [ 'product_id', 'product_name', 'product_net_revenue' ],
	} );
} );
