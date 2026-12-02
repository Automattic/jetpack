import { getJetpackData } from '@automattic/jetpack-shared-extension-utils';

/**
 * The URL of a tab on the Monetize page, where the site can open it.
 *
 * @param {'overview'|'payments'} tab - The tab.
 * @return {string} The URL, or '' to keep linking to WordPress.com or Jetpack Cloud.
 */
export default function getMonetizeUrl( tab ) {
	return getJetpackData()?.jetpack?.monetize_urls?.[ tab ] || '';
}
