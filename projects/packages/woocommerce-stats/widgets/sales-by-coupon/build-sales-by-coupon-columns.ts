/**
 * External dependencies
 */
import { __ } from '@wordpress/i18n';
import type { ColumnInput } from '@automattic/jetpack-premium-analytics-sdk';

type CouponRow = {
	coupon_code: string;
	total_sales: number;
};

/** The sales of orders that used any coupon outside the top ones, each order counted once. */
export type OtherSales = {
	value: number;
	previousValue?: number;
};

/**
 * The top coupons as columns, then Other. The comparison figures follow the same coupons.
 *
 * Other comes from its own summary rather than from adding up the remaining coupons: an order that
 * used two of them is in both of their sales.
 *
 * @param {CouponRow[]|undefined} items           - The period's coupons, ranked.
 * @param {CouponRow[]|undefined} comparisonItems - The comparison period's coupons; undefined while the comparison is off.
 * @param {number}                top             - How many coupons get a column of their own.
 * @param {OtherSales|undefined}  other           - Other's sales; undefined while there is no Other or it is loading.
 * @return {ColumnInput[]} The columns, or none without coupons.
 */
export function buildSalesByCouponColumns(
	items: readonly CouponRow[] | undefined,
	comparisonItems: readonly CouponRow[] | undefined,
	top: number,
	other?: OtherSales
): ColumnInput[] {
	if ( ! items?.length ) {
		return [];
	}

	const previous = new Map(
		( comparisonItems ?? [] ).map( item => [ item.coupon_code, item.total_sales ] )
	);

	const columns: ColumnInput[] = items.slice( 0, top ).map( item => ( {
		label: item.coupon_code,
		value: item.total_sales,
		previousValue: comparisonItems ? ( previous.get( item.coupon_code ) ?? 0 ) : undefined,
	} ) );

	if ( items.length > top && other ) {
		columns.push( {
			label: __( 'Other', 'jetpack-woocommerce-stats-pkg' ),
			value: other.value,
			// Undefined until Other's comparison arrives, so no delta shows against a stand-in 0.
			previousValue: comparisonItems ? other.previousValue : undefined,
		} );
	}

	return columns;
}
