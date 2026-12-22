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
import TotalReturnsRender from '../render';
import widgetManifest from '../widget.json';
import type { Meta, StoryObj } from '@storybook/react';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';
import type { ComponentProps, ComponentType } from 'react';

registerWooReportMocks();

const TOTAL_RETURNS_RENDER_MODULE = 'storybook/total-returns';
const ORDERS_REPORT_PATH = WOO_REPORT_PATHS.ordersByDate;

const storyWidgetType = createStoryWidgetType( widgetManifest );

interface TotalReturnsStoryControls {
	withComparison: boolean;
}

interface TotalReturnsDashboardStoryProps
	extends WidgetDashboardWithWidgetControls, TotalReturnsStoryControls {}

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
function renderTotalReturnsWidget( { withComparison }: TotalReturnsStoryControls ) {
	return (
		<TotalReturnsRender attributes={ { reportParams: storyReportParams( { withComparison } ) } } />
	);
}

/**
 * Mounts the real widget dashboard around the widget, with the story controls as its attributes.
 *
 * @param props                - The dashboard controls plus the story controls.
 * @param props.withComparison - Whether the report params carry a comparison window.
 * @return The dashboard.
 */
function TotalReturnsDashboardStory( {
	withComparison,
	...dashboardArgs
}: TotalReturnsDashboardStoryProps ) {
	return (
		<WidgetDashboardWithWidgetStory
			{ ...dashboardArgs }
			widgetType={ storyWidgetType }
			renderModule={ TOTAL_RETURNS_RENDER_MODULE }
			renderComponent={ TotalReturnsRender as ComponentType< WidgetRenderProps< unknown > > }
			attributes={ { reportParams: storyReportParams( { withComparison } ) } }
		/>
	);
}

const meta = {
	title: 'Packages/WooCommerce Stats/Widgets/TotalReturns',
	component: TotalReturnsRender,
	tags: [ 'autodocs', 'mocked-site' ],
	beforeEach: withMockedSite,
	argTypes: storyControlArgTypes,
	parameters: {
		docs: {
			description: {
				component:
					'The "Total returns" widget. Sets refunds beside the sales net of them, as one column each, with an optional previous-period column beside it. It reads the store orders report, and a period with no refunds shows the empty state.',
			},
		},
	},
} satisfies Meta< ComponentProps< typeof TotalReturnsRender > & TotalReturnsStoryControls >;

export default meta;

type Story = StoryObj< TotalReturnsStoryControls >;
type DashboardStory = StoryObj< TotalReturnsDashboardStoryProps >;

export const Default: Story = {
	render: renderTotalReturnsWidget,
	args: { withComparison: false },
	decorators: [ withWidgetCanvas ],
	play: async ( { canvasElement } ) => {
		const canvas = withinWidgetCanvas( canvasElement );

		await expect( await canvas.findByText( 'Total sales' ) ).toBeVisible();
		await expect( await canvas.findByText( 'Refunds' ) ).toBeVisible();
		// The axis reaches this tick only at the whole store's sales: a scaled or empty report stops short.
		await expect( await canvas.findByText( '80K' ) ).toBeVisible();
	},
};

export const WithComparison: Story = {
	render: renderTotalReturnsWidget,
	args: { withComparison: true },
	decorators: [ withWidgetCanvas ],
};

export const Loading: Story = {
	render: renderTotalReturnsWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ORDERS_REPORT_PATH, 'loading' ),
};

export const Empty: Story = {
	render: renderTotalReturnsWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ORDERS_REPORT_PATH, 'empty' ),
};

export const ErrorState: Story = {
	render: renderTotalReturnsWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ORDERS_REPORT_PATH, 'error' ),
};

export const ErrorRetryable: Story = {
	render: renderTotalReturnsWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ORDERS_REPORT_PATH, 'error-retryable' ),
};

export const NeedsConnection: Story = {
	render: renderTotalReturnsWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( ORDERS_REPORT_PATH, 'needs-connection' ),
};

export const WidgetDashboardWithWidget: DashboardStory = {
	tags: [ 'widget-dashboard' ],
	render: args => <TotalReturnsDashboardStory { ...args } />,
	args: {
		...DEFAULT_WIDGET_DASHBOARD_STORY_ARGS,
		withComparison: true,
	},
	argTypes: {
		...widgetDashboardWithWidgetArgTypes,
		...storyControlArgTypes,
	},
};
