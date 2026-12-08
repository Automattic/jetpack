/**
 * External dependencies
 */
import {
	PRESET_LAST_30_DAYS,
	PRESET_LAST_365_DAYS,
	PRESET_LAST_7_DAYS,
	PRESET_LAST_90_DAYS,
	PRESET_TODAY,
	toLocalTZ,
} from '@jetpack-premium-analytics/datetime';
import { startOfDay, subDays } from 'date-fns';
/**
 * Internal dependencies
 */
import { NO_LOCKED_INTERVALS, type LockableInterval } from './interval';
import { presetsStartingBefore, type StatsDatePolicy } from './stats-date-policy';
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

// Where a window outside the history lands: the longest of these the history still shows.
const HISTORY_FALLBACK_PRESETS = [
	PRESET_LAST_365_DAYS,
	PRESET_LAST_90_DAYS,
	PRESET_LAST_30_DAYS,
	PRESET_LAST_7_DAYS,
] as const;

/**
 * The date policy a data policy sets, which the date controls and the route guards both read.
 *
 * @param policy   - The policy; none sets no limit.
 * @param timeZone - The site's reporting timezone.
 * @return The date policy.
 */
export function datePolicyFromDataPolicy(
	policy: ReportDataPolicy | null | undefined,
	timeZone: string
): StatsDatePolicy {
	const { history, intervals, comparison } = policy ?? {};
	const lockedIntervals = intervals?.locked ?? NO_LOCKED_INTERVALS;
	const offersComparison = comparison !== false;

	if ( ! history ) {
		return { lockedPresetIds: [], lockedIntervals, offersComparison };
	}

	// A history shorter than a day fails closed, to today, rather than opening every date.
	const days = Math.max( 1, Math.floor( history.days ) || 1 );
	const today = startOfDay( toLocalTZ( undefined, timeZone ) );
	const earliestDate = startOfDay( subDays( today, days - 1 ) );
	const lockedPresetIds = presetsStartingBefore( earliestDate, timeZone );

	return {
		earliestDate,
		lockedPresetIds,
		fallbackPresetId:
			HISTORY_FALLBACK_PRESETS.find( id => ! lockedPresetIds.includes( id ) ) ?? PRESET_TODAY,
		lockedIntervals,
		offersComparison,
	};
}

/**
 * How a report scope reflects a date policy.
 *
 * @param datePolicy       - The date policy.
 * @param upsell           - The copy beside what the policy locks.
 * @param upsell.history   - Beside the locked periods.
 * @param upsell.intervals - Beside the locked intervals.
 * @return The scope's date limits, and whether it offers a comparison.
 */
export function reportScopeFromDatePolicy(
	datePolicy: StatsDatePolicy,
	upsell: { history?: DateLimitUpsellCopy; intervals?: DateLimitUpsellCopy } = {}
): Pick< ReportScope, 'dateLimits' | 'offersComparison' > {
	const { earliestDate, lockedPresetIds, lockedIntervals, offersComparison } = datePolicy;
	const limitsWindow = !! datePolicy.fallbackPresetId;
	const locksIntervals = lockedIntervals.length > 0;

	if ( ! limitsWindow && ! locksIntervals ) {
		return { offersComparison };
	}

	return {
		offersComparison,
		dateLimits: {
			earliestDate,
			lockedPresetIds,
			lockedIntervals,
			upsell: limitsWindow ? upsell.history : undefined,
			intervalUpsell: locksIntervals ? upsell.intervals : undefined,
		},
	};
}
