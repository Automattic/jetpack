/**
 * External dependencies
 */
import {
	useWidgetRootContext,
	WidgetRoot,
	type ChartDisplayChartType,
	type ReportParamsFieldAttributes,
} from '@automattic/jetpack-premium-analytics-sdk';
import { __, _n } from '@wordpress/i18n';
/**
 * Internal dependencies
 */
import { ReportMetricChart } from '../../src/components/report-metric-chart';
import { useReportOrders } from '../../src/reports';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';

/**
 * @property chartType - How the series is drawn. Defaults to `line`.
 */
export type OrdersOverTimeAttributes = {
	chartType?: ChartDisplayChartType;
};

type OrdersOverTimeRenderAttributes = OrdersOverTimeAttributes &
	Partial< ReportParamsFieldAttributes >;

const FIELD = 'orders_no';
// Follows the site's report source, and names the one field the chart reads.
const REQUEST = { provider: 'auto', reportFields: [ FIELD ] } as const;

const countLabel = ( count: number ) =>
	/* translators: %s: number of orders. */
	_n( '%s Order', '%s Orders', count, 'jetpack-woocommerce-stats-pkg' );

/**
 * Orders of the orders report, read under the widget root for its report params.
 *
 * @param {object}                props             - The component props.
 * @param {ChartDisplayChartType} [props.chartType] - How the series is drawn.
 * @return {JSX.Element} The chart.
 */
function OrdersOverTime( { chartType }: { chartType?: ChartDisplayChartType } ) {
	const { reportParams } = useWidgetRootContext();

	return (
		<ReportMetricChart
			report={ useReportOrders( reportParams, REQUEST ) }
			chartType={ chartType }
			field={ FIELD }
			label={ __( 'Orders', 'jetpack-woocommerce-stats-pkg' ) }
			countLabel={ countLabel }
			dataFormat={ { type: 'number' } }
			errorText={ __(
				"We couldn't load orders. Please try again in a moment.",
				'jetpack-woocommerce-stats-pkg'
			) }
		/>
	);
}

/**
 * The Orders over time widget.
 *
 * @param {WidgetRenderProps< OrdersOverTimeRenderAttributes >} props - The props the host passes.
 * @return {JSX.Element} The widget.
 */
export default function OrdersOverTimeRender( {
	attributes = {},
}: WidgetRenderProps< OrdersOverTimeRenderAttributes > ) {
	return (
		<WidgetRoot attributes={ attributes }>
			<OrdersOverTime chartType={ attributes.chartType } />
		</WidgetRoot>
	);
}
