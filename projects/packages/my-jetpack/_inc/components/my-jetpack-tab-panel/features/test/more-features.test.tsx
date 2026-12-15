import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router';
import useAnalytics from '../../../../hooks/use-analytics';
import { FeatureItem, getModuleSettingsUrl } from '../feature-item';
import { resolveFeatureState } from '../feature-state';
import { FeaturesTrackingProvider } from '../features-tracking-context';
import { MoreFeatures } from '../more-features';
import {
	filterMoreFeatures,
	getModuleFeatureState,
	getSettingsEntryFeatureState,
} from '../use-more-features';
import type { MyJetpackModule } from '../../../../types';
import type { FeatureSelection } from '../use-feature-selection';

// The real switch reports through this; here it is held onto and called directly.
const mockModuleSwitch: { onSwitch?: ( active: boolean ) => void } = {};

jest.mock( '../../../module-toggle', () => ( {
	ModuleToggle: ( {
		module: $module,
		onSwitch,
	}: {
		module: MyJetpackModule;
		onSwitch?: ( active: boolean ) => void;
	} ) => {
		mockModuleSwitch.onSwitch = onSwitch;

		// ds-allow: button -- a stand-in for the mocked control, never rendered in the product.
		return <button type="button">Toggle { $module.name }</button>;
	},
} ) );

const recordEvent = jest.fn();

beforeEach( () => {
	jest.clearAllMocks();
	mockModuleSwitch.onSwitch = undefined;
	( useAnalytics as jest.MockedFunction< typeof useAnalytics > ).mockReturnValue( { recordEvent } );
} );

const setSiteEditor = ( siteEditor: unknown ) => {
	window.myJetpackInitialState = {
		deprecatedModules: [
			'google-fonts',
			...( ( siteEditor as { isBlockTheme?: boolean } ).isBlockTheme
				? [ 'widgets', 'widget-visibility' ]
				: [] ),
		],
	} as Window[ 'myJetpackInitialState' ];
	window.JetpackScriptData = {
		site: { admin_url: 'https://example.com/wp-admin/' },
		myJetpack: { siteEditor },
	} as Window[ 'JetpackScriptData' ];
};

const sharing = {
	module: 'sharedaddy',
	name: 'Sharing Buttons',
	description: 'Add sharing buttons to your posts.',
	activated: false,
	available: true,
} as MyJetpackModule;

const selection = {
	isSelected: () => false,
	onSelect: jest.fn(),
} as unknown as FeatureSelection;

const section = ( $module = sharing, requested: Record< string, boolean > = {} ) => (
	<MoreFeatures
		groups={ [ { label: 'Engagement', states: [ getModuleFeatureState( $module, requested ) ] } ] }
		selection={ selection }
		jetpack="active"
	/>
);

const renderSection = ( ...args: Parameters< typeof section > ) => render( section( ...args ) );

describe( 'MoreFeatures', () => {
	it.each( [
		[ false, 'Requires WooCommerce 3+ plugin' ],
		[ 'active', 'Requires a connected WordPress.com account' ],
		[ 'active', 'Unavailable in Offline mode' ],
	] as const )(
		'shows an unavailable row with override %s and reason %s, and filters it out',
		( override, unavailable_reason ) => {
			setSiteEditor( { isBlockTheme: false } );
			const unavailable = getModuleFeatureState(
				{
					...sharing,
					module: 'woocommerce-analytics',
					name: 'WooCommerce Analytics',
					available: false,
					activated: true,
					unavailable_reason,
					override,
					configure_url: 'https://example.com/settings',
				},
				{}
			);
			const groups = [ { label: 'Analytics', states: [ unavailable ] } ];
			expect( filterMoreFeatures( groups, 'active', '' ) ).toEqual( [] );
			expect( unavailable.status ).toBe( 'inactive' );
			const tree = ( filter: 'all' | 'available' ) => (
				<MoreFeatures
					groups={ filterMoreFeatures( groups, filter, '' ) }
					selection={ selection }
					jetpack="active"
				/>
			);
			const { rerender } = render( tree( 'all' ) );
			expect( screen.getByText( unavailable_reason ) ).toBeVisible();
			expect( screen.getByText( 'Unavailable' ) ).toBeVisible();
			expect( screen.queryByRole( 'switch' ) ).not.toBeInTheDocument();
			expect( screen.queryByRole( 'button' ) ).not.toBeInTheDocument();
			expect( screen.queryByRole( 'link' ) ).not.toBeInTheDocument();
			rerender( tree( 'available' ) );
			expect( screen.queryByText( 'WooCommerce Analytics' ) ).not.toBeInTheDocument();
			rerender( tree( 'all' ) );
			expect( screen.getByText( unavailable_reason ) ).toBeVisible();
		}
	);

	it.each( [
		[ 'waf', false ],
		[ 'backup', false ],
		[ 'waf', true ],
	] as const )(
		'explains the multisite-blocked %s once and leaves it out of Available (account connect: %s)',
		( module, accountConnect ) => {
			setSiteEditor( { isBlockTheme: false } );
			window.myJetpackInitialState.myJetpackFlags = {
				accountConnect,
			} as typeof window.myJetpackInitialState.myJetpackFlags;
			window.JetpackScriptData.site.is_multisite = true;
			try {
				const blockedModule = { ...sharing, module, activated: true };
				const state =
					module === 'backup'
						? resolveFeatureState(
								{
									slug: 'backup',
									name: 'VaultPress Backup',
									plans: [],
									in_jetpack: true,
									module,
									plugin: 'jetpack-backup',
									plugin_status: 'not-installed',
								} as MainFeature,
								'active',
								undefined,
								{ backup: blockedModule },
								{}
							)
						: getModuleFeatureState( blockedModule, {} );
				const groups = [ { label: 'Security', states: [ state ] } ];
				render(
					<QueryClientProvider client={ new QueryClient() }>
						<MoreFeatures groups={ groups } selection={ selection } jetpack="active" />
					</QueryClientProvider>
				);
				expect( screen.getByText( 'Not available on multisite' ) ).toBeVisible();
				expect( screen.getByText( 'Unavailable' ) ).toBeVisible();
				expect( screen.queryByRole( 'switch' ) ).not.toBeInTheDocument();
				expect( screen.queryByRole( 'button' ) ).not.toBeInTheDocument();
				expect( filterMoreFeatures( groups, 'available', '' ) ).toEqual( [] );
			} finally {
				window.JetpackScriptData.site.is_multisite = false;
			}
		}
	);

	it.each( [ false, 'active' ] as const )(
		'keeps the plugin route unless the host forces its unavailable module (override: %s)',
		override => {
			setSiteEditor( { isBlockTheme: false } );
			const state = resolveFeatureState(
				{
					slug: 'videopress',
					name: 'VideoPress',
					description: 'Manage videos.',
					plans: [],
					in_jetpack: true,
					product: 'videopress',
					plugin: 'jetpack-videopress',
					plugin_status: 'inactive',
				} as MainFeature,
				'active',
				undefined,
				{
					videopress: {
						...sharing,
						module: 'videopress',
						available: false,
						unavailable_reason: 'Unavailable in Offline mode',
						override,
					},
				},
				{}
			);
			const groups = [ { label: 'Video', states: [ state ] } ];
			expect( filterMoreFeatures( groups, 'available', '' ) ).toHaveLength( override ? 0 : 1 );
			render(
				<QueryClientProvider client={ new QueryClient() }>
					<MoreFeatures groups={ groups } selection={ selection } jetpack="active" isList />
				</QueryClientProvider>
			);
			expect( screen.queryByText( 'Jetpack module: Unavailable in Offline mode' ) !== null ).toBe(
				! override
			);
			expect( screen.queryByText( /by your host or site administrator/ ) ).not.toBeInTheDocument();
			expect( screen.queryByText( 'Inactive' ) !== null ).toBe( ! override );
			expect( screen.queryByText( 'Unavailable' ) !== null ).toBe( !! override );
			expect( screen.queryByText( 'Unavailable in Offline mode' ) !== null ).toBe( !! override );
			expect( screen.queryByRole( 'switch', { name: 'Activate VideoPress' } ) !== null ).toBe(
				! override
			);
			expect( screen.queryByRole( 'checkbox', { name: 'Select VideoPress' } ) !== null ).toBe(
				! override
			);
		}
	);

	it( 'says what to do in Settings › Sharing, and drops the status badge, where the block replaces the module', () => {
		setSiteEditor( {
			isBlockTheme: true,
			isSharingBlockAvailable: true,
		} );

		renderSection();

		expect(
			screen.getByText( 'Choose where the Sharing Buttons block goes on your posts and pages.' )
		).toBeInTheDocument();
		expect( screen.queryByText( 'Inactive' ) ).not.toBeInTheDocument();
	} );

	it( 'keeps the module description and badge on a classic theme', () => {
		setSiteEditor( { isBlockTheme: false } );

		renderSection();

		expect( screen.getByText( sharing.description ) ).toBeInTheDocument();
		expect( screen.getByText( 'Inactive' ) ).toBeInTheDocument();
	} );

	it( 'drops the headings when the rows are search results', () => {
		setSiteEditor( { isBlockTheme: false } );

		render(
			<MoreFeatures
				groups={ [ { label: 'Engagement', states: [ getModuleFeatureState( sharing, {} ) ] } ] }
				selection={ selection }
				jetpack="active"
				isSearching
			/>
		);

		expect( screen.getByText( sharing.name ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'heading', { name: 'Engagement' } ) ).not.toBeInTheDocument();
		expect( screen.getByRole( 'heading', { name: 'More Features' } ) ).toHaveClass(
			'screen-reader-text'
		);
	} );

	it( 'renders the modules under their heading with nothing to open', () => {
		setSiteEditor( { isBlockTheme: false } );

		renderSection();

		expect( screen.getByRole( 'heading', { name: 'Engagement' } ) ).toBeInTheDocument();
		// Not a heading: WPDS fonts those differently, and these must read like the cards above.
		expect( screen.getByText( sharing.name ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'heading', { name: sharing.name } ) ).not.toBeInTheDocument();
		expect( screen.queryByRole( 'button', { name: /Learn more about/ } ) ).not.toBeInTheDocument();
	} );

	const analytics: MainFeatureSettingsEntry = {
		slug: 'google-analytics',
		name: 'Google Analytics',
		description: 'Track your site with Google Analytics.',
		status: 'inactive',
	};
	const planUpgrade = 'https://wordpress.com/setup/plan-upgrade?feature=google-analytics';

	it.each( [
		[ 'opens its panel where the plan includes it', analytics, 1, null ],
		[
			'sells the host\u2019s plans where the plan lacks it',
			{ ...analytics, upgrade: { path: '', name: 'WordPress.com', url: planUpgrade } },
			0,
			planUpgrade,
		],
	] )( 'a settings entry %s', ( _name, entry, configureLinks, upgradeHref ) => {
		setSiteEditor( { isBlockTheme: false } );

		render(
			<MemoryRouter initialEntries={ [ '/features?view=list' ] }>
				<MoreFeatures
					groups={ [ { label: 'Analytics', states: [ getSettingsEntryFeatureState( entry ) ] } ] }
					selection={ selection }
					jetpack="active"
				/>
			</MemoryRouter>
		);

		expect( screen.queryAllByRole( 'link', { name: 'Configure Google Analytics' } ) ).toHaveLength(
			configureLinks
		);
		expect(
			screen.queryByRole( 'link', { name: 'Upgrade to WordPress.com' } )?.getAttribute( 'href' ) ??
				null
		).toBe( upgradeHref );
	} );

	it( 'links to an active module\u2019s settings, and to nothing while it is off or switching', () => {
		setSiteEditor( { isBlockTheme: false } );
		// A page the settings panel flag would name, so this also keeps "Configure" when the flag is off.
		const url = 'https://example.com/wp-admin/admin.php?page=jetpack-seo';
		const configured = { ...sharing, configure_url: url };
		const link = () => screen.queryByRole( 'link', { name: 'Configure Sharing Buttons' } );

		const { rerender } = renderSection( { ...configured, activated: true } );
		expect( link() ).toHaveAttribute( 'href', url );

		rerender( section( configured ) );
		expect( link() ).not.toBeInTheDocument();

		rerender( section( configured, { 'module:sharedaddy': true } ) );
		expect( link() ).not.toBeInTheDocument();
	} );

	const panel = '/features?view=list&configure=sharedaddy';
	const admin = 'https://example.com/wp-admin/';

	it.each( [
		[ 'records the panel open', '/features?view=list', false, 1 ],
		[
			'records nothing for the panel already open',
			'/features?view=list&configure=sharedaddy',
			false,
			0,
		],
		[ 'records nothing with Meta held', '/features?view=list', true, 0 ],
	] )( '%s when its Configure link is clicked', async ( _name, entry, meta, opens ) => {
		setSiteEditor( { isBlockTheme: false } );
		window.JetpackScriptData = {
			...window.JetpackScriptData,
			myJetpack: { settingsConsolidation: true },
		} as Window[ 'JetpackScriptData' ];
		render(
			<MemoryRouter initialEntries={ [ entry ] }>
				{ section( {
					...sharing,
					activated: true,
					options: { show_headline: true },
					configure_url: `${ admin }admin.php?page=jetpack-settings#/settings?term=sharedaddy`,
				} ) }
			</MemoryRouter>
		);

		const link = screen.getByRole( 'link', { name: 'Configure Sharing Buttons' } );
		// The browser would open a new tab; jsdom cannot navigate.
		link.addEventListener( 'click', event => meta && event.preventDefault() );
		const user = userEvent.setup();
		if ( meta ) {
			await user.keyboard( '{Meta>}' );
		}
		await user.click( link );

		expect( recordEvent.mock.calls ).toEqual(
			Array( opens ).fill( [
				'jetpack_myjetpack_settings_panel_open',
				{ feature_slug: 'sharedaddy', trigger: 'configure-link', event_version: 1 },
			] )
		);
	} );

	it.each( [
		[
			'the settings-search default',
			`${ admin }admin.php?page=jetpack-settings#/settings?term=sharedaddy`,
			panel,
			'Configure',
			'Configure Sharing Buttons',
		],
		[
			'the panel URL',
			`${ admin }admin.php?page=my-jetpack&p=%2Ffeatures%3Fconfigure%3Dsharedaddy`,
			panel,
			'Configure',
			'Configure Sharing Buttons',
		],
		[
			'the SEO page',
			`${ admin }admin.php?page=jetpack-seo`,
			null,
			'Manage in SEO',
			'Manage Sharing Buttons in SEO',
		],
		[
			'a WordPress Settings screen',
			`${ admin }options-general.php?page=sharing`,
			null,
			'Manage in Settings',
			'Manage Sharing Buttons in Settings',
		],
		[
			'the Monetize page',
			`${ admin }admin.php?page=jetpack-monetize&p=%2F%3Ftab%3Dsettings`,
			null,
			'Manage in Monetize',
			'Manage Sharing Buttons in Monetize',
		],
		[
			'the Customizer',
			`${ admin }customize.php?autofocus[panel]=widgets`,
			null,
			'Manage in Customizer',
			'Manage Sharing Buttons in Customizer',
		],
		[
			'the Protect page',
			`${ admin }admin.php?page=jetpack-protect&p=firewall`,
			null,
			'Manage in Protect',
			'Manage Sharing Buttons in Protect',
		],
		[
			'a page it cannot name',
			`${ admin }admin.php?page=vaultpress`,
			null,
			'Configure',
			'Configure Sharing Buttons',
		],
	] )(
		'with settings consolidation on, labels the link to %s',
		( _name, configureUrl, panelHref, text, name ) => {
			setSiteEditor( { isBlockTheme: false } );
			window.JetpackScriptData = {
				...window.JetpackScriptData,
				myJetpack: { settingsConsolidation: true },
			} as Window[ 'JetpackScriptData' ];

			render(
				<MemoryRouter initialEntries={ [ '/features?view=list' ] }>
					{ section( {
						...sharing,
						activated: true,
						options: { show_headline: true },
						configure_url: configureUrl,
					} ) }
				</MemoryRouter>
			);

			const link = screen.getByRole( 'link', { name } );
			expect( link ).toHaveAttribute( 'href', panelHref ?? configureUrl );
			expect( link ).toHaveTextContent( text );
		}
	);

	it( 'links to no settings for a module still waiting for an account', () => {
		setSiteEditor( { isBlockTheme: false } );
		const waiting = {
			...sharing,
			activated: true,
			available: false,
			requires_user_connection: true,
			configure_url: 'https://example.com/settings',
		};

		render( <FeatureItem state={ getModuleFeatureState( waiting, {}, true ) } /> );

		expect( screen.getByRole( 'button', { name: /^Connect account for / } ) ).toBeVisible();
		expect( screen.queryByRole( 'link', { name: /^Configure / } ) ).not.toBeInTheDocument();
	} );

	it( 'links to no settings where the block replaces the module', () => {
		setSiteEditor( {
			isBlockTheme: true,
			isSharingBlockAvailable: true,
		} );

		renderSection( { ...sharing, activated: true, configure_url: 'https://example.com/settings' } );

		expect(
			screen.getByText( 'Legacy sharing buttons cannot be customized on block themes.' )
		).toBeInTheDocument();
		expect( screen.queryByRole( 'link', { name: /^Configure / } ) ).not.toBeInTheDocument();
	} );

	it( 'leaves the settings link to the details of a card that opens them', () => {
		setSiteEditor( { isBlockTheme: false } );
		const active = { ...sharing, activated: true, configure_url: 'https://example.com/settings' };

		render( <FeatureItem state={ getModuleFeatureState( active, {} ) } onOpen={ jest.fn() } /> );

		expect( screen.getByText( sharing.name ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'link', { name: /^Configure / } ) ).not.toBeInTheDocument();
	} );

	it( 'drops a settings link that would lead only to the module\u2019s own switch', () => {
		const search = 'https://example.com/wp-admin/admin.php?page=jetpack-settings#/settings?term=x';
		const url = ( overrides: Partial< MyJetpackModule > ) =>
			getModuleSettingsUrl( { ...sharing, ...overrides } );

		expect( url( { configure_url: search, options: [] } ) ).toBeUndefined();
		expect( url( { configure_url: search } ) ).toBeUndefined();
		expect( url( { configure_url: search, options: { show_headline: true } } ) ).toBe( search );
		expect( url( { configure_url: 'https://example.com/sharing', options: [] } ) ).toBe(
			'https://example.com/sharing'
		);
	} );

	it( 'drops the widgets settings link on a block theme, which has no widget areas', () => {
		const widgets = { ...sharing, module: 'widgets', configure_url: 'https://example.com/widgets' };

		setSiteEditor( { isBlockTheme: true } );
		expect( getModuleSettingsUrl( widgets ) ).toBeUndefined();

		setSiteEditor( { isBlockTheme: false } );
		expect( getModuleSettingsUrl( widgets ) ).toBe( 'https://example.com/widgets' );
	} );
} );

describe( 'MoreFeatures tracking', () => {
	it( 'names the section a module was switched from, through the real card', () => {
		render(
			<FeaturesTrackingProvider filter="all" search="" view="grid">
				<MoreFeatures
					groups={ [ { label: 'Engagement', states: [ getModuleFeatureState( sharing, {} ) ] } ] }
					selection={ selection }
					jetpack="active"
				/>
			</FeaturesTrackingProvider>
		);

		act( () => mockModuleSwitch.onSwitch?.( true ) );

		expect( recordEvent ).toHaveBeenCalledWith(
			'jetpack_myjetpack_feature_action',
			expect.objectContaining( {
				action: 'activate',
				origin: 'more_features',
				feature_slug: 'sharedaddy',
			} )
		);
	} );

	it( 'names the section behind its offer to activate Jetpack', async () => {
		render(
			<QueryClientProvider client={ new QueryClient() }>
				<FeaturesTrackingProvider filter="all" search="" view="grid">
					<MoreFeatures groups={ [] } selection={ selection } jetpack="inactive" />
				</FeaturesTrackingProvider>
			</QueryClientProvider>
		);

		await userEvent.click( screen.getByRole( 'button', { name: 'Activate Jetpack' } ) );

		expect( recordEvent ).toHaveBeenCalledWith(
			'jetpack_myjetpack_feature_action',
			expect.objectContaining( { action: 'activate', origin: 'more_features' } )
		);
	} );
	it( 'names the section from the list view too, not just the grid', () => {
		render(
			<FeaturesTrackingProvider filter="all" search="" view="list">
				<MoreFeatures
					groups={ [ { label: 'Engagement', states: [ getModuleFeatureState( sharing, {} ) ] } ] }
					selection={ selection }
					jetpack="active"
					isList
				/>
			</FeaturesTrackingProvider>
		);

		act( () => mockModuleSwitch.onSwitch?.( true ) );

		expect( recordEvent ).toHaveBeenCalledWith(
			'jetpack_myjetpack_feature_action',
			expect.objectContaining( { origin: 'more_features', feature_slug: 'sharedaddy' } )
		);
	} );
} );
