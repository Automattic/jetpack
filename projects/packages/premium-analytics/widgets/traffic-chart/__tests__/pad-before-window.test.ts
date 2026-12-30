/**
 * External dependencies
 */
import { TZDate } from '@date-fns/tz';
/**
 * Internal dependencies
 */
import { padBeforeWindow } from '../pad-before-window';

describe( 'padBeforeWindow', () => {
	it.each( [
		[ 'day', '2026-06-27', [ '2026-06-27', '2026-06-28', '2026-06-29' ] ],
		// The week the range starts in counts, though it starts on the Monday before.
		[ 'week', '2026-06-10', [ '2026-06-08', '2026-06-15', '2026-06-22', '2026-06-29' ] ],
	] as const )(
		'pads every %s from the range start up to the first bucket',
		( period, from, days ) => {
			const report = { data: [ { date_start: '2026-06-29 00:00:00', views: 5 } ] };

			const padded = padBeforeWindow(
				report,
				new TZDate( `${ from }T00:00:00`, 'UTC' ),
				period,
				[ 'views' ],
				'UTC'
			);

			expect( padded?.data?.map( row => [ row.date_start.slice( 0, 10 ), row.views ] ) ).toEqual(
				days.map( ( day, index ) => [ day, index === days.length - 1 ? 5 : null ] )
			);
		}
	);
} );
