/**
 * External dependencies
 */
import {
	Columns,
	describeError,
	useWidgetRootContext,
	type ColumnInput,
	type DataFormat,
} from '@automattic/jetpack-premium-analytics-sdk';
import { __ } from '@wordpress/i18n';
import { useMemo } from 'react';
/**
 * Internal dependencies
 */
import { useReportCustomers, type FilterCondition } from '../reports';
import { getReportAvailability } from './report-availability';

const CURRENCY_FORMAT: DataFormat = { type: 'currency', options: { useMultipliers: true } };
const CUSTOMER_TYPE_REQUEST = {
	provider: 'auto',
	reportFields: [ 'new_customer_sales', 'returning_customer_sales' ],
} as const;

type RevenueByCustomerTypeProps = {
	/** The product types the revenue counts; every type when omitted. */
	filters?: FilterCondition[];
};

/**
 * Revenue from returning customers against new ones, one column each per period, read under
 * the widget root for its report params.
 *
 * @param {RevenueByCustomerTypeProps} props - The component props.
 * @return {JSX.Element} The columns, or the loading, error, empty or unavailable state of their report.
 */
export function RevenueByCustomerType( { filters }: RevenueByCustomerTypeProps ) {
	const { reportParams } = useWidgetRootContext();
	const params = useMemo(
		() => ( filters ? { ...reportParams, filters } : reportParams ),
		[ reportParams, filters ]
	);
	const report = useReportCustomers( params, CUSTOMER_TYPE_REQUEST );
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
	} = report;
	const { isRefused, unavailable } = getReportAvailability(
		report,
		CUSTOMER_TYPE_REQUEST.reportFields
	);
	const isUnavailable = !! unavailable;
	const summary = isUnavailable ? undefined : primary.data?.summary;
	const previous = isUnavailable ? undefined : comparison.data?.summary;

	// The categories are fixed, so the skeleton knows its two columns before the data arrives.
	// Without figures every bar is empty, so the chart shows its empty or unavailable state.
	const columns = useMemo< ColumnInput[] >(
		() => [
			{
				label: __( 'Returning', 'jetpack-woocommerce-stats-pkg' ),
				value: summary?.returning_customer_sales ?? 0,
				previousValue: previous?.returning_customer_sales ?? null,
			},
			{
				label: __( 'New', 'jetpack-woocommerce-stats-pkg' ),
				value: summary?.new_customer_sales ?? 0,
				previousValue: previous?.new_customer_sales ?? null,
			},
		],
		[ summary, previous ]
	);

	return (
		<Columns
			columns={ columns }
			status={ {
				isLoading,
				isFetching,
				// The queries keep the previous range's data on screen, so an error only shows without it.
				isError: isError && ! hasData && ! isRefused,
				hasComparison,
				refetch,
			} }
			error={ describeError( error, {
				retryDescription: __(
					"We couldn't load customer revenue data. Please try again in a moment.",
					'jetpack-woocommerce-stats-pkg'
				),
				onRetry: refetch,
			} ) }
			empty={ unavailable }
			format={ CURRENCY_FORMAT }
		/>
	);
}
