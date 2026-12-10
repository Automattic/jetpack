/**
 * External dependencies
 */
import {
	isStatsFeatureLocked,
	ReportScopeProvider,
	useReportScope,
	useScopeLockedIntervals,
} from '@jetpack-premium-analytics/data';
import { render, renderHook, screen } from '@testing-library/react';
/**
 * Internal dependencies
 */
import { useDateWindowNotice } from '../date-window-notice';
import { useStatsDateLimits } from '../use-stats-date-limits';
import { stage as ReportStage } from './stage';
import { useReportParams } from './use-report-params';
import type { ReactNode } from 'react';

jest.mock( '@jetpack-premium-analytics/data', () => ( {
	...jest.requireActual( '@jetpack-premium-analytics/data' ),
	AnalyticsQueryClientProvider: ( { children }: { children: ReactNode } ) => <>{ children }</>,
	isStatsFeatureLocked: jest.fn( () => false ),
} ) );

const mockUseTrackView = jest.fn();
let mockOrigin: Record< string, string > = {};

jest.mock( '@jetpack-premium-analytics/widgets-toolkit', () => ( {
	useTrackEvent: () => jest.fn(),
	useTrackView: ( ...args: unknown[] ) => mockUseTrackView( ...args ),
	trackingOrigin: jest.requireActual(
		'../../packages/widgets-toolkit/src/hooks/use-widget-tracking'
	).trackingOrigin,
	ChartsProvider: ( { children }: { children: ReactNode } ) => (
		<div data-testid="charts-provider">{ children }</div>
	),
} ) );

jest.mock( '../use-stats-date-limits', () => ( {
	useStatsDateLimits: jest.fn( () => ( { offersComparison: true } ) ),
} ) );

jest.mock( '../date-window-notice', () => ( {
	...jest.requireActual( '../date-window-notice' ),
	useDateWindowNotice: jest.fn(),
} ) );

jest.mock( './locked-report-page', () => ( {
	LockedReportPage: ( { feature }: { feature: string } ) => <span>{ `locked: ${ feature }` }</span>,
} ) );

jest.mock( '@wordpress/route', () => ( {
	useParams: () => ( { report: 'posts' } ),
	useSearch: () => ( {
		from: '2026-06-01T00:00:00+00:00',
		to: '2026-06-30T23:59:59+00:00',
		interval: 'day',
		preset: 'custom',
		comp: '1',
		compare_from: '2026-05-02T00:00:00+00:00',
		compare_to: '2026-05-31T23:59:59+00:00',
		compare_preset: 'previous-period',
		...mockOrigin,
	} ),
} ) );

/**
 * Reads the scope from where a report page renders.
 *
 * @return The declared scope, as text.
 */
function MockScopeProbe() {
	const { offersComparison } = useReportScope();
	const lockedIntervals = useScopeLockedIntervals();

	return (
		<>
			<span>{ offersComparison ? 'offers comparison' : 'no comparison' }</span>
			<span>{ `locked: ${ lockedIntervals.join( ',' ) || 'none' }` }</span>
		</>
	);
}

const mockGetReportPage = jest.fn< typeof MockScopeProbe, [ string ] >( () => MockScopeProbe );
const mockGetReportDefinition = jest.fn( () => ( { id: 'mock' } ) as Record< string, unknown > );

jest.mock( './registry', () => ( {
	getReportDefinition: () => mockGetReportDefinition(),
} ) );

jest.mock( './report-pages', () => ( {
	getReportPage: ( id: string ) => mockGetReportPage( id ),
} ) );

describe( 'Report stage report scope', () => {
	afterEach( () => {
		jest.mocked( isStatsFeatureLocked ).mockReturnValue( false );
		jest.mocked( useStatsDateLimits ).mockReturnValue( { offersComparison: true } );
		mockGetReportDefinition.mockReturnValue( { id: 'mock' } );
		mockGetReportPage.mockClear();
		mockOrigin = {};
		delete window.JetpackScriptData;
	} );

	it( 'records the report view with its tab and the dashboard tab it was opened from', () => {
		mockOrigin = { section: 'by-bot', ds: 'ai' };
		mockGetReportDefinition.mockReturnValue( { id: 'ai-companies' } );

		render( <ReportStage /> );

		expect( mockUseTrackView ).toHaveBeenLastCalledWith(
			'jetpack_premium_analytics_page_view',
			'ai-companies:by-bot',
			{ surface: 'ai-companies_report', section: 'by-bot', from: 'ai' }
		);
	} );

	it( 'records the tab a report shows when the URL names none', () => {
		mockGetReportDefinition.mockReturnValue( {
			id: 'posts',
			resolveSection: ( value?: string ) => value ?? 'posts-pages',
		} );

		render( <ReportStage /> );

		expect( mockUseTrackView ).toHaveBeenLastCalledWith(
			'jetpack_premium_analytics_page_view',
			'posts:posts-pages',
			expect.objectContaining( { surface: 'posts_report', section: 'posts-pages' } )
		);
	} );

	it( 'shows the locked page instead of rendering a report the plan lacks', async () => {
		jest.mocked( isStatsFeatureLocked ).mockReturnValue( true );
		mockGetReportDefinition.mockReturnValue( {
			id: 'mock',
			feature: 'utm',
			getLabel: () => 'UTM',
		} );

		render( <ReportStage /> );

		await expect( screen.findByText( 'locked: utm' ) ).resolves.toBeInTheDocument();
		expect( mockGetReportPage ).not.toHaveBeenCalled();
	} );

	it( 'renders the report inside the charts provider, with no comparison', async () => {
		render( <ReportStage /> );

		const provider = await screen.findByTestId( 'charts-provider' );

		expect( provider ).toContainElement( await screen.findByText( 'no comparison' ) );
	} );

	it( 'selects the registered page by the report definition id', () => {
		render( <ReportStage /> );

		expect( screen.getByText( 'no comparison' ) ).toBeInTheDocument();
		expect( mockGetReportPage ).toHaveBeenCalledWith( 'mock' );
	} );

	it.each( [
		[ 'traffic', true ],
		[ 'ads', false ],
	] )( 'follows the plan’s date limits on a %s report: %p', async ( section, isLimited ) => {
		window.JetpackScriptData = {
			premium_analytics: { plan_date_limited_sections: [ 'traffic' ] },
		} as typeof window.JetpackScriptData;
		mockGetReportDefinition.mockReturnValue( { id: 'mock', dashboardSection: section } );
		jest.mocked( useStatsDateLimits ).mockImplementation( limited =>
			limited
				? {
						offersComparison: true,
						dateLimits: { lockedPresetIds: [], lockedIntervals: [ 'week' ] },
					}
				: { offersComparison: true }
		);

		render( <ReportStage /> );

		await expect(
			screen.findByText( `locked: ${ isLimited ? 'week' : 'none' }` )
		).resolves.toBeInTheDocument();
		expect( useDateWindowNotice ).toHaveBeenCalled();
	} );
} );

describe( 'useReportParams', () => {
	/*
	 * A report offers no comparison control and its header names no compared
	 * period, so a delta in the table would have no baseline the reader can see.
	 */
	it( 'drops the comparison the URL carries in and keeps the window', () => {
		const { result } = renderHook( () => useReportParams(), {
			wrapper: ( { children } ) => (
				<ReportScopeProvider offersComparison={ false }>{ children }</ReportScopeProvider>
			),
		} );

		expect( result.current ).not.toHaveProperty( 'comp' );
		expect( result.current ).toMatchObject( {
			from: '2026-06-01T00:00:00+00:00',
			to: '2026-06-30T23:59:59+00:00',
			interval: 'day',
		} );
	} );

	// Guards the hook against re-hardcoding the strip: the surface decides, so a
	// surface that offers a comparison must get one.
	it( 'keeps the comparison where the surface offers one', () => {
		const { result } = renderHook( () => useReportParams() );

		expect( result.current ).toMatchObject( {
			comp: '1',
			compare_from: '2026-05-02T00:00:00+00:00',
		} );
	} );
} );
