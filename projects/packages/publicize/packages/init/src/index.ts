import { loadI18nCatalogs } from '@automattic/jetpack-wp-build-polyfills/src/js/load-i18n-catalogs';
import { loadSocialScriptData } from '../../../_inc/utils/load-script-data';

/**
 * Provide the Jetpack config, then load Jetpack Social's page data and translation catalogs before the app renders.
 */
export async function init(): Promise< void > {
	// wp-build has no `jetpackConfig` external, so @automattic/jetpack-config reads this global.
	( globalThis as typeof globalThis & { jetpackConfig?: object } ).jetpackConfig = {
		consumer_slug: 'jetpack-social',
	};
	await Promise.all( [
		loadSocialScriptData(),
		loadI18nCatalogs( 'jetpack-publicize-pkg', import.meta.url ),
	] );
}
