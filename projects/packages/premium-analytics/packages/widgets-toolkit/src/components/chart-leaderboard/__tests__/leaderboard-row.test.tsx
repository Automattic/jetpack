/**
 * External dependencies
 */
import { act, fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { category, tag } from '@wordpress/icons';
/**
 * Internal dependencies
 */
import { LeaderboardLabel } from '../leaderboard-label';
import {
	buildLeaderboardRow,
	resolveLeaderboardRowAction,
	type LeaderboardRowAction,
} from '../leaderboard-row';
import type { ReactElement } from 'react';

jest.mock( '@wordpress/route', () => {
	const { mockWordPressRoute } = jest.requireActual(
		'../../../../../../tests/js/route-test-utils'
	);

	return mockWordPressRoute;
} );

// Identity class names, so the chrome a look selects can be read off the row. The interop
// reads `__esModule` first, and a string there would make it take `.default` as the module.
jest.mock( '../../../../../../tests/style-stub.cjs', () => {
	return new Proxy(
		{},
		{ get: ( _, name ) => ( name === '__esModule' ? false : String( name ) ) }
	);
} );

function glyphPath( root: Element | null | undefined ) {
	return root?.querySelector( 'path' )?.getAttribute( 'd' );
}

// `@wordpress/icons` exports elements, so naming a glyph means rendering that
// icon on its own and comparing the two paths.
function iconPath( icon: ReactElement ) {
	const { container, unmount } = render( icon );
	const path = glyphPath( container );

	unmount();
	return path;
}

describe( 'LeaderboardLabel', () => {
	it( 'renders media and text without adding row actions', () => {
		render(
			<LeaderboardLabel
				label="France"
				media={ { kind: 'flag', url: 'https://example.com/fr.png', country: 'France' } }
			/>
		);

		expect( screen.getByText( 'France' ) ).toBeInTheDocument();
		expect( screen.getByAltText( 'Flag of France' ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'link' ) ).not.toBeInTheDocument();
		expect( screen.queryByRole( 'button' ) ).not.toBeInTheDocument();
	} );

	it( 'swaps a thumbnail that fails to load for the placeholder', () => {
		render(
			<LeaderboardLabel
				label="Private"
				media={ { kind: 'thumbnail', url: 'https://example.com/private.jpg', alt: '' } }
			/>
		);

		const image = screen.getByRole( 'presentation' );
		fireEvent.error( image );

		expect( image ).toHaveAttribute( 'src', expect.stringMatching( /^data:image\/svg\+xml/ ) );
	} );

	it( 'draws the fallback icon when a thumbnail has no image', () => {
		render(
			<LeaderboardLabel
				label="No poster"
				media={ { kind: 'thumbnail', alt: '', fallbackIcon: category } }
			/>
		);

		expect( screen.queryByRole( 'presentation' ) ).not.toBeInTheDocument();
		expect( glyphPath( screen.getByTestId( 'leaderboard-thumbnail-placeholder' ) ) ).toBe(
			iconPath( category )
		);
	} );

	it( 'swaps a failed thumbnail for its fallback icon', () => {
		render(
			<LeaderboardLabel
				label="Private"
				media={ {
					kind: 'thumbnail',
					url: 'https://example.com/private.jpg',
					alt: '',
					fallbackIcon: category,
				} }
			/>
		);

		fireEvent.error( screen.getByRole( 'presentation' ) );

		expect( screen.queryByRole( 'presentation' ) ).not.toBeInTheDocument();
		expect( screen.getByTestId( 'leaderboard-thumbnail-placeholder' ) ).toBeInTheDocument();
	} );

	it( 'supports a first-class no-media label', () => {
		render( <LeaderboardLabel label="Desktop" media={ { kind: 'none' } } /> );

		expect( screen.getByText( 'Desktop' ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'img' ) ).not.toBeInTheDocument();
	} );

	it( 'renders the glyph it was handed, hidden from assistive technology', () => {
		const { container } = render(
			<LeaderboardLabel label="Recipes" media={ { kind: 'icon', icon: category } } />
		);
		// eslint-disable-next-line testing-library/no-container, testing-library/no-node-access -- the glyph is aria-hidden by design, so the DOM is the only place to reach it.
		const glyph = container.querySelector( 'svg' );

		expect( screen.getByText( 'Recipes' ) ).toBeInTheDocument();
		expect( glyph ).toHaveAttribute( 'aria-hidden', 'true' );
		// Naming the glyph rather than just counting one: an icon kind exists so a
		// widget can pick between glyphs, so the wrong one has to fail here.
		expect( glyphPath( glyph ) ).toBe( iconPath( category ) );
		expect( glyphPath( glyph ) ).not.toBe( iconPath( tag ) );
	} );
} );

describe( 'resolveLeaderboardRowAction', () => {
	const drillDown = { onClick: () => {}, ariaLabel: 'Drill' };

	it.each( [
		[
			'drills down over an href when a row has children and a handler',
			{ hasChildren: true, href: 'https://a.test', drillDown },
			{ kind: 'drillDown', ariaLabel: 'Drill' },
		],
		[
			'links a childless row with an href',
			{ hasChildren: false, href: 'https://a.test' },
			{ kind: 'link', href: 'https://a.test' },
		],
		[
			'offers the href as a "View" action when asked',
			{ hasChildren: false, href: 'https://a.test', hrefAs: 'viewLink' as const },
			{ kind: 'viewLink', href: 'https://a.test' },
		],
		[
			'drills down over an href however the href would be offered',
			{ hasChildren: true, href: 'https://a.test', hrefAs: 'viewLink' as const, drillDown },
			{ kind: 'drillDown', ariaLabel: 'Drill' },
		],
		[
			'stays static when a row has children but no handler, ignoring href',
			{ hasChildren: true, href: 'https://a.test' },
			{ kind: 'static' },
		],
		[
			'ignores a drill-down handler on a childless row',
			{ hasChildren: false, drillDown },
			{ kind: 'static' },
		],
	] )( '%s', ( _title, options, expected ) => {
		expect( resolveLeaderboardRowAction( options ) ).toMatchObject( expected );
	} );
} );

describe( 'buildLeaderboardRow', () => {
	afterEach( () => {
		jest.useRealTimers();
	} );

	it( 'wraps links and makes their media decorative', () => {
		const row = buildLeaderboardRow( {
			label: 'Alice',
			media: { kind: 'avatar', url: 'https://example.com/alice.png', name: 'Alice' },
			action: { kind: 'link', href: 'https://example.com/alice' },
		} );

		render( row.label );

		const link = screen.getByRole( 'link', { name: /Alice/ } );
		expect( link ).toHaveAttribute( 'href', 'https://example.com/alice' );
		expect( screen.getByRole( 'presentation' ) ).toHaveAttribute( 'alt', '' );
		expect( row ).not.toHaveProperty( 'onClick' );
	} );

	it.each( [
		[ 'a static row', { kind: 'static' } ],
		[ 'a link row', { kind: 'link', href: 'https://example.com/' } ],
		[ 'a post link row', { kind: 'postLink', href: 'https://example.com/pricing/', search: {} } ],
	] as const )( 'drops the list chrome from %s of the bars look', ( _, action ) => {
		render(
			buildLeaderboardRow( {
				label: 'Pricing',
				media: { kind: 'none' },
				action: action as LeaderboardRowAction,
				variant: 'bars',
			} ).label
		);

		expect( screen.getByTitle( 'Pricing' ) ).toHaveClass( 'bars' );
	} );

	it.each( [
		[ 'a static row', { kind: 'static' } as const ],
		[ 'a "View" action', { kind: 'viewLink', href: 'https://example.com/' } as const ],
	] )( 'renders a trailing action after %s, revealed with the row', ( _name, action ) => {
		const row = buildLeaderboardRow( {
			label: 'example.com',
			media: { kind: 'favicon', url: 'https://example.com/favicon.ico' },
			action,
			trailingAction: <button>Flag</button>,
		} );

		render( row.label );

		const flag = screen.getByRole( 'button', { name: 'Flag' } );
		// eslint-disable-next-line testing-library/no-node-access -- The wrapper has no accessible query target.
		expect( flag.parentElement ).toHaveClass( 'rowAction' );
		expect( screen.getByTitle( 'example.com' ) ).not.toContainElement( flag );
		expect( row ).not.toHaveProperty( 'onClick' );
	} );

	it( 'keeps a drill-down row a layered button around its trailing action', () => {
		const onClick = jest.fn();
		const row = buildLeaderboardRow( {
			label: 'example.com',
			media: { kind: 'favicon', url: 'https://example.com/favicon.ico' },
			action: { kind: 'drillDown', onClick, ariaLabel: 'View referrers for example.com' },
			trailingAction: <button>Flag</button>,
		} );

		render( row.label );

		expect( screen.getByRole( 'button', { name: 'Flag' } ) ).toBeInTheDocument();
		expect( row ).toMatchObject( { onClick, hasInteractiveLabel: true } );
	} );

	it( 'rejects a trailing action on a row that links out as a whole', () => {
		// @ts-expect-error -- A row that is one outbound link has no room for another action.
		const row = buildLeaderboardRow( {
			label: 'example.com',
			media: { kind: 'none' },
			action: { kind: 'link', href: 'https://example.com/' },
			trailingAction: <button>Flag</button>,
		} );

		render( row.label );

		expect( screen.queryByRole( 'button', { name: 'Flag' } ) ).not.toBeInTheDocument();
	} );

	it( 'keeps the label plain beside a "View" action that opens the URL', () => {
		const row = buildLeaderboardRow( {
			label: 'example.com',
			media: { kind: 'favicon', url: 'https://example.com/favicon.ico' },
			action: { kind: 'viewLink', href: 'https://example.com/' },
		} );

		render( row.label );

		expect( screen.queryByRole( 'link', { name: /example\.com$/ } ) ).not.toBeInTheDocument();
		const view = screen.getByRole( 'link', { name: 'View "example.com" in a new tab' } );
		expect( view ).toHaveAttribute( 'href', 'https://example.com/' );
		expect( view ).toHaveAttribute( 'target', '_blank' );
		// The tooltip stays on the label, so hovering the action shows only its own.
		expect( screen.getByTitle( 'example.com' ) ).not.toContainElement( view );
		// eslint-disable-next-line testing-library/no-node-access -- The wrapper has no accessible query target.
		expect( view.parentElement ).toHaveClass( 'row' );
		expect( row ).not.toHaveProperty( 'onClick' );
	} );

	it( 'keeps the list chrome by default', () => {
		render(
			buildLeaderboardRow( {
				label: 'Pricing',
				media: { kind: 'none' },
				action: { kind: 'static' },
			} ).label
		);

		expect( screen.getByTitle( 'Pricing' ) ).toHaveClass( 'row' );
		expect( screen.getByTitle( 'Pricing' ) ).not.toHaveClass( 'bars' );
	} );

	it( 'keeps a post link out of the chart button props', () => {
		const row = buildLeaderboardRow( {
			label: 'Pricing',
			media: { kind: 'none' },
			action: { kind: 'postLink', href: 'https://example.com/pricing/', search: {} },
		} );

		render( row.label );

		expect( screen.getByRole( 'link', { name: /Pricing/ } ) ).toHaveAttribute(
			'href',
			'https://example.com/pricing/'
		);
		expect( row ).not.toHaveProperty( 'onClick' );
	} );

	it.each( [
		[ 'a video detail link', { kind: 'videoLink', id: 12, search: {} }, '/report/video/12' ],
		[ 'a post detail link', { kind: 'postLink', id: 5, search: {} }, '/report/post/5' ],
		[
			'a public page link',
			{ kind: 'postLink', href: 'https://example.com/hello/', search: {} },
			'https://example.com/hello/',
		],
	] as const )( 'puts the thumbnail inside %s', ( _name, action, href ) => {
		const row = buildLeaderboardRow( {
			label: 'Hello',
			media: { kind: 'thumbnail', url: 'https://example.com/p.jpg', alt: '' },
			action: action as LeaderboardRowAction,
		} );

		render( row.label );

		const link = screen.getByRole( 'link', { name: /^Hello/ } );
		expect( link ).toHaveAttribute( 'href', href );
		expect( link ).toContainElement( screen.getByRole( 'presentation' ) );
	} );

	it( 'keeps the thumbnail on a post row that links nowhere', () => {
		const row = buildLeaderboardRow( {
			label: 'Hello',
			media: { kind: 'thumbnail', url: 'https://example.com/p.jpg', alt: '' },
			action: { kind: 'postLink', href: null, search: {} },
		} );

		render( row.label );

		expect( screen.queryByRole( 'link' ) ).not.toBeInTheDocument();
		expect( screen.getByTitle( 'Hello' ) ).toContainElement( screen.getByRole( 'presentation' ) );
	} );

	it( 'opens the report page of the row post type', () => {
		Object.defineProperty( window, 'JetpackScriptData', {
			configurable: true,
			value: {
				premium_analytics: {
					single_report_pages: [ { path: 'page', entity: { kind: 'postType', name: 'page' } } ],
				},
			},
		} );

		try {
			const row = buildLeaderboardRow( {
				label: 'About',
				media: { kind: 'none' },
				action: { kind: 'postLink', id: 7, postType: 'page', search: {} },
			} );

			render( row.label );

			expect( screen.getByRole( 'link', { name: 'About' } ) ).toHaveAttribute(
				'href',
				expect.stringMatching( /^\/report\/page\/7/ )
			);
		} finally {
			delete window.JetpackScriptData;
		}
	} );

	it( 'adds a "View" action beside the title when a post row also has a public URL', () => {
		const row = buildLeaderboardRow( {
			label: 'Hello',
			media: { kind: 'none' },
			action: { kind: 'postLink', id: 5, href: 'https://example.com/hello/', search: {} },
		} );

		render( row.label );

		const title = screen.getByRole( 'link', { name: 'Hello' } );
		expect( title ).toHaveAttribute( 'href', expect.stringMatching( /^\/report\/post\/5/ ) );
		// The tooltip stays on the title, so hovering the arrow shows only "View".
		expect( title ).toHaveAttribute( 'title', 'Hello' );
		const view = screen.getByRole( 'link', { name: 'View "Hello" in a new tab' } );
		expect( view ).toHaveAttribute( 'href', 'https://example.com/hello/' );
		expect( view ).toHaveAttribute( 'target', '_blank' );
		expect( view ).not.toHaveAttribute( 'title' );
		// The row chrome moves to the wrapper, so the look still applies.
		// eslint-disable-next-line testing-library/no-node-access -- The wrapper has no accessible query target.
		const wrapper = view.parentElement;
		expect( wrapper ).toHaveClass( 'row' );
		expect( wrapper ).toContainElement( title );
		// The title stretches over the row, so the click target stays the row.
		expect( title ).toHaveClass( 'titleLink' );
	} );

	it.each( [
		[
			'with a live URL',
			{ id: 5, href: 'https://example.com/hello/' },
			[ 'Hello', 'View "Hello" in a new tab' ],
		],
		[ 'without a live URL', { id: 5, href: null }, [ 'Hello' ] ],
		[ 'without a detail route', { href: 'https://example.com/hello/' }, [ 'Hello' ] ],
	] )(
		'renders a trailing action after the post title %s',
		async ( _name, target, expectedLinks ) => {
			const onExtraClick = jest.fn();
			render(
				buildLeaderboardRow( {
					label: 'Hello',
					media: { kind: 'none' },
					action: { kind: 'postLink', ...target, search: {} },
					trailingAction: (
						<button type="button" onClick={ onExtraClick }>
							Extra
						</button>
					),
				} ).label
			);

			expect( screen.getByRole( 'link', { name: /^Hello/ } ) ).toHaveClass( 'titleLink' );
			const links = screen.getAllByRole( 'link' );
			expect( links.map( link => link.getAttribute( 'aria-label' ) ?? link.textContent ) ).toEqual(
				expectedLinks
			);
			expect(
				links.at( -1 )?.compareDocumentPosition( screen.getByRole( 'button', { name: 'Extra' } ) )
			).toBe( Node.DOCUMENT_POSITION_FOLLOWING );

			await userEvent.click( screen.getByRole( 'button', { name: 'Extra' } ) );
			expect( onExtraClick ).toHaveBeenCalledTimes( 1 );
		}
	);

	it( 'links the title out, with no "View" action, when the reader cannot open post details', () => {
		Object.defineProperty( window, 'JetpackScriptData', {
			configurable: true,
			value: { premium_analytics: { sections: [ 'woocommerce' ] } },
		} );

		try {
			render(
				buildLeaderboardRow( {
					label: 'Hello',
					media: { kind: 'none' },
					action: { kind: 'postLink', id: 5, href: 'https://example.com/hello/', search: {} },
				} ).label
			);

			expect( screen.getAllByRole( 'link' ) ).toHaveLength( 1 );
			expect( screen.getByRole( 'link', { name: /^Hello/ } ) ).toHaveAttribute(
				'href',
				'https://example.com/hello/'
			);
		} finally {
			delete window.JetpackScriptData;
		}
	} );

	it( 'keeps a video row thumbnail inside its detail link, next to the "View" action', () => {
		const row = buildLeaderboardRow( {
			label: 'Launch',
			media: { kind: 'thumbnail', url: 'https://example.com/p.jpg', alt: '' },
			action: { kind: 'videoLink', id: 12, href: 'https://example.com/launch/', search: {} },
			variant: 'bars',
		} );

		render( row.label );

		expect( screen.getByRole( 'link', { name: 'Launch' } ) ).toContainElement(
			screen.getByRole( 'presentation' )
		);
		const view = screen.getByRole( 'link', { name: 'View "Launch" in a new tab' } );
		expect( view ).toHaveAttribute( 'href', 'https://example.com/launch/' );
		// eslint-disable-next-line testing-library/no-node-access -- The wrapper has no accessible query target.
		expect( view.parentElement ).toHaveClass( 'bars' );
	} );

	it( 'offers no "View" action when the public URL has an unsupported scheme', () => {
		render(
			buildLeaderboardRow( {
				label: 'Hello',
				media: { kind: 'none' },
				action: { kind: 'postLink', id: 5, href: 'javascript:alert(1)', search: {} },
			} ).label
		);

		expect( screen.getAllByRole( 'link' ) ).toHaveLength( 1 );
		const title = screen.getByRole( 'link', { name: 'Hello' } );
		expect( title ).toHaveAttribute( 'href', '/report/post/5' );
		// The lone link carries the row chrome itself; a two-link wrapper would take it instead.
		expect( title ).toHaveClass( 'rowLink' );
	} );

	it.each( [
		[ 'internal', { kind: 'postLink' as const, id: 5, href: null, search: {} }, '/report/post/5' ],
		[
			'external',
			{ kind: 'postLink' as const, href: 'https://example.com/hello', search: {} },
			'https://example.com/hello',
		],
	] )( 'describes the %s title link of an indicated row with its mark', ( _kind, action, href ) => {
		render(
			buildLeaderboardRow( {
				label: 'Hello',
				media: { kind: 'none' },
				action,
				indicator: 'Published in this period',
			} ).label
		);

		// An external link's name also carries the new-tab marker.
		const title = screen.getByRole( 'link', { name: /^Hello/ } );
		expect( title ).toHaveAttribute( 'href', href );
		expect( title ).toHaveAccessibleDescription( 'Published in this period' );
		// The mark moves the row chrome to a wrapper, as a "View" action does.
		// eslint-disable-next-line testing-library/no-node-access -- The wrapper has no accessible query target.
		const wrapper = title.parentElement;
		expect( wrapper ).toHaveClass( 'row' );
		expect( wrapper ).toContainElement( screen.getByTestId( 'leaderboard-row-mark' ) );
		expect( title ).toHaveClass( 'titleLink' );
	} );

	it( 'opens the title when the mark over it is clicked, keeping a held modifier key', async () => {
		const opened = jest.fn( ( event: MouseEvent ) => event.preventDefault() );
		render(
			buildLeaderboardRow( {
				label: 'Hello',
				media: { kind: 'none' },
				action: { kind: 'postLink', id: 5, href: 'https://example.com/hello/', search: {} },
				indicator: 'Published in this period',
			} ).label
		);
		screen.getByRole( 'link', { name: /^Hello/ } ).addEventListener( 'click', opened );

		const user = userEvent.setup();
		await user.click( screen.getByTestId( 'leaderboard-row-mark' ) );
		await user.keyboard( '{Meta>}' );
		await user.click( screen.getByTestId( 'leaderboard-row-mark' ) );

		expect( opened.mock.calls.map( ( [ event ] ) => event.metaKey ) ).toEqual( [ false, true ] );
	} );

	it( 'names the mark in a tooltip on hover, hidden from assistive tech', async () => {
		jest.useFakeTimers();
		const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
		render(
			buildLeaderboardRow( {
				label: 'Hello',
				media: { kind: 'none' },
				action: { kind: 'postLink', id: 5, href: null, search: {} },
				indicator: 'Published in this period',
			} ).label
		);

		expect( screen.queryByTestId( 'leaderboard-row-mark-tooltip' ) ).not.toBeInTheDocument();

		await user.hover( screen.getByTestId( 'leaderboard-row-mark' ) );
		await act( () => jest.runAllTimersAsync() );

		const tooltip = screen.getByTestId( 'leaderboard-row-mark-tooltip' );
		expect( tooltip ).toHaveTextContent( 'Published in this period' );
		expect( tooltip ).toHaveAttribute( 'aria-hidden', 'true' );
	} );

	it( 'returns chart button props for a drill-down without nesting an action', () => {
		const onClick = jest.fn();
		const row = buildLeaderboardRow( {
			label: 'Alice',
			media: { kind: 'avatar', url: 'https://example.com/alice.png', name: 'Alice' },
			action: { kind: 'drillDown', onClick, ariaLabel: 'View posts by Alice' },
		} );

		render( row.label );

		expect( screen.getByAltText( 'Avatar of Alice' ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'link' ) ).not.toBeInTheDocument();
		expect( screen.queryByRole( 'button' ) ).not.toBeInTheDocument();
		expect( row ).toMatchObject( { onClick, ariaLabel: 'View posts by Alice' } );
	} );

	it( 'hides only the failed favicon URL across rerenders', () => {
		const row = buildLeaderboardRow( {
			label: 'Example',
			media: { kind: 'favicon', url: 'https://example.com/favicon.ico' },
			action: { kind: 'static' },
		} );

		const { rerender } = render( row.label );
		const image = screen.getByRole( 'presentation' );
		fireEvent.error( image );

		expect( screen.queryByRole( 'presentation' ) ).not.toBeInTheDocument();

		const nextRow = buildLeaderboardRow( {
			label: 'WordPress',
			media: { kind: 'favicon', url: 'https://wordpress.org/favicon.ico' },
			action: { kind: 'static' },
		} );
		rerender( nextRow.label );

		expect( screen.getByRole( 'presentation' ) ).toHaveAttribute(
			'src',
			'https://wordpress.org/favicon.ico'
		);
	} );
} );
