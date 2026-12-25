import { select } from '@wordpress/data';

export const shouldShowNewsletterMenu = () => {
	const postType = select( 'core/editor' ).getCurrentPostType();
	const isPost = postType === 'post';
	return isPost;
};
