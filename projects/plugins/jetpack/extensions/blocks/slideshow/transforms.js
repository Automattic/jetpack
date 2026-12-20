import { createBlock } from '@wordpress/blocks';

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
 * Slide link attribute for an image that has a custom link.
 *
 * @param {object} image - Core Image block attributes.
 * @return {object} `customLink`, or nothing for links to the media file or attachment page.
 */
function getCustomLink( { href, linkDestination } ) {
	return href && linkDestination === 'custom' ? { customLink: href } : {};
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
				return createBlock( 'jetpack/slideshow', {
					images: validImages.map( ( { alt, caption, id, url, href, linkDestination } ) => ( {
						alt,
						caption,
						id,
						url,
						...getCustomLink( { href, linkDestination } ),
					} ) ),
					ids: validImages.map( ( { id } ) => id ),
				} );
			},
		},
		{
			type: 'block',
			blocks: [ 'core/gallery', 'jetpack/tiled-gallery' ],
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
							...getCustomLink( attributes ),
						} ) );
				}
				const validImages = getValidImages( images );
				if ( validImages.length > 0 ) {
					return createBlock( 'jetpack/slideshow', {
						images: validImages.map( ( { alt, caption, id, url, customLink } ) => ( {
							alt,
							caption,
							id,
							url,
							...( customLink && { customLink } ),
						} ) ),
						ids: validImages.map( ( { id } ) => id ),
					} );
				}
				return createBlock( 'jetpack/slideshow' );
			},
		},
	],
	to: [
		{
			type: 'block',
			blocks: [ 'core/gallery' ],
			transform: ( { images, ids } ) => createBlock( 'core/gallery', { images, ids } ),
		},
		{
			type: 'block',
			blocks: [ 'core/image' ],
			transform: ( { images } ) => {
				if ( images.length > 0 ) {
					return images.map( ( { id, url, alt, caption, customLink } ) =>
						createBlock( 'core/image', {
							id,
							url,
							alt,
							caption,
							...( customLink && { href: customLink, linkDestination: 'custom' } ),
						} )
					);
				}
				return createBlock( 'core/image' );
			},
		},
	],
};

export default transforms;
