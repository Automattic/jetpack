import { join } from 'node:path';
import { compile } from 'sass-embedded';

// jsdom omits Chromium/WebKit UA dimming for disabled inputs and placeholders; seed it at (0,0,0).
const UA_INPUT_DEFAULTS =
	':where(input:disabled){background-color:rgba(239,239,239,.3);color:rgb(84,84,84);opacity:.4;-webkit-text-fill-color:rgb(84,84,84)}' +
	':where(input)::placeholder{color:rgb(117,117,117);opacity:.54}';

function mountSubmit( extraClasses = '', isLink = true ) {
	const wrapper = document.createElement( 'div' );
	// Distinct inherited value so explicit start/center rules must take effect.
	wrapper.style.textAlign = 'right';
	wrapper.className = [
		'wp-block-jetpack-subscriptions',
		'wp-block-jetpack-subscriptions__supports-newline',
		extraClasses,
	]
		.filter( Boolean )
		.join( ' ' );

	const submit = document.createElement( 'p' );
	submit.id = 'subscribe-submit';
	if ( isLink ) {
		submit.className = 'is-link';
		submit.appendChild( document.createElement( 'a' ) );
	}
	wrapper.appendChild( submit );
	document.body.appendChild( wrapper );

	return submit;
}

describe( 'Subscribe block view styles', () => {
	let style;

	beforeAll( () => {
		style = document.createElement( 'style' );
		style.textContent = UA_INPUT_DEFAULTS + compile( join( __dirname, '..', 'view.scss' ) ).css;
		document.head.appendChild( style );
	} );

	afterEach( () => {
		document.body.innerHTML = '';
	} );

	afterAll( () => {
		style.remove();
	} );

	it.each( [
		[ 'user-placed blocks', '', 'flex-start', 'start' ],
		[ 'post-end blocks', 'wp-block-jetpack-subscriptions__post-end', 'center', 'center' ],
	] )(
		'aligns the subscribed link for %s',
		( _label, extraClasses, expectedJustifyContent, expectedTextAlign ) => {
			const submit = mountSubmit( extraClasses );
			const submitStyle = window.getComputedStyle( submit );
			const linkStyle = window.getComputedStyle( submit.firstChild );

			expect( submitStyle.justifyContent ).toBe( expectedJustifyContent );
			expect( submitStyle.textAlign ).toBe( expectedTextAlign );
			expect( linkStyle.textAlign ).toBe( 'center' );
		}
	);

	it( 'keeps non-link submit wrappers centered', () => {
		const submit = mountSubmit( '', false );

		expect( window.getComputedStyle( submit ).justifyContent ).toBe( 'center' );
	} );

	it.each( [
		[ 'white-text section', '#fff', '', 'rgb(255, 255, 255)', 'rgb(0, 0, 0)' ],
		[
			'theme input override',
			'#000',
			'input { background-color: #111; color: #fff; }',
			'rgb(17, 17, 17)',
			'rgb(255, 255, 255)',
		],
	] )( '%s keeps email and placeholder readable', ( _label, parent, themeCss, bg, color ) => {
		const themeStyle = document.createElement( 'style' );
		themeStyle.textContent = themeCss;
		document.head.insertBefore( themeStyle, style );
		document.body.innerHTML = `<div style="color:${ parent }"><div class="wp-block-jetpack-subscriptions wp-block-jetpack-subscriptions__supports-newline"><form><input type="email" value="reader@example.com" placeholder="Type your email…" disabled /></form></div></div>`;

		try {
			const input = document.querySelector( 'input[type="email"]' );
			const styles = window.getComputedStyle( input );
			const placeholderStyles = window.getComputedStyle( input, '::placeholder' );

			expect( styles.backgroundColor ).toBe( bg );
			expect( styles.color ).toBe( color );
			expect( styles.opacity ).toBe( '1' );
			expect( styles.getPropertyValue( '-webkit-text-fill-color' ) ).toBe( color );
			expect( placeholderStyles.color ).toBe( color );
			expect( placeholderStyles.opacity ).toBe( '0.7' );
		} finally {
			themeStyle.remove();
		}
	} );
} );
