/**
 * External dependencies
 */
import { getScriptData, isWpcomPlatformSite } from '@automattic/jetpack-script-data';
import { toLocalTZ } from '@jetpack-premium-analytics/datetime';
import { render, screen } from '@testing-library/react';
/**
 * Internal dependencies
 */
import { ReportPageLayout } from '../report-page-layout';
import type { ReportDateFilters } from '@jetpack-premium-analytics/routing';

jest.mock(
	'@automattic/jetpack-script-data',
	() =>
		jest.requireActual( '../../../../../../tests/js/script-data-test-utils' ).mockJetpackScriptData
);
jest.mock( '@wordpress/route', () => {
	const { mockWordPressRoute } = jest.requireActual(
		'../../../../../../tests/js/route-test-utils'
	);

	return mockWordPressRoute;
} );
jest.mock( '@jetpack-premium-analytics/ui', () => ( {
	...jest.requireActual( '@jetpack-premium-analytics/ui' ),
	DateFiltersPanel: () => null,
} ) );

function dateFiltersFrom( day: number ): ReportDateFilters {
	return {
		appliedRange: {
			from: toLocalTZ( Date.UTC( 2026, 0, day ), 'UTC' ),
			to: toLocalTZ( Date.UTC( 2026, 0, 31, 23, 59, 59, 999 ), 'UTC' ),
		},
	} as ReportDateFilters;
}

describe( 'ReportPageLayout history lock', () => {
	beforeEach( () => {
		jest.mocked( isWpcomPlatformSite ).mockReturnValue( false );
		jest.mocked( getScriptData ).mockReturnValue( {
			premium_analytics: { plan_gates: { history_window: { earliest_date: '2026-01-10' } } },
		} as unknown as ReturnType< typeof getScriptData > );
	} );

	it.each( [
		[ 'locks a range before the window', 1, true, true ],
		[ 'shows a range inside the window', 10, true, false ],
		[ 'shows a report that does not lock', 1, false, false ],
	] )( '%s', ( _, fromDay, locks, isLocked ) => {
		render(
			<ReportPageLayout
				title="Referrers"
				dateFilters={ dateFiltersFrom( fromDay ) }
				locksBeforeHistoryWindow={ locks }
			>
				<span>Report rows</span>
			</ReportPageLayout>
		);

		expect( screen.queryByText( 'Report rows' ) ).toEqual( isLocked ? null : expect.anything() );
		expect( screen.queryByText( 'Your plan includes this data from January 10, 2026.' ) ).toEqual(
			isLocked ? expect.anything() : null
		);
	} );
} );
