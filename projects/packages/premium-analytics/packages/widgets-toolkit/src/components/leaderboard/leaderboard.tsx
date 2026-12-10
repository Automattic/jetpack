/**
 * External dependencies
 */
import { Stack } from '@jetpack-premium-analytics/externals';
import { __, sprintf } from '@wordpress/i18n';
import { useCallback, useEffect, useMemo, useState, type JSX, type MouseEvent } from 'react';
/**
 * Internal dependencies
 */
import { WIDGET_ROW_LIMIT } from '../../constants/rows';
import { formatLegendLabels } from '../../helpers/format-legend-labels';
import { useWidgetDrillDown } from '../../hooks/use-widget-drill-down';
import { useWidgetNavigationSearch } from '../../hooks/use-widget-navigation-search';
import { linkDestination, useTrackWidgetEvent } from '../../hooks/use-widget-tracking';
import {
	LeaderboardChart,
	type LeaderboardColumns,
	type LegendLabels,
} from '../chart-leaderboard/leaderboard-chart';
import { LeaderboardSkeleton } from '../chart-leaderboard/leaderboard-skeleton';
import { WidgetBackLink } from '../widget-back-link';
import { useWidgetRootContext } from '../widget-root';
import {
	WidgetState,
	resolveWidgetStateError,
	type WidgetStateEmpty,
	type WidgetStateError,
} from '../widget-state';
import {
	buildLeaderboardChartData,
	type LeaderboardRowInput,
} from './build-leaderboard-chart-data';
import { resolveDrillDownTrail } from './drill-down-trail';
import styles from './leaderboard.module.scss';
import type { DataFormat, WidgetStatus } from '../../types';
import type { LeaderboardVariant } from '../chart-leaderboard/leaderboard-variant';

/**
 * The request status, as every widget kind takes it.
 */
export type LeaderboardStatus = WidgetStatus;

/**
 * The copy a drill-down needs. Rows with `children` become buttons that show them, under a
 * back link; deeper levels are labelled after the row they return to.
 */
export type LeaderboardDrillDown = {
	/**
	 * Back link label of the top level, e.g. "All clicks".
	 */
	backLabel: string;
	/**
	 * Accessible name of the top-level back link. Defaults to `backLabel`.
	 */
	backAriaLabel?: string;
	/**
	 * Accessible name of a row that drills down, e.g. "View clicked links for %s".
	 */
	rowAriaLabel: ( row: LeaderboardRowInput ) => string;
};

export type LeaderboardProps = {
	/**
	 * Ranked rows, in display order.
	 */
	rows: readonly LeaderboardRowInput[];
	/**
	 * Request state, from the widget's data hook.
	 */
	status: LeaderboardStatus;
	/**
	 * Error copy and actions, as `describeError()` builds them. Omit for the generic
	 * message with a Retry bound to `status.refetch`.
	 */
	error?: WidgetStateError;
	/**
	 * A widget's own empty state; omit for the generic one.
	 */
	empty?: WidgetStateEmpty;
	/**
	 * Top-level rows shown, and the skeleton's height. Defaults to the widget row limit.
	 */
	maxRows?: number;
	/**
	 * Value format. Defaults to compact integers.
	 */
	format?: DataFormat;
	/**
	 * How the rows draw: `list` lays the label on its bar and shows the comparison as a delta;
	 * `bars` lays the label above the bar, draws the previous period as a second bar when
	 * comparing, and names the periods in a legend. Defaults to `list`.
	 */
	variant?: LeaderboardVariant;
	/**
	 * Labels of the period legend of the `bars` variant. Derived from the report params when
	 * omitted.
	 */
	legend?: LegendLabels;
	/**
	 * Names the rows and the metric in a header, and the unit in the exact-value tooltip.
	 */
	columns?: LeaderboardColumns;
	/**
	 * Lets rows with `children` drill down into them. A widget whose rows change under a
	 * control of its own resets the selection by giving the leaderboard a `key`.
	 */
	drillDown?: LeaderboardDrillDown;
	/**
	 * Destination tab and origin report for the detail links, see `useWidgetNavigationSearch()`.
	 */
	navigation?: Parameters< typeof useWidgetNavigationSearch >[ 0 ];
	/** What the chart shows, when that is not the widget title; the chart is named "Chart: <title>". */
	chartTitle?: string;
	/**
	 * Folds the top-level rows the tile has no room for into one row, built from them. Lifts
	 * `maxRows`: the tile's height decides how many rows show.
	 */
	overflowRow?: ( hiddenRows: LeaderboardRowInput[] ) => LeaderboardRowInput;
};

const DEFAULT_FORMAT: DataFormat = {
	type: 'number',
	options: { useMultipliers: true, decimals: 0 },
};

/**
 * A ranked-rows widget body: the leaderboard chart with its loading, error and empty
 * states, the row limit, the drill-down into child rows,
 * and the dashboard window on detail links. Renders inside `WidgetRoot`, which provides
 * the report params it reads.
 *
 * @param {LeaderboardProps} props - The props for the Leaderboard component.
 * @return {JSX.Element} The Leaderboard component.
 */
export function Leaderboard( {
	rows,
	status,
	error,
	empty,
	maxRows = WIDGET_ROW_LIMIT,
	format = DEFAULT_FORMAT,
	variant = 'list',
	legend,
	columns,
	drillDown,
	navigation,
	chartTitle,
	overflowRow,
}: LeaderboardProps ): JSX.Element {
	const { reportParams } = useWidgetRootContext();
	const detailSearch = useWidgetNavigationSearch( navigation );
	const refetch = status.refetch;
	const { isLoading, isFetching, isError } = status;

	const {
		drillDownItem: path,
		drillDown: setPath,
		resetDrillDown,
	} = useWidgetDrillDown< string[] >();
	// The chart builds the overflow row, so the opened one is rebuilt from the rows it folded, which
	// keeps it open, with fresh numbers, when a refetch or the comparison brings new rows.
	const [ foldedIds, setFoldedIds ] = useState< ReadonlySet< string > | null >( null );
	const foldedRow = useMemo( () => {
		const hidden = foldedIds ? rows.filter( row => foldedIds.has( row.id ) ) : [];
		return overflowRow && hidden.length ? overflowRow( hidden ) : null;
	}, [ overflowRow, foldedIds, rows ] );
	const trail = useMemo(
		() => resolveDrillDownTrail( foldedRow ? [ ...rows, foldedRow ] : rows, path ),
		[ rows, foldedRow, path ]
	);
	const parent = trail.length ? trail[ trail.length - 1 ] : null;

	// Trim a selection the data no longer backs only once the data has settled, so a valid
	// one survives in-flight fetches and transient failures.
	useEffect( () => {
		if ( ! path?.length || trail.length === path.length || isLoading || isFetching || isError ) {
			return;
		}
		if ( trail.length ) {
			setPath( trail.map( row => row.id ) );
		} else {
			resetDrillDown();
		}
	}, [ path, trail, isLoading, isFetching, isError, setPath, resetDrillDown ] );

	const trackWidgetEvent = useTrackWidgetEvent();
	const select = useCallback(
		( row: LeaderboardRowInput ) => {
			const next = [ ...( path ?? [] ), row.id ];
			setPath( next );
			trackWidgetEvent( 'jetpack_premium_analytics_widget_drill_down', { depth: next.length } );
		},
		[ path, setPath, trackWidgetEvent ]
	);
	// The chart draws the row links, so they are caught here on their way up.
	const trackLinkClick = useCallback(
		( event: MouseEvent< HTMLElement > ) => {
			const link = ( event.target as Element ).closest?.( 'a[href]' ) as HTMLAnchorElement | null;
			if ( link ) {
				trackWidgetEvent( 'jetpack_premium_analytics_widget_link_click', {
					destination: linkDestination( link.href ),
				} );
			}
		},
		[ trackWidgetEvent ]
	);
	const goBack = useCallback( () => {
		const next = trail.slice( 0, -1 );
		if ( next.length ) {
			setPath( next.map( row => row.id ) );
		} else {
			resetDrillDown();
		}
	}, [ trail, setPath, resetDrillDown ] );

	const activeRows = useMemo(
		() => ( parent ? ( parent.children ?? [] ) : rows ),
		[ parent, rows ]
	);
	const hasComparison = parent ? !! parent.childrenHaveComparison : !! status.hasComparison;

	const data = useMemo(
		() =>
			buildLeaderboardChartData( activeRows, {
				maxRows: parent || overflowRow ? 0 : maxRows,
				detailSearch,
				drillDown: drillDown
					? { onSelect: select, rowAriaLabel: drillDown.rowAriaLabel }
					: undefined,
				variant,
			} ),
		[ activeRows, parent, maxRows, overflowRow, detailSearch, drillDown, select, variant ]
	);

	const getOverflowEntry = useMemo( () => {
		if ( ! overflowRow || parent ) {
			return undefined;
		}
		return ( hiddenEntries: { id: string }[] ) => {
			const hiddenIds = new Set( hiddenEntries.map( entry => entry.id ) );
			const row = overflowRow( activeRows.filter( candidate => hiddenIds.has( candidate.id ) ) );
			return buildLeaderboardChartData( [ row ], {
				detailSearch,
				drillDown: drillDown
					? {
							onSelect: selected => {
								setFoldedIds( hiddenIds );
								select( selected );
							},
							rowAriaLabel: drillDown.rowAriaLabel,
						}
					: undefined,
				variant,
			} )[ 0 ];
		};
	}, [ overflowRow, parent, activeRows, detailSearch, drillDown, select, variant ] );

	const legendLabels = useMemo(
		() => ( variant === 'bars' ? ( legend ?? formatLegendLabels( reportParams ) ) : undefined ),
		[ variant, legend, reportParams ]
	);

	const errorState = useMemo( () => resolveWidgetStateError( error, refetch ), [ error, refetch ] );

	// An opened row names its children; the metric heading stays.
	const activeColumns = useMemo(
		() =>
			parent?.childrenLabel && columns ? { ...columns, label: parent.childrenLabel } : columns,
		[ parent, columns ]
	);

	// Labelled after the list it returns to: the parent row, or the top level.
	const grandparent = trail.length > 1 ? trail[ trail.length - 2 ] : null;
	const backLink =
		parent && drillDown ? (
			<WidgetBackLink
				label={ grandparent ? grandparent.label : drillDown.backLabel }
				ariaLabel={
					grandparent
						? sprintf(
								/* translators: %s is the label of the list the back link returns to. */
								__( 'Back to %s', 'jetpack-premium-analytics-pkg' ),
								grandparent.label
							)
						: ( drillDown.backAriaLabel ?? drillDown.backLabel )
				}
				onClick={ goBack }
			/>
		) : null;

	return (
		<Stack direction="column" className={ styles.root } onClickCapture={ trackLinkClick }>
			<Stack direction="column" className={ styles.content }>
				{ backLink }
				<WidgetState
					isLoading={ isLoading }
					isFetching={ isFetching }
					isError={ !! isError }
					isEmpty={ data.length === 0 }
					error={ errorState }
					empty={ empty }
					renderLoading={ <LeaderboardSkeleton rows={ maxRows } variant={ variant } /> }
				>
					<LeaderboardChart
						data={ data }
						withComparison={ hasComparison }
						withOverlayLabel={ variant === 'list' }
						showLegend={ !! legendLabels }
						legendLabels={ legendLabels }
						dataFormat={ format }
						columns={ activeColumns }
						chartTitle={ chartTitle }
						getOverflowEntry={ getOverflowEntry }
					/>
				</WidgetState>
			</Stack>
		</Stack>
	);
}
