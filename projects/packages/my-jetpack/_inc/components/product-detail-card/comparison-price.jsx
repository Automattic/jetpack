import { ProductPrice } from '@automattic/jetpack-components';
import { __, sprintf } from '@wordpress/i18n';

const isFirstMonth = offer => offer?.intervalUnit === 'month' && offer.intervalCount === 1;

/**
 * Describe the selected billing interval.
 *
 * @param {object} pricing - Catalog pricing for the selected term.
 * @return {string} Billing description.
 */
export function getPriceDescription( pricing ) {
	const { introductoryOffer, productTerm, fullPricePerMonth } = pricing;
	if ( ! introductoryOffer?.reason && isFirstMonth( introductoryOffer ) ) {
		return sprintf(
			// translators: %s is the monthly price for a product
			__( 'trial for the first month, then $%s /month, billed yearly', 'jetpack-my-jetpack' ),
			fullPricePerMonth
		);
	}
	if ( productTerm === 'two years' ) {
		return __( '/month, paid every two years', 'jetpack-my-jetpack' );
	}
	if ( productTerm === 'year' ) {
		return __( '/month, paid yearly', 'jetpack-my-jetpack' );
	}
	return __( '/month', 'jetpack-my-jetpack', /* dummy arg to avoid bad minification */ 0 );
}

/**
 * Render a comparison price using the full term amounts for the first-year discount.
 *
 * @param {object} props         - Price options.
 * @param {object} props.pricing - Catalog pricing for the selected term.
 * @return {object} Price and billing description.
 */
export default function ComparisonPrice( { pricing } ) {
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
		annualOffer && price < fullPricePerMonth && fullPrice > discountPrice && discountPrice != null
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
