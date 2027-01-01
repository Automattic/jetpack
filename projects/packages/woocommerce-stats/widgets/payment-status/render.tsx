/**
 * External dependencies
 */
import {
	Donut,
	describeError,
	useWidgetRootContext,
	WidgetRoot,
	type DataFormat,
	type DonutSegmentInput,
	type ReportParamsFieldAttributes,
} from '@automattic/jetpack-premium-analytics-sdk';
import { __ } from '@wordpress/i18n';
import { useMemo } from 'react';
/**
 * Internal dependencies
 */
import { getReportAvailability } from '../../src/components/report-availability';
import { PAYMENT_STATUS_FILTERS, useReportOrders } from '../../src/reports';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';

/**
 * No configurable attributes; the empty record allows host-provided fields, such as the report
 * params.
 */
export type PaymentStatusAttributes = Record< never, never >;

type PaymentStatusRenderAttributes = PaymentStatusAttributes &
	Partial< ReportParamsFieldAttributes >;

const CURRENCY_FORMAT: DataFormat = { type: 'currency', options: { useMultipliers: true } };
// Its own request, not ORDERS_CHART_REQUEST: the status filter changes what the report counts.
const PAYMENT_STATUS_REQUEST = {
	provider: 'auto',
	reportFields: [ 'paid_net_sales', 'unpaid_net_sales' ],
} as const;

/**
 * Paid against unpaid order revenue, read under the widget root for its report params.
 *
 * @return {JSX.Element} The breakdown, or the loading, error, empty or unavailable state of its report.
 */
function PaymentStatus() {
	const { reportParams } = useWidgetRootContext();
	const report = useReportOrders(
		{
			...reportParams,
			// An unpaid order has no payment date, so only the creation date places it in the period.
			date_type: 'created',
			filters: PAYMENT_STATUS_FILTERS,
		},
		PAYMENT_STATUS_REQUEST
	);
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
		PAYMENT_STATUS_REQUEST.reportFields
	);
	const isUnavailable = !! unavailable;
	const summary = primary.data?.summary;
	const previous = comparison.data?.summary;

	const segments = useMemo< DonutSegmentInput[] >(
		() =>
			summary && ! isUnavailable
				? [
						{
							label: __( 'Paid', 'jetpack-woocommerce-stats-pkg' ),
							value: summary.paid_net_sales ?? 0,
							previousValue: previous?.paid_net_sales,
						},
						{
							label: __( 'Unpaid', 'jetpack-woocommerce-stats-pkg' ),
							value: summary.unpaid_net_sales ?? 0,
							previousValue: previous?.unpaid_net_sales,
						},
					]
				: [],
		[ summary, previous, isUnavailable ]
	);

	return (
		<Donut
			segments={ segments }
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
					"We couldn't load payment data. Please try again in a moment.",
					'jetpack-woocommerce-stats-pkg'
				),
				onRetry: refetch,
			} ) }
			empty={ unavailable }
			format={ CURRENCY_FORMAT }
		/>
	);
}

/**
 * The Payment status widget.
 *
 * @param {WidgetRenderProps< PaymentStatusRenderAttributes >} props - The props the host passes.
 * @return {JSX.Element} The widget.
 */
export default function PaymentStatusRender( {
	attributes = {},
}: WidgetRenderProps< PaymentStatusRenderAttributes > ) {
	return (
		<WidgetRoot attributes={ attributes }>
			<PaymentStatus />
		</WidgetRoot>
	);
}
