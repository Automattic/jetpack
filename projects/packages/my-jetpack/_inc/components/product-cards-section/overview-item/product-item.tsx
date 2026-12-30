import { __, sprintf } from '@wordpress/i18n';
import { PRODUCT_STATUSES } from '../../../constants';
import useProduct from '../../../data/products/use-product';
import useStartSearchForFree from '../../../data/products/use-start-search-for-free';
import useAnalytics from '../../../hooks/use-analytics';
import { hostSellsNothing } from '../../../utils/host-sells-nothing';
import useOverviewLoadEvent from './use-overview-load-event';
import useOverviewStatus from './use-overview-status';
import usePlanLock from './use-plan-lock';
import useStatusAction from './use-status-action';
import OverviewItem, { isHealthyStatus } from '.';
import type { OverviewItemLink, OverviewItemProps } from '.';
import type { FC } from 'react';

type ProductOverviewItemProps = {
	slug: JetpackModuleWithCard;
	admin: boolean;
	actionLabel: string;
	upgradeLabel?: string;
	name?: string;
	// The rest lets a product show what its card shows.
	label?: string;
	value?: string;
	statusLabel?: string;
	isLoading?: boolean;
	loadTracks?: Record< Lowercase< string >, unknown >;
	action?: OverviewItemLink | null;
	error?: OverviewItemProps[ 'error' ];
};

/**
 * An Overview item for a product: its value or status, its main link, and an upgrade link on a free plan
 * or beside the disabled link of a product the plan can't run.
 *
 * @param {ProductOverviewItemProps} props - Component props.
 * @return {import('react').JSX.Element} The item.
 */
const ProductOverviewItem: FC< ProductOverviewItemProps > = ( {
	slug,
	admin,
	actionLabel,
	upgradeLabel = __( 'Upgrade', 'jetpack-my-jetpack' ),
	name: nameOverride,
	label,
	value,
	statusLabel,
	isLoading: isValueLoading = false,
	loadTracks,
	action: actionOverride,
	error,
} ) => {
	const { detail, isLoading: isProductLoading } = useProduct( slug );
	const { name: productName = '', manageUrl, purchaseUrl, hostPurchaseUrl } = detail || {};
	const status = useOverviewStatus( slug );
	const name = nameOverride ?? productName;
	const isLoading = isProductLoading || isValueLoading;
	const { recordEvent } = useAnalytics();
	/* translators: %s is a product name, such as Social. */
	const activateLabel = sprintf( __( 'Activate %s', 'jetpack-my-jetpack' ), name );
	const { action: statusAction, forcedOffReason } = useStatusAction(
		slug,
		activateLabel,
		null,
		name
	);
	const {
		lock: planLock,
		isPending: isLockPending,
		freeUpgrade,
	} = usePlanLock( slug, activateLabel );
	useOverviewLoadEvent( slug, isLoading, loadTracks );

	let action: OverviewItemLink | undefined = statusAction;
	let upgrade: OverviewItemLink | undefined;
	if ( isHealthyStatus( slug, status ) ) {
		action = manageUrl
			? {
					label: actionLabel,
					href: manageUrl,
					onClick: () =>
						recordEvent( 'jetpack_myjetpack_product_card_manage_click', { product: slug } ),
				}
			: undefined;
		if ( status === PRODUCT_STATUSES.CAN_UPGRADE && ! hostSellsNothing( hostPurchaseUrl ) ) {
			upgrade = {
				label: upgradeLabel,
				href: purchaseUrl || `#/add-${ slug }`,
				onClick: () => recordEvent( 'jetpack_myjetpack_product_card_add_click', { product: slug } ),
			};
		}
	}
	if ( actionOverride !== undefined ) {
		action = actionOverride ?? undefined;
	}
	// Busy, not offered, until the module list says whether the plan locks the product.
	if ( isLockPending && action ) {
		action = { ...action, href: undefined, disabled: true };
	}

	const itemProps: OverviewItemProps = {
		slug,
		admin,
		label: label ?? name,
		value,
		action,
		upgrade,
		isLoading: isLoading || isLockPending,
		forcedOffReason,
		planLock,
		statusLabel,
		error,
	};

	return freeUpgrade ? (
		<StartForFreeOverviewItem { ...itemProps } upgrade={ freeUpgrade } />
	) : (
		<OverviewItem { ...itemProps } />
	);
};

/**
 * The item where the host sells only Search's paid tier: Start for free beside the host's Upgrade.
 *
 * @param {OverviewItemProps} props - The item's props, with the host's Upgrade.
 * @return {import('react').JSX.Element} The item.
 */
const StartForFreeOverviewItem: FC< OverviewItemProps > = props => {
	// Only here, so the other products' items don't each mount the checkout and connection hooks.
	const { start, isBusy } = useStartSearchForFree();

	return (
		<OverviewItem
			{ ...props }
			action={ {
				label: __( 'Start for free', 'jetpack-my-jetpack' ),
				onClick: start,
				disabled: isBusy,
				isActing: isBusy,
			} }
		/>
	);
};

export default ProductOverviewItem;
