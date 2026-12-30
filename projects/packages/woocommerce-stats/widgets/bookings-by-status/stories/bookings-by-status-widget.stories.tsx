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
import BookingsByStatusRender from '../render';
import widgetManifest from '../widget.json';
import type { Meta, StoryObj } from '@storybook/react';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';
import type { ComponentProps, ComponentType } from 'react';

registerWooReportMocks();

const BOOKINGS_BY_STATUS_RENDER_MODULE = 'storybook/bookings-by-status';
const BOOKINGS_REPORT_PATH = WOO_REPORT_PATHS.bookingsByDate;

const storyWidgetType = createStoryWidgetType( widgetManifest );

interface BookingsByStatusStoryControls {
	withComparison: boolean;
}

interface BookingsByStatusDashboardStoryProps
	extends WidgetDashboardWithWidgetControls, BookingsByStatusStoryControls {}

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
function renderBookingsByStatusWidget( { withComparison }: BookingsByStatusStoryControls ) {
	return (
		<BookingsByStatusRender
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
function BookingsByStatusDashboardStory( {
	withComparison,
	...dashboardArgs
}: BookingsByStatusDashboardStoryProps ) {
	return (
		<WidgetDashboardWithWidgetStory
			{ ...dashboardArgs }
			widgetType={ storyWidgetType }
			renderModule={ BOOKINGS_BY_STATUS_RENDER_MODULE }
			renderComponent={ BookingsByStatusRender as ComponentType< WidgetRenderProps< unknown > > }
			attributes={ { reportParams: storyReportParams( { withComparison } ) } }
		/>
	);
}

const meta = {
	title: 'Packages/WooCommerce Stats/Widgets/BookingsByStatus',
	component: BookingsByStatusRender,
	tags: [ 'autodocs', 'mocked-site' ],
	beforeEach: withMockedSite,
	argTypes: storyControlArgTypes,
	parameters: {
		docs: {
			description: {
				component:
					'The "Bookings by status" widget. Breaks the bookings of the period down into Booked, Checked In, No Show and Cancelled from the summary of the store bookings report, with an optional previous-period comparison.',
			},
		},
	},
} satisfies Meta< ComponentProps< typeof BookingsByStatusRender > & BookingsByStatusStoryControls >;

export default meta;

type Story = StoryObj< BookingsByStatusStoryControls >;
type DashboardStory = StoryObj< BookingsByStatusDashboardStoryProps >;

export const Default: Story = {
	render: renderBookingsByStatusWidget,
	args: { withComparison: false },
	decorators: [ withWidgetCanvas ],
	play: async ( { canvasElement } ) => {
		const canvas = withinWidgetCanvas( canvasElement );

		await expect( await canvas.findByText( '1,256' ) ).toBeVisible();
		await expect( canvas.getByText( '2,290' ) ).toBeVisible();
	},
};

export const WithComparison: Story = {
	render: renderBookingsByStatusWidget,
	args: { withComparison: true },
	decorators: [ withWidgetCanvas ],
};

export const Loading: Story = {
	render: renderBookingsByStatusWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( BOOKINGS_REPORT_PATH, 'loading' ),
};

export const Empty: Story = {
	render: renderBookingsByStatusWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( BOOKINGS_REPORT_PATH, 'empty' ),
};

export const ErrorState: Story = {
	render: renderBookingsByStatusWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( BOOKINGS_REPORT_PATH, 'error' ),
};

export const ErrorRetryable: Story = {
	render: renderBookingsByStatusWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( BOOKINGS_REPORT_PATH, 'error-retryable' ),
};

export const WidgetDashboardWithWidget: DashboardStory = {
	tags: [ 'widget-dashboard' ],
	render: args => <BookingsByStatusDashboardStory { ...args } />,
	args: {
		...DEFAULT_WIDGET_DASHBOARD_STORY_ARGS,
		withComparison: true,
	},
	argTypes: {
		...widgetDashboardWithWidgetArgTypes,
		...storyControlArgTypes,
	},
};
