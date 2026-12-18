import path from 'node:path';
import { compile } from 'sass-embedded';

// jsdom omits Chromium/WebKit UA dimming for disabled inputs and placeholders; seed it at (0,0,0).
const UA_INPUT_DEFAULTS =
	':where(input:disabled){background-color:rgba(239,239,239,.3);color:rgb(84,84,84);opacity:.4;-webkit-text-fill-color:rgb(84,84,84)}' +
	':where(input)::placeholder{color:rgb(117,117,117);opacity:.54}';

describe( 'Subscriptions block view styles', () => {
	let styleEl;

	beforeAll( () => {
		const { css } = compile( path.resolve( __dirname, '..', 'view.scss' ) );
		styleEl = document.createElement( 'style' );
		styleEl.textContent = UA_INPUT_DEFAULTS + css;
		document.head.appendChild( styleEl );
	} );

	afterAll( () => {
		document.body.innerHTML = '';
		styleEl?.remove();
	} );

	test.each( [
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
		document.head.insertBefore( themeStyle, styleEl );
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
