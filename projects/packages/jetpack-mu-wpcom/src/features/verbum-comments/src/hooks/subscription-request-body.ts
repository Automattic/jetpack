import type { EmailPostsChange } from '../types.tsx';

export type EmailPostsSubscriptionBody = {
	delivery_frequency?: 'daily' | 'weekly' | 'instantly';
	track_source: 'verbum-subscription-modal' | 'verbum-toggle';
	post_id?: number;
};

/**
 * Build the POST body for `/read/site/{siteId}/post_email_subscriptions/{new,update,delete}`.
 *
 * @param change    - Subscription change payload.
 * @param rawPostId - Current post ID from VerbumComments, when available.
 * @return Request body for the REST endpoint.
 */
export function buildEmailPostsSubscriptionBody(
	change: EmailPostsChange,
	rawPostId?: number | string
): EmailPostsSubscriptionBody {
	if ( change.type === 'frequency' ) {
		return {
			delivery_frequency: change.value,
			track_source: change.trackSource,
		};
	}

	const postId = Number( rawPostId );
	return {
		track_source: change.trackSource,
		...( change.value && Number.isInteger( postId ) && postId > 0 ? { post_id: postId } : {} ),
	};
}
