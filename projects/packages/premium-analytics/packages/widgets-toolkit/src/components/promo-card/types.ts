/**
 * External dependencies
 */
import type { Promo } from '@jetpack-premium-analytics/data';

/**
 * What the card hands a promo's render module.
 */
export type PromoRenderProps = {
	promo: Promo;
	/**
	 * Records a click on the promo, under the label of what was clicked.
	 */
	trackClick: ( label: string ) => void;
};
