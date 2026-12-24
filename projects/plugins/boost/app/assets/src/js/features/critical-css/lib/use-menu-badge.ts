import { useEffect } from 'react';
import { useCriticalCssState } from './stores/critical-css-state';
import { useSingleModuleState } from '$features/module/lib/stores';

// Matches JETPACK_BOOST_SLUG, which Boost registers its menu badge under.
const MENU_SLUG = 'jetpack-boost';

/**
 * Keep Boost's admin menu badge up to date without a page load.
 *
 * The sum matches the server's `jetpack_boost_total_problem_count`, so a new problem counted there belongs here too.
 *
 * @param needsRegeneration - Whether Critical CSS needs regenerating.
 */
export function useMenuBadge( needsRegeneration: boolean ) {
	const [ criticalCss ] = useSingleModuleState( 'critical_css' );
	const [ cloudCss ] = useSingleModuleState( 'cloud_css' );
	const [ cssState ] = useCriticalCssState();

	const isRunning = [ criticalCss, cloudCss ].some( module => module?.active && module.available );
	const hasErrors =
		cssState.status === 'error' ||
		cssState.providers.some( provider => provider.status === 'error' );
	const count = Number( needsRegeneration ) + Number( isRunning && hasErrors );

	useEffect( () => {
		window.jetpackMenuBadges?.setCount( MENU_SLUG, count );
	}, [ count ] );
}
