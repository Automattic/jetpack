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
	const { areInnerBlocksControlled, getBlocks, getBlocksByName } = select( 'core/block-editor' );
	const { getEditorBlocks, getRenderingMode } = select( 'core/editor' );

	if ( getRenderingMode() !== 'template-locked' ) {
		return getBlocks();
	}

	// Post Content doesn't control its blocks in a Query Loop, where it shows another post, or in the
	// code editor, where it isn't rendered.
	const postContentId = getBlocksByName( 'core/post-content' ).find( clientId =>
		areInnerBlocksControlled( clientId )
	);

	return postContentId ? getBlocks( postContentId ) : getEditorBlocks();
};
