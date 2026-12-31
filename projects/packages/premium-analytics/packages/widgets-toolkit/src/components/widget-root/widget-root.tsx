/**
 * External dependencies
 */
import {
	AnalyticsQueryClientProvider,
	useReportScope,
	withoutComparison,
} from '@jetpack-premium-analytics/data';
import { parseSiteDateTime } from '@jetpack-premium-analytics/datetime';
import { StatsErrorBoundary } from '@jetpack-premium-analytics/error-reporting';
import { useMemo, type ReactNode } from 'react';
/**
 * Internal dependencies
 */
import { useNormalizedReportParams } from '../../hooks/use-normalized-report-params';
import { ChartsProvider } from '../charts-provider';
import {
	comparisonStartsBeforeHistoryWindow,
	getHistoryLockStart,
	HistoryLock,
} from '../history-lock';
import { WidgetRootContext } from './context';
import styles from './widget-root.module.scss';
import type { ReportParamsFieldAttributes } from '../../fields';
import type { WidgetErrorConfig } from '../../types';

type WidgetRootProps = {
	attributes?: Partial< ReportParamsFieldAttributes >;

	children: ReactNode;

	/**
	 * Function to report an error state in the widget.
	 * Passed from the dashboard's WidgetRenderProps.
	 */
	setError?: ( error: WidgetErrorConfig | true | null ) => void;

	/**
	 * Show a lock instead of the widget when the range starts before the plan's history window.
	 * For list and total widgets; a time-series chart shades the days before the window instead.
	 */
	locksBeforeHistoryWindow?: boolean;

	/**
	 * Drop a comparison that starts before the plan's history window, which the API refuses.
	 * Implied by `locksBeforeHistoryWindow`; for a capped widget that does not lock, like a time-series chart.
	 */
	dropsComparisonBeforeHistoryWindow?: boolean;

	options?: {
		/**
		 * Deprecated. Report params are now always read from the current matched
		 * route, so this no longer affects resolution. Retained for backward
		 * compatibility with widgets that still pass it.
		 */
		from?: string;
	};
};

/** Wraps a lazy-loaded widget with its query client, chart theme, and resolved report params. */
export function WidgetRoot( {
	attributes,
	children,
	setError,
	locksBeforeHistoryWindow = false,
	dropsComparisonBeforeHistoryWindow = false,
}: WidgetRootProps ) {
	const navigationParams = useNormalizedReportParams( attributes );

	// Stripped after resolution, not at the source, so a no-comparison surface
	// never shows one regardless of URL/attributes; params stay in the URL for others.
	const { offersComparison } = useReportScope();
	const capsComparison = locksBeforeHistoryWindow || dropsComparisonBeforeHistoryWindow;
	const reportParams = useMemo(
		() =>
			offersComparison &&
			! ( capsComparison && comparisonStartsBeforeHistoryWindow( navigationParams ) )
				? navigationParams
				: withoutComparison( navigationParams ),
		[ navigationParams, offersComparison, capsComparison ]
	);

	const historyLockStart = locksBeforeHistoryWindow
		? getHistoryLockStart( parseSiteDateTime( reportParams.from ) )
		: undefined;

	const contextValue = useMemo(
		() => ( { reportParams, navigationParams, setError } ),
		[ reportParams, navigationParams, setError ]
	);

	return (
		<StatsErrorBoundary>
			<AnalyticsQueryClientProvider>
				<ChartsProvider>
					<WidgetRootContext.Provider value={ contextValue }>
						<div className={ styles.root }>
							{ historyLockStart ? <HistoryLock earliestDate={ historyLockStart } /> : children }
						</div>
					</WidgetRootContext.Provider>
				</ChartsProvider>
			</AnalyticsQueryClientProvider>
		</StatsErrorBoundary>
	);
}
