import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
	containingBackup,
	fetchBackupsKnownThreats,
	fetchKnownThreats,
} from '../data/api/known-threats';
import { keys } from '../data/query-client';
import type { KnownThreats } from '../data/api/known-threats';

/**
 * Whether this site checks backups for known threats. Elsewhere the routes can only answer
 * `threats_unavailable`, so the queries stay idle.
 *
 * @return Whether the known-threats queries may run.
 */
function knownThreatsAvailable(): boolean {
	return window.JPBACKUP_DASHBOARD_STATE?.knownThreatsAvailable === true;
}

/**
 * The known Scan threats in a backup; `data` is null when they are unavailable.
 *
 * WordPress.com finds a backup's threats by its period, and a restore point's rewind id is
 * usually later than that (when the backup finished), so the period comes from the counts.
 * A backup older than the counts cover is asked for by its rewind id.
 *
 * A later read that fails keeps the threats already shown, so a warning never disappears.
 *
 * @param rewindId - The restore point's rewind id, in full.
 * @param enabled  - False to leave the query idle.
 * @return The threats, a refetch, and whether they are loading, which includes finding the backup.
 */
export function useKnownThreats( rewindId: string, enabled = true ) {
	const client = useQueryClient();
	const active = enabled && knownThreatsAvailable();
	const { data: backups, isPending: findingBackup } = useBackupsKnownThreats( { enabled } );
	const backupId = String( containingBackup( backups, rewindId )?.period ?? rewindId );
	const { data, refetch, isLoading } = useQuery( {
		queryKey: keys.knownThreats( backupId ),
		queryFn: async () =>
			( await fetchKnownThreats( backupId ) ) ??
			client.getQueryData< KnownThreats | null >( keys.knownThreats( backupId ) ) ??
			null,
		enabled: active && ! findingBackup,
	} );
	return { data, refetch, isLoading: isLoading || ( active && findingBackup ) };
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
