import { store as modulesStore } from '@automattic/jetpack-shared-stores';
import { useQueryClient } from '@tanstack/react-query';
import { useRegistry } from '@wordpress/data';
import { useCallback } from 'react';
import { QUERY_KEY as MAIN_FEATURES_KEY } from '../components/my-jetpack-tab-panel/features/use-main-features';
import useAdminShellReturn from '../hooks/use-admin-shell-return';
import { QUERY_PRODUCT_BY_OWNERSHIP_KEY, QUERY_PRODUCT_KEY } from './constants';
import { queueActivationRequest } from './queue-activation-request';

/**
 * Read the site's modules, features and products again each time the admin shell shows My Jetpack again.
 *
 * Another dashboard may have switched a feature while My Jetpack stayed mounted, out of sight.
 */
export function useRefreshOnAdminShellReturn() {
	const queryClient = useQueryClient();
	const registry = useRegistry();

	useAdminShellReturn(
		useCallback( () => {
			// Queued behind any switch still saving, so this read cannot land before that switch's own and roll it back.
			queueActivationRequest( () =>
				Promise.all( [
					registry.select( modulesStore ).hasFinishedResolution( 'getJetpackModules' ) &&
						registry.dispatch( modulesStore ).fetchModules(),
					queryClient.invalidateQueries( { queryKey: MAIN_FEATURES_KEY } ),
					queryClient.invalidateQueries( { queryKey: [ QUERY_PRODUCT_KEY ] } ),
					queryClient.invalidateQueries( { queryKey: [ QUERY_PRODUCT_BY_OWNERSHIP_KEY ] } ),
				] )
			).catch( () => {} );
		}, [ queryClient, registry ] )
	);
}
