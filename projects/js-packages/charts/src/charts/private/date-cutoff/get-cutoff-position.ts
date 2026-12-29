type DateScale = ( ( value: Date ) => number | undefined ) & {
	domain: () => unknown[];
	range: () => number[];
	bandwidth?: () => number;
	step?: () => number;
};

const clampToRange = ( value: number, scale: DateScale ) => {
	const [ start, end ] = scale.range();
	return Math.min( Math.max( value, Math.min( start, end ) ), Math.max( start, end ) );
};

export interface CutoffPosition {
	/** The x position in SVG coordinates, kept within the plot. */
	x: number;
	/** Whether the date is after the axis ends, so the whole plot is before it. */
	pastEnd: boolean;
}

const addMonths = ( time: number, months: number, utc: boolean ) => {
	const date = new Date( time );
	if ( utc ) {
		date.setUTCMonth( date.getUTCMonth() + months );
	} else {
		date.setMonth( date.getMonth() + months );
	}
	return date.getTime();
};

/**
 * The end of a bucket that starts whole calendar months after the one before, in UTC or
 * local time, so the last month of a range gets its own length rather than the month before's.
 *
 * @param previous - The start of the bucket before.
 * @param start    - The start of the bucket.
 * @return The bucket's end time, or null when the buckets aren't calendar months apart.
 */
const getCalendarMonthsEnd = ( previous: number, start: number ): number | null => {
	const from = new Date( previous );
	const to = new Date( start );
	for ( const utc of [ true, false ] ) {
		const months = utc
			? ( to.getUTCFullYear() - from.getUTCFullYear() ) * 12 + to.getUTCMonth() - from.getUTCMonth()
			: ( to.getFullYear() - from.getFullYear() ) * 12 + to.getMonth() - from.getMonth();
		if ( months > 0 && addMonths( previous, months, utc ) === start ) {
			return addMonths( start, months, utc );
		}
	}
	return null;
};

/**
 * Where a date falls on a date axis, or null when it is before the axis starts.
 *
 * On a band scale the date lands inside the bucket it cuts, in proportion to how far
 * through the bucket it is; a bucket's length is the gap to the next one, or for the last
 * the gap to the previous one, counted in calendar months when the buckets are months.
 *
 * @param scale - The chart's x scale: a time scale, or a band scale over dates.
 * @param date  - The date to place.
 * @return The position, or null when the date is before the axis starts.
 */
export function getCutoffPosition(
	scale: DateScale | undefined,
	date: Date
): CutoffPosition | null {
	const time = date.getTime();
	if ( ! scale || ! Number.isFinite( time ) ) {
		return null;
	}

	if ( ! scale.bandwidth || ! scale.step ) {
		const [ domainStart, domainEnd ] = scale.domain() as Date[];
		if ( ! ( domainStart instanceof Date ) || time <= domainStart.getTime() ) {
			return null;
		}
		const position = scale( date );
		return position === undefined || ! Number.isFinite( position )
			? null
			: {
					x: clampToRange( position, scale ),
					pastEnd: domainEnd instanceof Date && time > domainEnd.getTime(),
				};
	}

	const buckets = scale.domain();
	if ( ! buckets.length || ! buckets.every( bucket => bucket instanceof Date ) ) {
		return null;
	}
	const starts = ( buckets as Date[] ).map( bucket => bucket.getTime() );
	const index = starts.findLastIndex( start => start <= time );
	if ( index === -1 || ( index === 0 && starts[ 0 ] === time ) ) {
		return null;
	}

	const start = starts[ index ];
	const previous = starts[ index - 1 ] ?? start;
	const end =
		index + 1 < starts.length
			? starts[ index + 1 ]
			: ( getCalendarMonthsEnd( previous, start ) ?? start + ( start - previous ) );
	const length = end - start;
	const through = length > 0 ? ( time - start ) / length : 0;
	const fraction = Math.min( Math.max( through, 0 ), 1 );
	const step = scale.step();
	// A step spans the bar and the gap around it, so a cut on a bucket's first day falls in the gap.
	const bucketLeft = ( scale( buckets[ index ] as Date ) ?? 0 ) - ( step - scale.bandwidth() ) / 2;

	return {
		x: clampToRange( bucketLeft + fraction * step, scale ),
		pastEnd: index === starts.length - 1 && through >= 1,
	};
}
