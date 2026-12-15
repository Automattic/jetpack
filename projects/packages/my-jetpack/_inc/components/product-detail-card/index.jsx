import {
	CheckmarkIcon,
	getIconBySlug,
	getRedirectUrl,
	PricingTableHeader,
	ProductPrice,
	Text as JetpackText,
	TermsOfService,
} from '@automattic/jetpack-components';
import { useProductCheckoutWorkflow } from '@automattic/jetpack-connection';
import { formatCurrency, getCurrencyObject } from '@automattic/number-formatters';
import { __, sprintf } from '@wordpress/i18n';
import { Icon, check, plus } from '@wordpress/icons';
import { Link, Notice, SelectControl, Text } from '@wordpress/ui';
import clsx from 'clsx';
import { Fragment, useCallback, useState, useEffect } from 'react';
import useProduct from '../../data/products/use-product';
import { getMyJetpackWindowInitialState } from '../../data/utils/get-my-jetpack-window-state';
import { tierPricePerMonth } from '../../data/utils/prepare-product-data';
import useAnalytics from '../../hooks/use-analytics';
import { useRedirectToReferrer } from '../../hooks/use-redirect-to-referrer';
import CantInstallPluginNotice, { isPluginInstallBlocked } from '../cant-install-plugin-notice';
import LoadingBlock from '../loading-block';
import { getFeatureCheckoutReturnUrl } from '../my-jetpack-tab-panel/utils';
import ProductDetailButton from '../product-detail-button';
import BundleCardHeader from './bundle-card-header';
import styles from './style.module.scss';

/**
 * React component to render the price.
 *
 * @param {object} props          - Component props.
 * @param {string} props.value    - Product price
 * @param {string} props.currency - Product current code
 * @param {string} props.isOld    - True when the product price is old
 * @return {object}                Price react component.
 */
function Price( { value, currency, isOld } ) {
	if ( ! value || ! currency ) {
		return null;
	}

	const priceObject = getCurrencyObject( value, currency );

	const classNames = clsx( styles.price, {
		[ styles[ 'is-old' ] ]: isOld,
	} );

	const SupSymbol = <sup>{ priceObject.symbol }</sup>;
	const SupFraction = <sup>{ priceObject.fraction }</sup>;
	const PriceTag = (
		<p>
			<Text render={ SupSymbol } variant="heading-xl"></Text>
			{ priceObject.integer }
			<Text render={ SupFraction } variant="heading-xl"></Text>
		</p>
	);
	return <Text className={ classNames } variant="heading-2xl" render={ PriceTag }></Text>;
}

/**
 * Product Detail component.
 *
 * @param {object}                    props                        - Component props.
 * @param {string}                    props.slug                   - Product slug
 * @param {Function}                  props.onClick                - Callback for Call To Action button click
 * @param {Function}                  props.trackButtonClick       - Function to call for tracking clicks on Call To Action button
 * @param {string}                    props.className              - A className to be concat with default ones
 * @param {boolean}                   props.preferProductName      - Use product name instead of title
 * @param {import('react').ReactNode} props.supportingInfo         - Complementary links or support/legal text
 * @param {string}                    [props.ctaButtonLabel]       - The label for the Call To Action button
 * @param {boolean}                   [props.hideTOS]              - Whether to hide the Terms of Service text
 * @param {number}                    [props.quantity]             - The quantity of the product to purchase
 * @param {boolean}                   [props.highlightLastFeature] - Whether to highlight the last feature of the list of features
 * @param {boolean}                   [props.isFetching]           - Whether the product is being activated
 * @param {boolean}                   [props.isFetchingSuccess]    - Whether the product was activated successfully
 * @param {boolean}                   [props.isUpsell]             - Whether the product is an upsell
 * @param {boolean}                   [props.asPricingHeader]      - Render the purchase controls in a pricing table.
 * @return {object}                               ProductDetailCard react component.
 */
const ProductDetailCard = ( {
	slug,
	onClick,
	trackButtonClick = () => {},
	className,
	preferProductName,
	supportingInfo,
	ctaButtonLabel = null,
	hideTOS = false,
	quantity = null,
	highlightLastFeature = false,
	isFetching = false,
	isFetchingSuccess = false,
	isUpsell = false,
	asPricingHeader = false,
} ) => {
	const {
		fileSystemWriteAccess = 'no',
		siteSuffix = '',
		adminUrl = '',
		myJetpackCheckoutUri = '',
	} = getMyJetpackWindowInitialState();

	const { detail, isLoading: isProductLoading } = useProduct( slug );
	const { detail: proDetail } = useProduct( 'pro' );
	const isProExperience =
		slug === 'pro' ||
		proDetail?.pricingForUi?.catalogAvailable === true ||
		( detail?.isBundle && detail?.pricingForUi?.available === false );

	const {
		name,
		title,
		longDescription,
		features,
		disclaimers,
		pricingForUi,
		isBundle,
		supportedProducts,
		hasPaidPlanForProduct,
		status,
		pluginSlug,
		postCheckoutUrl,
		managePaidPlanPurchaseUrl,
	} = detail;

	const [ selectedTerm, setSelectedTerm ] = useState( '' );
	const handleTermChange = useCallback( term => setSelectedTerm( term?.value ?? '' ), [] );
	const availableTerms = asPricingHeader
		? []
		: pricingForUi?.terms?.filter( term => term.available === true ) || [];
	const selectedPricing =
		availableTerms.find( term => term.wpcomProductSlug === selectedTerm ) ||
		availableTerms[ 0 ] ||
		pricingForUi;
	const bundleUnavailable =
		isBundle && isProExperience && ! hasPaidPlanForProduct && selectedPricing?.available !== true;
	const manageBundle = isBundle && hasPaidPlanForProduct && isProExperience;
	const termLabels = {
		year: __( 'Yearly', 'jetpack-my-jetpack' ),
		'two years': __( 'Every two years', 'jetpack-my-jetpack' ),
		month: __( 'Monthly', 'jetpack-my-jetpack' ),
	};

	const isBundleUpsell = isBundle && isUpsell;

	const {
		isFree,
		trialAvailable,
		fullPricePerMonth: price,
		currencyCode,
		discountPricePerMonth: discountPrice,
		wpcomProductSlug,
		wpcomFreeProductSlug,
		introductoryOffer,
		productTerm,
	} = selectedPricing || {};

	const { recordEvent } = useAnalytics();

	/*
	 * Product needs purchase when:
	 * - it's not free
	 * - it does not have a required plan
	 *
	 * Or when:
	 * - it's a quantity-based product
	 */
	const needsPurchase = ( ! isFree && ! hasPaidPlanForProduct ) || quantity != null;

	// Redirect to the referrer URL when the `redirect_to_referrer` query param is present.
	const referrerURL = useRedirectToReferrer();

	/*
	 * Function to handle the redirect URL selection.
	 * - postCheckoutUrl is the URL provided by the product API and is the preferred URL
	 * - referrerURL is the referrer URL, in case the redirect_to_referrer flag was provided
	 * - the feature's details, when the pricing page was opened from one
	 * - myJetpackCheckoutUri is the default URL
	 */
	const getCheckoutRedirectUrl = useCallback( () => {
		if ( postCheckoutUrl ) {
			return postCheckoutUrl;
		}

		if ( referrerURL ) {
			return referrerURL;
		}

		return getFeatureCheckoutReturnUrl() || myJetpackCheckoutUri;
	}, [ postCheckoutUrl, referrerURL, myJetpackCheckoutUri ] );

	const checkoutRedirectUrl = getCheckoutRedirectUrl();

	const { run: mainCheckoutRedirect, hasCheckoutStarted: hasMainCheckoutStarted } =
		useProductCheckoutWorkflow( {
			productSlug: wpcomProductSlug,
			redirectUrl: checkoutRedirectUrl,
			siteSuffix,
			adminUrl,
			connectAfterCheckout: true,
			from: 'my-jetpack',
			quantity,
			useBlogIdSuffix: true,
		} );

	const { run: trialCheckoutRedirect, hasCheckoutStarted: hasTrialCheckoutStarted } =
		useProductCheckoutWorkflow( {
			productSlug: wpcomFreeProductSlug,
			redirectUrl: checkoutRedirectUrl,
			siteSuffix,
			adminUrl,
			connectAfterCheckout: true,
			from: 'my-jetpack',
			quantity,
			useBlogIdSuffix: true,
		} );

	// Suppported products icons.
	const icons = isBundleUpsell
		? supportedProducts
				.map( iconSlug => [
					iconSlug,
					getIconBySlug( iconSlug === 'jetpack-ai' ? 'ai' : iconSlug ),
				] )
				.filter( ( [ , SupportedProductIcon ] ) => SupportedProductIcon )
				.map( ( [ iconSlug, SupportedProductIcon ], i ) => (
					<span key={ iconSlug } className={ styles[ 'product-bundle-icon-item' ] }>
						{ i > 0 && <Icon className={ styles[ 'plus-icon' ] } icon={ plus } size={ 14 } /> }
						<SupportedProductIcon size={ 24 } />
					</span>
				) )
		: null;

	let priceDescription;
	if ( introductoryOffer?.intervalUnit === 'month' && introductoryOffer?.intervalCount === 1 ) {
		priceDescription = sprintf(
			// translators: %s is the monthly price for a product
			__( 'trial for the first month, then $%s /month, billed yearly', 'jetpack-my-jetpack' ),
			price
		);
	} else if ( productTerm === 'two years' ) {
		priceDescription = __( '/month, paid every two years', 'jetpack-my-jetpack' );
	} else if ( productTerm === 'year' ) {
		priceDescription = __( '/month, paid yearly', 'jetpack-my-jetpack' );
	} else {
		priceDescription = __(
			'/month',
			'jetpack-my-jetpack',
			/* dummy arg to avoid bad minification */ 0
		);
	}

	const disclaimerClickHandler = useCallback(
		id => {
			recordEvent( 'jetpack_myjetpack_product_card_disclaimer_click', {
				id: id,
				product: slug,
			} );
		},
		[ slug, recordEvent ]
	);

	/**
	 * Temporary ProductIcon component.
	 * Todo: Fix in product-icons component.
	 * https://github.com/Automattic/jetpack/issues/23640
	 *
	 * @param {object} props      - Component props.
	 * @param {string} props.slug - Product icon slug
	 * @return {object}            Icon Product component.
	 */
	function ProductIcon( { slug: iconSlug } ) {
		const ProIcon = getIconBySlug( iconSlug === 'pro' ? 'jetpack' : iconSlug );
		if ( ! ProIcon ) {
			return null;
		}

		return (
			<div className={ styles[ 'product-icon' ] }>
				<ProIcon />
			</div>
		);
	}

	const hasTrialButton =
		( ! isBundleUpsell || ( isBundleUpsell && ! hasPaidPlanForProduct ) ) && trialAvailable;

	// If we prefer the product name, use that everywhere instead of the title
	const productMoniker = name && preferProductName ? name : title;
	const defaultCtaLabel =
		! isBundleUpsell && hasPaidPlanForProduct
			? sprintf(
					/* translators: %s: product name. */
					__( 'Install %s', 'jetpack-my-jetpack' ),
					productMoniker
				)
			: sprintf(
					/* translators: %s: the product name. */
					__( 'Get %s', 'jetpack-my-jetpack' ),
					productMoniker
				);
	const ctaLabel = manageBundle
		? __( 'Manage plan', 'jetpack-my-jetpack' )
		: ctaButtonLabel || defaultCtaLabel;

	const clickHandler = useCallback( () => {
		trackButtonClick( { cta_text: ctaLabel } );
		if ( bundleUnavailable ) {
			return;
		}
		if ( manageBundle ) {
			window.location.href = managePaidPlanPurchaseUrl;
			return;
		}
		onClick?.( mainCheckoutRedirect, { ...detail, pricingForUi: selectedPricing } );
	}, [
		onClick,
		trackButtonClick,
		mainCheckoutRedirect,
		detail,
		ctaLabel,
		bundleUnavailable,
		manageBundle,
		managePaidPlanPurchaseUrl,
		selectedPricing,
	] );

	const trialClickHandler = useCallback( () => {
		trackButtonClick( { custom_slug: wpcomFreeProductSlug, cta_text: 'Start for free' } );
		onClick?.( trialCheckoutRedirect, detail );
	}, [ onClick, trackButtonClick, trialCheckoutRedirect, wpcomFreeProductSlug, detail ] );

	const productPrice = introductoryOffer?.reason ? price : discountPrice;
	const showAnnualDiscount =
		productTerm === 'year' &&
		productPrice < price &&
		( ! introductoryOffer ||
			( introductoryOffer.intervalUnit === 'year' && introductoryOffer.intervalCount === 1 ) ||
			( introductoryOffer.intervalUnit === 'month' && introductoryOffer.intervalCount === 12 ) );

	if ( isBundleUpsell && bundleUnavailable ) {
		return null;
	}
	const cantInstallPlugin = isPluginInstallBlocked( status, fileSystemWriteAccess );
	const termOptions = availableTerms.map( term => ( {
		label: termLabels[ term.productTerm ],
		value: term.wpcomProductSlug,
	} ) );

	const purchaseControls = (
		<>
			{ isProductLoading && <LoadingBlock width="100%" height="70px" spaceBelow /> }
			{ asPricingHeader && needsPurchase && ! bundleUnavailable && productPrice && (
				<ProductPrice
					// ProductPrice calculates the percentage before formatting the monthly amounts.
					price={
						showAnnualDiscount
							? ( tierPricePerMonth( selectedPricing.fullPrice ) ?? price )
							: productPrice
					}
					offPrice={
						showAnnualDiscount
							? ( tierPricePerMonth( selectedPricing.discountPrice ) ?? productPrice )
							: null
					}
					currency={ currencyCode }
					legend={ priceDescription }
					hidePriceFraction
					variant="simple"
				/>
			) }

			{ isBundle && needsPurchase && availableTerms.length > 0 && (
				<SelectControl
					label={ __( 'Billing term', 'jetpack-my-jetpack' ) }
					value={ termOptions.find( term => term.value === selectedPricing.wpcomProductSlug ) }
					items={ termOptions }
					onValueChange={ handleTermChange }
				/>
			) }
			{ bundleUnavailable && (
				<Notice.Root intent="info" role="status">
					<Notice.Description>
						{ pricingForUi?.requiresSupport
							? __(
									'This plan change requires assistance from our support team.',
									'jetpack-my-jetpack'
								)
							: __(
									'This plan is currently unavailable for purchase.',
									'jetpack-my-jetpack'
								) }{ ' ' }
						<Link href={ getRedirectUrl( 'jetpack-contact-support' ) } openInNewTab>
							{ __( 'Contact support', 'jetpack-my-jetpack' ) }
						</Link>
					</Notice.Description>
				</Notice.Root>
			) }
			{ ! asPricingHeader && needsPurchase && ! bundleUnavailable && productPrice && (
				<>
					{ isBundle && availableTerms.length > 0 && (
						<p>
							{ sprintf(
								/* translators: %s: the total price charged for the billing term. */
								__( '%s billed per term', 'jetpack-my-jetpack' ),
								formatCurrency( selectedPricing.discountPrice, currencyCode )
							) }
						</p>
					) }

					<div className={ styles[ 'price-container' ] }>
						<Price value={ productPrice } currency={ currencyCode } isOld={ false } />
						{ productPrice < price && (
							<Price value={ price } currency={ currencyCode } isOld={ true } />
						) }
					</div>
					<Text
						className={ styles[ 'price-description' ] }
						variant="body-lg"
						style={ {
							margin: '0 0 var(--wpds-dimension-gap-xl, 24px)',
						} }
						render={ <p>{ priceDescription }</p> }
					></Text>
				</>
			) }

			{ isFree && (
				<>
					<Text
						variant="heading-2xl"
						style={ {
							margin: '0 0 var(--wpds-dimension-gap-xl, 24px)',
						} }
						render={ <h2>{ __( 'Free', 'jetpack-my-jetpack' ) }</h2> }
					></Text>
				</>
			) }

			{ cantInstallPlugin && (
				<CantInstallPluginNotice productName={ productMoniker } pluginSlug={ pluginSlug } />
			) }

			{ ! hideTOS && ! bundleUnavailable && ! manageBundle && (
				<div className={ styles[ 'tos-container' ] }>
					<TermsOfService
						agreeButtonLabel={
							hasTrialButton
								? sprintf(
										/* translators: %s: the call-to-action label. */
										__( '%s or Start for free', 'jetpack-my-jetpack' ),
										ctaLabel
									)
								: ctaLabel
						}
					/>
				</div>
			) }

			{ ( ! isBundleUpsell || ( isBundleUpsell && ! hasPaidPlanForProduct ) ) && (
				<ProductDetailCardButton
					component={ ProductDetailButton }
					onClick={ clickHandler }
					hasMainCheckoutStarted={ hasMainCheckoutStarted }
					isFetching={ isFetching }
					isFetchingSuccess={ isFetchingSuccess }
					cantInstallPlugin={
						( cantInstallPlugin && ! ( isBundle && isProExperience ) ) ||
						bundleUnavailable ||
						( isProductLoading && isProExperience ) ||
						( manageBundle && ! managePaidPlanPurchaseUrl )
					}
					isPrimary={ ! isBundleUpsell }
					className={ styles[ 'checkout-button' ] }
					label={ ctaLabel }
				/>
			) }

			{ ! isBundleUpsell && trialAvailable && ! hasPaidPlanForProduct && (
				<ProductDetailCardButton
					component={ ProductDetailButton }
					onClick={ trialClickHandler }
					hasMainCheckoutStarted={ hasTrialCheckoutStarted }
					isFetching={ isFetching }
					isFetchingSuccess={ isFetchingSuccess }
					cantInstallPlugin={ cantInstallPlugin }
					isPrimary={ false }
					className={ [ styles[ 'checkout-button' ], styles[ 'free-product-checkout-button' ] ] }
					label={ __( 'Start for free', 'jetpack-my-jetpack' ) }
				/>
			) }

			{ disclaimers.length > 0 && (
				<div className={ styles.disclaimers }>
					{ disclaimers.map( ( disclaimer, id ) => {
						const { text, link_text = null, url = null } = disclaimer;

						const disclaimerBody = (
							<>
								{ `${ text } ` }
								{ url && link_text && (
									<Link
										openInNewTab
										// Ignoring rule so I can pass ID to analytics in order to tell which disclaimer was clicked if there is more than one
										/* eslint-disable react/jsx-no-bind */
										onClick={ () => disclaimerClickHandler( id ) }
										href={ url }
										target="_blank"
										rel="noopener noreferrer"
									>
										{ link_text }
									</Link>
								) }
							</>
						);

						return (
							<Fragment key={ `disclaimer-${ id }` }>
								<Text
									variant="body-sm"
									style={ {
										margin: 0,
									} }
									render={ <p>{ disclaimerBody }</p> }
								></Text>
							</Fragment>
						);
					} ) }
				</div>
			) }

			{ isBundleUpsell && hasPaidPlanForProduct && (
				<div className={ styles[ 'product-has-required-plan' ] }>
					<CheckmarkIcon size={ 36 } />
					<Text
						variant="body-lg"
						style={ { margin: 0 } }
						render={ <p>{ __( 'Active on your site', 'jetpack-my-jetpack' ) }</p> }
					></Text>
				</div>
			) }
		</>
	);

	if ( asPricingHeader ) {
		const header = (
			<PricingTableHeader title={ productMoniker }>{ purchaseControls }</PricingTableHeader>
		);
		return isBundleUpsell ? (
			<div className={ styles[ 'bundle-pricing-header' ] }>
				<BundleCardHeader />
				{ header }
			</div>
		) : (
			header
		);
	}

	return (
		<div
			className={ clsx( styles.card, className, {
				[ styles[ 'is-bundle-card' ] ]: isBundleUpsell,
			} ) }
		>
			{ isBundleUpsell && <BundleCardHeader /> }
			<div className={ styles.container }>
				{ isBundleUpsell && <div className={ styles[ 'product-bundle-icons' ] }>{ icons }</div> }
				<ProductIcon slug={ slug } />

				<Text
					variant="heading-2xl"
					style={ {
						margin: '0 0 var(--wpds-dimension-gap-xl, 24px)',
					} }
					render={ <h2>{ productMoniker }</h2> }
				></Text>
				{ isProductLoading ? (
					<LoadingBlock width="100%" height="75px" spaceBelow />
				) : (
					<>
						<Text
							variant="body-lg"
							style={ {
								margin: 0,
								marginBottom: 'var(--wpds-dimension-gap-xl, 24px)',
							} }
							render={ <p>{ longDescription }</p> }
						></Text>
					</>
				) }

				{ isProductLoading ? (
					<LoadingBlock width="100%" height="250px" spaceBelow />
				) : (
					<ul
						className={ clsx( styles.features, {
							[ styles[ 'highlight-last-feature' ] ]: highlightLastFeature,
						} ) }
					>
						{ features.map( ( feature, id ) => (
							<Fragment key={ `feature-${ id }` }>
								{ /* Inline bottom margin rather than the `.features li` rule: an inline
								   style on Text wins over the stylesheet class, so the row gap lives here. */ }
								<Text
									variant="body-lg"
									style={ {
										margin: '0 0 var(--wpds-dimension-gap-sm, 8px)',
									} }
									render={
										<li>
											<Icon icon={ check } size={ 24 } />
											{ feature }
										</li>
									}
								></Text>
							</Fragment>
						) ) }
					</ul>
				) }

				{ purchaseControls }
				{ supportingInfo && (
					<>
						<Text
							className={ styles[ 'supporting-info' ] }
							variant="body-sm"
							style={ { margin: 0 } }
							render={ <p>{ supportingInfo }</p> }
						></Text>
					</>
				) }
			</div>
		</div>
	);
};

const ProductDetailCardButton = ( {
	component,
	onClick,
	hasMainCheckoutStarted,
	isFetching,
	isFetchingSuccess,
	cantInstallPlugin,
	isPrimary,
	className,
	label,
} ) => {
	const [ isButtonLoading, setIsButtonLoading ] = useState( false );

	useEffect( () => {
		// If activation was successful, we will be redirecting the user
		// so we don't want them to be able to click the button again.
		if ( ! isFetching && ! isFetchingSuccess ) {
			setIsButtonLoading( false );
		}
	}, [ isFetching, isFetchingSuccess ] );

	// If a button was clicked, we should only show the loading state for that button.
	const shouldShowLoadingState = hasMainCheckoutStarted || isButtonLoading;
	// If the any buttons are loading, or we are in the process
	// of rediredcting the user, we should disable all buttons.
	const shouldDisableButton =
		hasMainCheckoutStarted || cantInstallPlugin || isFetching || isFetchingSuccess;

	const handleClick = () => {
		setIsButtonLoading( true );
		onClick();
	};

	// NOTE: intentionally NOT migrated to @wordpress/ui Text. This is not a
	// typography use — Text is overloaded here as a render-passthrough that
	// forwards button props (onClick, isLoading, disabled, isPrimary) to the
	// `component` (ProductDetailButton). @wordpress/ui Text's `render` prop
	// does not forward arbitrary props to the rendered element, so this site
	// belongs to the Button migration track, not the Text one.
	return (
		<JetpackText
			component={ component }
			onClick={ handleClick }
			isLoading={ shouldShowLoadingState }
			disabled={ shouldDisableButton }
			isPrimary={ isPrimary }
			className={ className }
			variant="body"
		>
			{ label }
		</JetpackText>
	);
};

export default ProductDetailCard;
