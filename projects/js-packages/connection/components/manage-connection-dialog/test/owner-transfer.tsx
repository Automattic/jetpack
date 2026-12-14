import { jest } from '@jest/globals';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

// ESM test: static jest.mock does not work under --experimental-vm-modules, so mock the modules
// with unstable_mockModule (must run before the dynamic import of the component below).
jest.unstable_mockModule( '@automattic/jetpack-api', () => ( {
	__esModule: true,
	default: {
		setApiRoot: jest.fn(),
		setApiNonce: jest.fn(),
		fetchConnectionOwnerCandidates: () =>
			Promise.resolve( [
				{ id: 7, login: 'kazz', displayName: 'Kazz', email: 'kazz@example.com' },
			] ),
		setConnectionOwner: () => Promise.resolve( { code: 'success' } ),
	},
} ) );

jest.unstable_mockModule( '@automattic/jetpack-analytics', () => ( {
	__esModule: true,
	default: { initialize: jest.fn(), tracks: { recordEvent: jest.fn() } },
} ) );

jest.unstable_mockModule( '@automattic/jetpack-script-data', () => ( {
	...( jest.requireActual( '@automattic/jetpack-script-data' ) as object ),
	isWoASite: () => false,
} ) );

window.JP_CONNECTION_INITIAL_STATE = {
	userConnectionData: {
		currentUser: { isConnected: true, isMaster: true, permissions: { manage_options: true } },
	},
	canChangeOwner: true,
} as typeof window.JP_CONNECTION_INITIAL_STATE;

const { default: ManageConnectionDialog } = await import( '../index' );

describe( 'ManageConnectionDialog, after the owner transfers ownership', () => {
	const testProps = {
		apiNonce: 'test-nonce',
		apiRoot: 'https://example.org/wp-json/',
		onClose: jest.fn(),
		onUnlinked: jest.fn(),
	};

	it( 'treats them as a regular connected admin on reopen, without a reload', async () => {
		const user = userEvent.setup();
		const { rerender } = render( <ManageConnectionDialog { ...testProps } isOpen /> );

		await user.click( screen.getByRole( 'link', { name: /Transfer ownership to another admin/ } ) );
		await user.selectOptions(
			await screen.findByRole( 'combobox', { name: /New connection owner/ } ),
			'7'
		);
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Transfer ownership' } ) );
		await user.click( await screen.findByRole( 'button', { name: 'Close' } ) );

		rerender( <ManageConnectionDialog { ...testProps } isOpen={ false } /> );
		rerender( <ManageConnectionDialog { ...testProps } isOpen /> );

		expect(
			screen.getByRole( 'link', { name: /Transfer ownership to another admin/ } )
		).toBeInTheDocument();

		await user.click( screen.getByRole( 'link', { name: /Disconnect my user account/ } ) );

		expect(
			screen.getByRole( 'dialog', { name: 'Disconnect your user account' } )
		).toBeInTheDocument();
	} );
} );
