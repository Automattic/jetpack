/* eslint-disable testing-library/prefer-user-event -- user-event is not a dependency of this package. */
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import AddSubscribersModal from '../_inc/subscribers/components/modals/add-subscribers-modal';

const mockAddSubscribers = jest.fn();
const mockFetchWelcomeEmailDefault = jest.fn();

jest.mock( '../_inc/subscribers/data/api', () => ( {
	addSubscribers: ( ...args: unknown[] ) => mockAddSubscribers( ...args ),
	fetchWelcomeEmailDefault: () => mockFetchWelcomeEmailDefault(),
	fetchImportJobs: () => Promise.resolve( [] ),
	fetchNewsletterCategories: () => Promise.resolve( { enabled: false, newsletter_categories: [] } ),
	resetImportState: () => Promise.resolve( {} ),
} ) );

const renderModal = () => {
	const queryClient = new QueryClient( {
		defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
	} );
	const modal = ( isOpen: boolean ) => (
		<QueryClientProvider client={ queryClient }>
			<AddSubscribersModal isOpen={ isOpen } onClose={ jest.fn() } />
		</QueryClientProvider>
	);
	const { rerender } = render( modal( true ) );
	return { queryClient, setOpen: ( isOpen: boolean ) => rerender( modal( isOpen ) ) };
};

const submit = async ( email: string ) => {
	fireEvent.change( screen.getByLabelText( 'Email addresses' ), { target: { value: email } } );
	fireEvent.click( screen.getByRole( 'button', { name: 'Add 1 subscriber' } ) );
	await waitFor( () => expect( mockAddSubscribers ).toHaveBeenCalledTimes( 1 ) );
};

beforeEach( () => {
	jest.clearAllMocks();
	mockAddSubscribers.mockResolvedValue( { upload_id: 1 } );
	mockFetchWelcomeEmailDefault.mockResolvedValue( {
		send_welcome_email: false,
		reason: 'coming_soon',
	} );
} );

describe( 'AddSubscribersModal welcome email option', () => {
	it( 'preselects the site default and leaves the choice to WP.com until the user changes it', async () => {
		renderModal();

		const checkbox = await screen.findByRole( 'checkbox', { name: 'Send a welcome email' } );
		expect( checkbox ).not.toBeChecked();
		expect(
			screen.getByText( 'Off by default while your site is in Coming Soon mode.' )
		).toBeInTheDocument();

		await submit( 'reader@example.com' );
		expect( mockAddSubscribers ).toHaveBeenCalledWith( [ 'reader@example.com' ], [], undefined );
	} );

	it( 'sends an opt-out once the user unchecks a default-on checkbox', async () => {
		mockFetchWelcomeEmailDefault.mockResolvedValue( { send_welcome_email: true, reason: 'live' } );
		renderModal();

		fireEvent.click( await screen.findByRole( 'checkbox', { name: 'Send a welcome email' } ) );

		await submit( 'reader@example.com' );
		expect( mockAddSubscribers ).toHaveBeenCalledWith( [ 'reader@example.com' ], [], false );
	} );

	it.each( [
		[ 'loads', () => Promise.resolve( { send_welcome_email: true, reason: 'live' } ) ],
		[ 'fails', () => Promise.reject( new Error( 'Not found' ) ) ],
	] )( 'requests the default once per page load when it %s', async ( _label, response ) => {
		mockFetchWelcomeEmailDefault.mockImplementation( response );
		const { queryClient, setOpen } = renderModal();
		await waitFor( () =>
			expect( queryClient.getQueryState( [ 'welcome-email-default' ] )?.fetchStatus ).toBe( 'idle' )
		);

		setOpen( false );
		setOpen( true );

		await expect(
			screen.findByRole( 'button', { name: 'Add subscribers' } )
		).resolves.toBeInTheDocument();
		expect( mockFetchWelcomeEmailDefault ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'hides the checkbox when the default fails to load', async () => {
		mockFetchWelcomeEmailDefault.mockRejectedValue( new Error( 'Not found' ) );
		const { queryClient } = renderModal();

		// Wait for the error state: the checkbox is also hidden while the default is loading.
		await waitFor( () =>
			expect( queryClient.getQueryState( [ 'welcome-email-default' ] )?.status ).toBe( 'error' )
		);
		await submit( 'reader@example.com' );
		expect(
			screen.queryByRole( 'checkbox', { name: 'Send a welcome email' } )
		).not.toBeInTheDocument();
		expect( mockAddSubscribers ).toHaveBeenCalledWith( [ 'reader@example.com' ], [], undefined );
	} );
} );
