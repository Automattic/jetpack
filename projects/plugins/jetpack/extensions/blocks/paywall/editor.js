import { unregisterBlockType, getBlockType } from '@wordpress/blocks';
import { subscribe, select } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import lazyEdit from '../../shared/lazy-edit';
import { registerJetpackBlockFromMetadata } from '../../shared/register-jetpack-block';
import metadata from './block.json';
import transforms from './transforms';

import './editor.scss';

const edit = lazyEdit( () => import( './edit' ) );

const unsubscribe = subscribe( () => {
	const postType = select( editorStore ).getCurrentPostType();

	// If postType is still not available, simply return and wait for the next call.
	if ( postType === null ) {
		return;
	}
	unsubscribe();
	// If postType is defined and not 'post', unregister the block.
	if ( postType && postType !== 'post' && undefined !== getBlockType( metadata.name ) ) {
		unregisterBlockType( metadata.name );
	}
} );

registerJetpackBlockFromMetadata( metadata, {
	edit,
	save: () => null,
	transforms,
} );
