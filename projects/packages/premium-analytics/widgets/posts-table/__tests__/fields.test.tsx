/**
 * External dependencies
 */
import { render, screen } from '@testing-library/react';
import { page as pageIcon, post as postIcon } from '@wordpress/icons';
import { useMemo } from 'react';
/**
 * Internal dependencies
 */
import { PostThumbnailUrlsContext, getPostsFields, type PostTitleLinks } from '../fields';
import type {
	PostThumbnailUrls,
	StatsTopPostsComparisonItem,
} from '@jetpack-premium-analytics/data';

jest.mock( '@jetpack-premium-analytics/data', () => ( {
	getPostReportKind: () => 'post',
	isPostDetailAvailable: () => true,
} ) );

// A field-level test has no router to mount: `Link` renders as the anchor it becomes.
jest.mock( '@wordpress/route', () => jest.requireActual( '../../test-utils' ).mockWordPressRoute );

/**
 * Read an icon's SVG path, since `@wordpress/icons` exports elements with no name to compare.
 *
 * @param root - The element holding the icon.
 * @return The first path's `d` attribute.
 */
function glyphPath( root: Element ) {
	return root.querySelector( 'path' )?.getAttribute( 'd' );
}

const LINKS: PostTitleLinks = {
	detailSearch: { from: '2026-03-01', to: '2026-03-10', ref: 'posts', ref_section: 'posts-pages' },
	homeUrl: 'https://example.com/',
};

const homepage: StatsTopPostsComparisonItem = {
	id: 0,
	label: 'Homepage (Latest posts)',
	views: 12,
	link: null,
	type: 'homepage',
};

const post: StatsTopPostsComparisonItem = {
	id: 42,
	label: 'Hello world',
	views: 12,
	link: 'https://example.com/hello-world/',
	type: 'post',
};

type PostsFieldCellProps = {
	fieldId: 'title' | 'thumbnail' | 'views';
	item: StatsTopPostsComparisonItem;
	links?: PostTitleLinks;
	withComparison?: boolean;
};

/**
 * One cell of the posts table, with the fields memoized as the widget keeps them.
 *
 * @param {PostsFieldCellProps} props - The props.
 * @return The field cell.
 */
function PostsFieldCell( {
	fieldId,
	item,
	links = LINKS,
	withComparison = false,
}: PostsFieldCellProps ) {
	const fields = useMemo(
		() => getPostsFields( withComparison, links ),
		[ withComparison, links ]
	);
	const field = fields.find( candidate => candidate.id === fieldId );
	// eslint-disable-next-line testing-library/render-result-naming-convention -- `render` here is the DataViews field render component, not RTL's render result.
	const FieldRender = field?.render;

	if ( ! field || ! FieldRender ) {
		throw new Error( `Posts ${ fieldId } field render callback is unavailable` );
	}

	return <FieldRender item={ item } field={ field as never } />;
}

/**
 * Mount the thumbnail cell of a row, with the thumbnails the widget resolved.
 *
 * @param item          - The post row.
 * @param thumbnailUrls - Thumbnail URLs keyed by post ID.
 * @return The Testing Library render result.
 */
function renderThumbnail(
	item: StatsTopPostsComparisonItem,
	thumbnailUrls: PostThumbnailUrls = {}
) {
	return render(
		<PostThumbnailUrlsContext.Provider value={ thumbnailUrls }>
			<PostsFieldCell fieldId="thumbnail" item={ item } />
		</PostThumbnailUrlsContext.Provider>
	);
}

describe( 'posts table fields', () => {
	it( 'renders the post thumbnail', () => {
		renderThumbnail( post, { 42: 'https://example.com/thumb.jpg' } );

		expect( screen.getByRole( 'presentation' ) ).toHaveAttribute(
			'src',
			'https://example.com/thumb.jpg'
		);
	} );

	it.each( [
		[ 'page', pageIcon ],
		[ 'post', postIcon ],
		[ 'homepage', postIcon ],
	] )( 'renders the matching icon for a %s row without a thumbnail', ( type, icon ) => {
		renderThumbnail( { ...homepage, type } );

		expect( glyphPath( screen.getByTestId( 'report-thumbnail-placeholder' ) ) ).toBe(
			glyphPath( render( icon ).container )
		);
	} );

	it( 'links the homepage row to the site home URL', () => {
		render( <PostsFieldCell fieldId="title" item={ homepage } /> );

		// The homepage has no page of its own, so its title is the outbound link.
		const link = screen.getByRole( 'link', {
			name: 'Homepage (Latest posts)(opens in a new tab)',
		} );
		expect( link ).toHaveAttribute( 'href', 'https://example.com/' );
		expect( link ).toHaveAttribute( 'target', '_blank' );
	} );

	it( 'renders plain text when the site home URL is unavailable', () => {
		render( <PostsFieldCell fieldId="title" item={ homepage } links={ { detailSearch: {} } } /> );

		expect( screen.getByText( 'Homepage (Latest posts)' ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'link' ) ).not.toBeInTheDocument();
	} );

	it.each( [
		[ 'shows', true ],
		[ 'hides', false ],
	] )( '%s the views delta when comparison is %p', ( _verb, withComparison ) => {
		render(
			<PostsFieldCell
				fieldId="views"
				item={ { ...homepage, views: 321, previousViews: 200 } }
				withComparison={ withComparison }
			/>
		);

		expect( screen.getByText( '321' ) ).toBeInTheDocument();
		expect( screen.queryAllByText( '+61%' ) ).toHaveLength( withComparison ? 1 : 0 );
	} );

	it( "opens a post's page from its title, carrying the window and the origin", () => {
		render( <PostsFieldCell fieldId="title" item={ post } /> );

		const link = screen.getByRole( 'link', { name: 'Hello world' } );
		const href = link.getAttribute( 'href' ) ?? '';
		const search = new URL( href, 'https://example.com' ).searchParams;

		expect( href ).toContain( '/report/post/42' );
		expect( search.get( 'from' ) ).toBe( '2026-03-01' );
		expect( search.get( 'to' ) ).toBe( '2026-03-10' );
		expect( search.get( 'post_url' ) ).toBe( 'https://example.com/hello-world/' );
		expect( search.get( 'ref' ) ).toBe( 'posts' );
		expect( search.get( 'ref_section' ) ).toBe( 'posts-pages' );
		// A row with a page of its own carries no link out to the live post.
		expect( link ).not.toHaveAttribute( 'target' );
	} );

	it( 'shows a post title that changes while its row stays mounted', () => {
		const { rerender } = render( <PostsFieldCell fieldId="title" item={ post } /> );

		rerender( <PostsFieldCell fieldId="title" item={ { ...post, label: 'Hello again' } } /> );

		expect( screen.getByRole( 'link', { name: 'Hello again' } ) ).toBeInTheDocument();
	} );
} );
