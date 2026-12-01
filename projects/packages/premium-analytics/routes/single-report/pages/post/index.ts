/**
 * External dependencies
 */
import { getPostTypeCopy } from '@jetpack-premium-analytics/widgets-toolkit';
import { __ } from '@wordpress/i18n';
/**
 * Internal dependencies
 */
import { postHeaderActions } from './header-actions';
import { postHeaderSlots } from './post-header-slots';
import { usePostWidgetTypes } from './post-type-titles';
import { usePostSections } from './use-post-sections';
import { usePostSummary } from './use-post-summary';
import type { PostSummary } from './use-post-summary';
import type { SingleReportAdapter } from '../../../components';

/**
 * The post page: the post's identity from the Stats `post` payload and core-data, the View
 * post action, the email sections pinned to the send window, and the cards titled for the type.
 */
export const postAdapter: SingleReportAdapter< PostSummary > = {
	useSummary: usePostSummary,
	untitledTitle: summary => getPostTypeCopy( summary.type ).untitled,
	headerSlots: postHeaderSlots,
	headerActions: postHeaderActions,
	useSections: usePostSections,
	useWidgetTypes: usePostWidgetTypes,
	notFoundDescription: () => __( "We couldn't find this post.", 'jetpack-premium-analytics-pkg' ),
};

export { usePostSummary, postHeaderSlots, usePostSections, type PostSummary };
