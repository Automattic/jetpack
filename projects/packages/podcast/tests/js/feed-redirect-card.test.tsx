import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import FeedRedirectCard from '../../src/dashboard/settings/feed-redirect-card';

const renderCard = (
	overrides: Partial< {
		redirectUrl: string;
		feedUrl: string;
		disabled: boolean;
		onSave: jest.Mock< Promise< string | null >, [ string ] >;
	} > = {}
) => {
	const onSave = overrides.onSave ?? jest.fn().mockResolvedValue( null );
	const view = render(
		<FeedRedirectCard
			redirectUrl={ overrides.redirectUrl ?? '' }
			feedUrl={ overrides.feedUrl ?? 'https://example.com/category/podcast/feed/' }
			disabled={ overrides.disabled ?? false }
			onSave={ onSave }
		/>
	);
	return { ...view, onSave };
};

describe( 'FeedRedirectCard', () => {
	it( 'warns that Spotify, TuneIn, and iHeartRadio do not honor HTTP 301 redirects', () => {
		const { container } = renderCard();

		expect(
			within( container ).getByText( /Spotify, TuneIn, and iHeartRadio/i )
		).toBeInTheDocument();
	} );

	it( 'validates HTTP(S) URLs and rejects self-redirects before opening the confirmation modal', async () => {
		const user = userEvent.setup();
		const { container, onSave } = renderCard();
		const card = within( container );
		const input = card.getByLabelText( 'New feed URL' );
		const submit = card.getByRole( 'button', { name: 'Redirect feed' } );

		await user.type( input, 'ftp://feeds.example.com/podcast.xml' );
		await user.click( submit );

		expect( card.getByText( /Enter a valid HTTP or HTTPS URL/i ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
		expect( onSave ).not.toHaveBeenCalled();

		await user.clear( input );
		await user.type( input, 'https://example.com/category/podcast/feed/' );
		await user.click( submit );

		expect(
			card.getByText( /cannot be the same as your current podcast feed URL/i )
		).toBeInTheDocument();
		expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
		expect( onSave ).not.toHaveBeenCalled();
	} );

	it( 'requires explicit confirmation before saving a valid redirect URL', async () => {
		const user = userEvent.setup();
		const { container, onSave } = renderCard();
		const card = within( container );
		const input = card.getByLabelText( 'New feed URL' );

		await user.type( input, 'https://feeds.transistor.fm/my-show' );
		await user.click( card.getByRole( 'button', { name: 'Redirect feed' } ) );

		const dialog = screen.getByRole( 'dialog', { name: 'Redirect your podcast feed?' } );
		expect( dialog ).toHaveTextContent( 'https://feeds.transistor.fm/my-show' );
		expect( dialog ).toHaveTextContent( /Spotify, TuneIn, and iHeartRadio/i );
		expect( onSave ).not.toHaveBeenCalled();

		await user.click( screen.getByRole( 'button', { name: 'Cancel' } ) );
		expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
		expect( onSave ).not.toHaveBeenCalled();

		await user.click( card.getByRole( 'button', { name: 'Redirect feed' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Confirm redirect' } ) );

		expect( onSave ).toHaveBeenCalledTimes( 1 );
		expect( onSave ).toHaveBeenCalledWith( 'https://feeds.transistor.fm/my-show' );
	} );

	it( 'shows active redirect status and lets the user remove the redirect', async () => {
		const user = userEvent.setup();
		const { container, onSave } = renderCard( {
			redirectUrl: 'https://feeds.transistor.fm/my-show',
		} );
		const card = within( container );

		expect( card.getByText( /Your podcast feed is redirecting to/i ) ).toBeInTheDocument();

		await user.click( card.getByRole( 'button', { name: 'Remove redirect' } ) );

		expect( onSave ).toHaveBeenCalledTimes( 1 );
		expect( onSave ).toHaveBeenCalledWith( '' );
	} );

	it( 'surfaces server-side validation errors returned by onSave', async () => {
		const user = userEvent.setup();
		const onSave = jest
			.fn()
			.mockResolvedValue( 'We could not save this redirect URL. Please try again.' );
		const { container } = renderCard( { onSave } );
		const card = within( container );

		await user.type( card.getByLabelText( 'New feed URL' ), 'https://feeds.transistor.fm/my-show' );
		await user.click( card.getByRole( 'button', { name: 'Redirect feed' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Confirm redirect' } ) );

		await expect(
			card.findByText( 'We could not save this redirect URL. Please try again.' )
		).resolves.toBeInTheDocument();
	} );
} );
