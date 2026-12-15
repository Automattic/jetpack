import { once } from 'node:events';
import http from 'node:http';
import { test, type TestContext } from 'node:test';
import { expect, request as playwrightRequest } from '@playwright/test';
import { createLocalSiteProxy } from './local-site-proxy-server.ts';
import type { AddressInfo } from 'node:net';

const host = '127.0.0.1';

/**
 * Bind to an available loopback port.
 *
 * @param server - HTTP server.
 * @return Assigned port.
 */
async function listen( server: http.Server ) {
	server.listen( 0, host );
	await once( server, 'listening' );
	return ( server.address() as AddressInfo ).port;
}

/**
 * Run the proxy against a local HTTP server.
 *
 * @param t    - Test context for cleanup.
 * @param site - Local site behind the proxy.
 * @return Ports and proxy teardown.
 */
async function startProxy( t: TestContext, site = http.createServer() ) {
	const sitePort = await listen( site );
	t.after( () => {
		site.close();
	} );
	const { proxy, close } = createLocalSiteProxy( 'site.test', sitePort );
	const port = await listen( proxy );
	t.after( async () => {
		if ( proxy.listening ) {
			await close();
		}
	} );
	return { port, sitePort, close };
}

test( 'a direct request to the proxy gets a 400', async t => {
	const { port } = await startProxy( t );
	const response = await fetch( `http://${ host }:${ port }/`, {
		signal: AbortSignal.timeout( 3000 ),
	} );
	expect( response.status ).toBe( 400 );
} );

test( 'a CONNECT request with an invalid port gets a 400', async t => {
	const { port } = await startProxy( t );
	const request = http.request( { host, port, method: 'CONNECT', path: 'site.test:99999' } );
	request.end();
	const [ response, socket ] = await once( request, 'connect' );
	socket.destroy();
	expect( response.statusCode ).toBe( 400 );
} );

test( 'a partial response from Docker aborts the browser response', async t => {
	const site = http.createServer( ( req, res ) => {
		res.writeHead( 200, { 'Content-Length': 10 } );
		res.write( 'abc', () => res.destroy() );
	} );
	const { port } = await startProxy( t, site );
	const request = http.get( { host, port, path: 'http://site.test/' } );
	t.after( () => {
		request.destroy();
	} );
	const [ response ] = await once( request, 'response' );
	response.resume();
	await once( response, 'aborted', { signal: AbortSignal.timeout( 3000 ) } );
	expect( response.complete ).toBe( false );
} );

test( 'shutdown closes an open CONNECT tunnel without waiting for the client', async t => {
	const { port, sitePort, close } = await startProxy( t );
	const request = http.request( {
		host,
		port,
		method: 'CONNECT',
		path: `${ host }:${ sitePort }`,
	} );
	request.end();
	const [ response, socket ] = await once( request, 'connect' );
	t.after( () => socket.destroy() );
	expect( response.statusCode ).toBe( 200 );
	socket.resume();
	const closed = once( socket, 'close', { signal: AbortSignal.timeout( 3000 ) } );
	await Promise.all( [ close(), closed ] );
} );

for ( const scheme of [ 'http', 'https' ] ) {
	test( `Playwright preserves the public site URL for ${ scheme } POST requests`, async t => {
		let received: unknown;
		const site = http.createServer( async ( req, res ) => {
			let body = '';
			for await ( const chunk of req ) {
				body += chunk;
			}
			received = {
				protocol: req.headers[ 'x-forwarded-proto' ],
				host: req.headers.host,
				url: req.url,
				body,
			};
			res.end();
		} );
		const { port } = await startProxy( t, site );
		const client = await playwrightRequest.newContext( {
			proxy: { server: `http://${ host }:${ port }` },
			ignoreHTTPSErrors: true,
			timeout: 3000,
		} );
		t.after( () => client.dispose() );
		await client.post( `${ scheme }://site.test/wp-login.php?a=b`, {
			data: 'example',
		} );
		expect( received ).toStrictEqual( {
			protocol: scheme,
			host: 'site.test',
			url: '/wp-login.php?a=b',
			body: 'example',
		} );
	} );
}
