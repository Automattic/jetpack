import { render, screen, waitFor } from '@testing-library/react';
import { useSelect, useDispatch } from '@wordpress/data';
import * as React from 'react';
import AiAnswersTab from '../ai-answers-tab';

jest.mock( 'store', () => ( { STORE_ID: 'jetpack-search-plugin' } ) );

jest.mock( '@automattic/jetpack-script-data', () => ( {
	isWpcomPlatformSite: () => false,
} ) );

jest.mock( '@automattic/jetpack-shared-extension-utils', () => ( {
	getSiteFragment: () => 'example.com',
} ) );

jest.mock( '@wordpress/data', () => ( {
	useSelect: jest.fn(),
	useDispatch: jest.fn(),
	createRegistryControl: jest.fn(),
	combineReducers: jest.fn( reducers => reducers ),
	registerStore: jest.fn(),
	createReduxStore: jest.fn(),
	register: jest.fn(),
} ) );

jest.mock( '@wordpress/components', () => ( {
	TextareaControl: ( { label, disabled } ) => (
		<textarea aria-label={ label } disabled={ disabled } />
	),
	ToggleControl: ( { label, checked, onChange, disabled } ) => (
		<label htmlFor="toggle-control">
			<input
				id="toggle-control"
				type="checkbox"
				checked={ checked }
				onChange={ e => onChange( e.target.checked ) }
				disabled={ disabled }
			/>
			{ label }
		</label>
	),
} ) );

jest.mock( '@wordpress/ui', () => ( {
	Button: ( { children, onClick } ) => <button onClick={ onClick }>{ children }</button>,
	Link: ( { children, href } ) => <a href={ href }>{ children }</a>,
	Notice: {
		Root: ( { children } ) => <div role="status">{ children }</div>,
		Title: ( { children } ) => <div>{ children }</div>,
		Description: ( { children } ) => <div>{ children }</div>,
		Actions: ( { children } ) => <div>{ children }</div>,
		ActionLink: ( { children, href } ) => <a href={ href }>{ children }</a>,
	},
	Stack: ( { children, className } ) => <div className={ className }>{ children }</div>,
} ) );

jest.mock( 'hooks/use-product-checkout-workflow', () => () => ( {
	run: jest.fn(),
	hasCheckoutStarted: false,
} ) );

jest.mock( 'hooks/use-ai-answers-settings', () => ( {
	__esModule: true,
	default: () => ( {
		content: '',
		setContent: jest.fn(),
		postId: null,
		isSaving: false,
		isLoading: false,
		error: null,
		saved: false,
		isUnavailable: false,
		savePersonality: jest.fn(),
	} ),
	DEFAULT_PERSONALITY: 'Default personality instructions.',
} ) );

const mockUpdateJetpackSettings = jest.fn();

/**
 * Set up mocked store state for testing.
 *
 * @param {object}  root0                       - Options.
 * @param {boolean} root0.supportsInstantSearch - Whether the site supports instant search.
 * @param {string}  root0.activeExperience      - The saved search experience.
 * @param {boolean} root0.isBlockTheme          - Whether the active theme is a block theme.
 * @param {boolean} root0.isBlockOverlayEnabled - Whether the blocks overlay filter is on.
 * @param {boolean} root0.isFreePlan            - Whether the site is on a free plan.
 * @param {boolean} root0.isAiAnswersEnabled    - Whether AI Answers is enabled.
 * @param {boolean} root0.isAiMasterEnabled     - Whether the site-wide Jetpack AI switch is on.
 * @param {boolean} root0.isAiAnswersSaved      - The saved AI Answers choice, ignoring gates.
 */
function setupStore( {
	supportsInstantSearch = true,
	activeExperience = 'overlay',
	isBlockTheme = true,
	isBlockOverlayEnabled = true,
	isFreePlan = false,
	isAiAnswersEnabled = false,
	isAiMasterEnabled = true,
	isAiAnswersSaved = false,
} = {} ) {
	useDispatch.mockReturnValue( {
		updateJetpackSettings: mockUpdateJetpackSettings,
	} );
	useSelect.mockImplementation( fn =>
		fn( () => ( {
			supportsInstantSearch: () => supportsInstantSearch,
			getActiveExperience: () => activeExperience,
			isBlockTheme: () => isBlockTheme,
			isBlockOverlayEnabled: () => isBlockOverlayEnabled,
			getActiveThemeStylesheet: () => 'twentytwentyfive',
			getSearchTemplateConfig: () => ( { editorUrl: 'post.php?post=1&action=edit' } ),
			getBlockTemplateOverlayConfig: () => ( { editorUrl: 'post.php?post=2&action=edit' } ),
			isFreePlan: () => isFreePlan,
			isAiAnswersEnabled: () => isAiAnswersEnabled,
			isAiMasterEnabled: () => isAiMasterEnabled,
			isAiAnswersSaved: () => isAiAnswersSaved,
			getBlogId: () => 1,
			getSiteAdminUrl: () => 'http://example.com/wp-admin/',
		} ) )
	);
}

describe( 'AiAnswersTab', () => {
	beforeEach( () => {
		jest.clearAllMocks();
	} );

	it( 'shows upsell banner for free plan users', async () => {
		setupStore( { isFreePlan: true } );
		render( <AiAnswersTab /> );
		await waitFor( () => {
			expect( screen.getByText( 'Upgrade to use AI Answers' ) ).toBeInTheDocument();
		} );
		expect(
			screen.getByText( 'Give visitors real answers, not just search results.' )
		).toBeInTheDocument();
		expect( screen.getByRole( 'button', { name: /upgrade now/i } ) ).toBeInTheDocument();
	} );

	it( 'shows upsell banner when instant search is not supported', async () => {
		setupStore( { supportsInstantSearch: false } );
		render( <AiAnswersTab /> );
		await waitFor( () => {
			expect( screen.getByText( 'Upgrade to use AI Answers' ) ).toBeInTheDocument();
		} );
	} );

	it( 'does not show upsell banner for paid plan users with instant search', async () => {
		setupStore( { supportsInstantSearch: true, isFreePlan: false } );
		render( <AiAnswersTab /> );
		await waitFor( () => {
			expect( screen.queryByText( 'Upgrade to use AI Answers' ) ).not.toBeInTheDocument();
		} );
	} );

	it( 'settings section is present for paid plan users', async () => {
		setupStore( { supportsInstantSearch: true, isAiAnswersEnabled: true } );
		render( <AiAnswersTab /> );
		await expect( screen.findByText( 'Enable AI Answers' ) ).resolves.toBeInTheDocument();
	} );

	it( 'settings section is present but visually gated for free plan users', async () => {
		setupStore( { isFreePlan: true } );
		render( <AiAnswersTab /> );
		await expect( screen.findByText( 'Enable AI Answers' ) ).resolves.toBeInTheDocument();
		const gated = screen.getByTestId( 'ai-answers-settings' );
		expect( gated ).toHaveClass( 'jp-search-ai-answers-tab__settings--gated' );
	} );

	it.each( [
		[ 'theme search', { activeExperience: 'inline' } ],
		[ 'off', { activeExperience: 'off' } ],
		[
			'blocks overlay filtered off',
			{ activeExperience: 'overlay_blocks', isBlockOverlayEnabled: false },
		],
	] )( 'asks for Overlay search and locks the toggle with %s', async ( _, state ) => {
		setupStore( state );
		render( <AiAnswersTab /> );
		await expect(
			screen.findByText( 'AI Answers are unavailable in your current search experience.' )
		).resolves.toBeInTheDocument();
		expect( screen.getByText( 'Select Overlay search on the Settings tab.' ) ).toBeInTheDocument();
		expect( screen.getByRole( 'checkbox' ) ).toBeDisabled();
	} );

	it.each( [
		[
			'embedded, block theme',
			{ activeExperience: 'embedded' },
			'Edit search template',
			'site-editor.php?p=%2Fwp_template%2Ftwentytwentyfive%2F%2Fjetpack-search&canvas=edit',
		],
		[
			'embedded, classic theme',
			{ activeExperience: 'embedded', isBlockTheme: false },
			'Edit search template',
			'post.php?post=1&action=edit',
		],
		[
			'blocks overlay',
			{ activeExperience: 'overlay_blocks' },
			'Edit the Search overlay',
			'post.php?post=2&action=edit',
		],
	] )( 'points to the AI Answer block with %s', async ( _, state, label, href ) => {
		setupStore( { ...state, isAiAnswersEnabled: true } );
		render( <AiAnswersTab /> );
		await expect(
			screen.findByText( 'Add the AI Answer block to your search template to show answers.' )
		).resolves.toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: label } ) ).toHaveAttribute( 'href', href );
		expect(
			screen.queryByText( 'AI Answers are unavailable in your current search experience.' )
		).not.toBeInTheDocument();
		expect( screen.getByRole( 'checkbox' ) ).toBeEnabled();
		expect( screen.getByRole( 'textbox', { name: 'Personality' } ) ).toBeEnabled();
	} );

	it( 'lets AI Answers be turned on with Embedded search', async () => {
		setupStore( { activeExperience: 'embedded' } );
		render( <AiAnswersTab /> );
		await expect( screen.findByRole( 'checkbox' ) ).resolves.toBeEnabled();
		expect(
			screen.getByText( 'Turn on AI Answers to set the Personality below.' )
		).toBeInTheDocument();
		expect( screen.getByRole( 'textbox', { name: 'Personality' } ) ).toBeDisabled();
	} );

	it( 'toggle is not disabled with theme search when AI answers is already on', async () => {
		setupStore( { activeExperience: 'inline', isAiAnswersEnabled: true } );
		render( <AiAnswersTab /> );
		const toggle = await screen.findByRole( 'checkbox' );
		expect( toggle ).toBeEnabled();
	} );

	it( 'toggle is disabled when the site-wide AI switch is off', async () => {
		// The back end reports ai_answers_enabled as the gated value, so it is
		// false whenever the master is off — the saved choice comes separately.
		setupStore( { isAiMasterEnabled: false, isAiAnswersEnabled: false, isAiAnswersSaved: true } );
		render( <AiAnswersTab /> );
		const toggle = await screen.findByRole( 'checkbox' );
		expect( toggle ).toBeDisabled();
	} );

	it( 'toggle keeps showing a saved choice while the site-wide AI switch is off', async () => {
		setupStore( { isAiMasterEnabled: false, isAiAnswersEnabled: false, isAiAnswersSaved: true } );
		render( <AiAnswersTab /> );
		const toggle = await screen.findByRole( 'checkbox' );
		expect( toggle ).toBeChecked();
	} );

	it( 'explains why the toggle is unavailable when the site-wide AI switch is off', async () => {
		setupStore( { isAiMasterEnabled: false } );
		render( <AiAnswersTab /> );
		await expect(
			screen.findByText( 'Jetpack AI is turned off for this site.' )
		).resolves.toBeInTheDocument();
		expect( screen.getByText( /will apply again when AI is turned back on/ ) ).toBeInTheDocument();
	} );

	it( 'does not explain the site-wide AI switch when it is on', async () => {
		setupStore( { isAiMasterEnabled: true } );
		render( <AiAnswersTab /> );
		await waitFor( () => {
			expect(
				screen.queryByText( 'Jetpack AI is turned off for this site.' )
			).not.toBeInTheDocument();
		} );
	} );
} );
