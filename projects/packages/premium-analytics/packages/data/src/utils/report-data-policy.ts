/**
 * External dependencies
 */
import {
	computePrimaryRange,
	MENU_SURFACE_PRESETS_WITH_ALL_TIME,
	toLocalTZ,
	type QuickSurfacePresetId,
} from '@jetpack-premium-analytics/datetime';
import { startOfDay, subDays } from 'date-fns';
/**
 * Internal dependencies
 */
import { NO_LOCKED_INTERVALS, type LockableInterval } from './interval';
import type { DateLimitUpsellCopy, ReportScope } from '../providers/report-scope';

/**
 * What the data of a report offers; a key left out sets no limit.
 * The UI reflects it, and the endpoint serving the report is what enforces it.
 */
export type ReportDataPolicy = {
	/**
	 * How far back the data goes.
	 */
	history?: {
		/**
		 * How many days of data there are, today included.
		 */
		days: number;
	};

	/**
	 * The intervals the data groups by.
	 */
	intervals?: {
		/**
		 * The intervals withheld.
		 */
		locked: readonly LockableInterval[];
	};

	/**
	 * Whether two periods compare: `false` withholds it.
	 */
	comparison?: false;
};

/**
 * The periods a window locks: the ones that start before its first day.
 *
 * @param earliestDate - The first day the window shows.
 * @param timeZone     - The site's reporting timezone.
 * @return The locked presets.
 */
export function presetsStartingBefore(
	earliestDate: Date,
	timeZone: string
): QuickSurfacePresetId[] {
	return MENU_SURFACE_PRESETS_WITH_ALL_TIME.filter( id => {
		const from = computePrimaryRange( id, timeZone )?.from;

		return ! from || from < earliestDate;
	} );
}

/**
 * How a report scope reflects a data policy.
 *
 * @param policy           - The policy; none sets no limit.
 * @param timeZone         - The site's reporting timezone.
 * @param upsell           - The copy beside what the policy withholds.
 * @param upsell.history   - Beside the periods the history locks.
 * @param upsell.intervals - Beside the locked intervals.
 * @return The scope's date limits, and whether it offers a comparison.
 */
export function reportScopeFromDataPolicy(
	policy: ReportDataPolicy | null | undefined,
	timeZone: string,
	upsell: { history?: DateLimitUpsellCopy; intervals?: DateLimitUpsellCopy } = {}
): Pick< ReportScope, 'dateLimits' | 'offersComparison' > {
	const { history, intervals, comparison } = policy ?? {};
	const offersComparison = comparison !== false;

	if ( ! history && ! intervals ) {
		return { offersComparison };
	}

	let earliestDate: Date | undefined;

	if ( history ) {
		// A history shorter than a day fails closed, to today, rather than opening every date.
		const days = Math.max( 1, Math.floor( history.days ) || 1 );
		const today = startOfDay( toLocalTZ( undefined, timeZone ) );

		earliestDate = startOfDay( subDays( today, days - 1 ) );
	}

	return {
		offersComparison,
		dateLimits: {
			earliestDate,
			lockedPresetIds: earliestDate ? presetsStartingBefore( earliestDate, timeZone ) : [],
			lockedIntervals: intervals?.locked ?? NO_LOCKED_INTERVALS,
			upsell: history ? upsell.history : undefined,
			intervalUpsell: intervals ? upsell.intervals : undefined,
		},
	};
}
