/**
 * External dependencies
 */
import apiFetch from '@wordpress/api-fetch';

/**
 * Turn a boolean site option off through core's settings route. It takes effect on the next page load.
 *
 * The route answers 200 with whatever it stored and drops a key it does not know, so success rides on the echo rather than on the status.
 *
 * @param option - The option, as the route registers it.
 * @return The updated settings.
 */
export async function turnSettingOff< Option extends string >(
	option: Option
): Promise< Partial< Record< Option, boolean > > > {
	const settings = await apiFetch< Partial< Record< Option, boolean > > >( {
		path: '/wp/v2/settings',
		method: 'POST',
		data: { [ option ]: false },
	} );

	if ( settings?.[ option ] !== false ) {
		throw new Error( `The settings route did not turn ${ option } off.` );
	}

	return settings;
}
