import { requestSpeedScores } from '@automattic/jetpack-boost-score-api';
import type { SpeedScoreProgress } from '@automattic/jetpack-boost-score-api';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import apiFetch from '@wordpress/api-fetch';
import { createElement, type PropsWithChildren } from 'react';
import { act, renderHook, waitFor } from '@testing-library/react';
import { useSpeedScores } from './use-speed-scores';
import { recordBoostEvent } from '../../../app/assets/src/js/lib/utils/analytics';

declare global {
	interface Window {
		Jetpack_Boost: typeof Jetpack_Boost;
	}
}

jest.mock( '@automattic/jetpack-boost-score-api', () => ( {
	...jest.requireActual( '@automattic/jetpack-boost-score-api' ),
	requestSpeedScores: jest.fn(),
} ) );
jest.mock( '../../../app/assets/src/js/lib/utils/analytics', () => ( {
	recordBoostEvent: jest.fn(),
} ) );

jest.mock( '@wordpress/api-fetch', () => ( { __esModule: true, default: jest.fn() } ) );
let queryClient: QueryClient;
function wrapper( { children }: PropsWithChildren ) {
	return createElement( QueryClientProvider, { client: queryClient }, children );
}

beforeEach( () => {
	queryClient = new QueryClient( {
		defaultOptions: { queries: { retry: false, gcTime: Infinity } },
	} );
	jest
		.mocked( apiFetch )
		.mockReset()
		.mockImplementation( async () => ( {
			status: 'success',
			JSON: window.jetpack_boost_ds?.cornerstone_pages_properties?.value,
		} ) );
	jest
		.mocked( requestSpeedScores )
		.mockReset()
		.mockResolvedValue( {
			current: { mobile: 81, desktop: 91 },
			noBoost: null,
			isStale: false,
		} );
	Object.assign( window, {
		Jetpack_Boost: { site: { url: 'https://example.org', online: true } },
		wpApiSettings: { root: 'https://example.org/wp-json/', nonce: 'wp-nonce' },
		jetpack_boost_ds: {
			rest_api: { value: 'https://example.org/wp-json/jetpack-boost-ds', nonce: 'wp-nonce' },
		},
	} );
} );

afterEach( () => queryClient.clear() );

test( 'preserves the exact cornerstone URL for cached and regenerated scores', async () => {
	window.jetpack_boost_ds!.cornerstone_pages_properties = {
		nonce: 'cornerstone-nonce',
		value: { predefined_pages: [ 'https://example.org/', 'https://example.org/second/' ] },
	};
	const { result } = renderHook( () => useSpeedScores(), { wrapper } );
	await waitFor( () => expect( result.current[ 0 ].status ).toBe( 'loaded' ) );
	expect( requestSpeedScores ).toHaveBeenCalledWith(
		false,
		wpApiSettings.root,
		'https://example.org/',
		wpApiSettings.nonce,
		expect.objectContaining( { signal: expect.any( AbortSignal ) } )
	);
	expect( result.current[ 0 ].measuredUrl ).toBe( 'https://example.org/' );
	await act( async () => result.current[ 1 ]( true ) );
	expect( requestSpeedScores ).toHaveBeenLastCalledWith(
		true,
		wpApiSettings.root,
		'https://example.org/',
		wpApiSettings.nonce,
		expect.objectContaining( { signal: expect.any( AbortSignal ) } )
	);
	expect( result.current[ 0 ].measuredUrl ).toBe( 'https://example.org/' );
} );

test.each( [ undefined, { predefined_pages: [] }, { predefined_pages: [ '' ] } ] )(
	'falls back to the site URL when no first predefined page exists: %p',
	async value => {
		window.jetpack_boost_ds!.cornerstone_pages_properties = { nonce: 'cornerstone-nonce', value };
		const { result } = renderHook( () => useSpeedScores(), { wrapper } );
		await waitFor( () => expect( result.current[ 0 ].status ).toBe( 'loaded' ) );
		expect( requestSpeedScores ).toHaveBeenCalledWith(
			false,
			wpApiSettings.root,
			'https://example.org',
			wpApiSettings.nonce,
			expect.objectContaining( { signal: expect.any( AbortSignal ) } )
		);
	}
);

test( 'keeps offline sites idle, including manual refresh', async () => {
	window.Jetpack_Boost.site.online = false;
	const { result } = renderHook( () => useSpeedScores(), { wrapper } );
	expect( result.current[ 0 ].status ).toBe( 'offline' );
	await act( async () => result.current[ 1 ]( true ) );
	expect( requestSpeedScores ).not.toHaveBeenCalled();
} );

test( 'retains scores on refresh failure and recovers on retry', async () => {
	const completed = jest.fn();
	const { result } = renderHook( () => useSpeedScores( undefined, true, completed ), { wrapper } );
	await waitFor( () => expect( result.current[ 0 ].status ).toBe( 'loaded' ) );
	jest.mocked( requestSpeedScores ).mockRejectedValueOnce( new Error( 'Service unavailable' ) );
	await act( async () => result.current[ 1 ]( true, { userStarted: true } ) );
	expect( result.current[ 0 ] ).toEqual(
		expect.objectContaining( {
			status: 'error',
			isRunning: false,
			hasScores: true,
			scores: { current: { mobile: 81, desktop: 91 }, noBoost: null, isStale: false },
		} )
	);
	await act( async () => result.current[ 1 ]() );
	expect( result.current[ 0 ].status ).toBe( 'loaded' );
	expect( result.current[ 0 ].error ).toBeUndefined();
	expect( completed ).not.toHaveBeenCalled();
} );

test.each( [ false, true ] )(
	'distinguishes cached reads from regeneration: %s',
	async regenerate => {
		const { result } = renderHook( () => useSpeedScores(), { wrapper } );
		await waitFor( () => expect( result.current[ 0 ].status ).toBe( 'loaded' ) );
		const previousScores = result.current[ 0 ].scores;
		const nextScores = { current: { mobile: 88, desktop: 95 }, noBoost: null, isStale: false };
		let resolveRequest!: ( scores: typeof nextScores ) => void;
		jest.mocked( requestSpeedScores ).mockImplementationOnce(
			() =>
				new Promise( resolve => {
					resolveRequest = resolve;
				} )
		);
		let request!: ReturnType< ( typeof result.current )[ 1 ] >;
		act( () => {
			request = result.current[ 1 ]( regenerate );
		} );
		expect( result.current[ 0 ] ).toMatchObject( {
			status: 'loading',
			isRunning: regenerate,
			hasScores: true,
			scores: previousScores,
		} );
		await act( async () => {
			resolveRequest( nextScores );
			await request;
		} );
		expect( result.current[ 0 ] ).toMatchObject( {
			status: 'loaded',
			isRunning: false,
			scores: nextScores,
		} );
	}
);

test.each( [ 'cancelled', 'superseded', 'empty' ] )(
	'does not report success for a %s score request',
	async scenario => {
		const completed = jest.fn();
		const { result, unmount } = renderHook( () => useSpeedScores( undefined, true, completed ), {
			wrapper,
		} );
		await waitFor( () => expect( result.current[ 0 ].status ).toBe( 'loaded' ) );
		let resolveRequest!: ( value: Awaited< ReturnType< typeof requestSpeedScores > > ) => void;
		jest.mocked( requestSpeedScores ).mockImplementationOnce(
			() =>
				new Promise( resolve => {
					resolveRequest = resolve;
				} )
		);
		let request!: ReturnType< ( typeof result.current )[ 1 ] >;
		await act( async () => {
			request = result.current[ 1 ]( true, { userStarted: true } );
		} );
		const signal = jest.mocked( requestSpeedScores ).mock.lastCall![ 4 ]!.signal;
		if ( scenario === 'cancelled' ) {
			unmount();
		} else if ( scenario === 'superseded' ) {
			await act( async () => {
				await result.current[ 1 ]( true );
			} );
		}
		await act( async () => {
			resolveRequest( scenario === 'empty' ? undefined : result.current[ 0 ].scores );
			await request;
		} );
		expect( signal?.aborted ).toBe( scenario !== 'empty' );
		expect( completed ).not.toHaveBeenCalled();
	}
);

test( 'clears a run on a subpage and restores it while the site is still measuring', async () => {
	const { result, rerender } = renderHook( enabled => useSpeedScores( undefined, enabled ), {
		wrapper,
		initialProps: true,
	} );
	await waitFor( () => expect( result.current[ 0 ].status ).toBe( 'loaded' ) );
	const nextScores = { current: { mobile: 88, desktop: 95 }, noBoost: null, isStale: false };
	let resolveRequest!: ( scores: typeof nextScores ) => void;
	jest
		.mocked( requestSpeedScores )
		.mockImplementationOnce( () => new Promise( () => {} ) )
		.mockImplementationOnce( ( _force, _root, _url, _nonce, options ) => {
			options?.onPending?.();
			return new Promise( resolve => {
				resolveRequest = resolve;
			} );
		} );
	act( () => {
		void result.current[ 1 ]( true );
	} );
	expect( result.current[ 0 ].isRunning ).toBe( true );
	rerender( false );
	expect( result.current[ 0 ].isRunning ).toBe( false );
	expect( jest.mocked( requestSpeedScores ).mock.calls[ 1 ][ 4 ]?.signal?.aborted ).toBe( true );
	rerender( true );
	expect( requestSpeedScores ).toHaveBeenLastCalledWith(
		false,
		wpApiSettings.root,
		'https://example.org',
		wpApiSettings.nonce,
		expect.objectContaining( { signal: expect.any( AbortSignal ) } )
	);
	expect( result.current[ 0 ] ).toMatchObject( { status: 'loading', isRunning: true } );
	await act( async () => resolveRequest( nextScores ) );
	expect( result.current[ 0 ] ).toMatchObject( {
		status: 'loaded',
		isRunning: false,
		scores: nextScores,
	} );
} );

test( 'regenerates after changed module configuration settles and waits two seconds', async () => {
	jest.useFakeTimers();
	try {
		const { rerender } = renderHook( state => useSpeedScores( state ), {
			wrapper,
			initialProps: { config: 'initial', isPending: false },
		} );
		await act( async () => {
			await Promise.resolve();
		} );
		rerender( { config: 'changed', isPending: true } );
		await act( async () => jest.advanceTimersByTimeAsync( 3000 ) );
		expect( requestSpeedScores ).toHaveBeenCalledTimes( 1 );
		rerender( { config: 'changed', isPending: false } );
		await act( async () => jest.advanceTimersByTimeAsync( 1999 ) );
		expect( requestSpeedScores ).toHaveBeenCalledTimes( 1 );
		await act( async () => jest.advanceTimersByTimeAsync( 1 ) );
		expect( requestSpeedScores ).toHaveBeenCalledTimes( 2 );
		expect( requestSpeedScores ).toHaveBeenLastCalledWith(
			true,
			wpApiSettings.root,
			'https://example.org',
			wpApiSettings.nonce,
			expect.objectContaining( { signal: expect.any( AbortSignal ) } )
		);
	} finally {
		jest.useRealTimers();
	}
} );

test( 'refreshes scores for live cornerstone changes on mount and refetch', async () => {
	window.jetpack_boost_ds!.cornerstone_pages_properties = {
		nonce: 'cornerstone-nonce',
		value: { predefined_pages: [ 'https://example.org/old/' ] },
	};
	jest.mocked( apiFetch ).mockResolvedValue( {
		status: 'success',
		JSON: { predefined_pages: [ 'https://example.org/current/' ] },
	} );
	renderHook( () => useSpeedScores(), { wrapper } );
	await waitFor( () =>
		expect( requestSpeedScores ).toHaveBeenLastCalledWith(
			false,
			wpApiSettings.root,
			'https://example.org/current/',
			wpApiSettings.nonce,
			expect.objectContaining( { signal: expect.any( AbortSignal ) } )
		)
	);
	jest.mocked( apiFetch ).mockResolvedValue( {
		status: 'success',
		JSON: { predefined_pages: [ 'https://example.org/updated/' ] },
	} );
	await act( async () => {
		await queryClient.refetchQueries( { queryKey: [ 'cornerstone_pages_properties' ] } );
	} );
	await waitFor( () =>
		expect( requestSpeedScores ).toHaveBeenLastCalledWith(
			false,
			wpApiSettings.root,
			'https://example.org/updated/',
			wpApiSettings.nonce,
			expect.objectContaining( { signal: expect.any( AbortSignal ) } )
		)
	);
} );

test( 'makes no score requests while disabled and resumes when the subpage closes', async () => {
	jest.useFakeTimers();
	jest.mocked( recordBoostEvent ).mockClear();
	try {
		const { result, rerender } = renderHook(
			( { enabled, config } ) => useSpeedScores( { config, isPending: false }, enabled ),
			{ wrapper, initialProps: { enabled: false, config: 'initial' } }
		);
		rerender( { enabled: false, config: 'changed' } );
		await act( async () => {
			await result.current[ 1 ]( true );
			await jest.advanceTimersByTimeAsync( 5000 );
		} );
		expect( requestSpeedScores ).not.toHaveBeenCalled();
		expect( apiFetch ).not.toHaveBeenCalled();
		expect( recordBoostEvent ).not.toHaveBeenCalled();
		rerender( { enabled: true, config: 'changed' } );
		await act( async () => jest.advanceTimersByTimeAsync( 1 ) );
		expect( requestSpeedScores ).toHaveBeenCalledTimes( 1 );
	} finally {
		jest.useRealTimers();
	}
} );

test( 'ignores a pending score failure after entering a subpage', async () => {
	jest.mocked( recordBoostEvent ).mockClear();
	let rejectRequest: ( error: Error ) => void = () => undefined;
	jest.mocked( requestSpeedScores ).mockImplementation(
		() =>
			new Promise( ( _, reject ) => {
				rejectRequest = reject;
			} )
	);
	const { rerender } = renderHook( enabled => useSpeedScores( undefined, enabled ), {
		wrapper,
		initialProps: true,
	} );
	rerender( false );
	await act( async () => rejectRequest( new Error( 'Service unavailable' ) ) );
	expect( recordBoostEvent ).not.toHaveBeenCalled();
} );

test( 'stops posting pending scores when Purchase Success opens', async () => {
	jest.useFakeTimers();
	jest.mocked( recordBoostEvent ).mockClear();
	const originalFetch = globalThis.fetch;
	const post = jest.fn().mockResolvedValue( {
		ok: true,
		text: async () => JSON.stringify( { status: 'pending' } ),
	} );
	globalThis.fetch = post;
	jest
		.mocked( requestSpeedScores )
		.mockImplementation(
			jest.requireActual( '@automattic/jetpack-boost-score-api' ).requestSpeedScores
		);
	try {
		const { rerender } = renderHook( enabled => useSpeedScores( undefined, enabled ), {
			wrapper,
			initialProps: false,
		} );
		rerender( true );
		await act( async () => jest.advanceTimersByTimeAsync( 5001 ) );
		expect( post ).toHaveBeenCalledTimes( 2 );
		expect( post ).toHaveBeenLastCalledWith(
			expect.stringContaining( '/speed-scores' ),
			expect.objectContaining( { method: 'post' } )
		);
		rerender( false );
		await act( async () => jest.advanceTimersByTimeAsync( 240000 ) );
		expect( post ).toHaveBeenCalledTimes( 2 );
		expect( recordBoostEvent ).not.toHaveBeenCalled();
	} finally {
		globalThis.fetch = originalFetch;
		jest.useRealTimers();
	}
} );

test( 'refreshes a configuration change after leaving a subpage', async () => {
	jest.useFakeTimers();
	try {
		const { rerender } = renderHook(
			( { enabled, config } ) => useSpeedScores( { config, isPending: false }, enabled ),
			{ wrapper, initialProps: { enabled: true, config: 'initial' } }
		);
		await act( async () => jest.advanceTimersByTimeAsync( 1 ) );
		jest.mocked( requestSpeedScores ).mockClear();
		rerender( { enabled: false, config: 'changed' } );
		await act( async () => jest.advanceTimersByTimeAsync( 2500 ) );
		expect( requestSpeedScores ).not.toHaveBeenCalled();
		rerender( { enabled: true, config: 'changed' } );
		await act( async () => jest.advanceTimersByTimeAsync( 2500 ) );
		expect( requestSpeedScores ).toHaveBeenLastCalledWith(
			true,
			wpApiSettings.root,
			expect.any( String ),
			wpApiSettings.nonce,
			expect.objectContaining( { signal: expect.any( AbortSignal ) } )
		);
	} finally {
		jest.useRealTimers();
	}
} );

test( 'ignores a pending report from a superseded request', async () => {
	let reportPending!: () => void;
	jest
		.mocked( requestSpeedScores )
		.mockImplementationOnce( ( _force, _root, _url, _nonce, options ) => {
			reportPending = () => options?.onPending?.();
			return new Promise( () => {} );
		} );
	const { result, rerender } = renderHook( enabled => useSpeedScores( undefined, enabled ), {
		wrapper,
		initialProps: true,
	} );
	rerender( false );
	act( () => reportPending() );
	expect( result.current[ 0 ].isRunning ).toBe( false );
} );

test( 'aborts a disabled request and ignores its late result after re-enabling', async () => {
	let finishOld!: ( scores: typeof oldScores ) => void;
	let finishNew!: ( scores: typeof oldScores ) => void;
	const oldScores = { current: { mobile: 20, desktop: 30 }, noBoost: null, isStale: false };
	const newScores = { ...oldScores, current: { mobile: 80, desktop: 90 } };
	jest
		.mocked( requestSpeedScores )
		.mockImplementationOnce(
			() =>
				new Promise( resolve => {
					finishOld = resolve;
				} )
		)
		.mockImplementationOnce(
			() =>
				new Promise( resolve => {
					finishNew = resolve;
				} )
		);
	const { result, rerender } = renderHook( enabled => useSpeedScores( undefined, enabled ), {
		wrapper,
		initialProps: true,
	} );
	const signal = jest.mocked( requestSpeedScores ).mock.calls[ 0 ][ 4 ]?.signal;
	rerender( false );
	expect( signal?.aborted ).toBe( true );
	rerender( true );
	await act( async () => finishOld( oldScores ) );
	expect( result.current[ 0 ].hasScores ).toBe( false );
	await act( async () => finishNew( newScores ) );
	expect( result.current[ 0 ].scores ).toEqual( newScores );
} );

test( 'cancels a scheduled regeneration while disabled and schedules it again on re-enable', async () => {
	jest.useFakeTimers();
	try {
		const { rerender } = renderHook(
			( { enabled, config } ) => useSpeedScores( { config, isPending: false }, enabled ),
			{ wrapper, initialProps: { enabled: true, config: 'initial' } }
		);
		await act( async () => jest.advanceTimersByTimeAsync( 1 ) );
		rerender( { enabled: true, config: 'changed' } );
		await act( async () => jest.advanceTimersByTimeAsync( 1000 ) );
		rerender( { enabled: false, config: 'changed' } );
		await act( async () => jest.advanceTimersByTimeAsync( 5000 ) );
		expect( requestSpeedScores ).toHaveBeenCalledTimes( 1 );
		rerender( { enabled: true, config: 'changed' } );
		await act( async () => jest.advanceTimersByTimeAsync( 1999 ) );
		expect( requestSpeedScores ).toHaveBeenCalledTimes( 2 );
		await act( async () => jest.advanceTimersByTimeAsync( 1 ) );
		expect( requestSpeedScores ).toHaveBeenCalledTimes( 3 );
		expect( requestSpeedScores ).toHaveBeenLastCalledWith(
			true,
			wpApiSettings.root,
			'https://example.org',
			wpApiSettings.nonce,
			expect.objectContaining( { signal: expect.any( AbortSignal ) } )
		);
	} finally {
		jest.useRealTimers();
	}
} );

const fresh = { current: { mobile: 66, desktop: 77 }, noBoost: null, isStale: false };
const acceptThen = ( outcome: Promise< typeof fresh > ) =>
	jest
		.mocked( requestSpeedScores )
		.mockImplementationOnce( async ( _force, _root, _url, _nonce, options ) => {
			options?.onPending?.();
			return outcome;
		} );

async function renderLoaded() {
	const completed = jest.fn();
	const { result } = renderHook( () => useSpeedScores( undefined, true, completed ), {
		wrapper,
	} );
	await waitFor( () => expect( result.current[ 0 ].status ).toBe( 'loaded' ) );
	return {
		completed,
		refresh: ( ...args: Parameters< ( typeof result.current )[ 1 ] > ) =>
			result.current[ 1 ]( ...args ),
	};
}

test( 'does not announce an accepted user run that fails, nor the cached read after it', async () => {
	const { completed, refresh } = await renderLoaded();
	acceptThen( Promise.reject( new Error( 'Service unavailable' ) ) );
	await act( async () => refresh( true, { userStarted: true } ) );
	await act( async () => refresh() );
	expect( completed ).not.toHaveBeenCalled();
} );

test( 'does not announce an accepted user run that an automatic refresh supersedes', async () => {
	const { completed, refresh } = await renderLoaded();
	acceptThen( new Promise( () => {} ) );
	await act( async () => {
		void refresh( true, { userStarted: true } );
	} );
	await act( async () => refresh( true ) );
	expect( completed ).not.toHaveBeenCalled();
} );

test( 'announces an accepted user run once, not again on the next cached read', async () => {
	const { completed, refresh } = await renderLoaded();
	acceptThen( Promise.resolve( fresh ) );
	await act( async () => refresh( true, { userStarted: true } ) );
	expect( completed ).toHaveBeenCalledTimes( 1 );
	await act( async () => refresh() );
	expect( completed ).toHaveBeenCalledTimes( 1 );
} );

test( 'does not announce a run started elsewhere when an automatic refresh follows', async () => {
	const { completed, refresh } = await renderLoaded();
	acceptThen( Promise.resolve( fresh ) );
	await act( async () => refresh() );
	acceptThen( Promise.resolve( fresh ) );
	await act( async () => refresh( true ) );
	expect( completed ).not.toHaveBeenCalled();
} );

test( 'keeps the latest reported progress during a run and drops it when scores land', async () => {
	const { result } = renderHook( () => useSpeedScores(), { wrapper } );
	await waitFor( () => expect( result.current[ 0 ].status ).toBe( 'loaded' ) );
	const nextScores = { current: { mobile: 88, desktop: 95 }, noBoost: null, isStale: false };
	let report!: ( progress: SpeedScoreProgress ) => void;
	let resolveRequest!: ( scores: typeof nextScores ) => void;
	jest.mocked( requestSpeedScores ).mockImplementationOnce(
		( _force, _root, _url, _nonce, options ) =>
			new Promise( resolve => {
				options?.onPending?.();
				report = progress => options?.onProgress?.( progress );
				resolveRequest = resolve;
			} )
	);
	let request!: ReturnType< ( typeof result.current )[ 1 ] >;
	act( () => {
		request = result.current[ 1 ]( true );
	} );
	const reported = { elapsed: 12, expected: 40, stage: 'desktop', scores: { mobile: 71 } } as const;
	act( () => report( reported ) );
	expect( result.current[ 0 ].progress ).toMatchObject( reported );
	await act( async () => {
		resolveRequest( nextScores );
		await request;
	} );
	expect( result.current[ 0 ].progress ).toBeUndefined();
} );

test( 'quietly collects the comparison run after showing the new scores', async () => {
	jest.useFakeTimers();
	try {
		const shown = { current: { mobile: 88, desktop: 95 }, noBoost: null, isStale: false };
		const compared = { ...shown, noBoost: { mobile: 60, desktop: 70 } };
		jest
			.mocked( requestSpeedScores )
			.mockResolvedValueOnce( { ...shown, noBoostPending: true } )
			.mockResolvedValue( compared );
		const { result } = renderHook( () => useSpeedScores(), { wrapper } );
		await waitFor( () => expect( result.current[ 0 ].status ).toBe( 'loaded' ) );
		expect( result.current[ 0 ].scores.noBoost ).toBeNull();
		await act( () => jest.advanceTimersByTimeAsync( 5000 ) );
		expect( result.current[ 0 ] ).toMatchObject( {
			status: 'loaded',
			isRunning: false,
			scores: compared,
		} );
		await act( () => jest.advanceTimersByTimeAsync( 10000 ) );
		expect( requestSpeedScores ).toHaveBeenCalledTimes( 2 );
	} finally {
		jest.useRealTimers();
	}
} );
