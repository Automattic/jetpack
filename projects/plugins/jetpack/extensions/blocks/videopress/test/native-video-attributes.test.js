import { createElement } from '@wordpress/element';
import { parse, registerBlockType, setCategories, unregisterBlockType } from '@wordpress/blocks';

jest.mock( '@automattic/jetpack-analytics', () => ( {
	__esModule: true,
	default: { tracks: { recordEvent: jest.fn() } },
} ) );
jest.mock( '@automattic/jetpack-script-data', () => ( {
	isWpcomPlatformSite: () => false,
	isSimpleSite: () => false,
} ) );
jest.mock( '@automattic/jetpack-shared-extension-utils', () => ( {
	getJetpackExtensionAvailability: () => ( { available: true } ),
} ) );
jest.mock( '@wordpress/blob', () => ( { createBlobURL: jest.fn() } ) );
jest.mock( '@wordpress/block-editor', () => ( {
	useBlockEditContext: jest.fn(),
	RichText: Object.assign( () => null, { isEmpty: value => ! value, Content: () => null } ),
	useBlockProps: { save: props => props },
	store: 'core/block-editor',
} ) );
jest.mock( '@wordpress/components', () => ( { Button: () => null } ) );
jest.mock( '@wordpress/editor', () => ( { mediaUpload: jest.fn(), store: 'core/editor' } ) );
jest.mock( '../edit', () => ( { __esModule: true, default: edit => edit } ) );
jest.mock( '../video-chapters', () => ( { __esModule: true, default: settings => settings } ) );
jest.mock( '../v6-transform', () => ( { __esModule: true, default: settings => settings } ) );
jest.mock( '../components', () => ( { VideoPressBlockContext: {} } ) );

require( '../editor' );

// Core's HTML-sourced schema for core/video, as WordPress registers it.
const coreVideoSettings = {
	apiVersion: 3,
	name: 'core/video',
	title: 'Video',
	category: 'media',
	example: {},
	supports: {},
	edit: () => null,
	attributes: {
		autoplay: { type: 'boolean', source: 'attribute', selector: 'video', attribute: 'autoplay' },
		controls: {
			type: 'boolean',
			source: 'attribute',
			selector: 'video',
			attribute: 'controls',
			default: true,
		},
		loop: { type: 'boolean', source: 'attribute', selector: 'video', attribute: 'loop' },
		muted: { type: 'boolean', source: 'attribute', selector: 'video', attribute: 'muted' },
		playsInline: {
			type: 'boolean',
			source: 'attribute',
			selector: 'video',
			attribute: 'playsinline',
		},
		poster: { type: 'string', source: 'attribute', selector: 'video', attribute: 'poster' },
		preload: {
			type: 'string',
			source: 'attribute',
			selector: 'video',
			attribute: 'preload',
			default: 'metadata',
		},
		src: { type: 'string', source: 'attribute', selector: 'video', attribute: 'src' },
	},
	save: ( { attributes } ) =>
		createElement(
			'figure',
			{ className: 'wp-block-video' },
			createElement( 'video', {
				autoplay: attributes.autoplay,
				controls: attributes.controls,
				loop: attributes.loop,
				muted: attributes.muted,
				playsInline: attributes.playsInline,
				poster: attributes.poster,
				preload: attributes.preload,
				src: attributes.src,
			} )
		),
};

describe( 'native core/video markup with VideoPress support', () => {
	beforeAll( () => {
		setCategories( [ { slug: 'media', title: 'Media' } ] );
		registerBlockType( 'core/video', coreVideoSettings );
	} );

	afterAll( () => {
		unregisterBlockType( 'core/video' );
	} );

	it( 'keeps HTML-sourced playback attributes valid for markup without a GUID', () => {
		const html = [
			'<!-- wp:video -->',
			'<figure class="wp-block-video"><video autoplay loop muted playsinline poster="https://example.com/poster.jpg" preload="metadata" src="https://example.com/clip.mp4"></video></figure>',
			'<!-- /wp:video -->',
		].join( '\n' );

		const [ block ] = parse( html );

		expect( block.isValid ).toBe( true );
		expect( block.attributes ).toEqual(
			expect.objectContaining( {
				autoplay: true,
				controls: false,
				loop: true,
				muted: true,
				poster: 'https://example.com/poster.jpg',
				src: 'https://example.com/clip.mp4',
			} )
		);
	} );
} );
