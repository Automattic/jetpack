/**
 * External dependencies
 */
import { TZDate } from '@date-fns/tz';
/**
 * Internal dependencies
 */
import { rejectOffsetTimeZones } from '../../../../tests/js/intl-test-utils';
import { calendarTimeZone } from '../calendar-time-zone';

describe( 'calendarTimeZone', () => {
	it.each( [ 'America/New_York', '+05:30' ] )( 'hands %s to the calendar unchanged', zone => {
		const day = new TZDate( 2026, 6, 10, zone );
		const calendar = calendarTimeZone( zone );

		expect( calendar.timeZone ).toBe( zone );
		expect( calendar.toCalendar( day ) ).toBe( day );
	} );

	describe( 'where Intl rejects UTC offsets', () => {
		let restore: () => void;

		beforeEach( () => {
			restore = rejectOffsetTimeZones();
		} );

		afterEach( () => restore() );

		it.each( [
			[ '+00:00', 'UTC' ],
			[ '-05:00', 'Etc/GMT+5' ],
			[ '+14:00', 'Etc/GMT-14' ],
		] )( 'runs %s in %s', ( zone, expected ) => {
			expect( calendarTimeZone( zone ).timeZone ).toBe( expected );
		} );

		// Site times 23:30 and 00:15 at +05:30, then 23:15 and 00:15 at -09:30.
		it.each( [
			[ '+05:30', '2026-07-10T18:00:00Z', 'Etc/GMT-5' ],
			[ '+05:30', '2026-07-10T18:45:00Z', 'Etc/GMT-6' ],
			[ '-09:30', '2026-07-10T08:45:00Z', 'Etc/GMT+10' ],
			[ '-09:30', '2026-07-10T09:45:00Z', 'Etc/GMT+9' ],
		] )( 'runs %s at %s in %s, a zone on the site date', ( zone, now, expected ) => {
			expect( calendarTimeZone( zone, Date.parse( now ) ).timeZone ).toBe( expected );
		} );

		it( 'leaves a zone Intl does not know for the picker to report', () => {
			expect( calendarTimeZone( 'Mars/Olympus' ).timeZone ).toBe( 'Mars/Olympus' );
		} );

		it( 'keeps each day across the move in and out', () => {
			const calendar = calendarTimeZone( '+05:30', Date.parse( '2026-07-10T18:00:00Z' ) );
			const endOfSiteDay = new TZDate( 2026, 6, 10, 23, 59, 59, 999, '+05:30' );

			expect( calendar.toCalendar( endOfSiteDay ).getTime() ).toBe(
				new TZDate( 2026, 6, 10, 'Etc/GMT-5' ).getTime()
			);
			expect( calendar.fromCalendar( new TZDate( 2026, 6, 12, 'Etc/GMT-5' ) ).getTime() ).toBe(
				new TZDate( 2026, 6, 12, '+05:30' ).getTime()
			);
		} );
	} );
} );
