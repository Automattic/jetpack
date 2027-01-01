/**
 * External dependencies
 */
import { getStatsHistoryWindow, startsBeforePolicy } from '@jetpack-premium-analytics/data';
import {
	getRangeBuckets,
	parseSiteDateTime,
	type DayRange,
	type RangeBucketPeriod,
} from '@jetpack-premium-analytics/datetime';
import { Link } from '@jetpack-premium-analytics/externals';
import { formatDate } from '@jetpack-premium-analytics/formatters';
import { __, sprintf } from '@wordpress/i18n';
import { lock } from '@wordpress/icons';
/**
 * Internal dependencies
 */
import { useTrackEvent } from '../../hooks/use-track-event';
import { ChartEmptyState } from '../chart-empty-state';
import { useStatsUpgradeLinkProps } from '../stats-upgrade-link';
import styles from './history-lock.module.scss';

/**
 * The first day the plan covers, when a range starting at `from` reaches before it.
 *
 * @param from - The range's start; undefined, as for All time, counts as before.
 * @return The plan's first day, or undefined when the range is inside the window or the plan has none.
 */
export function getHistoryLockStart( from: Date | undefined ): Date | undefined {
	const earliestDate = parseSiteDateTime( getStatsHistoryWindow()?.earliest_date );
	return earliestDate && startsBeforePolicy( from, { earliestDate } ) ? earliestDate : undefined;
}

export type HistoryWindowSplit = {
	/** The first day the plan covers, when the range starts before it. */
	historyStart?: Date;
	/** An empty point for each bucket wholly before the window's first bucket, oldest first. */
	gaps: Array< { date: Date; endDate?: Date; value: null } >;
	/** The part of the range the plan covers. */
	covered: DayRange;
};

/**
 * Splits a range at the plan's history window, for a chart that shades what the plan leaves out.
 *
 * @param range  - The range the reader picked.
 * @param period - The chart's bucket size.
 * @return The buckets before the window's first bucket, and the days the plan covers.
 */
export function splitRangeAtHistoryWindow(
	range: DayRange,
	period: RangeBucketPeriod
): HistoryWindowSplit {
	const historyStart = getHistoryLockStart( parseSiteDateTime( range.from ) );
	const firstDay = getStatsHistoryWindow()?.earliest_date;
	if ( ! historyStart || ! firstDay ) {
		return { gaps: [], covered: range };
	}

	const firstBucket =
		getRangeBuckets( { from: firstDay, to: firstDay }, period )[ 0 ]?.date ?? firstDay;
	const gaps = getRangeBuckets( { from: range.from, to: firstDay }, period ).flatMap( bucket => {
		const date = parseSiteDateTime( bucket.from );
		const endDate = parseSiteDateTime( bucket.to );
		return date && bucket.date < firstBucket
			? [ { date, ...( endDate ? { endDate } : {} ), value: null } ]
			: [];
	} );

	return { historyStart, gaps, covered: { from: firstDay, to: range.to } };
}

type HistoryLockProps = {
	/** The first day the site's plan covers. */
	earliestDate: Date;
};

/**
 * A widget body for a range that reaches before the plan's history window: a lock, the first day the plan covers and a quiet Upgrade link.
 *
 * @param props              - Component props.
 * @param props.earliestDate - The first day the site's plan covers.
 * @return The lock.
 */
export function HistoryLock( { earliestDate }: HistoryLockProps ) {
	const trackEvent = useTrackEvent();
	const upgradeLink = useStatsUpgradeLinkProps( 'jetpack-premium-analytics-history-lock' );

	return (
		<div className={ styles.root }>
			<ChartEmptyState
				icon={ lock }
				text={ sprintf(
					/* translators: %s: a date, such as "November 11, 2026". */
					__( 'Your plan includes this data from %s.', 'jetpack-premium-analytics-pkg' ),
					formatDate( earliestDate )
				) }
				link={
					upgradeLink && {
						...upgradeLink,
						label: __( 'Upgrade', 'jetpack-premium-analytics-pkg' ),
						onClick: () =>
							trackEvent( 'jetpack_premium_analytics_plan_upgrade_click', {
								feature: 'history',
								source: 'history_lock',
							} ),
					}
				}
			/>
		</div>
	);
}

/**
 * The copy and upgrade link a time-series chart draws in its shade before the history window.
 *
 * @param root0              - Component props.
 * @param root0.earliestDate - The first day the site's plan covers.
 * @return The label.
 */
export function HistoryCutoffLabel( { earliestDate }: HistoryLockProps ) {
	const trackEvent = useTrackEvent();
	const upgradeLink = useStatsUpgradeLinkProps( 'jetpack-premium-analytics-history-cutoff' );

	return (
		<>
			{ sprintf(
				/* translators: %s: a date, such as "November 11, 2026". */
				__( 'Your plan includes data from %s.', 'jetpack-premium-analytics-pkg' ),
				formatDate( earliestDate )
			) }{ ' ' }
			{ upgradeLink && (
				<Link
					{ ...upgradeLink }
					onClick={ () =>
						trackEvent( 'jetpack_premium_analytics_plan_upgrade_click', {
							feature: 'history',
							source: 'chart_cutoff',
						} )
					}
				>
					{ __( 'Upgrade', 'jetpack-premium-analytics-pkg' ) }
				</Link>
			) }
		</>
	);
}
