/**
 * External dependencies
 */
import { deriveComparisonRange, hasComparisonEnabled } from '@jetpack-premium-analytics/data';
import { decodeDateSearchParam } from '@jetpack-premium-analytics/routing';
import type { ComparisonPresetId, DateRange } from '@jetpack-premium-analytics/datetime';

type DateParams = Record< string, unknown >;

/**
 * The comparison the reader picked in an edit of the date control, if they picked one.
 *
 * A new window moves the comparison with it, and may fall back to another preset: that is not a pick.
 *
 * @param applied  - The date params on the URL.
 * @param next     - The date params the control hands over.
 * @param timeZone - The site's reporting zone.
 * @return The comparison, with no range when switched off; undefined when the reader left it alone.
 */
export function readComparisonEdit(
	applied: DateParams,
	next: DateParams,
	timeZone: string
): { range?: DateRange; presetId?: ComparisonPresetId } | undefined {
	const isEnabled = hasComparisonEnabled( next );

	if ( ! isEnabled ) {
		return hasComparisonEnabled( applied ) ? {} : undefined;
	}

	const carried = deriveComparisonRange( {
		...applied,
		from: next.from as string | undefined,
		to: next.to as string | undefined,
		preset: next.preset as string | undefined,
	} as Parameters< typeof deriveComparisonRange >[ 0 ] );

	if ( carried && carried.compare_preset === next.compare_preset ) {
		return undefined;
	}

	return {
		range: {
			from: decodeDateSearchParam( next.compare_from as string | undefined, timeZone ),
			to: decodeDateSearchParam( next.compare_to as string | undefined, timeZone ),
		},
		presetId: next.compare_preset as ComparisonPresetId | undefined,
	};
}
