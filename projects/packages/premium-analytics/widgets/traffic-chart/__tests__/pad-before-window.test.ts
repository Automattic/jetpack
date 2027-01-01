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
		// The week the range starts in counts, cut at the range start.
		[ 'week', '2026-06-10', [ '2026-06-10', '2026-06-15', '2026-06-22', '2026-06-29' ] ],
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

	it.each( [
		[
			'week',
			'2026-07-02 00:00:00',
			[
				'2026-05-20',
				'2026-05-25',
				'2026-06-01',
				'2026-06-08',
				'2026-06-15',
				'2026-06-22',
				'2026-07-02',
			],
		],
		[ 'month', '2026-07-03 00:00:00', [ '2026-05-20', '2026-06-01', '2026-07-03' ] ],
	] as const )(
		'steps back by whole %ss from a first bucket clipped to the window',
		( period, firstStart, days ) => {
			const report = { data: [ { date_start: firstStart, views: 5 } ] };

			const padded = padBeforeWindow(
				report,
				new TZDate( '2026-05-20T00:00:00', 'UTC' ),
				period,
				[ 'views' ],
				'UTC'
			);

			expect( padded?.data?.map( row => row.date_start.slice( 0, 10 ) ) ).toEqual( days );
			// Each padded bucket ends the second before the next one begins.
			expect( padded?.data?.[ days.length - 2 ] ).toHaveProperty(
				'date_end',
				period === 'week' ? '2026-06-28 23:59:59' : '2026-06-30 23:59:59'
			);
		}
	);
} );
