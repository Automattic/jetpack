import apiFetch from '@wordpress/api-fetch';
import wpcomRequest, { canAccessWpcomApis } from 'wpcom-proxy-request';

/**
 * Launch a site from wp-admin, without a trip through Calypso's launch flow.
 *
 * @param site - The site's blog ID or domain.
 * @return A promise that resolves once the site is launched.
 */
export function launchSite( site: number | string ): Promise< unknown > {
	if ( canAccessWpcomApis() ) {
		return wpcomRequest( {
			path: `/sites/${ encodeURIComponent( site ) }/launch`,
			apiVersion: '1.1',
			method: 'POST',
		} );
	}
	return apiFetch( {
		path: '/wpcom/v2/launch-site',
		method: 'POST',
	} );
}
