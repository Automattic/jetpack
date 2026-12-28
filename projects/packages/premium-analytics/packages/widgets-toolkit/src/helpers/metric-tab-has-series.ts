/**
 * Internal dependencies
 */
import type { MetricTab } from '../components/metric-tabs-chart/metric-tabs-chart';

/**
 * Whether a metric has a series the chart can draw.
 *
 * @param {MetricTab} metric - The metric to check.
 * @return {boolean} False when the metric carries a message, or it or only its series is unavailable.
 */
export function hasSeries( metric: MetricTab ): boolean {
	return ! metric.message && ! metric.unavailable && ! metric.seriesUnavailable;
}
