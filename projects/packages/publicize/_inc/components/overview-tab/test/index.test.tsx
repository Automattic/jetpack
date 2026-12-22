import { currentUserCan } from '@automattic/jetpack-script-data';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useSelect } from '@wordpress/data';
import OverviewTab from '..';

// Avoid pulling the real social store (and its @wordpress/editor imports)
// into the test.
jest.mock( '../../../social-store', () => ( { store: 'jetpack-social' } ) );

// Stub the heavy children so this test isolates OverviewTab's gating — what
// renders for admins vs non-admins.
jest.mock( '../traffic-chart-card', () => () => <div data-testid="traffic-chart-card" /> );
jest.mock( '../../engagement/engagement-overview-card', () => () => (
	<div data-testid="engagement-overview-card" />
) );
jest.mock( '../../engagement/use-open-engagement-tab', () => () => jest.fn() );
jest.mock( '../../settings-tab/publicize-inactive-empty-state', () => () => (
	<div data-testid="turn-on-social" />
) );
jest.mock( '../../connection-management', () => () => <div data-testid="connection-management" /> );
jest.mock( '../../manage-connections-modal', () => ( {
	ThemedConnectionsModal: () => <div data-testid="connections-modal" />,
} ) );
jest.mock( '../../connection-flow', () => ( {
	ConnectionFlowModal: () => <div data-testid="connection-flow-modal" />,
} ) );
jest.mock( '../../connection-flow/platform-grid', () => ( {
	PlatformGrid: ( { onSelect }: { onSelect: ( id: string ) => void } ) => (
		// eslint-disable-next-line react/jsx-no-bind -- test stand-in.
		<button value="facebook" onClick={ event => onSelect( event.currentTarget.value ) }>
			Facebook
		</button>
	),
} ) );
const mockRequestAccess = jest.fn();
jest.mock( '../../services/use-request-access', () => ( {
	useRequestAccess: () => mockRequestAccess,
} ) );
jest.mock( '../../services/use-supported-services', () => ( {
	useSupportedServices: () => [
		{ id: 'facebook', needsCustomInputs: false },
		{ id: 'bluesky', needsCustomInputs: true },
	],
} ) );
jest.mock( '../../services/services-list', () => ( {
	OpenServiceContext: jest.requireActual( 'react' ).createContext( null ),
} ) );

jest.mock( '@automattic/jetpack-connection/use-connection-error-notice', () => ( {
	__esModule: true,
	default: () => ( { hasConnectionError: false } ),
	ConnectionError: () => <div data-testid="connection-error" />,
} ) );

const mockOpenConnectionsModal = jest.fn();
jest.mock( '@wordpress/data', () => ( {
	useSelect: jest.fn(),
	useDispatch: () => ( {
		openConnectionsModal: mockOpenConnectionsModal,
	} ),
} ) );

jest.mock( '@automattic/jetpack-script-data', () => ( {
	currentUserCan: jest.fn(),
} ) );

const mockUseSelect = useSelect as jest.Mock;
const mockCurrentUserCan = currentUserCan as jest.Mock;

/**
 * Configure the Overview tab's inputs.
 *
 * @param overrides                - State overrides.
 * @param overrides.hasConnections - Whether the site has any social connections.
 * @param overrides.manageOptions  - Whether the current user has manage_options.
 */
function setup( { hasConnections = true, manageOptions = true } = {} ) {
	mockUseSelect.mockImplementation( ( mapSelect: ( select: unknown ) => unknown ) =>
		mapSelect( () => ( {
			getConnections: () => ( hasConnections ? [ { connection_id: '1' } ] : [] ),
		} ) )
	);
	mockCurrentUserCan.mockImplementation( cap =>
		cap === 'manage_options' ? manageOptions : false
	);
}

afterEach( () => {
	jest.clearAllMocks();
} );

describe( 'OverviewTab', () => {
	it( 'offers to turn auto-sharing on, and keeps the reader card, while it is off', () => {
		setup( { hasConnections: true, manageOptions: true } );

		render( <OverviewTab socialOff /> );

		expect( screen.getByTestId( 'turn-on-social' ) ).toBeInTheDocument();
		expect( screen.getByTestId( 'engagement-overview-card' ) ).toBeInTheDocument();
		expect( screen.queryByTestId( 'connection-management' ) ).not.toBeInTheDocument();
	} );

	it( 'shows the traffic chart to admins that have connections', () => {
		setup( { hasConnections: true, manageOptions: true } );

		render( <OverviewTab /> );

		expect( screen.getByTestId( 'traffic-chart-card' ) ).toBeInTheDocument();
		expect( screen.getByTestId( 'connection-management' ) ).toBeInTheDocument();
	} );

	it( 'hides the traffic chart from non-admins but keeps connection management', () => {
		setup( { hasConnections: true, manageOptions: false } );

		render( <OverviewTab /> );

		expect( screen.queryByTestId( 'traffic-chart-card' ) ).not.toBeInTheDocument();
		expect( screen.getByTestId( 'connection-management' ) ).toBeInTheDocument();
	} );

	it( 'starts signing in to the platform picked from the empty state', async () => {
		setup( { hasConnections: false } );

		render( <OverviewTab /> );
		await userEvent.click( screen.getByRole( 'button', { name: 'Facebook' } ) );

		expect( mockOpenConnectionsModal ).toHaveBeenCalled();
		expect( mockRequestAccess ).toHaveBeenCalledWith( expect.any( FormData ), {
			service: expect.objectContaining( { id: 'facebook' } ),
		} );
	} );
} );
