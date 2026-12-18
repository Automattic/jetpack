import {
	CONNECTION_STORE_ID,
	TransferConnectionOwnership,
	initializeTracksIdentity,
	trackConnectionEvent,
} from '@automattic/jetpack-connection';
import { select } from '@wordpress/data';
import { createRoot } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import './delete-owner-notice.scss';

const notice = document.getElementById( 'jetpack-notice-switch-connection-owner' );
const container = document.getElementById( 'jetpack-delete-owner-notice-transfer' );
const currentUser = select( CONNECTION_STORE_ID ).getUserConnectionData()?.currentUser;
let root = null;
let onTransferredExtra = null;

/**
 * Turn the warning into a confirmation once the owner has changed.
 */
function onTransferred() {
	notice.querySelector( '.jetpack-notice-switch-connection-owner__warning' )?.remove();
	notice.classList.replace( 'notice-warning', 'notice-success' );
	onTransferredExtra?.();
}

/**
 * Mount the transfer flow into the notice on the Users screen.
 *
 * @param {number[]} excluded - Users who can't take over, such as users leaving with the owner.
 */
function renderTransfer( excluded ) {
	if ( ! container ) {
		return;
	}

	root ??= createRoot( container );
	root.render(
		<TransferConnectionOwnership
			// Candidates are filtered when they load, so a new exclusion list needs a fresh flow.
			key={ excluded.join() }
			apiRoot={ window.JetpackScriptData?.connection?.apiRoot ?? '' }
			apiNonce={ window.JetpackScriptData?.connection?.apiNonce ?? '' }
			onTransferred={ onTransferred }
			excludeCandidateIds={ excluded }
			trackingContext="users"
			trackingPlacement="page_notice"
		/>
	);
}

/**
 * The users a role change submitted from the Users screens takes administrator away from, if the owner is one of them.
 *
 * @param {HTMLFormElement}  form       - The submitted form.
 * @param {HTMLElement|null} submitter  - The button that submitted it.
 * @param {number}           ownerId    - The connection owner's ID.
 * @param {string[]}         adminRoles - The roles that keep a user an administrator.
 * @return {number[]|null} The demoted users, or null when the owner keeps administrator.
 */
function getDemotedUsers( form, submitter, ownerId, adminRoles ) {
	if ( 'your-profile' === form.id ) {
		const roleSelect = form.querySelector( '#role' );
		const savedRole = Array.from( roleSelect?.options ?? [] ).find( o => o.defaultSelected )?.value;
		if (
			! roleSelect ||
			roleSelect.value === savedRole ||
			adminRoles.includes( roleSelect.value )
		) {
			return null;
		}
		return [ ownerId ];
	}

	if ( ! [ 'changeit', 'changeit2' ].includes( submitter?.id ) ) {
		return null;
	}
	const role = form.querySelector(
		'changeit2' === submitter.id ? '#new_role2' : '#new_role'
	)?.value;
	const selected = Array.from( form.querySelectorAll( 'input[name="users[]"]:checked' ), input =>
		Number( input.value )
	);
	if ( ! role || adminRoles.includes( role ) || ! selected.includes( ownerId ) ) {
		return null;
	}
	return selected;
}

/**
 * Show the notice the first time a role change would demote the owner. Submitting again goes ahead.
 */
function watchRoleChanges() {
	const ownerId = Number( notice.dataset.ownerId );
	const adminRoles = JSON.parse( notice.dataset.adminRoles || '[]' );

	const onSubmit = event => {
		const demoted = getDemotedUsers( event.target, event.submitter, ownerId, adminRoles );
		if ( ! demoted ) {
			return;
		}

		event.preventDefault();
		document.removeEventListener( 'submit', onSubmit, true );

		const button = event.submitter;
		const label = button?.value;
		if ( button ) {
			button.value = __( 'Change role anyway', 'jetpack-connection' );
		}
		onTransferredExtra = () => {
			if ( button ) {
				button.value = label;
			}
		};

		notice.hidden = false;
		notice.tabIndex = -1;
		notice.focus();
		notice.scrollIntoView( { block: 'start' } );
		// Core skips the current user's own role change to a role that can't manage users.
		renderTransfer( demoted.filter( id => id !== currentUser?.id ) );
		trackConnectionEvent( 'jetpack_demote_connection_owner_notice_view', 'users', {
			placement: 'page_notice',
		} );
	};

	document.addEventListener( 'submit', onSubmit, true );
}

if ( notice ) {
	initializeTracksIdentity( currentUser );

	if ( notice.hidden ) {
		watchRoleChanges();
	} else {
		// Users deleted in the same action would leave the site without an owner again.
		renderTransfer( JSON.parse( container?.dataset.excludeCandidates || '[]' ) );
	}
}
