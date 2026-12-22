import { Tabs } from '@jetpack-premium-analytics/externals';
import { SectionTabs } from '@jetpack-premium-analytics/ui';
import { Page } from '@wordpress/admin-ui';
import { useState } from '@wordpress/element';
import { WidgetDashboard, type DashboardWidget } from '@wordpress/widget-dashboard';
import styles from '../stage.module.scss';
import type { Meta, StoryObj } from '@storybook/react';
import type {
	ResolveWidgetModule,
	WidgetRenderProps,
	WidgetType,
} from '@wordpress/widget-primitives';

type StoryWidgetAttributes = {
	title: string;
};

type StoryWidgetProps = WidgetRenderProps< StoryWidgetAttributes >;

const widgetTypes: WidgetType< StoryWidgetAttributes >[] = [
	{
		apiVersion: 1,
		name: 'jpa/story-widget',
		title: 'Story widget',
		renderModule: 'jpa/story-widget',
	},
];

const initialLayout: DashboardWidget[] = [
	{
		uuid: 'traffic-overview',
		type: 'jpa/story-widget',
		attributes: { title: 'Traffic overview' },
		placement: {
			width: 2,
			height: 1,
			order: 0,
		},
	},
	{
		uuid: 'visitor-insights',
		type: 'jpa/story-widget',
		attributes: { title: 'Visitor insights' },
		placement: {
			width: 2,
			height: 1,
			order: 1,
		},
	},
	{
		uuid: 'customizable-widget-grid',
		type: 'jpa/story-widget',
		attributes: { title: 'Customizable widget grid' },
		placement: {
			width: 'full',
			height: 1,
			order: 2,
		},
	},
];

/**
 * A placeholder widget that shows its title.
 *
 * @param props            - Widget render props.
 * @param props.attributes - The widget title.
 * @return The placeholder.
 */
function StoryWidget( { attributes }: StoryWidgetProps ) {
	return (
		<div
			style={ {
				alignItems: 'center',
				background: '#f6f7f7',
				blockSize: '100%',
				color: '#1e1e1e',
				display: 'flex',
				fontSize: '24px',
				fontWeight: 600,
				justifyContent: 'center',
				minBlockSize: '180px',
				padding: '24px',
				textAlign: 'center',
			} }
		>
			{ attributes.title }
		</div>
	);
}

const resolveWidgetModule: ResolveWidgetModule = moduleId =>
	moduleId === 'jpa/story-widget'
		? Promise.resolve( { default: StoryWidget } )
		: Promise.reject( new Error( `Unknown story widget module: ${ moduleId }` ) );

// In product the section list is server-driven (the dashboardSection entity);
// the story pins a static list mirroring that response shape.
const storySections = [
	{
		id: 'analytics/traffic',
		slug: 'traffic',
		label: 'Traffic',
		order: 10,
		default_layout: [],
	},
	{
		id: 'analytics/insights',
		slug: 'insights',
		label: 'Insights',
		order: 20,
		default_layout: [],
	},
	{
		id: 'analytics/subscribers',
		slug: 'subscribers',
		label: 'Subscribers',
		order: 30,
		default_layout: [],
	},
	{
		id: 'woocommerce-analytics/woocommerce',
		slug: 'woocommerce',
		label: 'WooCommerce',
		order: 40,
		default_layout: [],
	},
];

/**
 * Story showing the dashboard section panel scroll surface around a widget grid.
 *
 * @return The story.
 */
function SectionsGridStory() {
	const sections = storySections;
	const [ activeSection, setActiveSection ] = useState( sections[ 0 ].slug );
	const [ layout, setLayout ] = useState< DashboardWidget[] >( initialLayout );

	return (
		// The page title comes from the breadcrumbs in product; the story passes it
		// directly so it needs no router.
		<Page title="Stats" className={ styles.dashboard }>
			<SectionTabs
				tabs={ sections.map( ( { slug, label } ) => ( { id: slug, label } ) ) }
				value={ activeSection }
				onChange={ setActiveSection }
				rootClassName={ styles.sections }
			>
				{ sections.map( section => (
					<Tabs.Panel key={ section.slug } value={ section.slug } className={ styles.content }>
						{ activeSection === section.slug ? (
							<div className={ styles.body }>
								<WidgetDashboard
									widgetTypes={ widgetTypes }
									layout={ layout }
									onLayoutChange={ setLayout }
									resolveWidgetModule={ resolveWidgetModule }
									editMode
								>
									<WidgetDashboard.NoWidgetsState />
									<WidgetDashboard.Widgets className={ styles.widgets } />
								</WidgetDashboard>
							</div>
						) : null }
					</Tabs.Panel>
				) ) }
			</SectionTabs>
		</Page>
	);
}

const meta: Meta< typeof SectionsGridStory > = {
	title: 'Packages/Premium Analytics/Routes/Dashboard/SectionsGrid',
	component: SectionsGridStory,
	tags: [ 'widget-dashboard' ],
	decorators: [
		Story => (
			<div
				style={ {
					blockSize: '720px',
					display: 'flex',
					flexDirection: 'column',
					inlineSize: '100%',
				} }
			>
				<Story />
			</div>
		),
	],
	parameters: {
		layout: 'fullscreen',
	},
};

export default meta;

type Story = StoryObj< typeof SectionsGridStory >;

export const Default: Story = {};
