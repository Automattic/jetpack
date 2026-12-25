import { loadI18nCatalogs } from '@automattic/jetpack-wp-build-polyfills/src/js/load-i18n-catalogs';

/**
 * Provide the Jetpack config and load Flow's translation catalogs before the app renders.
 */
export async function init(): Promise< void > {
	// The Social components Flow shows read this global, as wp-build has no `jetpackConfig` external.
	( globalThis as typeof globalThis & { jetpackConfig?: object } ).jetpackConfig = {
		consumer_slug: 'jetpack-flow',
	};
	await loadI18nCatalogs( 'jetpack-flow-pkg', import.meta.url );
}
