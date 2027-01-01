import { jest } from '@jest/globals';
import { act, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createReduxStore, createRegistry, RegistryProvider } from '@wordpress/data';
import type { ReactElement } from 'react';

// ESM test: static jest.mock does not work under --experimental-vm-modules, so mock the modules
// with unstable_mockModule (must run before the dynamic import of the component below).
const mockDisconnectSite = jest.fn< () => Promise< unknown > >();
const mockSubmitSurvey = jest.fn< ( data: unknown ) => Promise< unknown > >();
const mockSetApiRoot = jest.fn();
const mockSetApiNonce = jest.fn();
const mockRecordEvent = jest.fn();
const mockFetch = jest.fn< typeof fetch >();
const originalFetch = globalThis.fetch;

jest.unstable_mockModule( '@automattic/jetpack-api', () => ( {
	__esModule: true,
	default: {
		setApiRoot: mockSetApiRoot,
		setApiNonce: mockSetApiNonce,
		disconnectSite: mockDisconnectSite,
		submitSurvey: mockSubmitSurvey,
	},
} ) );

jest.unstable_mockModule( '@automattic/jetpack-analytics', () => ( {
	__esModule: true,
	default: { tracks: { recordEvent: mockRecordEvent }, initialize: jest.fn() },
} ) );

const { default: DisconnectDialog } = await import( '../index' );
const { STORE_ID, storeConfig } = await import( '../../../state/store' );

/**
 * Render in a store with no viewer, as on a page without the connection initial state.
 * Its own store, too, so a completed disconnect cannot leak into later tests.
 *
 * @param {ReactElement} ui - The element to render.
 * @return {object} The render result, and the registry holding the store.
 */
const renderInOwnStore = ( ui: ReactElement ) => {
	const registry = createRegistry();
	registry.register( createReduxStore( STORE_ID, { ...storeConfig, initialState: {} } ) );
	return { registry, ...render( <RegistryProvider value={ registry }>{ ui }</RegistryProvider> ) };
};

describe( 'DisconnectDialog', () => {
	const testProps = {
		apiNonce: 'test',
		apiRoot: 'https://example.org/wp-json/',
		isOpen: true, // render open for tests, nothing renders if this is false
		onClose: jest.fn(),
	};

	beforeEach( () => {
		jest.clearAllMocks();
		globalThis.fetch = mockFetch;
		mockFetch.mockResolvedValue( { json: async () => ( { success: true } ) } as Response );
	} );

	afterAll( () => {
		globalThis.fetch = originalFetch;
	} );

	describe( 'Initially', () => {
		it( 'renders the Modal', () => {
			render( <DisconnectDialog { ...testProps } /> );
			expect(
				screen.getByRole( 'dialog', { name: 'Are you sure you want to disconnect?' } )
			).toBeInTheDocument();
		} );

		it( 'renders the "StepDisconnect" step', () => {
			render( <DisconnectDialog { ...testProps } /> );
			expect(
				within(
					screen.getByRole( 'dialog', { name: 'Are you sure you want to disconnect?' } )
				).getByRole( 'heading' )
			).toHaveTextContent( 'Are you sure you want to disconnect?' );
		} );

		it.each( [
			[ {}, { context: null } ],
			[
				{ context: 'my-jetpack', placement: 'header' as const },
				{ context: 'my-jetpack', placement: 'header' },
			],
		] )( 'records the open event with %p as %p', ( props, expected ) => {
			render( <DisconnectDialog { ...testProps } { ...props } /> );
			expect( mockRecordEvent ).toHaveBeenCalledWith( 'jetpack_disconnect_dialog_open', {
				...expected,
				plugin: expect.any( String ),
			} );
		} );
	} );

	describe( 'when disconnecting fails', () => {
		it( 'shows the Error instance message', async () => {
			mockDisconnectSite.mockRejectedValueOnce( new Error( 'network is down' ) );
			const user = userEvent.setup();
			render( <DisconnectDialog { ...testProps } /> );

			await user.click( screen.getByRole( 'button', { name: 'Disconnect' } ) );

			await expect( screen.findByText( 'network is down' ) ).resolves.toBeInTheDocument();
		} );

		it( 'shows a plain string rejection as-is', async () => {
			mockDisconnectSite.mockRejectedValueOnce( 'just a string rejection' );
			const user = userEvent.setup();
			render( <DisconnectDialog { ...testProps } /> );

			await user.click( screen.getByRole( 'button', { name: 'Disconnect' } ) );

			await expect( screen.findByText( 'just a string rejection' ) ).resolves.toBeInTheDocument();
		} );

		it( 'shows a default message instead of rendering a non-Error, non-string rejection raw', async () => {
			mockDisconnectSite.mockRejectedValueOnce( { code: 'weird_shape' } );
			const user = userEvent.setup();
			render( <DisconnectDialog { ...testProps } /> );

			await user.click( screen.getByRole( 'button', { name: 'Disconnect' } ) );

			await expect(
				screen.findByText( 'There was a problem disconnecting your account. Please try again.' )
			).resolves.toBeInTheDocument();
		} );

		it( 'calls onError with the raw rejection value', async () => {
			const rejection = new Error( 'boom' );
			mockDisconnectSite.mockRejectedValueOnce( rejection );
			const onError = jest.fn();
			const user = userEvent.setup();
			render( <DisconnectDialog { ...testProps } onError={ onError } /> );

			await user.click( screen.getByRole( 'button', { name: 'Disconnect' } ) );

			await expect( screen.findByText( 'boom' ) ).resolves.toBeInTheDocument();
			expect( onError ).toHaveBeenCalledWith( rejection );
		} );
	} );

	describe( 'when disconnecting succeeds', () => {
		it( 'advances to the confirm step, and records the disconnect in the store', async () => {
			mockDisconnectSite.mockResolvedValueOnce( undefined );
			const user = userEvent.setup();
			const { registry } = renderInOwnStore( <DisconnectDialog { ...testProps } /> );

			await user.click( screen.getByRole( 'button', { name: 'Disconnect' } ) );

			await expect(
				screen.findByText( /Jetpack has been successfully disconnected/i )
			).resolves.toBeInTheDocument();
			expect( registry.select( STORE_ID ).getConnectionStatus().isRegistered ).toBe( false );
		} );

		it( 'advances to the confirm step when the registered store has no disconnectSite action', async () => {
			mockDisconnectSite.mockResolvedValueOnce( undefined );
			const olderActions = { ...storeConfig.actions };
			delete olderActions.disconnectSite;
			const registry = createRegistry();
			registry.register(
				createReduxStore( STORE_ID, { ...storeConfig, actions: olderActions, initialState: {} } )
			);
			const user = userEvent.setup();
			render(
				<RegistryProvider value={ registry }>
					<DisconnectDialog { ...testProps } />
				</RegistryProvider>
			);

			await user.click( screen.getByRole( 'button', { name: 'Disconnect' } ) );

			await expect(
				screen.findByText( /Jetpack has been successfully disconnected/i )
			).resolves.toBeInTheDocument();
			expect( mockDisconnectSite ).toHaveBeenCalledTimes( 1 );
		} );
	} );

	describe( 'on the plugins page', () => {
		const deactivate = jest.fn();
		const pluginsProps = {
			...testProps,
			context: 'plugins',
			connectedSiteId: 123,
			pluginScreenDisconnectCallback: deactivate,
		};

		beforeEach( () => {
			mockSubmitSurvey.mockResolvedValue( { success: true } );
		} );

		it( 'sends the answer through the authenticated proxy when the current user is connected', async () => {
			const user = userEvent.setup();
			renderInOwnStore(
				<DisconnectDialog { ...pluginsProps } connectedUser={ { ID: 7, login: 'me' } } />
			);

			await user.click( screen.getByRole( 'button', { name: 'Deactivate' } ) );
			expect( deactivate ).not.toHaveBeenCalled();
			expect( screen.queryByText( "I couldn't get it to connect." ) ).not.toBeInTheDocument();

			await user.click( screen.getByRole( 'radio', { name: "It's buggy." } ) );
			await user.click( screen.getByRole( 'button', { name: 'Submit and deactivate' } ) );

			await waitFor( () => expect( deactivate ).toHaveBeenCalled() );
			expect( mockSubmitSurvey ).toHaveBeenCalledWith( {
				site_id: 123,
				survey_id: 'jetpack-plugin-disconnect',
				survey_responses: { 'why-cancel': { response: 'buggy', text: null } },
			} );
			expect( mockFetch ).not.toHaveBeenCalled();
		} );

		it( 'sends the answer without a user when no user ever connected', async () => {
			const user = userEvent.setup();
			renderInOwnStore( <DisconnectDialog { ...pluginsProps } hasConnectedUser={ false } /> );

			await user.click( screen.getByRole( 'button', { name: 'Deactivate' } ) );
			await user.click( screen.getByRole( 'radio', { name: "I couldn't get it to connect." } ) );
			await user.click( screen.getByRole( 'button', { name: 'Submit and deactivate' } ) );

			await waitFor( () => expect( deactivate ).toHaveBeenCalled() );
			expect( mockFetch ).toHaveBeenCalledWith(
				'https://public-api.wordpress.com/wpcom/v2/marketing/feedback-survey',
				expect.objectContaining( { method: 'POST' } )
			);
			expect( JSON.parse( mockFetch.mock.calls[ 0 ][ 1 ].body as string ) ).toEqual( {
				site_id: 123,
				survey_id: 'jetpack-plugin-disconnect',
				survey_responses: { 'why-cancel': { response: 'could-not-connect', text: null } },
			} );
			expect( mockSubmitSurvey ).not.toHaveBeenCalled();
		} );

		it( 'still deactivates when the submission fails', async () => {
			mockFetch.mockRejectedValueOnce( new Error( 'offline' ) );
			const user = userEvent.setup();
			renderInOwnStore( <DisconnectDialog { ...pluginsProps } hasConnectedUser={ false } /> );

			await user.click( screen.getByRole( 'button', { name: 'Deactivate' } ) );
			await user.click( screen.getByRole( 'radio', { name: "It's buggy." } ) );
			await user.click( screen.getByRole( 'button', { name: 'Submit and deactivate' } ) );

			await waitFor( () => expect( deactivate ).toHaveBeenCalled() );
		} );

		it( 'still deactivates when the proxy reports a failure', async () => {
			mockSubmitSurvey.mockResolvedValueOnce( { success: false, code: 'nope' } );
			const user = userEvent.setup();
			renderInOwnStore(
				<DisconnectDialog { ...pluginsProps } connectedUser={ { ID: 7, login: 'me' } } />
			);

			await user.click( screen.getByRole( 'button', { name: 'Deactivate' } ) );
			await user.click( screen.getByRole( 'radio', { name: "It's buggy." } ) );
			await user.click( screen.getByRole( 'button', { name: 'Submit and deactivate' } ) );

			await waitFor( () => expect( deactivate ).toHaveBeenCalled() );
			expect( mockRecordEvent ).toHaveBeenCalledWith(
				'jetpack_disconnect_survey_error',
				expect.objectContaining( { disconnect_reason: 'buggy' } )
			);
		} );

		it( 'deactivates after five seconds when the answer is still being sent', async () => {
			jest.useFakeTimers();
			try {
				mockSubmitSurvey.mockReturnValueOnce( new Promise( () => {} ) );
				const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
				renderInOwnStore(
					<DisconnectDialog { ...pluginsProps } connectedUser={ { ID: 7, login: 'me' } } />
				);

				await user.click( screen.getByRole( 'button', { name: 'Deactivate' } ) );
				await user.click( screen.getByRole( 'radio', { name: "It's buggy." } ) );
				await user.click( screen.getByRole( 'button', { name: 'Submit and deactivate' } ) );

				await act( async () => {
					jest.advanceTimersByTime( 4999 );
				} );
				expect( deactivate ).not.toHaveBeenCalled();

				await act( async () => {
					jest.advanceTimersByTime( 1 );
				} );
				expect( deactivate ).toHaveBeenCalledTimes( 1 );
			} finally {
				jest.useRealTimers();
			}
		} );

		it( 'uses the proxy before the user data loads when the server says the current user is connected', async () => {
			const user = userEvent.setup();
			renderInOwnStore( <DisconnectDialog { ...pluginsProps } isCurrentUserConnected /> );

			await user.click( screen.getByRole( 'button', { name: 'Deactivate' } ) );
			await user.click( screen.getByRole( 'radio', { name: "It's buggy." } ) );
			await user.click( screen.getByRole( 'button', { name: 'Submit and deactivate' } ) );

			await waitFor( () => expect( deactivate ).toHaveBeenCalled() );
			expect( mockSubmitSurvey ).toHaveBeenCalled();
			expect( mockFetch ).not.toHaveBeenCalled();
		} );

		it( 'ignores Skip while an answer is being sent, then deactivates once', async () => {
			jest.useFakeTimers();
			try {
				mockSubmitSurvey.mockReturnValueOnce( new Promise( () => {} ) );
				const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
				renderInOwnStore(
					<DisconnectDialog { ...pluginsProps } connectedUser={ { ID: 7, login: 'me' } } />
				);

				await user.click( screen.getByRole( 'button', { name: 'Deactivate' } ) );
				await user.click( screen.getByRole( 'radio', { name: "It's buggy." } ) );
				await user.click( screen.getByRole( 'button', { name: 'Submit and deactivate' } ) );
				await user.click( screen.getByRole( 'link', { name: 'Skip and deactivate' } ) );
				expect( deactivate ).not.toHaveBeenCalled();

				await act( async () => {
					jest.advanceTimersByTime( 5000 );
				} );
				expect( deactivate ).toHaveBeenCalledTimes( 1 );
			} finally {
				jest.useRealTimers();
			}
		} );

		it( 'deactivates without sending anything when the survey is skipped', async () => {
			const user = userEvent.setup();
			renderInOwnStore( <DisconnectDialog { ...pluginsProps } hasConnectedUser={ false } /> );

			await user.click( screen.getByRole( 'button', { name: 'Deactivate' } ) );
			await user.click( screen.getByRole( 'link', { name: 'Skip and deactivate' } ) );

			expect( deactivate ).toHaveBeenCalledTimes( 1 );
			expect( mockFetch ).not.toHaveBeenCalled();
			expect( mockSubmitSurvey ).not.toHaveBeenCalled();
		} );

		it( 'deactivates right away when another user is connected but the current user is not', async () => {
			const user = userEvent.setup();
			renderInOwnStore( <DisconnectDialog { ...pluginsProps } /> );

			await user.click( screen.getByRole( 'button', { name: 'Deactivate' } ) );

			expect( deactivate ).toHaveBeenCalledTimes( 1 );
			expect(
				screen.queryByRole( 'button', { name: 'Submit and deactivate' } )
			).not.toBeInTheDocument();
		} );

		it( 'deactivates right away when there is no site ID', async () => {
			const user = userEvent.setup();
			renderInOwnStore(
				<DisconnectDialog
					{ ...pluginsProps }
					connectedSiteId={ undefined }
					hasConnectedUser={ false }
				/>
			);

			await user.click( screen.getByRole( 'button', { name: 'Deactivate' } ) );

			expect( deactivate ).toHaveBeenCalledTimes( 1 );
		} );
	} );

	describe( 'after disconnecting from the dashboard', () => {
		const dashboardProps = {
			...testProps,
			connectedSiteId: 123,
			connectedUser: { ID: 7, login: 'me' },
		};

		/**
		 * Disconnect, open the survey, and submit an answer.
		 *
		 * @param {ReturnType<typeof userEvent.setup>} user - The user-event instance.
		 */
		const submitAnswer = async ( user: ReturnType< typeof userEvent.setup > ) => {
			mockDisconnectSite.mockResolvedValueOnce( undefined );
			await user.click( screen.getByRole( 'button', { name: 'Disconnect' } ) );
			await user.click( await screen.findByRole( 'button', { name: 'Help us improve' } ) );
			await user.click( screen.getByRole( 'radio', { name: "It's buggy." } ) );
			await user.click( screen.getByRole( 'button', { name: 'Submit Feedback' } ) );
		};

		it( 'sends the answer with the user ID and thanks the user', async () => {
			const user = userEvent.setup();
			renderInOwnStore( <DisconnectDialog { ...dashboardProps } /> );

			await submitAnswer( user );

			await expect( screen.findByText( 'Thank you!' ) ).resolves.toBeInTheDocument();
			expect( JSON.parse( mockFetch.mock.calls[ 0 ][ 1 ].body as string ) ).toEqual( {
				site_id: 123,
				user_id: 7,
				survey_id: 'jetpack-plugin-disconnect',
				survey_responses: { 'why-cancel': { response: 'buggy', text: null } },
			} );
			expect( mockSubmitSurvey ).not.toHaveBeenCalled();
		} );

		it( 'offers no survey when showSurvey is false', async () => {
			mockDisconnectSite.mockResolvedValueOnce( undefined );
			const user = userEvent.setup();
			renderInOwnStore( <DisconnectDialog { ...dashboardProps } showSurvey={ false } /> );

			await user.click( screen.getByRole( 'button', { name: 'Disconnect' } ) );

			await expect(
				screen.findByRole( 'button', { name: 'Back to my website' } )
			).resolves.toBeInTheDocument();
			expect( screen.queryByRole( 'button', { name: 'Help us improve' } ) ).not.toBeInTheDocument();
		} );

		it( 'still thanks the user when the submission fails', async () => {
			mockFetch.mockRejectedValueOnce( new Error( 'offline' ) );
			const user = userEvent.setup();
			renderInOwnStore( <DisconnectDialog { ...dashboardProps } /> );

			await submitAnswer( user );

			await expect( screen.findByText( 'Thank you!' ) ).resolves.toBeInTheDocument();
		} );
	} );
} );
