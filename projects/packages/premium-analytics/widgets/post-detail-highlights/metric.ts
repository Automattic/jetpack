/**
 * External dependencies
 */
import type { ReportParams } from '@jetpack-premium-analytics/data';
import type { Icon } from '@jetpack-premium-analytics/externals';
import type { DataFormat, MetricMessage } from '@jetpack-premium-analytics/widgets-toolkit';
import type { ComponentProps } from 'react';

/**
 * Filter on the metrics Post highlights offers. A plugin returns the list with its metric in; the widget reads the list again whenever a registrant comes or goes.
 */
export const POST_HIGHLIGHTS_METRICS_FILTER = 'jetpack.premiumAnalytics.postHighlights.metrics';

/** What a metric's hook returns for the post the page is scoped to. */
export type PostHighlightsMetricValue = {
	/** `null` shows the placeholder instead of a formatted zero. */
	value: number | null;
	/** A number shows a delta, `null` a comparison with nothing to compare, `undefined` no comparison. */
	previousValue?: number | null;
	isLoading: boolean;
	isFetching: boolean;
	isError: boolean;
	/** The request's error, which the widget maps to its error copy through `describeError()`. */
	error?: unknown;
	hasData: boolean;
	refetch: () => unknown;
	/** Shown in place of the value. Keep the object stable across renders: a new one each render re-renders the widget without end. */
	message?: MetricMessage;
};

export type PostHighlightsMetric = {
	/** Keys the tile. Unique: a repeat is dropped. */
	id: string;
	/** Where the tile goes, lowest first; the widget's own run 10 to 50. Absent, after them. */
	order?: number;
	label: string;
	icon?: ComponentProps< typeof Icon >[ 'icon' ];
	/** Shown in a tooltip on the tile header. */
	note?: string;
	/** Falls back to the widget's headline count format. */
	dataFormat?: DataFormat;
	/** A React hook: the metric's value under the page's report params. It runs only while `post_id` names a post. */
	useValue: ( reportParams: ReportParams ) => PostHighlightsMetricValue;
};
