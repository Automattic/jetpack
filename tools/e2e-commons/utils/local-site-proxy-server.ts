import { execFileSync } from 'child_process';
import fs from 'fs';
import http from 'http';
import https from 'https';
import net from 'net';
import os from 'os';
import path from 'path';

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
 * Forward the request and abort the client response if the upstream body ends early.
 *
 * @param req     - Incoming request.
 * @param res     - Response to the browser.
 * @param options - Upstream destination and headers.
 */
function forward(
	req: http.IncomingMessage,
	res: http.ServerResponse,
	options: http.RequestOptions
) {
	const upstream = http.request( { method: req.method, ...options }, response => {
		res.writeHead( response.statusCode ?? 502, response.headers );
		response.on( 'error', () => res.destroy() );
		response.pipe( res );
	} );
	upstream.on( 'error', () => res.destroy() );
	res.on( 'close', () => upstream.destroy() );
	req.pipe( upstream );
}

/**
 * Create an HTTP proxy that serves the tunnel host from the local Docker site and passes other hosts through.
 *
 * The tunnel stays in place for WordPress.com, which has to reach the site from outside.
 *
 * @param host     - Tunnel host name.
 * @param sitePort - Local Docker port.
 * @return Proxy server and teardown function.
 */
export function createLocalSiteProxy( host: string, sitePort: number ) {
	const local = { host: '127.0.0.1', port: sitePort };
	const forwardLocal =
		( protocol: string ): http.RequestListener =>
		( req, res ) =>
			forward( req, res, {
				...local,
				path: req.url,
				headers: { ...req.headers, host, 'x-forwarded-proto': protocol },
			} );
	const httpServer = http.createServer( forwardLocal( 'http' ) );
	const tlsServer = https.createServer( createCertificate( host ), forwardLocal( 'https' ) );

	const proxy = http.createServer( ( req, res ) => {
		const target = URL.parse( req.url ?? '' );
		if ( target?.protocol !== 'http:' ) {
			res.writeHead( 400 ).end();
			return;
		}
		const isLocal = target.hostname === host;
		forward( req, res, {
			...( isLocal ? local : { host: target.hostname, port: target.port || 80 } ),
			path: target.pathname + target.search,
			headers: isLocal ? { ...req.headers, host, 'x-forwarded-proto': 'http' } : req.headers,
		} );
	} );

	// Node excludes upgraded sockets from closeAllConnections().
	const tunnels = new Set< net.Socket >();
	proxy.on( 'connect', ( req: http.IncomingMessage, socket: net.Socket, head: Buffer ) => {
		const target = URL.parse( `https://${ req.url ?? '' }` );
		socket.on( 'error', () => socket.destroy() );
		if ( ! target ) {
			socket.end( 'HTTP/1.1 400 Bad Request\r\n\r\n' );
			return;
		}
		tunnels.add( socket );
		socket.on( 'close', () => tunnels.delete( socket ) );
		if ( target.hostname === host ) {
			socket.write( 'HTTP/1.1 200 Connection Established\r\n\r\n' );
			if ( head.length ) {
				socket.unshift( head );
			}
			const server = target.port === '80' ? httpServer : tlsServer;
			server.emit( 'connection', socket );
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
		socket.on( 'close', () => upstream.destroy() );
	} );

	const close = () =>
		new Promise< void >( resolve => {
			proxy.close( () => resolve() );
			proxy.closeAllConnections();
			for ( const socket of tunnels ) {
				socket.destroy();
			}
		} );

	return { proxy, close };
}
