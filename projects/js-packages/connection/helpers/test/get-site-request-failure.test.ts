import { getSiteRequestErrorStatus, getSiteRequestFailureCause } from '../get-site-request-failure';

describe( 'getSiteRequestFailureCause', () => {
	it.each( [
		[ 'FetchNetworkError', undefined, 'offline' ],
		[ 'JsonParseError', undefined, 'output' ],
		[ 'JsonParseError', 200, 'output' ],
		[ 'JsonParseError', 403, 'blocked' ],
		[ 'JsonParseError', 502, 'server' ],
		[ 'JsonParseAfterRedirectError', undefined, 'output' ],
		[ 'Api404Error', undefined, 'blocked' ],
		[ 'Api404AfterRedirectError', undefined, 'blocked' ],
		[ 'rest_disabled', 403, 'blocked' ],
		[ 'rest_cookie_invalid_nonce', 403, 'session' ],
		[ 'rest_not_logged_in', undefined, 'session' ],
		[ 'rest_forbidden', 401, 'session' ],
		[ 'rest_forbidden', undefined, 'permission' ],
		[ 'some_plugin_error', 403, 'permission' ],
		[ 'internal_server_error', 500, 'server' ],
		[ 'site_inaccessible', 500, undefined ],
		[ undefined, undefined, undefined ],
	] )( '%s with status %s is %s', ( code, status, cause ) => {
		expect( getSiteRequestFailureCause( code, status ) ).toBe( cause );
	} );
} );

describe( 'getSiteRequestErrorStatus', () => {
	it.each( [
		[ 'a REST error body', { response: { code: 'rest_forbidden', data: { status: 401 } } }, 401 ],
		[ 'a non-JSON answer', { name: 'JsonParseError', status: 403 }, 403 ],
		[ 'WordPress.com’s bare-number data', { response: { code: 'x', data: 401 } }, undefined ],
		[ 'a network failure', { name: 'FetchNetworkError' }, undefined ],
		[ 'a non-error', undefined, undefined ],
	] )( 'reads %s', ( _, error, status ) => {
		expect( getSiteRequestErrorStatus( error ) ).toBe( status );
	} );
} );
