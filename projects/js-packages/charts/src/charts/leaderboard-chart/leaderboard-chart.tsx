import { __ } from '@wordpress/i18n';
import { Icon, chevronRight } from '@wordpress/icons';
import { Stack, Text, VisuallyHidden } from '@wordpress/ui';
import clsx from 'clsx';
import { Fragment, useContext, useMemo, type FC, type MouseEvent } from 'react';
import { Legend } from '../../components/legend';
import { usePrefersReducedMotion } from '../../hooks';
import {
	GlobalChartsContext,
	GlobalChartsProvider,
	useChartId,
	useChartRegistration,
	useGlobalChartsContext,
	useGlobalChartsTheme,
} from '../../providers';
import { formatMetricValue, attachSubComponents } from '../../utils';
import { useChartChildren } from '../private/chart-composition';
import { ChartInstanceContext } from '../private/chart-instance-context';
import { ChartLayout } from '../private/chart-layout';
import { getAllHiddenMessage } from '../private/svg-empty-state';
import { withResponsive } from '../private/with-responsive';
import { useFittedRowCount, useLeaderboardLegendItems } from './hooks';
import styles from './leaderboard-chart.module.scss';
import {
	resolveLeaderboardEntries,
	type ResolvedLeaderboardEntry,
} from './private/resolve-leaderboard-entries';
import type { LeaderboardChartProps, LeaderboardFigureColumn } from './types';
import type { LeaderboardEntry } from '../../types';

/** CSS `order` of a row while rows are hidden: leading rows, the overflow row, pinned rows. */
const OVERFLOW_ROW_SLOT = { tail: true, position: 0 } as const;
const OVERFLOW_ROW_KEY = '__leaderboard-overflow-row__';

/** Indexed by `Math.sign( delta ) + 1`, so [negative, neutral, positive]. */
const DELTA_TREND_CLASS = [ 'deltaValue--down', 'deltaValue--neutral', 'deltaValue--up' ] as const;

/**
 * Default value formatter using formatMetricValue
 *
 * @param value - The numeric value to format
 * @return Formatted string representation of the value
 */
const defaultValueFormatter = ( value: number ): string => {
	return formatMetricValue( value, 'number', {
		useMultipliers: true,
		decimals: 1,
	} );
};

/**
 * Default delta formatter using formatMetricValue
 *
 * @param value - The delta value to format
 * @return Formatted percentage string
 */
const defaultDeltaFormatter = ( value: number ): string => {
	return formatMetricValue( value / 100, 'average', {
		decimals: 0,
		signDisplay: 'exceptZero',
	} );
};

/**
 * Build a bar's width. A hover-inset CSS variable (0 by default) is subtracted
 * on hover, scaled by the bar's share so the pull-back is proportional to its
 * length: the full-length (100%) bar — the one that reaches the value — pulls
 * back the whole inset to keep its gap with the value, while shorter bars pull
 * back proportionally less, down to ~0 for a very short bar.
 *
 * @param share - The bar's share of the row width, as a percentage.
 * @return A CSS width value.
 */
const getBarWidth = ( share: number ): string =>
	`calc(${ share }% - var(--a8c-charts-dimension-leaderboard-bar-hover-inset, 0px) * ${ share } / 100)`;

const NO_FIGURE_COLUMNS: LeaderboardFigureColumn[] = [];

const hasPreviousValue = (
	entry: ResolvedLeaderboardEntry
): entry is ResolvedLeaderboardEntry & {
	previousValue: number;
	previousShare: number;
} => entry.previousValue != null && entry.previousShare != null;

const hasDeltaValue = (
	entry: ResolvedLeaderboardEntry
): entry is ResolvedLeaderboardEntry & {
	previousValue: number;
	previousShare: number;
	delta: number;
} => hasPreviousValue( entry ) && entry.delta != null;

/**
 * A figure's change, or a placeholder that says why there is none.
 *
 * @param props                  - Component props.
 * @param props.delta            - The percentage change, or undefined when there is none to show.
 * @param props.hasPreviousValue - Whether the figure had a previous value, which tells the two placeholders apart.
 * @param props.deltaFormatter   - Formats the change.
 * @param props.label            - The figure's name, read out before its change.
 * @return The cell.
 */
const DeltaCell = ( {
	delta,
	hasPreviousValue: hasPrevious,
	deltaFormatter,
	label,
}: {
	delta: number | undefined;
	hasPreviousValue: boolean;
	deltaFormatter: ( value: number ) => string;
	label?: string;
} ) => {
	// The space keeps the name apart from the figure in the read-out; a literal one is easy to lose.
	const name = label && <VisuallyHidden render={ <span /> }>{ `${ label } ` }</VisuallyHidden>;

	if ( delta !== undefined ) {
		// Math.sign gives -1/0/1.
		return (
			<Text
				className={ clsx(
					styles.deltaValue,
					styles[ DELTA_TREND_CLASS[ Math.sign( delta ) + 1 ] ]
				) }
			>
				{ name }
				{ deltaFormatter( delta ) }
			</Text>
		);
	}
	return (
		<Text
			className={ clsx(
				styles.deltaValue,
				styles.deltaPlaceholder,
				styles[ DELTA_TREND_CLASS[ 1 ] ]
			) }
		>
			{ name }
			<span aria-hidden="true">—</span>
			<VisuallyHidden render={ <span /> }>
				{ hasPrevious
					? __( 'Percentage change unavailable', 'jetpack-charts' )
					: __( 'No comparison data', 'jetpack-charts' ) }
			</VisuallyHidden>
		</Text>
	);
};

/**
 * A layered row's cell that takes pointer events of its own (a value tooltip)
 * sits above the row button; pass its clicks on so they still drill down.
 *
 * @param event - The click on the row.
 */
function forwardCellClickToRowButton( event: MouseEvent< HTMLDivElement > ) {
	if ( ( event.target as Element ).closest( 'a, button' ) ) {
		return;
	}

	event.currentTarget.querySelector< HTMLButtonElement >( ':scope > button' )?.click();
}

// Level 3 sits under the dashboard widget's own title, an h2.
const headingProps = { role: 'heading', 'aria-level': 3 } as const;

const BarLabel = ( {
	label,
	isInteractiveRow,
	isHeading = false,
}: {
	label: LeaderboardEntry[ 'label' ];
	isInteractiveRow: boolean;
	isHeading?: boolean;
} ) => {
	if ( typeof label !== 'string' ) {
		return isHeading ? <div { ...headingProps }>{ label }</div> : <>{ label }</>;
	}

	return (
		<Text
			className={ styles.label }
			title={ isInteractiveRow ? label : undefined }
			{ ...( isHeading ? headingProps : undefined ) }
		>
			{ label }
		</Text>
	);
};

/** The largest negative and positive share magnitudes, which size each side of zero. */
type DivergingScale = { negative: number; positive: number };

const Bar = ( {
	share,
	color,
	animation,
	divergingScale,
}: {
	share: number;
	color: string;
	animation?: boolean;
	divergingScale?: DivergingScale;
} ) => {
	const isNegative = share < 0;
	const sideMax = divergingScale?.[ isNegative ? 'negative' : 'positive' ];
	// A diverging bar is measured against the largest share on its own side of zero, which the
	// overflow row can exceed.
	const width = sideMax
		? Math.min( 100, ( Math.abs( share ) / sideMax ) * 100 )
		: Math.abs( share );

	const bar = (
		<div
			data-testid="leaderboard-chart-bar"
			className={ clsx( styles.bar, {
				[ styles[ 'bar--animated' ] ]: animation,
				[ styles[ 'bar--negative' ] ]: divergingScale && isNegative,
			} ) }
			style={ {
				width: getBarWidth( width ),
				backgroundColor: color,
			} }
		></div>
	);

	if ( ! divergingScale ) {
		return bar;
	}

	// Each side is as wide as its share of the full range, so zero sits where the range crosses it.
	return (
		<div
			className={ styles.barTrack }
			style={ {
				gridTemplateColumns: `${ divergingScale.negative }fr ${ divergingScale.positive }fr`,
			} }
		>
			{ bar }
		</div>
	);
};

const BarWithLabel = ( {
	entry,
	withComparison,
	withOverlayLabel,
	primaryColor,
	secondaryColor,
	animation,
	divergingScale,
	isPrimaryVisible = true,
	isComparisonVisible = true,
}: {
	entry: ResolvedLeaderboardEntry;
	withComparison?: boolean;
	withOverlayLabel?: boolean;
	primaryColor: string;
	secondaryColor: string;
	divergingScale?: DivergingScale;
	isPrimaryVisible?: boolean;
	isComparisonVisible?: boolean;
	animation?: boolean;
} ) => {
	const showComparisonBar = withComparison && ! withOverlayLabel && isComparisonVisible;

	const bars = (
		<>
			{ isPrimaryVisible && (
				<Bar
					share={ entry.currentShare }
					color={ primaryColor }
					animation={ animation }
					divergingScale={ divergingScale }
				/>
			) }

			{ showComparisonBar && hasPreviousValue( entry ) && (
				<Bar
					share={ entry.previousShare }
					color={ secondaryColor }
					animation={ animation }
					divergingScale={ divergingScale }
				/>
			) }
		</>
	);

	return (
		<div
			className={ clsx( styles.barWithLabelContainer, {
				[ styles[ 'is-overlay' ] ]: withOverlayLabel,
			} ) }
			data-testid={ divergingScale ? 'leaderboard-chart-diverging-row' : undefined }
		>
			<BarLabel
				label={ entry.label }
				isInteractiveRow={ Boolean( entry.onClick ) }
				isHeading={ entry.heading }
			/>
			{ ! entry.heading && bars }
		</div>
	);
};

/**
 * LeaderboardChart component displays a ranked list of data with progress bars
 * and optional comparison values.
 *
 * @param props                  - Component props
 * @param props.data             - Array of leaderboard entries to display
 * @param props.chartId          - Optional unique identifier for the chart
 * @param props.width            - Optional width of the chart container in pixels
 * @param props.height           - Optional height of the chart container in pixels
 * @param props.withComparison   - Whether to show comparison data
 * @param props.withOverlayLabel - Whether to overlay the label on top of the bar
 * @param props.negativeBars     - How a negative value draws: from a shared zero point, or as an empty bar
 * @param props.primaryColor     - Primary color for current period bars
 * @param props.secondaryColor   - Secondary color for comparison period bars
 * @param props.valueFormatter   - Custom formatter for values
 * @param props.deltaFormatter   - Custom formatter for delta values
 * @param props.figureColumns    - Columns of further figures, drawn after the value
 * @param props.headings         - Column headings, drawn as the first row of the grid
 * @param props.loading          - Whether the chart is in loading state
 * @param props.fitRows          - Whether to show only the rows that fit the chart's height
 * @param props.getOverflowEntry - Builds the row standing in for the rows `fitRows` hides
 * @param props.animation        - Whether the chart should animate on load
 * @param props.showLegend       - Whether to show legend
 * @param props.legend           - Legend configuration (orientation, position, alignment, shape, shapeStyles, interactive)
 * @param props.legendLabels     - Custom labels for legend items
 * @param props.gap              - Spacing between legend and chart content
 * @param props.children         - Child components for composition API
 * @param props.className        - Additional CSS class name
 * @param props.style            - Custom styling for the chart container
 * @param props.ariaLabel        - Accessible name for the list, defaulting to "Leaderboard chart"
 * @return JSX element representing the leaderboard chart
 */
const LeaderboardChartInternal: FC< LeaderboardChartProps > = ( {
	data,
	chartId: providedChartId,
	width: propWidth,
	height: propHeight,
	withComparison = false,
	withOverlayLabel = false,
	negativeBars = 'diverge',
	primaryColor,
	secondaryColor,
	valueFormatter = defaultValueFormatter,
	deltaFormatter = defaultDeltaFormatter,
	figureColumns,
	headings,
	animation,
	loading = false,
	fitRows = false,
	getOverflowEntry,
	showLegend = false,
	legend = {},
	legendLabels,
	gap = 'md',
	ariaLabel,
	className,
	style,
	children,
} ) => {
	const legendInteractive = legend.interactive ?? false;
	const legendPosition = legend.position ?? 'bottom';

	const chartId = useChartId( providedChartId );
	const { leaderboardChart: leaderboardChartSettings } = useGlobalChartsTheme();
	const legendShapeStyles = { width: 8, height: 8, ...legend.shapeStyles };

	// Process children to extract compound components
	const { legendChildren, nonLegendChildren } = useChartChildren( children, 'LeaderboardChart' );
	const { labelSpacing } = leaderboardChartSettings;
	const { getElementStyles, isSeriesVisible } = useGlobalChartsContext();
	const { color: resolvedPrimaryColor } = getElementStyles( {
		index: 0,
		overrideColor: primaryColor,
	} );
	const { color: resolvedSecondaryColor } = getElementStyles( {
		index: 1,
		overrideColor: secondaryColor,
	} );

	// Create legend items using the custom hook
	const legendItems = useLeaderboardLegendItems( {
		data: data || [],
		primaryColor,
		secondaryColor,
		withComparison,
		withOverlayLabel,
		legendLabels,
	} );

	// Track visibility of primary and comparison series from the shared legend state.
	const isPrimaryVisible = useMemo( () => {
		if ( legendItems.length === 0 ) {
			return true;
		}
		return isSeriesVisible( chartId, legendItems[ 0 ].label );
	}, [ chartId, legendItems, isSeriesVisible ] );

	const isComparisonVisible = useMemo( () => {
		if ( legendItems.length < 2 ) {
			return true;
		}
		return isSeriesVisible( chartId, legendItems[ 1 ].label );
	}, [ chartId, legendItems, isSeriesVisible ] );

	// Check if all series are hidden
	const allSeriesHidden = useMemo( () => {
		if ( withComparison && ! withOverlayLabel ) {
			return ! isPrimaryVisible && ! isComparisonVisible;
		}
		return ! isPrimaryVisible;
	}, [ isPrimaryVisible, isComparisonVisible, withComparison, withOverlayLabel ] );

	const withComparisonBars = withComparison && ! withOverlayLabel;

	const pinnedIndices = useMemo(
		() => ( data ?? [] ).flatMap( ( entry, index ) => ( entry.pinned === 'end' ? [ index ] : [] ) ),
		[ data ]
	);
	// There are no rows to measure while every series is hidden, whether from an
	// interactive legend click or a programmatic toggle. Pausing fitting restores
	// the full row count and, when a series is shown again, re-runs the effect
	// against the newly mounted grid.
	const { contentRef, fittedCount, tailCount, needsOverflow, ordersRows, isMeasurable } =
		useFittedRowCount(
			fitRows && ! allSeriesHidden,
			data?.length ?? 0,
			data,
			pinnedIndices,
			Boolean( getOverflowEntry )
		);
	const shouldFitRows = fitRows && isMeasurable;

	// A heading whose rows are all hidden goes with them, so a section never ends at its heading.
	const shownCount = useMemo( () => {
		const pinned = new Set( pinnedIndices );
		const leading = ( data ?? [] ).filter( ( _, index ) => ! pinned.has( index ) );
		let count = fittedCount;
		while ( count > 0 && count < leading.length && leading[ count - 1 ].heading ) {
			count--;
		}
		return count;
	}, [ data, pinnedIndices, fittedCount ] );

	// Where each row sits once rows are hidden: among the leading rows, or in the tail after
	// them, which opens with the overflow row when there is one.
	const rowSlots = useMemo( () => {
		const pinned = new Set( pinnedIndices );
		let leading = 0;
		let tail = needsOverflow ? 1 : 0;
		return ( data ?? [] ).map( ( _, index ) =>
			pinned.has( index ) ? { tail: true, position: tail++ } : { tail: false, position: leading++ }
		);
	}, [ data, pinnedIndices, needsOverflow ] );

	const overflowEntry = useMemo( () => {
		if ( ! shouldFitRows || ! needsOverflow || ! getOverflowEntry || ! data ) {
			return undefined;
		}
		// Empty for one render when the data shrinks, until the rows are measured again.
		// Pinned rows past the shown tail fold in too; the overflow row holds the tail's first slot.
		// A heading sums rows of its own, so it never adds to the overflow row.
		const hidden = data.filter( ( entry, index ) => {
			const slot = rowSlots[ index ];
			return ! entry.heading && slot.position >= ( slot.tail ? tailCount : shownCount );
		} );
		return hidden.length > 0 ? getOverflowEntry( hidden ) : undefined;
	}, [ shouldFitRows, needsOverflow, getOverflowEntry, data, rowSlots, shownCount, tailCount ] );

	// The overflow row draws against the rows' scale without setting it, so their bars keep their length.
	const resolvedData = useMemo(
		() =>
			resolveLeaderboardEntries(
				overflowEntry ? [ ...( data ?? [] ), overflowEntry ] : ( data ?? [] ),
				{
					includePrevious: withComparisonBars,
					clampNegative: negativeBars === 'clamp',
					scaledCount: data?.length ?? 0,
				}
			),
		[ data, overflowEntry, withComparisonBars, negativeBars ]
	);

	// Rendered as drawn, so the reading order matches: the rows, the overflow row, the pinned rows.
	const rowSequence = useMemo( () => {
		const indices = resolvedData.map( ( _, index ) => index );
		if ( ! shouldFitRows ) {
			return indices;
		}
		const isPinned = ( index: number ) => Boolean( rowSlots[ index ]?.tail );
		const isOverflow = ( index: number ) => index >= rowSlots.length;
		return [
			...indices.filter( index => ! isPinned( index ) && ! isOverflow( index ) ),
			...indices.filter( isOverflow ),
			...indices.filter( isPinned ),
		];
	}, [ resolvedData, rowSlots, shouldFitRows ] );

	// One negative share puts every row on a shared zero point, so the bars stay comparable.
	// The overflow row is left out, so the rows it folds cannot move that point.
	const divergingScale = useMemo( (): DivergingScale | undefined => {
		const scale = { negative: 0, positive: 0 };
		for ( const entry of resolvedData.slice( 0, data?.length ?? 0 ) ) {
			const shares = [ entry.currentShare ];
			if ( withComparisonBars && hasPreviousValue( entry ) ) {
				shares.push( entry.previousShare );
			}
			for ( const share of shares ) {
				const side = share < 0 ? 'negative' : 'positive';
				scale[ side ] = Math.max( scale[ side ], Math.abs( share ) );
			}
		}
		return scale.negative > 0 ? scale : undefined;
	}, [ resolvedData, data, withComparisonBars ] );

	// Validate data
	const isDataValid = Boolean( data && data.length > 0 );

	// Memoize metadata to prevent unnecessary re-registration
	const chartMetadata = useMemo(
		() => ( {
			withComparison,
			withOverlayLabel,
		} ),
		[ withComparison, withOverlayLabel ]
	);

	// Register chart with context
	useChartRegistration( {
		chartId,
		legendItems,
		chartType: 'leaderboard',
		isDataValid,
		metadata: chartMetadata,
	} );

	const prefersReducedMotion = usePrefersReducedMotion();

	// Comparing adds a delta track so the values and the deltas each line up in a column
	// of their own; with either series hidden the grid keeps its two tracks.
	const showComparisonColumn = withComparison && isComparisonVisible;
	const hasDeltaColumn = showComparisonColumn && isPrimaryVisible;
	// The figure columns belong to the current period, so they leave with it.
	const shownFigureColumns = ( isPrimaryVisible && figureColumns ) || NO_FIGURE_COLUMNS;
	const valueTracks = ( 1 + shownFigureColumns.length ) * ( hasDeltaColumn ? 2 : 1 );

	// Handle empty or undefined data
	if ( ! data || data.length === 0 ) {
		return (
			<ChartInstanceContext.Provider value={ { chartId } }>
				<ChartLayout
					legendPosition={ legendPosition }
					legendElement={ false }
					legendChildren={ legendChildren }
					className={ clsx(
						'leaderboard-chart',
						styles.leaderboardChart,
						{
							[ styles[ 'leaderboardChart--responsive' ] ]: ! propWidth && ! propHeight,
							[ styles[ 'leaderboardChart--loading' ] ]: loading,
						},
						className
					) }
					gap={ gap }
					style={ { ...style, width: propWidth || undefined, height: propHeight || undefined } }
					data-testid="leaderboard-chart-container"
					trailingContent={ nonLegendChildren }
				>
					<div className={ styles.emptyState }>
						{ loading
							? __( 'Loading…', 'jetpack-charts' )
							: __( 'No data available', 'jetpack-charts' ) }
					</div>
				</ChartLayout>
			</ChartInstanceContext.Provider>
		);
	}

	const legendElement = showLegend && (
		<Legend
			orientation={ legend.orientation ?? 'horizontal' }
			position={ legendPosition }
			alignment={ legend.alignment ?? 'center' }
			labelStyles={ legend.labelStyles }
			itemClassName={ legend.itemClassName }
			itemStyles={ legend.itemStyles }
			shape={ legend.shape ?? 'circle' }
			shapeStyles={ legendShapeStyles }
			chartId={ chartId }
			interactive={ legendInteractive }
		/>
	);

	return (
		<ChartInstanceContext.Provider value={ { chartId, legendItems, chartType: 'leaderboard' } }>
			<ChartLayout
				legendPosition={ legendPosition }
				legendElement={ legendElement }
				legendChildren={ legendChildren }
				className={ clsx(
					'leaderboard-chart',
					styles.leaderboardChart,
					{
						[ styles[ 'leaderboardChart--responsive' ] ]: ! propWidth && ! propHeight,
						[ styles[ 'leaderboardChart--loading' ] ]: loading,
					},
					className
				) }
				gap={ gap }
				style={ {
					...style,
					width: propWidth || undefined,
					height: propHeight || undefined,
				} }
				data-testid="leaderboard-chart-container"
				trailingContent={ nonLegendChildren }
			>
				<div
					ref={ contentRef }
					data-testid="leaderboard-chart-content"
					className={ clsx( styles.leaderboardChart__content, {
						[ styles[ 'leaderboardChart__content--fit' ] ]: shouldFitRows,
					} ) }
				>
					{ shouldFitRows && shownCount + tailCount === 0 && ! allSeriesHidden && (
						// Overlaid, not swapped in: the rows must stay laid out to stay measurable.
						<div className={ clsx( styles.emptyState, styles.fitEmptyState ) }>
							{ __( 'Not enough space to display data', 'jetpack-charts' ) }
						</div>
					) }
					{ allSeriesHidden ? (
						<div className={ styles.emptyState }>
							{ getAllHiddenMessage( legendInteractive, 'series' ) }
						</div>
					) : (
						<div
							role="list"
							aria-label={ ariaLabel ?? __( 'Leaderboard chart', 'jetpack-charts' ) }
							data-leaderboard-grid
							className={ clsx( styles.grid, {
								[ styles[ 'grid--comparison' ] ]: hasDeltaColumn,
							} ) }
							// Each further figure takes a track after the value's, and one more for its
							// change when comparing.
							style={
								shownFigureColumns.length > 0
									? { gridTemplateColumns: `minmax(0, 1fr) repeat(${ valueTracks }, auto)` }
									: undefined
							}
						>
							{ headings && (
								<div
									aria-hidden="true"
									data-leaderboard-headings
									data-testid="leaderboard-chart-headings"
									className={ clsx( styles.row, styles.headings, {
										[ styles[ 'headings--overlay' ] ]: withOverlayLabel,
										[ styles[ 'headings--comparison' ] ]: hasDeltaColumn,
									} ) }
								>
									<Text variant="heading-sm" className={ styles.headingLabel }>
										{ headings.label }
									</Text>
									<Text variant="heading-sm" className={ styles.heading }>
										{ headings.value }
									</Text>
									{ shownFigureColumns.map( column => (
										<Text
											key={ column.id }
											variant="heading-sm"
											className={ clsx( styles.heading, styles.figureHeading ) }
										>
											{ column.label }
										</Text>
									) ) }
								</div>
							) }
							{ rowSequence.map( rowIndex => {
								const entry = resolvedData[ rowIndex ];
								// visibility, not clipping: hidden rows keep their geometry (so a
								// taller container can reveal them) but leave hit testing, focus,
								// and the accessibility tree.
								const isOverflowRow = rowIndex === rowSlots.length;
								const slot = isOverflowRow ? OVERFLOW_ROW_SLOT : rowSlots[ rowIndex ];
								const isShown =
									! shouldFitRows || slot.position < ( slot.tail ? tailCount : shownCount );
								// Hidden rows go last so the tail closes up to the shown ones.
								const rowStyle = shouldFitRows
									? {
											...( ! isShown && ( { visibility: 'hidden' } as const ) ),
											...( ordersRows && { order: isShown ? 0 : 1 } ),
										}
									: undefined;
								// A key of its own: the entry may reuse the id of a row it stands in for.
								const rowKey = isOverflowRow ? OVERFLOW_ROW_KEY : entry.id;
								const rowMarker = isOverflowRow
									? { 'data-row-overflow': '' }
									: { 'data-row-index': rowIndex };
								const hasPreviousPeriodValue = hasPreviousValue( entry );
								const hasDelta = hasDeltaValue( entry );

								const rowCells = (
									<>
										<Stack direction="column" gap={ labelSpacing }>
											<BarWithLabel
												entry={ entry }
												withComparison={ withComparison }
												withOverlayLabel={ withOverlayLabel }
												primaryColor={ resolvedPrimaryColor }
												secondaryColor={ resolvedSecondaryColor }
												divergingScale={ divergingScale }
												isPrimaryVisible={ isPrimaryVisible }
												isComparisonVisible={ isComparisonVisible }
												animation={ animation && ! loading && ! prefersReducedMotion }
											/>
										</Stack>

										<div
											className={ clsx( styles.valueContainer, {
												[ styles.overlayLabel ]: withOverlayLabel,
											} ) }
										>
											{ isPrimaryVisible && <Text>{ valueFormatter( entry.currentValue ) }</Text> }

											{ showComparisonColumn && (
												<DeltaCell
													delta={ hasDelta ? entry.delta : undefined }
													hasPreviousValue={ hasPreviousPeriodValue }
													deltaFormatter={ deltaFormatter }
												/>
											) }

											{ shownFigureColumns.map( column => {
												const figure = entry.figures?.[ column.id ];
												const hasPreviousFigure = figure?.previousValue != null;

												return (
													<Fragment key={ column.id }>
														<Text className={ styles.figureValue }>
															{ figure && (
																<>
																	<VisuallyHidden render={ <span /> }>
																		{ column.label }{ ' ' }
																	</VisuallyHidden>
																	{ ( column.format ?? valueFormatter )( figure.value ) }
																</>
															) }
														</Text>

														{ /* An entry without the figure keeps both of its cells blank. */ }
														{ showComparisonColumn &&
															( figure ? (
																<DeltaCell
																	delta={ hasPreviousFigure ? figure.delta : undefined }
																	hasPreviousValue={ hasPreviousFigure }
																	deltaFormatter={ deltaFormatter }
																	label={ column.label }
																/>
															) : (
																<span />
															) ) }
													</Fragment>
												);
											} ) }
										</div>
									</>
								);

								if ( entry.onClick && entry.hasInteractiveLabel ) {
									return (
										<div
											key={ rowKey }
											role="listitem"
											{ ...rowMarker }
											style={ rowStyle }
											className={ styles.rowItem }
										>
											{ /* eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions -- Mouse-only fallback; the row button carries keyboard access. */ }
											<div
												className={ clsx( styles.row, styles.interactiveRow, styles.layeredRow ) }
												onClick={ forwardCellClickToRowButton }
											>
												{ rowCells }
												<button
													type="button"
													className={ styles.rowButton }
													onClick={ entry.onClick }
													aria-label={ entry.ariaLabel }
												/>
												<Icon className={ styles.chevron } icon={ chevronRight } size={ 24 } />
											</div>
										</div>
									);
								}

								if ( entry.onClick ) {
									return (
										<div
											key={ rowKey }
											role="listitem"
											{ ...rowMarker }
											style={ rowStyle }
											className={ styles.rowItem }
										>
											<button
												type="button"
												className={ clsx( styles.row, styles.interactiveRow ) }
												onClick={ entry.onClick }
												aria-label={ entry.ariaLabel }
											>
												{ rowCells }
												<Icon className={ styles.chevron } icon={ chevronRight } size={ 24 } />
											</button>
										</div>
									);
								}

								return (
									<div
										key={ rowKey }
										role="listitem"
										{ ...rowMarker }
										style={ rowStyle }
										className={ clsx( styles.row, entry.heading && styles.headingRow ) }
									>
										{ rowCells }
									</div>
								);
							} ) }
						</div>
					) }
				</div>
			</ChartLayout>
		</ChartInstanceContext.Provider>
	);
};

const LeaderboardChartWithProvider: FC< LeaderboardChartProps > = props => {
	const existingContext = useContext( GlobalChartsContext );

	// If we're already in a GlobalChartsProvider context, don't create a new one
	if ( existingContext ) {
		return <LeaderboardChartInternal { ...props } />;
	}

	// Otherwise, create our own GlobalChartsProvider
	return (
		<GlobalChartsProvider>
			<LeaderboardChartInternal { ...props } />
		</GlobalChartsProvider>
	);
};

LeaderboardChartWithProvider.displayName = 'LeaderboardChart';

// Create LeaderboardChart with composition API
const LeaderboardChart = attachSubComponents( LeaderboardChartWithProvider, {
	Legend: Legend,
} );

// Create responsive LeaderboardChart with composition API
const LeaderboardChartResponsive = attachSubComponents(
	withResponsive< LeaderboardChartProps >( LeaderboardChartWithProvider, {
		waitForSize: false,
	} ),
	{
		Legend: Legend,
	}
);

export { LeaderboardChartResponsive as default, LeaderboardChart as LeaderboardChartUnresponsive };
