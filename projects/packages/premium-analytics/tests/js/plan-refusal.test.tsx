/**
 * External dependencies
 */
import { render, screen } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import { getDefaultQueryParams, queryClient } from '@jetpack-premium-analytics/data';
/**
 * Internal dependencies
 */
import Authors from '../../widgets/authors/render';
import Clicks from '../../widgets/clicks/render';
import FileDownloads from '../../widgets/file-downloads/render';
import Locations from '../../widgets/locations/render';
import Referrers from '../../widgets/referrers/render';
import SearchTerms from '../../widgets/search-terms/render';
import TopPosts from '../../widgets/top-posts/render';
import TrafficChart from '../../widgets/traffic-chart/render';
import type { ComponentType } from 'react';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

jest.mock(
	'@wordpress/route',
	() => jest.requireActual( './route-test-utils' ).mockWordPressRoute
);

const attributes = { reportParams: getDefaultQueryParams( false, 'last-7-days' ) };

describe( 'Widgets the plan refuses dates to', () => {
	beforeEach( () => {
		jest.useFakeTimers();
		queryClient.clear();
		( apiFetch as unknown as jest.Mock ).mockRejectedValue( {
			error: 'jetpack_stats_requires_plan',
			message: "This site's plan includes Stats from 2026-11-21.",
			data: { status: 403, feature: 'history', earliest_date: '2026-11-21' },
		} );
	} );

	afterEach( () => {
		jest.useRealTimers();
	} );

	it.each( [
		[ 'authors', Authors, {} ],
		[ 'clicks', Clicks, {} ],
		[ 'file-downloads', FileDownloads, {} ],
		[ 'locations', Locations, {} ],
		[ 'referrers', Referrers, {} ],
		[ 'search-terms', SearchTerms, {} ],
		[ 'top-posts', TopPosts, {} ],
		[ 'top-posts archives', TopPosts, { contentView: 'archives' } ],
		[ 'traffic-chart', TrafficChart, {} ],
	] )( '%s names the first day covered and offers no retry', async ( _name, widget, extra ) => {
		const Widget = widget as ComponentType< { attributes: object } >;
		render( <Widget attributes={ { ...attributes, ...extra } } /> );

		await expect(
			screen.findByText( /^Your plan includes this data from .*2026.*Upgrade/ )
		).resolves.toBeInTheDocument();
		expect( screen.queryByRole( 'button', { name: 'Retry' } ) ).not.toBeInTheDocument();
	} );
} );
