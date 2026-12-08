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

/** What a surface declares about its report controls; a control it leaves out has no limit. */
export type ReportControlsPolicy = {
	/**
	 * The period control.
	 */
	period?: {
		/**
		 * How many days back the surface shows, today included.
		 */
		days: number;

		/**
		 * Explains the locked periods.
		 */
		upsell?: DateLimitUpsellCopy;
	};

	/**
	 * The interval control.
	 */
	interval?: {
		/**
		 * The intervals the surface locks.
		 */
		locked: readonly LockableInterval[];

		/**
		 * Explains the locked intervals.
		 */
		upsell?: DateLimitUpsellCopy;
	};

	/**
	 * The comparison control: `false` withdraws it.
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
 * What a report scope takes from a controls policy.
 *
 * @param policy   - The policy; none leaves every control without limits.
 * @param timeZone - The site's reporting timezone.
 * @return The scope's date limits, and whether it offers a comparison.
 */
export function reportScopeFromControlsPolicy(
	policy: ReportControlsPolicy | null | undefined,
	timeZone: string
): Pick< ReportScope, 'dateLimits' | 'offersComparison' > {
	const { period, interval, comparison } = policy ?? {};
	const offersComparison = comparison !== false;

	if ( ! period && ! interval ) {
		return { offersComparison };
	}

	let earliestDate: Date | undefined;

	if ( period ) {
		// A window shorter than a day fails closed, to today, rather than opening every date.
		const days = Math.max( 1, Math.floor( period.days ) || 1 );
		const today = startOfDay( toLocalTZ( undefined, timeZone ) );

		earliestDate = startOfDay( subDays( today, days - 1 ) );
	}

	return {
		offersComparison,
		dateLimits: {
			earliestDate,
			lockedPresetIds: earliestDate ? presetsStartingBefore( earliestDate, timeZone ) : [],
			lockedIntervals: interval?.locked ?? NO_LOCKED_INTERVALS,
			upsell: period?.upsell,
			intervalUpsell: interval?.upsell,
		},
	};
}
