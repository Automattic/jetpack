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
import BookingsRevenueByCustomerTypeRender from '../render';
import widgetManifest from '../widget.json';
import type { Meta, StoryObj } from '@storybook/react';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';
import type { ComponentProps, ComponentType } from 'react';

registerWooReportMocks();

const BOOKINGS_REVENUE_BY_CUSTOMER_TYPE_RENDER_MODULE =
	'storybook/bookings-revenue-by-customer-type';
const CUSTOMERS_REPORT_PATH = WOO_REPORT_PATHS.customersNewReturning;

const storyWidgetType = createStoryWidgetType( widgetManifest );

interface BookingsRevenueByCustomerTypeStoryControls {
	withComparison: boolean;
}

interface BookingsRevenueByCustomerTypeDashboardStoryProps
	extends WidgetDashboardWithWidgetControls, BookingsRevenueByCustomerTypeStoryControls {}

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
function renderBookingsRevenueByCustomerTypeWidget( {
	withComparison,
}: BookingsRevenueByCustomerTypeStoryControls ) {
	return (
		<BookingsRevenueByCustomerTypeRender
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
function BookingsRevenueByCustomerTypeDashboardStory( {
	withComparison,
	...dashboardArgs
}: BookingsRevenueByCustomerTypeDashboardStoryProps ) {
	return (
		<WidgetDashboardWithWidgetStory
			{ ...dashboardArgs }
			widgetType={ storyWidgetType }
			renderModule={ BOOKINGS_REVENUE_BY_CUSTOMER_TYPE_RENDER_MODULE }
			renderComponent={
				BookingsRevenueByCustomerTypeRender as ComponentType< WidgetRenderProps< unknown > >
			}
			attributes={ { reportParams: storyReportParams( { withComparison } ) } }
		/>
	);
}

const meta = {
	title: 'Packages/WooCommerce Stats/Widgets/BookingsRevenueByCustomerType',
	component: BookingsRevenueByCustomerTypeRender,
	tags: [ 'autodocs', 'mocked-site' ],
	beforeEach: withMockedSite,
	argTypes: storyControlArgTypes,
	parameters: {
		docs: {
			description: {
				component:
					'The "Bookings revenue by customer type" widget. Splits the net sales of bookings between returning and new customers, as one column each, with an optional previous-period column beside it. It reads the same report as "Revenue by customer type", filtered to the booking product types.',
			},
		},
	},
} satisfies Meta<
	ComponentProps< typeof BookingsRevenueByCustomerTypeRender > &
		BookingsRevenueByCustomerTypeStoryControls
>;

export default meta;

type Story = StoryObj< BookingsRevenueByCustomerTypeStoryControls >;
type DashboardStory = StoryObj< BookingsRevenueByCustomerTypeDashboardStoryProps >;

/** The column labels are drawn only once the report has revenue: the skeleton and the empty state carry none. */
export const Default: Story = {
	render: renderBookingsRevenueByCustomerTypeWidget,
	args: { withComparison: false },
	decorators: [ withWidgetCanvas ],
	play: async ( { canvasElement } ) => {
		const canvas = withinWidgetCanvas( canvasElement );

		await expect( await canvas.findByText( 'Returning' ) ).toBeVisible();
		await expect( await canvas.findByText( 'New' ) ).toBeVisible();
		// Only the bookings scale has this tick: the unfiltered report's axis steps by 10K.
		await expect( await canvas.findByText( '5K' ) ).toBeVisible();
	},
};

export const WithComparison: Story = {
	render: renderBookingsRevenueByCustomerTypeWidget,
	args: { withComparison: true },
	decorators: [ withWidgetCanvas ],
};

export const Loading: Story = {
	render: renderBookingsRevenueByCustomerTypeWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( CUSTOMERS_REPORT_PATH, 'loading' ),
};

export const Empty: Story = {
	render: renderBookingsRevenueByCustomerTypeWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( CUSTOMERS_REPORT_PATH, 'empty' ),
};

export const ErrorState: Story = {
	render: renderBookingsRevenueByCustomerTypeWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( CUSTOMERS_REPORT_PATH, 'error' ),
};

export const ErrorRetryable: Story = {
	render: renderBookingsRevenueByCustomerTypeWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( CUSTOMERS_REPORT_PATH, 'error-retryable' ),
};

/** A free site reads local data first, and the bookings filter sends this split on to WordPress.com. */
export const FreeSite: Story = {
	render: renderBookingsRevenueByCustomerTypeWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	globals: { sitePlan: 'free' },
	play: Default.play,
};

/** The store's own data can't apply the bookings filter, so a site set to local has no split to show. */
export const StoreSetToLocal: Story = {
	render: renderBookingsRevenueByCustomerTypeWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	globals: { siteDataSource: 'local' },
	play: async ( { canvasElement } ) => {
		const canvas = withinWidgetCanvas( canvasElement );

		await expect(
			await canvas.findByText( 'This data isn’t available for your store.' )
		).toBeVisible();
	},
};

export const NeedsConnection: Story = {
	render: renderBookingsRevenueByCustomerTypeWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( CUSTOMERS_REPORT_PATH, 'needs-connection' ),
};

export const WidgetDashboardWithWidget: DashboardStory = {
	tags: [ 'widget-dashboard' ],
	render: args => <BookingsRevenueByCustomerTypeDashboardStory { ...args } />,
	args: {
		...DEFAULT_WIDGET_DASHBOARD_STORY_ARGS,
		withComparison: true,
	},
	argTypes: {
		...widgetDashboardWithWidgetArgTypes,
		...storyControlArgTypes,
	},
};
