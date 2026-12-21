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
	withStoryRouter,
	withWidgetCanvas,
	WOO_REPORT_PATHS,
	type WidgetDashboardWithWidgetControls,
} from '../../stories/shared';
import SalesByUtmCampaignRender from '../render';
import widgetManifest from '../widget.json';
import type { Meta, StoryObj } from '@storybook/react';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';
import type { ComponentProps, ComponentType } from 'react';

registerWooReportMocks();

const SALES_BY_UTM_CAMPAIGN_RENDER_MODULE = 'storybook/sales-by-utm-campaign';
const ATTRIBUTION_REPORT_PATH = WOO_REPORT_PATHS.orderAttributionCampaign;

const storyWidgetType = createStoryWidgetType( widgetManifest );

interface SalesByUtmCampaignStoryControls {
	withComparison: boolean;
}

interface SalesByUtmCampaignDashboardStoryProps
	extends WidgetDashboardWithWidgetControls, SalesByUtmCampaignStoryControls {}

const storyControlArgTypes = {
	withComparison: {
		control: 'boolean',
		description: 'Include previous-period comparison report params.',
	},
} as const;

/**
 * Renders the widget close-up with the story controls as its attributes.
 *
 * @param controls                - The story controls.
 * @param controls.withComparison - Whether the report params carry a comparison window.
 * @return The widget.
 */
function renderSalesByUtmCampaignWidget( { withComparison }: SalesByUtmCampaignStoryControls ) {
	return (
		<SalesByUtmCampaignRender
			attributes={ { reportParams: storyReportParams( { withComparison } ) } }
		/>
	);
}

/**
 * Mounts the real widget dashboard around the widget, with the story controls as its attributes.
 *
 * @param props                - The dashboard controls plus the story controls.
 * @param props.withComparison - Whether the report params carry a comparison window.
 * @return The dashboard.
 */
function SalesByUtmCampaignDashboardStory( {
	withComparison,
	...dashboardArgs
}: SalesByUtmCampaignDashboardStoryProps ) {
	return (
		<WidgetDashboardWithWidgetStory
			{ ...dashboardArgs }
			widgetType={ storyWidgetType }
			renderModule={ SALES_BY_UTM_CAMPAIGN_RENDER_MODULE }
			renderComponent={ SalesByUtmCampaignRender as ComponentType< WidgetRenderProps< unknown > > }
			attributes={ { reportParams: storyReportParams( { withComparison } ) } }
		/>
	);
}

const meta = {
	title: 'Packages/WooCommerce Stats/Widgets/SalesByUtmCampaign',
	component: SalesByUtmCampaignRender,
	tags: [ 'autodocs', 'mocked-site' ],
	beforeEach: withMockedSite,
	argTypes: storyControlArgTypes,
	parameters: {
		docs: {
			description: {
				component:
					'The "Sales by UTM campaign" widget. Ranks the top four UTM campaigns of the period by net sales, with an optional previous-period comparison.',
			},
		},
	},
} satisfies Meta<
	ComponentProps< typeof SalesByUtmCampaignRender > & SalesByUtmCampaignStoryControls
>;

export default meta;

type Story = StoryObj< SalesByUtmCampaignStoryControls >;
type DashboardStory = StoryObj< SalesByUtmCampaignDashboardStoryProps >;

/** The report ranks six campaigns, one of them orders with no campaign, which the widget labels "Unassigned". */
export const Default: Story = {
	render: renderSalesByUtmCampaignWidget,
	args: { withComparison: false },
	decorators: [ withWidgetCanvas, withStoryRouter ],
	play: async ( { canvasElement } ) => {
		const canvas = withinWidgetCanvas( canvasElement );

		await expect( await canvas.findByText( 'Unassigned' ) ).toBeVisible();
		await expect( canvas.queryByText( 'spring-clearance' ) ).not.toBeInTheDocument();
	},
};

/** The top campaign has no orders in the comparison window, so its row has no percentage change. */
export const WithComparison: Story = {
	render: renderSalesByUtmCampaignWidget,
	args: { withComparison: true },
	decorators: [ withWidgetCanvas, withStoryRouter ],
	play: async ( { canvasElement } ) => {
		const canvas = withinWidgetCanvas( canvasElement );

		await expect( await canvas.findByText( 'Percentage change unavailable' ) ).toBeInTheDocument();
	},
};

export const Loading: Story = {
	render: renderSalesByUtmCampaignWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ATTRIBUTION_REPORT_PATH, 'loading' ),
};

export const Empty: Story = {
	render: renderSalesByUtmCampaignWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ATTRIBUTION_REPORT_PATH, 'empty' ),
};

export const ErrorState: Story = {
	render: renderSalesByUtmCampaignWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ATTRIBUTION_REPORT_PATH, 'error' ),
};

export const ErrorRetryable: Story = {
	render: renderSalesByUtmCampaignWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ATTRIBUTION_REPORT_PATH, 'error-retryable' ),
};

export const WidgetDashboardWithWidget: DashboardStory = {
	tags: [ 'widget-dashboard' ],
	render: args => <SalesByUtmCampaignDashboardStory { ...args } />,
	args: {
		...DEFAULT_WIDGET_DASHBOARD_STORY_ARGS,
		withComparison: true,
	},
	argTypes: {
		...widgetDashboardWithWidgetArgTypes,
		...storyControlArgTypes,
	},
};
