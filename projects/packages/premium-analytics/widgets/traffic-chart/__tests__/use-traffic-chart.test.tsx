/**
 * External dependencies
 */
import { queryClient } from '@jetpack-premium-analytics/data';
import { QueryClientProvider, onlineManager } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import { getSettings, setSettings } from '@wordpress/date';
/**
 * Internal dependencies
 */
import useTrafficChart from '../use-traffic-chart';
import type { ReportParams } from '@jetpack-premium-analytics/data';
import type { ReactNode } from 'react';

jest.mock( '@wordpress/api-fetch' );

const mockApiFetch = apiFetch as jest.MockedFunction< typeof apiFetch >;

// Raw WPCOM `stats/visits` matrix shape. Two monthly buckets, so each field's
// summary is the total across both.
const VIEWS_VISITORS_RESPONSE = {
	unit: 'month',
	fields: [ 'period', 'views', 'visitors' ],
	data: [
		[ '2026-05', 1200, 900 ],
		[ '2026-06', 800, 600 ],
	],
};

const LIKES_COMMENTS_RESPONSE = {
	unit: 'month',
	fields: [ 'period', 'likes', 'comments' ],
	data: [
		[ '2026-05', 30, 12 ],
		[ '2026-06', 20, 8 ],
	],
};

// Lower comparison periods, one bucket each, so previous values are distinct.
const VIEWS_VISITORS_COMPARISON = {
	unit: 'month',
	fields: [ 'period', 'views', 'visitors' ],
	data: [ [ '2026-03', 500, 400 ] ],
};

const LIKES_COMMENTS_COMPARISON = {
	unit: 'month',
	fields: [ 'period', 'likes', 'comments' ],
	data: [ [ '2026-03', 10, 4 ] ],
};

const RANGE: ReportParams = {
	from: '2026-05-01',
	to: '2026-06-30',
	interval: 'month',
};

const RANGE_WITH_COMPARISON: ReportParams = {
	...RANGE,
	comp: '1',
	compare_from: '2026-03-01',
	compare_to: '2026-03-31',
};

/** Per-pair comparison fixtures, keyed by which of the two concurrent requests they answer. */
type ComparisonFixtures = {
	viewsVisitors: unknown;
	likesComments: unknown;
};

/**
 * Route each of the two concurrent requests (and their comparison variants) to
 * its own fixture.
 */
function routeRequests( comparison?: ComparisonFixtures ) {
	mockApiFetch.mockImplementation( ( { path = '' }: { path?: string } ) => {
		const isViewsVisitors = path.includes( 'views' );

		if ( comparison && path.includes( 'date=2026-03-31' ) ) {
			return Promise.resolve(
				isViewsVisitors ? comparison.viewsVisitors : comparison.likesComments
			);
		}

		return Promise.resolve( isViewsVisitors ? VIEWS_VISITORS_RESPONSE : LIKES_COMMENTS_RESPONSE );
	} );
}

/**
 * The `stats/visits` requests the hook issued. `apiFetch` is mocked wholesale
 * and also records core-data's `/wp/v2/settings` traffic, so raw call counts
 * would depend on when that warms.
 *
 * @return One path per visits request, in call order.
 */
function visitsPaths(): string[] {
	return mockApiFetch.mock.calls
		.map( ( [ options ] ) => ( options as { path?: string } )?.path ?? '' )
		.filter( path => path.includes( 'stats/visits' ) );
}

function wrapper( { children }: { children: ReactNode } ) {
	return <QueryClientProvider client={ queryClient }>{ children }</QueryClientProvider>;
}

describe( 'useTrafficChart', () => {
	beforeEach( () => {
		jest.useFakeTimers();
		// The data package's query client is a module-level singleton; drop its
		// cache so each test starts from a fresh fetch.
		queryClient.clear();
		mockApiFetch.mockReset();
		routeRequests();
	} );

	afterEach( () => {
		jest.useRealTimers();
	} );

	it( 'builds one tab per metric in canonical order, with summary totals', async () => {
		const { result } = renderHook( () => useTrafficChart( RANGE, 'month' ), { wrapper } );

		await waitFor( () => expect( result.current.isFetching ).toBe( false ) );

		const metrics = result.current.metrics;
		expect( metrics.map( metric => metric.key ) ).toEqual( [
			'views',
			'visitors',
			'comments',
			'likes',
		] );
		// Proves `value` is each metric's correct total, not that it's read from the
		// summary field — sanitizeStatsTimeSeriesResponse sums these same rows either way.
		expect( metrics[ 0 ].value ).toBe( 2000 );
		expect( metrics[ 1 ].value ).toBe( 1500 );
		expect( metrics[ 2 ].value ).toBe( 20 );
		expect( metrics[ 3 ].value ).toBe( 50 );
	} );

	it.each( [
		[ 'views and visitors', 'views' ],
		[ 'likes and comments', 'likes' ],
	] )(
		'reports a failed %s refetch to the CSV while the chart keeps its rows',
		async ( _, failingField ) => {
			const { result } = renderHook( () => useTrafficChart( RANGE, 'month' ), { wrapper } );
			await waitFor( () => expect( result.current.metrics[ 0 ].current ).toHaveLength( 2 ) );
			expect( result.current.csvIsError ).toBe( false );

			mockApiFetch.mockImplementation( ( { path = '' }: { path?: string } ) => {
				if ( path.includes( failingField ) ) {
					return Promise.reject( { error: 'unauthorized', status: 403 } );
				}
				return Promise.resolve(
					path.includes( 'views' ) ? VIEWS_VISITORS_RESPONSE : LIKES_COMMENTS_RESPONSE
				);
			} );
			act( () => result.current.refetch() );
			await waitFor( () => expect( result.current.csvIsError ).toBe( true ) );

			expect( result.current.metrics[ 0 ].current ).toHaveLength( 2 );
			expect( result.current.isError ).toBe( false );
		}
	);

	it.each( [
		[ 'views and visitors', 'views' ],
		[ 'likes and comments', 'likes' ],
	] )( 'reports the error of a failed %s request', async ( _, failingField ) => {
		const refusal = { error: 'jetpack_stats_requires_plan', data: { status: 403 } };
		mockApiFetch.mockImplementation( ( { path = '' }: { path?: string } ) => {
			if ( path.includes( failingField ) ) {
				return Promise.reject( refusal );
			}
			return Promise.resolve(
				path.includes( 'views' ) ? VIEWS_VISITORS_RESPONSE : LIKES_COMMENTS_RESPONSE
			);
		} );

		const { result } = renderHook( () => useTrafficChart( RANGE, 'month' ), { wrapper } );

		await waitFor( () => expect( result.current.isError ).toBe( true ) );
		expect( result.current.error ).toBe( refusal );
	} );

	it( 'tells the CSV when an offline range change keeps the previous range on screen', async () => {
		const { result, rerender } = renderHook( range => useTrafficChart( range, 'month' ), {
			wrapper,
			initialProps: RANGE,
		} );
		await waitFor( () => expect( result.current.metrics[ 0 ].current ).toHaveLength( 2 ) );
		expect( result.current.csvIsPlaceholderData ).toBe( false );

		try {
			act( () => onlineManager.setOnline( false ) );
			rerender( { ...RANGE, from: '2026-07-01', to: '2026-08-31' } );

			await waitFor( () => expect( result.current.csvIsPlaceholderData ).toBe( true ) );
			expect( result.current.isFetching ).toBe( false );
		} finally {
			onlineManager.setOnline( true );
		}
	} );

	it( 'reports the site zone its buckets are dated in', async () => {
		const settings = getSettings();
		setSettings( {
			...settings,
			timezone: { ...settings.timezone, string: 'Asia/Taipei', offset: 8 },
		} );

		try {
			const { result } = renderHook( () => useTrafficChart( RANGE, 'month' ), { wrapper } );
			await waitFor( () => expect( result.current.metrics[ 0 ].current ).toHaveLength( 2 ) );

			expect( result.current.timezone ).toBe( 'Asia/Taipei' );
		} finally {
			setSettings( settings );
		}
	} );

	it( 'pairs Views with Visitors, starting Views hidden only on the Visitors tab', async () => {
		const { result } = renderHook( () => useTrafficChart( RANGE, 'month' ), { wrapper } );

		await waitFor( () => expect( result.current.isFetching ).toBe( false ) );

		const [ views, visitors ] = result.current.metrics;
		expect( views ).toMatchObject( { counterpartKey: 'visitors' } );
		expect( visitors ).toMatchObject( { counterpartKey: 'views' } );
		expect( views.counterpartHidden ).toBeUndefined();
		expect( visitors.counterpartHidden ).toBe( true );
	} );

	it( 'pluralizes the tooltip unit of each metric', async () => {
		const { result } = renderHook( () => useTrafficChart( RANGE, 'month' ), { wrapper } );

		await waitFor( () => expect( result.current.isFetching ).toBe( false ) );

		expect(
			result.current.metrics.map( metric => [ metric.countLabel?.( 1 ), metric.countLabel?.( 2 ) ] )
		).toEqual( [
			[ '%s View', '%s Views' ],
			[ '%s Visitor', '%s Visitors' ],
			[ '%s Comment', '%s Comments' ],
			[ '%s Like', '%s Likes' ],
		] );
	} );

	it( 'maps previous-period totals when comparison params are present', async () => {
		routeRequests( {
			viewsVisitors: VIEWS_VISITORS_COMPARISON,
			likesComments: LIKES_COMMENTS_COMPARISON,
		} );

		const { result } = renderHook( () => useTrafficChart( RANGE_WITH_COMPARISON, 'month' ), {
			wrapper,
		} );

		await waitFor( () => expect( result.current.isFetching ).toBe( false ) );

		// Keyed rather than indexed: tab order is the sibling test's subject, not
		// this one's, so a reorder shouldn't silently re-point these totals.
		const byKey = Object.fromEntries(
			result.current.metrics.map( metric => [ metric.key, metric ] )
		);
		expect( byKey.views.previousValue ).toBe( 500 );
		expect( byKey.visitors.previousValue ).toBe( 400 );
		expect( byKey.likes.previousValue ).toBe( 10 );
		expect( byKey.comments.previousValue ).toBe( 4 );
		expect( byKey.views.previous?.filter( point => point.realDate ) ).toHaveLength( 1 );
	} );

	it( 'starts before the history window at the window, drawing the earlier periods as gaps behind a cutoff', async () => {
		window.JetpackScriptData = {
			premium_analytics: { plan_gates: { history_window: { earliest_date: '2026-06-01' } } },
		} as unknown as typeof window.JetpackScriptData;
		mockApiFetch.mockImplementation( ( { path = '' }: { path?: string } ) =>
			Promise.resolve( {
				...( path.includes( 'views' ) ? VIEWS_VISITORS_RESPONSE : LIKES_COMMENTS_RESPONSE ),
				data: [
					( path.includes( 'views' ) ? VIEWS_VISITORS_RESPONSE : LIKES_COMMENTS_RESPONSE )
						.data[ 1 ],
				],
			} )
		);

		try {
			const { result, rerender } = renderHook(
				( params: ReportParams ) => useTrafficChart( params, 'month' ),
				{ wrapper, initialProps: RANGE_WITH_COMPARISON }
			);
			await waitFor( () => expect( result.current.isFetching ).toBe( false ) );

			expect( visitsPaths().every( path => path.includes( 'start_date=2026-06-01' ) ) ).toBe(
				true
			);
			expect( visitsPaths().some( path => path.includes( 'date=2026-03-31' ) ) ).toBe( false );
			expect(
				result.current.metrics.map( metric => metric.current.map( point => point.value ) )
			).toEqual( [
				[ null, 800 ],
				[ null, 600 ],
				[ null, 8 ],
				[ null, 20 ],
			] );
			expect( result.current.cutoffDate ).toEqual( new Date( 2026, 5, 1 ) );

			// Same window and request, so only the earlier range start can grow the gaps.
			rerender( { ...RANGE_WITH_COMPARISON, from: '2026-04-01' } );
			expect( result.current.metrics[ 0 ].current.map( point => point.value ) ).toEqual( [
				null,
				null,
				800,
			] );
		} finally {
			delete window.JetpackScriptData;
		}
	} );

	it.each( [
		[
			"skips a year-ago comparison's one-day opening week",
			'week',
			[ '2026-08-31', '2026-09-13' ],
			[ '2025-08-31', '2025-09-13' ],
			[
				[ '2025W08W25', 1 ],
				[ '2025W09W01', 132 ],
				[ '2025W09W08', 326 ],
			],
			[
				[ '2026W08W31', 2 ],
				[ '2026W09W07', 4 ],
			],
			[
				[ 0, 132 ],
				[ 1, 326 ],
			],
		],
		[
			"skips a previous period's one-day opening week",
			'week',
			[ '2026-09-07', '2026-09-14' ],
			[ '2026-08-30', '2026-09-06' ],
			[
				[ '2026W08W24', 1 ],
				[ '2026W08W31', 132 ],
			],
			[
				[ '2026W09W07', 2 ],
				[ '2026W09W14', 4 ],
			],
			[ [ 0, 132 ] ],
		],
		[
			"skips a previous period's one-day opening month",
			'month',
			[ '2025-03-02', '2025-04-02' ],
			[ '2025-01-29', '2025-03-01' ],
			[
				[ '2025-01-01', 1 ],
				[ '2025-02-01', 132 ],
				[ '2025-03-01', 326 ],
			],
			[
				[ '2025-03-01', 2 ],
				[ '2025-04-01', 4 ],
			],
			[
				[ 0, 132 ],
				[ 1, 326 ],
			],
		],
		[
			'leaves the stub month the current period opens with uncompared',
			'month',
			[ '2025-04-29', '2025-09-23' ],
			[ '2024-12-02', '2025-04-28' ],
			[
				[ '2024-12-01', 1 ],
				[ '2025-01-01', 132 ],
				[ '2025-02-01', 326 ],
				[ '2025-03-01', 5 ],
				[ '2025-04-01', 7 ],
			],
			[
				[ '2025-04-01', 2 ],
				[ '2025-05-01', 4 ],
				[ '2025-06-01', 6 ],
				[ '2025-07-01', 8 ],
				[ '2025-08-01', 10 ],
				[ '2025-09-01', 12 ],
			],
			[
				[ 1, 1 ],
				[ 2, 132 ],
				[ 3, 326 ],
				[ 4, 5 ],
				[ 5, 7 ],
			],
		],
		[
			"skips a previous period's one-day opening year",
			'year',
			[ '2025-01-02', '2026-01-04' ],
			[ '2023-12-31', '2025-01-01' ],
			[
				[ '2023-01-01', 1 ],
				[ '2024-01-01', 132 ],
				[ '2025-01-01', 326 ],
			],
			[
				[ '2025-01-01', 2 ],
				[ '2026-01-01', 4 ],
			],
			[
				[ 0, 132 ],
				[ 1, 326 ],
			],
		],
	] as const )(
		'%s',
		async (
			_name,
			unit,
			[ from, to ],
			[ compareFrom, compareTo ],
			comparisonRows,
			primaryRows,
			expected
		) => {
			const buckets = ( path: string, rows: ReadonlyArray< readonly [ string, number ] > ) => ( {
				unit,
				fields: path.includes( 'views' )
					? [ 'period', 'views', 'visitors' ]
					: [ 'period', 'likes', 'comments' ],
				data: rows.map( ( [ period, value ] ) => [ period, value, 1 ] ),
			} );
			mockApiFetch.mockImplementation( ( { path = '' }: { path?: string } ) =>
				Promise.resolve(
					buckets( path, path.includes( `date=${ compareTo }` ) ? comparisonRows : primaryRows )
				)
			);

			const { result } = renderHook(
				() =>
					useTrafficChart(
						{
							from,
							to,
							interval: unit,
							comp: '1',
							compare_from: compareFrom,
							compare_to: compareTo,
						},
						unit
					),
				{ wrapper }
			);

			await waitFor( () => expect( result.current.isFetching ).toBe( false ) );

			for ( const key of [ 'views', 'likes' ] ) {
				const metric = result.current.metrics.find( tab => tab.key === key );
				// Each paired comparison value as [ the current bucket it is drawn on, value ].
				const placed = metric?.previous
					?.filter( point => point.realDate )
					.map( point => [
						metric.current.findIndex( bucket => bucket.date.getTime() === point.date.getTime() ),
						point.value,
					] );
				expect( placed ).toEqual( expected );
				expect( metric?.previousValue ).toBe(
					comparisonRows.reduce( ( total, [ , value ] ) => total + value, 0 )
				);
			}
		}
	);

	describe( 'hourly', () => {
		const DAY_RANGE: ReportParams = {
			from: '2026-06-15T00:00:00.000+00:00',
			to: '2026-06-15T23:59:59.999+00:00',
			interval: 'hour',
		};

		// "Last 24 hours": daily buckets would cover up to two whole days.
		const ROLLING_RANGE: ReportParams = {
			from: '2026-06-14T13:00:00.000+00:00',
			to: '2026-06-15T12:59:59.999+00:00',
			interval: 'hour',
		};

		const LONG_PARTIAL_RANGE: ReportParams = {
			from: '2026-06-12T13:00:00.000+00:00',
			to: '2026-06-15T12:59:59.999+00:00',
			interval: 'hour',
		};

		// `stats/visits` fills Views alone at this grain.
		const HOURLY_VIEWS_RESPONSE = {
			unit: 'hour',
			fields: [ 'period', 'views' ],
			data: [
				[ '2026-06-15 09:00:00', 40 ],
				[ '2026-06-15 10:00:00', 60 ],
			],
		};

		const DAILY_TOTALS_RESPONSE = {
			unit: 'day',
			fields: [ 'period', 'visitors', 'likes', 'comments' ],
			data: [ [ '2026-06-15', 9, 3, 2 ] ],
		};

		beforeEach( () => {
			mockApiFetch.mockImplementation( ( { path = '' }: { path?: string } ) =>
				Promise.resolve(
					path.includes( 'unit=day' ) ? DAILY_TOTALS_RESPONSE : HOURLY_VIEWS_RESPONSE
				)
			);
		} );

		it( 'asks for the other metrics as a daily total when the range covers whole days', async () => {
			const { result } = renderHook( () => useTrafficChart( DAY_RANGE, 'hour' ), { wrapper } );

			await waitFor( () => expect( result.current.isFetching ).toBe( false ) );

			const paths = visitsPaths();
			expect( paths ).toHaveLength( 2 );
			const hourly = paths.find( path => path.includes( 'unit=hour' ) );
			const daily = paths.find( path => path.includes( 'unit=day' ) );
			expect( hourly ).toContain( `stat_fields=${ encodeURIComponent( 'views' ) }` );
			expect( daily ).toContain(
				`stat_fields=${ encodeURIComponent( 'visitors,likes,comments' ) }`
			);
		} );

		it( 'shows the daily totals on the cards without drawing them on the hourly axis', async () => {
			const { result } = renderHook( () => useTrafficChart( DAY_RANGE, 'hour' ), { wrapper } );

			await waitFor( () => expect( result.current.isFetching ).toBe( false ) );

			const [ views, visitors, comments, likes ] = result.current.metrics;
			expect( views.value ).toBe( 100 );
			expect( views.current ).toHaveLength( 2 );
			expect( views.seriesUnavailable ).toBeUndefined();

			expect( [ visitors.value, comments.value, likes.value ] ).toEqual( [ 9, 2, 3 ] );
			for ( const metric of [ visitors, likes, comments ] ) {
				expect( metric.unavailable ).toBeUndefined();
				expect( metric.seriesUnavailable ).toBe( "Hourly data isn't available for this metric." );
				expect( metric.current ).toEqual( [] );
			}
		} );

		it( 'keeps the hourly Views chart and its CSV when the daily totals request fails', async () => {
			mockApiFetch.mockImplementation( ( { path = '' }: { path?: string } ) =>
				path.includes( 'unit=day' )
					? Promise.reject( { error: 'unauthorized', status: 403 } )
					: Promise.resolve( HOURLY_VIEWS_RESPONSE )
			);

			const { result } = renderHook( () => useTrafficChart( DAY_RANGE, 'hour' ), { wrapper } );

			await waitFor( () => expect( result.current.isFetching ).toBe( false ) );

			expect( result.current.isError ).toBe( false );
			expect( result.current.csvIsError ).toBe( false );
			const [ views, visitors, comments, likes ] = result.current.metrics;
			expect( views.current ).toHaveLength( 2 );
			for ( const metric of [ visitors, comments, likes ] ) {
				expect( metric.unavailable ).toBe( "Hourly data isn't available for this metric." );
			}
		} );

		it.each( [
			[ 'a rolling day', ROLLING_RANGE ],
			[ 'a partial range longer than two days', LONG_PARTIAL_RANGE ],
		] )( 'requests only Views for %s', async ( _label, range ) => {
			const { result } = renderHook( () => useTrafficChart( range, 'hour' ), { wrapper } );

			await waitFor( () => expect( result.current.isFetching ).toBe( false ) );

			const paths = visitsPaths();
			expect( paths ).toHaveLength( 1 );
			expect( paths[ 0 ] ).toContain( 'unit=hour' );
			expect( paths[ 0 ] ).not.toContain( 'visitors' );

			const [ views, visitors, likes, comments ] = result.current.metrics;
			expect( views.unavailable ).toBeUndefined();
			for ( const metric of [ visitors, likes, comments ] ) {
				expect( metric.unavailable ).toBe( "Hourly data isn't available for this metric." );
			}
		} );

		// A manual refetch would ignore `enabled`; `useReport` gates its combined
		// refetch on it, so the skipped request stays skipped through a retry.
		it( 'still asks for Views alone when the retry action runs', async () => {
			const { result } = renderHook( () => useTrafficChart( ROLLING_RANGE, 'hour' ), { wrapper } );

			await waitFor( () => expect( result.current.isFetching ).toBe( false ) );

			act( () => result.current.refetch() );

			await waitFor( () => expect( result.current.isFetching ).toBe( false ) );

			const paths = visitsPaths();
			expect( paths ).toHaveLength( 2 );
			for ( const path of paths ) {
				expect( path ).toContain( 'stat_fields=views' );
				expect( path ).not.toContain( 'likes' );
			}
		} );
	} );
} );

describe( 'useTrafficChart tooltip extras', () => {
	const VIEWS_VISITORS = {
		unit: 'month',
		fields: [ 'period', 'views', 'visitors' ],
		data: [
			[ '2026-05', 1200, 900 ],
			[ '2026-06', 800, 0 ],
		],
	};
	const WITH_POSTS = {
		unit: 'month',
		fields: [ 'period', 'likes', 'comments', 'post_titles' ],
		data: [
			[ '2026-05', 30, 12, [ 'Hello world' ] ],
			[ '2026-06', 20, 8, [] ],
		],
	};

	beforeEach( () => {
		jest.useFakeTimers();
		queryClient.clear();
		mockApiFetch.mockReset();
		mockApiFetch.mockImplementation( ( { path = '' }: { path?: string } ) =>
			Promise.resolve( path.includes( 'views' ) ? VIEWS_VISITORS : WITH_POSTS )
		);
	} );

	afterEach( () => {
		jest.useRealTimers();
	} );

	it( 'asks the likes and comments request for the post titles, not the views one', async () => {
		const { result } = renderHook( () => useTrafficChart( RANGE, 'month' ), { wrapper } );

		await waitFor( () => expect( result.current.isFetching ).toBe( false ) );

		const [ views, likesComments ] = visitsPaths();
		expect( views ).toContain( `stat_fields=${ encodeURIComponent( 'views,visitors' ) }` );
		expect( likesComments ).toContain(
			`stat_fields=${ encodeURIComponent( 'likes,comments,post_titles' ) }`
		);
	} );

	it( 'reads views per visitor and the posts published out under Views and Visitors only', async () => {
		const { result } = renderHook( () => useTrafficChart( RANGE, 'month' ), { wrapper } );

		await waitFor( () => expect( result.current.isFetching ).toBe( false ) );

		const [ views, visitors, comments, likes ] = result.current.metrics;
		expect( views.tooltipExtras?.map( extra => extra.label ) ).toEqual( [
			'Views per visitor',
			'Posts published',
		] );
		expect( visitors.tooltipExtras ).toBe( views.tooltipExtras );
		expect( comments.tooltipExtras ).toBeUndefined();
		expect( likes.tooltipExtras ).toBeUndefined();

		const [ ratio, posts ] = views.tooltipExtras ?? [];
		expect( ratio.data ).toHaveLength( 1 );
		expect( ratio.data[ 0 ].value ).toBeCloseTo( 1.33, 2 );
		expect( posts.data ).toEqual( [ expect.objectContaining( { value: 1 } ) ] );
	} );
} );
