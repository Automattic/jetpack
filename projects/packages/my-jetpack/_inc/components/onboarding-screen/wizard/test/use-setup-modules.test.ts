import { act, renderHook } from '@testing-library/react';
import { queueActivationRequest } from '../../../../data/queue-activation-request';
import { readModuleActive, useApplySetupModules, useSetupModules } from '../use-setup-modules';
import type { SetupModule } from '../use-setup-modules';

const mockRequestModuleSwitch = jest.fn();
const mockApiFetch = jest.fn();

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: ( ...args: unknown[] ) => mockApiFetch( ...args ),
} ) );

jest.mock( '../../../../data/module-switch', () => ( {
	__esModule: true,
	requestModuleSwitch: ( ...args: unknown[] ) => mockRequestModuleSwitch( ...args ),
} ) );

const mockStore: { modules: Record< string, object >; isLoading: boolean; resolved: boolean } = {
	modules: {},
	isLoading: false,
	resolved: true,
};

jest.mock( '@automattic/jetpack-shared-stores', () => ( { __esModule: true, store: 'modules' } ) );

jest.mock( '@wordpress/data', () => ( {
	__esModule: true,
	useSelect: ( read: ( select: () => object ) => unknown ) =>
		read( () => ( {
			getJetpackModules: () => mockStore.modules,
			areModulesLoading: () => mockStore.isLoading,
			hasFinishedResolution: () => mockStore.resolved,
		} ) ),
	useDispatch: () => ( { updateJetpackModuleStatus: jest.fn() } ),
} ) );

const module = ( slug: SetupModule[ 'slug' ], activated: boolean, locked = false ) =>
	( {
		slug,
		name: slug,
		description: '',
		icon: null,
		activated,
		locked,
	} ) as unknown as SetupModule;

beforeEach( () => {
	mockRequestModuleSwitch.mockReset();
	mockApiFetch.mockReset().mockRejectedValue( new Error( 'offline' ) );
	mockStore.modules = {};
	mockStore.isLoading = false;
	mockStore.resolved = true;
} );

describe( 'Applying the wizard’s switches', () => {
	it( 'asks only for the switches the user moved, and reports each one', async () => {
		mockRequestModuleSwitch.mockImplementation( ( _toggle, slug ) =>
			Promise.resolve( slug === 'stats' )
		);
		const { result } = renderHook( () => useApplySetupModules() );

		let results;
		await act( async () => {
			results = await result.current.apply(
				[ module( 'stats', true ), module( 'monitor', false ), module( 'contact-form', false ) ],
				{ stats: false, monitor: true }
			);
		} );

		expect( mockRequestModuleSwitch ).toHaveBeenCalledTimes( 2 );
		expect( mockRequestModuleSwitch ).toHaveBeenCalledWith( expect.anything(), 'stats', false );
		expect( mockRequestModuleSwitch ).toHaveBeenCalledWith( expect.anything(), 'monitor', true );
		expect( results ).toEqual( [
			{ slug: 'stats', name: 'stats', wanted: false, ok: true, changed: true },
			// A failed switch is reported, never folded into the rest.
			{ slug: 'monitor', name: 'monitor', wanted: true, ok: false, changed: true },
			{ slug: 'contact-form', name: 'contact-form', wanted: false, ok: true, changed: false },
		] );
	} );

	it.each( [
		[ 'took after all', { monitor: { activated: true } }, true ],
		[ 'did not take', { monitor: { activated: false } }, false ],
		[ 'cannot be confirmed', { monitor: { name: 'Monitor' } }, false ],
		[ 'cannot be asked', new Error( 'offline' ), false ],
	] )( 'asks the site about a switch that reported false, and it %s', async ( _name, read, ok ) => {
		mockRequestModuleSwitch.mockResolvedValue( false );
		if ( read instanceof Error ) {
			mockApiFetch.mockRejectedValue( read );
		} else {
			mockApiFetch.mockResolvedValue( read );
		}
		// The read before the switches knows nothing, so the snapshot stands.
		mockApiFetch.mockResolvedValueOnce( {} );
		const { result } = renderHook( () => useApplySetupModules() );

		let results;
		await act( async () => {
			results = await result.current.apply( [ module( 'monitor', false ) ], { monitor: true } );
		} );

		expect( mockApiFetch ).toHaveBeenCalledWith( { path: '/jetpack/v4/module/all' } );
		expect( results ).toEqual( [
			{ slug: 'monitor', name: 'monitor', wanted: true, ok, changed: true },
		] );
	} );

	it( 'waits for a switch still running before asking the site', async () => {
		mockRequestModuleSwitch.mockResolvedValue( false );
		mockApiFetch.mockResolvedValue( { monitor: { activated: true } } ).mockResolvedValueOnce( {} );
		let finish: () => void = () => {};
		queueActivationRequest( () => new Promise< void >( resolve => ( finish = resolve ) ) );
		const { result } = renderHook( () => useApplySetupModules() );

		let running: Promise< unknown > = Promise.resolve();
		try {
			await act( async () => {
				running = result.current.apply( [ module( 'monitor', false ) ], { monitor: true } );
			} );
			expect( mockApiFetch ).not.toHaveBeenCalled();
		} finally {
			// Left held, the module-level queue would stall every later test.
			await act( async () => {
				finish();
				await running;
			} );
		}
		// The read before the switches, then the read-back.
		expect( mockApiFetch ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'stops waiting on a switch that never answers', async () => {
		jest.useFakeTimers();
		let finish: () => void = () => {};
		queueActivationRequest( () => new Promise< void >( resolve => ( finish = resolve ) ) );
		try {
			const reading = readModuleActive( 'monitor' );
			await jest.advanceTimersByTimeAsync( 10_000 );

			await expect( reading ).resolves.toBe( 'timeout' );
			expect( mockApiFetch ).not.toHaveBeenCalled();
		} finally {
			jest.useRealTimers();
			finish();
			// Let the read it queued run now, not in a later test.
			await queueActivationRequest( () => Promise.resolve() );
		}
	} );

	it( 'keeps switching after a read-back that fails fast', async () => {
		mockRequestModuleSwitch.mockResolvedValue( false );
		const { result } = renderHook( () => useApplySetupModules() );

		let results;
		await act( async () => {
			results = await result.current.apply(
				[ module( 'stats', false ), module( 'monitor', false ) ],
				{
					stats: true,
					monitor: true,
				}
			);
		} );

		expect( mockRequestModuleSwitch ).toHaveBeenCalledWith( expect.anything(), 'monitor', true );
		expect( results ).toEqual( [
			{ slug: 'stats', name: 'stats', wanted: true, ok: false, changed: true },
			{ slug: 'monitor', name: 'monitor', wanted: true, ok: false, changed: true },
		] );
	} );

	it.each( [
		[ 'the first switch', false, 1 ],
		[ 'the read before any switch', true, 0 ],
	] )(
		'reports the rest as failed, without asking, once %s hangs',
		async ( _name, holdFirst, requests ) => {
			jest.useFakeTimers();
			let finish: () => void = () => {};
			const hold = () =>
				queueActivationRequest( () => new Promise< void >( resolve => ( finish = resolve ) ) );
			if ( holdFirst ) {
				hold();
			}
			mockRequestModuleSwitch.mockImplementation( () => {
				hold();
				return Promise.resolve( false );
			} );
			const { result } = renderHook( () => useApplySetupModules() );
			try {
				let results;
				await act( async () => {
					const running = result.current.apply(
						[ module( 'stats', false ), module( 'monitor', false ), module( 'ai', true ) ],
						{ stats: true, monitor: true, ai: true }
					);
					await jest.advanceTimersByTimeAsync( 10_000 );
					results = await running;
				} );

				expect( mockRequestModuleSwitch ).toHaveBeenCalledTimes( requests );
				// Only the read before the switches, and only when the queue was free for it.
				expect( mockApiFetch ).toHaveBeenCalledTimes( holdFirst ? 0 : 1 );
				expect( results ).toEqual( [
					{ slug: 'stats', name: 'stats', wanted: true, ok: false, changed: true },
					{ slug: 'monitor', name: 'monitor', wanted: true, ok: false, changed: true },
					{ slug: 'ai', name: 'ai', wanted: true, ok: true, changed: false },
				] );
			} finally {
				jest.useRealTimers();
				finish();
				await queueActivationRequest( () => Promise.resolve() );
			}
		}
	);

	it.each( [
		[ 'switches a held-back module back off', [ 'stats' ], true ],
		[ 'leaves any other module as the site now has it', [], false ],
	] )(
		'%s when it went on elsewhere while the user left it alone',
		async ( _name, heldModules, reverted ) => {
			mockApiFetch.mockResolvedValueOnce( { stats: { activated: true } } );
			mockRequestModuleSwitch.mockResolvedValue( true );
			window.myJetpackInitialState.onboardingWizard = {
				exitUrl: '',
				featuresUrl: '',
				dashboardUrl: '',
				runScope: '',
				heldModules,
			};
			const { result } = renderHook( () => useApplySetupModules() );

			let results;
			try {
				await act( async () => {
					results = await result.current.apply( [ module( 'stats', false ) ], {} );
				} );
			} finally {
				delete window.myJetpackInitialState.onboardingWizard;
			}

			expect( mockRequestModuleSwitch ).toHaveBeenCalledTimes( reverted ? 1 : 0 );
			expect( results ).toEqual( [
				{ slug: 'stats', name: 'stats', wanted: ! reverted, ok: true, changed: reverted },
			] );
		}
	);

	it( 'switches on what is preselected, unless the user switched it off', async () => {
		mockRequestModuleSwitch.mockResolvedValue( true );
		const { result } = renderHook( () => useApplySetupModules() );

		let results;
		await act( async () => {
			results = await result.current.apply(
				[
					{ ...module( 'monitor', false ), preselected: true },
					{ ...module( 'stats', false ), preselected: true },
				],
				{ stats: false }
			);
		} );

		expect( mockRequestModuleSwitch.mock.calls ).toEqual( [
			[ expect.anything(), 'monitor', true ],
		] );
		expect( results ).toEqual( [
			{ slug: 'monitor', name: 'monitor', wanted: true, ok: true, changed: true },
			{ slug: 'stats', name: 'stats', wanted: false, ok: true, changed: false },
		] );
	} );

	it( 'switches against the site when the user moved the switch', async () => {
		mockApiFetch.mockResolvedValueOnce( { monitor: { activated: true } } );
		const { result } = renderHook( () => useApplySetupModules() );

		let results;
		await act( async () => {
			results = await result.current.apply( [ module( 'monitor', false ) ], { monitor: true } );
		} );

		expect( mockRequestModuleSwitch ).not.toHaveBeenCalled();
		expect( results ).toEqual( [
			{ slug: 'monitor', name: 'monitor', wanted: true, ok: true, changed: false },
		] );
	} );

	it( 'never asks to move a module the host forces', async () => {
		const { result } = renderHook( () => useApplySetupModules() );

		await act( async () => {
			await result.current.apply( [ module( 'monitor', false, true ) ], { monitor: true } );
		} );

		expect( mockRequestModuleSwitch ).not.toHaveBeenCalled();
	} );

	it( 'reports applying until the last switch answers', async () => {
		let answer: ( ok: boolean ) => void = () => {};
		mockRequestModuleSwitch.mockReturnValue( new Promise( resolve => ( answer = resolve ) ) );
		const { result } = renderHook( () => useApplySetupModules() );

		let running: Promise< unknown > = Promise.resolve();
		act( () => {
			running = result.current.apply( [ module( 'monitor', false ) ], { monitor: true } );
		} );
		expect( result.current.isApplying ).toBe( true );

		await act( async () => {
			answer( true );
			await running;
		} );
		expect( result.current.isApplying ).toBe( false );
	} );
} );

describe( 'The modules the wizard offers', () => {
	// Only a connected user reaches the step that lists them, so reading earlier is wasted.
	it( 'does not read the modules until it is enabled', () => {
		mockStore.modules = { stats: { name: 'Stats', description: '', activated: true } };

		const { result } = renderHook( () => useSetupModules( undefined, false ) );

		expect( result.current ).toEqual( { modules: [], isLoading: true } );
	} );

	// A reload straight onto the feature step must not say the list failed to load.
	it( 'is loading until the request has finished, not only while it runs', () => {
		mockStore.resolved = false;

		const { result } = renderHook( () => useSetupModules() );

		expect( result.current.isLoading ).toBe( true );
	} );

	it( 'locks host-forced modules and leaves out ones Jetpack does not have here', () => {
		mockStore.modules = {
			stats: { name: 'Stats', description: '', activated: true, override: 'active' },
			monitor: { name: 'Monitor', description: '', activated: false },
		};

		const { result } = renderHook( () => useSetupModules() );

		expect( result.current.modules.map( ( { slug, locked } ) => ( { slug, locked } ) ) ).toEqual( [
			{ slug: 'stats', locked: true },
			{ slug: 'monitor', locked: false },
		] );
	} );

	// Jetpack's SEO does nothing beside Yoast and the like, so its switch would claim a change that never happens.
	it( 'leaves SEO out while another SEO plugin runs instead', () => {
		mockStore.modules = {
			stats: { name: 'Stats', description: '', activated: true },
			'seo-tools': { name: 'SEO Tools', description: '', activated: true },
		};
		const slugs = () =>
			renderHook( () => useSetupModules() ).result.current.modules.map( m => m.slug );

		expect( slugs() ).toEqual( [ 'stats', 'seo-tools' ] );

		try {
			window.myJetpackInitialState.onboardingWizard = {
				exitUrl: '',
				featuresUrl: '',
				dashboardUrl: '',
				runScope: '',
				seoPlugin: 'Yoast SEO',
			};
			expect( slugs() ).toEqual( [ 'stats' ] );
		} finally {
			delete window.myJetpackInitialState.onboardingWizard;
		}
	} );

	// A switch for something the host hid has no control anywhere else in My Jetpack.
	it.each( [ 'publicize', 'social' ] )( 'leaves out Social when the host hides %s', hiddenSlug => {
		mockStore.modules = {
			stats: { name: 'Stats', description: '', activated: true },
			publicize: { name: 'Jetpack Social', description: '', activated: false },
		};

		try {
			window.myJetpackInitialState.hiddenFeatures = [ hiddenSlug ];
			expect(
				renderHook( () => useSetupModules() ).result.current.modules.map( m => m.slug )
			).toEqual( [ 'stats' ] );
		} finally {
			delete window.myJetpackInitialState.hiddenFeatures;
		}
	} );

	// Switching AI off here while Features hides its switch would leave no way to turn it back on.
	it( 'offers AI only where Features shows its switch', () => {
		mockStore.modules = {
			stats: { name: 'Stats', description: '', activated: true },
			ai: { name: 'AI', description: '', activated: true },
		};
		const slugs = () =>
			renderHook( () => useSetupModules() ).result.current.modules.map( m => m.slug );
		const flags = window.myJetpackInitialState.myJetpackFlags;

		expect( slugs() ).toEqual( [ 'stats' ] );

		try {
			window.myJetpackInitialState.myJetpackFlags = { ...flags, showAiModuleToggle: true };
			expect( slugs() ).toEqual( [ 'stats', 'ai' ] );
		} finally {
			window.myJetpackInitialState.myJetpackFlags = flags;
		}
	} );
} );

describe( 'What starts switched on', () => {
	const siteModules = ( ...slugs: string[] ) =>
		Object.fromEntries(
			slugs.map( slug => [ slug, { name: slug, description: '', activated: false } ] )
		);
	const holdBack = ( heldModules: string[] ) => {
		window.myJetpackInitialState.onboardingWizard = {
			exitUrl: '',
			featuresUrl: '',
			dashboardUrl: '',
			runScope: '',
			heldModules,
		};
	};
	const preselected = ( modules: SetupModule[] ) =>
		modules.filter( m => m.preselected ).map( m => m.slug );

	beforeEach( () => {
		mockStore.modules = siteModules(
			'stats',
			'seo-tools',
			'contact-form',
			'publicize',
			'subscriptions',
			'monitor'
		);
		// What a real wizard connection holds back.
		holdBack( [ 'ai', 'blaze', 'contact-form', 'stats', 'subscriptions' ] );
	} );

	afterEach( () => {
		delete window.myJetpackInitialState.onboardingWizard;
	} );

	it( 'is the top two of the current answer, on a site the wizard just connected', () => {
		const { result, rerender } = renderHook(
			( { siteType }: { siteType?: string } ) => useSetupModules( siteType ),
			{ initialProps: {} }
		);
		const picks = ( siteType?: string ) => {
			rerender( { siteType } );
			return preselected( result.current.modules );
		};

		expect( picks( 'blog' ) ).toEqual( [ 'stats', 'subscriptions' ] );
		expect( picks( 'store' ) ).toEqual( [ 'monitor', 'stats' ] );
		expect( picks( 'portfolio' ) ).toEqual( [ 'contact-form', 'stats' ] );
		expect( picks( 'business' ) ).toEqual( [ 'contact-form', 'monitor' ] );
		expect( picks( 'other' ) ).toEqual( [] );
		expect( picks() ).toEqual( [] );
	} );

	it.each( [
		[ 'was already connected', [] ],
		[ 'only had its account connected by the wizard', [ 'ai', 'subscriptions' ] ],
	] )( 'is nothing extra on a site that %s', ( _name, heldModules ) => {
		holdBack( heldModules );

		for ( const siteType of [ 'blog', 'store', 'portfolio', 'business' ] ) {
			const { result } = renderHook( () => useSetupModules( siteType ) );

			expect( preselected( result.current.modules ) ).toEqual( [] );
		}
	} );

	it( 'leaves out a module something else already switched', () => {
		holdBack( [ 'ai', 'blaze', 'contact-form', 'subscriptions' ] );

		const { result } = renderHook( () => useSetupModules( 'portfolio' ) );

		expect( preselected( result.current.modules ) ).toEqual( [ 'contact-form' ] );
	} );

	it( 'skips a top module that is missing or locked, without promoting the next', () => {
		mockStore.modules = siteModules( 'stats', 'seo-tools' );
		const { result, rerender } = renderHook( () => useSetupModules( 'store' ) );
		expect( preselected( result.current.modules ) ).toEqual( [ 'stats' ] );

		mockStore.modules = {
			...siteModules( 'monitor', 'seo-tools' ),
			stats: { name: 'stats', description: '', activated: false, override: 'inactive' },
		};
		rerender();
		expect( preselected( result.current.modules ) ).toEqual( [ 'monitor' ] );
	} );
} );
