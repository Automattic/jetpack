/**
 * Internal dependencies
 */
import {
	buildLeaderboardRow,
	type LeaderboardRowAction,
} from '../chart-leaderboard/leaderboard-row';
import type { ListMetric } from '../../helpers/list-metrics';
import type { LeaderboardChartData } from '../chart-leaderboard/leaderboard-chart';
import type { LeaderboardRowMedia } from '../chart-leaderboard/leaderboard-label';
import type { LeaderboardVariant } from '../chart-leaderboard/leaderboard-variant';

type PostLinkAction = Extract< LeaderboardRowAction, { kind: 'postLink' } >;
type VideoLinkAction = Extract< LeaderboardRowAction, { kind: 'videoLink' } >;

type OptionalSearch< TAction extends { search: Record< string, unknown > } > = Omit<
	TAction,
	'search'
> & { search?: Record< string, unknown > };

/**
 * A row action as a widget declares it: the chart's actions, except that a detail link
 * may omit `search`, which the leaderboard fills with the dashboard's window.
 */
export type LeaderboardRowInputAction =
	| Exclude< LeaderboardRowAction, PostLinkAction | VideoLinkAction >
	| OptionalSearch< PostLinkAction >
	| OptionalSearch< VideoLinkAction >;

/**
 * One ranked row, in the widget's own terms.
 */
export type LeaderboardRowInput = {
	/**
	 * Stable row key.
	 */
	id: string;
	/**
	 * Label text.
	 */
	label: string;
	/**
	 * Value for the selected period.
	 */
	value: number;
	/**
	 * Value for the comparison period; `undefined` when the row has no match there.
	 */
	previousValue?: number;
	/**
	 * Further figures, each drawn in its column when the leaderboard's `columns.figures` names
	 * the metric, e.g. the requests blocked beside the requests served.
	 */
	figures?: Partial< Record< ListMetric, { value: number; previousValue?: number } > >;
	/**
	 * Media before the label. Defaults to none.
	 */
	media?: LeaderboardRowMedia;
	/**
	 * What selecting the row does. Defaults to nothing. A row with children drills down
	 * into them instead, when the leaderboard has a `drillDown`; a `static` link stays on its label.
	 */
	action?: LeaderboardRowInputAction;
	/**
	 * Heading over its children once opened, e.g. "Bots" under "Companies". Omit to keep
	 * the top-level heading.
	 */
	childrenLabel?: string;
	/**
	 * Rows one level down, shown when the row is selected.
	 */
	children?: readonly LeaderboardRowInput[];
	/**
	 * Whether the children carry comparison values.
	 */
	childrenHaveComparison?: boolean;
	/**
	 * Keeps the row when others are folded for lack of room, after them, unless keeping it would
	 * leave no other row, when it folds in too.
	 */
	pinned?: 'end';
	/**
	 * Heads a section: a bold row with no bar and no action, whose rows below scale their bars
	 * against each other, up to the next heading.
	 */
	heading?: boolean;
};

/**
 * How the leaderboard turns a row with children into a drill-down.
 */
export type LeaderboardDrillDownOptions = {
	/**
	 * Called with the row the user drilled into.
	 */
	onSelect: ( row: LeaderboardRowInput ) => void;
	/**
	 * Accessible name of a row that drills down, e.g. "View clicked links for %s".
	 */
	rowAriaLabel: ( row: LeaderboardRowInput ) => string;
};

export type BuildLeaderboardChartDataOptions = {
	/**
	 * Rows past this count are dropped; `0` keeps every row.
	 */
	maxRows?: number;
	/**
	 * The dashboard window a detail link carries when the row declares none.
	 */
	detailSearch?: Record< string, unknown >;
	/**
	 * The look the rows draw with; the row chrome follows it. Defaults to `list`.
	 */
	variant?: LeaderboardVariant;
	/**
	 * Makes every row with children a drill-down button. Without it, such rows keep their own action.
	 */
	drillDown?: LeaderboardDrillDownOptions;
};

const NO_MEDIA: LeaderboardRowMedia = { kind: 'none' };
const NO_ACTION: LeaderboardRowAction = { kind: 'static' };

function resolveAction(
	row: LeaderboardRowInput,
	detailSearch: Record< string, unknown >,
	drillDown: LeaderboardDrillDownOptions | undefined
): LeaderboardRowAction {
	// Children win over an href: a chart row cannot be a button and hold a link at once. A
	// dashboard page link stays, on the label beside the row button.
	if ( drillDown && row.children?.length ) {
		const link = row.action?.kind === 'static' ? row.action.link : undefined;

		return {
			kind: 'drillDown',
			onClick: () => drillDown.onSelect( row ),
			...( link ? { link } : {} ),
			ariaLabel: drillDown.rowAriaLabel( row ),
		};
	}

	const action = row.action;
	if ( ! action ) {
		return NO_ACTION;
	}
	if ( action.kind === 'postLink' || action.kind === 'videoLink' ) {
		return { ...action, search: action.search ?? detailSearch };
	}
	return action;
}

/**
 * Turn ranked rows into what `LeaderboardChart` draws: both period values and the shared
 * row chrome. The chart derives the shares and deltas.
 *
 * @param rows                 - Ranked rows, in display order.
 * @param options              - Row limit, the detail-link window and the drill-down.
 * @param options.maxRows      - Rows past this count are dropped; `0` keeps every row.
 * @param options.detailSearch - The dashboard window a detail link carries when the row declares none.
 * @param options.drillDown    - Makes every row with children a drill-down button.
 * @param options.variant      - The look the rows draw with.
 * @return The chart rows.
 */
export function buildLeaderboardChartData(
	rows: readonly LeaderboardRowInput[],
	{ maxRows = 0, detailSearch = {}, drillDown, variant }: BuildLeaderboardChartDataOptions = {}
): LeaderboardChartData {
	const visible = maxRows > 0 ? rows.slice( 0, maxRows ) : rows;

	return visible.map( row => ( {
		id: row.id,
		// The chart's plain label, which it styles as a heading.
		...( row.heading
			? { label: row.label, heading: true }
			: buildLeaderboardRow( {
					label: row.label,
					media: row.media ?? NO_MEDIA,
					action: resolveAction( row, detailSearch, drillDown ),
					variant,
				} ) ),
		currentValue: row.value,
		previousValue: row.previousValue,
		figures: row.figures,
		pinned: row.pinned,
	} ) );
}
