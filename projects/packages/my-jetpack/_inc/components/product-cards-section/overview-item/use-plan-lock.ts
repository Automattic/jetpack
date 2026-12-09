import { store as modulesStore } from '@automattic/jetpack-shared-stores';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { JETPACK_MODULES } from '../../../constants';
import useProduct from '../../../data/products/use-product';
import useAnalytics from '../../../hooks/use-analytics';
import { isJetpackPluginActive } from '../../../utils/is-jetpack-plugin-active';
import { getStatusWithoutAccount } from '../../../utils/status-without-account';
import {
	canModuleLockProduct,
	isProductPlanLocked,
} from '../../my-jetpack-tab-panel/features/feature-state';
import { getProductModules } from '../../my-jetpack-tab-panel/features/mappings';
import { getPlanLockedReason } from '../../my-jetpack-tab-panel/features/module-availability';
import type { OverviewItemPlanLock } from '.';
import type { MyJetpackModule } from '../../../types';

type PlanLockState = {
	lock: OverviewItemPlanLock | null;
	// The module list that decides it is still loading.
	isPending: boolean;
};

/**
 * What a product's Overview item or card shows while the plan, which a host answers for, keeps the product off.
 *
 * @param {JetpackModule} slug        - The product slug.
 * @param {string}        actionLabel - The label of the action that would switch the product on.
 * @return {PlanLockState} The lock, null when the plan does not keep the product off, and whether that is still unknown.
 */
const usePlanLock = ( slug: JetpackModule, actionLabel: string ): PlanLockState => {
	const { detail, isLoading: isProductLoading } = useProduct( slug );
	// Search and VideoPress run without an account, so their lock follows the status they show.
	const lockProduct = detail && { ...detail, status: getStatusWithoutAccount( detail ) };
	const { recordEvent } = useAnalytics();
	const hostUrl = detail?.hostPurchaseUrl;
	const moduleSlug = getProductModules()[ slug ] || slug;
	// Until the products request answers, the page's data only says a host may sell it: ask then too, so the two requests overlap.
	const mayModuleLock = isProductLoading
		? Boolean( detail?.hostMaySell )
		: canModuleLockProduct( lockProduct );
	// Only the Jetpack plugin serves the module list.
	const asksModule =
		( JETPACK_MODULES as readonly string[] ).includes( moduleSlug ) &&
		mayModuleLock &&
		isJetpackPluginActive();
	const { $module, isPending: isModulePending } = useSelect(
		select => {
			if ( ! asksModule ) {
				return { $module: undefined, isPending: false };
			}

			const modules: Record< string, MyJetpackModule > | undefined =
				select( modulesStore ).getJetpackModules();

			return {
				$module: modules?.[ moduleSlug ],
				isPending: ! select( modulesStore ).hasFinishedResolution( 'getJetpackModules', [] ),
			};
		},
		[ asksModule, moduleSlug ]
	);

	// The page's own product data says whether a host may sell it, but not what, until the products request answers.
	const isPending = ( isProductLoading && Boolean( detail?.hostMaySell ) ) || isModulePending;

	if ( isPending || ! isProductPlanLocked( lockProduct, $module ) ) {
		return { lock: null, isPending };
	}

	return {
		lock: {
			reason: getPlanLockedReason(),
			actionLabel,
			upgrade: hostUrl
				? {
						label: __( 'Upgrade', 'jetpack-my-jetpack' ),
						href: hostUrl,
						onClick: () =>
							recordEvent( 'jetpack_myjetpack_product_card_add_click', { product: slug } ),
					}
				: undefined,
		},
		isPending: false,
	};
};

export default usePlanLock;
