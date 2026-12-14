import { getUserConnectionUrl } from '@automattic/jetpack-connection/get-user-connection-url';

/**
 * Where an AI Hub link connects an unlinked viewer's account on a registered site.
 *
 * With My Jetpack, it skips My Jetpack's connection screen and returns to the current view.
 * Elsewhere, such as on VIP, and in offline mode, which that screen blocks, it keeps `userConnectionUrl`.
 *
 * @param {string}  from                       - The link's name, from CONNECTION_FROM.
 * @param {object}  pageData                   - Page data.
 * @param {boolean} pageData.hasMyJetpack      - Whether My Jetpack is loaded on this host.
 * @param {boolean} [pageData.isOfflineMode]   - Whether the site is in offline mode.
 * @param {string}  pageData.userConnectionUrl - My Jetpack's connection screen, or the host's own page.
 * @return {string} The URL.
 */
export function getAccountConnectionUrl(
	from,
	{ hasMyJetpack, isOfflineMode, userConnectionUrl }
) {
	if ( ! hasMyJetpack || isOfflineMode ) {
		return userConnectionUrl;
	}

	return getUserConnectionUrl( { from, redirect_url: window.location.href } );
}

/**
 * Where an AI Hub link sends a site or viewer that needs My Jetpack's connection screen.
 *
 * That screen records the Terms of Service on a site it registers, and re-authorizes a viewer already linked.
 *
 * @param {string}  from                       - The link's name, from CONNECTION_FROM.
 * @param {object}  pageData                   - Page data.
 * @param {boolean} pageData.hasMyJetpack      - Whether My Jetpack is loaded on this host.
 * @param {string}  pageData.userConnectionUrl - My Jetpack's connection screen, or the host's own page.
 * @return {string} The URL.
 */
export function getSiteConnectionUrl( from, { hasMyJetpack, userConnectionUrl } ) {
	return hasMyJetpack ? `${ userConnectionUrl }?from=${ from }` : userConnectionUrl;
}
