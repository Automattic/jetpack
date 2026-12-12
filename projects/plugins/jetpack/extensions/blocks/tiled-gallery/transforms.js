import { createBlock, getBlockType } from '@wordpress/blocks';
import metadata from './block.json';

/**
 * Filter valid images
 *
 * @param {Array} images - Array of image objects
 * @return {Array} Array of image objects which have id and url
 */
function getValidImages( images = [] ) {
	return images.filter( ( { id, url } ) => id && url );
}

/**
 * Normalize a caption value (string or RichTextData) to a non-empty string.
 *
 * @param {string|object} caption - Raw caption value.
 * @return {string|undefined} Normalized caption string, or undefined if empty.
 */
function getCaptionText( caption ) {
	const text = typeof caption === 'string' ? caption : caption?.toString?.();
	return text || undefined;
}

/**
 * Resolve an image's caption from the image item or the block's captions map.
 *
 * @param {object} image    - Image object.
 * @param {object} captions - Map of image ID to caption.
 * @return {string|undefined} Resolved caption string, if any.
 */
function getImageCaption( image, captions ) {
	return getCaptionText( image?.caption ) ?? captions?.[ String( image?.id ) ];
}

/**
 * Build Tiled Gallery attributes from valid images, preserving captions in a side map.
 *
 * @param {Array} validImages - Array of valid image objects.
 * @return {object} Block attributes object.
 */
function buildTiledGalleryAttributes( validImages ) {
	const captions = {};
	validImages.forEach( ( { id, caption } ) => {
		const text = getCaptionText( caption );
		if ( text ) {
			captions[ String( id ) ] = text;
		}
	} );

	return {
		images: validImages.map( ( { id, url, link, alt } ) => ( {
			id,
			url,
			link,
			alt,
		} ) ),
		ids: validImages.map( ( { id } ) => id ),
		...( Object.keys( captions ).length > 0 && { captions } ),
	};
}

/**
 * Remove caption entries for images that are no longer in the gallery.
 *
 * @param {Array}  images   - Remaining image objects.
 * @param {object} captions - Existing captions map.
 * @return {object|undefined} Pruned captions map, or undefined if empty.
 */
export function pruneCaptions( images, captions ) {
	if ( ! captions ) {
		return undefined;
	}
	const remainingIds = new Set( images.map( ( { id } ) => String( id ) ) );
	const next = {};
	for ( const [ id, caption ] of Object.entries( captions ) ) {
		if ( remainingIds.has( id ) && caption ) {
			next[ id ] = caption;
		}
	}
	return Object.keys( next ).length > 0 ? next : undefined;
}

const transforms = {
	from: [
		{
			type: 'block',
			isMultiBlock: true,
			blocks: [ 'core/image' ],
			isMatch: images => getValidImages( images ).length > 0,
			transform: images => {
				const validImages = getValidImages( images );
				return createBlock( metadata.name, buildTiledGalleryAttributes( validImages ) );
			},
		},
		{
			type: 'block',
			blocks: [ 'core/gallery', 'jetpack/slideshow' ],
			transform: ( { images = [] }, innerBlocks ) => {
				if ( ! images.length && innerBlocks?.length ) {
					images = innerBlocks
						.filter( b => b.name === 'core/image' && b.attributes?.url )
						.map( ( { attributes } ) => ( {
							id: attributes.id,
							url: attributes.url,
							link: attributes.href,
							alt: attributes.alt,
							caption: attributes.caption,
						} ) );
				}
				const validImages = getValidImages( images );
				if ( validImages.length > 0 ) {
					return createBlock( metadata.name, buildTiledGalleryAttributes( validImages ) );
				}
				return createBlock( metadata.name );
			},
		},
	],
	to: [
		{
			type: 'block',
			blocks: [ 'core/gallery' ],
			transform: ( { images = [], ids, columns, linkTo, captions } ) => {
				if ( images.length > 0 && getBlockType( 'core/image' ) ) {
					const innerBlocks = images.map( image => {
						const caption = getImageCaption( image, captions );
						return createBlock( 'core/image', {
							id: image.id ? parseInt( image.id, 10 ) : null,
							url: image.url,
							alt: image.alt,
							linkDestination: linkTo,
							...( caption && { caption } ),
						} );
					} );
					return createBlock( 'core/gallery', { columns, imageCrop: true, linkTo }, innerBlocks );
				}
				return createBlock( 'core/gallery', {
					images: images.map( image => {
						const caption = getImageCaption( image, captions );
						return caption ? { ...image, caption } : image;
					} ),
					ids,
					columns,
					imageCrop: true,
					linkTo,
				} );
			},
		},
		{
			type: 'block',
			blocks: [ 'core/image' ],
			transform: ( { align, images = [], captions } ) => {
				if ( images.length > 0 ) {
					return images.map( image => {
						const caption = getImageCaption( image, captions );
						return createBlock( 'core/image', {
							align,
							id: image.id,
							url: image.url,
							alt: image.alt,
							...( caption && { caption } ),
						} );
					} );
				}
				return createBlock( 'core/image' );
			},
		},
	],
};

export default transforms;
