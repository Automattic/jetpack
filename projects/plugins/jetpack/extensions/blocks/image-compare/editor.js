import { __ } from '@wordpress/i18n';
import lazyEdit from '../../shared/lazy-edit';
import { registerJetpackBlockFromMetadata } from '../../shared/register-jetpack-block';
import metadata from './block.json';
import imgExampleAfter from './img-example-after.png';
import imgExampleBefore from './img-example-before.png';
import save from './save';

const edit = lazyEdit( () => import( './edit' ) );

registerJetpackBlockFromMetadata( metadata, {
	edit,
	save,
	example: {
		attributes: {
			imageBefore: {
				id: 1,
				url: imgExampleBefore,
				alt: __( 'Before', 'jetpack' ),
			},
			imageAfter: {
				id: 2,
				url: imgExampleAfter,
				alt: __( 'After', 'jetpack' ),
			},
			caption: __( 'Example image', 'jetpack' ),
		},
	},
} );
