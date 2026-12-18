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
import SalesByUtmSourceRender from '../render';
import widgetManifest from '../widget.json';
import type { Meta, StoryObj } from '@storybook/react';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';
import type { ComponentProps, ComponentType } from 'react';

registerWooReportMocks();

const SALES_BY_UTM_SOURCE_RENDER_MODULE = 'storybook/sales-by-utm-source';
const ATTRIBUTION_REPORT_PATH = WOO_REPORT_PATHS.orderAttributionSource;

const storyWidgetType = createStoryWidgetType( widgetManifest );

interface SalesByUtmSourceStoryControls {
	withComparison: boolean;
}

interface SalesByUtmSourceDashboardStoryProps
	extends WidgetDashboardWithWidgetControls, SalesByUtmSourceStoryControls {}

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
function renderSalesByUtmSourceWidget( { withComparison }: SalesByUtmSourceStoryControls ) {
	return (
		<SalesByUtmSourceRender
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
function SalesByUtmSourceDashboardStory( {
	withComparison,
	...dashboardArgs
}: SalesByUtmSourceDashboardStoryProps ) {
	return (
		<WidgetDashboardWithWidgetStory
			{ ...dashboardArgs }
			widgetType={ storyWidgetType }
			renderModule={ SALES_BY_UTM_SOURCE_RENDER_MODULE }
			renderComponent={ SalesByUtmSourceRender as ComponentType< WidgetRenderProps< unknown > > }
			attributes={ { reportParams: storyReportParams( { withComparison } ) } }
		/>
	);
}

const meta = {
	title: 'Packages/WooCommerce Stats/Widgets/SalesByUtmSource',
	component: SalesByUtmSourceRender,
	tags: [ 'autodocs', 'mocked-site' ],
	beforeEach: withMockedSite,
	argTypes: storyControlArgTypes,
	parameters: {
		docs: {
			description: {
				component:
					'The "Sales by UTM source" widget. Ranks the top four UTM sources of the period by net sales, with an optional previous-period comparison.',
			},
		},
	},
} satisfies Meta< ComponentProps< typeof SalesByUtmSourceRender > & SalesByUtmSourceStoryControls >;

export default meta;

type Story = StoryObj< SalesByUtmSourceStoryControls >;
type DashboardStory = StoryObj< SalesByUtmSourceDashboardStoryProps >;

/** The report ranks six sources, one of them orders with no source, which the widget labels "Unassigned". */
export const Default: Story = {
	render: renderSalesByUtmSourceWidget,
	args: { withComparison: false },
	decorators: [ withWidgetCanvas, withStoryRouter ],
	play: async ( { canvasElement } ) => {
		const canvas = withinWidgetCanvas( canvasElement );

		await expect( await canvas.findByText( 'Unassigned' ) ).toBeVisible();
		await expect( canvas.queryByText( 'instagram' ) ).not.toBeInTheDocument();
	},
};

export const WithComparison: Story = {
	render: renderSalesByUtmSourceWidget,
	args: { withComparison: true },
	decorators: [ withWidgetCanvas, withStoryRouter ],
};

export const Loading: Story = {
	render: renderSalesByUtmSourceWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ATTRIBUTION_REPORT_PATH, 'loading' ),
};

export const Empty: Story = {
	render: renderSalesByUtmSourceWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ATTRIBUTION_REPORT_PATH, 'empty' ),
};

export const ErrorState: Story = {
	render: renderSalesByUtmSourceWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ATTRIBUTION_REPORT_PATH, 'error' ),
};

export const ErrorRetryable: Story = {
	render: renderSalesByUtmSourceWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ATTRIBUTION_REPORT_PATH, 'error-retryable' ),
};

export const WidgetDashboardWithWidget: DashboardStory = {
	tags: [ 'widget-dashboard' ],
	render: args => <SalesByUtmSourceDashboardStory { ...args } />,
	args: {
		...DEFAULT_WIDGET_DASHBOARD_STORY_ARGS,
		withComparison: true,
	},
	argTypes: {
		...widgetDashboardWithWidgetArgTypes,
		...storyControlArgTypes,
	},
};
