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

jest.mock( '@automattic/jetpack-shared-extension-utils', () => ( {
	useAnalytics: () => ( { tracks: { recordEvent: jest.fn() } } ),
} ) );

jest.mock( '@wordpress/a11y', () => ( { speak: jest.fn() } ) );

jest.mock(
	'../../../plugins/ai-assistant-plugin/components/wordpress-agent-notice/open-agent',
	() => ( {
		resumeWordPressAgentChat: jest.fn(),
		setWordPressAgentChatOpen: jest.fn(),
		useIsWordPressAgentReady: () => true,
	} )
);

jest.mock( '../connect-agents', () => ( {
	...jest.requireActual( '../connect-agents' ),
	canConnectAgent: () => mockCanConnect,
	getAgentLogoUrl: ( file: string ) => `/images/${ file }`,
	getConnectPageUrl: ( agent?: string ) => `https://example.com/connect/${ agent ?? '' }`,
} ) );

describe( 'ConnectAgentBox', () => {
	beforeEach( () => {
		mockCanConnect = true;
		dispatch( preferencesStore ).set( PREFERENCE_SCOPE, DISMISSED_PREFERENCE, false );
	} );

	it( 'links each agent to its own connect steps', () => {
		render( <ConnectAgentBox variant="external" placement="document-settings" /> );

		expect( screen.getByRole( 'link', { name: /^Claude Code\./ } ) ).toHaveAttribute(
			'href',
			'https://example.com/connect/claude-code'
		);
		expect( screen.getAllByRole( 'listitem' ) ).toHaveLength( 8 );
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
