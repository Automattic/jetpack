import { jest } from '@jest/globals';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createReduxStore, createRegistry, RegistryProvider } from '@wordpress/data';

// ESM test: static jest.mock does not work under --experimental-vm-modules, so mock the modules
// with unstable_mockModule (must run before the dynamic import of the component below).
const mockDisconnectSite = jest.fn< () => Promise< unknown > >();
const mockSubmitSurvey = jest.fn< ( data: unknown ) => Promise< unknown > >();
const mockInitialize = jest.fn();
const mockFetch = jest.fn< typeof fetch >();
const originalFetch = globalThis.fetch;

jest.unstable_mockModule( '@automattic/jetpack-api', () => ( {
	__esModule: true,
	default: {
		setApiRoot: jest.fn(),
		setApiNonce: jest.fn(),
		disconnectSite: mockDisconnectSite,
		submitSurvey: mockSubmitSurvey,
	},
} ) );

jest.unstable_mockModule( '@automattic/jetpack-analytics', () => ( {
	__esModule: true,
	default: { tracks: { recordEvent: jest.fn() }, initialize: mockInitialize },
} ) );

const VIEWER_STATE = {
	connectionStatus: { isRegistered: true, isUserConnected: true },
	userConnectionData: {
		currentUser: {
			isConnected: true,
			blogId: 123,
			wpcomUser: { ID: 7, login: 'me' },
			permissions: { connect: true },
		},
	},
};

// Own file because the store fixes the viewer when `state/store` is first evaluated.
window.JP_CONNECTION_INITIAL_STATE = VIEWER_STATE as typeof window.JP_CONNECTION_INITIAL_STATE;

const { default: DisconnectDialog } = await import( '../index' );
const { STORE_ID, storeConfig } = await import( '../../../state/store' );

describe( 'DisconnectDialog, with the viewer in the store', () => {
	const testProps = {
		apiNonce: 'test-nonce',
		apiRoot: 'https://example.org/wp-json/',
		isOpen: true,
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

	it( 'identifies the store viewer to Tracks over the deprecated prop', () => {
		render( <DisconnectDialog { ...testProps } connectedUser={ { ID: 99, login: 'stale' } } /> );

		expect( mockInitialize ).toHaveBeenCalledWith( 7, 'me' );
		expect( mockInitialize ).not.toHaveBeenCalledWith( 99, 'stale' );
	} );

	it( 'sends the plugins page survey through the proxy for the store viewer', async () => {
		mockSubmitSurvey.mockResolvedValueOnce( { success: true } );
		const deactivate = jest.fn();
		const user = userEvent.setup();
		render(
			<DisconnectDialog
				{ ...testProps }
				context="plugins"
				connectedSiteId={ 123 }
				pluginScreenDisconnectCallback={ deactivate }
			/>
		);

		await user.click( screen.getByRole( 'button', { name: 'Deactivate' } ) );
		await user.click( screen.getByRole( 'radio', { name: "It's buggy." } ) );
		await user.click( screen.getByRole( 'button', { name: 'Submit and deactivate' } ) );

		await waitFor( () => expect( deactivate ).toHaveBeenCalled() );
		expect( mockSubmitSurvey ).toHaveBeenCalledWith( expect.objectContaining( { site_id: 123 } ) );
		expect( mockFetch ).not.toHaveBeenCalled();
	} );

	it( 'offers no survey to a host that passes neither a site ID nor showSurvey', async () => {
		mockDisconnectSite.mockResolvedValueOnce( undefined );
		const registry = createRegistry();
		registry.register(
			createReduxStore( STORE_ID, { ...storeConfig, initialState: VIEWER_STATE } )
		);
		const user = userEvent.setup();
		render(
			<RegistryProvider value={ registry }>
				<DisconnectDialog { ...testProps } />
			</RegistryProvider>
		);

		await user.click( screen.getByRole( 'button', { name: 'Disconnect' } ) );

		await expect(
			screen.findByRole( 'button', { name: 'Back to my website' } )
		).resolves.toBeInTheDocument();
		expect( screen.queryByRole( 'button', { name: 'Help us improve' } ) ).not.toBeInTheDocument();
	} );

	// Runs last: the disconnect clears the viewer from the store for the rest of this file.
	it( 'sends the survey for the viewer and site the disconnect cleared from the store', async () => {
		mockDisconnectSite.mockResolvedValueOnce( undefined );
		const user = userEvent.setup();
		render( <DisconnectDialog { ...testProps } showSurvey /> );

		await user.click( screen.getByRole( 'button', { name: 'Disconnect' } ) );
		await user.click( await screen.findByRole( 'button', { name: 'Help us improve' } ) );
		await user.click( screen.getByRole( 'radio', { name: "It's buggy." } ) );
		await user.click( screen.getByRole( 'button', { name: 'Submit Feedback' } ) );

		await expect( screen.findByText( 'Thank you!' ) ).resolves.toBeInTheDocument();
		expect( JSON.parse( mockFetch.mock.calls[ 0 ][ 1 ].body as string ) ).toEqual( {
			site_id: 123,
			user_id: 7,
			survey_id: 'jetpack-plugin-disconnect',
			survey_responses: { 'why-cancel': { response: 'buggy', text: null } },
		} );
	} );
} );
