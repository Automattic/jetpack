/**
 * External dependencies
 */
import { Icon, Stack } from '@jetpack-premium-analytics/externals';
import { jetpack } from '@jetpack-premium-analytics/icons';
import { useReportDateFilters } from '@jetpack-premium-analytics/routing';
import {
	DateFiltersPanel,
	SectionHeader,
	SectionTabPanel,
	StatsBreadcrumbs,
} from '@jetpack-premium-analytics/ui';
import {
	DashboardSectionProvider,
	StatsOptionsMenu,
} from '@jetpack-premium-analytics/widgets-toolkit';
import { useMatches, useNavigate } from '@tanstack/react-router';
import { Page } from '@wordpress/admin-ui';
import { WidgetDashboard, type DashboardWidget } from '@wordpress/widget-dashboard';
import { useCallback, useEffect, useMemo, useState, type ComponentType } from 'react';
/**
 * Internal dependencies
 */
import { DashboardSections } from '../../routes/dashboard/components/dashboard-sections/dashboard-sections';
import {
	DASHBOARD_GRID,
	resolveSectionHeading,
	type DashboardSection,
} from '../../routes/dashboard/config';
import styles from '../../routes/dashboard/stage.module.scss';
import { seedSiteDateParams } from '../../routes/site-date-seed';
import { HostRootFontSize, useStoryWidgetModule } from './widget-dashboard-with-widget';
import { StoryRouterProvider } from './with-story-router';
import type { StoryWidgetType } from './create-story-widget-type';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';

interface AppDashboardWithWidgetProps {
	widgetType: StoryWidgetType;
	renderModule: string;
	renderComponent: ComponentType< WidgetRenderProps< unknown > >;

	/**
	 * The section the widget's package registers, as the dashboard serves it to the tab bar
	 * and the section header.
	 */
	section: Pick< DashboardSection, 'id' | 'slug' | 'label' | 'title' | 'order' >;

	/**
	 * Where that section's default layout places the widget.
	 */
	placement: NonNullable< DashboardWidget[ 'placement' ] >;
}

// Keeps the dashboard's z-indexes under the overlays portaled to the body, as the admin shell does.
const FRAME_STYLE = { blockSize: '100vh', isolation: 'isolate' } as const;

/**
 * Whether the story router's URL names a window, seeding it as the dashboard route does when
 * it names none.
 *
 * @return Whether the dashboard has a window to mount over.
 */
function useSeededDashboardWindow(): boolean {
	const navigate = useNavigate();
	// The active matches, not the location: a search hook bound to `/` throws until `/` is one.
	const namesWindow = useMatches( {
		select: matches =>
			matches.some(
				( { routeId, search } ) => routeId === '/' && ( 'preset' in search || 'from' in search )
			),
	} );

	useEffect( () => {
		if ( ! namesWindow ) {
			// The story router declares no search schema, so TanStack types it as `never`.
			navigate( { to: '/', replace: true, search: seedSiteDateParams( {} ) as never } );
		}
	}, [ namesWindow, navigate ] );

	return namesWindow;
}

/**
 * The date controls of the section header, over the window in the story router's URL.
 *
 * @return The controls.
 */
function SectionDateControls() {
	const dateFilters = useReportDateFilters( '/' );

	return <DateFiltersPanel { ...dateFilters } withIntervalControl />;
}

/**
 * The dashboard page, composed as the stage of the dashboard route composes it.
 *
 * @param props                 - The component props.
 * @param props.widgetType      - The widget's identity and metadata.
 * @param props.renderModule    - The id its type names the render module by.
 * @param props.renderComponent - The widget's render component.
 * @param props.section         - The section the widget belongs to.
 * @param props.placement       - Where the section places the widget.
 * @return The page.
 */
function StoryDashboard( {
	widgetType,
	renderModule,
	renderComponent,
	section,
	placement,
}: AppDashboardWithWidgetProps ) {
	const { storyWidgetType, resolveWidgetModule } = useStoryWidgetModule(
		widgetType,
		renderModule,
		renderComponent
	);

	const [ defaultLayout ] = useState< DashboardWidget[] >( () => [
		{ uuid: `${ storyWidgetType.name }-story`, type: storyWidgetType.name, placement },
	] );
	const [ layout, setLayout ] = useState( defaultLayout );
	const sections = useMemo(
		() => [ { ...section, default_layout: defaultLayout } ],
		[ section, defaultLayout ]
	);
	const [ activeSection, setActiveSection ] = useState( section.slug );

	const [ editMode, setEditMode ] = useState( false );
	const startCustomizing = useCallback( () => setEditMode( true ), [] );

	const hasWindow = useSeededDashboardWindow();

	// The real route seeds the window before its stage mounts.
	if ( ! hasWindow ) {
		return null;
	}

	return (
		<WidgetDashboard
			widgetTypes={ [ storyWidgetType ] }
			resolveWidgetModule={ resolveWidgetModule }
			layout={ layout }
			onLayoutChange={ setLayout }
			gridSettings={ DASHBOARD_GRID }
			editMode={ editMode }
			onEditChange={ setEditMode }
		>
			<Page
				visual={ <Icon icon={ jetpack } /> }
				breadcrumbs={ <StatsBreadcrumbs isRoot /> }
				actions={
					<Stack direction="row" gap="sm">
						{ editMode && <WidgetDashboard.Actions /> }
						<StatsOptionsMenu onCustomize={ editMode ? undefined : startCustomizing } />
					</Stack>
				}
				className={ styles.dashboard }
			>
				<DashboardSections
					sections={ sections }
					value={ activeSection }
					onChange={ setActiveSection }
				>
					<SectionTabPanel value={ section.slug } className={ styles.content }>
						<SectionHeader title={ resolveSectionHeading( sections[ 0 ] ) } pinned>
							{ editMode ? null : <SectionDateControls /> }
						</SectionHeader>

						<DashboardSectionProvider section={ section.slug }>
							<div className={ styles.body }>
								<WidgetDashboard.NoWidgetsState />
								<WidgetDashboard.Widgets className={ styles.widgets } />
							</div>
						</DashboardSectionProvider>
					</SectionTabPanel>
				</DashboardSections>
			</Page>
		</WidgetDashboard>
	);
}

/**
 * Mounts a widget on the dashboard page as the application composes it: the page header, the
 * section tabs, the section header with the date controls, and the dashboard's grid.
 * The widget reads its window from the URL, so the story passes no `reportParams`, and the
 * page fills the canvas, so the story sets `layout: 'fullscreen'`.
 *
 * @param props - The widget, the section it belongs to and its placement there.
 * @return The dashboard page.
 */
export function AppDashboardWithWidget( props: AppDashboardWithWidgetProps ) {
	return (
		<StoryRouterProvider>
			<HostRootFontSize hostEnvironment="wordpress-admin">
				<Stack direction="column" style={ FRAME_STYLE }>
					<StoryDashboard { ...props } />
				</Stack>
			</HostRootFontSize>
		</StoryRouterProvider>
	);
}
