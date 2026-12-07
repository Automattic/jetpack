/**
 * Internal dependencies
 */
import {
	bucketsForWindow,
	count,
	dailyTrend,
	dayIndexOf,
	type ReportBucket,
} from './interval-buckets';

const bookingsPerDay = dailyTrend( { base: 20, growth: 0.2, amplitude: 3 } );

const CANCELLED_SHARE = 0.08;

/** Shares of all bookings; the rest of those not cancelled are still booked. */
const ATTENDANCE_SHARES = { checkedIn: 0.55, noShow: 0.06 };

/** Booking status of the bookings that were not cancelled; the rest are unpaid. */
const STATUS_SHARES = { complete: 0.5, paid: 0.25, confirmed: 0.15, pendingConfirmation: 0.06 };

const BOOKING_FIELDS = [
	'status_unpaid',
	'status_pending_confirmation',
	'status_confirmed',
	'status_paid',
	'status_cancelled',
	'status_complete',
	'attendance_status_booked',
	'attendance_status_no_show',
	'attendance_status_checked_in',
] as const;

type BookingTotals = Record< ( typeof BOOKING_FIELDS )[ number ], number >;

/**
 * A bucket's bookings by status and by attendance. The attendance fields add up to the bucket's
 * bookings with `status_cancelled`, and so do the six status fields.
 *
 * @param {ReportBucket} bucket - The bucket to total.
 * @return {BookingTotals} The bucket's totals.
 */
function totalsFor( bucket: ReportBucket ): BookingTotals {
	const spanDays = dayIndexOf( bucket.date_end ) - bucket.dayIndex + 1;
	const bookings = Math.round( bookingsPerDay( bucket.dayIndex ) * spanDays );
	const cancelled = Math.round( bookings * CANCELLED_SHARE );
	const active = bookings - cancelled;
	const checkedIn = Math.round( bookings * ATTENDANCE_SHARES.checkedIn );
	const noShow = Math.round( bookings * ATTENDANCE_SHARES.noShow );
	// Rounded down, so the unpaid remainder cannot go below zero in a small bucket.
	const complete = Math.floor( active * STATUS_SHARES.complete );
	const paid = Math.floor( active * STATUS_SHARES.paid );
	const confirmed = Math.floor( active * STATUS_SHARES.confirmed );
	const pendingConfirmation = Math.floor( active * STATUS_SHARES.pendingConfirmation );

	return {
		status_unpaid: active - complete - paid - confirmed - pendingConfirmation,
		status_pending_confirmation: pendingConfirmation,
		status_confirmed: confirmed,
		status_paid: paid,
		status_cancelled: cancelled,
		status_complete: complete,
		attendance_status_booked: active - checkedIn - noShow,
		attendance_status_no_show: noShow,
		attendance_status_checked_in: checkedIn,
	};
}

const toRawTotals = ( totals: BookingTotals ) =>
	Object.fromEntries( BOOKING_FIELDS.map( field => [ field, count( totals[ field ] ) ] ) );

const sumTotals = ( rows: BookingTotals[] ) =>
	Object.fromEntries(
		BOOKING_FIELDS.map( field => [ field, rows.reduce( ( sum, row ) => sum + row[ field ], 0 ) ] )
	) as BookingTotals;

/**
 * The bookings-by-date report of a window: one row per interval bucket with its bookings by status
 * and by attendance, and a summary that sums them.
 *
 * @param {URLSearchParams} query - The request's query params (`from`, `to`, `interval`).
 * @return {unknown} The raw report response.
 */
export function buildBookingsByDateResponse( query: URLSearchParams ): unknown {
	const buckets = bucketsForWindow( query );
	const totals = buckets.map( totalsFor );

	return {
		data: buckets.map( ( bucket, index ) => ( {
			...toRawTotals( totals[ index ] ),
			date_start: bucket.date_start,
			date_end: bucket.date_end,
			time_interval: bucket.time_interval,
		} ) ),
		summary: {
			...toRawTotals( sumTotals( totals ) ),
			date_start: buckets[ 0 ]?.date_start ?? '',
			date_end: buckets[ buckets.length - 1 ]?.date_end ?? '',
		},
	};
}
