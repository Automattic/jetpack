import '@testing-library/jest-dom';
import { fireEvent, render, screen } from '@testing-library/react';
import useSimpleQuery from '../../../data/use-simple-query';
import OverviewBlogPosts from '../index';

jest.mock( '../../../data/use-simple-query' );

const mockUseSimpleQuery = useSimpleQuery as jest.MockedFunction< typeof useSimpleQuery >;

const post = {
	title: 'Post',
	link: 'https://jetpack.com/p/',
	date: '2026-10-15T21:24:22+00:00',
	excerpt: '',
	excerpt_is_automatic: false,
};

describe( 'OverviewBlogPosts', () => {
	it.each( [
		[ 'loading', { data: undefined, isLoading: true } ],
		[ 'failed', { data: undefined, isError: true } ],
		[ 'empty', { data: [] } ],
	] )( 'renders nothing while the feed is %s', ( _, result ) => {
		mockUseSimpleQuery.mockReturnValue( result as ReturnType< typeof useSimpleQuery > );

		const { container } = render( <OverviewBlogPosts /> );

		expect( container ).toBeEmptyDOMElement();
	} );

	it( 'links each post and dates it, with no image for a post without a thumbnail', () => {
		mockUseSimpleQuery.mockReturnValue( {
			data: [ { ...post, thumbnail: null } ],
		} as ReturnType< typeof useSimpleQuery > );

		render( <OverviewBlogPosts /> );

		expect( screen.getByRole( 'link', { name: /^Post/ } ) ).toHaveAttribute( 'href', post.link );
		expect( screen.getByRole( 'time' ) ).toHaveAttribute( 'dateTime', post.date );
		expect( screen.queryByRole( 'presentation' ) ).not.toBeInTheDocument();
	} );

	describe( 'thumbnails', () => {
		const thumbnail = 'https://jetpack.com/thumb.png';
		const mockThumbnails = ( ...thumbnails: ( string | null )[] ) =>
			mockUseSimpleQuery.mockReturnValue( {
				data: thumbnails.map( ( src, i ) => ( {
					...post,
					link: `${ post.link }${ i }`,
					thumbnail: src,
				} ) ),
			} as ReturnType< typeof useSimpleQuery > );

		it( 'keeps a thumbnail that loads', () => {
			mockThumbnails( thumbnail );
			render( <OverviewBlogPosts /> );
			fireEvent.load( screen.getByRole( 'presentation' ) );

			expect( screen.getByRole( 'presentation' ) ).toHaveAttribute( 'src', thumbnail );
		} );

		it( 'shows a thumbnail that fails to load as the empty tile a post without a thumbnail gets', () => {
			mockThumbnails( null, thumbnail );
			render( <OverviewBlogPosts /> );
			fireEvent.error( screen.getByRole( 'presentation' ) );

			const [ withoutThumbnail, failed ] = screen.getAllByRole( 'listitem' );
			expect( failed.firstElementChild?.outerHTML ).toBe(
				withoutThumbnail.firstElementChild?.outerHTML
			);
		} );

		it( 'tries a new thumbnail URL after an earlier one failed', () => {
			mockThumbnails( thumbnail );
			const { rerender } = render( <OverviewBlogPosts /> );
			fireEvent.error( screen.getByRole( 'presentation' ) );
			mockThumbnails( `${ thumbnail }?v=2` );
			rerender( <OverviewBlogPosts /> );

			expect( screen.getByRole( 'presentation' ) ).toHaveAttribute( 'src', `${ thumbnail }?v=2` );
		} );
	} );
} );
