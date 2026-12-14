import jQuery from 'jquery';

describe( 'Recipe shortcode', () => {
	beforeAll( () => {
		window.jQuery = jQuery;
		document.queryCommandSupported = () => false;

		// WordPress gets this shorthand from jQuery Migrate.
		jQuery.fn.load = function ( callback ) {
			return this.on( 'load', callback );
		};

		require( 'print-this' );
		require( '../recipes.js' );
	} );

	beforeEach( () => {
		jest.useFakeTimers();
		document.body.innerHTML =
			'<div class="jetpack-recipe"><p>Mix well.</p><span class="jetpack-recipe-print"><a href="#">Print</a></span></div>';
		window.dispatchEvent( new Event( 'load' ) );
	} );

	afterEach( () => {
		jest.clearAllTimers();
		jest.useRealTimers();
		document.body.innerHTML = '';
		delete window.jetpack_recipes_vars;
	} );

	it.each( [
		'Mac & cheese | Site',
		'Mac &amp; cheese | Site',
		'"Best" pancakes, \'ever\' | Site',
		'2 < 3 | Site',
		'Crêpes と お好み焼き | Site',
		'',
	] )( 'prints the recipe with the title "%s"', title => {
		window.jetpack_recipes_vars = { pageTitle: title, loadCSS: '/print.css' };
		jQuery( '.jetpack-recipe-print a' ).trigger( 'click' );
		jest.advanceTimersByTime( 500 );

		const printed = document.querySelector( 'iframe' ).contentDocument;

		expect( printed.title ).toBe( title );
		expect( printed.querySelector( 'link[href="/print.css"]' ) ).not.toBeNull();
		expect( printed.querySelector( '.jetpack-recipe' ).innerHTML ).toContain( 'Mix well.' );
	} );
} );
