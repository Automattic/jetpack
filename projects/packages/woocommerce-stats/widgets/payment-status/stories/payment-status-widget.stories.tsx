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
import PaymentStatusRender from '../render';
import widgetManifest from '../widget.json';
import type { Meta, StoryObj } from '@storybook/react';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';
import type { ComponentProps, ComponentType } from 'react';

registerWooReportMocks();

const PAYMENT_STATUS_RENDER_MODULE = 'storybook/payment-status';
const ORDERS_REPORT_PATH = WOO_REPORT_PATHS.ordersByDate;

const storyWidgetType = createStoryWidgetType( widgetManifest );

interface PaymentStatusStoryControls {
	withComparison: boolean;
}

interface PaymentStatusDashboardStoryProps
	extends WidgetDashboardWithWidgetControls, PaymentStatusStoryControls {}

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
function renderPaymentStatusWidget( { withComparison }: PaymentStatusStoryControls ) {
	return (
		<PaymentStatusRender attributes={ { reportParams: storyReportParams( { withComparison } ) } } />
	);
}

/**
 * Mounts the real widget dashboard around the widget, with the story controls as its attributes.
 *
 * @param props                - The dashboard controls plus the story controls.
 * @param props.withComparison - Whether the report params carry a comparison window.
 * @return The dashboard.
 */
function PaymentStatusDashboardStory( {
	withComparison,
	...dashboardArgs
}: PaymentStatusDashboardStoryProps ) {
	return (
		<WidgetDashboardWithWidgetStory
			{ ...dashboardArgs }
			widgetType={ storyWidgetType }
			renderModule={ PAYMENT_STATUS_RENDER_MODULE }
			renderComponent={ PaymentStatusRender as ComponentType< WidgetRenderProps< unknown > > }
			attributes={ { reportParams: storyReportParams( { withComparison } ) } }
		/>
	);
}

const meta = {
	title: 'Packages/WooCommerce Stats/Widgets/PaymentStatus',
	component: PaymentStatusRender,
	tags: [ 'autodocs', 'mocked-site' ],
	beforeEach: withMockedSite,
	argTypes: storyControlArgTypes,
	parameters: {
		docs: {
			description: {
				component:
					'The "Payment status" widget. Splits net sales between paid and unpaid orders as a donut, with an optional previous-period delta per segment. It reads the store orders report with a status filter that names pending orders, which the report leaves out by default.',
			},
		},
	},
} satisfies Meta< ComponentProps< typeof PaymentStatusRender > & PaymentStatusStoryControls >;

export default meta;

type Story = StoryObj< PaymentStatusStoryControls >;
type DashboardStory = StoryObj< PaymentStatusDashboardStoryProps >;

export const Default: Story = {
	render: renderPaymentStatusWidget,
	args: { withComparison: false },
	decorators: [ withWidgetCanvas ],
	play: async ( { canvasElement } ) => {
		const canvas = withinWidgetCanvas( canvasElement );

		await expect( await canvas.findByText( 'Paid' ) ).toBeVisible();
		await expect( await canvas.findByText( 'Unpaid' ) ).toBeVisible();
		// Only the status filter counts pending orders: the unfiltered report reads $10.7K unpaid.
		await expect( await canvas.findByText( '$19.9K' ) ).toBeVisible();
	},
};

export const WithComparison: Story = {
	render: renderPaymentStatusWidget,
	args: { withComparison: true },
	decorators: [ withWidgetCanvas ],
};

export const Loading: Story = {
	render: renderPaymentStatusWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ORDERS_REPORT_PATH, 'loading' ),
};

export const Empty: Story = {
	render: renderPaymentStatusWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ORDERS_REPORT_PATH, 'empty' ),
};

export const ErrorState: Story = {
	render: renderPaymentStatusWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ORDERS_REPORT_PATH, 'error' ),
};

export const ErrorRetryable: Story = {
	render: renderPaymentStatusWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ORDERS_REPORT_PATH, 'error-retryable' ),
};

export const NeedsConnection: Story = {
	render: renderPaymentStatusWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ORDERS_REPORT_PATH, 'needs-connection' ),
};

export const WidgetDashboardWithWidget: DashboardStory = {
	tags: [ 'widget-dashboard' ],
	render: args => <PaymentStatusDashboardStory { ...args } />,
	args: {
		...DEFAULT_WIDGET_DASHBOARD_STORY_ARGS,
		withComparison: true,
	},
	argTypes: {
		...widgetDashboardWithWidgetArgTypes,
		...storyControlArgTypes,
	},
};
