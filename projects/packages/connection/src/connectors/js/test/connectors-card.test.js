import { act, configure, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import * as React from 'react';

jest.mock(
	'@wordpress/connectors',
	() => {
		const { createElement } = require( '@wordpress/element' );
		return {
			registerConnector: jest.fn(),
			ConnectorItem: ( { name, description, actionArea, children } ) =>
				createElement(
					'div',
					null,
					createElement( 'h2', null, name ),
					description,
					actionArea,
					children
				),
		};
	},
	{ virtual: true }
);

jest.mock( '@automattic/jetpack-connection', () => {
	const { createElement } = require( '@wordpress/element' );
	const stub = name => jest.fn( () => createElement( 'div', { 'data-testid': name } ) );
	return {
		...jest.requireActual( '@automattic/jetpack-connection' ),
		trackConnectionEvent: jest.fn(),
		trackIdentityCrisisEvent: jest.fn(),
		bumpConnectionStat: jest.fn(),
		initializeTracksIdentity: jest.fn(),
		useConnectionErrorNotice: jest.fn( () => ( { hasConnectionError: false } ) ),
		ConnectionErrorView: stub( 'connection-error-banner' ),
		DisconnectDialog: stub( 'disconnect-dialog' ),
		DisconnectUserDialog: stub( 'disconnect-user-dialog' ),
		TransferConnectionOwnership: stub( 'transfer-ownership' ),
		ProtectedOwnerConfirmation: stub( 'protected-owner-confirmation' ),
		ProtectedOwnerRelease: stub( 'protected-owner-release' ),
		IdentityCrisis: jest.fn( ( { hostActions } ) =>
			createElement( 'div', { 'data-testid': 'identity-crisis' }, hostActions )
		),
		onIdentityCrisisActionSuccess: jest.fn(),
	};
} );

// Notices also announce their text through wp.a11y's off-screen regions.
configure( { defaultIgnore: 'script, style, .a11y-speak-region' } );

const MODULE_ID = '@automattic/jetpack-connection-connectors';
const AUTH_URL = 'https://wordpress.com/jetpack/connect';

const owner = { id: 1, displayName: 'Olivia Owner' };
const ownerUser = {
	id: 1,
	isMaster: true,
	blogId: 123,
	wpcomUser: { ID: 11, login: 'olivia', display_name: 'Olivia Owner' },
};
const secondUser = {
	id: 2,
	isMaster: false,
	blogId: 123,
	wpcomUser: { ID: 22, login: 'sam', display_name: 'Sam Second' },
};
const connectedStatus = { isRegistered: true, hasConnectedOwner: true, isUserConnected: true };

const connectedAsOwner = {
	connectionStatus: connectedStatus,
	connectionOwner: owner,
	userConnectionData: { currentUser: ownerUser },
};
const connectedAsSecondAdmin = {
	...connectedAsOwner,
	userConnectionData: { currentUser: secondUser },
};
const unlinkedAdmin = {
	...connectedAsOwner,
	connectionStatus: { ...connectedStatus, isUserConnected: false },
	userConnectionData: { currentUser: { ...secondUser, wpcomUser: null } },
};
const neverConnected = {
	connectionStatus: {},
	userConnectionData: { currentUser: { id: 2 } },
};
const registeredWithoutOwner = {
	connectionStatus: { isRegistered: true },
	userConnectionData: { currentUser: { id: 2, blogId: 123 } },
};
const brokenOwner = {
	...connectedAsOwner,
	connectionStatus: { ...connectedStatus, hasConnectedOwner: false },
};

/**
 * Register and render the card.
 *
 * @param {object} options             - Test setup.
 * @param {object} options.state       - The jetpack-connection store's initial state.
 * @param {object} options.data        - The card's script module data.
 * @param {string} options.search      - The page's query string.
 * @param {object} options.errorNotice - What useConnectionErrorNotice() returns.
 * @return {object} A user-event instance, this load's mocked connection package and the card-state URL spies.
 */
function renderCard( { state = connectedAsOwner, data = {}, search = '', errorNotice } = {} ) {
	window.JP_CONNECTION_INITIAL_STATE = state;
	window.history.replaceState( null, '', '/wp-admin/options-connectors.php' + search );
	const dataEl = document.createElement( 'script' );
	dataEl.type = 'application/json';
	dataEl.id = `wp-script-module-data-${ MODULE_ID }`;
	dataEl.textContent = JSON.stringify( data );
	document.head.appendChild( dataEl );

	// The card reads its data on import, so load it fresh, sharing React with Testing Library.
	jest.resetModules();
	jest.doMock( 'react', () => React );
	jest.doMock( '../card-state.mjs', () => {
		const actual = jest.requireActual( '../card-state.mjs' );
		return {
			...actual,
			decorateAuthUrl: jest.fn( actual.decorateAuthUrl ),
			withoutClearConfirmation: jest.fn( actual.withoutClearConfirmation ),
			withSkipPricing: jest.fn( actual.withSkipPricing ),
		};
	} );
	const connection = require( '@automattic/jetpack-connection' );
	if ( errorNotice ) {
		connection.useConnectionErrorNotice.mockReturnValue( errorNotice );
	}
	const { registerConnector } = require( '@wordpress/connectors' );
	require( '../connectors-card.js' );
	const { render: Card, ...props } = registerConnector.mock.calls[ 0 ][ 1 ];

	render( React.createElement( Card, props ) );
	const {
		decorateAuthUrl,
		withoutClearConfirmation,
		withSkipPricing,
	} = require( '../card-state.mjs' );
	return {
		user: userEvent.setup(),
		connection,
		decorateAuthUrl,
		withoutClearConfirmation,
		withSkipPricing,
	};
}

/**
 * Mock the next fetch response.
 *
 * @param {object}  body   - The JSON body.
 * @param {boolean} ok     - Whether the response is a success.
 * @param {number}  status - The HTTP status.
 */
function respondWith( body, ok = true, status = ok ? 200 : 400 ) {
	window.fetch.mockResolvedValueOnce( {
		ok,
		status,
		json: () => Promise.resolve( body ),
	} );
}

/**
 * Wait for the page to redirect or reload, which jsdom can't do, so it reports it as an error.
 */
async function expectNavigation() {
	await waitFor( () =>
		expect( console ).toHaveErroredWith( 'Not implemented: navigation to another Document' )
	);
}

/**
 * The protected-owner shield keeps the components Tooltip until core serves `@wordpress/ui` as a script module.
 */
function expectTooltipDeprecation() {
	expect( console ).toHaveWarnedWith(
		'wp.components.Tooltip is deprecated since version 7.3 and will be removed in version 7.5. Please use Tooltip from @wordpress/ui instead.'
	);
}

beforeEach( () => {
	// eslint-disable-next-line jest/prefer-spy-on -- jsdom has no fetch to spy on.
	window.fetch = jest.fn();
} );

afterEach( () => {
	document.head.innerHTML = '';
	delete window.JP_CONNECTION_INITIAL_STATE;
	delete window.fetch;
} );

describe( 'Connectors card', () => {
	describe( 'status badge', () => {
		it.each( [
			[ 'Connected', connectedAsOwner, undefined ],
			[ 'Site registered', registeredWithoutOwner, undefined ],
			[ 'Needs attention', brokenOwner, undefined ],
			[ 'Needs attention', connectedAsOwner, { severity: 'warning' } ],
			[ 'Connection error', connectedAsOwner, { severity: 'error' } ],
			[
				'Safe Mode',
				{ ...connectedAsOwner, connectionStatus: { ...connectedStatus, isInSafeMode: true } },
				{ severity: 'error' },
			],
		] )( 'shows %s', ( label, state, errorNotice ) => {
			renderCard( { state, errorNotice } );

			expect( screen.getByText( label ) ).toBeInTheDocument();
		} );
	} );

	it( 'offers a first connection with the terms of service', () => {
		renderCard( { state: neverConnected } );

		expect( screen.getByRole( 'button', { name: 'Connect' } ) ).toBeEnabled();
		expect( screen.getByText( /you agree to our/ ) ).toBeInTheDocument();
	} );

	it( 'disables connecting in offline mode and explains why', () => {
		renderCard( { state: { ...neverConnected, isOfflineMode: true } } );

		expect( screen.getByRole( 'button', { name: 'Connect' } ) ).toBeDisabled();
		expect( screen.getByText( /Offline Mode/ ) ).toBeInTheDocument();
		expect( screen.queryByText( /you agree to our/ ) ).not.toBeInTheDocument();
	} );

	it( 'opens the details when linked to with ?connector=wordpress_com', () => {
		renderCard( { search: '?connector=wordpress_com' } );

		expect( screen.getByRole( 'button', { name: 'Close' } ) ).toHaveAttribute(
			'aria-expanded',
			'true'
		);
		expect( screen.getByText( 'Connected as owner' ) ).toBeInTheDocument();
	} );

	describe( 'details', () => {
		it.each( [
			[
				'owner',
				connectedAsOwner,
				{},
				[ 'Connected as owner', 'Transfer ownership', 'Disconnect site' ],
				[ 'Connection owner' ],
			],
			[
				'second admin',
				connectedAsSecondAdmin,
				{},
				[ 'Connected as', 'Connection owner', 'Olivia Owner', 'Disconnect account' ],
				[ 'Transfer ownership' ],
			],
			[
				'unlinked admin',
				unlinkedAdmin,
				{},
				[ 'Connect account', 'Connection owner' ],
				[ 'Disconnect account' ],
			],
			[
				'admin beside a broken owner',
				{ ...brokenOwner, userConnectionData: { currentUser: secondUser } },
				{},
				[ 'Connected as', 'Connection owner' ],
				[ 'Connect account' ],
			],
			[
				'owner of a managed platform site',
				connectedAsOwner,
				{ isWoaSite: true },
				[ 'Connected as owner' ],
				[ 'Transfer ownership', 'Disconnect account', 'Disconnect site' ],
			],
			[
				'second admin while a protected owner is pending',
				connectedAsSecondAdmin,
				{ protectedOwner: { status: 'CAN_ESTABLISH' } },
				[ 'Connection owner — unconfirmed', 'Confirm ownership' ],
				[ 'Connection owner' ],
			],
			[
				'confirmed protected owner',
				connectedAsOwner,
				{ protectedOwner: { status: 'RE_EVALUATE', viewerIsConfirmedOwner: true } },
				[ 'Connected as owner', 'Release ownership' ],
				[ 'Confirm ownership' ],
			],
			[
				'owner whose own token broke',
				{
					...brokenOwner,
					connectionStatus: { isRegistered: true, isUserConnected: false },
				},
				{},
				[ 'Reconnect account' ],
				[ 'Connect account' ],
			],
			[
				'unlinked admin asked to connect before confirming ownership',
				unlinkedAdmin,
				{ protectedOwner: { status: 'NEEDS_CONNECT_TO_ESTABLISH' } },
				[ 'Connect your account before you can confirm you are the site owner.' ],
				[ 'Connection owner' ],
			],
			[
				'confirmed owner who has to reconnect',
				connectedAsOwner,
				{ protectedOwner: { status: 'NEEDS_OWNER_RECONNECT', viewerIsConfirmedOwner: true } },
				[ 'Restore ownership', /^Reconnect your account to restore ownership/ ],
				[ 'Release ownership' ],
			],
			[
				'admin waiting on a different confirmed owner',
				connectedAsSecondAdmin,
				{ protectedOwner: { status: 'NEEDS_DIFFERENT_OWNER' } },
				[ 'Restore ownership', /^The confirmed site owner needs to connect/ ],
				[],
			],
		] )( 'for the %s', async ( _, state, data, shown, hidden ) => {
			const { user } = renderCard( { state, data } );

			await user.click( screen.getByRole( 'button', { name: 'Details' } ) );

			for ( const text of shown ) {
				expect( screen.getByText( text ) ).toBeInTheDocument();
			}
			for ( const text of hidden ) {
				expect( screen.queryByText( text ) ).not.toBeInTheDocument();
			}
			if ( data.protectedOwner ) {
				expectTooltipDeprecation();
			}
		} );

		/**
		 * Open the connection details for a site with the given SSO status.
		 *
		 * @param {boolean|null} ssoStatus - The ssoStatus script module data.
		 * @return {Promise<HTMLElement>} The details dialog.
		 */
		async function openDetails( ssoStatus ) {
			const { user } = renderCard( {
				data: {
					ssoStatus,
					siteDetails: { siteUrl: 'https://example.com', homeUrl: 'https://example.com' },
				},
				search: '?connector=wordpress_com',
			} );
			await user.click( screen.getByRole( 'button', { name: 'Connection details' } ) );
			return screen.getByRole( 'dialog' );
		}

		it.each( [
			[ true, 'Enabled' ],
			[ false, 'Not enabled' ],
		] )( 'shows the SSO status %s as %s in the connection details', async ( ssoStatus, value ) => {
			const dialog = within( await openDetails( ssoStatus ) );

			expect( dialog.getByText( 'WordPress.com login (SSO)' ) ).toBeInTheDocument();
			expect( dialog.getByText( value ) ).toBeInTheDocument();
		} );

		it( 'leaves out the SSO row when its status is unknown', async () => {
			const dialog = within( await openDetails( null ) );

			expect( dialog.getByText( 'Blog ID' ) ).toBeInTheDocument();
			expect( dialog.queryByText( 'WordPress.com login (SSO)' ) ).not.toBeInTheDocument();
		} );
	} );

	describe( 'connecting', () => {
		it.each( [
			[ 'registers a new site', neverConnected, 'Connect', 'jetpack/v4/connection/register' ],
			[
				'authorizes a registered site',
				unlinkedAdmin,
				'Connect account',
				'jetpack/v4/connection/authorize_url',
			],
		] )( '%s, then redirects', async ( _, state, button, endpoint ) => {
			const { user, decorateAuthUrl } = renderCard( {
				state,
				data: { apiRoot: '/wp-json/' },
				search: '?connector=wordpress_com',
			} );
			respondWith( { authorizeUrl: AUTH_URL } );

			await user.click( screen.getByRole( 'button', { name: button } ) );

			expect( window.fetch ).toHaveBeenCalledWith(
				expect.stringContaining( '/wp-json/' + endpoint ),
				expect.any( Object )
			);
			await expectNavigation();
			expect( decorateAuthUrl ).toHaveBeenCalledWith( AUTH_URL );
		} );

		it.each( [
			[ 'offers the owner slot', true, /you can become the new connection owner/ ],
			[ 'does not offer an owner slot it cannot take', false, /You can still connect/ ],
		] )( '%s to an admin connecting past a broken owner', ( _, transferable, copy ) => {
			renderCard( {
				state: {
					...unlinkedAdmin,
					connectionStatus: { isRegistered: true, hasConnectedOwner: false },
					canTakeOwnerSlot: transferable,
				},
				search: '?connector=wordpress_com',
			} );

			expect( screen.getByText( copy ) ).toBeInTheDocument();
		} );

		it( 'shows why registration failed, records its code and lets the admin retry', async () => {
			const { user, connection } = renderCard( { state: neverConnected } );
			respondWith( { code: 'unknown_code', message: 'The site said no.' }, false );

			await user.click( screen.getByRole( 'button', { name: 'Connect' } ) );

			await expect( screen.findByText( 'The site said no.' ) ).resolves.toBeInTheDocument();
			expect(
				connection.trackConnectionEvent.mock.calls.filter(
					( [ event ] ) => event === 'jetpack_connection_registration_error'
				)
			).toEqual( [
				[
					'jetpack_connection_registration_error',
					'connectors',
					{ error_code: 'unknown_code', viewer_connection_type: 'site_only' },
				],
			] );
			expect( screen.getByRole( 'button', { name: 'Connect' } ) ).toBeEnabled();
		} );

		it( 'reads the connect permission error by its HTTP status', async () => {
			const { user } = renderCard( { state: neverConnected } );
			const body = {
				code: 'invalid_user_permission_jetpack_connect',
				message: '',
				data: { status: 401 },
			};
			respondWith( body, false, 401 );

			await user.click( screen.getByRole( 'button', { name: 'Connect' } ) );

			await expect(
				screen.findByText( 'Your session expired. Reload the page and try again.' )
			).resolves.toBeInTheDocument();
		} );

		it.each( [
			[ 'Connect', neverConnected ],
			[ 'Connect account', unlinkedAdmin ],
		] )( 'tracks a missing authorization URL when clicking %s', async ( button, state ) => {
			const { user, connection } = renderCard( { state, search: '?connector=wordpress_com' } );
			respondWith( {} );

			await user.click( screen.getByRole( 'button', { name: button } ) );

			await expect(
				screen.findByText( 'No authorization URL received' )
			).resolves.toBeInTheDocument();
			expect( connection.trackConnectionEvent ).toHaveBeenCalledWith(
				'jetpack_connection_registration_error',
				'connectors',
				{ error_code: 'missing_authorize_url', viewer_connection_type: 'site_only' }
			);
			expect( screen.getByRole( 'button', { name: button } ) ).toBeEnabled();
		} );

		it( 'shows the auth error the server passed back after an aborted authorization', () => {
			renderCard( {
				state: neverConnected,
				data: { authError: 'Authorization was cancelled.' },
			} );

			expect( screen.getByText( 'Authorization was cancelled.' ) ).toBeInTheDocument();
		} );

		it.each( [
			[ 'FetchNetworkError', () => Promise.reject( new TypeError( 'Failed to fetch' ) ) ],
			[
				'JsonParseError',
				() =>
					Promise.resolve( {
						ok: false,
						json: () => Promise.reject( new SyntaxError( 'Invalid JSON' ) ),
					} ),
			],
		] )( 'shows the fallback message and tracks %s', async ( errorCode, response ) => {
			const { user, connection } = renderCard( { state: neverConnected } );
			window.fetch.mockImplementationOnce( response );

			await user.click( screen.getByRole( 'button', { name: 'Connect' } ) );

			await expect( screen.findByText( 'Site registration failed.' ) ).resolves.toBeInTheDocument();
			expect( connection.trackConnectionEvent ).toHaveBeenCalledWith(
				'jetpack_connection_registration_error',
				'connectors',
				{ error_code: errorCode, viewer_connection_type: 'site_only' }
			);
		} );

		it( 'resets the button when the page comes back from the back/forward cache', async () => {
			const { user } = renderCard( { state: neverConnected } );
			window.fetch.mockReturnValueOnce( new Promise( () => {} ) );

			await user.click( screen.getByRole( 'button', { name: 'Connect' } ) );
			expect( screen.getByRole( 'button', { name: 'Connecting…' } ) ).toBeDisabled();

			const pageshow = new Event( 'pageshow' );
			Object.defineProperty( pageshow, 'persisted', { value: true } );
			act( () => window.dispatchEvent( pageshow ) );

			expect( screen.getByRole( 'button', { name: 'Connect' } ) ).toBeEnabled();
		} );
	} );

	describe( 'account dialogs', () => {
		it.each( [
			[ 'Connect account', { hasConnectionError: false } ],
			[ 'Close', { hasConnectionError: true } ],
		] )(
			'closes the disconnect-account dialog without reloading when a second admin unlinks, with focus on %s',
			async ( focused, errorNotice ) => {
				const { user, connection } = renderCard( {
					state: connectedAsSecondAdmin,
					search: '?connector=wordpress_com',
					errorNotice,
				} );

				await user.click( screen.getByRole( 'button', { name: 'Disconnect account' } ) );
				const { dispatch } = require( '@wordpress/data' );
				act( () => {
					dispatch( connection.CONNECTION_STORE_ID ).disconnectUserSuccess();
				} );
				act( () => connection.DisconnectUserDialog.mock.lastCall[ 0 ].onUnlinked() );

				expect( screen.queryByTestId( 'disconnect-user-dialog' ) ).not.toBeInTheDocument();
				expect( screen.getByRole( 'button', { name: focused } ) ).toHaveFocus();
				expect( console ).not.toHaveErrored();
			}
		);

		it( 'updates in place once the disconnect-site dialog is left, with focus on Connect', async () => {
			const { user, connection } = renderCard( {
				data: { apiRoot: '/wp-json/', authError: 'Authorization was cancelled.' },
				search: '?connector=wordpress_com',
			} );
			await user.click( screen.getByRole( 'button', { name: 'Disconnect site' } ) );

			const { dispatch } = require( '@wordpress/data' );
			act( () => {
				dispatch( connection.CONNECTION_STORE_ID ).disconnectSiteSuccess();
			} );

			expect( screen.getByTestId( 'disconnect-dialog' ) ).toBeInTheDocument();
			const props = connection.DisconnectDialog.mock.lastCall[ 0 ];
			act( () => {
				props.onDisconnected();
				props.onClose();
			} );

			expect( screen.queryByTestId( 'disconnect-dialog' ) ).not.toBeInTheDocument();
			expect( screen.queryByText( 'Authorization was cancelled.' ) ).not.toBeInTheDocument();
			expect( screen.getByRole( 'button', { name: 'Connect' } ) ).toHaveFocus();

			respondWith( { authorizeUrl: AUTH_URL } );
			await user.click( screen.getByRole( 'button', { name: 'Connect' } ) );
			expect( window.fetch ).toHaveBeenCalledWith(
				expect.stringContaining( '/wp-json/jetpack/v4/connection/register' ),
				expect.any( Object )
			);
			await expectNavigation();
		} );

		// eslint-disable-next-line jest/expect-expect -- expectNavigation() asserts.
		it( 'reloads when an older shared dialog did not record the disconnect', async () => {
			const { user, connection } = renderCard( { search: '?connector=wordpress_com' } );
			await user.click( screen.getByRole( 'button', { name: 'Disconnect site' } ) );

			act( () => connection.DisconnectDialog.mock.lastCall[ 0 ].onDisconnected() );
			await expectNavigation();
		} );

		it( 'reloads after a transfer only once the dialog closes', async () => {
			const { user, connection } = renderCard( {
				search: '?connector=wordpress_com',
			} );

			await user.click( screen.getByRole( 'button', { name: 'Transfer ownership' } ) );
			const props = () => connection.TransferConnectionOwnership.mock.lastCall[ 0 ];
			act( () => props().onTransferred() );
			expect( console ).not.toHaveErrored();

			await user.click( screen.getByRole( 'button', { name: 'Close' } ) );
			await expectNavigation();
		} );

		it.each( [
			[
				'confirm',
				connectedAsSecondAdmin,
				{ status: 'CAN_ESTABLISH' },
				'Confirm you are the site owner.',
				'ProtectedOwnerConfirmation',
				'protected-owner-confirmation',
				'onConfirmed',
			],
			[
				'release',
				connectedAsOwner,
				{ status: 'RE_EVALUATE', viewerIsConfirmedOwner: true },
				'Release ownership',
				'ProtectedOwnerRelease',
				'protected-owner-release',
				'onReleased',
			],
		] )(
			'opens the %s ownership dialog, then reloads once it succeeds',
			async ( _, state, protectedOwner, button, dialog, testId, onSuccess ) => {
				const { user, connection } = renderCard( {
					state,
					data: { apiRoot: '/wp-json/', apiNonce: 'nonce', protectedOwner },
					search: '?connector=wordpress_com',
				} );
				const props = () => connection[ dialog ].mock.lastCall[ 0 ];

				await user.click( screen.getByRole( 'button', { name: button } ) );
				expect( props() ).toEqual(
					expect.objectContaining( {
						isOpen: true,
						apiRoot: '/wp-json/',
						apiNonce: 'nonce',
						subject: 'site',
						trackingContext: 'connectors',
					} )
				);

				act( () => props().onClose() );
				expect( screen.queryByTestId( testId ) ).not.toBeInTheDocument();
				expect( console ).not.toHaveErrored();

				await user.click( screen.getByRole( 'button', { name: button } ) );
				act( () => props()[ onSuccess ]() );
				await expectNavigation();
				expectTooltipDeprecation();
			}
		);
	} );

	describe( 'Safe Mode', () => {
		const safeMode = {
			...connectedAsOwner,
			connectionStatus: { ...connectedStatus, isInSafeMode: true },
		};

		it( 'offers only a fresh connection on a development site', async () => {
			const { user } = renderCard( {
				state: safeMode,
				data: { idc: { isDevelopmentSite: true } },
			} );

			await user.click( screen.getByRole( 'button', { name: 'Resolve' } ) );

			expect( screen.getByRole( 'button', { name: 'Connect separately' } ) ).toBeInTheDocument();
			expect( screen.queryByRole( 'button', { name: 'Update address' } ) ).not.toBeInTheDocument();
		} );

		it( 'confirms a migrated address, or shows why it failed', async () => {
			const { user } = renderCard( { state: safeMode } );
			await user.click( screen.getByRole( 'button', { name: 'Resolve' } ) );

			respondWith( { message: 'Migration failed.' }, false );
			await user.click( screen.getByRole( 'button', { name: 'Update address' } ) );
			await expect( screen.findByText( 'Migration failed.' ) ).resolves.toBeInTheDocument();

			respondWith( {} );
			await user.click( screen.getByRole( 'button', { name: 'Update address' } ) );
			await expect( screen.findByText( 'Address updated' ) ).resolves.toBeInTheDocument();
		} );

		it.each( [
			[ 'a bare URL', AUTH_URL ],
			[ 'an authorizeUrl', { authorizeUrl: AUTH_URL } ],
			[ 'a url', { url: AUTH_URL } ],
		] )( 'starts a fresh connection from %s', async ( _, response ) => {
			const { user, decorateAuthUrl } = renderCard( {
				state: safeMode,
				data: { apiRoot: '/wp-json/', redirectUri: 'options-connectors.php' },
			} );
			await user.click( screen.getByRole( 'button', { name: 'Resolve' } ) );
			respondWith( response );

			await user.click( screen.getByRole( 'button', { name: 'Connect separately' } ) );

			expect( window.fetch ).toHaveBeenCalledWith(
				'/wp-json/jetpack/v4/identity-crisis/start-fresh',
				expect.objectContaining( {
					method: 'POST',
					body: JSON.stringify( { redirect_uri: 'options-connectors.php' } ),
				} )
			);
			await expectNavigation();
			expect( decorateAuthUrl ).toHaveBeenCalledWith( AUTH_URL );
		} );

		it( 'shows an error when a fresh connection returns no URL', async () => {
			const { user } = renderCard( { state: safeMode } );
			await user.click( screen.getByRole( 'button', { name: 'Resolve' } ) );
			respondWith( {} );

			await user.click( screen.getByRole( 'button', { name: 'Connect separately' } ) );

			await expect(
				screen.findByText( 'No connection URL received.' )
			).resolves.toBeInTheDocument();
			expect( screen.getByRole( 'button', { name: 'Connect separately' } ) ).toBeEnabled();
		} );

		it.each( [
			[ 'confirms Safe Mode', {}, true ],
			[
				'finds Safe Mode already ended',
				{ code: 'confirm_safe_mode_not_in_safe_mode', message: 'Reload the page.' },
				false,
			],
		] )(
			"%s, then reloads through the screen's default, which drops the admin bar link",
			async ( _, body, ok ) => {
				const { user, connection } = renderCard( {
					state: safeMode,
					data: { apiRoot: '/wp-json/' },
				} );
				await user.click( screen.getByRole( 'button', { name: 'Resolve' } ) );
				respondWith( body, ok );

				await user.click( screen.getByRole( 'button', { name: 'Not sure? Stay in Safe Mode' } ) );

				expect( window.fetch ).toHaveBeenCalledWith(
					'/wp-json/jetpack/v4/identity-crisis/confirm-safe-mode',
					expect.objectContaining( { method: 'POST' } )
				);
				await waitFor( () =>
					expect( connection.onIdentityCrisisActionSuccess ).toHaveBeenCalledWith( {
						action: 'confirm-safe-mode',
					} )
				);
			}
		);

		it( 'shows any other refusal to stay in Safe Mode', async () => {
			const { user, connection } = renderCard( {
				state: safeMode,
				data: { apiRoot: '/wp-json/' },
			} );
			await user.click( screen.getByRole( 'button', { name: 'Resolve' } ) );
			respondWith( { code: 'rest_forbidden', message: 'Sorry, you are not allowed.' }, false );

			await user.click( screen.getByRole( 'button', { name: 'Not sure? Stay in Safe Mode' } ) );

			await expect(
				screen.findByText( 'Sorry, you are not allowed.' )
			).resolves.toBeInTheDocument();
			expect( connection.onIdentityCrisisActionSuccess ).not.toHaveBeenCalled();
		} );

		it( 'reloads without the admin bar link when the shared bundle has no default', async () => {
			const { user, connection, withoutClearConfirmation } = renderCard( {
				state: safeMode,
				data: { apiRoot: '/wp-json/' },
				search: '?jetpack_idc_clear_confirmation=1&_wpnonce=abc',
			} );
			delete connection.onIdentityCrisisActionSuccess;
			await user.click( screen.getByRole( 'button', { name: 'Resolve' } ) );
			respondWith( {} );

			await user.click( screen.getByRole( 'button', { name: 'Not sure? Stay in Safe Mode' } ) );

			await expectNavigation();
			expect( withoutClearConfirmation ).toHaveReturnedWith(
				`${ window.location.origin }/wp-admin/options-connectors.php`
			);
		} );

		it( 'asks before disconnecting the site', async () => {
			const { user } = renderCard( { state: { ...safeMode, apiRoot: '/wp-json/' } } );
			await user.click( screen.getByRole( 'button', { name: 'Resolve' } ) );

			await user.click( screen.getByRole( 'button', { name: 'Disconnect site' } ) );
			expect( screen.getByRole( 'alertdialog' ) ).toBeInTheDocument();
			await user.click( screen.getByRole( 'button', { name: 'Cancel' } ) );
			expect( window.fetch ).not.toHaveBeenCalled();

			await user.click( screen.getByRole( 'button', { name: 'Disconnect site' } ) );
			respondWith( null );
			await user.click( screen.getByRole( 'button', { name: 'Disconnect' } ) );

			expect( window.fetch ).toHaveBeenCalledWith(
				'/wp-json/jetpack/v4/connection',
				expect.objectContaining( { body: JSON.stringify( { isActive: false } ) } )
			);
			await expectNavigation();
		} );

		it( "shows the server's message when the disconnect fails", async () => {
			const { user } = renderCard( { state: { ...safeMode, apiRoot: '/wp-json/' } } );
			await user.click( screen.getByRole( 'button', { name: 'Resolve' } ) );
			await user.click( screen.getByRole( 'button', { name: 'Disconnect site' } ) );
			respondWith( { message: 'The site is already disconnected.' }, false );

			await user.click( screen.getByRole( 'button', { name: 'Disconnect' } ) );

			await expect(
				screen.findByText( 'The site is already disconnected.' )
			).resolves.toBeInTheDocument();
			expect( screen.getByRole( 'button', { name: 'Disconnect site' } ) ).toBeEnabled();
		} );

		it.each( [
			[ 'bumps', { bumpStats: true }, false, true ],
			[ 'does not bump without consent', { bumpStats: false }, false, false ],
			[ 'does not bump in offline mode', { bumpStats: true }, true, false ],
		] )( '%s the jetpack-idc stat', async ( _, idc, isOfflineMode, bumped ) => {
			const { user, connection } = renderCard( {
				state: { ...safeMode, isOfflineMode },
				data: { idc },
			} );
			await user.click( screen.getByRole( 'button', { name: 'Resolve' } ) );
			respondWith( {} );

			await user.click( screen.getByRole( 'button', { name: 'Update address' } ) );
			await expect( screen.findByText( 'Address updated' ) ).resolves.toBeInTheDocument();

			expect( connection.bumpConnectionStat.mock.calls ).toEqual(
				bumped ? [ [ 'jetpack-idc', 'migrate' ] ] : []
			);
		} );
	} );

	describe( 'new Safe Mode screen', () => {
		const newScreen = {
			...connectedAsOwner,
			connectionStatus: { ...connectedStatus, isInSafeMode: true },
			identityCrisis: { useNewScreen: true, isSafeModeConfirmed: false, canResolve: true },
		};

		/**
		 * Open the card's Safe Mode screen.
		 *
		 * @param {object} data   - The card's script module data.
		 * @param {string} search - The page's query string.
		 * @return {Promise<object>} The user-event instance, the props the screen got and the card-state URL spies.
		 */
		async function openScreen( data = {}, search = '' ) {
			const { user, connection, ...spies } = renderCard( {
				state: newScreen,
				data,
				search,
			} );
			await user.click( screen.getByRole( 'button', { name: 'Resolve' } ) );
			return {
				user,
				connection,
				props: connection.IdentityCrisis.mock.calls.at( -1 )[ 0 ],
				...spies,
			};
		}

		it.each( [
			[ 'offers', {}, true ],
			[ 'does not offer on WoA', { isWoaSite: true }, false ],
		] )( 'replaces the Safe Mode panel, and %s Disconnect', async ( _, data, hasDisconnect ) => {
			const { props } = await openScreen( { redirectUri: 'options-connectors.php', ...data } );

			expect( props ).toMatchObject( {
				context: 'connectors',
				showHeader: false,
				redirectUri: 'options-connectors.php',
				from: 'connection_safe_mode_connectors',
			} );
			expect( screen.queryByRole( 'button', { name: 'Update address' } ) ).not.toBeInTheDocument();
			expect( Boolean( screen.queryByRole( 'button', { name: 'Disconnect site' } ) ) ).toBe(
				hasDisconnect
			);
		} );

		it( 'after a fresh connection, goes to the connect URL with only skip_pricing added', async () => {
			const { props, connection, decorateAuthUrl, withSkipPricing } = await openScreen();

			act( () => props.onActionSuccess( { action: 'start-fresh', connectUrl: AUTH_URL } ) );

			await expectNavigation();
			// The endpoint already put `from` in the URL.
			expect( decorateAuthUrl ).not.toHaveBeenCalled();
			expect( withSkipPricing ).toHaveBeenCalledWith( AUTH_URL );
			expect( connection.onIdentityCrisisActionSuccess ).not.toHaveBeenCalled();
		} );

		it.each( [ 'confirm-safe-mode', 'migrate' ] )(
			"hands %s to the screen's default, and keeps its default done button",
			async action => {
				const { props, connection } = await openScreen();

				props.onActionSuccess( { action } );

				expect( connection.onIdentityCrisisActionSuccess ).toHaveBeenCalledWith( { action } );
				expect( props.onMigratedDone ).toBeUndefined();
			}
		);

		it( 'reloads on Close after a migrate', async () => {
			const { user, props } = await openScreen();

			act( () => props.onActionSuccess( { action: 'migrate' } ) );
			await user.click( screen.getByRole( 'button', { name: 'Close' } ) );

			await expectNavigation();
			expect( screen.getByTestId( 'identity-crisis' ) ).toBeInTheDocument();
		} );

		it( 'reloads on Close without the link that opened the card', async () => {
			const { user, connection } = renderCard( {
				state: newScreen,
				search: '?page=other&connector=wordpress_com',
			} );
			const props = connection.IdentityCrisis.mock.calls.at( -1 )[ 0 ];

			act( () => props.onActionSuccess( { action: 'migrate' } ) );
			await user.click( screen.getByRole( 'button', { name: 'Close' } ) );

			await expectNavigation();
			expect( window.location.search ).toBe( '?page=other' );
		} );

		it( 'reloads on Resolve when a migrate succeeds after Close', async () => {
			const { user, props } = await openScreen();

			await user.click( screen.getByRole( 'button', { name: 'Close' } ) );
			act( () => props.onActionSuccess( { action: 'migrate' } ) );
			await user.click( screen.getByRole( 'button', { name: 'Resolve' } ) );

			await expectNavigation();
			expect( screen.getByTestId( 'identity-crisis' ) ).not.toBeVisible();
		} );

		it( 'keeps the same screen, hidden, while closed', async () => {
			const { user } = await openScreen();
			const identityCrisis = screen.getByTestId( 'identity-crisis' );

			await user.click( screen.getByRole( 'button', { name: 'Close' } ) );
			expect( identityCrisis ).not.toBeVisible();

			await user.click( screen.getByRole( 'button', { name: 'Resolve' } ) );
			expect( identityCrisis ).toBeVisible();
		} );

		it( 'only closes on Close after another action', async () => {
			const { user, props } = await openScreen();

			act( () => props.onActionSuccess( { action: 'confirm-safe-mode' } ) );
			await user.click( screen.getByRole( 'button', { name: 'Close' } ) );

			// A reload would also fail here, through the console error jsdom reports for it.
			expect( screen.getByRole( 'button', { name: 'Resolve' } ) ).toBeInTheDocument();
		} );

		it( "opens the card's own disconnect dialog, records a Safe Mode disconnect once it succeeds, then reloads", async () => {
			const { user, connection } = await openScreen();
			const {
				CONNECTION_EVENTS,
				DisconnectDialog,
				trackConnectionEvent,
				trackIdentityCrisisEvent,
			} = connection;

			await user.click( screen.getByRole( 'button', { name: 'Disconnect site' } ) );

			expect( screen.getByTestId( 'disconnect-dialog' ) ).toBeInTheDocument();
			expect( trackConnectionEvent ).toHaveBeenLastCalledWith(
				CONNECTION_EVENTS.cardActionClick,
				'connectors',
				{ action: 'safe_mode_disconnect_site', viewer_connection_type: 'owner' }
			);
			expect( trackIdentityCrisisEvent ).not.toHaveBeenCalled();

			const { dispatch } = require( '@wordpress/data' );
			act( () => {
				dispatch( connection.CONNECTION_STORE_ID ).disconnectSiteSuccess();
				DisconnectDialog.mock.calls.at( -1 )[ 0 ].onDisconnected();
			} );

			expect( trackIdentityCrisisEvent ).toHaveBeenCalledWith(
				CONNECTION_EVENTS.idcDisconnectSite,
				'connectors',
				{ use_beacon: true }
			);
			await expectNavigation();
		} );
	} );

	describe( 'tracking', () => {
		it( "records the view once and each action with the viewer's connection type", async () => {
			const { user, connection } = renderCard( { state: connectedAsSecondAdmin } );

			await user.click( screen.getByRole( 'button', { name: 'Details' } ) );
			await user.click( screen.getByRole( 'button', { name: 'Close' } ) );

			const { CONNECTION_EVENTS, trackConnectionEvent } = connection;
			expect( trackConnectionEvent.mock.calls ).toEqual( [
				[ CONNECTION_EVENTS.cardView, 'connectors', { viewer_connection_type: 'user' } ],
				[
					CONNECTION_EVENTS.cardActionClick,
					'connectors',
					{ action: 'details_open', viewer_connection_type: 'user' },
				],
			] );
		} );

		it( 'records nothing in offline mode', async () => {
			const { user, connection } = renderCard( {
				state: { ...connectedAsOwner, isOfflineMode: true },
			} );

			await user.click( screen.getByRole( 'button', { name: 'Details' } ) );

			expect( connection.trackConnectionEvent ).not.toHaveBeenCalled();
		} );
	} );
} );
