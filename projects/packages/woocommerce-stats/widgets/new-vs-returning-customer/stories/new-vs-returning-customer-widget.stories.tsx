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
import NewVsReturningCustomerRender from '../render';
import widgetManifest from '../widget.json';
import type { Meta, StoryObj } from '@storybook/react';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';
import type { ComponentProps, ComponentType } from 'react';

registerWooReportMocks();

const NEW_VS_RETURNING_CUSTOMER_RENDER_MODULE = 'storybook/new-vs-returning-customer';
const CUSTOMERS_REPORT_PATH = WOO_REPORT_PATHS.customersByDate;

const storyWidgetType = createStoryWidgetType( widgetManifest );

interface NewVsReturningCustomerStoryControls {
	withComparison: boolean;
}

interface NewVsReturningCustomerDashboardStoryProps
	extends WidgetDashboardWithWidgetControls, NewVsReturningCustomerStoryControls {}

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
function renderNewVsReturningCustomerWidget( {
	withComparison,
}: NewVsReturningCustomerStoryControls ) {
	return (
		<NewVsReturningCustomerRender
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
function NewVsReturningCustomerDashboardStory( {
	withComparison,
	...dashboardArgs
}: NewVsReturningCustomerDashboardStoryProps ) {
	return (
		<WidgetDashboardWithWidgetStory
			{ ...dashboardArgs }
			widgetType={ storyWidgetType }
			renderModule={ NEW_VS_RETURNING_CUSTOMER_RENDER_MODULE }
			renderComponent={
				NewVsReturningCustomerRender as ComponentType< WidgetRenderProps< unknown > >
			}
			attributes={ { reportParams: storyReportParams( { withComparison } ) } }
		/>
	);
}

const meta = {
	title: 'Packages/WooCommerce Stats/Widgets/NewVsReturningCustomer',
	component: NewVsReturningCustomerRender,
	tags: [ 'autodocs', 'mocked-site' ],
	beforeEach: withMockedSite,
	argTypes: storyControlArgTypes,
	parameters: {
		docs: {
			description: {
				component:
					'The "New vs returning customer" widget. Draws the unique customers of the period as a donut, returning against new, from the summary of the customers-by-date report, with an optional previous-period comparison.',
			},
		},
	},
} satisfies Meta<
	ComponentProps< typeof NewVsReturningCustomerRender > & NewVsReturningCustomerStoryControls
>;

export default meta;

type Story = StoryObj< NewVsReturningCustomerStoryControls >;
type DashboardStory = StoryObj< NewVsReturningCustomerDashboardStoryProps >;

export const Default: Story = {
	render: renderNewVsReturningCustomerWidget,
	args: { withComparison: false },
	decorators: [ withWidgetCanvas ],
	play: async ( { canvasElement } ) => {
		const canvas = withinWidgetCanvas( canvasElement );

		await expect( await canvas.findByText( '1.8K' ) ).toBeVisible();
		await expect( await canvas.findByText( '1.1K' ) ).toBeVisible();
		await expect( await canvas.findByText( '719' ) ).toBeVisible();
	},
};

export const WithComparison: Story = {
	render: renderNewVsReturningCustomerWidget,
	args: { withComparison: true },
	decorators: [ withWidgetCanvas ],
};

export const Loading: Story = {
	render: renderNewVsReturningCustomerWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( CUSTOMERS_REPORT_PATH, 'loading' ),
};

export const Empty: Story = {
	render: renderNewVsReturningCustomerWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( CUSTOMERS_REPORT_PATH, 'empty' ),
};

export const ErrorState: Story = {
	render: renderNewVsReturningCustomerWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( CUSTOMERS_REPORT_PATH, 'error' ),
};

export const ErrorRetryable: Story = {
	render: renderNewVsReturningCustomerWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( CUSTOMERS_REPORT_PATH, 'error-retryable' ),
};

export const NeedsConnection: Story = {
	render: renderNewVsReturningCustomerWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( CUSTOMERS_REPORT_PATH, 'needs-connection' ),
};

export const WidgetDashboardWithWidget: DashboardStory = {
	tags: [ 'widget-dashboard' ],
	render: args => <NewVsReturningCustomerDashboardStory { ...args } />,
	args: {
		...DEFAULT_WIDGET_DASHBOARD_STORY_ARGS,
		withComparison: true,
	},
	argTypes: {
		...widgetDashboardWithWidgetArgTypes,
		...storyControlArgTypes,
	},
};
