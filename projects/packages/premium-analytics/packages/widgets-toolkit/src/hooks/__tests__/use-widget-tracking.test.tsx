import analytics from '@automattic/jetpack-analytics';
import { renderHook } from '@testing-library/react';
import { DashboardSectionProvider } from '../use-dashboard-origin-search';
import {
	TrackingPageProvider,
	linkDestination,
	resetTrackedViewForTesting,
	useTrackView,
	useTrackWidgetEvent,
} from '../use-widget-tracking';
import type { ReactNode } from 'react';

jest.mock(
	'@automattic/jetpack-analytics',
	() => jest.requireActual( '../../../../../tests/js/analytics-test-utils' ).mockJetpackAnalytics
);
jest.mock(
	'@automattic/jetpack-script-data',
	() => jest.requireActual( '../../../../../tests/js/script-data-test-utils' ).mockJetpackScriptData
);
jest.mock( '@wordpress/api-fetch', () => jest.fn() );

const recordEvent = jest.mocked( analytics.tracks.recordEvent );

describe( 'use-widget-tracking', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		resetTrackedViewForTesting();
	} );

	it( 'names a detail page and its tab over the dashboard tab around it', () => {
		const record = jest.fn();
		const wrapper = ( { children }: { children: ReactNode } ) => (
			<DashboardSectionProvider section="ai">
				<TrackingPageProvider surface="post_detail" section="traffic" record={ record }>
					{ children }
				</TrackingPageProvider>
			</DashboardSectionProvider>
		);
		const { result } = renderHook( () => useTrackWidgetEvent(), { wrapper } );

		result.current( 'jetpack_premium_analytics_widget_drill_down', { depth: 1 } );

		expect( record ).toHaveBeenCalledWith( 'jetpack_premium_analytics_widget_drill_down', {
			surface: 'post_detail',
			section: 'traffic',
			depth: 1,
		} );
	} );

	it( 'records nothing from a widget no page names', () => {
		const wrapper = ( { children }: { children: ReactNode } ) => (
			<DashboardSectionProvider section="ai">{ children }</DashboardSectionProvider>
		);
		const { result } = renderHook( () => useTrackWidgetEvent(), { wrapper } );

		result.current( 'jetpack_premium_analytics_widget_drill_down' );

		expect( recordEvent ).not.toHaveBeenCalled();
	} );

	it.each( [
		[
			'/wp-admin/admin.php?page=jetpack-premium-analytics-wp-admin&p=%2Fai-company%2Fopenai',
			'stats',
		],
		[ '/hello-world/', 'site' ],
		[ 'https://openai.com/gptbot', 'external' ],
	] )( 'tells where %s leads: %s', ( href, destination ) => {
		expect( linkDestination( href ) ).toBe( destination );
	} );

	it.each( [
		[ 'records a page that remounts while it loads as one view', 999, 1 ],
		[ 'records a page shown again after being left, such as for Settings, as a new view', 1000, 2 ],
	] )( '%s', ( _, awayMs, views ) => {
		jest.useFakeTimers();
		const useTrackPostsView = () =>
			useTrackView( 'jetpack_premium_analytics_page_view', 'posts', {} );
		renderHook( useTrackPostsView ).unmount();
		jest.advanceTimersByTime( awayMs );
		renderHook( useTrackPostsView );

		expect( recordEvent ).toHaveBeenCalledTimes( views );
		jest.useRealTimers();
	} );

	it( 'names the view recorded before as where the reader came from', () => {
		renderHook( () =>
			useTrackView( 'jetpack_premium_analytics_section_view', 'traffic', {
				surface: 'dashboard',
				section: 'traffic',
			} )
		).unmount();
		renderHook( () =>
			useTrackView( 'jetpack_premium_analytics_page_view', 'post', { surface: 'post_detail' } )
		);

		expect( recordEvent.mock.calls ).toEqual( [
			[ 'jetpack_premium_analytics_section_view', { surface: 'dashboard', section: 'traffic' } ],
			[
				'jetpack_premium_analytics_page_view',
				{ surface: 'post_detail', previous_surface: 'dashboard', previous_section: 'traffic' },
			],
		] );
	} );

	it( 'records a view once for each new key, never while the key is null', () => {
		const { rerender } = renderHook(
			( { viewKey, count }: { viewKey: string | null; count: number } ) =>
				useTrackView( 'jetpack_premium_analytics_section_view', viewKey, { count } ),
			{ initialProps: { viewKey: null as string | null, count: 0 } }
		);

		rerender( { viewKey: 'traffic', count: 1 } );
		rerender( { viewKey: 'traffic', count: 2 } );
		rerender( { viewKey: 'ai', count: 3 } );
		rerender( { viewKey: 'traffic', count: 4 } );

		expect( recordEvent.mock.calls ).toEqual( [
			[ 'jetpack_premium_analytics_section_view', { count: 1 } ],
			[ 'jetpack_premium_analytics_section_view', { count: 3 } ],
			[ 'jetpack_premium_analytics_section_view', { count: 4 } ],
		] );
	} );
} );
