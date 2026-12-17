import { join } from 'node:path';
import { compile } from 'sass-embedded';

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
		style.textContent = compile( join( __dirname, '..', 'view.scss' ) ).css;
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
} );
