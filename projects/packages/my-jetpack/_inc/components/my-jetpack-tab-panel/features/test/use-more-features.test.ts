import { getHostUpgradeUrl, isPlanLocked } from '../feature-state';
import { getFeatureStatusLabel } from '../module-availability';
import { filterMoreFeatures, getModuleFeatureState, groupMoreFeatures } from '../use-more-features';
import type { MyJetpackModule } from '../../../../types';

const mod = ( slug: string, overrides: Partial< MyJetpackModule > = {} ): MyJetpackModule =>
	( {
		module: slug,
		name: slug.toUpperCase(),
		description: `${ slug } description`,
		long_description: '',
		search_terms: '',
		available: true,
		activated: false,
		...overrides,
	} ) as MyJetpackModule;

const modules = Object.fromEntries(
	[
		mod( 'sso', { activated: true } ),
		mod( 'monitor' ),
		mod( 'publicize' ),
		mod( 'stats' ),
		mod( 'zeta' ),
		mod( 'alpha' ),
		mod( 'waf', { available: false } ),
		mod( 'vaultpress', { available: false } ),
		// Deprecated: left out by the hidden set, as the hook passes it.
		mod( 'google-fonts' ),
	].map( $module => [ $module.module, $module ] )
);

const features = [
	{ module: '', product: 'social' },
	{ module: 'stats', product: '' },
] as MainFeature[];

const groups = [
	// Listed out of order: the group sorts by name, not by this list.
	{ label: 'Security', groups: [ 'security' ], modules: [ 'sso', 'waf', 'monitor' ] },
	{ label: 'Design', modules: [ 'google-fonts' ] },
	{ label: 'Analytics', modules: [ 'zeta' ] },
	{ label: 'Earn', modules: [ 'wordads' ] },
];

const slugsOf = ( grouped: ReturnType< typeof groupMoreFeatures > ) =>
	grouped.map( group => [ group.label, group.states.map( state => state.feature.slug ) ] );

it.each( [ 'long_description', 'module_tags' ] )(
	'searches %s only for migrated module views',
	field => {
		const module = mod( 'alpha', { [ field ]: field === 'module_tags' ? [ 'needle' ] : 'needle' } );
		const grouped = groupMoreFeatures( [], [], { alpha: module }, {}, {} );
		expect( filterMoreFeatures( grouped, 'all', 'needle' ) ).toEqual( [] );
		expect( slugsOf( filterMoreFeatures( grouped, 'all', 'needle', true ) ) ).toEqual( [
			[ '', [ 'alpha' ] ],
		] );
	}
);

describe( 'groupMoreFeatures', () => {
	const grouped = groupMoreFeatures(
		features,
		groups,
		modules,
		{ social: 'publicize' },
		{},
		new Set( [ 'google-fonts' ] )
	);

	it( 'sorts groups and their modules by name with Other last, drops empty groups and leaves out covered, hidden and legacy modules', () => {
		expect( slugsOf( grouped ) ).toEqual( [
			[ 'Analytics', [ 'zeta' ] ],
			[ 'Security', [ 'monitor', 'sso', 'waf' ] ],
			[ 'Other', [ 'alpha' ] ],
		] );
	} );

	const plansUrl = 'https://wordpress.com/setup/plan-upgrade?feature=wordads-instant';

	it.each( [
		[ 'locks Ads with the host\u2019s upgrade', { url: plansUrl }, true, plansUrl ],
		[ 'locks Ads with no upgrade where the host sells nothing', { url: '' }, true, '' ],
		[ 'leaves Ads unavailable where no host answers', {}, false, null ],
	] )( '%s, as the Monetize card carries it', ( _name, upgrade, locked, url ) => {
		const monetize = {
			slug: 'monetize',
			module: 'monetize',
			upgrade: { path: '', name: 'WordPress.com', ...upgrade },
		} as MainFeature;
		const [ earn ] = groupMoreFeatures(
			[ monetize ],
			groups,
			{ wordads: mod( 'wordads', { available: false } ) },
			{},
			{}
		);

		expect( isPlanLocked( earn.states[ 0 ] ) ).toBe( locked );
		expect( getHostUpgradeUrl( earn.states[ 0 ].feature ) ).toBe( url );
	} );

	it( 'lists settings entries under the heading that names them, else under Other, as rows with no switch', () => {
		const entry = ( slug: string, name: string ) => ( {
			slug,
			name,
			description: '',
			status: 'needs-setup' as const,
		} );
		const withEntries = groupMoreFeatures(
			features,
			[ ...groups.slice( 0, 2 ), { ...groups[ 2 ], settings: [ 'ga' ] } ],
			modules,
			{ social: 'publicize' },
			{},
			new Set( [ 'google-fonts' ] ),
			false,
			[ entry( 'ga', 'A GA' ), entry( 'loose', 'B LOOSE' ) ]
		);

		expect( slugsOf( withEntries ) ).toEqual( [
			[ 'Analytics', [ 'ga', 'zeta' ] ],
			[ 'Security', [ 'monitor', 'sso', 'waf' ] ],
			[ 'Other', [ 'alpha', 'loose' ] ],
		] );
		// On but unfinished: filtered as active, badged as needing setup.
		expect( withEntries[ 0 ].states[ 0 ] ).toMatchObject( {
			status: 'active',
			control: { kind: 'none' },
			settingsEntry: true,
			needsSetup: true,
		} );
		expect( getFeatureStatusLabel( withEntries[ 0 ].states[ 0 ] ) ).toBe( 'Needs setup' );
	} );

	it( 'leaves out a product\u2019s module even while a pre-release gate hides its card', () => {
		// The AI card resolves no module while the gate is on; the module must not turn up
		// under Other instead, offering the switch the gate withheld.
		const withAi = { ...modules, ai: mod( 'ai' ) };
		const aiFeature = [ { module: '', product: 'jetpack-ai' } ] as MainFeature[];

		const withAiFeature = groupMoreFeatures(
			aiFeature,
			groups,
			withAi,
			{ 'jetpack-ai': 'ai' },
			{}
		);

		expect(
			withAiFeature.flatMap( group => group.states.map( state => state.feature.slug ) )
		).not.toContain( 'ai' );
	} );

	it( 'shows the value a switch asked for while its request is out', () => {
		const asked = groupMoreFeatures( features, groups, modules, {}, { 'module:monitor': true } );
		const monitor = asked.find( group => group.label === 'Security' )!.states[ 0 ];

		expect( monitor.status ).toBe( 'active' );
		expect( monitor.isSwitching ).toBe( true );
	} );

	it.each( [ false, true ] )(
		'excludes the helper-owned custom content types module (active: %s)',
		activated => {
			const groupedWithCpt = groupMoreFeatures(
				[],
				[ { label: 'Writing', modules: [ 'custom-content-types', 'monitor' ] } ],
				{
					'custom-content-types': mod( 'custom-content-types', { activated } ),
					monitor: mod( 'monitor' ),
				},
				{},
				{}
			);

			expect( slugsOf( groupedWithCpt ) ).toEqual( [ [ 'Writing', [ 'monitor' ] ] ] );
		}
	);

	it( 'filters by status and heading group, and hides modules under essential', () => {
		const filtered = ( filter: Parameters< typeof filterMoreFeatures >[ 1 ] ) =>
			filterMoreFeatures( grouped, filter, '' ).flatMap( group =>
				group.states.map( state => state.feature.slug )
			);

		expect( filtered( 'active' ) ).toEqual( [ 'sso' ] );
		expect( filtered( 'inactive' ) ).toEqual( [ 'zeta', 'monitor', 'waf', 'alpha' ] );
		expect( filtered( 'security' ) ).toEqual( [ 'monitor', 'sso', 'waf' ] );
		expect( filtered( 'growth' ) ).toEqual( [] );
		expect( filtered( 'essential' ) ).toEqual( [] );
	} );

	it( 'keeps a module whose switch is still in flight, whatever the filter says', () => {
		const asked = groupMoreFeatures( features, groups, modules, {}, { 'module:monitor': true } );

		// The click moved it to Active, but it must not leave the Inactive list mid-request.
		expect(
			filterMoreFeatures( asked, 'inactive', '' ).flatMap( group =>
				group.states.map( state => state.feature.slug )
			)
		).toContain( 'monitor' );
	} );

	it( 'searches regardless of the filter, returning one unlabelled group', () => {
		const found = filterMoreFeatures( grouped, 'active', 'monitor' );

		expect( slugsOf( found ) ).toEqual( [ [ '', [ 'monitor' ] ] ] );
	} );

	it( 'ranks results across groups rather than within each one', () => {
		// 'zeta' is an exact name match in Analytics; Security's 'sso' only matches its
		// description, so group order must not float it above the better match.
		const ranked = filterMoreFeatures(
			groupMoreFeatures(
				features,
				[
					{ label: 'Security', modules: [ 'sso' ] },
					{ label: 'Analytics', modules: [ 'zeta' ] },
				],
				{ ...modules, sso: mod( 'sso', { description: 'zeta' } ) },
				{ social: 'publicize' },
				{},
				new Set()
			),
			'all',
			'zeta'
		);

		expect( ranked ).toHaveLength( 1 );
		expect( ranked[ 0 ].states.map( state => state.feature.slug ) ).toEqual( [ 'zeta', 'sso' ] );
	} );

	it( 'drops the search results entirely when nothing matches', () => {
		expect( filterMoreFeatures( grouped, 'all', 'nothingmatchesthis' ) ).toEqual( [] );
	} );
} );

describe( 'getHiddenModules', () => {
	const design = {
		'google-fonts': mod( 'google-fonts' ),
		widgets: mod( 'widgets', { activated: true } ),
		'widget-visibility': mod( 'widget-visibility' ),
	};
	// A fresh copy per case: the page-load snapshot is module-scoped.
	const hiddenOnLoad = async (
		isBlockTheme: boolean,
		...loads: Record< string, MyJetpackModule >[]
	) => {
		window.myJetpackInitialState = {
			deprecatedModules: [
				'google-fonts',
				...( isBlockTheme ? [ 'widgets', 'widget-visibility' ] : [] ),
			],
		} as Window[ 'myJetpackInitialState' ];
		let hidden: Set< string > = new Set();
		await jest.isolateModulesAsync( async () => {
			const { getHiddenModules } = await import( '../use-more-features' );
			loads.forEach( load => ( hidden = getHiddenModules( load ) ) );
		} );
		return [ ...hidden ];
	};

	it( 'hides Google Fonts and, on a block theme, the widget modules, unless one is on', async () => {
		await expect( hiddenOnLoad( true, design ) ).resolves.toEqual( [
			'google-fonts',
			'widget-visibility',
		] );
	} );

	it( 'keeps the widget modules on a classic theme', async () => {
		await expect( hiddenOnLoad( false, design ) ).resolves.toEqual( [ 'google-fonts' ] );
	} );

	it( 'keeps a module switched off since the page loaded', async () => {
		const off = { ...design, widgets: mod( 'widgets' ) };

		await expect( hiddenOnLoad( true, design, off ) ).resolves.toEqual( [
			'google-fonts',
			'widget-visibility',
		] );
	} );

	it( 'drops the Design group once nothing in it is left', () => {
		const grouped = groupMoreFeatures(
			[],
			[ { label: 'Design', modules: [ 'google-fonts', 'widget-visibility' ] } ],
			design,
			{},
			{},
			new Set( [ 'google-fonts', 'widget-visibility' ] )
		);

		expect( grouped.map( group => group.label ) ).not.toContain( 'Design' );
		// Hidden, not moved: they must not resurface under Other.
		expect( slugsOf( grouped ).flatMap( ( [ , slugs ] ) => slugs ) ).toEqual( [ 'widgets' ] );
	} );
} );

it( 'keeps an account-required extra module visible and excludes it from Available', () => {
	const module = {
		module: 'notes',
		name: 'Notifications',
		available: false,
		activated: true,
		requires_user_connection: true,
	} as MyJetpackModule;
	const state = getModuleFeatureState( module, {}, true );
	const accountGroups = [ { label: 'Other', states: [ state ] } ];
	expect( state.control ).toEqual( {
		kind: 'module',
		module: expect.objectContaining( { module: 'notes', available: true } ),
	} );
	expect( state.accountNeeded ).toBe( true );
	expect( filterMoreFeatures( accountGroups, 'all', '' )[ 0 ].states ).toEqual( [ state ] );
	expect( filterMoreFeatures( accountGroups, 'available', '' ) ).toEqual( [] );
} );
