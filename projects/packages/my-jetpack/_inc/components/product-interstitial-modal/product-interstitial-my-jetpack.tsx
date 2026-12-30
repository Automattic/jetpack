import { ProductPrice, getRedirectUrl } from '@automattic/jetpack-components';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { createInterpolateElement } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Link } from '@wordpress/ui';
import { useCallback } from 'react';
import useProduct from '../../data/products/use-product';
import useAnalytics from '../../hooks/use-analytics';
import LoadingBlock from '../loading-block';
import {
	ProductInterstitialModal,
	ProductInterstitialFeatureList,
	ProductInterstitialModalCta,
} from '.';
import type { FC, ReactElement, ReactNode } from 'react';

interface ProductInterstitialPluginProps {
	/**
	 * Child elements to be rendered within the placement
	 */
	children?: ReactNode;
	/**
	 * Product slug
	 */
	slug: string;
	/**
	 * Callback function to be called when the modal is opened
	 */
	onOpen?: () => void;
	/**
	 * Callback function to be called when the modal is closed
	 */
	onClose?: () => void;
	/**
	 * Optional description for the product that overwrites the description from the product details
	 */
	description?: string;
	/**
	 * Optional features for the product that overwrites the features from the product details
	 */
	features?: string[];
}

/**
 * Component that handles the placement of product interstitial content for a product slug
 *
 * @param {ProductInterstitialPluginProps} props - Component properties
 * @return {ReactElement|null} The rendered component
 */
const ProductInterstitialPlugin: FC< ProductInterstitialPluginProps > = ( {
	slug,
	children,
	onOpen,
	onClose,
	description,
	features,
	...props
} ) => {
	const { recordEvent } = useAnalytics();
	const { detail, isLoading } = useProduct( slug );
	const {
		title,
		longDescription: detailDescription,
		features: detailFeatures,
		pricingForUi,
	} = detail;

	// allow plugins to overwrite the description and features from the product details
	const modalDescription = description || detailDescription;
	const modalFeatures = features || detailFeatures;

	const priceSource = slug === 'boost' ? pricingForUi?.tiers?.upgraded : pricingForUi;

	const priceComponent = isLoading ? (
		<LoadingBlock width="100%" height="100px" />
	) : (
		<ProductPrice pricing={ priceSource } hideDiscountLabel={ false } />
	);

	const handleOpen = useCallback( () => {
		recordEvent( 'jetpack_modal_interstitial_open', {
			placement: 'product-page',
			context: 'my-jetpack',
			product_slug: slug,
		} );
		onOpen?.();
	}, [ recordEvent, slug, onOpen ] );

	const handleClose = useCallback( () => {
		recordEvent( 'jetpack_modal_interstitial_close', {
			placement: 'product-page',
			context: 'my-jetpack',
			product_slug: slug,
		} );
		onClose?.();
	}, [ recordEvent, slug, onClose ] );

	let additionalContent = null;

	if ( slug === 'jetpack-ai' ) {
		additionalContent = (
			<p>
				{ createInterpolateElement(
					__(
						'* Limits apply for high request capacity. <link>Learn more about it here</link>.',
						'jetpack-my-jetpack'
					),
					{
						link: <Link href={ getRedirectUrl( 'ai-assistant-fair-usage-policy' ) } openInNewTab />,
					}
				) }
			</p>
		);
	}

	return (
		<ProductInterstitialModal
			title={ title }
			description={ modalDescription }
			priceComponent={ priceComponent }
			modalMainButton={ <ProductInterstitialModalCta slug={ slug } /> }
			onOpen={ handleOpen }
			onClose={ handleClose }
			isLoading={ isLoading }
			{ ...props }
		>
			<>
				{ ( isLoading || modalFeatures ) && (
					<ProductInterstitialFeatureList isLoading={ isLoading } features={ modalFeatures } />
				) }
				{ additionalContent }
				{ children }
			</>
		</ProductInterstitialModal>
	);
};

const ProductInterstitialPluginWithQueryClient: FC< ProductInterstitialPluginProps > = props => {
	const queryClient = new QueryClient();

	return (
		<QueryClientProvider client={ queryClient }>
			<ProductInterstitialPlugin { ...props } />
		</QueryClientProvider>
	);
};

export default ProductInterstitialPluginWithQueryClient;
