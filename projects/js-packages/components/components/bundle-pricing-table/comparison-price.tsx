import { __, sprintf } from '@wordpress/i18n';
import ProductPrice from '../product-price/index.tsx';

type ComparisonPricing = {
	fullPrice: number;
	discountPrice?: number;
	productTerm: string;
	currencyCode: string;
	fullPricePerMonth: number;
	discountPricePerMonth?: number;
	introductoryOffer?: {
		reason?: string;
		intervalUnit?: string;
		intervalCount?: number;
	} | null;
};

const isFirstMonth = ( offer: ComparisonPricing[ 'introductoryOffer' ] ) =>
	offer?.intervalUnit === 'month' && offer.intervalCount === 1;

/**
 * Describe the selected billing interval.
 *
 * @param {object} pricing - Catalog pricing for the selected term.
 * @return {string} Billing description.
 */
export function getPriceDescription( pricing: ComparisonPricing ) {
	const { introductoryOffer, productTerm, fullPricePerMonth } = pricing;
	if ( ! introductoryOffer?.reason && isFirstMonth( introductoryOffer ) ) {
		return sprintf(
			// translators: %s is the monthly price for a product
			__( 'trial for the first month, then $%s /month, billed yearly', 'jetpack-components' ),
			String( fullPricePerMonth )
		);
	}
	if ( productTerm === 'two years' ) {
		return __( '/month, paid every two years', 'jetpack-components' );
	}
	if ( productTerm === 'year' ) {
		return __( '/month, paid yearly', 'jetpack-components' );
	}
	return __(
		'/month',
		'jetpack-components',
		// @ts-expect-error Keep the minifier from combining distinct translation calls.
		/* dummy arg to avoid bad minification */ 0
	);
}

/**
 * Render a comparison price using the full term amounts for the first-year discount.
 *
 * @param {object} props         - Price options.
 * @param {object} props.pricing - Catalog pricing for the selected term.
 * @return {object} Price and billing description.
 */
export function ComparisonPrice( { pricing }: { pricing: ComparisonPricing } ) {
	const {
		fullPrice,
		discountPrice,
		fullPricePerMonth,
		discountPricePerMonth,
		introductoryOffer,
		productTerm,
		currencyCode,
	} = pricing;
	const monthlyOffer = isFirstMonth( introductoryOffer ) ? discountPrice : discountPricePerMonth;
	const price = introductoryOffer?.reason
		? fullPricePerMonth
		: ( monthlyOffer ?? fullPricePerMonth );
	const annualOffer =
		productTerm === 'year' &&
		( ! introductoryOffer ||
			( introductoryOffer.intervalUnit === 'year' && introductoryOffer.intervalCount === 1 ) ||
			( introductoryOffer.intervalUnit === 'month' && introductoryOffer.intervalCount === 12 ) );
	const discountPercentage =
		annualOffer && price < fullPricePerMonth && discountPrice != null && fullPrice > discountPrice
			? Math.round( ( ( fullPrice - discountPrice ) / fullPrice ) * 100 )
			: 0;

	return (
		<ProductPrice
			price={ discountPercentage ? fullPricePerMonth : price }
			offPrice={ discountPercentage ? price : undefined }
			discountPercentage={ discountPercentage }
			currency={ currencyCode }
			legend={ getPriceDescription( pricing ) }
			hidePriceFraction
			variant="simple"
		/>
	);
}
