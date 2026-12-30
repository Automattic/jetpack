import { store as blockEditorStore } from '@wordpress/block-editor';
import { parse, serialize, store as blocksStore, unregisterBlockType } from '@wordpress/blocks';
import { store as coreStore } from '@wordpress/core-data';
import { dispatch, resolveSelect, select } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { createElement, useSyncExternalStore } from '@wordpress/element';
import { addFilter, removeFilter } from '@wordpress/hooks';
import { addQueryArgs } from '@wordpress/url';
import { blockName } from './settings-base.js';

const HOLD_FILTER = 'jetpack-forms/hold-full-edit';
const ASSET_TIMEOUT_MS = 15000;

/**
 * The editor URL to render again now that Forms is on. post-new.php would create another draft.
 *
 * @return {string} URL.
 */
function getEditorUrl() {
	const postId = select( editorStore )?.getCurrentPostId?.();
	if ( postId && window.location.pathname.endsWith( '/post-new.php' ) ) {
		return addQueryArgs( 'post.php', { post: postId, action: 'edit' } );
	}
	return window.location.href;
}

/**
 * Copy a parsed node into this document as a live element, so scripts run.
 *
 * @param {Element} node - Node from the fetched page.
 * @return {Element} The live element.
 */
function toLiveElement( node ) {
	const element = document.createElement( node.tagName.toLowerCase() );
	[ ...node.attributes ].forEach( ( { name, value } ) => element.setAttribute( name, value ) );
	element.textContent = node.textContent;
	return element;
}

/**
 * Wait until an element loads or fails, or for ASSET_TIMEOUT_MS, so a stalled asset can't keep saving locked.
 *
 * @param {Element} element - Script or stylesheet.
 * @return {Promise<string>} 'load', 'error' or 'timeout'.
 */
function settled( element ) {
	return new Promise( resolve => {
		const timer = setTimeout( () => resolve( 'timeout' ), ASSET_TIMEOUT_MS );
		const done = result => () => {
			clearTimeout( timer );
			resolve( result );
		};
		element.addEventListener( 'load', done( 'load' ) );
		element.addEventListener( 'error', done( 'error' ) );
	} );
}

/**
 * Add the scripts and styles that the fetched page has and this one doesn't, in page order.
 *
 * @param {Document} fetched - The editor page as rendered with Forms on.
 * @return {Promise<HTMLLinkElement[]>} The stylesheets added.
 */
async function addMissingAssets( fetched ) {
	const isJs = node =>
		! node.hasAttribute( 'nomodule' ) &&
		( ! node.type || /^(text|application)\/javascript$/.test( node.type ) );
	const nodes = [
		...fetched.querySelectorAll( 'link[rel="stylesheet"][id], style[id], script[id]' ),
	].filter(
		node => ! document.getElementById( node.id ) && ( node.tagName !== 'SCRIPT' || isJs( node ) )
	);
	const scripts = nodes.filter( node => node.tagName === 'SCRIPT' );
	const styles = nodes.filter( node => node.tagName !== 'SCRIPT' ).map( toLiveElement );
	styles.forEach( element => document.head.appendChild( element ) );

	// Download every script now; each still runs only after the ones before it.
	scripts
		.filter( node => node.src )
		.forEach( node => {
			const preload = document.createElement( 'link' );
			Object.assign( preload, { rel: 'preload', as: 'script', href: node.src } );
			document.head.appendChild( preload );
		} );
	for ( const node of scripts ) {
		const element = toLiveElement( node );
		if ( ! element.src ) {
			document.body.appendChild( element );
			continue;
		}
		const result = settled( element );
		document.body.appendChild( element );
		// One failing script, often another plugin's, shouldn't stop the rest.
		if ( ( await result ) !== 'load' ) {
			// eslint-disable-next-line no-console
			console.error( `Forms: could not load ${ element.src }` );
		}
	}
	return styles.filter( element => element.tagName === 'LINK' );
}

/**
 * Give editor canvases the added stylesheets that style blocks, the test a canvas applies to admin
 * styles. A canvas collects those once per page load, so this covers the current canvas and any
 * mounted later, such as the one "Edit Form" opens.
 *
 * @param {HTMLLinkElement[]} stylesheets - Stylesheets added to this document.
 */
async function addStylesToEditorCanvases( stylesheets ) {
	await Promise.all( stylesheets.map( link => link.sheet || settled( link ) ) );
	const blockStyles = stylesheets.filter( link => {
		try {
			return [ ...( link.sheet?.cssRules ?? [] ) ].some(
				( { selectorText } ) =>
					selectorText?.includes( '.wp-block' ) ||
					selectorText?.includes( '.editor-styles-wrapper' )
			);
		} catch {
			return false;
		}
	} );
	if ( ! blockStyles.length ) {
		return;
	}

	const addTo = iframe => {
		const canvas = iframe.contentDocument;
		if ( iframe.name !== 'editor-canvas' || ! canvas?.head ) {
			return;
		}
		blockStyles
			.filter( link => ! canvas.getElementById( link.id ) )
			.forEach( link => canvas.head.appendChild( link.cloneNode() ) );
	};
	document.querySelectorAll( 'iframe' ).forEach( addTo );
	// Canvases mounted or reloaded later. Load doesn't bubble, but capture still sees it.
	document.addEventListener(
		'load',
		( { target } ) => target instanceof window.HTMLIFrameElement && addTo( target ),
		true
	);
}

/**
 * Show `LoadingEdit` in place of the full Form edit until `release()` is called. The full edit
 * restructures its inner blocks on mount, which corrupts fields still parsed as core/missing.
 *
 * @param {Function} LoadingEdit - Edit component to show meanwhile.
 * @return {Function} Release: shows the full edit and stops wrapping new registrations.
 */
function holdFullEdit( LoadingEdit ) {
	let released = false;
	const listeners = new Set();
	const subscribe = listener => {
		listeners.add( listener );
		return () => listeners.delete( listener );
	};
	addFilter( 'blocks.registerBlockType', HOLD_FILTER, ( settings, name ) => {
		if ( name !== blockName ) {
			return settings;
		}
		const FullEdit = settings.edit;
		const HeldEdit = props =>
			createElement(
				useSyncExternalStore( subscribe, () => released ) ? FullEdit : LoadingEdit,
				props
			);
		return { ...settings, edit: HeldEdit };
	} );
	return () => {
		removeFilter( 'blocks.registerBlockType', HOLD_FILTER );
		released = true;
		listeners.forEach( listener => listener() );
	};
}

/**
 * Swap the placeholder-only Form block for the full Forms editor, once the Forms module is on.
 *
 * @param {Function} LoadingEdit - Edit component shown until the full editor is ready.
 * @return {Promise<boolean>} Whether the full editor loaded.
 */
export default async function loadFullEditor( LoadingEdit ) {
	// Before the full block mounts: the jetpack_form post type only exists once Forms is on, and
	// without its entity config, synced forms resolve as "not found".
	dispatch( coreStore ).invalidateResolution( 'getEntitiesConfig', [ 'postType' ] );
	let fetched;
	try {
		const [ response ] = await Promise.all( [
			window.fetch( getEditorUrl(), { credentials: 'same-origin' } ),
			resolveSelect( coreStore ).getEntitiesConfig( 'postType' ),
		] );
		if ( ! response.ok ) {
			return false;
		}
		fetched = new window.DOMParser().parseFromString( await response.text(), 'text/html' );
	} catch {
		return false;
	}

	// eslint-disable-next-line @wordpress/no-unused-vars-before-return -- Called in finally.
	const release = holdFullEdit( LoadingEdit );
	try {
		// The full editor registers the block itself.
		unregisterBlockType( blockName );
		const stylesheets = await addMissingAssets( fetched );
		if ( ! select( blocksStore ).getBlockType( blockName ) ) {
			return false;
		}
		await addStylesToEditorCanvases( stylesheets );

		// Fields already in the post were parsed as core/missing while their blocks were unregistered.
		// Not replaceBlock(): right after re-registering the type it silently changes nothing.
		const { getBlock, getBlocksByName } = select( blockEditorStore );
		const { replaceInnerBlocks, __unstableMarkNextChangeAsNotPersistent } =
			dispatch( blockEditorStore );
		getBlocksByName( blockName ).forEach( clientId => {
			const [ reparsed ] = parse( serialize( getBlock( clientId ) ) );
			if ( reparsed?.innerBlocks.length ) {
				__unstableMarkNextChangeAsNotPersistent();
				replaceInnerBlocks( clientId, reparsed.innerBlocks, false );
			}
		} );
		return true;
	} finally {
		release();
	}
}
