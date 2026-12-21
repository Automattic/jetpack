import {
	CONNECTION_STORE_ID,
	TransferConnectionOwnership,
	initializeTracksIdentity,
} from '@automattic/jetpack-connection';
import { select } from '@wordpress/data';
import { createRoot } from '@wordpress/element';
import './delete-owner-notice.scss';

const notice = document.getElementById( 'jetpack-notice-switch-connection-owner' );
const container = document.getElementById( 'jetpack-delete-owner-notice-transfer' );
const currentUser = select( CONNECTION_STORE_ID ).getUserConnectionData()?.currentUser;

/**
 * Turn the warning into a confirmation once the owner has changed.
 */
function onTransferred() {
	notice.querySelector( '.jetpack-notice-switch-connection-owner__warning' )?.remove();
	notice.classList.replace( 'notice-warning', 'notice-success' );
	notice.dispatchEvent( new CustomEvent( 'jetpack-connection-owner-transferred' ) );
}

/**
 * Mount the transfer flow into the notice on the Users screen.
 *
 * @param {number[]} excluded - Users who can't take over, such as users leaving with the owner.
 */
function renderTransfer( excluded ) {
	createRoot( container ).render(
		<TransferConnectionOwnership
			apiRoot={ window.JetpackScriptData?.connection?.apiRoot ?? '' }
			apiNonce={ window.JetpackScriptData?.connection?.apiNonce ?? '' }
			onTransferred={ onTransferred }
			excludeCandidateIds={ excluded }
			trackingContext="users"
			trackingPlacement="page_notice"
		/>
	);
}

if ( notice && container ) {
	initializeTracksIdentity( currentUser );

	if ( notice.hidden ) {
		notice.addEventListener(
			'jetpack-connection-owner-demote',
			// Core skips the current user's own role change to a role that can't manage users.
			event => renderTransfer( event.detail.demoted.filter( id => id !== currentUser?.id ) ),
			{ once: true }
		);
	} else {
		// Users deleted in the same action would leave the site without an owner again.
		renderTransfer( JSON.parse( container.dataset.excludeCandidates || '[]' ) );
	}
}
