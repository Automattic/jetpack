import { type ReactNode } from 'react';
import { BaseChartProps, LeaderboardEntry } from '../../types';

export type LeaderboardFigureColumn = {
	/**
	 * The key of the column's figure in each entry's `figures`.
	 */
	id: string;
	/**
	 * The column's name, read out before its figure and its change.
	 */
	label: string;
	/**
	 * Formats the figure, without its name. Defaults to `valueFormatter`.
	 */
	format?: ( value: number ) => ReactNode;
};

export interface LeaderboardChartProps extends Pick<
	BaseChartProps< LeaderboardEntry >,
	| 'className'
	| 'showLegend'
	| 'legend'
	| 'chartId'
	| 'width'
	| 'height'
	| 'size'
	| 'gap'
	| 'animation'
	| 'ariaLabel'
> {
	/**
	 * Entries to display. Declared here rather than picked, since the base type
	 * would split the entry union into one array type per member.
	 */
	data: LeaderboardEntry[];

	/**
	 * Whether to show comparison data
	 */
	withComparison?: boolean;

	/**
	 * Whether to overlay the label on top of bar
	 */
	withOverlayLabel?: boolean;

	/**
	 * How a negative value draws: `diverge` puts every row on a shared zero point, `clamp` draws it as an empty bar.
	 * @default 'diverge'
	 */
	negativeBars?: 'diverge' | 'clamp';

	/**
	 * Primary color for current period bars
	 */
	primaryColor?: string;

	/**
	 * Secondary color for comparison period bars
	 */
	secondaryColor?: string;

	/**
	 * Formatter for values. May return an element, e.g. to attach a tooltip.
	 */
	valueFormatter?: ( value: number ) => ReactNode;

	/**
	 * Formatter for delta values
	 */
	deltaFormatter?: ( value: number ) => string;
	/**
	 * Columns drawn after the value, each with its change when comparing, in this order. An
	 * entry without a column's figure leaves its cells blank.
	 */
	figureColumns?: LeaderboardFigureColumn[];

	/**
	 * Column headings, drawn as the first row of the grid so each lines up with its column. The
	 * figure columns are headed by their `label`. Hidden from screen readers, which read the
	 * figure labels in each row instead.
	 */
	headings?: {
		/** Heads the labels and bars, e.g. "Referrers". */
		label: ReactNode;
		/** Heads the values, e.g. "Views". */
		value: ReactNode;
	};

	/**
	 * Whether the chart is in loading state
	 */
	loading?: boolean;

	/**
	 * Show only complete rows that fit the chart height instead of scrolling.
	 *
	 * Requires a container that constrains the chart's height; otherwise every
	 * row fits. Refits are debounced with the parent resize on the responsive
	 * export, so `LeaderboardChartUnresponsive` tracks a live drag more closely.
	 * @default false
	 */
	fitRows?: boolean;

	/**
	 * With `fitRows`, builds the one row that stands in for the rows hidden for lack of room,
	 * e.g. an "Other" row summing them. It takes the place of the first hidden row.
	 */
	getOverflowEntry?: ( hiddenEntries: LeaderboardEntry[] ) => LeaderboardEntry;

	/**
	 * Custom styling for the chart container
	 */
	style?: React.CSSProperties & {
		'--a8c-charts-border-radius-leaderboard-bar'?: string;
	};

	/**
	 * Custom labels for legend items
	 */
	legendLabels?: {
		/**
		 * Label for primary period data
		 */
		primary?: string;
		/**
		 * Label for comparison period data (only used when withComparison is true)
		 */
		comparison?: string;
	};

	/**
	 * Child components for composition API
	 */
	children?: ReactNode;
}
