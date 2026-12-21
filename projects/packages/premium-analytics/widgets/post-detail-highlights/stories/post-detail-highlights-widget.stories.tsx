/**
 * The Post highlights widget is the post detail Traffic view's highlights
 * card: the scoped post's views, comments, and likes as metric tiles. The
 * post scope arrives through `reportParams.post_id` (seeded from the detail
 * page URL in product); the `hasPostScope` control toggles it to exercise the
 * scopeless empty state. Views is period-scoped with a delta when comparison
 * is on; comments and likes are lifetime totals with no per-post history, so
 * their tiles carry a note instead of a delta.
 *
 * Data comes from the proxied `stats/post/{id}` endpoint, covered by the
 * shared report mocks' `stats-post` fixture (a deterministic daily series
 * ending today, so relative date presets always intersect it).
 */
/**
 * External dependencies
 */
import { getDefaultQueryParams } from '@jetpack-premium-analytics/data';
import { addFilter, removeFilter } from '@wordpress/hooks';
/**
 * Internal dependencies
 */
import {
	registerReportMocks,
	setReportMockState,
} from '../../../packages/widgets-toolkit/src/stories/mocks/register-report-mocks';
import { registerStatsMocks } from '../../../packages/widgets-toolkit/src/stories/mocks/register-stats-mocks';
import {
	DEFAULT_WIDGET_DASHBOARD_STORY_ARGS,
	WidgetDashboardWithWidget as WidgetDashboardWithWidgetStory,
	widgetDashboardWithWidgetArgTypes,
	type WidgetDashboardWithWidgetControls,
} from '../../stories/widget-dashboard-with-widget';
import { createStoryWidgetType } from '../../stories/create-story-widget-type';
import { withWidgetCanvas } from '../../stories/with-widget-canvas';
import { POST_HIGHLIGHTS_METRICS_FILTER } from '../metric';
import PostDetailHighlightsRender from '../render';
import widgetManifest from '../widget.json';
import type { Meta, StoryObj } from '@storybook/react';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';
import type { ComponentProps, ComponentType } from 'react';

registerReportMocks();
registerStatsMocks();

// Any post ID resolves to the shared `stats-post` fixture; this one matches
// the fixture's own post row for coherence.
const MOCK_POST_ID = 779;

const POST_DETAIL_HIGHLIGHTS_RENDER_MODULE = 'storybook/post-detail-highlights';

const POST_STATS_REQUEST_PATH = `stats/post/${ MOCK_POST_ID }`;

interface PostDetailHighlightsStoryControls {
	withComparison: boolean;
	hasPostScope: boolean;
}

function getPostDetailHighlightsAttributes( {
	withComparison,
	hasPostScope,
}: PostDetailHighlightsStoryControls ): ComponentProps<
	typeof PostDetailHighlightsRender
>[ 'attributes' ] {
	return {
		reportParams: {
			...getDefaultQueryParams( withComparison ),
			...( hasPostScope ? { post_id: MOCK_POST_ID } : {} ),
		},
	};
}

function renderPostDetailHighlights( controls: PostDetailHighlightsStoryControls ) {
	return (
		<PostDetailHighlightsRender attributes={ getPostDetailHighlightsAttributes( controls ) } />
	);
}

/**
 * Publish the dashboard sections the widget reads, as the server does, for one story.
 *
 * @param sections - The section slugs.
 * @return The story's `beforeEach`.
 */
function withSections( sections: string[] ) {
	return () => {
		const scriptData = window.JetpackScriptData;
		const namespace = `storybook/sections-${ sections.join( '-' ) }`;
		window.JetpackScriptData = {
			...scriptData,
			premium_analytics: { ...scriptData?.premium_analytics, sections },
		} as typeof window.JetpackScriptData;
		// Adding and removing a filter makes the widget read its metric list again.
		addFilter( POST_HIGHLIGHTS_METRICS_FILTER, namespace, metrics => metrics );
		return () => {
			window.JetpackScriptData = scriptData;
			removeFilter( POST_HIGHLIGHTS_METRICS_FILTER, namespace );
		};
	};
}

const meta = {
	title: 'Packages/Premium Analytics/Widgets/PostDetailHighlights',
	component: PostDetailHighlightsRender,
	tags: [ 'autodocs' ],
	// A site without the AI tab; WithAiTraffic adds it.
	beforeEach: withSections( [ 'traffic' ] ),
	argTypes: {
		withComparison: {
			control: 'boolean',
			description: 'Include previous-period comparison report params.',
		},
		hasPostScope: {
			control: 'boolean',
			description: 'Include the `post_id` report param the post detail page seeds from its URL.',
		},
	},
	parameters: {
		docs: {
			description: {
				component:
					'The "Post highlights" widget: the scoped post\'s views, comments, and likes as metric tiles — the post detail Traffic view\'s highlights card. Views is period-scoped and carries a delta when comparison is on; comments and likes are lifetime totals with no per-post history, so their tiles show a note instead of a delta. Without a post scope the widget renders a scopeless empty state.',
			},
		},
	},
} satisfies Meta<
	ComponentProps< typeof PostDetailHighlightsRender > & PostDetailHighlightsStoryControls
>;

export default meta;

type Story = StoryObj< PostDetailHighlightsStoryControls >;

/**
 * Default — the scoped post's highlights for the primary period only; the
 * Views tile shows no delta.
 */
export const Default: Story = {
	render: renderPostDetailHighlights,
	args: { withComparison: false, hasPostScope: true },
	decorators: [ withWidgetCanvas ],
};

/**
 * WithComparison — the previous-period comparison from the date range picker;
 * the Views tile carries a delta while comments and likes keep the comparison
 * layout without a fabricated delta.
 */
export const WithComparison: Story = {
	render: renderPostDetailHighlights,
	args: { withComparison: true, hasPostScope: true },
	decorators: [ withWidgetCanvas ],
};

/**
 * WithAiTraffic — a site that gets the AI tab: the AI bots and Other bots
 * tiles sit between Views and Likes, counting the post's edge requests.
 */
export const WithAiTraffic: Story = {
	render: renderPostDetailHighlights,
	args: { withComparison: true, hasPostScope: true },
	// Off the shared autodocs page: it changes the script data every story reads.
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	beforeEach: withSections( [ 'traffic', 'ai' ] ),
};

/**
 * NoPostScope — the widget without a `post_id` report param, as when added
 * outside a post detail page. Renders the scopeless empty state without
 * firing a stats request.
 */
export const NoPostScope: Story = {
	render: renderPostDetailHighlights,
	args: { withComparison: false, hasPostScope: false },
	decorators: [ withWidgetCanvas ],
};

/**
 * Loading — the first fetch is still in flight, so the tiles show their
 * skeleton. The mock is forced to never resolve for this story.
 */
export const Loading: Story = {
	render: renderPostDetailHighlights,
	args: { withComparison: false, hasPostScope: true },
	// Off the shared autodocs page — path-keyed override; see setReportMockState.
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	beforeEach: () => {
		setReportMockState( POST_STATS_REQUEST_PATH, 'loading' );
		return () => setReportMockState( POST_STATS_REQUEST_PATH, null );
	},
};

/**
 * Error — the fetch failed with a permission-gated 403 and there is nothing
 * cached to keep on screen, so the widget shows the "You don't have access to
 * this data." copy and no Retry action: retrying cannot clear the gate.
 */
export const Error: Story = {
	render: renderPostDetailHighlights,
	args: { withComparison: false, hasPostScope: true },
	// Off the shared autodocs page — path-keyed override; see setReportMockState.
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	beforeEach: () => {
		setReportMockState( POST_STATS_REQUEST_PATH, 'error' );
		return () => setReportMockState( POST_STATS_REQUEST_PATH, null );
	},
};

/**
 * ErrorRetryable — the fetch failed in a way that can heal, the proxy's
 * `no_connection` 403, so the widget shows its retryable copy with a Retry
 * action.
 */
export const ErrorRetryable: Story = {
	render: renderPostDetailHighlights,
	args: { withComparison: false, hasPostScope: true },
	// Off the shared autodocs page — path-keyed override; see setReportMockState.
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	beforeEach: () => {
		setReportMockState( POST_STATS_REQUEST_PATH, 'error-retryable' );
		return () => setReportMockState( POST_STATS_REQUEST_PATH, null );
	},
};

/**
 * Empty — a scoped post with no recorded activity: every tile reads 0. The
 * widget's empty state covers only a missing post scope (see NoPostScope), so
 * this is what a data-free post actually looks like.
 */
export const Empty: Story = {
	render: renderPostDetailHighlights,
	args: { withComparison: false, hasPostScope: true },
	// Off the shared autodocs page — path-keyed override; see setReportMockState.
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	beforeEach: () => {
		setReportMockState( POST_STATS_REQUEST_PATH, 'empty' );
		return () => setReportMockState( POST_STATS_REQUEST_PATH, null );
	},
};

interface PostDetailHighlightsDashboardStoryProps
	extends WidgetDashboardWithWidgetControls, PostDetailHighlightsStoryControls {}

/**
 * Mounts the real `WidgetDashboard` with this single widget so it renders
 * exactly as it does in product (framed card, sizing, host environment).
 */
function PostDetailHighlightsDashboardStory( {
	withComparison,
	hasPostScope,
	...dashboardArgs
}: PostDetailHighlightsDashboardStoryProps ) {
	return (
		<WidgetDashboardWithWidgetStory
			{ ...dashboardArgs }
			widgetType={ createStoryWidgetType( widgetManifest ) }
			renderModule={ POST_DETAIL_HIGHLIGHTS_RENDER_MODULE }
			renderComponent={
				PostDetailHighlightsRender as ComponentType< WidgetRenderProps< unknown > >
			}
			attributes={ getPostDetailHighlightsAttributes( { withComparison, hasPostScope } ) }
		/>
	);
}

export const WidgetDashboardWithWidget: StoryObj< PostDetailHighlightsDashboardStoryProps > = {
	tags: [ 'widget-dashboard' ],
	render: args => <PostDetailHighlightsDashboardStory { ...args } />,
	args: {
		...DEFAULT_WIDGET_DASHBOARD_STORY_ARGS,
		widgetWidth: 3,
		widgetHeight: 1,
		withComparison: true,
		hasPostScope: true,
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
	},
};
