import mapObjectKeysToCamel from './to-camel';
import type { ProductCamelCase, ProductSnakeCase } from '../types';

const monthsByTerm: Record< string, number > = { year: 12, 'two years': 24 };

// A missing or unusable catalog price stays undefined instead of NaN, so ProductPrice shows no amount for it.
const perMonth = ( price: number | null | undefined, months: number ) => {
	if ( price == null ) {
		return undefined;
	}
	const monthly = price / months;
	return Number.isFinite( monthly ) ? Math.round( monthly * 100 ) / 100 : undefined;
};

const catalogPrice = ( value: number | string ) => {
	if ( typeof value === 'string' ) {
		return value.trim() ? Number( value ) : NaN;
	}
	return value;
};

const preparePricing = ( pricing: ProductCamelCase[ 'pricingForUi' ] ) => {
	const months = monthsByTerm[ pricing.productTerm ] || 1;
	const fullPrice = catalogPrice( pricing.fullPrice );
	const discountPrice = catalogPrice( pricing.discountPrice );
	return {
		...pricing,
		fullPrice,
		discountPrice,
		fullPricePerMonth: perMonth( fullPrice, months ),
		discountPricePerMonth: perMonth( discountPrice, months ),
	};
};

export const prepareProductData = ( product: ProductSnakeCase ) => {
	// The mapObjectKeysToCamel is typed correctly, however we are adding new fields
	// to the product object that don't exist on the global state object
	// Therefore we still need to cast the object to the correct type
	const camelProduct = mapObjectKeysToCamel( product ) as ProductCamelCase;

	camelProduct.features = camelProduct.features || [];
	camelProduct.supportedProducts = camelProduct.supportedProducts || [];

	if ( camelProduct.pricingForUi ) {
		camelProduct.pricingForUi = preparePricing( camelProduct.pricingForUi );
		const upgraded = camelProduct.pricingForUi.tiers?.upgraded;
		if ( upgraded ) {
			upgraded.fullPrice = catalogPrice( upgraded.fullPrice );
			upgraded.discountPrice = catalogPrice( upgraded.discountPrice );
		}
		camelProduct.pricingForUi.terms = camelProduct.pricingForUi.terms?.map( term =>
			preparePricing( term as ProductCamelCase[ 'pricingForUi' ] )
		);
	}

	return camelProduct;
};
