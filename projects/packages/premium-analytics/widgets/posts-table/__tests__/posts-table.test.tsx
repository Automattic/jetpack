/**
 * External dependencies
 */
import { usePostThumbnails, useStatsTopPosts } from '@jetpack-premium-analytics/data';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
/**
 * Internal dependencies
 */
import PostsTableWidget from '../render';

jest.mock( '@jetpack-premium-analytics/data', () => ( {
	...jest.requireActual( '@jetpack-premium-analytics/data' ),
	usePostThumbnails: jest.fn(),
	useSiteHomeUrl: () => 'https://example.com/',
	useStatsTopPosts: jest.fn(),
} ) );

// No router is mounted here: the route hooks answer from the test utilities.
jest.mock( '@wordpress/route', () => jest.requireActual( '../../test-utils' ).mockWordPressRoute );

const POSTS = [
	{
		id: 42,
		label: 'Hello world',
		views: 12,
		link: 'https://example.com/hello-world/',
		type: 'post',
	},
	{ id: 7, label: 'About', views: 5, link: 'https://example.com/about/', type: 'page' },
];

const REPORT_PARAMS = { from: '2026-03-01', to: '2026-03-10' };

describe( 'PostsTableWidget', () => {
	beforeEach( () => {
		jest.mocked( usePostThumbnails ).mockReturnValue( {} );
		jest.mocked( useStatsTopPosts ).mockReturnValue( {
			comparisonRows: { rows: POSTS, hasComparison: false },
			hasComparison: false,
			isLoading: false,
			isFetching: false,
			isError: false,
			error: null,
			refetch: jest.fn(),
		} as unknown as ReturnType< typeof useStatsTopPosts > );
	} );

	it( "opens a post's page from its title, carrying the window and the report as origin", () => {
		render( <PostsTableWidget attributes={ { reportParams: REPORT_PARAMS } } /> );

		const href = screen.getByRole( 'link', { name: 'Hello world' } ).getAttribute( 'href' ) ?? '';
		const search = new URL( href, 'https://example.com' ).searchParams;

		expect( href ).toContain( '/report/post/42' );
		expect( search.get( 'from' ) ).toBe( '2026-03-01' );
		expect( search.get( 'to' ) ).toBe( '2026-03-10' );
		expect( search.get( 'ref' ) ).toBe( 'posts' );
		expect( search.get( 'ref_section' ) ).toBe( 'posts-pages' );
	} );

	it( 'resolves the thumbnails of the rows on screen and draws each in its row', () => {
		jest.mocked( usePostThumbnails ).mockReturnValue( { 42: 'https://example.com/42.jpg' } );

		render( <PostsTableWidget attributes={ { reportParams: REPORT_PARAMS } } /> );

		expect( usePostThumbnails ).toHaveBeenLastCalledWith( POSTS, 10 );
		expect(
			screen.getAllByRole( 'presentation' ).map( image => image.getAttribute( 'src' ) )
		).toContain( 'https://example.com/42.jpg' );
	} );

	it( 'offers the row actions, where the live post opens from', () => {
		render( <PostsTableWidget attributes={ { reportParams: REPORT_PARAMS } } /> );

		expect( screen.getAllByRole( 'button', { name: 'Actions' } ) ).toHaveLength( POSTS.length );
	} );

	it( 'stores the sort the reader picks on the widget, and opens on the stored one', async () => {
		const user = userEvent.setup();
		const setAttributes = jest.fn();
		const { rerender } = render(
			<PostsTableWidget
				attributes={ { reportParams: REPORT_PARAMS } }
				setAttributes={ setAttributes }
			/>
		);

		await user.click( screen.getByRole( 'button', { name: 'Views' } ) );

		const stored = setAttributes.mock.lastCall?.[ 0 ];
		expect( stored ).toMatchObject( { sort: { field: 'views', direction: 'asc' } } );

		rerender(
			<PostsTableWidget
				attributes={ { reportParams: REPORT_PARAMS, ...stored } }
				setAttributes={ setAttributes }
			/>
		);

		expect(
			screen.getAllByRole( 'link', { name: /Hello world|About/ } ).map( link => link.textContent )
		).toEqual( [ 'About', 'Hello world' ] );
	} );
} );
