import { getUserConnectionUrl } from '@automattic/jetpack-connection/get-user-connection-url';

/**
 * Where an AI Hub link connects the viewer's account on a registered site.
 *
 * With My Jetpack, it skips My Jetpack's connection screen and returns to the current view.
 * Elsewhere, such as on VIP, it keeps the host's own page.
 *
 * @param {string}  from                       - The link's name, from CONNECTION_FROM.
 * @param {object}  pageData                   - Page data.
 * @param {boolean} pageData.hasMyJetpack      - Whether My Jetpack is loaded on this host.
 * @param {string}  pageData.userConnectionUrl - Where this host links an account.
 * @return {string} The URL.
 */
export function getAccountConnectionUrl( from, { hasMyJetpack, userConnectionUrl } ) {
	if ( ! hasMyJetpack ) {
		return userConnectionUrl;
	}

	return getUserConnectionUrl( { from, redirect_url: window.location.href } );
}

/**
 * Where an AI Hub link connects a site that was never registered.
 *
 * That needs My Jetpack's connection screen, which shows the Terms of Service and records the site's agreement.
 *
 * @param {string}  from                       - The link's name, from CONNECTION_FROM.
 * @param {object}  pageData                   - Page data.
 * @param {boolean} pageData.hasMyJetpack      - Whether My Jetpack is loaded on this host.
 * @param {string}  pageData.userConnectionUrl - Where this host links an account.
 * @return {string} The URL.
 */
export function getSiteConnectionUrl( from, { hasMyJetpack, userConnectionUrl } ) {
	return hasMyJetpack ? `${ userConnectionUrl }?from=${ from }` : userConnectionUrl;
}
