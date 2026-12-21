import { getMyJetpackWindowInitialState } from '../data/utils/get-my-jetpack-window-state';
import { leavePageFor, reloadPage } from './reload-page';

/**
 * Leave the page after a site disconnect: for the admin URL, or reload where there is none.
 */
export function leaveAfterSiteDisconnect() {
	const adminUrl = getMyJetpackWindowInitialState( 'adminUrl' );
	if ( adminUrl ) {
		leavePageFor( adminUrl );
	} else {
		reloadPage();
	}
}
