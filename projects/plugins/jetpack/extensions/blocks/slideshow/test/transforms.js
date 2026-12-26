import {
	createBlock,
	getBlockType,
	registerBlockType,
	switchToBlockType,
	unregisterBlockType,
} from '@wordpress/blocks';
import slideshowMetadata from '../block.json';
import slideshowSave from '../save';
import slideshowTransforms from '../transforms';

describe( 'Slideshow transforms', () => {
	beforeAll( () => {
		if ( ! getBlockType( 'jetpack/tiled-gallery' ) ) {
			registerBlockType( 'jetpack/tiled-gallery', {
				apiVersion: 3,
				title: 'Tiled Gallery',
				attributes: {
					captions: { type: 'object' },
					ids: { type: 'array' },
					images: { type: 'array' },
				},
				save: () => null,
			} );
		}
		if ( ! getBlockType( slideshowMetadata.name ) ) {
			registerBlockType( slideshowMetadata.name, {
				...slideshowMetadata,
				save: slideshowSave,
				transforms: slideshowTransforms,
			} );
		}
	} );

	afterAll( () => {
		[ slideshowMetadata.name, 'jetpack/tiled-gallery' ].forEach( name => {
			if ( getBlockType( name ) ) {
				unregisterBlockType( name );
			}
		} );
	} );

	test( 'restores captions from Tiled Gallery captions map', () => {
		const tiledGallery = createBlock( 'jetpack/tiled-gallery', {
			images: [
				{ id: 1, url: 'https://example.com/1.jpg', alt: 'One' },
				{ id: 2, url: 'https://example.com/2.jpg', alt: 'Two' },
			],
			ids: [ 1, 2 ],
			captions: { 1: 'Restored caption' },
		} );

		const [ slideshow ] = switchToBlockType( tiledGallery, slideshowMetadata.name );
		expect( slideshow.attributes.images ).toEqual( [
			{
				alt: 'One',
				caption: 'Restored caption',
				id: 1,
				url: 'https://example.com/1.jpg',
			},
			{
				alt: 'Two',
				caption: undefined,
				id: 2,
				url: 'https://example.com/2.jpg',
			},
		] );
	} );
} );
