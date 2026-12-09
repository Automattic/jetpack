import {
	createBlock,
	getBlockType,
	parse,
	registerBlockType,
	serialize,
	switchToBlockType,
	unregisterBlockType,
} from '@wordpress/blocks';
import slideshowMetadata from '../../slideshow/block.json';
import slideshowSave from '../../slideshow/save';
import slideshowTransforms from '../../slideshow/transforms';
import tiledGalleryMetadata from '../block.json';
import tiledGallerySave from '../save';
import tiledGalleryTransforms, { pruneCaptions } from '../transforms';

describe( 'Tiled Gallery transforms', () => {
	const images = [
		{
			alt: 'First alt',
			caption: 'First caption',
			id: 1,
			url: 'https://example.com/one.jpg',
		},
		{
			alt: 'Second alt',
			caption: '',
			id: 2,
			url: 'https://example.com/two.jpg',
		},
		{
			alt: 'Third alt',
			caption: 'Third <em>formatted</em> caption',
			id: 3,
			url: 'https://example.com/three.jpg',
		},
	];

	beforeAll( () => {
		if ( ! getBlockType( 'core/image' ) ) {
			registerBlockType( 'core/image', {
				apiVersion: 3,
				title: 'Image',
				attributes: {
					align: { type: 'string' },
					alt: { type: 'string' },
					caption: { type: 'string' },
					href: { type: 'string' },
					id: { type: 'number' },
					linkDestination: { type: 'string' },
					url: { type: 'string' },
				},
				save: () => null,
			} );
		}
		if ( ! getBlockType( 'core/gallery' ) ) {
			registerBlockType( 'core/gallery', {
				apiVersion: 3,
				title: 'Gallery',
				attributes: {
					columns: { type: 'number' },
					ids: { type: 'array' },
					imageCrop: { type: 'boolean' },
					images: { type: 'array' },
					linkTo: { type: 'string' },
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
		if ( ! getBlockType( tiledGalleryMetadata.name ) ) {
			registerBlockType( tiledGalleryMetadata.name, {
				...tiledGalleryMetadata,
				save: tiledGallerySave,
				transforms: tiledGalleryTransforms,
			} );
		}
	} );

	afterAll( () => {
		[ tiledGalleryMetadata.name, slideshowMetadata.name, 'core/gallery', 'core/image' ].forEach(
			name => {
				if ( getBlockType( name ) ) {
					unregisterBlockType( name );
				}
			}
		);
	} );

	test( 'preserves captions when transforming Slideshow to Tiled Gallery and back (including serialize/parse)', () => {
		const slideshow = createBlock( slideshowMetadata.name, {
			images,
			ids: [ 1, 2, 3 ],
		} );

		const [ tiledGallery ] = switchToBlockType( slideshow, tiledGalleryMetadata.name );
		expect( tiledGallery.attributes.captions ).toEqual( {
			1: 'First caption',
			3: 'Third <em>formatted</em> caption',
		} );

		// Captions must survive saving and re-parsing the Tiled Gallery block.
		const [ reparsedGallery ] = parse( serialize( tiledGallery ) );
		const [ restoredSlideshow ] = switchToBlockType( reparsedGallery, slideshowMetadata.name );

		expect( restoredSlideshow.attributes.images.map( img => img.caption ) ).toEqual( [
			'First caption',
			undefined,
			'Third <em>formatted</em> caption',
		] );
	} );

	test( 'preserves captions when transforming between Core Gallery / Image and Tiled Gallery', () => {
		const gallery = createBlock(
			'core/gallery',
			{},
			images.map( img => createBlock( 'core/image', img ) )
		);

		const [ tiledGallery ] = switchToBlockType( gallery, tiledGalleryMetadata.name );
		expect( tiledGallery.attributes.captions ).toEqual( {
			1: 'First caption',
			3: 'Third <em>formatted</em> caption',
		} );

		const [ restoredGallery ] = switchToBlockType( tiledGallery, 'core/gallery' );
		expect( restoredGallery.innerBlocks.map( b => b.attributes.caption ) ).toEqual( [
			'First caption',
			undefined,
			'Third <em>formatted</em> caption',
		] );

		const imageBlocks = switchToBlockType( tiledGallery, 'core/image' );
		expect( imageBlocks.map( b => b.attributes.caption ) ).toEqual( [
			'First caption',
			undefined,
			'Third <em>formatted</em> caption',
		] );

		const [ fromImages ] = switchToBlockType( imageBlocks, tiledGalleryMetadata.name );
		expect( fromImages.attributes.captions ).toEqual( {
			1: 'First caption',
			3: 'Third <em>formatted</em> caption',
		} );
	} );

	test( 'omits captions attribute when source images have no captions', () => {
		const slideshow = createBlock( slideshowMetadata.name, {
			images: [ { id: 1, url: 'https://example.com/one.jpg', alt: 'Alt' } ],
			ids: [ 1 ],
		} );

		const [ tiledGallery ] = switchToBlockType( slideshow, tiledGalleryMetadata.name );
		expect( tiledGallery.attributes.captions ).toBeUndefined();
	} );

	test( 'pruneCaptions removes captions for deleted images and returns undefined when empty', () => {
		const captions = { 1: 'One', 2: 'Two' };
		expect( pruneCaptions( [ { id: 2 } ], captions ) ).toEqual( { 2: 'Two' } );
		expect( pruneCaptions( [], captions ) ).toBeUndefined();
	} );
} );
