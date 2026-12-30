import { isWoASite } from '@automattic/jetpack-script-data';
import { useIsVideoPressUnlimited } from './use-is-videopress-unlimited';
import { useLibrary } from './use-library';
import { useUpload } from './use-upload';
import type { View } from '@wordpress/dataviews';

export type FreeTierState = {
	// Null means the site features are unavailable, not a free or paid plan.
	isFree: boolean | null;
	isAtomic: boolean;
	isUnlimited: boolean;
	videoCount: number;
	knownVideoCount?: number;
	videoCountKnown: boolean;
	limit: number;
	isAtLimit: boolean;
	// True on WoA plans without VideoPress. Not a free-plan limit: nothing can be uploaded.
	isIneligible: boolean;
};

// The free plan hosts 5 VideoPress videos; deleting one opens a slot. WordPress.com
// enforces it; the free-tier copy ( free-tier-notice ) names the number too.
const FREE_TIER_UPLOAD_LIMIT = 5;

// Minimal View used only to read totalItems from the listing query.
// `perPage: 1` keeps the payload tiny. The `type: 'videopress'` filter
// is load-bearing: the free-tier upload cap applies to VideoPress-hosted
// videos only, not to local video attachments, so the count must
// exclude them — otherwise a site with even one local (non-VideoPress)
// video attachment would falsely gate a free user's first upload.
const COUNT_VIEW: View = {
	type: 'table',
	page: 1,
	perPage: 1,
	fields: [],
	filters: [ { field: 'type', value: 'videopress', operator: 'is' } ],
	search: '',
	sort: { field: 'date', direction: 'desc' },
};

/**
 * Free-tier state derived from real data sources: server-side library
 * count via useLibrary, in-flight uploads via useUpload, plan-tier flags
 * via the Initial State boot payload, and atomic via script-data.
 *
 * @return Free-tier state.
 */
export function useFreeTier(): FreeTierState {
	const { paginationInfo, isSuccess } = useLibrary( COUNT_VIEW, { poll: false } );
	const { uploadQueue } = useUpload();
	const siteData =
		typeof JPVIDEOPRESS_INITIAL_STATE !== 'undefined'
			? JPVIDEOPRESS_INITIAL_STATE?.siteData
			: undefined;

	const access = siteData?.hasVideoPressAccess;
	const isFree = typeof access === 'boolean' ? ! access : null;

	const completed = paginationInfo?.totalItems ?? 0;
	const inFlight = uploadQueue.filter(
		u => u.status === 'uploading' || u.status === 'pending'
	).length;
	const videoCount = completed + inFlight;

	const isAtomic = isWoASite();
	const isUnlimited = useIsVideoPressUnlimited();

	// Only the free, non-unlimited tier is capped. `isUnlimited` (grandfathered
	// 2TB plans) and paid access come from signals independent of `isFree`, so
	// guard against an "unlimited yet free-flagged" combination wrongly gating
	// uploads.
	const isAtLimit = isFree === true && ! isUnlimited && videoCount >= FREE_TIER_UPLOAD_LIMIT;

	// Checked separately from the free tier: an ineligible site is refused even with
	// an empty library, and its copy must not claim a free-plan limit.
	const isIneligible = siteData?.isVideoPressEligible === false;

	return {
		isFree,
		isAtomic,
		isUnlimited,
		videoCount,
		...( isSuccess &&
		Number.isSafeInteger( paginationInfo?.totalItems ) &&
		paginationInfo.totalItems >= 0
			? { knownVideoCount: videoCount }
			: {} ),
		videoCountKnown: isSuccess && Number.isSafeInteger( videoCount ) && videoCount >= 0,
		limit: FREE_TIER_UPLOAD_LIMIT,
		isAtLimit,
		isIneligible,
	};
}
