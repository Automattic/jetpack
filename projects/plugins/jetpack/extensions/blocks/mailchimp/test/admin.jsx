import { render, screen, act } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { speak } from '@wordpress/a11y';
import apiFetch from '@wordpress/api-fetch';
import { applyFilters } from '@wordpress/hooks';
import '../admin';

jest.mock( '@wordpress/a11y' );
jest.mock( '@wordpress/api-fetch' );

const MailchimpSettings = applyFilters(
	'jetpack.externalConnections.extraSettings',
	null,
	'mailchimp'
);

describe( 'Mailchimp audience setting', () => {
	test( 'saves every choice, locks the dropdown while saving, and restores the previous choice on failure', async () => {
		let rejectSave;
		apiFetch.mockImplementation( ( { method, data } ) => {
			if ( method === 'GET' ) {
				return Promise.resolve( {
					follower_list_id: 'a',
					audiences: [
						{ id: 'a', name: 'Audience A' },
						{ id: 'b', name: 'Audience B' },
					],
				} );
			}
			if ( data.follower_list_id === 'none' ) {
				return Promise.resolve( {} );
			}
			return new Promise( ( resolve, reject ) => ( rejectSave = reject ) );
		} );
		const user = userEvent.setup();
		render(
			<form>
				<MailchimpSettings isConnected />
			</form>
		);
		const select = await screen.findByRole( 'combobox' );
		await expect(
			screen.findByRole( 'option', { name: 'Audience A' } )
		).resolves.toBeInTheDocument();

		await user.selectOptions( select, 'none' );
		await expect( screen.findByText( 'Saved.' ) ).resolves.toBeInTheDocument();
		await user.selectOptions( select, 'b' );

		expect( select ).toBeDisabled();
		expect( new FormData( select.form ).get( 'jetpack-mailchimp-audience' ) ).toBe( 'b' );

		await act( async () => rejectSave( { message: 'Rejected by Mailchimp.' } ) );

		expect( select ).toHaveValue( 'none' );
		expect( select ).toBeEnabled();
		expect( screen.getByText( 'Rejected by Mailchimp.' ) ).toBeInTheDocument();
		expect( speak ).toHaveBeenCalledWith( 'Rejected by Mailchimp.', 'assertive' );
	} );

	test( 'warns while block sign-ups are failing, until an audience is saved', async () => {
		apiFetch.mockImplementation( ( { method } ) =>
			Promise.resolve(
				method === 'GET'
					? {
							follower_list_id: 'a',
							audiences: [ { id: 'a', name: 'Audience A' } ],
							subscribe_failure: {
								code: 'api_key_invalid',
								message: 'Your API key may be invalid.',
								first_seen: 1764770000,
								last_seen: 1764770000,
							},
						}
					: {}
			)
		);
		const user = userEvent.setup();
		render( <MailchimpSettings isConnected /> );

		await expect(
			screen.findByText( /Visitors can't sign up through your Mailchimp blocks/ )
		).resolves.toBeInTheDocument();
		expect( screen.getByText( 'Error: Your API key may be invalid.' ) ).toBeInTheDocument();

		await user.selectOptions( await screen.findByRole( 'combobox' ), 'none' );

		await expect( screen.findByText( 'Saved.' ) ).resolves.toBeInTheDocument();
		expect(
			screen.queryByText( /Visitors can't sign up through your Mailchimp blocks/ )
		).not.toBeInTheDocument();
	} );
} );
