import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import { QUERY_MAIN_FEATURES_KEY } from '../../../../data/constants';
import { queueActivationRequest } from '../../../../data/queue-activation-request';
import {
	clearRequestedSwitch,
	pluginSwitchKey,
	setRequestedSwitch,
} from '../../../../data/requested-switch-state';
import { reloadPage } from '../../../../utils/reload-page';
import { useFeatureStates } from '../feature-state';
import { useBulkFeatureSwitch } from '../use-bulk-feature-switch';
import { useFeaturePlugin, useInstallError, useMainFeatures } from '../use-main-features';
import type { ReactNode } from 'react';

jest.mock( '@wordpress/api-fetch' );
jest.mock( '../../../../utils/reload-page', () => ( { reloadPage: jest.fn() } ) );

const mockCreateErrorNotice = jest.fn();
const mockFetchModules = jest.fn().mockResolvedValue( true );

jest.mock( '@automattic/jetpack-shared-stores', () => ( { store: 'modules-store' } ) );
jest.mock( '@wordpress/notices', () => ( { store: 'core/notices' } ) );

jest.mock( '@automattic/jetpack-connection/use-connection-error-notice', () => () => ( {
	hasConnectionError: false,
} ) );

jest.mock( '@wordpress/data', () => ( {
	useDispatch: () => ( {
		fetchModules: mockFetchModules,
		createSuccessNotice: jest.fn(),
		createErrorNotice: mockCreateErrorNotice,
	} ),
	useSelect: () => undefined,
	createReduxStore: jest.fn(),
	register: jest.fn(),
	select: jest.fn(),
	dispatch: jest.fn(),
} ) );

jest.mock( '../use-all-jetpack-modules', () => ( {
	useAllJetpackModules: () => ( { modules: {}, isLoading: false } ),
} ) );

jest.mock( '../../../../data/products/use-all-products', () => ( {
	useAllProducts: () => ( { data: {} } ),
} ) );

const mockApiFetch = apiFetch as unknown as jest.Mock;

const buildFeature = ( slug: string, plugin: string ) =>
	( {
		slug,
		name: slug,
		plugin,
		plugin_status: 'active',
		in_jetpack: false,
		product: '',
		module: '',
	} ) as MainFeature;

const akismet = buildFeature( 'anti-spam', 'akismet' );
const boost = buildFeature( 'boost', 'jetpack-boost' );

const pageState = { jetpack: 'active', features: [ akismet, boost ] } as MainFeaturesState;

// What the site reports once Akismet alone has been switched off. Boost reads as active
// here, which is the whole difficulty: this response knows nothing of Boost's own click.
const akismetOff = {
	jetpack: 'active',
	features: [ { ...akismet, plugin_status: 'inactive' }, boost ],
} as MainFeaturesState;

const wrapper = ( client: QueryClient ) =>
	function Wrapper( { children }: { children: ReactNode } ) {
		return <QueryClientProvider client={ client }>{ children }</QueryClientProvider>;
	};

const renderTab = () => {
	const client = new QueryClient( { defaultOptions: { mutations: { retry: false } } } );

	return renderHook(
		() => {
			const { states } = useFeatureStates( useMainFeatures() );

			return {
				status: ( slug: string ) => states.find( item => item.feature.slug === slug )?.status,
				akismet: useFeaturePlugin( 'akismet', 'Akismet' ),
				boost: useFeaturePlugin( 'jetpack-boost', 'Boost' ),
			};
		},
		{ wrapper: wrapper( client ) }
	);
};

beforeEach( () => {
	mockApiFetch.mockReset();
	mockCreateErrorNotice.mockClear();
	mockFetchModules.mockClear();
	window.myJetpackInitialState = { mainFeatures: pageState } as Window[ 'myJetpackInitialState' ];
} );

describe( 'installing a plugin', () => {
	const crm = {
		...buildFeature( 'crm', 'zero-bs-crm' ),
		plugin_status: 'not-installed',
	} as MainFeature;
	const missing = { jetpack: 'active', features: [ crm ] } as MainFeaturesState;
	const installed = {
		jetpack: 'active',
		features: [ { ...crm, plugin_status: 'active' } ],
	} as MainFeaturesState;

	const renderInstall = () => {
		const client = new QueryClient( { defaultOptions: { mutations: { retry: false } } } );

		return renderHook(
			() => {
				const { states } = useFeatureStates( useMainFeatures() );

				return {
					crm: states.find( item => item.feature.slug === 'crm' ),
					plugin: useFeaturePlugin( 'zero-bs-crm', 'Jetpack CRM' ),
					error: useInstallError( 'zero-bs-crm' ),
				};
			},
			{ wrapper: wrapper( client ) }
		);
	};

	beforeEach( () => {
		window.myJetpackInitialState = { mainFeatures: missing } as Window[ 'myJetpackInitialState' ];
	} );

	it( 'keeps offering Install, busy, until the plugin is really there', async () => {
		let settle: ( state: MainFeaturesState ) => void = () => undefined;
		mockApiFetch.mockImplementation( ( { method }: { method?: string } ) =>
			method === 'POST'
				? new Promise( resolve => ( settle = resolve ) )
				: Promise.resolve( missing )
		);

		const { result } = renderInstall();

		act( () => void result.current.plugin.run( 'install' ) );

		await waitFor( () => expect( result.current.plugin.isBusy ).toBe( true ) );
		expect( result.current.crm?.control.kind ).toBe( 'install-plugin' );
		expect( result.current.crm?.status ).toBe( 'inactive' );

		act( () => settle( installed ) );

		await waitFor( () => expect( result.current.crm?.control.kind ).toBe( 'plugin' ) );
		expect( result.current.crm?.status ).toBe( 'active' );
		expect( result.current.plugin.isBusy ).toBe( false );
	} );

	it( 'keeps a failed install on the feature instead of a notice, until it is tried again, and says which attempt worked', async () => {
		let attempts = 0;
		mockApiFetch.mockImplementation( ( { method }: { method?: string } ) => {
			if ( method !== 'POST' ) {
				return Promise.resolve( attempts > 1 ? installed : missing );
			}

			attempts += 1;
			return attempts === 1
				? Promise.reject( { code: 'no_package', message: 'Could not download.' } )
				: Promise.resolve( installed );
		} );

		const { result } = renderInstall();
		let outcome: Promise< boolean > = Promise.resolve( false );

		act( () => {
			outcome = result.current.plugin.run( 'install' );
		} );

		await waitFor( () => expect( result.current.error ).toBe( 'Could not download.' ) );
		expect( mockCreateErrorNotice ).not.toHaveBeenCalled();
		await expect( outcome ).resolves.toBe( false );

		act( () => {
			outcome = result.current.plugin.run( 'install' );
		} );

		await waitFor( () => expect( result.current.crm?.control.kind ).toBe( 'plugin' ) );
		expect( result.current.error ).toBeNull();
		await expect( outcome ).resolves.toBe( true );
	} );

	it( 'marks the install blocked, and why, when the user cannot make it', () => {
		window.myJetpackInitialState = {
			mainFeatures: { ...missing, plugin_installs: 'disabled' },
		} as Window[ 'myJetpackInitialState' ];
		mockApiFetch.mockImplementation( () => new Promise( () => undefined ) );

		const { result } = renderInstall();

		expect( result.current.crm?.control ).toEqual( {
			kind: 'install-plugin',
			plugin: 'zero-bs-crm',
			blocked: 'disabled',
		} );
	} );
} );

describe( 'useMainFeatures', () => {
	it( 'calls a seedless first read placeholder data, not a catalog that came back empty', async () => {
		window.myJetpackInitialState = {} as Window[ 'myJetpackInitialState' ];

		let land: ( state: MainFeaturesState ) => void = () => undefined;
		mockApiFetch.mockImplementation(
			() =>
				new Promise( resolve => {
					land = resolve;
				} )
		);

		const { result } = renderHook( () => useMainFeatures(), {
			wrapper: wrapper( new QueryClient() ),
		} );

		expect( result.current.features ).toEqual( [] );
		expect( result.current.isPlaceholderData ).toBe( true );

		act( () => land( pageState ) );

		await waitFor( () => expect( result.current.isPlaceholderData ).toBe( false ) );
		expect( result.current.features ).toHaveLength( 2 );
	} );

	it( 'hands back the same object until the state itself changes', () => {
		mockApiFetch.mockImplementation( () => new Promise( () => undefined ) );

		const { result, rerender } = renderHook( () => useMainFeatures(), {
			wrapper: wrapper( new QueryClient() ),
		} );
		const first = result.current;

		rerender();

		expect( result.current ).toBe( first );
	} );
} );

describe( 'useFeaturePlugin', () => {
	it.each( [
		[ 'on', 'activate', 'inactive', 'active' ],
		[ 'off', 'deactivate', 'active', 'inactive' ],
	] as const )(
		'records a plugin it switches %s in the page state, for readers outside the Features tab',
		async ( _, action, before, after ) => {
			const videopress = {
				...buildFeature( 'videopress', 'jetpack-videopress' ),
				product: 'videopress',
				plugin_status: before,
			} as MainFeature;
			window.myJetpackInitialState = {
				mainFeatures: { jetpack: 'inactive', features: [ videopress ] },
				products: { items: { videopress: { is_plugin_active: before === 'active' } } },
			} as unknown as Window[ 'myJetpackInitialState' ];
			mockApiFetch.mockImplementation( ( { method }: { method?: string } ) =>
				method === 'POST'
					? Promise.resolve( {
							jetpack: 'inactive',
							features: [ { ...videopress, plugin_status: after } ],
						} )
					: new Promise( () => undefined )
			);
			const client = new QueryClient( { defaultOptions: { mutations: { retry: false } } } );
			const { result } = renderHook( () => useFeaturePlugin( 'jetpack-videopress', 'VideoPress' ), {
				wrapper: wrapper( client ),
			} );

			act( () => void result.current.run( action ) );

			await waitFor( () =>
				expect( window.myJetpackInitialState.products.items.videopress.is_plugin_active ).toBe(
					after === 'active'
				)
			);
		}
	);

	it.each( [
		[ 'reloads the page', 'jetpack', false, 1 ],
		[ 'leaves the page to a caller that navigates away', 'jetpack', true, 0 ],
		[ 'leaves the page to connect a standalone plugin', 'jetpack-videopress', true, 0 ],
	] )( '%s without refreshing modules', async ( _, plugin, leavesPage, reloads ) => {
		( reloadPage as jest.Mock ).mockClear();
		mockApiFetch.mockImplementation( ( { method }: { method?: string } ) =>
			method === 'POST' ? Promise.resolve( pageState ) : new Promise( () => undefined )
		);
		const client = new QueryClient( { defaultOptions: { mutations: { retry: false } } } );
		const { result } = renderHook( () => useFeaturePlugin( plugin, plugin ), {
			wrapper: wrapper( client ),
		} );

		let done: boolean | undefined;
		await act( async () => {
			done = await result.current.run( 'activate', { leavesPage } );
		} );

		expect( done ).toBe( true );
		expect( reloadPage ).toHaveBeenCalledTimes( reloads );
		expect( mockFetchModules ).not.toHaveBeenCalled();
	} );

	it.each( [
		[ 'succeeds', () => Promise.resolve( pageState ) ],
		[ 'fails', () => Promise.reject( new Error( 'Nope.' ) ) ],
	] )( 'marks product ownership stale when a switch %s', async ( _, post ) => {
		mockApiFetch.mockImplementation( ( { method }: { method?: string } ) =>
			method === 'POST' ? post() : Promise.resolve( pageState )
		);
		const client = new QueryClient( { defaultOptions: { mutations: { retry: false } } } );
		const invalidate = jest.spyOn( client, 'invalidateQueries' );
		const { result } = renderHook( () => useFeaturePlugin( 'akismet', 'Akismet' ), {
			wrapper: wrapper( client ),
		} );

		await act( async () => void ( await result.current.run( 'activate' ) ) );

		await waitFor( () =>
			expect( invalidate ).toHaveBeenCalledWith( { queryKey: [ 'product ownership' ] } )
		);
	} );

	it( 'looks busy while another caller, such as a bulk switch, has asked for the plugin', () => {
		mockApiFetch.mockImplementation( () => new Promise( () => undefined ) );

		const { result } = renderTab();

		expect( result.current.akismet.isBusy ).toBe( false );

		let token = 0;
		act( () => {
			token = setRequestedSwitch( pluginSwitchKey( 'akismet' ), false );
		} );

		expect( result.current.akismet.isBusy ).toBe( true );
		expect( result.current.boost.isBusy ).toBe( false );

		act( () => clearRequestedSwitch( pluginSwitchKey( 'akismet' ), token ) );

		expect( result.current.akismet.isBusy ).toBe( false );
	} );

	it( 'shows the asked-for state before the first read of the site has landed', async () => {
		mockApiFetch.mockImplementation( ( { method }: { method?: string } ) =>
			method === 'POST'
				? new Promise( resolve => setTimeout( () => resolve( akismetOff ), 400 ) )
				: new Promise( () => undefined )
		);

		const { result } = renderTab();

		expect( result.current.status( 'anti-spam' ) ).toBe( 'active' );

		act( () => void result.current.akismet.run( 'deactivate' ) );

		// Well before the request settles at 400ms, so this is the asked-for value.
		await waitFor( () => expect( result.current.status( 'anti-spam' ) ).toBe( 'inactive' ), {
			timeout: 250,
		} );
	} );

	it( 'puts the previous state back when the request fails', async () => {
		let reads = 0;
		mockApiFetch.mockImplementation( ( { method }: { method?: string } ) => {
			if ( method === 'POST' ) {
				// Not immediate, so the asked-for state is observable before it is undone.
				return new Promise( ( _resolve, reject ) =>
					setTimeout( () => reject( new Error( 'nope' ) ), 60 )
				);
			}

			reads += 1;
			return reads === 1 ? Promise.resolve( pageState ) : new Promise( () => undefined );
		} );

		const { result } = renderTab();

		await waitFor( () => expect( result.current.status( 'anti-spam' ) ).toBe( 'active' ) );

		act( () => void result.current.akismet.run( 'deactivate' ) );

		await waitFor( () => expect( result.current.status( 'anti-spam' ) ).toBe( 'inactive' ) );
		await waitFor( () => expect( result.current.status( 'anti-spam' ) ).toBe( 'active' ) );
	} );

	it( 'shows a failed switch’s notice before the refresh, and stays busy until the refresh lands', async () => {
		let settleRead: () => void = () => undefined;
		let settleModules: () => void = () => undefined;
		mockApiFetch.mockImplementation( ( { method }: { method?: string } ) =>
			method === 'POST'
				? Promise.reject( new Error( 'nope' ) )
				: new Promise( resolve => ( settleRead = () => resolve( pageState ) ) )
		);
		mockFetchModules.mockImplementationOnce(
			() => new Promise( resolve => ( settleModules = () => resolve( true ) ) )
		);

		const { result } = renderTab();

		act( () => void result.current.akismet.run( 'deactivate' ) );

		await waitFor( () =>
			expect( mockCreateErrorNotice ).toHaveBeenCalledWith( 'nope', { type: 'snackbar' } )
		);
		expect( mockFetchModules ).not.toHaveBeenCalled();
		expect( result.current.akismet.isBusy ).toBe( true );

		await act( async () => settleRead() );
		await waitFor( () => expect( mockFetchModules ).toHaveBeenCalledTimes( 1 ) );
		expect( result.current.akismet.isBusy ).toBe( true );

		await act( async () => settleModules() );
		await waitFor( () => expect( result.current.akismet.isBusy ).toBe( false ) );
	} );

	it( 'shows a failed bulk run’s notice before the refresh, and keeps running until the refresh lands', async () => {
		let settleRead: () => void = () => undefined;
		let settleModules: () => void = () => undefined;
		mockApiFetch.mockImplementation( ( { method }: { method?: string } ) =>
			method === 'POST'
				? Promise.reject( new Error( 'Server error.' ) )
				: new Promise( resolve => ( settleRead = () => resolve( pageState ) ) )
		);
		mockFetchModules.mockImplementationOnce(
			() => new Promise( resolve => ( settleModules = () => resolve( true ) ) )
		);
		const client = new QueryClient( { defaultOptions: { mutations: { retry: false } } } );
		const { result } = renderHook(
			() => ( {
				states: useFeatureStates( useMainFeatures() ).states,
				bulk: useBulkFeatureSwitch(),
			} ),
			{ wrapper: wrapper( client ) }
		);

		act( () => void result.current.bulk.run( result.current.states, false ) );

		await waitFor( () =>
			expect( mockCreateErrorNotice ).toHaveBeenCalledWith( 'Server error.', { type: 'snackbar' } )
		);
		expect( mockFetchModules ).not.toHaveBeenCalled();
		expect( result.current.bulk.isRunning ).toBe( true );

		await act( async () => settleRead() );
		await waitFor( () => expect( mockFetchModules ).toHaveBeenCalledTimes( 1 ) );
		expect( result.current.bulk.isRunning ).toBe( true );

		await act( async () => settleModules() );
		await waitFor( () => expect( result.current.bulk.isRunning ).toBe( false ) );
	} );

	it.each( [
		[ 'a plugin switch', 'plugin' ],
		[ 'a bulk switch', 'bulk' ],
	] )( 'drops a read started by a request queued ahead of %s', async ( _, kind ) => {
		let finishRead!: ( state: MainFeaturesState ) => void;
		mockApiFetch.mockImplementation( ( { method }: { method?: string } ) => {
			if ( method !== 'POST' ) {
				return new Promise( resolve => ( finishRead = resolve ) );
			}
			return Promise.resolve( kind === 'bulk' ? { state: akismetOff, failed: [] } : akismetOff );
		} );
		const client = new QueryClient();
		client.setQueryData( QUERY_MAIN_FEATURES_KEY, pageState );
		const { result } = renderHook(
			() => ( {
				states: useFeatureStates( useMainFeatures() ).states,
				plugin: useFeaturePlugin( 'akismet', 'Akismet' ),
				bulk: useBulkFeatureSwitch(),
			} ),
			{ wrapper: wrapper( client ) }
		);
		let release!: () => void;
		queueActivationRequest( () => new Promise< void >( resolve => ( release = resolve ) ) );
		queueActivationRequest( async () => {
			client.invalidateQueries( { queryKey: QUERY_MAIN_FEATURES_KEY } );
		} );

		await act( async () => {
			const switching: Promise< unknown > =
				kind === 'bulk'
					? result.current.bulk.run( result.current.states.slice( 0, 1 ), false )
					: result.current.plugin.run( 'deactivate' );
			// Let anything the click does at once happen before the queue moves on.
			await new Promise( resolve => setTimeout( resolve ) );
			release();
			await switching;
			finishRead( pageState );
		} );

		expect( client.getQueryData( QUERY_MAIN_FEATURES_KEY ) ).toEqual( akismetOff );
	} );

	it( 'leaves a feature that is still being switched alone when another answers', async () => {
		let settleAkismet: ( state: MainFeaturesState ) => void = () => undefined;

		mockApiFetch.mockImplementation(
			( { method, data }: { method?: string; data?: { plugin: string } } ) => {
				if ( method !== 'POST' ) {
					return Promise.resolve( pageState );
				}

				// Boost's request never answers, so only its asked-for value can hold its
				// state. Left in flight on purpose — the activation queue is shared, so
				// this test runs last.
				return data?.plugin === 'akismet'
					? new Promise( resolve => ( settleAkismet = resolve ) )
					: new Promise( () => undefined );
			}
		);

		const { result } = renderTab();

		await waitFor( () => expect( result.current.status( 'boost' ) ).toBe( 'active' ) );

		act( () => void result.current.akismet.run( 'deactivate' ) );
		act( () => void result.current.boost.run( 'deactivate' ) );

		await waitFor( () => expect( result.current.status( 'boost' ) ).toBe( 'inactive' ) );

		// Akismet's response reports both features on. Akismet takes that value, which
		// nothing else could have produced, so the response has definitely landed.
		act( () => settleAkismet( pageState ) );

		await waitFor( () => expect( result.current.status( 'anti-spam' ) ).toBe( 'active' ) );

		// Boost's own request has not answered, so the response does not speak for it.
		expect( result.current.status( 'boost' ) ).toBe( 'inactive' );
	} );
} );
