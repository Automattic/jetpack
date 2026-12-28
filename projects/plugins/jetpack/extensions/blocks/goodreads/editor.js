import { createBlock } from '@wordpress/blocks';
import lazyEdit from '../../shared/lazy-edit';
import { registerJetpackBlockFromMetadata } from '../../shared/register-jetpack-block';
import metadata from './block.json';
import save from './save';

const edit = lazyEdit( () => import( './edit' ) );

registerJetpackBlockFromMetadata( metadata, {
	edit,
	save,
	transforms: {
		from: [
			{
				type: 'block',
				blocks: [ 'core/legacy-widget' ],
				isMatch: ( { idBase, instance } ) => {
					if ( ! instance?.raw ) {
						return false;
					}

					return idBase === 'wpcom-goodreads';
				},
				transform: ( { instance } ) => {
					return createBlock( 'jetpack/goodreads', {
						customTitle: instance.raw.title,
						goodreadsId: parseInt( instance.raw.user_id ),
						shelfOption: instance.raw.shelf,
						showRating: false,
						widgetId: Math.floor( Math.random() * 9999999 ),
					} );
				},
			},
		],
	},
} );
