/**
 * External dependencies
 */
import { DASHBOARD_PAGE_SLUG } from '@jetpack-premium-analytics/routing';
import { createContext, useCallback, useContext, useEffect, useMemo, useRef } from 'react';
/**
 * Internal dependencies
 */
import { useTrackEvent, type TrackingSurface } from './use-track-event';
import type { DashboardWidget } from '@wordpress/widget-dashboard';
import type { ReactNode } from 'react';

type RecordWidgetEvent = ( eventName: string, properties?: Record< string, unknown > ) => void;

type TrackingPage = {
	surface: TrackingSurface;

	/** The page's tab, when it has tabs. */
	section?: string;

	/** Records an event, with the widget type, page and tab already added. */
	record: RecordWidgetEvent;
};

// Lives in this shared script module so the pages and every widget bundle read the same instances.
const TrackingPageContext = createContext< TrackingPage | undefined >( undefined );
const TrackedWidgetContext = createContext< string | undefined >( undefined );

/**
 * Name the page a widget's Tracks events come from, and record them. Widgets outside one record nothing.
 *
 * @param props          - Provider props.
 * @param props.surface  - The page.
 * @param props.section  - The page's tab.
 * @param props.record   - Records an event.
 * @param props.children - The page's widgets.
 * @return The provider.
 */
export function TrackingPageProvider( {
	surface,
	section,
	record,
	children,
}: TrackingPage & { children: ReactNode } ) {
	const value = useMemo( () => ( { surface, section, record } ), [ surface, section, record ] );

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
 * Returns a callback handing a widget event to its page's `record`, with the widget type, page
 * and tab it came from, or doing nothing when no page names itself.
 *
 * @return Callback recording an event by name, with optional properties.
 */
export function useTrackWidgetEvent(): RecordWidgetEvent {
	const widgetType = useContext( TrackedWidgetContext );
	const page = useContext( TrackingPageContext );

	return useCallback(
		( eventName, properties ) => {
			page?.record( eventName, {
				...( widgetType ? { widget_type: widgetType } : {} ),
				surface: page.surface,
				...( page.section ? { section: page.section } : {} ),
				...properties,
			} );
		},
		[ widgetType, page ]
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

// A page that remounts this soon after unmounting, as it does after a redirect while it loads, is
// the same view; one left for longer, such as for Settings, is a new view on return.
const REMOUNT_WINDOW_MS = 1000;

type View = { key: string; surface?: unknown; section?: unknown; leftAt: number | null };

// Page-wide, since a remount starts the hook afresh, and the next view names it as where it came from.
let lastView: View | null = null;

/**
 * Forget the last recorded view. Test-only.
 */
export function resetTrackedViewForTesting() {
	lastView = null;
}

/**
 * Record a view event when `viewKey` names a new view: another key, or the same one shown again
 * after being left. It names the view recorded before it, the page the reader came from, as
 * `previous_surface` and `previous_section`; links carry `ref` for their breadcrumb, not for this.
 *
 * @param eventName  - The event.
 * @param viewKey    - What was viewed, e.g. the tab; null while nothing is shown yet.
 * @param properties - The event's properties, with its `surface` and `section`, read when it is recorded.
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
		if ( viewKey === null ) {
			return;
		}
		const key = `${ eventName }:${ viewKey }`;
		const isRemount =
			lastView?.key === key &&
			( lastView.leftAt === null || Date.now() - lastView.leftAt < REMOUNT_WINDOW_MS );
		const { surface, section } = latestProperties.current;
		if ( ! isRemount ) {
			trackEvent( eventName, {
				...latestProperties.current,
				...( lastView?.surface ? { previous_surface: lastView.surface } : {} ),
				...( lastView?.section ? { previous_section: lastView.section } : {} ),
			} );
		}
		const view: View = { key, surface, section, leftAt: null };
		lastView = view;

		return () => {
			view.leftAt = Date.now();
		};
	}, [ eventName, viewKey, trackEvent ] );
}
