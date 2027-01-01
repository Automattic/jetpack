/* eslint-disable testing-library/prefer-user-event -- user-event is not a dependency of this package. */
const mockCreateNotice = jest.fn();
jest.mock( '@wordpress/data', () => ( {
	...jest.requireActual( '@wordpress/data' ),
	useDispatch: () => ( { createNotice: mockCreateNotice } ),
} ) );

jest.mock( '../src/settings/api', () => ( {
	fetchReplyToStatus: jest.fn(),
	sendReplyToConfirmation: jest.fn(),
	cancelReplyToConfirmation: jest.fn(),
} ) );

jest.mock( '@automattic/jetpack-script-data', () => ( {
	getSiteData: jest.fn( () => ( { suffix: 'example.com' } ) ),
	isWpcomPlatformSite: jest.fn( () => true ),
} ) );

jest.mock( '../src/settings/script-data', () => ( {
	getNewsletterScriptData: jest.fn(),
} ) );

import { getSiteData, isWpcomPlatformSite } from '@automattic/jetpack-script-data';
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react';
import {
	cancelReplyToConfirmation,
	fetchReplyToStatus,
	sendReplyToConfirmation,
} from '../src/settings/api';
import { getNewsletterScriptData } from '../src/settings/script-data';
import { EmailReplyToSettingsSection } from '../src/settings/sections/email-reply-to-settings-section';
import type { NewsletterSettings, ReplyToOption, ReplyToStatus } from '../src/settings/types';

const CUSTOM_LABEL = 'Replies will be sent to another email address';
const SEND_LABEL = 'Send confirmation email';

/**
 * Build a reply-to status response.
 *
 * @param overrides - Fields to override.
 * @return The status.
 */
function makeStatus( overrides: Partial< ReplyToStatus > = {} ): ReplyToStatus {
	return { reply_to: 'comment', email: '', pending: null, nudge: null, ...overrides };
}

/**
 * Render the section with the flag on and the given status, and wait for the status to load.
 *
 * @param saved  - The saved reply-to option.
 * @param status - The status the API returns.
 * @return The onChange spy.
 */
async function mountSection( saved: ReplyToOption, status: ReplyToStatus = makeStatus() ) {
	( fetchReplyToStatus as jest.Mock ).mockResolvedValue( status );
	const onChange = jest.fn();
	render(
		<EmailReplyToSettingsSection
			data={ { jetpack_subscriptions_reply_to: saved } as NewsletterSettings }
			onChange={ onChange }
			isNewsletterEnabled
		/>
	);
	await waitFor( () => expect( fetchReplyToStatus ).toHaveBeenCalled() );
	await act( () => ( fetchReplyToStatus as jest.Mock ).mock.results[ 0 ].value );
	// When the email field shows, wait until it holds the status's address, so the status has been applied.
	const expected = status.pending?.email || status.email;
	if ( expected && ( saved === 'custom' || status.pending ) ) {
		await expect( screen.findByDisplayValue( expected ) ).resolves.toBeInTheDocument();
	}
	return onChange;
}

describe( 'EmailReplyToSettingsSection', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		( isWpcomPlatformSite as jest.Mock ).mockReturnValue( true );
		( getSiteData as jest.Mock ).mockReturnValue( { suffix: 'example.com' } );
		( getNewsletterScriptData as jest.Mock ).mockReturnValue( { customReplyToEnabled: true } );
		window.history.replaceState( null, '', '/wp-admin/admin.php?page=jetpack-newsletter' );
	} );

	it( 'hides the custom option and skips the status request while the flag is off', () => {
		( getNewsletterScriptData as jest.Mock ).mockReturnValue( { customReplyToEnabled: false } );
		render(
			<EmailReplyToSettingsSection
				data={ { jetpack_subscriptions_reply_to: 'comment' } as NewsletterSettings }
				onChange={ jest.fn() }
				isNewsletterEnabled
			/>
		);

		expect( screen.queryByRole( 'radio', { name: CUSTOM_LABEL } ) ).not.toBeInTheDocument();
		expect( screen.getByRole( 'radio', { name: 'Replies are not allowed' } ) ).toBeInTheDocument();
		expect( fetchReplyToStatus ).not.toHaveBeenCalled();
	} );

	it( 'saves a built-in option immediately', async () => {
		const onChange = await mountSection( 'comment' );

		fireEvent.click( screen.getByRole( 'radio', { name: 'Replies are not allowed' } ) );

		expect( onChange ).toHaveBeenCalledWith( { jetpack_subscriptions_reply_to: 'no-reply' } );
	} );

	it( 'enables sending only for a valid new address, then shows the pending notice', async () => {
		const onChange = await mountSection( 'author' );
		fireEvent.click( screen.getByRole( 'radio', { name: CUSTOM_LABEL } ) );
		const input = screen.getByRole( 'textbox', { name: 'Reply-to email address' } );
		const send = screen.getByRole( 'button', { name: SEND_LABEL } );

		fireEvent.change( input, { target: { value: "o'brien@example.com" } } );
		expect( send ).toHaveAttribute( 'aria-disabled', 'true' );
		fireEvent.change( input, { target: { value: 'josé@example.com' } } );
		expect( send ).toHaveAttribute( 'aria-disabled', 'true' );

		( sendReplyToConfirmation as jest.Mock ).mockResolvedValue(
			makeStatus( {
				reply_to: 'author',
				pending: { email: 'hello@example.com', expires_at: '', resend_available_at: null },
			} )
		);
		fireEvent.change( input, { target: { value: 'hello@example.com' } } );
		fireEvent.click( send );

		expect( sendReplyToConfirmation ).toHaveBeenCalledWith( 'hello@example.com' );
		await expect(
			screen.findByText( 'Confirm this address to start getting replies' )
		).resolves.toBeInTheDocument();
		expect(
			screen.getByText( /Until you click it, replies go to the post author\./ )
		).toBeInTheDocument();
		expect( onChange ).not.toHaveBeenCalled();
	} );

	it.each( [
		[ 'comment', 'replies are posted as public comments' ],
		[ 'no-reply', 'replies stay turned off' ],
		[ 'custom', 'replies go to old@example.com' ],
	] as const )( 'tells a %s site where replies go while pending', async ( saved, fallback ) => {
		await mountSection(
			saved,
			makeStatus( {
				reply_to: saved,
				email: 'custom' === saved ? 'old@example.com' : '',
				pending: { email: 'new@example.com', expires_at: '', resend_available_at: null },
			} )
		);

		await expect(
			screen.findByText( new RegExp( `Until you click it, ${ fallback }\\.` ) )
		).resolves.toBeInTheDocument();
		expect( screen.getByRole( 'radio', { name: CUSTOM_LABEL } ) ).toBeChecked();
	} );

	it( 'says replies aren’t delivered while pending on a custom address the site never stored', async () => {
		await mountSection(
			'custom',
			makeStatus( {
				reply_to: 'custom',
				email: 'old@example.com',
				site_email: '',
				pending: { email: 'new@example.com', expires_at: '', resend_available_at: null },
			} )
		);

		await expect(
			screen.findByText( /Until you click it, replies aren’t delivered\./ )
		).resolves.toBeInTheDocument();
	} );

	it( 'turns a confirmed address back on without a new confirmation', async () => {
		const onChange = await mountSection( 'comment', makeStatus( { email: 'hello@example.com' } ) );

		fireEvent.click( screen.getByRole( 'radio', { name: CUSTOM_LABEL } ) );

		expect( onChange ).toHaveBeenCalledWith( { jetpack_subscriptions_reply_to: 'custom' } );
		expect( sendReplyToConfirmation ).not.toHaveBeenCalled();
	} );

	it( 'cancels a pending confirmation when another option is picked', async () => {
		( cancelReplyToConfirmation as jest.Mock ).mockResolvedValue( makeStatus() );
		const onChange = await mountSection(
			'comment',
			makeStatus( {
				pending: { email: 'new@example.com', expires_at: '', resend_available_at: null },
			} )
		);

		fireEvent.click( screen.getByRole( 'radio', { name: 'Replies are not allowed' } ) );

		expect( cancelReplyToConfirmation ).toHaveBeenCalled();
		expect( onChange ).toHaveBeenCalledWith( { jetpack_subscriptions_reply_to: 'no-reply' } );
		await waitFor( () =>
			expect( screen.queryByText( /Confirm this address/ ) ).not.toBeInTheDocument()
		);
	} );

	// A send still in flight when the admin switches away must not leave its confirmation link usable.
	it( 'cancels a confirmation that only arrives after another option was picked', async () => {
		let resolveSend: ( status: ReplyToStatus ) => void = () => {};
		( sendReplyToConfirmation as jest.Mock ).mockReturnValue(
			new Promise( resolve => ( resolveSend = resolve ) )
		);
		( cancelReplyToConfirmation as jest.Mock ).mockResolvedValue( makeStatus() );
		await mountSection( 'author' );
		fireEvent.click( screen.getByRole( 'radio', { name: CUSTOM_LABEL } ) );
		fireEvent.change( screen.getByRole( 'textbox', { name: 'Reply-to email address' } ), {
			target: { value: 'new@example.com' },
		} );
		fireEvent.click( screen.getByRole( 'button', { name: SEND_LABEL } ) );
		fireEvent.click( screen.getByRole( 'radio', { name: 'Replies are not allowed' } ) );

		await act( async () =>
			resolveSend(
				makeStatus( {
					pending: { email: 'new@example.com', expires_at: '', resend_available_at: null },
				} )
			)
		);

		await waitFor( () => expect( cancelReplyToConfirmation ).toHaveBeenCalledTimes( 1 ) );
		await waitFor( () =>
			expect( screen.queryByText( /Confirm this address/ ) ).not.toBeInTheDocument()
		);
	} );

	it( 'shows the confirmed line and keeps sending off for the confirmed address', async () => {
		await mountSection(
			'custom',
			makeStatus( { reply_to: 'custom', email: 'hello@example.com' } )
		);

		expect( screen.getByText( 'Confirmed. Replies go to this address.' ) ).toBeInTheDocument();
		expect( screen.getByRole( 'textbox', { name: 'Reply-to email address' } ) ).toHaveValue(
			'hello@example.com'
		);
		expect( screen.getByRole( 'button', { name: SEND_LABEL } ) ).toHaveAttribute(
			'aria-disabled',
			'true'
		);

		fireEvent.change( screen.getByRole( 'textbox', { name: 'Reply-to email address' } ), {
			target: { value: 'other@example.com' },
		} );
		expect(
			screen.queryByText( 'Confirmed. Replies go to this address.' )
		).not.toBeInTheDocument();
	} );

	it( 'does not claim an address is confirmed when the site never stored it', async () => {
		await mountSection(
			'custom',
			makeStatus( { reply_to: 'custom', email: 'hello@example.com', site_email: '' } )
		);

		expect(
			screen.queryByText( 'Confirmed. Replies go to this address.' )
		).not.toBeInTheDocument();
		expect( screen.getByRole( 'button', { name: SEND_LABEL } ) ).not.toHaveAttribute(
			'aria-disabled',
			'true'
		);
	} );

	it( 'switches back to a confirmed address picked before the status loaded', async () => {
		let resolveStatus: ( status: ReplyToStatus ) => void = () => {};
		( fetchReplyToStatus as jest.Mock ).mockReturnValue(
			new Promise( resolve => ( resolveStatus = resolve ) )
		);
		const onChange = jest.fn();
		render(
			<EmailReplyToSettingsSection
				data={ { jetpack_subscriptions_reply_to: 'author' } as NewsletterSettings }
				onChange={ onChange }
				isNewsletterEnabled
			/>
		);
		fireEvent.click( screen.getByRole( 'radio', { name: CUSTOM_LABEL } ) );

		await act( async () => resolveStatus( makeStatus( { email: 'hello@example.com' } ) ) );

		expect( onChange ).toHaveBeenCalledWith( { jetpack_subscriptions_reply_to: 'custom' } );
	} );

	it( 'keeps what the admin typed when the status arrives late', async () => {
		let resolveStatus: ( status: ReplyToStatus ) => void = () => {};
		( fetchReplyToStatus as jest.Mock ).mockReturnValue(
			new Promise( resolve => ( resolveStatus = resolve ) )
		);
		render(
			<EmailReplyToSettingsSection
				data={ { jetpack_subscriptions_reply_to: 'author' } as NewsletterSettings }
				onChange={ jest.fn() }
				isNewsletterEnabled
			/>
		);
		fireEvent.click( screen.getByRole( 'radio', { name: CUSTOM_LABEL } ) );
		const input = screen.getByRole( 'textbox', { name: 'Reply-to email address' } );
		fireEvent.change( input, { target: { value: 'typed@example.com' } } );

		await act( async () => resolveStatus( makeStatus( { email: 'hello@example.com' } ) ) );

		expect( input ).toHaveValue( 'typed@example.com' );
	} );

	it( 'switches back to the confirmed address while a new one is pending, without emailing it', async () => {
		( cancelReplyToConfirmation as jest.Mock ).mockResolvedValue(
			makeStatus( { reply_to: 'custom', email: 'old@example.com' } )
		);
		const onChange = await mountSection(
			'custom',
			makeStatus( {
				reply_to: 'custom',
				email: 'old@example.com',
				pending: { email: 'new@example.com', expires_at: '', resend_available_at: null },
			} )
		);
		fireEvent.change( screen.getByRole( 'textbox', { name: 'Reply-to email address' } ), {
			target: { value: 'OLD@example.com' },
		} );

		fireEvent.click( screen.getByRole( 'button', { name: 'Use this address' } ) );

		expect( cancelReplyToConfirmation ).toHaveBeenCalled();
		expect( sendReplyToConfirmation ).not.toHaveBeenCalled();
		expect( onChange ).not.toHaveBeenCalled();
		await expect(
			screen.findByText( 'Confirmed. Replies go to this address.' )
		).resolves.toBeInTheDocument();
	} );

	it( 'turns Resend back on once WordPress.com allows another email', async () => {
		await mountSection(
			'comment',
			makeStatus( {
				pending: {
					email: 'new@example.com',
					expires_at: '',
					resend_available_at: new Date( Date.now() + 1500 ).toISOString(),
				},
			} )
		);
		const resend = screen.getByRole( 'button', { name: 'Resend email' } );
		expect( resend ).toHaveAttribute( 'aria-disabled', 'true' );

		await waitFor( () => expect( resend ).not.toHaveAttribute( 'aria-disabled', 'true' ), {
			timeout: 4000,
		} );
	} );

	// Resend is for the address already waiting on a confirmation, not for whatever is typed in the field.
	it( 'resends to the pending address, not the one being typed', async () => {
		const pending = { email: 'new@example.com', expires_at: '', resend_available_at: null };
		await mountSection( 'comment', makeStatus( { pending } ) );
		( sendReplyToConfirmation as jest.Mock ).mockResolvedValue( makeStatus( { pending } ) );
		fireEvent.change( screen.getByRole( 'textbox', { name: 'Reply-to email address' } ), {
			target: { value: 'other@example.com' },
		} );

		fireEvent.click( screen.getByRole( 'button', { name: 'Resend email' } ) );

		expect( sendReplyToConfirmation ).toHaveBeenCalledTimes( 1 );
		expect( sendReplyToConfirmation ).toHaveBeenCalledWith( 'new@example.com' );
		await act( () => ( sendReplyToConfirmation as jest.Mock ).mock.results[ 0 ].value );
		// The notice doesn't change on a resend, so the snackbar is the only sign it worked.
		expect( mockCreateNotice ).toHaveBeenCalledWith(
			'success',
			'Confirmation email sent to new@example.com.',
			expect.objectContaining( { type: 'snackbar' } )
		);
	} );

	// Without this, Enter in the field does nothing and keyboard users must tab to the button.
	it( 'sends the confirmation when Enter is pressed in the field', async () => {
		await mountSection( 'comment' );
		( sendReplyToConfirmation as jest.Mock ).mockResolvedValue( makeStatus() );
		fireEvent.click( screen.getByRole( 'radio', { name: CUSTOM_LABEL } ) );
		const input = screen.getByRole( 'textbox', { name: 'Reply-to email address' } );
		fireEvent.change( input, { target: { value: 'hello@example.com' } } );

		fireEvent.keyDown( input, { key: 'Enter' } );

		expect( sendReplyToConfirmation ).toHaveBeenCalledWith( 'hello@example.com' );
		await act( () => ( sendReplyToConfirmation as jest.Mock ).mock.results[ 0 ].value );
	} );

	it( 'keeps a saved custom address visible with the flag off and no status', async () => {
		( getNewsletterScriptData as jest.Mock ).mockReturnValue( {
			customReplyToEnabled: false,
			replyToEmail: 'hello@example.com',
		} );
		( fetchReplyToStatus as jest.Mock ).mockRejectedValue( new Error( 'offline' ) );
		render(
			<EmailReplyToSettingsSection
				data={ { jetpack_subscriptions_reply_to: 'custom' } as NewsletterSettings }
				onChange={ jest.fn() }
				isNewsletterEnabled
			/>
		);
		await act( () => Promise.resolve() );

		expect( screen.getByRole( 'radio', { name: CUSTOM_LABEL } ) ).toBeChecked();
		expect( screen.getByText( 'Confirmed. Replies go to this address.' ) ).toBeInTheDocument();
	} );

	it.each( [
		[
			'domain',
			/Want replies at your own address/,
			'Get a domain',
			'https://wordpress.com/domains/add/example.com?redirect_to=',
		],
		[
			'mailbox',
			/Want replies at an address like hello@example\.com\?/,
			'Add mailbox',
			'https://wordpress.com/email/example.com/purchase/example.com',
		],
	] as const )(
		'shows the %s nudge under the confirmed line on a WordPress.com site',
		async ( nudge, text, linkName, href ) => {
			await mountSection(
				'custom',
				makeStatus( { reply_to: 'custom', email: 'hello@gmail.com', nudge } )
			);

			expect( screen.getByText( text ) ).toBeInTheDocument();
			expect( screen.getByRole( 'link', { name: linkName } ) ).toHaveAttribute(
				'href',
				expect.stringContaining( href )
			);
		}
	);

	it( 'never shows a nudge on a self-hosted site', async () => {
		( isWpcomPlatformSite as jest.Mock ).mockReturnValue( false );
		await mountSection(
			'custom',
			makeStatus( { reply_to: 'custom', email: 'hello@gmail.com', nudge: 'domain' } )
		);

		expect( screen.getByText( 'Confirmed. Replies go to this address.' ) ).toBeInTheDocument();
		expect(
			screen.queryByRole( 'link', { name: /Get a domain|Add mailbox/ } )
		).not.toBeInTheDocument();
	} );

	// A saved custom address keeps its controls with the flag off, but the flag must still switch the upsell off.
	it( 'shows no nudge for a saved custom address while the flag is off', async () => {
		( getNewsletterScriptData as jest.Mock ).mockReturnValue( { customReplyToEnabled: false } );
		await mountSection(
			'custom',
			makeStatus( { reply_to: 'custom', email: 'hello@gmail.com', nudge: 'domain' } )
		);

		expect( screen.getByText( 'Confirmed. Replies go to this address.' ) ).toBeInTheDocument();
		expect(
			screen.queryByRole( 'link', { name: /Get a domain|Add mailbox/ } )
		).not.toBeInTheDocument();
	} );

	it( 'suggests a mailbox on the registered domain WordPress.com names', async () => {
		( getSiteData as jest.Mock ).mockReturnValue( { suffix: 'blog.example.com' } );
		await mountSection(
			'custom',
			makeStatus( {
				reply_to: 'custom',
				// The "+tag" must not end up in the suggested mailbox name.
				email: 'hello+news@gmail.com',
				nudge: 'mailbox',
				nudge_domain: 'example.com',
			} )
		);

		expect(
			screen.getByText( /Want replies at an address like hello@example\.com\?/ )
		).toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: 'Add mailbox' } ) ).toHaveAttribute(
			'href',
			'https://wordpress.com/email/example.com/purchase/blog.example.com'
		);
	} );

	it.each( [
		[ 'undeliverable_email', /We can’t deliver email to this address/ ],
		[ 'rate_limited', /maximum number of confirmation emails/ ],
		[ 'invalid_email', /Enter a valid email address/ ],
	] )( 'explains a %s error under the field', async ( code, message ) => {
		( sendReplyToConfirmation as jest.Mock ).mockRejectedValue( {
			code,
			data: { resend_available_at: '2026-12-05T10:00:00Z' },
		} );
		await mountSection( 'comment' );
		fireEvent.click( screen.getByRole( 'radio', { name: CUSTOM_LABEL } ) );
		fireEvent.change( screen.getByRole( 'textbox', { name: 'Reply-to email address' } ), {
			target: { value: 'hello@example.com' },
		} );

		fireEvent.click( screen.getByRole( 'button', { name: SEND_LABEL } ) );

		await expect( screen.findByText( message ) ).resolves.toBeInTheDocument();
		// Tied to the field, so a screen reader reads the error with it.
		expect(
			screen.getByRole( 'textbox', { name: 'Reply-to email address' } )
		).toHaveAccessibleDescription( message );
	} );

	it.each( [
		[ 'no_token_for_user', 'Connect your WordPress.com account to send a confirmation email.' ],
		[ 'site_not_updated', 'We couldn’t update your site with this address. Try again.' ],
		[ 'http_request_failed', 'Couldn’t send the confirmation email. Try again.' ],
	] )( 'reports a %s error in a snackbar', async ( code, message ) => {
		( sendReplyToConfirmation as jest.Mock ).mockRejectedValue( { code } );
		await mountSection( 'comment' );
		fireEvent.click( screen.getByRole( 'radio', { name: CUSTOM_LABEL } ) );
		fireEvent.change( screen.getByRole( 'textbox', { name: 'Reply-to email address' } ), {
			target: { value: 'hello@example.com' },
		} );

		fireEvent.click( screen.getByRole( 'button', { name: SEND_LABEL } ) );

		await waitFor( () =>
			expect( mockCreateNotice ).toHaveBeenCalledWith(
				'error',
				message,
				expect.objectContaining( { type: 'snackbar' } )
			)
		);
	} );

	it( 'saves custom when WordPress.com says the address is already confirmed', async () => {
		( sendReplyToConfirmation as jest.Mock ).mockRejectedValue( { code: 'already_confirmed' } );
		const onChange = await mountSection( 'comment' );
		fireEvent.click( screen.getByRole( 'radio', { name: CUSTOM_LABEL } ) );
		fireEvent.change( screen.getByRole( 'textbox', { name: 'Reply-to email address' } ), {
			target: { value: 'hello@example.com' },
		} );

		fireEvent.click( screen.getByRole( 'button', { name: SEND_LABEL } ) );

		await waitFor( () =>
			expect( onChange ).toHaveBeenCalledWith( { jetpack_subscriptions_reply_to: 'custom' } )
		);
		expect( fetchReplyToStatus ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'shows the one-time success notice after the confirmation redirect, and drops the flag from the URL', async () => {
		window.history.replaceState(
			null,
			'',
			'/wp-admin/admin.php?page=jetpack-newsletter&reply_to_confirmed=1'
		);

		await mountSection(
			'custom',
			makeStatus( { reply_to: 'custom', email: 'hello@example.com' } )
		);

		expect( screen.getByText( 'Address confirmed' ) ).toBeInTheDocument();
		expect(
			screen.getByText( 'Replies to your newsletter go to hello@example.com.' )
		).toBeInTheDocument();
		expect( window.location.search ).toBe( '?page=jetpack-newsletter' );
	} );

	// Leaving the page must ask first while a typed address has not been sent, or the admin loses it.
	it( 'reports an address that was typed but not sent', async () => {
		( fetchReplyToStatus as jest.Mock ).mockResolvedValue( makeStatus() );
		const onUnsentAddressChange = jest.fn();
		render(
			<EmailReplyToSettingsSection
				data={ { jetpack_subscriptions_reply_to: 'comment' } as NewsletterSettings }
				onChange={ jest.fn() }
				isNewsletterEnabled
				onUnsentAddressChange={ onUnsentAddressChange }
			/>
		);
		await act( () => ( fetchReplyToStatus as jest.Mock ).mock.results[ 0 ].value );
		fireEvent.click( screen.getByRole( 'radio', { name: CUSTOM_LABEL } ) );

		fireEvent.change( screen.getByRole( 'textbox', { name: 'Reply-to email address' } ), {
			target: { value: 'hello@example.com' },
		} );

		expect( onUnsentAddressChange ).toHaveBeenLastCalledWith( true );
	} );

	// When the site lost its copy of the confirmed address, the field is prefilled with WordPress.com's.
	// Nothing was typed and a reload brings it back, so leaving must not ask.
	it( 'does not report the address WordPress.com prefilled as unsent', async () => {
		( fetchReplyToStatus as jest.Mock ).mockResolvedValue(
			makeStatus( { reply_to: 'custom', email: 'hello@example.com', site_email: '' } )
		);
		const onUnsentAddressChange = jest.fn();
		render(
			<EmailReplyToSettingsSection
				data={ { jetpack_subscriptions_reply_to: 'custom' } as NewsletterSettings }
				onChange={ jest.fn() }
				isNewsletterEnabled
				onUnsentAddressChange={ onUnsentAddressChange }
			/>
		);

		await act( () => ( fetchReplyToStatus as jest.Mock ).mock.results[ 0 ].value );

		expect( screen.getByRole( 'textbox', { name: 'Reply-to email address' } ) ).toHaveValue(
			'hello@example.com'
		);
		expect( onUnsentAddressChange ).toHaveBeenLastCalledWith( false );
	} );

	it( 'keeps arrow keys in the email field from changing the selected option', async () => {
		await mountSection( 'comment' );
		fireEvent.click( screen.getByRole( 'radio', { name: CUSTOM_LABEL } ) );

		fireEvent.keyDown( screen.getByRole( 'textbox', { name: 'Reply-to email address' } ), {
			key: 'ArrowDown',
		} );

		expect( screen.getByRole( 'radio', { name: CUSTOM_LABEL } ) ).toBeChecked();
	} );
} );
