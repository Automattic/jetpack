import { useConnectionErrorNotice } from '@automattic/jetpack-connection';
import { act, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
import { dispatch, select } from '@wordpress/data';
import { SnackbarNotices, store as noticesStore } from '@wordpress/notices';
import analytics from 'lib/analytics';
import App from '../main';
// Compiles the lazy tab module before the tests run, so the flag test's 1s wait
// covers the render and not Jest's cold transform of DataViews on CI.
import '../scheduled-tasks/index';

// main.jsx imports the webpack-aliased 'lib/analytics', which doesn't resolve
// under jest — provide it virtually. (jest.mock is hoisted above the imports.)
jest.mock( 'lib/analytics', () => ( { tracks: { recordEvent: jest.fn() } } ), { virtual: true } );

// boot's layout renders the page's snackbars, so the app no longer mounts a
// list of its own. Pair them here to keep asserting on what a user reads.
const renderWithSnackbars = () =>
	render(
		<>
			<App />
			<SnackbarNotices />
		</>
	);
jest.mock( '@automattic/jetpack-ai-client/jwt', () => ( {
	__esModule: true,
	default: jest.fn(),
} ) );

jest.mock( '@automattic/jetpack-connection', () => ( {
	ConnectionError: () => <div data-testid="connection-error" />,
	useConnectionErrorNotice: jest.fn( () => ( { hasConnectionError: false } ) ),
} ) );
// Both settings hooks fetch through @wordpress/api-fetch; stub it so nothing
// hits the network and each test controls the GET/POST responses.
jest.mock( '@wordpress/api-fetch' );

// Swap Tabs for lightweight stand-ins; the real Notice/Stack are kept because
// the assertions below rely on them. The stand-ins keep the Base UI contracts
// main.jsx depends on: aria-selected marks the tab matching the Root value,
// a consumer onClick always runs, and onValueChange fires on click EXCEPT for
// the already-selected tab — which is why main.jsx needs its own onClick to
// leave a sub-view via the (selected) MCP tab.
jest.mock( '@wordpress/ui', () => {
	const actual = jest.requireActual( '@wordpress/ui' );
	const { createContext, createElement, useContext } = require( 'react' );
	const TabsContext = createContext( {} );
	const passthrough =
		tag =>
		( { children } ) =>
			createElement( tag, null, children );
	return {
		...actual,
		Tabs: {
			Root: ( { children, value, onValueChange } ) =>
				createElement( TabsContext.Provider, { value: { value, onValueChange } }, children ),
			List: passthrough( 'div' ),
			Tab: ( { children, value, onClick } ) => {
				const { value: selected, onValueChange } = useContext( TabsContext );
				const handleClick = event => {
					onClick?.( event );
					if ( value !== selected ) {
						onValueChange?.( value );
					}
				};
				return createElement(
					'button',
					{ role: 'tab', 'aria-selected': value === selected, onClick: handleClick },
					children
				);
			},
			Panel: passthrough( 'div' ),
		},
	};
} );

// A settings response with one usable, enabled feature row.
const enabledSettings = () => ( {
	host_allows_ai: true,
	master_enabled: true,
	is_connected: true,
	plan: { supports_ai: true },
	features: { writing_assistant: { enabled: true } },
} );

/**
 * Route apiFetch by endpoint and method.
 *
 * @param {object}   options             - Response shapes.
 * @param {object}   options.featureGet  - GET /jetpack-ai/feature-settings body.
 * @param {object}   options.mcpGet      - GET /jetpack-ai/mcp-settings body.
 * @param {Function} options.featurePost - POST /jetpack-ai/feature-settings handler → Promise.
 */
function mockApiFetch( { featureGet = enabledSettings(), mcpGet = {}, featurePost } = {} ) {
	apiFetch.mockImplementation( ( { path, method } = {} ) => {
		if ( path?.includes( 'feature-settings' ) ) {
			if ( method === 'POST' ) {
				return featurePost ? featurePost() : Promise.resolve( enabledSettings() );
			}
			return Promise.resolve( featureGet );
		}
		if ( path?.includes( 'mcp-settings' ) ) {
			return Promise.resolve( mcpGet );
		}
		if ( path?.includes( 'ai-assistant-feature' ) ) {
			// A free-plan shape: the Overview usage card renders only for a
			// payload that positively identifies the free tier.
			return Promise.resolve( {
				'requests-count': 12,
				'requests-limit': 20,
				'current-tier': { value: 0, limit: 20 },
			} );
		}
		return Promise.resolve( {} );
	} );
}

// The page notice mirrors its text into a hidden wp.a11y.speak live region,
// so a bare text query matches twice. Ignore that region.
const IGNORE_A11Y = { ignore: 'script, style, .a11y-speak-region' };

// The query of a direct account link: who sent it, and where it returns.
const connectQuery = link =>
	Object.fromEntries( new URL( link.getAttribute( 'href' ), 'https://example.com/' ).searchParams );

// An MCP payload for a connected site with MCP enabled: account tools make
// hasMcpAccess true, and the sites entry makes getSiteLevelEnabled true for
// blogId 1 — so the hub body (rows included) renders.
const connectedMcpGet = () => ( {
	has_mcp_access: true,
	mcp_abilities: {
		account: { some_tool: { title: 'Some tool', enabled: true } },
		sites: [ { blog_id: 1, site_level_enabled: true } ],
	},
} );

const mcpViewCount = () =>
	analytics.tracks.recordEvent.mock.calls.filter(
		call => call[ 0 ] === 'jetpack_mcp_settings_viewed'
	).length;

beforeEach( () => {
	// SnackbarNotices renders SnackbarList, whose framer-motion animations
	// measure keyframes via window.scrollTo — not implemented in jsdom.
	jest.spyOn( window, 'scrollTo' ).mockImplementation();
	apiFetch.mockReset();
	useConnectionErrorNotice.mockReturnValue( { hasConnectionError: false } );
	analytics.tracks.recordEvent.mockClear();
	// The suite renders with the host-gated Features view available by default.
	window.jetpackAiSettings = { showFeaturesView: true };
	window.location.hash = '#/features';
} );

afterEach( () => {
	delete window.jetpackAiSettings;
	delete window.__agentsManagerActions;
	// The @wordpress/notices store is module-global: drain it so a snackbar
	// created in one test cannot re-animate into the next test's render.
	select( noticesStore )
		.getNotices()
		.forEach( notice => dispatch( noticesStore ).removeNotice( notice.id ) );
} );

describe( 'AI admin page (main.jsx)', () => {
	// Page data and the settings response answer the host gate in two different
	// requests. Page data is the one the notice reads, so the body must follow it
	// or the tab can end up with no card, no notice and no error.
	test( 'host gate: page data decides the body, not the settings response', async () => {
		window.location.hash = '#/features';
		window.jetpackAiSettings = { ...window.jetpackAiSettings, hostAllowsAi: true };
		mockApiFetch( {
			featureGet: {
				host_allows_ai: false,
				features: { writing_assistant: { enabled: true } },
			},
		} );

		render( <App /> );

		await expect(
			screen.findByRole( 'checkbox', { name: /Writing Assistant/ } )
		).resolves.toBeVisible();
		expect(
			screen.queryByText( 'Jetpack AI is not available for this site.', IGNORE_A11Y )
		).not.toBeInTheDocument();
	} );

	describe( 'Hub view tracking', () => {
		const hubViews = () =>
			analytics.tracks.recordEvent.mock.calls
				.filter( ( [ event ] ) => event === 'jetpack_ai_hub_viewed' )
				.map( ( [ , props ] ) => props );
		const viewedTabs = () => hubViews().map( ( { tab } ) => tab );

		beforeEach( () => {
			window.jetpackAiSettings = {
				showFeaturesView: true,
				blogId: 1,
				featureFlags: { 'ai-hub-scheduled-tasks': true },
			};
			mockApiFetch( { mcpGet: connectedMcpGet() } );
		} );

		test.each( [ 'overview', 'features', 'mcp', 'mcp/read', 'mcp/write', 'mcp/setup' ] )(
			'records a direct visit to %s once',
			async view => {
				window.history.replaceState( null, '', '#/' + view );
				const { rerender } = render( <App /> );

				await waitFor( () =>
					expect( hubViews() ).toEqual( [
						{
							site_type: 'jetpack',
							is_a11n: 'false',
							is_test: 'false',
							tab: view.split( '/' )[ 0 ],
						},
					] )
				);
				rerender( <App /> );
				expect( hubViews() ).toHaveLength( 1 );
			}
		);

		test( 'records a direct visit to scheduled-tasks once after the tab loads', async () => {
			window.history.replaceState( null, '', '#/scheduled-tasks' );
			const { rerender } = render( <App /> );

			await expect(
				screen.findByRole( 'button', { name: 'Try again' } )
			).resolves.toBeInTheDocument();
			expect( hubViews() ).toEqual( [
				{ site_type: 'jetpack', is_a11n: 'false', is_test: 'false', tab: 'scheduled-tasks' },
			] );
			rerender( <App /> );
			expect( hubViews() ).toHaveLength( 1 );
		} );

		test( 'records the default Overview visit and each tab change, including return visits', async () => {
			window.history.replaceState( null, '', window.location.pathname );
			render( <App /> );
			await waitFor( () => expect( viewedTabs() ).toEqual( [ 'overview' ] ) );

			await userEvent.click( screen.getByRole( 'tab', { name: 'AI Features' } ) );
			await userEvent.click( screen.getByRole( 'tab', { name: 'Scheduled tasks' } ) );
			await expect(
				screen.findByRole( 'button', { name: 'Try again' } )
			).resolves.toBeInTheDocument();
			await userEvent.click( screen.getByRole( 'tab', { name: 'MCP and Connectors' } ) );
			await userEvent.click( screen.getByRole( 'tab', { name: 'Overview' } ) );
			expect( viewedTabs() ).toEqual( [
				'overview',
				'features',
				'scheduled-tasks',
				'mcp',
				'overview',
			] );
			expect( mcpViewCount() ).toBe( 1 );
			await userEvent.click( screen.getByRole( 'tab', { name: 'Overview' } ) );
			expect( hubViews() ).toHaveLength( 5 );
		} );

		test( 'records the tab again when the admin shell shows the page again, not on its first show', async () => {
			window.history.replaceState( null, '', '#/features' );
			render( <App /> );
			await waitFor( () => expect( viewedTabs() ).toEqual( [ 'features' ] ) );
			const shown = ( page, firstShow ) =>
				window.dispatchEvent(
					new CustomEvent( 'jetpack-admin-shell:page-shown', { detail: { page, firstShow } } )
				);

			shown( 'jetpack-ai', true );
			shown( 'my-jetpack', false );
			shown( 'jetpack-ai', false );

			expect( viewedTabs() ).toEqual( [ 'features', 'features' ] );
		} );

		test.each( [
			[ 'another tab', 'features', 'mcp', [ 'features', 'mcp' ] ],
			[ 'the same tab at another view', 'mcp', 'mcp/read', [ 'mcp', 'mcp' ] ],
		] )(
			'records one view when the admin shell shows the page again at %s',
			async ( _, from, view, tabs ) => {
				window.history.replaceState( null, '', '#/' + from );
				render( <App /> );
				await waitFor( () => expect( viewedTabs() ).toEqual( [ tabs[ 0 ] ] ) );

				window.dispatchEvent(
					new CustomEvent( 'jetpack-admin-shell:page-hidden', {
						detail: { page: 'jetpack-ai', next: 'my-jetpack' },
					} )
				);
				await act( async () => {
					window.history.replaceState( null, '', '#/' + view );
					window.dispatchEvent( new Event( 'popstate' ) );
				} );
				window.dispatchEvent(
					new CustomEvent( 'jetpack-admin-shell:page-shown', {
						detail: {
							page: 'jetpack-ai',
							firstShow: false,
							routeChanged: true,
							url: window.location.href,
						},
					} )
				);

				expect( viewedTabs() ).toEqual( tabs );
			}
		);

		test( 'records hash and history navigation without counting MCP sub-view changes', async () => {
			window.history.replaceState( null, '', '#/features' );
			render( <App /> );

			for ( const [ view, event ] of [
				[ 'mcp', 'hashchange' ],
				[ 'mcp/read', 'hashchange' ],
				[ 'mcp/write', 'hashchange' ],
				[ 'mcp/setup', 'hashchange' ],
				[ 'mcp', 'popstate' ],
				[ 'features', 'popstate' ],
			] ) {
				await act( async () => {
					window.history.replaceState( null, '', '#/' + view );
					window.dispatchEvent( new Event( event ) );
				} );
			}
			expect( viewedTabs() ).toEqual( [ 'features', 'mcp', 'features' ] );
			expect( mcpViewCount() ).toBe( 1 );
		} );

		test.each( [ '', '#/overview', '#/features', '#/mcp/setup' ] )(
			'keeps Hub tracking off when the Hub is hidden, with hash %s',
			async hash => {
				window.jetpackAiSettings = { blogId: 1 };
				window.history.replaceState( null, '', window.location.pathname + hash );
				render( <App /> );

				await waitFor( () => expect( mcpViewCount() ).toBe( 1 ) );
				expect( hubViews() ).toEqual( [] );
			}
		);

		test( 'the separate Scheduled tasks flag does not enable Hub tracking', async () => {
			window.jetpackAiSettings.showFeaturesView = false;
			window.history.replaceState( null, '', '#/scheduled-tasks' );
			render( <App /> );

			await expect(
				screen.findByRole( 'button', { name: 'Try again' } )
			).resolves.toBeInTheDocument();
			expect( hubViews() ).toEqual( [] );
		} );

		test( 'records the visible fallback tab for a hidden Scheduled tasks deep link', async () => {
			delete window.jetpackAiSettings.featureFlags;
			window.history.replaceState( null, '', '#/scheduled-tasks' );
			render( <App /> );

			await waitFor( () => expect( viewedTabs() ).toEqual( [ 'overview' ] ) );
		} );
	} );

	test( 'host-off: shows the host-off notice and does not mount AiFeatures', async () => {
		window.jetpackAiSettings = { ...window.jetpackAiSettings, hostAllowsAi: false };
		mockApiFetch( {
			featureGet: {
				host_allows_ai: false,
				features: { writing_assistant: { enabled: true } },
			},
		} );

		render( <App /> );

		await expect(
			screen.findByText( 'Jetpack AI is not available for this site.', IGNORE_A11Y )
		).resolves.toBeInTheDocument();

		// AiFeatures never mounts: no feature toggle, no upgrade badge, no action link.
		expect( screen.queryByRole( 'checkbox' ) ).not.toBeInTheDocument();
		expect( screen.queryByText( 'Requires upgrade' ) ).not.toBeInTheDocument();
		// The only Learn more left is the notice's own, pointing at core's wp_supports_ai reference.
		expect( screen.getByRole( 'link', { name: /Learn more/ } ) ).toHaveAttribute(
			'href',
			expect.stringContaining( 'source=jetpack-ai-hub-notice-host-off' )
		);
	} );

	test( 'renders the shared JITM slot', async () => {
		mockApiFetch();

		render( <App /> );

		await expect(
			screen.findByRole( 'checkbox', { name: /Writing Assistant/ } )
		).resolves.toBeInTheDocument();
		expect( screen.getByTestId( 'jp-jitm-slot' ) ).toBeInTheDocument();
	} );

	describe( 'master-off notice', () => {
		const MASTER_OFF_TITLE = 'Jetpack AI is turned off for this site.';
		const masterOffSettings = () => ( { ...enabledSettings(), master_enabled: false } );
		// The notice reads page data; AiFeatures still reads the settings response.
		const masterOffPage = ( extra = {} ) => ( {
			...window.jetpackAiSettings,
			masterEnabled: false,
			...extra,
		} );

		test( 'features tab: notice with the My Jetpack link, rendered exactly once', async () => {
			window.jetpackAiSettings = masterOffPage( { showFeaturesView: true, blogId: 1 } );
			mockApiFetch( { featureGet: masterOffSettings() } );

			render( <App /> );

			await expect(
				screen.findByText( MASTER_OFF_TITLE, IGNORE_A11Y )
			).resolves.toBeInTheDocument();
			expect( screen.getByRole( 'link', { name: 'Manage in My Jetpack' } ) ).toHaveAttribute(
				'href',
				'admin.php?page=my-jetpack#/features'
			);
			// One page-level notice — AiFeatures must not render a second copy.
			expect( screen.getAllByText( MASTER_OFF_TITLE, IGNORE_A11Y ) ).toHaveLength( 1 );
			await expect(
				screen.findByRole( 'checkbox', { name: /Writing Assistant/ } )
			).resolves.toBeDisabled();
		} );

		test( 'a host without My Jetpack is sent to the modules page instead', async () => {
			window.jetpackAiSettings = masterOffPage( {
				showFeaturesView: true,
				blogId: 1,
				hasMyJetpack: false,
				manageUrl: 'admin.php?page=jetpack_modules',
			} );
			mockApiFetch( { featureGet: masterOffSettings() } );

			render( <App /> );

			await expect(
				screen.findByRole( 'link', { name: 'Manage in Jetpack modules' } )
			).resolves.toHaveAttribute( 'href', 'admin.php?page=jetpack_modules' );
			expect(
				screen.queryByRole( 'link', { name: 'Manage in My Jetpack' } )
			).not.toBeInTheDocument();
		} );

		test( 'the notice sits above the view it applies to', async () => {
			window.jetpackAiSettings = masterOffPage( { showFeaturesView: true, blogId: 1 } );
			mockApiFetch( { featureGet: masterOffSettings() } );

			render( <App /> );

			await expect(
				screen.findByText( MASTER_OFF_TITLE, IGNORE_A11Y )
			).resolves.toBeInTheDocument();
			// getAllByText returns matches in document order.
			const [ first ] = screen.getAllByText(
				/Jetpack AI is turned off for this site\.|Writing Assistant/,
				IGNORE_A11Y
			);
			expect( first ).toHaveTextContent( MASTER_OFF_TITLE );
		} );

		test( 'code holding the module off is named from page data, on first paint', async () => {
			window.location.hash = '#/overview';
			window.jetpackAiSettings = {
				showFeaturesView: true,
				blogId: 1,
				isUserConnected: true,
				masterForcedOff: 'filter',
			};
			mockApiFetch();

			render( <App /> );

			await expect(
				screen.findByText( 'Jetpack AI is turned off by custom code on this site.', IGNORE_A11Y )
			).resolves.toBeInTheDocument();
		} );

		test.each( [ 'filter', 'filter-vip', 'modules', 'future-reason' ] )(
			'%s disables every feature toggle without changing saved values',
			async masterForcedOff => {
				window.jetpackAiSettings = {
					showFeaturesView: true,
					blogId: 1,
					isUserConnected: true,
					masterForcedOff,
				};
				mockApiFetch( {
					featureGet: {
						...enabledSettings(),
						features: {
							writing_assistant: { enabled: true },
							image_editor: { enabled: false },
							ai_seo: { enabled: true },
							ai_search: { enabled: false },
						},
					},
				} );

				render( <App /> );

				const toggles = await screen.findAllByRole( 'checkbox' );
				expect( toggles ).toHaveLength( 4 );
				toggles.forEach( toggle => expect( toggle ).toBeDisabled() );
				expect( toggles.map( toggle => toggle.checked ) ).toEqual( [ true, false, true, false ] );
				await userEvent.click( toggles[ 0 ] );
				expect( apiFetch.mock.calls.some( ( [ request ] ) => request.method === 'POST' ) ).toBe(
					false
				);
			}
		);

		test.each( [ '', null, undefined ] )(
			'masterForcedOff=%s leaves usable feature toggles enabled',
			async masterForcedOff => {
				window.jetpackAiSettings = {
					showFeaturesView: true,
					blogId: 1,
					isUserConnected: true,
					masterForcedOff,
				};
				mockApiFetch();

				render( <App /> );

				await expect(
					screen.findByRole( 'checkbox', { name: /Writing Assistant/ } )
				).resolves.toBeEnabled();
			}
		);

		// Trunk shows the card in offline mode and on a broken connection; this PR
		// consolidates notices and must not quietly change that.
		test.each( [
			[ 'offline mode', { isOfflineMode: true } ],
			[ 'a broken connection', {} ],
		] )( 'overview tab: the usage card survives %s', async ( label, extra ) => {
			if ( label === 'a broken connection' ) {
				useConnectionErrorNotice.mockReturnValue( { hasConnectionError: true } );
			}
			window.jetpackAiSettings = {
				showFeaturesView: true,
				blogId: 1,
				isUserConnected: true,
				...extra,
			};
			window.location.hash = '#/overview';
			mockApiFetch();

			render( <App /> );

			await expect( screen.findByText( 'Available requests' ) ).resolves.toBeInTheDocument();
		} );

		// The usage endpoint answers for the account, not the module, so switching
		// AI off leaves the figures true and worth showing.
		test( 'overview tab: the usage card survives the master switch', async () => {
			window.jetpackAiSettings = masterOffPage( { showFeaturesView: true, blogId: 1 } );
			window.location.hash = '#/overview';
			mockApiFetch( { featureGet: masterOffSettings() } );

			render( <App /> );

			await expect(
				screen.findByText( MASTER_OFF_TITLE, IGNORE_A11Y )
			).resolves.toBeInTheDocument();
			await expect( screen.findByText( 'Available requests' ) ).resolves.toBeInTheDocument();
		} );

		test( 'overview tab: the notice shows', async () => {
			window.jetpackAiSettings = masterOffPage( { showFeaturesView: true, blogId: 1 } );
			window.location.hash = '#/overview';
			mockApiFetch( { featureGet: masterOffSettings() } );

			render( <App /> );

			await expect(
				screen.findByText( MASTER_OFF_TITLE, IGNORE_A11Y )
			).resolves.toBeInTheDocument();
		} );

		test( 'gated host: with no Overview or Features tab, no page notice appears', async () => {
			// showFeaturesView false means neither tab exists, so the page-level
			// slot must not start speaking for the MCP-only page.
			window.jetpackAiSettings = { blogId: 1 };
			window.location.hash = '#/mcp';
			mockApiFetch( { featureGet: masterOffSettings(), mcpGet: connectedMcpGet() } );

			render( <App /> );

			await expect(
				screen.findByRole( 'checkbox', { name: 'Enable MCP access' } )
			).resolves.toBeInTheDocument();
			expect( screen.queryByText( MASTER_OFF_TITLE, IGNORE_A11Y ) ).not.toBeInTheDocument();
			expect(
				screen.queryByText( 'This site is not connected to WordPress.com.', IGNORE_A11Y )
			).not.toBeInTheDocument();
		} );

		test( 'MCP tab: the notice does not show and the hub stays functional', async () => {
			window.jetpackAiSettings = { showFeaturesView: true, blogId: 1 };
			window.location.hash = '#/mcp';
			mockApiFetch( { featureGet: masterOffSettings(), mcpGet: connectedMcpGet() } );

			render( <App /> );

			const mcpToggle = await screen.findByRole( 'checkbox', { name: 'Enable MCP access' } );
			expect( mcpToggle ).toBeChecked();
			expect( mcpToggle ).toBeEnabled();
			expect( screen.queryByText( MASTER_OFF_TITLE, IGNORE_A11Y ) ).not.toBeInTheDocument();
		} );

		test( 'scheduled tasks tab: the notice does not show', async () => {
			window.jetpackAiSettings = {
				showFeaturesView: true,
				blogId: 1,
				featureFlags: { 'ai-hub-scheduled-tasks': true },
			};
			window.location.hash = '#/scheduled-tasks';
			window.__agentsManagerActions = {
				isReady: true,
				chatNavigate: jest.fn(),
				setChatDocked: jest.fn(),
				setChatOpen: jest.fn(),
			};
			mockApiFetch( { featureGet: masterOffSettings() } );

			render( <App /> );

			await expect(
				screen.findByRole( 'button', { name: 'Try again' } )
			).resolves.toBeInTheDocument();
			expect( screen.queryByText( MASTER_OFF_TITLE, IGNORE_A11Y ) ).not.toBeInTheDocument();
		} );

		test( 'broken connection: the shared notice outranks the rest', async () => {
			window.location.hash = '#/overview';
			useConnectionErrorNotice.mockReturnValue( { hasConnectionError: true } );
			mockApiFetch( { featureGet: masterOffSettings() } );

			render( <App /> );

			await expect( screen.findByTestId( 'connection-error' ) ).resolves.toBeInTheDocument();
			expect( screen.queryByText( MASTER_OFF_TITLE, IGNORE_A11Y ) ).not.toBeInTheDocument();
		} );

		test( 'the usage card renders when nothing contradicts it', async () => {
			window.location.hash = '#/overview';
			window.jetpackAiSettings = { showFeaturesView: true, blogId: 1, isUserConnected: true };
			mockApiFetch( {} );

			render( <App /> );

			await expect( screen.findByText( 'Available requests' ) ).resolves.toBeInTheDocument();
		} );

		test( 'usage is asked for on first paint, without waiting on the settings call', async () => {
			window.location.hash = '#/overview';
			window.jetpackAiSettings = {
				showFeaturesView: true,
				blogId: 1,
				isUserConnected: true,
				isConnected: true,
			};
			// Never resolves: page data already says the site can use AI, so the
			// usage request must not queue behind it.
			apiFetch.mockImplementation( ( { path } = {} ) =>
				path?.includes( 'feature-settings' ) ? new Promise( () => {} ) : Promise.resolve( {} )
			);

			render( <App /> );

			await expect( screen.findByText( 'Quick start' ) ).resolves.toBeInTheDocument();
			expect( apiFetch ).toHaveBeenCalledWith(
				expect.objectContaining( { path: expect.stringContaining( 'ai-assistant-feature' ) } )
			);
		} );

		test( 'a broken connection shows the notice and keeps the usage card', async () => {
			window.location.hash = '#/overview';
			window.jetpackAiSettings = { showFeaturesView: true, blogId: 1, isUserConnected: true };
			useConnectionErrorNotice.mockReturnValue( { hasConnectionError: true } );
			mockApiFetch( {} );

			render( <App /> );

			await expect( screen.findByTestId( 'connection-error' ) ).resolves.toBeInTheDocument();
			// The card follows the site's own connection state, not the notice: a
			// registered site with a linked account can still answer for usage.
			await expect( screen.findByText( 'Available requests' ) ).resolves.toBeInTheDocument();
		} );

		test( 'a site with no connected owner: the notice shows beside the usage card', async () => {
			window.location.hash = '#/overview';
			window.jetpackAiSettings = {
				showFeaturesView: true,
				blogId: 1,
				isUserConnected: true,
				isConnected: false,
			};
			mockApiFetch();

			render( <App /> );

			await expect(
				screen.findByText( 'This site is not connected to WordPress.com.', IGNORE_A11Y )
			).resolves.toBeInTheDocument();
		} );

		test( 'the usage card asks nothing of an unlinked account', async () => {
			window.location.hash = '#/overview';
			window.jetpackAiSettings = { showFeaturesView: true, blogId: 1, isUserConnected: false };
			mockApiFetch( { featureGet: enabledSettings() } );

			render( <App /> );
			await expect(
				screen.findByText( 'Your WordPress.com account isn\u2019t connected.', IGNORE_A11Y )
			).resolves.toBeInTheDocument();

			expect( apiFetch ).not.toHaveBeenCalledWith(
				expect.objectContaining( { path: expect.stringContaining( 'ai-assistant-feature' ) } )
			);
		} );

		test( 'page data alone decides the account, before and after the settings call', async () => {
			window.location.hash = '#/features';
			window.jetpackAiSettings = { showFeaturesView: true, blogId: 1, isUserConnected: false };
			// Never resolves: nothing but page data should be needed.
			apiFetch.mockImplementation( ( { path } = {} ) =>
				path?.includes( 'feature-settings' ) ? new Promise( () => {} ) : Promise.resolve( {} )
			);

			render( <App /> );

			await expect(
				screen.findByText( 'Your WordPress.com account isn\u2019t connected.', IGNORE_A11Y )
			).resolves.toBeInTheDocument();
		} );

		test( 'offline mode: page data reaches the notice and outranks the connection ask', async () => {
			window.jetpackAiSettings = { showFeaturesView: true, blogId: 1, isOfflineMode: true };
			mockApiFetch( { featureGet: { ...enabledSettings(), is_connected: false } } );

			render( <App /> );

			await expect(
				screen.findByText( 'Jetpack AI is not available in Offline Mode.', IGNORE_A11Y )
			).resolves.toBeInTheDocument();
			expect(
				screen.queryByText( 'This site is not connected to WordPress.com.', IGNORE_A11Y )
			).not.toBeInTheDocument();
		} );

		test( 'not connected: one notice, not one per tab', async () => {
			window.jetpackAiSettings = { showFeaturesView: true, blogId: 0 };
			mockApiFetch( { featureGet: { ...enabledSettings(), is_connected: false } } );

			render( <App /> );

			await expect(
				screen.findByRole( 'link', { name: 'Connect Jetpack' } )
			).resolves.toBeInTheDocument();
			// One page-level notice — AiFeatures must not render a second copy.
			expect(
				screen.getAllByText( 'This site is not connected to WordPress.com.', IGNORE_A11Y )
			).toHaveLength( 1 );
		} );

		test( 'not connected: page data without canConnectSite keeps the connect link', async () => {
			window.jetpackAiSettings = { showFeaturesView: true, blogId: 0 };
			mockApiFetch( { featureGet: { ...enabledSettings(), is_connected: false } } );

			render( <App /> );

			await expect(
				screen.findByRole( 'link', { name: 'Connect Jetpack' } )
			).resolves.toBeInTheDocument();
			expect( screen.queryByRole( 'link', { name: /Learn more/ } ) ).not.toBeInTheDocument();
		} );

		test( 'not connected: a user who cannot connect gets the doc, not the link', async () => {
			window.jetpackAiSettings = { showFeaturesView: true, blogId: 0, canConnectSite: false };
			mockApiFetch( { featureGet: { ...enabledSettings(), is_connected: false } } );

			render( <App /> );

			await expect(
				screen.findByRole( 'link', { name: /Learn more/ } )
			).resolves.toBeInTheDocument();
			expect( screen.queryByRole( 'link', { name: 'Connect Jetpack' } ) ).not.toBeInTheDocument();
		} );

		test( 'not connected: the connect ask wins over the master-off notice', async () => {
			mockApiFetch( { featureGet: { ...masterOffSettings(), is_connected: false } } );

			render( <App /> );

			await expect(
				screen.findByText( 'This site is not connected to WordPress.com.', IGNORE_A11Y )
			).resolves.toBeInTheDocument();
			expect( screen.queryByText( MASTER_OFF_TITLE, IGNORE_A11Y ) ).not.toBeInTheDocument();
		} );

		test( 'host off: only the host notice shows', async () => {
			window.jetpackAiSettings = masterOffPage( { hostAllowsAi: false } );
			mockApiFetch( { featureGet: { ...masterOffSettings(), host_allows_ai: false } } );

			render( <App /> );

			await expect(
				screen.findByText( 'Jetpack AI is not available for this site.', IGNORE_A11Y )
			).resolves.toBeInTheDocument();
			expect( screen.queryByText( MASTER_OFF_TITLE, IGNORE_A11Y ) ).not.toBeInTheDocument();
		} );

		test( 'MCP sub-view: the notice does not show there either', async () => {
			window.location.hash = '#/read';
			mockApiFetch( { featureGet: masterOffSettings(), mcpGet: connectedMcpGet() } );

			render( <App /> );

			await expect(
				screen.findByRole( 'button', { name: 'Jetpack AI' } )
			).resolves.toBeInTheDocument();
			expect( screen.queryByText( MASTER_OFF_TITLE, IGNORE_A11Y ) ).not.toBeInTheDocument();
		} );
	} );

	test( 'features tab: an unlinked user gets the connect ask and locked switches', async () => {
		window.jetpackAiSettings = { showFeaturesView: true, blogId: 1, isUserConnected: false };
		mockApiFetch( { featureGet: enabledSettings() } );

		render( <App /> );

		await expect(
			screen.findByText( 'Your WordPress.com account isn’t connected.', IGNORE_A11Y )
		).resolves.toBeInTheDocument();
		expect( connectQuery( screen.getByRole( 'link', { name: 'Connect account' } ) ) ).toMatchObject(
			{
				page: 'jetpack',
				from: 'jetpack_ai_hub_notice_user',
				redirect_after_auth: 'http://localhost/#/features',
			}
		);
		// The notice needs no fetch; the switches do, so wait for them.
		await expect(
			screen.findByRole( 'checkbox', { name: /Writing Assistant/ } )
		).resolves.toBeDisabled();
	} );

	test( 'save-confirmation: a successful AI-settings save shows a success snackbar', async () => {
		mockApiFetch( { featurePost: () => Promise.resolve( enabledSettings() ) } );

		renderWithSnackbars();

		const toggle = await screen.findByRole( 'checkbox', { name: /Writing Assistant/ } );
		await userEvent.click( toggle );

		// Save feedback is transient, so it renders through the shared
		// Core SnackbarNotices snackbars (SnackbarList), not a
		// persistent Notice banner. The snackbar's signature is its
		// click-to-dismiss button wrapper.
		const snackbar = await screen.findByRole( 'button', { name: 'Dismiss this notice' } );
		expect( snackbar ).toHaveTextContent( 'Your AI settings have been saved.' );
		// The error feedback must not be showing on a success.
		expect(
			screen.queryByText( 'Failed to save AI settings. Please try again.', IGNORE_A11Y )
		).not.toBeInTheDocument();
	} );

	test( 'save-confirmation: a failed AI-settings save shows an explicit-dismiss error snackbar', async () => {
		mockApiFetch( { featurePost: () => Promise.reject( new Error( 'nope' ) ) } );

		renderWithSnackbars();

		const toggle = await screen.findByRole( 'checkbox', { name: /Writing Assistant/ } );
		await userEvent.click( toggle );

		await expect(
			screen.findByText( 'Failed to save AI settings. Please try again.', IGNORE_A11Y )
		).resolves.toBeInTheDocument();
		// Errors must not auto-vanish before they're read: the error snackbar
		// uses explicitDismiss, so the pill itself is not click-to-dismiss —
		// a dedicated ✕ button (which carries no message text) dismisses it.
		const dismiss = screen.getByRole( 'button', { name: 'Dismiss this notice' } );
		expect( dismiss ).not.toHaveTextContent( 'Failed to save AI settings. Please try again.' );
		expect(
			screen.queryByText( 'Your AI settings have been saved.', IGNORE_A11Y )
		).not.toBeInTheDocument();
	} );

	test( 'save-confirmation: a successful retry replaces the sticky error snackbar', async () => {
		// The error pill persists until dismissed (explicitDismiss) — but a
		// retry that succeeds must not leave the screen asserting failure and
		// success at once. Sharing one notice id makes the store replace the
		// previous outcome: last outcome wins.
		let calls = 0;
		mockApiFetch( {
			featurePost: () => {
				calls++;
				return calls === 1
					? Promise.reject( new Error( 'nope' ) )
					: Promise.resolve( enabledSettings() );
			},
		} );

		renderWithSnackbars();

		const toggle = await screen.findByRole( 'checkbox', { name: /Writing Assistant/ } );
		await userEvent.click( toggle );
		await expect(
			screen.findByText( 'Failed to save AI settings. Please try again.', IGNORE_A11Y )
		).resolves.toBeInTheDocument();

		await userEvent.click( toggle );

		await expect(
			screen.findByText( 'Your AI settings have been saved.', IGNORE_A11Y )
		).resolves.toBeInTheDocument();
		expect(
			screen.queryByText( 'Failed to save AI settings. Please try again.', IGNORE_A11Y )
		).not.toBeInTheDocument();
	} );

	test( 'internal-testing flag: every gated tab carries an A12s only badge', async () => {
		window.jetpackAiSettings = { showFeaturesView: true, showA12sBadge: true };
		mockApiFetch();

		render( <App /> );

		await expect( screen.findAllByText( 'A12s only' ) ).resolves.toHaveLength( 2 );
	} );

	test( 'scheduled tasks flag: exposes the gated hash route and Figma empty state', async () => {
		window.jetpackAiSettings = {
			featureFlags: { 'ai-hub-scheduled-tasks': true },
		};
		window.location.hash = '#/scheduled-tasks';
		window.__agentsManagerActions = {
			// The sandbox's agents manager currently exposes readiness as a boolean.
			isReady: true,
			chatNavigate: jest.fn(),
			setChatDocked: jest.fn(),
			setChatOpen: jest.fn(),
		};
		mockApiFetch();

		render( <App /> );

		await expect(
			screen.findByText( 'Schedule tasks for repeated work' )
		).resolves.toBeInTheDocument();
		expect( screen.getByText( 'Scheduled tasks' ) ).toBeInTheDocument();
		expect( screen.queryByText( 'A12s only' ) ).not.toBeInTheDocument();

		await userEvent.click( screen.getByRole( 'button', { name: 'Create a task' } ) );
		expect( window.__agentsManagerActions.chatNavigate ).toHaveBeenCalledWith( '/' );
		expect( window.__agentsManagerActions.setChatDocked ).not.toHaveBeenCalled();
		expect( window.__agentsManagerActions.setChatOpen ).toHaveBeenCalledWith( true );
		delete window.__agentsManagerActions;
	} );

	test( 'public self-hosted views have no A12s only badge', async () => {
		window.jetpackAiSettings = { showFeaturesView: true, showA12sBadge: false };
		mockApiFetch();

		render( <App /> );

		await expect( screen.findByText( 'Writing Assistant' ) ).resolves.toBeInTheDocument();
		expect( screen.queryByText( 'A12s only' ) ).not.toBeInTheDocument();
	} );

	test( 'MCP view tracking: fires once on the MCP tab, never on Features, and latches per mount', async () => {
		// A successful settings payload implies a connected site, so the fixture
		// carries the blogId (the fetch is skipped entirely without one).
		window.jetpackAiSettings = { showFeaturesView: true, blogId: 1 };
		mockApiFetch( {
			mcpGet: { has_mcp_access: true, mcp_abilities: { account: { some_tool: {} }, sites: [] } },
		} );

		window.location.hash = '#/mcp';
		render( <App /> );

		await waitFor( () => expect( mcpViewCount() ).toBe( 1 ) );

		// Pin the event's property contract: `ref` follows the AI Tracks standard,
		// and the audience properties default to 'false' when the page injects no
		// isA11n/isTest values (AIINT-586).
		const settingsViewedCall = analytics.tracks.recordEvent.mock.calls.find(
			call => call[ 0 ] === 'jetpack_mcp_settings_viewed'
		);
		expect( settingsViewedCall[ 1 ] ).toEqual( {
			is_a11n: 'false',
			is_test: 'false',
			ref: 'jetpack-ai-mcp-settings',
		} );

		// The useRef latch: leaving and re-entering the MCP context on the same
		// mounted instance does not re-fire the view event.
		act( () => {
			window.location.hash = '#/features';
			window.dispatchEvent( new Event( 'hashchange' ) );
			window.location.hash = '#/mcp';
			window.dispatchEvent( new Event( 'hashchange' ) );
		} );

		await waitFor( () => expect( mcpViewCount() ).toBe( 1 ) );
	} );

	describe( 'MCP view: connect card', () => {
		const CONNECT_CARD_TEXT = 'A user connection lets agents securely act on your behalf.';
		const UPSELL_CTA = 'Upgrade plan';

		beforeEach( () => {
			window.location.hash = '#/mcp';
		} );

		test( 'site connected, no plan: shows the connect card instead of the upsell', async () => {
			window.jetpackAiSettings = { showFeaturesView: true, blogId: 1, isUserConnected: false };
			mockApiFetch( { mcpGet: { has_mcp_access: false, mcp_abilities: {} } } );

			render( <App /> );

			await expect(
				screen.findByText( CONNECT_CARD_TEXT, IGNORE_A11Y )
			).resolves.toBeInTheDocument();
			expect(
				screen.getByRole( 'heading', { name: 'Connect AI agents to your site' } )
			).toBeInTheDocument();
			expect(
				connectQuery( screen.getByRole( 'link', { name: 'Connect your user account' } ) )
			).toMatchObject( {
				page: 'jetpack',
				from: 'jetpack_ai_hub_mcp',
				redirect_after_auth: 'http://localhost/#/mcp',
			} );
			expect(
				screen.queryByText( 'Upgrade your plan to give external AI agents access to your site.' )
			).not.toBeInTheDocument();
			expect( screen.queryByText( UPSELL_CTA ) ).not.toBeInTheDocument();
			// The settings fetch is skipped: without a user token it can only fail.
			expect( apiFetch ).not.toHaveBeenCalledWith(
				expect.objectContaining( { path: expect.stringContaining( 'mcp-settings' ) } )
			);
		} );

		// My Jetpack's connection screen blocks linking offline; the direct link would not.
		test( 'the connect card keeps the connection screen in offline mode', async () => {
			window.jetpackAiSettings = {
				showFeaturesView: true,
				blogId: 1,
				isUserConnected: false,
				isOfflineMode: true,
			};
			mockApiFetch( { mcpGet: { has_mcp_access: false, mcp_abilities: {} } } );

			render( <App /> );

			await expect(
				screen.findByText( CONNECT_CARD_TEXT, IGNORE_A11Y )
			).resolves.toBeInTheDocument();
			expect( screen.getByRole( 'link', { name: 'Connect your user account' } ) ).toHaveAttribute(
				'href',
				'admin.php?page=my-jetpack#/connection'
			);
		} );

		test( 'the connect card uses the supplied page on a host without My Jetpack', async () => {
			window.jetpackAiSettings = {
				showFeaturesView: true,
				blogId: 1,
				isUserConnected: false,
				hasMyJetpack: false,
				userConnectionUrl: 'admin.php?page=jetpack#/connect-user',
			};
			mockApiFetch( { mcpGet: { has_mcp_access: false, mcp_abilities: {} } } );

			render( <App /> );

			await expect(
				screen.findByText( CONNECT_CARD_TEXT, IGNORE_A11Y )
			).resolves.toBeInTheDocument();
			expect( screen.getByRole( 'link', { name: 'Connect your user account' } ) ).toHaveAttribute(
				'href',
				'admin.php?page=jetpack#/connect-user'
			);
		} );

		test( 'site connected, has plan: shows the connect card and not the hub', async () => {
			window.jetpackAiSettings = { showFeaturesView: true, blogId: 1, isUserConnected: false };
			mockApiFetch( { mcpGet: connectedMcpGet() } );

			render( <App /> );

			await expect(
				screen.findByText( CONNECT_CARD_TEXT, IGNORE_A11Y )
			).resolves.toBeInTheDocument();
			// The skipped fetch keeps hasMcpAccess null, so the hub cannot render.
			expect(
				screen.queryByText( 'External AI agent access', IGNORE_A11Y )
			).not.toBeInTheDocument();
			expect( screen.queryByLabelText( 'Enable MCP access' ) ).not.toBeInTheDocument();
		} );

		test( 'unlinked user: no settings request escapes and no error notice appears', async () => {
			// The fetch is skipped for unlinked users: the rejecting mock proves no request escapes.
			window.jetpackAiSettings = { showFeaturesView: true, blogId: 1, isUserConnected: false };
			apiFetch.mockImplementation( ( { path } = {} ) =>
				path?.includes( 'mcp-settings' )
					? Promise.reject( new Error( 'No token for user 2' ) )
					: Promise.resolve( enabledSettings() )
			);

			render( <App /> );

			await expect(
				screen.findByText( CONNECT_CARD_TEXT, IGNORE_A11Y )
			).resolves.toBeInTheDocument();
			expect( screen.queryByText( 'No token for user 2', IGNORE_A11Y ) ).not.toBeInTheDocument();
			expect( apiFetch ).not.toHaveBeenCalledWith(
				expect.objectContaining( { path: expect.stringContaining( 'mcp-settings' ) } )
			);
		} );

		test( 'linked user, settings request fails: the load error still shows', async () => {
			// The error branch must stay live for everyone the connect notice does
			// not cover.
			window.jetpackAiSettings = { showFeaturesView: true, blogId: 1, isUserConnected: true };
			apiFetch.mockImplementation( ( { path } = {} ) =>
				path?.includes( 'mcp-settings' )
					? Promise.reject( new Error( 'Something went wrong.' ) )
					: Promise.resolve( enabledSettings() )
			);

			render( <App /> );

			await expect(
				screen.findByText( 'Something went wrong.', IGNORE_A11Y )
			).resolves.toBeInTheDocument();
			expect( screen.queryByText( CONNECT_CARD_TEXT, IGNORE_A11Y ) ).not.toBeInTheDocument();
		} );

		test( 'isUserConnected undefined: behaviour unchanged, the upsell still shows', async () => {
			window.jetpackAiSettings = { showFeaturesView: true, blogId: 1 };
			mockApiFetch( { mcpGet: { has_mcp_access: false, mcp_abilities: {} } } );

			render( <App /> );

			await expect( screen.findByText( UPSELL_CTA ) ).resolves.toBeInTheDocument();
			expect( screen.queryByText( CONNECT_CARD_TEXT, IGNORE_A11Y ) ).not.toBeInTheDocument();
		} );

		test( 'site not connected: the site notice still comes first', async () => {
			// On a disconnected site the settings request could only reject (the
			// proxy has no site ID), so the fetch is skipped and the friendly
			// notice must show instead of that raw error.
			window.jetpackAiSettings = { showFeaturesView: true, isUserConnected: false };
			apiFetch.mockImplementation( ( { path } = {} ) =>
				path?.includes( 'mcp-settings' )
					? Promise.reject( new Error( 'Sorry, something is wrong with your Jetpack connection.' ) )
					: Promise.resolve( enabledSettings() )
			);

			render( <App /> );

			await expect(
				screen.findByText(
					'This site is not connected to WordPress.com. Please connect Jetpack to manage MCP settings.',
					IGNORE_A11Y
				)
			).resolves.toBeInTheDocument();
			expect(
				screen.queryByText( 'Sorry, something is wrong with your Jetpack connection.', IGNORE_A11Y )
			).not.toBeInTheDocument();
			expect( screen.queryByText( CONNECT_CARD_TEXT, IGNORE_A11Y ) ).not.toBeInTheDocument();
			expect( apiFetch ).not.toHaveBeenCalledWith(
				expect.objectContaining( { path: expect.stringContaining( 'mcp-settings' ) } )
			);
		} );
	} );

	test( 'MCP sub-views: the breadcrumb root reads Jetpack AI', async () => {
		mockApiFetch( {
			mcpGet: { has_mcp_access: true, mcp_abilities: { account: { some_tool: {} }, sites: [] } },
		} );

		window.location.hash = '#/read';
		render( <App /> );

		await expect(
			screen.findByRole( 'button', { name: 'Jetpack AI' } )
		).resolves.toBeInTheDocument();
		expect( screen.queryByRole( 'button', { name: 'AI' } ) ).not.toBeInTheDocument();
	} );

	test( 'MCP sub-views: the tab bar stays visible alongside the breadcrumbs', async () => {
		mockApiFetch( {
			mcpGet: { has_mcp_access: true, mcp_abilities: { account: { some_tool: {} }, sites: [] } },
		} );

		window.location.hash = '#/setup';
		render( <App /> );

		// Breadcrumbs render for the sub-view…
		await expect(
			screen.findByRole( 'button', { name: 'Jetpack AI' } )
		).resolves.toBeInTheDocument();
		// …and the top-level tabs are still there for navigation, with the
		// owning MCP tab marked selected (the view is nested under it).
		expect( screen.getByRole( 'tab', { name: 'MCP and Connectors' } ) ).toHaveAttribute(
			'aria-selected',
			'true'
		);
		expect( screen.getByRole( 'tab', { name: /Overview/ } ) ).toHaveAttribute(
			'aria-selected',
			'false'
		);
	} );

	test( 'MCP sub-views: clicking the MCP and Connectors tab returns to the hub', async () => {
		mockApiFetch( { mcpGet: connectedMcpGet() } );
		window.jetpackAiSettings = { showFeaturesView: true, blogId: 1 };

		window.location.hash = '#/setup';
		render( <App /> );

		// On the sub-view: breadcrumbs are present.
		await expect(
			screen.findByRole( 'button', { name: 'Jetpack AI' } )
		).resolves.toBeInTheDocument();

		// The MCP tab is selected here, and Tabs never emit the already-selected
		// value — this click only navigates through main.jsx's own tab onClick
		// (the regression this guards).
		await userEvent.click( screen.getByRole( 'tab', { name: 'MCP and Connectors' } ) );

		// Back on the hub: breadcrumbs are gone.
		await waitFor( () =>
			expect( screen.queryByRole( 'button', { name: 'Jetpack AI' } ) ).not.toBeInTheDocument()
		);
		expect( window.location.hash ).toBe( '#/mcp' );
	} );

	test( 'MCP sub-views: the back eyebrow names the parent and returns to the hub', async () => {
		mockApiFetch( { mcpGet: connectedMcpGet() } );
		window.jetpackAiSettings = { showFeaturesView: true, blogId: 1 };

		window.location.hash = '#/mcp/setup';
		render( <App /> );

		// The eyebrow's accessible name disambiguates it from the MCP tab.
		const eyebrow = await screen.findByRole( 'button', { name: 'Back to MCP and Connectors' } );
		await userEvent.click( eyebrow );

		// Back on the hub: breadcrumbs and the eyebrow itself are gone.
		await waitFor( () =>
			expect( screen.queryByRole( 'button', { name: 'Jetpack AI' } ) ).not.toBeInTheDocument()
		);
		expect(
			screen.queryByRole( 'button', { name: 'Back to MCP and Connectors' } )
		).not.toBeInTheDocument();
		expect( window.location.hash ).toBe( '#/mcp' );

		// The clicked eyebrow unmounted; focus must be restored to the
		// selected tab instead of silently dropping to <body>.
		expect( screen.getByRole( 'tab', { name: 'MCP and Connectors' } ) ).toHaveFocus();
	} );

	test( 'host gate: without showFeaturesView the page is MCP-only with no tab bar', async () => {
		window.jetpackAiSettings = {};
		window.location.hash = '';
		mockApiFetch();

		render( <App /> );

		// Lands on the MCP view: this suite injects no blogId, so the MCP
		// not-connected notice is the view's settled state.
		await expect(
			screen.findByText(
				'This site is not connected to WordPress.com. Please connect Jetpack to manage MCP settings.',
				IGNORE_A11Y
			)
		).resolves.toBeInTheDocument();

		// No Features UI and no tab bar (a single tab renders no tabs at all).
		expect( screen.queryByText( 'AI Features' ) ).not.toBeInTheDocument();
		expect( screen.queryByText( 'MCP and Connectors' ) ).not.toBeInTheDocument();
		expect(
			screen.queryByRole( 'checkbox', { name: /Writing Assistant/ } )
		).not.toBeInTheDocument();
	} );

	test( 'host gate: a #/features deep link falls back to the MCP view when gated', async () => {
		window.jetpackAiSettings = {};
		window.location.hash = '#/features';
		mockApiFetch();

		render( <App /> );

		await expect(
			screen.findByText(
				'This site is not connected to WordPress.com. Please connect Jetpack to manage MCP settings.',
				IGNORE_A11Y
			)
		).resolves.toBeInTheDocument();
		expect(
			screen.queryByRole( 'checkbox', { name: /Writing Assistant/ } )
		).not.toBeInTheDocument();
	} );

	test( 'host gate: with showFeaturesView the tab bar shows and Overview is the default view', async () => {
		// Connected, so the Overview usage card renders rather than the
		// not-connected notice.
		window.jetpackAiSettings = { showFeaturesView: true, blogId: 1 };
		window.location.hash = '';
		mockApiFetch();

		render( <App /> );

		// Overview is the first tab, so it is the landing view (per the i4
		// design); the other tabs are present but not mounted.
		await expect(
			screen.findByText( 'Available requests', IGNORE_A11Y )
		).resolves.toBeInTheDocument();
		expect( screen.getByText( 'Overview' ) ).toBeInTheDocument();
		expect( screen.getByText( 'AI Features' ) ).toBeInTheDocument();
		expect( screen.getByText( 'MCP and Connectors' ) ).toBeInTheDocument();
		expect(
			screen.queryByRole( 'checkbox', { name: /Writing Assistant/ } )
		).not.toBeInTheDocument();
	} );

	test( 'overview tab: gate on: Overview is first and owns the activity log row — exactly once', async () => {
		window.jetpackAiSettings = {
			showFeaturesView: true,
			blogId: 1,
			activityLogUrl: 'https://example.com/activity',
			upgradeUrl: 'https://example.com/upgrade',
		};
		window.location.hash = '';
		mockApiFetch( { mcpGet: connectedMcpGet() } );

		render( <App /> );

		// Landing view is Overview; the row renders there and nowhere else.
		// Wait on the cheap text query: polling a role+name query re-computes
		// accessible names on every mutation and starves the 1s budget on a
		// loaded CI runner.
		await expect( screen.findByText( 'Activity log', IGNORE_A11Y ) ).resolves.toBeInTheDocument();
		const rows = screen.getAllByRole( 'link', { name: /Activity log/ } );
		expect( rows ).toHaveLength( 1 );
		expect( rows[ 0 ] ).toHaveAttribute( 'href', 'https://example.com/activity' );

		// On the MCP view the row must NOT render — Overview owns it while the
		// Overview tab exists (it would otherwise appear twice on one page).
		act( () => {
			window.location.hash = '#/mcp';
			window.dispatchEvent( new Event( 'hashchange' ) );
		} );
		await expect(
			screen.findByRole( 'checkbox', { name: 'Enable MCP access' } )
		).resolves.toBeInTheDocument();
		expect( screen.queryByRole( 'link', { name: /Activity log/ } ) ).not.toBeInTheDocument();
	} );

	test( 'overview tab: gate off: a #/overview deep link falls back to the MCP view', async () => {
		window.jetpackAiSettings = { blogId: 1, activityLogUrl: 'https://example.com/activity' };
		window.location.hash = '#/overview';
		mockApiFetch( { mcpGet: connectedMcpGet() } );

		render( <App /> );

		// The MCP hub settles — with its activity log row, exactly as today.
		await expect(
			screen.findByRole( 'checkbox', { name: 'Enable MCP access' } )
		).resolves.toBeInTheDocument();
		expect( screen.getAllByRole( 'link', { name: /Activity log/ } ) ).toHaveLength( 1 );
		// No Overview UI leaks through the gate.
		expect( screen.queryByText( 'Available requests', IGNORE_A11Y ) ).not.toBeInTheDocument();
		expect( screen.queryByText( 'Overview' ) ).not.toBeInTheDocument();
	} );

	test( 'activity log row: renders on the MCP hub as a link when MCP is enabled', async () => {
		// Gate off: the MCP hub is the row's home, conditional on the site
		// having an activity log URL and MCP being enabled.
		window.jetpackAiSettings = { blogId: 1, activityLogUrl: 'https://example.com/activity' };
		window.location.hash = '';
		mockApiFetch( { mcpGet: connectedMcpGet() } );

		render( <App /> );

		const row = await screen.findByRole( 'link', { name: /Activity log/ } );
		expect( row ).toHaveAttribute( 'href', 'https://example.com/activity' );
		expect( screen.getAllByRole( 'link', { name: /Activity log/ } ) ).toHaveLength( 1 );
	} );

	test( 'activity log row: promises AI agent actions when the page data says the link is filtered', async () => {
		window.jetpackAiSettings = {
			blogId: 1,
			activityLogUrl: 'https://example.com/activity',
			activityLogFiltered: true,
		};
		window.location.hash = '';
		mockApiFetch( { mcpGet: connectedMcpGet() } );

		render( <App /> );

		await expect(
			screen.findByText( 'Review recent actions taken by AI agents on your site.' )
		).resolves.toBeInTheDocument();
	} );

	test( 'activity log row: describes all actions when the page data has no filtered flag', async () => {
		window.jetpackAiSettings = { blogId: 1, activityLogUrl: 'https://example.com/activity' };
		window.location.hash = '';
		mockApiFetch( { mcpGet: connectedMcpGet() } );

		render( <App /> );

		await expect(
			screen.findByText( 'Review recent actions on your site.' )
		).resolves.toBeInTheDocument();
	} );

	test( 'activity log row: absent from the MCP hub without an activityLogUrl', async () => {
		window.jetpackAiSettings = { blogId: 1 };
		window.location.hash = '';
		mockApiFetch( { mcpGet: connectedMcpGet() } );

		render( <App /> );

		// Settle on the hub (the site-level toggle is its stable anchor).
		await expect(
			screen.findByRole( 'checkbox', { name: 'Enable MCP access' } )
		).resolves.toBeInTheDocument();
		expect( screen.queryByRole( 'link', { name: /Activity log/ } ) ).not.toBeInTheDocument();
	} );

	test( 'MCP view tracking: does not fire on the Features tab', async () => {
		// blogId keeps the settings fetch live so hasMcpAccess resolves; the
		// isMcpContext guard is then the only thing holding the event back.
		window.jetpackAiSettings = { showFeaturesView: true, blogId: 1 };
		mockApiFetch( {
			mcpGet: { has_mcp_access: true, mcp_abilities: { account: { some_tool: {} }, sites: [] } },
		} );

		// Default hash is #/features (set in beforeEach).
		render( <App /> );

		// Wait for the Features view to settle, then confirm no MCP view event.
		await expect(
			screen.findByRole( 'checkbox', { name: /Writing Assistant/ } )
		).resolves.toBeInTheDocument();
		expect( mcpViewCount() ).toBe( 0 );
	} );

	test( 'MCP audience properties: follow the injected isA11n/isTest page data as strings', async () => {
		// The audience properties are computed server-side and ride the
		// jetpackAiSettings global; the event must send the strings
		// 'true'/'false', not booleans (AIINT-576 encoding).
		window.jetpackAiSettings = { showFeaturesView: true, blogId: 1, isA11n: true, isTest: true };
		mockApiFetch( {
			mcpGet: { has_mcp_access: true, mcp_abilities: { account: { some_tool: {} }, sites: [] } },
		} );

		window.location.hash = '#/mcp';
		render( <App /> );

		await waitFor( () => expect( mcpViewCount() ).toBe( 1 ) );

		const settingsViewedCall = analytics.tracks.recordEvent.mock.calls.find(
			call => call[ 0 ] === 'jetpack_mcp_settings_viewed'
		);
		expect( settingsViewedCall[ 1 ] ).toMatchObject( { is_a11n: 'true', is_test: 'true' } );
	} );
} );
