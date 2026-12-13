import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

const GENERIC_ERROR = 'Whoops! There was an error and we couldn’t process your subscription.';

let xhrResponse;

class FakeXMLHttpRequest {
	open() {}
	send() {
		this.status = xhrResponse.status;
		this.responseText = JSON.stringify( xhrResponse.body );
		setTimeout( () => this.onload() );
	}
}

const renderBlock = () => {
	document.body.innerHTML = `
		<div class="wp-block-jetpack-mailchimp" data-blog-id="123">
			<form>
				<input type="email" name="email" aria-label="Email" />
				<button type="submit">Join</button>
			</form>
			<div class="wp-block-jetpack-mailchimp_notification wp-block-jetpack-mailchimp_processing">Processing…</div>
			<div class="wp-block-jetpack-mailchimp_notification wp-block-jetpack-mailchimp_success">Success!</div>
			<div class="wp-block-jetpack-mailchimp_notification wp-block-jetpack-mailchimp_error" role="alert">${ GENERIC_ERROR }</div>
		</div>`;
	jest.isolateModules( () => require( '../view' ) );
};

const signUp = async () => {
	const user = userEvent.setup();
	await user.type( screen.getByRole( 'textbox', { name: 'Email' } ), 'visitor@example.org' );
	await user.click( screen.getByRole( 'button', { name: 'Join' } ) );
};

describe( 'Mailchimp block sign-up', () => {
	beforeEach( () => {
		global.XMLHttpRequest = FakeXMLHttpRequest;
	} );

	test( 'shows the message the server gives for an error the visitor can fix', async () => {
		xhrResponse = {
			status: 200,
			body: { error: 'invalid_resource', message: 'Please enter a valid email address.' },
		};
		renderBlock();

		await signUp();

		const alert = screen.getByRole( 'alert' );
		await waitFor( () => expect( alert ).toHaveClass( 'is-visible' ) );
		expect( alert ).toHaveTextContent( 'Please enter a valid email address.' );
	} );

	test( 'shows the block’s own error message when the server gives none', async () => {
		xhrResponse = { status: 200, body: { error: 'api_key_invalid' } };
		renderBlock();

		await signUp();

		const alert = screen.getByRole( 'alert' );
		await waitFor( () => expect( alert ).toHaveClass( 'is-visible' ) );
		expect( alert ).toHaveTextContent( GENERIC_ERROR );
	} );
} );
