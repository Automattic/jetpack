import { createBlock } from '@wordpress/blocks';
import lazyEdit from '../../shared/lazy-edit';
import { registerJetpackBlockFromMetadata } from '../../shared/register-jetpack-block';
import metadata from './block.json';
import './editor.scss';

const edit = lazyEdit( () => import( './edit' ) );

registerJetpackBlockFromMetadata( metadata, {
	edit,
	save: () => null,
	transforms: {
		from: [
			{
				type: 'block',
				blocks: [ 'core/legacy-widget' ],
				isMatch: ( { idBase, instance } ) => {
					if ( ! instance?.raw ) {
						return false;
					}

					return idBase === 'blog-stats';
				},
				transform: ( { instance } ) => {
					const headingBlock = instance.raw.title
						? createBlock( 'core/heading', {
								content: instance.raw.title,
								level: 3,
							} )
						: null;

					const blogStatsBlock = createBlock( 'jetpack/blog-stats', {
						label: instance.raw.hits,
					} );

					return ! headingBlock ? blogStatsBlock : [ headingBlock, blogStatsBlock ];
				},
			},
		],
	},
} );
