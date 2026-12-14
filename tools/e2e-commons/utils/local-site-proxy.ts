import { execFileSync } from 'child_process';
import fs from 'fs';
import http from 'http';
import https from 'https';
import net from 'net';
import os from 'os';
import path from 'path';
import { fileURLToPath } from 'url';
import logger from '../logger';
import { isLocalSite, resolveSiteUrl } from './environment';

export const LOCAL_SITE_PROXY_PORT = Number( process.env.E2E_LOCAL_SITE_PROXY_PORT ) || 8899;
const LOCAL_SITE_PORT = Number( process.env.E2E_LOCAL_SITE_PORT ) || 8889;

/**
 * Whether the browser should reach the local Docker site directly instead of through the tunnel.
 *
 * @return {boolean} True for a local site, unless E2E_LOCAL_SITE_PROXY is set to 0.
 */
export function isLocalSiteProxyEnabled(): boolean {
	return isLocalSite() && process.env.E2E_LOCAL_SITE_PROXY !== '0';
}

/**
 * Playwright config for the shared default config: run the proxy for the whole run and send the browser through it.
 *
 * @return {object} `globalSetup` and `use` options, or an empty object when the proxy is off.
 */
export function localSiteProxyConfig(): {
	globalSetup?: string;
	use?: { proxy: { server: string }; launchOptions: { proxy: { server: string } } };
} {
	if ( ! isLocalSiteProxyEnabled() ) {
		return {};
	}
	const proxy = { server: `http://127.0.0.1:${ LOCAL_SITE_PROXY_PORT }` };
	return {
		globalSetup: fileURLToPath( import.meta.url ),
		use: { proxy, launchOptions: { proxy } },
	};
}

/**
 * Create a throwaway self-signed certificate for the tunnel host.
 *
 * @param {string} host - Tunnel host name.
 * @return {{ key: Buffer, cert: Buffer }} Key and certificate.
 */
function createCertificate( host: string ) {
	const dir = fs.mkdtempSync( path.join( os.tmpdir(), 'e2e-local-site-proxy-' ) );
	const keyPath = path.join( dir, 'key.pem' );
	const certPath = path.join( dir, 'cert.pem' );
	execFileSync(
		'openssl',
		[
			'req',
			'-x509',
			'-newkey',
			'rsa:2048',
			'-nodes',
			'-days',
			'2',
			'-subj',
			`/CN=${ host }`,
			'-addext',
			`subjectAltName=DNS:${ host }`,
			'-keyout',
			keyPath,
			'-out',
			certPath,
		],
		{ stdio: 'ignore' }
	);
	const pair = { key: fs.readFileSync( keyPath ), cert: fs.readFileSync( certPath ) };
	fs.rmSync( dir, { recursive: true, force: true } );
	return pair;
}

/**
 * Forward one request for the tunnel host to the local Docker site, keeping the public host name.
 *
 * @param {http.IncomingMessage} req   - Incoming request.
 * @param {http.ServerResponse}  res   - Response to the browser.
 * @param {string}               host  - Tunnel host name.
 * @param {string}               proto - Scheme the browser used.
 */
function forwardToLocalSite(
	req: http.IncomingMessage,
	res: http.ServerResponse,
	host: string,
	proto: string
) {
	const upstream = http.request(
		{
			host: '127.0.0.1',
			port: LOCAL_SITE_PORT,
			method: req.method,
			path: ( req.url ?? '/' ).replace( /^https?:\/\/[^/]+/, '' ),
			headers: { ...req.headers, host, 'x-forwarded-proto': proto },
		},
		response => {
			res.writeHead( response.statusCode ?? 502, response.headers );
			response.pipe( res );
		}
	);
	upstream.on( 'error', error => {
		logger.warn( `Local site proxy: ${ req.method } ${ req.url } failed: ${ error.message }` );
		res.destroy();
	} );
	req.pipe( upstream );
}

/**
 * Start an HTTP proxy that serves the tunnel host from the local Docker site and passes other hosts through.
 *
 * The tunnel stays in place for WordPress.com, which has to reach the site from outside.
 *
 * @return {Promise<() => Promise<void>>} Function that stops the proxy.
 */
export async function startLocalSiteProxy(): Promise< () => Promise< void > > {
	const host = new URL( resolveSiteUrl() ).hostname;
	const tlsServer = https.createServer( createCertificate( host ), ( req, res ) =>
		forwardToLocalSite( req, res, host, 'https' )
	);

	const proxy = http.createServer( ( req, res ) => {
		const target = new URL( req.url ?? '/' );
		if ( target.hostname === host ) {
			forwardToLocalSite( req, res, host, 'http' );
			return;
		}
		const upstream = http.request(
			{
				host: target.hostname,
				port: target.port || 80,
				method: req.method,
				path: target.pathname + target.search,
				headers: req.headers,
			},
			response => {
				res.writeHead( response.statusCode ?? 502, response.headers );
				response.pipe( res );
			}
		);
		upstream.on( 'error', () => res.destroy() );
		req.pipe( upstream );
	} );

	proxy.on( 'connect', ( req: http.IncomingMessage, socket: net.Socket, head: Buffer ) => {
		const target = new URL( `https://${ req.url ?? '' }` );
		socket.on( 'error', () => socket.destroy() );
		if ( target.hostname === host ) {
			socket.write( 'HTTP/1.1 200 Connection Established\r\n\r\n' );
			if ( head.length ) {
				socket.unshift( head );
			}
			tlsServer.emit( 'connection', socket );
			return;
		}
		const upstream = net.connect( Number( target.port ) || 443, target.hostname, () => {
			socket.write( 'HTTP/1.1 200 Connection Established\r\n\r\n' );
			if ( head.length ) {
				upstream.write( head );
			}
			upstream.pipe( socket );
			socket.pipe( upstream );
		} );
		upstream.on( 'error', () => socket.destroy() );
	} );

	await new Promise< void >( ( resolve, reject ) => {
		proxy.once( 'error', ( error: NodeJS.ErrnoException ) =>
			reject(
				error.code === 'EADDRINUSE'
					? new Error(
							`Local site proxy: port ${ LOCAL_SITE_PROXY_PORT } is in use, probably by another E2E run. Set E2E_LOCAL_SITE_PROXY_PORT to a free port, or E2E_LOCAL_SITE_PROXY=0 to load the site through the tunnel.`
						)
					: error
			)
		);
		proxy.listen( LOCAL_SITE_PROXY_PORT, '127.0.0.1', resolve );
	} );
	logger.debug( `Local site proxy: serving ${ host } from port ${ LOCAL_SITE_PORT }` );

	return () =>
		new Promise< void >( resolve => {
			proxy.closeAllConnections();
			tlsServer.close();
			proxy.close( () => resolve() );
		} );
}

/**
 * Playwright global setup: run the local site proxy for the whole test run.
 *
 * @return {Promise<(() => Promise<void>) | undefined>} Teardown function, when the proxy runs.
 */
export default async function globalSetup() {
	if ( ! isLocalSiteProxyEnabled() ) {
		return undefined;
	}
	return startLocalSiteProxy();
}
