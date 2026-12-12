import { registerJetpackBlockFromMetadata } from '../../shared/register-jetpack-block';
import metadata from './block.json';
import { default as deprecated } from './deprecated';
import edit from './edit';
import save from './save';
import tiledGalleryExample1 from './tiled-gallery_example-1.jpg';
import tiledGalleryExample2 from './tiled-gallery_example-2.jpg';
import tiledGalleryExample3 from './tiled-gallery_example-3.jpg';
import tiledGalleryExample4 from './tiled-gallery_example-4.jpg';
import tiledGalleryExample5 from './tiled-gallery_example-5.jpg';
import tiledGalleryExample6 from './tiled-gallery_example-6.jpg';
import transforms from './transforms';

import './editor.scss';

const exampleAttributes = {
	align: 'center',
	className: 'is-style-rectangular',
	images: [
		{
			alt: '',
			link: '',
			url: tiledGalleryExample1,
			width: 160,
			height: 95,
		},
		{
			alt: '',
			link: '',
			url: tiledGalleryExample2,
			width: 160,
			height: 107,
		},
		{
			alt: '',
			link: '',
			url: tiledGalleryExample3,
			width: 304,
			height: 203,
		},
		{
			alt: '',
			link: '',
			url: tiledGalleryExample4,
			width: 312,
			height: 207,
		},
		{
			alt: '',
			link: '',
			url: tiledGalleryExample5,
			width: 152,
			height: 101,
		},
		{
			alt: '',
			link: '',
			url: tiledGalleryExample6,
			width: 152,
			height: 105,
		},
	],
	linkTo: 'none',
};

registerJetpackBlockFromMetadata( metadata, {
	edit,
	save,
	transforms,
	providesContext: {
		imageCrop: 'imageCrop',
	},
	deprecated,
	example: {
		attributes: exampleAttributes,
	},
} );
