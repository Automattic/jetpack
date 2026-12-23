import apiFetch from '@wordpress/api-fetch';
import { QUERY_PRODUCT_KEY, REST_API_SITE_PRODUCTS_ENDPOINT } from './constants';
import { getSimpleQueryKey } from './use-simple-query';
import type { ProductSnakeCase } from './types';
import type { QueryClient } from '@tanstack/react-query';

const PRODUCTS_KEY = getSimpleQueryKey( {
	name: QUERY_PRODUCT_KEY,
	query: { path: REST_API_SITE_PRODUCTS_ENDPOINT },
} );
let productReads = 0;

/**
 * Read the products again without a refetch, which would show every Overview action as busy meanwhile.
 *
 * @param queryClient - The query client holding the products.
 */
export async function refreshProducts( queryClient: QueryClient ) {
	const before = queryClient.getQueryState( PRODUCTS_KEY );

	if ( ! before?.data || before.fetchStatus !== 'idle' ) {
		await queryClient.invalidateQueries( { queryKey: [ QUERY_PRODUCT_KEY ] } );
		return;
	}

	const read = ++productReads;
	let products: Record< string, ProductSnakeCase >;
	try {
		products = await apiFetch( { path: REST_API_SITE_PRODUCTS_ENDPOINT } );
	} catch {
		// A normal refetch retries a failed read.
		await queryClient.invalidateQueries( { queryKey: PRODUCTS_KEY } );
		return;
	}
	const now = queryClient.getQueryState( PRODUCTS_KEY );

	// A later return, or a refetch started meanwhile such as after an activation, has the newer answer.
	if (
		read === productReads &&
		now?.fetchStatus === 'idle' &&
		now.dataUpdatedAt === before.dataUpdatedAt
	) {
		queryClient.setQueryData( PRODUCTS_KEY, products );
	}
}
