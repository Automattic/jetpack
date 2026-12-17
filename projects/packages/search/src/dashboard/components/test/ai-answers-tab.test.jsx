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
	ToggleControl: ( { label, help, checked, onChange, disabled } ) => (
		<>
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
			{ help && <p>{ help }</p> }
		</>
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

const HELP =
	'The AI Answer block shows answers wherever it is placed. Turn this on so the block uses your Personality. To stop answers, remove the block.';

/**
 * Set up mocked store state for testing.
 *
 * @param {object}  root0                       - Options.
 * @param {boolean} root0.supportsInstantSearch - Whether the site supports instant search.
 * @param {string}  root0.activeExperience      - The saved search experience.
 * @param {boolean} root0.isBlockTheme          - Whether the active theme is a block theme.
 * @param {boolean} root0.isSearchBlocksEnabled - Whether the search blocks filter is on.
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
	isSearchBlocksEnabled = true,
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
			isSearchBlocksEnabled: () => isSearchBlocksEnabled,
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
		setupStore( { isFreePlan: true, activeExperience: 'embedded' } );
		render( <AiAnswersTab /> );
		await expect( screen.findByText( 'Enable AI Answers' ) ).resolves.toBeInTheDocument();
		const gated = screen.getByTestId( 'ai-answers-settings' );
		expect( gated ).toHaveClass( 'jp-search-ai-answers-tab__settings--gated' );
		expect( screen.queryByRole( 'link' ) ).not.toBeInTheDocument();
		expect( screen.queryByText( HELP ) ).not.toBeInTheDocument();
	} );

	const SELECT_EXPERIENCE = 'Select Embedded search or Overlay search on the Settings tab.';
	const ENABLE_INSTANT_SEARCH = 'Enable Instant Search on the Settings tab.';

	it.each( [
		[ 'theme search', { activeExperience: 'inline' }, SELECT_EXPERIENCE ],
		[ 'off', { activeExperience: 'off' }, SELECT_EXPERIENCE ],
		[
			'blocks overlay filtered off',
			{ activeExperience: 'overlay_blocks', isBlockOverlayEnabled: false },
			SELECT_EXPERIENCE,
		],
		[
			'theme search in the legacy settings UI',
			{ activeExperience: 'inline', isSearchBlocksEnabled: false },
			ENABLE_INSTANT_SEARCH,
		],
		[
			'embedded saved while search blocks are off',
			{ activeExperience: 'embedded', isSearchBlocksEnabled: false },
			ENABLE_INSTANT_SEARCH,
		],
		[
			'blocks overlay saved while search blocks are off',
			{ activeExperience: 'overlay_blocks', isSearchBlocksEnabled: false },
			ENABLE_INSTANT_SEARCH,
		],
	] )(
		'names the experiences to choose and locks the toggle with %s',
		async ( _, state, description ) => {
			setupStore( state );
			render( <AiAnswersTab /> );
			await expect(
				screen.findByText( 'AI Answers are unavailable in your current search experience.' )
			).resolves.toBeInTheDocument();
			expect( screen.getByText( description ) ).toBeInTheDocument();
			expect( screen.queryByRole( 'link' ) ).not.toBeInTheDocument();
			expect( screen.queryByText( HELP ) ).not.toBeInTheDocument();
			expect( screen.getByRole( 'checkbox' ) ).toBeDisabled();
		}
	);

	it.each( [ true, false ] )(
		'shows no warning or AI Answer block notice with Overlay search (search blocks on: %s)',
		async isSearchBlocksEnabled => {
			setupStore( { activeExperience: 'overlay', isSearchBlocksEnabled } );
			render( <AiAnswersTab /> );
			await expect( screen.findByRole( 'checkbox' ) ).resolves.toBeEnabled();
			expect(
				screen.queryByText( 'AI Answers are unavailable in your current search experience.' )
			).not.toBeInTheDocument();
			expect(
				screen.queryByText( 'Add the AI Answer block to your search template to show answers.' )
			).not.toBeInTheDocument();
			expect( screen.queryByRole( 'link' ) ).not.toBeInTheDocument();
			expect( screen.queryByText( HELP ) ).not.toBeInTheDocument();
		}
	);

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
		expect( screen.getByText( HELP ) ).toBeInTheDocument();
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
		setupStore( { isAiMasterEnabled: false, activeExperience: 'embedded' } );
		render( <AiAnswersTab /> );
		await expect(
			screen.findByText( 'Jetpack AI is turned off for this site.' )
		).resolves.toBeInTheDocument();
		expect( screen.getByText( /will apply again when AI is turned back on/ ) ).toBeInTheDocument();
		expect( screen.queryByText( HELP ) ).not.toBeInTheDocument();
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
