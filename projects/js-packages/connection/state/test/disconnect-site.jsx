import { jest } from '@jest/globals';
import { createReduxStore, dispatch, register, select } from '@wordpress/data';

const disconnectSite = jest.fn();

jest.unstable_mockModule( '@automattic/jetpack-api', () => ( {
	__esModule: true,
	default: { disconnectSite },
} ) );

const { default: actions } = await import( '../actions' );
const { default: reducers } = await import( '../reducers' );
const { default: selectors } = await import( '../selectors' );

let storeCount = 0;

/**
 * Register a store for a connected site whose owner, who can connect it, is viewing it.
 *
 * @return {string} The store id.
 */
const connectedStore = () => {
	const storeId = `test/disconnect-site-thunk-${ ++storeCount }`;
	register(
		createReduxStore( storeId, {
			reducer: reducers,
			actions,
			selectors,
			initialState: {
				connectionStatus: { isRegistered: true, isUserConnected: true },
				userConnectionData: { currentUser: { permissions: { connect: true } } },
				authorizationUrl: 'https://wordpress.com/jetpack.authorize/1/',
				canTakeOwnerSlot: false,
			},
		} )
	);
	dispatch( storeId ).finishResolution( 'getAuthorizationUrl', [ 'https://example.org/' ] );

	return storeId;
};

describe( 'disconnectSite', () => {
	it( 'records the disconnect, and fetches a fresh authorization URL next time', async () => {
		disconnectSite.mockResolvedValue( { code: 'success' } );
		const id = connectedStore();

		await dispatch( id ).disconnectSite();

		expect( select( id ).getConnectionStatus().isRegistered ).toBe( false );
		expect( select( id ).getCanTakeOwnerSlot() ).toBe( true );
		expect(
			select( id ).hasFinishedResolution( 'getAuthorizationUrl', [ 'https://example.org/' ] )
		).toBe( false );
	} );

	it( "rejects with the API's error and leaves the store as it was", async () => {
		const error = new Error( 'Failed to disconnect the site as it appears already disconnected.' );
		disconnectSite.mockRejectedValue( error );
		const id = connectedStore();

		await expect( dispatch( id ).disconnectSite() ).rejects.toBe( error );

		expect( select( id ).getConnectionStatus().isRegistered ).toBe( true );
		expect( select( id ).getAuthorizationUrl() ).toBe(
			'https://wordpress.com/jetpack.authorize/1/'
		);
	} );
} );
