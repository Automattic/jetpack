// When the first-run panel is allowed to replace the Overview body.
//
// `replacesOverview` is unit-tested directly; this covers the wiring in
// `overview.tsx` that feeds it, because the two inputs come from two
// different endpoints and getting the combination wrong fails silently
// in both directions — either the panel never appears, or it appears
// over a list that still had restore points in it.

const mockApiFetch = jest.fn();
const mockSearch = jest.fn< Record< string, unknown >, [] >();
const mockNavigate = jest.fn();

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: ( ...args: unknown[] ) => mockApiFetch( ...args ),
} ) );

jest.mock( '@wordpress/route', () => ( {
	useSearch: () => mockSearch(),
	useNavigate: () => mockNavigate,
	useParams: () => ( { rewindId: '1777035492' } ),
	Link: ( { children, ...rest }: { children: React.ReactNode } ) => <a { ...rest }>{ children }</a>,
} ) );

// Imports must come after the jest.mock factories above.
import { onlineManager } from '@tanstack/react-query';
import { act, render, screen, waitFor } from '@testing-library/react';
import { stage as OverviewStage } from '../routes/dashboard/stage';
import { keys, queryClient } from '../src/dashboard/data/query-client';
import { ACTIVITY_LOG_DEFAULT_PER_PAGE } from '../src/dashboard/hooks/use-activity-log';

const CONNECTED = { isRegistered: true, hasConnectedOwner: true, isUserConnected: true };

/**
 * One rewindable-activity entry, in WPCOM's shape.
 *
 * @param gridicon - `cloud` makes a backup row; anything else is a post, which isn't one.
 * @return A raw activity entry.
 */
function activityEntry( gridicon: string ) {
	return {
		activity_id: `act-${ gridicon }`,
		gridicon,
		summary: 'Backup complete',
		published: '2026-08-13T18:08:56+00:00',
		rewind_id: '1786644531.123',
		actor: { type: 'Application', name: 'Jetpack' },
		content: { text: '46 plugins, 23 themes' },
		// The Overview also treats a rewindable entry with a backup name as a backup.
		name: gridicon === 'cloud' ? 'rewind__backup_complete_full' : 'post__published',
	};
}

/**
 * Answer every endpoint the Overview reads.
 *
 * @param options               - Overrides.
 * @param options.backups       - What `/jetpack/v4/backups` resolves with. `null` is the
 *                              shape a non-200 from WPCOM actually takes — the legacy
 *                              route returns a bare `null`, which WordPress serves as
 *                              HTTP 200, so the request resolves rather than rejecting.
 * @param options.activity      - Rewindable-activity entries.
 * @param options.activityFails - Make `/site/rewindable-activity` reject.
 * @param options.size          - Merged into what `/site/backup/size` returns.
 * @param options.policies      - What `/site/backup/policies` returns.
 */
function mockEndpoints( {
	backups = [] as unknown[] | null,
	activity = [] as unknown[],
	activityFails = false,
	size = {} as Record< string, unknown >,
	policies = {} as Record< string, unknown >,
} = {} ) {
	mockApiFetch.mockImplementation( ( o: { path?: string } ) => {
		const path = o?.path ?? '';
		if ( path.includes( '/site/capabilities' ) ) {
			return Promise.resolve( { hasBackupPlan: true, hasScan: false } );
		}
		if ( path.includes( '/site/rewindable-activity' ) ) {
			return activityFails
				? Promise.reject( new Error( 'Could not fetch the activity log.' ) )
				: Promise.resolve( {
						current: { orderedItems: activity },
						totalItems: activity.length,
						totalPages: 1,
					} );
		}
		if ( path.includes( '/site/backup/size' ) ) {
			return Promise.resolve( { ok: true, backups_stopped: false, ...size } );
		}
		if ( path.includes( '/site/backup/policies' ) ) {
			return Promise.resolve( policies );
		}
		if ( path === '/jetpack/v4/backups' ) {
			return Promise.resolve( backups );
		}
		return Promise.resolve( {} );
	} );
}

/** A finished-but-discarded backup: present, but not a usable restore point. */
const UNUSABLE_BACKUP = {
	id: '1',
	started: '2026-08-13 18:08:56',
	last_updated: '2026-08-13 18:54:14',
	status: 'finished',
	period: '1786644531',
	percent: '100',
	is_backup: '1',
	is_scan: '0',
	discarded: '1',
	stats: { prefix: 'wp_' },
};

beforeEach( () => {
	queryClient.clear();
	queryClient.setDefaultOptions( { queries: { retry: false } } );

	mockApiFetch.mockReset();
	mockSearch.mockReset();
	mockSearch.mockReturnValue( {} );
	mockNavigate.mockReset();

	window.JP_CONNECTION_INITIAL_STATE = {
		...window.JP_CONNECTION_INITIAL_STATE,
		connectionStatus: CONNECTED,
	} as typeof window.JP_CONNECTION_INITIAL_STATE;
} );

afterEach( () => {
	// `onlineManager` is a module singleton, so an offline test leaves every
	// later one in this file parking its requests.
	onlineManager.setOnline( true );
} );

describe( 'Overview takeover', () => {
	it( 'replaces the body on a genuinely empty site', async () => {
		mockEndpoints( { backups: [], activity: [] } );

		render( <OverviewStage /> );

		await expect( screen.findByText( 'Generating backup…' ) ).resolves.toBeInTheDocument();
	} );

	// The regression the takeover could otherwise cause. `/jetpack/v4/backups`
	// reports only VaultPress's most recent handful of rows, so a run of
	// recent failures reads as "no good backups" even while older restore
	// points are still listed — and hiding the list there would land at the
	// exact moment someone came to restore one.
	it( 'keeps the list when the activity log still has a restore point', async () => {
		mockEndpoints( { backups: [ UNUSABLE_BACKUP ], activity: [ activityEntry( 'cloud' ) ] } );

		render( <OverviewStage /> );

		// The list renders its backup row...
		await expect(
			screen.findByRole( 'row', { name: /Backup complete/ } )
		).resolves.toBeInTheDocument();
		// ...and the takeover panel stays away.
		expect(
			screen.queryByText( 'We are having trouble backing up your site' )
		).not.toBeInTheDocument();
		expect( screen.queryByText( 'Generating backup…' ) ).not.toBeInTheDocument();
	} );

	// JETPACK-2491 — `networkMode: 'online'` parks the activity read for an
	// offline browser rather than failing it, so it is neither loading nor
	// errored and holds no rows. The veto lifted on a question nobody asked,
	// and an established site was told its first backup was on its way.
	it( 'does not take over when the activity request was parked, not answered', async () => {
		mockEndpoints( { backups: [] } );
		// Warmed so the gate and the backup state both have an answer, leaving
		// the activity log as the only read the offline browser parks.
		queryClient.setQueryData( keys.capabilities(), { hasBackupPlan: true, hasScan: false } );
		queryClient.setQueryData( keys.backups(), [] );
		onlineManager.setOnline( false );

		render( <OverviewStage /> );

		// The header renders above the body either way, so waiting on it
		// settles the render without deciding what this test asserts.
		await expect(
			screen.findByRole( 'button', { name: 'Back up now' } )
		).resolves.toBeInTheDocument();

		expect( screen.queryByText( 'Generating backup…' ) ).not.toBeInTheDocument();
		expect( screen.getByRole( 'group', { name: 'Backup activity' } ) ).toBeInTheDocument();
	} );

	// The other half of JETPACK-2491: a parked *refetch* still holds its rows, so
	// reporting it as unanswered would pull the panel off a site that really is empty.
	it( 'still takes over when a refetch parks on an already-empty site', async () => {
		mockEndpoints( { backups: [], activity: [] } );

		render( <OverviewStage /> );
		await expect( screen.findByText( 'Generating backup…' ) ).resolves.toBeInTheDocument();

		// Offline after the answer landed, then something asks again.
		onlineManager.setOnline( false );
		await act( async () => {
			await queryClient.invalidateQueries( { queryKey: keys.activityLogRoot() } );
		} );
		// The parked state reaches the observer after the invalidation settles, so
		// asserting straight away passes without looking. Wait on the state itself
		// rather than a fixed delay, which CI blows past.
		await waitFor( () =>
			expect(
				queryClient.getQueryState(
					keys.activityLogPage( 1, ACTIVITY_LOG_DEFAULT_PER_PAGE, 'desc' )
				)?.fetchStatus
			).toBe( 'paused' )
		);

		expect( screen.getByText( 'Generating backup…' ) ).toBeInTheDocument();
	} );

	it( 'still takes over when the activity log holds no backup rows', async () => {
		// A site with activity but no restore points — e.g. only post edits.
		mockEndpoints( { backups: [ UNUSABLE_BACKUP ], activity: [ activityEntry( 'posts' ) ] } );

		render( <OverviewStage /> );

		await expect(
			screen.findByText( 'We are having trouble backing up your site' )
		).resolves.toBeInTheDocument();
	} );

	// The cell where the first-run panel and the activity-log error
	// boundary were each individually right and jointly blind. An errored
	// query is neither loading nor holding rows, so `hasRestorePoints`
	// came back false with `isLoading` false — the veto lifted, the panel
	// took the body over, and the error `<ActivityList>` was about to
	// render went down with it. A failed request read as "your first
	// backup is on its way".
	it( 'does not take over when the activity request failed', async () => {
		mockEndpoints( { backups: [], activityFails: true } );

		render( <OverviewStage /> );

		// The activity log says what went wrong...
		await expect(
			screen.findByText( "We couldn't load your site's activity." )
		).resolves.toBeInTheDocument();
		// ...instead of the panel claiming a first backup is coming.
		expect( screen.queryByText( 'Generating backup…' ) ).not.toBeInTheDocument();
	} );
} );

describe( 'Backups stopped for storage', () => {
	const GB = 1024 ** 3;
	const SPEECH = '.a11y-speak-region, script, style';
	// Figures WordPress.com reports once it has dropped the backup it refused: under the limit.
	const STOPPED_UNDER_LIMIT = {
		backups_stopped: true,
		size: 9.6 * GB,
		days_of_backups_saved: 6,
		days_of_backups_allowed: 7,
		min_days_of_backups_allowed: 7,
		retention_days: 30,
	};
	const LIMIT = { policies: { storage_limit_bytes: 10 * GB, activity_log_limit_days: 30 } };
	const KEPT_BACKUP = { ...UNUSABLE_BACKUP, discarded: '0' };
	const FIRST_BACKUP = 'Preparing your first cloud backup';
	const RUNNING = {
		...UNUSABLE_BACKUP,
		status: 'started',
		percent: '40',
		discarded: '0',
		stats: undefined,
	};

	it.each( [
		[ 'under its limit', [ UNUSABLE_BACKUP ], STOPPED_UNDER_LIMIT, LIMIT ],
		[
			'using 60% of its storage on a 7-day plan',
			[ UNUSABLE_BACKUP ],
			{ ...STOPPED_UNDER_LIMIT, size: 6 * GB, days_of_backups_saved: 1, retention_days: 7 },
			{ policies: { storage_limit_bytes: 10 * GB, activity_log_limit_days: 7 } },
		],
		[ 'whose newest backup is still good', [ KEPT_BACKUP ], STOPPED_UNDER_LIMIT, LIMIT ],
		[
			'whose newest attempt will be retried',
			[ { ...UNUSABLE_BACKUP, status: 'error-will-retry', discarded: '0' } ],
			STOPPED_UNDER_LIMIT,
			LIMIT,
		],
		[ 'with no backup rows', [], STOPPED_UNDER_LIMIT, LIMIT ],
	] )(
		'shows the storage-full notice, with no close button and no trouble panel or banner, on a site %s',
		async ( _, backups, size, policies ) => {
			mockEndpoints( { backups, size, policies } );

			render( <OverviewStage /> );

			await expect(
				screen.findByText( /^You have reached your storage limit/, { ignore: SPEECH } )
			).resolves.toBeInTheDocument();
			expect( screen.queryByRole( 'button', { name: /close|dismiss/i } ) ).not.toBeInTheDocument();
			// The panel's title has no full stop and the banner's has one: neither may show.
			expect(
				screen.queryByText( /We are having trouble backing up your site/ )
			).not.toBeInTheDocument();
			expect( screen.getByRole( 'group', { name: 'Backup activity' } ) ).toBeInTheDocument();
		}
	);

	it.each( [
		[ 'comes back empty', false ],
		[ 'fails', true ],
	] )( 'keeps the takeover when the storage limit read %s', async ( _, fails ) => {
		mockEndpoints( { backups: [ UNUSABLE_BACKUP ], size: STOPPED_UNDER_LIMIT } );
		const answer = mockApiFetch.getMockImplementation()!;
		mockApiFetch.mockImplementation( ( o: { path?: string } ) =>
			fails && o?.path?.includes( '/site/backup/policies' )
				? Promise.reject( new Error( 'Could not fetch the storage limit.' ) )
				: answer( o )
		);

		render( <OverviewStage /> );

		await expect(
			screen.findByText( 'We are having trouble backing up your site' )
		).resolves.toBeInTheDocument();
	} );

	it( 'shows the storage-full notice and a progress banner that does not promise the backup, not the first-run panel, while a stopped site backs up', async () => {
		mockEndpoints( { backups: [ RUNNING ], size: STOPPED_UNDER_LIMIT, policies: LIMIT } );

		render( <OverviewStage /> );

		await expect(
			screen.findByText( /^You have reached your storage limit/, { ignore: SPEECH } )
		).resolves.toBeInTheDocument();
		expect( screen.getByText( 'Generating backup… (40% progress)' ) ).toBeInTheDocument();
		expect( screen.queryByText( 'Your backup will be ready soon' ) ).not.toBeInTheDocument();
		expect( screen.queryByRole( 'progressbar', { name: FIRST_BACKUP } ) ).not.toBeInTheDocument();
	} );

	it.each( [
		[ 'is not stopped', { ...STOPPED_UNDER_LIMIT, backups_stopped: false }, LIMIT ],
		[ 'is stopped but its storage limit read fails', STOPPED_UNDER_LIMIT, null ],
	] )( 'keeps the first-run panel while a site that %s backs up', async ( _, size, policies ) => {
		mockEndpoints( { backups: [ RUNNING ], size, policies: policies ?? {} } );
		const answer = mockApiFetch.getMockImplementation()!;
		mockApiFetch.mockImplementation( ( o: { path?: string } ) =>
			! policies && o?.path?.includes( '/site/backup/policies' )
				? Promise.reject( new Error( 'Could not fetch the storage limit.' ) )
				: answer( o )
		);

		render( <OverviewStage /> );

		await expect( screen.findByRole( 'progressbar', { name: FIRST_BACKUP } ) ).resolves.toHaveValue(
			40
		);
		await waitFor( () =>
			expect( mockApiFetch ).toHaveBeenCalledWith(
				expect.objectContaining( { path: expect.stringContaining( '/site/backup/policies' ) } )
			)
		);
		expect(
			screen.queryByText( /^You have reached your storage limit/, { ignore: SPEECH } )
		).not.toBeInTheDocument();
		expect( screen.getByText( 'Generating backup…' ) ).toBeInTheDocument();
	} );

	it( 'shows the trouble banner while the storage reads are in flight, then the panel once the site reads as not stopped', async () => {
		mockEndpoints( { backups: [ UNUSABLE_BACKUP ] } );
		const answer = mockApiFetch.getMockImplementation()!;
		let answerSize: ( value: unknown ) => void = () => {};
		mockApiFetch.mockImplementation( ( o: { path?: string } ) =>
			o?.path?.includes( '/site/backup/size' )
				? new Promise( resolve => ( answerSize = resolve ) )
				: answer( o )
		);

		render( <OverviewStage /> );

		// The banner, not the panel, until storage says whether the site is stopped.
		await expect(
			screen.findByText( 'We are having trouble backing up your site.' )
		).resolves.toBeInTheDocument();
		expect(
			screen.queryByText( 'We are having trouble backing up your site' )
		).not.toBeInTheDocument();

		await act( async () => answerSize( { ok: true, backups_stopped: false } ) );

		await expect(
			screen.findByText( 'We are having trouble backing up your site' )
		).resolves.toBeInTheDocument();
	} );
} );

// Suppressing the takeover must not also suppress the *message*. Only the
// panel carried "your backups are failing" and its support link, so every
// case where the panel correctly stands down used to drop that too — which
// the veto widening above would have made worse, not better.
describe( 'Failing backups with the takeover suppressed', () => {
	it( 'still reports the failure when restore points are listed', async () => {
		mockEndpoints( { backups: [ UNUSABLE_BACKUP ], activity: [ activityEntry( 'cloud' ) ] } );

		render( <OverviewStage /> );

		// The list is kept...
		await expect(
			screen.findByRole( 'row', { name: /Backup complete/ } )
		).resolves.toBeInTheDocument();
		// ...and the reader is told anyway, with a way to get help.
		expect( screen.getByText( 'We are having trouble backing up your site.' ) ).toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: /Get in touch with us/ } ) ).toBeInTheDocument();
	} );

	it( 'still reports the failure when the activity request failed', async () => {
		mockEndpoints( { backups: [ UNUSABLE_BACKUP ], activityFails: true } );

		render( <OverviewStage /> );

		await expect(
			screen.findByText( 'We are having trouble backing up your site.' )
		).resolves.toBeInTheDocument();
	} );
} );

describe( 'Backup-state read failure', () => {
	// `/jetpack/v4/backups` answers a non-200 from WPCOM with a bare
	// `null` body, which WordPress serves as HTTP 200 — so the request
	// *resolves*, React Query records a success, and neither `error` nor
	// a retry ever fires. The state was computed and documented
	// ("we couldn't ask" must never be rendered as "you have none") and
	// then rendered nowhere at all.
	it( 'reports a null backups response instead of staying silent', async () => {
		mockEndpoints( { backups: null, activity: [ activityEntry( 'cloud' ) ] } );

		render( <OverviewStage /> );

		await expect(
			screen.findByText( "We couldn't check your site's backup status.", {
				ignore: '.a11y-speak-region, script, style',
			} )
		).resolves.toBeInTheDocument();
	} );

	it( 'leaves the activity list usable while the backup state is unreadable', async () => {
		mockEndpoints( { backups: null, activity: [ activityEntry( 'cloud' ) ] } );

		render( <OverviewStage /> );

		// The notice is a report, not a takeover: the restore points the
		// reader came for are still listed beside it. Both halves are
		// asserted — the row alone renders on trunk too, so without the
		// notice assertion this test would pass with the fix reverted.
		await expect(
			screen.findByRole( 'row', { name: /Backup complete/ } )
		).resolves.toBeInTheDocument();
		expect(
			screen.getByText( "We couldn't check your site's backup status.", {
				ignore: '.a11y-speak-region, script, style',
			} )
		).toBeInTheDocument();
	} );

	it( 'is heard together with a failed activity log, not cut off by it', async () => {
		mockEndpoints( { backups: null, activityFails: true } );

		render( <OverviewStage /> );

		// Both at once, in either order: each alone was in the region at some point on trunk.
		await expect(
			screen.findByText(
				/(?=.*We couldn't check your site's backup status\.)(?=.*We couldn't load your site's activity\.)/,
				{ selector: '#a11y-speak-assertive' }
			)
		).resolves.toBeInTheDocument();
	} );
} );

// Which guide "Learn more" opens depends on why the newest attempt failed. The status has to
// travel from `/jetpack/v4/backups` to the link unchanged, so this goes through the Overview.
describe( 'The Learn more link on failing backups', () => {
	const failed = ( status: string ) => ( { ...UNUSABLE_BACKUP, status, discarded: '0' } );

	beforeEach( () => {
		window.JP_CONNECTION_INITIAL_STATE = {
			...window.JP_CONNECTION_INITIAL_STATE,
			siteSuffix: 'example.wordpress.com',
		} as typeof window.JP_CONNECTION_INITIAL_STATE;
	} );

	it.each( [
		[ 'credential-error', 'jetpack-backup-credentials' ],
		[ 'http-only-error', 'jetpack-backup-credentials' ],
		[ 'not-accessible', 'jetpack-backup-site-unreachable' ],
		[ 'error', 'jetpack-backup-troubleshooting' ],
		[ 'a-status-wpcom-adds-later', 'jetpack-backup-troubleshooting' ],
	] )( 'follows a newest attempt of %s to %s', async ( status, slug ) => {
		const href = `https://jetpack.com/redirect/?source=${ slug }&site=example.wordpress.com`;

		// The panel takes the body over when no restore point is listed...
		mockEndpoints( { backups: [ failed( status ) ] } );
		const { unmount } = render( <OverviewStage /> );
		const panelLink = await screen.findByRole( 'link', { name: /^Learn more/ } );
		expect( panelLink ).toHaveAttribute( 'href', href );
		expect( panelLink ).toHaveAttribute( 'target', '_blank' );
		unmount();

		// ...and the banner stands in when restore points are listed.
		queryClient.clear();
		mockEndpoints( { backups: [ failed( status ) ], activity: [ activityEntry( 'cloud' ) ] } );
		render( <OverviewStage /> );
		await expect(
			screen.findByRole( 'row', { name: /Backup complete/ } )
		).resolves.toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: /^Learn more/ } ) ).toHaveAttribute( 'href', href );
	} );
} );
