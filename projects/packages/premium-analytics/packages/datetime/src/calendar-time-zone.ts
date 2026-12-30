/**
 * External dependencies
 */
import { tzOffset, type TZDate } from '@date-fns/tz';
/**
 * Internal dependencies
 */
import { createTZDateFromParts, toLocalTZ } from './tz';

export type CalendarTimeZone = {
	/** The zone to hand the picker. */
	timeZone: string;
	/** Moves a site day onto the same calendar day in `timeZone`. */
	toCalendar: ( date: Date ) => Date;
	/** Moves a calendar day back onto the same day in the site's zone. */
	fromCalendar: ( date: Date ) => TZDate;
};

/**
 * Whether `Intl` takes the zone. UTC offsets arrived in Chrome 120, Firefox 121 and Safari 17.4.
 *
 * @param timeZone - The zone to try.
 * @return True when `Intl.DateTimeFormat` accepts it.
 */
function acceptsTimeZone( timeZone: string ): boolean {
	try {
		Intl.DateTimeFormat( 'en-US', { timeZone } );
		return true;
	} catch {
		return false;
	}
}

/**
 * The fixed whole-hour zone every runtime knows.
 *
 * @param hours - Hours east of UTC.
 * @return Its `Etc` name, whose sign counts west.
 */
function etcZone( hours: number ): string {
	if ( hours === 0 ) {
		return 'UTC';
	}

	return `Etc/GMT${ hours > 0 ? '-' : '+' }${ Math.abs( hours ) }`;
}

/**
 * The same calendar day in another zone, at its midnight.
 *
 * @param date - The day to move.
 * @param from - The zone `date` is read in.
 * @param to   - The zone to anchor the day in.
 * @return Midnight of that day in `to`.
 */
function moveDay( date: Date, from: string, to: string ): TZDate {
	const day = toLocalTZ( date, from );

	return createTZDateFromParts( [ day.getFullYear(), day.getMonth(), day.getDate() ], to );
}

/**
 * The zone a date picker can be handed for the site's zone, with the moves into and out of it.
 *
 * Where `Intl` rejects the site's offset, the picker runs in a whole-hour zone that is on the
 * site's date at `now`, so its "today" stays the site's today even for a `+05:30` offset.
 *
 * @param timeZone - The site's zone.
 * @param now      - The instant "today" is read at.
 * @return The zone and the day moves.
 */
export function calendarTimeZone( timeZone: string, now: number = Date.now() ): CalendarTimeZone {
	const unchanged = {
		timeZone,
		toCalendar: ( date: Date ) => date,
		fromCalendar: ( date: Date ) => toLocalTZ( date, timeZone ),
	};

	if ( acceptsTimeZone( timeZone ) ) {
		return unchanged;
	}

	const offset = tzOffset( timeZone, new Date( now ) );

	// A name this runtime does not know has no offset: leave it for the picker to report.
	if ( ! Number.isFinite( offset ) ) {
		return unchanged;
	}
	const siteToday = moveDay( new Date( now ), timeZone, 'UTC' ).getTime();
	const westward = etcZone( Math.floor( offset / 60 ) );
	const zone =
		moveDay( new Date( now ), westward, 'UTC' ).getTime() === siteToday
			? westward
			: etcZone( Math.ceil( offset / 60 ) );

	return {
		timeZone: zone,
		toCalendar: date => moveDay( date, timeZone, zone ),
		fromCalendar: date => moveDay( date, zone, timeZone ),
	};
}
