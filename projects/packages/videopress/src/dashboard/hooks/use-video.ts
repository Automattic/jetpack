import { isSimpleSite } from '@automattic/jetpack-script-data';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import apiFetch from '@wordpress/api-fetch';
import { useCallback, useRef } from '@wordpress/element';
import { addQueryArgs } from '@wordpress/url';
import { API_MEDIA_ITEM_FIELDS, toLibraryItem } from '../utils/library-item';
import { nextProcessingPoll } from '../utils/processing-poll';
import { LIBRARY_ITEM_QUERY_SEGMENT, LIBRARY_QUERY_KEY } from './use-library';
import type { LibraryItem } from '../types/library';
import type { ApiMediaItem } from '../utils/library-item';
import type { ProcessingPollAnchor } from '../utils/processing-poll';

/**
 * Whether a value is an attachment ID: a positive integer.
 *
 * @param id - The value to check.
 * @return True for a positive integer.
 */
const isMediaId = ( id: unknown ): boolean =>
	( typeof id === 'number' || typeof id === 'string' ) && /^[1-9]\d*$/.test( String( id ) );

/**
 * Build the REST path of a media item.
 *
 * @param  id - The attachment ID.
 * @return The path.
 * @throws {Error} When the ID is not a positive integer.
 */
function getMediaPath( id: number | string ): string {
	if ( ! isMediaId( id ) ) {
		throw new Error( 'Invalid media ID.' );
	}

	return `/wp/v2/media/${ encodeURIComponent( id ) }`;
}

/**
 * Fetch and cache a single VideoPress media item from /wp/v2/media/{id}.
 *
 * Maps the response with the same toLibraryItem the library list uses, so the
 * detail view and the grid can never disagree about an item's shape.
 *
 * @param id                          - The attachment ID. Empty loads nothing; any other value
 *                                    that isn't a positive integer fails without a request.
 * @param options                     - Query options.
 * @param options.poll                - Poll attachment metadata while processing.
 * @param options.pollForRegistration - Also poll a newly uploaded attachment until it gains a GUID.
 * @return An object with the video item, loading/error state, and the raw error.
 */
export function useVideo(
	id: number | string,
	{
		poll = true,
		pollForRegistration = false,
	}: { poll?: boolean; pollForRegistration?: boolean } = {}
) {
	// VIDP-298 poll-cap anchor — same machinery as useLibrary, over one item.
	const processingStartRef = useRef< ProcessingPollAnchor | null >( null );
	const isValidId = isMediaId( id );

	const query = useQuery< LibraryItem >( {
		queryKey: [ LIBRARY_QUERY_KEY, LIBRARY_ITEM_QUERY_SEGMENT, String( id ) ],
		// getMediaPath() checks the ID again: refetch() runs even while the query is disabled.
		queryFn: async () => {
			const raw = await apiFetch< ApiMediaItem >( {
				path: addQueryArgs( getMediaPath( id ), { _fields: API_MEDIA_ITEM_FIELDS } ),
			} );
			return toLibraryItem( raw, isSimpleSite() );
		},
		enabled: isValidId,
		// Ordinary uploads need metadata polling; edit jobs refresh it when they finish.
		refetchInterval: q => {
			const { anchor, interval } = nextProcessingPoll(
				processingStartRef.current,
				poll &&
					( q.state.data?.isProcessing ||
						( pollForRegistration && q.state.data?.type === 'local' ) )
					? [ String( id ) ]
					: [],
				Date.now()
			);
			processingStartRef.current = anchor;
			return interval;
		},
		// Recovery path once the cap has fired: a longer-than-cap transcode
		// flips to ready on the next tab focus (globally this is disabled).
		refetchOnWindowFocus: q =>
			poll &&
			( q.state.data?.isProcessing || ( pollForRegistration && q.state.data?.type === 'local' ) )
				? 'always'
				: false,
	} );

	return {
		video: query.data,
		isLoading: query.isLoading,
		isError: query.isError || ( Boolean( id ) && ! isValidId ),
		error: query.error,
		refetch: query.refetch,
	};
}

/**
 * Returns a callback that invalidates a single video's cached query so the next
 * read refetches it. Lets any component refresh a video after mutating it
 * out-of-band (e.g. the caption manager) without threading `refetch` through props.
 *
 * @return A function that invalidates the cache for the given media ID.
 */
export function useInvalidateVideo() {
	const client = useQueryClient();
	return useCallback(
		( id: number | string ) =>
			client.invalidateQueries( {
				queryKey: [ LIBRARY_QUERY_KEY, LIBRARY_ITEM_QUERY_SEGMENT, String( id ) ],
			} ),
		[ client ]
	);
}
