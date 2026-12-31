/**
 * External dependencies
 */
import jetpackAnalytics from '@automattic/jetpack-analytics';
import { getScriptData, isWpcomPlatformSite } from '@automattic/jetpack-script-data';
import { act, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useCallback, useState } from 'react';
/**
 * Internal dependencies
 */
import {
	historyWindowNoticeHoldsUpgrade,
	HistoryWindowNotice,
	resetHistoryWindowNoticeForTesting,
} from './history-window-notice';

jest.mock(
	'@automattic/jetpack-script-data',
	() => jest.requireActual( '../../../../tests/js/script-data-test-utils' ).mockJetpackScriptData
);
jest.mock(
	'@automattic/jetpack-analytics',
	() => jest.requireActual( '../../../../tests/js/analytics-test-utils' ).mockJetpackAnalytics
);
jest.mock(
	'@wordpress/route',
	() => jest.requireActual( '../../../../tests/js/route-test-utils' ).mockWordPressRoute
);

const recordEvent = jest.mocked( jetpackAnalytics.tracks.recordEvent );
const BEFORE_WINDOW = new Date( '2026-01-01T00:00:00Z' );
const INSIDE_WINDOW = new Date( '2026-01-20T00:00:00Z' );
const COPY =
	'Free plans include the last 30 days of traffic. Upgrade to Jetpack Stats for full history.';

/**
 * Seeds the plan gates with a history window.
 *
 * @param earliestDate - The window's first day, or null for full history.
 */
function givenHistoryWindow( earliestDate: string | null ) {
	jest.mocked( getScriptData ).mockReturnValue( {
		premium_analytics: {
			plan_gates: { history_window: earliestDate ? { earliest_date: earliestDate } : null },
		},
	} as unknown as ReturnType< typeof getScriptData > );
}

describe( 'HistoryWindowNotice', () => {
	beforeEach( () => {
		resetHistoryWindowNoticeForTesting();
		recordEvent.mockClear();
		jest.mocked( isWpcomPlatformSite ).mockReturnValue( false );
		document.addEventListener( 'click', event => event.preventDefault() );
	} );

	it( 'offers Upgrade and the last 30 days, and stays dismissed for the page load', async () => {
		givenHistoryWindow( '2026-01-10' );
		const onViewRecent = jest.fn();
		const { unmount } = render(
			<HistoryWindowNotice from={ BEFORE_WINDOW } onViewRecent={ onViewRecent } />
		);

		await userEvent.click( screen.getByRole( 'link', { name: 'Upgrade' } ) );
		await userEvent.click( screen.getByRole( 'button', { name: 'View last 30 days' } ) );

		expect( recordEvent ).toHaveBeenCalledWith( 'jetpack_premium_analytics_plan_upgrade_click', {
			feature: 'history',
			source: 'history_banner',
		} );
		expect( onViewRecent ).toHaveBeenCalledTimes( 1 );

		await userEvent.click( screen.getByRole( 'button', { name: 'Dismiss' } ) );
		expect( recordEvent.mock.calls.map( ( [ name ] ) => name ) ).toEqual( [
			'jetpack_premium_analytics_history_banner_view',
			'jetpack_premium_analytics_plan_upgrade_click',
			'jetpack_premium_analytics_history_banner_dismiss',
		] );
		unmount();
		render( <HistoryWindowNotice from={ BEFORE_WINDOW } onViewRecent={ onViewRecent } /> );

		expect( screen.queryByText( COPY ) ).not.toBeInTheDocument();
	} );

	it( 'explains a comparison before the window without offering the last 30 days', () => {
		givenHistoryWindow( '2026-01-10' );

		expect( historyWindowNoticeHoldsUpgrade( INSIDE_WINDOW, BEFORE_WINDOW ) ).toBe( true );

		render(
			<HistoryWindowNotice
				from={ INSIDE_WINDOW }
				compareFrom={ BEFORE_WINDOW }
				onViewRecent={ jest.fn() }
			/>
		);

		expect(
			screen.getByText(
				'Free plans include the last 30 days of traffic, so comparisons with earlier periods are hidden. Upgrade to Jetpack Stats for full history.'
			)
		).toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: 'Upgrade' } ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'button', { name: 'View last 30 days' } ) ).not.toBeInTheDocument();
		expect( recordEvent ).toHaveBeenCalledWith( 'jetpack_premium_analytics_history_banner_view', {
			reason: 'comparison',
		} );
	} );

	it( 'holds the upgrade prompt while it applies, and for the rest of the load once shown', () => {
		givenHistoryWindow( '2026-01-10' );

		expect( historyWindowNoticeHoldsUpgrade( INSIDE_WINDOW ) ).toBe( false );
		expect( historyWindowNoticeHoldsUpgrade( BEFORE_WINDOW ) ).toBe( true );

		render( <HistoryWindowNotice from={ BEFORE_WINDOW } onViewRecent={ jest.fn() } /> );

		expect( historyWindowNoticeHoldsUpgrade( INSIDE_WINDOW ) ).toBe( true );
	} );

	it.each( [ 'View last 30 days', 'Dismiss' ] )(
		'keeps focus in the surrounding region when %s closes it from the keyboard',
		async name => {
			givenHistoryWindow( '2026-01-10' );
			const user = userEvent.setup();
			/**
			 * The notice inside a region, closing once the reader moves to the last 30 days.
			 *
			 * @return The region.
			 */
			function Region() {
				const [ from, setFrom ] = useState( BEFORE_WINDOW );
				const viewRecent = useCallback( () => setFrom( INSIDE_WINDOW ), [] );
				return (
					<section aria-label="Traffic">
						<HistoryWindowNotice from={ from } onViewRecent={ viewRecent } />
					</section>
				);
			}
			render( <Region /> );

			act( () => screen.getByRole( 'button', { name } ).focus() );
			await user.keyboard( '{Enter}' );

			expect( screen.queryByText( COPY ) ).not.toBeInTheDocument();
			expect( screen.getByRole( 'region', { name: 'Traffic' } ) ).toHaveFocus();
		}
	);

	it.each( [
		[ 'a range inside the window', '2026-01-01', BEFORE_WINDOW, undefined ],
		[ 'a comparison inside the window', '2026-01-01', INSIDE_WINDOW, BEFORE_WINDOW ],
		[ 'full history', null, BEFORE_WINDOW, BEFORE_WINDOW ],
	] )( 'shows nothing for %s', ( _, earliestDate, from, compareFrom ) => {
		givenHistoryWindow( earliestDate );

		render(
			<HistoryWindowNotice from={ from } compareFrom={ compareFrom } onViewRecent={ jest.fn() } />
		);

		expect( screen.queryByRole( 'link', { name: 'Upgrade' } ) ).not.toBeInTheDocument();
		expect( recordEvent ).not.toHaveBeenCalled();
	} );
} );
