/**
 * External dependencies
 */
import {
	Donut,
	describeError,
	useWidgetRootContext,
	WidgetRoot,
	type DonutSegmentInput,
	type ReportParamsFieldAttributes,
} from '@automattic/jetpack-premium-analytics-sdk';
import { __ } from '@wordpress/i18n';
import { useMemo } from 'react';
/**
 * Internal dependencies
 */
import { getReportAvailability } from '../../src/components/report-availability';
import { useReportCustomersByDate } from '../../src/reports';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';

/**
 * No configurable attributes; the empty record allows host-provided fields, such as the report
 * params.
 */
export type NewVsReturningCustomerAttributes = Record< never, never >;

type NewVsReturningCustomerRenderAttributes = NewVsReturningCustomerAttributes &
	Partial< ReportParamsFieldAttributes >;

const CUSTOMERS_REQUEST = {
	provider: 'auto',
	reportFields: [ 'new_customers', 'returning_customers', 'total_customers' ],
} as const;

/**
 * Unique customers of the period, returning against new, read under the widget root for its
 * report params.
 *
 * @return {JSX.Element} The breakdown, or the loading, error, empty or unavailable state of its report.
 */
function NewVsReturningCustomer() {
	const { reportParams } = useWidgetRootContext();
	const report = useReportCustomersByDate( reportParams, CUSTOMERS_REQUEST );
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
		CUSTOMERS_REQUEST.reportFields
	);
	const isUnavailable = !! unavailable;
	const summary = primary.data?.summary;
	const previous = comparison.data?.summary;

	// Returning first to match the design: the larger segment leads.
	const segments = useMemo< DonutSegmentInput[] >(
		() =>
			summary && ! isUnavailable
				? [
						{
							label: __( 'Returning', 'jetpack-woocommerce-stats-pkg' ),
							value: summary.returning_customers ?? 0,
							previousValue: previous?.returning_customers,
						},
						{
							label: __( 'New', 'jetpack-woocommerce-stats-pkg' ),
							value: summary.new_customers ?? 0,
							previousValue: previous?.new_customers,
						},
					]
				: [],
		[ summary, previous, isUnavailable ]
	);
	// The total also counts customers with only a refund, who are in neither segment.
	const hasSegments = segments.some( ( { value } ) => value > 0 );

	return (
		<Donut
			segments={ segments }
			// Stated, not summed: the store's own data counts a customer's first and repeat orders in both segments.
			total={ hasSegments ? summary?.total_customers : undefined }
			previousTotal={ previous?.total_customers }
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
					"We couldn't load customer data. Please try again in a moment.",
					'jetpack-woocommerce-stats-pkg'
				),
				onRetry: refetch,
			} ) }
			empty={ unavailable }
		/>
	);
}

/**
 * The New vs returning customer widget.
 *
 * @param {WidgetRenderProps< NewVsReturningCustomerRenderAttributes >} props - The props the host passes.
 * @return {JSX.Element} The widget.
 */
export default function NewVsReturningCustomerRender( {
	attributes = {},
}: WidgetRenderProps< NewVsReturningCustomerRenderAttributes > ) {
	return (
		<WidgetRoot attributes={ attributes }>
			<NewVsReturningCustomer />
		</WidgetRoot>
	);
}
