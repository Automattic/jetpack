/**
 * External dependencies
 */
import { getDefaultQueryParams, queryClient } from '@jetpack-premium-analytics/data';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
import { getSettings, setSettings } from '@wordpress/date';
import type { ReactNode } from 'react';
/**
 * Internal dependencies
 */
import { renderWithActionsHost } from '../../../tests/js/widget-host-test-utils';
import { captureCsvDownloads } from '../../test-utils';
import PostViewsWidget from '../render';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

// The chart itself is visx SVG rendering, outside this widget's concern. Keep
// the metrics observable so the tests can assert what the widget charts.
jest.mock( '@jetpack-premium-analytics/widgets-toolkit', () => ( {
	...jest.requireActual( '@jetpack-premium-analytics/widgets-toolkit' ),
	MetricTabsChart: ( {
		metrics,
		chartType,
		tickResolution,
		cutoffDate,
		cutoffLabel,
		chartTitle,
		empty,
		hideSingleMetricLabel,
	}: {
		metrics: {
			key: string;
			label: string;
			value: number;
			current: { date: Date; endDate?: Date; value: number | null }[];
			countLabel?: ( count: number ) => string;
			dataFormat?: { type: string };
		}[];
		chartType?: string;
		tickResolution?: string;
		cutoffDate?: Date;
		cutoffLabel?: ReactNode;
		chartTitle?: string;
		empty?: ReactNode;
		hideSingleMetricLabel?: boolean;
	} ) => (
		<div
			data-testid="metric-tabs-chart"
			data-chart-type={ String( chartType ) }
			data-tick-resolution={ tickResolution }
			data-cutoff={ String( !! cutoffDate && !! cutoffLabel ) }
			data-chart-title={ chartTitle }
			data-hide-single-metric-label={ String( hideSingleMetricLabel ) }
			data-metrics={ JSON.stringify(
				metrics.map( metric => ( {
					key: metric.key,
					label: metric.label,
					countLabels: [ metric.countLabel?.( 1 ), metric.countLabel?.( 2 ) ],
					value: metric.value,
					format: metric.dataFormat?.type,
					values: metric.current.map( point => point.value ),
					firstDate: metric.current[ 0 ]?.date.toISOString(),
					days: metric.current.map( point => point.date.getDate() ),
					spans: metric.current.map( point =>
						[ point.date, point.endDate ]
							.map( day => day?.toISOString().slice( 0, 10 ) )
							.join( '/' )
					),
				} ) )
			) }
		>
			{ empty }
		</div>
	),
} ) );

// WidgetRoot reads URL search params as a fallback for report params; outside
// a matched route the real hook warns and throws.
jest.mock( '@wordpress/route', () => jest.requireActual( '../../test-utils' ).mockWordPressRoute );

const mockApiFetch = apiFetch as unknown as jest.Mock;

type ChartedMetric = {
	key: string;
	label: string;
	countLabels: ( string | null )[];
	value: number;
	format?: string;
	values: number[];
	firstDate?: string;
	spans: string[];
};

/**
 * Parse the mocked chart's serialized metric tabs.
 */
function chartedMetrics( chart: HTMLElement ): ChartedMetric[] {
	return JSON.parse( chart.getAttribute( 'data-metrics' ) ?? '[]' );
}

// Raw `stats/post/{id}` shape: the daily view history as [date, views] pairs.
const STATS_POST_RESPONSE = {
	data: [
		[ '2026-06-25', 9 ],
		[ '2026-07-02', 5 ],
		[ '2026-07-04', 7 ],
	],
};

// Strip the default `preset`: report-param consumers recompute the range from
// it, which would override the fixed window these assertions depend on.
const DEFAULT_PARAMS = { ...getDefaultQueryParams( false ), preset: undefined };

const WINDOW_PARAMS = {
	...DEFAULT_PARAMS,
	from: '2026-07-01T00:00:00.000+08:00',
	to: '2026-07-07T23:59:59.999+08:00',
	post_id: 779,
};

// 28 days, the shortest window allowing a weekly interval: `WidgetRoot` coerces
// an interval the range disallows away before the widget ever sees it.
const WEEKLY_WINDOW_PARAMS = {
	...DEFAULT_PARAMS,
	from: '2026-06-22T00:00:00.000+08:00',
	to: '2026-07-19T23:59:59.999+08:00',
	interval: 'week',
	post_id: 779,
};

describe( 'PostViewsWidget', () => {
	beforeEach( () => {
		// The data package's query client is a module-level singleton; drop its
		// cache so each test starts from a fresh fetch.
		queryClient.clear();
		mockApiFetch.mockReset();
	} );

	afterEach( () => {
		jest.useRealTimers();
	} );

	it( 'charts the window as a single zero-filled Views series, handing the chart its no-results state', async () => {
		mockApiFetch.mockResolvedValue( STATS_POST_RESPONSE );

		render( <PostViewsWidget attributes={ { reportParams: WINDOW_PARAMS } } /> );

		const chart = await screen.findByTestId( 'metric-tabs-chart' );
		const metrics = chartedMetrics( chart );
		expect( metrics ).toHaveLength( 1 );
		expect( metrics[ 0 ].label ).toBe( 'Views' );
		expect( metrics[ 0 ].countLabels ).toEqual( [ '%s View', '%s Views' ] );
		// One point per calendar day of the 7-day window, zero-filled around the
		// two in-window days; the 6/25 day falls outside the window.
		expect( metrics[ 0 ].values ).toEqual( [ 0, 5, 0, 7, 0, 0, 0 ] );
		// The metric headline is the window total, and the chart type
		// defaults to bars.
		expect( metrics[ 0 ].value ).toBe( 12 );
		expect( chart ).toHaveAttribute( 'data-chart-type', 'bar' );
		expect( chart ).toHaveAttribute( 'data-hide-single-metric-label', 'true' );
		expect(
			within( chart ).getByText( 'We couldn’t find results for this time period.' )
		).toBeInTheDocument();

		const requestedPath = mockApiFetch.mock.calls[ 0 ][ 0 ].path as string;
		expect( requestedPath ).toContain( 'stats/post/779' );
	} );

	it( 'leaves the days before the history window as gaps behind a cutoff, out of the total', async () => {
		window.JetpackScriptData = {
			premium_analytics: { plan_gates: { history_window: { earliest_date: '2026-07-03' } } },
		} as unknown as typeof window.JetpackScriptData;
		mockApiFetch.mockResolvedValue( STATS_POST_RESPONSE );

		try {
			render( <PostViewsWidget attributes={ { reportParams: WINDOW_PARAMS } } /> );

			const chart = await screen.findByTestId( 'metric-tabs-chart' );
			const [ views ] = chartedMetrics( chart );
			expect( views.values ).toEqual( [ null, null, 0, 7, 0, 0, 0 ] );
			expect( views.value ).toBe( 7 );
			expect( chart ).toHaveAttribute( 'data-cutoff', 'true' );
		} finally {
			delete ( window as { JetpackScriptData?: unknown } ).JetpackScriptData;
		}
	} );

	it( 'anchors bucket days at site-local midnight so negative-offset sites keep the calendar day', async () => {
		// On a UTC-12 site, a date-only bucket key parsed as UTC midnight would
		// render as the previous day once formatted in the site timezone.
		const defaultSettings = getSettings();
		setSettings( {
			...defaultSettings,
			timezone: { offset: -12, offsetFormatted: '-12', string: '', abbr: '' },
		} );

		try {
			mockApiFetch.mockResolvedValue( STATS_POST_RESPONSE );

			render( <PostViewsWidget attributes={ { reportParams: WINDOW_PARAMS } } /> );

			const chart = await screen.findByTestId( 'metric-tabs-chart' );
			// 2026-07-01 site-local midnight at UTC-12 is 2026-07-01T12:00:00Z.
			expect( chartedMetrics( chart )[ 0 ].firstDate ).toBe( '2026-07-01T12:00:00.000Z' );
		} finally {
			setSettings( defaultSettings );
		}
	} );

	it( 'buckets views into ISO weeks when the page interval is weekly', async () => {
		mockApiFetch.mockResolvedValue( STATS_POST_RESPONSE );

		render( <PostViewsWidget attributes={ { reportParams: WEEKLY_WINDOW_PARAMS } } /> );

		// 2026-06-22 → 2026-07-19 spans four ISO weeks: Mon 6/22 (9 views),
		// Mon 6/29 (5 + 7), Mon 7/6 and Mon 7/13 (zero).
		const chart = await screen.findByTestId( 'metric-tabs-chart' );
		expect( chartedMetrics( chart )[ 0 ].values ).toEqual( [ 9, 12, 0, 0 ] );
	} );

	it( 'carries the days of a month the window cuts, so its tooltip does not name the whole month', async () => {
		mockApiFetch.mockResolvedValue( STATS_POST_RESPONSE );

		render(
			<PostViewsWidget
				attributes={ {
					reportParams: {
						...DEFAULT_PARAMS,
						from: '2026-06-20T00:00:00.000+00:00',
						to: '2026-10-10T23:59:59.999+00:00',
						interval: 'month',
						post_id: 779,
					},
				} }
			/>
		);

		const chart = await screen.findByTestId( 'metric-tabs-chart' );
		const [ views ] = chartedMetrics( chart );
		// Declared, since a cut first bucket no longer sits a month from the next.
		expect( chart ).toHaveAttribute( 'data-tick-resolution', 'month' );
		expect( views.spans ).toEqual( [
			'2026-06-20/2026-06-30',
			'2026-07-01/2026-07-31',
			'2026-08-01/2026-08-31',
			'2026-09-01/2026-09-30',
			'2026-10-01/2026-10-10',
		] );
		expect( views.values ).toEqual( [ 9, 12, 0, 0, 0 ] );
	} );

	it.each( [
		[ 'page', 'Page views' ],
		[ 'product', 'Product views' ],
		[ 'post', 'Post views' ],
	] )( 'names the chart for a %s post type', async ( postType, title ) => {
		jest.useFakeTimers();
		mockApiFetch.mockResolvedValue( {
			...STATS_POST_RESPONSE,
			post: { ID: 779, post_type: postType },
		} );

		render( <PostViewsWidget attributes={ { reportParams: WINDOW_PARAMS } } /> );

		const chart = await screen.findByTestId( 'metric-tabs-chart' );
		expect( chart ).toHaveAttribute( 'data-chart-title', title );
	} );

	it( 'draws a line when the chartType attribute says so', async () => {
		mockApiFetch.mockResolvedValue( STATS_POST_RESPONSE );

		render( <PostViewsWidget attributes={ { reportParams: WINDOW_PARAMS, chartType: 'line' } } /> );

		const chart = await screen.findByTestId( 'metric-tabs-chart' );
		expect( chart ).toHaveAttribute( 'data-chart-type', 'line' );
	} );

	it( 'ignores comparison report params: one request, single series', async () => {
		mockApiFetch.mockResolvedValue( STATS_POST_RESPONSE );

		render(
			<PostViewsWidget
				attributes={ {
					reportParams: {
						...WINDOW_PARAMS,
						// Comparison params pass through the post detail URL untouched, so
						// a widget receiving them must still render no comparison.
						comp: '1',
						compare_from: '2026-06-24T00:00:00.000+08:00',
						compare_to: '2026-06-30T23:59:59.999+08:00',
					},
				} }
			/>
		);

		const chart = await screen.findByTestId( 'metric-tabs-chart' );
		const metrics = chartedMetrics( chart );
		expect( metrics ).toHaveLength( 1 );
		expect( metrics[ 0 ].label ).toBe( 'Views' );
		expect( metrics[ 0 ].values ).toEqual( [ 0, 5, 0, 7, 0, 0, 0 ] );
		expect( mockApiFetch ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'renders the scopeless empty state and makes no request without a post scope', async () => {
		render( <PostViewsWidget attributes={ {} } /> );

		await expect(
			screen.findByText( 'Open a post or page report to see its views here.' )
		).resolves.toBeInTheDocument();
		expect(
			mockApiFetch.mock.calls.filter( call =>
				( call[ 0 ].path as string ).includes( 'stats/post' )
			)
		).toHaveLength( 0 );
	} );

	it( 'refetches the post views when Retry is clicked after a failed fetch', async () => {
		jest.useFakeTimers();
		const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
		// A non-retryable 403 so React Query surfaces the error immediately
		// instead of after the retry backoff.
		mockApiFetch.mockRejectedValue( { status: 403, message: 'Forbidden' } );
		const statsPostCalls = () =>
			mockApiFetch.mock.calls.filter( call =>
				( call[ 0 ].path as string ).includes( 'stats/post' )
			);

		render( <PostViewsWidget attributes={ { reportParams: WINDOW_PARAMS } } /> );

		await expect(
			screen.findByText( /couldn't load this post's views/ )
		).resolves.toBeInTheDocument();
		expect( statsPostCalls() ).toHaveLength( 1 );

		await user.click( screen.getByRole( 'button', { name: 'Retry' } ) );

		await waitFor( () => expect( statsPostCalls() ).toHaveLength( 2 ) );
	} );
	describe( 'CSV download', () => {
		let downloads: ReturnType< typeof captureCsvDownloads > | undefined;
		let defaultSettings: ReturnType< typeof getSettings >;

		beforeEach( () => {
			defaultSettings = getSettings();
			setSettings( {
				...defaultSettings,
				timezone: { string: 'Pacific/Kiritimati', offset: 14, offsetFormatted: '14', abbr: '' },
			} );
		} );

		afterEach( () => {
			downloads?.restore();
			downloads = undefined;
			setSettings( defaultSettings );
		} );

		it( 'saves each bucket the chart draws, dated in the site zone', async () => {
			downloads = captureCsvDownloads();
			mockApiFetch.mockResolvedValue( STATS_POST_RESPONSE );

			const { findDeclaredAction } = renderWithActionsHost(
				<PostViewsWidget attributes={ { reportParams: WINDOW_PARAMS } } />
			);
			await downloads.runAndSave( await findDeclaredAction( 'download-csv' ) );

			expect( downloads.files[ 0 ].filename ).toBe( 'post-779-views-2026-07-01_2026-07-07.csv' );
			await expect( downloads.lines() ).resolves.toEqual( [
				'"Date","Views"',
				'"2026-07-01","0"',
				'"2026-07-02","5"',
				'"2026-07-03","0"',
				'"2026-07-04","7"',
				'"2026-07-05","0"',
				'"2026-07-06","0"',
				'"2026-07-07","0"',
			] );
		} );

		it( 'names an All time file from its start to today, not all-time', async () => {
			jest.useFakeTimers( { advanceTimers: true } );
			jest.setSystemTime( new Date( '2026-07-20T05:00:00Z' ) );
			downloads = captureCsvDownloads();
			mockApiFetch.mockResolvedValue( STATS_POST_RESPONSE );

			try {
				const { findDeclaredAction } = renderWithActionsHost(
					<PostViewsWidget
						attributes={ { reportParams: { ...WINDOW_PARAMS, preset: 'all-time' } } }
					/>
				);
				await downloads.runAndSave( await findDeclaredAction( 'download-csv' ) );

				expect( downloads.files[ 0 ].filename ).toBe( 'post-779-views-2026-07-01_2026-07-20.csv' );
			} finally {
				jest.useRealTimers();
			}
		} );

		it( 'offers no download for a window without views', async () => {
			mockApiFetch.mockResolvedValue( { data: [ [ '2026-06-25', 9 ] ] } );

			const { declaredAction } = renderWithActionsHost(
				<PostViewsWidget attributes={ { reportParams: WINDOW_PARAMS } } />
			);
			await expect( screen.findByTestId( 'metric-tabs-chart' ) ).resolves.toBeInTheDocument();

			expect( declaredAction( 'download-csv' ) ).toBeUndefined();
		} );
	} );
} );
