/**
 * External dependencies
 */
import { MENU_SURFACE_PRESETS_WITH_ALL_TIME } from '@jetpack-premium-analytics/datetime';
/**
 * Internal dependencies
 */
import { reportScopeFromDataPolicy } from '../report-data-policy';
import { deriveStatsDatePolicy } from '../stats-date-policy';

jest.mock(
	'@automattic/jetpack-script-data',
	() => jest.requireActual( '../../../../../tests/js/script-data-test-utils' ).mockJetpackScriptData
);

const upsell = { description: 'Upgrade.', supportUrl: '', upgradeUrl: '/plans' };

beforeEach( () => {
	jest.useFakeTimers().setSystemTime( new Date( '2026-10-15T12:00:00Z' ) );
} );

afterEach( () => {
	jest.useRealTimers();
} );

describe( 'reportScopeFromDataPolicy', () => {
	it.each( [ [ null ], [ {} ] ] )( 'sets no limits for %j', policy => {
		expect( reportScopeFromDataPolicy( policy, 'UTC', { history: upsell } ) ).toEqual( {
			offersComparison: true,
		} );
	} );

	it.each( [
		[ 'UTC', '2026-09-16T00:00:00.000Z' ],
		[ 'America/Los_Angeles', '2026-09-16T07:00:00.000Z' ],
		[ 'Asia/Tokyo', '2026-09-15T15:00:00.000Z' ],
	] )( 'opens a 30-day history on its first day in %s', ( timeZone, firstDay ) => {
		const { dateLimits } = reportScopeFromDataPolicy( { history: { days: 30 } }, timeZone );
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

	it( 'draws a 7-day history the way the Stats plan gates do', () => {
		const stats = deriveStatsDatePolicy( feature => feature === 'recent-7-days', 'Asia/Tokyo' );
		const { dateLimits } = reportScopeFromDataPolicy( { history: { days: 7 } }, 'Asia/Tokyo' );

		expect( dateLimits?.earliestDate?.getTime() ).toBe( stats.earliestDate?.getTime() );
		expect( dateLimits?.lockedPresetIds ).toEqual( stats.lockedPresetIds );
	} );

	it.each( [ 0, -3, NaN ] )( 'closes a history of %s days to today', days => {
		const { dateLimits } = reportScopeFromDataPolicy( { history: { days } }, 'UTC' );

		expect( dateLimits?.earliestDate?.getTime() ).toBe( Date.parse( '2026-10-15T00:00:00.000Z' ) );
	} );

	it( 'locks the intervals without touching the periods', () => {
		expect(
			reportScopeFromDataPolicy( { intervals: { locked: [ 'month', 'year' ] } }, 'UTC', {
				history: upsell,
				intervals: upsell,
			} )
		).toEqual( {
			offersComparison: true,
			dateLimits: {
				lockedPresetIds: [],
				lockedIntervals: [ 'month', 'year' ],
				intervalUpsell: upsell,
			},
		} );
	} );

	it( 'withholds the comparison and shows the upsell beside the locked periods', () => {
		expect(
			reportScopeFromDataPolicy( { history: { days: 30 }, comparison: false }, 'UTC', {
				history: upsell,
			} )
		).toMatchObject( { offersComparison: false, dateLimits: { upsell } } );
	} );
} );
