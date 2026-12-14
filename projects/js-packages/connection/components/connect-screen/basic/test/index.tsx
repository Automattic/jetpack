import { jest } from '@jest/globals';
import { render } from '@testing-library/react';

const mockUseConnection = jest.fn( () => ( {
	handleRegisterSite: jest.fn(),
	siteIsRegistering: false,
	userIsConnecting: false,
	connectError: null,
	isOfflineMode: false,
} ) );
jest.unstable_mockModule( '../../../use-connection', () => ( { default: mockUseConnection } ) );
const { default: ConnectScreen } = await import( '../index' );

describe( 'ConnectScreen', () => {
	it( 'passes the tracking options to useConnection()', () => {
		const trackingCallback = jest.fn();
		render(
			<ConnectScreen
				apiRoot="/"
				apiNonce="n"
				registrationNonce="r"
				redirectUri="admin.php"
				trackingContext="my-jetpack"
				trackingPlacement="header"
				trackingScreen="connection_screen"
				trackingCallback={ trackingCallback }
			/>
		);
		expect( mockUseConnection ).toHaveBeenCalledWith(
			expect.objectContaining( {
				trackingContext: 'my-jetpack',
				trackingPlacement: 'header',
				trackingScreen: 'connection_screen',
				trackingCallback,
			} )
		);
	} );
} );
