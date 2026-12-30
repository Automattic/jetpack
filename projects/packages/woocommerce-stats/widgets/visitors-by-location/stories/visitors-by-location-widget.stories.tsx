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
	withStoryRouter,
	withWidgetCanvas,
	WOO_REPORT_PATHS,
	type WidgetDashboardWithWidgetControls,
} from '../../stories/shared';
import VisitorsByLocationRender from '../render';
import widgetManifest from '../widget.json';
import type { Meta, StoryObj } from '@storybook/react';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';
import type { ComponentProps, ComponentType } from 'react';

registerWooReportMocks();

const VISITORS_BY_LOCATION_RENDER_MODULE = 'storybook/visitors-by-location';
const LOCATION_REPORT_PATH = WOO_REPORT_PATHS.sessionsByLocation;

const storyWidgetType = createStoryWidgetType( widgetManifest );

interface VisitorsByLocationStoryControls {
	withComparison: boolean;
}

interface VisitorsByLocationDashboardStoryProps
	extends WidgetDashboardWithWidgetControls, VisitorsByLocationStoryControls {}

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
function renderVisitorsByLocationWidget( { withComparison }: VisitorsByLocationStoryControls ) {
	return (
		<VisitorsByLocationRender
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
function VisitorsByLocationDashboardStory( {
	withComparison,
	...dashboardArgs
}: VisitorsByLocationDashboardStoryProps ) {
	return (
		<WidgetDashboardWithWidgetStory
			{ ...dashboardArgs }
			widgetType={ storyWidgetType }
			renderModule={ VISITORS_BY_LOCATION_RENDER_MODULE }
			renderComponent={ VisitorsByLocationRender as ComponentType< WidgetRenderProps< unknown > > }
			attributes={ { reportParams: storyReportParams( { withComparison } ) } }
		/>
	);
}

const meta = {
	title: 'Packages/WooCommerce Stats/Widgets/VisitorsByLocation',
	component: VisitorsByLocationRender,
	tags: [ 'autodocs', 'mocked-site' ],
	beforeEach: withMockedSite,
	argTypes: storyControlArgTypes,
	parameters: {
		docs: {
			description: {
				component:
					'The "Store visitors by location" widget. Ranks the countries the store visitors of the period came from, read from the sessions by location report, beside a world map that places them, with an optional previous-period comparison.',
			},
		},
	},
} satisfies Meta<
	ComponentProps< typeof VisitorsByLocationRender > & VisitorsByLocationStoryControls
>;

export default meta;

type Story = StoryObj< VisitorsByLocationStoryControls >;
type DashboardStory = StoryObj< VisitorsByLocationDashboardStoryProps >;

/**
 * The report ranks more countries than the list shows. One has no name, so the widget labels it
 * with its code.
 */
export const Default: Story = {
	render: renderVisitorsByLocationWidget,
	args: { withComparison: false },
	decorators: [ withWidgetCanvas, withStoryRouter ],
	play: async ( { canvasElement } ) => {
		const canvas = withinWidgetCanvas( canvasElement );

		await expect( await canvas.findByText( 'United States' ) ).toBeVisible();
		await expect( canvas.getByText( '15.5K' ) ).toBeVisible();
		await expect( canvas.getByText( '15,494' ) ).toBeInTheDocument();
		await expect( canvas.getByText( 'XK' ) ).toBeVisible();
		await expect( canvas.getByText( 'Netherlands' ) ).toBeInTheDocument();
		await expect( canvas.queryByText( 'Brazil' ) ).not.toBeInTheDocument();
		await expect( canvas.queryByText( '+13%' ) ).not.toBeInTheDocument();
	},
};

/** Japan has no row in the comparison window, so its row has no percentage change. */
export const WithComparison: Story = {
	render: renderVisitorsByLocationWidget,
	args: { withComparison: true },
	decorators: [ withWidgetCanvas, withStoryRouter ],
	play: async ( { canvasElement } ) => {
		const canvas = withinWidgetCanvas( canvasElement );

		await expect( await canvas.findByText( '+13%' ) ).toBeVisible();
		await expect( canvas.getByText( 'No comparison data' ) ).toBeInTheDocument();
	},
};

export const Loading: Story = {
	render: renderVisitorsByLocationWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas, withStoryRouter ],
	...forceWooReportState( LOCATION_REPORT_PATH, 'loading' ),
};

export const Empty: Story = {
	render: renderVisitorsByLocationWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas, withStoryRouter ],
	...forceWooReportState( LOCATION_REPORT_PATH, 'empty' ),
};

export const ErrorState: Story = {
	render: renderVisitorsByLocationWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas, withStoryRouter ],
	...forceWooReportState( LOCATION_REPORT_PATH, 'error' ),
};

export const ErrorRetryable: Story = {
	render: renderVisitorsByLocationWidget,
	args: { withComparison: false },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas, withStoryRouter ],
	...forceWooReportState( LOCATION_REPORT_PATH, 'error-retryable' ),
};

export const WidgetDashboardWithWidget: DashboardStory = {
	tags: [ 'widget-dashboard' ],
	render: args => <VisitorsByLocationDashboardStory { ...args } />,
	args: {
		...DEFAULT_WIDGET_DASHBOARD_STORY_ARGS,
		widgetWidth: 2,
		withComparison: true,
	},
	argTypes: {
		...widgetDashboardWithWidgetArgTypes,
		...storyControlArgTypes,
	},
};
