import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { dispatch, select } from '@wordpress/data';
import { store as noticesStore } from '@wordpress/notices';
import { store as preferencesStore } from '@wordpress/preferences';
import {
	resumeWordPressAgentChat,
	setWordPressAgentChatOpen,
} from '../../../plugins/ai-assistant-plugin/components/wordpress-agent-notice/open-agent';
import ConnectAgentBox, { DISMISSED_PREFERENCE, PREFERENCE_SCOPE } from '../connect-agent-box';

let mockCanConnect = true;
let mockNeedsAgentSetup = false;

jest.mock( '@automattic/jetpack-shared-extension-utils', () => ( {
	useAnalytics: () => ( { tracks: { recordEvent: jest.fn() } } ),
} ) );

jest.mock( '@wordpress/a11y', () => ( { speak: jest.fn() } ) );

jest.mock(
	'../../../plugins/ai-assistant-plugin/components/wordpress-agent-notice/open-agent',
	() => ( {
		resumeWordPressAgentChat: jest.fn(),
		setWordPressAgentChatOpen: jest.fn(),
	} )
);

jest.mock( '../wordpress-agent', () => ( {
	useIsAgentReady: () => true,
	needsWordPressAgentSetup: () => mockNeedsAgentSetup,
	getWordPressAgentSettingsUrl: () => 'https://wordpress.com/sites/example.com/settings/ai-tools',
} ) );

jest.mock( '../connect-agents', () => ( {
	...jest.requireActual( '../connect-agents' ),
	canConnectAgent: () => mockCanConnect,
	getAgentLogoUrl: ( file: string ) => `/images/${ file }`,
	getConnectPageUrl: () => 'https://example.com/connect',
} ) );

describe( 'ConnectAgentBox', () => {
	beforeEach( () => {
		mockCanConnect = true;
		mockNeedsAgentSetup = false;
		dispatch( preferencesStore ).set( PREFERENCE_SCOPE, DISMISSED_PREFERENCE, false );
	} );

	it.each( [
		[ 'ChatGPT', 'https://wp.me/chatgpt' ],
		[ 'Claude', 'https://wp.me/claude' ],
	] )( 'opens the WordPress.com connector for %s', ( name, url ) => {
		render( <ConnectAgentBox variant="external" placement="document-settings" /> );

		expect( screen.getByRole( 'link', { name: new RegExp( `^${ name }\\.` ) } ) ).toHaveAttribute(
			'href',
			url
		);
		expect( screen.getAllByRole( 'listitem' ) ).toHaveLength( 8 );
	} );

	it.each( [
		[ 'Claude Code', /^claude mcp add /, 'Command copied. Run it in your terminal.' ],
		[ 'Cursor', /^\/add-plugin wordpress-com$/, 'Command copied. Paste it into the Cursor chat.' ],
		[
			'VS Code',
			/^code --add-mcp '\{.*"type":"http".*\}'$/,
			'Command copied. Run it in your terminal.',
		],
		[ 'Codex', /^codex mcp add /, 'Command copied. Run it in your terminal.' ],
		[
			'Any MCP agent',
			/^https:\/\/public-api\.wordpress\.com\/wpcom\/v2\/mcp\/v1$/,
			'Server URL copied. Add it to your agent as an MCP server.',
		],
	] )( 'copies what %s needs and confirms it', async ( name, text, notice ) => {
		const user = userEvent.setup();
		// userEvent.setup() installs its own clipboard, so spy on that one.
		const writeText = jest.spyOn( window.navigator.clipboard, 'writeText' );
		render( <ConnectAgentBox variant="external" placement="document-settings" /> );

		await user.click( screen.getByRole( 'button', { name: new RegExp( `^${ name }\\.` ) } ) );

		expect( writeText ).toHaveBeenCalledWith( expect.stringMatching( text ) );
		await waitFor( () =>
			expect( select( noticesStore ).getNotices() ).toEqual(
				expect.arrayContaining( [
					expect.objectContaining( { status: 'success', content: notice } ),
				] )
			)
		);
	} );

	it( 'stays gone once dismissed', async () => {
		const user = userEvent.setup();
		const { rerender } = render(
			<ConnectAgentBox variant="external" placement="document-settings" />
		);

		await user.click( screen.getByRole( 'button', { name: 'Dismiss' } ) );

		expect( select( preferencesStore ).get( PREFERENCE_SCOPE, DISMISSED_PREFERENCE ) ).toBe( true );
		rerender( <ConnectAgentBox variant="external" placement="jetpack-sidebar" /> );
		expect( screen.queryByText( 'Connect your own AI agent.' ) ).not.toBeInTheDocument();
	} );

	it( 'sends an admin to the settings page while the Agent is not turned on', () => {
		mockNeedsAgentSetup = true;
		render( <ConnectAgentBox variant="agent" placement="document-settings" /> );

		expect( screen.getByRole( 'link', { name: /Turn on WordPress Agent/ } ) ).toHaveAttribute(
			'href',
			'https://wordpress.com/sites/example.com/settings/ai-tools'
		);
		expect(
			screen.queryByRole( 'button', { name: 'Open WordPress Agent' } )
		).not.toBeInTheDocument();
	} );

	it( 'shows nothing to a user who cannot turn the Agent on', () => {
		mockNeedsAgentSetup = true;
		mockCanConnect = false;
		const { container } = render(
			<ConnectAgentBox variant="agent" placement="document-settings" />
		);

		expect( container ).toBeEmptyDOMElement();
	} );

	it( 'opens the WordPress Agent from the agent variant', async () => {
		const user = userEvent.setup();
		render( <ConnectAgentBox variant="agent" placement="document-settings" /> );

		await user.click( screen.getByRole( 'button', { name: 'Open WordPress Agent' } ) );

		expect( resumeWordPressAgentChat ).toHaveBeenCalled();
		expect( setWordPressAgentChatOpen ).toHaveBeenCalledWith( true );
		expect( screen.getByText( 'Or connect your own AI agent.' ) ).toBeInTheDocument();
	} );

	it( 'shows users who cannot connect an agent only what they can use', () => {
		mockCanConnect = false;
		const { rerender } = render(
			<ConnectAgentBox variant="external" placement="document-settings" />
		);
		expect( screen.queryByText( 'Connect your own AI agent.' ) ).not.toBeInTheDocument();

		rerender( <ConnectAgentBox variant="agent" placement="document-settings" /> );
		expect( screen.getByRole( 'button', { name: 'Open WordPress Agent' } ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'link' ) ).not.toBeInTheDocument();
	} );
} );
