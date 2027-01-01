/**
 * External dependencies
 */
import {
	computeDateRangeFromPreset,
	normalizeReportParams,
	withDefaultComparison,
} from '@jetpack-premium-analytics/data';
import {
	PRESET_ALL_TIME,
	isSelectablePreset,
	isYearPresetId,
} from '@jetpack-premium-analytics/datetime';
import {
	REPORT_DATE_PARAM_KEYS,
	omitComparisonReportParams,
	pickReportOriginWindowParams,
	toReportOriginWindowParams,
} from '@jetpack-premium-analytics/routing';

type NormalizeInput = Parameters< typeof normalizeReportParams >[ 0 ];

/**
 * The date params the single-report route seeds its URL with.
 *
 * A link in opens the page on the linking window, or on all time when it carries none, and
 * keeps the linking window for the breadcrumbs; a reload keeps the page's own range.
 * `useDetailDateControls` anchors the all-time start.
 *
 * @param search                   - The current route search params.
 * @param resourceId               - The page's entity ID. Links never carry it under the scope param, so
 *                                 a missing or mismatched one marks an arrival.
 * @param options                  - What the page declares.
 * @param options.scopeParam       - The search param the page keeps its entity ID under.
 * @param options.offersComparison - Whether the page compares its range with an earlier one.
 * @return The normalized report params plus the origin-window params.
 */
export function seedDetailDateParams(
	search: Record< string, unknown >,
	resourceId: string,
	{
		scopeParam = 'post_id',
		offersComparison = false,
	}: { scopeParam?: string; offersComparison?: boolean } = {}
): Record< string, unknown > {
	if ( search[ scopeParam ] === resourceId ) {
		const origin = pickReportOriginWindowParams( search );

		return {
			...normalizeReportParams( search as NormalizeInput ),
			// A URL saved without an origin returns as a page opened without a window does.
			...( Object.keys( origin ).length ? origin : toReportOriginWindowParams( {} ) ),
		};
	}

	// All time is left out: the page anchors it on its own entity, not the linking page's start.
	const linksAWindow =
		search.preset !== PRESET_ALL_TIME &&
		( isSelectablePreset( search.preset ) ||
			isYearPresetId( search.preset ) ||
			( !! search.from && !! search.to ) );

	if ( linksAWindow ) {
		// Detail pages have no bucket or step control, so the range picks its own bucket; the
		// origin window keeps what is dropped for the way back.
		const linked = offersComparison ? { ...search } : omitComparisonReportParams( search );
		delete linked.interval;
		delete linked.step;

		return {
			...normalizeReportParams( linked as NormalizeInput ),
			...toReportOriginWindowParams( search ),
		};
	}

	const withoutWindow = { ...search };
	for ( const key of REPORT_DATE_PARAM_KEYS ) {
		delete withoutWindow[ key ];
	}
	const allTime = computeDateRangeFromPreset( PRESET_ALL_TIME );
	const seeded = normalizeReportParams( {
		...withoutWindow,
		preset: PRESET_ALL_TIME,
		from: allTime?.from,
		to: allTime?.to,
	} as NormalizeInput );

	return {
		// All time compares with nothing, but the range the reader picks next takes the comparison from the URL.
		...( offersComparison ? withDefaultComparison( seeded ) : seeded ),
		...toReportOriginWindowParams( search ),
	};
}
