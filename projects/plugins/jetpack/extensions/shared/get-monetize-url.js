import { getJetpackData } from '@automattic/jetpack-shared-extension-utils';

/**
 * Where a link to a tab on the Monetize page goes.
 *
 * @param {'overview'|'payments'} tab      - The tab.
 * @param {string|null}           fallback - The WordPress.com or Jetpack Cloud link, for sites without the page.
 * @return {string|null} The URL, or null where only admins can open the page, so the link should go.
 */
export default function getMonetizeUrl( tab, fallback ) {
	const jetpack = getJetpackData()?.jetpack;
	if ( ! jetpack?.has_monetize_page ) {
		return fallback;
	}
	return jetpack.monetize_urls?.[ tab ] || null;
}
