import { store as modulesStore } from '@automattic/jetpack-shared-stores';
import { useQueryClient } from '@tanstack/react-query';
import { useRegistry } from '@wordpress/data';
import { useCallback, useRef } from 'react';
import useAdminShellReturn from '../hooks/use-admin-shell-return';
import { QUERY_MAIN_FEATURES_KEY, QUERY_PRODUCT_BY_OWNERSHIP_KEY } from './constants';
import { queueActivationRequest } from './queue-activation-request';
import { refreshProducts } from './refresh-products';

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
				queryClient.invalidateQueries( { queryKey: QUERY_MAIN_FEATURES_KEY } );
				refreshProducts( queryClient );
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
