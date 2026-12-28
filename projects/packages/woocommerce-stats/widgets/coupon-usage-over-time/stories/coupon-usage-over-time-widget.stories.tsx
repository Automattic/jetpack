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
import CouponUsageOverTimeRender from '../render';
import widgetManifest from '../widget.json';
import type { Meta, StoryObj } from '@storybook/react';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';
import type { ComponentProps, ComponentType } from 'react';

registerWooReportMocks();

const COUPON_USAGE_OVER_TIME_RENDER_MODULE = 'storybook/coupon-usage-over-time';
const COUPON_USAGE_REPORT_PATH = WOO_REPORT_PATHS.couponsByDate;

const storyWidgetType = createStoryWidgetType( widgetManifest );

interface CouponUsageOverTimeStoryControls {
	withComparison: boolean;
}

interface CouponUsageOverTimeDashboardStoryProps
	extends WidgetDashboardWithWidgetControls, CouponUsageOverTimeStoryControls {}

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
function renderCouponUsageOverTimeWidget( { withComparison }: CouponUsageOverTimeStoryControls ) {
	return (
		<CouponUsageOverTimeRender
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
function CouponUsageOverTimeDashboardStory( {
	withComparison,
	...dashboardArgs
}: CouponUsageOverTimeDashboardStoryProps ) {
	return (
		<WidgetDashboardWithWidgetStory
			{ ...dashboardArgs }
			widgetType={ storyWidgetType }
			renderModule={ COUPON_USAGE_OVER_TIME_RENDER_MODULE }
			renderComponent={ CouponUsageOverTimeRender as ComponentType< WidgetRenderProps< unknown > > }
			attributes={ { reportParams: storyReportParams( { withComparison } ) } }
		/>
	);
}

const meta = {
	title: 'Packages/WooCommerce Stats/Widgets/CouponUsageOverTime',
	component: CouponUsageOverTimeRender,
	tags: [ 'autodocs', 'mocked-site' ],
	beforeEach: withMockedSite,
	argTypes: storyControlArgTypes,
	parameters: {
		docs: {
			description: {
				component:
					'The "Coupon usage over time" widget. Splits the sales of the period between orders that used a coupon and orders that did not, as a ring with the total in its center, with an optional previous-period delta per segment.',
			},
		},
	},
} satisfies Meta<
	ComponentProps< typeof CouponUsageOverTimeRender > & CouponUsageOverTimeStoryControls
>;

export default meta;

type Story = StoryObj< CouponUsageOverTimeStoryControls >;
type DashboardStory = StoryObj< CouponUsageOverTimeDashboardStoryProps >;

/** The legend is drawn only once the report has sales: the skeleton and the empty state carry none. */
export const Default: Story = {
	render: renderCouponUsageOverTimeWidget,
	args: { withComparison: false },
	decorators: [ withWidgetCanvas ],
	play: async ( { canvasElement } ) => {
		const canvas = withinWidgetCanvas( canvasElement );

		await expect( await canvas.findByText( 'With coupons' ) ).toBeVisible();
		await expect( await canvas.findByText( 'No coupons' ) ).toBeVisible();
		await expect( await canvas.findByText( '$28.5K' ) ).toBeVisible();
		await expect( await canvas.findByText( '$45.3K' ) ).toBeVisible();
	},
};

export const WithComparison: Story = {
	render: renderCouponUsageOverTimeWidget,
	args: { withComparison: true },
	decorators: [ withWidgetCanvas ],
};

export const Loading: Story = {
	render: renderCouponUsageOverTimeWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( COUPON_USAGE_REPORT_PATH, 'loading' ),
};

export const Empty: Story = {
	render: renderCouponUsageOverTimeWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( COUPON_USAGE_REPORT_PATH, 'empty' ),
};

export const ErrorState: Story = {
	render: renderCouponUsageOverTimeWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( COUPON_USAGE_REPORT_PATH, 'error' ),
};

export const ErrorRetryable: Story = {
	render: renderCouponUsageOverTimeWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( COUPON_USAGE_REPORT_PATH, 'error-retryable' ),
};

export const WidgetDashboardWithWidget: DashboardStory = {
	tags: [ 'widget-dashboard' ],
	render: args => <CouponUsageOverTimeDashboardStory { ...args } />,
	args: {
		...DEFAULT_WIDGET_DASHBOARD_STORY_ARGS,
		withComparison: true,
	},
	argTypes: {
		...widgetDashboardWithWidgetArgTypes,
		...storyControlArgTypes,
	},
};
