const payload = '<img src="x" onerror="window.carouselXss=1">';

/**
 * Render a one-image gallery block, open it in the Carousel, and return the overlay.
 *
 * @param {object} options              - Gallery image settings.
 * @param {object} options.attributes   - Extra attributes for the gallery image.
 * @param {string} [options.figcaption] - Markup for a figcaption after the image.
 * @return {Element} The Carousel overlay.
 */
function openGallery( { attributes = {}, figcaption } ) {
	document.getElementById( 'content' ).innerHTML =
		`<figure class="wp-block-gallery has-nested-images" data-carousel-extra='{"blog_id":1}'>` +
		'<figure class="wp-block-image"><img src="https://example.com/a.jpg" data-attachment-id="5">' +
		( figcaption ? `<figcaption>${ figcaption }</figcaption>` : '' ) +
		'</figure></figure>';
	const img = document.querySelector( '#content img' );
	Object.entries( attributes ).forEach( ( [ name, value ] ) => img.setAttribute( name, value ) );
	img.click();

	return document.querySelector( '.jp-carousel-overlay' );
}

/**
 * List what in an element could run script: images, on* attributes and javascript: URLs.
 *
 * @param {Element} el - Element to check.
 * @return {string[]} Markup of the offending elements.
 */
function scriptableParts( el ) {
	return Array.from( el.querySelectorAll( '*' ) )
		.filter(
			node =>
				node.tagName === 'IMG' ||
				Array.from( node.attributes ).some(
					a => /^on/i.test( a.name ) || /^\s*javascript:/i.test( a.value )
				)
		)
		.map( node => node.outerHTML );
}

describe( 'Carousel', () => {
	beforeAll( () => {
		window.jetpackCarouselStrings = {
			display_exif: '1',
			display_comments: '0',
			single_image_gallery: '1',
			meta_data: [ 'camera' ],
			camera: 'Camera',
			download_original:
				'View full size <span class="photo-size">{0}<span class="photo-size-times">&times;</span>{1}</span>',
		};
		window.CSS = { supports: () => true };
		jest.spyOn( window, 'scrollTo' ).mockImplementation( () => {} );
		window.JetpackSwiper = class {
			constructor( selector, options ) {
				this.zoom = { scale: 1 };
				options.on.init.call( this );
			}
			on() {}
			enable() {}
			destroy() {}
		};

		document.body.innerHTML = `
			<div id="content"></div>
			<div class="jp-carousel-overlay" style="display: none;">
				<div class="jp-carousel-wrap"><div class="jp-carousel"></div></div>
				<div class="jp-carousel-close-hint"></div>
				<div class="jp-carousel-photo-caption"></div>
				<div class="jp-carousel-photo-title"></div>
				<div class="jp-carousel-info">
					<div class="jp-carousel-image-meta">
						<div class="jp-carousel-title-and-caption">
							<div class="jp-carousel-caption"></div>
							<div class="jp-carousel-photo-description"></div>
						</div>
						<a class="jp-carousel-image-download"><span class="jp-carousel-download-text"></span></a>
					</div>
				</div>
			</div>`;

		require( '../jetpack-carousel.js' );
	} );

	afterEach( () => {
		document.querySelector( '.jp-carousel-close-hint' ).click();
	} );

	it.each( [
		[ 'caption', { 'data-image-caption': payload + 'Caption' }, '.jp-carousel-photo-caption' ],
		[ 'caption', { 'data-image-caption': payload + 'Caption' }, '.jp-carousel-caption' ],
		[
			'description',
			{ 'data-image-description': payload + 'Description' },
			'.jp-carousel-photo-description',
		],
		[
			'link',
			{ 'data-image-caption': '<a href="javascript:window.carouselXss=1">Caption</a>' },
			'.jp-carousel-photo-caption',
		],
	] )( 'renders a %s from image data without script (%#)', ( _, attributes, selector ) => {
		const el = openGallery( { attributes } ).querySelector( selector );

		expect( el ).toHaveTextContent( /^(Caption|Description)$/ );
		expect( scriptableParts( el ) ).toEqual( [] );
	} );

	it( 'keeps a figcaption harmless after texturizing its quotes', () => {
		const caption = openGallery( {
			figcaption: '<img src="x" alt="a=” onerror=window.carouselXss=1 b=”"> Figcaption',
		} ).querySelector( '.jp-carousel-photo-caption' );

		expect( caption ).toHaveTextContent( 'Figcaption' );
		expect( scriptableParts( caption ) ).toEqual( [] );
	} );

	it( 'keeps formatting and safe links in a caption', () => {
		const caption = openGallery( {
			attributes: {
				'data-image-caption':
					'<p>A <strong>bold</strong> <a href="https://example.com/">link</a></p>',
			},
		} ).querySelector( '.jp-carousel-photo-caption' );

		expect( caption.innerHTML ).toBe(
			'<p>A <strong>bold</strong> <a href="https://example.com/">link</a></p>'
		);
	} );

	it( 'keeps the inline text colour the block editor saves in a caption', () => {
		const mark = openGallery( {
			figcaption:
				'<mark style="background-color:rgba(0, 0, 0, 0);color:#cf2e2e" class="has-inline-color">Red</mark>',
		} ).querySelector( '.jp-carousel-photo-caption mark' );

		expect( mark ).toHaveStyle( {
			color: 'rgb(207, 46, 46)',
			backgroundColor: 'rgba(0, 0, 0, 0)',
		} );
	} );

	it( 'renders EXIF values as text, decoding the entities WordPress saved', () => {
		const exif = openGallery( {
			attributes: { 'data-image-meta': JSON.stringify( { camera: 'Cam &amp; Lens' + payload } ) },
		} ).querySelector( '.jp-carousel-image-exif' );

		expect( exif ).toHaveTextContent( /^CameraCam & Lens$/ );
		expect( scriptableParts( exif ) ).toEqual( [] );
	} );

	it( 'leaves linked images alone in a gallery block that has Carousel off', () => {
		const image =
			'<figure class="wp-block-image"><a href="https://example.com/?attachment_id=5">' +
			'<img src="https://example.com/a.jpg" data-attachment-id="5" data-orig-file="https://example.com/a.jpg" data-permalink="https://example.com/?attachment_id=5">' +
			'</a></figure>';
		document.getElementById( 'content' ).innerHTML =
			`<div id="single">${ image }</div>` +
			`<figure id="skipped" class="wp-block-gallery has-nested-images">${ image }</figure>`;

		document.body.dispatchEvent( new Event( 'is.post-load' ) );

		expect( document.querySelector( '#single a' ) ).toHaveClass( 'single-image-gallery' );
		expect( document.querySelector( '#skipped a' ) ).not.toHaveClass( 'single-image-gallery' );
	} );

	it( 'ignores a non-numeric width in the download link', () => {
		const text = openGallery( { attributes: { width: payload } } ).querySelector(
			'.jp-carousel-download-text'
		);

		expect( scriptableParts( text ) ).toEqual( [] );
		expect( text ).not.toHaveTextContent( 'onerror' );
	} );
} );
