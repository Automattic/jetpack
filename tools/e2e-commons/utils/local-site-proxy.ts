import { fileURLToPath } from 'url';
import logger from '../logger';
import { isLocalSite, resolveSiteUrl } from './environment';
import { createLocalSiteProxy } from './local-site-proxy-server';

const LOCAL_SITE_PROXY_PORT = Number( process.env.E2E_LOCAL_SITE_PROXY_PORT ) || 8899;
const LOCAL_SITE_PORT = Number( process.env.E2E_LOCAL_SITE_PORT ) || 8889;

/**
 * Playwright config for the shared default config: run the proxy for the whole run and send the browser through it.
 *
 * @return {object} `globalSetup` and `use` options, or an empty object when the proxy is off.
 */
export function localSiteProxyConfig(): {
	globalSetup?: string;
	use?: { proxy: { server: string }; launchOptions: { proxy: { server: string } } };
} {
	if ( ! isLocalSite() || process.env.E2E_LOCAL_SITE_PROXY === '0' ) {
		return {};
	}
	const proxy = { server: `http://127.0.0.1:${ LOCAL_SITE_PROXY_PORT }` };
	return {
		globalSetup: fileURLToPath( import.meta.url ),
		use: { proxy, launchOptions: { proxy } },
	};
}

/**
 * Playwright global setup: run the local site proxy for the whole test run.
 *
 * @return {Promise<() => Promise<void>>} Teardown function, when the proxy runs.
 */
export default async function globalSetup() {
	const host = new URL( resolveSiteUrl() ).hostname;
	const { proxy, close } = createLocalSiteProxy( host, LOCAL_SITE_PORT );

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

	return close;
}
