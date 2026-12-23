import { wpcomTrackEvent } from '../../../common/tracks';

document.addEventListener( 'DOMContentLoaded', () => {
	const banner = document.getElementById( 'wpcom-gift-banner' );

	if ( ! banner || window.wpcomAiAssistantBanner?.shouldShowBanner === '1' ) {
		return;
	}

	const trackProps = window.wpcomGiftBanner?.trackProps ?? {};

	banner.hidden = false;
	wpcomTrackEvent( 'jetpack_wpcom_gift_banner_impression', trackProps );

	// Delegated, because core adds the dismiss button after this runs.
	banner.addEventListener( 'click', event => {
		if ( event.target.closest( '.button-secondary' ) ) {
			wpcomTrackEvent( 'jetpack_wpcom_gift_banner_cta_click', trackProps );
		} else if ( event.target.closest( '.notice-dismiss' ) ) {
			wpcomTrackEvent( 'jetpack_wpcom_gift_banner_dismiss', trackProps );

			const body = new FormData();
			body.append( 'action', 'dismiss_wpcom_gift_banner' );
			body.append( 'nonce', banner.dataset.nonce );
			fetch( window.ajaxurl, { method: 'POST', body } );
		}
	} );
} );
