import { formatCurrency } from '@automattic/number-formatters';
import { __, _n, sprintf } from '@wordpress/i18n';
import type { ProductPricing } from './types.ts';

/**
 * Prefer the catalog percentage when the offer reduces the price.
 *
 * @param before     - Regular amount.
 * @param after      - Discounted amount for the same interval.
 * @param percentage - Catalog percentage, when available.
 * @return Rounded discount percentage.
 */
export function getDiscountPercentage(
	before?: number,
	after?: number,
	percentage?: number | null
) {
	if (
		before == null ||
		after == null ||
		after < 0 ||
		after >= before ||
		! Number.isFinite( before - after )
	) {
		return 0;
	}
	const validPercentage =
		percentage != null && percentage > 0 && percentage <= 100 && Number.isFinite( percentage );
	const rounded = Math.round(
		validPercentage ? percentage : ( ( before - after ) / before ) * 100
	);
	return after === 0 ? 100 : Math.min( rounded, 99 );
}

const monthsByTerm: Record< string, number > = { year: 12, 'two years': 24, month: 1 };

const monthly = ( amount: number | undefined, months: number ) =>
	amount != null && Number.isFinite( amount )
		? Math.round( ( amount / months ) * 100 ) / 100
		: undefined;

/**
 * Resolve the monthly display amounts and the discount for the actual offer interval.
 *
 * @param pricing - Catalog entry for the selected term.
 * @return Display prices and billing interval.
 */
export function getProductPrice( pricing: ProductPricing ) {
	const { fullPrice, discountPrice, productTerm = 'year', introductoryOffer: offer } = pricing;
	const months = monthsByTerm[ productTerm ] ?? 1;
	const price = pricing.fullPricePerMonth ?? monthly( fullPrice, months );
	const renewals = offer?.transitionAfterRenewalCount ?? 0;
	const interval = offer?.intervalCount;
	const unit = offer?.intervalUnit;
	if (
		offer &&
		( offer.reason ||
			! interval ||
			! Number.isInteger( interval ) ||
			interval < 1 ||
			( unit !== 'month' && unit !== 'year' ) ||
			! Number.isInteger( renewals ) ||
			renewals < 0 ||
			discountPrice == null ||
			! Number.isFinite( discountPrice ) )
	) {
		return {
			price,
			termPrice: fullPrice,
			offPrice: undefined,
			discountPercentage: 0,
			firstYear: false,
			introMonths: 0,
			offerMonths: 0,
		};
	}

	const offerMonths = interval && unit ? interval * monthsByTerm[ unit ] : months;
	const sameTerm = offerMonths === months;
	const sale =
		sameTerm && ! offer && pricing.discountPricePerMonth != null
			? pricing.discountPricePerMonth
			: monthly( discountPrice, offerMonths );
	const offPrice = price != null && sale != null && sale >= 0 && sale < price ? sale : undefined;
	// Monthly rounding can hide a discount on the billed total.
	const discountedTerm =
		sameTerm && discountPrice != null && discountPrice >= 0 && discountPrice < fullPrice;
	const termPrice = discountedTerm ? discountPrice : fullPrice;
	const introductoryRate = sameTerm
		? discountedTerm
		: sale != null && sale >= 0 && price != null && sale <= price;
	const introMonths = offer && introductoryRate ? offerMonths * ( renewals + 1 ) : 0;
	const firstYear = productTerm === 'year' && ( ! offer || ( sameTerm && introMonths === 12 ) );
	// A coupon applied to an introductory rate covers only part of the total savings.
	const discountPercentage = ! discountedTerm
		? 0
		: getDiscountPercentage( fullPrice, discountPrice, offer ? undefined : pricing.couponDiscount );
	return { price, termPrice, offPrice, discountPercentage, firstYear, introMonths, offerMonths };
}

/**
 * Describe the selected billing interval.
 *
 * @param pricing - Catalog entry for the selected term.
 * @param display - Validated offer and monthly prices.
 * @return Translated billing description.
 */
export function getPriceDescription(
	pricing: ProductPricing,
	display = getProductPrice( pricing )
) {
	const { productTerm = 'year', currencyCode } = pricing;
	const { price, introMonths, firstYear, offerMonths } = display;
	if ( firstYear && introMonths ) {
		return __( '/month for the first year, billed yearly', 'jetpack-components' );
	}
	if ( introMonths && price != null && pricing.discountPrice != null ) {
		const renewal = formatCurrency( price, currencyCode );
		if ( display.offPrice != null && introMonths === 1 && productTerm === 'year' ) {
			return sprintf(
				// translators: %s is the monthly price after the trial.
				__( 'trial for the first month, then %s /month, billed yearly', 'jetpack-components' ),
				renewal
			);
		}
		const charge = formatCurrency( pricing.discountPrice, currencyCode );
		let billing;
		if ( offerMonths === introMonths ) {
			billing = sprintf(
				// translators: %s is the single introductory payment.
				__( '%s upfront', 'jetpack-components' ),
				charge
			);
		} else if ( offerMonths === 1 ) {
			billing = sprintf(
				// translators: %s is the monthly introductory payment.
				__( '%s monthly', 'jetpack-components' ),
				charge
			);
		} else {
			billing = sprintf(
				// translators: %1$s is the introductory payment, %2$d is the number of months per payment.
				_n( '%1$s every %2$d month', '%1$s every %2$d months', offerMonths, 'jetpack-components' ),
				charge,
				offerMonths
			);
		}
		return sprintf(
			// translators: %1$d is the introductory duration, %2$s is the introductory payment schedule, %3$s is the renewal price and term.
			_n(
				'/month for %1$d month (%2$s), then %3$s',
				'/month for %1$d months (%2$s), then %3$s',
				introMonths,
				'jetpack-components'
			),
			introMonths,
			billing,
			renewal + getBillingTerm( productTerm )
		);
	}
	return getBillingTerm( productTerm );
}

const getBillingTerm = ( productTerm: string ) => {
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
};
