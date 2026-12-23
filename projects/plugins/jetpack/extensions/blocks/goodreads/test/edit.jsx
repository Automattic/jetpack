import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import GoodreadsEdit from '../edit';
import resolveGoodreadsId from '../resolve-goodreads-id';

jest.mock( '../resolve-goodreads-id' );

describe( 'GoodreadsEdit', () => {
	const defaultAttributes = {
		bookNumber: 2,
		class: '',
		customTitle: 'My Bookshelf',
		goodreadsId: '',
		id: '',
		link: '',
		orderOption: 'd',
		shelfOption: 'read',
		showAuthor: true,
		showCover: true,
		showRating: true,
		showReview: false,
		showTags: false,
		showTitle: true,
		sortOption: 'date_added',
		style: 'default',
		userInput: '',
		widgetId: 0,
	};

	const setAttributes = jest.fn();
	const removeAllNotices = jest.fn();
	const createErrorNotice = jest.fn();
	const defaultProps = {
		attributes: defaultAttributes,
		noticeOperations: {
			removeAllNotices,
			createErrorNotice,
		},
		setAttributes,
	};

	beforeEach( () => {
		createErrorNotice.mockClear();
		removeAllNotices.mockClear();
		setAttributes.mockClear();
		resolveGoodreadsId.mockReset();
	} );

	test( 'renders placeholder by default', async () => {
		render( <GoodreadsEdit { ...defaultProps } /> );

		await waitFor( () => {
			expect(
				screen.getByPlaceholderText( 'Enter a Goodreads URL or user ID…' )
			).toBeInTheDocument();
		} );
	} );

	test( 'renders spinner while embedding', async () => {
		const user = userEvent.setup();
		resolveGoodreadsId.mockReturnValue( new Promise( () => {} ) );
		render( <GoodreadsEdit { ...defaultProps } /> );
		await user.type(
			screen.getByLabelText( 'Goodreads profile URL or user ID' ),
			'https://www.goodreads.com/user/show/1176283-matt-mullenweg'
		);
		await user.click( screen.getByRole( 'button', { name: 'Embed' } ) );

		await expect( screen.findByText( 'Embedding…' ) ).resolves.toBeInTheDocument();
	} );

	test( 'renders preview when finished embedding', async () => {
		const attributes = {
			...defaultAttributes,
			goodreadsId: 1176283,
			widgetId: 42,
			link: 'https://www.goodreads.com/review/custom_widget/1176283.My%20Bookshelf?num_books=2&widget_id=42',
			userInput: 'https://www.goodreads.com/user/show/1176283-matt-mullenweg',
		};
		render( <GoodreadsEdit { ...{ ...defaultProps, attributes } } /> );

		let iframe;
		await waitFor( () => ( iframe = screen.getByTitle( 'Goodreads' ) ) );

		expect( iframe ).toBeInTheDocument();
	} );

	test( 'preserves HTML-encoded separators in an existing widget link', async () => {
		const attributes = {
			...defaultAttributes,
			goodreadsId: 1176283,
			widgetId: 42,
			id: 'gr_custom_widget_42',
			link: 'https://www.goodreads.com/review/custom_widget/1176283.My%20Bookshelf?num_books=2&amp;shelf=read&amp;widget_id=42',
		};
		render( <GoodreadsEdit { ...{ ...defaultProps, attributes } } /> );
		const iframe = await screen.findByTitle( 'Goodreads' );
		const html = iframe.getAttribute( 'srcdoc' );

		expect( html ).toContain( 'href="https://www.goodreads.com/review/list/1176283?shelf=read"' );
		expect( html ).toContain( 'num_books=2&amp;shelf=read&amp;widget_id=42' );
		expect( html ).not.toContain( '&amp;amp;' );
		expect( setAttributes ).not.toHaveBeenCalled();
	} );

	test( 'allows retrying the same author link after an upstream failure', async () => {
		const user = userEvent.setup();
		const url = 'https://www.goodreads.com/author/show/3360355.Roxane_Gay';
		resolveGoodreadsId
			.mockResolvedValueOnce( { error: 'goodreads_unavailable' } )
			.mockResolvedValueOnce( { id: 1176283 } );
		render( <GoodreadsEdit { ...defaultProps } /> );

		await user.type( screen.getByLabelText( 'Goodreads profile URL or user ID' ), url );
		await user.click( screen.getByRole( 'button', { name: 'Embed' } ) );
		await expect(
			screen.findByText( /We couldn't retrieve this Goodreads profile\./ )
		).resolves.toBeInTheDocument();

		await user.click( await screen.findByRole( 'button', { name: 'Embed' } ) );
		await waitFor( () => {
			expect( setAttributes ).toHaveBeenCalledWith(
				expect.objectContaining( { goodreadsId: 1176283 } )
			);
		} );
		expect( resolveGoodreadsId.mock.calls ).toEqual( [ [ url ], [ url ] ] );
	} );

	test( 'uses the reader and selected shelf from a bookshelf URL', async () => {
		const user = userEvent.setup();
		resolveGoodreadsId.mockResolvedValue( { id: 1176283, shelf: 'currently-reading' } );
		render( <GoodreadsEdit { ...defaultProps } /> );
		await user.type(
			screen.getByLabelText( 'Goodreads profile URL or user ID' ),
			'https://www.goodreads.com/review/list/1176283?shelf=currently-reading'
		);
		await user.click( screen.getByRole( 'button', { name: 'Embed' } ) );
		await waitFor( () => {
			expect( setAttributes ).toHaveBeenCalledWith(
				expect.objectContaining( { goodreadsId: 1176283, shelfOption: 'currently-reading' } )
			);
		} );
	} );

	describe( 'does not load stored widget links that are not allowed', () => {
		test.each( [
			[ 'javascript scheme', 'javascript:void(0)' ],
			[ 'data scheme', 'data:text/javascript,void(0)' ],
			[ 'non-Goodreads https host', 'https://other.example.com/review/custom_widget/1.x' ],
			[
				'longer host with the same prefix',
				'https://goodreads.com.other.example.com/review/custom_widget/1.x',
			],
			[ 'not HTTPS', 'http://www.goodreads.com/review/custom_widget/1.x' ],
		] )( 'does not render the widget for %s', async ( _label, link ) => {
			const attributes = { ...defaultAttributes, goodreadsId: 1176283, widgetId: 42, link };
			render( <GoodreadsEdit { ...{ ...defaultProps, attributes } } /> );

			await expect(
				screen.findByPlaceholderText( 'Enter a Goodreads URL or user ID…' )
			).resolves.toBeInTheDocument();
			expect( screen.queryByTitle( 'Goodreads' ) ).not.toBeInTheDocument();
		} );
	} );
} );
