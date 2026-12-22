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
import ConversionRateRender from '../render';
import widgetManifest from '../widget.json';
import type { Meta, StoryObj } from '@storybook/react';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';
import type { ComponentProps, ComponentType } from 'react';

registerWooReportMocks();

const CONVERSION_RATE_RENDER_MODULE = 'storybook/conversion-rate';
const CONVERSION_REPORT_PATH = WOO_REPORT_PATHS.sessionsByConversionRate;

const storyWidgetType = createStoryWidgetType( widgetManifest );

interface ConversionRateStoryControls {
	withComparison: boolean;
}

interface ConversionRateDashboardStoryProps
	extends WidgetDashboardWithWidgetControls, ConversionRateStoryControls {}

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
function renderConversionRateWidget( { withComparison }: ConversionRateStoryControls ) {
	return (
		<ConversionRateRender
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
function ConversionRateDashboardStory( {
	withComparison,
	...dashboardArgs
}: ConversionRateDashboardStoryProps ) {
	return (
		<WidgetDashboardWithWidgetStory
			{ ...dashboardArgs }
			widgetType={ storyWidgetType }
			renderModule={ CONVERSION_RATE_RENDER_MODULE }
			renderComponent={ ConversionRateRender as ComponentType< WidgetRenderProps< unknown > > }
			attributes={ { reportParams: storyReportParams( { withComparison } ) } }
		/>
	);
}

const meta = {
	title: 'Packages/WooCommerce Stats/Widgets/ConversionRate',
	component: ConversionRateRender,
	tags: [ 'autodocs', 'mocked-site' ],
	beforeEach: withMockedSite,
	argTypes: storyControlArgTypes,
	parameters: {
		docs: {
			description: {
				component:
					'The "Store conversion rate" widget. Draws the funnel of the period from sessions through cart and checkout to purchase, each step as a share of sessions, under the share of sessions that ended in a purchase and its optional previous-period delta.',
			},
		},
	},
} satisfies Meta< ComponentProps< typeof ConversionRateRender > & ConversionRateStoryControls >;

export default meta;

type Story = StoryObj< ConversionRateStoryControls >;
type DashboardStory = StoryObj< ConversionRateDashboardStoryProps >;

export const Default: Story = {
	render: renderConversionRateWidget,
	args: { withComparison: false },
	decorators: [ withWidgetCanvas ],
	play: async ( { canvasElement } ) => {
		const canvas = withinWidgetCanvas( canvasElement );

		await expect( await canvas.findByText( 'Sessions' ) ).toBeVisible();
		await expect( await canvas.findByText( 'Purchase' ) ).toBeVisible();
	},
};

export const WithComparison: Story = {
	render: renderConversionRateWidget,
	args: { withComparison: true },
	decorators: [ withWidgetCanvas ],
};

export const Loading: Story = {
	render: renderConversionRateWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( CONVERSION_REPORT_PATH, 'loading' ),
};

export const Empty: Story = {
	render: renderConversionRateWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( CONVERSION_REPORT_PATH, 'empty' ),
};

export const ErrorState: Story = {
	render: renderConversionRateWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( CONVERSION_REPORT_PATH, 'error' ),
};

export const ErrorRetryable: Story = {
	render: renderConversionRateWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportState( CONVERSION_REPORT_PATH, 'error-retryable' ),
};

export const WidgetDashboardWithWidget: DashboardStory = {
	tags: [ 'widget-dashboard' ],
	render: args => <ConversionRateDashboardStory { ...args } />,
	args: {
		...DEFAULT_WIDGET_DASHBOARD_STORY_ARGS,
		withComparison: true,
	},
	argTypes: {
		...widgetDashboardWithWidgetArgTypes,
		...storyControlArgTypes,
	},
};
