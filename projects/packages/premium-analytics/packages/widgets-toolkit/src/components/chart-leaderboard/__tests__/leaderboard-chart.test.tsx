/**
 * External dependencies
 */
import analytics from '@automattic/jetpack-analytics';
import { GlobalChartsProvider } from '@jetpack-premium-analytics/externals';
import { act, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
/**
 * Internal dependencies
 */
import { DashboardSectionProvider } from '../../../hooks/use-dashboard-origin-search';
import { TrackedWidgetProvider } from '../../../hooks/use-widget-tracking';
import { LeaderboardChart, type LeaderboardChartData } from '../leaderboard-chart';
import { buildLeaderboardRow } from '../leaderboard-row';
import type { ComponentProps } from 'react';

// The shared stub empties every stylesheet; the warning color is only observable through this.
jest.mock( '../leaderboard-chart.module.scss', () => ( { alarmFigure: 'alarmFigure' } ) );

const DATA: LeaderboardChartData = [
	{ id: 'seo', label: 'The Ultimate Guide to SEO', currentValue: 4186 },
	{ id: 'hello', label: 'Hello world!', currentValue: 734 },
];

const COMPACT = { type: 'number' as const, options: { useMultipliers: true, decimals: 0 } };

const renderChart = ( props: Partial< ComponentProps< typeof LeaderboardChart > > = {} ) =>
	render(
		<GlobalChartsProvider>
			<LeaderboardChart data={ DATA } dataFormat={ COMPACT } withOverlayLabel { ...props } />
		</GlobalChartsProvider>
	);

describe( 'LeaderboardChart', () => {
	beforeEach( () => {
		jest.useFakeTimers();
	} );

	afterEach( () => {
		jest.useRealTimers();
	} );

	it( 'records a drill-down and a followed link with the widget type and the tab it sits on', async () => {
		const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
		const recordEvent = jest.spyOn( analytics.tracks, 'recordEvent' ).mockImplementation();
		const stayOnPage = ( event: Event ) => event.preventDefault();
		document.addEventListener( 'click', stayOnPage );
		const drillDown = jest.fn();
		const data: LeaderboardChartData = [
			{
				id: 'google',
				currentValue: 10,
				...buildLeaderboardRow( {
					label: 'Google',
					media: { kind: 'none' },
					action: { kind: 'drillDown', onClick: drillDown, ariaLabel: 'View Google' },
				} ),
			},
			{
				id: 'hello',
				currentValue: 5,
				...buildLeaderboardRow( {
					label: 'Hello world',
					media: { kind: 'none' },
					action: { kind: 'link', href: '/hello-world/' },
				} ),
			},
		];
		render(
			<GlobalChartsProvider>
				<DashboardSectionProvider section="traffic">
					<TrackedWidgetProvider widgetType="jpa/referrers">
						<LeaderboardChart data={ data } dataFormat={ COMPACT } />
					</TrackedWidgetProvider>
				</DashboardSectionProvider>
			</GlobalChartsProvider>
		);

		const link = screen.getByRole( 'link', { name: /Hello world/ } );
		await user.click( link );
		await user.pointer( [ { keys: '[MouseMiddle]', target: link } ] );
		await user.pointer( [ { keys: '[MouseRight]', target: link } ] );
		await user.click( screen.getByRole( 'button', { name: 'View Google' } ) );

		const where = { widget_type: 'jpa/referrers', surface: 'dashboard', section: 'traffic' };
		const linkClick = [
			'jetpack_premium_analytics_widget_link_click',
			{ ...where, destination: 'site' },
		];
		expect( recordEvent.mock.calls ).toEqual( [
			linkClick,
			linkClick,
			[ 'jetpack_premium_analytics_widget_drill_down', where ],
		] );
		expect( drillDown ).toHaveBeenCalledTimes( 1 );
		document.removeEventListener( 'click', stayOnPage );
		recordEvent.mockRestore();
	} );

	it( 'names the rows and the metric above the values', () => {
		renderChart( { columns: { label: 'Pages', metric: 'views' } } );

		expect( screen.getByText( 'Pages' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Views' ) ).toBeInTheDocument();
	} );

	it( 'restores an abbreviated value with its unit', async () => {
		const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
		renderChart( { columns: { label: 'Pages', metric: 'views' } } );

		await user.hover( screen.getByText( '4.2K' ) );
		await act( () => jest.runAllTimersAsync() );

		expect( screen.getByTestId( 'abbreviated-value-tooltip' ) ).toHaveTextContent( '4,186 views' );
	} );

	it.each( [
		[ 'clamps negative bars under an overlay label', true, 0 ],
		[ 'diverges negative bars beside a label', false, 3 ],
	] )( '%s', ( _, withOverlayLabel, divergingRows ) => {
		renderChart( {
			data: [ ...DATA, { id: 'refunds', label: 'Refunded', currentValue: -300 } ],
			withOverlayLabel,
		} );

		expect( screen.queryAllByTestId( 'leaderboard-chart-diverging-row' ) ).toHaveLength(
			divergingRows
		);
	} );

	it( 'names a further figure above its column and warns with a blocked count above zero', () => {
		renderChart( {
			data: [
				{
					id: 'google',
					label: 'Google',
					currentValue: 3200,
					figures: { blocked: { value: 62 }, comments: { value: 7 } },
				},
				{ id: 'meta', label: 'Meta', currentValue: 1900, figures: { blocked: { value: 0 } } },
			],
			columns: { label: 'Companies', metric: 'crawl-requests', figures: [ 'blocked', 'comments' ] },
		} );

		// The chart also reads the column's name out before each figure, so the header is the shown one.
		expect(
			screen.getByText( 'Blocked', { selector: 'span:not([data-visually-hidden])' } )
		).toBeInTheDocument();
		const blocked = screen.getByText( '62' );
		const none = screen.getByText( '0' );
		const comments = screen.getByText( '7' );
		// eslint-disable-next-line testing-library/no-node-access -- the color sits on the figure's own wrapper, which has no role.
		expect( blocked.closest( '.alarmFigure' ) ).not.toBeNull();
		// eslint-disable-next-line testing-library/no-node-access -- same wrapper, a zero stays in the default color.
		expect( none.closest( '.alarmFigure' ) ).toBeNull();
		// eslint-disable-next-line testing-library/no-node-access -- same wrapper, only a blocked count warns.
		expect( comments.closest( '.alarmFigure' ) ).toBeNull();
	} );

	it( 'draws no header without columns', () => {
		renderChart();

		expect( screen.queryByText( 'Views' ) ).not.toBeInTheDocument();
		expect( screen.getByText( '4,186' ) ).toBeInTheDocument();
	} );
} );
