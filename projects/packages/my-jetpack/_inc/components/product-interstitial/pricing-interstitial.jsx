/**
 * External dependencies
 */
import {
	AdminPage,
	Col,
	Container,
	PricingTable,
	PricingTableColumn,
	PricingTableHeader,
	PricingTableItem,
	ProductPrice,
} from '@automattic/jetpack-components';
import {
	BundlePricingTable,
	ComparisonPrice,
} from '@automattic/jetpack-components/bundle-pricing-table';
import { useProductCheckoutWorkflow } from '@automattic/jetpack-connection';
import { getScriptData, getMyJetpackUrl } from '@automattic/jetpack-script-data';
import { useViewportMatch } from '@wordpress/compose';
import { __ } from '@wordpress/i18n';
import { Button, ButtonLink, Spinner } from '@wordpress/ui';
import { useCallback, useEffect, useMemo, useState } from 'react';
/**
 * Internal dependencies
 */
import { MyJetpackRoutes } from '../../constants';
import useActivatePlugins from '../../data/products/use-activate-plugins';
import useActivateSearchFreeProduct from '../../data/products/use-activate-search-free-product';
import useBundleOffer from '../../data/products/use-bundle-offer';
import useProduct from '../../data/products/use-product';
import { getMyJetpackWindowInitialState } from '../../data/utils/get-my-jetpack-window-state';
import { tierPricePerMonth } from '../../data/utils/prepare-product-data';
import useAdminShellScreenReturn from '../../hooks/use-admin-shell-screen-return';
import useAnalytics from '../../hooks/use-analytics';
import { useGoBack } from '../../hooks/use-go-back';
import { useInterstitialsState } from '../../hooks/use-interstitials-state';
import useMyJetpackConnection from '../../hooks/use-my-jetpack-connection';
import useMyJetpackNavigate from '../../hooks/use-my-jetpack-navigate';
import { productsFrom } from '../../utils/connect-url';
import { getMyJetpackRouteUrl } from '../../utils/route-href';
import CantInstallPluginNotice, { isPluginInstallBlocked } from '../cant-install-plugin-notice';
import GoBackLink from '../go-back-link';
import {
	getFeatureCheckoutReturnUrl,
	getPricingCheckoutBackUrl,
} from '../my-jetpack-tab-panel/utils';
import ProductDetailCard from '../product-detail-card';
import ProductDetailCardSkeleton from '../product-detail-card/skeleton';
import { getProductConfigs } from './config';
import InterstitialHeading from './interstitial-heading';
import ProductInterstitial from './product-interstitial';
import { reloadIfActivationChangesAdminMenu } from './reload-after-activation';
import styles from './style.module.scss';

/**
 * Universal PricingInterstitial component
 *
 * @param {object} props      - Component props.
 * @param {string} props.slug - Product slug.
 * @return {object} PricingInterstitial react component.
 */
export default function PricingInterstitial( { slug } ) {
	const config = getProductConfigs()[ slug ];
	const isDesktop = useViewportMatch( 'xlarge' );
	const { detail, isLoading: isProductLoading } = useProduct( slug );
	const {
		bundleSlug,
		isNewBundleOffer,
		isResolving: isBundleOfferResolving,
	} = useBundleOffer( config?.bundle );
	const { detail: bundleDetail, isLoading: isBundleLoading } = useProduct( bundleSlug );
	const { recordEvent } = useAnalytics();
	const { onClickGoBack, backTo } = useGoBack( { slug, fallback: MyJetpackRoutes.Features } );
	const { activate, isPending: isActivating } = useActivatePlugins( slug );
	const myJetpackCheckoutUri = getFeatureCheckoutReturnUrl() || getMyJetpackUrl();
	const { siteIsRegistering, handleRegisterSite } = useMyJetpackConnection( {
		skipUserConnection: true,
		redirectUri: detail?.postActivationUrl || null,
		from: productsFrom( slug ),
	} );
	const navigateToMyJetpackOverviewPage = useMyJetpackNavigate( MyJetpackRoutes.Home );

	// Track which button is currently loading ('free', 'paid', 'bundle', or null)
	const [ loadingButton, setLoadingButton ] = useState( null );

	// Setup checkout workflows like ProductDetailCard does
	const { admin_url: adminUrl, suffix: siteSuffix } = getScriptData().site;
	const paidCheckoutRedirectUrl = detail?.postActivationUrl || myJetpackCheckoutUri;
	const bundleCheckoutRedirectUrl = bundleDetail?.postActivationUrl || myJetpackCheckoutUri;
	// Only Boost names this page for checkout's Back; for other products checkout picks the page.
	const checkoutBackUrl = slug === 'boost' ? getPricingCheckoutBackUrl() : undefined;

	const { run: paidCheckoutRun } = useProductCheckoutWorkflow( {
		productSlug:
			detail?.pricingForUi?.tiers?.upgraded?.wpcomProductSlug ||
			detail?.pricingForUi?.wpcomProductSlug,
		redirectUrl: paidCheckoutRedirectUrl,
		siteSuffix,
		adminUrl,
		connectAfterCheckout: true,
		from: 'my-jetpack',
		useBlogIdSuffix: true,
		checkoutBackUrl,
	} );

	const { run: bundleCheckoutRun } = useProductCheckoutWorkflow( {
		productSlug: bundleDetail?.pricingForUi?.wpcomProductSlug,
		redirectUrl: bundleCheckoutRedirectUrl,
		siteSuffix,
		adminUrl,
		connectAfterCheckout: true,
		from: 'my-jetpack',
		useBlogIdSuffix: true,
		checkoutBackUrl,
	} );

	const { run: freeCheckoutRun } = useProductCheckoutWorkflow( {
		productSlug: detail?.pricingForUi?.wpcomFreeProductSlug,
		redirectUrl: paidCheckoutRedirectUrl,
		siteSuffix,
		adminUrl,
		connectAfterCheckout: true,
		from: 'my-jetpack',
		useBlogIdSuffix: true,
		checkoutBackUrl,
	} );

	const { run: runSearchFreeActivation, isPending: isActivatingSearchFree } =
		useActivateSearchFreeProduct( { sendToCheckout: freeCheckoutRun } );

	// Shaped like the checkout runs `clickHandler` invokes, so it can stand in for one.
	const searchFreeActivationRun = useCallback(
		( _event, postCheckoutUrl ) => {
			const redirect = postCheckoutUrl || paidCheckoutRedirectUrl;
			runSearchFreeActivation( {
				checkoutRedirect: redirect,
				onSuccess: () => {
					window.location.href = redirect;
				},
			} );
		},
		[ paidCheckoutRedirectUrl, runSearchFreeActivation ]
	);

	// Disable all buttons when any action is in progress or data is loading.
	const buttonsDisabled = Boolean( loadingButton ) || isProductLoading || isActivatingSearchFree;
	const cantInstallPlugin = isPluginInstallBlocked(
		detail?.status,
		getMyJetpackWindowInitialState( 'fileSystemWriteAccess' )
	);

	// Handle tiered pricing like trunk does - check for tiers.upgraded first
	const productPricing = useMemo( () => {
		return detail?.pricingForUi?.tiers?.upgraded
			? {
					...detail.pricingForUi.tiers.upgraded,
					// Calculate monthly prices from annual if needed
					fullPricePerMonth: tierPricePerMonth( detail.pricingForUi.tiers.upgraded.fullPrice ),
					discountPricePerMonth: tierPricePerMonth(
						detail.pricingForUi.tiers.upgraded.discountPrice
					),
				}
			: detail?.pricingForUi;
	}, [ detail?.pricingForUi ] );

	const bundlePricing = useMemo( () => {
		return bundleDetail?.pricingForUi;
	}, [ bundleDetail?.pricingForUi ] );

	const recordView = useCallback( () => {
		recordEvent( 'jetpack_myjetpack_product_interstitial_view', { product: slug } );
	}, [ recordEvent, slug ] );
	useEffect( recordView, [ recordView ] );
	useAdminShellScreenReturn( recordView );

	// Reset loading button when activation completes or site registration completes
	useEffect( () => {
		if ( ! isActivating && ! siteIsRegistering && ! isActivatingSearchFree ) {
			setLoadingButton( null );
		}
	}, [ isActivating, siteIsRegistering, isActivatingSearchFree ] );

	const getProductSlugForTrackEvent = useCallback(
		( isFree = false ) => {
			if ( isFree ) {
				return '';
			}
			if ( slug === 'crm' ) {
				return 'jetpack-crm';
			}
			if ( detail?.pricingForUi?.tiers?.upgraded?.wpcomProductSlug ) {
				return detail.pricingForUi.tiers.upgraded.wpcomProductSlug;
			}
			return detail?.pricingForUi?.wpcomProductSlug;
		},
		[ slug, detail?.pricingForUi ]
	);

	const trackProductOrBundleClick = useCallback(
		options => {
			const {
				customSlug = null,
				isFreePlan = false,
				ctaText = null,
				tier = null,
				hasDiscount = false,
			} = options || {};
			const productSlug = customSlug ? customSlug : ( config?.bundle ?? slug );
			recordEvent( 'jetpack_myjetpack_product_interstitial_add_link_click', {
				product: productSlug,
				product_slug: getProductSlugForTrackEvent( isFreePlan ),
				cta_text: ctaText,
				tier_selected: tier,
				has_discount: hasDiscount,
			} );
		},
		[ recordEvent, slug, getProductSlugForTrackEvent, config?.bundle ]
	);

	const clickHandler = useCallback(
		( { checkout, product, tier } ) => {
			if ( product?.isBundle ) {
				// Get straight to the checkout page for bundles.
				try {
					checkout?.();
				} catch ( error ) {
					recordEvent( 'jetpack_myjetpack_interstitial_loading_error', {
						product_slug: slug,
						error_type: 'checkout_failed',
						tier_attempted: 'bundle',
						error_message: error?.message || 'Bundle checkout failed',
					} );
					throw error; // Re-throw to preserve existing behavior
				}
				return;
			}

			activate(
				{ productId: slug },
				{
					onError: error => {
						recordEvent( 'jetpack_myjetpack_interstitial_loading_error', {
							product_slug: slug,
							error_type: 'plugin_activation_failed',
							tier_attempted: tier || 'unknown',
							error_message: error?.message || 'Unknown activation error',
						} );
					},
					onSettled: activatedProduct => {
						const postCheckoutUrl = activatedProduct?.post_checkout_url || myJetpackCheckoutUri;

						// there is a separate hasRequiredTier, but it is not implemented
						const hasPaidPlanForProduct = product?.hasPaidPlanForProduct;
						// Products like Search have wpcomFreeProductSlug, meaning even their "free" tier needs purchase
						const hasPurchasableFree = !! product?.pricingForUi?.wpcomFreeProductSlug;
						let isFree;
						if ( tier === 'free' && ! hasPurchasableFree ) {
							isFree = true;
						} else if ( tier ) {
							isFree = product?.pricingForUi?.tiers?.[ tier ]?.isFree;
						} else {
							isFree = product?.pricingForUi?.isFree;
						}
						const isUpgradeToHigherTier =
							tier && product?.pricingForUi?.tiers?.[ tier ] && ! isFree && product?.isUpgradable;
						const needsPurchase = ( ! isFree && ! hasPaidPlanForProduct ) || isUpgradeToHigherTier;

						// If no purchase is needed, redirect the user to the product screen.
						if ( ! needsPurchase ) {
							// for free products, we still initiate the site connection
							handleRegisterSite()
								.then( postRegisterRedirectUri => {
									if ( postRegisterRedirectUri ) {
										// Redirect to the product's admin page
										window.location.href = postRegisterRedirectUri;
									} else if ( ! reloadIfActivationChangesAdminMenu( slug, product?.title ) ) {
										// Fall back to the My Jetpack overview page.
										return navigateToMyJetpackOverviewPage();
									}
								} )
								.catch( error => {
									recordEvent( 'jetpack_myjetpack_interstitial_loading_error', {
										product_slug: slug,
										error_type: 'site_registration_failed',
										tier_attempted: tier || 'unknown',
										error_message: error?.message || 'Site registration failed',
									} );
									throw error; // Re-throw to preserve existing behavior
								} );

							return;
						}

						// If the product is CRM, redirect the user to the Jetpack CRM pricing page.
						// This is done because CRM is not part of the WP billing system
						// and we can't send them to checkout like we can with the rest of the products
						if ( product.pluginSlug === 'zero-bs-crm' && ! hasPaidPlanForProduct ) {
							window.location.href = 'https://jetpackcrm.com/pricing/';
							return;
						}

						// Redirect to the checkout page.
						try {
							checkout?.( null, postCheckoutUrl );
						} catch ( error ) {
							recordEvent( 'jetpack_myjetpack_interstitial_loading_error', {
								product_slug: slug,
								error_type: 'checkout_failed',
								tier_attempted: tier || 'unknown',
								error_message: error?.message || 'Checkout failed',
							} );
							throw error; // Re-throw to preserve existing behavior
						}
					},
				}
			);
		},
		[
			myJetpackCheckoutUri,
			slug,
			activate,
			handleRegisterSite,
			navigateToMyJetpackOverviewPage,
			recordEvent,
		]
	);

	const handleGetProduct = useCallback( () => {
		setLoadingButton( 'paid' );

		// Calculate discount for paid tier
		const paidHasDiscount =
			productPricing?.discountPricePerMonth &&
			productPricing.discountPricePerMonth < productPricing.fullPricePerMonth;

		trackProductOrBundleClick( {
			ctaText: config?.tiers?.paid?.cta,
			tier: 'paid',
			hasDiscount: paidHasDiscount || false,
		} );
		clickHandler( { checkout: paidCheckoutRun, product: detail, tier: 'paid' } );
	}, [
		trackProductOrBundleClick,
		clickHandler,
		paidCheckoutRun,
		detail,
		config?.tiers?.paid?.cta,
		productPricing,
	] );

	const handleGetBundle = useCallback( () => {
		if ( config?.bundle ) {
			setLoadingButton( 'bundle' );

			// Calculate discount for bundle
			const bundleHasDiscount =
				bundlePricing?.discountPricePerMonth &&
				bundlePricing.discountPricePerMonth < bundlePricing.fullPricePerMonth;

			trackProductOrBundleClick( {
				customSlug: config.bundle,
				ctaText: config?.tiers?.bundle?.cta,
				tier: 'bundle',
				hasDiscount: bundleHasDiscount || false,
			} );
			clickHandler( { checkout: bundleCheckoutRun, product: bundleDetail, tier: 'bundle' } );
		}
	}, [
		trackProductOrBundleClick,
		clickHandler,
		bundleCheckoutRun,
		bundleDetail,
		config,
		bundlePricing,
	] );

	const handleGetBundleOffer = useCallback(
		( checkout, product ) => {
			setLoadingButton( 'bundle' );
			recordEvent( 'jetpack_myjetpack_product_interstitial_add_link_click', {
				product: bundleSlug,
				product_slug: product.pricingForUi.wpcomProductSlug,
				tier_selected: 'bundle',
			} );
			clickHandler( { checkout, product, tier: 'bundle' } );
		},
		[ bundleSlug, recordEvent, clickHandler ]
	);

	const { update: updateInterstitialsState } = useInterstitialsState();

	const handleFreeActivation = useCallback( () => {
		if ( ! config?.tiers?.free ) {
			return;
		}
		setLoadingButton( 'free' );
		trackProductOrBundleClick( {
			isFreePlan: true,
			ctaText: config.tiers.free.cta,
			tier: 'free',
			hasDiscount: false, // Free tier never has discount
		} );

		// Products like Search have wpcomFreeProductSlug, so they need checkout even for free
		const hasPurchasableFree = !! detail?.pricingForUi?.wpcomFreeProductSlug;
		let checkout = hasPurchasableFree ? freeCheckoutRun : null;
		// Search grants its free product in place, and only falls back to that checkout.
		if ( hasPurchasableFree && slug === 'search' ) {
			checkout = searchFreeActivationRun;
		}

		updateInterstitialsState(
			{ [ slug ]: true },
			{
				onSettled() {
					clickHandler( { checkout, product: detail, tier: 'free' } );
				},
			}
		);
	}, [
		trackProductOrBundleClick,
		clickHandler,
		detail,
		config?.tiers?.free,
		freeCheckoutRun,
		searchFreeActivationRun,
		updateInterstitialsState,
		slug,
	] );

	const handleLicenseActivationClick = useCallback( () => {
		recordEvent( 'jetpack_myjetpack_interstitial_license_link_click', {
			product_slug: slug,
		} );
	}, [ recordEvent, slug ] );

	const handleGoBack = useCallback(
		event => {
			recordEvent( 'jetpack_myjetpack_interstitial_go_back', {
				product_slug: slug,
			} );

			// Call the original go back functionality
			onClickGoBack( event );
		},
		[ recordEvent, slug, onClickGoBack ]
	);

	// If no config exists, fallback to old ProductInterstitial
	if ( ! config ) {
		return <ProductInterstitial slug={ slug } installsPlugin={ true } />;
	}

	// Get currency code with USD fallback
	const currencyCode = productPricing?.currencyCode || bundlePricing?.currencyCode || 'USD';

	const showBundleOffer =
		! isBundleOfferResolving &&
		isNewBundleOffer &&
		( bundleDetail?.pricingForUi?.available === true || bundleDetail?.hasPaidPlanForProduct );
	const compareBundle =
		( slug === 'backup' || slug === 'social' ) &&
		( isBundleOfferResolving || ( bundleSlug === 'pro' && showBundleOffer ) );
	const bundleOffer = showBundleOffer && (
		<ProductDetailCard
			slug={ bundleSlug }
			isUpsell
			onClick={ handleGetBundleOffer }
			isFetching={ buttonsDisabled }
			asPricingHeader={ compareBundle }
			hideTOS={ compareBundle }
			checkoutBackUrl={ checkoutBackUrl }
		/>
	);
	const getTierLabel = ( name, tier ) => {
		if ( ! tier ) {
			return '';
		}
		if ( slug !== 'social' || ! isDesktop ) {
			return tier.label;
		}
		return (
			<>
				<span className="screen-reader-text">{ name } </span>
				{ tier.included
					? __( 'Included', 'jetpack-my-jetpack' )
					: __( 'Not included', 'jetpack-my-jetpack' ) }
			</>
		);
	};
	const freeHeader = config.tiers.free && (
		<PricingTableHeader title={ config.tiers.free.name }>
			<ProductPrice
				price={ 0 }
				legend=""
				currency={ currencyCode }
				hidePriceFraction
				variant="simple"
			/>
			<Button
				className={ styles[ 'tier-cta' ] }
				variant="outline"
				onClick={ handleFreeActivation }
				loading={ loadingButton === 'free' }
				disabled={ buttonsDisabled || cantInstallPlugin }
			>
				{ config.tiers.free.cta }
			</Button>
		</PricingTableHeader>
	);
	const showComparisonPrice = compareBundle || slug === 'social';
	const paidHeader = (
		<PricingTableHeader title={ config.tiers.paid.name }>
			{ ! productPricing && <Spinner className={ styles.spinner } /> }
			{ productPricing && showComparisonPrice && <ComparisonPrice pricing={ productPricing } /> }
			{ productPricing && ! showComparisonPrice && (
				<ProductPrice
					price={ productPricing.fullPricePerMonth }
					offPrice={
						productPricing.discountPricePerMonth === productPricing.fullPricePerMonth
							? null
							: productPricing.discountPricePerMonth
					}
					legend="/month, billed yearly"
					currency={ currencyCode }
					hidePriceFraction
					variant="simple"
				/>
			) }
			<Button
				className={ styles[ 'tier-cta' ] }
				onClick={ handleGetProduct }
				loading={ loadingButton === 'paid' }
				disabled={ buttonsDisabled || cantInstallPlugin }
			>
				{ config.tiers.paid.cta }
			</Button>
		</PricingTableHeader>
	);

	return (
		<>
			<InterstitialHeading name={ detail?.title } />
			<AdminPage
				showBackground={ false }
				breadcrumbs={
					<GoBackLink
						onClick={ handleGoBack }
						to={ backTo }
						label={ __( 'My Jetpack', 'jetpack-my-jetpack' ) }
					/>
				}
				actions={
					<ButtonLink
						size="compact"
						variant="outline"
						href={ getMyJetpackRouteUrl( '/add-license' ) }
						onClick={ handleLicenseActivationClick }
					>
						{ __( 'Use license key', 'jetpack-my-jetpack' ) }
					</ButtonLink>
				}
			>
				<Container
					className={ styles.interstitialContainer }
					horizontalSpacing={ 3 }
					horizontalGap={ 2 }
				>
					{ cantInstallPlugin && (
						<Col>
							<CantInstallPluginNotice
								productName={ detail.title }
								pluginSlug={ detail.pluginSlug }
							/>
						</Col>
					) }
					<Col>
						{ compareBundle ? (
							<BundlePricingTable
								title={ config.title }
								headerLogo={ config.logo && <config.logo height={ 32 } /> }
								features={ config.features }
								isLoading={ isBundleOfferResolving }
								bundleFeatures={ bundleDetail?.features }
								freeHeader={ freeHeader }
								productHeader={ paidHeader }
								bundleHeader={ bundleOffer }
							/>
						) : (
							<PricingTable
								title={ config.title }
								items={ config.features }
								showIntroOfferDisclaimer={ false }
								headerLogo={ config.logo ? <config.logo height={ 32 } /> : null }
								breakpoint="xlarge"
							>
								{ config.tiers.free && (
									<PricingTableColumn className={ styles[ 'pricing-column' ] }>
										{ freeHeader }
										{ config.features.map( ( feature, index ) => (
											<PricingTableItem
												key={ index }
												isIncluded={ feature.free?.included || false }
												label={ getTierLabel( feature.name, feature.free ) }
											/>
										) ) }
									</PricingTableColumn>
								) }
								<PricingTableColumn primary className={ styles[ 'pricing-column' ] }>
									{ paidHeader }
									{ config.features.map( ( feature, index ) => (
										<PricingTableItem
											key={ index }
											isIncluded={ feature.paid.included }
											label={ getTierLabel( feature.name, feature.paid ) }
										/>
									) ) }
								</PricingTableColumn>
								{ ! isBundleOfferResolving && ! isNewBundleOffer && (
									<PricingTableColumn className={ styles[ 'pricing-column' ] }>
										<PricingTableHeader title={ config.tiers.bundle.name }>
											{ bundlePricing ? (
												<ProductPrice
													price={ bundlePricing.fullPricePerMonth }
													offPrice={ bundlePricing.discountPricePerMonth }
													legend="/month, billed yearly"
													currency={ currencyCode }
													hidePriceFraction
													variant="simple"
												/>
											) : (
												<Spinner className={ styles.spinner } />
											) }
											<Button
												className={ styles[ 'tier-cta' ] }
												variant="outline"
												onClick={ handleGetBundle }
												loading={ loadingButton === 'bundle' }
												disabled={ buttonsDisabled || isBundleLoading }
											>
												{ config.tiers.bundle.cta }
											</Button>
										</PricingTableHeader>
										{ config.features.map( ( feature, index ) => (
											<PricingTableItem
												key={ index }
												isIncluded={ feature.bundle.included }
												label={ feature.bundle.label }
											/>
										) ) }
									</PricingTableColumn>
								) }
							</PricingTable>
						) }
					</Col>
					{ isBundleOfferResolving && ! compareBundle && (
						<Col>
							<ProductDetailCardSkeleton />
						</Col>
					) }
					{ showBundleOffer && ! compareBundle && <Col>{ bundleOffer }</Col> }
				</Container>
			</AdminPage>
		</>
	);
}
