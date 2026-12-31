/**
 * External dependencies
 */
import { useQuery } from '@tanstack/react-query';
/**
 * Internal dependencies
 */
import { fetchTrackFileNamesForGuid } from '../../lib/video-tracks';

const NO_FILE_NAMES: Record< string, string > = {};

/**
 * Loads the names of the files people uploaded as a video's tracks. The list
 * works without them, so a failed request shows nothing.
 *
 * @param args        - Hook arguments.
 * @param args.guid   - VideoPress GUID.
 * @param args.isOpen - Whether the modal is open.
 * @return The file names by the `src` of their track, and a function that loads them again.
 */
export function useTrackFileNames( { guid, isOpen }: { guid: string; isOpen: boolean } ) {
	const { data, refetch } = useQuery( {
		queryKey: [ 'videopress', 'track-file-names', guid ],
		queryFn: () => fetchTrackFileNamesForGuid( guid ),
		enabled: isOpen && !! guid,
		retry: false,
	} );

	return { fileNames: data ?? NO_FILE_NAMES, refetchFileNames: refetch };
}
