import './editor.scss';
import { createBlock } from '@wordpress/blocks';
import lazyEdit from '../../shared/lazy-edit';
import { registerJetpackBlockFromMetadata } from '../../shared/register-jetpack-block';
import metadata from './block.json';
import save from './save';
import { REGEX, parseUrl } from './utils';

const edit = lazyEdit( () => import( './edit' ) );

registerJetpackBlockFromMetadata( metadata, {
	edit,
	save,
	transforms: {
		from: [
			{
				type: 'raw',
				isMatch: node => node.nodeName === 'P' && REGEX.test( node.textContent ),
				transform: node => {
					const embedUrl = parseUrl( node.textContent );
					return createBlock( 'jetpack/nextdoor', { url: embedUrl } );
				},
			},
		],
	},
} );
