import restApi from '@automattic/jetpack-api';
import { CONNECTION_STORE_ID } from '@automattic/jetpack-connection';
import { act, renderHook } from '@testing-library/react';
import { dispatch } from '@wordpress/data';
import useMyJetpackConnection from '../index';

jest.mock( '@automattic/jetpack-api', () => ( {
	__esModule: true,
	default: {
		setApiRoot: jest.fn(),
		setApiNonce: jest.fn(),
		registerSite: jest.fn(),
	},
} ) );

describe( 'useMyJetpackConnection', () => {
	it( 'runs without the connection state, as on the offline Features page', () => {
		const state = window.JP_CONNECTION_INITIAL_STATE;
		delete window.JP_CONNECTION_INITIAL_STATE;

		try {
			const { result } = renderHook( () => useMyJetpackConnection() );
			expect( result.current.registrationNonce ).toBeUndefined();
		} finally {
			window.JP_CONNECTION_INITIAL_STATE = state;
		}
	} );

	it( 'reports a failed registration with its tracking options', async () => {
		jest.mocked( restApi.registerSite ).mockRejectedValue( new Error( 'failed' ) );
		(
			dispatch( CONNECTION_STORE_ID ) as { setConnectionStatus: ( status: object ) => void }
		 ).setConnectionStatus( { isRegistered: false } );
		const trackingCallback = jest.fn();
		const { result } = renderHook( () =>
			useMyJetpackConnection( {
				skipUserConnection: true,
				trackingCallback,
				trackingContext: 'my-jetpack',
				trackingPlacement: 'product_card',
				trackingScreen: 'onboarding',
			} )
		);

		await act( async () => {
			await result.current.handleRegisterSite().catch( () => {} );
		} );

		expect( trackingCallback ).toHaveBeenCalledWith( 'jetpack_connection_registration_error', {
			error_code: 'Error',
			context: 'my-jetpack',
			placement: 'product_card',
			screen: 'onboarding',
		} );
	} );
} );
