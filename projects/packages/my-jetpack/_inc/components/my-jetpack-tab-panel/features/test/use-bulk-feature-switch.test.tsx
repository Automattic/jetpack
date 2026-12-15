import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import { useRequestedSwitches } from '../../../../data/requested-switch-state';
import { isBulkSwitchable, useBulkFeatureSwitch } from '../use-bulk-feature-switch';
import type { FeatureState } from '../feature-state';
import type { BulkOutcome } from '../use-bulk-feature-switch';
import type { ReactNode } from 'react';

const mockSuccess = jest.fn();
const mockError = jest.fn();
const mockFetchModules = jest.fn();

jest.mock( '@wordpress/api-fetch' );

jest.mock( '@automattic/jetpack-shared-stores', () => ( { store: 'modules-store' } ) );
jest.mock( '@wordpress/notices', () => ( { store: 'core/notices' } ) );

jest.mock( '@wordpress/data', () => ( {
	select: () => ( { hasFinishedResolution: () => false } ),
	useDispatch: () => ( {
		fetchModules: mockFetchModules,
		createSuccessNotice: mockSuccess,
		createErrorNotice: mockError,
	} ),
} ) );

const mockApiFetch = apiFetch as unknown as jest.Mock;

const moduleState = ( slug: string, status: 'active' | 'inactive', overrides = {} ) =>
	( {
		feature: { slug, name: `${ slug } feature` },
		status,
		control: {
			kind: 'module',
			module: { module: slug, available: true, activated: status === 'active', ...overrides },
		},
	} ) as FeatureState;

const pluginState = ( slug: string, status: 'active' | 'inactive', pluginName = '' ) =>
	( {
		feature: { slug, name: `${ slug } feature`, plugin_name: pluginName },
		status,
		control: { kind: 'plugin', plugin: slug },
	} ) as FeatureState;

const renderBulk = () => {
	const client = new QueryClient();

	return renderHook(
		() => ( { bulk: useBulkFeatureSwitch(), requested: useRequestedSwitches() } ),
		{
			wrapper: ( { children }: { children: ReactNode } ) => (
				<QueryClientProvider client={ client }>{ children }</QueryClientProvider>
			),
		}
	);
};

const settled = ( failed: unknown[] = [] ) =>
	Promise.resolve( { state: { features: [] }, failed } );

// The batch's response, with these features' plugins off afterwards.
const settledOff = ( failed: unknown[], off: string[] ) =>
	Promise.resolve( {
		state: { features: off.map( slug => ( { slug, plugin_status: 'inactive' } ) ) },
		failed,
	} );

beforeEach( () => {
	jest.clearAllMocks();
	mockApiFetch.mockImplementation( () => settled() );
	mockFetchModules.mockResolvedValue( true );
} );

describe( 'isBulkSwitchable', () => {
	beforeAll( () => {
		window.myJetpackInitialState = {
			protectPageModuleUrls: { waf: 'admin.php?page=jetpack-protect' },
		} as unknown as Window[ 'myJetpackInitialState' ];
	} );

	afterAll( () => {
		delete window.myJetpackInitialState;
	} );

	it.each( [
		[ 'a module with a plain switch', moduleState( 'stats', 'inactive' ), true ],
		[ 'a module whose settings are on the Protect page', moduleState( 'waf', 'inactive' ), false ],
		[ 'a plugin switch', pluginState( 'akismet', 'active' ), true ],
		[ 'an unavailable module', moduleState( 'stats', 'inactive', { available: false } ), false ],
		[ 'a forced module', moduleState( 'stats', 'active', { override: 'active' } ), false ],
		[
			'a forced plugin',
			{
				...pluginState( 'akismet', 'inactive' ),
				control: { kind: 'plugin', plugin: 'akismet', override: 'inactive' },
			} as FeatureState,
			false,
		],
		[
			'a feature still loading',
			{ ...moduleState( 'stats', 'inactive' ), pending: true } as FeatureState,
			false,
		],
		[
			'a feature already switching',
			{ ...pluginState( 'akismet', 'active' ), isSwitching: true } as FeatureState,
			false,
		],
		[
			'a plugin waiting for an account',
			{ ...pluginState( 'jetpack-social', 'active' ), accountNeeded: true } as FeatureState,
			false,
		],
		[
			'a plugin that needs installing',
			{ ...pluginState( 'akismet', 'inactive' ), control: { kind: 'install-plugin', plugin: 'a' } },
			false,
		],
		[
			'a feature with no control',
			{ ...pluginState( 'akismet', 'inactive' ), control: { kind: 'none' } },
			false,
		],
	] as [ string, FeatureState, boolean ][] )( '%s', ( _label, state, expected ) => {
		expect( isBulkSwitchable( state ) ).toBe( expected );
	} );
} );

describe( 'useBulkFeatureSwitch', () => {
	it( 'switches everything in one request, leaving out what is already in the asked-for state', async () => {
		const { result } = renderBulk();

		await act( () =>
			result.current.bulk.run(
				[
					moduleState( 'stats', 'inactive' ),
					moduleState( 'likes', 'active' ),
					pluginState( 'akismet', 'inactive' ),
				],
				true
			)
		);

		expect( mockApiFetch ).toHaveBeenCalledTimes( 1 );
		expect( mockApiFetch ).toHaveBeenCalledWith( {
			path: '/wpcom/v2/my-jetpack/site/features/bulk',
			method: 'POST',
			data: { active: true, modules: [ 'stats' ], plugins: [ 'akismet' ] },
		} );
		expect( mockSuccess ).toHaveBeenCalledWith( '2 features activated.', { type: 'snackbar' } );
		expect( mockError ).not.toHaveBeenCalled();
	} );

	it( 'records the plugins the batch switched on in the page state, for readers outside the Features tab', async () => {
		window.myJetpackInitialState = {
			products: { items: { videopress: { is_plugin_active: false } } },
		} as unknown as Window[ 'myJetpackInitialState' ];
		mockApiFetch.mockImplementation( () =>
			Promise.resolve( {
				state: { features: [ { product: 'videopress', plugin_status: 'active' } ] },
				failed: [],
			} )
		);
		const { result } = renderBulk();

		await act( () =>
			result.current.bulk.run( [ pluginState( 'jetpack-videopress', 'inactive' ) ], true )
		);

		expect( window.myJetpackInitialState.products.items.videopress.is_plugin_active ).toBe( true );
	} );

	it( 'holds every row at the asked-for value until the batch and the modules have landed', async () => {
		let answer: ( value: unknown ) => void = () => undefined;
		let refreshed: ( value: boolean ) => void = () => undefined;
		mockApiFetch.mockImplementation( () => new Promise( resolve => ( answer = resolve ) ) );
		mockFetchModules.mockImplementation( () => new Promise( resolve => ( refreshed = resolve ) ) );

		const { result } = renderBulk();

		let run: Promise< BulkOutcome > = Promise.resolve( { attempted: 0, failed: [] } );
		act( () => {
			run = result.current.bulk.run(
				[
					moduleState( 'stats', 'active' ),
					pluginState( 'akismet', 'active' ),
					moduleState( 'monitor', 'active', { available: false } ),
				],
				false
			);
		} );

		const bothHeld = { 'module:stats': false, 'plugin:akismet': false };

		expect( result.current.requested ).toEqual( bothHeld );
		expect( result.current.bulk.isRunning ).toBe( true );

		await waitFor( () => expect( mockApiFetch ).toHaveBeenCalled() );
		await act( async () => answer( { state: { features: [] }, failed: [] } ) );

		// The response is in, but the modules store has not caught up yet.
		expect( result.current.requested ).toEqual( bothHeld );

		await act( async () => {
			refreshed( true );
			await run;
		} );

		expect( result.current.requested ).toEqual( {} );
		expect( result.current.bulk.isRunning ).toBe( false );
	} );

	it( 'names each feature the site could not switch, with the reason it gave', async () => {
		mockApiFetch.mockImplementation( () =>
			settled( [ { type: 'plugin', slug: 'akismet', message: 'This plugin runs the page.' } ] )
		);

		const { result } = renderBulk();

		await act( () =>
			result.current.bulk.run(
				[ moduleState( 'stats', 'active' ), pluginState( 'akismet', 'active' ) ],
				false
			)
		);

		expect( mockSuccess ).toHaveBeenCalledWith( '1 feature deactivated.', { type: 'snackbar' } );
		expect( mockError ).toHaveBeenCalledWith( 'akismet feature: This plugin runs the page.', {
			type: 'snackbar',
		} );
	} );

	const videopressModuleFailed = [
		{ type: 'plugin', slug: 'jetpack-videopress', message: 'Error deactivating Jetpack module' },
	];

	it.each( [
		[
			'one plugin it switched off',
			[],
			[],
			[ 'jetpack-boost', 'akismet' ],
			'2 features deactivated. Also deactivated the Jetpack Boost plugin.',
		],
		[
			'every plugin it switched off',
			[ pluginState( 'jetpack-videopress', 'active', 'Jetpack VideoPress' ) ],
			[],
			[ 'jetpack-boost', 'akismet', 'jetpack-videopress' ],
			'3 features deactivated. Also deactivated these plugins: Jetpack Boost, Jetpack VideoPress.',
		],
		[
			'no plugin the site could not switch off',
			[ pluginState( 'jetpack-protect', 'active', 'Jetpack Protect' ) ],
			[ { type: 'plugin', slug: 'jetpack-protect', message: 'Nope.' } ],
			[ 'jetpack-boost', 'akismet' ],
			'2 features deactivated. Also deactivated the Jetpack Boost plugin.',
		],
		[
			'a plugin left off when its module then failed',
			[ pluginState( 'jetpack-videopress', 'active', 'Jetpack VideoPress' ) ],
			videopressModuleFailed,
			[ 'jetpack-boost', 'akismet', 'jetpack-videopress' ],
			'2 features deactivated. Also deactivated these plugins: Jetpack Boost, Jetpack VideoPress.',
		],
		[
			'no plugin for a feature its module switched off',
			[
				{
					...moduleState( 'stats', 'active' ),
					feature: { slug: 'stats', name: 'Stats', plugin_name: 'Jetpack Stats' },
				} as FeatureState,
			],
			[],
			[ 'jetpack-boost', 'akismet', 'stats' ],
			'3 features deactivated. Also deactivated the Jetpack Boost plugin.',
		],
	] )(
		'names %s, unless the feature already carries its name',
		async ( _label, extra, failed, off, notice ) => {
			mockApiFetch.mockImplementation( () => settledOff( failed, off ) );
			const sameName = {
				...pluginState( 'akismet', 'active' ),
				feature: { slug: 'akismet', name: 'Akismet Anti-spam', plugin_name: 'Akismet Anti-spam' },
			} as FeatureState;

			const { result } = renderBulk();

			await act( () =>
				result.current.bulk.run(
					[ pluginState( 'jetpack-boost', 'active', 'Jetpack Boost' ), sameName, ...extra ],
					false
				)
			);

			expect( mockSuccess ).toHaveBeenCalledWith( notice, { type: 'snackbar' } );
		}
	);

	it( 'names a plugin left off even when no feature switched off cleanly', async () => {
		mockApiFetch.mockImplementation( () =>
			settledOff( videopressModuleFailed, [ 'jetpack-videopress' ] )
		);

		const { result } = renderBulk();

		await act( () =>
			result.current.bulk.run(
				[ pluginState( 'jetpack-videopress', 'active', 'Jetpack VideoPress' ) ],
				false
			)
		);

		expect( mockSuccess ).toHaveBeenCalledWith( 'Deactivated the Jetpack VideoPress plugin.', {
			type: 'snackbar',
		} );
		expect( mockError ).toHaveBeenCalledWith(
			'jetpack-videopress feature: Error deactivating Jetpack module',
			{ type: 'snackbar' }
		);
	} );

	it( 'resolves to the features that failed, so they can be kept for a retry', async () => {
		mockApiFetch.mockImplementation( () =>
			settled( [ { type: 'plugin', slug: 'akismet', message: 'Nope.' } ] )
		);

		const { result } = renderBulk();

		let outcome: BulkOutcome = { attempted: 0, failed: [] };
		await act( async () => {
			outcome = await result.current.bulk.run(
				[ moduleState( 'stats', 'active' ), pluginState( 'akismet', 'active' ) ],
				false
			);
		} );

		// Both were sent, so the one that came back failed leaves one that did not.
		expect( outcome ).toEqual( { attempted: 2, failed: [ 'akismet' ] } );
		expect( mockApiFetch ).toHaveBeenCalledWith(
			expect.objectContaining( {
				data: { active: false, modules: [ 'stats' ], plugins: [ 'akismet' ] },
			} )
		);
	} );

	it( 'gives features held back for the same reason one notice between them', async () => {
		const reason = 'Plugins can only be deactivated together while the Jetpack plugin is active.';
		mockApiFetch.mockImplementation( () =>
			settled( [
				{ type: 'plugin', slug: 'akismet', message: reason },
				{ type: 'plugin', slug: 'boost', message: reason },
			] )
		);

		const { result } = renderBulk();

		await act( () =>
			result.current.bulk.run(
				[ pluginState( 'akismet', 'active' ), pluginState( 'boost', 'active' ) ],
				false
			)
		);

		expect( mockError ).toHaveBeenCalledTimes( 1 );
		expect( mockError ).toHaveBeenCalledWith( `akismet feature, boost feature: ${ reason }`, {
			type: 'snackbar',
		} );
		expect( mockSuccess ).not.toHaveBeenCalled();
	} );

	it( 'reports a request that fails outright, and lets go of every row', async () => {
		mockApiFetch.mockImplementation( () => Promise.reject( new Error( 'Server error.' ) ) );

		const { result } = renderBulk();

		await act( () => result.current.bulk.run( [ moduleState( 'stats', 'inactive' ) ], true ) );

		expect( mockError ).toHaveBeenCalledWith( 'Server error.', { type: 'snackbar' } );
		expect( mockSuccess ).not.toHaveBeenCalled();
		expect( result.current.requested ).toEqual( {} );
	} );

	it.each( [
		[ 'succeeds', () => settled() ],
		[ 'fails', () => Promise.reject( new Error( 'Server error.' ) ) ],
	] )( 'marks product ownership stale when the run %s', async ( _, post ) => {
		mockApiFetch.mockImplementation( post );
		const invalidate = jest.spyOn( QueryClient.prototype, 'invalidateQueries' );

		const { result } = renderBulk();

		await act( () => result.current.bulk.run( [ pluginState( 'akismet', 'inactive' ) ], true ) );

		expect( invalidate ).toHaveBeenCalledWith( { queryKey: [ 'product ownership' ] } );
		invalidate.mockRestore();
	} );

	it( 'does nothing when every feature is already in the asked-for state', async () => {
		const { result } = renderBulk();

		await act( () => result.current.bulk.run( [ moduleState( 'stats', 'inactive' ) ], false ) );

		expect( mockApiFetch ).not.toHaveBeenCalled();
		expect( mockSuccess ).not.toHaveBeenCalled();
	} );
} );
