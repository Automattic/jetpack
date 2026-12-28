/**
 * External dependencies
 */
import { useStatsEdgeBotRequests } from '@jetpack-premium-analytics/data';
import { DIMMED_SERIES_OPACITY } from '@jetpack-premium-analytics/externals';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
/**
 * Internal dependencies
 */
import { renderWithActionsHost } from '../../../tests/js/widget-host-test-utils';
import RequestsBySource from '../render';
import type { RequestsBySourcePeriod } from '../widget';
import type { ReportParams } from '@jetpack-premium-analytics/data';

jest.mock( '@wordpress/route', () => jest.requireActual( '../../test-utils' ).mockWordPressRoute );

const mockAreaCharts: { emphasizedSeries?: string | null }[] = [];

// What the widget hands the chart is read from the real chart's props.
jest.mock( '@jetpack-premium-analytics/externals', () => {
	const actual = jest.requireActual( '@jetpack-premium-analytics/externals' );
	const { createElement } = jest.requireActual( 'react' );
	const AreaChart = ( props: Record< string, unknown > ) => {
		mockAreaCharts.push( props as { emphasizedSeries?: string | null } );
		return createElement( actual.AreaChart, props );
	};
	return { ...actual, AreaChart };
} );

jest.mock( '@jetpack-premium-analytics/data', () => ( {
	...jest.requireActual( '@jetpack-premium-analytics/data' ),
	useStatsEdgeBotRequests: jest.fn(),
} ) );

const mockUseStatsEdgeBotRequests = jest.mocked( useStatsEdgeBotRequests );

function report( day: string, summary: Record< string, number > ) {
	return {
		summary,
		data: [ { date_start: `${ day }T00:00:00`, date_end: `${ day }T23:59:59`, ...summary } ],
	};
}

function requestsResult(
	summary: Record< string, number >,
	comparisonSummary?: Record< string, number >
) {
	return {
		primary: { data: report( '2026-11-01', summary ) },
		comparison: { data: comparisonSummary && report( '2026-10-31', comparisonSummary ) },
		timezone: 'UTC',
		isLoading: false,
		isFetching: false,
		isError: false,
		refetch: jest.fn(),
	} as unknown as ReturnType< typeof useStatsEdgeBotRequests >;
}

function renderWidget(
	reportParams: Partial< ReportParams >,
	chartInterval?: RequestsBySourcePeriod
) {
	return renderWithActionsHost(
		<RequestsBySource
			attributes={ { reportParams: reportParams as ReportParams, chartInterval } }
		/>
	);
}

describe( 'RequestsBySource', () => {
	beforeEach( () => {
		mockUseStatsEdgeBotRequests.mockReset();
		mockAreaCharts.length = 0;
	} );

	afterEach( () => {
		jest.restoreAllMocks();
	} );

	it( 'shows each source with its total and its share of every request', () => {
		mockUseStatsEdgeBotRequests.mockReturnValue(
			requestsResult( { human: 600, ai: 250, other: 100, blocked: 50 } )
		);

		renderWidget( { from: '2026-11-01', to: '2026-11-07', interval: 'day' } );

		const totals = screen.getAllByRole( 'listitem' ).map( item => item.textContent );
		expect( totals ).toEqual( [
			'Human60060% of requests',
			'AI bots25025% of requests',
			'Other bots10010% of requests',
			'Blocked505% of requests',
		] );
	} );

	it( 'shows the change on each source total against the comparison period', () => {
		mockUseStatsEdgeBotRequests.mockReturnValue(
			requestsResult(
				{ human: 600, ai: 250, other: 100, blocked: 50 },
				{ human: 400, ai: 250, other: 0, blocked: 100 }
			)
		);

		renderWidget( { from: '2026-11-01', to: '2026-11-01', interval: 'day' } );

		const totals = screen.getAllByRole( 'listitem' ).map( item => item.textContent );
		expect( totals ).toEqual( [
			'Human600+50%60% of requests',
			'AI bots2500%25% of requests',
			'Other bots100—10% of requests',
			'Blocked50-50%5% of requests',
		] );
	} );

	it( 'keeps the totals when only the comparison period had requests', () => {
		mockUseStatsEdgeBotRequests.mockReturnValue(
			requestsResult(
				{ human: 0, ai: 0, other: 0, blocked: 0 },
				{ human: 400, ai: 0, other: 0, blocked: 0 }
			)
		);

		renderWidget( { from: '2026-11-01', to: '2026-11-01', interval: 'day' } );

		expect( screen.getAllByRole( 'listitem' )[ 0 ] ).toHaveTextContent( 'Human0-100%' );
	} );

	// The page interval stays `day`, so a widget reading it instead of its own bucket misses the saved one.
	it.each( [
		[ 'a single day by the hour', '2026-11-01', undefined, { period: 'hour' } ],
		[ 'a week by the day', '2026-11-07', undefined, { period: 'day' } ],
		[ '30 days by the saved week', '2026-11-30', 'week', { period: 'week' } ],
		[ 'a year by the saved month', '2027-10-31', 'month', { period: 'month' } ],
	] as const )( 'asks for %s', ( _, to, chartInterval, params ) => {
		mockUseStatsEdgeBotRequests.mockReturnValue(
			requestsResult( { human: 1, ai: 0, other: 0, blocked: 0 } )
		);

		renderWidget( { from: '2026-11-01', to, interval: 'day' }, chartInterval );

		const [ lastParams ] = mockUseStatsEdgeBotRequests.mock.lastCall ?? [];
		expect( lastParams ).toMatchObject( params );
	} );

	it( 'brings out one source at a time, and lets it go on a second click', async () => {
		mockUseStatsEdgeBotRequests.mockReturnValue(
			requestsResult( { human: 600, ai: 250, other: 100, blocked: 50 } )
		);
		renderWidget( { from: '2026-11-01', to: '2026-11-07', interval: 'day' } );
		const aiBots = screen.getByRole( 'button', { name: /AI bots/ } );
		const blocked = screen.getByRole( 'button', { name: /Blocked/ } );

		await userEvent.click( aiBots );
		expect( aiBots ).toHaveAttribute( 'aria-pressed', 'true' );
		expect( blocked ).toHaveAttribute( 'aria-pressed', 'false' );
		expect( mockAreaCharts.at( -1 )?.emphasizedSeries ).toBe( 'AI bots' );

		await userEvent.click( blocked );
		expect( aiBots ).toHaveAttribute( 'aria-pressed', 'false' );
		expect( blocked ).toHaveAttribute( 'aria-pressed', 'true' );

		await userEvent.click( blocked );
		expect( screen.queryByRole( 'button', { pressed: true } ) ).not.toBeInTheDocument();
		expect( mockAreaCharts.at( -1 )?.emphasizedSeries ).toBeNull();
	} );

	it( 'fades the other sources’ markers while one is out, and no total itself', async () => {
		mockUseStatsEdgeBotRequests.mockReturnValue(
			requestsResult( { human: 600, ai: 250, other: 100, blocked: 50 } )
		);
		renderWidget( { from: '2026-11-01', to: '2026-11-07', interval: 'day' } );
		const markerOf = ( name: string ) =>
			// eslint-disable-next-line testing-library/no-node-access -- the marker is a swatch with no role or text, so the DOM is the only place to reach it.
			screen.getByText( name ).firstElementChild;

		expect( markerOf( 'Human' ) ).not.toHaveAttribute( 'style' );

		await userEvent.click( screen.getByRole( 'button', { name: /AI bots/ } ) );
		expect( markerOf( 'AI bots' ) ).not.toHaveAttribute( 'style' );
		expect( markerOf( 'Human' ) ).toHaveStyle( { opacity: String( DIMMED_SERIES_OPACITY ) } );
		expect( markerOf( 'Blocked' ) ).toHaveStyle( { opacity: String( DIMMED_SERIES_OPACITY ) } );
		expect( screen.getByRole( 'button', { name: /Human/ } ) ).not.toHaveAttribute( 'style' );
	} );

	it.each( [
		[ 'drops the chart when the tile leaves too little room under the totals', 165, false ],
		[ 'keeps the chart when the tile leaves room for it', 166, true ],
	] )( '%s', ( _, bodyHeight, showsChart ) => {
		// jsdom does no layout: the totals list is 70px, every other box the body's height.
		jest.spyOn( HTMLElement.prototype, 'getBoundingClientRect' ).mockImplementation( function (
			this: HTMLElement
		) {
			return { width: 800, height: this.tagName === 'UL' ? 70 : bodyHeight } as DOMRect;
		} );
		mockUseStatsEdgeBotRequests.mockReturnValue(
			requestsResult( { human: 600, ai: 250, other: 100, blocked: 50 } )
		);

		renderWidget( { from: '2026-11-01', to: '2026-11-07', interval: 'day' } );

		expect( screen.getAllByRole( 'listitem' ) ).toHaveLength( 4 );
		expect( Boolean( screen.queryByTestId( 'area-chart' ) ) ).toBe( showsChart );
	} );

	it( 'shows the shared empty state rather than an empty chart', () => {
		mockUseStatsEdgeBotRequests.mockReturnValue(
			requestsResult( { human: 0, ai: 0, other: 0, blocked: 0 } )
		);

		renderWidget( { from: '2026-11-01', to: '2026-11-07', interval: 'day' } );

		expect( screen.getByText( 'We couldn’t find results for this time period.' ) ).toBeVisible();
		expect( screen.queryByRole( 'listitem' ) ).not.toBeInTheDocument();
	} );

	it( 'asks for a shorter period when the range is longer than the edge data serves', () => {
		mockUseStatsEdgeBotRequests.mockReturnValue(
			requestsResult( { human: 0, ai: 0, other: 0, blocked: 0 } )
		);

		renderWidget( { from: '2023-11-08', to: '2026-11-07', interval: 'month' } );

		expect( screen.getByText( /Choose a shorter period\./ ) ).toBeVisible();
	} );
} );
