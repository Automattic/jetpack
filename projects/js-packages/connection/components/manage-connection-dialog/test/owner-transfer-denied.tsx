import { jest } from '@jest/globals';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

// ESM test: static jest.mock does not work under --experimental-vm-modules, so mock the modules
// with unstable_mockModule (must run before the dynamic import of the component below).
jest.unstable_mockModule( '@automattic/jetpack-api', () => ( {
	__esModule: true,
	default: { setApiRoot: jest.fn(), setApiNonce: jest.fn() },
} ) );

jest.unstable_mockModule( '@automattic/jetpack-analytics', () => ( {
	__esModule: true,
	default: { initialize: jest.fn(), tracks: { recordEvent: jest.fn() } },
} ) );

jest.unstable_mockModule( '@automattic/jetpack-script-data', () => ( {
	...( jest.requireActual( '@automattic/jetpack-script-data' ) as object ),
	isWoASite: () => false,
} ) );

// Own file because the store fixes the viewer when `state/store` is first evaluated.
window.JP_CONNECTION_INITIAL_STATE = {
	userConnectionData: {
		currentUser: { isConnected: true, isMaster: true, permissions: { manage_options: true } },
	},
	canChangeOwner: false,
} as typeof window.JP_CONNECTION_INITIAL_STATE;

const { default: ManageConnectionDialog } = await import( '../index' );

describe( 'ManageConnectionDialog, for an owner the server does not let change the owner', () => {
	it( 'offers no transfer, not even from the disconnect warning', async () => {
		const user = userEvent.setup();
		render(
			<ManageConnectionDialog
				apiNonce="test-nonce"
				apiRoot="https://example.org/wp-json/"
				isOpen
				onClose={ jest.fn() }
				onUnlinked={ jest.fn() }
			/>
		);

		expect(
			screen.queryByRole( 'link', { name: /Transfer ownership to another admin/ } )
		).not.toBeInTheDocument();

		await user.click( screen.getByRole( 'link', { name: /Disconnect my user account/ } ) );

		expect(
			screen.getByRole( 'dialog', { name: 'Disconnect owner account' } )
		).toBeInTheDocument();
		expect(
			screen.queryByRole( 'link', { name: /Transfer ownership to another admin/ } )
		).not.toBeInTheDocument();
	} );
} );
