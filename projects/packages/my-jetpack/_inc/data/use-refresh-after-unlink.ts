import { useQueryClient } from '@tanstack/react-query';
import { useCallback } from 'react';
import {
	QUERY_GET_JETPACK_MANAGE_DATA_KEY,
	QUERY_MAIN_FEATURES_KEY,
	QUERY_PRODUCT_BY_OWNERSHIP_KEY,
	QUERY_RED_BUBBLE_ALERTS_KEY,
} from './constants';
import { refreshProducts } from './refresh-products';

/**
 * Read again what the server works out from the user connection, after an unlink updated the connection store in place.
 *
 * Purchases are left alone: the site's token fetches them.
 *
 * @return A callback that marks those queries stale.
 */
export default function useRefreshAfterUnlink(): () => void {
	const queryClient = useQueryClient();

	return useCallback( () => {
		refreshProducts( queryClient );
		queryClient.invalidateQueries( { queryKey: [ QUERY_PRODUCT_BY_OWNERSHIP_KEY ] } );
		queryClient.invalidateQueries( { queryKey: [ QUERY_RED_BUBBLE_ALERTS_KEY ] } );
		queryClient.invalidateQueries( { queryKey: QUERY_MAIN_FEATURES_KEY } );
		// 'all', because the banner never refetches on mount and the header can unlink from another tab.
		queryClient.invalidateQueries( {
			queryKey: [ QUERY_GET_JETPACK_MANAGE_DATA_KEY ],
			refetchType: 'all',
		} );
	}, [ queryClient ] );
}
