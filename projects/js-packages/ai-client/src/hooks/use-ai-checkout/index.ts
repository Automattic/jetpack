/*
 * External dependencies
 */
import getRedirectUrl from '@automattic/jetpack-components/tools/jp-redirect';
import { isWpcomPlatformSite, isSimpleSite } from '@automattic/jetpack-script-data';
import {
	getSiteFragment,
	useAutosaveAndRedirect,
} from '@automattic/jetpack-shared-extension-utils';
import { addQueryArgs } from '@wordpress/url';
/*
 * Types
 */
import type { MouseEvent } from 'react';

const getWPComRedirectToURL = () => {
	const searchParams = new URLSearchParams( window.location.search );
	const site = getSiteFragment();

	if ( isSimpleSite() && searchParams.has( 'post' ) ) {
		// When there is an explicit post, use it as the destination
		return `https://wordpress.com/post/${ site }/${ searchParams.get( 'post' ) }`;
	}
	// When there is no explicit post, or the site is not Simple, use the home page as the destination
	return `https://wordpress.com/home/${ site }`;
};

type UseAICheckoutReturn = {
	checkoutUrl: string;
	autosaveAndRedirect: ( event: MouseEvent< HTMLButtonElement > ) => void;
	isRedirecting: boolean;
};

/**
 * The hook to get properties for AICheckout
 *
 * @return {UseAICheckoutReturn} - Object containing properties for AICheckout.
 */
export default function useAICheckout(): UseAICheckoutReturn {
	const wpcomRedirectToURL = getWPComRedirectToURL();

	const wpcomPlansUrl = addQueryArgs( `https://wordpress.com/plans/${ getSiteFragment() }`, {
		redirect_to: wpcomRedirectToURL,
	} );

	const jetpackCheckoutUrl = getRedirectUrl( 'jetpack-ai-upgrade-url-for-jetpack-sites', {
		site: getSiteFragment() as string,
		path: 'jetpack_ai_yearly',
	} );

	const checkoutUrl = isWpcomPlatformSite() ? wpcomPlansUrl : jetpackCheckoutUrl;

	const { autosaveAndRedirect, isRedirecting } = useAutosaveAndRedirect( checkoutUrl );

	return {
		checkoutUrl,
		autosaveAndRedirect,
		isRedirecting,
	};
}
