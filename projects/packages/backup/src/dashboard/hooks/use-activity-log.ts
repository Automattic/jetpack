import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query';
import { useCallback, useMemo, useRef } from '@wordpress/element';
import {
	fetchActivityLog,
	type ActivitySortOrder,
	type WpcomActivityEntry,
	type WpcomActivityLogResponse,
} from '../data/api/activity-log';
import { normalizeActivityLog } from '../data/normalize/activity-log';
import { findRestoreRow, isRestoreRowId, mergeRestoreRows } from '../data/normalize/restores';
import { keys } from '../data/query-client';
import { isValidRewindId } from '../types/rewind-id';
import { useCanQueryWpcom } from './use-connection';
import { useRecentRestores } from './use-recent-restores';
import { useStickyError } from './use-sticky-error';
import type { ActivityItem } from '../types/activity';
import type { QueryClient } from '@tanstack/react-query';

type Args = {
	page: number;
	pageSize: number;
	sortOrder: ActivitySortOrder;
};

type Result = {
	items: ActivityItem[];
	totalItems: number;
	/**
	 * Null until the feed has answered, then kept even if a later page fails:
	 * DataViews leaves the page alone while the total is unknown, but clamps it to 1 when
	 * handed a fallback count.
	 */
	totalPages: number | null;
	isLoading: boolean;
	/**
	 * True while a refetch is in flight. Distinct from `isLoading`, which
	 * React Query defines as `isPending && isFetching` — a query in the
	 * error state is never pending, so `isLoading` stays false for the
	 * whole duration of a retry.
	 */
	isFetching: boolean;
	/**
	 * True while `keepPreviousData` is standing in for a key that has not
	 * answered yet — so it separates a page or sort change, which the reader
	 * asked for, from a background refetch, which they did not.
	 */
	isPlaceholderData: boolean;
	/**
	 * True when React Query parked the request instead of sending it, which
	 * `networkMode: 'online'` does for an offline browser. Neither fetching nor
	 * errored — so callers that read an absence as an answer need this to tell
	 * "nothing there" from "never asked".
	 */
	isPaused: boolean;
	error: Error | null;
	refetch: () => void;
};

/**
 * Default per-page size for the rewindable activity list. Mirrors
 * `ActivityList`'s `DEFAULT_PER_PAGE` so the default-selection lookup
 * (`useDefaultBackupRewindId`) shares a cache entry with the list's
 * first fetch when the user hasn't changed the per-page setting.
 */
export const ACTIVITY_LOG_DEFAULT_PER_PAGE = 10;

/** The order the list starts in, and the only one where the first backup row is the newest. */
export const ACTIVITY_LOG_NEWEST_FIRST: ActivitySortOrder = 'desc';

/**
 * Shared `useQuery` for a single page of the rewindable activity log.
 *
 * `keepPreviousData` keeps the previous page visible while the next
 * page's request is in flight — DataViews' pagination feels smooth
 * instead of flashing a spinner over the list on every page change.
 *
 * Every consumer mounts inside `<Gates>`, so `enabled` is the backstop for a future
 * one that does not: without a user-level WPCOM connection the bridge only 403s.
 *
 * WPCOM sorts the whole result set server-side, so `sortOrder` is part of the
 * cache key rather than something applied to the page after it arrives.
 *
 * @param page      - 1-indexed page number.
 * @param pageSize  - Items per page.
 * @param sortOrder - Sort direction.
 * @return The page query.
 */
function useActivityPageQuery( page: number, pageSize: number, sortOrder: ActivitySortOrder ) {
	const enabled = useCanQueryWpcom();
	return useQuery( {
		queryKey: keys.activityLogPage( page, pageSize, sortOrder ),
		queryFn: () => fetchActivityLog( { page, number: pageSize, sort_order: sortOrder } ),
		placeholderData: keepPreviousData,
		enabled,
	} );
}

/**
 * React Query hook returning a single server-paginated page of the
 * site's rewindable activity log.
 *
 * Mirrors the trunk `jetpack-activity-log` package's pattern: WPCOM
 * does the paging, `totalItems` / `totalPages` come back in the
 * envelope, and DataViews owns the footer.
 *
 * The site's restores are folded in on top of that; see `ActivityKind`.
 *
 * @param args           - Query args.
 * @param args.page      - 1-indexed page number.
 * @param args.pageSize  - Items per page.
 * @param args.sortOrder - Sort direction, from the list's Order control.
 * @return Items, total items, total pages, loading, paused, error, refetch.
 */
export function useActivityLog( { page, pageSize, sortOrder }: Args ): Result {
	const query = useActivityPageQuery( page, pageSize, sortOrder );
	const restores = useRecentRestores( useCanQueryWpcom() );
	const { refetch } = query;
	// Held across the retry: React Query rewinds this query to `pending`
	// when it refetches after a failure, so without this the reason
	// disappears the moment the reader clicks the retry button.
	const error = useStickyError( query.error, query.isFetching );

	const entries = useMemo(
		() => normalizeActivityLog( query.data?.current?.orderedItems ),
		[ query.data ]
	);

	// The server's own count, not the merged one: restore rows land on a single
	// page, so counting them would misreport how many pages there are.
	const answer = query.data && {
		totalItems: query.data.totalItems ?? entries.length,
		totalPages: query.data.totalPages ?? Math.max( 1, Math.ceil( entries.length / pageSize ) ),
	};
	// A failed page has no count of its own, and DataViews hides its pager at zero items,
	// which strands the reader there. Overview keeps the page-1 query mounted, so it
	// covers a hook that never saw an answer.
	const queryClient = useQueryClient();
	const firstPage = queryClient.getQueryData< WpcomActivityLogResponse >(
		keys.activityLogPage( 1, ACTIVITY_LOG_DEFAULT_PER_PAGE, ACTIVITY_LOG_NEWEST_FIRST )
	);
	const lastAnswer = useRef< ( NonNullable< typeof answer > & { pageSize: number } ) | null >(
		null
	);
	if ( answer && ! query.isPlaceholderData ) {
		lastAnswer.current = { ...answer, pageSize };
	}
	const known =
		lastAnswer.current ??
		( firstPage?.totalItems !== undefined && firstPage.totalPages !== undefined
			? { ...firstPage, pageSize: ACTIVITY_LOG_DEFAULT_PER_PAGE }
			: null );
	const totalItems = known?.totalItems ?? 0;
	// Recounted when the page size changed since the answer, or a failed per-page change keeps the old count.
	const recount = known && known.pageSize !== pageSize;
	const knownPages = recount
		? Math.max( 1, Math.ceil( known.totalItems / pageSize ) )
		: known?.totalPages;
	const totalPages = answer?.totalPages ?? knownPages ?? null;

	// A retry has no rows of its own: `keepPreviousData` would stand in the last page's.
	const showsPlaceholder = query.isPlaceholderData && error !== null;
	// Only once the feed has answered: a failed page holds no rows, and merged
	// restores would fill it, hiding the failure the list's `empty` slot reports.
	const items = useMemo( () => {
		if ( showsPlaceholder ) {
			return [];
		}
		return query.isSuccess && totalPages !== null
			? mergeRestoreRows( entries, restores.data, { page, totalPages, sortOrder } )
			: entries;
	}, [ showsPlaceholder, query.isSuccess, entries, restores.data, page, totalPages, sortOrder ] );

	// Wrapped so callers can hand it straight to `onClick` without
	// returning a floating promise from the event handler.
	const retry = useCallback( () => {
		refetch();
	}, [ refetch ] );

	return {
		items,
		totalItems,
		totalPages,
		isLoading: query.isLoading,
		isFetching: query.isFetching,
		isPlaceholderData: query.isPlaceholderData,
		isPaused: query.isPaused,
		error,
		refetch: retry,
	};
}

/**
 * Look up a single activity item from the currently-loaded page of
 * rewindable activity, falling through to any other cached pages of
 * the same family if not found.
 *
 * A clicked row is always in the rendered page; the cache scan covers the two
 * selections that are not clicks — a bookmarked `?selected=` on a page nothing
 * has loaded, and the newest-backup default pinned by the hook below.
 *
 * A backup the loaded pages don't hold is fetched on its own, by the few seconds
 * around its rewind id, so `hasAnswered` with a null item means it doesn't exist.
 * For any other id it means only that no loaded page holds it.
 *
 * @param id        - Selection id: `rewindId` for backup items, `activity_id` otherwise.
 * @param page      - The page currently shown in the list.
 * @param pageSize  - The per-page setting currently shown in the list.
 * @param sortOrder - The sort direction currently shown in the list.
 * @return The matching item or null, whether the lookup has answered, its failure if it did, and whether it is fetching now (false when paused or disabled).
 */
export function useActivityById(
	id: string | null,
	page: number,
	pageSize: number,
	sortOrder: ActivitySortOrder
): {
	item: ActivityItem | null;
	hasAnswered: boolean;
	error: Error | null;
	isFetching: boolean;
	retryLookup?: () => void;
} {
	// Follows the list's `sortOrder`: it is part of the cache key, so pinning it
	// here would open a second query for rows already on screen.
	const query = useActivityPageQuery( page, pageSize, sortOrder );
	const canQuery = useCanQueryWpcom();
	const restores = useRecentRestores( canQuery );
	const queryClient = useQueryClient();
	// A merged restore row is never in the feed, so its id is answered by the
	// collection instead — including which query decides `hasAnswered`.
	const isRestore = id !== null && isRestoreRowId( id );

	const loadedItem = useMemo( () => {
		if ( ! id ) {
			return null;
		}
		if ( isRestore ) {
			return findRestoreRow( restores.data, id );
		}
		const found = findById( query.data?.current?.orderedItems, id );
		if ( found ) {
			return found;
		}
		// Fall through: scan any other cached pages of the rewindable
		// family for the id (e.g. the user paginated away from the
		// page that originally loaded their selection).
		const cached = queryClient.getQueriesData< WpcomActivityLogResponse >( {
			queryKey: keys.activityLogRoot(),
		} );
		for ( const [ , data ] of cached ) {
			const hit = findById( data?.current?.orderedItems, id );
			if ( hit ) {
				return hit;
			}
		}
		return null;
		// `queryClient` is stable; the cache scan re-runs whenever the
		// active page query resolves (covered by `query.data`).
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ id, isRestore, restores.data, query.data ] );

	const searchesAround =
		canQuery && id !== null && isValidRewindId( id ) && query.isSuccess && ! loadedItem;
	const around = useQuery( {
		queryKey: keys.activityLogAround( id ?? '' ),
		queryFn: () => fetchActivityAroundBackup( id as string ),
		enabled: searchesAround,
		// A finished backup's row never changes.
		staleTime: Infinity,
	} );
	const lookupError = useStickyError( around.error, around.isFetching );
	const { refetch: refetchAround } = around;
	const retryLookup = useCallback( () => {
		refetchAround();
	}, [ refetchAround ] );

	if ( searchesAround ) {
		return {
			item: findById( around.data?.current?.orderedItems, id as string ),
			hasAnswered: around.isSuccess,
			error: lookupError,
			isFetching: around.isFetching,
			retryLookup,
		};
	}
	return {
		item: loadedItem,
		hasAnswered: isRestore ? restores.isSuccess : query.isSuccess,
		error: isRestore ? restores.error : query.error,
		isFetching: isRestore ? restores.isFetching : query.isFetching,
	};
}

// The window is a few seconds wide, so a backup's row is on its first page or two. More pages
// mean WordPress.com ignored the window (it only honours it with the full activity log), and
// paging through the whole log one request at a time would never end well.
const MAX_PAGES_AROUND_BACKUP = 3;

/**
 * Search the window's pages, up to `MAX_PAGES_AROUND_BACKUP`, before declaring a backup absent.
 *
 * @param rewindId - The backup to find.
 * @return The matching page, or the last page searched when no match exists.
 */
async function fetchActivityAroundBackup( rewindId: string ): Promise< WpcomActivityLogResponse > {
	const args = aroundRewindId( rewindId );
	let page = 1;
	let response: WpcomActivityLogResponse;
	do {
		response = await fetchActivityLog( { ...args, page } );
		if ( findById( response.current?.orderedItems, rewindId ) ) {
			return response;
		}
		page++;
	} while ( page <= Math.min( response.totalPages ?? 1, MAX_PAGES_AROUND_BACKUP ) );
	return response;
}

/**
 * The query for the log around one backup: its "Backup complete" row is stamped with its rewind id.
 *
 * @param rewindId - A rewind id that has passed `isValidRewindId`.
 * @return Fetch args for a narrow, oldest-first window.
 */
function aroundRewindId( rewindId: string ) {
	const seconds = Number.parseInt( rewindId, 10 );
	const iso = ( at: number ) => new Date( at * 1000 ).toISOString().replace( '.000Z', 'Z' );
	return {
		after: iso( seconds - 1 ),
		before: iso( seconds + 2 ),
		sort_order: 'asc' as const,
		number: 10,
	};
}

/**
 * Returns the newest backup row in the first page of rewindable
 * activity, or null when the cache isn't populated or holds no backup
 * rows. Reactive: subscribes via `useQuery`, so Overview's first-load
 * default selection reconciles to the newest backup the moment the
 * page-1 fetch resolves.
 *
 * Always page 1, newest-first, whatever the list is showing: inheriting an
 * ascending sort would preselect the *oldest* restore point behind the Restore
 * button. The cost is that an ascending list highlights no row, since the
 * selection is off-screen; `useActivityById` still resolves it from the cache.
 *
 * @return The newest backup item's rewindId, or null.
 */
export function useDefaultBackupRewindId(): string | null {
	const query = useActivityPageQuery( 1, ACTIVITY_LOG_DEFAULT_PER_PAGE, ACTIVITY_LOG_NEWEST_FIRST );
	return useMemo( () => {
		const items = normalizeActivityLog( query.data?.current?.orderedItems );
		for ( const item of items ) {
			if ( item.kind === 'backup' ) {
				return item.rewindId;
			}
		}
		return null;
	}, [ query.data ] );
}

/**
 * Whether the newest page of rewindable activity holds any backup row,
 * and whether that is known yet.
 *
 * Shares the pinned page-1 query with `useDefaultBackupRewindId`, so it costs
 * no extra request. Pinned because it gates the first-run takeover: read off
 * the list's own page, paginating away would claim the site has no backups.
 *
 * This is a second, independent opinion on "does this site have a
 * restore point". `/jetpack/v4/backups` only reports VaultPress's most
 * recent handful of rows, and scan-only rows are filtered out of that
 * window — so it can say "nothing usable" for a site that still has
 * perfectly good restore points a little further back. The activity log
 * is paginated over the full retention window and does not have that
 * blind spot.
 *
 * `isError` and `isPaused` are reported separately from `isLoading`
 * because callers must treat all three the same way and React Query does
 * not. A query that failed, and a first read parked because the browser is
 * offline, are both not loading and hold no rows, so `hasRestorePoints` comes back a
 * confident `false` for a question that was never actually answered —
 * which is indistinguishable, to a caller reading only the first two
 * values, from a site that genuinely has no restore points.
 *
 * @return Whether a restore point is visible, whether the answer has loaded, and whether asking failed or was parked.
 */
export function useHasRestorePoints(): {
	hasRestorePoints: boolean;
	isLoading: boolean;
	isError: boolean;
	isPaused: boolean;
} {
	const query = useActivityPageQuery( 1, ACTIVITY_LOG_DEFAULT_PER_PAGE, ACTIVITY_LOG_NEWEST_FIRST );
	const hasRestorePoints = useMemo(
		() =>
			normalizeActivityLog( query.data?.current?.orderedItems ).some(
				item => item.kind === 'backup'
			),
		[ query.data ]
	);
	return {
		hasRestorePoints,
		isLoading: query.isLoading,
		isError: query.isError,
		// `isPending` too: a parked *refetch* still holds its rows, and reporting
		// that as unanswered would pull the first-run panel off a genuinely empty site.
		isPaused: query.isPending && query.isPaused,
	};
}

/**
 * The period of a backup whose row any loaded page of the log holds, or null.
 *
 * @param queryClient - The query client.
 * @param rewindId    - The backup's rewind id.
 * @return The row's `backupPeriod`, or null when no loaded row has one.
 */
export function cachedBackupPeriod( queryClient: QueryClient, rewindId: string ): number | null {
	const cached = queryClient.getQueriesData< WpcomActivityLogResponse >( {
		queryKey: keys.activityLogRoot(),
	} );
	for ( const [ , data ] of cached ) {
		const item = findById( data?.current?.orderedItems, rewindId );
		if ( item?.kind === 'backup' && item.backupPeriod !== null ) {
			return item.backupPeriod;
		}
	}
	return null;
}

/**
 * Scan a raw WPCOM `orderedItems` array for a row matching the given
 * selection id. Backup rows are addressed by `rewindId`, others by
 * `activity_id` — `normalizeActivityLog` is run on the matched slice
 * so the caller gets the same `ActivityItem` shape the rest of the
 * UI consumes.
 *
 * @param entries - Raw WPCOM entries to scan, or undefined.
 * @param id      - Selection id to match.
 * @return The matching activity item, or null.
 */
function findById( entries: WpcomActivityEntry[] | undefined, id: string ): ActivityItem | null {
	if ( ! entries ) {
		return null;
	}
	const normalized = normalizeActivityLog( entries );
	return (
		normalized.find( item => ( item.kind === 'backup' ? item.rewindId === id : item.id === id ) ) ??
		null
	);
}
