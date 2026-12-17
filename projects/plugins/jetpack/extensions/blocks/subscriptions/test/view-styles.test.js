import path from 'node:path';
import { compile } from 'sass-embedded';

// jsdom omits Chromium/WebKit UA dimming for disabled inputs and placeholders; seed it at (0,0,0).
const UA_INPUT_DEFAULTS = `
	:where(input:disabled) {
		background-color: rgba(239, 239, 239, 0.3);
		color: rgb(84, 84, 84);
		opacity: 0.4;
		-webkit-text-fill-color: rgb(84, 84, 84);
	}
	:where(input)::placeholder {
		color: rgb(117, 117, 117);
		opacity: 0.54;
	}
`;

function mountSubscribeBlock( { parentColor = '#fff', disabled = true } = {} ) {
	document.body.innerHTML = `
		<div style="color: ${ parentColor }">
			<div class="wp-block-jetpack-subscriptions wp-block-jetpack-subscriptions__supports-newline">
				<div class="wp-block-jetpack-subscriptions__container is-not-subscriber">
					<form>
						<div class="wp-block-jetpack-subscriptions__form-elements">
							<p id="subscribe-email">
								<input type="email" value="${ disabled ? 'reader@example.com' : '' }" placeholder="Type your email…" ${ disabled ? 'disabled' : '' } />
							</p>
						</div>
					</form>
				</div>
			</div>
		</div>
	`;

	return document.querySelector( 'input[type="email"]' );
}

describe( 'Subscriptions block view styles', () => {
	let uaStyleEl;
	let styleEl;

	beforeAll( () => {
		uaStyleEl = document.createElement( 'style' );
		uaStyleEl.textContent = UA_INPUT_DEFAULTS;
		document.head.appendChild( uaStyleEl );

		const { css } = compile( path.resolve( __dirname, '..', 'view.scss' ) );
		styleEl = document.createElement( 'style' );
		styleEl.textContent = css;
		document.head.appendChild( styleEl );
	} );

	afterEach( () => {
		document.body.innerHTML = '';
	} );

	afterAll( () => {
		uaStyleEl?.remove();
		styleEl?.remove();
	} );

	test( 'keeps disabled prefilled email readable inside white-text sections', () => {
		const input = mountSubscribeBlock();
		const styles = window.getComputedStyle( input );

		expect( styles.backgroundColor ).toBe( 'rgb(255, 255, 255)' );
		expect( styles.color ).toBe( 'rgb(0, 0, 0)' );
		expect( styles.opacity ).toBe( '1' );
		expect( styles.getPropertyValue( '-webkit-text-fill-color' ) ).toBe( 'rgb(0, 0, 0)' );
	} );

	test( 'keeps email placeholder readable against the input color', () => {
		const input = mountSubscribeBlock( { disabled: false } );
		const placeholderStyles = window.getComputedStyle( input, '::placeholder' );

		expect( placeholderStyles.color ).toBe( 'rgb(0, 0, 0)' );
		expect( placeholderStyles.opacity ).toBe( '0.7' );
	} );

	test( 'lets a theme input rule override the default email field colors', () => {
		const themeStyle = document.createElement( 'style' );
		themeStyle.textContent = 'input { background-color: #111; color: #fff; }';
		document.head.insertBefore( themeStyle, styleEl );

		try {
			const input = mountSubscribeBlock( { parentColor: '#000' } );
			const styles = window.getComputedStyle( input );
			const placeholderStyles = window.getComputedStyle( input, '::placeholder' );

			expect( styles.backgroundColor ).toBe( 'rgb(17, 17, 17)' );
			expect( styles.color ).toBe( 'rgb(255, 255, 255)' );
			expect( placeholderStyles.color ).toBe( 'rgb(255, 255, 255)' );
		} finally {
			themeStyle.remove();
		}
	} );
} );
