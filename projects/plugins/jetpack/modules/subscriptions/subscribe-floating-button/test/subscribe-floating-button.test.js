const tracks = { blog_id: 1 };

const loadButton = () => {
	document.body.innerHTML = `
		<div class="jetpack-subscribe-floating-button">
			<form><button type="submit">Subscribe</button></form>
		</div>
	`;
	global.JetpackSubscribeFloatingButton = { form: 'floating_button', rules: { terms: [] }, tracks };
	jest.isolateModules( () => {
		require( '../../subscribe-form-rules.js' );
		require( '../subscribe-floating-button.js' );
	} );
};

const recorded = name => ( {
	...tracks,
	form: 'floating_button',
	source: 'subscribe-floating-button',
	name,
} );

describe( 'Subscribe floating button', () => {
	beforeEach( () => {
		window._tkq = [];
	} );

	it( 'records a click, then a subscribe once the Subscribe block opens its next step', () => {
		loadButton();
		const button = document.querySelector( 'button' );
		button.addEventListener( 'click', event => event.preventDefault() );
		button.click();
		document.querySelector( 'form' ).dispatchEvent( new Event( 'subscription-modal-loaded' ) );

		expect( window._tkq.map( ( [ , name, properties ] ) => ( { ...properties, name } ) ) ).toEqual(
			[
				recorded( 'jetpack_subscribe_form_clicked' ),
				recorded( 'jetpack_subscribe_form_subscribed' ),
			]
		);
	} );
} );
