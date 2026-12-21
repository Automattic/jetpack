import { createContext, useContext, useMemo } from 'react';
import { getSubpage } from '../../../../../../_inc/runtime-contract';
import { boostPageUrl, navigateOnBoostPage, settingsUrl } from '$lib/modern/routes';
import type { Subpage } from '../../../../../../_inc/runtime-contract';
import type { ReactNode } from 'react';

type NavigateOptions = {
	replace?: boolean;
	/** The sub-page leaving for Settings: a return that waited for Boost is dropped on any other route. */
	from?: Subpage;
};

type BoostNavigation = {
	/** Returns a function that cancels a return still waiting for Boost's page. */
	returnToSettings: ( options?: NavigateOptions ) => () => void;
	/** Where Settings lives, for links that must survive a middle click or copy. */
	settingsHref: string;
};

const NavigationContext = createContext< BoostNavigation | null >( null );

export function useBoostNavigation(): BoostNavigation {
	const navigation = useContext( NavigationContext );

	if ( ! navigation ) {
		throw new Error( 'useBoostNavigation must be used inside a Boost navigation provider.' );
	}

	return navigation;
}

/**
 * Navigation for the modern chassis, over the browser history.
 *
 * @param props          - Component props.
 * @param props.children - Tree to provide navigation to.
 */
export function ModernNavigationProvider( { children }: { children: ReactNode } ) {
	const navigation = useMemo< BoostNavigation >(
		() => ( {
			returnToSettings: ( { replace, from } = {} ) =>
				navigateOnBoostPage( () => settingsUrl(), {
					replace,
					stillWants: () => ! from || getSubpage( window.location.hash ) === from,
				} ),
			settingsHref: settingsUrl( boostPageUrl() ),
		} ),
		[]
	);

	return <NavigationContext.Provider value={ navigation }>{ children }</NavigationContext.Provider>;
}
