import { AI_USAGE_CHANGE_EVENT } from '@automattic/jetpack-my-jetpack/header-controls';
import { act, render, screen, waitFor, waitForElementToBeRemoved } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { speak } from '@wordpress/a11y';
import apiFetch from '@wordpress/api-fetch';
import analytics from 'lib/analytics';
import { isCatalogPending, resetCatalog } from '../../discover/skills';
import { SKILLS_INDEX } from '../../discover/test/fixtures';
import AiOverview from '../index';
import {
	depletedPayload,
	fairUsagePayload,
	freePayload,
	paidPayload,
	tieredPayload,
} from './fixtures';

// The usage hook fetches through @wordpress/api-fetch; stub it so nothing
// hits the network and each test controls the response.
jest.mock( '@wordpress/api-fetch' );
// The card announces the start and the end of the usage fetch through
// @wordpress/a11y's persistent live regions; stub it so both are assertable.
jest.mock( '@wordpress/a11y', () => ( { speak: jest.fn() } ) );
// The component imports the webpack-aliased 'lib/analytics', which does not
// resolve under jest; provide it virtually.
jest.mock( 'lib/analytics', () => ( { tracks: { recordEvent: jest.fn() } } ), { virtual: true } );

const callsFor = eventName =>
	analytics.tracks.recordEvent.mock.calls
		.filter( call => call[ 0 ] === eventName )
		.map( call => call[ 1 ] );

// jsdom does not implement navigation; cancel the anchors' default action so
// clicks still reach React's handlers without a jsdom "not implemented" error.
const cancelNavigation = event => event.preventDefault();
beforeEach( () => {
	document.addEventListener( 'click', cancelNavigation );
	// Given a catalog, so the hero asks for none. The connect self-hosted tests flip isSelfHosted here.
	window.jetpackAiSettings = { skills: SKILLS_INDEX };
} );

afterEach( () => {
	delete window.jetpackAiSettings;
	resetCatalog();
	jest.resetAllMocks();
	document.removeEventListener( 'click', cancelNavigation );
} );

const PROPS = {
	blogId: 1,
	activityLogUrl: 'https://example.com/activity',
	upgradeUrl: 'https://example.com/upgrade',
	showActivityLog: true,
};

// The design-system Notice mirrors its text into a hidden wp.a11y.speak live
// region, so a bare text query matches twice. Ignore that region.
const IGNORE_A11Y = { ignore: 'script, style, .a11y-speak-region' };

describe( 'AiOverview', () => {
	test( 'free tier: renders remaining requests against the free limit', async () => {
		apiFetch.mockResolvedValueOnce( freePayload() );

		render( <AiOverview { ...PROPS } /> );

		// Free sites must get the full view — there is no plan gate. The card
		// counts what is AVAILABLE (limit − used), not what was used.
		await expect( screen.findByText( '8' ) ).resolves.toBeInTheDocument();
		expect( screen.getByText( '20' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Available requests' ) ).toBeInTheDocument();
		const meter = screen.getByRole( 'meter', { hidden: true } );
		expect( meter ).toHaveValue( 8 );
		expect( meter ).toHaveAttribute( 'aria-valuemax', '20' );
	} );

	test( 'upsell: with requests left, the card pitches upgrading before they run out', async () => {
		apiFetch.mockResolvedValueOnce( freePayload() );

		render( <AiOverview { ...PROPS } /> );

		// Same layout as the depleted state, softer copy: the upsell shows
		// whenever an upgrade is on offer, not just at zero.
		await expect(
			screen.findByRole( 'heading', { level: 2, name: 'Upgrade Jetpack AI' } )
		).resolves.toBeInTheDocument();
		expect(
			screen.getByText(
				'Draft, rewrite, and illustrate posts without leaving the editor. Upgrade before you run out.'
			)
		).toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: 'Upgrade' } ) ).toHaveAttribute(
			'href',
			'https://example.com/upgrade'
		);
		// No plan label anywhere — plan details live in My Jetpack.
		expect( screen.queryByText( 'Free' ) ).not.toBeInTheDocument();
	} );

	test( 'meter a11y: decorative bar, the text carries the counts', async () => {
		apiFetch.mockResolvedValueOnce( freePayload() );

		render( <AiOverview { ...PROPS } /> );

		// The bar and the loose value/limit nodes are decorative; one hidden,
		// fully translatable sentence carries the counts, so nothing is read
		// twice and no bare percentage is announced.
		await expect( screen.findByText( '8' ) ).resolves.toBeInTheDocument();
		expect( screen.queryByRole( 'meter' ) ).not.toBeInTheDocument();
		expect( screen.getByRole( 'meter', { hidden: true } ) ).toBeInTheDocument();
		expect( screen.getByText( '8 of 20 requests available' ) ).toBeInTheDocument();
	} );

	test( 'depleted: the copy hardens at zero requests', async () => {
		apiFetch.mockResolvedValueOnce( depletedPayload() );

		render( <AiOverview { ...PROPS } /> );

		await expect(
			screen.findByRole( 'heading', { level: 2, name: 'You’ve used all your requests' } )
		).resolves.toBeInTheDocument();
		expect(
			screen.getByText(
				'Upgrade to keep drafting, rewriting, and illustrating without leaving the editor.'
			)
		).toBeInTheDocument();
		// The requests readout keeps the standard card's shape and a11y: the
		// hidden sentence carries the counts, the empty bar stays decorative.
		expect( screen.getByText( '0' ) ).toBeInTheDocument();
		expect( screen.getByText( '20' ) ).toBeInTheDocument();
		expect( screen.getByText( '0 of 20 requests available' ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'meter' ) ).not.toBeInTheDocument();
		expect( screen.getByRole( 'meter', { hidden: true } ) ).toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: 'Upgrade' } ) ).toHaveAttribute(
			'href',
			'https://example.com/upgrade'
		);
		// No plan label anywhere — plan details live in My Jetpack.
		expect( screen.queryByText( 'Free' ) ).not.toBeInTheDocument();
		// The depleted state keeps its own, harder pitch.
		expect(
			screen.queryByRole( 'heading', { name: 'Upgrade Jetpack AI' } )
		).not.toBeInTheDocument();
	} );

	test( 'depleted: without an upgrade URL, the standard card stays', async () => {
		// Zero available with nowhere to upgrade to: the upsell copy is a
		// pitch for a button that could not exist, so it must not show.
		apiFetch.mockResolvedValueOnce( depletedPayload() );

		render( <AiOverview { ...PROPS } upgradeUrl={ undefined } /> );

		await expect( screen.findByText( '0' ) ).resolves.toBeInTheDocument();
		expect( screen.getByText( 'Available requests' ) ).toBeInTheDocument();
		expect(
			screen.queryByRole( 'heading', { name: 'You’ve used all your requests' } )
		).not.toBeInTheDocument();
		expect( screen.queryByRole( 'link', { name: 'Upgrade' } ) ).not.toBeInTheDocument();
	} );

	test.each( [
		[ 'against its limit', fairUsagePayload( 500 ), [ '160', '500', 'Resets Sep 1' ] ],
		[
			'that the server says is over its limit',
			{ ...fairUsagePayload(), 'is-over-limit': true },
			[ '0', '3,000', 'Limit reached · resets Sep 1' ],
		],
	] )( 'paid: the card counts this period %s, with no upgrade', async ( _, payload, lines ) => {
		apiFetch.mockResolvedValueOnce( payload );

		render( <AiOverview { ...PROPS } /> );

		for ( const line of lines ) {
			await expect( screen.findByText( line ) ).resolves.toBeInTheDocument();
		}
		expect( screen.queryByRole( 'link', { name: 'Upgrade' } ) ).not.toBeInTheDocument();
	} );

	test.each( [
		[ 'without a fair-usage limit', paidPayload(), undefined ],
		[
			'over a fair-usage limit its payload leaves out',
			{ ...paidPayload(), 'is-over-limit': true },
			undefined,
		],
		[
			'with a count the server failed to read',
			{
				...fairUsagePayload(),
				'usage-period': { ...fairUsagePayload()[ 'usage-period' ], 'requests-count': false },
			},
			undefined,
		],
		[ 'on WordPress.com', fairUsagePayload(), false ],
	] )( 'paid %s: no usage card at all', async ( _, payload, isSelfHosted ) => {
		window.jetpackAiSettings.isSelfHosted = isSelfHosted;
		apiFetch.mockResolvedValueOnce( payload );

		// Without a named plan the upsell placeholder holds the slot, which is
		// also the only queryable handle for "the fetch settled".
		const { container } = render( <AiOverview { ...PROPS } /> );

		/* eslint-disable testing-library/no-container, testing-library/no-node-access --
		   The skeleton bars are decorative and aria-hidden, so Testing Library
		   has no query that reaches them; the layout class is the only handle. */
		await waitForElementToBeRemoved( () =>
			container.querySelector( '.jetpack-ai-overview__upsell' )
		);
		/* eslint-enable testing-library/no-container, testing-library/no-node-access */
		expect( screen.queryByText( 'Unlimited' ) ).not.toBeInTheDocument();
		expect( screen.queryByText( 'Available requests' ) ).not.toBeInTheDocument();
		expect( screen.queryByRole( 'meter', { hidden: true } ) ).not.toBeInTheDocument();
		expect( screen.queryByRole( 'link', { name: 'Upgrade' } ) ).not.toBeInTheDocument();
		expect( speak ).not.toHaveBeenCalledWith(
			expect.stringMatching( /requests available/ ),
			'polite'
		);
		// The rest of the tab is unaffected.
		expect(
			screen.getByRole( 'heading', { level: 2, name: 'Run your site from your AI agent' } )
		).toBeInTheDocument();
	} );

	test( 'fixed tier: no usage card', async () => {
		apiFetch.mockResolvedValueOnce( tieredPayload() );

		const { container } = render( <AiOverview { ...PROPS } /> );

		/* eslint-disable testing-library/no-container, testing-library/no-node-access --
		   The skeleton bars are decorative and aria-hidden, so Testing Library
		   has no query that reaches them; the layout class is the only handle. */
		await waitForElementToBeRemoved( () =>
			container.querySelector( '.jetpack-ai-overview__upsell' )
		);
		/* eslint-enable testing-library/no-container, testing-library/no-node-access */
		expect( screen.queryByText( 'Available requests' ) ).not.toBeInTheDocument();
		expect( screen.queryByRole( 'link', { name: 'Upgrade' } ) ).not.toBeInTheDocument();
	} );

	test( 'standard card: a free site without an upgrade URL shows no plan label either', async () => {
		apiFetch.mockResolvedValueOnce( freePayload() );

		render( <AiOverview { ...PROPS } upgradeUrl={ undefined } planName="Jetpack Complete" /> );

		await expect( screen.findByText( '8' ) ).resolves.toBeInTheDocument();
		expect( screen.queryByText( 'Free' ) ).not.toBeInTheDocument();
		expect( screen.queryByText( 'Jetpack Complete' ) ).not.toBeInTheDocument();
	} );

	test( 'sections: headed at level two under the page title', async () => {
		apiFetch.mockResolvedValueOnce( freePayload() );

		render( <AiOverview { ...PROPS } /> );

		await expect(
			screen.findByRole( 'heading', { level: 2, name: 'Documentation' } )
		).resolves.toBeInTheDocument();
		expect(
			screen.getByRole( 'heading', { level: 2, name: 'Run your site from your AI agent' } )
		).toBeInTheDocument();
	} );

	test( 'upgrade: links to the shared upgrade URL', async () => {
		apiFetch.mockResolvedValueOnce( freePayload() );

		render( <AiOverview { ...PROPS } /> );

		const upgrade = await screen.findByRole( 'link', { name: 'Upgrade' } );
		expect( upgrade ).toHaveAttribute( 'href', 'https://example.com/upgrade' );
	} );

	test( 'loading: the usage card shows a skeleton while docs and activity render immediately', () => {
		// A held promise keeps the usage fetch in flight for the whole test.
		apiFetch.mockReturnValueOnce( new Promise( () => {} ) );

		render( <AiOverview { ...PROPS } /> );

		// The placeholder bars are decorative (Skeleton sets aria-hidden), so the
		// loading state is announced rather than mounted as a live region.
		expect( speak ).toHaveBeenCalledWith( 'Loading your AI usage…', 'polite' );
		// The remote usage call must not block the static sections.
		expect( screen.getByRole( 'link', { name: /Activity Log/ } ) ).toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: /MCP integration guide/ } ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'meter', { hidden: true } ) ).not.toBeInTheDocument();
	} );

	test( 'load failure: the usage card shows an error notice; docs and activity remain', async () => {
		apiFetch.mockRejectedValueOnce( new Error( 'Unable to fetch the requested data.' ) );

		render( <AiOverview { ...PROPS } /> );

		await expect(
			screen.findByText( 'Unable to fetch the requested data.', IGNORE_A11Y )
		).resolves.toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: /Activity Log/ } ) ).toBeInTheDocument();
		expect(
			screen.getByRole( 'link', { name: /Available MCP capabilities/ } )
		).toBeInTheDocument();
	} );

	test( 'activity log: renders as a link to the site activity log', async () => {
		apiFetch.mockResolvedValueOnce( freePayload() );

		render( <AiOverview { ...PROPS } /> );

		const row = await screen.findByRole( 'link', { name: /Activity Log/ } );
		// Same-site row: no new tab, unlike the connect buttons.
		expect( row ).not.toHaveAttribute( 'target' );
		expect( row ).toHaveAttribute( 'href', 'https://example.com/activity' );
	} );

	test( 'activity log: promises AI agent actions when the link is filtered', async () => {
		apiFetch.mockResolvedValueOnce( freePayload() );

		render( <AiOverview { ...PROPS } activityLogFiltered /> );

		await expect(
			screen.findByText( 'Review recent actions taken by AI agents on your site.' )
		).resolves.toBeInTheDocument();
	} );

	test( 'activity log: describes all actions when the link is not filtered', async () => {
		apiFetch.mockResolvedValueOnce( freePayload() );

		render( <AiOverview { ...PROPS } activityLogFiltered={ false } /> );

		await expect(
			screen.findByText( 'Review recent actions on your site.' )
		).resolves.toBeInTheDocument();
		expect(
			screen.queryByText( 'Review recent actions taken by AI agents on your site.' )
		).not.toBeInTheDocument();
	} );

	test( 'activity log: absent without the MCP preconditions', async () => {
		apiFetch.mockResolvedValueOnce( freePayload() );

		render( <AiOverview { ...PROPS } showActivityLog={ false } /> );

		await expect( screen.findByText( 'Available requests' ) ).resolves.toBeInTheDocument();
		expect( screen.queryByRole( 'link', { name: /Activity Log/ } ) ).not.toBeInTheDocument();
	} );

	test( 'usage cannot be loaded: no card, and no request that could only fail', async () => {
		render( <AiOverview { ...PROPS } canLoadUsage={ false } /> );

		expect( screen.queryByText( 'Available requests' ) ).not.toBeInTheDocument();
		expect( screen.queryByRole( 'link', { name: 'Upgrade' } ) ).not.toBeInTheDocument();
		expect( apiFetch ).not.toHaveBeenCalled();
		// The rest of the tab is unrelated to AI billing and stays.
		expect( screen.getByText( 'Documentation' ) ).toBeInTheDocument();
	} );

	test( 'no notice: the card is there from the first paint and asks straight away', () => {
		// A held promise keeps the fetch in flight, so this is the first frame.
		apiFetch.mockReturnValueOnce( new Promise( () => {} ) );

		render( <AiOverview { ...PROPS } /> );

		// The placeholder holds the card's space rather than the layout moving later.
		expect( speak ).toHaveBeenCalledWith( 'Loading your AI usage…', 'polite' );
		expect( apiFetch ).toHaveBeenCalled();
	} );

	test( 'activity log: absent without an activityLogUrl', async () => {
		apiFetch.mockResolvedValueOnce( freePayload() );

		render(
			<AiOverview blogId={ PROPS.blogId } upgradeUrl={ PROPS.upgradeUrl } showActivityLog />
		);

		await expect( screen.findByText( 'Available requests' ) ).resolves.toBeInTheDocument();
		expect( screen.queryByRole( 'link', { name: /Activity Log/ } ) ).not.toBeInTheDocument();
	} );

	test( 'walkthrough videos: the section is gone', async () => {
		apiFetch.mockResolvedValueOnce( freePayload() );

		render( <AiOverview { ...PROPS } /> );

		await expect( screen.findByText( 'Available requests' ) ).resolves.toBeInTheDocument();

		expect(
			screen.queryByRole( 'heading', { name: 'Walkthrough videos' } )
		).not.toBeInTheDocument();
		expect(
			screen.queryByRole( 'link', { name: /Connect your site to Claude/ } )
		).not.toBeInTheDocument();
	} );

	test( 'documentation: one card, a row per guide, through the redirect service', async () => {
		apiFetch.mockResolvedValueOnce( freePayload() );

		render( <AiOverview { ...PROPS } /> );

		// Settle the usage fetch so it cannot update state after the test body.
		await expect( screen.findByText( 'Available requests' ) ).resolves.toBeInTheDocument();

		// Each guide is a nav row with its own description, opening in a new tab.
		const rows = {
			'MCP integration guide': [
				'jetpack-ai-hub-overview-docs-mcp-guide',
				'Connect an AI agent to your site.',
			],
			'AI features overview': [
				'jetpack-ai-hub-overview-docs-features',
				'Everything Jetpack AI can do on your site.',
			],
			'Usage & upgrades': [
				'jetpack-ai-hub-overview-docs-billing',
				'How requests, plans, and upgrades work.',
			],
			'Available MCP capabilities': [
				'jetpack-ai-hub-overview-docs-mcp-tools',
				'What a connected agent can read and change.',
			],
		};
		const links = [];
		for ( const [ name, [ slug, description ] ] of Object.entries( rows ) ) {
			const link = screen.getByRole( 'link', { name: new RegExp( name ) } );
			expect( link ).toHaveAttribute( 'href', expect.stringMatching( `source=${ slug }(&|$)` ) );
			expect( link ).toHaveAccessibleDescription( description );
			expect( link ).toHaveAttribute( 'target', '_blank' );
			links.push( link );
		}
		// All four share one card.
		/* eslint-disable testing-library/no-node-access -- the card is a plain
		   container with no role, so its class is the only handle. */
		const cards = new Set( links.map( link => link.closest( '.jetpack-ai-overview__docs' ) ) );
		/* eslint-enable testing-library/no-node-access */
		expect( cards.size ).toBe( 1 );
		expect( [ ...cards ][ 0 ] ).not.toBeNull();
	} );

	test( 'tracks: a documentation row click records its slug', async () => {
		apiFetch.mockResolvedValueOnce( freePayload() );

		render( <AiOverview { ...PROPS } /> );
		await expect( screen.findByText( 'Available requests' ) ).resolves.toBeInTheDocument();

		await userEvent.click( screen.getByRole( 'link', { name: /Usage & upgrades/ } ) );
		expect( callsFor( 'jetpack_ai_hub_link_click' ) ).toEqual( [
			expect.objectContaining( {
				link_type: 'docs',
				link: 'jetpack-ai-hub-overview-docs-billing',
			} ),
		] );
	} );

	test( 'documentation: a paid WordPress.com site gets the WordPress.com guides', async () => {
		window.jetpackAiSettings.isSelfHosted = false;
		apiFetch.mockResolvedValueOnce( paidPayload() );

		render( <AiOverview { ...PROPS } /> );

		// The credits row waits for the fetch, so finding it settles the fetch too.
		await expect( screen.findByRole( 'link', { name: /AI credits/ } ) ).resolves.toHaveAttribute(
			'href',
			expect.stringMatching( 'source=jetpack-ai-hub-overview-docs-billing-wpcom(&|$)' )
		);
		expect( screen.getByText( 'How monthly AI credits and top-ups work.' ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'link', { name: /Usage & upgrades/ } ) ).not.toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: /MCP integration guide/ } ) ).toHaveAttribute(
			'href',
			expect.stringMatching( 'source=jetpack-ai-hub-overview-docs-mcp-guide-wpcom(&|$)' )
		);
		expect( screen.getByRole( 'link', { name: /AI features overview/ } ) ).toHaveAttribute(
			'href',
			expect.stringMatching( 'source=jetpack-ai-hub-overview-docs-features-wpcom(&|$)' )
		);
		expect( screen.getByText( 'The AI tools available on WordPress.com.' ) ).toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: /Available MCP capabilities/ } ) ).toHaveAttribute(
			'href',
			expect.stringMatching( 'source=jetpack-ai-hub-overview-docs-mcp-tools-wpcom(&|$)' )
		);
	} );

	test.each( [
		[ 'a free site', () => apiFetch.mockResolvedValueOnce( freePayload() ), 'Available requests' ],
		[
			'a site whose usage did not load',
			() => apiFetch.mockRejectedValueOnce( new Error( 'Unavailable' ) ),
			'Unavailable',
		],
	] )( 'documentation: on WordPress.com, %s gets no credits guide', async ( _, given, settled ) => {
		window.jetpackAiSettings.isSelfHosted = false;
		given();

		render( <AiOverview { ...PROPS } /> );
		await expect( screen.findByText( settled, IGNORE_A11Y ) ).resolves.toBeInTheDocument();

		expect(
			screen.queryByRole( 'link', { name: /AI credits|Usage & upgrades/ } )
		).not.toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: /AI features overview/ } ) ).toBeInTheDocument();
	} );

	test.each( [
		[
			'with requests left',
			freePayload,
			'Upgrade your plan',
			'A paid WordPress.com plan gives you unlimited requests. Upgrade before you run out.',
		],
		[
			'at zero requests',
			depletedPayload,
			'You’ve used all your requests',
			'Upgrade your WordPress.com plan for unlimited requests.',
		],
	] )(
		'upsell: a WordPress.com site is pitched a plan, %s',
		async ( _, payload, heading, pitch ) => {
			window.jetpackAiSettings.isSelfHosted = false;
			apiFetch.mockResolvedValueOnce( payload() );

			render( <AiOverview { ...PROPS } /> );

			await expect(
				screen.findByRole( 'heading', { level: 2, name: heading } )
			).resolves.toBeInTheDocument();
			expect( screen.getByText( pitch ) ).toBeInTheDocument();
			expect( screen.queryByText( 'Upgrade Jetpack AI' ) ).not.toBeInTheDocument();
		}
	);

	test( 'section order: opening with connect, usage, skills, activity log, documentation', async () => {
		apiFetch.mockResolvedValueOnce( freePayload() );

		render( <AiOverview { ...PROPS } /> );

		const usage = await screen.findByText( 'Available requests' );
		const sequence = [
			screen.getByRole( 'heading', { level: 2, name: 'Run your site from your AI agent' } ),
			screen.getByRole( 'link', { name: /^Connect Claude/ } ),
			// On a free plan the upgrade card comes before the skills.
			usage,
			screen.getByRole( 'group', { name: 'Start with a skill' } ),
			screen.getByRole( 'link', { name: /Activity Log/ } ),
			screen.getByRole( 'heading', { level: 2, name: 'Documentation' } ),
		];
		for ( let i = 1; i < sequence.length; i++ ) {
			// DOCUMENT_POSITION_FOLLOWING === 4.
			expect( sequence[ i - 1 ].compareDocumentPosition( sequence[ i ] ) ).toBe( 4 );
		}
	} );

	test( 'tracks: an Activity Log click records whether the link is filtered', async () => {
		apiFetch.mockResolvedValueOnce( freePayload() );

		render( <AiOverview { ...PROPS } activityLogFiltered /> );
		await expect( screen.findByText( 'Available requests' ) ).resolves.toBeInTheDocument();

		await userEvent.click( screen.getByRole( 'link', { name: /Activity Log/ } ) );
		expect( callsFor( 'jetpack_ai_hub_link_click' ) ).toEqual( [
			{
				site_type: 'jetpack',
				is_a11n: 'false',
				is_test: 'false',
				link_type: 'activity_log',
				link: 'activity_log',
				filtered: 'true',
			},
		] );
	} );

	test( 'tracks: a connect button click records the agent', async () => {
		window.jetpackAiSettings.isSelfHosted = true;
		apiFetch.mockResolvedValueOnce( freePayload() );

		render( <AiOverview { ...PROPS } /> );
		await expect( screen.findByText( 'Available requests' ) ).resolves.toBeInTheDocument();

		await userEvent.click( screen.getByRole( 'link', { name: /Connect ChatGPT/ } ) );
		expect( callsFor( 'jetpack_ai_hub_link_click' ) ).toEqual( [
			{
				site_type: 'jetpack',
				is_a11n: 'false',
				is_test: 'false',
				link_type: 'overview_connect',
				link: 'chatgpt',
			},
		] );
	} );

	test( 'connect: self-hosted buttons go through the redirect service', async () => {
		window.jetpackAiSettings.isSelfHosted = true;
		apiFetch.mockResolvedValueOnce( freePayload() );

		render( <AiOverview { ...PROPS } /> );

		// Settle the usage fetch so it cannot update state after the test body.
		await expect( screen.findByText( 'Available requests' ) ).resolves.toBeInTheDocument();

		const slugByName = {
			'Connect Claude': 'jetpack-ai-hub-overview-quick-start-claude-self-hosted',
			'Connect ChatGPT': 'jetpack-ai-hub-overview-quick-start-chatgpt-self-hosted',
		};
		for ( const [ name, slug ] of Object.entries( slugByName ) ) {
			const card = screen.getByRole( 'link', { name: new RegExp( name ) } );
			expect( card ).toHaveAttribute( 'href', expect.stringMatching( `source=${ slug }(&|$)` ) );
		}
	} );

	test( 'connect: WordPress.com buttons go through the redirect service', async () => {
		window.jetpackAiSettings.isSelfHosted = false;
		apiFetch.mockResolvedValueOnce( freePayload() );

		render( <AiOverview { ...PROPS } /> );
		await expect( screen.findByText( 'Available requests' ) ).resolves.toBeInTheDocument();

		expect( screen.getByRole( 'link', { name: /Connect Claude/ } ) ).toHaveAttribute(
			'href',
			expect.stringMatching( 'source=jetpack-ai-hub-overview-quick-start-claude(&|$)' )
		);
		expect( screen.getByRole( 'link', { name: /Connect ChatGPT/ } ) ).toHaveAttribute(
			'href',
			expect.stringMatching(
				'source=jetpack-ai-hub-overview-quick-start-chatgpt&query=open_in_app(&|$)'
			)
		);
	} );

	test( 'connect: each button opens in a new tab and says so', async () => {
		apiFetch.mockResolvedValueOnce( freePayload() );

		render( <AiOverview { ...PROPS } /> );

		await expect( screen.findByText( 'Available requests' ) ).resolves.toBeInTheDocument();

		for ( const title of [ 'Connect Claude', 'Connect ChatGPT' ] ) {
			// The new-tab warning rides in the accessible NAME — descriptions
			// are often skipped when scanning links; the description carries
			// only the row's own copy.
			const card = screen.getByRole( 'link', {
				name: new RegExp( `${ title }.*\\(opens in a new tab\\)` ),
			} );
			expect( card ).not.toHaveAccessibleDescription( /\(opens in a new tab\)/ );
			expect( card ).toHaveAttribute( 'target', '_blank' );
			expect( card ).toHaveAttribute( 'rel', 'noopener noreferrer' );
		}
	} );
	test( 'connect: with MCP access off, the opening points at Settings', () => {
		render( <AiOverview { ...PROPS } canLoadUsage={ false } isMcpEnabled={ false } /> );

		expect( screen.getByRole( 'link', { name: 'Settings' } ) ).toBeInTheDocument();
	} );

	test( 'skills: a catalog that fails to load leaves the rest of the tab', async () => {
		window.jetpackAiSettings = { skills: null };
		apiFetch.mockRejectedValue( new Error( 'Unavailable' ) );

		render( <AiOverview { ...PROPS } canLoadUsage={ false } /> );

		await waitFor( () => expect( isCatalogPending() ).toBe( false ) );
		expect(
			screen.getByRole( 'heading', { level: 2, name: 'Run your site from your AI agent' } )
		).toBeInTheDocument();
		expect( screen.queryByText( 'Start with a skill' ) ).not.toBeInTheDocument();
		expect( screen.getByText( 'Documentation' ) ).toBeInTheDocument();
	} );

	test.each( [
		[
			'answered',
			() => apiFetch.mockResolvedValueOnce( freePayload() ),
			'8 of 20 requests available',
		],
		[
			'failed',
			() => apiFetch.mockRejectedValueOnce( new Error( 'Unable to fetch the requested data.' ) ),
			'Unable to fetch the requested data.',
		],
	] )(
		'header menu: once its own request %s, the card shows the count the menu sent',
		async ( _, respond, ownResult ) => {
			respond();
			render( <AiOverview { ...PROPS } /> );
			await expect( screen.findByText( ownResult, IGNORE_A11Y ) ).resolves.toBeInTheDocument();

			act( () => {
				window.dispatchEvent(
					new CustomEvent( AI_USAGE_CHANGE_EVENT, {
						detail: { data: { ...freePayload(), 'requests-count': 15 } },
					} )
				);
			} );

			await expect(
				screen.findByText( '5 of 20 requests available' )
			).resolves.toBeInTheDocument();
			expect( screen.queryByText( ownResult, IGNORE_A11Y ) ).not.toBeInTheDocument();
		}
	);

	test( 'loading: announces the usage summary once the fetch lands', async () => {
		apiFetch.mockResolvedValueOnce( freePayload() );

		render( <AiOverview { ...PROPS } /> );

		await expect( screen.findByText( 'Available requests' ) ).resolves.toBeInTheDocument();
		// Removing a live region announces nothing, so completion has to be spoken. The
		// announcement trails the render it reports, so wait for it rather than assume it.
		await waitFor( () =>
			expect( speak ).toHaveBeenCalledWith( '8 of 20 requests available', 'polite' )
		);
	} );

	test.each( [
		[ 'a site that already names a plan', 'Jetpack Complete' ],
		[ 'a site whose plan cannot be known (Simple)', null ],
	] )( 'loading: %s gets no placeholder', ( _, planName ) => {
		// A held promise keeps the usage fetch in flight for the whole test.
		apiFetch.mockReturnValueOnce( new Promise( () => {} ) );

		const { container } = render( <AiOverview { ...PROPS } planName={ planName } /> );

		// A named plan means the likely outcome is no card at all — a skeleton
		// that then vanishes would be a resize for nothing, and announcing a
		// load that renders nothing is noise.
		/* eslint-disable testing-library/no-container, testing-library/no-node-access --
		   The placeholder bars are decorative and aria-hidden, so Testing Library
		   has no query that reaches them; the layout class is the only handle. */
		expect( container.querySelector( '.jetpack-ai-overview__upsell' ) ).toBeNull();
		expect( container.querySelector( '.jetpack-ai-overview__usage' ) ).toBeNull();
		/* eslint-enable testing-library/no-container, testing-library/no-node-access */
		expect( speak ).not.toHaveBeenCalled();
	} );
} );
