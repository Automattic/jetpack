/**
 * External dependencies
 */
import { MENU_SURFACE_PRESETS_WITH_ALL_TIME } from '@jetpack-premium-analytics/datetime';
/**
 * Internal dependencies
 */
import {
	datePolicyFromDataPolicy,
	reportScopeFromDatePolicy,
	type PeriodWindow,
} from '../report-data-policy';
import { deriveStatsDatePolicy, OPEN_DATE_POLICY } from '../stats-date-policy';

jest.mock(
	'@automattic/jetpack-script-data',
	() => jest.requireActual( '../../../../../tests/js/script-data-test-utils' ).mockJetpackScriptData
);

const upsell = { description: 'Upgrade.', supportUrl: '', upgradeUrl: '/plans' };
const TODAY = '2026-10-15T00:00:00.000Z';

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
	] )( 'opens the last 30 days on their first day in %s', ( timeZone, firstDay ) => {
		const datePolicy = datePolicyFromDataPolicy( { period: [ { last: { days: 30 } } ] }, timeZone );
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

	it( 'sets the last 7 days the way the Stats plan gates do', () => {
		const stats = deriveStatsDatePolicy( feature => feature === 'recent-7-days', 'Asia/Tokyo' );
		const declared = datePolicyFromDataPolicy(
			{ period: [ { last: { days: 7 } } ] },
			'Asia/Tokyo'
		);

		expect( declared.earliestDate?.getTime() ).toBe( stats.earliestDate?.getTime() );
		expect( declared.lockedPresetIds ).toEqual( stats.lockedPresetIds );
		expect( declared.offersComparison ).toBe( stats.offersComparison );
	} );

	it.each< [ string, PeriodWindow[], string, string ] >( [
		[ 'the last 12 months', [ { last: { months: 12 } } ], 'UTC', '2025-10-16T00:00:00.000Z' ],
		[ 'a day on', [ { from: '2026-09-16' } ], 'Asia/Tokyo', '2026-09-15T15:00:00.000Z' ],
		[ 'a range', [ { from: '2026-03-01', to: '2026-03-31' } ], 'UTC', '2026-03-01T00:00:00.000Z' ],
		[
			'the earliest of two windows',
			[ { from: '2026-10-01' }, { last: { days: 30 } } ],
			'UTC',
			'2026-09-16T00:00:00.000Z',
		],
	] )( 'opens %s on its first day', ( _label, period, timeZone, firstDay ) => {
		const { earliestDate } = datePolicyFromDataPolicy( { period }, timeZone );

		expect( earliestDate?.getTime() ).toBe( Date.parse( firstDay ) );
	} );

	it.each( [
		[ 1, 'today' ],
		[ 7, 'last-7-days' ],
		[ 30, 'last-30-days' ],
		[ 45, 'last-30-days' ],
		[ 400, 'last-365-days' ],
	] )( 'lands a window outside the last %i days on %s', ( days, preset ) => {
		const { fallbackPresetId } = datePolicyFromDataPolicy(
			{ period: [ { last: { days } } ] },
			'UTC'
		);

		expect( fallbackPresetId ).toBe( preset );
	} );

	it.each< [ string, PeriodWindow[] ] >( [
		[ 'no window', [] ],
		[ 'an empty duration', [ { last: {} } ] ],
		[ 'zero days', [ { last: { days: 0 } } ] ],
		[ 'negative days', [ { last: { days: -3 } } ] ],
		[ 'days that are not a number', [ { last: { days: NaN } } ] ],
		[ 'endless days', [ { last: { days: Infinity } } ] ],
		[ 'a day that does not exist', [ { from: '2026-02-30' } ] ],
		[ 'a window yet to start', [ { from: '2027-01-01' } ] ],
	] )( 'closes a period of %s to today', ( _label, period ) => {
		const { earliestDate } = datePolicyFromDataPolicy( { period }, 'UTC' );

		expect( earliestDate?.getTime() ).toBe( Date.parse( TODAY ) );
	} );

	it( 'reads no first day from a window open at its start, and still withholds the comparison', () => {
		expect( datePolicyFromDataPolicy( { period: [ { to: '2025-12-31' } ] }, 'UTC' ) ).toEqual( {
			lockedPresetIds: [],
			lockedIntervals: [],
			offersComparison: false,
		} );
	} );

	it( 'locks the intervals left out and withholds the comparison without touching the periods', () => {
		expect(
			datePolicyFromDataPolicy( { intervals: [ 'hour', 'day', 'week' ], comparison: false }, 'UTC' )
		).toEqual( {
			lockedPresetIds: [],
			lockedIntervals: [ 'month', 'quarter', 'year' ],
			offersComparison: false,
		} );
	} );
} );

describe( 'reportScopeFromDatePolicy', () => {
	const upsells = { period: upsell, intervals: upsell };

	it( 'carries no date limits for a policy that only withholds the comparison', () => {
		const datePolicy = datePolicyFromDataPolicy( { comparison: false }, 'UTC' );

		expect( reportScopeFromDatePolicy( datePolicy, upsells ) ).toEqual( {
			offersComparison: false,
		} );
	} );

	it( 'shows each upsell only beside what the policy locks', () => {
		const period = datePolicyFromDataPolicy( { period: [ { last: { days: 30 } } ] }, 'UTC' );
		const intervals = datePolicyFromDataPolicy(
			{ intervals: [ 'hour', 'day', 'week', 'month', 'quarter' ] },
			'UTC'
		);

		expect( reportScopeFromDatePolicy( period, upsells ).dateLimits ).toEqual( {
			earliestDate: period.earliestDate,
			lockedPresetIds: period.lockedPresetIds,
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
