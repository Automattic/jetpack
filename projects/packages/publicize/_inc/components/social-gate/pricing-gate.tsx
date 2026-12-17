import { PricingTableHeader, ProductPrice, ThemeProvider } from '@automattic/jetpack-components';
import {
	BundlePricingHeader,
	BundlePricingTable,
	ComparisonPrice,
	getSocialConfig,
} from '@automattic/jetpack-components/bundle-pricing-table';
import getRedirectUrl from '@automattic/jetpack-components/tools/jp-redirect';
import useProductCheckoutWorkflow from '@automattic/jetpack-connection/hooks/use-product-checkout-workflow';
import { getScriptData } from '@automattic/jetpack-script-data';
import { useDispatch, useSelect } from '@wordpress/data';
import { useCallback } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, ButtonLink } from '@wordpress/ui';
import { addQueryArgs } from '@wordpress/url';
import useProductInfo from '../../hooks/use-product-info';
import { store as socialStore } from '../../social-store';
import { getRefreshPlanQuery, getSocialAdminPageUrl, getSocialScriptData } from '../../utils';
import type { PricingInfo, ProOffer } from '../../hooks/use-product-info/types';
import type { JSX } from 'react';

const catalogAmount = ( amount?: number | string ) => {
	if ( typeof amount === 'string' ) {
		return amount.trim() ? Number( amount ) : undefined;
	}
	return amount;
};

const getComparisonPricing = ( pricing: PricingInfo ) => {
	const offer = pricing.introductory_offer;
	return {
		currencyCode: pricing.currency_code || 'USD',
		couponDiscount: catalogAmount( pricing.coupon_discount ),
		fullPrice: catalogAmount( pricing.full_price ) ?? NaN,
		discountPrice: catalogAmount( pricing.discount_price ),
		productTerm: pricing.product_term ?? 'year',
		introductoryOffer: offer && {
			reason: offer.reason,
			intervalUnit: offer.interval_unit,
			intervalCount: offer.interval_count,
			transitionAfterRenewalCount: offer.transition_after_renewal_count,
		},
	};
};

/**
 * Offer the default eligible Pro billing term.
 *
 * @param props       - Component props.
 * @param props.offer - Pro catalog entry.
 * @return The Pro purchase controls.
 */
function ProHeader( { offer }: { offer: ProOffer } ) {
	const pricing = offer.pricing_for_ui;
	const nonce = getSocialScriptData().nonces?.refresh_plan;
	const { run, hasCheckoutStarted } = useProductCheckoutWorkflow( {
		productSlug: pricing.wpcom_product_slug,
		redirectUrl: nonce
			? addQueryArgs( getSocialAdminPageUrl(), { refresh_plan_data: 1, _wpnonce: nonce } )
			: getSocialAdminPageUrl(),
		siteSuffix: getScriptData().site.suffix,
		from: 'jetpack-social',
		useBlogIdSuffix: true,
		connectAfterCheckout: true,
	} );

	return (
		<BundlePricingHeader>
			<PricingTableHeader title="Jetpack Pro">
				<ComparisonPrice pricing={ getComparisonPricing( pricing ) } />
				<Button
					variant="outline"
					onClick={ run }
					loading={ hasCheckoutStarted }
					disabled={ hasCheckoutStarted }
				>
					{ __( 'Get Jetpack Pro', 'jetpack-publicize-pkg' ) }
				</Button>
			</PricingTableHeader>
		</BundlePricingHeader>
	);
}

/**
 * Compare Social plans while keeping activation and dismissal on the dashboard.
 *
 * @param props           - Component props.
 * @param props.onDismiss - Called after the nudge is dismissed.
 * @return The pricing gate.
 */
export default function PricingGate( { onDismiss }: { onDismiss: VoidFunction } ): JSX.Element {
	const { social, pro, isLoading } = useProductInfo();
	const { title, logo: Logo, features, tiers } = getSocialConfig();
	const {
		wpcom: { blog_id: blogID },
		suffix: siteSuffix,
	} = getScriptData().site;
	const currency = social?.currency_code || 'USD';

	const { setShowPricingPage, updateSocialModuleSettings } = useDispatch( socialStore );
	const isEnabling = useSelect(
		select => select( socialStore ).isSavingSocialModuleSettings(),
		[]
	);
	const { is_publicize_enabled: isSocialEnabled } = getSocialScriptData();

	const getSocialUrl = getRedirectUrl( 'jetpack-social-v1-plan-plugin-admin-page', {
		site: blogID ? blogID.toString() : siteSuffix,
		query: getRefreshPlanQuery(),
	} );

	const onStartForFree = useCallback( async () => {
		if ( ! isSocialEnabled ) {
			await updateSocialModuleSettings( { publicize: true } );
		}
		setShowPricingPage( false );
		if ( ! isSocialEnabled ) {
			window.location.reload();
			return;
		}
		onDismiss();
	}, [ isSocialEnabled, updateSocialModuleSettings, setShowPricingPage, onDismiss ] );

	return (
		<ThemeProvider>
			<div className="jetpack-social-pricing">
				<BundlePricingTable
					title={ title }
					headerLogo={ <Logo height={ 32 } /> }
					features={ features }
					isLoading={ isLoading }
					bundleFeatures={ pro?.features }
					bundleHeader={ pro && <ProHeader offer={ pro } /> }
					freeHeader={
						tiers.free && (
							<PricingTableHeader title={ tiers.free.name }>
								<ProductPrice
									price={ 0 }
									currency={ currency }
									legend=""
									hidePriceFraction
									variant="simple"
								/>
								<Button
									variant="outline"
									onClick={ onStartForFree }
									loading={ isEnabling }
									loadingAnnouncement={ __( 'Please wait…', 'jetpack-publicize-pkg' ) }
									disabled={ isEnabling }
								>
									{ tiers.free.cta }
								</Button>
							</PricingTableHeader>
						)
					}
					productHeader={
						<PricingTableHeader title={ tiers.paid.name }>
							{ social && <ComparisonPrice pricing={ getComparisonPricing( social ) } /> }
							<ButtonLink variant="solid" href={ getSocialUrl }>
								{ tiers.paid.cta }
							</ButtonLink>
						</PricingTableHeader>
					}
				/>
			</div>
		</ThemeProvider>
	);
}
