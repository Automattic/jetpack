/**
 * External dependencies
 */
import jetpackAnalytics from '@automattic/jetpack-analytics';
import { getScriptData, isWpcomPlatformSite } from '@automattic/jetpack-script-data';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
/**
 * Internal dependencies
 */
import { setMockRouteSearch } from '../../../../../../tests/js/route-test-utils';
import { useWidgetRootContext } from '../context';
import { WidgetRoot } from '../widget-root';

jest.mock(
	'@automattic/jetpack-script-data',
	() =>
		jest.requireActual( '../../../../../../tests/js/script-data-test-utils' ).mockJetpackScriptData
);
jest.mock(
	'@automattic/jetpack-analytics',
	() => jest.requireActual( '../../../../../../tests/js/analytics-test-utils' ).mockJetpackAnalytics
);
jest.mock( '@wordpress/route', () => {
	const { mockWordPressRoute } = jest.requireActual(
		'../../../../../../tests/js/route-test-utils'
	);

	return mockWordPressRoute;
} );

const recordEvent = jest.mocked( jetpackAnalytics.tracks.recordEvent );

function givenHistoryWindow( earliestDate: string | null ) {
	( getScriptData as jest.Mock ).mockReturnValue( {
		premium_analytics: {
			plan_gates: { history_window: earliestDate ? { earliest_date: earliestDate } : null },
		},
	} );
}

function setRange( from: string ) {
	setMockRouteSearch( { from, to: '2026-01-31T23:59:59.999Z', interval: 'day' } );
}

function ComparisonProbe() {
	const { reportParams } = useWidgetRootContext();
	return <span>{ reportParams.compare_from ?? 'No comparison' }</span>;
}

describe( 'WidgetRoot history lock', () => {
	beforeEach( () => {
		recordEvent.mockClear();
		jest.mocked( isWpcomPlatformSite ).mockReturnValue( false );
	} );

	it( 'shows the lock and its Upgrade link instead of the widget for a range before the window', async () => {
		givenHistoryWindow( '2026-01-10' );
		setRange( '2026-01-01T00:00:00.000Z' );

		render(
			<WidgetRoot locksBeforeHistoryWindow>
				<span>Widget data</span>
			</WidgetRoot>
		);

		expect( screen.queryByText( 'Widget data' ) ).not.toBeInTheDocument();
		expect(
			screen.getByText( 'Your plan includes this data from January 10, 2026.' )
		).toBeInTheDocument();

		document.addEventListener( 'click', event => event.preventDefault(), { once: true } );
		await userEvent.click( screen.getByRole( 'link', { name: 'Upgrade' } ) );

		expect( recordEvent ).toHaveBeenCalledWith( 'jetpack_premium_analytics_plan_upgrade_click', {
			feature: 'history',
			source: 'history_lock',
		} );
	} );

	it.each( [
		[ 'a range inside the window', '2026-01-10', '2026-01-10T00:00:00.000Z', true ],
		[ 'a widget that does not lock', '2026-01-10', '2026-01-01T00:00:00.000Z', false ],
		[ 'full history', null, '2026-01-01T00:00:00.000Z', true ],
	] )( 'shows the widget for %s', ( _, earliestDate, from, locks ) => {
		givenHistoryWindow( earliestDate );
		setRange( from );

		render(
			<WidgetRoot locksBeforeHistoryWindow={ locks }>
				<span>Widget data</span>
			</WidgetRoot>
		);

		expect( screen.getByText( 'Widget data' ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'link', { name: 'Upgrade' } ) ).not.toBeInTheDocument();
	} );

	it.each( [
		[
			'drops',
			'a comparison before the window',
			{ dropsComparisonBeforeHistoryWindow: true },
			'2025-12-01',
			'2026-01-10',
			false,
		],
		[
			'drops',
			'it for a widget that locks',
			{ locksBeforeHistoryWindow: true },
			'2025-12-01',
			'2026-01-10',
			false,
		],
		[
			'keeps',
			'a comparison inside the window',
			{ dropsComparisonBeforeHistoryWindow: true },
			'2026-01-12',
			'2026-01-10',
			true,
		],
		[ 'keeps', 'it for an uncapped widget', {}, '2025-12-01', '2026-01-10', true ],
		[
			'keeps',
			'it with full history',
			{ dropsComparisonBeforeHistoryWindow: true },
			'2025-12-01',
			null,
			true,
		],
	] )( '%s %s', ( _, __, props, compareFrom, earliestDate, kept ) => {
		givenHistoryWindow( earliestDate );
		setMockRouteSearch( {
			from: '2026-01-20T00:00:00.000Z',
			to: '2026-01-31T23:59:59.999Z',
			interval: 'day',
			comp: '1',
			compare_from: `${ compareFrom }T00:00:00.000Z`,
			compare_to: '2026-01-19T23:59:59.999Z',
		} );

		render(
			<WidgetRoot { ...props }>
				<ComparisonProbe />
			</WidgetRoot>
		);

		expect( screen.queryByText( 'No comparison' ) === null ).toBe( kept );
	} );
} );
