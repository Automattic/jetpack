import { createSelector } from '@wordpress/data';

const amount = value => {
	if ( typeof value === 'string' && value.trim() ) {
		value = Number( value );
	}
	return Number.isFinite( value ) ? value : undefined;
};

const getProductPricing = createSelector(
	( { searchPricing } ) => {
		const {
			full_price,
			discount_price,
			currency_code,
			coupon_discount,
			introductory_offer: offer,
			product_term,
		} = searchPricing;
		return {
			fullPrice: amount( full_price ) ?? 0,
			discountPrice: amount( discount_price ),
			currencyCode: currency_code ?? 'USD',
			productTerm: product_term ?? 'year',
			couponDiscount: amount( coupon_discount ),
			introductoryOffer: offer && {
				intervalUnit: offer.interval_unit,
				intervalCount: offer.interval_count,
				transitionAfterRenewalCount: offer.transition_after_renewal_count,
				reason: offer.reason,
			},
		};
	},
	state => [ state.searchPricing ]
);

const getAdditionalUnitPrice = state => {
	return Number.isFinite( +state.searchPricing.per_unit_fee )
		? +state.searchPricing.per_unit_fee / 12
		: null;
};

const searchPricingSelectors = {
	getSearchPricing: state => state.searchPricing,
	getProductPricing,
	isNewPricing202208: state => state.searchPricing.pricing_version >= '202208',
	getPaidRequestsLimit: state => state.searchPricing.monthly_search_request_limit ?? 10000,
	getPaidRecordsLimit: state => state.searchPricing.record_limit ?? 10000,
	getAdditionalUnitQuantity: state => state.searchPricing.quantity_per_unit,
	getAdditionalUnitPrice,
};

export default searchPricingSelectors;
