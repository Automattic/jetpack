import { createReduxStore, dispatch, register, select } from '@wordpress/data';
import actions from '../actions';
import reducers from '../reducers';
import selectors from '../selectors';

let storeCount = 0;

/**
 * Register a store seeded as `Initial_State` fills it for a connected site's owner.
 *
 * @param {object} overrides - Top-level slices to replace.
 * @return {string} The store id.
 */
const connectedStore = ( overrides = {} ) => {
	const storeId = `test/disconnect-site-${ ++storeCount }`;
	register(
		createReduxStore( storeId, {
			reducer: reducers,
			actions,
			selectors,
			initialState: {
				connectionStatus: {
					isActive: true,
					isRegistered: true,
					isUserConnected: true,
					hasConnectedOwner: true,
					registrationFailure: { code: 'old_failure' },
				},
				connectionOwner: { id: 1, displayName: 'Owner' },
				userConnectionData: {
					currentUser: {
						id: 1,
						username: 'owner',
						blogId: 123,
						isMaster: true,
						isConnected: true,
						wpcomUser: { ID: 99, avatar: 'https://example.com/a.png' },
						possibleAccountErrors: { email_mismatch: true },
						permissions: { connect: true },
					},
					connectionOwner: 'Owner',
					isRegistered: true,
				},
				authorizationUrl: 'https://wordpress.com/jetpack.authorize/1/',
				connectionErrors: { some_error: {} },
				hasProtectedOwner: true,
				canTakeOwnerSlot: false,
				...overrides,
			},
		} )
	);

	return storeId;
};

describe( 'disconnectSiteSuccess', () => {
	it( 'leaves the site unregistered, with no connected user or owner', () => {
		const id = connectedStore();

		dispatch( id ).disconnectSiteSuccess();

		expect( select( id ).getConnectionStatus() ).toEqual( {
			isActive: false,
			isRegistered: false,
			isUserConnected: false,
			hasConnectedOwner: false,
			registrationFailure: null,
		} );
		expect( select( id ).getConnectionOwner() ).toBeNull();
		expect( select( id ).getConnectionErrors() ).toEqual( {} );
		expect( select( id ).getAuthorizationUrl() ).toBe( false );
	} );

	it( "drops the viewer's WordPress.com identity but keeps the local user and blog ID", () => {
		const id = connectedStore();

		dispatch( id ).disconnectSiteSuccess();

		expect( select( id ).getUserConnectionData() ).toEqual( {
			currentUser: {
				id: 1,
				username: 'owner',
				blogId: 123,
				isMaster: false,
				isConnected: false,
				wpcomUser: { avatar: false },
				possibleAccountErrors: {},
				permissions: { connect: true },
			},
			connectionOwner: null,
			isRegistered: false,
		} );
	} );

	it.each( [
		[
			'a viewer who can connect',
			{ hasProtectedOwner: true, canTakeOwnerSlot: false },
			true,
			false,
			true,
		],
		[
			'a viewer who cannot',
			{ hasProtectedOwner: true, canTakeOwnerSlot: false },
			false,
			false,
			false,
		],
		[
			'a viewer the server withheld them from',
			{ hasProtectedOwner: null, canTakeOwnerSlot: null },
			true,
			null,
			null,
		],
	] )(
		'empties the owner slot for %s',
		( _, overrides, canConnect, expectedProtected, expectedSlot ) => {
			const id = connectedStore( overrides );

			dispatch( id ).disconnectSiteSuccess( { canConnect } );

			expect( select( id ).getHasProtectedOwner() ).toBe( expectedProtected );
			expect( select( id ).getCanTakeOwnerSlot() ).toBe( expectedSlot );
		}
	);
} );
