import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import FeedRedirectCard from '../../src/dashboard/settings/feed-redirect-card';

const renderCard = (
	overrides: Partial< {
		redirectUrl: string;
		feedUrl: string;
		categoryId: number;
		siteHosts: readonly string[];
		disabled: boolean;
		onSave: jest.Mock< Promise< string | null >, [ string ] >;
	} > = {}
) => {
	const onSave = overrides.onSave ?? jest.fn().mockResolvedValue( null );
	const view = render(
		<FeedRedirectCard
			redirectUrl={ overrides.redirectUrl ?? '' }
			feedUrl={ overrides.feedUrl ?? 'https://example.com/category/podcast/feed/' }
			categoryId={ overrides.categoryId ?? 17 }
			siteHosts={ overrides.siteHosts ?? [ 'myshow.wordpress.com' ] }
			disabled={ overrides.disabled ?? false }
			onSave={ onSave }
		/>
	);
	return { ...view, onSave };
};

describe( 'FeedRedirectCard', () => {
	it.each( [
		[
			'non-HTTP(S) scheme',
			'ftp://feeds.example.com/podcast.xml',
			/Enter a valid URL starting with https:\/\/ or http:\/\//i,
		],
		[
			'self-redirect rss2 suffix',
			'https://example.com/category/podcast/feed/rss2/',
			/cannot be the same as your current podcast feed/i,
		],
		[
			'self-redirect archive rss2 segment',
			'https://example.com/category/podcast/rss2/',
			/cannot be the same as your current podcast feed/i,
		],
		[
			'self-redirect www host alias',
			'https://www.example.com/category/podcast/feed/',
			/cannot be the same as your current podcast feed/i,
		],
		[
			'self-redirect site alias host',
			'https://myshow.wordpress.com/category/podcast/feed/',
			/cannot be the same as your current podcast feed/i,
		],
		[
			'self-redirect archive query feed',
			'https://example.com/category/podcast/?feed=rss2',
			/cannot be the same as your current podcast feed/i,
		],
		[
			'self-redirect plain category feed',
			'https://example.com/?cat=17&feed=atom',
			/cannot be the same as your current podcast feed/i,
		],
		[
			'self-redirect feed path with cat query',
			'https://example.com/feed/?cat=17',
			/cannot be the same as your current podcast feed/i,
		],
		[
			'self-redirect category slug query feed',
			'https://example.com/?category_name=podcast&feed=rss2',
			/cannot be the same as your current podcast feed/i,
		],
	] )(
		'rejects %s before opening the confirmation modal',
		async ( _label, candidate, expected ) => {
			const user = userEvent.setup();
			const { container, onSave } = renderCard();
			const card = within( container );
			const input = card.getByLabelText( 'New feed URL' );

			await user.click( input );
			await user.paste( candidate );
			await user.click( card.getByRole( 'button', { name: 'Redirect feed' } ) );

			expect( card.getByRole( 'alert' ) ).toHaveTextContent( expected );
			expect( input ).toHaveAttribute( 'aria-invalid', 'true' );
			expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
			expect( onSave ).not.toHaveBeenCalled();
		}
	);

	it( 'does not save when the confirmation modal is cancelled', async () => {
		const user = userEvent.setup();
		const { container, onSave } = renderCard();
		const card = within( container );

		await user.type( card.getByLabelText( 'New feed URL' ), 'https://feeds.transistor.fm/my-show' );
		await user.click( card.getByRole( 'button', { name: 'Redirect feed' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Cancel' } ) );

		expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
		expect( onSave ).not.toHaveBeenCalled();
	} );

	it( 'shows the destination and platform warning in the confirmation modal before saving', async () => {
		const user = userEvent.setup();
		const { container, onSave } = renderCard();
		const card = within( container );

		await user.type( card.getByLabelText( 'New feed URL' ), 'https://feeds.transistor.fm/my-show' );
		await user.click( card.getByRole( 'button', { name: 'Redirect feed' } ) );

		const dialog = screen.getByRole( 'dialog', { name: 'Redirect your podcast feed?' } );
		expect( dialog ).toHaveTextContent( 'https://feeds.transistor.fm/my-show' );
		expect( dialog ).toHaveTextContent( /Some podcast apps don't follow redirects/i );
		expect( onSave ).not.toHaveBeenCalled();

		await user.click( screen.getByRole( 'button', { name: 'Confirm redirect' } ) );

		expect( onSave ).toHaveBeenCalledTimes( 1 );
		expect( onSave ).toHaveBeenCalledWith( 'https://feeds.transistor.fm/my-show' );
	} );

	it( 'shows active redirect status, removes the redirect, and returns focus to the input', async () => {
		const user = userEvent.setup();
		const { container, onSave } = renderCard( {
			redirectUrl: 'https://feeds.transistor.fm/my-show',
		} );
		const card = within( container );

		expect(
			card.getByText( 'Your podcast feed is redirecting to https://feeds.transistor.fm/my-show.' )
		).toBeInTheDocument();

		await user.click( card.getByRole( 'button', { name: 'Remove redirect' } ) );

		expect( onSave ).toHaveBeenCalledTimes( 1 );
		expect( onSave ).toHaveBeenCalledWith( '' );
		expect( card.getByLabelText( 'New feed URL' ) ).toHaveFocus();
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

		await expect( card.findByRole( 'alert' ) ).resolves.toHaveTextContent(
			'We could not save this redirect URL. Please try again.'
		);
	} );
} );
