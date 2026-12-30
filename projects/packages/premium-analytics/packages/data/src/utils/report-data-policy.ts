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
import { addDays, startOfDay, sub } from 'date-fns';
/**
 * Internal dependencies
 */
import { LOCKABLE_INTERVALS, NO_LOCKED_INTERVALS, type IntervalType } from './interval';
import { presetsStartingBefore, type StatsDatePolicy } from './stats-date-policy';
import type { DateLimitUpsellCopy, ReportScope } from '../providers/report-scope';

/**
 * A stretch of site days; a bound left out is open.
 * `last` ends today, today included, and `from` and `to` are `YYYY-MM-DD`.
 */
export type PeriodWindow =
	{ last: { years?: number; months?: number; days?: number } } | { from?: string; to?: string };

/**
 * What the data of a report allows, with its period resolved; a key left out sets no limit.
 * The UI reflects it, and the endpoint serving the report is what enforces it.
 */
export type ReportDataPolicy = {
	/**
	 * The days that can be analyzed: those of any of these windows.
	 */
	period?: readonly PeriodWindow[];

	/**
	 * The intervals the data groups by.
	 */
	intervals?: readonly IntervalType[];

	/**
	 * Whether two periods compare: `false` withholds it.
	 */
	comparison?: false;
};

// Where a window outside the period lands: the longest of these the period still allows.
const PERIOD_FALLBACK_PRESETS = [
	PRESET_LAST_365_DAYS,
	PRESET_LAST_90_DAYS,
	PRESET_LAST_30_DAYS,
	PRESET_LAST_7_DAYS,
] as const;

/**
 * The first day of a window.
 *
 * @param window   - The window.
 * @param today    - The start of the site's day.
 * @param timeZone - The site's reporting timezone.
 * @return The day at its start, or undefined for a window open at its start.
 */
function firstDayOfWindow( window: PeriodWindow, today: Date, timeZone: string ): Date | undefined {
	if ( 'last' in window ) {
		const { years = 0, months = 0, days = 0 } = window.last;
		const firstDay = startOfDay( addDays( sub( today, { years, months, days } ), 1 ) );

		// A window that cannot be read fails closed, to today, rather than opening every date.
		return firstDay <= today ? firstDay : today;
	}

	if ( window.from === undefined ) {
		return undefined;
	}

	const firstDay = startOfDay( toLocalTZ( window.from, timeZone ) );

	return Number.isNaN( firstDay.getTime() ) ? today : firstDay;
}

/**
 * The first day a period allows.
 *
 * @param period   - The period's windows.
 * @param timeZone - The site's reporting timezone.
 * @return The day at its start, or undefined when a window is open at its start.
 */
function firstDayOfPeriod( period: readonly PeriodWindow[], timeZone: string ): Date | undefined {
	const today = startOfDay( toLocalTZ( undefined, timeZone ) );
	// Today at the latest, so the fallback preset stays inside: no window, or one yet to start.
	let earliest: Date = today;

	for ( const window of period ) {
		const firstDay = firstDayOfWindow( window, today, timeZone );

		if ( ! firstDay ) {
			return undefined;
		}

		if ( firstDay < earliest ) {
			earliest = firstDay;
		}
	}

	return earliest;
}

/**
 * The date policy a data policy sets, which the date controls and the route guards both read.
 * For now they reflect a period by its first day alone, and offer no comparison under one.
 *
 * @param policy   - The policy; none sets no limit.
 * @param timeZone - The site's reporting timezone.
 * @return The date policy.
 */
export function datePolicyFromDataPolicy(
	policy: ReportDataPolicy | null | undefined,
	timeZone: string
): StatsDatePolicy {
	const { period, intervals, comparison } = policy ?? {};
	const lockedIntervals = intervals
		? LOCKABLE_INTERVALS.filter( interval => ! intervals.includes( interval ) )
		: NO_LOCKED_INTERVALS;
	const offersComparison = comparison !== false && ! period;
	const earliestDate = period && firstDayOfPeriod( period, timeZone );

	if ( ! earliestDate ) {
		return { lockedPresetIds: [], lockedIntervals, offersComparison };
	}

	const lockedPresetIds = presetsStartingBefore( earliestDate, timeZone );

	return {
		earliestDate,
		lockedPresetIds,
		fallbackPresetId:
			PERIOD_FALLBACK_PRESETS.find( id => ! lockedPresetIds.includes( id ) ) ?? PRESET_TODAY,
		lockedIntervals,
		offersComparison,
	};
}

/**
 * How a report scope reflects a date policy.
 *
 * @param datePolicy       - The date policy.
 * @param upsell           - The copy beside what the policy locks.
 * @param upsell.period    - Beside the locked periods.
 * @param upsell.intervals - Beside the locked intervals.
 * @return The scope's date limits, and whether it offers a comparison.
 */
export function reportScopeFromDatePolicy(
	datePolicy: StatsDatePolicy,
	upsell: { period?: DateLimitUpsellCopy; intervals?: DateLimitUpsellCopy } = {}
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
			upsell: limitsWindow ? upsell.period : undefined,
			intervalUpsell: locksIntervals ? upsell.intervals : undefined,
		},
	};
}
