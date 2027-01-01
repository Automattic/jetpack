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
import RevenueByCustomerTypeRender from '../render';
import widgetManifest from '../widget.json';
import type { Meta, StoryObj } from '@storybook/react';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';
import type { ComponentProps, ComponentType } from 'react';

registerWooReportMocks();

const REVENUE_BY_CUSTOMER_TYPE_RENDER_MODULE = 'storybook/revenue-by-customer-type';
const CUSTOMERS_REPORT_PATH = WOO_REPORT_PATHS.customersNewReturning;

const storyWidgetType = createStoryWidgetType( widgetManifest );

interface RevenueByCustomerTypeStoryControls {
	withComparison: boolean;
}

interface RevenueByCustomerTypeDashboardStoryProps
	extends WidgetDashboardWithWidgetControls, RevenueByCustomerTypeStoryControls {}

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
function renderRevenueByCustomerTypeWidget( {
	withComparison,
}: RevenueByCustomerTypeStoryControls ) {
	return (
		<RevenueByCustomerTypeRender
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
function RevenueByCustomerTypeDashboardStory( {
	withComparison,
	...dashboardArgs
}: RevenueByCustomerTypeDashboardStoryProps ) {
	return (
		<WidgetDashboardWithWidgetStory
			{ ...dashboardArgs }
			widgetType={ storyWidgetType }
			renderModule={ REVENUE_BY_CUSTOMER_TYPE_RENDER_MODULE }
			renderComponent={
				RevenueByCustomerTypeRender as ComponentType< WidgetRenderProps< unknown > >
			}
			attributes={ { reportParams: storyReportParams( { withComparison } ) } }
		/>
	);
}

const meta = {
	title: 'Packages/WooCommerce Stats/Widgets/RevenueByCustomerType',
	component: RevenueByCustomerTypeRender,
	tags: [ 'autodocs', 'mocked-site' ],
	beforeEach: withMockedSite,
	argTypes: storyControlArgTypes,
	parameters: {
		docs: {
			description: {
				component:
					'The "Revenue by customer type" widget. Splits the net sales of the period between returning and new customers, as one column each, with an optional previous-period column beside it.',
			},
		},
	},
} satisfies Meta<
	ComponentProps< typeof RevenueByCustomerTypeRender > & RevenueByCustomerTypeStoryControls
>;

export default meta;

type Story = StoryObj< RevenueByCustomerTypeStoryControls >;
type DashboardStory = StoryObj< RevenueByCustomerTypeDashboardStoryProps >;

/** The column labels are drawn only once the report has revenue: the skeleton and the empty state carry none. */
export const Default: Story = {
	render: renderRevenueByCustomerTypeWidget,
	args: { withComparison: false },
	decorators: [ withWidgetCanvas ],
	play: async ( { canvasElement } ) => {
		const canvas = withinWidgetCanvas( canvasElement );

		await expect( await canvas.findByText( 'Returning' ) ).toBeVisible();
		await expect( await canvas.findByText( 'New' ) ).toBeVisible();
	},
};

export const WithComparison: Story = {
	render: renderRevenueByCustomerTypeWidget,
	args: { withComparison: true },
	decorators: [ withWidgetCanvas ],
};

export const Loading: Story = {
	render: renderRevenueByCustomerTypeWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( CUSTOMERS_REPORT_PATH, 'loading' ),
};

export const Empty: Story = {
	render: renderRevenueByCustomerTypeWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( CUSTOMERS_REPORT_PATH, 'empty' ),
};

export const ErrorState: Story = {
	render: renderRevenueByCustomerTypeWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( CUSTOMERS_REPORT_PATH, 'error' ),
};

export const ErrorRetryable: Story = {
	render: renderRevenueByCustomerTypeWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( CUSTOMERS_REPORT_PATH, 'error-retryable' ),
};

export const ServedLocally: Story = {
	render: renderRevenueByCustomerTypeWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	globals: { siteDataSource: 'local' },
	play: Default.play,
};

export const ServedByWordPressCom: Story = {
	render: renderRevenueByCustomerTypeWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	globals: { siteDataSource: 'wpcom' },
	play: Default.play,
};

export const NeedsConnection: Story = {
	render: renderRevenueByCustomerTypeWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( CUSTOMERS_REPORT_PATH, 'needs-connection' ),
};

export const WidgetDashboardWithWidget: DashboardStory = {
	tags: [ 'widget-dashboard' ],
	render: args => <RevenueByCustomerTypeDashboardStory { ...args } />,
	args: {
		...DEFAULT_WIDGET_DASHBOARD_STORY_ARGS,
		withComparison: true,
	},
	argTypes: {
		...widgetDashboardWithWidgetArgTypes,
		...storyControlArgTypes,
	},
};
