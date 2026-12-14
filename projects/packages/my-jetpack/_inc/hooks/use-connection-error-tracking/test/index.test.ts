import { CONNECTION_STORE_ID } from '@automattic/jetpack-connection';
import { renderHook } from '@testing-library/react';
import { dispatch } from '@wordpress/data';
import useConnectionErrorTracking from '../index';

const mockRecordEvent = jest.fn();
jest.mock( '../../use-analytics', () => () => ( { recordEvent: mockRecordEvent } ) );

// The connection store is untyped.
const setConnectionStatus = ( status: Record< string, boolean > ) =>
	(
		dispatch( CONNECTION_STORE_ID ) as {
			setConnectionStatus: ( value: Record< string, boolean > ) => void;
		}
	 ).setConnectionStatus( status );

describe( 'useConnectionErrorTracking', () => {
	it( 'reports the connection status at the time of the event, not of the first render', () => {
		setConnectionStatus( {
			isRegistered: false,
			isUserConnected: false,
		} );
		const { result } = renderHook( () => useConnectionErrorTracking() );

		// Registration succeeds, then the hand-off fails on the same click.
		setConnectionStatus( { isRegistered: true } );
		result.current( 'jetpack_connection_registration_error', { error_code: 'unknown' } );

		expect( mockRecordEvent ).toHaveBeenCalledWith( 'jetpack_connection_registration_error', {
			is_site_connected: true,
			is_user_connected: false,
			error_code: 'unknown',
		} );
	} );
} );
