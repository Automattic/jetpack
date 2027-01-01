/**
 * Internal dependencies
 */
import { getPostBlocks } from './get-post-blocks.ts';
import type { Block } from '../types.ts';

/**
 * Recursively get all blocks from the post, including nested innerBlocks
 * @return {Array} Array of all blocks in the post
 */
export const getAllBlocks = (): Array< Block > => {
	const topLevelBlocks = getPostBlocks();
	const allBlocks: Array< Block > = [];

	const processBlock = ( block: Block ) => {
		allBlocks.push( block );

		if ( block.innerBlocks?.length ) {
			block.innerBlocks.forEach( processBlock );
		}
	};

	topLevelBlocks.forEach( processBlock );

	return allBlocks;
};
