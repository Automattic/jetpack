import { __ } from '@wordpress/i18n';
import { useEffect, useState } from 'react';

// How long a load after an admin shell switch runs before it is worth announcing.
const SLOW_LOAD = 3000;

// The shell adds an app for each dashboard it opens, so a page load has one until the first switch.
const hasSwitchedPage = () => document.querySelectorAll( '[data-shell-page]' ).length > 1;

const isOffScreen = () => !! document.querySelector( '[data-shell-page="my-jetpack"][inert]' );

/**
 * What a busy button announces: nothing for a quick load after an admin shell switch, since it would follow the page title.
 *
 * @param isBusy   - Whether the button is busy.
 * @param isActing - Whether it is busy with something the user asked for, which is always announced.
 * @return The announcement, empty for none.
 */
export default function useLoadingAnnouncement( isBusy: boolean, isActing: boolean ): string {
	const [ isAnnounced, setIsAnnounced ] = useState( false );

	useEffect( () => {
		if ( ! isBusy ) {
			return;
		}
		let timer: ReturnType< typeof setTimeout >;
		const announce = () => {
			if ( isOffScreen() ) {
				timer = setTimeout( announce, SLOW_LOAD );
			} else {
				setIsAnnounced( true );
			}
		};
		timer = setTimeout( announce, hasSwitchedPage() ? SLOW_LOAD : 0 );
		return () => {
			clearTimeout( timer );
			setIsAnnounced( false );
		};
	}, [ isBusy ] );

	// Kept while the button stays busy, so the refetch after an action isn't announced again.
	useEffect( () => {
		if ( isActing ) {
			setIsAnnounced( true );
		}
	}, [ isActing ] );

	return isActing || isAnnounced ? __( 'Loading…', 'jetpack-my-jetpack' ) : '';
}
