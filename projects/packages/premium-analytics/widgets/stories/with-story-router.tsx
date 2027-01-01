/**
 * External dependencies
 */
import {
	DASHBOARD_PAGE_SLUG,
	DashboardWidgetHostProvider,
} from '@jetpack-premium-analytics/routing';
import {
	createMemoryHistory,
	createRootRoute,
	createRoute,
	createRouter,
	RouterProvider,
} from '@tanstack/react-router';
import { useHostLinkSearch } from '@jetpack-premium-analytics/widgets-toolkit';
import { createContext, useContext, useEffect, useState } from 'react';
/**
 * Internal dependencies
 */
import { storyLocation } from './with-story-location';
import type { Decorator } from '@storybook/react';
import type { ReactNode } from 'react';

/*
 * The story is rendered *by* the router, since a widget reading the report
 * window off the URL needs an active match. The root route does it, not the
 * dashboard route: the routes below carry no component, so a link click moving
 * the memory history onto one would otherwise unmount the story.
 */
const storyChildren = createContext< ReactNode >( null );

function StoryRoute() {
	return useContext( storyChildren );
}

/**
 * A router over the dashboard, report and single-report routes, in memory.
 *
 * @param initialHref - Where it starts.
 * @return The router.
 */
function createStoryRouter( initialHref = '/' ) {
	const rootRoute = createRootRoute( { component: StoryRoute } );
	const routes = [ '/', '/reports/$report', '/report/$kind/$id' ].map( path =>
		createRoute( { getParentRoute: () => rootRoute, path } )
	);

	return createRouter( {
		routeTree: rootRoute.addChildren( routes ),
		history: createMemoryHistory( { initialEntries: [ initialHref ] } ),
		// TanStack's options type requires strictNullChecks, which this package does not enable.
	} as never );
}

const sharedRouter = createStoryRouter();

// The matcher judges action hrefs against the admin page, which the Storybook iframe is not.
const STORY_DOCUMENT_URL = `https://example.com/wp-admin/admin.php?page=${ DASHBOARD_PAGE_SLUG }`;

/**
 * Provides the router context that widget links need in Storybook. The report
 * and single-report routes let the detail links build the same real href shapes
 * as the app, and the widget host mounts the router link for an action href
 * that targets one of them.
 */
export function StoryRouterProvider( { children }: { children: ReactNode } ) {
	const location = useContext( storyLocation );
	// A story that keeps its location gets a router of its own, started there.
	const [ router ] = useState( () =>
		location ? createStoryRouter( location.initialHref ) : sharedRouter
	);
	const onNavigate = location?.onNavigate;

	useEffect( () => {
		if ( ! onNavigate ) {
			return undefined;
		}

		// The history, not the router's `onResolved`: that one waits for React to settle the page.
		return router.history.subscribe( ( { location: { href } } ) => onNavigate( href ) );
	}, [ router, onNavigate ] );

	return (
		<storyChildren.Provider value={ children }>
			<DashboardWidgetHostProvider base={ STORY_DOCUMENT_URL } useLinkSearch={ useHostLinkSearch }>
				<RouterProvider router={ router } />
			</DashboardWidgetHostProvider>
		</storyChildren.Provider>
	);
}

export const withStoryRouter: Decorator = Story => (
	<StoryRouterProvider>
		<Story />
	</StoryRouterProvider>
);
