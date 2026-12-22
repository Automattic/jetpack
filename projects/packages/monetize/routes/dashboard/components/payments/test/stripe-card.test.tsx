import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { wpcomFetch } from '../../../data/wpcom-fetch';
import StripeCard from '../stripe-card';

jest.mock( '../../../data/wpcom-fetch', () => ( { wpcomFetch: jest.fn() } ) );

const renderCard = ( status: Record< string, unknown > ) => {
	( wpcomFetch as jest.Mock ).mockImplementation( ( { path } ) =>
		Promise.resolve(
			path === 'memberships/status'
				? { is_connected: true, connected_account_description: 'Acme', ...status }
				: {}
		)
	);
	render(
		<QueryClientProvider client={ new QueryClient() }>
			<StripeCard />
		</QueryClientProvider>
	);
};

describe( 'StripeCard', () => {
	it.each( [
		[ 'can’t accept charges', { connected_account_accepts_charges: false }, true ],
		[ 'accepts charges', { connected_account_accepts_charges: true }, false ],
		[ 'doesn’t report charges', {}, false ],
	] )( 'warns when the account %s: %p', async ( _case, status, warned ) => {
		renderCard( status );

		await expect( screen.findByText( 'Connected to Acme.' ) ).resolves.toBeVisible();
		expect( Boolean( screen.queryByText( /can’t accept payments/ ) ) ).toBe( warned );
	} );

	it.each( [
		[ 'connected', { is_connected: true }, 'Disconnect', 'Connect Stripe' ],
		[
			'not connected',
			{ is_connected: false, connect_url: 'https://example.com/connect' },
			'Connect Stripe',
			'Disconnect',
		],
	] )( 'offers only its own action when %s', async ( _case, status, shown, hidden ) => {
		renderCard( status );

		await expect( screen.findByText( shown ) ).resolves.toBeVisible();
		expect( screen.queryByText( hidden ) ).not.toBeInTheDocument();
	} );

	it( 'warns that paid posts stay locked and explains how to unlock them before disconnecting Stripe', async () => {
		renderCard( { is_connected: true } );

		await userEvent.click( await screen.findByRole( 'button', { name: 'Disconnect' } ) );

		const dialog = screen.getByRole( 'alertdialog', { name: 'Disconnect Stripe?' } );
		expect( dialog ).toBeVisible();
		expect( dialog ).toHaveAccessibleDescription(
			/new subscribers won’t be able to sign up and existing subscriptions will stop working\..*Paid posts will stay locked\..*remove the Paywall block.*set Audience to Everyone/
		);
	} );
} );
