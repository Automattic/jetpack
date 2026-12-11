import { createContext, useContext, useMemo } from 'react';
import { navigateOnBoostPage, settingsUrl } from '$lib/modern/routes';
import type { ReactNode } from 'react';

type NavigateOptions = {
	replace?: boolean;
};

type BoostNavigation = {
	returnToSettings: ( options?: NavigateOptions ) => void;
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
			returnToSettings: options => {
				navigateOnBoostPage( () => settingsUrl(), options );
			},
			settingsHref: settingsUrl(),
		} ),
		[]
	);

	return <NavigationContext.Provider value={ navigation }>{ children }</NavigationContext.Provider>;
}
