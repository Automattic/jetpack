/* eslint-disable testing-library/prefer-user-event -- user-event is not a dependency of this package. */
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react';
import AddSubscribersModal from '../_inc/subscribers/components/modals/add-subscribers-modal';

const mockAddSubscribers = jest.fn();
const mockFetchWelcomeEmailDefault = jest.fn();
const mockFetchNewsletterCategories = jest.fn();

jest.mock( '../_inc/subscribers/data/api', () => ( {
	addSubscribers: ( ...args: unknown[] ) => mockAddSubscribers( ...args ),
	fetchWelcomeEmailDefault: () => mockFetchWelcomeEmailDefault(),
	fetchImportJobs: () => Promise.resolve( [] ),
	fetchNewsletterCategories: () => mockFetchNewsletterCategories(),
	resetImportState: () => Promise.resolve( {} ),
} ) );

const renderModal = ( onClose = jest.fn() ) => {
	const queryClient = new QueryClient( {
		defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
	} );
	const modal = ( isOpen: boolean ) => (
		<QueryClientProvider client={ queryClient }>
			<AddSubscribersModal isOpen={ isOpen } onClose={ onClose } />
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
	mockFetchNewsletterCategories.mockResolvedValue( {
		enabled: false,
		newsletter_categories: [],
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

describe( 'AddSubscribersModal categories field', () => {
	const openCategoryList = async () => {
		mockFetchNewsletterCategories.mockResolvedValue( {
			enabled: true,
			newsletter_categories: [
				{ id: 1, name: '專欄' },
				{ id: 2, name: '新聞' },
				{ id: 3, name: '活動' },
			],
		} );
		const onClose = jest.fn();
		const { setOpen } = renderModal( onClose );
		fireEvent.click(
			await screen.findByRole( 'checkbox', {
				name: 'Add these subscribers to specific categories',
			} )
		);
		const combobox = screen.getByRole( 'combobox', { name: 'Categories' } );
		act( () => combobox.focus() );
		return { onClose, combobox, setOpen };
	};

	it( 'lists every category, without the separator help text, when the Categories field is focused', async () => {
		const { combobox } = await openCategoryList();

		expect( screen.getAllByRole( 'option' ).map( option => option.textContent ) ).toEqual( [
			'專欄',
			'新聞',
			'活動',
		] );

		expect( combobox ).not.toHaveAccessibleDescription();
	} );

	it( 'closes only the category list on the first Escape, and the dialog on the second', async () => {
		const { onClose, combobox } = await openCategoryList();
		expect( screen.getAllByRole( 'option' ) ).toHaveLength( 3 );

		fireEvent.keyDown( combobox, { key: 'Escape' } );
		expect( screen.queryAllByRole( 'option' ) ).toHaveLength( 0 );
		expect( onClose ).not.toHaveBeenCalled();

		fireEvent.keyDown( combobox, { key: 'Escape' } );
		expect( onClose ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'keeps a list closed with Escape closed when the page re-renders', async () => {
		const { combobox, setOpen } = await openCategoryList();
		fireEvent.keyDown( combobox, { key: 'Escape' } );

		setOpen( true );

		expect( combobox ).toHaveFocus();
		expect( screen.queryAllByRole( 'option' ) ).toHaveLength( 0 );
	} );
} );
