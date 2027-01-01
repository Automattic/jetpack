/**
 * External dependencies
 */
import { toPostId, type ReportParams } from '@jetpack-premium-analytics/data';
import {
	describeError,
	HEADLINE_COUNT_FORMAT,
	MetricTileGrid,
	MetricTileGridSkeleton,
	WidgetRoot,
	WidgetState,
	useWidgetRootContext,
	type ReportParamsFieldAttributes,
} from '@jetpack-premium-analytics/widgets-toolkit';
import { __ } from '@wordpress/i18n';
import { useCallback, useLayoutEffect, useMemo, useRef, useState } from 'react';
/**
 * Internal dependencies
 */
import './ai-metrics';
import styles from './style.module.css';
import { usePostHighlightsMetrics } from './use-post-highlights-metrics';
import type { PostHighlightsMetric, PostHighlightsMetricValue } from './metric';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';

/**
 * The Post highlights widget has no configurable attributes: it shows the metrics on offer for
 * the post the page is scoped to (via `reportParams.post_id`). `Record< never, never >` (not
 * `Record< string, never >`) so the render-only type can compose host fields such as
 * `reportParams` without collapsing them to `never`.
 */
export type PostDetailHighlightsAttributes = Record< never, never >;

type PostDetailHighlightsRenderAttributes = PostDetailHighlightsAttributes &
	Partial< ReportParamsFieldAttributes >;
type PostDetailHighlightsWidgetProps = WidgetRenderProps< PostDetailHighlightsRenderAttributes >;

type MetricValueReportProps = {
	metric: PostHighlightsMetric;
	reportParams: ReportParams;
	onChange: ( id: string, state: PostHighlightsMetricValue | null ) => void;
};

const hookIds = new WeakMap< PostHighlightsMetric[ 'useValue' ], number >();
let nextHookId = 0;

/**
 * Keys a metric's child on its hook as well as its id, so a filter that swaps the hook under the same id remounts the child instead of changing the hooks it calls.
 *
 * @param metric - The metric.
 * @return The key.
 */
function metricKey( metric: PostHighlightsMetric ): string {
	let hookId = hookIds.get( metric.useValue );
	if ( hookId === undefined ) {
		hookId = nextHookId++;
		hookIds.set( metric.useValue, hookId );
	}
	return `${ metric.id }:${ hookId }`;
}

/**
 * Runs one metric's hook. The metrics are a list a plugin can add to, and hooks cannot run in a
 * loop, so each metric gets a child that hands its value to the grid by its fields.
 *
 * @return Nothing: the grid is the parent's.
 */
function MetricValueReport( { metric, reportParams, onChange }: MetricValueReportProps ) {
	const { useValue } = metric;
	const { value, previousValue, isLoading, isFetching, isError, error, hasData, refetch, message } =
		useValue( reportParams );

	// A plugin's `refetch` may be a new function on every render; reporting it would loop.
	const refetchRef = useRef( refetch );
	useLayoutEffect( () => {
		refetchRef.current = refetch;
	} );
	const stableRefetch = useCallback( () => refetchRef.current(), [] );

	const state = useMemo< PostHighlightsMetricValue >(
		() => ( {
			value,
			previousValue,
			isLoading,
			isFetching,
			isError,
			error,
			hasData,
			refetch: stableRefetch,
			message,
		} ),
		[ value, previousValue, isLoading, isFetching, isError, error, hasData, stableRefetch, message ]
	);

	// Before paint, so a range change never draws the previous range's figures.
	useLayoutEffect( () => {
		onChange( metric.id, state );
	}, [ metric.id, onChange, state ] );

	useLayoutEffect( () => () => onChange( metric.id, null ), [ metric.id, onChange ] );

	return null;
}

/**
 * Without a post scope no metric is requested and the empty state shows. One metric that fails
 * shows its placeholder beside the others; the error state shows only when none has data.
 */
function PostDetailHighlightsInner() {
	const { reportParams } = useWidgetRootContext();
	const postId = toPostId( reportParams.post_id );
	const metrics = usePostHighlightsMetrics();

	const [ values, setValues ] = useState< Record< string, PostHighlightsMetricValue > >( {} );
	const onValueChange = useCallback( ( id: string, state: PostHighlightsMetricValue | null ) => {
		setValues( previous => {
			if ( state === null ) {
				if ( ! ( id in previous ) ) {
					return previous;
				}
				const next = { ...previous };
				delete next[ id ];
				return next;
			}
			return previous[ id ] === state ? previous : { ...previous, [ id ]: state };
		} );
	}, [] );

	const valueList = useMemo(
		() =>
			metrics
				.map( metric => values[ metric.id ] )
				.filter( ( state ): state is PostHighlightsMetricValue => state !== undefined ),
		[ metrics, values ]
	);

	const tiles = useMemo(
		() =>
			metrics.map( metric => ( {
				key: metric.id,
				label: metric.label,
				icon: metric.icon,
				note: metric.note,
				dataFormat: metric.dataFormat,
				value: values[ metric.id ]?.value ?? null,
				previousValue: values[ metric.id ]?.previousValue,
				message: values[ metric.id ]?.message,
				isLoading: values[ metric.id ]?.isLoading ?? true,
			} ) ),
		[ metrics, values ]
	);

	const refetch = useCallback(
		() => Promise.all( valueList.map( state => state.refetch() ) ),
		[ valueList ]
	);
	const failed = valueList.filter( state => state.isError );
	const errorStates = failed.map( state =>
		describeError( state.error, {
			retryDescription: __(
				"We couldn't load this post's highlights. Please try again in a moment.",
				'jetpack-premium-analytics-pkg'
			),
			onRetry: refetch,
		} )
	);
	// A failure a retry cannot fix, such as a 403, must not hide Retry from one it can.
	const errorState = errorStates.find( state => state.actions?.length ) ?? errorStates[ 0 ];

	return (
		<div className={ styles.root }>
			{ postId > 0 &&
				metrics.map( metric => (
					<MetricValueReport
						key={ metricKey( metric ) }
						metric={ metric }
						reportParams={ reportParams }
						onChange={ onValueChange }
					/>
				) ) }
			<WidgetState
				// Until one metric answers; after that each tile still loading shows its own placeholder.
				isLoading={ postId > 0 && valueList.every( state => state.isLoading ) }
				isFetching={ valueList.some( state => state.isFetching ) }
				// The highlights stay on screen through a transient refetch failure, so
				// only surface the error when there is nothing to show.
				isError={ ! valueList.some( state => state.hasData ) && failed.length > 0 }
				isEmpty={ postId <= 0 }
				error={ errorState }
				empty={ {
					description: __(
						'Open a post or page report to see its highlights here.',
						'jetpack-premium-analytics-pkg'
					),
				} }
				renderLoading={ <MetricTileGridSkeleton tiles={ metrics.length } /> }
			>
				<MetricTileGrid tiles={ tiles } dataFormat={ HEADLINE_COUNT_FORMAT } />
			</WidgetState>
		</div>
	);
}

/**
 * The post detail Traffic view's highlights card: the scoped post's metrics as tiles. Plugins add
 * their own through the `jetpack.premiumAnalytics.postHighlights.metrics` filter.
 */
export default function PostDetailHighlights( {
	attributes = {},
}: PostDetailHighlightsWidgetProps ) {
	return (
		<WidgetRoot attributes={ attributes } dropsComparisonBeforeHistoryWindow>
			<PostDetailHighlightsInner />
		</WidgetRoot>
	);
}
