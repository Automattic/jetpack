import { __ } from '@wordpress/i18n';

// The at-limit copy is shared with the Library's disabled-upload tooltip and
// its at-limit drop notice, so every surface describes the cap identically.
export const FREE_TIER_AT_LIMIT_MESSAGE = __(
	'You’ve reached the free plan’s 5-video limit. Delete a video or upgrade to upload more.',
	'jetpack-videopress-pkg'
);

// Shown instead of the free-plan copy on WoA plans that don't include VideoPress
// (e.g. Personal). Those sites have no free allowance to run out of.
export const VIDEOPRESS_NOT_ON_PLAN_MESSAGE = __(
	'VideoPress isn’t included in your plan. Upgrade to add videos.',
	'jetpack-videopress-pkg'
);

// Stable id for the at-limit toast, so a user who keeps dropping files at the
// limit refreshes one notice instead of stacking a column of identical black
// bars: the notices store drops an existing notice with the same id on create.
// Shared across surfaces on purpose — the plan is one fact, and only one of
// these surfaces is on screen at a time.
export const FREE_TIER_AT_LIMIT_NOTICE_ID = 'vp-upload-at-limit';
