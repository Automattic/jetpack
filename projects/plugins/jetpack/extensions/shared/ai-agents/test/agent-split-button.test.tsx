import { act, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import AgentActionButton from '../agent-action-button';
import AgentSplitButton from '../agent-split-button';

const mockRecordEvent = jest.fn();
const mockCreateSuccessNotice = jest.fn();
const mockCreateErrorNotice = jest.fn();
const mockSavePost = jest.fn();
let mockHasUnsavedChanges = false;
let mockIsLive = false;
let mockHasAgent = false;
let mockIsAgentReady = true;
let mockNeedsAgentSetup = false;
let mockAskAgent = jest.fn( ( prompt: string ) => !! prompt );

jest.mock( '@automattic/jetpack-shared-extension-utils', () => ( {
	useAnalytics: () => ( { tracks: { recordEvent: mockRecordEvent } } ),
} ) );

// A stand-in for the user's saved preferences, shared by every button on the page.
let mockPreferences: Record< string, unknown > = {};
const mockListeners = new Set< () => void >();
const mockSetPreference = jest.fn( ( _scope: string, name: string, value: unknown ) => {
	mockPreferences = { ...mockPreferences, [ name ]: value };
	mockListeners.forEach( listener => listener() );
} );

jest.mock( '@wordpress/data', () => {
	const { useSyncExternalStore } = jest.requireActual( 'react' );
	const stores = {
		'core/preferences': { get: ( _scope: string, name: string ) => mockPreferences[ name ] },
		'core/editor': {
			getCurrentPostId: () => 42,
			getEditedPostAttribute: () => 'A slow weekend',
			isEditedPostDirty: () => mockHasUnsavedChanges,
			isCurrentPostPublished: () => mockIsLive,
			isCurrentPostScheduled: () => false,
		},
		core: { getEntityRecord: () => ( { home: 'https://example.com' } ) },
	};
	return {
		useSelect: selector => {
			useSyncExternalStore(
				listener => {
					mockListeners.add( listener );
					return () => mockListeners.delete( listener );
				},
				() => mockPreferences
			);
			return selector( store => stores[ store ] );
		},
		useDispatch: () => ( {
			set: mockSetPreference,
			createSuccessNotice: mockCreateSuccessNotice,
			createErrorNotice: mockCreateErrorNotice,
			savePost: mockSavePost,
		} ),
	};
} );
jest.mock( '@wordpress/preferences', () => ( { store: 'core/preferences' } ) );
jest.mock( '@automattic/jetpack-components', () => ( { JetpackLogo: () => null } ) );
jest.mock( '../connect-agent-box', () => ( { PREFERENCE_SCOPE: 'jetpack/ai-assistant' } ) );
jest.mock( '@wordpress/core-data', () => ( { store: 'core' } ) );
jest.mock( '@wordpress/editor', () => ( { store: 'core/editor' } ) );
jest.mock( '@wordpress/notices', () => ( { store: 'core/notices' } ) );

jest.mock( '../wordpress-agent', () => ( {
	hasWordPressAgent: () => mockHasAgent,
	askWordPressAgent: ( prompt: string ) => mockAskAgent( prompt ),
	useIsAgentReady: () => mockIsAgentReady,
	needsWordPressAgentSetup: () => mockNeedsAgentSetup,
} ) );

jest.mock( '../connect-agents', () => ( {
	getAgentLogoUrl: ( file: string ) => `/images/${ file }`,
} ) );

const onGenerateWithJetpackAi = jest.fn();
const ACTION = { tasks: [ 'excerpt' as const ], placement: 'jetpack-sidebar' };

const setupButton = ( props = {} ) => {
	const user = userEvent.setup();
	render(
		<AgentSplitButton
			label="Write"
			{ ...ACTION }
			onGenerateWithJetpackAi={ onGenerateWithJetpackAi }
			{ ...props }
		/>
	);
	return user;
};
const actionButton = () => screen.getByRole( 'button', { name: /^Write/ } );
const openMenu = async user => {
	await user.click( screen.getByRole( 'button', { name: 'Change AI' } ) );
	await expect( screen.findByRole( 'menu' ) ).resolves.toBeInTheDocument();
};
const menuNames = () => screen.getAllByRole( 'menuitemradio' ).map( item => item.textContent );

describe( 'AgentSplitButton', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		mockPreferences = {};
		mockHasAgent = false;
		mockIsAgentReady = true;
		mockNeedsAgentSetup = false;
		mockHasUnsavedChanges = false;
		mockIsLive = false;
		mockAskAgent = jest.fn( ( prompt: string ) => !! prompt );
		jest.spyOn( window, 'open' ).mockImplementation( () => null );
	} );

	describe( 'the choice', () => {
		it.each( [
			[ 'Jetpack AI first', false, false, [ 'Jetpack AI', 'ChatGPT', 'Claude', 'Another AI' ] ],
			[
				'the WordPress Agent in place of Jetpack AI',
				true,
				false,
				[ 'WordPress Agent', 'ChatGPT', 'Claude', 'Another AI' ],
			],
			[
				'only outside agents while the WordPress Agent is off',
				true,
				true,
				[ 'ChatGPT', 'Claude', 'Another AI' ],
			],
		] )( 'offers %s', async ( _label, hasAgent, needsSetup, names ) => {
			mockHasAgent = hasAgent;
			mockNeedsAgentSetup = needsSetup;
			const user = setupButton();
			await openMenu( user );

			expect( menuNames() ).toEqual( names );
			expect( screen.getByRole( 'menuitemradio', { name: 'ChatGPT' } ) ).toBeChecked();
		} );

		it( 'shows how many Jetpack AI requests are left, where they are counted', async () => {
			const user = setupButton( { jetpackAiRequestsLeft: 14 } );
			await openMenu( user );

			expect( screen.getByRole( 'menuitemradio', { name: /Jetpack AI/ } ) ).toHaveTextContent(
				'14 left'
			);
		} );

		it( 'only switches: picking an agent saves it and starts nothing', async () => {
			mockHasUnsavedChanges = true;
			const user = setupButton();
			await openMenu( user );

			await user.click( screen.getByRole( 'menuitemradio', { name: 'Claude' } ) );

			expect( mockSetPreference ).toHaveBeenCalledWith(
				'jetpack/ai-assistant',
				'agentChoice',
				'claude'
			);
			expect( actionButton() ).toHaveAccessibleName( 'Write with Claude (opens in a new tab)' );
			expect( window.open ).not.toHaveBeenCalled();
			expect( mockSavePost ).not.toHaveBeenCalled();
			expect( onGenerateWithJetpackAi ).not.toHaveBeenCalled();
		} );

		it( 'changes every other AI button on the page', () => {
			mockPreferences = { agentChoice: 'jetpack-ai' };
			setupButton();
			render(
				<AgentActionButton
					label="Improve"
					target="Title"
					{ ...ACTION }
					onGenerateWithJetpackAi={ jest.fn() }
				/>
			);
			expect(
				screen.getByRole( 'button', { name: 'Improve Title with Jetpack AI' } )
			).toBeInTheDocument();

			act( () => mockSetPreference( 'jetpack/ai-assistant', 'agentChoice', 'chatgpt' ) );

			expect(
				screen.getByRole( 'button', { name: 'Improve Title with ChatGPT (opens in a new tab)' } )
			).toBeInTheDocument();
			expect( actionButton() ).toHaveAccessibleName( 'Write with ChatGPT (opens in a new tab)' );
		} );

		it( 'falls back to an outside agent when Jetpack AI needs an upgrade, and keeps the choice', () => {
			mockPreferences = { agentChoice: 'jetpack-ai' };
			setupButton( { needsJetpackAiUpgrade: true } );

			expect( actionButton() ).toHaveAccessibleName( 'Write with ChatGPT (opens in a new tab)' );
			expect( mockSetPreference ).not.toHaveBeenCalled();
		} );
	} );

	describe( 'the action', () => {
		it( 'runs Jetpack AI in the editor', async () => {
			mockPreferences = { agentChoice: 'jetpack-ai' };
			const user = setupButton();

			await user.click( actionButton() );

			expect( onGenerateWithJetpackAi ).toHaveBeenCalledTimes( 1 );
			expect( window.open ).not.toHaveBeenCalled();
			expect( mockRecordEvent ).toHaveBeenCalledWith( 'jetpack_ai_generate_menu_select', {
				task: 'excerpt',
				route: 'jetpack-ai',
				placement: 'jetpack-sidebar',
				outcome: 'sent',
			} );
		} );

		it.each( [
			[ 'chatgpt', 'https://chatgpt.com/?q=' ],
			[ 'claude', 'https://claude.ai/new?q=' ],
		] )( 'opens %s in a new tab with the encoded prompt', async ( agentChoice, urlStart ) => {
			mockPreferences = { agentChoice };
			const user = setupButton();

			await user.click( actionButton() );

			const [ url, target ] = ( window.open as jest.Mock ).mock.calls[ 0 ];
			expect( url.startsWith( urlStart ) ).toBe( true );
			expect( decodeURIComponent( url.slice( urlStart.length ) ) ).toContain( 'example.com' );
			expect( url ).not.toContain( ' ' );
			expect( target ).toBe( '_blank' );
		} );

		it( 'puts the prompt in the WordPress Agent', async () => {
			mockHasAgent = true;
			mockPreferences = { agentChoice: 'wordpress-agent' };
			const user = setupButton();

			await user.click( actionButton() );

			expect( mockAskAgent ).toHaveBeenCalledWith( expect.stringContaining( 'ID 42' ) );
			expect( mockAskAgent ).toHaveBeenCalledWith( expect.not.stringContaining( 'connector' ) );
		} );

		it( 'says so when the WordPress Agent could not be opened', async () => {
			mockHasAgent = true;
			mockPreferences = { agentChoice: 'wordpress-agent' };
			mockAskAgent = jest.fn( ( prompt: string ) => ! prompt );
			const user = setupButton();

			await user.click( actionButton() );

			expect( mockCreateErrorNotice ).toHaveBeenCalledWith(
				'Couldn’t open the WordPress Agent.',
				expect.objectContaining( { type: 'snackbar' } )
			);
		} );

		it( 'copies the prompt for another agent and confirms it', async () => {
			mockPreferences = { agentChoice: 'copy' };
			const user = setupButton();
			// userEvent.setup() installs its own clipboard, so read back from that one.
			const writeText = jest.spyOn( window.navigator.clipboard, 'writeText' );

			await user.click( actionButton() );

			expect( writeText ).toHaveBeenCalledWith( expect.stringContaining( 'post excerpt' ) );
			expect( mockCreateSuccessNotice ).toHaveBeenCalledWith(
				'Prompt copied. Paste it into your agent.',
				expect.objectContaining( { type: 'snackbar' } )
			);
		} );

		it( 'can be switched while there is nothing to do', async () => {
			const user = setupButton( { disabled: true } );

			expect( actionButton() ).toHaveAttribute( 'aria-disabled', 'true' );
			await openMenu( user );
			expect( screen.getByRole( 'menuitemradio', { name: 'Claude' } ) ).toBeEnabled();
		} );
	} );

	describe( 'the question before it replaces something', () => {
		const confirmation = {
			title: 'Replace everything?',
			getDescription: ( name: string ) => `${ name } will replace it.`,
			confirmButtonText: 'Replace all',
		};
		const ask = async () => {
			mockPreferences = { agentChoice: 'jetpack-ai' };
			const user = setupButton( { confirmation } );
			await user.click( actionButton() );
			await expect( screen.findByRole( 'alertdialog' ) ).resolves.toHaveTextContent(
				'Jetpack AI will replace it.'
			);
			expect( onGenerateWithJetpackAi ).not.toHaveBeenCalled();
			return user;
		};

		it( 'runs the task on yes', async () => {
			const user = await ask();
			await user.click( screen.getByRole( 'button', { name: 'Replace all' } ) );

			expect( onGenerateWithJetpackAi ).toHaveBeenCalledTimes( 1 );
		} );

		it( 'does nothing on cancel', async () => {
			const user = await ask();
			await user.click( screen.getByRole( 'button', { name: 'Cancel' } ) );

			expect( onGenerateWithJetpackAi ).not.toHaveBeenCalled();
		} );
	} );

	describe( 'unsaved changes', () => {
		beforeEach( () => {
			mockHasUnsavedChanges = true;
			mockPreferences = { agentChoice: 'claude' };
		} );

		it( 'leaves a post with nothing to save alone', async () => {
			mockHasUnsavedChanges = false;
			const user = setupButton();

			await user.click( actionButton() );

			expect( mockSavePost ).not.toHaveBeenCalled();
			expect( window.open ).toHaveBeenCalledTimes( 1 );
		} );

		it.each( [ 'chatgpt', 'claude', 'copy' ] )(
			'saves a draft before %s, so the agent sees what is in the editor',
			async agentChoice => {
				mockPreferences = { agentChoice };
				const user = setupButton();

				await user.click( actionButton() );

				expect( mockSavePost ).toHaveBeenCalledTimes( 1 );
				expect( screen.queryByRole( 'alertdialog' ) ).not.toBeInTheDocument();
			}
		);

		it( 'does not save for the WordPress Agent, which works in the editor', async () => {
			mockPreferences = { agentChoice: 'wordpress-agent' };
			mockHasAgent = true;
			mockIsLive = true;
			const user = setupButton();

			await user.click( actionButton() );

			expect( mockSavePost ).not.toHaveBeenCalled();
			expect( mockAskAgent ).toHaveBeenCalledTimes( 1 );
		} );

		it.each( [
			[ 'Update and continue', 1, 1 ],
			[ 'Continue without updating', 0, 1 ],
		] )(
			'asks before touching a live post, and "%s" does only that',
			async ( choice, saves, opens ) => {
				mockIsLive = true;
				const user = setupButton();

				await user.click( actionButton() );
				expect( mockSavePost ).not.toHaveBeenCalled();
				expect( window.open ).not.toHaveBeenCalled();

				await user.click( await screen.findByRole( 'button', { name: choice } ) );

				expect( mockSavePost ).toHaveBeenCalledTimes( saves );
				expect( window.open ).toHaveBeenCalledTimes( opens );
			}
		);

		it.each( [
			[ 'Escape', user => user.keyboard( '{Escape}' ) ],
			[ 'the close button', user => user.click( screen.getByRole( 'button', { name: 'Close' } ) ) ],
		] )( 'hands nothing off when the dialog is closed with %s', async ( _label, close ) => {
			mockIsLive = true;
			const user = setupButton();

			await user.click( actionButton() );
			await expect( screen.findByRole( 'alertdialog' ) ).resolves.toBeInTheDocument();
			await close( user );

			expect( mockSavePost ).not.toHaveBeenCalled();
			expect( window.open ).not.toHaveBeenCalled();
		} );
	} );
} );
