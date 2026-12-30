import type { Activity } from '../../src/js/components/ActivityLog/types';

const globals = globalThis as Record< string, unknown >;

afterEach( () => {
	delete globals.JPACTIVITYLOG_INITIAL_STATE;
} );

it.each( [
	[ 'true', { canRestore: true }, true ],
	[ 'missing', {}, true ],
	[ 'false', { canRestore: false }, false ],
] )( 'Restore backup eligibility follows canRestore: %s', ( _, status, expected ) => {
	globals.JPACTIVITYLOG_INITIAL_STATE = {
		jetpackStatus: { calypsoSlug: 'example.com', ...status },
	};

	// canRestore is read at module load; React must come from the same fresh registry.
	jest.isolateModules( () => {
		const { renderHook } = jest.requireActual( '@testing-library/react/pure' );
		const { useActivityActions } = jest.requireActual(
			'../../src/js/components/ActivityLog/actions'
		);
		const { result } = renderHook( () => useActivityActions( { isLoading: false } ) );

		const item = { activityIsRewindable: true, rewindId: '1792244435' } as Activity;
		expect( result.current[ 0 ].isEligible( item ) ).toBe( expected );
	} );
} );
