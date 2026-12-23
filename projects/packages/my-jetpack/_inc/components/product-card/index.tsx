import { __ } from '@wordpress/i18n';
import clsx from 'clsx';
import { useCallback, useContext, useEffect, useId, useState } from 'react';
import { PRODUCT_STATUSES } from '../../constants';
import { PageViewContext } from '../../context/page-view-context';
import { useAllProducts } from '../../data/products/use-all-products';
import useProductsByOwnership from '../../data/products/use-products-by-ownership';
import useAnalytics from '../../hooks/use-analytics';
import useConnectSite from '../../hooks/use-connect-site';
import useForcedOffReason from '../../hooks/use-forced-off-reason';
import useMyJetpackConnection from '../../hooks/use-my-jetpack-connection';
import { productsFrom } from '../../utils/connect-url';
import ActionButton from '../action-button';
import SecondaryButton from '../action-button/secondary-button';
import Card from '../card';
import LoadingBlock from '../loading-block';
import usePlanLock from '../product-cards-section/overview-item/use-plan-lock';
import PriceComponent from './pricing-component';
import RecommendationActions from './recommendation-actions';
import Status from './status';
import styles from './style.module.scss';
import type { AdditionalAction, SecondaryAction } from '../action-button/types';
import type { FC, MouseEventHandler, ReactNode, MouseEvent } from 'react';

/**
 * Generate the product card title ID attribute from a product slug
 *
 * @param {string} slug - The product slug
 * @return {string} The generated title ID attribute
 */
export const getProductCardTitleId = slug => `product-card-title-${ slug }`;

export type ProductCardProps = {
	children?: ReactNode;
	name: string;
	Description: FC | string;
	admin: boolean;
	recommendation?: boolean;
	isDataLoading?: boolean;
	isManageDisabled?: boolean;
	slug: JetpackModule;
	additionalActions?: AdditionalAction[];
	upgradeInInterstitial?: boolean;
	primaryActionOverride?: Record< string, AdditionalAction >;
	secondaryAction?: SecondaryAction;
	onActivateStandalone?: () => void;
	status: ProductStatus;
	onMouseEnter?: MouseEventHandler< HTMLButtonElement >;
	onMouseLeave?: MouseEventHandler< HTMLButtonElement >;
	customLoadTracks?: Record< Lowercase< string >, unknown >;
	manageUrl?: string;
	variant?: 'default' | 'slim';
};

// ProductCard component
const ProductCard: FC< ProductCardProps > = props => {
	const {
		name,
		Description,
		status,
		admin,
		isDataLoading,
		slug,
		additionalActions,
		primaryActionOverride,
		children,
		onMouseEnter,
		onMouseLeave,
		recommendation,
		customLoadTracks,
		manageUrl,
		variant = 'default',
	} = props;

	let { secondaryAction } = props;

	const [ isTracksFired, setIsTracksFired ] = useState( false );
	const isPageViewRecorded = useContext( PageViewContext );
	const {
		data: { ownedProducts },
	} = useProductsByOwnership();
	const isOwned = ownedProducts?.includes( slug );
	const isForcedOff = !! useForcedOffReason( slug, status ).reason;

	const isError =
		status === PRODUCT_STATUSES.EXPIRED || status === PRODUCT_STATUSES.NEEDS_ATTENTION__ERROR;
	const isWarning =
		status === PRODUCT_STATUSES.EXPIRING_SOON ||
		status === PRODUCT_STATUSES.NEEDS_ATTENTION__WARNING;
	const isAbsent =
		status === PRODUCT_STATUSES.ABSENT || status === PRODUCT_STATUSES.ABSENT_WITH_PLAN;
	const isPurchaseRequired = status === PRODUCT_STATUSES.NEEDS_PLAN;
	// The card keeps its own actions while the lock is still unknown, and swaps when it arrives.
	const { lock: planLock } = usePlanLock( slug, __( 'Activate', 'jetpack-my-jetpack' ) );
	// A product that needs a plan keeps the card's own offer of one.
	const lock = isPurchaseRequired ? null : planLock;
	const lockReasonId = useId();
	// As ActionButton does, so a locked card's buttons are named after the product too.
	const lockLabelledBy = ( id: string ) => `${ id } ${ getProductCardTitleId( slug ) }`;
	const lockActionId = `${ lockReasonId }-action`;
	const lockUpgradeId = `${ lockReasonId }-upgrade`;

	const containerClassName = clsx( {
		[ styles.plugin_absent ]: isAbsent,
		[ styles[ 'is-purchase-required' ] ]: isPurchaseRequired,
		[ styles[ 'is-link' ] ]: isAbsent,
		[ styles[ 'has-error' ] ]: isError,
		[ styles[ 'has-warning' ] ]: isWarning,
		[ styles[ 'is-slim' ] ]: variant === 'slim',
	} );

	const { isLoading: isAllProductsLoading } = useAllProducts();

	const [ isActionLoading, setIsActionLoading ] = useState( false );
	const { recordEvent } = useAnalytics();
	const { siteIsRegistering, isUserConnected } = useMyJetpackConnection();
	const connectFrom = productsFrom( slug );
	const { connectSite } = useConnectSite( {
		tracksInfo: {
			event: `jetpack_myjetpack_product_card_fix_site_connection`,
			properties: { from: connectFrom },
		},
		from: connectFrom,
		trackingPlacement: 'product_card',
	} );
	const isLoading =
		isActionLoading || ( siteIsRegistering && status === PRODUCT_STATUSES.SITE_CONNECTION_ERROR );

	// Reset isActionLoading when admin becomes false to prevent stuck loading state
	useEffect( () => {
		if ( ! admin ) {
			setIsActionLoading( false );
		}
	}, [ admin ] );

	const manageHandler = useCallback( () => {
		recordEvent( 'jetpack_myjetpack_product_card_manage_click', {
			product: slug,
		} );
	}, [ slug, recordEvent ] );

	if (
		! secondaryAction &&
		status === PRODUCT_STATUSES.CAN_UPGRADE &&
		! ( slug === 'protect' && ! isUserConnected )
	) {
		secondaryAction = {
			href: manageUrl,
			label: __( 'View', 'jetpack-my-jetpack' ),
			onClick: manageHandler,
		};
	}

	/**
	 * Calls the passed function onFixSiteConnection after firing Tracks event
	 */
	const fixSiteConnectionHandler = useCallback(
		( e: MouseEvent< HTMLButtonElement > ) => {
			connectSite( e );
		},
		[ connectSite ]
	);

	/**
	 * Sends an event when the card loads
	 */
	useEffect( () => {
		const isDataReady = ! isDataLoading && ! isAllProductsLoading;
		const shouldTrackEvent = isPageViewRecorded && isDataReady && ! isTracksFired;

		if ( ! shouldTrackEvent ) {
			return;
		}

		setIsTracksFired( true );
		recordEvent( 'jetpack_myjetpack_product_card_load', {
			product: slug,
			status: status,
			...customLoadTracks,
		} );
	}, [
		recordEvent,
		slug,
		status,
		customLoadTracks,
		isPageViewRecorded,
		isDataLoading,
		isAllProductsLoading,
		isTracksFired,
		setIsTracksFired,
	] );

	if ( variant === 'slim' ) {
		return (
			<Card
				className={ clsx( styles.container, containerClassName, 1 ) }
				headerRightContent={ null }
				onMouseEnter={ onMouseEnter }
				onMouseLeave={ onMouseLeave }
				titleId={ getProductCardTitleId( slug ) }
			>
				{ children }
			</Card>
		);
	}

	return (
		<Card
			title={ name || slug }
			className={ clsx( styles.container, containerClassName ) }
			headerRightContent={ null }
			onMouseEnter={ onMouseEnter }
			onMouseLeave={ onMouseLeave }
			titleId={ getProductCardTitleId( slug ) }
		>
			{ recommendation && <PriceComponent slug={ slug } /> }
			{ isAllProductsLoading ? (
				<LoadingBlock height="25px" width="100%" spaceBelow />
			) : (
				<Description />
			) }

			{ isDataLoading ? (
				<span className={ styles.loading }>{ __( 'Loading…', 'jetpack-my-jetpack' ) }</span>
			) : (
				children
			) }

			{ recommendation ? (
				<RecommendationActions slug={ slug } />
			) : (
				<div className={ styles.actions }>
					{
						// TODO: only some products (social connections for example) have settings for non-admins
						// Each product needs to specify this separately and provide a destination to link to for management by non-admins
						// Until then, we don't show any action buttons or links on product cards for non-admins
					 }
					<Status
						status={ status }
						isFetching={ isLoading }
						isInstallingStandalone={ false }
						isOwned={ isOwned }
						suppressNeedsAttention={ slug === 'protect' }
						lockedReason={ lock?.reason }
						id={ lockReasonId }
					/>
					{ admin && lock && (
						<div className={ styles.buttons }>
							<SecondaryButton
								id={ lockActionId }
								aria-labelledby={ lockLabelledBy( lockActionId ) }
								label={ lock.actionLabel }
								disabled
								aria-describedby={ lockReasonId }
							/>
							{ lock.upgrade && (
								<SecondaryButton
									id={ lockUpgradeId }
									aria-labelledby={ lockLabelledBy( lockUpgradeId ) }
									variant="primary"
									label={ lock.upgrade.label }
									href={ lock.upgrade.href }
									onClick={ lock.upgrade.onClick }
								/>
							) }
						</div>
					) }
					{ admin && ! lock && (
						<div className={ clsx( styles.buttons, isForcedOff && styles[ 'is-forced-off' ] ) }>
							{ secondaryAction && secondaryAction?.positionFirst && (
								<SecondaryButton { ...secondaryAction } />
							) }
							<ActionButton
								slug={ slug }
								additionalActions={ additionalActions }
								primaryActionOverride={ primaryActionOverride }
								fixSiteConnectionHandler={ fixSiteConnectionHandler }
								setIsActionLoading={ setIsActionLoading }
								tracksIdentifier="product_card"
								labelSuffixId={ getProductCardTitleId( slug ) }
							/>
							{ secondaryAction && ! secondaryAction?.positionFirst && admin && (
								<SecondaryButton { ...secondaryAction } />
							) }
						</div>
					) }
				</div>
			) }
		</Card>
	);
};

export { PRODUCT_STATUSES };
export default ProductCard;
