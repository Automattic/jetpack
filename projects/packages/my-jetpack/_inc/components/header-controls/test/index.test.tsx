import { store as modulesStore } from '@automattic/jetpack-shared-stores';
import '@testing-library/jest-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, render as rtlRender, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
import { dispatch, resolveSelect } from '@wordpress/data';
import { useCallback } from 'react';
import HeaderControls, { getHeaderControls } from '../';
import {
	QUERY_AI_USAGE_KEY,
	QUERY_PURCHASES_KEY,
	REST_API_AI_USAGE_ENDPOINT,
	REST_API_SITE_PURCHASES_ENDPOINT,
} from '../../../data/constants';
import useActivatePlugins from '../../../data/products/use-activate-plugins';
import { getSimpleQueryKey } from '../../../data/use-simple-query';
import useAnalytics from '../../../hooks/use-analytics';
import { useConnectionState } from '../../../hooks/use-connection-state';
import useMyJetpackConnection from '../../../hooks/use-my-jetpack-connection';
import { AI_USAGE_CHANGE_EVENT, getHeaderControlsSlot } from '../slot';
import type { ConnectionState } from '../../../hooks/use-connection-state';
import type { ReactElement } from 'react';

jest.mock( '@wordpress/api-fetch' );
jest.mock( '../../../hooks/use-connection-state' );
jest.mock( '../../../hooks/use-my-jetpack-connection' );
jest.mock( '../../../data/notices/use-fetching-error-notice', () => ( {
	useFetchingErrorNotice: jest.fn(),
} ) );
let mockIsWpcomPlatformSite = false;
jest.mock( '@automattic/jetpack-script-data', () => ( {
	getMyJetpackUrl: ( section = '' ) => `admin.php?page=my-jetpack${ section }`,
	isWpcomPlatformSite: () => mockIsWpcomPlatformSite,
	isSimpleSite: () => false,
} ) );
const mockRestoreConnectionError = { current: '' };
const mockManageConnectionDialog = jest.fn();
const mockUseConnectionErrorNotice = jest.fn();
const mockGetUserConnectionUrl = jest.fn< string, [ unknown? ] >(
	() => 'https://example.com/connect-user'
);
let mockConnectionFromMissing = false;
jest.mock( '@automattic/jetpack-connection', () => ( {
	get CONNECTION_FROM() {
		return mockConnectionFromMissing
			? undefined
			: {
					myJetpackHeader: 'my_jetpack_header',
					myJetpackHeaderReconnect: 'my_jetpack_header_reconnect',
					myJetpackHeaderPlans: 'my_jetpack_header_plans',
				};
	},
	ConnectionErrorDetails: () => null,
	getReconnectErrorMessage: ( error: string ) =>
		`There was an error reconnecting Jetpack. Error: ${ error }`,
	getUserConnectionUrl: ( options?: unknown ) => mockGetUserConnectionUrl( options ),
	ManageConnectionDialog: ( props: { isOpen: boolean; onClose: () => void } ) => {
		mockManageConnectionDialog( props );
		return props.isOpen ? (
			<button type="button" onClick={ props.onClose }>
				Close dialog
			</button>
		) : null;
	},
	useConnectionErrorNotice: ( args: unknown ) => {
		mockUseConnectionErrorNotice( args );
		return {
			actions: [ { label: 'Restore connection', onClick: jest.fn() } ],
			errorGroups: [],
			showSupportLink: false,
			connectionErrorMessage: '',
			restoreConnectionError: mockRestoreConnectionError.current,
		};
	},
} ) );

const render = ( ui: ReactElement, queryClient = new QueryClient() ) =>
	rtlRender( ui, {
		wrapper: ( { children } ) => (
			<QueryClientProvider client={ queryClient }>{ children }</QueryClientProvider>
		),
	} );

const mockApiFetch = apiFetch as jest.MockedFunction< typeof apiFetch >;
const purchasesRequests = () =>
	mockApiFetch.mock.calls.filter(
		( [ options ] ) => options.path === REST_API_SITE_PURCHASES_ENDPOINT
	);
const mockUseMyJetpackConnection = useMyJetpackConnection as jest.MockedFunction<
	typeof useMyJetpackConnection
>;
const mockRecordEvent = jest.fn();
const mockUseAnalytics = useAnalytics as jest.MockedFunction< typeof useAnalytics >;
const mockUseConnectionState = useConnectionState as jest.MockedFunction<
	typeof useConnectionState
>;
const stateWith = ( overrides: Partial< ConnectionState > ): ConnectionState => ( {
	id: 'connected',
	label: 'Site and account connected',
	status: 'success',
	manageConnection: null,
	...overrides,
} );

const setPageState = ( myJetpackFlags: Record< string, boolean > = {} ) => {
	window.myJetpackInitialState = {
		userIsAdmin: false,
		isJetpackPluginActive: true,
		myJetpackFlags,
	} as unknown as typeof window.myJetpackInitialState;
};

const mockAiUsage = (
	usage: object,
	{
		isUserConnected = true,
		hostAllowsAi = true,
		aiHeldOff = false,
		aiForcedOff = false,
		showAiModuleToggle = false,
	} = {}
) => {
	setPageState( { hostAllowsAi, aiHeldOff, aiForcedOff, showAiModuleToggle } );
	mockUseMyJetpackConnection.mockReturnValue( {
		isSiteConnected: true,
		isUserConnected,
		userConnectionData: {},
	} as ReturnType< typeof useMyJetpackConnection > );
	mockApiFetch.mockImplementation( ( { path } ) =>
		Promise.resolve( path === REST_API_AI_USAGE_ENDPOINT ? usage : [] )
	);
};

const openControl = async () => {
	await userEvent.click( screen.getByRole( 'button', { name: /^Jetpack Connection:/ } ) );
	return screen.findByRole( 'dialog' );
};

const paidUsage = ( period: object, isOverLimit = false ) => ( {
	'current-tier': { value: 1, limit: 999999999 },
	'is-over-limit': isOverLimit,
	'usage-period': { 'next-start': '2027-01-01 00:00:00', ...period },
} );

const sentUsage = jest.fn();
window.addEventListener( AI_USAGE_CHANGE_EVENT, sentUsage );
const sendUsage = ( data: object ) =>
	act( () => {
		window.dispatchEvent( new CustomEvent( AI_USAGE_CHANGE_EVENT, { detail: { data } } ) );
	} );

beforeEach( () => {
	jest.clearAllMocks();
	mockIsWpcomPlatformSite = false;
	setPageState();
	mockApiFetch.mockResolvedValue( [] );
	mockUseAnalytics.mockReturnValue( { recordEvent: mockRecordEvent } );
	mockUseConnectionState.mockReturnValue( stateWith( {} ) );
	mockUseMyJetpackConnection.mockReturnValue( {
		isSiteConnected: true,
		userConnectionData: {},
	} as ReturnType< typeof useMyJetpackConnection > );
} );

describe( 'getHeaderControls', () => {
	it.each( [
		[ 'getHeaderControls', 'off', getHeaderControls, { headerControls: false } ],
		[
			'getHeaderControlsSlot',
			'off',
			() => getHeaderControlsSlot( 'boost' ),
			{ headerControls: false },
		],
		[ 'getHeaderControls', 'missing, as from an older My Jetpack', getHeaderControls, {} ],
	] )( '%s returns null while the flag is %s', ( _, __, getter, flags ) => {
		setPageState( flags );

		expect( getter() ).toBeNull();
	} );

	it( 'returns the controls once the flag is on, reporting My Jetpack as the page', () => {
		setPageState( { headerControls: true } );
		render( <>{ getHeaderControls() }</> );

		expect( screen.getByRole( 'button', { name: /^Jetpack Connection:/ } ) ).toBeInTheDocument();
		expect( mockUseConnectionErrorNotice ).toHaveBeenCalledWith(
			expect.objectContaining( { trackingContext: 'my-jetpack' } )
		);
	} );
} );

describe( 'HeaderControls', () => {
	it.each( [
		[ 'CONNECT_USER', 'link', 'Connect my account' ],
		[ 'CONNECT_SITE', 'link', 'Connect site' ],
		[ 'REPAIR', 'button', 'Restore connection' ],
	] as const )( 'offers the %s action', async ( action, role, name ) => {
		mockUseConnectionState.mockReturnValue( stateWith( { action, status: 'warning' } ) );
		render( <HeaderControls trackingContext="my-jetpack" /> );

		const dialog = await openControl();

		expect( dialog ).toContainElement( screen.getByRole( role, { name } ) );
	} );

	it.each( [
		[ 'connected', 'Site and account connected', 'Connected', 'Jetpack Connection: Connected' ],
		[ 'site-connected', 'Site connected', 'Connected', 'Jetpack Connection: Connected' ],
		[
			'user-not-connected',
			'Site connected',
			'Not connected',
			'Jetpack Connection: Not connected',
		],
		[ 'owner-missing', 'Site connected', 'Not connected', 'Jetpack Connection: Not connected' ],
		[
			'site-not-connected',
			'Site not connected',
			'Site not connected',
			'Jetpack Connection: Site not connected',
		],
		[
			'error',
			'Jetpack Connection error: Your account (connection owner)',
			'Jetpack Connection error: Your account (connection owner)',
			'Jetpack Connection error: Your account (connection owner)',
		],
	] as const )( 'names its button after the badge when %s', async ( id, label, badge, name ) => {
		mockUseConnectionState.mockReturnValue( stateWith( { id, label } ) );
		render( <HeaderControls trackingContext="my-jetpack" /> );

		await userEvent.click( screen.getByRole( 'button', { name } ) );
		const dialog = await screen.findByRole( 'dialog' );

		expect( dialog ).toHaveAccessibleDescription( badge );
	} );

	it.each( [
		[
			'a click',
			() => userEvent.click( screen.getByRole( 'button', { name: /^Jetpack Connection:/ } ) ),
		],
		[
			'the keyboard',
			() => {
				screen.getByRole( 'button', { name: /^Jetpack Connection:/ } ).focus();
				return userEvent.keyboard( '{Enter}' );
			},
		],
	] )( 'focuses the panel, by its title, when it opens with %s', async ( _, open ) => {
		mockUseConnectionState.mockReturnValue(
			stateWith( { id: 'user-not-connected', action: 'CONNECT_USER', status: 'warning' } )
		);
		render( <HeaderControls trackingContext="my-jetpack" /> );

		await open();
		const dialog = await screen.findByRole( 'dialog', { name: 'Jetpack Connection' } );

		await waitFor( () => expect( dialog ).toHaveFocus() );
		await userEvent.tab();
		expect( screen.getByRole( 'link', { name: 'Connect my account' } ) ).toHaveFocus();
	} );

	it( 'offers no action in Safe Mode', async () => {
		mockUseConnectionState.mockReturnValue(
			stateWith( { id: 'safe-mode', action: 'RESOLVE_SAFE_MODE', status: 'warning' } )
		);
		render( <HeaderControls trackingContext="my-jetpack" /> );

		const dialog = await openControl();

		expect( within( dialog ).queryByRole( 'button' ) ).not.toBeInTheDocument();
		expect( within( dialog ).queryByRole( 'link' ) ).not.toBeInTheDocument();
	} );

	describe.each( [
		[ 'My Jetpack', '/wp-admin/admin.php?page=my-jetpack', '#' ],
		[ "Boost's page", '/wp-admin/admin.php?page=jetpack-boost', 'admin.php?page=my-jetpack#' ],
	] )( 'on %s', ( _, page, myJetpackRoutePrefix ) => {
		const startUrl = window.location.href;
		beforeEach( () => window.history.replaceState( null, '', page ) );
		afterEach( () => window.history.replaceState( null, '', startUrl ) );

		it( 'connects the account under the header’s name, returning to this page', async () => {
			mockUseConnectionState.mockReturnValue(
				stateWith( { action: 'CONNECT_USER', status: 'warning' } )
			);
			render( <HeaderControls trackingContext="my-jetpack" /> );
			await openControl();

			expect( mockGetUserConnectionUrl ).toHaveBeenLastCalledWith( {
				from: 'my_jetpack_header',
				redirect_url: window.location.href,
				skip_pricing: true,
			} );
		} );

		it( 'opens the connection screen with the header’s name from "Connect site"', async () => {
			mockUseConnectionState.mockReturnValue(
				stateWith( { action: 'CONNECT_SITE', status: 'warning' } )
			);
			render( <HeaderControls trackingContext="my-jetpack" /> );
			await openControl();

			expect( screen.getByRole( 'link', { name: 'Connect site' } ) ).toHaveAttribute(
				'href',
				`${ myJetpackRoutePrefix }/connection?from=my_jetpack_header`
			);
		} );

		it( 'repairs under the header’s reconnect name, returning to this page', async () => {
			mockUseConnectionState.mockReturnValue( stateWith( { action: 'REPAIR', status: 'error' } ) );
			render( <HeaderControls trackingContext="my-jetpack" /> );
			window.history.replaceState( null, '', `${ page }&p=later` );
			const laterUrl = window.location.href;
			await openControl();

			expect( mockUseConnectionErrorNotice ).toHaveBeenLastCalledWith(
				expect.objectContaining( {
					reconnectFrom: 'my_jetpack_header_reconnect',
					reconnectRedirectUrl: laterUrl,
				} )
			);
		} );
	} );

	describe( 'when the shared script predates CONNECTION_FROM', () => {
		beforeEach( () => {
			mockConnectionFromMissing = true;
		} );
		afterEach( () => {
			mockConnectionFromMissing = false;
		} );

		it.each( [
			[
				'CONNECT_SITE',
				'warning',
				() =>
					expect( screen.getByRole( 'link', { name: 'Connect site' } ) ).toHaveAttribute(
						'href',
						'admin.php?page=my-jetpack#/connection'
					),
			],
			[
				'CONNECT_USER',
				'warning',
				() =>
					expect( mockGetUserConnectionUrl ).toHaveBeenLastCalledWith(
						expect.objectContaining( { from: 'my-jetpack' } )
					),
			],
			[
				'REPAIR',
				'error',
				() =>
					expect( mockUseConnectionErrorNotice ).toHaveBeenLastCalledWith(
						expect.objectContaining( { reconnectFrom: undefined } )
					),
			],
		] as const )(
			'%s falls back to the legacy name',
			async ( action, status, expectLegacyName ) => {
				mockUseConnectionState.mockReturnValue( stateWith( { action, status } ) );
				render( <HeaderControls trackingContext="my-jetpack" /> );
				await openControl();

				expectLegacyName();
			}
		);
	} );

	it( "shows why restoring the connection failed, as the Overview's card does", async () => {
		mockRestoreConnectionError.current = 'timed out';
		mockUseConnectionState.mockReturnValue(
			stateWith( { action: 'REPAIR', status: 'error', isDiagnosis: true } )
		);
		render( <HeaderControls trackingContext="my-jetpack" /> );

		const dialog = await openControl();
		mockRestoreConnectionError.current = '';

		expect(
			within( dialog ).getByText( 'There was an error reconnecting Jetpack. Error: timed out' )
		).toBeInTheDocument();
	} );

	it( 'returns focus to the control when the Manage connection dialog closes', async () => {
		mockUseConnectionState.mockReturnValue( stateWith( { manageConnection: { type: 'dialog' } } ) );
		render( <HeaderControls trackingContext="my-jetpack" /> );

		const dialog = await openControl();
		await userEvent.click( within( dialog ).getByRole( 'button', { name: 'Manage connection' } ) );
		await userEvent.click( await screen.findByRole( 'button', { name: 'Close dialog' } ) );

		await waitFor( () =>
			expect( screen.getByRole( 'button', { name: /^Jetpack Connection:/ } ) ).toHaveFocus()
		);
	} );

	it( "tags its connection Tracks events with the host page and the header's placement", async () => {
		mockUseConnectionState.mockReturnValue( stateWith( { manageConnection: { type: 'dialog' } } ) );
		render( <HeaderControls trackingContext="boost" /> );

		const dialog = await openControl();
		await userEvent.click( within( dialog ).getByRole( 'button', { name: 'Manage connection' } ) );

		expect( mockUseConnectionErrorNotice ).toHaveBeenCalledWith(
			expect.objectContaining( {
				trackingCallback: expect.any( Function ),
				trackingContext: 'boost',
				trackingPlacement: 'header',
			} )
		);
		expect( mockManageConnectionDialog ).toHaveBeenCalledWith(
			expect.objectContaining( { isOpen: true, context: 'boost', placement: 'header' } )
		);
	} );

	it.each( [
		[ 'Connect my account', 'link', { action: 'CONNECT_USER' }, 'connect_user' ],
		[ 'Connect site', 'link', { action: 'CONNECT_SITE' }, 'connect_site' ],
		[
			'Manage connection',
			'link',
			{ manageConnection: { type: 'link', url: 'https://example.com/connectors' } },
			'manage_connection',
		],
		[
			'Manage connection',
			'button',
			{ manageConnection: { type: 'dialog' } },
			'manage_connection',
		],
	] as const )(
		'records opening the control and "%s" (%s) with the host page and connection state',
		async ( name, role, overrides, action ) => {
			mockUseConnectionState.mockReturnValue(
				stateWith( { id: 'user-not-connected', status: 'warning', ...overrides } )
			);
			render( <HeaderControls trackingContext="boost" /> );
			const properties = { context: 'boost', connection_state: 'user-not-connected' };

			const dialog = await openControl();

			expect( mockRecordEvent ).toHaveBeenCalledWith(
				'jetpack_myjetpack_header_connection_open',
				properties
			);

			const control = within( dialog ).getByRole( role, { name } );
			control.addEventListener( 'click', event => event.preventDefault() );
			await userEvent.click( control );

			expect( mockRecordEvent ).toHaveBeenCalledWith(
				'jetpack_myjetpack_header_connection_action_click',
				{ ...properties, action }
			);
		}
	);

	it( 'records each open of the control, but not its close', async () => {
		render( <HeaderControls trackingContext="my-jetpack" /> );

		await openControl();
		await userEvent.keyboard( '{Escape}' );
		await waitFor( () => expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument() );
		await openControl();

		const opens = mockRecordEvent.mock.calls.filter(
			( [ event ] ) => event === 'jetpack_myjetpack_header_connection_open'
		);
		expect( opens ).toHaveLength( 2 );
	} );

	it.each( [
		[
			'the free plan with a fifth left',
			{ 'current-tier': { value: 0 }, 'requests-count': 16, 'requests-limit': 20 },
			[ 'Available AI requests', '4 of 20' ],
			4,
			20,
			'warning',
		],
		[
			'the free plan just above a fifth left',
			{ 'current-tier': { value: 0 }, 'requests-count': 15, 'requests-limit': 20 },
			[ '5 of 20' ],
			5,
			20,
			'success',
		],
		[
			'the free plan with none left',
			{ 'current-tier': { value: 0 }, 'requests-count': 20, 'requests-limit': 20 },
			[ '0 of 20', 'No free requests left' ],
			0,
			20,
			'warning',
		],
		[
			'a tiered plan',
			{
				'current-tier': { value: 1000, limit: 1000 },
				'requests-count': 5000,
				'usage-period': { 'requests-count': 132, 'next-start': '2027-01-01 00:00:00' },
			},
			[ '868 of 1,000', 'Resets Jan 1' ],
			868,
			1000,
			'success',
		],
		[
			'a tiered plan whose reset date carries an offset',
			{
				'current-tier': { value: 1000, limit: 1000 },
				'usage-period': { 'requests-count': 132, 'next-start': '2027-01-01T00:00:00Z' },
			},
			[ 'Resets Jan 1' ],
			868,
			1000,
			'success',
		],
		[
			'a tiered plan at its limit',
			{
				'current-tier': { value: 1000, limit: 1000 },
				'usage-period': { 'requests-count': 1000, 'next-start': '2027-01-01 00:00:00' },
			},
			[ '0 of 1,000', 'Limit reached · resets Jan 1' ],
			0,
			1000,
			'warning',
		],
	] )( 'meters the AI requests of %s', async ( _, usage, lines, available, limit, tone ) => {
		mockAiUsage( usage );
		render( <HeaderControls trackingContext="my-jetpack" /> );

		const dialog = await openControl();

		for ( const line of lines ) {
			await expect( within( dialog ).findByText( line ) ).resolves.toBeInTheDocument();
		}
		expect( within( dialog ).queryByRole( 'meter' ) ).not.toBeInTheDocument();
		const meter = within( dialog ).getByRole( 'meter', { hidden: true } );
		expect( meter ).toHaveValue( available );
		expect( meter ).toHaveAttribute( 'aria-valuemax', String( limit ) );
		// eslint-disable-next-line testing-library/no-node-access -- The fill has no role or text; its tone is only in its class.
		expect( meter.querySelector( `[class*="__is-${ tone }"]` ) ).not.toBeNull();
	} );

	it.each( [
		[
			'the free plan',
			{ 'current-tier': { value: 0 }, 'requests-count': 17, 'requests-limit': 20 },
			[ '3 of 20' ],
			true,
		],
		[
			'a paid plan well under the limit',
			paidUsage( { 'requests-count': 400, 'fair-usage-limit': 500 } ),
			[ 'Available AI requests', '100 of 500', 'Resets Jan 1' ],
			false,
		],
		[
			'a paid plan that the server says is over the limit',
			paidUsage( { 'requests-count': 2990, 'fair-usage-limit': 3000 }, true ),
			[ '0 of 3,000', 'Limit reached · resets Jan 1' ],
			false,
		],
	] )(
		'shows an admin the AI requests of %s, offering more only on the free plan',
		async ( _, usage, lines, offersMore ) => {
			mockAiUsage( usage );
			Object.assign( window.myJetpackInitialState, {
				userIsAdmin: true,
				lifecycleStats: { isSiteConnected: true, isUserConnected: true },
			} );
			render( <HeaderControls trackingContext="my-jetpack" /> );

			const dialog = await openControl();

			for ( const line of lines ) {
				await expect( within( dialog ).findByText( line ) ).resolves.toBeInTheDocument();
			}
			expect( !! within( dialog ).queryByRole( 'link', { name: 'Get more requests' } ) ).toBe(
				offersMore
			);
		}
	);

	it.each( [
		[ 'whose response leaves out its limit', paidUsage( { 'requests-count': 1240 } ), false ],
		[
			'over a limit its response leaves out',
			paidUsage( { 'requests-count': 3000 }, true ),
			false,
		],
		[ 'on WordPress.com', paidUsage( { 'requests-count': 1240, 'fair-usage-limit': 3000 } ), true ],
	] )( 'shows no AI requests for a paid plan %s', async ( _, usage, isWpcomPlatformSite ) => {
		mockIsWpcomPlatformSite = isWpcomPlatformSite;
		mockAiUsage( usage );
		render( <HeaderControls trackingContext="my-jetpack" /> );

		const dialog = await openControl();
		await expect(
			within( dialog ).findByText( /Jetpack Essentials/ )
		).resolves.toBeInTheDocument();

		expect( within( dialog ).queryByText( 'Available AI requests' ) ).not.toBeInTheDocument();
	} );

	it( 'asks for AI usage again once the last answer is a minute old', async () => {
		mockAiUsage( paidUsage( { 'requests-count': 1300, 'fair-usage-limit': 3000 } ) );
		const queryClient = new QueryClient();
		queryClient.setQueryData(
			getSimpleQueryKey( {
				name: QUERY_AI_USAGE_KEY,
				query: { path: REST_API_AI_USAGE_ENDPOINT },
			} ),
			paidUsage( { 'requests-count': 1240, 'fair-usage-limit': 3000 } ),
			{ updatedAt: Date.now() - 61_000 }
		);
		render( <HeaderControls trackingContext="my-jetpack" />, queryClient );

		const dialog = await openControl();

		await expect( within( dialog ).findByText( '1,700 of 3,000' ) ).resolves.toBeInTheDocument();
	} );

	it( 'sends the AI usage it loads to the rest of the page', async () => {
		const usage = paidUsage( { 'requests-count': 1240, 'fair-usage-limit': 3000 } );
		mockAiUsage( usage );
		render( <HeaderControls trackingContext="my-jetpack" /> );

		await openControl();

		await waitFor( () => expect( sentUsage ).toHaveBeenCalledTimes( 1 ) );
		expect( sentUsage.mock.calls[ 0 ][ 0 ].detail ).toEqual( { data: usage } );
	} );

	it( 'shows the AI usage another view sent without asking again, and does not send it on', async () => {
		mockAiUsage( paidUsage( { 'requests-count': 1240, 'fair-usage-limit': 3000 } ) );
		render( <HeaderControls trackingContext="my-jetpack" /> );

		await sendUsage( paidUsage( { 'requests-count': 1300, 'fair-usage-limit': 3000 } ) );
		const dialog = await openControl();

		await expect( within( dialog ).findByText( '1,700 of 3,000' ) ).resolves.toBeInTheDocument();
		expect( mockApiFetch ).not.toHaveBeenCalledWith(
			expect.objectContaining( { path: REST_API_AI_USAGE_ENDPOINT } )
		);
		expect( sentUsage ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'keeps the AI usage another view sent over its own older answer that lands later', async () => {
		let respond: ( usage: unknown ) => void = () => {};
		mockAiUsage( {} );
		mockApiFetch.mockImplementation( ( { path } ) =>
			path === REST_API_AI_USAGE_ENDPOINT
				? new Promise( resolve => ( respond = resolve ) )
				: Promise.resolve( [] )
		);
		render( <HeaderControls trackingContext="my-jetpack" /> );

		const dialog = await openControl();
		await waitFor( () =>
			expect( mockApiFetch ).toHaveBeenCalledWith(
				expect.objectContaining( { path: REST_API_AI_USAGE_ENDPOINT } )
			)
		);
		await sendUsage( paidUsage( { 'requests-count': 1300, 'fair-usage-limit': 3000 } ) );
		await expect( within( dialog ).findByText( '1,700 of 3,000' ) ).resolves.toBeInTheDocument();
		await act( async () => {
			respond( paidUsage( { 'requests-count': 1240, 'fair-usage-limit': 3000 } ) );
			await new Promise( resolve => setTimeout( resolve, 0 ) );
		} );

		expect( within( dialog ).queryByText( '1,760 of 3,000' ) ).not.toBeInTheDocument();
		expect( within( dialog ).getByText( '1,700 of 3,000' ) ).toBeInTheDocument();
		expect( sentUsage ).toHaveBeenCalledTimes( 1 );
	} );

	it.each( [
		[ 'a user whose account is not connected', { isUserConnected: false } ],
		[ 'a host that turns AI off', { hostAllowsAi: false } ],
		[ 'a site where AI is held off', { aiHeldOff: true } ],
	] )( 'neither requests nor shows AI usage for %s', async ( _, gates ) => {
		const usage = { 'current-tier': { value: 0 }, 'requests-count': 17, 'requests-limit': 20 };
		mockAiUsage( usage, gates );
		render( <HeaderControls trackingContext="my-jetpack" /> );

		await sendUsage( usage );
		const dialog = await openControl();
		await expect(
			within( dialog ).findByText( /Jetpack Essentials/ )
		).resolves.toBeInTheDocument();

		expect( mockApiFetch ).not.toHaveBeenCalledWith(
			expect.objectContaining( { path: REST_API_AI_USAGE_ENDPOINT } )
		);
		expect( within( dialog ).queryByText( 'Available AI requests' ) ).not.toBeInTheDocument();
	} );

	describe( 'with the module list other views load', () => {
		const MODULES_PATH = '/jetpack/v4/module/all';
		const usage = { 'current-tier': { value: 0 }, 'requests-count': 17, 'requests-limit': 20 };
		const mockModules = ( modules: object ) =>
			mockApiFetch.mockImplementation( ( { path } ) => {
				if ( path === MODULES_PATH ) {
					return Promise.resolve( modules );
				}
				return Promise.resolve( path === REST_API_AI_USAGE_ENDPOINT ? usage : [] );
			} );
		const loadModules = ( modules: object ) => {
			mockModules( modules );
			return act( () => resolveSelect( modulesStore ).getJetpackModules() );
		};
		const switchAi = ( active: boolean ) => {
			mockModules( { ai: { activated: active } } );
			return act( () =>
				dispatch( modulesStore ).updateJetpackModuleStatus( { name: 'ai', active } )
			);
		};

		// The store outlives a test, so the next one starts with the list not loaded.
		afterEach( () =>
			act( () => {
				dispatch( modulesStore ).invalidateResolution( 'getJetpackModules', [] );
			} )
		);

		it( 'follows the AI switch in the list, which it never asks for itself', async () => {
			mockAiUsage( usage, { showAiModuleToggle: true } );
			render( <HeaderControls trackingContext="my-jetpack" /> );

			const dialog = await openControl();
			await expect(
				within( dialog ).findByText( 'Available AI requests' )
			).resolves.toBeInTheDocument();
			expect( mockApiFetch ).not.toHaveBeenCalledWith(
				expect.objectContaining( { path: MODULES_PATH } )
			);

			await loadModules( { ai: { activated: false } } );
			expect( within( dialog ).queryByText( 'Available AI requests' ) ).not.toBeInTheDocument();

			await userEvent.keyboard( '{Escape}' );
			await waitFor( () => expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument() );
			await switchAi( true );

			await expect(
				within( await openControl() ).findByText( 'Available AI requests' )
			).resolves.toBeInTheDocument();
		} );

		it( 'shows usage once an activation on the same page turns AI on', async () => {
			mockAiUsage( usage, { aiHeldOff: true, showAiModuleToggle: true } );
			window.myJetpackInitialState.products = {
				items: { 'jetpack-ai': { slug: 'jetpack-ai', is_plugin_active: true } },
			} as unknown as Window[ 'myJetpackInitialState' ][ 'products' ];
			const Activate = () => {
				const { activate } = useActivatePlugins( 'jetpack-ai' );
				return <button onClick={ useCallback( () => activate(), [ activate ] ) }>Activate</button>;
			};
			render(
				<>
					<HeaderControls trackingContext="my-jetpack" />
					<Activate />
				</>
			);
			await loadModules( { ai: { activated: false } } );

			mockModules( { ai: { activated: true } } );
			await userEvent.click( screen.getByRole( 'button', { name: 'Activate' } ) );

			await expect(
				within( await openControl() ).findByText( 'Available AI requests' )
			).resolves.toBeInTheDocument();
		} );

		it.each( [
			[
				'keeps to page data for a list that has no AI module',
				{ showAiModuleToggle: true },
				{ stats: { activated: true } },
				1,
			],
			[
				'keeps to page data for a list on a site without the switch',
				{},
				{ ai: { activated: false } },
				1,
			],
			[
				'neither requests nor shows usage for a list with AI off',
				{ showAiModuleToggle: true },
				{ ai: { activated: false } },
				0,
			],
			[
				'neither requests nor shows usage where custom code holds AI off and the list has it on',
				{ aiForcedOff: true, showAiModuleToggle: true },
				{ ai: { activated: true } },
				0,
			],
		] )( 'on first open, %s', async ( _, flags, modules, shown ) => {
			mockAiUsage( usage, flags );
			render( <HeaderControls trackingContext="my-jetpack" /> );
			await loadModules( modules );

			const dialog = await openControl();
			await expect(
				within( dialog ).findByText( /Jetpack Essentials/ )
			).resolves.toBeInTheDocument();

			await waitFor( () =>
				expect( within( dialog ).queryAllByText( 'Available AI requests' ) ).toHaveLength( shown )
			);
			expect(
				mockApiFetch.mock.calls.filter( ( [ { path } ] ) => path === REST_API_AI_USAGE_ENDPOINT )
			).toHaveLength( shown );
		} );
	} );

	it( 'loads the plan once, on first open', async () => {
		render( <HeaderControls trackingContext="my-jetpack" /> );

		expect( mockApiFetch ).not.toHaveBeenCalled();

		await openControl();
		await expect( screen.findByText( /Jetpack Essentials/ ) ).resolves.toBeInTheDocument();
		await userEvent.keyboard( '{Escape}' );
		await waitFor( () => expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument() );
		await openControl();

		expect( purchasesRequests() ).toHaveLength( 1 );
	} );

	it( 'reuses purchases the page has already loaded', async () => {
		const queryClient = new QueryClient();
		queryClient.setQueryData(
			getSimpleQueryKey( {
				name: QUERY_PURCHASES_KEY,
				query: { path: REST_API_SITE_PURCHASES_ENDPOINT },
			} ),
			[]
		);
		render( <HeaderControls trackingContext="my-jetpack" />, queryClient );

		await openControl();

		await expect( screen.findByText( /Jetpack Essentials/ ) ).resolves.toBeInTheDocument();
		expect( purchasesRequests() ).toHaveLength( 0 );
	} );

	it( "tags the plan links' Tracks events with the header and its host page", async () => {
		window.myJetpackInitialState = {
			userIsAdmin: true,
			myJetpackFlags: {},
			lifecycleStats: { isSiteConnected: true, isUserConnected: true },
		} as unknown as typeof window.myJetpackInitialState;
		mockApiFetch.mockResolvedValue( [
			{
				ID: 1,
				product_name: 'Jetpack Search',
				product_slug: 'jetpack_search',
				expiry_date: '2027-01-28T00:00:00+00:00',
				expiry_status: 'expiring',
				subscribed_date: '2025-11-05T00:00:00+00:00',
				domain: 'example.com',
			},
		] );
		render( <HeaderControls trackingContext="boost" /> );

		await openControl();
		await userEvent.click( await screen.findByRole( 'link', { name: /Manage your plan/ } ) );
		await userEvent.click( screen.getByRole( 'link', { name: /Renew/ } ) );

		expect( mockRecordEvent ).toHaveBeenCalledWith( 'jetpack_myjetpack_plans_manage_click', {
			location: 'header',
			context: 'boost',
		} );
		expect( mockRecordEvent ).toHaveBeenCalledWith( 'jetpack_myjetpack_plans_renew_click', {
			location: 'header',
			context: 'boost',
			action: 'renew',
			product_slug: 'jetpack_search',
		} );
	} );

	it( 'lists plans that need attention first and folds the rest behind a toggle', async () => {
		const plan = ( ID: number, expiry_status: string ) => ( {
			ID,
			product_name: `Plan ${ ID }`,
			product_slug: 'jetpack_search',
			expiry_date: '2027-01-28T00:00:00+00:00',
			expiry_status,
			subscribed_date: '2026-01-28T00:00:00+00:00',
			domain: 'example.com',
		} );
		mockApiFetch.mockResolvedValue( [
			plan( 1, 'active' ),
			plan( 2, 'active' ),
			plan( 3, 'active' ),
			plan( 4, 'active' ),
			plan( 5, 'expiring' ),
		] );
		render( <HeaderControls trackingContext="my-jetpack" /> );

		await openControl();
		const toggle = await screen.findByRole( 'button', { name: 'Show 2 more plans' } );
		const names = () => screen.getAllByText( /^Plan \d$/ ).map( node => node.textContent );

		expect( names() ).toEqual( [ 'Plan 5', 'Plan 1', 'Plan 2' ] );
		expect( screen.getByRole( 'link', { name: /Renew/ } ) ).toBeInTheDocument();

		await userEvent.click( toggle );

		expect( names() ).toEqual( [ 'Plan 5', 'Plan 1', 'Plan 2', 'Plan 3', 'Plan 4' ] );
	} );

	it( 'shows a golden token as never expiring, whatever its status says', async () => {
		mockApiFetch.mockResolvedValue( [
			{
				ID: 1,
				product_name: 'Jetpack Golden Token',
				product_slug: 'jetpack_golden_token_lifetime',
				partner_slug: 'goldenticket',
				expiry_date: '2026-10-02T00:00:00+00:00',
				expiry_status: 'expired',
				subscribed_date: '2025-10-02T00:00:00+00:00',
				domain: 'example.com',
			},
		] );
		render( <HeaderControls trackingContext="my-jetpack" /> );

		await openControl();

		await expect( screen.findByText( 'Never expires' ) ).resolves.toBeInTheDocument();
		expect( screen.queryByRole( 'link', { name: /Resume/ } ) ).not.toBeInTheDocument();
	} );

	it( 'connects from "Activate a license" under its own name, then returns to the license screen', async () => {
		window.myJetpackInitialState = {
			userIsAdmin: true,
			loadAddLicenseScreen: '1',
			myJetpackFlags: {},
			lifecycleStats: { isSiteConnected: true, isUserConnected: false },
		} as unknown as typeof window.myJetpackInitialState;
		render( <HeaderControls trackingContext="my-jetpack" /> );

		await openControl();
		await expect(
			screen.findByRole( 'link', { name: 'Activate a license (requires a user connection)' } )
		).resolves.toBeInTheDocument();

		expect( mockGetUserConnectionUrl ).toHaveBeenCalledWith(
			expect.objectContaining( {
				from: 'my_jetpack_header_plans',
				redirect_url: 'admin.php?page=my-jetpack#/add-license',
			} )
		);
	} );

	it.each( [
		[ 'jetpack_search', 1 ],
		[ 'jetpack_complete', 0 ],
	] )( 'offers to purchase a plan to a site with %s: %d link', async ( productSlug, links ) => {
		window.myJetpackInitialState = {
			userIsAdmin: true,
			myJetpackFlags: {},
			lifecycleStats: { isSiteConnected: true, isUserConnected: true },
		} as unknown as typeof window.myJetpackInitialState;
		mockApiFetch.mockResolvedValue( [
			{
				ID: 1,
				product_name: 'A plan',
				product_slug: productSlug,
				expiry_date: null,
				expiry_status: 'active',
				subscribed_date: '2025-11-05T00:00:00+00:00',
				domain: 'example.com',
			},
		] );
		render( <HeaderControls trackingContext="my-jetpack" /> );

		await openControl();
		await expect(
			screen.findByRole( 'link', { name: /Manage your plan/ } )
		).resolves.toBeInTheDocument();
		expect( screen.queryAllByRole( 'link', { name: /Purchase a plan/ } ) ).toHaveLength( links );
	} );

	it.each( [
		[
			'jetpack_pro_yearly',
			'active',
			'Upgrade to Complete',
			'wordpress.com/checkout/123/jetpack_complete?',
		],
		[
			'jetpack_pro_bi_yearly',
			'active',
			'Upgrade to Complete',
			'wordpress.com/checkout/123/jetpack_complete_bi_yearly?',
		],
		[
			'jetpack_pro_monthly',
			'active',
			'Upgrade to Complete',
			'wordpress.com/checkout/123/jetpack_complete_monthly?',
		],
		[ 'jetpack_pro_yearly', 'expired', 'Purchase a plan', 'jetpack.com/redirect/' ],
	] )( 'links a site with %s (%s) to "%s"', async ( productSlug, expiryStatus, linkName, href ) => {
		window.myJetpackInitialState = {
			userIsAdmin: true,
			blogID: '123',
			myJetpackFlags: {},
			lifecycleStats: { isSiteConnected: true, isUserConnected: true },
		} as unknown as typeof window.myJetpackInitialState;
		mockApiFetch.mockResolvedValue( [
			{
				ID: 1,
				product_name: 'Jetpack Pro',
				product_slug: productSlug,
				expiry_date: null,
				expiry_status: expiryStatus,
				subscribed_date: '2025-11-05T00:00:00+00:00',
				domain: 'example.com',
			},
		] );
		render( <HeaderControls trackingContext="my-jetpack" /> );

		await openControl();
		const link = await screen.findByRole( 'link', { name: new RegExp( linkName ) } );
		expect( link ).toHaveAttribute( 'href', expect.stringContaining( href ) );
		expect(
			screen.getAllByRole( 'link', { name: /Purchase a plan|Upgrade to Complete/ } )
		).toHaveLength( 1 );
	} );
} );

describe( 'header controls script', () => {
	it( "renders into the dashboard's slot once mounted, reporting the page the slot names", async () => {
		await import( '../../../header-controls-script' );
		setPageState( { headerControls: true } );
		rtlRender( <>{ getHeaderControlsSlot( 'boost' ) }</> );

		await expect(
			screen.findByRole( 'button', { name: /^Jetpack Connection:/ } )
		).resolves.toBeInTheDocument();
		expect( mockUseConnectionErrorNotice ).toHaveBeenCalledWith(
			expect.objectContaining( { trackingContext: 'boost' } )
		);
	} );
} );
