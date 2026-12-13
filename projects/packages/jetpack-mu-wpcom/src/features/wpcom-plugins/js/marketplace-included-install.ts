import apiFetch from '@wordpress/api-fetch';
import {
	RESUME_PARAM,
	bindIncludedInstall,
	type Move,
	type Strings,
	type TransferModal,
} from './included-install.ts';

declare global {
	interface Window {
		wpcomMarketplaceIncluded?: { atomicTabUrl: string; move: Move | null; strings: Strings };
		wpcomTransferModal?: TransferModal;
	}
}

document.addEventListener( 'DOMContentLoaded', () => {
	const root = document.getElementById( 'plugin-filter' );
	const config = window.wpcomMarketplaceIncluded;

	if ( ! root || ! config ) {
		return;
	}

	bindIncludedInstall(
		root,
		{
			apiFetch: options => apiFetch( options ),
			sleep: ms => new Promise( resolve => setTimeout( resolve, ms ) ),
			now: () => Date.now(),
			atomicTabUrl: config.atomicTabUrl,
			strings: config.strings,
			move: config.move,
			// Read at the click: WordPress.com's script can load after this one.
			get modal() {
				return window.wpcomTransferModal;
			},
		},
		{
			reload: () => window.location.reload(),
			assign: url => window.location.assign( url ),
		},
		new URLSearchParams( window.location.search ).get( RESUME_PARAM ) ?? ''
	);
} );
