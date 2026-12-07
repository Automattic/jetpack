/**
 * External dependencies
 */
import { getScriptData } from '@automattic/jetpack-script-data';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
/**
 * Internal dependencies
 */
import {
	getMockRouteLinkUrl,
	setMockRoutePath,
	setMockRouteSearch,
} from '../../../../../../tests/js/route-test-utils';
import { resetPromoDismissalForTesting } from '../../../hooks';
import { DashboardSectionProvider } from '../../../hooks/use-dashboard-origin-search';
import { StatsOptionsMenu } from '../stats-options-menu';

jest.mock(
	'@automattic/jetpack-analytics',
	() => jest.requireActual( '../../../../../../tests/js/analytics-test-utils' ).mockJetpackAnalytics
);
jest.mock(
	'@automattic/jetpack-script-data',
	() =>
		jest.requireActual( '../../../../../../tests/js/script-data-test-utils' ).mockJetpackScriptData
);
jest.mock(
	'@wordpress/route',
	() => jest.requireActual( '../../../../../../tests/js/route-test-utils' ).mockWordPressRoute
);

const WITH_SETTINGS = {
	premium_analytics: { stats_settings: { roles: [], features_url: null } },
} as ReturnType< typeof getScriptData >;

const TABS = {
	scope: 'jetpack-premium-analytics/test',
	items: [
		{ slug: 'traffic', label: 'Traffic' },
		{ slug: 'insights', label: 'Insights' },
	],
};

describe( 'stats-options-menu Settings entry', () => {
	beforeEach( () => {
		jest.useFakeTimers();
		jest.clearAllMocks();
		resetPromoDismissalForTesting();
		setMockRouteSearch();
		setMockRoutePath();
	} );

	afterEach( () => {
		jest.useRealTimers();
	} );

	it( 'links to the Settings page, with the report window and the tab to return to', async () => {
		jest.mocked( getScriptData ).mockReturnValue( WITH_SETTINGS );
		setMockRouteSearch( { preset: 'last-30-days', section: 'traffic' } );
		const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );

		render(
			<DashboardSectionProvider section="traffic">
				<StatsOptionsMenu />
			</DashboardSectionProvider>
		);
		await user.click( screen.getByRole( 'button', { name: 'Stats options' } ) );

		const url = getMockRouteLinkUrl( await screen.findByRole( 'menuitem', { name: 'Settings' } ) );
		expect( url.pathname ).toBe( '/settings' );
		expect( url.searchParams.get( 'preset' ) ).toBe( 'last-30-days' );
		expect( url.searchParams.get( 'ds' ) ).toBe( 'traffic' );
		expect( url.searchParams.has( 'section' ) ).toBe( false );
	} );

	it( 'renders the promo item with its CTA label after Settings', async () => {
		jest.mocked( getScriptData ).mockReturnValue( {
			premium_analytics: {
				...WITH_SETTINGS?.premium_analytics,
				promos: [
					{
						slug: 'acme/offer',
						placement: 'options-menu',
						target: null,
						order: 10,
						title: 'Grow with Acme',
						description: 'Reach more readers.',
						cta_label: 'Try Acme',
						cta_url: 'https://example.com/acme',
						cta_variant: 'primary',
						dismissible: false,
						snooze_days: 0,
						render_module: null,
					},
				],
			},
		} as ReturnType< typeof getScriptData > );
		const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );

		render( <StatsOptionsMenu /> );
		await user.click( screen.getByRole( 'button', { name: 'Stats options' } ) );

		const items = await screen.findAllByRole( 'menuitem' );
		expect( items.slice( 0, 2 ).map( item => item.textContent ) ).toEqual( [
			'Settings',
			'Try Acme',
		] );
	} );

	it.each( [
		{ where: 'on the Settings page', path: '/settings', isSiteConnected: true },
		{ where: 'on a site that is not connected', path: '/connect', isSiteConnected: false },
	] )( 'is disabled $where', async ( { path, isSiteConnected } ) => {
		jest.mocked( getScriptData ).mockReturnValue( WITH_SETTINGS );
		setMockRoutePath( path );
		const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );

		render( <StatsOptionsMenu isSiteConnected={ isSiteConnected } /> );
		await user.click( screen.getByRole( 'button', { name: 'Stats options' } ) );

		const settings = await screen.findByRole( 'menuitem', { name: 'Settings' } );
		expect( settings ).toHaveAttribute( 'aria-disabled', 'true' );
		expect( settings ).not.toHaveAttribute( 'href' );
	} );

	it.each( [
		{ name: 'sits apart from the entries above it', onCustomize: () => {}, above: 1 },
		{ name: 'sits apart from Arrange tabs alone', tabs: TABS, above: 1 },
		{ name: 'has no separator above it as the first entry', onCustomize: undefined, above: 0 },
	] )( '$name', async ( { onCustomize, tabs, above } ) => {
		jest.mocked( getScriptData ).mockReturnValue( WITH_SETTINGS );
		const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );

		render( <StatsOptionsMenu onCustomize={ onCustomize } tabs={ tabs } /> );
		await user.click( screen.getByRole( 'button', { name: 'Stats options' } ) );

		const settings = await screen.findByRole( 'menuitem', { name: 'Settings' } );
		const separatorsAbove = screen
			.queryAllByRole( 'separator' )
			.filter(
				separator =>
					separator.compareDocumentPosition( settings ) === Node.DOCUMENT_POSITION_FOLLOWING
			);

		expect( separatorsAbove ).toHaveLength( above );
	} );

	it( 'is absent where the site hands the user no Stats settings', async () => {
		jest.mocked( getScriptData ).mockReturnValue( {} as ReturnType< typeof getScriptData > );
		const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );

		render( <StatsOptionsMenu /> );
		await user.click( screen.getByRole( 'button', { name: 'Stats options' } ) );

		await expect(
			screen.findByRole( 'menuitem', { name: 'Any feedback?' } )
		).resolves.toBeInTheDocument();
		expect( screen.queryByRole( 'menuitem', { name: 'Settings' } ) ).not.toBeInTheDocument();
	} );
} );
