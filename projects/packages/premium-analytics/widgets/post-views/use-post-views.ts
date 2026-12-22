/**
 * External dependencies
 */
import {
	hasComparisonEnabled,
	useStatsPost,
	type ReportParams,
	type StatsPostDay,
} from '@jetpack-premium-analytics/data';
import { getRangeBuckets, type DayRange } from '@jetpack-premium-analytics/datetime';
import {
	toDayRange,
	type ComparisonPeriodStarts,
} from '@jetpack-premium-analytics/widgets-toolkit';
import { useMemo } from '@wordpress/element';
/**
 * Internal dependencies
 */
import type { PostViewsPeriod } from './widget';

/**
 * One window of the post's views, in the shape `buildMetricTab` reads.
 */
type PostViewsReport = {
	summary: { views: number };
	data: Array< { date_start: string; date_end: string; views: number } >;
};

/**
 * Normalized Post views state: the view series of each period plus the request's
 * load/error flags.
 */
export interface PostViewsState {
	primary: PostViewsReport;
	/** The compared period, while comparison is on. */
	comparison?: PostViewsReport;
	/** Where each period starts, so the chart pairs their buckets by day. */
	periodStarts?: ComparisonPeriodStarts;
	postType?: string;
	isLoading: boolean;
	isFetching: boolean;
	isError: boolean;
	isPlaceholderData: boolean;
	refetch: () => void;
}

/**
 * Sum the post's daily view history into zero-filled buckets — missing days are
 * genuine zeroes, not gaps. Bucketed client-side since the endpoint's `weeks`
 * field only covers a fixed recent window.
 */
function bucketDays(
	days: StatsPostDay[],
	range: DayRange | undefined,
	period: PostViewsPeriod
): PostViewsReport {
	const buckets = range ? getRangeBuckets( range, period ) : [];
	const totals = new Map< string, number >( buckets.map( bucket => [ bucket.date, 0 ] ) );
	let views = 0;

	for ( const day of days ) {
		const bucket = buckets.find(
			candidate => day.date >= candidate.from && day.date <= candidate.to
		);
		if ( bucket ) {
			totals.set( bucket.date, ( totals.get( bucket.date ) ?? 0 ) + day.views );
			views += day.views;
		}
	}

	return {
		summary: { views },
		// The clipped bounds, so the tooltip names a month the range cuts by its days.
		data: buckets.map( bucket => ( {
			date_start: `${ bucket.from }T00:00:00`,
			date_end: `${ bucket.to }T23:59:59`,
			views: totals.get( bucket.date ) ?? 0,
		} ) ),
	};
}

/**
 * Fetch the scoped post's view trend and slice it to the report params' windows
 * client-side: the history covers every day, so the comparison needs no second
 * request. A `postId` of 0 disables the request.
 */
export default function usePostViews(
	postId: number,
	reportParams: ReportParams,
	period: PostViewsPeriod
): PostViewsState {
	const { data, isLoading, isFetching, isError, isPlaceholderData, refetch } = useStatsPost( {
		postId,
		// Matches the highlights card's fields so both share one `stats/post` query.
		fields: [ 'data', 'like_count', 'post' ],
	} );

	const periods = useMemo( () => {
		const days = data?.data ?? [];
		const range = toDayRange( reportParams.from, reportParams.to );
		const primary = bucketDays( days, range, period );
		const comparisonRange = hasComparisonEnabled( reportParams )
			? toDayRange( reportParams.compare_from, reportParams.compare_to )
			: undefined;

		return range && comparisonRange
			? {
					primary,
					comparison: bucketDays( days, comparisonRange, period ),
					periodStarts: { current: range.from, comparison: comparisonRange.from },
				}
			: { primary };
	}, [ data, period, reportParams ] );

	return {
		...periods,
		postType: data?.post?.post_type,
		isLoading,
		isFetching,
		isError,
		isPlaceholderData,
		refetch,
	};
}
