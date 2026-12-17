import { hasFilter, removeFilter } from '@wordpress/hooks';
import { expect, within } from 'storybook/test';
import {
	FILTER_NAMESPACE as BOOKINGS_NAMESPACE,
	registerBookingsMetric,
} from '../../../packages/store-performance-bookings/src/bookings-metric';
import { STORE_PERFORMANCE_METRICS_FILTER } from '../../../src/store-performance/metric';
import {
	AppDashboardWithWidget as AppDashboardWithWidgetStory,
	createStoryWidgetType,
	DEFAULT_WIDGET_DASHBOARD_STORY_ARGS,
	forceWooReportStates,
	registerWooReportMocks,
	storyReportParams,
	WidgetDashboardWithWidget as WidgetDashboardWithWidgetStory,
	widgetDashboardWithWidgetArgTypes,
	withinWidgetCanvas,
	withMockedSite,
	withRealToday,
	withWidgetCanvas,
	WOO_REPORT_PATHS,
	type WidgetDashboardWithWidgetControls,
} from '../../stories/shared';
import StorePerformanceRender from '../render';
import widgetDefinition from '../widget';
import widgetManifest from '../widget.json';
import type { Meta, StoryObj } from '@storybook/react';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';
import type { ComponentProps, ComponentType } from 'react';

registerWooReportMocks();

const STORE_PERFORMANCE_RENDER_MODULE = 'storybook/store-performance';

// One per report the widget's own metrics read, so a forced state covers every tab.
const STORE_PERFORMANCE_REPORT_PATHS = [
	WOO_REPORT_PATHS.customersByDate,
	WOO_REPORT_PATHS.ordersByDate,
	WOO_REPORT_PATHS.sessionsByConversionRate,
	WOO_REPORT_PATHS.sessionsByDate,
];

const storyWidgetType = createStoryWidgetType( widgetManifest, widgetDefinition );

interface StorePerformanceStoryControls {
	withComparison: boolean;
	chartType: 'line' | 'bar';
	days?: number;
}

interface StorePerformanceDashboardStoryProps
	extends WidgetDashboardWithWidgetControls, StorePerformanceStoryControls {}

const storyControlArgTypes = {
	withComparison: {
		control: 'boolean',
		description: 'Include previous-period comparison report params.',
	},
	chartType: {
		control: 'inline-radio',
		options: [ 'line', 'bar' ],
		description: 'How the selected metric is drawn.',
	},
	days: {
		control: 'inline-radio',
		options: [ 30, 90 ],
		description: 'How many days the report params ask for.',
	},
} as const;

/**
 * Story `beforeEach` that runs the Bookings module's own registration, a `@wordpress/hooks` filter
 * on the widget's metrics. A control or toolbar change runs it again, hence the guard.
 *
 * @return {Function} Cleanup removing the filter.
 */
function withBookingsMetric() {
	if ( ! hasFilter( STORE_PERFORMANCE_METRICS_FILTER, BOOKINGS_NAMESPACE ) ) {
		registerBookingsMetric();
	}

	return () => {
		removeFilter( STORE_PERFORMANCE_METRICS_FILTER, BOOKINGS_NAMESPACE );
	};
}

/**
 * Renders the widget close-up with the story controls as its attributes.
 *
 * @param {StorePerformanceStoryControls} controls - The story controls.
 * @return {JSX.Element} The widget.
 */
function renderStorePerformanceWidget( {
	withComparison,
	chartType,
	days,
}: StorePerformanceStoryControls ) {
	return (
		<StorePerformanceRender
			attributes={ { reportParams: storyReportParams( { withComparison, days } ), chartType } }
		/>
	);
}

/**
 * Mounts the real widget dashboard around the widget, with the story controls as its attributes.
 *
 * @param {StorePerformanceDashboardStoryProps} props - The dashboard controls plus the story controls.
 * @return {JSX.Element} The dashboard.
 */
function StorePerformanceDashboardStory( {
	withComparison,
	chartType,
	days,
	...dashboardArgs
}: StorePerformanceDashboardStoryProps ) {
	return (
		<WidgetDashboardWithWidgetStory
			{ ...dashboardArgs }
			widgetType={ storyWidgetType }
			renderModule={ STORE_PERFORMANCE_RENDER_MODULE }
			renderComponent={ StorePerformanceRender as ComponentType< WidgetRenderProps< unknown > > }
			attributes={ { reportParams: storyReportParams( { withComparison, days } ), chartType } }
		/>
	);
}

const meta = {
	title: 'Packages/WooCommerce Stats/Widgets/StorePerformance',
	component: StorePerformanceRender,
	tags: [ 'autodocs', 'mocked-site' ],
	args: { days: 30 },
	argTypes: storyControlArgTypes,
	beforeEach: withMockedSite,
	parameters: {
		docs: {
			description: {
				component:
					'The "Store performance" widget. Shows net sales, orders, store visitors, store conversion rate, customers and items sold as tabs over one chart of the selected metric per interval, from the orders-by-date, sessions-by-date, sessions-by-conversion-rate and customers-by-date reports, with an optional previous-period comparison.',
			},
		},
	},
} satisfies Meta< ComponentProps< typeof StorePerformanceRender > & StorePerformanceStoryControls >;

export default meta;

type Story = StoryObj< StorePerformanceStoryControls >;
type DashboardStory = StoryObj< StorePerformanceDashboardStoryProps >;

export const Default: Story = {
	render: renderStorePerformanceWidget,
	args: { withComparison: false, chartType: 'line' },
	decorators: [ withWidgetCanvas ],
	play: async ( { canvasElement } ) => {
		const canvas = withinWidgetCanvas( canvasElement );

		await expect( await canvas.findByText( '$76,657.87' ) ).toBeVisible();
	},
};

export const WithComparison: Story = {
	render: renderStorePerformanceWidget,
	args: { withComparison: true, chartType: 'line' },
	decorators: [ withWidgetCanvas ],
};

export const Loading: Story = {
	render: renderStorePerformanceWidget,
	args: { withComparison: false, chartType: 'line' },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportStates( STORE_PERFORMANCE_REPORT_PATHS, 'loading' ),
};

export const Empty: Story = {
	render: renderStorePerformanceWidget,
	args: { withComparison: false, chartType: 'line' },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportStates( STORE_PERFORMANCE_REPORT_PATHS, 'empty' ),
	play: async ( { canvasElement } ) => {
		const canvas = withinWidgetCanvas( canvasElement );

		await expect( await canvas.findByText( /find results for this time period/ ) ).toBeVisible();
	},
};

export const ErrorState: Story = {
	render: renderStorePerformanceWidget,
	args: { withComparison: false, chartType: 'line' },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportStates( STORE_PERFORMANCE_REPORT_PATHS, 'error' ),
};

export const ErrorRetryable: Story = {
	render: renderStorePerformanceWidget,
	args: { withComparison: false, chartType: 'line' },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	...forceWooReportStates( STORE_PERFORMANCE_REPORT_PATHS, 'error-retryable' ),
};

/** What a store without a connection serves itself, beside what it has to connect for. */
export const Disconnected: Story = {
	render: renderStorePerformanceWidget,
	args: { withComparison: false, chartType: 'line' },
	tags: [ '!autodocs' ],
	globals: { siteConnection: 'disconnected', siteDataSource: 'auto' },
	decorators: [ withWidgetCanvas ],
	play: async ( { canvasElement } ) => {
		const canvas = withinWidgetCanvas( canvasElement );

		await expect( await canvas.findByText( '$76,657.87' ) ).toBeVisible();
		await expect( canvas.getByRole( 'tab', { name: /^Store visitors/ } ) ).toHaveAccessibleName(
			/Connect Jetpack to WordPress\.com/
		);
	},
};

export const WithRegisteredMetric: Story = {
	render: renderStorePerformanceWidget,
	args: { withComparison: false, chartType: 'line' },
	tags: [ '!autodocs' ],
	decorators: [ withWidgetCanvas ],
	beforeEach: withBookingsMetric,
};

/** A metric another plugin adds says what it needs, beside the metrics the store serves itself. */
export const DisconnectedWithRegisteredMetric: Story = {
	...Disconnected,
	beforeEach: withBookingsMetric,
	play: async ( { canvasElement } ) => {
		const canvas = withinWidgetCanvas( canvasElement );

		await expect( await canvas.findByText( '$76,657.87' ) ).toBeVisible();
		await expect( canvas.getByRole( 'tab', { name: /^Bookings/ } ) ).toHaveAccessibleName(
			/Connect Jetpack to WordPress\.com/
		);
	},
};

export const WidgetDashboardWithWidget: DashboardStory = {
	tags: [ 'widget-dashboard' ],
	render: args => <StorePerformanceDashboardStory { ...args } />,
	args: {
		...DEFAULT_WIDGET_DASHBOARD_STORY_ARGS,
		// The dashboard gives this widget the full row, the width at which its metrics are tabs.
		widgetWidth: 3,
		withComparison: true,
		chartType: 'line',
	},
	argTypes: {
		...widgetDashboardWithWidgetArgTypes,
		...storyControlArgTypes,
	},
	play: async ( { canvasElement } ) => {
		const canvas = within( canvasElement );

		// One figure from each report other than orders, which `Default` covers.
		await expect( await canvas.findByText( '1,804' ) ).toBeInTheDocument();
		await expect( canvas.getByText( '58,583' ) ).toBeInTheDocument();
		await expect( canvas.getByRole( 'tab', { name: /conversion rate/i } ) ).toHaveTextContent(
			'2.2%'
		);
	},
};

export const AppDashboard: StoryObj< Record< never, never > > = {
	tags: [ 'widget-dashboard', '!autodocs' ],
	render: () => (
		<AppDashboardWithWidgetStory
			widgetType={ storyWidgetType }
			renderModule={ STORE_PERFORMANCE_RENDER_MODULE }
			renderComponent={ StorePerformanceRender as ComponentType< WidgetRenderProps< unknown > > }
			// The section and the default instance `Analytics_Dashboard` registers.
			section={ {
				id: 'woocommerce-analytics/woocommerce',
				slug: 'woocommerce',
				label: 'WooCommerce',
				order: 5,
			} }
			placement={ { width: 'full', height: 2, order: 0 } }
		/>
	),
	beforeEach: withRealToday,
	// The canvas owns every control: the window, edit mode, and the widget's size and settings.
	parameters: { layout: 'fullscreen', controls: { disable: true } },
};
