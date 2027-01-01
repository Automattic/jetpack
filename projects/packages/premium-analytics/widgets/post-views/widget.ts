/**
 * External dependencies
 */
import {
	chartIntervalAttributeField,
	chartIntervalElements,
	type ChartIntervalFieldAttributes,
} from '@jetpack-premium-analytics/fields';
import type { StatsPeriod } from '@jetpack-premium-analytics/data';
import type { ChartDisplayChartType } from '@jetpack-premium-analytics/widgets-toolkit';
import type { WidgetAttributeField } from '@wordpress/widget-primitives';
/**
 * Internal dependencies
 */
import { dailyIntervalExtension } from '../daily-interval-extension';

/**
 * The bucket sizes this chart draws. The post's history is daily, so hours are not among them.
 */
export const POST_VIEWS_PERIODS = [
	'day',
	'week',
	'month',
	'quarter',
	'year',
] as const satisfies readonly StatsPeriod[];

export type PostViewsPeriod = ( typeof POST_VIEWS_PERIODS )[ number ];

/**
 * How the views series is drawn. The alias ties the attribute to the
 * toolkit's own union, which the chart reads.
 */
export type PostViewsChartType = ChartDisplayChartType;

/**
 * Configurable attributes for the Post views widget. The post scope reaches it
 * through WidgetRoot: the detail page seeds `post_id` into the URL.
 *
 * @property chartType     - How to draw the series. Defaults to `bar`.
 * @property chartInterval - The bucket size. Defaults to the one the date range suggests.
 */
export type PostViewsAttributes = ChartIntervalFieldAttributes< PostViewsPeriod > & {
	chartType?: PostViewsChartType;
};

/**
 * The chart type to draw: an unknown saved value falls back to bars.
 *
 * @param chartType - The saved attribute.
 * @return The chart type.
 */
export function resolveChartType( chartType: unknown ): PostViewsChartType {
	return chartType === 'line' ? 'line' : 'bar';
}

/**
 * Ported from the legacy Calypso post summary chart (`stats-post-summary`). The
 * series comes from the `stats/post/{id}` daily history, bucketed client-side.
 */
export default {
	attributes: [
		{
			...chartIntervalAttributeField< PostViewsAttributes >( ( range, item ) =>
				dailyIntervalExtension( range, resolveChartType( item.chartType ) )
			),
			elements: chartIntervalElements( POST_VIEWS_PERIODS ),
		},
	] as WidgetAttributeField< PostViewsAttributes >[],
	example: {
		attributes: {
			chartType: 'bar',
		},
	},
};
