import { jest } from '@jest/globals';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

// ESM test: static jest.mock does not work under --experimental-vm-modules, so mock the module
// with unstable_mockModule (must run before the dynamic import of the component below).
jest.unstable_mockModule( '@automattic/jetpack-api', () => ( {
	__esModule: true,
	default: {
		setApiRoot: jest.fn(),
		setApiNonce: jest.fn(),
		fetchConnectionOwnerCandidates: () =>
			Promise.resolve( [
				{
					id: 7,
					login: 'kazz',
					displayName: 'Kazz',
					email: 'kazz@example.com',
					avatar: 'https://example.com/kazz.png',
				},
				{
					id: 9,
					login: 'viewer',
					displayName: 'Viewer',
					email: 'viewer@example.com',
					avatar: 'https://example.com/viewer.png',
				},
			] ),
		setConnectionOwner: () => Promise.resolve( { code: 'success' } ),
	},
} ) );

window.JP_CONNECTION_INITIAL_STATE = {
	hasProtectedOwner: true,
	userConnectionData: { currentUser: { id: 9, isMaster: false } },
} as typeof window.JP_CONNECTION_INITIAL_STATE;

const { default: TransferConnectionOwnership } = await import( '../index' );

describe( 'TransferConnectionOwnership for an administrator who is not the owner', () => {
	const props = {
		apiRoot: 'https://example.org/wp-json/',
		apiNonce: 'test-nonce',
	};

	const choose = async ( user: ReturnType< typeof userEvent.setup >, id: string ) => {
		await expect( screen.findByRole( 'option', { name: /Kazz/ } ) ).resolves.toBeInTheDocument();
		await user.selectOptions(
			screen.getByRole( 'combobox', { name: /New connection owner/ } ),
			id
		);
		await user.click( screen.getByRole( 'button', { name: 'Continue' } ) );
	};

	it( 'leaves out what only the owner gives up', async () => {
		const user = userEvent.setup();
		render( <TransferConnectionOwnership { ...props } /> );
		await choose( user, '7' );

		await expect(
			screen.findByRole( 'button', { name: 'Transfer ownership' } )
		).resolves.toBeInTheDocument();
		expect( screen.queryByText( /stay connected as a regular user/ ) ).not.toBeInTheDocument();
		expect( screen.queryByText( /protected owner of this connection/ ) ).not.toBeInTheDocument();
	} );

	it.each( [
		[ '7', 'Kazz will become the connection owner.', 'Kazz will own the data' ],
		[ '9', "You'll become the connection owner.", "You'll own the data" ],
	] )( 'says who takes over before user %s is confirmed', async ( id, expected, dataOwner ) => {
		const user = userEvent.setup();
		render( <TransferConnectionOwnership { ...props } /> );
		await choose( user, id );

		// The headline's <strong> splits its text, so match on the element's whole text.
		await expect(
			screen.findAllByText( ( _, element ) => element?.textContent === expected )
		).resolves.not.toHaveLength( 0 );
		expect( screen.getByText( new RegExp( dataOwner ) ) ).toBeInTheDocument();
	} );

	it.each( [
		[ '7', 'Kazz is now the connection owner.' ],
		[ '9', "You're now the connection owner." ],
	] )( 'confirms a transfer to user %s', async ( id, expected ) => {
		const user = userEvent.setup();
		render( <TransferConnectionOwnership { ...props } /> );
		await choose( user, id );
		await user.click( screen.getByRole( 'button', { name: 'Transfer ownership' } ) );

		// findAllBy: Notice also announces itself into the a11y-speak live region.
		await expect( screen.findAllByText( expected ) ).resolves.not.toHaveLength( 0 );
	} );
} );
