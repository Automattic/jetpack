import lazyEdit from '../../shared/lazy-edit';
import { registerJetpackBlockFromMetadata } from '../../shared/register-jetpack-block';
import metadata from './block.json';
import { StarIcon } from './icon';
import save from './save';

import './style.scss';
import './editor.scss';

const edit = lazyEdit( () =>
	import( './edit' ).then( ( { default: createEdit } ) => ( { default: createEdit( StarIcon ) } ) )
);

registerJetpackBlockFromMetadata( metadata, {
	edit,
	save: save( '★' ), // Fallback symbol if the block is removed or the render_callback deactivated.
} );
