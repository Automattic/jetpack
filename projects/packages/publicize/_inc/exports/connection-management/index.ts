import { lazy } from '@wordpress/element';
import { loadSocialScriptData } from '../../utils/load-script-data';

export { default as ErrorBoundary } from '../../components/error-boundary';

/**
 * Every social network with its connected accounts, for other packages' dashboards. Render it inside `Suspense` and `ErrorBoundary`.
 */
export const ServicesManagement = lazy( async () => {
	// Do not import the component statically: the Social store reads the script data when it is created.
	await loadSocialScriptData();
	return import( '../../components/services-management' );
} );
