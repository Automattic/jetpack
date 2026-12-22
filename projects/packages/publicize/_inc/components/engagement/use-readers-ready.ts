import { dispatch, useSelect } from '@wordpress/data';
import { useEffect } from '@wordpress/element';
// POC: a relative import into the sibling package; a real version would export these from it.
import { store } from '../../../../sharing-likes/src/settings-app/data/store';
import { getSharingLikesScriptData } from '../../../../sharing-likes/src/settings-app/script-data';
import { configures } from '../../../../sharing-likes/src/settings-app/types';
import { useEngagement } from './api';

let seeded = false;
// Seeded data no Readers visit has shown yet, so the first visit needs no fresh read.
let unseen = false;

/**
 * Seed the Sharing settings store from the script data the Social page printed, once per page load.
 */
export function useSeededStore(): void {
	const scriptData = getSharingLikesScriptData();
	if ( scriptData && ! seeded ) {
		dispatch( store ).seed( scriptData );
		seeded = unseen = true;
	}
}

/**
 * Read the Sharing settings again on every Readers visit but the first, as another tab may have changed a module.
 */
export function useFreshSharingData(): void {
	useEffect( () => {
		if ( unseen ) {
			unseen = false;
			return;
		}
		if ( seeded ) {
			dispatch( store ).invalidateResolutionForStore();
		}
	}, [] );
}

/**
 * Whether the Readers tab has what it shows first: the features, and the sharing buttons when Sharing is configured here.
 *
 * @param enabled - Whether the Readers tab is the one opening.
 * @return Whether it is ready; failures count as ready, as the tab shows them.
 */
export function useReadersReady( enabled: boolean ): boolean {
	const engagement = useEngagement( enabled );
	const servicesReady = useSelect(
		select => {
			if ( ! enabled || ! getSharingLikesScriptData() ) {
				return true;
			}
			const status = select( store ).getStatus();
			if ( ! status || ! configures( status.sharing.state ) ) {
				return true;
			}
			return !! select( store ).getServices() || select( store ).hasReadFailed( 'services' );
		},
		[ enabled ]
	);
	return ! enabled || ( ! engagement.isPending && servicesReady );
}
