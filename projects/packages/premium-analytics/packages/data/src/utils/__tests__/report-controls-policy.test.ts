/**
 * External dependencies
 */
import { MENU_SURFACE_PRESETS_WITH_ALL_TIME } from '@jetpack-premium-analytics/datetime';
/**
 * Internal dependencies
 */
import { reportScopeFromControlsPolicy } from '../report-controls-policy';
import { deriveStatsDatePolicy } from '../stats-date-policy';

jest.mock(
	'@automattic/jetpack-script-data',
	() => jest.requireActual( '../../../../../tests/js/script-data-test-utils' ).mockJetpackScriptData
);

beforeEach( () => {
	jest.useFakeTimers().setSystemTime( new Date( '2026-10-15T12:00:00Z' ) );
} );

afterEach( () => {
	jest.useRealTimers();
} );

describe( 'reportScopeFromControlsPolicy', () => {
	it.each( [ [ null ], [ {} ] ] )( 'sets no limits for %j', policy => {
		expect( reportScopeFromControlsPolicy( policy, 'UTC' ) ).toEqual( {
			offersComparison: true,
		} );
	} );

	it.each( [
		[ 'UTC', '2026-09-16T00:00:00.000Z' ],
		[ 'America/Los_Angeles', '2026-09-16T07:00:00.000Z' ],
		[ 'Asia/Tokyo', '2026-09-15T15:00:00.000Z' ],
	] )( 'opens a 30-day period on its first day in %s', ( timeZone, firstDay ) => {
		const { dateLimits } = reportScopeFromControlsPolicy( { period: { days: 30 } }, timeZone );
		const lockedPresetIds: readonly string[] = dateLimits?.lockedPresetIds ?? [];

		expect( dateLimits?.earliestDate?.getTime() ).toBe( Date.parse( firstDay ) );
		expect(
			MENU_SURFACE_PRESETS_WITH_ALL_TIME.filter( id => ! lockedPresetIds.includes( id ) )
		).toEqual( [
			'today',
			'yesterday',
			'last-24-hours',
			'last-7-days',
			'last-30-days',
			'month-to-date',
		] );
	} );

	it( 'draws a 7-day period the way the Stats plan gates do', () => {
		const stats = deriveStatsDatePolicy( feature => feature === 'recent-7-days', 'Asia/Tokyo' );
		const { dateLimits } = reportScopeFromControlsPolicy( { period: { days: 7 } }, 'Asia/Tokyo' );

		expect( dateLimits?.earliestDate?.getTime() ).toBe( stats.earliestDate?.getTime() );
		expect( dateLimits?.lockedPresetIds ).toEqual( stats.lockedPresetIds );
	} );

	it.each( [ 0, -3, NaN ] )( 'closes a period of %s days to today', days => {
		const { dateLimits } = reportScopeFromControlsPolicy( { period: { days } }, 'UTC' );

		expect( dateLimits?.earliestDate?.getTime() ).toBe( Date.parse( '2026-10-15T00:00:00.000Z' ) );
	} );

	it( 'locks the intervals without touching the period', () => {
		const upsell = { description: 'Upgrade.', supportUrl: '', upgradeUrl: '/plans' };

		expect(
			reportScopeFromControlsPolicy( { interval: { locked: [ 'month', 'year' ], upsell } }, 'UTC' )
		).toEqual( {
			offersComparison: true,
			dateLimits: {
				lockedPresetIds: [],
				lockedIntervals: [ 'month', 'year' ],
				intervalUpsell: upsell,
			},
		} );
	} );

	it( 'withdraws the comparison and carries the period upsell', () => {
		const upsell = { description: 'Upgrade.', supportUrl: '', upgradeUrl: '/plans' };

		expect(
			reportScopeFromControlsPolicy( { period: { days: 30, upsell }, comparison: false }, 'UTC' )
		).toMatchObject( { offersComparison: false, dateLimits: { upsell } } );
	} );
} );
