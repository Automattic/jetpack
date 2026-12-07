import { store as modulesStore } from '@automattic/jetpack-shared-stores';
import { useSelect } from '@wordpress/data';
import { useMemo } from 'react';
import { useAllProducts } from '../../../data/products/use-all-products';
import { isOfflineFeatures } from '../../../data/utils/offline-features';
import { MyJetpackModule, JetpackModuleSlug } from '../../../types';
import { getProductModules } from './mappings';
import { useMainFeatures } from './use-main-features';

const NO_MODULES: Record< string, MyJetpackModule > = {};
const offlineModuleSnapshots = new WeakMap<
	Record< string, MyJetpackModule >,
	Record< string, MyJetpackModule >
>();

/**
 * Drop the forced-on override that a product's own standalone plugin causes.
 *
 * VideoPress's plugin forces its module on through `jetpack_active_modules`, which reads the
 * same as a host pinning it; the plugin is the real switch, so the module is flagged `forcedOnByPlugin`.
 *
 * @param modules  - Modules keyed by slug, as the modules store returns them.
 * @param products - Products keyed by slug.
 * @return The modules, with those overrides cleared.
 */
export function withoutPluginForcedOverrides(
	modules: Record< string, MyJetpackModule >,
	products: Record< string, { standalonePluginInfo?: { isStandaloneActive: boolean } } > | undefined
): Record< string, MyJetpackModule > {
	if ( ! modules || ! products ) {
		return modules;
	}

	const productModules = getProductModules();
	let normalized = modules;

	for ( const [ slug, product ] of Object.entries( products ) ) {
		const moduleSlug = productModules[ slug ] || slug;
		const $module = modules[ moduleSlug ];

		if ( $module?.override === 'active' && product?.standalonePluginInfo?.isStandaloneActive ) {
			normalized = normalized === modules ? { ...modules } : normalized;
			normalized[ moduleSlug ] = { ...$module, override: false, forcedOnByPlugin: true };
		}
	}

	return normalized;
}

/**
 * Custom hook to retrieve all Jetpack modules.
 *
 * @return  An object containing all Jetpack modules.
 */
export function useAllJetpackModules(): {
	modules: Record< JetpackModuleSlug, MyJetpackModule >;
	isLoading: boolean;
	hasLoaded: boolean;
	hasFailed: boolean;
} {
	// The gate the callers use, so both agree on whether modules are coming.
	const state = useMainFeatures();
	const isJetpackActive = state.jetpack === 'active';
	const { modules, isLoading, hasLoaded, hasFailed } = useSelect(
		select => {
			if ( ! isJetpackActive ) {
				return { modules: NO_MODULES, isLoading: false, hasLoaded: true, hasFailed: false };
			}

			return {
				modules: select( modulesStore ).getJetpackModules(),
				isLoading: select( modulesStore ).areModulesLoading(),
				hasLoaded: select( modulesStore ).hasFinishedResolution( 'getJetpackModules' ),
				hasFailed: select( modulesStore ).hasResolutionFailed( 'getJetpackModules' ),
			};
		},
		[ isJetpackActive ]
	);
	const { data: products } = useAllProducts();
	const localFeatures = isOfflineFeatures() ? state.features : null;

	return useMemo( () => {
		// Keep the plugin switch usable after deactivation: the cached list still carries its forced override.
		const source =
			localFeatures && modules ? ( offlineModuleSnapshots.get( modules ) ?? modules ) : modules;
		const normalized = withoutPluginForcedOverrides(
			source,
			localFeatures
				? Object.fromEntries(
						localFeatures
							.filter( feature => feature.product )
							.map( feature => [
								feature.product,
								{
									standalonePluginInfo: {
										isStandaloneActive: feature.plugin_status === 'active',
									},
								},
							] )
					)
				: products
		);
		if ( localFeatures && modules ) {
			offlineModuleSnapshots.set( modules, normalized );
		}

		return {
			modules: normalized as Record< JetpackModuleSlug, MyJetpackModule >,
			isLoading,
			hasLoaded,
			hasFailed,
		};
	}, [ modules, products, localFeatures, isLoading, hasLoaded, hasFailed ] );
}
