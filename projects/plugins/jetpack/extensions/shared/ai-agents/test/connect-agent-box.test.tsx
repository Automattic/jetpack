import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { dispatch, select } from '@wordpress/data';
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

jest.mock( '@automattic/jetpack-components', () => ( { JetpackLogo: () => null } ) );

jest.mock( '../wordpress-agent', () => ( {
	hasWordPressAgent: () => false,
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
		[ 'ChatGPT', 'https://wp.me/chatgpt', 'chatgpt' ],
		[ 'Claude', 'https://wp.me/claude', 'claude' ],
	] )( 'connects %s, and makes it the one the AI buttons use', async ( name, url, choice ) => {
		const user = userEvent.setup();
		render( <ConnectAgentBox variant="external" placement="document-settings" /> );

		await user.click( screen.getByRole( 'button', { name: 'Connect' } ) );
		const item = await screen.findByRole( 'menuitem', { name: new RegExp( name ) } );
		expect( item ).toHaveAttribute( 'href', url );
		expect( item ).toHaveAttribute( 'target', '_blank' );
		await user.click( item );

		expect( select( preferencesStore ).get( PREFERENCE_SCOPE, 'agentChoice' ) ).toBe( choice );
	} );

	it( 'sends people with another AI to the page with every option', async () => {
		const user = userEvent.setup();
		render( <ConnectAgentBox variant="external" placement="document-settings" /> );

		await user.click( screen.getByRole( 'button', { name: 'Connect' } ) );

		await expect(
			screen.findByRole( 'menuitem', { name: /Another AI/ } )
		).resolves.toHaveAttribute( 'href', 'https://example.com/connect' );
	} );

	it( 'stays gone once dismissed', async () => {
		const user = userEvent.setup();
		const { rerender } = render(
			<ConnectAgentBox variant="external" placement="document-settings" />
		);

		await user.click( screen.getByRole( 'button', { name: 'Dismiss' } ) );

		expect( select( preferencesStore ).get( PREFERENCE_SCOPE, DISMISSED_PREFERENCE ) ).toBe( true );
		rerender( <ConnectAgentBox variant="external" placement="jetpack-sidebar" /> );
		expect( screen.queryByText( 'Use your own AI agent' ) ).not.toBeInTheDocument();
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
		expect( screen.queryByText( 'Use your own AI agent' ) ).not.toBeInTheDocument();

		rerender( <ConnectAgentBox variant="agent" placement="document-settings" /> );
		expect( screen.getByRole( 'button', { name: 'Open WordPress Agent' } ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'link' ) ).not.toBeInTheDocument();
	} );
} );
