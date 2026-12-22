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
import SalesByCouponRender from '../render';
import widgetManifest from '../widget.json';
import type { Meta, StoryObj } from '@storybook/react';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';
import type { ComponentProps, ComponentType } from 'react';

registerWooReportMocks();

const SALES_BY_COUPON_RENDER_MODULE = 'storybook/sales-by-coupon';
const COUPONS_REPORT_PATH = WOO_REPORT_PATHS.coupons;

const storyWidgetType = createStoryWidgetType( widgetManifest );

interface SalesByCouponStoryControls {
	withComparison: boolean;
}

interface SalesByCouponDashboardStoryProps
	extends WidgetDashboardWithWidgetControls, SalesByCouponStoryControls {}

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
function renderSalesByCouponWidget( { withComparison }: SalesByCouponStoryControls ) {
	return (
		<SalesByCouponRender attributes={ { reportParams: storyReportParams( { withComparison } ) } } />
	);
}

/**
 * Mounts the real widget dashboard around the widget, with the story controls as its attributes.
 *
 * @param props                - The dashboard controls plus the story controls.
 * @param props.withComparison - Whether the report params carry a comparison window.
 * @return The dashboard.
 */
function SalesByCouponDashboardStory( {
	withComparison,
	...dashboardArgs
}: SalesByCouponDashboardStoryProps ) {
	return (
		<WidgetDashboardWithWidgetStory
			{ ...dashboardArgs }
			widgetType={ storyWidgetType }
			renderModule={ SALES_BY_COUPON_RENDER_MODULE }
			renderComponent={ SalesByCouponRender as ComponentType< WidgetRenderProps< unknown > > }
			attributes={ { reportParams: storyReportParams( { withComparison } ) } }
		/>
	);
}

const meta = {
	title: 'Packages/WooCommerce Stats/Widgets/SalesByCoupon',
	component: SalesByCouponRender,
	tags: [ 'autodocs', 'mocked-site' ],
	beforeEach: withMockedSite,
	argTypes: storyControlArgTypes,
	parameters: {
		docs: {
			description: {
				component:
					'The "Sales by coupon" widget. Charts the sales of the top three coupons of the period as one column each, sums the remaining coupons into an "Other" column, and draws an optional previous-period column beside each.',
			},
		},
	},
} satisfies Meta< ComponentProps< typeof SalesByCouponRender > & SalesByCouponStoryControls >;

export default meta;

type Story = StoryObj< SalesByCouponStoryControls >;
type DashboardStory = StoryObj< SalesByCouponDashboardStoryProps >;

/** The mock ranks six coupons, so the fourth and later ones are charted only as "Other". */
export const Default: Story = {
	render: renderSalesByCouponWidget,
	args: { withComparison: false },
	decorators: [ withWidgetCanvas ],
	play: async ( { canvasElement } ) => {
		const canvas = withinWidgetCanvas( canvasElement );

		await expect( await canvas.findByText( 'welcome10' ) ).toBeVisible();
		await expect( await canvas.findByText( 'autumn20' ) ).toBeVisible();
		await expect( await canvas.findByText( 'freeship' ) ).toBeVisible();
		await expect( await canvas.findByText( 'Other' ) ).toBeVisible();
		expect( canvas.queryByText( 'vip15' ) ).toBeNull();
	},
};

export const WithComparison: Story = {
	render: renderSalesByCouponWidget,
	args: { withComparison: true },
	decorators: [ withWidgetCanvas ],
};

export const Loading: Story = {
	render: renderSalesByCouponWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( COUPONS_REPORT_PATH, 'loading' ),
};

export const Empty: Story = {
	render: renderSalesByCouponWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( COUPONS_REPORT_PATH, 'empty' ),
};

export const ErrorState: Story = {
	render: renderSalesByCouponWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( COUPONS_REPORT_PATH, 'error' ),
};

export const ErrorRetryable: Story = {
	render: renderSalesByCouponWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( COUPONS_REPORT_PATH, 'error-retryable' ),
};

export const WidgetDashboardWithWidget: DashboardStory = {
	tags: [ 'widget-dashboard' ],
	render: args => <SalesByCouponDashboardStory { ...args } />,
	args: {
		...DEFAULT_WIDGET_DASHBOARD_STORY_ARGS,
		withComparison: true,
	},
	argTypes: {
		...widgetDashboardWithWidgetArgTypes,
		...storyControlArgTypes,
	},
};
