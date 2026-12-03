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
	notice.querySelector( '.jetpack-notice-switch-connection-owner__warning' )?.remove();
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

	const { apiRoot = '', apiNonce = '' } = window.JetpackScriptData?.connection ?? {};
	// Users deleted in the same action would leave the site without an owner again.
	const excluded = JSON.parse( container.dataset.excludeCandidates || '[]' );
	initializeTracksIdentity( select( CONNECTION_STORE_ID ).getUserConnectionData()?.currentUser );

	createRoot( container ).render(
		<TransferConnectionOwnership
			apiRoot={ apiRoot }
			apiNonce={ apiNonce }
			onTransferred={ onTransferred }
			excludeCandidateIds={ excluded }
			trackingContext="users"
			trackingPlacement="page_notice"
		/>
	);
}

// Loaded in the footer, after the notice that holds the container.
render();
