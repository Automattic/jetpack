import { store as modulesStore } from '@automattic/jetpack-shared-stores';
import { useQueryClient } from '@tanstack/react-query';
import apiFetch from '@wordpress/api-fetch';
import { useDispatch } from '@wordpress/data';
import { __, _n, sprintf } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { useCallback, useState } from 'react';
import { QUERY_MAIN_FEATURES_KEY, QUERY_PRODUCT_BY_OWNERSHIP_KEY } from '../../../data/constants';
import { hasPlainSwitch } from '../../../data/module-switch';
import { queueActivationRequest } from '../../../data/queue-activation-request';
import {
	clearRequestedSwitch,
	moduleSwitchKey,
	pluginSwitchKey,
	setRequestedSwitch,
} from '../../../data/requested-switch-state';
import { syncPageStateWithFeatures } from '../../../data/utils/page-state-products';
import { getModuleStatus } from './module-availability';
import type { FeatureState } from './feature-state';

type BulkFailure = { type: 'module' | 'plugin'; slug: string; message: string };

type BulkResponse = { state: MainFeaturesState; failed: BulkFailure[] };

/**
 * Whether a feature's switch can be flipped as part of a bulk action.
 *
 * Only the plain switches qualify: installs, and modules whose card offers something
 * other than a switch, need the feature's own control.
 *
 * @param state - The feature's live state.
 * @return Whether the feature can be switched in bulk.
 */
export function isBulkSwitchable( state: FeatureState ): boolean {
	// A feature waiting for an account connects one from its own control, which a batch cannot do.
	if ( state.pending || state.isSwitching || state.accountNeeded ) {
		return false;
	}

	const { control } = state;

	if ( control.kind === 'module' ) {
		return hasPlainSwitch( control.module ) && getModuleStatus( control.module ).isAvailable;
	}

	return control.kind === 'plugin' && ! control.override;
}

/**
 * What a feature is switched by, as the bulk route names it.
 *
 * @param state - The feature's live state.
 * @return The kind of switch and its slug.
 */
function getSwitch( state: FeatureState ): { type: 'module' | 'plugin'; slug: string } {
	const { control } = state;

	return control.kind === 'module'
		? { type: 'module', slug: control.module.module }
		: { type: 'plugin', slug: control.kind === 'plugin' ? control.plugin : '' };
}

/**
 * Which plugins a bulk Deactivate left off, leaving out any that share their feature's name.
 *
 * Read from the returned state, not the failures: a plugin goes off before its module, which can still fail.
 *
 * @param targets - The features sent.
 * @param state   - The site's features after the batch.
 * @return The plugins' names.
 */
function getDeactivatedPlugins( targets: FeatureState[], state: MainFeaturesState ): string[] {
	return targets
		.filter(
			( { control, feature } ) =>
				control.kind === 'plugin' &&
				feature.plugin_name &&
				feature.plugin_name !== feature.name &&
				state.features.some( item => item.slug === feature.slug && item.plugin_status !== 'active' )
		)
		.map( ( { feature } ) => feature.plugin_name );
}

/** What a bulk run came back with, counted against what it actually sent. */
export type BulkOutcome = {
	// Rows already in the asked-for state are dropped before the request, so this is not
	// how many were selected.
	attempted: number;
	failed: string[];
};

/**
 * Switch many features on or off at once, in one request, with one notice for the lot.
 *
 * @return The handler, which resolves to what the run attempted and what failed, and whether a bulk switch is running.
 */
export function useBulkFeatureSwitch() {
	const queryClient = useQueryClient();
	const { fetchModules } = useDispatch( modulesStore );
	const { createSuccessNotice, createErrorNotice } = useDispatch( noticesStore );
	const [ isRunning, setIsRunning ] = useState( false );

	const run = useCallback(
		async ( states: FeatureState[], active: boolean ): Promise< BulkOutcome > => {
			const targets = states.filter(
				state => isBulkSwitchable( state ) && ( state.status === 'active' ) !== active
			);

			if ( ! targets.length ) {
				return { attempted: 0, failed: [] };
			}

			const switches = targets.map( getSwitch );
			const slugsOf = ( type: BulkFailure[ 'type' ] ) =>
				switches.filter( item => item.type === type ).map( item => item.slug );

			// Every row takes the asked-for value at once, and keeps it until the whole batch
			// has landed, so the batch reads as one change rather than one feature at a time.
			const held = switches.map( ( { type, slug } ) => {
				const key = type === 'module' ? moduleSwitchKey( slug ) : pluginSwitchKey( slug );
				return { key, token: setRequestedSwitch( key, active ) };
			} );

			setIsRunning( true );
			let failedSlugs: string[] = [];

			try {
				const { state, failed } = await queueActivationRequest( async () => {
					// See requestPluginSwitch() for why this waits for the request's turn.
					await queryClient.cancelQueries( { queryKey: QUERY_MAIN_FEATURES_KEY } );
					return apiFetch< BulkResponse >( {
						path: '/wpcom/v2/my-jetpack/site/features/bulk',
						method: 'POST',
						data: { active, modules: slugsOf( 'module' ), plugins: slugsOf( 'plugin' ) },
					} );
				} );

				queryClient.setQueryData( QUERY_MAIN_FEATURES_KEY, state );
				syncPageStateWithFeatures( state );
				// Modules are read from their own store, which has to catch up before the rows
				// let go of the asked-for value, or they flicker back to the old one first.
				await fetchModules();

				// One notice per reason, naming every feature it held back.
				const namesByReason = new Map< string, string[] >();
				failed.forEach( ( { type, slug, message } ) => {
					const index = switches.findIndex( item => item.type === type && item.slug === slug );
					const name = targets[ index ]?.feature.name ?? slug;
					failedSlugs.push( targets[ index ]?.feature.slug ?? slug );
					namesByReason.set( message, [ ...( namesByReason.get( message ) ?? [] ), name ] );
				} );

				const succeeded = targets.length - failed.length;
				const plugins = active ? [] : getDeactivatedPlugins( targets, state );
				const pluginList = plugins.join( ', ' );

				if ( succeeded ) {
					const activated = sprintf(
						/* translators: %d is how many features were switched on. */
						_n(
							'%d feature activated.',
							'%d features activated.',
							succeeded,
							'jetpack-my-jetpack'
						),
						succeeded
					);
					const deactivated = sprintf(
						/* translators: %d is how many features were switched off. */
						_n(
							'%d feature deactivated.',
							'%d features deactivated.',
							succeeded,
							'jetpack-my-jetpack'
						),
						succeeded
					);
					const alsoPlugins =
						plugins.length &&
						sprintf(
							/* translators: %s is a plugin name, or a comma-separated list of them, such as "Jetpack Boost, Jetpack VideoPress". */
							_n(
								'Also deactivated the %s plugin.',
								'Also deactivated these plugins: %s.',
								plugins.length,
								'jetpack-my-jetpack'
							),
							pluginList
						);
					createSuccessNotice(
						active ? activated : [ deactivated, alsoPlugins ].filter( Boolean ).join( ' ' ),
						{ type: 'snackbar' }
					);
				} else if ( plugins.length ) {
					createSuccessNotice(
						sprintf(
							/* translators: %s is a plugin name, or a comma-separated list of them, such as "Jetpack Boost, Jetpack VideoPress". */
							_n(
								'Deactivated the %s plugin.',
								'Deactivated these plugins: %s.',
								plugins.length,
								'jetpack-my-jetpack'
							),
							pluginList
						),
						{ type: 'snackbar' }
					);
				}
				namesByReason.forEach( ( names, message ) =>
					createErrorNotice(
						sprintf(
							/* translators: %1$s is a comma-separated list of feature names, %2$s is why they could not be changed. */
							__( '%1$s: %2$s', 'jetpack-my-jetpack' ),
							names.join( ', ' ),
							message
						),
						{ type: 'snackbar' }
					)
				);
			} catch ( error ) {
				// The request as a whole failed, so the site may have switched some, all or none.
				failedSlugs = targets.map( state => state.feature.slug );
				createErrorNotice(
					( error as { message?: string } )?.message ||
						__( 'Could not change the selected features. Please try again.', 'jetpack-my-jetpack' ),
					{ type: 'snackbar' }
				);
				// The run stays busy until this lands.
				await queryClient.invalidateQueries( { queryKey: QUERY_MAIN_FEATURES_KEY } );
				await fetchModules();
			} finally {
				// Even a failed run may have switched some, which can move products between ownership groups.
				queryClient.invalidateQueries( { queryKey: [ QUERY_PRODUCT_BY_OWNERSHIP_KEY ] } );
				held.forEach( ( { key, token } ) => clearRequestedSwitch( key, token ) );
				setIsRunning( false );
			}

			return { attempted: targets.length, failed: failedSlugs };
		},
		[ createErrorNotice, createSuccessNotice, fetchModules, queryClient ]
	);

	return { run, isRunning };
}
