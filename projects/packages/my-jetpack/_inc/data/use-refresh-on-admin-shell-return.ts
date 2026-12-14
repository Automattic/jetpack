import { store as modulesStore } from '@automattic/jetpack-shared-stores';
import { useQueryClient } from '@tanstack/react-query';
import apiFetch from '@wordpress/api-fetch';
import { useRegistry } from '@wordpress/data';
import { useCallback, useRef } from 'react';
import { QUERY_KEY as MAIN_FEATURES_KEY } from '../components/my-jetpack-tab-panel/features/use-main-features';
import useAdminShellReturn from '../hooks/use-admin-shell-return';
import {
	QUERY_PRODUCT_BY_OWNERSHIP_KEY,
	QUERY_PRODUCT_KEY,
	REST_API_SITE_PRODUCTS_ENDPOINT,
} from './constants';
import { queueActivationRequest } from './queue-activation-request';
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
async function refreshProducts( queryClient: QueryClient ) {
	const before = queryClient.getQueryState( PRODUCTS_KEY );

	if ( ! before?.data || before.fetchStatus !== 'idle' ) {
		await queryClient.invalidateQueries( { queryKey: [ QUERY_PRODUCT_KEY ] } );
		return;
	}

	const read = ++productReads;
	const products = await apiFetch< Record< string, ProductSnakeCase > >( {
		path: REST_API_SITE_PRODUCTS_ENDPOINT,
	} );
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

/**
 * Read the site's modules, features and products again each time the admin shell shows My Jetpack again.
 *
 * Another dashboard may have switched a feature while My Jetpack stayed mounted, out of sight.
 */
export function useRefreshOnAdminShellReturn() {
	const queryClient = useQueryClient();
	const registry = useRegistry();
	// Returns made while one refresh waits in the queue share it.
	const queued = useRef( false );

	useAdminShellReturn(
		useCallback( () => {
			if ( queued.current ) {
				return;
			}
			queued.current = true;

			// Queued behind any switch still saving, so this read cannot answer with the site from before that switch.
			queueActivationRequest( () => {
				queued.current = false;
				queryClient.invalidateQueries( { queryKey: MAIN_FEATURES_KEY } );
				// A normal refetch retries a failed read, and reports it if it keeps failing.
				refreshProducts( queryClient ).catch( () =>
					queryClient.invalidateQueries( { queryKey: PRODUCTS_KEY } )
				);
				queryClient.invalidateQueries( { queryKey: [ QUERY_PRODUCT_BY_OWNERSHIP_KEY ] } );

				// A module list nothing has read yet is fetched fresh by its first reader.
				return registry.select( modulesStore ).hasFinishedResolution( 'getJetpackModules' )
					? registry.dispatch( modulesStore ).fetchModules()
					: Promise.resolve( true );
			} ).catch( () => {
				queued.current = false;
			} );
		}, [ queryClient, registry ] )
	);
}
