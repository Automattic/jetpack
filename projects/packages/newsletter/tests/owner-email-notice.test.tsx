import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen, waitFor } from '@testing-library/react';
import OwnerEmailNotice from '../_inc/components/owner-email-notice';

const mockApiFetch = jest.fn();

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: ( ...args: unknown[] ) => mockApiFetch( ...args ),
} ) );

const renderNotice = ( isCurrentUserOwner: boolean, ownerEmailUnverified = true ) => {
	mockApiFetch.mockResolvedValue( {
		owner_email_unverified: ownerEmailUnverified,
		owner_email: ownerEmailUnverified ? 'owner@example.com' : null,
		is_current_user_owner: isCurrentUserOwner,
	} );
	const queryClient = new QueryClient( { defaultOptions: { queries: { retry: false } } } );
	render(
		<QueryClientProvider client={ queryClient }>
			<OwnerEmailNotice />
		</QueryClientProvider>
	);
	return { queryClient };
};

beforeEach( () => {
	mockApiFetch.mockReset();
} );

describe( 'OwnerEmailNotice', () => {
	it( 'sends the owner to confirm their email on WordPress.com', async () => {
		renderNotice( true );

		await expect( screen.findByText( /owner@example\.com/ ) ).resolves.toBeInTheDocument();
		expect( mockApiFetch ).toHaveBeenCalledWith( {
			path: '/wpcom/v2/subscribers/owner-email-status',
		} );
		expect( screen.getByRole( 'link', { name: /Confirm your email address/ } ) ).toHaveAttribute(
			'href',
			'https://wordpress.com/me/account'
		);
		expect( screen.queryByText( /Ask the site owner/ ) ).not.toBeInTheDocument();
	} );

	it( 'tells anyone else to ask the owner', async () => {
		renderNotice( false );

		await expect( screen.findByText( /Ask the site owner/ ) ).resolves.toBeInTheDocument();
		expect( screen.queryByRole( 'link' ) ).not.toBeInTheDocument();
	} );

	it( 'stays hidden once the owner has confirmed their email', async () => {
		const { queryClient } = renderNotice( true, false );

		await waitFor( () =>
			expect( queryClient.getQueryState( [ 'owner-email-status' ] )?.status ).toBe( 'success' )
		);
		expect( screen.queryByText( /Visitors can’t subscribe/ ) ).not.toBeInTheDocument();
	} );
} );
