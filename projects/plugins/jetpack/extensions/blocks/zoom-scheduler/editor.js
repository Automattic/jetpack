import { createBlock } from '@wordpress/blocks';
import lazyEdit from '../../shared/lazy-edit';
import { registerJetpackBlockFromMetadata } from '../../shared/register-jetpack-block';
import metadata from './block.json';
import save from './save';
import { normalizeUrl } from './utils';

import './editor.scss';

const edit = lazyEdit( () => import( './edit' ) );

registerJetpackBlockFromMetadata( metadata, {
	edit,
	save,
	transforms: {
		from: [
			{
				type: 'raw',
				isMatch: node => node.nodeName === 'P' && !! normalizeUrl( node.textContent.trim() ),
				transform: node => {
					const content = node.textContent.trim();
					const url = normalizeUrl( content );

					return url
						? createBlock( 'jetpack/zoom-scheduler', { url } )
						: createBlock( 'core/paragraph', { content } );
				},
			},
		],
	},
} );
