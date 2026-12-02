import { getDefaultQueryParams, type PresetType } from '@jetpack-premium-analytics/data';
import {
	DEFAULT_WIDGET_DASHBOARD_STORY_ARGS,
	WidgetDashboardWithWidget as WidgetDashboardWithWidgetStory,
	widgetDashboardWithWidgetArgTypes,
	type WidgetDashboardWithWidgetControls,
} from '../../stories/widget-dashboard-with-widget';
import { createStoryWidgetType } from '../../stories/create-story-widget-type';
import { withWidgetCanvas } from '../../stories/with-widget-canvas';
import { registerReportMocks } from '../../../packages/widgets-toolkit/src/stories/mocks/register-report-mocks';
import { registerStatsMocks } from '../../../packages/widgets-toolkit/src/stories/mocks/register-stats-mocks';
import { forceStatsMockState } from '../../stories/force-stats-mock-state';
import AiCompanySummaryRender from '../render';
import widgetManifest from '../widget.json';
import type { Meta, StoryObj } from '@storybook/react';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';
import type { ComponentProps, ComponentType } from 'react';

registerReportMocks();
registerStatsMocks();

const RENDER_MODULE = 'storybook/ai-company-summary';
const ENDPOINT = 'stats/ua-queries';

const storyWidgetType = createStoryWidgetType( widgetManifest );

// The company page scopes the report to one company; the mocks answer the same rows either way.
function companyParams( preset: PresetType = 'last-30-days', withComparison = false ) {
	return { ...getDefaultQueryParams( withComparison, preset ), company: 'openai' };
}

function renderOnPreset( preset: PresetType ) {
	return <AiCompanySummaryRender attributes={ { reportParams: companyParams( preset ) } } />;
}

function DashboardRender( props: WidgetRenderProps< unknown > ) {
	return (
		<AiCompanySummaryRender { ...( props as ComponentProps< typeof AiCompanySummaryRender > ) } />
	);
}

const meta = {
	title: 'Packages/Premium Analytics/Widgets/AiCompanySummary',
	component: AiCompanySummaryRender,
	tags: [ 'autodocs' ],
	parameters: {
		docs: {
			description: {
				component:
					'The "Summary" widget of the AI company page. Totals one company\'s served crawl requests, blocked requests and total attempts, and charts the one picked over the page date range.',
			},
		},
	},
} satisfies Meta< typeof AiCompanySummaryRender >;

export default meta;

type Story = StoryObj< ComponentProps< typeof AiCompanySummaryRender > >;

export const Default: Story = {
	render: () => renderOnPreset( 'last-30-days' ),
	decorators: [ withWidgetCanvas ],
};

/** The chart type setting swaps the line for bars. */
export const Bars: Story = {
	render: () => (
		<AiCompanySummaryRender attributes={ { reportParams: companyParams(), chartType: 'bar' } } />
	),
	decorators: [ withWidgetCanvas ],
};

export const Loading: Story = {
	render: () => renderOnPreset( 'last-90-days' ),
	// Off the shared autodocs page — path-keyed override; see forceStatsMockState.
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	beforeEach: () => {
		forceStatsMockState( ENDPOINT, 'loading' );
		return () => forceStatsMockState( ENDPOINT, null );
	},
};

export const Error: Story = {
	render: () => renderOnPreset( 'last-7-days' ),
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	beforeEach: () => {
		forceStatsMockState( ENDPOINT, 'error' );
		return () => forceStatsMockState( ENDPOINT, null );
	},
};

export const ErrorRetryable: Story = {
	render: () => renderOnPreset( 'last-12-months' ),
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	beforeEach: () => {
		forceStatsMockState( ENDPOINT, 'error-retryable' );
		return () => forceStatsMockState( ENDPOINT, null );
	},
};

/** A period in which the company sent no requests gets the shared "no results" state. */
export const Empty: Story = {
	render: () => renderOnPreset( 'last-year' ),
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	beforeEach: () => {
		forceStatsMockState( ENDPOINT, 'empty' );
		return () => forceStatsMockState( ENDPOINT, null );
	},
};

export const WidgetDashboardWithWidget: StoryObj< WidgetDashboardWithWidgetControls > = {
	tags: [ 'widget-dashboard' ],
	render: args => (
		<WidgetDashboardWithWidgetStory
			{ ...args }
			widgetType={ storyWidgetType }
			renderModule={ RENDER_MODULE }
			renderComponent={ DashboardRender as ComponentType< WidgetRenderProps< unknown > > }
			attributes={ { reportParams: companyParams( 'last-30-days', true ) } }
		/>
	),
	args: { ...DEFAULT_WIDGET_DASHBOARD_STORY_ARGS },
	argTypes: { ...widgetDashboardWithWidgetArgTypes },
};
