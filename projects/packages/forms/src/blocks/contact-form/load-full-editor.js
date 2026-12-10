import { store as blockEditorStore } from '@wordpress/block-editor';
import { parse, serialize, unregisterBlockType } from '@wordpress/blocks';
import { store as coreStore } from '@wordpress/core-data';
import { dispatch, resolveSelect, select } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { addQueryArgs } from '@wordpress/url';

const BLOCK_NAME = 'jetpack/contact-form';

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
 * Add the scripts and styles that the fetched page has and this one doesn't, in page order.
 *
 * @param {Document} fetched - The editor page as rendered with Forms on.
 * @return {Promise<HTMLLinkElement[]>} The stylesheets added.
 */
async function addMissingAssets( fetched ) {
	const isJs = node => ! node.type || /^(text|application)\/javascript$/.test( node.type );
	const nodes = [
		...fetched.querySelectorAll( 'link[rel="stylesheet"][id], style[id], script[id]' ),
	]
		.filter( node => ! document.getElementById( node.id ) )
		.filter( node => node.tagName !== 'SCRIPT' || isJs( node ) );

	const stylesheets = [];
	for ( const node of nodes ) {
		const element = toLiveElement( node );
		if ( node.tagName === 'SCRIPT' ) {
			// Scripts depend on the ones before them, so wait for each to run.
			await new Promise( ( resolve, reject ) => {
				if ( element.src ) {
					element.async = false;
					element.onload = resolve;
					element.onerror = reject;
				}
				document.body.appendChild( element );
				if ( ! element.src ) {
					resolve();
				}
			} );
		} else {
			document.head.appendChild( element );
			if ( node.tagName === 'LINK' ) {
				stylesheets.push( element );
			}
		}
	}
	return stylesheets;
}

/**
 * Give editor canvases the added stylesheets that style blocks, the test a canvas applies to admin
 * styles. A canvas collects those once per page load, so this covers the current canvas and any
 * mounted later, such as the one "Edit Form" opens.
 *
 * @param {HTMLLinkElement[]} stylesheets - Stylesheets added to this document.
 */
async function addStylesToEditorCanvases( stylesheets ) {
	await Promise.all(
		stylesheets.map(
			link =>
				link.sheet ||
				new Promise( resolve => {
					link.addEventListener( 'load', resolve );
					link.addEventListener( 'error', resolve );
				} )
		)
	);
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
		const head = iframe.contentDocument?.head;
		blockStyles.forEach( link => {
			if ( head && ! head.ownerDocument.getElementById( link.id ) ) {
				head.appendChild( link.cloneNode() );
			}
		} );
	};
	// A canvas's document is replaced when its source loads, so add the styles again then.
	const watch = iframe => {
		addTo( iframe );
		iframe.addEventListener( 'load', () => addTo( iframe ) );
	};
	const selector = 'iframe[name="editor-canvas"]';
	document.querySelectorAll( selector ).forEach( watch );
	new window.MutationObserver( records =>
		records.forEach( ( { addedNodes } ) =>
			addedNodes.forEach( node => {
				if ( node.nodeType !== window.Node.ELEMENT_NODE ) {
					return;
				}
				( node.matches( selector ) ? [ node ] : node.querySelectorAll( selector ) ).forEach(
					watch
				);
			} )
		)
	).observe( document.body, { childList: true, subtree: true } );
}

/**
 * Swap the placeholder-only Form block for the full Forms editor, once the Forms module is on.
 *
 * @param {Function} restorePlaceholder - Registers the placeholder block again if loading fails.
 * @return {Promise<boolean>} Whether the full editor loaded.
 */
export default async function loadFullEditor( restorePlaceholder ) {
	let fetched;
	try {
		const response = await window.fetch( getEditorUrl(), { credentials: 'same-origin' } );
		if ( ! response.ok ) {
			return false;
		}
		fetched = new window.DOMParser().parseFromString( await response.text(), 'text/html' );
	} catch {
		return false;
	}

	// Before the full block mounts: the jetpack_form post type only exists once Forms is on, and
	// without its entity config, synced forms resolve as "not found".
	dispatch( coreStore ).invalidateResolution( 'getEntitiesConfig', [ 'postType' ] );
	await resolveSelect( coreStore ).getEntitiesConfig( 'postType' );

	// The full editor registers the block itself.
	unregisterBlockType( BLOCK_NAME );
	let stylesheets;
	try {
		stylesheets = await addMissingAssets( fetched );
	} catch {
		stylesheets = null;
	}
	if ( ! stylesheets || ! select( 'core/blocks' ).getBlockType( BLOCK_NAME ) ) {
		if ( ! select( 'core/blocks' ).getBlockType( BLOCK_NAME ) ) {
			restorePlaceholder();
		}
		return false;
	}
	await addStylesToEditorCanvases( stylesheets );

	// Fields already in the post were parsed as core/missing while their blocks were unregistered.
	// Not replaceBlock(): right after re-registering the type it silently changes nothing.
	const { getBlock, getBlocksByName } = select( blockEditorStore );
	const { replaceInnerBlocks, __unstableMarkNextChangeAsNotPersistent } =
		dispatch( blockEditorStore );
	getBlocksByName( BLOCK_NAME ).forEach( clientId => {
		const [ reparsed ] = parse( serialize( getBlock( clientId ) ) );
		if ( reparsed?.innerBlocks.length ) {
			__unstableMarkNextChangeAsNotPersistent();
			replaceInnerBlocks( clientId, reparsed.innerBlocks, false );
		}
	} );
	return true;
}
