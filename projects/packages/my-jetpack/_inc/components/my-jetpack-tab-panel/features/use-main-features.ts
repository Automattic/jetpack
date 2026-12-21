import { store as modulesStore } from '@automattic/jetpack-shared-stores';
import {
	useIsMutating,
	useMutation,
	useMutationState,
	useQuery,
	useQueryClient,
} from '@tanstack/react-query';
import apiFetch from '@wordpress/api-fetch';
import { useDispatch } from '@wordpress/data';
import { __, sprintf } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { useCallback, useMemo } from 'react';
import { QUERY_MAIN_FEATURES_KEY, QUERY_PRODUCT_BY_OWNERSHIP_KEY } from '../../../data/constants';
import { queueActivationRequest } from '../../../data/queue-activation-request';
import {
	clearRequestedSwitch,
	pluginSwitchKey,
	setRequestedSwitch,
	useRequestedSwitch,
} from '../../../data/requested-switch-state';
import { getMyJetpackWindowInitialState } from '../../../data/utils/get-my-jetpack-window-state';
import { getOfflineFeaturesSeed, isOfflineFeatures } from '../../../data/utils/offline-features';
import { syncPageStateWithFeatures } from '../../../data/utils/page-state-products';
import { setPendingSuccessNotice } from '../../../utils/pending-notice';
import { reloadPage } from '../../../utils/reload-page';
import type { QueryClient } from '@tanstack/react-query';

const EMPTY_STATE: MainFeaturesState = { jetpack: 'not-installed', features: [] };

/**
 * The state the page was rendered with, or an empty one.
 *
 * `getMyJetpackWindowInitialState()` answers `{}` for a key it does not have, which a
 * plugin carrying an older copy of this package would hand us.
 *
 * @return The state.
 */
function initialState(): MainFeaturesState {
	const state = isOfflineFeatures()
		? getOfflineFeaturesSeed()?.mainFeatures
		: getMyJetpackWindowInitialState( 'mainFeatures' );

	return state && Array.isArray( state.features ) ? state : EMPTY_STATE;
}

export type PluginAction = 'install' | 'activate' | 'deactivate';

/**
 * The Features tab's state: the Jetpack plugin's status and each feature.
 *
 * Seeded from the page and replaced wholesale by each plugin action's response, so it is
 * never fetched on its own.
 *
 * @return The state, and whether it is still the seed rather than a read of the site.
 */
export function useMainFeatures(): MainFeaturesState & { isPlaceholderData: boolean } {
	const { data, isError, isPlaceholderData } = useQuery( {
		queryKey: QUERY_MAIN_FEATURES_KEY,
		queryFn: () => apiFetch< MainFeaturesState >( { path: '/wpcom/v2/my-jetpack/site/features' } ),
		// The page's own copy renders the grid immediately; it is never cached, so a remount
		// reads the site again rather than restoring a snapshot the site has moved past.
		// Something switched elsewhere — More Features, the Plugins screen — is picked up
		// on the next mount rather than only on a full page load.
		placeholderData: initialState,
		staleTime: 30_000,
	} );

	// A failed read drops the placeholder, which would empty the grid and read as "this
	// site has no features". The page's own copy is stale but it is not nothing.
	// Memoized because `useFeatureStates` keys its own memo on this object.
	return useMemo(
		() => ( { ...( data ?? ( isError ? initialState() : EMPTY_STATE ) ), isPlaceholderData } ),
		[ data, isError, isPlaceholderData ]
	);
}

/**
 * The key every action on one plugin runs under, so the card and the modal share its progress and errors.
 *
 * @param plugin - The plugin's WordPress.org slug, or `jetpack`.
 * @return The mutation key.
 */
const pluginMutationKey = ( plugin: string ) => [ 'my-jetpack-feature-plugin', plugin ];

/**
 * Send one plugin action through the activation queue, holding the asked-for value meanwhile.
 *
 * The response carries the whole site, so it is written straight to the Features tab's state.
 * An install holds no value: it takes seconds and can fail, so the card says "Installing…"
 * rather than showing the feature on before it is there.
 *
 * @param queryClient - The query client holding that state.
 * @param plugin      - The plugin's WordPress.org slug, or `jetpack`.
 * @param action      - What to do with it.
 * @return The site's features after the action; rejects with the server's error.
 */
function requestPluginSwitch(
	queryClient: QueryClient,
	plugin: string,
	action: PluginAction
): Promise< MainFeaturesState > {
	const key = pluginSwitchKey( plugin );
	const token = action === 'install' ? null : setRequestedSwitch( key, action !== 'deactivate' );

	return queueActivationRequest( async () => {
		// A read still in flight would land after this request and overwrite what it returns. Cancelled
		// once this request's turn comes, because one queued ahead of it can start such a read.
		await queryClient.cancelQueries( { queryKey: QUERY_MAIN_FEATURES_KEY } );
		return apiFetch< MainFeaturesState >( {
			path: '/wpcom/v2/my-jetpack/site/features/plugin',
			method: 'POST',
			data: { plugin, action },
		} );
	} )
		.then( state => {
			queryClient.setQueryData( QUERY_MAIN_FEATURES_KEY, state );
			syncPageStateWithFeatures( state );
			return state;
		} )
		.finally( () => {
			if ( token !== null ) {
				clearRequestedSwitch( key, token );
			}
		} );
}

// What a plugin action asked for; `leavesPage` says the caller leaves or reloads the page itself once it succeeds.
type PluginRequest = { action: PluginAction; leavesPage: boolean };

/**
 * Install, activate or deactivate a plugin from the feature map.
 *
 * @param plugin - The plugin's WordPress.org slug, or `jetpack`.
 * @param name   - What to call it in the notice.
 * @return The handler, which resolves to whether the action succeeded, and whether a request is in flight.
 */
export function useFeaturePlugin( plugin: string, name: string ) {
	const queryClient = useQueryClient();
	const { createSuccessNotice, createErrorNotice } = useDispatch( noticesStore );
	const { fetchModules } = useDispatch( modulesStore );

	const mutationKey = pluginMutationKey( plugin );
	const { mutateAsync } = useMutation( {
		mutationKey,
		mutationFn: ( { action }: PluginRequest ) => requestPluginSwitch( queryClient, plugin, action ),
		onSuccess: async ( state, { action, leavesPage } ) => {
			// A product switches its Jetpack module along with its plugin, so the modules
			// store More Features reads from is now behind.
			if ( state.jetpack === 'active' && plugin !== 'jetpack' && ! leavesPage ) {
				await fetchModules();
			}

			const deactivated = sprintf(
				/* translators: %s is a plugin or feature name. */
				__( '%s deactivated.', 'jetpack-my-jetpack' ),
				name
			);
			const activated = sprintf(
				/* translators: %s is a plugin or feature name. */
				__( '%s is on.', 'jetpack-my-jetpack' ),
				name
			);
			const message = action === 'deactivate' ? deactivated : activated;

			// Jetpack's modules only load on the next request, so the page has to reload to
			// offer them, unless the caller leaves or reloads anyway; everything else updates in place.
			if ( plugin === 'jetpack' ) {
				setPendingSuccessNotice( message );
				if ( ! leavesPage ) {
					reloadPage();
				}
				return;
			}

			createSuccessNotice( message, { type: 'snackbar' } );
		},
		onError: async ( error: { message?: string }, { action } ) => {
			// A failed install is shown on the feature itself instead (see useInstallError).
			if ( action !== 'install' ) {
				// The route hands back what actually failed; a generic "try again" just invites the same click.
				createErrorNotice(
					error?.message ||
						sprintf(
							/* translators: %s is a plugin or feature name. */
							__( 'Could not change %s. Please try again.', 'jetpack-my-jetpack' ),
							name
						),
					{ type: 'snackbar' }
				);
			}

			// Read the site again: the plugin may have switched before whatever failed. The switch
			// stays busy until this lands.
			await queryClient.invalidateQueries( { queryKey: QUERY_MAIN_FEATURES_KEY } );
			if (
				queryClient.getQueryData< MainFeaturesState >( QUERY_MAIN_FEATURES_KEY )?.jetpack ===
				'active'
			) {
				await fetchModules();
			}
		},
		onSettled: () => {
			// Not awaited: the switch need not stay busy for it.
			queryClient.invalidateQueries( { queryKey: [ QUERY_PRODUCT_BY_OWNERSHIP_KEY ] } );
		},
	} );

	// Keyed by plugin rather than by component: the card's switch and the modal's button
	// are two mounts of the same action, and both have to look busy while either runs.
	// The asked-for value also covers a bulk switch, which skips this mutation.
	const isAsked = useRequestedSwitch( pluginSwitchKey( plugin ) ) !== null;
	const isBusy = useIsMutating( { mutationKey } ) > 0 || isAsked;
	// Use the promise because installation can unmount the Install button; mutation callbacks
	// passed by that button would not run.
	const run = useCallback(
		( action: PluginAction, { leavesPage = false } = {} ): Promise< boolean > =>
			mutateAsync( { action, leavesPage } ).then(
				() => true,
				() => false
			),
		[ mutateAsync ]
	);

	return { run, isBusy };
}

/**
 * Why the last install of a plugin failed, until it is tried again.
 *
 * @param plugin - The plugin's WordPress.org slug, or `jetpack`.
 * @return The server's message, or null when the last attempt did not fail.
 */
export function useInstallError( plugin: string ): string | null {
	const attempts = useMutationState( {
		filters: { mutationKey: pluginMutationKey( plugin ) },
		select: mutation => mutation.state,
	} );
	const last = attempts[ attempts.length - 1 ];

	if ( last?.status !== 'error' || ( last.variables as PluginRequest )?.action !== 'install' ) {
		return null;
	}

	return (
		( last.error as { message?: string } | null )?.message ||
		__( 'The plugin could not be installed. Please try again.', 'jetpack-my-jetpack' )
	);
}
