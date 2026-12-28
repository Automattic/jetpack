import { act, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { speak } from '@wordpress/a11y';
import apiFetch from '@wordpress/api-fetch';
import { dispatch } from '@wordpress/data';
import { SnackbarNotices, store as noticesStore } from '@wordpress/notices';
import analytics from 'lib/analytics';
import Discover, { SEARCH_SETTLE_MS } from '../index';
import { resetCatalog } from '../skills';
import { SEO_PROMPT, SKILLS_INDEX } from './fixtures';

// tracks.js imports the webpack-aliased 'lib/analytics', which doesn't resolve
// under jest — provide it virtually. (jest.mock is hoisted above the imports.)
jest.mock( 'lib/analytics', () => ( { tracks: { recordEvent: jest.fn() } } ), { virtual: true } );
jest.mock( '@wordpress/api-fetch', () => jest.fn() );

const renderDiscover = () =>
	render(
		<>
			<Discover />
			<SnackbarNotices />
		</>
	);

// Snackbars mirror their text into a hidden wp.a11y.speak live region, so a
// bare text query matches twice. Ignore that region.
const IGNORE_A11Y = { ignore: '.a11y-speak-region, script, style' };

// Card titles in page order: h3 in the flat grid and list, h4 in category rows.
const cards = () =>
	screen
		.queryAllByRole( 'article' )
		.map( node => within( node ).getAllByRole( 'heading' )[ 0 ].textContent );

// A good first skill also shows in its own category's row; the first copy stands in.
const card = title => screen.getAllByRole( 'article', { name: title } )[ 0 ];

const ANNOUNCEMENT = /skills? found\.$/;
// Under fake timers, these show a search before and after it settles; empty text clears it.
const typeSearch = async text => {
	const typist = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
	const box = screen.getByRole( 'searchbox', { name: 'Search skills' } );
	await ( text ? typist.type( box, text ) : typist.clear( box ) );
};
const settle = ( ms = SEARCH_SETTLE_MS ) => act( () => jest.advanceTimersByTime( ms ) );

// Which of the empty state's two actions comes first; the page title has a Suggest a skill too.
const leadingEmptyAction = () => {
	const browse = screen.getByRole( 'link', { name: /Browse the full catalog/ } );
	const suggests = screen.getAllByRole( 'button', { name: /Suggest a skill/ } );
	expect( suggests ).toHaveLength( 2 );
	const suggest = suggests.at( -1 );
	return browse.compareDocumentPosition( suggest ) === Node.DOCUMENT_POSITION_FOLLOWING
		? 'Browse the full catalog'
		: 'Suggest a skill';
};

let user;

const openMenu = async title =>
	user.click(
		within( card( title ) ).getByRole( 'button', { name: `Send to agent: ${ title }` } )
	);

describe( 'Discover', () => {
	let writeText, openSpy, scrollSpy, pageScroll;

	beforeEach( () => {
		// Set up before the clipboard stub below: user-event installs its own
		// clipboard, which would otherwise replace ours.
		user = userEvent.setup();
		window.jetpackAiSettings = {
			siteAdminUrl: 'https://example.com/wp-admin/',
			skills: SKILLS_INDEX,
		};
		writeText = jest.fn( () => Promise.resolve() );
		Object.defineProperty( window.navigator, 'clipboard', {
			value: { writeText },
			configurable: true,
		} );
		openSpy = jest.spyOn( window, 'open' ).mockImplementation( () => null );
		// Base UI's scroll lock restores the scroll position, which jsdom lacks.
		scrollSpy = jest.spyOn( window, 'scrollTo' ).mockImplementation( () => {} );
		// jsdom has no Element#scrollTo; a filter scrolls the page's scroller with it.
		pageScroll = jest.fn();
		Object.defineProperty( Element.prototype, 'scrollTo', {
			value: pageScroll,
			configurable: true,
			writable: true,
		} );
		analytics.tracks.recordEvent.mockClear();
		// Snackbars stay in the notices store, and would announce again when the next test mounts.
		dispatch( noticesStore ).removeAllNotices( 'snackbar' );
		// The live regions outlive each test; empty them so no test passes on another's announcement.
		speak( '' );
	} );

	afterEach( () => {
		jest.useRealTimers();
		resetCatalog();
		delete window.jetpackAiSettings;
		delete window.__agentsManagerActions;
		openSpy.mockRestore();
		scrollSpy.mockRestore();
		delete Element.prototype.scrollTo;
	} );

	test( 'lists every skill in the index', () => {
		renderDiscover();

		expect( new Set( cards() ).size ).toBe( 7 );
		expect( screen.getByText( 'Give your agent the expertise to run your site.' ) ).toBeVisible();
	} );

	test( 'a card shows the description written for people, and the agent’s summary without one', () => {
		const [ first, second, ...rest ] = SKILLS_INDEX.skills;
		window.jetpackAiSettings.skills = {
			...SKILLS_INDEX,
			skills: [
				{
					...first,
					summary: 'Use when the site is slow.',
					humanDescription: 'Make your site faster.',
				},
				{ ...second, summary: 'Use when someone asks about SEO.' },
				...rest,
			],
		};
		renderDiscover();

		expect( within( card( first.title ) ).getByText( 'Make your site faster.' ) ).toBeVisible();
		expect(
			within( card( second.title ) ).getByText( 'Use when someone asks about SEO.' )
		).toBeVisible();
	} );

	test( 'unfiltered, Good first skills leads, then a row per category', () => {
		renderDiscover();

		expect(
			screen.getAllByRole( 'heading', { level: 3 } ).map( node => node.textContent )
		).toEqual( [
			'Good first skills2',
			'SEO2',
			'General1',
			'Content1',
			'Marketing1',
			'Security1',
			'Performance1',
		] );
		expect( cards().slice( 0, 4 ) ).toEqual( [
			'SEO audit',
			'Security checkup',
			'SEO audit',
			'Write meta descriptions',
		] );
	} );

	test( 'a search keeps catalog order, and the first skill still shows in it', async () => {
		renderDiscover();

		await user.type( screen.getByRole( 'searchbox', { name: 'Search skills' } ), 'audit' );

		expect( cards()[ 0 ] ).toBe( 'Performance audit' );
		expect( cards() ).toContain( 'SEO audit' );
	} );

	test( 'Suggest a skill, beside the page title, asks an agent to send the suggestion as feedback', async () => {
		renderDiscover();
		const suggest = screen.getByRole( 'button', { name: /Suggest a skill/ } );
		const title = screen.getByRole( 'heading', { name: 'Skills for your AI agent', level: 2 } );
		expect( title.compareDocumentPosition( suggest ) ).toBe( Node.DOCUMENT_POSITION_FOLLOWING );

		await user.click( suggest );
		await user.click( await screen.findByRole( 'menuitem', { name: /Open in Claude/ } ) );

		const prompt = writeText.mock.calls[ 0 ][ 0 ];
		expect( prompt ).toMatch( /suggest a new skill.*send feedback tool/ );
		expect( window.open ).toHaveBeenCalledWith(
			'https://claude.ai/new?q=' + encodeURIComponent( prompt ),
			'_blank',
			'noopener,noreferrer'
		);
		expect( analytics.tracks.recordEvent ).toHaveBeenCalledWith(
			'jetpack_ai_hub_discover_skill_sent',
			expect.objectContaining( { skill: 'suggest-a-skill', agent: 'claude', location: 'suggest' } )
		);
	} );

	test( 'each card ends with View skill, then the Send to agent menu', () => {
		renderDiscover();

		const seo = card( 'SEO audit' );
		const blurb = within( seo ).getByText( /Audit titles, metas, and headings/ );
		const view = within( seo ).getByRole( 'link', { name: 'View skill: SEO audit' } );
		const trigger = within( seo ).getByRole( 'button', { name: 'Send to agent: SEO audit' } );
		expect( blurb.compareDocumentPosition( view ) ).toBe( Node.DOCUMENT_POSITION_FOLLOWING );
		expect( view.compareDocumentPosition( trigger ) ).toBe( Node.DOCUMENT_POSITION_FOLLOWING );
	} );

	test( 'a catalog the page data left out loads with the tab', async () => {
		window.jetpackAiSettings.skills = null;
		apiFetch.mockImplementation( () => Promise.resolve( SKILLS_INDEX ) );
		renderDiscover();

		expect( screen.getByText( 'Loading…' ) ).toBeInTheDocument();
		await expect( screen.findAllByText( 'SEO audit' ) ).resolves.not.toHaveLength( 0 );
		expect( screen.queryByText( 'Loading…' ) ).not.toBeInTheDocument();
		expect( apiFetch ).toHaveBeenCalledWith( { path: '/wpcom/v2/jetpack-ai/skills' } );
	} );

	const pageHas = index => () => {
		window.jetpackAiSettings.skills = index;
	};
	const loadFails = rejection => () => {
		window.jetpackAiSettings.skills = null;
		apiFetch.mockRejectedValue( rejection );
	};

	test.each( [
		[
			'the server’s reason',
			pageHas( { categories: [], skills: [], failure: 'http_503' } ),
			'http_503',
		],
		[
			'unknown, from a list cached with no reason',
			pageHas( { categories: [], skills: [] } ),
			'unknown',
		],
		[ 'api-fetch’s error code', loadFails( { code: 'fetch_error' } ), 'fetch_error', true ],
		[
			'rest_error, for a site error with no code',
			loadFails( new Error( 'down' ) ),
			'rest_error',
			true,
		],
	] )(
		'says so when the catalog couldn’t be loaded, and reports %s',
		async ( _, setUp, reason, announced = false ) => {
			setUp();
			renderDiscover();

			await expect( screen.findByText( 'Skills couldn’t be loaded' ) ).resolves.toBeVisible();
			expect(
				screen.getByText(
					'Reload the page in a few minutes, or browse everything in the public catalog.'
				)
			).toBeVisible();
			expect( cards() ).toEqual( [] );
			expect( leadingEmptyAction() ).toBe( 'Browse the full catalog' );
			// Focus moves only off a toolbar someone used.
			expect(
				screen.getByRole( 'heading', { name: 'Skills couldn’t be loaded' } )
			).not.toHaveFocus();
			expect( !! screen.queryByText( /^Skills couldn’t be loaded\. Reload/ ) ).toBe( announced );
			expect( screen.queryByRole( 'searchbox' ) ).not.toBeInTheDocument();
			expect( analytics.tracks.recordEvent ).toHaveBeenCalledWith(
				'jetpack_ai_hub_discover_load_failed',
				expect.objectContaining( { reason } )
			);
		}
	);

	test( 'a load that fails under the search box moves focus to the message’s heading, with no count', async () => {
		jest.useFakeTimers();
		window.jetpackAiSettings.skills = null;
		let fail;
		apiFetch.mockImplementation( () => new Promise( ( _, reject ) => ( fail = reject ) ) );
		renderDiscover();

		await typeSearch( 'seo' );
		await act( async () => fail( { code: 'fetch_error' } ) );

		expect( screen.getByRole( 'heading', { name: 'Skills couldn’t be loaded' } ) ).toHaveFocus();
		expect( screen.queryByText( /^Skills couldn’t be loaded\. Reload/ ) ).not.toBeInTheDocument();
		settle();
		expect( analytics.tracks.recordEvent ).not.toHaveBeenCalledWith(
			'jetpack_ai_hub_discover_searched',
			expect.anything()
		);
		expect( screen.queryByText( ANNOUNCEMENT ) ).not.toBeInTheDocument();
	} );

	test( 'a load that fails after focus left the search box says so and leaves focus alone', async () => {
		window.jetpackAiSettings.skills = null;
		let fail;
		apiFetch.mockImplementation( () => new Promise( ( _, reject ) => ( fail = reject ) ) );
		renderDiscover();

		await user.type( screen.getByRole( 'searchbox', { name: 'Search skills' } ), 'seo' );
		const suggest = screen.getByRole( 'button', { name: /Suggest a skill/ } );
		act( () => suggest.focus() );
		await act( async () => fail( { code: 'fetch_error' } ) );

		expect( suggest ).toHaveFocus();
		expect( screen.getByText( /^Skills couldn’t be loaded\. Reload/ ) ).toHaveAttribute(
			'aria-live',
			'polite'
		);
	} );

	test.each( [
		[ 'the failure screen', { categories: [], skills: [] }, false, '', 'discover_failed' ],
		[ 'the Offline Mode screen', { categories: [], skills: [] }, true, '', 'discover_offline' ],
		[ 'the no-results screen', SKILLS_INDEX, false, 'zzzz', 'discover' ],
	] )(
		'the catalog link on %s is recorded as its own',
		async ( _, skills, isOfflineMode, search, type ) => {
			window.jetpackAiSettings.skills = skills;
			window.jetpackAiSettings.isOfflineMode = isOfflineMode;
			renderDiscover();
			if ( search ) {
				await user.type( screen.getByRole( 'searchbox', { name: 'Search skills' } ), search );
			}
			const link = screen.getByRole( 'link', { name: /Browse the full catalog/ } );
			link.addEventListener( 'click', event => event.preventDefault() );
			await user.click( link );

			expect( analytics.tracks.recordEvent ).toHaveBeenCalledWith(
				'jetpack_ai_hub_link_click',
				expect.objectContaining( { link_type: type, link: 'catalog' } )
			);
		}
	);

	test( 'in Offline Mode with no saved list, says when skills load and reports no failure', () => {
		window.jetpackAiSettings.skills = { categories: [], skills: [] };
		window.jetpackAiSettings.isOfflineMode = true;
		renderDiscover();

		expect( screen.getByText( 'Skills load once Offline Mode is off' ) ).toBeVisible();
		expect( screen.queryByText( 'Skills couldn’t be loaded' ) ).not.toBeInTheDocument();
		expect( leadingEmptyAction() ).toBe( 'Browse the full catalog' );
		expect( screen.queryByRole( 'searchbox' ) ).not.toBeInTheDocument();
		expect( analytics.tracks.recordEvent ).not.toHaveBeenCalledWith(
			'jetpack_ai_hub_discover_load_failed',
			expect.anything()
		);
	} );

	test( 'a category pill narrows the list under its heading, scrolls up and reports it', async () => {
		renderDiscover();

		const seo = screen.getByRole( 'button', { name: /^SEO/ } );
		await user.click( seo );

		expect( seo ).toHaveAttribute( 'aria-pressed', 'true' );
		expect( pageScroll ).toHaveBeenCalledWith( expect.objectContaining( { top: 0 } ) );
		expect(
			screen.getAllByRole( 'heading', { level: 3 } ).map( node => node.textContent )
		).toEqual( [ 'SEO2' ] );
		expect( cards() ).toEqual( [ 'SEO audit', 'Write meta descriptions' ] );
		expect( analytics.tracks.recordEvent ).toHaveBeenCalledWith(
			'jetpack_ai_hub_discover_filtered',
			expect.objectContaining( { category: 'seo-ai-search' } )
		);
	} );

	test( 'the Good first skills pill leads with the site-wide checks, whatever the catalog order', async () => {
		window.jetpackAiSettings.skills = {
			...SKILLS_INDEX,
			skills: [ ...SKILLS_INDEX.skills ].reverse(),
		};
		renderDiscover();

		await user.click( screen.getByRole( 'button', { name: /^Good first skills/ } ) );

		expect( cards() ).toEqual( [ 'SEO audit', 'Security checkup' ] );
	} );

	test( 'the More menu holds the other categories and closes on pick', async () => {
		renderDiscover();

		await user.click( screen.getByRole( 'button', { name: 'More categories' } ) );
		await user.click( await screen.findByRole( 'menuitemradio', { name: /Security/ } ) );

		expect( cards() ).toEqual( [ 'Security checkup' ] );
		await waitFor( () => expect( screen.queryByRole( 'menu' ) ).not.toBeInTheDocument() );
		expect(
			screen.getByRole( 'button', { name: 'More categories, Security selected' } )
		).toBeVisible();
	} );

	test( 'pills follow the set category order, then the rest by size', () => {
		window.jetpackAiSettings.skills = {
			...SKILLS_INDEX,
			categories: [ ...SKILLS_INDEX.categories ].reverse(),
		};
		renderDiscover();

		const group = screen.getByRole( 'group', { name: 'Filter skills by category' } );
		const pills = within( group )
			.getAllByRole( 'button' )
			.map( pill => pill.textContent );
		expect( pills ).toEqual( [ 'All 7', 'Good first skills 2', 'SEO 2', 'Performance 1', 'More' ] );
	} );

	test( 'category pills lead with their icon, which stays out of the name; All has none', () => {
		renderDiscover();

		const group = screen.getByRole( 'group', { name: 'Filter skills by category' } );
		const all = within( group ).getByRole( 'button', { name: 'All 7' } );
		const seo = within( group ).getByRole( 'button', { name: 'SEO 2' } );
		expect( all ).toHaveAttribute( 'aria-pressed', 'true' );
		expect( all.innerHTML ).not.toContain( '<svg' );
		expect( seo.innerHTML ).toMatch( /^<svg/ );
	} );

	test( 'the narrow-width select lists every category with a count and filters', async () => {
		renderDiscover();

		const select = screen.getByRole( 'combobox', { name: 'Filter skills by category' } );
		expect( select ).toHaveTextContent( 'All (7)' );
		await user.click( select );
		const options = ( await screen.findAllByRole( 'option' ) ).map( node => node.textContent );
		expect( options[ 0 ] ).toBe( 'All (7)' );
		expect( options ).toContain( 'SEO (2)' );
		expect( options ).toContain( 'Security (1)' );
		await user.click( screen.getByRole( 'option', { name: 'Security (1)' } ) );

		expect( cards() ).toEqual( [ 'Security checkup' ] );
		expect( select ).toHaveTextContent( 'Security (1)' );
		expect( analytics.tracks.recordEvent ).toHaveBeenCalledWith(
			'jetpack_ai_hub_discover_filtered',
			expect.objectContaining( { category: 'security' } )
		);
		// The wide layout follows along: the More pill now shows the pick.
		expect(
			screen.getByRole( 'button', { name: 'More categories, Security selected' } )
		).toBeVisible();
	} );

	test( 'a search with no match shows the empty state', async () => {
		renderDiscover();

		await user.type( screen.getByRole( 'searchbox', { name: 'Search skills' } ), 'zzzz' );

		expect( cards() ).toEqual( [] );
		expect( screen.getByText( 'No skills match “zzzz”' ) ).toBeVisible();
		expect( leadingEmptyAction() ).toBe( 'Suggest a skill' );
		expect( screen.getByRole( 'searchbox', { name: 'Search skills' } ) ).toBeVisible();
	} );

	test( 'a search is recorded once typing settles, by its result count and never its text', async () => {
		renderDiscover();

		await user.type( screen.getByRole( 'searchbox', { name: 'Search skills' } ), 'zzzz' );

		await waitFor(
			() =>
				expect( analytics.tracks.recordEvent ).toHaveBeenCalledWith(
					'jetpack_ai_hub_discover_searched',
					expect.objectContaining( { results: 0, category: 'all' } )
				),
			{ timeout: 3000 }
		);
		const searches = analytics.tracks.recordEvent.mock.calls.filter(
			( [ name ] ) => name === 'jetpack_ai_hub_discover_searched'
		);
		expect( searches ).toHaveLength( 1 );
		expect( JSON.stringify( searches ) ).not.toContain( 'zzzz' );
	} );

	describe( 'announcements', () => {
		beforeEach( () => jest.useFakeTimers() );

		test.each( [
			[ 'opens while it waits is recorded but not announced', false ],
			[ 'was already open is announced', true ],
		] )( 'a search whose skill panel %s', async ( _, panelFirst ) => {
			window.history.replaceState( null, '', '/wp-admin/admin.php?page=jetpack-ai#/skills' );
			renderDiscover();
			const typist = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
			const openPanel = () =>
				typist.click( within( card( 'SEO audit' ) ).getByRole( 'link', { name: /View skill/ } ) );
			if ( panelFirst ) {
				await openPanel();
			}
			await typeSearch( 'seo' );
			if ( ! panelFirst ) {
				await openPanel();
			}
			settle();

			expect( !! screen.queryByText( ANNOUNCEMENT ) ).toBe( panelFirst );
			expect( analytics.tracks.recordEvent ).toHaveBeenCalledWith(
				'jetpack_ai_hub_discover_searched',
				expect.anything()
			);
			window.history.replaceState( null, '', '/' );
		} );

		test.each( [
			[ 'inbox', '1 skill found.' ],
			[ 'zzzz', 'No skills found.' ],
		] )(
			'a search for "%s" announces "%s" only once typing settles',
			async ( text, announcement ) => {
				renderDiscover();

				await typeSearch( text );
				settle( SEARCH_SETTLE_MS - 1 );
				expect( screen.queryByText( ANNOUNCEMENT ) ).not.toBeInTheDocument();

				settle( 1 );
				expect( screen.getByText( announcement ) ).toHaveAttribute( 'aria-live', 'polite' );
			}
		);

		test( 'clearing a settled search announces the full count, and records no search', async () => {
			renderDiscover();
			settle();
			expect( screen.queryByText( ANNOUNCEMENT ) ).not.toBeInTheDocument();

			await typeSearch( 'inbox' );
			settle();
			analytics.tracks.recordEvent.mockClear();
			await typeSearch( '' );
			settle();

			expect( screen.getByText( '7 skills found.' ) ).toBeInTheDocument();
			expect( analytics.tracks.recordEvent ).not.toHaveBeenCalledWith(
				'jetpack_ai_hub_discover_searched',
				expect.anything()
			);
		} );

		test( 'a search typed while the catalog loads announces the count once it arrives', async () => {
			let arrive;
			window.jetpackAiSettings.skills = null;
			apiFetch.mockImplementation( () => new Promise( resolve => ( arrive = resolve ) ) );
			renderDiscover();

			await typeSearch( 'inbox' );
			settle();
			expect( screen.queryByText( ANNOUNCEMENT ) ).not.toBeInTheDocument();

			await act( async () => arrive( SKILLS_INDEX ) );
			settle();
			expect( screen.getByText( '1 skill found.' ) ).toBeInTheDocument();
		} );
	} );

	test( 'the clear button empties the search and keeps focus in it', async () => {
		renderDiscover();
		const search = screen.getByRole( 'searchbox', { name: 'Search skills' } );
		expect( screen.queryByRole( 'button', { name: 'Clear search' } ) ).not.toBeInTheDocument();

		await user.type( search, 'zzzz' );
		await user.click( screen.getByRole( 'button', { name: 'Clear search' } ) );

		expect( search ).toHaveValue( '' );
		expect( search ).toHaveFocus();
		expect( new Set( cards() ).size ).toBe( 7 );
		expect( screen.queryByRole( 'button', { name: 'Clear search' } ) ).not.toBeInTheDocument();
	} );

	test( 'search matches the description as well as the title', async () => {
		renderDiscover();

		await user.type( screen.getByRole( 'searchbox', { name: 'Search skills' } ), 'inbox' );

		expect( cards() ).toEqual( [ 'Build a contact form' ] );
	} );

	test( 'hides Ask WordPress Agent until the agent can take a prompt', async () => {
		renderDiscover();
		await openMenu( 'SEO audit' );

		await expect(
			screen.findByRole( 'menuitem', { name: /Open in Claude/ } )
		).resolves.toBeVisible();
		expect(
			screen.queryByRole( 'menuitem', { name: /Ask WordPress Agent/ } )
		).not.toBeInTheDocument();
	} );

	test( 'Ask WordPress Agent opens a new chat with the prompt in the composer', async () => {
		const actions = {
			isReady: true,
			chatNavigate: jest.fn(),
			setChatOpen: jest.fn(),
			setChatInput: jest.fn(),
		};
		window.__agentsManagerActions = actions;
		renderDiscover();
		await openMenu( 'SEO audit' );
		await user.click( await screen.findByRole( 'menuitem', { name: /Ask WordPress Agent/ } ) );

		expect( actions.chatNavigate ).toHaveBeenCalledWith( '/' );
		expect( actions.setChatOpen ).toHaveBeenCalledWith( true );
		expect( actions.setChatInput ).toHaveBeenCalledWith( SEO_PROMPT );
	} );

	test( 'the WordPress Agent appears once the Agents Manager reports ready', async () => {
		renderDiscover();
		act( () => {
			window.__agentsManagerActions = { isReady: true, setChatInput: jest.fn() };
			window.dispatchEvent( new Event( 'agents-manager-ready' ) );
		} );
		await openMenu( 'SEO audit' );

		await expect(
			screen.findByRole( 'menuitem', { name: /Ask WordPress Agent/ } )
		).resolves.toBeVisible();
	} );

	test( 'Open in Claude copies the prompt and opens Claude with it', async () => {
		renderDiscover();
		await openMenu( 'SEO audit' );
		await user.click( await screen.findByRole( 'menuitem', { name: /Open in Claude/ } ) );

		expect( writeText ).toHaveBeenCalledWith( SEO_PROMPT );
		expect( window.open ).toHaveBeenCalledWith(
			'https://claude.ai/new?q=' + encodeURIComponent( SEO_PROMPT ),
			'_blank',
			'noopener,noreferrer'
		);
		await expect(
			screen.findByText( 'Prompt copied. Opening Claude…', IGNORE_A11Y )
		).resolves.toBeInTheDocument();
		expect( analytics.tracks.recordEvent ).toHaveBeenCalledWith(
			'jetpack_ai_hub_discover_skill_sent',
			expect.objectContaining( {
				skill: 'site-seo-audit',
				agent: 'claude',
				location: 'card',
				outcome: 'sent',
			} )
		);
	} );

	test( 'Open in ChatGPT uses its own address', async () => {
		renderDiscover();
		await openMenu( 'SEO audit' );
		await user.click( await screen.findByRole( 'menuitem', { name: /Open in ChatGPT/ } ) );

		expect( window.open ).toHaveBeenCalledWith(
			'https://chatgpt.com/?q=' + encodeURIComponent( SEO_PROMPT ),
			'_blank',
			'noopener,noreferrer'
		);
	} );

	test( 'Claude and ChatGPT always open straight away, with nothing to connect first', async () => {
		renderDiscover();
		await openMenu( 'SEO audit' );
		const claude = await screen.findByRole( 'menuitem', { name: /Open in Claude/ } );
		const chatgpt = screen.getByRole( 'menuitem', { name: /Open in ChatGPT/ } );
		// Nothing else in the label; the new tab is said to assistive tech.
		expect( claude ).toHaveAccessibleName( 'Open in Claude (opens in a new tab)' );
		expect( chatgpt ).toHaveAccessibleName( 'Open in ChatGPT (opens in a new tab)' );
		await user.click( claude );

		expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
		expect( window.open ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'Copy for another agent copies the prompt', async () => {
		renderDiscover();
		await openMenu( 'SEO audit' );
		await user.click( await screen.findByRole( 'menuitem', { name: /Copy for another agent/ } ) );

		expect( writeText ).toHaveBeenCalledWith( SEO_PROMPT );
		await expect( screen.findByText( 'Prompt copied', IGNORE_A11Y ) ).resolves.toBeInTheDocument();
		expect( analytics.tracks.recordEvent ).toHaveBeenCalledWith(
			'jetpack_ai_hub_discover_skill_sent',
			expect.objectContaining( { agent: 'copy', location: 'card', outcome: 'sent' } )
		);
	} );

	test( 'says so when the browser refuses the copy, and records it as failed', async () => {
		writeText.mockImplementation( () => Promise.reject( new Error( 'denied' ) ) );
		renderDiscover();
		await openMenu( 'SEO audit' );
		await user.click( await screen.findByRole( 'menuitem', { name: /Copy for another agent/ } ) );

		await expect(
			screen.findByText( 'Couldn’t copy the prompt.', IGNORE_A11Y )
		).resolves.toBeInTheDocument();
		const sent = analytics.tracks.recordEvent.mock.calls.filter(
			( [ name ] ) => name === 'jetpack_ai_hub_discover_skill_sent'
		);
		expect( sent ).toHaveLength( 1 );
		expect( sent[ 0 ][ 1 ] ).toMatchObject( { agent: 'copy', outcome: 'copy_failed' } );
	} );

	// The skill itself shows in boot's side panel; see skill-panel.test.jsx.
	test( 'View skill opens the skill’s side panel rather than a page', async () => {
		window.history.replaceState( null, '', '/wp-admin/admin.php?page=jetpack-ai#/skills' );
		renderDiscover();
		await user.click( within( card( 'SEO audit' ) ).getByRole( 'link', { name: /View skill/ } ) );

		const route = new URL( window.location.href ).searchParams.get( 'p' );
		expect( route ).toBe( '/?skill=site-seo-audit' );
		expect( window.location.hash ).toBe( '#/skills' );
		// The list stays where it was, beside the panel.
		expect( new Set( cards() ).size ).toBe( 7 );
		window.history.replaceState( null, '', '/' );
	} );
} );
