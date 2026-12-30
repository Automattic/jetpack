/**
 * External dependencies
 */
import { select } from '@wordpress/data';
/**
 * Types
 */
import type { Block } from '@wordpress/blocks';

/**
 * Get the top-level blocks of the post being edited.
 *
 * With "Show template" on, `getBlocks()` returns the template's blocks and leaves out the post's,
 * which the Post Content block controls.
 *
 * @return {Array} The post's top-level blocks.
 */
export const getPostBlocks = (): Array< Block > => {
	const { getBlocks, getBlocksByName, getBlockParentsByBlockName } = select( 'core/block-editor' );
	const { getEditorBlocks, getRenderingMode } = select( 'core/editor' );

	if ( getRenderingMode() === 'post-only' ) {
		return getBlocks();
	}

	// A Post Content block inside a Query Loop shows some other post.
	const postContentId = getBlocksByName( 'core/post-content' ).find(
		clientId => getBlockParentsByBlockName( clientId, 'core/query' ).length === 0
	);

	return postContentId ? getBlocks( postContentId ) : getEditorBlocks();
};
