import { speak } from '@wordpress/a11y';
import { __ } from '@wordpress/i18n';

const notice = document.getElementById( 'jetpack-notice-switch-connection-owner' );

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
	const proceed = document.getElementById( 'jetpack-notice-switch-connection-owner-proceed' );

	const onSubmit = event => {
		const form = event.target;
		const button = event.submitter;
		const demoted = getDemotedUsers( form, button, ownerId, adminRoles );
		if ( ! demoted ) {
			return;
		}

		event.preventDefault();
		document.removeEventListener( 'submit', onSubmit, true );

		const label = button?.value;
		if ( button ) {
			button.value = __( 'Change role anyway', 'jetpack-connection' );
		}
		// Keyboard users would otherwise tab back through the whole form to reach the button.
		proceed?.addEventListener( 'click', () => form.requestSubmit( button ) );
		notice.addEventListener( 'jetpack-connection-owner-transferred', () => {
			if ( button ) {
				button.value = label;
			}
			if ( proceed && label ) {
				proceed.textContent = label;
			}
		} );

		notice.hidden = false;
		const heading = notice.querySelector( 'h2' );
		heading.tabIndex = -1;
		heading.focus();
		speak(
			__(
				'Role change paused: this user is the Jetpack connection owner. Review the notice, or change the role anyway.',
				'jetpack-connection'
			),
			'assertive'
		);
		notice.dispatchEvent(
			new CustomEvent( 'jetpack-connection-owner-demote', { detail: { demoted } } )
		);

		// Pushed straight to the Tracks queue so this script doesn't need the analytics package.
		window._tkq = window._tkq || [];
		window._tkq.push( [
			'recordEvent',
			'jetpack_demote_connection_owner_notice_view',
			{ placement: 'page_notice', context: 'users', blog_id: window.jpTracksContext?.blog_id },
		] );
	};

	document.addEventListener( 'submit', onSubmit, true );
}

if ( notice?.hidden ) {
	watchRoleChanges();
}
