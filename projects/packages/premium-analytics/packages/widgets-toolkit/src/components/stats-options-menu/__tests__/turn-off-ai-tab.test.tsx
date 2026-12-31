/**
 * External dependencies
 */
import analytics from '@automattic/jetpack-analytics';
import { getScriptData } from '@automattic/jetpack-script-data';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
/**
 * Internal dependencies
 */
import { resetPromoDismissalForTesting } from '../../../hooks';
import { DashboardSectionProvider } from '../../../hooks/use-dashboard-origin-search';
import { resetTracksIdentityForTesting } from '../../../hooks/use-track-event';
import { reloadPage } from '../reload-page';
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
jest.mock( '@wordpress/api-fetch', () => jest.fn() );
jest.mock( '../reload-page' );

const recordEvent = jest.mocked( analytics.tracks.recordEvent );

const withFields = ( fields: string[] ) =>
	( {
		premium_analytics: { stats_settings: { fields, roles: [], features_url: null } },
	} ) as ReturnType< typeof getScriptData >;

/**
 * Renders the menu on a dashboard tab and opens it.
 *
 * @param section       - The tab the menu sits on.
 * @param isCustomizing - Whether the layout is being customized.
 * @return The `userEvent` session.
 */
async function openMenu( section: string, isCustomizing = false ) {
	const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
	render(
		<DashboardSectionProvider section={ section }>
			<StatsOptionsMenu isCustomizing={ isCustomizing } />
		</DashboardSectionProvider>
	);
	await user.click( screen.getByRole( 'button', { name: 'Stats options' } ) );
	await expect(
		screen.findByRole( 'menuitem', { name: 'Settings' } )
	).resolves.toBeInTheDocument();
	return user;
}

/**
 * Picks Turn off AI tab on the AI tab and confirms it.
 *
 * @return The `userEvent` session.
 */
async function confirmTurnOff() {
	const user = await openMenu( 'ai' );
	await user.click( screen.getByRole( 'menuitem', { name: 'Turn off AI tab' } ) );
	await user.click(
		within( screen.getByRole( 'dialog', { name: 'Turn off the AI tab?' } ) ).getByRole( 'button', {
			name: 'Turn it off',
		} )
	);
	return user;
}

describe( 'stats-options-menu Turn off AI tab', () => {
	beforeEach( () => {
		jest.useFakeTimers();
		jest.clearAllMocks();
		resetTracksIdentityForTesting();
		resetPromoDismissalForTesting();
		jest.mocked( getScriptData ).mockReturnValue( withFields( [ 'admin_bar', 'ai_tab' ] ) );
		jest.mocked( apiFetch ).mockResolvedValue( { jetpack_premium_analytics_ai_tab: false } );
	} );

	afterEach( () => {
		jest.useRealTimers();
	} );

	it.each( [
		{ where: 'on the AI tab of a site that offers the setting', section: 'ai', offered: true },
		{ where: 'on another tab', section: 'traffic', offered: false },
		{
			where: 'where the site does not offer the setting',
			section: 'ai',
			offered: false,
			fields: [ 'admin_bar' ],
		},
		{
			where: 'while the layout is being customized',
			section: 'ai',
			offered: false,
			isCustomizing: true,
		},
	] )( 'is on offer only $where', async ( { section, offered, fields, isCustomizing } ) => {
		if ( fields ) {
			jest.mocked( getScriptData ).mockReturnValue( withFields( fields ) );
		}
		await openMenu( section, isCustomizing );

		expect( !! screen.queryByRole( 'menuitem', { name: 'Turn off AI tab' } ) ).toBe( offered );
	} );

	it( 'writes the setting off, reports it, then reloads the page', async () => {
		await confirmTurnOff();

		await waitFor( () => expect( reloadPage ).toHaveBeenCalledTimes( 1 ) );
		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/wp/v2/settings',
			method: 'POST',
			data: { jetpack_premium_analytics_ai_tab: false },
		} );
		expect( recordEvent ).toHaveBeenCalledWith(
			'jetpack_premium_analytics_settings_changed',
			expect.objectContaining( { setting: 'ai_tab', enabled: false, source: 'menu' } )
		);
	} );

	it( 'stays open on Escape while the write is pending', async () => {
		jest.mocked( apiFetch ).mockReturnValue( new Promise( () => {} ) );
		const user = await openMenu( 'ai' );
		await user.click( screen.getByRole( 'menuitem', { name: 'Turn off AI tab' } ) );
		const dialog = screen.getByRole( 'dialog', { name: 'Turn off the AI tab?' } );

		await user.click( within( dialog ).getByRole( 'button', { name: 'Turn it off' } ) );
		await user.keyboard( '{Escape}' );

		expect( screen.getByRole( 'dialog', { name: 'Turn off the AI tab?' } ) ).toBeInTheDocument();
	} );

	it( 'stays on the page when the site does not store the setting', async () => {
		const error = jest.spyOn( console, 'error' ).mockImplementation( () => {} );
		// The route drops a setting it does not know and still answers 200.
		jest.mocked( apiFetch ).mockResolvedValue( {} );
		await confirmTurnOff();

		const dialog = screen.getByRole( 'dialog', { name: 'Turn off the AI tab?' } );
		await expect(
			within( dialog ).findByText( "We couldn't turn it off. Please try again." )
		).resolves.toBeInTheDocument();
		// Once in the notice, once in the live region `speak()` fills.
		expect( screen.getAllByText( "We couldn't turn it off. Please try again." ) ).toHaveLength( 2 );
		expect( screen.getByRole( 'button', { name: 'Turn it off' } ) ).toBeEnabled();
		expect( reloadPage ).not.toHaveBeenCalled();
		expect( recordEvent ).not.toHaveBeenCalledWith(
			'jetpack_premium_analytics_settings_changed',
			expect.anything()
		);
		error.mockRestore();
	} );
} );
