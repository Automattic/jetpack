import type { ReactNode } from 'react';

export type ProductPricing = {
	fullPrice: number;
	discountPrice?: number;
	couponDiscount?: number | null;
	productTerm?: string;
	currencyCode: string;
	fullPricePerMonth?: number;
	discountPricePerMonth?: number;
	introductoryOffer?: {
		reason?: unknown;
		intervalUnit?: string | null;
		intervalCount?: number | null;
		transitionAfterRenewalCount?: number | null;
	} | null;
};

export type ProductPriceProps = {
	/** Catalog amounts before monthly display rounding. */
	pricing?: ProductPricing | null;

	/**
	 * Product price.
	 */
	price?: number;

	/**
	 * Product price with discount.
	 */
	offPrice?: number;

	/**
	 * Percentage calculated before rounding prices for display, e.g. 40 for 40% off.
	 */
	discountPercentage?: number;

	/**
	 * Product currency code.
	 */
	currency?: string;

	/**
	 * Product legend.
	 */
	legend?: string;

	/**
	 * Show the not off price.
	 */
	showNotOffPrice?: boolean;

	/**
	 * Force the price as a not off price.
	 */
	isNotConvenientPrice?: boolean;

	/**
	 * Hides the price fraction if fraction is zero.
	 */
	hidePriceFraction?: boolean;

	/**
	 * Hides discount label
	 */
	hideDiscountLabel?: boolean;

	/**
	 * Custom promo label
	 */
	promoLabel?: string;

	/**
	 * Alternative legend with HTML syntax
	 */
	children?: ReactNode;

	/**
	 * Component variant
	 */
	variant?: 'default' | 'simple';
};

export type PriceProps = {
	/**
	 * Price value.
	 */
	value: number;

	/**
	 * Price currency code.
	 */
	currency: string;

	/**
	 * True when it is an off price.
	 */
	isOff: boolean;

	/**
	 * Hides the price fraction if fraction is zero.
	 */
	hidePriceFraction?: boolean;

	/**
	 * Inline layout - symbol same size and positioned inline with the number.
	 */
	inline?: boolean;
};
