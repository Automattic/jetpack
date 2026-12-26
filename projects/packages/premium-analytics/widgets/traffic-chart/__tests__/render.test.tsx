/**
 * External dependencies
 */
import {
	DASHBOARD_PREFERENCES_SCOPE,
	queryClient,
	ReportScopeProvider,
} from '@jetpack-premium-analytics/data';
import { TZDate } from '@date-fns/tz';
import { act, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
import { dispatch, select } from '@wordpress/data';
import { getSettings, setSettings } from '@wordpress/date';
import { store as preferencesStore } from '@wordpress/preferences';
/**
 * Internal dependencies
 */
import TrafficChartRender from '../render';
import useTrafficChart from '../use-traffic-chart';
import { setMockRouteSearch } from '../../../tests/js/route-test-utils';
import { renderWithActionsHost } from '../../../tests/js/widget-host-test-utils';
import { captureCsvDownloads } from '../../test-utils';
import widget, { type TrafficChartAttributes } from '../widget';
import type { ReportParams } from '@jetpack-premium-analytics/data';
import type { ComponentProps, ComponentType } from 'react';

jest.mock( '@wordpress/route', () => jest.requireActual( '../../test-utils' ).mockWordPressRoute );

jest.mock( '../use-traffic-chart' );
jest.mock( '@wordpress/api-fetch', () => jest.fn() );

setSettings( {
	...getSettings(),
	timezone: { string: 'UTC', offset: 0, offsetFormatted: '0', abbr: 'UTC' },
} );

// The chart itself is not this file's subject: `useTrafficChart` resolves the
// bucket. The stand-in records props so the click handler can be driven.
const mockMetricTabsChart = jest.fn();
let mockDrawRealChart = false;
jest.mock( '@jetpack-premium-analytics/widgets-toolkit', () => {
	const actual = jest.requireActual( '@jetpack-premium-analytics/widgets-toolkit' );
	return {
		...actual,
		MetricTabsChart: ( props: ComponentProps< typeof actual.MetricTabsChart > ) => {
			mockMetricTabsChart( props );
			return mockDrawRealChart ? (
				<actual.GlobalChartsProvider>
					<actual.MetricTabsChart { ...props } />
				</actual.GlobalChartsProvider>
			) : null;
		},
	};
} );

const mockUseTrafficChart = jest.mocked( useTrafficChart );
const mockApiFetch = jest.mocked( apiFetch );
const originalScriptData = window.JetpackScriptData;

const V1_KEY = 'jetpack_stats_chart_type_123';

// `normalizeReportParams` coerces away an interval the range disallows, so each
// one needs a range long enough to survive reaching the widget.
const RANGE_FOR_INTERVAL: Record< string, { from: string; to: string } > = {
	hour: { from: '2026-06-29', to: '2026-06-30' },
	day: { from: '2026-06-01', to: '2026-06-30' },
	week: { from: '2026-01-01', to: '2026-06-30' },
	month: { from: '2025-01-01', to: '2026-06-30' },
	year: { from: '2023-01-01', to: '2026-06-30' },
};

function reportParams( interval: string ): ReportParams {
	return { ...RANGE_FOR_INTERVAL[ interval ], interval } as ReportParams;
}

/** The bucket the widget asked its data hook for on the latest render. */
function requestedBucket(): string {
	const calls = mockUseTrafficChart.mock.calls;
	return calls[ calls.length - 1 ][ 1 ];
}

/** The click handler the widget handed the chart on the latest render. */
function chartClickHandler(): ( clicked: { date: Date; isComparison: boolean } ) => void {
	const calls = mockMetricTabsChart.mock.calls;
	return calls[ calls.length - 1 ][ 0 ].onDatumClick;
}

/** The `chartType` the widget handed the chart on the latest render. */
function drawnChartType(): string {
	const calls = mockMetricTabsChart.mock.calls;
	return calls[ calls.length - 1 ][ 0 ].chartType;
}

beforeEach( () => {
	jest.useFakeTimers();
	window.JetpackScriptData = {
		...originalScriptData,
		site: {
			...originalScriptData?.site,
			admin_url: 'https://example.com/blog/wp-admin/',
			wpcom: { blog_id: 123 },
		},
	} as typeof window.JetpackScriptData;
	queryClient.clear();
	window.localStorage.clear();
	mockApiFetch.mockReset();
	mockMetricTabsChart.mockClear();
	mockUseTrafficChart.mockReset();
	mockUseTrafficChart.mockReturnValue( {
		metrics: [
			{
				key: 'views',
				label: 'Views',
				value: 10,
				current: [ { date: new Date( '2026-05-01' ), value: 10 } ],
			},
		],
		isLoading: false,
		isFetching: false,
		isError: false,
		error: null,
		csvIsError: false,
		csvIsPlaceholderData: false,
		timezone: 'UTC',
		refetch: jest.fn(),
	} );
} );

afterEach( () => {
	window.JetpackScriptData = originalScriptData;
	jest.useRealTimers();
} );

describe( 'TrafficChart chart type', () => {
	it( 'draws bars by default', () => {
		render( <TrafficChartRender attributes={ { reportParams: reportParams( 'day' ) } } /> );

		expect( drawnChartType() ).toBe( 'bar' );
	} );
} );

describe( 'TrafficChart inherited Stats v1 choice', () => {
	const attributes = { reportParams: reportParams( 'day' ) };

	it( 'draws the chart type Stats v1 saved, without writing it to the layout', () => {
		window.localStorage.setItem( V1_KEY, 'line' );
		const setAttributes = jest.fn();

		render( <TrafficChartRender attributes={ attributes } setAttributes={ setAttributes } /> );

		expect( drawnChartType() ).toBe( 'line' );
		expect( setAttributes ).not.toHaveBeenCalled();
		expect( window.localStorage.getItem( V1_KEY ) ).toBe( 'line' );
	} );

	it( 'lets a chart type set on the widget win, and copies it where Stats v1 keeps it', () => {
		window.localStorage.setItem( V1_KEY, 'line' );

		render( <TrafficChartRender attributes={ { ...attributes, chartType: 'bar' } } /> );

		expect( drawnChartType() ).toBe( 'bar' );
		expect( window.localStorage.getItem( V1_KEY ) ).toBe( 'bar' );
	} );

	it( 'ignores a saved value that is not a chart type', () => {
		window.localStorage.setItem( V1_KEY, 'pie' );

		render( <TrafficChartRender attributes={ attributes } /> );

		expect( drawnChartType() ).toBe( 'bar' );
	} );

	it( 'ignores a choice saved for a different site', () => {
		window.localStorage.setItem( 'jetpack_stats_chart_type_999', 'line' );

		render( <TrafficChartRender attributes={ attributes } /> );

		expect( drawnChartType() ).toBe( 'bar' );
	} );

	it( 'falls back to the default when the site id is unknown', () => {
		window.JetpackScriptData = undefined as unknown as typeof window.JetpackScriptData;
		window.localStorage.setItem( V1_KEY, 'line' );

		render( <TrafficChartRender attributes={ attributes } /> );

		expect( drawnChartType() ).toBe( 'bar' );
	} );

	it( 'falls back to the default when browser storage cannot be read', () => {
		jest.spyOn( Storage.prototype, 'getItem' ).mockImplementation( () => {
			throw new Error( 'blocked' );
		} );

		render( <TrafficChartRender attributes={ attributes } /> );

		expect( drawnChartType() ).toBe( 'bar' );
		jest.restoreAllMocks();
	} );
} );

describe( 'Traffic chart type switch', () => {
	function chartTypeSwitchValue( item: { chartType?: 'line' | 'bar' } ) {
		const field = widget.attributes.find( attribute => attribute.id === 'chartType' );
		return ( field as unknown as { getValue: ( args: { item: object } ) => unknown } ).getValue( {
			item,
		} );
	}

	it( 'shows bars when nothing is saved', () => {
		expect( chartTypeSwitchValue( {} ) ).toBe( 'bar' );
	} );

	it( 'shows a saved choice', () => {
		expect( chartTypeSwitchValue( { chartType: 'line' } ) ).toBe( 'line' );
	} );

	it( 'shows the choice Stats v1 saved when nothing is saved here', () => {
		window.localStorage.setItem( V1_KEY, 'line' );

		expect( chartTypeSwitchValue( {} ) ).toBe( 'line' );
	} );

	function switchChartType( value: 'line' | 'bar' ) {
		const field = widget.attributes.find( attribute => attribute.id === 'chartType' );
		return (
			field as unknown as { setValue: ( args: { item: object; value: string } ) => unknown }
		 ).setValue( { item: {}, value } );
	}

	it( 'saves a choice where Stats v1 keeps it, as well as on the widget, and announces it', () => {
		// Records what a listener reads, so announcing before saving would hand it the old value.
		const seen: Array< string | null > = [];
		const onChange = () => seen.push( window.localStorage.getItem( V1_KEY ) );
		window.addEventListener( 'jetpack-stats-chart-type-change', onChange );

		expect( switchChartType( 'line' ) ).toEqual( { chartType: 'line' } );
		window.removeEventListener( 'jetpack-stats-chart-type-change', onChange );
		expect( seen ).toEqual( [ 'line' ] );
		expect( window.localStorage.getItem( V1_KEY ) ).toBe( 'line' );

		expect( switchChartType( 'bar' ) ).toEqual( { chartType: 'bar' } );
		expect( window.localStorage.getItem( V1_KEY ) ).toBe( 'bar' );
	} );

	it( 'saves a choice on the widget alone when the site id is unknown', () => {
		window.JetpackScriptData = undefined as unknown as typeof window.JetpackScriptData;

		expect( switchChartType( 'line' ) ).toEqual( { chartType: 'line' } );
		expect( window.localStorage ).toHaveLength( 0 );
	} );

	it( 'saves a choice on the widget alone when browser storage cannot be written', () => {
		jest.spyOn( Storage.prototype, 'setItem' ).mockImplementation( () => {
			throw new Error( 'blocked' );
		} );

		expect( switchChartType( 'line' ) ).toEqual( { chartType: 'line' } );
		jest.restoreAllMocks();
	} );
} );

describe( 'Traffic chart interval menu', () => {
	afterEach( () => setMockRouteSearch( {} ) );

	it( 'follows the chart type over a saved day on a year', () => {
		setMockRouteSearch( { preset: 'last-12-months' } );
		const field = widget.attributes.find( attribute => attribute.id === 'chartInterval' );
		const Menu = field?.Edit as unknown as ComponentType< {
			data: TrafficChartAttributes;
			field: typeof field;
			onChange: () => void;
		} >;
		const props = { field, onChange: jest.fn() };

		const { rerender } = render(
			<Menu { ...props } data={ { chartInterval: 'day', chartType: 'line' } } />
		);
		expect( screen.getByRole( 'button', { name: 'By days' } ) ).toBeInTheDocument();

		rerender( <Menu { ...props } data={ { chartInterval: 'day', chartType: 'bar' } } /> );
		expect( screen.getByRole( 'button', { name: 'By months' } ) ).toBeInTheDocument();
	} );
} );

describe( 'TrafficChart bucket size', () => {
	it.each( [
		[ 'week', 'day' ],
		[ 'month', 'week' ],
		[ 'quarter', 'month' ],
		[ 'year', 'year' ],
	] as const )( 'draws the saved bucket: %s', ( chartInterval, range ) => {
		render(
			<TrafficChartRender attributes={ { reportParams: reportParams( range ), chartInterval } } />
		);

		expect( requestedBucket() ).toBe( chartInterval );
	} );

	it.each( [
		[ 'line', 'day' ],
		[ 'bar', 'month' ],
	] as const )( 'draws a saved day on a year as a %s chart: %s', ( chartType, expected ) => {
		const year = {
			from: '2025-07-01T00:00:00',
			to: '2026-06-30T23:59:59',
			interval: 'month',
		} as ReportParams;

		render(
			<TrafficChartRender attributes={ { reportParams: year, chartInterval: 'day', chartType } } />
		);

		expect( requestedBucket() ).toBe( expected );
	} );

	it( "draws the range's default bucket, not the page's, when none is saved", () => {
		render(
			<TrafficChartRender
				attributes={ {
					reportParams: { ...RANGE_FOR_INTERVAL.day, interval: 'week' } as ReportParams,
				} }
			/>
		);

		expect( requestedBucket() ).toBe( 'day' );
	} );

	it( 'clamps a saved bucket the range rules out', () => {
		render(
			<TrafficChartRender
				attributes={ { reportParams: reportParams( 'hour' ), chartInterval: 'week' } }
			/>
		);

		expect( requestedBucket() ).toBe( 'hour' );
	} );

	it( 'draws days for a saved bucket the plan locks', () => {
		render(
			<ReportScopeProvider dateLimits={ { lockedPresetIds: [], lockedIntervals: [ 'week' ] } }>
				<TrafficChartRender
					attributes={ { reportParams: reportParams( 'day' ), chartInterval: 'week' } }
				/>
			</ReportScopeProvider>
		);

		expect( requestedBucket() ).toBe( 'day' );
	} );

	// The Group by attribute this widget used to declare (WOOA7S-1987): a saved
	// layout can still carry it, and it must not override the range's bucket.
	it( 'ignores a granularity persisted before the widget dropped the control', () => {
		const staleAttributes = {
			reportParams: reportParams( 'month' ),
			granularity: 'day',
			granularityPickedFor: 'month',
		};

		render( <TrafficChartRender attributes={ staleAttributes } /> );

		expect( requestedBucket() ).toBe( 'month' );
	} );
} );

describe( 'TrafficChart drill-down', () => {
	// A multi-year range draws in months here, so the click must open the month:
	// left to the page interval, a click on February would open the whole year.
	it( 'sets the period to the bar it drew, not the page interval', () => {
		const openPeriod = jest.fn();
		render(
			<ReportScopeProvider openPeriod={ openPeriod }>
				<TrafficChartRender attributes={ { reportParams: reportParams( 'year' ) } } />
			</ReportScopeProvider>
		);

		chartClickHandler()( { date: new Date( '2026-02-14T00:00:00.000Z' ), isComparison: false } );

		expect( openPeriod ).toHaveBeenCalledWith(
			{
				from: new Date( '2026-02-01T00:00:00.000Z' ),
				to: new Date( '2026-02-28T23:59:59.999Z' ),
			},
			{ step: 'P1M' }
		);
	} );

	it( 'opens the quarter a quarter bar drew, declared to the chart as quarters', () => {
		const openPeriod = jest.fn();
		render(
			<ReportScopeProvider openPeriod={ openPeriod }>
				<TrafficChartRender
					attributes={ { reportParams: reportParams( 'month' ), chartInterval: 'quarter' } }
				/>
			</ReportScopeProvider>
		);

		const calls = mockMetricTabsChart.mock.calls;
		expect( calls[ calls.length - 1 ][ 0 ].tickResolution ).toBe( 'quarter' );

		chartClickHandler()( { date: new Date( '2026-02-14T00:00:00.000Z' ), isComparison: false } );

		expect( openPeriod ).toHaveBeenCalledWith(
			{
				from: new Date( '2026-01-01T00:00:00.000Z' ),
				to: new Date( '2026-03-31T23:59:59.999Z' ),
			},
			{ step: 'P3M' }
		);
	} );

	it( 'cuts an edge bar to the window it drew, leaving its step to the arrows', () => {
		const openPeriod = jest.fn();
		render(
			<ReportScopeProvider openPeriod={ openPeriod }>
				<TrafficChartRender
					attributes={ {
						reportParams: { from: '2026-02-10', to: '2026-06-30' } as ReportParams,
						chartInterval: 'month',
					} }
				/>
			</ReportScopeProvider>
		);

		chartClickHandler()( { date: new Date( '2026-02-14T00:00:00.000Z' ), isComparison: false } );

		expect( openPeriod ).toHaveBeenCalledWith(
			{
				from: new Date( '2026-02-10T00:00:00.000Z' ),
				to: new Date( '2026-02-28T23:59:59.999Z' ),
			},
			{ step: undefined }
		);
	} );

	it( 'leaves hourly bars inert, as an hour has nothing smaller to open', () => {
		render(
			<ReportScopeProvider openPeriod={ jest.fn() }>
				<TrafficChartRender attributes={ { reportParams: reportParams( 'hour' ) } } />
			</ReportScopeProvider>
		);

		expect( chartClickHandler() ).toBeUndefined();
	} );

	it( 'leaves the bars inert on a surface with no period to set', () => {
		render( <TrafficChartRender attributes={ { reportParams: reportParams( 'year' ) } } /> );

		expect( chartClickHandler() ).toBeUndefined();
	} );
} );

describe( 'TrafficChart previous period', () => {
	afterEach( () => {
		mockDrawRealChart = false;
		dispatch( preferencesStore ).set(
			DASHBOARD_PREFERENCES_SCOPE,
			'trafficChartPreviousPeriod',
			undefined
		);
	} );

	it.each( [ false, true ] )(
		'starts from the saved previous period (%s) and saves a toggle',
		async saved => {
			dispatch( preferencesStore ).set(
				DASHBOARD_PREFERENCES_SCOPE,
				'trafficChartPreviousPeriod',
				saved
			);
			mockDrawRealChart = true;
			const points = ( values: number[] ) =>
				values.map( ( value, index ) => ( {
					date: new Date( Date.UTC( 2026, 5, index + 1 ) ),
					value,
				} ) );
			mockUseTrafficChart.mockReturnValue( {
				metrics: [
					{
						key: 'views',
						label: 'Views',
						value: 300,
						current: points( [ 100, 200 ] ),
						previous: points( [ 80, 120 ] ),
					},
				],
				isLoading: false,
				isFetching: false,
				isError: false,
				error: null,
				csvIsError: false,
				csvIsPlaceholderData: false,
				timezone: 'UTC',
				refetch: jest.fn(),
			} );
			const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
			render(
				<TrafficChartRender
					attributes={ {
						chartType: 'bar',
						reportParams: {
							...reportParams( 'day' ),
							compare_from: '2026-05-01',
							compare_to: '2026-05-30',
						} as ReportParams,
					} }
				/>
			);
			const legendItem = screen.getByLabelText( /^Previous period/ );

			expect( legendItem ).toHaveAttribute( 'aria-pressed', String( saved ) );
			await user.click( legendItem );

			expect(
				select( preferencesStore ).get( DASHBOARD_PREFERENCES_SCOPE, 'trafficChartPreviousPeriod' )
			).toBe( ! saved );
		}
	);
} );

describe( 'TrafficChart with an idle window', () => {
	const zeroFilled = ( key: string, label: string ) => ( {
		key,
		label,
		value: 0,
		current: [
			{ date: new Date( '2026-05-01' ), value: 0 },
			{ date: new Date( '2026-05-02' ), value: 0 },
		],
	} );

	async function renderEmptyViews( posts: unknown ) {
		mockUseTrafficChart.mockReturnValue( {
			metrics: [ zeroFilled( 'views', 'Views' ) ],
			isLoading: false,
			isFetching: false,
			isError: false,
			error: null,
			csvIsError: false,
			csvIsPlaceholderData: false,
			timezone: 'UTC',
			refetch: jest.fn(),
		} );
		mockApiFetch.mockResolvedValue( posts );

		const view = render(
			<TrafficChartRender attributes={ { reportParams: reportParams( 'day' ) } } />
		);

		await waitFor( () =>
			expect( queryClient.getQueryState( [ 'latest-post' ] )?.status ).toBe( 'success' )
		);

		const calls = mockMetricTabsChart.mock.calls;
		const { empty } = calls[ calls.length - 1 ][ 0 ];
		render( empty );
		return view;
	}

	it( 'offers Create post when an empty Views result has no published post', async () => {
		await renderEmptyViews( [] );

		expect( screen.getByRole( 'link', { name: 'Create post' } ) ).toHaveAttribute(
			'href',
			'https://example.com/blog/wp-admin/post-new.php'
		);
		expect( screen.getByText( /You haven't published any posts yet/ ) ).toBeInTheDocument();
	} );

	it( 'holds the chart and its empty message back while the published-post check is pending', async () => {
		mockUseTrafficChart.mockReturnValue( {
			metrics: [ zeroFilled( 'views', 'Views' ) ],
			isLoading: false,
			isFetching: false,
			isError: false,
			error: null,
			csvIsError: false,
			csvIsPlaceholderData: false,
			timezone: 'UTC',
			refetch: jest.fn(),
		} );
		let resolvePosts!: ( value: unknown ) => void;
		mockApiFetch.mockImplementation(
			() =>
				new Promise( resolve => {
					resolvePosts = resolve;
				} )
		);

		render( <TrafficChartRender attributes={ { reportParams: reportParams( 'day' ) } } /> );
		await waitFor( () =>
			expect( queryClient.getQueryState( [ 'latest-post' ] )?.fetchStatus ).toBe( 'fetching' )
		);

		expect( mockMetricTabsChart ).not.toHaveBeenCalled();

		await act( async () => resolvePosts( [] ) );
		await waitFor( () => expect( mockMetricTabsChart ).toHaveBeenCalled() );
	} );

	it( 'keeps Create post while the empty Views result refetches', async () => {
		const { rerender } = await renderEmptyViews( [] );
		mockUseTrafficChart.mockReturnValue( {
			metrics: [ zeroFilled( 'views', 'Views' ) ],
			isLoading: false,
			isFetching: true,
			isError: false,
			error: null,
			csvIsError: false,
			csvIsPlaceholderData: false,
			timezone: 'UTC',
			refetch: jest.fn(),
		} );

		rerender( <TrafficChartRender attributes={ { reportParams: reportParams( 'day' ) } } /> );
		const calls = mockMetricTabsChart.mock.calls;
		const { empty } = calls[ calls.length - 1 ][ 0 ];
		expect( empty.props.action?.label ).toBe( 'Create post' );
	} );

	it( 'keeps the generic message when a post has no views in the range', async () => {
		await renderEmptyViews( [ { id: 7 } ] );

		expect( screen.queryByRole( 'link', { name: 'Create post' } ) ).not.toBeInTheDocument();
		expect(
			screen.getByText( 'We couldn’t find results for this time period.' )
		).toBeInTheDocument();
	} );

	it( 'keeps the generic empty state when the published-post check fails', async () => {
		mockUseTrafficChart.mockReturnValue( {
			metrics: [ zeroFilled( 'views', 'Views' ) ],
			isLoading: false,
			isFetching: false,
			isError: false,
			error: null,
			csvIsError: false,
			csvIsPlaceholderData: false,
			timezone: 'UTC',
			refetch: jest.fn(),
		} );
		mockApiFetch.mockRejectedValue( { code: 'rest_forbidden', data: { status: 403 } } );

		render( <TrafficChartRender attributes={ { reportParams: reportParams( 'day' ) } } /> );

		await waitFor( () =>
			expect( queryClient.getQueryState( [ 'latest-post' ] )?.status ).toBe( 'error' )
		);
		const calls = mockMetricTabsChart.mock.calls;
		const { empty } = calls[ calls.length - 1 ][ 0 ];
		expect( empty.props.action ).toBeUndefined();
	} );

	it( 'does not check posts when Views has traffic', () => {
		render( <TrafficChartRender attributes={ { reportParams: reportParams( 'day' ) } } /> );
		expect( mockApiFetch ).not.toHaveBeenCalled();
	} );
} );

describe( 'TrafficChart CSV download', () => {
	const ZONE = 'Asia/Taipei';
	const day = ( date: number ) => new TZDate( 2026, 5, date, ZONE );
	const series = ( values: number[] ) =>
		values.map( ( value, index ) => ( { date: day( index + 1 ), value } ) );
	const tab = ( key: string, label: string, values: number[], previous?: number[] ) => ( {
		key,
		label,
		value: values.reduce( ( sum, value ) => sum + value, 0 ),
		current: series( values ),
		...( previous && { previous: series( previous ), previousValue: 1 } ),
	} );
	const SETTLED_STATE = {
		isLoading: false,
		isFetching: false,
		isError: false,
		error: null,
		csvIsError: false,
		csvIsPlaceholderData: false,
		timezone: ZONE,
		refetch: jest.fn(),
	};
	let downloads: ReturnType< typeof captureCsvDownloads >;

	afterEach( () => downloads?.restore() );

	async function downloadLines( interval: string ) {
		downloads = captureCsvDownloads();
		const { findDeclaredAction } = renderWithActionsHost(
			<TrafficChartRender attributes={ { reportParams: reportParams( interval ) } } />
		);
		await downloads.runAndSave( await findDeclaredAction( 'download-csv' ) );

		return { filename: downloads.files[ 0 ].filename, lines: await downloads.lines() };
	}

	it( 'saves every bucket of the four metrics in the report zone', async () => {
		mockUseTrafficChart.mockReturnValue( {
			...SETTLED_STATE,
			metrics: [
				tab( 'views', 'Views', [ 10, 0 ] ),
				tab( 'visitors', 'Visitors', [ 4, 0 ] ),
				tab( 'comments', 'Comments', [ 1, 0 ] ),
				tab( 'likes', 'Likes', [ 2, 0 ] ),
			],
		} );

		const { filename, lines } = await downloadLines( 'day' );

		expect( filename ).toBe( 'traffic-summary-2026-06-01_2026-06-30.csv' );
		expect( lines ).toEqual( [
			'"Date","Views","Visitors","Comments","Likes"',
			'"2026-06-01","10","4","1","2"',
			'"2026-06-02","0","0","0","0"',
		] );
	} );

	it( 'saves Views alone, with the hour, for hourly buckets', async () => {
		mockUseTrafficChart.mockReturnValue( {
			...SETTLED_STATE,
			metrics: [
				{
					key: 'views',
					label: 'Views',
					value: 3,
					current: [ { date: new TZDate( 2026, 5, 29, 14, ZONE ), value: 3 } ],
				},
				{ ...tab( 'visitors', 'Visitors', [] ), seriesUnavailable: 'Daily only.' },
			],
		} );

		const { lines } = await downloadLines( 'hour' );

		expect( requestedBucket() ).toBe( 'hour' );
		expect( lines ).toEqual( [ '"Date","Views"', '"2026-06-29 14:00","3"' ] );
	} );

	it.each( [
		[
			'the period has no views, though the previous one has',
			{ metrics: [ tab( 'views', 'Views', [ 0, 0 ], [ 5, 5 ] ) ] },
		],
		[
			'a refetch failed behind the rows on screen',
			{ metrics: [ tab( 'views', 'Views', [ 10, 0 ] ) ], csvIsError: true },
		],
	] )( 'offers no download when %s', ( _, state ) => {
		mockUseTrafficChart.mockReturnValue( { ...SETTLED_STATE, ...state } );

		const { declaredAction } = renderWithActionsHost(
			<TrafficChartRender attributes={ { reportParams: reportParams( 'day' ) } } />
		);

		expect( declaredAction( 'download-csv' ) ).toBeUndefined();
	} );
} );
