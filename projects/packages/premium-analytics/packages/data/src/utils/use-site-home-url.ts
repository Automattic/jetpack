/**
 * External dependencies
 */
import { getScriptData } from '@automattic/jetpack-script-data';

/**
 * The site's home URL, as the dashboard page carries it; undefined on a page without it.
 *
 * @return The home URL.
 */
export function useSiteHomeUrl(): string | undefined {
	return getScriptData()?.premium_analytics?.home_url || undefined;
}
