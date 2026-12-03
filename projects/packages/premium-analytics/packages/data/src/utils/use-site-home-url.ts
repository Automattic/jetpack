/**
 * External dependencies
 */
import { getScriptData } from '@automattic/jetpack-script-data';
import { store as coreStore, type Settings } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';

/**
 * The site's home URL, from the page's script data. Without it, the core site settings are
 * asked, which `/wp/v2/settings` serves to `manage_options` only; callers must handle
 * undefined while that loads or after it is refused.
 */
export function useSiteHomeUrl(): string | undefined {
	const fromScriptData = getScriptData()?.premium_analytics?.home_url || undefined;
	const fromSettings = useSelect(
		select => {
			if ( fromScriptData ) {
				return undefined;
			}
			const settings = select( coreStore ).getEntityRecord( 'root', 'site' ) as
				Settings | undefined;

			return settings?.url || undefined;
		},
		[ fromScriptData ]
	);

	return fromScriptData ?? fromSettings;
}
