import jetpackAnalytics from '@automattic/jetpack-analytics';
import { jest } from '@jest/globals';
import actions, {
	SET_USER_IS_CONNECTING,
	CONNECT_USER,
	CLEAR_USER_CONNECTION_ERROR,
	SET_USER_CONNECTION_ERROR,
	CLEAR_REGISTRATION_ERROR,
	SET_SITE_IS_REGISTERING,
	REGISTER_SITE,
	SET_AUTHORIZATION_URL,
	SET_CONNECTION_STATUS,
	SET_REGISTRATION_ERROR,
} from '../actions';

describe( 'actions', () => {
	let recordEvent;
	beforeEach( () => {
		recordEvent = jest
			.spyOn( jetpackAnalytics.tracks, 'recordEvent' )
			.mockImplementation( () => {} );
	} );
	afterEach( () => jest.restoreAllMocks() );

	describe( 'connectUser', () => {
		it( 'set user is connecting then connect', () => {
			const redirectFunc = () => {};
			const from = 'FROM';
			const action = actions.connectUser( { from, redirectFunc } );
			expect( action.next().value ).toEqual( { type: CLEAR_USER_CONNECTION_ERROR } );
			expect( action.next().value ).toEqual( {
				isConnecting: true,
				type: SET_USER_IS_CONNECTING,
			} );
			expect( action.next().value ).toEqual( {
				type: CONNECT_USER,
				from,
				redirectFunc,
				redirectUri: undefined,
			} );
			expect( action.next() ).toEqual( { done: true, value: undefined } );
		} );

		it( 'connect user with redirectUri', () => {
			const redirectFunc = () => {};
			const from = 'FROM';
			const redirectUri = 'REDIRECT';
			const action = actions.connectUser( { from, redirectFunc, redirectUri } );
			expect( action.next().value ).toEqual( { type: CLEAR_USER_CONNECTION_ERROR } );
			expect( action.next().value ).toEqual( {
				isConnecting: true,
				type: SET_USER_IS_CONNECTING,
			} );
			expect( action.next().value ).toEqual( {
				type: CONNECT_USER,
				from,
				redirectFunc,
				redirectUri,
			} );
		} );

		it.each( [
			[ undefined, undefined, undefined, { context: null } ],
			[
				'my-jetpack',
				'page_modal',
				'onboarding',
				{ context: 'my-jetpack', placement: 'page_modal', screen: 'onboarding' },
			],
			[ 'my-jetpack', undefined, 'onboarding', { context: 'my-jetpack', screen: 'onboarding' } ],
		] )(
			'records the failure and resets retry state (context: %s, placement: %s, screen: %s)',
			async ( trackingContext, trackingPlacement, trackingScreen, trackingProps ) => {
				const error = new Error( 'failed' );
				const action = actions.connectUser( {
					from: 'FROM',
					trackingContext,
					trackingPlacement,
					trackingScreen,
				} );
				action.next();
				action.next();
				action.next();

				expect( action.throw( error ).value ).toEqual( {
					type: SET_USER_CONNECTION_ERROR,
					userConnectionError: error,
				} );
				expect( action.next().value ).toEqual( {
					type: SET_USER_IS_CONNECTING,
					isConnecting: false,
				} );
				await expect( action.next().value ).rejects.toBe( error );
				expect( recordEvent.mock.calls ).toStrictEqual( [
					[ 'jetpack_connection_registration_error', { ...trackingProps, error_code: 'Error' } ],
				] );
			}
		);
	} );

	describe( 'registerSite', () => {
		it( 'follows all flow to sucessful register site', () => {
			const response = { authorizeUrl: 'AUTHORIZE_URL' };
			const registrationNonce = 'REGISTRATION_NONCE';
			const redirectUri = 'REDIRECT_URI';
			const from = 'FROM';
			const action = actions.registerSite( { registrationNonce, redirectUri, from } );

			expect( action.next().value ).toEqual( { type: CLEAR_REGISTRATION_ERROR } );
			expect( action.next().value ).toEqual( { type: CLEAR_USER_CONNECTION_ERROR } );
			expect( action.next().value ).toEqual( {
				type: SET_SITE_IS_REGISTERING,
				isRegistering: true,
			} );
			expect( action.next().value ).toEqual( {
				type: REGISTER_SITE,
				registrationNonce,
				redirectUri,
				from,
			} );

			expect( action.next( response ).value ).toEqual( {
				type: SET_CONNECTION_STATUS,
				connectionStatus: {
					isRegistered: true,
				},
			} );

			expect( action.next().value ).toEqual( {
				type: SET_AUTHORIZATION_URL,
				authorizationUrl: response.authorizeUrl,
			} );
			expect( action.next().value ).toEqual( {
				type: SET_SITE_IS_REGISTERING,
				isRegistering: false,
			} );
		} );

		it( 'follows all flow to unsucessful register site', async () => {
			const error = { message: 'Private server details' };
			const trackingCallback = jest.fn();
			const registrationNonce = 'REGISTRATION_NONCE';
			const redirectUri = 'REDIRECT_URI';
			const from = 'FROM';
			const action = actions.registerSite( {
				registrationNonce,
				redirectUri,
				from,
				trackingContext: 'my-jetpack',
				trackingPlacement: 'page_modal',
				trackingScreen: 'onboarding',
				trackingCallback,
			} );

			expect( action.next().value ).toEqual( { type: CLEAR_REGISTRATION_ERROR } );
			expect( action.next().value ).toEqual( { type: CLEAR_USER_CONNECTION_ERROR } );
			expect( action.next().value ).toEqual( {
				type: SET_SITE_IS_REGISTERING,
				isRegistering: true,
			} );
			expect( action.next().value ).toEqual( {
				type: REGISTER_SITE,
				registrationNonce,
				redirectUri,
				from,
			} );

			expect( action.throw( error ).value ).toEqual( {
				type: SET_REGISTRATION_ERROR,
				registrationError: error,
			} );

			expect( action.next().value ).toEqual( {
				type: SET_SITE_IS_REGISTERING,
				isRegistering: false,
			} );
			await expect( action.next().value ).rejects.toBe( error );
			expect( trackingCallback.mock.calls ).toStrictEqual( [
				[
					'jetpack_connection_registration_error',
					{
						context: 'my-jetpack',
						placement: 'page_modal',
						screen: 'onboarding',
						error_code: 'unknown',
					},
				],
			] );
			expect( recordEvent ).not.toHaveBeenCalled();
		} );
	} );
} );
