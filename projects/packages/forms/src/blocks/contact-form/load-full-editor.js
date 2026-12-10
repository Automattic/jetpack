import { store as blockEditorStore } from '@wordpress/block-editor';
import { parse, serialize, unregisterBlockType } from '@wordpress/blocks';
import { store as coreStore } from '@wordpress/core-data';
import { dispatch, resolveSelect, select } from '@wordpress/data';
import { childBlocks } from './child-blocks.js';
import { name, settings } from './index.jsx';
import registerJetpackBlock from './util/register-jetpack-block.js';

/**
 * The iframed editor canvas copies stylesheets only when it mounts, so add the lazy chunk's here.
 */
function copyStylesIntoEditorCanvas() {
	const canvas = document.querySelector( 'iframe[name="editor-canvas"]' )?.contentDocument;
	if ( ! canvas ) {
		return;
	}
	document
		.querySelectorAll( 'link[rel="stylesheet"][href*="/dist/blocks/editor-full"]' )
		.forEach( link => {
			if ( ! canvas.querySelector( `link[href="${ link.href }"]` ) ) {
				canvas.head.appendChild( link.cloneNode() );
			}
		} );
}

/**
 * Swap the placeholder-only Form block for the full one, once the Forms module is on.
 */
export default async function loadFullEditor() {
	// The jetpack_form post type only exists once Forms is on; without its entity config, synced
	// forms resolve as "not found".
	dispatch( coreStore ).invalidateResolution( 'getEntitiesConfig', [ 'postType' ] );
	await resolveSelect( coreStore ).getEntitiesConfig( 'postType' );

	copyStylesIntoEditorCanvas();
	unregisterBlockType( `jetpack/${ name }` );
	registerJetpackBlock( name, settings, childBlocks );

	// Fields already in the post were parsed as core/missing while their blocks were unregistered.
	// Not replaceBlock(): right after re-registering the type it silently changes nothing.
	const { getBlock, getBlocksByName } = select( blockEditorStore );
	const { replaceInnerBlocks, __unstableMarkNextChangeAsNotPersistent } =
		dispatch( blockEditorStore );
	getBlocksByName( `jetpack/${ name }` ).forEach( clientId => {
		const [ reparsed ] = parse( serialize( getBlock( clientId ) ) );
		if ( reparsed?.innerBlocks.length ) {
			__unstableMarkNextChangeAsNotPersistent();
			replaceInnerBlocks( clientId, reparsed.innerBlocks, false );
		}
	} );
}
