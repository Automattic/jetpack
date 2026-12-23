import '@testing-library/jest-dom';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import {
	QUERY_GET_JETPACK_MANAGE_DATA_KEY,
	QUERY_MAIN_FEATURES_KEY,
	QUERY_PRODUCT_BY_OWNERSHIP_KEY,
	QUERY_PRODUCT_KEY,
	QUERY_RED_BUBBLE_ALERTS_KEY,
} from '../../../data/constants';
import { useConnectionState } from '../../../hooks/use-connection-state';
import useMyJetpackConnection from '../../../hooks/use-my-jetpack-connection';
import Providers, { queryClient } from '../../../providers';
import ConnectionStatusCard from '../index';
import type { ConnectionState } from '../../../hooks/use-connection-state';

jest.mock( '@automattic/jetpack-connection', () => ( {
	...jest.requireActual( '@automattic/jetpack-connection' ),
	ManageConnectionDialog: jest.requireActual( './helpers/fake-manage-connection-dialog' )
		.FakeManageConnectionDialog,
	useConnectionErrorNotice: () => ( {
		hasConnectionError: false,
		connectionErrorMessage: '',
		errorGroups: [],
		showSupportLink: false,
		actions: [],
		restoreConnectionError: '',
	} ),
} ) );
jest.mock( '../../../hooks/use-my-jetpack-connection' );
jest.mock( '../../../hooks/use-connection-state', () => ( {
	...jest.requireActual( '../../../hooks/use-connection-state' ),
	useConnectionState: jest.fn(),
} ) );
jest.mock( '../../../data/products/use-all-products', () => ( {
	useAllProducts: () => ( { data: {}, isLoading: false, isError: false } ),
} ) );

const mockUseMyJetpackConnection = jest.mocked( useMyJetpackConnection );
const mockUseConnectionState = jest.mocked( useConnectionState );

const connected: ConnectionState = {
	id: 'connected',
	label: 'Site and account connected',
	status: 'success',
	manageConnection: null,
};

const setViewer = ( isUserConnected: boolean ) => {
	// Only the fields the card reads; the hook's full return type is much wider.
	mockUseMyJetpackConnection.mockReturnValue( {
		isRegistered: true,
		isUserConnected,
		hasConnectedOwner: true,
		userConnectionData: { currentUser: { isMaster: false } },
	} as ReturnType< typeof useMyJetpackConnection > );
	mockUseConnectionState.mockReturnValue(
		isUserConnected ? connected : { ...connected, id: 'site-connected', label: 'Site connected' }
	);
};

const unlinkFromHeading = async ( onUnlinked = jest.fn() ) => {
	render(
		<Providers>
			<ConnectionStatusCard apiRoot="" apiNonce="" onUnlinked={ onUnlinked } />
		</Providers>
	);
	await userEvent.click( screen.getByRole( 'button', { name: /Site and account connected/ } ) );
	setViewer( false );
	await userEvent.click( screen.getByRole( 'button', { name: 'Unlink' } ) );
};

beforeEach( () => {
	// Providers shares one client, and cached products would change how they refresh.
	queryClient.clear();
	// Partial page and script data: just what the card and canManageConnection read.
	window.myJetpackInitialState = {
		lifecycleStats: { brokenModules: { needs_site_connection: [], needs_user_connection: [] } },
	} as unknown as typeof window.myJetpackInitialState;
	global.JetpackScriptData = {
		site: { host: 'standard' },
		user: { current_user: { capabilities: {} } },
	} as unknown as typeof global.JetpackScriptData;
	setViewer( true );
} );

afterEach( () => {
	jest.restoreAllMocks();
} );

describe( 'ConnectionStatusCard after the viewer unlinks their account', () => {
	it( 'reads again what depends on the account, then tells the host', async () => {
		const invalidateQueries = jest.spyOn( queryClient, 'invalidateQueries' );
		const onUnlinked = jest.fn();

		await unlinkFromHeading( onUnlinked );

		expect( invalidateQueries.mock.calls.map( ( [ filters ] ) => filters?.queryKey ) ).toEqual( [
			[ QUERY_PRODUCT_KEY ],
			[ QUERY_PRODUCT_BY_OWNERSHIP_KEY ],
			[ QUERY_RED_BUBBLE_ALERTS_KEY ],
			QUERY_MAIN_FEATURES_KEY,
			[ QUERY_GET_JETPACK_MANAGE_DATA_KEY ],
		] );
		expect( invalidateQueries ).toHaveBeenCalledWith( {
			queryKey: [ QUERY_GET_JETPACK_MANAGE_DATA_KEY ],
			refetchType: 'all',
		} );
		expect( onUnlinked ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'focuses the card title when the control that opened the dialog is now disabled', async () => {
		await unlinkFromHeading();

		expect( screen.getByRole( 'button', { name: /Site connected/ } ) ).toBeDisabled();
		expect( screen.getByRole( 'heading', { name: 'Connection' } ) ).toHaveFocus();
	} );
} );
