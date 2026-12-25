import { getScriptData } from '@automattic/jetpack-script-data';
import apiFetch from '@wordpress/api-fetch';
import type { SocialScriptData, UnavailableSocialScriptData } from '../types';

/**
 * Fetch `JetpackScriptData.social` when the page didn't print it, as when Social's UI opens on another dashboard's page.
 */
export async function loadSocialScriptData(): Promise< void > {
	const scriptData = getScriptData();
	const social: SocialScriptData | UnavailableSocialScriptData | undefined = scriptData?.social;
	// Other Jetpack pages print `social` as `[]`, so check for keys only Social's data has.
	if ( ! scriptData || ( social && ( 'unavailable' in social || 'api_paths' in social ) ) ) {
		return;
	}
	scriptData.social = await apiFetch< SocialScriptData >( {
		path: '/wpcom/v2/publicize/script-data',
	} );
}
