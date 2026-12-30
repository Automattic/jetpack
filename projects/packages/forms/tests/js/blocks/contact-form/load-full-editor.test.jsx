import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import { store as blockEditorStore } from '@wordpress/block-editor';
import {
	getBlockType,
	parse,
	registerBlockType,
	store as blocksStore,
	unregisterBlockType,
} from '@wordpress/blocks';
import { dispatch, select, useSelect } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { flushSync } from 'react-dom';
import { createRoot } from 'react-dom/client';
import loadFullEditor from '../../../../src/blocks/contact-form/load-full-editor.js';
import { baseSettings, blockName } from '../../../../src/blocks/contact-form/settings-base.js';
import { registerMissingBlock } from './helpers/register-missing-block.jsx';

const FORM =
	'<!-- wp:jetpack/contact-form -->\n<div class="wp-block-jetpack-contact-form">' +
	'<!-- wp:test/field /--></div>\n<!-- /wp:jetpack/contact-form -->';

/**
 * The editor page as the server renders it once Forms is on, with the scripts that register the
 * full Form block and its field.
 *
 * @param {string} before - Markup ahead of the registering script.
 * @return {string} HTML.
 */
const editorPage = ( before = '' ) =>
	`<html><head></head><body>${ before }<script id="full-form-js">window.registerFullForm();</script></body></html>`;

registerMissingBlock();

const renders = [];
const container = document.createElement( 'div' );
let root;

/**
 * Renders whatever edit the Form block type currently has, like the block list does.
 *
 * @param {object} props          - Props.
 * @param {string} props.clientId - Form block client ID.
 * @return {import("react").ReactNode} The edit.
 */
function FormBlock( { clientId } ) {
	const Edit = useSelect( s => s( blocksStore ).getBlockType( blockName )?.edit, [] );
	return Edit ? <Edit clientId={ clientId } /> : null;
}

/**
 * The full Form edit: records the inner block names it saw, which is what its effects restructure.
 *
 * @param {object} props          - Props.
 * @param {string} props.clientId - Form block client ID.
 * @return {string} Marker.
 */
function FullEdit( { clientId } ) {
	const names = useSelect(
		s =>
			s( blockEditorStore )
				.getBlocks( clientId )
				.map( block => block.name ),
		[ clientId ]
	);
	renders.push( names.join() );
	return 'full';
}

const LoadingEdit = () => 'loading';

beforeEach( () => {
	globalThis.IS_REACT_ACT_ENVIRONMENT = false;
	renders.length = 0;
	registerBlockType( blockName, { ...baseSettings, edit: () => 'placeholder' } );
	dispatch( blockEditorStore ).resetBlocks( parse( FORM ) );
	window.registerFullForm = () => {
		registerBlockType( 'test/field', {
			apiVersion: 3,
			title: 'Field',
			category: 'text',
			save: () => null,
		} );
		registerBlockType( blockName, { ...baseSettings, edit: FullEdit } );
		// Commit now, the way the browser renders between an injected script and its load event.
		flushSync( () => {} );
	};
	// jsdom has no fetch to spy on.
	// eslint-disable-next-line jest/prefer-spy-on
	window.fetch = jest.fn( async url => {
		const body = String( url ).includes( '/wp/v2/types' ) ? '{}' : window.editorPageHtml;
		return {
			ok: true,
			status: 200,
			headers: new Map(),
			text: async () => body,
			json: async () => JSON.parse( body ),
		};
	} );
	window.editorPageHtml = editorPage();
} );

afterEach( () => {
	flushSync( () => root?.unmount() );
	root = undefined;
	window.history.replaceState( {}, '', '/' );
	[ blockName, 'test/field' ].filter( getBlockType ).forEach( unregisterBlockType );
	document.querySelectorAll( '#full-form-js, #stalled-js' ).forEach( node => node.remove() );
} );

it( 'holds the full Form edit until fields parsed as core/missing are real blocks', async () => {
	root = createRoot( container );
	const { clientId } = select( blockEditorStore ).getBlocks()[ 0 ];
	flushSync( () => root.render( <FormBlock clientId={ clientId } /> ) );

	await expect( loadFullEditor( LoadingEdit ) ).resolves.toBe( true );
	flushSync( () => {} );

	expect( container ).toHaveTextContent( 'full' );
	expect( renders ).not.toContain( 'core/missing' );
	expect( renders ).toContain( 'test/field' );
} );

it( "fetches the draft's post.php when the editor started on post-new.php, so no second draft is created", async () => {
	window.history.replaceState( {}, '', '/wp-admin/post-new.php' );
	dispatch( editorStore ).setEditedPost( 'post', 42 );

	await loadFullEditor( LoadingEdit );

	expect( window.fetch ).toHaveBeenCalledWith( 'post.php?post=42&action=edit', expect.anything() );
} );

it( 'keeps loading the full editor past a script that never finishes, which would keep saving locked', async () => {
	jest.useFakeTimers();
	// jsdom here doesn't fetch scripts, so this one never fires load or error.
	window.editorPageHtml = editorPage(
		'<script id="stalled-js" src="https://example.invalid/stalled.js"></script>'
	);

	const loading = loadFullEditor( LoadingEdit );
	await jest.advanceTimersByTimeAsync( 15000 );

	await expect( loading ).resolves.toBe( true );
	expect( console ).toHaveErrored();
	jest.useRealTimers();
} );
