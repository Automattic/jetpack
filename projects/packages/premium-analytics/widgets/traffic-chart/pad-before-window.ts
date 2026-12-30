/**
 * External dependencies
 */
import { resolveBucketStamp } from '@jetpack-premium-analytics/datetime';
import { addDays, addHours, addMonths, addWeeks, addYears, format } from 'date-fns';
import type { StatsPeriod } from '@jetpack-premium-analytics/data';

type BucketedReport = { data?: Array< { date_start: string } > };

const STEP: Record< StatsPeriod, ( date: Date, amount: number ) => Date > = {
	hour: addHours,
	day: addDays,
	week: addWeeks,
	month: addMonths,
	quarter: ( date, amount ) => addMonths( date, amount * 3 ),
	year: addYears,
};

/**
 * Prepends a bucket with no readings for each period of the range before the report's first bucket,
 * so a request clamped to the history window still draws the whole range, with gaps before it.
 *
 * @param report     - The report the clamped request returned.
 * @param rangeStart - The first moment of the range the reader picked.
 * @param period     - The report's bucket size.
 * @param fields     - The metric fields to leave empty.
 * @param zone       - The report's reporting timezone.
 * @return The report with the empty buckets first, or the report itself when it has none to add.
 */
export function padBeforeWindow< TReport extends BucketedReport >(
	report: TReport | undefined,
	rangeStart: Date,
	period: StatsPeriod,
	fields: readonly string[],
	zone: string
): TReport | undefined {
	const first = report?.data?.[ 0 ];
	let bucket: Date | undefined = resolveBucketStamp( first?.date_start, zone );
	if ( ! report || ! bucket ) {
		return report;
	}

	const empty = Object.fromEntries( fields.map( field => [ field, null ] ) );
	const padding = [];
	// A bucket belongs to the range while it ends after the range starts.
	for ( let previous = STEP[ period ]( bucket, -1 ); bucket > rangeStart; ) {
		padding.unshift( { ...empty, date_start: format( previous, 'yyyy-MM-dd HH:mm:ss' ) } );
		bucket = previous;
		previous = STEP[ period ]( bucket, -1 );
	}

	return padding.length ? { ...report, data: [ ...padding, ...( report.data ?? [] ) ] } : report;
}
