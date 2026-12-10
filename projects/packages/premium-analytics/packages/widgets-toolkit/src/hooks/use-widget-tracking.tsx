/**
 * External dependencies
 */
import { DASHBOARD_ORIGIN_PARAM, DASHBOARD_PAGE_SLUG } from '@jetpack-premium-analytics/routing';
import { createContext, useCallback, useContext, useEffect, useMemo, useRef } from 'react';
/**
 * Internal dependencies
 */
import { useDashboardSection } from './use-dashboard-origin-search';
import { useTrackEvent, type TrackingSurface } from './use-track-event';
import type { DashboardWidget } from '@wordpress/widget-dashboard';
import type { ReactNode } from 'react';

type TrackingPage = {
	surface: TrackingSurface;

	/** The page's tab, when it has tabs. */
	section?: string;
};

// Lives in this shared script module so the pages and every widget bundle read the same instances.
const TrackingPageContext = createContext< TrackingPage | undefined >( undefined );
const TrackedWidgetContext = createContext< string | undefined >( undefined );

/**
 * Name the page a widget's Tracks events come from. The dashboard needs none: its tab names it.
 *
 * @param props          - Provider props.
 * @param props.surface  - The page.
 * @param props.section  - The page's tab.
 * @param props.children - The page's widgets.
 * @return The provider.
 */
export function TrackingPageProvider( {
	surface,
	section,
	children,
}: TrackingPage & { children: ReactNode } ) {
	const value = useMemo( () => ( { surface, section } ), [ surface, section ] );

	return <TrackingPageContext.Provider value={ value }>{ children }</TrackingPageContext.Provider>;
}

/**
 * Name the widget type a render belongs to, for its Tracks events.
 *
 * @param props            - Provider props.
 * @param props.widgetType - The widget type, e.g. `ai-traffic/top-ai-companies--post`.
 * @param props.children   - The widget's render.
 * @return The provider.
 */
export function TrackedWidgetProvider( {
	widgetType,
	children,
}: {
	widgetType: string;
	children: ReactNode;
} ) {
	return (
		<TrackedWidgetContext.Provider value={ widgetType }>{ children }</TrackedWidgetContext.Provider>
	);
}

/**
 * Returns a callback recording a Tracks event with the widget type, page and tab it came from.
 *
 * @return Callback recording a Tracks event by name, with optional properties.
 */
export function useTrackWidgetEvent() {
	const trackEvent = useTrackEvent();
	const widgetType = useContext( TrackedWidgetContext );
	const page = useContext( TrackingPageContext );
	const dashboardSection = useDashboardSection();
	const surface = page?.surface ?? ( dashboardSection ? 'dashboard' : undefined );
	const section = page ? page.section : dashboardSection;

	return useCallback(
		( eventName: string, properties?: Record< string, unknown > ) =>
			trackEvent( eventName, {
				...( widgetType ? { widget_type: widgetType } : {} ),
				...( surface ? { surface } : {} ),
				...( section ? { section } : {} ),
				...properties,
			} ),
		[ trackEvent, widgetType, surface, section ]
	);
}

/**
 * Where a link in a widget leads: another Stats page, the site itself, or elsewhere.
 *
 * @param href - The link's resolved URL.
 * @return The destination.
 */
export function linkDestination( href: string ): 'stats' | 'site' | 'external' {
	let url: URL;
	try {
		url = new URL( href, window.location.href );
	} catch {
		return 'external';
	}
	if ( url.origin !== window.location.origin ) {
		return 'external';
	}
	return url.searchParams.get( 'page' ) === DASHBOARD_PAGE_SLUG ? 'stats' : 'site';
}

/**
 * The widget types a layout shows, comma-joined in layout order without repeats.
 *
 * @param layout - The layout.
 * @return The widget types.
 */
export function joinLayoutTypes( layout: DashboardWidget[] ) {
	return [ ...new Set( layout.map( widget => widget.type ) ) ].join( ',' );
}

/**
 * Where a page was opened from, as its URL carries it: the dashboard tab (`from`) and the report (`ref`).
 *
 * @param search - The page's search params.
 * @return The origin properties of a view event.
 */
export function trackingOrigin( search: Record< string, unknown > | undefined ) {
	const from = search?.[ DASHBOARD_ORIGIN_PARAM ];
	const ref = search?.ref;

	return {
		...( typeof from === 'string' && from ? { from } : {} ),
		...( typeof ref === 'string' && ref ? { ref } : {} ),
	};
}

// Page-wide, so a page that remounts while it loads, such as after a URL redirect, is one view.
let lastView: string | null = null;

/**
 * Forget the last recorded view. Test-only.
 */
export function resetTrackedViewForTesting() {
	lastView = null;
}

/**
 * Record a view event when `viewKey` names a view other than the last one recorded on this page.
 *
 * @param eventName  - The event.
 * @param viewKey    - What was viewed, e.g. the tab; null while nothing is shown yet.
 * @param properties - The event's properties, read when it is recorded.
 */
export function useTrackView(
	eventName: string,
	viewKey: string | null,
	properties: Record< string, unknown >
) {
	const trackEvent = useTrackEvent();
	const latestProperties = useRef( properties );
	latestProperties.current = properties;

	// Not keyed on the properties: a layout edit on the same tab is no new view.
	useEffect( () => {
		const view = viewKey === null ? null : `${ eventName }:${ viewKey }`;
		if ( view === null || view === lastView ) {
			return;
		}
		lastView = view;
		trackEvent( eventName, latestProperties.current );
	}, [ eventName, viewKey, trackEvent ] );
}
