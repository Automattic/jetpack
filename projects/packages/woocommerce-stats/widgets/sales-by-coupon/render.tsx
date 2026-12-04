/**
 * External dependencies
 */
import {
	Columns,
	describeError,
	useWidgetRootContext,
	WidgetRoot,
	type DataFormat,
	type ReportParamsFieldAttributes,
} from '@automattic/jetpack-premium-analytics-sdk';
import { __ } from '@wordpress/i18n';
import { useMemo } from 'react';
/**
 * Internal dependencies
 */
import { useReportCoupons } from '../../src/reports';
import { buildSalesByCouponColumns } from './build-sales-by-coupon-columns';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';

/**
 * No configurable attributes; the empty record allows host-provided fields, such as the report
 * params.
 */
export type SalesByCouponAttributes = Record< never, never >;

type SalesByCouponRenderAttributes = SalesByCouponAttributes &
	Partial< ReportParamsFieldAttributes >;

const CURRENCY_FORMAT: DataFormat = { type: 'currency', options: { useMultipliers: true } };

/** Top coupons charted individually; the rest are summed into an "Other" column. */
const TOP_COUPON_SEGMENTS = 3;

/**
 * Sales of the top coupons and of the rest as Other, one column each per period, read under the
 * widget root for its report params.
 *
 * @return {JSX.Element} The columns, or the loading, error or empty state of their report.
 */
function SalesByCoupon() {
	const { reportParams } = useWidgetRootContext();
	const {
		primary,
		comparison,
		hasComparison,
		isLoading,
		isFetching,
		hasData,
		isError,
		error,
		refetch,
	} = useReportCoupons( reportParams );

	// Other is every coupon outside the top ones, summarized so each order counts once.
	const topCodes = useMemo(
		() =>
			( primary.data?.data ?? [] ).slice( 0, TOP_COUPON_SEGMENTS ).map( item => item.coupon_code ),
		[ primary.data ]
	);
	const hasOther = ( primary.data?.data?.length ?? 0 ) > TOP_COUPON_SEGMENTS;
	const otherParams = useMemo(
		() => ( {
			...reportParams,
			filters: [
				...( reportParams.filters ?? [] ),
				{ key: 'coupon_code', value: topCodes, compare: 'NOT IN' as const },
			],
		} ),
		[ reportParams, topCodes ]
	);
	const other = useReportCoupons( otherParams, { enabled: hasOther } );

	const columns = useMemo(
		() =>
			buildSalesByCouponColumns(
				primary.data?.data,
				comparison.data?.data,
				TOP_COUPON_SEGMENTS,
				other.primary.data
					? {
							value: other.primary.data.summary.total_sales,
							previousValue: other.comparison.data?.summary.total_sales,
						}
					: undefined
			),
		[ primary.data, comparison.data, other.primary.data, other.comparison.data ]
	);

	return (
		<Columns
			columns={ columns }
			status={ {
				isLoading: isLoading || ( hasOther && other.isLoading ),
				isFetching: isFetching || other.isFetching,
				// The queries keep the previous range's data on screen, so an error only shows without it.
				isError: isError && ! hasData,
				hasComparison,
				refetch,
			} }
			error={ describeError( error, {
				retryDescription: __(
					"We couldn't load coupon sales data. Please try again in a moment.",
					'jetpack-woocommerce-stats-pkg'
				),
				onRetry: refetch,
			} ) }
			format={ CURRENCY_FORMAT }
		/>
	);
}

/**
 * The Sales by coupon widget.
 *
 * @param {WidgetRenderProps< SalesByCouponRenderAttributes >} props - The props the host passes.
 * @return {JSX.Element} The widget.
 */
export default function SalesByCouponRender( {
	attributes = {},
}: WidgetRenderProps< SalesByCouponRenderAttributes > ) {
	return (
		<WidgetRoot attributes={ attributes }>
			<SalesByCoupon />
		</WidgetRoot>
	);
}
