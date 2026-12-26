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

/**
 * Where a date falls on a date axis, or null when it is before the axis starts.
 *
 * On a band scale the date lands inside the bucket it cuts, in proportion to how far
 * through the bucket it is; a bucket's length is the gap to the next one, or to the
 * previous one for the last.
 *
 * @param scale - The chart's x scale: a time scale, or a band scale over dates.
 * @param date  - The date to place.
 * @return The x position in SVG coordinates, kept within the plot.
 */
export function getCutoffPosition( scale: DateScale | undefined, date: Date ): number | null {
	const time = date.getTime();
	if ( ! scale || ! Number.isFinite( time ) ) {
		return null;
	}

	if ( ! scale.bandwidth || ! scale.step ) {
		const [ domainStart ] = scale.domain() as Date[];
		if ( ! ( domainStart instanceof Date ) || time <= domainStart.getTime() ) {
			return null;
		}
		const position = scale( date );
		return position === undefined || ! Number.isFinite( position )
			? null
			: clampToRange( position, scale );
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
	const length =
		index + 1 < starts.length
			? starts[ index + 1 ] - start
			: start - ( starts[ index - 1 ] ?? start );
	const fraction = length > 0 ? Math.min( Math.max( ( time - start ) / length, 0 ), 1 ) : 0;
	const step = scale.step();
	// A step spans the bar and the gap around it, so a cut on a bucket's first day falls in the gap.
	const bucketLeft = ( scale( buckets[ index ] as Date ) ?? 0 ) - ( step - scale.bandwidth() ) / 2;

	return clampToRange( bucketLeft + fraction * step, scale );
}
