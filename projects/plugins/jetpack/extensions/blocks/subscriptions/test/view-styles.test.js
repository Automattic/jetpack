import { join } from 'node:path';
import { compile } from 'sass-embedded';

const viewScssPath = join( __dirname, '..', 'view.scss' );

/**
 * Mounts the Subscribe block wrapper and submit element matching subscriptions.php markup.
 *
 * @param {string[]} wrapperClasses - Extra classes on the block wrapper alongside the base classes.
 * @param {boolean}  isLink         - Whether to render the subscribed link state or the form submit state.
 * @return {{ submit: HTMLParagraphElement, control: HTMLElement }} The rendered submit wrapper and inner control.
 */
function mountSubscribeSubmit( wrapperClasses, isLink ) {
	const wrapper = document.createElement( 'div' );
	// Use a distinct inherited value so explicit start/center rules must take effect.
	wrapper.style.textAlign = 'right';
	wrapper.className = [
		'wp-block-jetpack-subscriptions',
		'wp-block-jetpack-subscriptions__supports-newline',
		...wrapperClasses,
	].join( ' ' );

	const container = document.createElement( 'div' );
	container.className = isLink
		? 'wp-block-jetpack-subscriptions__container'
		: 'wp-block-jetpack-subscriptions__container is-not-subscriber';

	const submit = document.createElement( 'p' );
	submit.id = 'subscribe-submit';

	let control;
	if ( isLink ) {
		submit.className = 'is-link';
		const link = document.createElement( 'a' );
		link.href = 'https://wordpress.com/reader/site/subscription/1';
		link.className = 'wp-block-button__link';
		link.textContent = 'Subscribed';
		control = link;
		submit.appendChild( control );
		container.appendChild( submit );
	} else {
		const form = document.createElement( 'form' );
		const formElements = document.createElement( 'div' );
		formElements.className = 'wp-block-jetpack-subscriptions__form-elements';
		const button = document.createElement( 'button' );
		button.type = 'submit';
		button.textContent = 'Subscribe';
		control = button;
		submit.appendChild( control );
		formElements.appendChild( submit );
		form.appendChild( formElements );
		container.appendChild( form );
	}

	wrapper.appendChild( container );
	document.body.appendChild( wrapper );

	return { submit, control };
}

describe( 'Subscribe block view styles', () => {
	let style;

	beforeAll( () => {
		style = document.createElement( 'style' );
		style.textContent = compile( viewScssPath ).css;
		document.head.appendChild( style );
	} );

	afterEach( () => {
		document.body.innerHTML = '';
	} );

	afterAll( () => {
		style.remove();
	} );

	it.each( [
		{
			label: 'user-placed blocks',
			wrapperClasses: [],
			expectedJustifyContent: 'flex-start',
			expectedSubmitTextAlign: 'start',
		},
		{
			label: 'post-end blocks',
			wrapperClasses: [ 'wp-block-jetpack-subscriptions__post-end' ],
			expectedJustifyContent: 'center',
			expectedSubmitTextAlign: 'center',
		},
	] )(
		'aligns the subscribed link in inline layout for $label',
		( { wrapperClasses, expectedJustifyContent, expectedSubmitTextAlign } ) => {
			const { submit, control } = mountSubscribeSubmit( wrapperClasses, true );
			const submitStyle = window.getComputedStyle( submit );
			const linkStyle = window.getComputedStyle( control );

			expect( submitStyle.display ).toBe( 'flex' );
			expect( submitStyle.justifyContent ).toBe( expectedJustifyContent );
			expect( submitStyle.textAlign ).toBe( expectedSubmitTextAlign );
			expect( linkStyle.textAlign ).toBe( 'center' );
		}
	);

	it.each( [
		{
			label: 'user-placed blocks',
			wrapperClasses: [ 'wp-block-jetpack-subscriptions__use-newline' ],
			expectedSubmitTextAlign: 'start',
		},
		{
			label: 'post-end blocks',
			wrapperClasses: [
				'wp-block-jetpack-subscriptions__use-newline',
				'wp-block-jetpack-subscriptions__post-end',
			],
			expectedSubmitTextAlign: 'center',
		},
	] )(
		'aligns the subscribed link in newline layout for $label',
		( { wrapperClasses, expectedSubmitTextAlign } ) => {
			const { submit, control } = mountSubscribeSubmit( wrapperClasses, true );
			const submitStyle = window.getComputedStyle( submit );
			const linkStyle = window.getComputedStyle( control );

			expect( submitStyle.display ).toBe( 'block' );
			expect( submitStyle.textAlign ).toBe( expectedSubmitTextAlign );
			expect( linkStyle.textAlign ).toBe( 'center' );
		}
	);

	it( 'keeps non-link submit wrappers centered in inline layout', () => {
		const { submit } = mountSubscribeSubmit( [], false );
		const submitStyle = window.getComputedStyle( submit );

		expect( submitStyle.display ).toBe( 'flex' );
		expect( submitStyle.justifyContent ).toBe( 'center' );
	} );
} );
