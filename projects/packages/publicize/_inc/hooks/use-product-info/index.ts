import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { useEffect, useState } from 'react';
import type { PricingInfo, ProOffer } from './types';

type Products = {
	social?: { pricing_for_ui?: PricingInfo };
	pro?: ProOffer;
};

/**
 * Hook to retrieve the product info for the pricing page.
 *
 * @return The product info containing the currency and the plan prices.
 */
export default function useProductInfo() {
	const [ products, setProducts ] = useState< Products | null >( null );

	useEffect( () => {
		apiFetch< Products | null >( {
			path: addQueryArgs( '/my-jetpack/v1/site/products', { products: 'social,pro' } ),
		} )
			.then( result => setProducts( result ?? {} ) )
			.catch( () => setProducts( {} ) );
	}, [] );

	const pricing = products?.social?.pricing_for_ui;
	const pro = products?.pro;
	const plan = pro?.pricing_for_ui;
	const canOfferPro =
		plan?.catalog_available === true &&
		plan.available === true &&
		pro.has_paid_plan_for_product === false &&
		plan.wpcom_product_slug &&
		plan.currency_code &&
		Number.isFinite( Number( plan.full_price ) ) &&
		plan.full_price > 0 &&
		( plan.product_term === 'year' || plan.product_term === 'two years' );

	return {
		social: pricing?.full_price != null ? pricing : null,
		pro: canOfferPro ? pro : null,
		isLoading: products === null,
	};
}
