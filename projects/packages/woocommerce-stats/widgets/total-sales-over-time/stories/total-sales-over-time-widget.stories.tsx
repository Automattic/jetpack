import { expect } from 'storybook/test';
import {
	createStoryWidgetType,
	DEFAULT_WIDGET_DASHBOARD_STORY_ARGS,
	forceWooReportState,
	registerWooReportMocks,
	storyReportParams,
	WidgetDashboardWithWidget as WidgetDashboardWithWidgetStory,
	widgetDashboardWithWidgetArgTypes,
	withinWidgetCanvas,
	withMockedSite,
	withWidgetCanvas,
	WOO_REPORT_PATHS,
	type WidgetDashboardWithWidgetControls,
} from '../../stories/shared';
import TotalSalesOverTimeRender from '../render';
import widgetManifest from '../widget.json';
import type { Meta, StoryObj } from '@storybook/react';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';
import type { ComponentProps, ComponentType } from 'react';

registerWooReportMocks();

const TOTAL_SALES_OVER_TIME_RENDER_MODULE = 'storybook/total-sales-over-time';
const ORDERS_REPORT_PATH = WOO_REPORT_PATHS.ordersByDate;

const storyWidgetType = createStoryWidgetType( widgetManifest );

interface TotalSalesOverTimeStoryControls {
	withComparison: boolean;
	chartType: 'line' | 'bar';
}

interface TotalSalesOverTimeDashboardStoryProps
	extends WidgetDashboardWithWidgetControls, TotalSalesOverTimeStoryControls {}

const storyControlArgTypes = {
	withComparison: {
		control: 'boolean',
		description: 'Include previous-period comparison report params.',
	},
	chartType: {
		control: 'inline-radio',
		options: [ 'line', 'bar' ],
		description: 'How the series is drawn.',
	},
} as const;

/**
 * Renders the widget close-up with the story controls as its attributes.
 *
 * @param controls                - The story controls.
 * @param controls.withComparison - Whether the report params carry a comparison window.
 * @param controls.chartType      - How the series is drawn.
 * @return The widget.
 */
function renderTotalSalesOverTimeWidget( {
	withComparison,
	chartType,
}: TotalSalesOverTimeStoryControls ) {
	return (
		<TotalSalesOverTimeRender
			attributes={ { reportParams: storyReportParams( { withComparison } ), chartType } }
		/>
	);
}

/**
 * Mounts the real widget dashboard around the widget, with the story controls as its attributes.
 *
 * @param props                - The dashboard controls plus the story controls.
 * @param props.withComparison - Whether the report params carry a comparison window.
 * @param props.chartType      - How the series is drawn.
 * @return The dashboard.
 */
function TotalSalesOverTimeDashboardStory( {
	withComparison,
	chartType,
	...dashboardArgs
}: TotalSalesOverTimeDashboardStoryProps ) {
	return (
		<WidgetDashboardWithWidgetStory
			{ ...dashboardArgs }
			widgetType={ storyWidgetType }
			renderModule={ TOTAL_SALES_OVER_TIME_RENDER_MODULE }
			renderComponent={ TotalSalesOverTimeRender as ComponentType< WidgetRenderProps< unknown > > }
			attributes={ { reportParams: storyReportParams( { withComparison } ), chartType } }
		/>
	);
}

const meta = {
	title: 'Packages/WooCommerce Stats/Widgets/TotalSalesOverTime',
	component: TotalSalesOverTimeRender,
	tags: [ 'autodocs', 'mocked-site' ],
	beforeEach: withMockedSite,
	argTypes: storyControlArgTypes,
	parameters: {
		docs: {
			description: {
				component:
					'The "Total sales over time" widget. Charts total sales across all orders and transactions per interval from the store orders report, with an optional previous-period comparison.',
			},
		},
	},
} satisfies Meta<
	ComponentProps< typeof TotalSalesOverTimeRender > & TotalSalesOverTimeStoryControls
>;

export default meta;

type Story = StoryObj< TotalSalesOverTimeStoryControls >;
type DashboardStory = StoryObj< TotalSalesOverTimeDashboardStoryProps >;

export const Default: Story = {
	render: renderTotalSalesOverTimeWidget,
	args: { withComparison: false, chartType: 'line' },
	decorators: [ withWidgetCanvas ],
	play: async ( { canvasElement } ) => {
		const canvas = withinWidgetCanvas( canvasElement );

		await expect( await canvas.findByText( '$79,954.98' ) ).toBeVisible();
	},
};

export const WithComparison: Story = {
	render: renderTotalSalesOverTimeWidget,
	args: { withComparison: true, chartType: 'line' },
	decorators: [ withWidgetCanvas ],
};

export const Loading: Story = {
	render: renderTotalSalesOverTimeWidget,
	args: { withComparison: false, chartType: 'line' },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ORDERS_REPORT_PATH, 'loading' ),
};

export const Empty: Story = {
	render: renderTotalSalesOverTimeWidget,
	args: { withComparison: false, chartType: 'line' },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ORDERS_REPORT_PATH, 'empty' ),
};

export const ErrorState: Story = {
	render: renderTotalSalesOverTimeWidget,
	args: { withComparison: false, chartType: 'line' },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ORDERS_REPORT_PATH, 'error' ),
};

export const ErrorRetryable: Story = {
	render: renderTotalSalesOverTimeWidget,
	args: { withComparison: false, chartType: 'line' },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ORDERS_REPORT_PATH, 'error-retryable' ),
};

export const NeedsConnection: Story = {
	render: renderTotalSalesOverTimeWidget,
	args: { withComparison: false, chartType: 'line' },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ORDERS_REPORT_PATH, 'needs-connection' ),
};

export const WidgetDashboardWithWidget: DashboardStory = {
	tags: [ 'widget-dashboard' ],
	render: args => <TotalSalesOverTimeDashboardStory { ...args } />,
	args: {
		...DEFAULT_WIDGET_DASHBOARD_STORY_ARGS,
		withComparison: true,
		chartType: 'line',
	},
	argTypes: {
		...widgetDashboardWithWidgetArgTypes,
		...storyControlArgTypes,
	},
};
