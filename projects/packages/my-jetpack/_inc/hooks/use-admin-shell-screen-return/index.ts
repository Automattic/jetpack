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
	// The URL this screen mounted at; page-hidden's own URL is already the next page's on Back.
	const mountUrlRef = useRef( window.location.href );
	// Unset until hidden: a screen that mounts on a return has its mount count that view.
	const wasHiddenRef = useRef( false );
	useEffect( () => {
		const onHidden = ( event: Event ) => {
			if ( ( event as CustomEvent ).detail?.page === 'my-jetpack' ) {
				wasHiddenRef.current = true;
			}
		};
		window.addEventListener( 'jetpack-admin-shell:page-hidden', onHidden );
		return () => window.removeEventListener( 'jetpack-admin-shell:page-hidden', onHidden );
	}, [] );

	useAdminShellReturn(
		useCallback(
			( { routeChanged, url } ) => {
				if (
					! routeChanged ||
					( wasHiddenRef.current && url && routeOf( url ) === routeOf( mountUrlRef.current ) )
				) {
					callback();
				}
			},
			[ callback ]
		)
	);
}
