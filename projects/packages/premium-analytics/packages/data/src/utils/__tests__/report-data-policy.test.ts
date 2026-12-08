/**
 * External dependencies
 */
import { MENU_SURFACE_PRESETS_WITH_ALL_TIME } from '@jetpack-premium-analytics/datetime';
/**
 * Internal dependencies
 */
import { datePolicyFromDataPolicy, reportScopeFromDatePolicy } from '../report-data-policy';
import { deriveStatsDatePolicy, OPEN_DATE_POLICY } from '../stats-date-policy';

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

describe( 'datePolicyFromDataPolicy', () => {
	it.each( [ [ null ], [ {} ] ] )( 'sets no limits for %j', policy => {
		expect( datePolicyFromDataPolicy( policy, 'UTC' ) ).toEqual( OPEN_DATE_POLICY );
	} );

	it.each( [
		[ 'UTC', '2026-09-16T00:00:00.000Z' ],
		[ 'America/Los_Angeles', '2026-09-16T07:00:00.000Z' ],
		[ 'Asia/Tokyo', '2026-09-15T15:00:00.000Z' ],
	] )( 'opens a 30-day history on its first day in %s', ( timeZone, firstDay ) => {
		const datePolicy = datePolicyFromDataPolicy( { history: { days: 30 } }, timeZone );
		const lockedPresetIds: readonly string[] = datePolicy.lockedPresetIds;

		expect( datePolicy.earliestDate?.getTime() ).toBe( Date.parse( firstDay ) );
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

	it( 'sets a 7-day history the way the Stats plan gates do', () => {
		const stats = deriveStatsDatePolicy( feature => feature === 'recent-7-days', 'Asia/Tokyo' );
		const declared = datePolicyFromDataPolicy( { history: { days: 7 } }, 'Asia/Tokyo' );

		expect( declared.earliestDate?.getTime() ).toBe( stats.earliestDate?.getTime() );
		expect( declared.lockedPresetIds ).toEqual( stats.lockedPresetIds );
	} );

	it.each( [
		[ 1, 'today' ],
		[ 7, 'last-7-days' ],
		[ 30, 'last-30-days' ],
		[ 45, 'last-30-days' ],
		[ 400, 'last-365-days' ],
	] )( 'lands a window outside a %i-day history on %s', ( days, preset ) => {
		expect( datePolicyFromDataPolicy( { history: { days } }, 'UTC' ).fallbackPresetId ).toBe(
			preset
		);
	} );

	it.each( [ 0, -3, NaN ] )( 'closes a history of %s days to today', days => {
		const { earliestDate } = datePolicyFromDataPolicy( { history: { days } }, 'UTC' );

		expect( earliestDate?.getTime() ).toBe( Date.parse( '2026-10-15T00:00:00.000Z' ) );
	} );

	it( 'locks the intervals and withholds the comparison without touching the periods', () => {
		expect(
			datePolicyFromDataPolicy(
				{ intervals: { locked: [ 'month', 'year' ] }, comparison: false },
				'UTC'
			)
		).toEqual( {
			lockedPresetIds: [],
			lockedIntervals: [ 'month', 'year' ],
			offersComparison: false,
		} );
	} );
} );

describe( 'reportScopeFromDatePolicy', () => {
	const upsells = { history: upsell, intervals: upsell };

	it( 'carries no date limits for a policy that only withholds the comparison', () => {
		const datePolicy = datePolicyFromDataPolicy( { comparison: false }, 'UTC' );

		expect( reportScopeFromDatePolicy( datePolicy, upsells ) ).toEqual( {
			offersComparison: false,
		} );
	} );

	it( 'shows each upsell only beside what the policy locks', () => {
		const history = datePolicyFromDataPolicy( { history: { days: 30 } }, 'UTC' );
		const intervals = datePolicyFromDataPolicy( { intervals: { locked: [ 'year' ] } }, 'UTC' );

		expect( reportScopeFromDatePolicy( history, upsells ).dateLimits ).toEqual( {
			earliestDate: history.earliestDate,
			lockedPresetIds: history.lockedPresetIds,
			lockedIntervals: [],
			upsell,
		} );
		expect( reportScopeFromDatePolicy( intervals, upsells ).dateLimits ).toEqual( {
			lockedPresetIds: [],
			lockedIntervals: [ 'year' ],
			intervalUpsell: upsell,
		} );
	} );
} );
