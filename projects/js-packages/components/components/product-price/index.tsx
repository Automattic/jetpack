/*
 * External dependencies
 */
import { formatCurrency } from '@automattic/number-formatters';
import { __, sprintf } from '@wordpress/i18n';
import clsx from 'clsx';
/*
 * Internal dependencies
 */
import Text from '../text/index.tsx';
import { Price } from './price.tsx';
import { getDiscountPercentage, getPriceDescription, getProductPrice } from './pricing.ts';
import styles from './style.module.scss';
import type { ProductPriceProps } from './types.ts';
import type { FC, ReactNode } from 'react';

/**
 * React component to render the price.
 *
 * @param {ProductPriceProps} props - Component props.
 * @return {ReactNode} Price react component.
 */
const ProductPrice: FC< ProductPriceProps > = ( {
	pricing,
	price,
	offPrice,
	discountPercentage,
	currency = '',
	showNotOffPrice = true,
	hideDiscountLabel = true,
	promoLabel = '',
	legend,
	isNotConvenientPrice = false,
	hidePriceFraction = false,
	children,
	variant = 'default',
} ) => {
	let firstYear = true;
	if ( pricing ) {
		const display = getProductPrice( pricing );
		( { price, offPrice, discountPercentage, firstYear } = display );
		currency = pricing.currencyCode;
		if ( variant === 'simple' && firstYear && offPrice != null && ! showNotOffPrice ) {
			legend ??= sprintf(
				// translators: %s is the annual renewal price.
				__( '/month for the first year, billed yearly, then %s/year', 'jetpack-components' ),
				formatCurrency( pricing.fullPrice, currency )
			);
		} else if ( variant !== 'simple' || ! firstYear || ! discountPercentage ) {
			legend ??= getPriceDescription( pricing, display );
		}
	}
	const currentPrice = offPrice ?? price;
	if ( currentPrice == null || ! currency ) {
		return null;
	}

	legend ??= __( '/month, paid yearly', 'jetpack-components' );
	const discount = discountPercentage ?? getDiscountPercentage( price, offPrice );
	showNotOffPrice = showNotOffPrice && offPrice != null && ( variant !== 'simple' || firstYear );
	const discountElt =
		discount > 0 &&
		( variant === 'simple'
			? sprintf(
					// translators: %d is the discount percentage.
					__( '%d%% off the first year', 'jetpack-components' ),
					discount
				)
			: sprintf(
					// translators: %d is the discount percentage.
					__( '%d%% off', 'jetpack-components' ),
					discount
				) );

	if ( variant === 'simple' ) {
		return (
			<div className={ styles.simple }>
				<div className={ styles.currentPrice }>
					<Price
						value={ currentPrice }
						currency={ currency }
						isOff={ ! isNotConvenientPrice }
						hidePriceFraction={ hidePriceFraction }
						inline={ true }
					/>
					<div>{ legend }</div>
				</div>

				{ showNotOffPrice && price != null && (
					<div className={ styles.originalPrice }>
						<Price
							value={ price }
							currency={ currency }
							isOff={ false }
							hidePriceFraction={ hidePriceFraction }
							inline={ true }
						/>
						<div>{ discountElt }</div>
					</div>
				) }
			</div>
		);
	}

	return (
		<>
			<div className={ styles.container }>
				<div className={ clsx( styles[ 'price-container' ], 'product-price_container' ) }>
					<Price
						value={ currentPrice }
						currency={ currency }
						isOff={ ! isNotConvenientPrice }
						hidePriceFraction={ hidePriceFraction }
					/>
					{ showNotOffPrice && price != null && (
						<Price
							value={ price }
							currency={ currency }
							isOff={ false }
							hidePriceFraction={ hidePriceFraction }
						/>
					) }
					{ ! hideDiscountLabel && discountElt && (
						<Text className={ clsx( styles[ 'promo-label' ], 'product-price_promo_label' ) }>
							{ discountElt }
						</Text>
					) }
				</div>
			</div>
			<div className={ styles.footer }>
				{ children ? (
					children
				) : (
					<Text className={ clsx( styles.legend, 'product-price_legend' ) }>{ legend }</Text>
				) }
				{ promoLabel && (
					<Text className={ clsx( styles[ 'promo-label' ], 'product-price_promo_label' ) }>
						{ promoLabel }
					</Text>
				) }
			</div>
		</>
	);
};

export default ProductPrice;
export * from './price.tsx';
export { getProductPrice, getPriceDescription } from './pricing.ts';
