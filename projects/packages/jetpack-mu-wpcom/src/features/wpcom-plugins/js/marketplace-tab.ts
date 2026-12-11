import { wpcomTrackEvent } from '../../../common/tracks';
import { keepDetailsModals } from './details-modal.js';
import {
	trackDetailsModals,
	trackDiscoverTab,
	trackMarketplaceTab,
	trackUpsell,
} from './marketplace-tab-tracks.ts';

document.addEventListener( 'DOMContentLoaded', () => {
	trackUpsell( document, wpcomTrackEvent );

	// The upgrade banner loads this on every tab, and only these two are ours.
	if ( trackDiscoverTab( document, wpcomTrackEvent ) ) {
		keepDetailsModals( document );
		trackDetailsModals( document, wpcomTrackEvent, { tab: 'discover' } );
	} else if ( document.body.classList.contains( 'wpcom-marketplace-tab' ) ) {
		trackMarketplaceTab( document, wpcomTrackEvent );
		keepDetailsModals( document );
		trackDetailsModals( document, wpcomTrackEvent );
	}
} );
