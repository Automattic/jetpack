import lazyEdit from '../../shared/lazy-edit';
import { registerJetpackBlockFromMetadata } from '../../shared/register-jetpack-block';
import metadata from './block.json';
import save from './save';
import storyExample1 from './story_example-1.png';

const edit = lazyEdit( () => import( './edit' ) );

const exampleAttributes = {
	mediaFiles: [
		{
			alt: '',
			caption: '',
			mime: 'image/jpg',
			type: 'image',
			id: 22,
			url: storyExample1,
		},
	],
};

registerJetpackBlockFromMetadata( metadata, {
	edit,
	save,
	example: {
		attributes: exampleAttributes,
	},
} );
