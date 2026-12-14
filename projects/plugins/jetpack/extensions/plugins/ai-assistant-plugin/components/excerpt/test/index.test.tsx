import { fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import Excerpt from '..';

const mockRequest = jest.fn();
const mockEditPost = jest.fn();
let mockSuggestion = '';
let mockRequestingState = 'done';

jest.mock( '@automattic/jetpack-ai-client', () => ( {
	useAiSuggestions: () => ( {
		request: mockRequest,
		stopSuggestion: jest.fn(),
		reset: jest.fn(),
		suggestion: mockSuggestion,
		requestingState: mockRequestingState,
		error: null,
	} ),
	usePostContent: () => ( { getPostContent: () => 'Post body', isEditedPostEmpty: () => false } ),
	AiAssistantModal: ( { children }: { children: React.ReactNode } ) => <div>{ children }</div>,
	QuotaExceededMessage: () => null,
	ERROR_QUOTA_EXCEEDED: 'error_quota_exceeded',
	LANGUAGE_MAP: { es: { label: 'Spanish' } },
	PROMPT_TONES_MAP: { humorous: { label: 'Humorous' } },
} ) );

jest.mock( '../../../../../blocks/ai-assistant/components/i18n-dropdown-control', () => ( {
	I18nMenuDropdown: ( { label, onChange }: { label: string; onChange: ( v: string ) => void } ) => (
		<button onClick={ () => onChange( 'es (Spanish)' ) }>{ label }</button>
	),
} ) );
jest.mock( '../../../../../blocks/ai-assistant/components/tone-dropdown-control', () => ( {
	ToneDropdownMenu: ( { label, onChange }: { label: string; onChange: ( v: string ) => void } ) => (
		<button onClick={ () => onChange( 'humorous' ) }>{ label }</button>
	),
} ) );

jest.mock( '@automattic/jetpack-shared-extension-utils', () => ( {
	useAnalytics: () => ( { tracks: { recordEvent: jest.fn() } } ),
} ) );

jest.mock( '@wordpress/editor', () => ( { store: 'core/editor' } ) );
jest.mock( '@wordpress/data', () => ( {
	...jest.requireActual( '@wordpress/data' ),
	useSelect: () => 7,
	useDispatch: () => ( {
		editPost: mockEditPost,
		increaseAiAssistantRequestsCount: jest.fn(),
		dequeueAiAssistantFeatureAsyncRequest: jest.fn(),
	} ),
} ) );

const requestedWords = () => mockRequest.mock.calls.at( -1 )[ 0 ][ 0 ].context.words;

async function openGenerator() {
	const user = userEvent.setup();
	render(
		<Excerpt
			placement="jetpack-sidebar"
			renderTrigger={ start => <button onClick={ start }>Open generator</button> }
		/>
	);
	await user.click( screen.getByRole( 'button', { name: 'Open generator' } ) );
	return user;
}

describe( 'Excerpt', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		mockSuggestion = 'Two days of trams and tarts.';
		mockRequestingState = 'done';
	} );

	it( 'asks Jetpack AI only once the user starts it, at the length they chose', async () => {
		const user = await openGenerator();
		expect( mockRequest ).not.toHaveBeenCalled();
		expect( screen.queryByRole( 'textbox', { name: 'Excerpt' } ) ).not.toBeInTheDocument();

		await user.click( screen.getByRole( 'button', { name: 'Generate excerpt' } ) );

		expect( mockRequest ).toHaveBeenCalledTimes( 1 );
		expect( mockRequest.mock.calls[ 0 ][ 0 ][ 0 ].context ).toEqual(
			expect.objectContaining( {
				type: 'ai-content-lens',
				contentType: 'post-excerpt',
				postId: 7,
				words: 50,
				content: expect.stringContaining( 'Post body' ),
			} )
		);
	} );

	it( 'asks for the new length after the character count is changed', async () => {
		const user = await openGenerator();

		// eslint-disable-next-line testing-library/prefer-user-event -- userEvent cannot move a range input.
		fireEvent.change( screen.getByRole( 'slider', { name: 'Length in characters' } ), {
			target: { value: '120' },
		} );
		await user.click( screen.getByRole( 'button', { name: 'Generate excerpt' } ) );

		expect( mockRequest ).toHaveBeenCalledTimes( 1 );
		expect( requestedWords() ).toBe( 20 );
	} );

	it( 'asks in the language and tone the user picked, and shows the picks', async () => {
		const user = await openGenerator();

		await user.click( screen.getByRole( 'button', { name: 'Language' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Tone' } ) );
		expect( screen.getByRole( 'button', { name: 'Spanish' } ) ).toBeInTheDocument();
		expect( screen.getByRole( 'button', { name: 'Humorous' } ) ).toBeInTheDocument();
		await user.click( screen.getByRole( 'button', { name: 'Generate excerpt' } ) );

		expect( mockRequest.mock.calls[ 0 ][ 0 ][ 0 ].context ).toEqual(
			expect.objectContaining( { language: 'es (Spanish)', tone: 'humorous' } )
		);
	} );

	it( 'saves the excerpt as the user left it', async () => {
		const user = await openGenerator();
		await user.click( screen.getByRole( 'button', { name: 'Generate excerpt' } ) );
		const text = screen.getByRole( 'textbox', { name: 'Excerpt' } );
		expect( text ).toHaveValue( 'Two days of trams and tarts.' );
		expect( screen.getByText( '28 characters' ) ).toBeInTheDocument();

		await user.type( text, ' Go.' );
		await user.click( screen.getByRole( 'button', { name: 'Use this excerpt' } ) );

		expect( mockEditPost ).toHaveBeenCalledWith( {
			excerpt: 'Two days of trams and tarts. Go.',
		} );
		expect( screen.queryByRole( 'textbox', { name: 'Excerpt' } ) ).not.toBeInTheDocument();
	} );

	it( 'cannot be used while the excerpt is still being written', async () => {
		mockRequestingState = 'suggesting';
		const user = await openGenerator();
		await user.click( screen.getByRole( 'button', { name: 'Generate excerpt' } ) );

		expect( screen.getByRole( 'button', { name: 'Use this excerpt' } ) ).toBeDisabled();
		expect( screen.getByRole( 'button', { name: 'Generate again' } ) ).toBeDisabled();
	} );
} );
