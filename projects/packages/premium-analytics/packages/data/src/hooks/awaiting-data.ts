type PlaceholderAwareQuery = {
	isPending: boolean;
	isPlaceholderData: boolean;
	isFetching: boolean;
	isPaused: boolean;
};

/**
 * Whether nothing on screen answers the current params and a fetch for them is
 * coming — what widgets gate their skeleton on.
 *
 * `isLoading` misses a range change shown over `placeholderData` and a fetch
 * paused offline, while `isFetching` is equally true when revalidating unchanged
 * params, whose numbers on screen are still right (WOOA7S-1934). A query the
 * widget switched off is idle, so it never pins the skeleton.
 */
export function isAwaitingData( query: PlaceholderAwareQuery ): boolean {
	return ( query.isPending || query.isPlaceholderData ) && ( query.isFetching || query.isPaused );
}

/**
 * `isAwaitingData` folded into a result's own `isLoading`, so hooks hand widgets
 * one flag.
 *
 * Spreading forfeits React Query's tracked-property optimization — every key
 * reads as tracked, so callers re-render on fields they never use. Cheap next
 * to a fetch.
 */
export function withAwaitedDataLoading< TQuery extends PlaceholderAwareQuery >(
	query: TQuery
): TQuery {
	return { ...query, isLoading: isAwaitingData( query ) };
}
