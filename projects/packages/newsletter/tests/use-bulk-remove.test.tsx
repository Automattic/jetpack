import { QueryClient, QueryClientProvider, focusManager } from '@tanstack/react-query';
import { act, renderHook, waitFor } from '@testing-library/react';
import {
	BULK_REMOVE_QUERY_KEY,
	isBulkRemoveActive,
	useBulkRemoveCounts,
	useBulkRemoveStatus,
	useStartBulkRemoveMutation,
} from '../_inc/subscribers/data/use-bulk-remove';
import type { BulkRemoveJob } from '../_inc/subscribers/data/types';

const mockStartBulkRemove = jest.fn();
const mockFetchBulkRemoveStatus = jest.fn();
const mockFetchSubscribers = jest.fn();
const mockRecordTracksEvent = jest.fn();

jest.mock( '../_inc/subscribers/data/api', () => ( {
	startBulkRemove: ( ...args: unknown[] ) => mockStartBulkRemove( ...args ),
	fetchBulkRemoveStatus: ( ...args: unknown[] ) => mockFetchBulkRemoveStatus( ...args ),
	fetchSubscribers: ( ...args: unknown[] ) => mockFetchSubscribers( ...args ),
} ) );

jest.mock( '../_inc/subscribers/lib/tracks', () => ( {
	recordTracksEvent: ( ...args: unknown[] ) => mockRecordTracksEvent( ...args ),
} ) );

const buildJob = ( overrides: Partial< BulkRemoveJob > = {} ): BulkRemoveJob =>
	( {
		id: 7,
		status: 'removing',
		stalled: false,
		filters: [ 'all' ],
		search: '',
		updated_at: 2,
		finished_at: null,
		total: 100,
		processed: 40,
		removed: 40,
		failed: 0,
		counts_before: null,
		counts_after: null,
		...overrides,
	} ) as BulkRemoveJob;

const setup = ( queries: Record< string, unknown > = {} ) => {
	const queryClient = new QueryClient( {
		defaultOptions: { queries: { retry: false, ...queries }, mutations: { retry: false } },
	} );
	const wrapper = ( { children }: { children: React.ReactNode } ) => (
		<QueryClientProvider client={ queryClient }>{ children }</QueryClientProvider>
	);
	const settled = () =>
		waitFor( () =>
			expect( queryClient.getQueryState( BULK_REMOVE_QUERY_KEY )?.status ).not.toBe( 'pending' )
		);
	return { queryClient, wrapper, settled };
};

beforeEach( () => {
	jest.clearAllMocks();
} );

describe( 'isBulkRemoveActive', () => {
	it( 'is true for each working status', () => {
		[ 'queued', 'backing_up', 'removing', 'finishing' ].forEach( status => {
			expect( isBulkRemoveActive( buildJob( { status } as Partial< BulkRemoveJob > ) ) ).toBe(
				true
			);
		} );
	} );

	it( 'is true for a stalled job, false for a finished or failed one, and for none', () => {
		expect( isBulkRemoveActive( buildJob( { status: 'done' } ) ) ).toBe( false );
		expect( isBulkRemoveActive( buildJob( { status: 'failed' } ) ) ).toBe( false );
		expect( isBulkRemoveActive( buildJob( { stalled: true } ) ) ).toBe( true );
		expect( isBulkRemoveActive( null ) ).toBe( false );
	} );
} );

describe( 'useStartBulkRemoveMutation', () => {
	it( 'sends the whole list for Remove all, whatever the table shows', async () => {
		mockStartBulkRemove.mockResolvedValue( { job: buildJob( { status: 'queued' } ) } );
		const { queryClient, wrapper } = setup();
		const { result } = renderHook( () => useStartBulkRemoveMutation(), { wrapper } );

		await act( async () => {
			await result.current.mutateAsync( {
				scope: 'all',
				filters: [ 'free' ],
				search: 'gmail',
				expectedCount: 100,
			} );
		} );

		expect( mockStartBulkRemove ).toHaveBeenCalledWith( {
			filters: [ 'all' ],
			search: '',
			expectedCount: 100,
		} );
		expect( queryClient.getQueryData( BULK_REMOVE_QUERY_KEY ) ).toMatchObject( {
			job: { id: 7, status: 'queued' },
			enabled: true,
		} );
	} );

	it( 'sends the filters and search for Remove matching', async () => {
		mockStartBulkRemove.mockResolvedValue( { job: buildJob() } );
		const { wrapper } = setup();
		const { result } = renderHook( () => useStartBulkRemoveMutation(), { wrapper } );

		await act( async () => {
			await result.current.mutateAsync( {
				scope: 'matching',
				filters: [ 'free' ],
				search: 'gmail',
				expectedCount: 12,
			} );
		} );

		expect( mockStartBulkRemove ).toHaveBeenCalledWith( {
			filters: [ 'free' ],
			search: 'gmail',
			expectedCount: 12,
		} );
	} );

	it( 'shows the running removal and keeps removal on when the start is refused', async () => {
		mockStartBulkRemove.mockRejectedValue( {
			code: 'bulk_remove_in_progress',
			data: { status: 409, job: buildJob( { id: 9 } ) },
		} );
		const { queryClient, wrapper } = setup();
		queryClient.setQueryData( BULK_REMOVE_QUERY_KEY, { job: null, enabled: true } );
		const { result } = renderHook( () => useStartBulkRemoveMutation(), { wrapper } );

		await act( async () => {
			await result.current
				.mutateAsync( { scope: 'all', filters: [], search: '', expectedCount: 1 } )
				.catch( () => undefined );
		} );

		expect( queryClient.getQueryData( BULK_REMOVE_QUERY_KEY ) ).toMatchObject( {
			job: { id: 9 },
			enabled: true,
		} );
	} );

	it( 'fetches the running removal when the refusal does not include it', async () => {
		mockStartBulkRemove.mockRejectedValue( {
			code: 'bulk_remove_in_progress',
			data: { status: 409 },
		} );
		const { queryClient, wrapper } = setup();
		const invalidateSpy = jest.spyOn( queryClient, 'invalidateQueries' );
		const { result } = renderHook( () => useStartBulkRemoveMutation(), { wrapper } );

		await act( async () => {
			await result.current
				.mutateAsync( { scope: 'all', filters: [], search: '', expectedCount: 1 } )
				.catch( () => undefined );
		} );

		expect( invalidateSpy ).toHaveBeenCalledWith( { queryKey: BULK_REMOVE_QUERY_KEY } );
	} );
} );

describe( 'useBulkRemoveStatus', () => {
	it( 'refreshes the list and records the finish once a running job is done', async () => {
		mockFetchBulkRemoveStatus.mockResolvedValue( { job: buildJob() } );
		const { queryClient, wrapper } = setup();
		const invalidateSpy = jest.spyOn( queryClient, 'invalidateQueries' );
		const onFinished = jest.fn();
		const { result } = renderHook( () => useBulkRemoveStatus( true, onFinished ), { wrapper } );

		await waitFor( () => expect( result.current.isActive ).toBe( true ) );
		expect( invalidateSpy ).not.toHaveBeenCalled();

		act( () => {
			queryClient.setQueryData( BULK_REMOVE_QUERY_KEY, {
				job: buildJob( { status: 'done', processed: 100, removed: 100, finished_at: 3 } ),
				enabled: true,
			} );
		} );

		await waitFor( () =>
			expect( invalidateSpy ).toHaveBeenCalledWith( { queryKey: [ 'subscribers' ] } )
		);
		expect( invalidateSpy ).toHaveBeenCalledWith( { queryKey: [ 'subscriber-details' ] } );
		expect( onFinished ).toHaveBeenCalledTimes( 1 );
		expect( onFinished ).toHaveBeenCalledWith(
			expect.objectContaining( { id: 7, status: 'done' } )
		);
		expect( mockRecordTracksEvent ).toHaveBeenCalledWith(
			'jetpack_subscribers_bulk_remove_finished',
			expect.objectContaining( { job_id: 7, status: 'done', removed: 100 } )
		);
	} );

	it( 'does not record a finish while a job is stalled, and records one when it ends', async () => {
		mockFetchBulkRemoveStatus.mockResolvedValue( { job: buildJob() } );
		const { queryClient, wrapper } = setup();
		const { result } = renderHook( () => useBulkRemoveStatus( true ), { wrapper } );
		await waitFor( () => expect( result.current.isActive ).toBe( true ) );

		const setJob = ( job: BulkRemoveJob ) =>
			act( () => {
				queryClient.setQueryData( BULK_REMOVE_QUERY_KEY, { job, enabled: true } );
			} );

		setJob( buildJob( { stalled: true } ) );
		await waitFor( () => expect( result.current.job?.stalled ).toBe( true ) );
		expect( mockRecordTracksEvent ).not.toHaveBeenCalled();

		setJob( buildJob( { stalled: false, processed: 60, removed: 60 } ) );
		setJob( buildJob( { status: 'done', processed: 100, removed: 100, finished_at: 3 } ) );

		await waitFor( () => expect( mockRecordTracksEvent ).toHaveBeenCalledTimes( 1 ) );
		expect( mockRecordTracksEvent ).toHaveBeenCalledWith(
			'jetpack_subscribers_bulk_remove_finished',
			expect.objectContaining( { status: 'done' } )
		);
	} );

	it( 'does not refresh for a job that was already finished on load', async () => {
		mockFetchBulkRemoveStatus.mockResolvedValue( { job: buildJob( { status: 'done' } ) } );
		const { queryClient, wrapper } = setup();
		const invalidateSpy = jest.spyOn( queryClient, 'invalidateQueries' );
		const { result } = renderHook( () => useBulkRemoveStatus( true ), { wrapper } );

		await waitFor( () => expect( result.current.job?.status ).toBe( 'done' ) );
		expect( invalidateSpy ).not.toHaveBeenCalled();
		expect( mockRecordTracksEvent ).not.toHaveBeenCalled();
	} );

	it.each( [
		[ 'on only when WP.com says enabled is true', { job: null, enabled: true }, true ],
		[
			'off when enabled is false, and still shows the job',
			{ job: 'done', enabled: false },
			false,
		],
		[ 'off when WP.com does not send enabled', { job: null }, false ],
	] )( 'reports removal as %s', async ( _label, response, expected ) => {
		const job = response.job === 'done' ? buildJob( { status: 'done' } ) : null;
		mockFetchBulkRemoveStatus.mockResolvedValue( { ...response, job } );
		const { wrapper, settled } = setup();
		const { result } = renderHook( () => useBulkRemoveStatus( true ), { wrapper } );

		await settled();
		expect( result.current.job?.status ).toBe( job?.status );
		expect( result.current.isEnabled ).toBe( expected );
	} );

	it( 'reports removal as off before the status loads', () => {
		mockFetchBulkRemoveStatus.mockReturnValue( new Promise( () => undefined ) );
		const { wrapper } = setup();
		const { result } = renderHook( () => useBulkRemoveStatus( true ), { wrapper } );

		expect( result.current.isEnabled ).toBe( false );
	} );

	it.each( [
		[ 'a missing route', { code: 'rest_no_route' } ],
		[ 'a not found error', { code: 'not_found', data: { status: 404 } } ],
		[ 'a permission error', { code: 'rest_forbidden', data: { status: 403 } } ],
	] )( 'does not retry %s', async ( _label, error ) => {
		mockFetchBulkRemoveStatus.mockRejectedValue( error );
		// The library default, so this fails if the hook stops setting its own retry rule.
		const { wrapper, settled } = setup( { retry: 3, retryDelay: 0 } );
		const { result } = renderHook( () => useBulkRemoveStatus( true ), { wrapper } );

		await settled();
		expect( mockFetchBulkRemoveStatus ).toHaveBeenCalledTimes( 1 );
		expect( result.current.isEnabled ).toBe( false );
	} );

	it.each( [
		[ 'a server error', { code: 'internal_server_error', data: { status: 500 } } ],
		[ 'a network failure', { code: 'fetch_error' } ],
		[ 'a timeout', { code: 'http_request_failed', data: { status: 408 } } ],
		[ 'a rate limit', { code: 'too_many_requests', data: { status: 429 } } ],
	] )( 'retries %s and then shows removal', async ( _label, error ) => {
		mockFetchBulkRemoveStatus
			.mockRejectedValueOnce( error )
			.mockResolvedValueOnce( { job: null, enabled: true } );
		const { wrapper } = setup( { retryDelay: 0 } );
		const { result } = renderHook( () => useBulkRemoveStatus( true ), { wrapper } );

		await waitFor( () => expect( result.current.isEnabled ).toBe( true ) );
		expect( mockFetchBulkRemoveStatus ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'gives up after three retries', async () => {
		mockFetchBulkRemoveStatus.mockRejectedValue( { code: 'fetch_error' } );
		const { wrapper, settled } = setup( { retryDelay: 0 } );
		const { result } = renderHook( () => useBulkRemoveStatus( true ), { wrapper } );

		await settled();
		expect( mockFetchBulkRemoveStatus ).toHaveBeenCalledTimes( 4 );
		expect( result.current.isEnabled ).toBe( false );
	} );

	describe( 'on window focus', () => {
		// Mirror the shared client, which turns focus refetches off and keeps data fresh for 30s.
		const STALE_MS = 30000;
		const setupFocus = () =>
			setup( { refetchOnWindowFocus: false, staleTime: STALE_MS, retryDelay: 0 } );

		let nowSpy: jest.SpyInstance | undefined;
		const refocus = async ( elapsed = STALE_MS + 1 ) => {
			const now = Date.now();
			nowSpy = jest.spyOn( Date, 'now' ).mockReturnValue( now + elapsed );
			act( () => {
				focusManager.setFocused( false );
				focusManager.setFocused( true );
			} );
			await act( async () => {
				await new Promise( resolve => setTimeout( resolve, 50 ) );
			} );
		};

		afterEach( () => {
			focusManager.setFocused( undefined );
			nowSpy?.mockRestore();
		} );

		it.each( [
			[ 'refetches when removal is on', { job: null, enabled: true }, STALE_MS + 1, 2 ],
			[ 'does not refetch while the data is fresh', { job: null, enabled: true }, 0, 1 ],
			[ 'does not refetch when removal is off', { job: null, enabled: false }, STALE_MS + 1, 1 ],
			[
				'refetches while a job runs, even with removal off',
				{ job: 'running', enabled: false },
				STALE_MS + 1,
				2,
			],
		] )( '%s', async ( _label, response, elapsed, calls ) => {
			const job = response.job === 'running' ? buildJob() : null;
			mockFetchBulkRemoveStatus.mockResolvedValue( { ...response, job } );
			const { wrapper, settled } = setupFocus();
			renderHook( () => useBulkRemoveStatus( true ), { wrapper } );
			await settled();

			await refocus( elapsed );

			expect( mockFetchBulkRemoveStatus ).toHaveBeenCalledTimes( calls );
		} );

		it( 'does not refetch after a missing route', async () => {
			mockFetchBulkRemoveStatus.mockRejectedValue( {
				code: 'rest_no_route',
				data: { status: 404 },
			} );
			const { wrapper, settled } = setupFocus();
			renderHook( () => useBulkRemoveStatus( true ), { wrapper } );
			await settled();

			await refocus();

			expect( mockFetchBulkRemoveStatus ).toHaveBeenCalledTimes( 1 );
		} );

		it( 'tries again after retries ran out on an error that may pass', async () => {
			mockFetchBulkRemoveStatus.mockRejectedValue( { code: 'fetch_error' } );
			const { wrapper, settled } = setupFocus();
			const { result } = renderHook( () => useBulkRemoveStatus( true ), { wrapper } );
			await settled();
			expect( mockFetchBulkRemoveStatus ).toHaveBeenCalledTimes( 4 );

			mockFetchBulkRemoveStatus.mockResolvedValue( { job: null, enabled: true } );
			await refocus();

			await waitFor( () => expect( result.current.isEnabled ).toBe( true ) );
		} );
	} );

	describe( 'polling', () => {
		afterEach( () => {
			jest.useRealTimers();
		} );

		it.each( [
			[ 'keeps polling a running job', {}, 2 ],
			[ 'stops polling a stalled job', { stalled: true }, 1 ],
			[ 'stops polling a finished job', { status: 'done' as const }, 1 ],
		] )( '%s', async ( _label, overrides, calls ) => {
			jest.useFakeTimers();
			mockFetchBulkRemoveStatus.mockResolvedValue( { job: buildJob( overrides ), enabled: true } );
			const { wrapper, settled } = setup();
			renderHook( () => useBulkRemoveStatus( true ), { wrapper } );
			await settled();

			await act( () => jest.advanceTimersByTimeAsync( 5000 ) );

			expect( mockFetchBulkRemoveStatus ).toHaveBeenCalledTimes( calls );
		} );
	} );

	it( 'fetches nothing when disabled', () => {
		const { wrapper } = setup();
		renderHook( () => useBulkRemoveStatus( false ), { wrapper } );

		expect( mockFetchBulkRemoveStatus ).not.toHaveBeenCalled();
	} );
} );

describe( 'useBulkRemoveCounts', () => {
	it( 'counts the matches and the paid matches with one-row requests', async () => {
		mockFetchSubscribers.mockImplementation( ( { filters } ) =>
			Promise.resolve( { total: filters.includes( 'paid' ) ? 3 : 120 } )
		);
		const { wrapper } = setup();
		const { result } = renderHook(
			() => useBulkRemoveCounts( { filters: [ 'free' ], search: 'gmail', enabled: true } ),
			{ wrapper }
		);

		await waitFor( () => expect( result.current.data ).toEqual( { total: 120, paid: 3 } ) );
		expect( mockFetchSubscribers ).toHaveBeenCalledWith(
			expect.objectContaining( { perPage: 1, filters: [ 'free' ], search: 'gmail' } )
		);
		expect( mockFetchSubscribers ).toHaveBeenCalledWith(
			expect.objectContaining( { perPage: 1, filters: [ 'free', 'paid' ], search: 'gmail' } )
		);
	} );

	it( 'skips the second request when the filter is already paid', async () => {
		mockFetchSubscribers.mockResolvedValue( { total: 4 } );
		const { wrapper } = setup();
		const { result } = renderHook(
			() => useBulkRemoveCounts( { filters: [ 'paid' ], search: '', enabled: true } ),
			{ wrapper }
		);

		await waitFor( () => expect( result.current.data ).toEqual( { total: 4, paid: 4 } ) );
		expect( mockFetchSubscribers ).toHaveBeenCalledTimes( 1 );
	} );
} );
