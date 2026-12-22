/**
 * External dependencies
 */
import {
	PRESET_ALL_TIME,
	isSelectablePreset,
	isYearPresetId,
	parseDateStepId,
	readSiteTimestamp,
	toComparisonPresetId,
	type SelectablePresetId,
	type ComparisonPresetId,
	type ComputablePresetId,
	type PrimaryPresetId,
} from '@jetpack-premium-analytics/datetime';
/**
 * Internal dependencies
 */
import { getDefaultQueryParams, withComparisonPreset } from '../defaults';
import { toAiCompanyScope } from './ai-company';
import {
	NO_LOCKED_INTERVALS,
	resolveIntervalForRange,
	type IntervalType,
	type LockableInterval,
} from './interval';
import { computeDateRangeFromPreset } from './preset-date-range';
import { toAuthorId, toPostId } from './to-post-id';
import type { DateType } from './types';

export type { IntervalType };

/**
 * Re-export SelectablePresetId as PresetType for backward compatibility.
 * The canonical type now lives in `@jetpack-premium-analytics/datetime`.
 */
export type PresetType = SelectablePresetId;

/** The computable presets a report URL can carry. */
export type ReportPresetId = ComputablePresetId;

/*
 * ReportParams are the expected params present in the client URL.
 * They aren't meant to be the reports params
 * of the API endpoint (RequestReportOrdersParams)
 */
export type ReportParams = {
	from: string;
	to: string;
	preset?: ReportPresetId;
	interval: IntervalType;
	step?: string; // How the window steps, set by the date arrows; see `planDateStep`.
	period?: string;
	compare_from?: string;
	compare_to?: string;
	compare_preset?: ComparisonPresetId;
	comp?: '1';
	section?: string;
	date_type?: DateType; // Unset by default, so the server applies the merchant's WooCommerce date type.
	post_id?: string | number; // Scopes a report to a single post/page (detail page). String from the URL; numeric at the query layer.
	author_id?: string | number; // Scopes a report to a single author (author detail page). Same string/number split as `post_id`.
	company?: string; // Scopes an edge report to one AI company (AI company page), by the `company_key` the edge templates give it.
};

type PartialComparisonFields = Partial<
	Pick< ReportParams, 'comp' | 'compare_from' | 'compare_to' >
>;

// Whether comparison is enabled. `comp` is compared loosely because the
// router JSON-parses search values, so an unquoted URL (hand-edited, or an
// older link builder) can deliver the number 1 instead of the string '1'.
export function hasComparisonEnabled< T extends PartialComparisonFields >( p: T ) {
	return String( p.comp ) === '1' && !! p.compare_from?.trim() && !! p.compare_to?.trim();
}

type NormalizeReportParamsArgType = Omit< ReportParams, 'from' | 'to' | 'interval' | 'preset' > & {
	from?: string;
	to?: string;
	interval?: string;
	preset?: PrimaryPresetId;
};

/**
 * Unnormalized date-window fields from report search params.
 */
type ReportDateWindowSearch = Pick<
	NormalizeReportParamsArgType,
	'from' | 'to' | 'interval' | 'preset'
>;

/**
 * A URL timestamp as the reader meant it: an unencoded `+` in a pasted link reaches the
 * router as a space, and the request params must not carry that space on to WPCOM.
 *
 * @param value - The raw search value.
 * @return The value with its offset restored, or as given when it is not a timestamp.
 */
function canonicalTimestamp< T extends string | undefined >( value: T ): T {
	return typeof value === 'string'
		? ( ( readSiteTimestamp( value )?.value ?? value ) as T )
		: value;
}

/** Returns normalized report params, falling back to the defaults for anything absent. */
export function normalizeReportParams(
	search?: NormalizeReportParamsArgType,
	defaultPreset?: PresetType,
	{ lockedIntervals = NO_LOCKED_INTERVALS }: { lockedIntervals?: readonly LockableInterval[] } = {}
): ReportParams {
	const defaults = getDefaultQueryParams( false, defaultPreset );

	let preset: ReportPresetId | undefined;
	if (
		search?.preset &&
		( isSelectablePreset( search.preset ) || isYearPresetId( search.preset ) )
	) {
		preset = search.preset;
	} else if ( search?.preset === PRESET_ALL_TIME && search?.from && search?.to ) {
		// Only honour the URL's all-time start next to the range the section
		// wrote — it lets widgets tell all-time apart from a same-dated single year.
		preset = search.preset;
	} else if ( ! search?.from && ! search?.to ) {
		preset = defaults.preset;
	}

	// All-time preserves the URL's start (the year surface may later resolve it
	// site-specific); an unresolvable preset is cleared instead of going stale.
	let presetRange: ReturnType< typeof computeDateRangeFromPreset >;
	if ( preset ) {
		const computedRange = computeDateRangeFromPreset( preset );
		if ( computedRange ) {
			presetRange =
				preset === PRESET_ALL_TIME
					? { ...computedRange, from: search?.from ?? computedRange.from }
					: computedRange;
		} else {
			preset = undefined;
		}
	}

	const from = presetRange?.from ?? canonicalTimestamp( search?.from ) ?? defaults.from;
	const to = presetRange?.to ?? canonicalTimestamp( search?.to ) ?? defaults.to;

	const interval = resolveIntervalForRange( preset, from, to, search?.interval, lockedIntervals );

	const postId = toPostId( search?.post_id );
	const authorId = toAuthorId( search?.author_id );
	const company = toAiCompanyScope( search?.company );
	// Only a hand-picked window carries its step: a preset steps by its own unit.
	const step = preset ? undefined : parseDateStepId( search?.step );

	const normalized: ReportParams = {
		from,
		to,
		interval,
		preset,
		...( step ? { step } : {} ),
		...( typeof search?.period === 'string' ? { period: search.period } : {} ),
		// Preserve the post_id / author_id / company scope so detail-page widgets stay bound
		// to their resource; drop an invalid one so a hand-edited deep link can't
		// reach Stats.
		...( postId > 0 ? { post_id: postId } : {} ),
		...( authorId > 0 ? { author_id: authorId } : {} ),
		...( company ? { company } : {} ),
	};

	// Comparison is on only where the URL turns it on; a fresh load gets its default from the
	// routes' `seedSiteDateParams`.
	if ( search && hasComparisonEnabled( search ) ) {
		// A preset window was re-read as today's above, so its comparison preset is measured again
		// from it; a hand-picked window, or one that cannot be measured, keeps the URL's comparison.
		const comparisonPresetId = presetRange && toComparisonPresetId( search.compare_preset );
		const measured = comparisonPresetId && withComparisonPreset( normalized, comparisonPresetId );
		if ( measured?.comp ) {
			return measured;
		}

		normalized.compare_from = canonicalTimestamp( search.compare_from );
		normalized.compare_to = canonicalTimestamp( search.compare_to );
		normalized.compare_preset = search.compare_preset;
		normalized.comp = '1';
	}

	return normalized;
}

/**
 * Whether report date params are incomplete or the interval is invalid for the window the report reads.
 */
export function needsReportDateParamsSeed(
	search?: ReportDateWindowSearch,
	lockedIntervals?: readonly LockableInterval[]
): boolean {
	if ( ! search?.from || ! search?.to || ! search?.interval ) {
		return true;
	}

	// A pasted link's decoded offset is rewritten into the URL as the reader meant it.
	if (
		canonicalTimestamp( search.from ) !== search.from ||
		canonicalTimestamp( search.to ) !== search.to
	) {
		return true;
	}

	// Against the window the widgets read: a preset names today's dates, not the ones the URL kept.
	return (
		normalizeReportParams( search, undefined, { lockedIntervals } ).interval !== search.interval
	);
}
