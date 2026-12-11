import apiFetch from '@wordpress/api-fetch';
import {
	RESUME_PARAM,
	bindIncludedInstall,
	type Deps,
	type Move,
	type Strings,
	type TransferModal,
} from './included-install.ts';
import { followPurchase, type Purchased } from './purchased-install.ts';

declare global {
	interface Window {
		wpcomMarketplaceIncluded?: {
			atomicTabUrl: string;
			move: Move | null;
			purchased?: Purchased | null;
			strings: Strings;
		};
		wpcomTransferModal?: TransferModal;
	}
}

/**
 * Shows how the wait for a purchased product is going, in a notice under the page heading.
 *
 * @param text  - Plain text.
 * @param alert - Whether the wait has stopped, which screen readers should interrupt with.
 */
function showNotice( text: string, alert: boolean ) {
	let notice = document.querySelector< HTMLElement >( '.wpcom-marketplace-purchase-notice' );

	if ( ! notice ) {
		notice = document.createElement( 'div' );
		notice.append( document.createElement( 'p' ) );

		const headerEnd = document.querySelector( '.wp-header-end' );
		if ( headerEnd ) {
			headerEnd.after( notice );
		} else {
			document.querySelector( '.wrap' )?.prepend( notice );
		}
	}

	// Core's `updating-message` spins an icon before the text, as on its plugin update rows.
	notice.className = `notice wpcom-marketplace-purchase-notice ${
		alert ? 'notice-warning' : 'notice-info updating-message'
	}`;

	const line = notice.querySelector( 'p' );
	line?.setAttribute( 'role', alert ? 'alert' : 'status' );
	if ( line ) {
		line.textContent = text;
	}
}

/**
 * Turns the purchased product's Purchase button, if its card is on the page, into an installing state.
 *
 * @param slug  - Plugin slug.
 * @param label - What the button says instead.
 */
function markPurchased( slug: string, label: string ) {
	const button = document.querySelector< HTMLAnchorElement >(
		`.plugin-card-${ CSS.escape( slug ) } .plugin-action-buttons a.button`
	);

	if ( button ) {
		button.removeAttribute( 'href' );
		button.removeAttribute( 'aria-label' );
		button.setAttribute( 'aria-disabled', 'true' );
		button.classList.add( 'updating-message' );
		button.textContent = label;
	}
}

document.addEventListener( 'DOMContentLoaded', () => {
	const config = window.wpcomMarketplaceIncluded;

	if ( ! config ) {
		return;
	}

	const deps: Deps = {
		apiFetch: options => apiFetch( options ),
		sleep: ms => new Promise( resolve => setTimeout( resolve, ms ) ),
		now: () => Date.now(),
		atomicTabUrl: config.atomicTabUrl,
		strings: config.strings,
		move: config.move,
		// Read when used: WordPress.com's script can load after this one.
		get modal() {
			return window.wpcomTransferModal;
		},
	};
	const page = {
		reload: () => window.location.reload(),
		assign: ( url: string ) => window.location.assign( url ),
	};

	if ( config.purchased ) {
		markPurchased( config.purchased.slug, config.strings.installing );
		followPurchase( config.purchased, deps, page, showNotice );
	}

	const root = document.getElementById( 'plugin-filter' );
	if ( root ) {
		bindIncludedInstall(
			root,
			deps,
			page,
			new URLSearchParams( window.location.search ).get( RESUME_PARAM ) ?? ''
		);
	}
} );
