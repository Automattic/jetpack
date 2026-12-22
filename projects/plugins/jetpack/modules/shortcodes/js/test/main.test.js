import jQuery from 'jquery';

/**
 * Start a presentation with the real jmpress and main.js.
 *
 * @param {string}   slides      - Markup for the slides.
 * @param {string}   after       - Markup to add after the presentation.
 * @param {Function} beforeStart - Runs before the presentation starts.
 * @return {object} jQuery object for the presentation.
 */
function startPresentation( slides, after = '', beforeStart = () => {} ) {
	document.body.innerHTML = `<section class="presentation-wrapper"><div class="presentation">
		<div class="nav-arrow-left"></div><div class="nav-arrow-right"></div>
		${ slides }
	</div></section>${ after }`;
	beforeStart();
	window.dispatchEvent( new Event( 'DOMContentLoaded' ) );

	return jQuery( '.presentation' );
}

/**
 * Encode a value for a double-quoted attribute.
 *
 * @param {object} value - Value to encode as JSON.
 * @return {string} Attribute value.
 */
function attribute( value ) {
	return JSON.stringify( value )
		.replace( /&/g, '&amp;' )
		.replace( /"/g, '&quot;' )
		.replace( /</g, '&lt;' );
}

const substeps = attribute( {
	list: [ [ { substep: { element: '<b>', info: { doClass: 'one' } } } ] ],
} );

describe( 'Presentation shortcode', () => {
	let load;
	let ajax;
	let parseHTML;

	beforeAll( () => {
		window.jQuery = jQuery;
		window.scrollTo = () => {};
		require( 'jmpress' );
		require( '../main.js' );
	} );

	beforeEach( () => {
		jest.useFakeTimers();
		load = jest.spyOn( jQuery.fn, 'load' ).mockReturnThis();
		ajax = jest.spyOn( jQuery, 'ajax' ).mockReturnValue( jQuery.Deferred() );
		parseHTML = jest.spyOn( jQuery, 'parseHTML' );
	} );

	afterEach( () => {
		jest.clearAllTimers();
		jest.useRealTimers();
		load.mockRestore();
		ajax.mockRestore();
		parseHTML.mockRestore();
		document.body.innerHTML = '';
	} );

	it.each( [
		[ 'href', '<a class="step" href="/other/">One</a>' ],
		[ 'data-src', '<div class="step" data-src="/other/">One</div>' ],
		[
			'template settings',
			`<div class="step" data-_template_="${ attribute( { src: '/other/' } ) }">One</div>`,
		],
		[
			'applied template settings',
			`<div class="step" data-_applied_template_="${ attribute( { src: '/other/' } ) }">One</div>`,
		],
		[
			'a nested step',
			'<div class="step">One<p><a class="other step" href="/other/">Two</a></p></div>',
			'Two',
		],
	] )( 'only shows content from the page with %s', ( name, step, expected = 'Last' ) => {
		const presentation = startPresentation( step + '<div class="step">Last</div>' );
		for ( const action of [ 'next', 'next', 'prev', 'reselect' ] ) {
			presentation.jmpress( action );
			jest.advanceTimersByTime( 2000 );
		}

		expect( presentation.jmpress( 'active' ).text() ).toBe( expected );
		expect( load ).not.toHaveBeenCalled();
		expect( ajax ).not.toHaveBeenCalled();
	} );

	it.each( [ 'next', 'delegate' ] )( 'only uses steps as a target for data-%s', name => {
		const data = attribute( { src: '/other/', scale: 1, scaleZ: 1 } );
		const presentation = startPresentation(
			`<div id="one" class="step" data-${ name }="#target">One</div><div id="two" class="step">Two</div>`,
			`<div id="target" data-step-data="${ data }">Target</div>`
		);
		presentation.jmpress( 'next' );
		jest.advanceTimersByTime( 2000 );

		expect( load ).not.toHaveBeenCalled();
		expect( presentation.jmpress( 'active' ).attr( 'id' ) ).toBe( 'two' );
	} );

	it.each( [
		[ 'data-next', `data-next="&lt;b title=':first'&gt;"` ],
		[ 'data-prev', `data-prev="&lt;b title=':first'&gt;"` ],
		[ 'data-delegate', `data-delegate="&lt;b title=':first'&gt;"` ],
		[ 'an invalid selector', 'data-next="[" data-prev="["' ],
		[ 'template settings', `data-_template_="${ attribute( { next: "<b title=':first'>" } ) }"` ],
		[ 'substep data', `data-substeps-data="${ substeps }"` ],
		[ 'substep data jQuery already read', `data-substeps-data="${ substeps }"`, true ],
	] )( 'does not read %s as markup', ( name, attributes, readDataFirst = false ) => {
		const presentation = startPresentation(
			`<div id="one" class="step" ${ attributes }>One</div><div id="two" class="step">Two</div>`,
			'',
			readDataFirst ? () => jQuery( '.step' ).data() : undefined
		);
		const active = [];
		for ( const action of [ 'reselect', 'next', 'prev', 'prev' ] ) {
			presentation.jmpress( action );
			jest.advanceTimersByTime( 2000 );
			active.push( presentation.jmpress( 'active' ).attr( 'id' ) );
		}

		expect( active ).toEqual( [ 'one', 'two', 'one', 'two' ] );
		expect(
			parseHTML.mock.calls.filter( ( [ html ] ) => String( html ).includes( '<b' ) )
		).toEqual( [] );
	} );

	it.each( [
		[ 'on a step', 'step', false ],
		[ 'on a fadebullets step jQuery already read', 'step fadebullets', true ],
	] )( 'only keeps plain selectors in data-jmpress %s', ( name, className, readDataFirst ) => {
		startPresentation(
			`<div class="${ className }"><ul>
				<li id="one" data-jmpress="fade">One</li>
				<li id="two" data-jmpress="fade after #one">Two</li>
				<li id="three" data-jmpress="fade after &lt;b title=':first'&gt;">Three</li>
			</ul></div>`,
			'',
			readDataFirst ? () => jQuery( 'li' ).each( ( i, li ) => jQuery( li ).data() ) : undefined
		);

		expect( jQuery( 'li.will-fade' ) ).toHaveLength( 3 - ( readDataFirst ? 0 : 1 ) );
		expect(
			parseHTML.mock.calls.filter( ( [ html ] ) => String( html ).includes( '<b' ) )
		).toEqual( [] );
	} );

	it.each( [
		[ 'data-next', 'next', 'three', 'id="one" data-next="#three"', 'id="two"' ],
		[ 'data-prev', 'prev', 'two', 'id="one" data-prev="#two"', 'id="two"' ],
		[ 'data-delegate', 'next', 'three', 'id="one"', 'id="two" data-delegate="#three"' ],
	] )( 'follows %s to another step', ( name, action, expected, one, two ) => {
		const presentation = startPresentation(
			`<div class="step" ${ one }>One</div><div class="step" ${ two }>Two</div><div id="three" class="step">Three</div>`
		);

		presentation.jmpress( action );
		expect( presentation.jmpress( 'active' ).attr( 'id' ) ).toBe( expected );
	} );

	it( 'follows data-next to a step jmpress names', () => {
		const presentation = startPresentation(
			'<div class="step" data-next="#step-3">One</div><div class="step">Two</div><div class="step">Three</div>'
		);

		presentation.jmpress( 'next' );
		expect( presentation.jmpress( 'active' ).text() ).toBe( 'Three' );
	} );

	it( 'moves between slides and leaves links inside them alone', () => {
		const presentation = startPresentation(
			'<div id="one" class="step"><a href="/page/">Link</a></div><div id="two" class="step">Two</div>'
		);

		expect( presentation.jmpress( 'active' ).attr( 'id' ) ).toBe( 'one' );
		jQuery( '.nav-arrow-right' ).trigger( 'click' );
		expect( presentation.jmpress( 'active' ).attr( 'id' ) ).toBe( 'two' );
		expect( jQuery( '#one a' ).attr( 'href' ) ).toBe( '/page/' );
	} );
} );
