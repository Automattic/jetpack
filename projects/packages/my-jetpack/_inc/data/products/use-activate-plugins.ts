import { store as modulesStore } from '@automattic/jetpack-shared-stores';
import { useQueryClient } from '@tanstack/react-query';
import { useDispatch, useRegistry } from '@wordpress/data';
import { __, sprintf } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import useAnalytics from '../../hooks/use-analytics';
import {
	REST_API_SITE_PRODUCTS_ENDPOINT,
	QUERY_ACTIVATE_PRODUCT_KEY,
	QUERY_PRODUCT_BY_OWNERSHIP_KEY,
} from '../constants';
import { queueActivationRequest } from '../queue-activation-request';
import useSimpleMutation from '../use-simple-mutation';
import { getMyJetpackWindowInitialState } from '../utils/get-my-jetpack-window-state';
import { setPluginsActiveInPageState } from '../utils/page-state-products';
import useProducts from './use-products';
import type { ProductCamelCase, ProductSnakeCase } from '../types';

const setPluginActiveState = ( productId: string ) => {
	const { items } = getMyJetpackWindowInitialState( 'products' );
	if ( items[ productId ]?.plugin_slug === 'jetpack' ) {
		return;
	}
	if ( items[ productId ]?.standalone_plugin_info.has_standalone_plugin ) {
		window.myJetpackInitialState.products.items[
			productId
		].standalone_plugin_info.is_standalone_active = true;
		window.myJetpackInitialState.products.items[
			productId
		].standalone_plugin_info.is_standalone_installed = true;
	}
};

const getIsPluginAlreadyActive = ( detail: ProductCamelCase ) => {
	const { standalonePluginInfo, isPluginActive } = detail;

	if ( standalonePluginInfo?.hasStandalonePlugin ) {
		return standalonePluginInfo?.isStandaloneActive;
	}

	return isPluginActive;
};

const useActivatePlugins = ( productSlugs: string | string[] ) => {
	const productIds = Array.isArray( productSlugs ) ? productSlugs : [ productSlugs ];

	const { products, refetch } = useProducts( productIds );
	const { recordEvent } = useAnalytics();
	const { createSuccessNotice } = useDispatch( noticesStore );
	const queryClient = useQueryClient();
	const registry = useRegistry();

	const {
		mutate: activate,
		isPending,
		isSuccess,
	} = useSimpleMutation< { [ key: string ]: ProductSnakeCase } >( {
		name: QUERY_ACTIVATE_PRODUCT_KEY,
		query: {
			path: `${ REST_API_SITE_PRODUCTS_ENDPOINT }/activate`,
			method: 'POST',
			data: { products: productIds },
		},
		options: {
			onSuccess: () => {
				setPluginsActiveInPageState( productIds );
				// Activation can move a product into the owned group.
				queryClient.invalidateQueries( { queryKey: [ QUERY_PRODUCT_BY_OWNERSHIP_KEY ] } );
				products?.forEach( product => {
					if ( ! getIsPluginAlreadyActive( product ) ) {
						recordEvent( 'jetpack_myjetpack_product_activated', {
							product: product.slug,
						} );

						// This is to handle an edge case where a user is redirected somewhere after activation
						// and goes back in the browser and "activates" the product again. This will manually update
						// the window state so that the tracking is not recorded twice for one activation.
						setPluginActiveState( product.slug );
					}
				} );
				refetch().then( () => {
					createSuccessNotice(
						sprintf(
							/* translators: %s is either the product name, i.e.- "Jetpack Backup" or the word "Plugins". */
							__( '%s activated successfully!', 'jetpack-my-jetpack' ),
							products?.length === 1 ? products[ 0 ].title : __( 'Plugins', 'jetpack-my-jetpack' )
						),
						{ type: 'snackbar' }
					);
				} );
				// Activation can switch a module on, so a module list already read is out of date.
				queueActivationRequest( () =>
					registry.select( modulesStore ).hasFinishedResolution( 'getJetpackModules' )
						? registry.dispatch( modulesStore ).fetchModules()
						: Promise.resolve( true )
				).catch( () => undefined );
			},
		},
		errorMessage: sprintf(
			// translators: %s is the Jetpack product name or comma-separated list of multiple Jetpack product names.
			__( 'There was a problem activating %s.', 'jetpack-my-jetpack' ),
			products?.map( product => product?.name ).join( ', ' )
		),
	} );

	return {
		activate,
		isPending,
		isSuccess,
	};
};

export default useActivatePlugins;
