import { Stack } from '@wordpress/ui';
import { useCallback } from 'react';
import { action } from 'storybook/actions';
import { expect, userEvent, waitFor, within } from 'storybook/test';
import { useGlobalChartsContext } from '../../../providers';
import {
	chartDecorator,
	sharedChartArgTypes,
	sharedThemeArgs,
	ChartStoryArgs,
	trafficSourcesData as sampleData,
	shortTrafficSourcesData as smallDataset,
	revenueMetricsData as largeValues,
	decliningMetricsData as negativeGrowth,
	categorizedMetricsData as dataWithImageColor,
	netSalesBySourceData as netSalesData,
	themeArgTypes,
} from '../../../stories';
import {
	legendArgTypes,
	extractLegendConfig,
	type LegendStoryControls,
} from '../../../stories/legend-config';
import { formatMetricValue, lightenHexColor } from '../../../utils';
import { SUBPIXEL_TOLERANCE } from '../hooks';
import LeaderboardChart, { LeaderboardChartUnresponsive } from '../leaderboard-chart';
import type { ChartLegendConfig, LeaderboardEntry } from '../../../types';
import type { Meta, StoryObj } from '@storybook/react';

type StoryArgs = ChartStoryArgs< React.ComponentProps< typeof LeaderboardChart > > &
	LegendStoryControls;

const meta: Meta< StoryArgs > = {
	title: 'JS Packages/Charts Library/Charts/Leaderboard Chart',
	component: LeaderboardChart,
	parameters: {
		layout: 'centered',
	},
	tags: [ 'autodocs' ],
	argTypes: {
		data: {
			control: 'object',
			description: 'Array of leaderboard entries to display',
			table: {
				type: { summary: 'LeaderboardEntry[]' },
			},
		},
		withComparison: {
			control: 'boolean',
			description: 'Whether to show comparison data (previous period bars and delta values)',
			table: {
				defaultValue: { summary: 'false' },
			},
		},
		primaryColor: {
			control: 'color',
			description:
				'Primary color for current period bars. Defaults to the first palette slot, `--a8c-charts-color-series-1`.',
		},
		secondaryColor: {
			control: 'color',
			description:
				'Secondary color for comparison period bars. Defaults to the second palette slot, `--a8c-charts-color-series-2`.',
		},
		valueFormatter: {
			control: false,
			description: 'Custom formatter function for values',
			table: {
				type: { summary: '(value: number) => string' },
				defaultValue: { summary: 'formatMetricValue with compact notation' },
			},
		},
		deltaFormatter: {
			control: false,
			description: 'Custom formatter function for delta values',
			table: {
				type: { summary: '(value: number) => string' },
				defaultValue: { summary: 'formatMetricValue as percentage' },
			},
		},
		loading: {
			control: 'boolean',
			description: 'Whether the chart is in loading state',
			table: {
				defaultValue: { summary: 'false' },
			},
		},
		className: {
			control: 'text',
			description: 'Additional CSS class name for the chart container',
			table: {
				type: { summary: 'string' },
			},
		},
		style: {
			control: 'object',
			description: 'Custom styling for the chart container',
			table: {
				type: { summary: 'React.CSSProperties' },
			},
		},
		withOverlayLabel: {
			control: 'boolean',
			description: 'Whether to overlay the label on top of the bar',
			table: {
				defaultValue: { summary: 'false' },
			},
		},
		negativeBars: {
			control: 'inline-radio',
			options: [ 'diverge', 'clamp' ],
			description: 'How a negative value draws: from a shared zero point, or as an empty bar',
			table: {
				defaultValue: { summary: 'diverge' },
			},
		},
		legendLabels: {
			control: 'object',
			description: 'Custom labels for legend items',
			table: {
				category: 'Legend',
				type: { summary: '{ primary?: string; comparison?: string }' },
				defaultValue: { summary: 'undefined' },
			},
		},
		...sharedChartArgTypes,
		...legendArgTypes,
		...themeArgTypes,
	},
	args: {
		primaryColor: undefined,
		secondaryColor: undefined,
		themeName: 'default',
		showLegend: false,
		legendPosition: 'bottom',
		legendAlignment: 'center',
		legendOrientation: 'horizontal',
		legendShape: 'circle',
		withOverlayLabel: false,
	},
	decorators: [ chartDecorator ],
	render: args => {
		const legend = extractLegendConfig< ChartLegendConfig< LeaderboardEntry > >( args );
		return <LeaderboardChart { ...args } legend={ legend } />;
	},
};

export default meta;
type Story = StoryObj< StoryArgs >;

export const Default: Story = {
	args: {
		...sharedThemeArgs,
		data: sampleData,
		withComparison: true,
		loading: false,
	},
};

export const FixedDimensions: Story = {
	args: {
		...Default.args,
		width: 300,
		height: 400,
	},
};

export const AspectRatio: Story = {
	args: {
		...Default.args,
		aspectRatio: 0.4,
	},
};

export const WithoutComparison: Story = {
	args: {
		data: sampleData,
		withComparison: false,
		loading: false,
	},
};

const blockedBySource: Record< string, [ number, number ] > = {
	direct: [ 62, 21 ],
	social: [ 26700, 2444 ],
	search: [ 0, 0 ],
	email: [ 5, 1 ],
};

export const WithFigureColumns: Story = {
	args: {
		...Default.args,
		data: sampleData.map( entry => {
			const [ value, previousValue ] = blockedBySource[ entry.id ] ?? [];
			return value === undefined
				? entry
				: { ...entry, figures: { blocked: { value, previousValue } } };
		} ),
		figureColumns: [ { id: 'blocked', label: 'Blocked' } ],
		headings: { label: 'Sources', value: 'Visitors' },
	},
	parameters: {
		docs: {
			description: {
				story:
					'A `figureColumns` entry draws the figure each row carries under its `id` in a column after the value, and its change after that when comparing. "Referral" carries none, so its cells stay blank. `headings` names the columns in the first row of the grid, where the `Blocked` heading comes from the column\'s `label`.',
			},
		},
	},
};

export const WithOverlayLabel: Story = {
	args: {
		data: sampleData,
		withOverlayLabel: true,
	},
	render: args => <LeaderboardChartWithOverlayLabel { ...args } />,
};

const sectionData: LeaderboardEntry[] = [
	{ id: 'ai', label: 'AI', currentValue: 1252, previousValue: 1300, heading: true },
	{ id: 'ai-search', label: 'AI search', currentValue: 1100, previousValue: 1068 },
	{ id: 'ai-agents', label: 'AI assistants & agents', currentValue: 151, previousValue: 148 },
	{ id: 'other', label: 'Other', currentValue: 34700, previousValue: 31300, heading: true },
	{ id: 'identified', label: 'Identified bots', currentValue: 22700, previousValue: 18760 },
	{ id: 'search-engines', label: 'Search engines', currentValue: 9400, previousValue: 9400 },
];

export const WithSections: Story = {
	args: {
		data: sectionData,
		withComparison: true,
		withOverlayLabel: true,
	},
	render: args => <LeaderboardChartWithOverlayLabel { ...args } />,
	parameters: {
		docs: {
			description: {
				story:
					'An entry with `heading: true` starts a section. It draws its label, value and change without a bar, and the bars after it scale against the largest row of their own section.',
			},
		},
	},
};

const zeroChangeData: LeaderboardEntry[] = sampleData.map( ( entry, index ) =>
	index === 0
		? {
				...entry,
				currentValue: 0,
				previousValue: 0,
			}
		: entry
);

export const ZeroChange: Story = {
	args: {
		data: zeroChangeData,
		withComparison: true,
		loading: false,
	},
	parameters: {
		docs: {
			description: {
				story:
					'The first row is `0` in both periods, so its genuine zero change renders as a neutral `0%` rather than an unavailable-delta placeholder.',
			},
		},
	},
	play: async ( { canvasElement } ) => {
		const canvas = within( canvasElement );

		await expect( canvas.getByText( '0%' ) ).toBeInTheDocument();
		await expect( canvas.queryByText( 'Percentage change unavailable' ) ).not.toBeInTheDocument();
	},
};

const unavailableDeltaData: LeaderboardEntry[] = sampleData.map( ( entry, index ) =>
	index === 0
		? {
				...entry,
				previousValue: 0,
			}
		: entry
);

export const UnavailableDelta: Story = {
	args: {
		data: unavailableDeltaData,
		withComparison: true,
		loading: false,
	},
	parameters: {
		docs: {
			description: {
				story:
					'The first row has a known previous value of `0`, so its comparison data remains available while its mathematically undefined percentage change renders as an em dash instead of `+100%`.',
			},
		},
	},
	play: async ( { canvasElement } ) => {
		const canvas = within( canvasElement );

		// getAllByText rather than getByText so adding another placeholder row to
		// the fixture fails on the count instead of on an ambiguous match.
		await expect( canvas.getAllByText( '—' ) ).toHaveLength( 1 );
		await expect( canvas.getByText( 'Percentage change unavailable' ) ).toBeInTheDocument();
		// The discriminator: a known previous value of 0 must not fall into the
		// missing-comparison bucket.
		await expect( canvas.queryByText( 'No comparison data' ) ).not.toBeInTheDocument();
		await expect( canvas.queryByText( '+100%' ) ).not.toBeInTheDocument();
	},
};

const missingComparisonData: LeaderboardEntry[] = sampleData.map( entry =>
	entry.id === 'social' || entry.id === 'referral'
		? {
				id: entry.id,
				label: entry.label,
				currentValue: entry.currentValue,
			}
		: entry
);

export const MissingComparisonRows: Story = {
	args: {
		data: missingComparisonData,
		withComparison: true,
		loading: false,
	},
	parameters: {
		docs: {
			description: {
				story:
					'Rows without a matching comparison-period value ("Social Media" and "Referral" here) omit `previousValue`. Those rows render no comparison bar and show a placeholder in the delta column instead of a fabricated value.',
			},
		},
	},
	play: async ( { canvasElement } ) => {
		const canvas = within( canvasElement );

		await expect( canvas.getAllByText( '—' ) ).toHaveLength( 2 );
		await expect( canvas.getAllByText( 'No comparison data' ) ).toHaveLength( 2 );
	},
};

export const MissingComparisonRowsWithOverlayLabel: Story = {
	args: {
		data: missingComparisonData,
		withComparison: true,
		withOverlayLabel: true,
		loading: false,
		style: {
			'--a8c-charts-border-radius-leaderboard-bar': '4px',
		},
	},
	render: args => <LeaderboardChartWithOverlayLabel { ...args } />,
	parameters: {
		docs: {
			description: {
				story:
					'Missing comparison rows in the overlay-label variant, as used by the Premium Analytics Stats widgets. The delta column still shows a placeholder for rows without comparison data.',
			},
		},
	},
};

export const Loading: Story = {
	args: {
		data: sampleData,
		withComparison: true,
		loading: true,
	},
};

const onLeaderboardItemClick = action( 'leaderboard-item-click' );

const InteractiveRowLabel = ( {
	children,
	title,
}: {
	children: React.ReactNode;
	title: string;
} ) => (
	<span
		data-testid="interactive-row-label"
		style={ {
			display: 'flex',
			alignItems: 'center',
			minHeight: '40px',
			minWidth: 0,
			padding: '0 6px',
			fontSize: '13px',
		} }
	>
		<span
			title={ title }
			style={ { overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' } }
		>
			{ children }
		</span>
	</span>
);

const interactiveData: LeaderboardEntry[] = [
	...sampleData,
	{
		id: 'long-campaign',
		label:
			'black_friday_early_access_wordpress_hosting_bundle_2026_newsletter_campaign_for_returning_subscribers_in_europe_and_north_america',
		currentValue: 1500,
		previousValue: 1200,
	},
];

const nearlyFullWidthLabel =
	'Partner newsletter for returning subscribers in Europe and North America during the holiday sale week of 2026';

export const Interactive: Story = {
	args: {
		data: [
			...sampleData,
			{ id: 'long-label', label: nearlyFullWidthLabel, currentValue: 1500, previousValue: 1200 },
		].map( entry => ( { ...entry, onClick: () => onLeaderboardItemClick( entry.id ) } ) ),
		withComparison: true,
		containerWidth: '800px',
	},
	render: args => <LeaderboardChartUnresponsive { ...args } />,
	parameters: {
		docs: {
			description: {
				story:
					'Interactive rows with plain string labels and comparison bars. A string label on an interactive row stays on one line and ends in an ellipsis, so the narrower label on hover and focus never wraps and the rows below stay put.',
			},
		},
	},
	play: async ( { canvasElement } ) => {
		const row = within( canvasElement ).getByRole( 'button', {
			name: name => name.startsWith( nearlyFullWidthLabel ),
		} );
		const restingHeight = row.getBoundingClientRect().height;

		row.focus();
		await Promise.all( row.getAnimations( { subtree: true } ).map( ( { finished } ) => finished ) );

		expect( row.getBoundingClientRect().height ).toBe( restingHeight );
	},
};

const onLeaderboardLabelLinkClick = action( 'label-link-click' );

const DemoLabelLink = ( { entry }: { entry: LeaderboardEntry } ) => {
	// Following even a hash link makes Storybook's manager redirect.
	const handleClick = useCallback(
		( event: React.MouseEvent< HTMLAnchorElement > ) => {
			event.preventDefault();
			onLeaderboardLabelLinkClick( entry.id );
		},
		[ entry.id ]
	);

	return (
		<a href={ `#${ entry.id }` } onClick={ handleClick }>
			{ entry.label }
		</a>
	);
};

export const InteractiveOverlayLabel: Story = {
	args: {
		data: interactiveData.map( entry => ( {
			...entry,
			label: (
				<InteractiveRowLabel title={ String( entry.label ) }>{ entry.label }</InteractiveRowLabel>
			),
			onClick: () => onLeaderboardItemClick( entry.id ),
		} ) ),
		withComparison: true,
		withOverlayLabel: true,
		style: {
			'--a8c-charts-border-radius-leaderboard-bar': '4px',
		},
	},
	render: args => <LeaderboardChartWithOverlayLabel { ...args } />,
	parameters: {
		docs: {
			description: {
				story:
					'Rows with an `onClick` become interactive: the whole row is clickable and keyboard-focusable (Enter/Space), with a chevron revealed on hover/focus. The consumer supplies the action (e.g. drill-down).',
			},
		},
	},
	play: async ( { canvasElement } ) => {
		const canvas = within( canvasElement );
		const longLabel = String( interactiveData[ interactiveData.length - 1 ].label );
		const row = canvas.getByRole( 'button', { name: name => name.startsWith( longLabel ) } );
		const label = within( row ).getByText( longLabel );
		const value = within( row ).getByText( '1.5K' );
		const valueRestingLeft = value.getBoundingClientRect().left;

		row.focus();
		await Promise.all( row.getAnimations( { subtree: true } ).map( ( { finished } ) => finished ) );

		expect( value.getBoundingClientRect().left ).toBeLessThan( valueRestingLeft );
		expect( label.getBoundingClientRect().right ).toBeLessThanOrEqual(
			value.getBoundingClientRect().left
		);
	},
};

export const InteractiveOverlayLabelLink: Story = {
	args: {
		...sharedThemeArgs,
		data: interactiveData.map( entry => ( {
			...entry,
			// The span fills the label cell, so only the name itself is the link.
			label: (
				<InteractiveRowLabel title={ String( entry.label ) }>
					<DemoLabelLink entry={ entry } />
				</InteractiveRowLabel>
			),
			onClick: () => onLeaderboardItemClick( entry.id ),
			ariaLabel: `View details for ${ entry.label }`,
			hasInteractiveLabel: true,
		} ) ),
		withComparison: true,
		withOverlayLabel: true,
		style: {
			'--a8c-charts-border-radius-leaderboard-bar': '4px',
		},
	},
	render: args => <LeaderboardChartWithOverlayLabel { ...args } />,
	parameters: {
		docs: {
			description: {
				story:
					'A row that drills down and also links its label. With `hasInteractiveLabel`, clicking the name fires only `label-link-click` and clicking anywhere else on the row fires only `leaderboard-item-click`; Tab reaches the link, then the row button.',
			},
		},
	},
	play: async ( { canvasElement } ) => {
		const canvas = within( canvasElement );
		const button = canvas.getByRole( 'button', {
			name: `View details for ${ sampleData[ 0 ].label }`,
		} );

		expect( button ).not.toContainElement(
			canvas.getByRole( 'link', { name: String( sampleData[ 0 ].label ) } )
		);

		// A focused nested control turns the row's hover inset off, but must not lift the label cap.
		const longLabel = String( interactiveData[ interactiveData.length - 1 ].label );
		const label = canvas.getAllByTestId( 'interactive-row-label' ).at( -1 );
		const restingRight = label.getBoundingClientRect().right;

		canvas.getByRole( 'link', { name: longLabel } ).focus();
		await Promise.all( document.getAnimations().map( ( { finished } ) => finished ) );

		expect( label.getBoundingClientRect().right ).toBeLessThan( restingRight );
	},
};

const MIXED_ROW_KINDS = [
	'drill-down',
	'drill-down-with-link',
	'inert',
	'link-only',
	'drill-down',
] as const;

export const InteractiveOverlayLabelMixed: Story = {
	args: {
		...sharedThemeArgs,
		data: interactiveData.map( ( entry, index ): LeaderboardEntry => {
			const onClick = () => onLeaderboardItemClick( entry.id );

			switch ( MIXED_ROW_KINDS[ index % MIXED_ROW_KINDS.length ] ) {
				case 'drill-down':
					return {
						...entry,
						label: (
							<InteractiveRowLabel title={ String( entry.label ) }>
								{ entry.label }
							</InteractiveRowLabel>
						),
						onClick,
					};
				case 'drill-down-with-link':
					return {
						...entry,
						label: (
							<InteractiveRowLabel title={ String( entry.label ) }>
								<DemoLabelLink entry={ entry } />
							</InteractiveRowLabel>
						),
						onClick,
						ariaLabel: `View details for ${ entry.label }`,
						hasInteractiveLabel: true,
					};
				case 'link-only':
					return {
						...entry,
						label: (
							<InteractiveRowLabel title={ String( entry.label ) }>
								<DemoLabelLink entry={ entry } />
							</InteractiveRowLabel>
						),
					};
				default:
					return {
						...entry,
						label: (
							<InteractiveRowLabel title={ String( entry.label ) }>
								{ entry.label }
							</InteractiveRowLabel>
						),
					};
			}
		} ),
		withComparison: true,
		withOverlayLabel: true,
		style: {
			'--a8c-charts-border-radius-leaderboard-bar': '4px',
		},
	},
	render: args => <LeaderboardChartWithOverlayLabel { ...args } />,
	parameters: {
		docs: {
			description: {
				story:
					'Drill-down rows, a drill-down row whose label is also a link, an inert row, and an inert row whose label is a link, with the overlay-label presentation used by Jetpack Stats. `hasInteractiveLabel` is set per entry, like `onClick`, and only the row that both drills down and links uses it; a row without `onClick` can hold a link without it. Being clickable is a visual affordance only — it must not change a row height or column alignment, otherwise a drill-down that swaps clickable parent rows for non-clickable child rows visibly shifts the list.',
			},
		},
	},
	play: async ( { canvasElement } ) => {
		const grid = canvasElement.querySelector( '[class*="leaderboardChart__content"] > *' );

		// Every entry is a list item; only the plain drill-down ones are a button directly.
		const rows = grid.querySelectorAll( ':scope > [role="listitem"]' );
		expect( rows ).toHaveLength( interactiveData.length );

		// The story must actually mix both row types for the rest to mean anything.
		const interactiveRows = grid.querySelectorAll( ':scope > [role="listitem"] > button' ).length;
		expect( interactiveRows ).toBeGreaterThan( 0 );
		expect( interactiveRows ).toBeLessThan( interactiveData.length );

		// Interactive and static list items must have the same height.
		const heights = new Set( [ ...rows ].map( row => row.getBoundingClientRect().height ) );
		expect( heights.size ).toBe( 1 );

		// Column edges are read off the cells themselves, since the row padding
		// insets them from the list item edge.
		const edge = ( selector: string, side: 'left' | 'right' ) =>
			new Set(
				[ ...grid.querySelectorAll( selector ) ].map( cell => cell.getBoundingClientRect()[ side ] )
			);
		expect( edge( '[class*="barWithLabelContainer"]', 'left' ).size ).toBe( 1 );
		expect( edge( '[class*="valueContainer"]', 'right' ).size ).toBe( 1 );
	},
};

export const Animation: Story = {
	args: {
		...Default.args,
		animation: true,
	},
};

export const CustomColors: Story = {
	args: {
		data: sampleData,
		withComparison: true,
		loading: false,
		primaryColor: 'red',
		secondaryColor: 'green',
	},
};

export const SmallDataset: Story = {
	args: {
		data: smallDataset,
		withComparison: true,
		loading: false,
	},
};

export const EmptyData: Story = {
	args: {
		data: [],
		withComparison: true,
		loading: false,
	},
};

export const EmptyDataWithChildren: Story = {
	args: {
		data: [],
		withComparison: true,
		loading: false,
	},
	render: args => (
		<LeaderboardChart { ...args }>
			<Stack direction="row" gap="xs" align="center" justify="center">
				Child element
			</Stack>
		</LeaderboardChart>
	),
};

export const LargeValues: Story = {
	args: {
		data: largeValues,
		withComparison: true,
		loading: false,
	},
};

export const NegativeGrowth: Story = {
	args: {
		data: negativeGrowth,
		withComparison: true,
		loading: false,
	},
};

export const NegativeValues: Story = {
	args: {
		data: netSalesData,
		withComparison: true,
		loading: false,
		valueFormatter: ( value: number ) =>
			formatMetricValue( value, 'currency', {
				useMultipliers: false,
				decimals: 0,
			} ),
	},
	parameters: {
		docs: {
			description: {
				story:
					'A negative value puts every row on a shared zero point, placed in proportion to the range of shares derived from the values: negative bars extend toward the inline start and positive bars toward the inline end.',
			},
		},
	},
};

export const CurrencyFormatting: Story = {
	args: {
		data: sampleData,
		withComparison: true,
		loading: false,

		valueFormatter: ( value: number ) =>
			formatMetricValue( value, 'currency', {
				useMultipliers: true,
				decimals: 1,
			} ),
		deltaFormatter: ( value: number ) =>
			formatMetricValue( value / 100, 'average', {
				decimals: 0,
			} ),
	},
};

export const NumberFormatting: Story = {
	args: {
		data: sampleData,
		withComparison: true,
		loading: false,

		valueFormatter: ( value: number ) =>
			formatMetricValue( value, 'number', {
				useMultipliers: false,
				decimals: 0,
			} ),
		deltaFormatter: ( value: number ) =>
			formatMetricValue( value / 100, 'average', {
				decimals: 1,
			} ),
	},
};

const CustomLabelComponent = ( { label, imageColor, style = {} } ) => (
	<div
		style={ {
			display: 'flex',
			alignItems: 'center',
			gap: '8px',
			...style,
		} }
	>
		<img
			src={ `data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='50' height='50'><rect width='50' height='50' fill='${ encodeURIComponent(
				imageColor
			) }'/></svg>` }
			alt="icon"
			style={ {
				width: '28px',
				height: '28px',
				verticalAlign: 'middle',
				borderRadius: '4px',
			} }
		/>
		<span style={ { fontSize: '13px' } }>{ label }</span>
	</div>
);

export const CustomLabel: Story = {
	args: {
		data: dataWithImageColor.map( entry => ( {
			...entry,
			label: <CustomLabelComponent label={ entry.label } imageColor={ entry.imageColor } />,
		} ) ),
		withComparison: false,
		loading: false,
	},
};

export const AdvancedFormatting: Story = {
	args: {
		data: largeValues,
		withComparison: true,
		loading: false,

		valueFormatter: ( value: number ) => {
			if ( value >= 1000000 ) {
				return formatMetricValue( value, 'currency', {
					useMultipliers: true,
					decimals: 1,
				} );
			}
			return formatMetricValue( value, 'currency', {
				useMultipliers: false,
				decimals: 0,
			} );
		},
		deltaFormatter: ( value: number ) =>
			formatMetricValue( value / 100, 'average', {
				decimals: 1,
				signDisplay: 'always',
			} ),
	},
};

// How far the overlay-label bar travels from white toward the series color.
//
// The label is drawn on the bar, so at full strength the series color competes with the label text for contrast. Blended rather than passed as `rgba()`: `primaryColor` cannot carry alpha, since `resolveColor` normalizes every override through `normalizeColorToHex`, whose `formatHex()` drops it.
const OVERLAY_LABEL_BAR_TINT = 0.08;

const LeaderboardChartWithOverlayLabel = ( args: StoryArgs ) => {
	const { getElementStyles } = useGlobalChartsContext();
	const { color: primaryColor } = getElementStyles( {
		index: 0,
		overrideColor: args.primaryColor,
	} );

	const tintedPrimaryColor = lightenHexColor( primaryColor, 1 - OVERLAY_LABEL_BAR_TINT );

	return <LeaderboardChart { ...args } primaryColor={ tintedPrimaryColor } />;
};

export const OverlayLabelWithImage: Story = {
	args: {
		data: [
			...dataWithImageColor,
			{
				id: 'affiliate',
				label: 'Affiliate',
				currentValue: 2100,
				previousValue: -400,
				imageColor: '#00A32A',
			},
			{
				id: 'email',
				label: 'Email',
				currentValue: -1200,
				previousValue: 800,
				imageColor: '#D63638',
			},
		].map( entry => ( {
			...entry,
			label: (
				<CustomLabelComponent
					label={ entry.label }
					imageColor={ entry.imageColor }
					style={ { padding: '6px' } }
				/>
			),
		} ) ),
		withComparison: true,
		withOverlayLabel: true,
		negativeBars: 'clamp',
		loading: false,
		style: {
			'--a8c-charts-border-radius-leaderboard-bar': '4px',
		},
	},
	render: args => <LeaderboardChartWithOverlayLabel { ...args } />,
};

export const WithLegend: Story = {
	args: {
		data: sampleData,
		withComparison: true,
		loading: false,
		showLegend: true,
	},
	parameters: {
		docs: {
			description: {
				story:
					'Props-based legend using `showLegend` and the `legend` config object. Use Storybook controls to adjust legend position, alignment, orientation, shape, and interactivity.',
			},
		},
	},
};

export const WithLegendLabels: Story = {
	args: {
		data: sampleData,
		withComparison: true,
		loading: false,
		showLegend: true,
		legendLabels: {
			primary: 'Aug 11-Sep 9, 2025',
			comparison: 'Jul 11-Aug 11, 2025',
		},
	},
	parameters: {
		docs: {
			description: {
				story:
					'Props-based legend using `showLegend`, the `legend` config object, and the `legendLabels` prop to customize primary and comparison labels. Other legend options (position, alignment, orientation, shape, interactivity) can be adjusted via Storybook controls.',
			},
		},
	},
};

export const WithCompositionLegend: Story = {
	render: args => {
		const legend = extractLegendConfig< ChartLegendConfig< LeaderboardEntry > >( args );
		return (
			<LeaderboardChart
				{ ...args }
				legend={ { interactive: legend?.interactive } }
				chartId="composition-leaderboard-chart"
			>
				<LeaderboardChart.Legend
					{ ...legend }
					shapeStyles={ { width: 8, height: 8, ...legend?.shapeStyles } }
				/>
			</LeaderboardChart>
		);
	},
	args: {
		data: sampleData,
		withComparison: true,
		loading: false,
	},
	parameters: {
		docs: {
			description: {
				story:
					'Composition API using `<LeaderboardChart.Legend />` as a child component for explicit legend placement and configuration. This is the recommended approach for flexible legend positioning.',
			},
		},
	},
};
const aiCompanies: LeaderboardEntry[] = [
	[ 'OpenAI', 1600 ],
	[ 'Anthropic', 869 ],
	[ 'Meta', 723 ],
	[ 'ByteDance', 356 ],
	[ 'Amazon', 335 ],
	[ 'Perplexity', 218 ],
	[ 'Google', 163 ],
	[ 'Apple', 119 ],
].map( ( [ label, currentValue ]: [ string, number ] ) => ( {
	id: label.toLowerCase(),
	label,
	currentValue,
} ) );

const getOtherCompanies = ( hidden: LeaderboardEntry[] ): LeaderboardEntry => ( {
	id: 'other',
	label: `Other companies (${ hidden.length })`,
	currentValue: hidden.reduce( ( sum, entry ) => sum + entry.currentValue, 0 ),
} );

export const FitRowsWithOverflowRow: Story = {
	render: args => (
		<LeaderboardChartUnresponsive { ...args } fitRows getOverflowEntry={ getOtherCompanies } />
	),
	args: {
		data: [
			...aiCompanies,
			{ id: 'unattributed', label: 'Unattributed', currentValue: 130, pinned: 'end' },
		],
		withComparison: false,
		loading: false,
		containerWidth: '360px',
		containerHeight: '220px',
		withPadding: false,
		resize: 'vertical',
	},
	parameters: {
		docs: {
			description: {
				story:
					"With `getOverflowEntry`, the rows `fitRows` hides are handed to the caller, and the row it returns stands in for them. A row marked `pinned: 'end'` is kept after it. Drag the resize handle: rows move in and out of the overflow row as the height changes.",
			},
		},
	},
};

export const FitRows: Story = {
	render: args => <LeaderboardChartUnresponsive { ...args } fitRows />,
	args: {
		data: sampleData,
		loading: false,
		// The decorator's box stands in for a fixed-height dashboard tile. The
		// chart fills it, so dragging its resize handle changes the height the
		// rows are fitted to. No padding, so the tile height is the chart height.
		containerWidth: '360px',
		containerHeight: '180px',
		withPadding: false,
		resize: 'vertical',
	},
	parameters: {
		docs: {
			description: {
				story:
					"`fitRows` shows only the rows that fit the chart height instead of scrolling, for charts placed in a fixed-height container such as a dashboard tile. Rows that do not fit keep their place in the layout but are hidden from painting, hit testing, focus order, and the accessibility tree, so growing the container reveals them again immediately. Drag the container's resize handle to watch the visible row count follow the height — a row appears only once it fits whole.",
			},
		},
	},
	play: async ( { canvasElement } ) => {
		// Row heights depend on the web fonts, so measuring before they land
		// samples geometry the chart is still in the middle of correcting.
		await document.fonts.ready;

		const content = canvasElement.querySelector( '[class*="leaderboardChart__content"]' );
		const grid = content.querySelector( ':scope > [data-leaderboard-grid]' );
		const rows = [ ...grid.querySelectorAll( ':scope > [data-row-index]' ) ];
		const isHidden = row => getComputedStyle( row ).visibility === 'hidden';
		const visibleCount = () =>
			new Set(
				rows.filter( row => ! isHidden( row ) ).map( row => row.getAttribute( 'data-row-index' ) )
			).size;

		// The story only means something if the height actually forces a cut.
		await waitFor( () => {
			const hidden = rows.filter( isHidden );
			expect( hidden.length ).toBeGreaterThan( 0 );
			expect( hidden.length ).toBeLessThan( rows.length );
		} );

		// No inner scrollbar: the rows that do not fit are hidden, not scrolled to.
		expect( getComputedStyle( content ).overflow ).toBe( 'hidden' );

		// Every row left visible is whole — none is clipped by the container edge.
		const wholeRowsOnly = () => {
			const contentBottom = content.getBoundingClientRect().bottom;
			for ( const row of rows ) {
				if ( isHidden( row ) ) {
					continue;
				}
				expect( row.getBoundingClientRect().bottom ).toBeLessThanOrEqual(
					contentBottom + SUBPIXEL_TOLERANCE
				);
			}
		};
		wholeRowsOnly();

		// Assert the round trip: a pinned pixel height passes the first render and
		// silently breaks re-growth. The decorator's box is the resize target.
		const box = canvasElement.querySelector< HTMLElement >(
			'[data-testid="chart-story-container"]'
		);
		// Poll for the effect rather than sleeping a fixed amount: ResizeObserver
		// delivery is tied to the rendering pipeline, and a loaded CI runner can
		// miss a flat deadline.
		const resizeTo = async ( height, expected ) => {
			box.style.height = `${ height }px`;
			await waitFor( () => expected( visibleCount() ) );
			wholeRowsOnly();
			return visibleCount();
		};

		const atStart = visibleCount();

		const whenShort = await resizeTo( 100, count => expect( count ).toBeLessThan( atStart ) );
		await resizeTo( 280, count => expect( count ).toBeGreaterThan( whenShort ) );
		await resizeTo( 100, count => expect( count ).toBe( whenShort ) );
		await resizeTo( 180, count => expect( count ).toBe( atStart ) );
	},
};

export const FitRowsInteractive: Story = {
	render: args => <LeaderboardChartUnresponsive { ...args } fitRows />,
	args: {
		data: sampleData.map( entry => ( {
			...entry,
			onClick: () => onLeaderboardItemClick( entry.id ),
		} ) ),
		loading: false,
		containerWidth: '360px',
		containerHeight: '180px',
		withPadding: false,
		resize: 'vertical',
	},
	parameters: {
		docs: {
			description: {
				story:
					'`fitRows` with interactive rows: the rows that do not fit are hidden with `visibility: hidden`, which also removes them from the tab order and the accessibility tree. Tab through the chart to verify focus only ever lands on a fully visible row.',
			},
		},
	},
	play: async ( { canvasElement } ) => {
		await document.fonts.ready;

		const rows = [
			...canvasElement.querySelectorAll< HTMLElement >( '[data-row-index] > button' ),
		];
		const isHidden = ( row: HTMLElement ) => getComputedStyle( row ).visibility === 'hidden';

		// The focus walk only means something if the height actually forces a cut.
		let visible: HTMLElement[] = [];
		await waitFor( () => {
			visible = rows.filter( row => ! isHidden( row ) );
			expect( visible.length ).toBeGreaterThan( 0 );
			expect( visible.length ).toBeLessThan( rows.length );
		} );

		// Tab lands on each fitted row in order…
		visible[ 0 ].focus();
		expect( visible[ 0 ] ).toHaveFocus();
		for ( const row of visible.slice( 1 ) ) {
			await userEvent.tab();
			expect( row ).toHaveFocus();
		}

		// …then leaves the chart: no hidden row ever takes focus.
		await userEvent.tab();
		const hidden = rows.filter( isHidden );
		expect( hidden ).not.toContain( canvasElement.ownerDocument.activeElement );
	},
};
