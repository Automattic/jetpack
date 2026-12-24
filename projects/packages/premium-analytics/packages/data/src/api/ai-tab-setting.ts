/**
 * External dependencies
 */
import apiFetch from '@wordpress/api-fetch';

export const AI_TAB_OPTION = 'jetpack_premium_analytics_ai_tab';

type AiTabSettings = Partial< Record< typeof AI_TAB_OPTION, boolean > >;

/**
 * Turn the site's AI tab off through core's settings route. It takes effect on the next page load.
 *
 * The route drops a key it does not know, so success rides on the echo rather than on the status.
 *
 * @return The updated settings.
 */
export async function turnOffAiTab(): Promise< AiTabSettings > {
	const settings = await apiFetch< AiTabSettings >( {
		path: '/wp/v2/settings',
		method: 'POST',
		data: { [ AI_TAB_OPTION ]: false },
	} );

	if ( settings?.[ AI_TAB_OPTION ] !== false ) {
		throw new Error( `The settings route did not turn ${ AI_TAB_OPTION } off.` );
	}

	return settings;
}
