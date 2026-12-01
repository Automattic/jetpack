/* eslint-disable testing-library/prefer-user-event -- user-event is not a dependency of this package. */
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import OwnerEmailNotice from '../_inc/components/owner-email-notice';

const mockApiFetch = jest.fn();

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: ( ...args: unknown[] ) => mockApiFetch( ...args ),
} ) );

jest.mock( '@automattic/jetpack-script-data', () => ( {
	isSimpleSite: () => false,
} ) );

const renderNotice = ( isCurrentUserOwner: boolean, ownerEmailUnverified = true ) => {
	mockApiFetch.mockImplementation( ( { path } ) =>
		Promise.resolve(
			path === '/wpcom/v2/subscribers/owner-email-status'
				? {
						owner_email_unverified: ownerEmailUnverified,
						owner_email: ownerEmailUnverified ? 'owner@example.com' : null,
						is_current_user_owner: isCurrentUserOwner,
					}
				: {}
		)
	);
	const queryClient = new QueryClient( {
		defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
	} );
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
	it( 'lets the owner resend the confirmation email', async () => {
		renderNotice( true );

		expect( await screen.findByText( /owner@example\.com/ ) ).toBeInTheDocument();
		fireEvent.click( screen.getByRole( 'button', { name: 'Resend confirmation email' } ) );

		expect( await screen.findByText( /Confirmation email sent/ ) ).toBeInTheDocument();
		expect( mockApiFetch ).toHaveBeenCalledWith( {
			path: '/wpcom/v2/subscribers/owner-email-status/resend',
			method: 'POST',
		} );
	} );

	it( 'tells anyone else to ask the owner', async () => {
		renderNotice( false );

		expect( await screen.findByText( /Ask the site owner/ ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'button' ) ).not.toBeInTheDocument();
	} );

	it( 'stays hidden once the owner has confirmed their email', async () => {
		const { queryClient } = renderNotice( true, false );

		await waitFor( () =>
			expect( queryClient.getQueryState( [ 'owner-email-status' ] )?.status ).toBe( 'success' )
		);
		expect( screen.queryByText( /Visitors can’t subscribe/ ) ).not.toBeInTheDocument();
		expect( screen.queryByRole( 'button' ) ).not.toBeInTheDocument();
	} );
} );
