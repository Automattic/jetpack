import { registerBlockType } from '@wordpress/blocks';
import { addFilter } from '@wordpress/hooks';
import { CAROUSEL_BLOCK_NAME } from '../consts';
import { settings } from '../synced-newspack-blocks/blocks/carousel';

/**
 * Set the name of the block transformation
 *
 * @param {string} name - The name of the block
 * @return {string} The potentially-transformed block name
 */
function setBlockTransformationName( name ) {
	return name !== 'newspack-blocks/carousel' ? name : CAROUSEL_BLOCK_NAME;
}

addFilter(
	'blocks.transforms_from_name',
	'set-transformed-block-name',
	setBlockTransformationName
);

// Newspack's carousel styles target its original block class, which the front end keeps but the renamed block loses in the editor.
// Consumers could previously use a different class, but that support was removed here:
// https://github.com/Automattic/newspack-blocks/pull/2289
addFilter(
	'blocks.getBlockDefaultClassName',
	'jetpack-mu-wpcom/newspack-carousel-class-name',
	( className, blockName ) =>
		blockName === CAROUSEL_BLOCK_NAME ? 'wp-block-newspack-blocks-carousel' : className
);

registerBlockType( CAROUSEL_BLOCK_NAME, {
	...settings,
	category: 'widgets',
} );
