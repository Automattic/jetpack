import path from 'node:path';
import { compile } from 'sass-embedded';

function mountSubscribeBlock( { parentColor = '#fff' } = {} ) {
	document.body.innerHTML = `
		<div style="color: ${ parentColor }">
			<div class="wp-block-jetpack-subscriptions wp-block-jetpack-subscriptions__supports-newline">
				<div class="wp-block-jetpack-subscriptions__container is-not-subscriber">
					<form>
						<div class="wp-block-jetpack-subscriptions__form-elements">
							<p id="subscribe-email">
								<input type="email" value="reader@example.com" disabled />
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
	let styleEl;

	beforeAll( () => {
		const { css } = compile( path.resolve( __dirname, '..', 'view.scss' ) );
		styleEl = document.createElement( 'style' );
		styleEl.textContent = css;
		document.head.appendChild( styleEl );
	} );

	afterEach( () => {
		document.body.innerHTML = '';
	} );

	afterAll( () => {
		styleEl?.remove();
	} );

	test( 'keeps disabled prefilled email readable inside white-text sections', () => {
		const input = mountSubscribeBlock();
		const styles = window.getComputedStyle( input );

		expect( styles.opacity ).toBe( '1' );
		expect( styles.color ).not.toBe( 'rgb(255, 255, 255)' );
	} );

	test( 'lets a theme input rule override the default email field colors', () => {
		const themeStyle = document.createElement( 'style' );
		themeStyle.textContent = 'input { background-color: #111; color: #fff; }';
		document.head.insertBefore( themeStyle, styleEl );

		try {
			const input = mountSubscribeBlock( { parentColor: '#000' } );
			const styles = window.getComputedStyle( input );

			expect( styles.backgroundColor ).toBe( 'rgb(17, 17, 17)' );
			expect( styles.color ).toBe( 'rgb(255, 255, 255)' );
			expect( styles.opacity ).toBe( '1' );
		} finally {
			themeStyle.remove();
		}
	} );
} );
