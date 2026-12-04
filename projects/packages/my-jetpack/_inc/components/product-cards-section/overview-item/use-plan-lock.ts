import { store as modulesStore } from '@automattic/jetpack-shared-stores';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import useProduct from '../../../data/products/use-product';
import useAnalytics from '../../../hooks/use-analytics';
import { isJetpackPluginActive } from '../../../utils/is-jetpack-plugin-active';
import { isProductPlanLocked } from '../../my-jetpack-tab-panel/features/feature-state';
import { getProductModules } from '../../my-jetpack-tab-panel/features/mappings';
import { getPlanLockedReason } from '../../my-jetpack-tab-panel/features/module-availability';
import type { OverviewItemPlanLock } from '.';
import type { MyJetpackModule } from '../../../types';

/**
 * What a product's Overview item shows while the plan, which a host answers for, keeps the product off.
 *
 * @param {JetpackModuleWithCard} slug        - The product slug.
 * @param {string}                actionLabel - The label of the action that would switch the product on.
 * @return {OverviewItemPlanLock | null} The lock, or null when the plan does not keep the product off.
 */
const usePlanLock = (
	slug: JetpackModuleWithCard,
	actionLabel: string
): OverviewItemPlanLock | null => {
	const { detail } = useProduct( slug );
	const { recordEvent } = useAnalytics();
	const hostUrl = detail?.hostPurchaseUrl;
	const moduleSlug = getProductModules()[ slug ] || slug;
	// Only a host's answer can lock the product, and only the Jetpack plugin serves the module list.
	const asksModule = ( hostUrl ?? null ) !== null && isJetpackPluginActive();
	const $module = useSelect(
		select => {
			if ( ! asksModule ) {
				return undefined;
			}

			const modules: Record< string, MyJetpackModule > | undefined =
				select( modulesStore ).getJetpackModules();

			return modules?.[ moduleSlug ];
		},
		[ asksModule, moduleSlug ]
	);

	if ( ! isProductPlanLocked( detail, $module ) ) {
		return null;
	}

	return {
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
	};
};

export default usePlanLock;
