import { render, renderHook, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useDispatch, useSelect } from '@wordpress/data';
import { store as socialStore } from '../../../social-store';
import { setup } from '../../../utils/test-factory';
import { ConfirmationForm } from '../confirmation-form';
import { FirstShareContext } from '../first-share';

describe( 'ConfirmationForm', () => {
	let stubCreateConnection;

	beforeEach( () => {
		jest.clearAllMocks();
		( { stubCreateConnection } = setup( {
			connections: [
				{
					service_name: 'facebook',
					external_id: 'additional-1',
					external_name: 'Test Account',
					external_profile_picture: 'https://example.com/profile.jpg',
				},
			],
		} ) );
	} );

	const keyringResult = {
		ID: 'service-1',
		service: 'facebook',
		external_display: 'Test Account',
		external_ID: 'test-account-1',
		external_profile_picture: 'https://example.com/profile.jpg',
		additional_external_users: [
			{
				external_name: 'Additional User 1',
				external_ID: 'additional-1',
				external_profile_picture: 'https://example.com/additional1.jpg',
			},
			{
				external_name: 'Additional User 2',
				external_ID: 'additional-2',
				external_profile_picture: 'https://example.com/additional2.jpg',
			},
		],
	};

	const keyringResult2 = {
		ID: 23456789,
		service: 'linkedin',
		external_ID: 'abcd',
		external_name: 'social-testino',
		external_display: 'Social Testino',
		additional_external_users: [
			{
				external_ID: '123456789',
				external_name: 'JP Social Test Company',
			},
			{
				external_ID: '987654321',
				external_name: 'Cats Company',
			},
		],
	};

	const renderComponent = ( props = {} ) => {
		return render(
			<ConfirmationForm keyringResult={ keyringResult } onComplete={ jest.fn() } { ...props } />
		);
	};

	test( 'asks to confirm the only account there is to connect', () => {
		renderComponent();

		// Facebook offers no main user account, and Additional User 1 is connected: one account to confirm.
		expect( screen.getByText( 'Share new posts to Additional User 2?' ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'radio' ) ).not.toBeInTheDocument();
	} );

	test( 'renders the form with main and additional account options', () => {
		render( <ConfirmationForm keyringResult={ keyringResult2 } onComplete={ jest.fn() } /> );

		// LinkedIn should show the main user account
		expect( screen.getAllByRole( 'radio' ).map( radio => radio.value ) ).toEqual( [
			'abcd',
			'123456789',
			'987654321',
		] );
		expect( screen.getByRole( 'button', { name: 'Connect Social Testino' } ) ).toBeInTheDocument();
	} );

	test( 'submits the form successfully', async () => {
		renderComponent();

		await userEvent.click( screen.getByRole( 'button', { name: 'Connect Additional User 2' } ) );

		await waitFor( () =>
			expect( stubCreateConnection ).toHaveBeenCalledWith(
				{
					external_user_ID: 'additional-2',
					keyring_connection_ID: 'service-1',
					shared: undefined,
				},
				{
					display_name: 'Additional User 2',
					profile_picture: 'https://example.com/additional2.jpg',
					service_name: 'facebook',
					external_id: 'additional-2',
				}
			)
		);
	} );

	test( 'marks connection as shared by default', async () => {
		renderComponent( { canMarkAsShared: true } );

		await userEvent.click( screen.getByRole( 'button', { name: 'Connect Additional User 2' } ) );

		await waitFor( () =>
			expect( stubCreateConnection ).toHaveBeenCalledWith(
				{
					external_user_ID: 'additional-2',
					keyring_connection_ID: 'service-1',
					shared: true,
				},
				{
					display_name: 'Additional User 2',
					profile_picture: 'https://example.com/additional2.jpg',
					service_name: 'facebook',
					external_id: 'additional-2',
				}
			)
		);
	} );

	test( 'does not mark connection as shared when unchecked', async () => {
		renderComponent( { canMarkAsShared: true } );

		await userEvent.click(
			screen.getByRole( 'switch', { name: 'Other editors can share to it' } )
		);
		await userEvent.click( screen.getByRole( 'button', { name: 'Connect Additional User 2' } ) );

		await waitFor( () =>
			expect( stubCreateConnection ).toHaveBeenCalledWith(
				{
					external_user_ID: 'additional-2',
					keyring_connection_ID: 'service-1',
					shared: undefined,
				},
				{
					display_name: 'Additional User 2',
					profile_picture: 'https://example.com/additional2.jpg',
					service_name: 'facebook',
					external_id: 'additional-2',
				}
			)
		);
	} );

	test( 'hands a first account to the first-share step, without the usual notice', async () => {
		const onFirstConnect = jest.fn();
		const onComplete = jest.fn();
		render(
			<FirstShareContext.Provider value={ onFirstConnect }>
				<ConfirmationForm keyringResult={ keyringResult } onComplete={ onComplete } />
			</FirstShareContext.Provider>
		);

		await userEvent.click( screen.getByRole( 'button', { name: 'Connect Additional User 2' } ) );

		expect( stubCreateConnection ).toHaveBeenCalledWith(
			expect.objectContaining( { external_user_ID: 'additional-2' } ),
			expect.objectContaining( { display_name: 'Additional User 2' } ),
			{ silent: true }
		);
		expect( onFirstConnect ).toHaveBeenCalledWith(
			stubCreateConnection.mock.results[ 0 ].value,
			expect.objectContaining( { id: 'facebook' } )
		);
		expect( onComplete ).toHaveBeenCalled();
	} );

	test( 'handles cancel button click', async () => {
		const onCompleteMock = jest.fn();
		renderComponent( { onComplete: onCompleteMock } );

		await userEvent.click( screen.getByText( 'Cancel' ) );

		expect( onCompleteMock ).toHaveBeenCalled();
	} );

	test( 'displays already connected accounts', () => {
		renderComponent();

		expect( screen.getByText( 'Additional User 1 is already connected.' ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'radio', { name: 'Additional User 1' } ) ).not.toBeInTheDocument();
	} );

	describe( 'empty account list', () => {
		const emptyKeyringResult = {
			ID: 987654,
			service: 'instagram-business',
			external_ID: 'ig-user-1',
			external_name: 'IG User',
			external_display: 'IG User',
			additional_external_users: [],
		};

		const renderEmpty = reason =>
			render(
				<ConfirmationForm
					keyringResult={ {
						...emptyKeyringResult,
						additional_external_users_empty_reason: reason,
					} }
					onComplete={ jest.fn() }
				/>
			);

		beforeEach( () => {
			setup( { connections: [] } );
		} );

		test.each( [
			[
				'no_instagram_account',
				/None of your Facebook Pages has an Instagram professional account linked/,
			],
			[ 'no_pages', /You don't manage any Facebook Pages/ ],
			[ 'page_access_denied', /We couldn't access your Facebook Pages/ ],
			[ 'account_check_failed', /We couldn't check your Instagram account just now/ ],
			[ 'service_error', /Facebook didn't respond/ ],
		] )( 'explains the %s reason', ( reason, message ) => {
			renderEmpty( reason );

			expect( screen.getByText( message ) ).toBeInTheDocument();
		} );

		test.each( [
			[ 'null', null ],
			[ 'absent', undefined ],
			[ 'unknown', 'some_future_reason' ],
		] )( 'falls back to the generic message for a %s reason', ( _label, reason ) => {
			renderEmpty( reason );

			expect( screen.getByText( 'No accounts/pages found.' ) ).toBeInTheDocument();
		} );

		test( 'keeps the "no more accounts" message when all accounts are already connected', () => {
			setup( {
				connections: [ { service_name: 'instagram-business', external_id: 'ig-account-1' } ],
			} );

			render(
				<ConfirmationForm
					keyringResult={ {
						...emptyKeyringResult,
						additional_external_users: [
							{
								external_ID: 'ig-account-1',
								external_name: 'IG Account 1',
								external_profile_picture: '',
							},
						],
						additional_external_users_empty_reason: 'no_instagram_account',
					} }
					onComplete={ jest.fn() }
				/>
			);

			expect( screen.getByText( 'No more accounts/pages found.' ) ).toBeInTheDocument();
		} );
	} );

	describe( 'reconnecting a connection with no Page saved', () => {
		const setupSelectingAccount = () => {
			let storeSelect;
			renderHook( () => useSelect( select => ( storeSelect = select( socialStore ) ) ) );
			jest.spyOn( storeSelect, 'reconnectNeedsAccountSelection' ).mockReturnValue( true );
			jest.spyOn( storeSelect, 'getReconnectingAccount' ).mockReturnValue( {
				connection_id: '42',
				service_name: 'facebook',
				external_id: 'test-account-1',
			} );

			const { result } = renderHook( () => useDispatch( socialStore ) );
			return jest.spyOn( result.current, 'reconnectWithAccount' ).mockImplementation( () => {} );
		};

		test( 'saves the selected Page on the existing connection', async () => {
			const stubReconnectWithAccount = setupSelectingAccount();
			const onComplete = jest.fn();
			renderComponent( { canMarkAsShared: true, onComplete } );
			expect( screen.getByRole( 'radio', { name: 'Additional User 2' } ) ).toBeChecked();

			expect( screen.getByText( /This connection has no Page or account/ ) ).toBeInTheDocument();
			expect( screen.queryByRole( 'switch' ) ).not.toBeInTheDocument();

			await userEvent.click( screen.getByRole( 'button', { name: 'Connect Additional User 2' } ) );

			expect( stubReconnectWithAccount ).toHaveBeenCalledWith( '42', 'additional-2' );
			expect( stubCreateConnection ).not.toHaveBeenCalled();
			expect( onComplete ).toHaveBeenCalled();
		} );

		test( 'explains what to do when no Page is available', () => {
			setupSelectingAccount();
			renderComponent( {
				keyringResult: { ...keyringResult, additional_external_users: [] },
			} );

			expect(
				screen.getByText( /Disconnect it, then connect again and choose the Page/ )
			).toBeInTheDocument();
		} );
	} );
} );
