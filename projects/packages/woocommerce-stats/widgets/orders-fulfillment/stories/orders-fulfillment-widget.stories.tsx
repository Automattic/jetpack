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
import OrdersFulfillmentRender from '../render';
import widgetManifest from '../widget.json';
import type { Meta, StoryObj } from '@storybook/react';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';
import type { ComponentProps, ComponentType } from 'react';

registerWooReportMocks();

const ORDERS_FULFILLMENT_RENDER_MODULE = 'storybook/orders-fulfillment';
const ORDERS_REPORT_PATH = WOO_REPORT_PATHS.ordersByDate;

const storyWidgetType = createStoryWidgetType( widgetManifest );

interface OrdersFulfillmentStoryControls {
	withComparison: boolean;
}

interface OrdersFulfillmentDashboardStoryProps
	extends WidgetDashboardWithWidgetControls, OrdersFulfillmentStoryControls {}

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
function renderOrdersFulfillmentWidget( { withComparison }: OrdersFulfillmentStoryControls ) {
	return (
		<OrdersFulfillmentRender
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
function OrdersFulfillmentDashboardStory( {
	withComparison,
	...dashboardArgs
}: OrdersFulfillmentDashboardStoryProps ) {
	return (
		<WidgetDashboardWithWidgetStory
			{ ...dashboardArgs }
			widgetType={ storyWidgetType }
			renderModule={ ORDERS_FULFILLMENT_RENDER_MODULE }
			renderComponent={ OrdersFulfillmentRender as ComponentType< WidgetRenderProps< unknown > > }
			attributes={ { reportParams: storyReportParams( { withComparison } ) } }
		/>
	);
}

const meta = {
	title: 'Packages/WooCommerce Stats/Widgets/OrdersFulfillment',
	component: OrdersFulfillmentRender,
	tags: [ 'autodocs', 'mocked-site' ],
	beforeEach: withMockedSite,
	argTypes: storyControlArgTypes,
	parameters: {
		docs: {
			description: {
				component:
					'The "Orders fulfillment" widget. Splits the order count between fulfilled and unfulfilled orders as a donut, with an optional previous-period delta per segment. It reads the store orders report twice, once per fulfillment status filter.',
			},
		},
	},
} satisfies Meta<
	ComponentProps< typeof OrdersFulfillmentRender > & OrdersFulfillmentStoryControls
>;

export default meta;

type Story = StoryObj< OrdersFulfillmentStoryControls >;
type DashboardStory = StoryObj< OrdersFulfillmentDashboardStoryProps >;

export const Default: Story = {
	render: renderOrdersFulfillmentWidget,
	args: { withComparison: false },
	decorators: [ withWidgetCanvas ],
	play: async ( { canvasElement } ) => {
		const canvas = withinWidgetCanvas( canvasElement );

		await expect( await canvas.findByText( 'Fulfilled' ) ).toBeVisible();
		await expect( await canvas.findByText( 'Unfulfilled' ) ).toBeVisible();
		// Each count comes from its own filter: the unfiltered report reads 2.2K for both segments.
		await expect( await canvas.findByText( '1.6K' ) ).toBeVisible();
		await expect( await canvas.findByText( '616' ) ).toBeVisible();
	},
};

export const WithComparison: Story = {
	render: renderOrdersFulfillmentWidget,
	args: { withComparison: true },
	decorators: [ withWidgetCanvas ],
};

export const Loading: Story = {
	render: renderOrdersFulfillmentWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ORDERS_REPORT_PATH, 'loading' ),
};

export const Empty: Story = {
	render: renderOrdersFulfillmentWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ORDERS_REPORT_PATH, 'empty' ),
};

export const ErrorState: Story = {
	render: renderOrdersFulfillmentWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ORDERS_REPORT_PATH, 'error' ),
};

export const ErrorRetryable: Story = {
	render: renderOrdersFulfillmentWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ORDERS_REPORT_PATH, 'error-retryable' ),
};

export const WidgetDashboardWithWidget: DashboardStory = {
	tags: [ 'widget-dashboard' ],
	render: args => <OrdersFulfillmentDashboardStory { ...args } />,
	args: {
		...DEFAULT_WIDGET_DASHBOARD_STORY_ARGS,
		withComparison: true,
	},
	argTypes: {
		...widgetDashboardWithWidgetArgTypes,
		...storyControlArgTypes,
	},
};
