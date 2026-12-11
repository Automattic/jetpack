import { useCallback, useEffect, useRef } from 'react';
import { matchPath } from 'react-router';
import { MyJetpackRoutes } from '../../constants';
import { getLegacyHashHref } from '../../utils/route-href';
import useAdminShellReturn from '../use-admin-shell-return';

/**
 * The route a My Jetpack URL opens, so two URLs of one screen compare equal.
 *
 * @param url - The page URL.
 * @return The matching route pattern, or the pathname when only the home route matches it.
 */
function routeOf( url: string ): string {
	const { searchParams, hash } = new URL( url );
	const href = searchParams.get( 'p' ) || getLegacyHashHref( hash ) || '/';
	const { pathname } = new URL( href, 'http://route.invalid' );
	return (
		Object.values( MyJetpackRoutes ).find(
			route => route !== MyJetpackRoutes.Home && matchPath( route, pathname )
		) ?? pathname
	);
}

/**
 * Call back each time the admin shell shows My Jetpack again on the screen that calls this.
 *
 * A return that opens another screen calls nothing: that screen mounts and records its own view.
 *
 * @param callback - Called on each such return. Memoize it, or it is subscribed again on every render.
 */
export default function useAdminShellScreenReturn( callback: () => void ): void {
	// Unset until hidden: a screen that mounts on a return has its mount count that view.
	const hiddenUrlRef = useRef< string | undefined >( undefined );
	useEffect( () => {
		const onHidden = ( event: Event ) => {
			const { page, url } = ( event as CustomEvent ).detail ?? {};
			if ( page === 'my-jetpack' ) {
				hiddenUrlRef.current = url ?? window.location.href;
			}
		};
		window.addEventListener( 'jetpack-admin-shell:page-hidden', onHidden );
		return () => window.removeEventListener( 'jetpack-admin-shell:page-hidden', onHidden );
	}, [] );

	useAdminShellReturn(
		useCallback(
			( { routeChanged, url } ) => {
				const hiddenUrl = hiddenUrlRef.current;
				if ( ! routeChanged || ( hiddenUrl && url && routeOf( url ) === routeOf( hiddenUrl ) ) ) {
					callback();
				}
			},
			[ callback ]
		)
	);
}
