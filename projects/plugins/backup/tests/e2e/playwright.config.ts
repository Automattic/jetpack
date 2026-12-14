import baseConfig, {
	setupProjects,
} from '@automattic/_jetpack-e2e-commons/playwright.config.default';
import { localSiteProxyConfig } from '@automattic/_jetpack-e2e-commons/utils/local-site-proxy';

// The tunnel stalls single transfers at random, so the browser reaches the local site directly; WordPress.com still uses the tunnel.
const localSiteProxy = localSiteProxyConfig();

export default {
	...baseConfig,
	...( localSiteProxy.globalSetup && { globalSetup: localSiteProxy.globalSetup } ),
	use: { ...baseConfig.use, ...localSiteProxy.use },
	// Every spec mutates global site state, so they cannot run concurrently.
	workers: 1,
	projects: [
		// Each spec establishes its own connection state, and one needs the site
		// disconnected — so the shared 'connection setup' project is dropped.
		...setupProjects.filter( project => project.name !== 'connection setup' ),
		{
			name: 'jetpack backup e2e',
			testMatch: '**/specs/**',
			dependencies: [ 'global authentication' ],
		},
	],
};
