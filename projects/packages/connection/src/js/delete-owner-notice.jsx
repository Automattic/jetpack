import {
	CONNECTION_STORE_ID,
	TransferConnectionOwnership,
	initializeTracksIdentity,
} from '@automattic/jetpack-connection';
import { select } from '@wordpress/data';
import { createRoot } from '@wordpress/element';
import './delete-owner-notice.scss';

/**
 * Turn the warning into a confirmation once the owner has changed.
 */
function onTransferred() {
	const notice = document.getElementById( 'jetpack-notice-switch-connection-owner' );
	notice
		.querySelectorAll( '.jetpack-notice-switch-connection-owner__warning' )
		.forEach( warning => warning.remove() );
	notice.classList.replace( 'notice-warning', 'notice-success' );
}

/**
 * Mount the transfer flow into the delete-owner notice on the Users screen.
 */
function render() {
	const container = document.getElementById( 'jetpack-delete-owner-notice-transfer' );
	if ( ! container ) {
		return;
	}

	const { apiRoot, apiNonce } = window.JetpackScriptData?.connection ?? {};
	initializeTracksIdentity( select( CONNECTION_STORE_ID ).getUserConnectionData()?.currentUser );

	createRoot( container ).render(
		<TransferConnectionOwnership
			apiRoot={ apiRoot }
			apiNonce={ apiNonce }
			onTransferred={ onTransferred }
			trackingContext="users"
			trackingPlacement="page_notice"
		/>
	);
}

// Loaded in the footer, after the notice that holds the container.
render();
