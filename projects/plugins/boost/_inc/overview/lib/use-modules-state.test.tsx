import { focusManager, QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import { createElement, type PropsWithChildren } from 'react';
import {
	parseDataSyncEnvelope,
	parseModulesState,
	useModulesState,
	useScoreRefreshState,
} from './use-modules-state';

jest.mock( '@wordpress/api-fetch', () => ( { __esModule: true, default: jest.fn() } ) );
const fetchMock = jest.mocked( apiFetch );

function wrapper( { children }: PropsWithChildren ) {
	return createElement( QueryClientProvider, { client: queryClient }, children );
}
let queryClient: QueryClient;

beforeEach( () => {
	fetchMock.mockReset();
	queryClient = new QueryClient( {
		defaultOptions: { queries: { retry: false, gcTime: Infinity } },
	} );
	Object.defineProperty( globalThis, 'Jetpack_Boost', {
		configurable: true,
		value: { site: { online: true } },
	} );
	window.jetpack_boost_ds = {
		rest_api: { nonce: 'rest-nonce', value: 'https://example.org/wp-json/jetpack-boost-ds/' },
		modules_state: { nonce: 'modules-nonce', value: {} },
	};
} );

afterEach( () => queryClient.clear() );

it.each( [ null, {}, { status: 'success' }, { status: 'error', JSON: {} } ] )(
	'rejects a malformed Data Sync envelope: %j',
	response => expect( () => parseDataSyncEnvelope( response ) ).toThrow()
);

it( 'preserves active and available separately for free and paid modules', () => {
	const states = {
		performance_history: { active: true, available: false },
		image_cdn: { active: false, available: true },
	};
	expect( parseModulesState( states ) ).toEqual( states );
	expect( () => parseModulesState( { image_cdn: { active: true } } ) ).toThrow();
} );

it( 'authenticates and revalidates bootstrapped module availability on mount', async () => {
	window.jetpack_boost_ds!.modules_state!.value = {
		performance_history: { active: true, available: false },
	};
	const paid = { performance_history: { active: true, available: true } };
	fetchMock.mockResolvedValue( { status: 'success', JSON: paid } );
	const { result } = renderHook( useModulesState, { wrapper } );
	await waitFor( () => expect( result.current.data ).toEqual( paid ) );
	expect( queryClient.getQueryData( [ 'modules_state' ] ) ).toEqual( paid );
	expect( fetchMock ).toHaveBeenCalledWith( {
		url: 'https://example.org/wp-json/jetpack-boost-ds/modules-state',
		method: 'GET',
		credentials: 'same-origin',
		headers: { 'X-WP-Nonce': 'rest-nonce', 'X-Jetpack-WP-JS-Sync-Nonce': 'modules-nonce' },
	} );
} );

it( 'surfaces malformed module responses as query errors', async () => {
	fetchMock.mockResolvedValue( { status: 'success', JSON: { lcp: { active: 'yes' } } } );
	const { result } = renderHook( useModulesState, { wrapper } );
	await waitFor( () => expect( result.current.isError ).toBe( true ) );
} );

it( 'does not request modules on an offline site', () => {
	Object.defineProperty( globalThis, 'Jetpack_Boost', { value: { site: { online: false } } } );
	renderHook( useModulesState, { wrapper } );
	expect( fetchMock ).not.toHaveBeenCalled();
} );

it( 'waits for modules and ignores image guide and object ordering in refresh configuration', () => {
	const { result, rerender } = renderHook( useScoreRefreshState, { wrapper } );
	expect( result.current ).toEqual( { config: undefined, isPending: true } );
	rerender( {
		image_cdn: { active: true, available: true },
		image_guide: { active: false, available: true },
		page_cache: { active: false, available: true },
	} );
	const config = result.current.config;
	expect( result.current.isPending ).toBe( false );
	rerender( {
		page_cache: { active: false, available: true },
		image_guide: { active: true, available: true },
		image_cdn: { active: true, available: true },
	} );
	expect( result.current.config ).toBe( config );
	expect( fetchMock ).not.toHaveBeenCalled();
} );

it( 'waits for manual Critical CSS generation while Cloud CSS is available but off', async () => {
	window.jetpack_boost_ds!.critical_css_state = { nonce: 'css-nonce', value: undefined };
	fetchMock.mockResolvedValue( { status: 'success', JSON: { status: 'pending', updated: 1 } } );
	const { result } = renderHook( useScoreRefreshState, {
		wrapper,
		initialProps: {
			cloud_css: { active: false, available: true },
			critical_css: { active: true, available: true },
			lcp: { active: false, available: true },
		},
	} );
	expect( result.current.isPending ).toBe( true );
	await waitFor( () => expect( fetchMock ).toHaveBeenCalledTimes( 1 ) );
	await waitFor( () => expect( result.current.config ).toBeDefined() );
	await act( async () => {
		queryClient.setQueryData( [ 'critical_css_state' ], { status: 'generated', updated: 2 } );
	} );
	await waitFor( () => expect( result.current.isPending ).toBe( false ) );
	expect( JSON.parse( result.current.config! )[ 1 ] ).toBe( 2 );
} );

it( 'stays pending and does not request generation state on an offline site', () => {
	Object.defineProperty( globalThis, 'Jetpack_Boost', { value: { site: { online: false } } } );
	window.jetpack_boost_ds!.critical_css_state = { nonce: 'css-nonce', value: undefined };
	const { result } = renderHook( useScoreRefreshState, {
		wrapper,
		initialProps: {
			cloud_css: { active: false, available: false },
			critical_css: { active: true, available: true },
			lcp: { active: true, available: true },
		},
	} );
	expect( result.current ).toEqual( { config: undefined, isPending: true } );
	expect( fetchMock ).not.toHaveBeenCalled();
} );

it.each( [
	[ 'critical_css_state', 'critical_css', 'generated' ],
	[ 'lcp_state', 'lcp', 'analyzed' ],
] as const )( 'reads %s cache updates without polling', async ( key, module, settled ) => {
	jest.useFakeTimers();
	try {
		window.jetpack_boost_ds![ key ] = {
			nonce: 'generation-nonce',
			value: { status: 'pending', updated: 1 },
		};
		fetchMock.mockResolvedValue( { status: 'success', JSON: { status: 'pending', updated: 1 } } );
		const { result, unmount } = renderHook(
			() => useScoreRefreshState( { [ module ]: { active: true, available: true } } ),
			{ wrapper }
		);
		const pendingConfig = result.current.config;
		await act( async () => jest.advanceTimersByTimeAsync( 6500 ) );
		expect( result.current.isPending ).toBe( true );
		expect( fetchMock ).not.toHaveBeenCalled();
		await act( async () => {
			queryClient.setQueryData( [ key ], { status: settled, updated: 2 } );
			focusManager.setFocused( false );
			focusManager.setFocused( true );
			await jest.advanceTimersByTimeAsync( 31000 );
		} );
		expect( result.current.isPending ).toBe( false );
		expect( result.current.config ).not.toBe( pendingConfig );
		unmount();
		renderHook( () => useScoreRefreshState( { [ module ]: { active: true, available: true } } ), {
			wrapper,
		} );
		expect( fetchMock ).not.toHaveBeenCalled();
	} finally {
		focusManager.setFocused( undefined );
		jest.useRealTimers();
	}
} );

it.each( [
	[ 'critical_css_state', 'critical_css', 'not_generated' ],
	[ 'lcp_state', 'lcp', 'not_analyzed' ],
] as const )(
	'settles malformed %s payloads so module changes can refresh scores',
	async ( key, module, status ) => {
		window.jetpack_boost_ds![ key ] = { nonce: 'generation-nonce', value: null };
		fetchMock.mockResolvedValue( { status: 'success', JSON: { status: 'invalid' } } );
		const { result, rerender } = renderHook( modules => useScoreRefreshState( modules ), {
			wrapper,
			initialProps: { [ module ]: { active: true, available: true } },
		} );
		await waitFor( () =>
			expect( queryClient.getQueryState( [ key ] )?.fetchStatus ).toBe( 'idle' )
		);
		expect( queryClient.getQueryData( [ key ] ) ).toMatchObject( { status } );
		expect( result.current.isPending ).toBe( false );
		expect( result.current.config ).toBe( JSON.stringify( [ [ [ module, true ] ], 0, 0 ] ) );
		const config = result.current.config;
		rerender( { [ module ]: { active: false, available: true } } );
		expect( result.current.isPending ).toBe( false );
		expect( result.current.config ).not.toBe( config );
	}
);

it( 'treats completed generation errors as settled so their updated stamps can refresh scores', () => {
	window.jetpack_boost_ds!.critical_css_state = {
		nonce: 'css-nonce',
		value: { status: 'error', updated: 3 },
	};
	fetchMock.mockResolvedValue( { status: 'success', JSON: { status: 'error', updated: 3 } } );
	const { result } = renderHook(
		() => useScoreRefreshState( { critical_css: { active: true, available: true } } ),
		{ wrapper }
	);
	expect( result.current.isPending ).toBe( false );
	expect( result.current.config ).toBe( JSON.stringify( [ [ [ 'critical_css', true ] ], 3, 0 ] ) );
} );

it( 'preserves the server message from Data Sync errors', async () => {
	fetchMock.mockResolvedValue( {
		status: 'error',
		message: 'History is temporarily unavailable.',
	} );
	const { result } = renderHook( useModulesState, { wrapper } );
	await waitFor( () => expect( result.current.isError ).toBe( true ) );
	expect( result.current.error?.message ).toBe( 'History is temporarily unavailable.' );
} );

it.each( [
	[ 'critical_css_state', 'critical_css', 'generated' ],
	[ 'lcp_state', 'lcp', 'analyzed' ],
] as const )( 'fetches %s once when bootstrap data is absent', async ( key, module, status ) => {
	window.jetpack_boost_ds![ key ] = { nonce: 'generation-nonce', value: undefined };
	fetchMock.mockResolvedValue( { status: 'success', JSON: { status, updated: 1 } } );
	const { result } = renderHook(
		() => useScoreRefreshState( { [ module ]: { active: true, available: true } } ),
		{ wrapper }
	);
	await waitFor( () => expect( result.current.isPending ).toBe( false ) );
	expect( fetchMock ).toHaveBeenCalledTimes( 1 );
	expect( queryClient.getQueryData( [ key ] ) ).toEqual( { status, updated: 1 } );
} );
