import { useQuery } from '@tanstack/react-query';
import {
	containingBackup,
	fetchBackupsKnownThreats,
	fetchKnownThreats,
} from '../data/api/known-threats';
import { keys } from '../data/query-client';
import { cachedBackupPeriod } from './use-activity-log';
import type { BackupsKnownThreats, KnownThreats } from '../data/api/known-threats';
import type { QueryClient } from '@tanstack/react-query';

/**
 * Whether this site checks backups for known threats. Elsewhere the routes can only answer
 * `threats_unavailable`, so the queries stay idle.
 *
 * @return Whether the known-threats queries may run.
 */
function knownThreatsAvailable(): boolean {
	return window.JPBACKUP_DASHBOARD_STATE?.knownThreatsAvailable === true;
}

const CLOCK_SKEW_MS = 10 * 60_000;

/**
 * The period of the backup a restore point is in, or null.
 *
 * Taken from the backup's own row when a loaded page of the log holds it. Otherwise it's the newest
 * backup at or before the restore point in the known-threat counts, which WordPress.com caches for a
 * few minutes, so a backup that just finished may be missing and the one before it named instead.
 *
 * Counts read before the restore point existed may not list its backup yet, so those are read again,
 * as are invalidated ones. The margin covers a browser clock ahead of WordPress.com's.
 *
 * @param client   - The query client.
 * @param rewindId - The restore point's rewind id, in full.
 * @return The backup's period, or null.
 */
async function findBackupPeriod( client: QueryClient, rewindId: string ): Promise< number | null > {
	const fromRow = cachedBackupPeriod( client, rewindId );
	if ( fromRow !== null ) {
		return fromRow;
	}
	const currentAfter = Number( rewindId ) * 1000 + CLOCK_SKEW_MS;
	const current = [ false, true ]
		.map( withCleanRewindId =>
			client.getQueryState< BackupsKnownThreats | null >(
				keys.backupsKnownThreats( withCleanRewindId )
			)
		)
		.find( state => state?.data && ! state.isInvalidated && state.dataUpdatedAt >= currentAfter );
	const data =
		current?.data ??
		( await client.fetchQuery( {
			queryKey: keys.backupsKnownThreats( false ),
			queryFn: () => fetchBackupsKnownThreats( false ),
			staleTime: 0,
		} ) );
	return containingBackup( data, rewindId )?.period ?? null;
}

/**
 * The known Scan threats in a restore point's backup; `data` is null when they are unavailable.
 *
 * A later read that fails keeps the threats already shown, so a warning never disappears.
 *
 * @param rewindId - The restore point's rewind id, in full.
 * @param enabled  - False to leave the query idle.
 * @return The known-threats query.
 */
export function useKnownThreats( rewindId: string, enabled = true ) {
	return useQuery( {
		queryKey: keys.knownThreats( rewindId ),
		queryFn: async ( { client } ) =>
			( await fetchKnownThreats( rewindId, () => findBackupPeriod( client, rewindId ) ) ) ??
			client.getQueryData< KnownThreats | null >( keys.knownThreats( rewindId ) ) ??
			null,
		enabled: enabled && knownThreatsAvailable(),
	} );
}

/**
 * Known-threat counts for the newest 100 backups; `data` is null when they are unavailable.
 *
 * @param options                   - Query options.
 * @param options.withCleanRewindId - Also name when the newest clean backup finished; only a warning that links to it needs this.
 * @param options.enabled           - False to leave the query idle.
 * @return The query.
 */
export function useBackupsKnownThreats( {
	withCleanRewindId = false,
	enabled = true,
}: { withCleanRewindId?: boolean; enabled?: boolean } = {} ) {
	return useQuery( {
		queryKey: keys.backupsKnownThreats( withCleanRewindId ),
		queryFn: () => fetchBackupsKnownThreats( withCleanRewindId ),
		staleTime: 5 * 60_000,
		enabled: enabled && knownThreatsAvailable(),
	} );
}
