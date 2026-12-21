import createSwiper from '../create-swiper';

jest.mock( '../create-swiper', () => jest.fn( () => new Promise( () => {} ) ) );
jest.mock( '@wordpress/dom-ready', () => callback => callback() );

test( 'initializes slideshows in appended Blog Posts articles only once', async () => {
	const matchMedia = window.matchMedia;
	window.matchMedia = () => ( { matches: false } );
	document.body.innerHTML = `
		<div class="wp-block-newspack-blocks-homepage-articles has-more-button">
			<div data-posts></div>
		</div>`;

	try {
		require( '../view' );
		const posts = document.querySelector( '[data-posts]' );
		const article = document.createElement( 'article' );
		article.innerHTML = `
			<div class="wp-block-jetpack-slideshow">
				<div class="wp-block-jetpack-slideshow_container"></div>
			</div>`;
		const nextArticle = article.cloneNode( true );
		posts.append( article );
		await Promise.resolve();
		posts.append( article, nextArticle );
		await Promise.resolve();

		expect( createSwiper.mock.calls.map( ( [ container ] ) => container ) ).toEqual( [
			article.querySelector( '.wp-block-jetpack-slideshow_container' ),
			nextArticle.querySelector( '.wp-block-jetpack-slideshow_container' ),
		] );
	} finally {
		document.body.replaceChildren();
		window.matchMedia = matchMedia;
	}
} );
