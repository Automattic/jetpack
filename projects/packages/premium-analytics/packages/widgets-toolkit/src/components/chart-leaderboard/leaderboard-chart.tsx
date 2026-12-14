/**
 * External dependencies
 */
import {
	LeaderboardChartUnresponsive as BaseLeaderboardChart,
	useGlobalChartsContext,
	Legend,
	lightenHexColor,
	normalizeColorToHex,
	Icon,
	Stack,
} from '@jetpack-premium-analytics/externals';
import clsx from 'clsx';
import { useCallback, useMemo } from 'react';
/**
 * Internal dependencies
 */
import {
	formatListMetricCount,
	getListMetricLabel,
	isListMetricAlarming,
	type ListMetric,
} from '../../helpers/list-metrics';
import { useChartName } from '../../hooks/use-chart-name';
import { linkDestination, useTrackWidgetEvent } from '../../hooks/use-widget-tracking';
import { AbbreviatedValue } from '../abbreviated-value';
import { ChartEmptyState } from '../chart-empty-state';
import styles from './leaderboard-chart.module.scss';
import type { DataFormat } from '../../types';
import type { ComponentProps, MouseEvent, ReactNode } from 'react';

type LeaderboardChartData = ComponentProps< typeof BaseLeaderboardChart >[ 'data' ];
type LeaderboardChartEntry = LeaderboardChartData[ number ];

export type { LeaderboardChartData };

export type LegendLabels = {
	primary: string;
	comparison: string;
};

/** What the rows are and what their values count, named in a header above them. */
export type LeaderboardColumns = {
	/** The rows, e.g. "Pages". */
	label: string;
	metric: ListMetric;
	/** Further figures after the value, each in a column of its own, in this order. */
	figures?: ListMetric[];
};

export type LeaderboardChartProps = {
	className?: string;

	data: LeaderboardChartData;

	loading?: boolean;

	withComparison?: boolean;

	withOverlayLabel?: boolean;

	legendLabels?: LegendLabels;

	dataFormat?: DataFormat;

	showLegend?: boolean;

	emptyState?: ReactNode;

	emptyStateIcon?: React.ComponentProps< typeof Icon >[ 'icon' ];

	emptyStateText?: string;

	style?: React.CSSProperties & {
		'--a8c-charts-border-radius-leaderboard-bar'?: string;
	};

	/**
	 * Show only complete rows that fit the widget height instead of scrolling. Defaults
	 * to `true` here, unlike the underlying charts prop, because widgets sit in
	 * fixed-height tiles.
	 * @default true
	 */
	fitRows?: boolean;

	/** Names the rows and the metric above them, and the unit in the exact-value tooltip. */
	columns?: LeaderboardColumns;

	/** What the chart shows, when that is not the widget title; the chart is named "Chart: <title>". */
	chartTitle?: string;

	/** Builds the row standing in for the rows hidden for lack of room. */
	getOverflowEntry?: ComponentProps< typeof BaseLeaderboardChart >[ 'getOverflowEntry' ];
};

/**
 * "Top X by Y" ranking chart wrapping `LeaderboardChartUnresponsive`. Must render
 * inside a `GlobalChartsProvider`: colors, theme, and element styles come from it.
 */
export function LeaderboardChart( {
	className,
	data,
	loading = false,
	withComparison = false,
	withOverlayLabel = false,
	showLegend = true,
	legendLabels,
	dataFormat = {
		type: 'currency',
		options: { useMultipliers: true },
	},
	emptyStateIcon,
	emptyStateText,
	style,
	fitRows = true,
	columns,
	chartTitle,
	getOverflowEntry,
}: LeaderboardChartProps ) {
	const chartName = useChartName( chartTitle );
	const { getElementStyles } = useGlobalChartsContext();

	const metric = columns?.metric;
	const figureMetrics = columns?.figures;
	const valueFormatter = useMemo(
		() => ( value: number ) => (
			<AbbreviatedValue
				value={ value }
				dataFormat={ dataFormat }
				formatRestored={
					metric ? exact => formatListMetricCount( metric, value, exact ) : undefined
				}
			/>
		),
		[ dataFormat, metric ]
	);
	const figureColumns = useMemo(
		() =>
			figureMetrics?.map( figureMetric => ( {
				id: figureMetric,
				label: getListMetricLabel( figureMetric ),
				format: ( value: number ) => (
					<span
						className={ clsx( isListMetricAlarming( figureMetric, value ) && styles.alarmFigure ) }
					>
						<AbbreviatedValue value={ value } dataFormat={ dataFormat } />
					</span>
				),
			} ) ),
		[ dataFormat, figureMetrics ]
	);

	// A translucent `primaryColor` would not survive `getElementStyles`, which strips
	// the alpha channel, so pre-blend with white to the opaque equivalent of an 8% fill.
	const barColor = useMemo( () => {
		if ( ! withOverlayLabel ) {
			return undefined;
		}
		const { color: primaryColor } = getElementStyles( { index: 0 } );
		return lightenHexColor( normalizeColorToHex( primaryColor ), 0.92 );
	}, [ withOverlayLabel, getElementStyles ] );

	// Only a drill-down row is a button, so its click is a drill-down, whichever widget built it.
	const trackWidgetEvent = useTrackWidgetEvent();
	const withDrillDownTracking = useCallback(
		(
			entry: LeaderboardChartEntry,
			properties?: Record< string, unknown >
		): LeaderboardChartEntry => {
			const { onClick } = entry;
			return onClick
				? {
						...entry,
						onClick: ( ...args: Parameters< typeof onClick > ) => {
							trackWidgetEvent( 'jetpack_premium_analytics_widget_drill_down', properties );
							onClick( ...args );
						},
					}
				: entry;
		},
		[ trackWidgetEvent ]
	);
	const trackedData = useMemo(
		() => data?.map( entry => withDrillDownTracking( entry ) ),
		[ data, withDrillDownTracking ]
	);
	const trackedOverflowEntry = useMemo(
		() =>
			getOverflowEntry &&
			( ( ...args: Parameters< typeof getOverflowEntry > ) => {
				const entry = getOverflowEntry( ...args );
				// Told apart from a real row's drill-down, so the folded rows can be counted on their own.
				return entry && withDrillDownTracking( entry, { overflow: true } );
			} ),
		[ getOverflowEntry, withDrillDownTracking ]
	);
	// The chart draws the row links, so they are caught on their way up; a middle click opens a tab.
	const trackLinkClick = useCallback(
		( event: MouseEvent< HTMLElement > ) => {
			if ( event.type === 'auxclick' && event.button !== 1 ) {
				return;
			}
			const link = ( event.target as Element ).closest?.( 'a[href]' ) as HTMLAnchorElement | null;
			if ( link ) {
				trackWidgetEvent( 'jetpack_premium_analytics_widget_link_click', {
					destination: linkDestination( link.href ),
				} );
			}
		},
		[ trackWidgetEvent ]
	);

	const isEmptyData = ! data || data.length === 0;

	if ( isEmptyData ) {
		return <ChartEmptyState icon={ emptyStateIcon } text={ emptyStateText } />;
	}

	return (
		<Stack
			direction="column"
			justify="space-between"
			gap={ columns ? 'sm' : 'lg' }
			className={ clsx( styles.container, columns && styles.hasColumns, className ) }
			onClickCapture={ trackLinkClick }
			onAuxClickCapture={ trackLinkClick }
		>
			{ columns && (
				<div className={ styles.columns }>
					<span className={ styles.columnsLabel }>{ columns.label }</span>
					<span className={ styles.columnsMetric }>
						{ getListMetricLabel( columns.metric ) }
						{ columns.figures?.map( figureMetric => (
							<span key={ figureMetric } className={ styles.columnsFigure }>
								{ getListMetricLabel( figureMetric ) }
							</span>
						) ) }
					</span>
				</div>
			) }
			<BaseLeaderboardChart
				data={ trackedData }
				ariaLabel={ chartName }
				loading={ loading }
				withComparison={ withComparison }
				valueFormatter={ valueFormatter }
				figureColumns={ figureColumns }
				legendLabels={ legendLabels }
				primaryColor={ barColor }
				withOverlayLabel={ withOverlayLabel }
				// Diverging bars would pull away from labels drawn over them.
				negativeBars={ withOverlayLabel ? 'clamp' : 'diverge' }
				showLegend={ false }
				fitRows={ fitRows }
				getOverflowEntry={ trackedOverflowEntry }
				style={ style }
				className={ styles.chart }
			>
				{ showLegend && (
					<Legend
						orientation="horizontal"
						position="bottom"
						alignment="center"
						shapeStyles={ { width: 8, height: 8 } }
						shape="circle"
						labelStyles={ {
							textOverflow: 'ellipsis',
							maxWidth: '100%',
						} }
						itemClassName={ styles.legendItem }
						labelClassName={ styles.legendLabel }
					/>
				) }
			</BaseLeaderboardChart>
		</Stack>
	);
}
