/**
 * Served by the shared report mocks' `stats-post` fixture: a deterministic daily
 * series ending today, so relative date presets always intersect it.
 */
/**
 * External dependencies
 */
import { getDefaultQueryParams } from '@jetpack-premium-analytics/data';
/**
 * Internal dependencies
 */
import { registerReportMocks } from '../../../packages/widgets-toolkit/src/stories/mocks/register-report-mocks';
import {
	DEFAULT_WIDGET_DASHBOARD_STORY_ARGS,
	WidgetDashboardWithWidget as WidgetDashboardWithWidgetStory,
	widgetDashboardWithWidgetArgTypes,
	type WidgetDashboardWithWidgetControls,
} from '../../stories/widget-dashboard-with-widget';
import { createStoryWidgetType } from '../../stories/create-story-widget-type';
import { presetForStoryInterval } from '../../stories/preset-for-story-interval';
import { withWidgetCanvas } from '../../stories/with-widget-canvas';
import {
	siteTimeZoneArgTypes,
	withSiteTimeZone,
	type SiteTimeZoneControls,
} from '../../stories/with-site-time-zone';
import PostViewsRender from '../render';
import widgetDefinition, { type PostViewsChartType } from '../widget';
import type { StatsChartBucketPeriod } from '@jetpack-premium-analytics/data';
import widgetManifest from '../widget.json';
import type { Meta, StoryObj } from '@storybook/react';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';
import type { ComponentProps, ComponentType } from 'react';

registerReportMocks();

// Any post ID resolves to the shared `stats-post` fixture; this one matches
// the fixture's own post row for coherence.
const MOCK_POST_ID = 779;

const POST_VIEWS_RENDER_MODULE = 'storybook/post-views';

interface PostViewsStoryControls extends SiteTimeZoneControls {
	withComparison: boolean;
	hasPostScope: boolean;
	interval: StatsChartBucketPeriod;
	chartType: PostViewsChartType;
}

function getPostViewsAttributes( {
	withComparison,
	hasPostScope,
	interval,
	chartType,
}: PostViewsStoryControls ): ComponentProps< typeof PostViewsRender >[ 'attributes' ] {
	return {
		chartType,
		chartInterval: interval,
		reportParams: {
			...getDefaultQueryParams( withComparison, presetForStoryInterval( interval ) ),
			...( hasPostScope ? { post_id: MOCK_POST_ID } : {} ),
		},
	};
}

function renderPostViews( controls: PostViewsStoryControls ) {
	return <PostViewsRender attributes={ getPostViewsAttributes( controls ) } />;
}

const meta = {
	title: 'Packages/Premium Analytics/Widgets/PostViews',
	component: PostViewsRender,
	tags: [ 'autodocs' ],
	decorators: [ withSiteTimeZone ],
	argTypes: {
		...siteTimeZoneArgTypes,
		withComparison: {
			control: 'boolean',
			description: 'Include previous-period comparison report params.',
		},
		hasPostScope: {
			control: 'boolean',
			description: 'Include the `post_id` report param the post detail page seeds from its URL.',
		},
		interval: {
			control: 'radio',
			options: [ 'day', 'week', 'month' ],
			description:
				'The bucket size set from the widget header. Monthly moves the story range to 90 days, the shortest preset that allows it.',
		},
		chartType: {
			control: 'radio',
			options: [ 'line', 'bar' ],
			description: 'The "Chart type" toolbar attribute rendered by the widget host.',
		},
	},
	parameters: {
		docs: {
			description: {
				component:
					'The "Post views" widget: the scoped post\'s view trend over the dashboard date range as a bar chart by default. The view series comes from `stats/post`\'s full daily history, zero-filled and bucketed client-side at the size set from the widget header. With a comparison on, the headline carries the change and the chart the previous period. Without a post scope the widget renders a scopeless empty state.',
			},
		},
	},
} satisfies Meta< ComponentProps< typeof PostViewsRender > & PostViewsStoryControls >;

export default meta;

type Story = StoryObj< PostViewsStoryControls >;

/**
 * Default — the scoped post's views for the selected period as bars.
 */
export const Default: Story = {
	render: renderPostViews,
	args: { withComparison: false, hasPostScope: true, interval: 'day', chartType: 'bar' },
	decorators: [ withWidgetCanvas ],
};

/**
 * WithComparison — the total with its change from the previous period, which
 * the legend adds to the chart.
 */
export const WithComparison: Story = {
	render: renderPostViews,
	args: { withComparison: true, hasPostScope: true, interval: 'day', chartType: 'bar' },
	decorators: [ withWidgetCanvas ],
};

/**
 * NoPostScope — the widget without a `post_id` report param, as when added
 * outside a post detail page. Renders the scopeless empty state without
 * firing a stats request.
 */
export const NoPostScope: Story = {
	render: renderPostViews,
	args: { withComparison: false, hasPostScope: false, interval: 'day', chartType: 'bar' },
	decorators: [ withWidgetCanvas ],
};

interface PostViewsDashboardStoryProps
	extends WidgetDashboardWithWidgetControls, PostViewsStoryControls {}

/**
 * Mounts the real `WidgetDashboard` with this single widget.
 */
function PostViewsDashboardStory( {
	withComparison,
	hasPostScope,
	interval,
	chartType,
	...dashboardArgs
}: PostViewsDashboardStoryProps ) {
	return (
		<WidgetDashboardWithWidgetStory
			{ ...dashboardArgs }
			widgetType={ createStoryWidgetType( widgetManifest, widgetDefinition ) }
			renderModule={ POST_VIEWS_RENDER_MODULE }
			renderComponent={ PostViewsRender as ComponentType< WidgetRenderProps< unknown > > }
			attributes={ getPostViewsAttributes( {
				withComparison,
				hasPostScope,
				interval,
				chartType,
			} ) }
		/>
	);
}

export const WidgetDashboardWithWidget: StoryObj< PostViewsDashboardStoryProps > = {
	tags: [ 'widget-dashboard' ],
	render: args => <PostViewsDashboardStory { ...args } />,
	args: {
		...DEFAULT_WIDGET_DASHBOARD_STORY_ARGS,
		widgetWidth: 2,
		widgetHeight: 2,
		withComparison: true,
		hasPostScope: true,
		interval: 'day',
	},
	argTypes: {
		...widgetDashboardWithWidgetArgTypes,
		withComparison: {
			control: 'boolean',
			description: 'Include previous-period comparison report params.',
		},
		hasPostScope: {
			control: 'boolean',
			description: 'Include the `post_id` report param the post detail page seeds from its URL.',
		},
		interval: {
			control: 'radio',
			options: [ 'day', 'week', 'month' ],
			description:
				'The bucket size set from the widget header. Monthly moves the story range to 90 days, the shortest preset that allows it.',
		},
	},
};
