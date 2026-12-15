import { renderHook } from '@testing-library/react';
import useRedBubbleQuery from '../../../data/use-red-bubble-query';
import useSimpleQuery from '../../../data/use-simple-query';
import useAnalytics from '../../../hooks/use-analytics';
import usePageView from '../use-page-view';

jest.mock( '../../../data/use-simple-query' );

const recordEvent = jest.fn();
const LOADED = {
	redBubbleAlerts: { 'backup-failure': {} },
	isRedBubbleAlertsLoading: false,
	isRedBubbleAlertsError: false,
};
const FAILED = {
	redBubbleAlerts: {},
	isRedBubbleAlertsLoading: false,
	isRedBubbleAlertsError: true,
};
const LOADING = {
	redBubbleAlerts: {},
	isRedBubbleAlertsLoading: true,
	isRedBubbleAlertsError: false,
};

beforeEach( () => {
	jest.clearAllMocks();
	useAnalytics.mockReturnValue( { recordEvent } );
} );

describe( 'usePageView', () => {
	it( 'records the view once the alerts load, then on each tab change with the previous tab', () => {
		const { rerender } = renderHook( ( { tab, alerts } ) => usePageView( tab, alerts ), {
			initialProps: { tab: 'overview', alerts: LOADING },
		} );
		rerender( { tab: 'overview', alerts: LOADED } );
		rerender( { tab: 'features', alerts: LOADED } );

		expect( recordEvent.mock.calls ).toEqual( [
			[
				'jetpack_myjetpack_page_view',
				{ red_bubble_alerts: 'backup-failure', tab_name: 'overview', previous_tab: null },
			],
			[
				'jetpack_myjetpack_page_view',
				{ red_bubble_alerts: 'backup-failure', tab_name: 'features', previous_tab: 'overview' },
			],
		] );
	} );

	it( 'records the view again, with no previous tab, when the admin shell shows My Jetpack again', () => {
		const { rerender } = renderHook( ( { tab } ) => usePageView( tab, LOADED ), {
			initialProps: { tab: 'overview' },
		} );
		rerender( { tab: 'features' } );
		recordEvent.mockClear();

		window.dispatchEvent(
			new CustomEvent( 'jetpack-admin-shell:page-shown', {
				detail: { page: 'my-jetpack', firstShow: false },
			} )
		);

		expect( recordEvent.mock.calls ).toEqual( [
			[
				'jetpack_myjetpack_page_view',
				{ red_bubble_alerts: 'backup-failure', tab_name: 'features', previous_tab: null },
			],
		] );
	} );

	it.each( [
		[ 'another tab', '/help', 'help', 'overview' ],
		[ 'the same tab at another URL', '/', 'overview', null ],
	] )(
		'records one view when the admin shell shows My Jetpack again at %s',
		( _, route, tab, previousTab ) => {
			const { rerender } = renderHook( ( { tab: current } ) => usePageView( current, LOADED ), {
				initialProps: { tab: 'overview' },
			} );
			recordEvent.mockClear();

			window.dispatchEvent(
				new CustomEvent( 'jetpack-admin-shell:page-hidden', {
					detail: { page: 'my-jetpack', next: 'jetpack-protect' },
				} )
			);
			rerender( { tab } );
			window.dispatchEvent(
				new CustomEvent( 'jetpack-admin-shell:page-shown', {
					detail: {
						page: 'my-jetpack',
						firstShow: false,
						routeChanged: true,
						url: `https://example.com/wp-admin/admin.php?page=my-jetpack&p=${ encodeURIComponent(
							route
						) }`,
					},
				} )
			);

			expect( recordEvent.mock.calls ).toEqual( [
				[
					'jetpack_myjetpack_page_view',
					{ red_bubble_alerts: 'backup-failure', tab_name: tab, previous_tab: previousTab },
				],
			] );
		}
	);

	it( 'records only the mount when My Jetpack mounts on a return from another screen', () => {
		renderHook( () => usePageView( 'overview', LOADED ) );

		window.dispatchEvent(
			new CustomEvent( 'jetpack-admin-shell:page-shown', {
				detail: {
					page: 'my-jetpack',
					firstShow: false,
					routeChanged: true,
					url: 'https://example.com/wp-admin/admin.php?page=my-jetpack&p=%2Foverview',
				},
			} )
		);

		expect( recordEvent ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'records one view, once the alerts load, when the admin shell shows My Jetpack before they do', () => {
		const { rerender } = renderHook( ( { alerts } ) => usePageView( 'overview', alerts ), {
			initialProps: { alerts: LOADING },
		} );

		window.dispatchEvent(
			new CustomEvent( 'jetpack-admin-shell:page-shown', {
				detail: { page: 'my-jetpack', firstShow: false },
			} )
		);
		rerender( { alerts: LOADED } );

		expect( recordEvent.mock.calls ).toEqual( [
			[
				'jetpack_myjetpack_page_view',
				{ red_bubble_alerts: 'backup-failure', tab_name: 'overview', previous_tab: null },
			],
		] );
	} );

	it.each( [
		[ 'an alert is dismissed', LOADED, { ...LOADED, redBubbleAlerts: {} } ],
		[ 'the failed request is sent again', FAILED, FAILED ],
	] )( 'records nothing more when the alerts load again because %s', ( _, first, second ) => {
		const { rerender } = renderHook( ( { alerts } ) => usePageView( 'overview', alerts ), {
			initialProps: { alerts: first },
		} );
		rerender( { alerts: LOADING } );
		rerender( { alerts: second } );

		expect( recordEvent ).toHaveBeenCalledTimes( 1 );
	} );

	it.each( [
		[
			'the tab changes and changes back',
			rerender => {
				rerender( { tab: 'features', alerts: LOADING } );
				rerender( { tab: 'overview', alerts: LOADING } );
			},
		],
		[
			'the admin shell shows My Jetpack again',
			() =>
				window.dispatchEvent(
					new CustomEvent( 'jetpack-admin-shell:page-shown', {
						detail: { page: 'my-jetpack', firstShow: false },
					} )
				),
		],
	] )( 'records one view when %s while the alerts load again', ( _, showAgain ) => {
		const { rerender } = renderHook( ( { tab, alerts } ) => usePageView( tab, alerts ), {
			initialProps: { tab: 'overview', alerts: LOADED },
		} );
		rerender( { tab: 'overview', alerts: LOADING } );
		recordEvent.mockClear();

		showAgain( rerender );
		expect( recordEvent ).not.toHaveBeenCalled();
		rerender( { tab: 'overview', alerts: LOADED } );

		expect( recordEvent ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'records one view when a return to another tab sends the failed request again', () => {
		const { rerender } = renderHook( ( { tab, alerts } ) => usePageView( tab, alerts ), {
			initialProps: { tab: 'features', alerts: FAILED },
		} );
		window.dispatchEvent(
			new CustomEvent( 'jetpack-admin-shell:page-hidden', { detail: { page: 'my-jetpack' } } )
		);
		recordEvent.mockClear();

		rerender( { tab: 'overview', alerts: FAILED } );
		rerender( { tab: 'overview', alerts: LOADING } );
		window.dispatchEvent(
			new CustomEvent( 'jetpack-admin-shell:page-shown', {
				detail: {
					page: 'my-jetpack',
					firstShow: false,
					routeChanged: true,
					url: 'https://example.com/wp-admin/admin.php?page=my-jetpack&p=%2Foverview',
				},
			} )
		);
		rerender( { tab: 'overview', alerts: FAILED } );

		expect( recordEvent.mock.calls ).toEqual( [
			[ 'jetpack_myjetpack_page_view', { tab_name: 'overview', previous_tab: 'features' } ],
		] );
	} );

	it( 'records one view across re-renders when the alerts fail to load', () => {
		useSimpleQuery.mockReturnValue( { data: undefined, isLoading: false, isError: true } );
		const { rerender } = renderHook( () => {
			const { data, isLoading, isError } = useRedBubbleQuery();
			usePageView( 'overview', {
				redBubbleAlerts: data,
				isRedBubbleAlertsLoading: isLoading,
				isRedBubbleAlertsError: isError,
			} );
		} );
		rerender();
		rerender();

		expect( recordEvent.mock.calls ).toEqual( [
			[ 'jetpack_myjetpack_page_view', { tab_name: 'overview', previous_tab: null } ],
		] );
	} );
} );
