import { getUserConnectionUrl } from '@automattic/jetpack-connection';
import CONNECTION_STORE from '@automattic/jetpack-connection/state/store-id';
import { act, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { dispatch, select } from '@wordpress/data';
import useAnalytics from '../../../../hooks/use-analytics';
import { leavePageFor, reloadPage } from '../../../../utils/reload-page';
import { CONNECT_INTENT_STORAGE_KEY } from '../connect-resume';
import { FeatureAction } from '../feature-action';
import { FeatureDelivery } from '../feature-delivery';
import { FeatureItem } from '../feature-item';
import { FeatureModalActions } from '../feature-modal-actions';
import { resolveFeatureState } from '../feature-state';
import { getSettingsEntryFeatureState } from '../use-more-features';
import type { ProductCamelCase } from '../../../../data/types';
import type { MyJetpackModule } from '../../../../types';
import type { FeatureState } from '../feature-state';

const mockRun = jest.fn< Promise< boolean >, [ unknown ] >( () => Promise.resolve( true ) );
const mockStartForFree = jest.fn();
let mockStartingForFree = false;
const mockSetModuleActive = jest.fn();

jest.mock( '../../../../utils/reload-page', () => ( {
	leavePageFor: jest.fn(),
	reloadPage: jest.fn(),
} ) );

jest.mock( '@automattic/jetpack-connection', () => ( {
	...jest.requireActual( '@automattic/jetpack-connection' ),
	getUserConnectionUrl: jest.fn( () => '/wp-admin/admin.php?connect_url_redirect=1' ),
} ) );

// What a click has asked of the module, when a test wants it to differ from the store.
let mockAskedFor: boolean | null = null;
let mockConfirmation: string | null = null;
// The page the switch was told its confirmation links to.
let mockManageUrl: string | undefined;
let mockBusy = false;
let mockInstallError: string | null = null;

jest.mock( '../use-main-features', () => ( {
	useFeaturePlugin: ( plugin: string, name: string ) => ( {
		run: ( action: string, options?: { leavesPage?: boolean } ) =>
			mockRun( { plugin, name, action, ...( options?.leavesPage && { leavesPage: true } ) } ),
		isBusy: mockBusy,
	} ),
	useInstallError: ( plugin: string ) => ( plugin ? mockInstallError : null ),
} ) );

jest.mock( '../../../../data/products/use-start-search-for-free', () => () => ( {
	start: mockStartForFree,
	isBusy: mockStartingForFree,
} ) );

jest.mock( '../../../module-toggle', () => ( {
	// ds-allow: input -- stands in for the real ModuleToggle, which reaches the modules store.
	ModuleToggle: ( { manageUrl }: { manageUrl?: string } ) => {
		mockManageUrl = manageUrl;
		return <input type="checkbox" role="switch" aria-label="Module toggle" readOnly />;
	},
	// Mirrors the hook: `isActive` is the value the switch shows, asked-for or stored.
	useModuleActivation: ( $module: { activated: boolean }, options?: { manageUrl?: string } ) => {
		mockManageUrl = options?.manageUrl;
		return {
			setModuleActive: mockSetModuleActive,
			isUpdating: false,
			isActive: mockAskedFor ?? $module.activated,
			confirmation: mockConfirmation,
		};
	},
} ) );

const buildFeature = ( overrides: Partial< MainFeature > = {} ) =>
	( {
		slug: 'boost',
		name: 'Boost',
		manage_url: '',
		plugin: 'jetpack-boost',
		plugin_name: 'Jetpack Boost',
		...overrides,
	} ) as MainFeature;

const buildState = ( control: FeatureState[ 'control' ], overrides = {} ): FeatureState =>
	( { feature: buildFeature(), status: 'inactive', control, ...overrides } ) as FeatureState;

const $module = { module: 'stats', available: true, activated: true } as MyJetpackModule;
const forcedModule = {
	module: 'activity-log',
	available: true,
	activated: true,
	override: 'active',
} as MyJetpackModule;

const setAccountConnect = ( accountConnect: boolean ) => {
	window.myJetpackInitialState.myJetpackFlags = {
		accountConnect,
	} as typeof window.myJetpackInitialState.myJetpackFlags;
};

beforeEach( () => {
	setAccountConnect( false );
	mockRun.mockClear();
	mockSetModuleActive.mockClear();
	( leavePageFor as jest.Mock ).mockClear();
	( reloadPage as jest.Mock ).mockClear();
	( getUserConnectionUrl as jest.Mock ).mockClear();
	mockAskedFor = null;
	mockConfirmation = null;
	mockManageUrl = undefined;
	mockBusy = false;
	mockInstallError = null;
	mockStartForFree.mockClear();
	mockStartingForFree = false;
} );

const countControls = () =>
	screen.queryAllByRole( 'switch' ).length + screen.queryAllByRole( 'button' ).length;

it.each( [
	[ 'details window', FeatureModalActions ],
	[ 'card', FeatureAction ],
] as const )( 'only opens registered admin pages offline from the %s', ( _, Component ) => {
	const previousInitial = window.myJetpackInitialState;
	const previousData = window.JetpackScriptData;
	const registeredPages: string[] = [];
	window.myJetpackInitialState = { isOfflineFeatures: true } as typeof previousInitial;
	window.JetpackScriptData = {
		myJetpack: { offlineFeatures: { mainFeatures: { available_admin_pages: registeredPages } } },
	} as unknown as typeof previousData;
	try {
		const state = buildState(
			{ kind: 'install-plugin', plugin: 'jetpack-backup', runsWithoutPlugin: true },
			{
				status: 'active',
				feature: buildFeature( { manage_url: '/wp-admin/admin.php?page=stats' } ),
			}
		);
		const { rerender } = render( <Component state={ state } /> );
		expect( screen.queryByRole( 'link', { name: 'Open' } ) ).not.toBeInTheDocument();
		registeredPages.push( 'stats' );
		rerender( <Component state={ state } /> );
		expect( screen.getByRole( 'link', { name: 'Open' } ) ).toHaveAttribute(
			'href',
			state.feature.manage_url
		);
	} finally {
		window.myJetpackInitialState = previousInitial;
		window.JetpackScriptData = previousData;
	}
} );

it.each( [
	[ 'details window', FeatureModalActions ],
	[ 'card', FeatureAction ],
] as const )(
	'tells the %s switch where Open goes, for its confirmation to link there',
	( _, Component ) => {
		const manageUrl = '/wp-admin/admin.php?page=advertising';

		render(
			<Component
				state={ buildState(
					{ kind: 'module', module: $module },
					{ status: 'active', feature: buildFeature( { manage_url: manageUrl } ) }
				) }
			/>
		);

		expect( mockManageUrl ).toBe( manageUrl );
	}
);

describe( 'FeatureAction', () => {
	it( 'offers Install, and no switch, for a feature whose plugin is missing', () => {
		render(
			<FeatureAction state={ buildState( { kind: 'install-plugin', plugin: 'jetpack-boost' } ) } />
		);

		expect( screen.getByRole( 'button', { name: 'Install' } ) ).toBeInTheDocument();
		expect( countControls() ).toBe( 1 );
	} );

	it( 'offers one switch for a feature whose plugin is installed', () => {
		render(
			<FeatureAction
				state={ buildState( { kind: 'plugin', plugin: 'jetpack-boost' }, { status: 'active' } ) }
			/>
		);

		expect( screen.getByRole( 'switch', { name: 'Deactivate Jetpack Boost' } ) ).toBeChecked();
		expect( countControls() ).toBe( 1 );
	} );

	it( 'opens, instead of offering Install, a feature a plan runs without its plugin', () => {
		render(
			<FeatureAction
				state={ buildState(
					{ kind: 'install-plugin', plugin: 'jetpack-backup', runsWithoutPlugin: true },
					{
						status: 'active',
						feature: buildFeature( { manage_url: 'https://example.com/backup' } ),
					}
				) }
			/>
		);

		expect( screen.getByRole( 'link', { name: 'Open' } ) ).toHaveAttribute(
			'href',
			'https://example.com/backup'
		);
		expect( countControls() ).toBe( 0 );
	} );

	it( 'installs the named plugin when its Install button is pressed', async () => {
		render(
			<FeatureAction state={ buildState( { kind: 'install-plugin', plugin: 'jetpack-boost' } ) } />
		);

		await userEvent.click( screen.getByRole( 'button', { name: 'Install' } ) );

		expect( mockRun ).toHaveBeenCalledWith( {
			plugin: 'jetpack-boost',
			name: 'Jetpack Boost',
			action: 'install',
		} );
	} );

	it( 'deactivates a running plugin, and activates a stopped one', async () => {
		const { unmount } = render(
			<FeatureAction
				state={ buildState( { kind: 'plugin', plugin: 'jetpack-boost' }, { status: 'active' } ) }
			/>
		);

		await userEvent.click( screen.getByRole( 'switch' ) );
		expect( mockRun ).toHaveBeenCalledWith( expect.objectContaining( { action: 'deactivate' } ) );

		unmount();
		mockRun.mockClear();
		render( <FeatureAction state={ buildState( { kind: 'plugin', plugin: 'jetpack-boost' } ) } /> );

		await userEvent.click( screen.getByRole( 'switch' ) );
		expect( mockRun ).toHaveBeenCalledWith( expect.objectContaining( { action: 'activate' } ) );
	} );

	it( 'says Installing… on a disabled button while the install runs', () => {
		mockBusy = true;

		render(
			<FeatureAction state={ buildState( { kind: 'install-plugin', plugin: 'jetpack-boost' } ) } />
		);

		expect( screen.getByRole( 'button', { name: 'Installing…' } ) ).toHaveAttribute(
			'aria-disabled',
			'true'
		);
		expect( screen.queryByRole( 'switch' ) ).not.toBeInTheDocument();
	} );

	it( 'offers no Install to a user who cannot install plugins', () => {
		const { container } = render(
			<FeatureAction
				state={ buildState( {
					kind: 'install-plugin',
					plugin: 'jetpack-boost',
					blocked: 'not_permitted',
				} ) }
			/>
		);

		expect( container ).toBeEmptyDOMElement();
	} );

	it( 'offers no Install Jetpack where plugin installs are turned off', () => {
		const { container } = render(
			<FeatureAction
				state={ buildState( { kind: 'install-jetpack', installed: false, blocked: 'disabled' } ) }
			/>
		);

		expect( container ).toBeEmptyDOMElement();
	} );

	it( 'offers to install Jetpack for a feature only Jetpack ships', () => {
		render(
			<FeatureAction state={ buildState( { kind: 'install-jetpack', installed: false } ) } />
		);

		expect( screen.getByRole( 'button', { name: 'Install Jetpack' } ) ).toBeInTheDocument();
	} );

	it( 'activates an installed Jetpack rather than installing it again', () => {
		render(
			<FeatureAction state={ buildState( { kind: 'install-jetpack', installed: true } ) } />
		);

		expect( screen.getByRole( 'button', { name: 'Activate Jetpack' } ) ).toBeInTheDocument();
	} );

	it( 'holds the slot with a placeholder while the live state is still loading', () => {
		render( <FeatureAction state={ buildState( { kind: 'none' }, { pending: true } ) } /> );

		// No control at all until the state that decides which one is known.
		expect( countControls() ).toBe( 0 );
	} );

	it( 'leaves the switch slot empty for a module a host forced on, even with a plan to sell', () => {
		const feature = buildFeature( {
			upgrade: { path: '/add-complete', name: 'Jetpack Complete' },
		} );
		const { container } = render(
			<FeatureAction
				state={ buildState( { kind: 'module', module: forcedModule }, { feature } ) }
			/>
		);

		expect( container ).toBeEmptyDOMElement();
	} );

	it( 'leaves the switch slot empty for a plugin a host forced on', () => {
		const { container } = render(
			<FeatureAction
				state={ buildState(
					{ kind: 'plugin', plugin: 'jetpack-boost', override: 'active' },
					{ status: 'active' }
				) }
			/>
		);

		expect( container ).toBeEmptyDOMElement();
	} );

	it( 'offers Upgrade in place of a switch for Backup without its plan, and nothing with it', () => {
		const feature = buildFeature( {
			slug: 'backup',
			upgrade: { path: '/add-backup', name: 'Jetpack VaultPress Backup' },
		} );
		const control = { kind: 'plan' } as const;

		const { rerender } = render( <FeatureAction state={ buildState( control, { feature } ) } /> );

		expect(
			screen.getByRole( 'link', { name: 'Upgrade to Jetpack VaultPress Backup' } )
		).toBeVisible();
		expect( screen.queryByRole( 'switch' ) ).not.toBeInTheDocument();

		rerender( <FeatureAction state={ buildState( control, { feature, status: 'active' } ) } /> );

		expect( countControls() + screen.queryAllByRole( 'link' ).length ).toBe( 0 );
	} );

	it.each( [
		[ 'Activate', true ],
		[ 'Upgrade to Jetpack VaultPress Backup', false ],
	] )(
		'offers %s, not a switch, for Backup whose plugin is installed but off',
		( name, included ) => {
			const feature = buildFeature( {
				slug: 'backup',
				included,
				upgrade: included
					? { path: '', name: '' }
					: { path: '/add-backup', name: 'Jetpack VaultPress Backup' },
			} );
			render(
				<FeatureAction
					state={ buildState( { kind: 'plan', activatePlugin: 'jetpack-backup' }, { feature } ) }
				/>
			);

			expect( screen.getByRole( included ? 'button' : 'link', { name } ) ).toBeVisible();
			expect( screen.queryByRole( 'switch' ) ).not.toBeInTheDocument();
		}
	);

	it( 'renders nothing when this site cannot switch the feature', () => {
		const { container } = render( <FeatureAction state={ buildState( { kind: 'none' } ) } /> );

		expect( container ).toBeEmptyDOMElement();
	} );
} );

describe( 'FeatureModalActions', () => {
	it( 'opens the AI Hub even when the editor tools are inactive', () => {
		const manage_url = '/wp-admin/admin.php?page=jetpack-ai';
		const feature = buildFeature( { slug: 'jetpack-ai', manage_url } );
		render( <FeatureModalActions state={ buildState( { kind: 'none' }, { feature } ) } /> );

		expect( screen.getByRole( 'link', { name: 'Open' } ) ).toHaveAttribute( 'href', manage_url );
	} );

	it.each( [
		[ 'Connect, for an unconnected admin whose page is missing', false, [], 'Connect' ],
		[ 'Open, for a connected admin', true, [ 'jetpack-podcast' ], 'Open' ],
	] )( 'offers %s', ( _, isUserConnected, availableAdminPages, offered ) => {
		const previousData = window.JetpackScriptData;
		const previousStatus = (
			select( CONNECTION_STORE ) as unknown as { getConnectionStatus: () => object }
		 ).getConnectionStatus();
		const connection = dispatch( CONNECTION_STORE ) as unknown as {
			setConnectionStatus: ( status: object ) => void;
		};
		window.JetpackScriptData = {
			myJetpack: { availableAdminPages },
		} as unknown as typeof previousData;
		connection.setConnectionStatus( { isRegistered: true, isUserConnected } );
		try {
			const manage_url = '/wp-admin/admin.php?page=jetpack-podcast';
			render(
				<FeatureModalActions
					state={ buildState(
						{ kind: 'module', module: $module },
						{ status: 'active', feature: buildFeature( { manage_url } ) }
					) }
				/>
			);

			expect( screen.queryAllByRole( 'link', { name: 'Open' } ) ).toHaveLength(
				offered === 'Open' ? 1 : 0
			);
			expect( screen.queryAllByRole( 'button', { name: /^Connect/ } ) ).toHaveLength(
				offered === 'Connect' ? 1 : 0
			);
			expect( screen.getByRole( 'button', { name: 'Deactivate Boost' } ) ).toBeInTheDocument();
		} finally {
			window.JetpackScriptData = previousData;
			act( () => {
				connection.setConnectionStatus( previousStatus );
			} );
		}
	} );

	it( 'offers Upgrade in the header beside the switch', () => {
		render(
			<FeatureModalActions
				state={ buildState(
					{ kind: 'module', module: { ...$module, activated: false } },
					{ feature: buildFeature( { upgrade: { path: '/add-boost', name: 'Jetpack Boost' } } ) }
				) }
			/>
		);

		expect( screen.getByRole( 'link', { name: 'Upgrade to Jetpack Boost' } ) ).toHaveAttribute(
			'href',
			'#/add-boost?return_feature=boost'
		);
	} );

	it( 'offers no Install to a user who cannot install plugins', () => {
		render(
			<FeatureModalActions
				state={ buildState( {
					kind: 'install-plugin',
					plugin: 'jetpack-boost',
					blocked: 'not_permitted',
				} ) }
			/>
		);

		expect( screen.queryByRole( 'button' ) ).not.toBeInTheDocument();
	} );

	it( 'offers Install alone for a feature whose plugin is missing', () => {
		render(
			<FeatureModalActions
				state={ buildState( { kind: 'install-plugin', plugin: 'jetpack-boost' } ) }
			/>
		);

		expect( screen.getByRole( 'button', { name: 'Install' } ) ).toBeInTheDocument();
		expect( countControls() ).toBe( 1 );
	} );

	it( 'keeps Install beside Open for a feature a plan runs without its plugin', () => {
		render(
			<FeatureModalActions
				state={ buildState(
					{ kind: 'install-plugin', plugin: 'jetpack-backup', runsWithoutPlugin: true },
					{
						status: 'active',
						feature: buildFeature( { manage_url: 'https://example.com/backup' } ),
					}
				) }
			/>
		);

		expect( screen.getByRole( 'link', { name: 'Open' } ) ).toBeInTheDocument();
		expect( screen.getByRole( 'button', { name: 'Install' } ) ).toBeInTheDocument();
	} );

	it( 'offers Open beside the switch once the feature is running', () => {
		render(
			<FeatureModalActions
				state={ buildState(
					{ kind: 'plugin', plugin: 'jetpack-boost' },
					{ status: 'active', feature: buildFeature( { manage_url: '/boost' } ) }
				) }
			/>
		);

		expect( screen.getByRole( 'link', { name: 'Open' } ) ).toHaveAttribute( 'href', '/boost' );
		expect(
			screen.getByRole( 'button', { name: 'Deactivate Jetpack Boost' } )
		).toBeInTheDocument();
		expect( countControls() ).toBe( 1 );
	} );

	it( 'follows the value the click asked of the module, not the stored one', () => {
		// Mid-request the store still says on; the button has to say what the card says.
		mockAskedFor = false;

		render( <FeatureModalActions state={ buildState( { kind: 'module', module: $module } ) } /> );

		expect( screen.getByRole( 'button', { name: 'Activate Boost' } ) ).toBeInTheDocument();
	} );

	it( 'shows what the switch asks before going off, such as the Blaze campaigns warning', () => {
		mockConfirmation = 'Active Blaze campaigns are still running';

		render( <FeatureModalActions state={ buildState( { kind: 'module', module: $module } ) } /> );

		expect( screen.getByText( mockConfirmation ) ).toBeInTheDocument();
	} );

	it( 'offers no Open for a module-backed feature with nowhere to go', () => {
		render( <FeatureModalActions state={ buildState( { kind: 'module', module: $module } ) } /> );

		expect( screen.queryByRole( 'link', { name: 'Open' } ) ).not.toBeInTheDocument();
		expect( screen.getByRole( 'button', { name: 'Deactivate Boost' } ) ).toBeInTheDocument();
	} );

	it( 'offers Open and says why there is no switch, for a module a host forced on', () => {
		render(
			<FeatureModalActions
				state={ buildState(
					{ kind: 'module', module: forcedModule },
					{
						status: 'active',
						feature: buildFeature( { manage_url: '/wp-admin/admin.php?page=stats' } ),
					}
				) }
			/>
		);

		expect( screen.getByRole( 'link', { name: 'Open' } ) ).toBeInTheDocument();
		expect( screen.getByText( 'Enabled by your host or site administrator' ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'button' ) ).not.toBeInTheDocument();
	} );

	it( 'shows the note instead of Deactivate for a plugin a host forced on', () => {
		render(
			<FeatureModalActions
				state={ buildState(
					{ kind: 'plugin', plugin: 'jetpack-boost', override: 'active' },
					{ status: 'active' }
				) }
			/>
		);

		expect( screen.getByText( 'Enabled by your host or site administrator' ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'button' ) ).not.toBeInTheDocument();
	} );

	it( 'offers no Activate for a plugin a host forced off', () => {
		render(
			<FeatureModalActions
				state={ buildState( { kind: 'plugin', plugin: 'jetpack-boost', override: 'inactive' } ) }
			/>
		);

		expect( screen.queryByRole( 'button' ) ).not.toBeInTheDocument();
	} );

	it( 'says why a module forced off cannot be switched, in place of the switch', () => {
		const forcedOff = {
			...forcedModule,
			activated: false,
			override: 'inactive',
		} as MyJetpackModule;

		render( <FeatureModalActions state={ buildState( { kind: 'module', module: forcedOff } ) } /> );

		expect( screen.getByText( /by your host or site administrator/ ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'button' ) ).not.toBeInTheDocument();
	} );

	it.each( [ true, false ] )(
		'offers Activate for Backup\u2019s installed plugin only when the site pays for it: %s',
		included => {
			const feature = buildFeature( { slug: 'backup', included } );
			render(
				<FeatureModalActions
					state={ buildState( { kind: 'plan', activatePlugin: 'jetpack-backup' }, { feature } ) }
				/>
			);

			expect( screen.queryAllByRole( 'button', { name: 'Activate' } ) ).toHaveLength(
				included ? 1 : 0
			);
		}
	);
} );

describe( 'FeatureItem', () => {
	it.each( [
		[ 'active', 'Requires a connected WordPress.com account', 'Enabled', false ],
		[ 'active', 'Unavailable in Offline mode', 'Enabled', false ],
		[ 'active', 'Unavailable in Offline mode', 'Enabled', true ],
		[ 'inactive', 'Unavailable in Offline mode', 'Disabled', false ],
		[ 'inactive', 'Unavailable in Offline mode', 'Disabled', true ],
	] as const )(
		'shows the module limitation before the host line in details for override %s: %s (%s, gated: %s)',
		( override, unavailable_reason, hostLabel, gated ) => {
			let state = buildState(
				{
					kind: 'module',
					module: { ...forcedModule, override, available: false, unavailable_reason },
				},
				{ status: 'active' }
			);
			if ( gated ) {
				state = resolveFeatureState(
					{ ...state.feature, product: 'jetpack-ai', module: '', plugin: '' },
					'active',
					undefined,
					{ ai: { ...forcedModule, module: 'ai', override, available: false, unavailable_reason } },
					{}
				);
			}
			expect( state.control.kind ).toBe( gated ? 'none' : 'module' );
			const { rerender } = render( <FeatureItem state={ state } onOpen={ jest.fn() } /> );
			expect( screen.getByText( 'Unavailable' ) ).toBeVisible();
			expect( screen.getByText( unavailable_reason ) ).toBeVisible();
			expect( screen.queryByText( /by your host or site administrator/ ) ).not.toBeInTheDocument();
			expect( screen.queryByRole( 'switch' ) ).not.toBeInTheDocument();
			rerender( <FeatureModalActions state={ state } /> );
			const moduleReason = screen.getByText( unavailable_reason );
			const hostReason = screen.getByText( `${ hostLabel } by your host or site administrator` );
			expect( moduleReason ).toBeVisible();
			expect( hostReason ).toBeVisible();
			expect( moduleReason.compareDocumentPosition( hostReason ) ).toBe(
				Node.DOCUMENT_POSITION_FOLLOWING
			);
			expect( screen.queryByRole( 'button' ) ).not.toBeInTheDocument();
		}
	);

	it.each( [
		[ 'a switch', false, 'Manage Firewall in Protect', false, 'active', false ],
		[ 'a switch, flag on, while on,', false, 'Manage Firewall in Protect', true, 'active', false ],
		[
			'a switch, flag on, while off,',
			false,
			'Manage Firewall in Protect',
			true,
			'inactive',
			false,
		],
		[ 'a switch, panel on, while on,', false, 'Manage Firewall in Protect', false, 'active', true ],
		[
			'a switch, panel on, while off,',
			false,
			'Set up Firewall in Protect',
			false,
			'inactive',
			true,
		],
		[
			'nothing, for a module a host forced on,',
			'active' as const,
			'Configure Firewall',
			false,
			'active',
			false,
		],
	] )(
		'links to the Protect page in place of %s',
		( _, override, linkName, flag, status, panel ) => {
			const previousInitial = window.myJetpackInitialState;
			const previousData = window.JetpackScriptData;
			window.myJetpackInitialState = {
				protectPageModuleUrls: { waf: 'admin.php?page=jetpack-protect&p=firewall' },
				myJetpackFlags: { accountConnect: flag },
			} as unknown as typeof previousInitial;
			window.JetpackScriptData = {
				myJetpack: { settingsConsolidation: panel },
			} as unknown as typeof previousData;
			const waf = {
				module: 'waf',
				available: true,
				activated: status === 'active',
				override,
				configure_url: 'admin.php?page=jetpack-protect&p=firewall',
			} as MyJetpackModule;

			try {
				render(
					<FeatureItem
						state={ buildState(
							{ kind: 'module', module: waf },
							{ status, feature: buildFeature( { slug: 'waf', name: 'Firewall' } ) }
						) }
					/>
				);
			} finally {
				window.myJetpackInitialState = previousInitial;
				window.JetpackScriptData = previousData;
			}

			const link = screen.getByRole( 'link', { name: linkName } );
			expect( link ).toHaveAttribute( 'href', 'admin.php?page=jetpack-protect&p=firewall' );
			expect( link ).toHaveTextContent( linkName.replace( ' Firewall', '' ) );
			expect( screen.getAllByRole( 'link' ) ).toHaveLength( 1 );
			expect( screen.queryByRole( 'switch' ) ).not.toBeInTheDocument();
			// The link cannot say whether the module is on, so the badge does.
			expect( screen.getByText( status === 'active' ? 'Active' : 'Inactive' ) ).toBeInTheDocument();
		}
	);

	const forcedOn = buildState( { kind: 'module', module: forcedModule }, { status: 'active' } );
	const forcedOff = buildState( { kind: 'plugin', plugin: 'jetpack-boost', override: 'inactive' } );

	it.each( [
		[ 'a module a host forced on', false, 'Active', null, forcedOn ],
		[
			'a module a host forced on',
			true,
			null,
			'Enabled by your host or site administrator',
			forcedOn,
		],
		[ 'a plugin a host forced off', false, 'Inactive', null, forcedOff ],
		[
			'a plugin a host forced off',
			true,
			null,
			'Disabled by your host or site administrator',
			forcedOff,
		],
	] as const )(
		'shows no switch for %s (flag on: %s), with badge %s and host note %s',
		( _, flagOn, badge, note, state ) => {
			setAccountConnect( flagOn );

			render( <FeatureItem state={ state } onOpen={ jest.fn() } /> );

			const shown = ( text: RegExp ) => screen.queryByText( text )?.textContent ?? null;
			expect( shown( /^(Active|Inactive)$/ ) ).toBe( badge );
			expect( shown( /by your host or site administrator/ ) ).toBe( note );
			expect( screen.queryByRole( 'switch' ) ).not.toBeInTheDocument();
		}
	);
} );

describe( 'FeatureItem install notice', () => {
	const install = ( blocked?: 'disabled' | 'not_permitted' ) =>
		buildState( { kind: 'install-plugin', plugin: 'jetpack-boost', blocked } );

	it( 'tells a user who cannot install plugins who can', () => {
		render( <FeatureItem state={ install( 'not_permitted' ) } onOpen={ jest.fn() } /> );

		expect(
			screen.getByText(
				'Your account can’t install plugins. Ask a site administrator to install Jetpack Boost.'
			)
		).toBeInTheDocument();
		expect( screen.queryByRole( 'button', { name: 'Install' } ) ).not.toBeInTheDocument();
	} );

	it( 'says the site has installs turned off, rather than blaming the user', () => {
		render( <FeatureItem state={ install( 'disabled' ) } onOpen={ jest.fn() } /> );

		expect( screen.getByText( /Plugin installs are turned off on this site/ ) ).toBeInTheDocument();
	} );

	it( 'keeps the last failed install on the card, beside Install to try again', () => {
		mockInstallError = 'The plugin could not be downloaded from WordPress.org.';

		render( <FeatureItem state={ install() } onOpen={ jest.fn() } /> );

		expect( screen.getByRole( 'alert' ) ).toHaveTextContent(
			'The plugin could not be downloaded from WordPress.org.'
		);
		expect( screen.getByRole( 'button', { name: 'Install' } ) ).toBeEnabled();
	} );

	it( 'says nothing about blocked installs for a feature the plan already runs', () => {
		render(
			<FeatureItem
				state={ buildState( {
					kind: 'install-plugin',
					plugin: 'jetpack-boost',
					runsWithoutPlugin: true,
					blocked: 'disabled',
				} ) }
				onOpen={ jest.fn() }
			/>
		);

		expect( screen.queryByText( /Plugin installs are turned off/ ) ).not.toBeInTheDocument();
		expect( screen.queryByRole( 'button', { name: 'Install' } ) ).not.toBeInTheDocument();
	} );

	it( 'says nothing for an install that has not been tried, or one with nothing in the way', () => {
		render( <FeatureItem state={ install() } onOpen={ jest.fn() } /> );

		expect( screen.queryByRole( 'alert' ) ).not.toBeInTheDocument();
		expect( screen.queryByText( /install plugins/ ) ).not.toBeInTheDocument();
	} );
} );

describe( 'features waiting for an account', () => {
	beforeEach( () => {
		setAccountConnect( true );
		window.sessionStorage.clear();
		window.location.hash = '';
	} );

	const connectionUrl = '/wp-admin/admin.php?connect_url_redirect=1';
	const accountModule = ( activated: boolean ) =>
		resolveFeatureState(
			buildFeature( {
				slug: 'activity-log',
				name: 'Activity Log',
				module: 'activity-log',
				in_jetpack: true,
				plugin: '',
			} ),
			'active',
			undefined,
			{
				'activity-log': {
					module: 'activity-log',
					name: 'Activity Log',
					available: false,
					unavailable_reason: 'Requires a connected WordPress.com account',
					requires_user_connection: true,
					activated,
				} as MyJetpackModule,
			},
			{},
			false,
			true
		);
	const accountPlugin = ( plugin_status: MainFeaturePluginStatus ) =>
		resolveFeatureState(
			buildFeature( {
				slug: 'backup',
				name: 'Backup',
				product: 'backup',
				plugin: 'jetpack-backup',
				plugin_name: 'Jetpack VaultPress Backup',
				plugin_status,
				needs_account: true,
				setup_note: 'Backups start once you add a paid plan.',
			} ),
			'not-installed',
			undefined,
			{},
			{},
			false,
			true
		);
	const accountPlan = () =>
		resolveFeatureState(
			buildFeature( {
				slug: 'backup',
				name: 'Backup',
				product: 'backup',
				plugin: 'jetpack-backup',
				plugin_status: 'active',
				plan_driven: true,
				needs_account: true,
			} ),
			'not-installed',
			{ slug: 'backup', status: 'needs_plan', hasPaidPlanForProduct: false } as ProductCamelCase,
			{},
			{},
			false,
			true
		);
	// Waits for the click's plugin request and whatever was chained on it.
	const settle = async () => {
		await Promise.all( mockRun.mock.results.map( result => result.value ) );
	};

	it.each( [
		[ 'a module that is off', accountModule( false ), 'Connect account for Activity Log' ],
		[ 'a module saved as on', accountModule( true ), 'Connect account for Activity Log' ],
		[ 'a plugin that is off', accountPlugin( 'inactive' ), 'Connect account for Backup' ],
		[ 'a plugin that is on', accountPlugin( 'active' ), 'Connect account for Backup' ],
		[ 'a plan-driven feature', accountPlan(), 'Connect account for Backup' ],
		[ 'a missing plugin', accountPlugin( 'not-installed' ), 'Install' ],
	] as const )(
		'offers only what is missing on the card for %s, with no badge and no account sentence',
		( _, state, name ) => {
			render( <FeatureItem state={ state } onOpen={ jest.fn() } /> );
			expect( screen.getByRole( 'button', { name } ) ).toHaveAccessibleDescription( '' );
			expect( screen.queryByText( 'Needs user account' ) ).not.toBeInTheDocument();
			expect( screen.queryByRole( 'switch' ) ).not.toBeInTheDocument();
			expect(
				screen.queryByText( /Requires a connected WordPress.com account/ )
			).not.toBeInTheDocument();
		}
	);

	const accountAi = resolveFeatureState(
		buildFeature( {
			slug: 'jetpack-ai',
			name: 'Jetpack AI',
			product: 'jetpack-ai',
			in_jetpack: true,
			plugin: '',
			needs_account: true,
		} ),
		'active',
		undefined,
		{
			ai: {
				module: 'ai',
				available: false,
				unavailable_reason: 'Requires a connected WordPress.com account',
				requires_user_connection: true,
				activated: false,
			} as MyJetpackModule,
		},
		{},
		false,
		true
	);
	const missingPlugin = accountPlugin( 'not-installed' );
	const blockedInstall = {
		...missingPlugin,
		control: { ...missingPlugin.control, blocked: 'not_permitted' },
	} as FeatureState;

	it.each( [
		[ 'Jetpack AI while its switch is gated', accountAi ],
		[ 'an install the user cannot make', blockedInstall ],
	] )( 'says an account is needed on the card and in the details for %s', ( _, state ) => {
		const { rerender } = render( <FeatureItem state={ state } onOpen={ jest.fn() } /> );
		expect( screen.getByText( 'Requires a connected WordPress.com account' ) ).toBeVisible();
		expect(
			screen.queryByText( /^(Active|Inactive|Needs user account)$/ )
		).not.toBeInTheDocument();
		expect(
			screen.queryByRole( 'button', { name: /^(Connect|Install)/ } )
		).not.toBeInTheDocument();

		rerender( <FeatureDelivery state={ state } /> );
		expect( screen.getByText( 'Requires a connected WordPress.com account' ) ).toBeVisible();
	} );

	it.each( [
		[ 'card', 'a module', accountModule( false ), 'my_jetpack_features_activity_log' ],
		[ 'details', 'a plugin that is on', accountPlugin( 'active' ), 'my_jetpack_features_backup' ],
	] as const )(
		'connects from the %s for %s and changes nothing on the feature',
		async ( where, _, state, from ) => {
			render(
				where === 'card' ? (
					<FeatureAction state={ state } />
				) : (
					<FeatureModalActions state={ state } />
				)
			);
			await userEvent.click( screen.getByRole( 'button', { name: /^Connect account for / } ) );

			expect( getUserConnectionUrl ).toHaveBeenCalledWith( {
				from,
				redirect_url: expect.stringMatching( /#\/features\?connect_intent=[0-9a-f]{16}$/ ),
				skip_pricing: true,
			} );
			expect( leavePageFor ).toHaveBeenCalledWith( connectionUrl );
			expect( mockRun ).not.toHaveBeenCalled();
			expect( mockSetModuleActive ).not.toHaveBeenCalled();
		}
	);

	const accountJetpack = ( jetpack: MainFeaturePluginStatus ) =>
		resolveFeatureState(
			buildFeature( {
				slug: 'activity-log',
				name: 'Activity Log',
				in_jetpack: true,
				module: 'activity-log',
				plugin: '',
				needs_account: true,
			} ),
			jetpack,
			undefined,
			undefined,
			{},
			false,
			true
		);

	// The route the saved click names, or null when nothing was saved.
	const storedRoute = () =>
		JSON.parse( window.sessionStorage.getItem( CONNECT_INTENT_STORAGE_KEY ) ?? 'null' )?.route ??
		null;

	it.each( [
		[ 'Install', true, 'install', accountPlugin( 'not-installed' ), 1, false ],
		[ 'Install', false, 'install', accountPlugin( 'not-installed' ), 0, false ],
		[ 'Install Jetpack', true, 'install', accountJetpack( 'not-installed' ), 1, true ],
		[ 'Install Jetpack', false, 'install', accountJetpack( 'not-installed' ), 0, false ],
		[ 'Activate Jetpack', true, 'activate', accountJetpack( 'inactive' ), 1, true ],
	] as const )(
		'%s (succeeds: %s): asks Jetpack not to reload, connects only on success and remembers the click only for Jetpack',
		async ( name, succeeds, action, state, connections, resumes ) => {
			mockRun.mockReturnValueOnce( Promise.resolve( succeeds ) );
			render( <FeatureAction state={ state } /> );

			await userEvent.click( screen.getByRole( 'button', { name } ) );
			await settle();

			expect( mockRun ).toHaveBeenCalledWith(
				expect.objectContaining( { action, leavesPage: true } )
			);
			expect( leavePageFor ).toHaveBeenCalledTimes( connections );
			expect( getUserConnectionUrl ).toHaveBeenCalledTimes( connections );
			const returnUrl = ( getUserConnectionUrl as jest.Mock ).mock.calls[ 0 ]?.[ 0 ].redirect_url;
			const urlPattern = expect.stringMatching(
				resumes ? /#\/features\?connect_intent=[0-9a-f]{16}$/ : /#\/features$/
			);
			expect( returnUrl ).toEqual( connections ? urlPattern : undefined );
			expect( storedRoute() ).toBe( resumes ? 'connect' : null );
		}
	);

	const noAccountJetpack = resolveFeatureState(
		accountJetpack( 'inactive' ).feature,
		'inactive',
		undefined,
		undefined,
		{}
	);
	const missingBoost = buildState( { kind: 'install-plugin', plugin: 'jetpack-boost' } );
	const jetpack = { plugin: 'jetpack', name: 'Jetpack' };
	const boost = { plugin: 'jetpack-boost', name: 'Jetpack Boost' };

	type ReloadCase = { fails?: boolean; flagOff?: boolean; offline?: boolean };

	it.each< [ string, FeatureState, typeof jetpack, ReloadCase, boolean, boolean ] >( [
		[ 'reloads to turn the module on', noAccountJetpack, jetpack, {}, true, true ],
		[
			'turns nothing on after a failed activation',
			noAccountJetpack,
			jetpack,
			{ fails: true },
			true,
			false,
		],
		[
			'leaves the reload to Jetpack with the flag off',
			noAccountJetpack,
			jetpack,
			{ flagOff: true },
			false,
			false,
		],
		[
			'leaves the reload to Jetpack offline',
			noAccountJetpack,
			jetpack,
			{ offline: true },
			false,
			false,
		],
		[ "turns nothing on after another plugin's Install", missingBoost, boost, {}, false, false ],
	] )(
		'%s when no account connection follows',
		async (
			_,
			state,
			plugin,
			{ fails = false, flagOff = false, offline = false },
			leavesPage,
			resumes
		) => {
			setAccountConnect( ! flagOff );
			window.myJetpackInitialState.isOfflineFeatures = offline;
			const initialHash = '#/features?feature=activity-log&filter=inactive';
			window.location.hash = initialHash;
			mockRun.mockReturnValueOnce( Promise.resolve( ! fails ) );
			try {
				render( <FeatureAction state={ state } /> );
				await userEvent.click(
					screen.getByRole( 'button', { name: /^(Activate Jetpack|Install)$/ } )
				);
				await settle();
			} finally {
				window.myJetpackInitialState.isOfflineFeatures = false;
			}

			expect( mockRun ).toHaveBeenCalledTimes( 1 );
			expect( mockRun ).toHaveBeenCalledWith( expect.objectContaining( plugin ) );
			expect( ( mockRun.mock.calls[ 0 ][ 0 ] as { leavesPage?: boolean } ).leavesPage ).toBe(
				leavesPage || undefined
			);
			expect( reloadPage ).toHaveBeenCalledTimes( resumes ? 1 : 0 );
			expect( leavePageFor ).not.toHaveBeenCalled();
			const saved = JSON.parse(
				window.sessionStorage.getItem( CONNECT_INTENT_STORAGE_KEY ) ?? 'null'
			);
			expect( window.location.hash ).toBe(
				resumes ? `#/features?feature=activity-log&connect_intent=${ saved.id }` : initialHash
			);
			expect( storedRoute() ).toBe( resumes ? 'reload' : null );
		}
	);

	it.each( [
		[ 'a module saved as on', accountModule( true ), 'Deactivate Activity Log', [ false ] ],
		[
			'a plugin that is on',
			accountPlugin( 'active' ),
			'Deactivate Jetpack VaultPress Backup',
			[ { plugin: 'jetpack-backup', name: 'Jetpack VaultPress Backup', action: 'deactivate' } ],
		],
	] )(
		'keeps Deactivate beside Connect in the details of %s, without connecting',
		async ( _, state, name, request ) => {
			render( <FeatureModalActions state={ state } /> );
			expect( screen.getByRole( 'button', { name: /^Connect account for / } ) ).toBeVisible();

			await userEvent.click( screen.getByRole( 'button', { name } ) );

			expect( [ ...mockSetModuleActive.mock.calls, ...mockRun.mock.calls ] ).toEqual( [ request ] );
			expect( leavePageFor ).not.toHaveBeenCalled();
		}
	);

	it( 'keeps Deactivate while its request runs, then hands focus to Connect', async () => {
		const on = accountModule( true );
		const { rerender } = render( <FeatureModalActions state={ on } /> );
		const button = screen.getByRole( 'button', { name: 'Deactivate Activity Log' } );
		await userEvent.click( button );

		// While the request is out, the card shows the asked-for value.
		mockAskedFor = false;
		rerender( <FeatureModalActions state={ { ...on, status: 'inactive', isSwitching: true } } /> );
		expect( button ).toBeInTheDocument();
		expect( button ).toHaveFocus();

		mockAskedFor = null;
		rerender( <FeatureModalActions state={ accountModule( false ) } /> );
		expect( button ).not.toBeInTheDocument();
		expect(
			screen.getByRole( 'button', { name: 'Connect account for Activity Log' } )
		).toHaveFocus();
	} );

	it( 'keeps Connect in the details focused but disabled until Deactivate finishes', async () => {
		const on = accountModule( true );
		mockAskedFor = false;
		const { rerender } = render(
			<FeatureModalActions state={ { ...on, status: 'inactive', isSwitching: true } } />
		);
		const connect = screen.getByRole( 'button', { name: 'Connect account for Activity Log' } );
		connect.focus();
		await userEvent.click( connect );
		await userEvent.keyboard( '{Enter}' );

		expect( connect ).toHaveFocus();
		expect( connect ).toHaveAttribute( 'aria-disabled', 'true' );
		expect( getUserConnectionUrl ).not.toHaveBeenCalled();
		expect( leavePageFor ).not.toHaveBeenCalled();

		mockAskedFor = null;
		rerender( <FeatureModalActions state={ accountModule( false ) } /> );
		await userEvent.keyboard( '{Enter}' );
		expect( leavePageFor ).toHaveBeenCalledWith( connectionUrl );
	} );

	it( 'offers no Activate in the details while the account is missing', () => {
		render( <FeatureModalActions state={ accountPlugin( 'inactive' ) } /> );
		expect( screen.queryByRole( 'button', { name: /^Activate / } ) ).not.toBeInTheDocument();
	} );

	it.each( [
		[
			'a module',
			accountModule( false ),
			/nothing to install\. After you connect your WordPress.com account, Activity Log turns on when you’re back here\./,
		],
		[
			'a plugin',
			accountPlugin( 'inactive' ),
			/already installed\. After you connect your WordPress.com account, Backup turns on when you’re back here\./,
		],
		[
			'a missing plugin',
			accountPlugin( 'not-installed' ),
			/then connects your WordPress.com account/,
		],
		[
			'a plugin already on',
			accountPlugin( 'active' ),
			/^Backups start once you add a paid plan\.$/,
		],
		[
			'a module waiting for Jetpack',
			accountJetpack( 'not-installed' ),
			/Once Jetpack is on you’ll connect your WordPress.com account/,
		],
	] as const )( 'says in the details what happens next for %s', ( _, state, note ) => {
		render( <FeatureDelivery state={ state } /> );
		expect( screen.getByText( note ) ).toBeInTheDocument();
	} );
} );

describe( 'a feature the plan lacks', () => {
	const hostUrl = 'https://wordpress.com/setup/plan-upgrade?feature=videopress';
	const locked = 'Not included in your plan';
	const jetpackUpgrade = { path: '/add-videopress', name: 'Jetpack VideoPress' };
	const hostUpgrade = ( url: string ) => ( { path: '', name: 'WordPress.com', url } );
	const notSupported = 'Not supported by current plan';

	const videoPress = ( upgrade: MainFeature[ 'upgrade' ] ) =>
		buildFeature( {
			slug: 'videopress',
			name: 'VideoPress',
			plugin: 'jetpack-videopress',
			plugin_name: 'Jetpack VideoPress',
			upgrade,
		} );
	const planDriven = ( upgrade: MainFeature[ 'upgrade' ] ) =>
		buildState( { kind: 'plan' }, { feature: videoPress( upgrade ) } );
	const unsupportedModule = (
		upgrade: MainFeature[ 'upgrade' ],
		available = false,
		override: MyJetpackModule[ 'override' ] = false
	) =>
		buildState(
			{
				kind: 'module',
				module: {
					module: 'videopress',
					name: 'VideoPress',
					activated: false,
					available,
					unavailable_reason: available ? false : notSupported,
					override,
				} as MyJetpackModule,
			},
			{ feature: videoPress( upgrade ) }
		);
	const missingPlugin = ( upgrade: MainFeature[ 'upgrade' ] ) =>
		buildState(
			{ kind: 'install-plugin', plugin: 'jetpack-videopress' },
			{ feature: videoPress( upgrade ), moduleUnavailableReason: notSupported }
		);
	const analytics = ( upgrade: MainFeature[ 'upgrade' ] ) =>
		getSettingsEntryFeatureState( {
			slug: 'google-analytics',
			name: 'Google Analytics',
			description: 'Track your site with Google Analytics.',
			status: 'inactive',
			upgrade,
		} );
	// @wordpress/ui buttons stay focusable when disabled, so they carry `aria-disabled` instead.
	const isDisabled = ( element: HTMLElement ) =>
		element.hasAttribute( 'disabled' ) || element.getAttribute( 'aria-disabled' ) === 'true';
	const upgradeHref = () =>
		screen.queryByRole( 'link', { name: 'Upgrade to WordPress.com' } )?.getAttribute( 'href' ) ??
		null;

	it.each( [
		[ 'a plan-driven feature', 'its URL', planDriven, hostUrl, 'Activate VideoPress' ],
		[ 'a plan-driven feature', 'nothing', planDriven, '', 'Activate VideoPress' ],
		[
			'a module the plan cannot run',
			'its URL',
			unsupportedModule,
			hostUrl,
			'Activate VideoPress',
		],
		[ 'a module the plan cannot run', 'nothing', unsupportedModule, '', 'Activate VideoPress' ],
		[
			'a missing plugin for that module',
			'its URL',
			missingPlugin,
			hostUrl,
			'Activate VideoPress',
		],
		[ 'a missing plugin for that module', 'nothing', missingPlugin, '', 'Activate VideoPress' ],
		[ 'a settings entry', 'its URL', analytics, hostUrl, 'Configure Google Analytics' ],
	] )(
		'shows %s disabled, saying why, where the host sells %s',
		( _kind, _answer, make, url, name ) => {
			const state = make( hostUpgrade( url ) );
			render(
				<FeatureItem state={ state } onOpen={ state.settingsEntry ? undefined : jest.fn() } />
			);

			const control = screen.getByRole( state.settingsEntry ? 'button' : 'switch', { name } );
			expect( isDisabled( control ) ).toBe( true );
			expect( control ).toHaveAccessibleDescription( expect.stringContaining( locked ) );
			expect( upgradeHref() ).toBe( url || null );
			expect( screen.queryByRole( 'button', { name: 'Install' } ) ).not.toBeInTheDocument();
			expect( screen.queryByText( notSupported, { exact: false } ) ).not.toBeInTheDocument();
			expect( screen.queryByText( 'Unavailable' ) ).not.toBeInTheDocument();
		}
	);

	it.each< [ string, FeatureState, () => HTMLElement, boolean? ] >( [
		[
			'offers Jetpack\u2019s Upgrade for a plan-driven feature',
			planDriven( jetpackUpgrade ),
			() => screen.getByRole( 'link', { name: 'Upgrade to Jetpack VideoPress' } ),
		],
		[
			'offers Renew for a plan-driven feature whose plan expired, though the host sells one',
			{
				...planDriven( hostUpgrade( hostUrl ) ),
				product: {
					status: 'expired',
					managePaidPlanPurchaseUrl: 'https://wordpress.com/me/purchases/example.com/123',
				} as ProductCamelCase,
			},
			() => screen.getByRole( 'link', { name: 'Renew the plan for VideoPress' } ),
		],
		[
			'says why a module the plan cannot run is unavailable',
			unsupportedModule( jetpackUpgrade ),
			() => screen.getByText( notSupported ),
		],
		[
			'offers Install for a missing plugin',
			missingPlugin( jetpackUpgrade ),
			() => screen.getByRole( 'button', { name: 'Install' } ),
		],
		[
			'keeps the live switch of a module the plan runs, though the host sells more',
			unsupportedModule( hostUpgrade( hostUrl ), true ),
			() => screen.getByRole( 'switch', { name: 'Module toggle' } ),
		],
		[
			'leaves a module the host forced off to the host’s own note',
			unsupportedModule( hostUpgrade( hostUrl ), false, 'inactive' ),
			() => screen.getByText( 'Disabled by your host or site administrator' ),
			true,
		],
	] )( '%s, with nothing locked', ( _name, state, control, accountConnect = false ) => {
		// Only with the flag on does a card say a host forced its module.
		setAccountConnect( accountConnect );
		render( <FeatureItem state={ state } onOpen={ jest.fn() } /> );

		expect( control() ).toBeInTheDocument();
		expect( upgradeHref() ).toBeNull();
		expect( screen.queryByText( locked ) ).not.toBeInTheDocument();
		expect(
			screen.queryByRole( 'switch', { name: 'Activate VideoPress' } )
		).not.toBeInTheDocument();
	} );

	it.each< [ string, FeatureState[ 'control' ], FeatureState[ 'status' ], boolean ] >( [
		[
			'hidden beside Install',
			{ kind: 'install-plugin', plugin: 'jetpack-videopress' },
			'inactive',
			false,
		],
		[
			'hidden beside Activate',
			{ kind: 'plugin', plugin: 'jetpack-videopress' },
			'inactive',
			false,
		],
		[
			'kept where the plugin can’t be installed',
			{ kind: 'install-plugin', plugin: 'jetpack-videopress', blocked: 'disabled' },
			'inactive',
			true,
		],
		[
			'kept beside the running plugin',
			{ kind: 'plugin', plugin: 'jetpack-videopress' },
			'active',
			true,
		],
	] )( 'the module’s limitation is %s', ( _where, control, status, shown ) => {
		const state = buildState( control, {
			feature: videoPress( jetpackUpgrade ),
			moduleUnavailableReason: notSupported,
			status,
		} );
		render(
			<>
				<FeatureItem state={ state } onOpen={ jest.fn() } />
				<FeatureDelivery state={ state } />
			</>
		);

		expect( screen.queryAllByText( `Jetpack module: ${ notSupported }` ) ).toHaveLength(
			shown ? 2 : 0
		);
	} );

	it.each( [
		[ 'a plan-driven feature', planDriven ],
		[ 'a module the plan cannot run', unsupportedModule ],
		[ 'a missing plugin for that module', missingPlugin ],
	] )( 'offers the same in the details of %s', ( _kind, make ) => {
		render( <FeatureModalActions state={ make( hostUpgrade( hostUrl ) ) } /> );

		const activate = screen.getByRole( 'button', { name: 'Activate VideoPress' } );
		expect( isDisabled( activate ) ).toBe( true );
		expect( activate ).toHaveAccessibleDescription( locked );
		expect( upgradeHref() ).toBe( hostUrl );
		expect( screen.queryByRole( 'button', { name: 'Install' } ) ).not.toBeInTheDocument();
	} );

	it( 'records the host\u2019s Upgrade beside a locked control', async () => {
		render( <FeatureAction state={ planDriven( hostUpgrade( hostUrl ) ) } /> );

		const upgrade = screen.getByRole( 'link', { name: 'Upgrade to WordPress.com' } );
		// jsdom cannot navigate to another document.
		upgrade.addEventListener( 'click', event => event.preventDefault() );
		await userEvent.click( upgrade );

		expect( jest.mocked( useAnalytics )().recordEvent ).toHaveBeenCalledWith(
			'jetpack_myjetpack_features_upgrade_click',
			{ feature: 'videopress', target: 'host' }
		);
	} );
} );

describe( 'Search where the host sells its upgrade', () => {
	const hostUrl = 'https://wordpress.com/checkout/example.com/jetpack_search';
	const state = buildState(
		{ kind: 'free-product' },
		{
			feature: buildFeature( {
				slug: 'search',
				name: 'Search',
				plugin: 'jetpack-search',
				plugin_name: 'Jetpack Search',
				setup_note: 'To start using it, choose a plan next, including a free one.',
				upgrade: { path: '', name: 'Jetpack Search', url: hostUrl },
			} ),
		}
	);

	it.each( [ 'card', 'modal' ] as const )(
		'offers Start for free beside Upgrade in the %s',
		async origin => {
			render(
				origin === 'card' ? (
					<FeatureAction state={ state } />
				) : (
					<FeatureModalActions state={ state } />
				)
			);

			await userEvent.click( screen.getByRole( 'button', { name: 'Start for free' } ) );

			expect( mockStartForFree ).toHaveBeenCalledTimes( 1 );
			expect( screen.queryByRole( 'switch' ) ).not.toBeInTheDocument();
			expect( screen.queryByRole( 'button', { name: 'Install' } ) ).not.toBeInTheDocument();
			expect( screen.getByRole( 'link', { name: /Upgrade/ } ) ).toHaveAttribute( 'href', hostUrl );
		}
	);

	it( 'is disabled while starting', () => {
		mockStartingForFree = true;
		render( <FeatureAction state={ state } /> );

		const button = screen.getByRole( 'button', { name: 'Activating…' } );
		expect( button ).toHaveAttribute( 'aria-busy', 'true' );
		expect( button ).toHaveAttribute( 'aria-disabled', 'true' );
	} );

	it( 'states the terms in the details window instead of the install path’s notes', () => {
		render( <FeatureDelivery state={ state } /> );

		expect( screen.getByText( /you agree to our/i ) ).toBeInTheDocument();
		expect( screen.queryByText( /Installing adds the free/ ) ).not.toBeInTheDocument();
		expect( screen.queryByText( /choose a plan next/ ) ).not.toBeInTheDocument();
	} );
} );
