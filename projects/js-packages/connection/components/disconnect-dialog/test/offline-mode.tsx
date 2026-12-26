import { jest } from '@jest/globals';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

// ESM test: static jest.mock does not work under --experimental-vm-modules, so mock the modules
// with unstable_mockModule (must run before the dynamic import of the component below).
const mockDisconnectSite = jest.fn< () => Promise< unknown > >();

jest.unstable_mockModule( '@automattic/jetpack-api', () => ( {
	__esModule: true,
	default: { setApiRoot: jest.fn(), setApiNonce: jest.fn(), disconnectSite: mockDisconnectSite },
} ) );

jest.unstable_mockModule( '@automattic/jetpack-analytics', () => ( {
	__esModule: true,
	default: { tracks: { recordEvent: jest.fn() }, initialize: jest.fn() },
} ) );

// Own file because the store fixes its state when `state/store` is first evaluated.
window.JP_CONNECTION_INITIAL_STATE = {
	isOfflineMode: true,
	connectionStatus: { isRegistered: true },
} as typeof window.JP_CONNECTION_INITIAL_STATE;

const { default: DisconnectDialog } = await import( '../index' );

describe( 'DisconnectDialog, in offline mode', () => {
	const testProps = {
		apiNonce: 'test-nonce',
		apiRoot: 'https://example.org/wp-json/',
		isOpen: true,
		onClose: jest.fn(),
	};

	// The @wordpress/ui Button marks itself aria-disabled, so assert the click is inert too.
	it( 'disables Disconnect and says why, WordPress.com being unreachable', async () => {
		const user = userEvent.setup();
		render( <DisconnectDialog { ...testProps } /> );

		expect(
			screen.getByText( 'Your site is in Offline Mode, so disconnecting is disabled.' )
		).toBeInTheDocument();

		const disconnect = screen.getByRole( 'button', { name: 'Disconnect' } );
		expect( disconnect ).toHaveAttribute( 'aria-disabled', 'true' );

		await user.click( disconnect );
		expect( mockDisconnectSite ).not.toHaveBeenCalled();
	} );

	it( 'still lets the plugins page deactivate', async () => {
		const deactivate = jest.fn();
		const user = userEvent.setup();
		render(
			<DisconnectDialog
				{ ...testProps }
				context="plugins"
				pluginScreenDisconnectCallback={ deactivate }
			/>
		);

		expect( screen.queryByText( /Offline Mode/ ) ).not.toBeInTheDocument();
		await user.click( screen.getByRole( 'button', { name: 'Deactivate' } ) );

		expect( deactivate ).toHaveBeenCalledTimes( 1 );
	} );
} );
