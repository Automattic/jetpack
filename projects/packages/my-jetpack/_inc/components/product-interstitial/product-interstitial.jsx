/**
 * External dependencies
 */
import { AdminPage, Col, Container, TermsOfService } from '@automattic/jetpack-components';
import { BundlePricingTable } from '@automattic/jetpack-components/bundle-pricing-table';
import { getMyJetpackUrl } from '@automattic/jetpack-script-data';
import { __, sprintf } from '@wordpress/i18n';
import { ButtonLink } from '@wordpress/ui';
import clsx from 'clsx';
import { useCallback, useEffect } from 'react';
/**
 * Internal dependencies
 */
import { MyJetpackRoutes } from '../../constants';
import useActivatePlugins from '../../data/products/use-activate-plugins';
import useBundleOffer from '../../data/products/use-bundle-offer';
import useProduct from '../../data/products/use-product';
import useAdminShellScreenReturn from '../../hooks/use-admin-shell-screen-return';
import useAnalytics from '../../hooks/use-analytics';
import useConnectionErrorTracking from '../../hooks/use-connection-error-tracking';
import { useGoBack } from '../../hooks/use-go-back';
import useMyJetpackConnection from '../../hooks/use-my-jetpack-connection';
import useMyJetpackNavigate from '../../hooks/use-my-jetpack-navigate';
import { productsFrom } from '../../utils/connect-url';
import { getMyJetpackRouteUrl } from '../../utils/route-href';
import GoBackLink from '../go-back-link';
import { getFeatureCheckoutReturnUrl } from '../my-jetpack-tab-panel/utils';
import ProductDetailCard from '../product-detail-card';
import ProductDetailCardSkeleton from '../product-detail-card/skeleton';
import InterstitialHeading from './interstitial-heading';
import { reloadIfActivationChangesAdminMenu } from './reload-after-activation';
import styles from './style.module.scss';

/**
 * Product Interstitial component.
 *
 * @param {object}                    props                         - Component props.
 * @param {string}                    props.slug                    - Product slug
 * @param {string}                    props.bundle                  - Bundle including this product
 * @param {object}                    props.children                - Product additional content
 * @param {string}                    props.existingLicenseKeyUrl   - URL to enter an existing license key (e.g. Akismet)
 * @param {boolean}                   props.installsPlugin          - Whether the interstitial button installs a plugin*
 * @param {import('react').ReactNode} props.supportingInfo          - Complementary links or support/legal text
 * @param {boolean}                   props.preferProductName       - Use product name instead of title
 * @param {string}                    props.imageContainerClassName - Append a class to the image container
 * @param {string}                    [props.ctaButtonLabel]        - The label for the Call To Action button
 * @param {boolean}                   [props.hideTOS]               - Whether to hide the Terms of Service text
 * @param {number}                    [props.quantity]              - The quantity of the product to purchase
 * @param {number}                    [props.directCheckout]        - Whether to go straight to the checkout page, e.g. for products with usage tiers
 * @param {boolean}                   [props.highlightLastFeature]  - Whether to highlight the last feature in the list of features
 * @param {object}                    [props.ctaCallback]           - Callback when the product CTA is clicked. Triggered before any activation/checkout process occurs
 * @param {string}                    [props.feature]               - The feature to highlight in the product detail card
 * @param {boolean}                   [props.showHeading]           - Whether to render the page heading; off until the page is ready
 * @return {object} ProductInterstitial react component.
 */
export default function ProductInterstitial( {
	bundle,
	existingLicenseKeyUrl = getMyJetpackRouteUrl( '/add-license' ),
	installsPlugin = false,
	slug,
	supportingInfo,
	preferProductName = false,
	children = null,
	imageContainerClassName = '',
	ctaButtonLabel = null,
	hideTOS = false,
	quantity = null,
	directCheckout = false,
	highlightLastFeature = false,
	ctaCallback = null,
	feature = null,
	showHeading = true,
} ) {
	const { detail } = useProduct( slug );
	const {
		bundleSlug: offeredBundle,
		isNewBundleOffer,
		isResolving: isBundleOfferResolving,
	} = useBundleOffer( bundle );
	const showSidebar = ! bundle || Boolean( offeredBundle || children );
	const { detail: bundleDetail } = useProduct( offeredBundle );
	const { activate, isPending: isActivating, isSuccess } = useActivatePlugins( slug );

	// Get the post activation URL for the product.
	let redirectUri = detail?.postActivationUrl || null;
	// If the interstitial is highlighting a specific feature, use the post checkout URL for that feature, if available.
	if ( feature && detail?.postActivationUrlsByFeature?.[ feature ] ) {
		redirectUri = detail.postActivationUrlsByFeature[ feature ];
	}

	const { isUpgradableByBundle, pricingForUi } = detail;
	const { recordEvent } = useAnalytics();
	const { onClickGoBack, backTo } = useGoBack( { slug, fallback: MyJetpackRoutes.Features } );
	const myJetpackCheckoutUri = getFeatureCheckoutReturnUrl() || getMyJetpackUrl();
	const connectionErrorTrackingCallback = useConnectionErrorTracking();
	const { siteIsRegistering, handleRegisterSite } = useMyJetpackConnection( {
		skipUserConnection: true,
		redirectUri,
		from: productsFrom( slug ),
		trackingCallback: connectionErrorTrackingCallback,
		trackingContext: 'my-jetpack',
		trackingPlacement: 'product_interstitial',
	} );
	const showBundledTOS =
		! hideTOS &&
		!! bundle &&
		! isBundleOfferResolving &&
		( ! isNewBundleOffer || bundleDetail?.pricingForUi?.available === true );
	const productName = detail?.title;
	const bundleName = bundleDetail?.title;
	const bundledTosLabels = [
		/* translators: %s is the product name  */
		sprintf( __( 'Get %s', 'jetpack-my-jetpack' ), productName ),
		/* translators: %s is the bundled product name */
		sprintf( __( 'Get %s', 'jetpack-my-jetpack' ), bundleName ),
	];

	const recordView = useCallback( () => {
		recordEvent( 'jetpack_myjetpack_product_interstitial_view', { product: slug } );
	}, [ recordEvent, slug ] );
	useEffect( recordView, [ recordView ] );
	useAdminShellScreenReturn( recordView );

	const getProductSlugForTrackEvent = useCallback(
		( isFree = false ) => {
			if ( isFree ) {
				return '';
			}
			if ( slug === 'crm' ) {
				return 'jetpack-crm';
			}
			if ( pricingForUi?.tiers?.upgraded?.wpcomProductSlug ) {
				return pricingForUi.tiers.upgraded.wpcomProductSlug;
			}
			return pricingForUi?.wpcomProductSlug;
		},
		[ slug, pricingForUi ]
	);

	const trackProductOrBundleClick = useCallback(
		options => {
			const { customSlug = null, isFreePlan = false, ctaText = null } = options || {};
			const productSlug = customSlug ? customSlug : ( bundle ?? slug );
			recordEvent( 'jetpack_myjetpack_product_interstitial_add_link_click', {
				product: productSlug,
				product_slug: getProductSlugForTrackEvent( isFreePlan ),
				cta_text: ctaText,
			} );
		},
		[ recordEvent, slug, getProductSlugForTrackEvent, bundle ]
	);

	const navigateToMyJetpackOverviewPage = useMyJetpackNavigate( MyJetpackRoutes.Home );

	const clickHandler = useCallback(
		( checkout, product ) => {
			ctaCallback?.( { slug, product } );

			if ( product?.isBundle || directCheckout ) {
				// Get straight to the checkout page.
				checkout?.();
				return;
			}

			activate(
				{ productId: slug },
				{
					onSettled: activatedProduct => {
						let postCheckoutUrl = activatedProduct?.post_checkout_url || myJetpackCheckoutUri;

						// If the interstitial is highlighting a specific feature, use the post checkout URL for that feature, if available.
						if ( feature && activatedProduct?.post_checkout_urls_by_feature?.[ feature ] ) {
							postCheckoutUrl = activatedProduct.post_checkout_urls_by_feature[ feature ];
						}

						// there is a separate hasRequiredTier, but it is not implemented
						const hasPaidPlanForProduct = product?.hasPaidPlanForProduct;
						const isFree = product?.pricingForUi?.isFree;
						const needsPurchase = ! isFree && ! hasPaidPlanForProduct;

						// If the product is CRM, redirect the user to the Jetpack CRM pricing page.
						// This is done because CRM is not part of the WP billing system
						// and we can't send them to checkout like we can with the rest of the products
						if ( product.pluginSlug === 'zero-bs-crm' && ! hasPaidPlanForProduct ) {
							window.location.href = 'https://jetpackcrm.com/pricing/';
							return;
						}

						// If no purchase is needed, redirect the user to the product screen.
						if ( ! needsPurchase ) {
							// for free products, we still initiate the site connection
							handleRegisterSite().then( postRegisterRedirectUri => {
								if (
									! postRegisterRedirectUri &&
									! reloadIfActivationChangesAdminMenu( slug, productName )
								) {
									// Fall back to the My Jetpack overview page.
									return navigateToMyJetpackOverviewPage();
								}
							} );

							return;
						}

						// Redirect to the checkout page.
						checkout?.( null, postCheckoutUrl );
					},
				}
			);
		},
		[
			myJetpackCheckoutUri,
			feature,
			ctaCallback,
			slug,
			directCheckout,
			activate,
			handleRegisterSite,
			navigateToMyJetpackOverviewPage,
			productName,
		]
	);

	const compareBundle =
		slug === 'scan' &&
		( isBundleOfferResolving ||
			( offeredBundle === 'pro' && bundleDetail?.pricingForUi?.available === true ) );

	const productCard = (
		<ProductDetailCard
			slug={ slug }
			trackButtonClick={ trackProductOrBundleClick }
			onClick={ installsPlugin ? clickHandler : undefined }
			className={ isUpgradableByBundle ? styles.container : null }
			supportingInfo={ supportingInfo }
			preferProductName={ preferProductName }
			ctaButtonLabel={ ctaButtonLabel }
			asPricingHeader={ compareBundle }
			hideTOS={ compareBundle || hideTOS || showBundledTOS }
			quantity={ quantity }
			highlightLastFeature={ highlightLastFeature }
			isFetching={ isActivating || siteIsRegistering }
			isFetchingSuccess={ isSuccess }
		/>
	);

	const bundleCard = (
		<ProductDetailCard
			slug={ offeredBundle }
			trackButtonClick={ trackProductOrBundleClick }
			onClick={ clickHandler }
			className={ isUpgradableByBundle ? styles.container : null }
			asPricingHeader={ compareBundle }
			hideTOS={ compareBundle || hideTOS || showBundledTOS }
			quantity={ quantity }
			highlightLastFeature={ highlightLastFeature }
			isFetching={ isActivating }
			isFetchingSuccess={ isSuccess }
			isUpsell={ true }
		/>
	);

	return (
		<>
			{ showHeading && <InterstitialHeading name={ productName } /> }
			<AdminPage
				showBackground={ false }
				breadcrumbs={
					<GoBackLink
						onClick={ onClickGoBack }
						to={ backTo }
						label={ __( 'My Jetpack', 'jetpack-my-jetpack' ) }
					/>
				}
				actions={
					existingLicenseKeyUrl ? (
						<ButtonLink size="compact" variant="outline" href={ existingLicenseKeyUrl }>
							{ __( 'Use license key', 'jetpack-my-jetpack' ) }
						</ButtonLink>
					) : null
				}
			>
				{ compareBundle ? (
					<Container
						className={ styles.interstitialContainer }
						horizontalSpacing={ 3 }
						horizontalGap={ 2 }
					>
						<Col>
							<BundlePricingTable
								title={ detail.longDescription }
								features={ detail.features.map( name => ( { name } ) ) }
								isLoading={ isBundleOfferResolving }
								bundleFeatures={ bundleDetail?.features }
								productHeader={ productCard }
								bundleHeader={ bundleCard }
							/>
						</Col>
					</Container>
				) : (
					<Container horizontalSpacing={ 3 } horizontalGap={ 3 }>
						<Col>
							<Container
								className={ ! isUpgradableByBundle ? styles.container : null }
								horizontalSpacing={ 0 }
								horizontalGap={ 0 }
								fluid
							>
								<Col sm={ 4 } md={ showSidebar ? 4 : 8 } lg={ showSidebar ? 7 : 12 }>
									{ productCard }
								</Col>
								{ showSidebar && (
									<Col
										sm={ 4 }
										md={ 4 }
										lg={ 5 }
										className={ clsx( styles.imageContainer, imageContainerClassName ) }
									>
										{ isBundleOfferResolving && (
											<ProductDetailCardSkeleton
												className={ isUpgradableByBundle ? styles.container : null }
											/>
										) }
										{ ! isBundleOfferResolving && bundle && offeredBundle && bundleCard }
										{ ! isBundleOfferResolving && ! offeredBundle && children }
									</Col>
								) }
							</Container>
						</Col>
						<Col>
							{ showBundledTOS && (
								<div className={ styles[ 'tos-container' ] }>
									<TermsOfService multipleButtons={ bundledTosLabels } />
								</div>
							) }
						</Col>
					</Container>
				) }
			</AdminPage>
		</>
	);
}
