import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import { useUpdateEngagement } from '../api';
import type { Engagement } from '../api';
import type { ReactNode } from 'react';

jest.mock( '@wordpress/api-fetch' );
const mockApiFetch = apiFetch as jest.MockedFunction< typeof apiFetch >;

const module = { active: false, available: true, requires_connection: false };
const initial = {
	modules: {
		sharedaddy: module,
		likes: module,
		comments: module,
		'comment-likes': module,
		'gravatar-hovercards': module,
	},
	comments: { greeting: '', color_scheme: 'light' },
} as unknown as Engagement;

/**
 * A pending request and the handles that settle it.
 *
 * @return Deferred.
 */
function deferred() {
	let resolve: ( value: unknown ) => void = () => {};
	let reject: ( error: unknown ) => void = () => {};
	const promise = new Promise( ( res, rej ) => {
		resolve = res;
		reject = rej;
	} );
	return { promise, resolve, reject };
}

describe( 'useUpdateEngagement', () => {
	it( 'saves one switch at a time, and puts back only the one that failed', async () => {
		const client = new QueryClient( { defaultOptions: { mutations: { retry: false } } } );
		client.setQueryData( [ 'social-engagement' ], initial );
		const likes = deferred();
		const comments = deferred();
		mockApiFetch.mockReturnValueOnce( likes.promise ).mockReturnValueOnce( comments.promise );
		const onFailed = jest.fn();
		const { result } = renderHook( () => useUpdateEngagement( { onFailed } ), {
			wrapper: ( { children }: { children: ReactNode } ) => (
				<QueryClientProvider client={ client }>{ children }</QueryClientProvider>
			),
		} );
		const active = () => {
			const { modules } = client.getQueryData< Engagement >( [ 'social-engagement' ] )!;
			return { likes: modules.likes.active, comments: modules.comments.active };
		};

		act( () => result.current.mutate( { modules: { likes: true } } ) );
		act( () => result.current.mutate( { modules: { comments: true } } ) );
		await waitFor( () => expect( active() ).toEqual( { likes: true, comments: true } ) );
		expect( mockApiFetch ).toHaveBeenCalledTimes( 1 );

		await act( async () => likes.reject( new Error( 'nope' ) ) );
		await waitFor( () => expect( mockApiFetch ).toHaveBeenCalledTimes( 2 ) );

		await waitFor( () => expect( active() ).toEqual( { likes: false, comments: true } ) );
		expect( onFailed ).toHaveBeenCalledWith( { modules: { likes: true } } );
	} );

	it( 'reports each saved change', async () => {
		const client = new QueryClient();
		client.setQueryData( [ 'social-engagement' ], initial );
		mockApiFetch.mockResolvedValue( initial );
		const onSaved = jest.fn();
		const { result } = renderHook( () => useUpdateEngagement( { onSaved } ), {
			wrapper: ( { children }: { children: ReactNode } ) => (
				<QueryClientProvider client={ client }>{ children }</QueryClientProvider>
			),
		} );

		act( () => result.current.mutate( { modules: { likes: true } } ) );

		await waitFor( () => expect( onSaved ).toHaveBeenCalledWith( { modules: { likes: true } } ) );
	} );
} );
