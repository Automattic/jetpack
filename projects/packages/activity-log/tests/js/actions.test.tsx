import type { Activity } from '../../src/js/components/ActivityLog/types';

declare global {
	var JPACTIVITYLOG_INITIAL_STATE: unknown;
}

// The actions are built in a `useMemo`, so running it inline lets them be read without rendering.
jest.mock( 'react', () => ( {
	...jest.requireActual( 'react' ),
	useMemo: ( factory: () => unknown ) => factory(),
} ) );

const REWINDABLE = {
	activityIsRewindable: true,
	activityName: 'post__published',
	rewindId: '1792244435.274',
} as Activity;

/**
 * The "Restore backup" action, as the page builds it from the given hidden groups.
 *
 * @param hiddenGroups - The groups the site's plan hides.
 * @return The action.
 */
function restoreActionFor( hiddenGroups: string[] ) {
	globalThis.JPACTIVITYLOG_INITIAL_STATE = {
		jetpackStatus: { calypsoSlug: 'example.com' },
		config: { hiddenGroups },
	};

	let action;
	// The initial state is read at module load, so each case needs fresh modules.
	jest.isolateModules( () => {
		// eslint-disable-next-line @typescript-eslint/no-require-imports
		const { useActivityActions } = require( '../../src/js/components/ActivityLog/actions' );
		action = useActivityActions( { isLoading: false } ).find( ( { id } ) => id === 'backup' );
	} );
	return action;
}

describe( 'useActivityActions', () => {
	afterEach( () => {
		delete globalThis.JPACTIVITYLOG_INITIAL_STATE;
	} );

	it( 'offers a restore on a rewindable event when the plan includes backups', () => {
		expect( restoreActionFor( [] ).isEligible( REWINDABLE ) ).toBe( true );
	} );

	it( 'offers no restore when the plan hides backups', () => {
		expect( restoreActionFor( [ 'rewind', 'scan' ] ).isEligible( REWINDABLE ) ).toBe( false );
	} );
} );
