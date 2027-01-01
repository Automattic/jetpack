import { act, render, screen } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import MediaBrowser from '../../media-browser';
import withMedia from '../with-media';

jest.mock( '@wordpress/api-fetch' );
jest.mock( '@wordpress/data', () => ( {
	...jest.requireActual( '@wordpress/data' ),
	withSelect: () => Component => props => (
		<Component { ...props } postId={ 1 } existingMedia={ [] } />
	),
} ) );
jest.mock( '../../media-service', () => ( { authenticateMediaSource: jest.fn() } ) );

let getMedia;
const Source = withMedia( 'openverse' )( props => {
	getMedia = props.getMedia;
	const nextPage = () => getMedia( '/list?search=test' );
	return <MediaBrowser { ...props } nextPage={ nextPage } className="test" />;
} );

const search = () => act( async () => getMedia( '/list?search=test', true ) );
const image = { ID: 'image-1', type: 'image', name: 'image-1.jpg', thumbnails: {} };
const meta = { account: {}, next_page: false };

describe( 'withMedia getMedia', () => {
	beforeEach( () => apiFetch.mockReset() );

	it.each( [
		[ 'null', { media: null, meta } ],
		[ 'missing', { meta } ],
	] )( 'shows an error and allows another search when media is %s', async ( _, response ) => {
		render(
			<Source
				externalSource={ { label: 'Openverse' } }
				onSelect={ jest.fn() }
				onClose={ jest.fn() }
			/>
		);

		apiFetch.mockResolvedValueOnce( response );
		await search();

		expect( screen.getByRole( 'dialog' ) ).toHaveTextContent( 'Internal server error' );

		apiFetch.mockResolvedValueOnce( { media: [ image ], meta } );
		await search();

		expect( screen.getAllByRole( 'option' ) ).toHaveLength( 1 );
		expect( screen.getByRole( 'dialog' ) ).not.toHaveTextContent( 'Internal server error' );
	} );

	it( 'keeps loaded results and stops paging when a later page has no media list', async () => {
		const originalObserver = window.IntersectionObserver;
		// The last item is always in view, so every new observer asks for the next page.
		window.IntersectionObserver = class {
			constructor( callback ) {
				this.callback = callback;
			}
			observe() {
				this.callback( [ { isIntersecting: true } ] );
			}
			unobserve() {}
			disconnect() {}
		};

		try {
			render(
				<Source
					externalSource={ { label: 'Openverse' } }
					onSelect={ jest.fn() }
					onClose={ jest.fn() }
				/>
			);

			apiFetch
				.mockResolvedValueOnce( { media: [ image ], meta: { account: {}, next_page: 'page-2' } } )
				.mockResolvedValueOnce( { media: null, meta } )
				.mockResolvedValue( { media: [], meta } );
			await search();

			expect( apiFetch ).toHaveBeenCalledTimes( 2 );
			expect( screen.getAllByRole( 'option' ) ).toHaveLength( 1 );
			expect( screen.getByRole( 'dialog' ) ).toHaveTextContent( 'Internal server error' );
		} finally {
			window.IntersectionObserver = originalObserver;
		}
	} );
} );
