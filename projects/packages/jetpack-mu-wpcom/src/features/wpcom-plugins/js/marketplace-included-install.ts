import apiFetch from '@wordpress/api-fetch';
import { bindIncludedInstall, type Strings } from './included-install.ts';

declare global {
	interface Window {
		wpcomMarketplaceIncluded?: { tabUrl: string; strings: Strings };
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
			tabUrl: config.tabUrl,
			strings: config.strings,
		},
		{
			reload: () => window.location.reload(),
			assign: url => window.location.assign( url ),
		}
	);
} );
