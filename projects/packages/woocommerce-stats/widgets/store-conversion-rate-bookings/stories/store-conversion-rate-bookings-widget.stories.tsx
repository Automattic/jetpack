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
import StoreConversionRateBookingsRender from '../render';
import widgetManifest from '../widget.json';
import type { Meta, StoryObj } from '@storybook/react';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';
import type { ComponentProps, ComponentType } from 'react';

registerWooReportMocks();

const STORE_CONVERSION_RATE_BOOKINGS_RENDER_MODULE = 'storybook/store-conversion-rate-bookings';
const CONVERSION_REPORT_PATH = WOO_REPORT_PATHS.sessionsByConversionRate;

const storyWidgetType = createStoryWidgetType( widgetManifest );

interface StoreConversionRateBookingsStoryControls {
	withComparison: boolean;
}

interface StoreConversionRateBookingsDashboardStoryProps
	extends WidgetDashboardWithWidgetControls, StoreConversionRateBookingsStoryControls {}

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
function renderStoreConversionRateBookingsWidget( {
	withComparison,
}: StoreConversionRateBookingsStoryControls ) {
	return (
		<StoreConversionRateBookingsRender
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
function StoreConversionRateBookingsDashboardStory( {
	withComparison,
	...dashboardArgs
}: StoreConversionRateBookingsDashboardStoryProps ) {
	return (
		<WidgetDashboardWithWidgetStory
			{ ...dashboardArgs }
			widgetType={ storyWidgetType }
			renderModule={ STORE_CONVERSION_RATE_BOOKINGS_RENDER_MODULE }
			renderComponent={
				StoreConversionRateBookingsRender as ComponentType< WidgetRenderProps< unknown > >
			}
			attributes={ { reportParams: storyReportParams( { withComparison } ) } }
		/>
	);
}

const meta = {
	title: 'Packages/WooCommerce Stats/Widgets/StoreConversionRateBookings',
	component: StoreConversionRateBookingsRender,
	tags: [ 'autodocs', 'mocked-site' ],
	beforeEach: withMockedSite,
	argTypes: storyControlArgTypes,
	parameters: {
		docs: {
			description: {
				component:
					'The "Store conversion rate - Bookings" widget. Draws the funnel of booking products from sessions through cart and checkout to purchase, each step as a share of sessions, with an optional previous-period delta on the rate. It reads the same report as the store funnel, with the bookings filter on the request.',
			},
		},
	},
} satisfies Meta<
	ComponentProps< typeof StoreConversionRateBookingsRender > &
		StoreConversionRateBookingsStoryControls
>;

export default meta;

type Story = StoryObj< StoreConversionRateBookingsStoryControls >;
type DashboardStory = StoryObj< StoreConversionRateBookingsDashboardStoryProps >;

export const Default: Story = {
	render: renderStoreConversionRateBookingsWidget,
	args: { withComparison: false },
	decorators: [ withWidgetCanvas ],
	play: async ( { canvasElement } ) => {
		const canvas = withinWidgetCanvas( canvasElement );

		await expect( await canvas.findByText( 'Sessions' ) ).toBeVisible();
		await expect( await canvas.findByText( 'Purchase' ) ).toBeVisible();
		// The bookings cart rate: the unfiltered report reads 12.87% here.
		await expect( await canvas.findByText( '9.87%' ) ).toBeVisible();
	},
};

export const WithComparison: Story = {
	render: renderStoreConversionRateBookingsWidget,
	args: { withComparison: true },
	decorators: [ withWidgetCanvas ],
};

export const Loading: Story = {
	render: renderStoreConversionRateBookingsWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( CONVERSION_REPORT_PATH, 'loading' ),
};

export const Empty: Story = {
	render: renderStoreConversionRateBookingsWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( CONVERSION_REPORT_PATH, 'empty' ),
};

export const ErrorState: Story = {
	render: renderStoreConversionRateBookingsWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( CONVERSION_REPORT_PATH, 'error' ),
};

export const ErrorRetryable: Story = {
	render: renderStoreConversionRateBookingsWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( CONVERSION_REPORT_PATH, 'error-retryable' ),
};

export const WidgetDashboardWithWidget: DashboardStory = {
	tags: [ 'widget-dashboard' ],
	render: args => <StoreConversionRateBookingsDashboardStory { ...args } />,
	args: {
		...DEFAULT_WIDGET_DASHBOARD_STORY_ARGS,
		withComparison: true,
	},
	argTypes: {
		...widgetDashboardWithWidgetArgTypes,
		...storyControlArgTypes,
	},
};
