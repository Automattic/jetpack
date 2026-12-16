/**
 * Tests for the newsletter email design screen's entry point.
 *
 * The module mounts on import, so each case re-imports it in isolation after
 * arranging the page and the bootstrap response it expects to find.
 */

const mockRender = jest.fn();
const mockApiFetch = jest.fn();
const mockUse = jest.fn();
const mockCreatePreloadingMiddleware = jest.fn( map => ( { preloading: map } ) );

jest.mock( '@wordpress/element', () => {
	const actualElement = jest.requireActual( '@wordpress/element' );

	return {
		...actualElement,
		createRoot: () => ( { render: mockRender } ),
	};
} );

jest.mock( '@wordpress/api-fetch', () => {
	const apiFetch = ( ...args ) => mockApiFetch( ...args );

	apiFetch.use = ( ...args ) => mockUse( ...args );
	apiFetch.createPreloadingMiddleware = ( ...args ) => mockCreatePreloadingMiddleware( ...args );

	return { __esModule: true, default: apiFetch };
} );

const MockEmailEditor = () => null;

// What the real package resolves at module scope, which is why the entry imports the labels first.
// A title as well as a description: the titles are words the filter otherwise answers only while
// the Styles panel is on screen, and nothing is on screen yet when the package resolves them.
let mockCapturedHeadingDescription = null;
let mockCapturedHeadingTitle = null;

jest.mock( '@woocommerce/email-editor', () => {
	const { __ } = require( '@wordpress/i18n' );

	mockCapturedHeadingDescription = __(
		'Manage the fonts and typography used on headings.',
		'jetpack'
	);
	mockCapturedHeadingTitle = __( 'Headings', 'jetpack' );

	// The store name as well as the editor: the watchers address the package's store by it, and a
	// mock without it makes `select()` throw rather than report an unregistered store.
	return { ExperimentalEmailEditor: MockEmailEditor, storeName: 'email-editor/editor' };
} );

const mockRegisterBlockType = jest.fn();
const mockGetBlockType = jest.fn();

jest.mock( '@wordpress/blocks', () => ( {
	registerBlockType: ( ...args ) => mockRegisterBlockType( ...args ),
	getBlockType: ( ...args ) => mockGetBlockType( ...args ),
} ) );

// A stand-in registered under the name the entry point dispatches to.
//
// Registered rather than spied on, because `dispatch()` answers null for a store the registry does
// not hold. The real `@wordpress/block-editor` store cannot be loaded here — it resolves core's
// private APIs at import time and throws — which is also why the entry point addresses it by name.
//
// Recorded outside the reducer's state so the assertions read plain values. The lockdown is
// exercised by calling it directly, as the notice and block cases below are: `loadEntryPoint()`
// imports the entry through `jest.isolateModules`, whose registry this store is not in.
const mockBlockEditingModes = {};
const mockDispatchLog = [];

function mockRegisterBlockEditorStore( { createReduxStore, register } ) {
	register(
		createReduxStore( 'core/block-editor', {
			reducer: ( state = null, action ) => {
				if ( 'MARK_NOT_PERSISTENT' === action.type ) {
					mockDispatchLog.push( action.type );
				}

				if ( 'SET_BLOCK_EDITING_MODE' === action.type ) {
					mockDispatchLog.push( action.type );
					mockBlockEditingModes[ action.clientId ] = action.mode;
				}

				return state;
			},
			actions: {
				setBlockEditingMode: ( clientId = '', mode ) => ( {
					type: 'SET_BLOCK_EDITING_MODE',
					clientId,
					mode,
				} ),
				__unstableMarkNextChangeAsNotPersistent: () => ( { type: 'MARK_NOT_PERSISTENT' } ),
			},
			selectors: { getNothing: () => null },
		} )
	);
}

// Where core's Settings sidebar and the package's Styles panel both live. `active` is what the
// real selector reports: undefined until something chooses, null once the sidebar is closed.
const mockEnabledAreas = [];

function mockRegisterInterfaceStore( { createReduxStore, register } ) {
	register(
		createReduxStore( 'core/interface', {
			reducer: ( state = { active: undefined }, action ) => {
				if ( 'SET_ACTIVE' === action.type ) {
					return { active: action.area };
				}

				if ( 'ENABLE_COMPLEMENTARY_AREA' === action.type ) {
					mockEnabledAreas.push( [ action.scope, action.area ] );

					return { active: action.area };
				}

				return state;
			},
			actions: {
				enableComplementaryArea: ( scope, area ) => ( {
					type: 'ENABLE_COMPLEMENTARY_AREA',
					scope,
					area,
				} ),

				// Stands in for whoever chose first: core's sidebar on load, or the creator.
				setActiveComplementaryArea: area => ( { type: 'SET_ACTIVE', area } ),
			},
			selectors: { getActiveComplementaryArea: state => state.active },
		} )
	);
}

// Where the Template tab's styles row records whether it is expanded, and where the one-time
// expansion records that it has happened.
function mockRegisterPanelStores( { createReduxStore, register } ) {
	register(
		createReduxStore( 'core/preferences', {
			reducer: ( state = {}, action ) => {
				if ( 'RESET_PREFERENCES' === action.type ) {
					return {};
				}

				return 'SET_PREFERENCE' === action.type
					? { ...state, [ `${ action.scope }/${ action.name }` ]: action.value }
					: state;
			},
			actions: {
				set: ( scope, name, value ) => ( { type: 'SET_PREFERENCE', scope, name, value } ),
				resetPreferences: () => ( { type: 'RESET_PREFERENCES' } ),
			},
			selectors: { get: ( state, scope, name ) => state[ `${ scope }/${ name }` ] },
		} )
	);

	register(
		createReduxStore( 'core/editor', {
			reducer: ( state = [], action ) => {
				if ( 'RESET_PANELS' === action.type ) {
					return [];
				}

				if ( 'TOGGLE_PANEL' !== action.type ) {
					return state;
				}

				return state.includes( action.name )
					? state.filter( name => name !== action.name )
					: [ ...state, action.name ];
			},
			actions: {
				toggleEditorPanelOpened: name => ( { type: 'TOGGLE_PANEL', name } ),
				resetPanels: () => ( { type: 'RESET_PANELS' } ),
			},
			selectors: { isEditorPanelOpened: ( state, name ) => state.includes( name ) },
		} )
	);
}

mockRegisterBlockEditorStore( jest.requireActual( '@wordpress/data' ) );
mockRegisterInterfaceStore( jest.requireActual( '@wordpress/data' ) );
mockRegisterPanelStores( jest.requireActual( '@wordpress/data' ) );

jest.mock( '@wordpress/block-editor', () => ( { useBlockProps: () => ( {} ) } ) );

// Importing it for real resolves core's private APIs at load time and throws, the same trap that
// keeps the entry point addressing the block editor's store by name.
jest.mock( '@wordpress/editor', () => ( {
	PluginDocumentSettingPanel: ( { children } ) => children,
} ) );

const mockRegisterPlugin = jest.fn();

jest.mock( '@wordpress/plugins', () => ( {
	registerPlugin: ( ...args ) => mockRegisterPlugin( ...args ),
} ) );

const mockRecordEvent = jest.fn();

jest.mock( '@automattic/jetpack-analytics', () => ( {
	__esModule: true,
	default: {
		initialize: jest.fn(),
		assignSuperProps: jest.fn(),
		tracks: { recordEvent: ( ...args ) => mockRecordEvent( ...args ) },
	},
} ) );

jest.mock( '@automattic/jetpack-script-data', () => ( {
	...jest.requireActual( '@automattic/jetpack-script-data' ),
	getSiteType: () => 'jetpack',
} ) );

// The real stores rather than mocks. Mocking `@wordpress/data` wholesale drops `combineReducers`,
// which `@wordpress/components` needs at import time by way of `@wordpress/rich-text`.
const { act, render, screen } = require( '@testing-library/react' );
const userEvent = require( '@testing-library/user-event' ).default;

const { select, dispatch } = jest.requireActual( '@wordpress/data' );
const { store: noticesStore } = jest.requireActual( '@wordpress/notices' );
const { store: coreStore } = jest.requireActual( '@wordpress/core-data' );

// The cases below exercise the entry's exports directly rather than through `loadEntryPoint()`,
// which means nothing has told this copy of the analytics module that the page may record. A mount
// does it for the isolated copy itself. {@see pageData}
jest.requireActual( '../src/analytics' ).initializeTracks( {
	canSend: true,
	userData: { userid: 7, username: 'creator' },
	blogId: 12345,
} );

const ELEMENT_ID = 'jetpack-email-design-editor';

// The `@wordpress/data` module the last `loadEntryPoint()` gave the entry, so a test can dispatch
// into the registry the mount is watching.
let mockIsolatedData = null;

// The isolated `@wordpress/i18n`, so a test can ask it what the package's own strings resolve to.
let mockIsolatedI18n = null;

/**
 * The bootstrap response, in the shape the WordPress.com route returns it —
 * deliberately without the two settings that side strips before returning.
 *
 * @param {object} overrides - Values to replace, or `undefined` to drop a key.
 * @return {object} A bundle.
 */
function bootstrapBundle( overrides = {} ) {
	return {
		editor_settings: { styles: [ { css: 'body{}' } ] },
		editor_theme: { version: 3, settings: { color: { palette: [] } } },
		template: { id: 'pub/stylesheet//wpcom-newsletter' },
		global_styles: {
			post_id: 999999999,
			can_edit: false,
			record: {
				id: 999999999,
				title: { rendered: 'Email styles' },
				settings: {},
				styles: { color: { background: '#00ff00' } },
			},
		},
		// The same templates as full REST records, which is what the editor's core-data
		// resolution needs and what the four-field `template` above cannot stand in for.
		templates: [
			{
				id: 'pub/stylesheet//wpcom-newsletter',
				slug: 'wpcom-newsletter',
				title: { rendered: 'Newsletter' },
				content: { raw: '' },
				post_types: [ 'wp_template' ],
				source: 'theme',
				origin: 'theme',
				has_theme_file: true,
				type: 'wp_template',
				status: 'publish',
			},
		],
		personalization_tags: [],
		...overrides,
	};
}

/**
 * What the page localises: everything WordPress.com cannot know.
 *
 * @param {object} overrides - Values to replace, or `undefined` to drop a key.
 * @return {object} A `window.JetpackEmailDesignEditor` value.
 */
function pageData( overrides = {} ) {
	return {
		elementId: ELEMENT_ID,
		editorSettings: {
			allowedIframeStyleHandles: [ 'wp-block-library' ],
			__unstableResolvedAssets: { styles: '' },
		},
		urls: {
			back: '/wp-admin/admin.php?page=x',
			listings: '/wp-admin/edit.php',
			send: 'https://example.com/send',
		},
		userEmail: 'creator@example.com',
		globalStylesPostId: 878,
		tracks: {
			canSend: true,
			userData: { userid: 7, username: 'creator' },
			blogId: 12345,
		},
		...overrides,
	};
}

/**
 * Import the entry point fresh and let its mount settle.
 *
 * @return {Promise<void>} Resolves once the mount has rendered.
 */
async function loadEntryPoint() {
	jest.isolateModules( () => {
		// The isolated registry is a different one, so the stand-in stores have to be registered in
		// it too — otherwise the mount's own dispatches find nothing and silently no-op. Kept so a
		// test can move that registry the way the editor would once it has mounted.
		mockIsolatedData = require( '@wordpress/data' );
		mockRegisterBlockEditorStore( mockIsolatedData );
		mockRegisterInterfaceStore( mockIsolatedData );
		mockRegisterPanelStores( mockIsolatedData );
		mockIsolatedI18n = require( '@wordpress/i18n' );
		require( '../src/index' );
	} );

	// The mount fetches before rendering, so let the microtask queue drain.
	await new Promise( resolve => setTimeout( resolve, 0 ) );
}

/**
 * The props the entry point handed to the editor.
 *
 * @return {object} Props of the mounted editor element.
 */
function mountedEditorProps() {
	const [ tree ] = mockRender.mock.calls[ 0 ];

	// The entry mounts the editor inside StrictMode.
	return tree.props.children.props;
}

/**
 * Whether the entry rendered its error state rather than the editor.
 *
 * @return {boolean} True when the last render was not the editor.
 */
function renderedTheErrorState() {
	if ( ! mockRender.mock.calls.length ) {
		return false;
	}

	const [ tree ] = mockRender.mock.calls[ 0 ];

	return tree.type !== undefined && tree.props?.children?.type !== MockEmailEditor;
}

/**
 * Render the error the mount produced with this file's copy of React.
 *
 * The isolated tree's components would call hooks on the isolated React, which this `render()` never set up.
 *
 * @return {object} The `render()` result.
 */
function renderLoadError() {
	const { LoadError } = jest.requireActual( '../src/index' );

	return render( <LoadError { ...mockRender.mock.calls[ 0 ][ 0 ].props } /> );
}

describe( 'Email design editor entry point', () => {
	beforeEach( () => {
		document.body.innerHTML = `<div id="${ ELEMENT_ID }"></div>`;
		delete window.JetpackEmailDesignEditor;
		mockRender.mockClear();
		mockUse.mockClear();
		mockCreatePreloadingMiddleware.mockClear();
		mockRegisterBlockType.mockClear();
		mockGetBlockType.mockReset();
		// By type: `removeAllNotices()` defaults to the `default` type and would leave the
		// snackbar the save path creates, so it would leak into the next test.
		dispatch( noticesStore ).removeAllNotices( 'snackbar' );
		dispatch( noticesStore ).removeAllNotices( 'default' );
		dispatch( noticesStore ).removeAllNotices( 'default', 'email-editor' );
		Object.keys( mockBlockEditingModes ).forEach( key => delete mockBlockEditingModes[ key ] );
		mockDispatchLog.length = 0;
		mockEnabledAreas.length = 0;
		mockRegisterPlugin.mockClear();
		mockRecordEvent.mockClear();
		dispatch( 'core/interface' ).setActiveComplementaryArea( undefined );
		dispatch( 'core/preferences' ).resetPreferences();
		dispatch( 'core/editor' ).resetPanels();
		mockApiFetch.mockReset();
		mockApiFetch.mockResolvedValue( bootstrapBundle() );
		jest.spyOn( console, 'error' ).mockImplementation( () => {} );
	} );

	afterEach( () => {
		// eslint-disable-next-line no-console
		console.error.mockRestore();
	} );

	describe( 'when it should not mount at all', () => {
		it( 'returns without fetching when the page provides no configuration', async () => {
			await loadEntryPoint();

			expect( mockApiFetch ).not.toHaveBeenCalled();
			expect( mockRender ).not.toHaveBeenCalled();
		} );

		it( 'returns without fetching when the container is missing', async () => {
			document.body.innerHTML = '';
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			expect( mockApiFetch ).not.toHaveBeenCalled();
			expect( mockRender ).not.toHaveBeenCalled();
		} );
	} );

	describe( 'fetching the bundle', () => {
		it( 'asks the local wpcom route, which every platform answers', async () => {
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			expect( mockApiFetch ).toHaveBeenCalledWith( {
				path: '/wpcom/v2/email-editor-bootstrap',
			} );
		} );

		it( 'passes on a template slug when the page names one', async () => {
			window.JetpackEmailDesignEditor = pageData( { templateSlug: 'wpcom-digest' } );

			await loadEntryPoint();

			expect( mockApiFetch.mock.calls[ 0 ][ 0 ].path ).toContain( 'template_slug=wpcom-digest' );
		} );

		// The previewer's link carries the post the reader was looking at, so the canvas previews
		// it rather than the sample post. NL-1051.
		it( 'passes on the post to preview when the page names one', async () => {
			window.JetpackEmailDesignEditor = pageData( { postId: 4242 } );

			await loadEntryPoint();

			expect( mockApiFetch.mock.calls[ 0 ][ 0 ].path ).toContain( 'post_id=4242' );
		} );

		it( 'passes on both the template and the post together', async () => {
			window.JetpackEmailDesignEditor = pageData( {
				templateSlug: 'wpcom-digest',
				postId: 4242,
			} );

			await loadEntryPoint();

			const path = mockApiFetch.mock.calls[ 0 ][ 0 ].path;

			expect( path ).toContain( 'template_slug=wpcom-digest' );
			expect( path ).toContain( 'post_id=4242' );
		} );

		it( 'asks for no particular post when the page names none', async () => {
			window.JetpackEmailDesignEditor = pageData( { postId: null } );

			await loadEntryPoint();

			expect( mockApiFetch ).toHaveBeenCalledWith( {
				path: '/wpcom/v2/email-editor-bootstrap',
			} );
		} );

		it( 'takes the template id from the bundle rather than deriving one', async () => {
			// The id is namespaced by whichever theme served it, so a site computing it
			// locally is right on Simple and wrong on Atomic and self-hosted.
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			expect( mountedEditorProps().postId ).toBe( 'pub/stylesheet//wpcom-newsletter' );
			expect( mountedEditorProps().postType ).toBe( 'wp_template' );
		} );

		it( 'shows an error instead of a blank screen when the fetch fails', async () => {
			mockApiFetch.mockRejectedValue( new Error( 'network' ) );
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			expect( mockRender ).toHaveBeenCalledTimes( 1 );
			expect( renderedTheErrorState() ).toBe( true );
		} );

		it.each( [
			[ 'email_editor_not_enabled', 501, 'Email design is not available on this site.' ],
			[ 'rest_unauthorized', 403, 'Connect your WordPress.com account to edit the email design.' ],
		] )( 'explains a %s refusal rather than asking for a reload', async ( code, status, text ) => {
			mockApiFetch.mockRejectedValue( { code, message: 'Refused.', data: { status } } );
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();
			const { container } = renderLoadError();

			expect( container ).toHaveTextContent( text );
			expect( container ).not.toHaveTextContent( /reload the page/ );
			expect( mockRecordEvent ).toHaveBeenCalledWith(
				'jetpack_newsletter_email_design_load_error',
				{ site_type: 'jetpack', reason: code }
			);
		} );

		it( 'offers a connect link that returns to this screen when the account is not connected', async () => {
			mockApiFetch.mockRejectedValue( {
				code: 'rest_unauthorized',
				message: 'Refused.',
				data: { status: 401 },
			} );
			window.JetpackEmailDesignEditor = pageData();
			window.JetpackScriptData = { site: { admin_url: 'https://example.org/wp-admin/' } };

			await loadEntryPoint();
			renderLoadError();
			delete window.JetpackScriptData;

			const href = new URL(
				screen.getByRole( 'link', { name: 'Connect your WordPress.com account' } ).href
			);

			expect( href.origin + href.pathname ).toBe( 'https://example.org/wp-admin/admin.php' );
			expect( href.searchParams.get( 'connect_url_redirect' ) ).toBe( '1' );
			expect( href.searchParams.get( 'from' ) ).toBe( 'jetpack_newsletter_email_design' );
			expect( href.searchParams.get( 'redirect_after_auth' ) ).toBe( window.location.href );
		} );

		it( 'shows an error when the bundle carries no template id', async () => {
			mockApiFetch.mockResolvedValue( bootstrapBundle( { template: undefined } ) );
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			expect( renderedTheErrorState() ).toBe( true );
		} );

		// The arrival is recorded server-side, so this is the difference between a creator who
		// reached the screen and one who got an editor. NL-1088.
		it( 'records a load that failed', async () => {
			mockApiFetch.mockRejectedValue( new Error( 'network' ) );
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			expect( mockRecordEvent ).toHaveBeenCalledWith(
				'jetpack_newsletter_email_design_load_error',
				{ site_type: 'jetpack', reason: 'unknown' }
			);
		} );

		it( 'records nothing when the site may not send', async () => {
			mockApiFetch.mockRejectedValue( new Error( 'network' ) );
			window.JetpackEmailDesignEditor = pageData( {
				tracks: { canSend: false, userData: null, blogId: null },
			} );

			await loadEntryPoint();

			expect( mockRecordEvent ).not.toHaveBeenCalled();
		} );
	} );

	describe( 'the configuration it builds', () => {
		it( 'reads the keys the editor store actually reads', async () => {
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			// The five keys `SET_EDITOR_CONFIG` reduces. Any of them undefined and the
			// editor boots without settings, theme or navigation, reporting nothing.
			const { config } = mountedEditorProps();

			expect( config.theme ).toEqual( { version: 3, settings: { color: { palette: [] } } } );
			expect( config.urls ).toEqual( pageData().urls );
			expect( config.userEmail ).toBe( 'creator@example.com' );
			expect( config.globalStylesPostId ).toBe( 999999999 );
			expect( config.editorSettings ).toBeDefined();
		} );

		it( 'merges the site half of the settings over the WordPress.com half', async () => {
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			// WordPress.com strips these two before returning the bundle, because they
			// describe the installation rather than the design. Losing them is what
			// leaves the site's own CSS in the canvas.
			expect( mountedEditorProps().config.editorSettings ).toEqual( {
				styles: [ { css: 'body{}' } ],
				allowedIframeStyleHandles: [ 'wp-block-library' ],
				__unstableResolvedAssets: { styles: '' },
				isFullScreenForced: true,
			} );
		} );

		// Without it the admin menu stays, and its flyouts open over a full-viewport canvas that
		// no z-index can sit both above and below. Forced last so neither half can turn it off.
		it.each( [
			[ 'WordPress.com', 'bundle' ],
			[ 'the page', 'page' ],
		] )( 'keeps fullscreen forced even when %s asks for it off', async ( _label, half ) => {
			const off = { isFullScreenForced: false };
			mockApiFetch.mockResolvedValue(
				bootstrapBundle( 'bundle' === half ? { editor_settings: off } : {} )
			);
			window.JetpackEmailDesignEditor = pageData( 'page' === half ? { editorSettings: off } : {} );

			await loadEntryPoint();

			expect( mountedEditorProps().config.editorSettings.isFullScreenForced ).toBe( true );
		} );

		// `core/post-featured-image` is a core block, so WordPress.com cannot describe it in `blocks`
		// and no `preview_html` reaches it. It reports whether a send carries the image instead.
		it( 'hides the featured image when WordPress.com says sends carry none', async () => {
			mockApiFetch.mockResolvedValue( bootstrapBundle( { shows_featured_image: false } ) );
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			expect( mountedEditorProps().config.editorSettings.styles ).toContainEqual( {
				css: expect.stringContaining( '.wp-block-post-featured-image' ),
			} );
		} );

		it( 'keeps the stylesheet WordPress.com sent rather than replacing it', async () => {
			mockApiFetch.mockResolvedValue( bootstrapBundle( { shows_featured_image: false } ) );
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			// The email's own CSS travels in this array too, and the canvas paints from all of it.
			expect( mountedEditorProps().config.editorSettings.styles ).toContainEqual( {
				css: 'body{}',
			} );
		} );

		it.each( [
			[ 'says sends carry one', true ],
			[ 'does not say either way', undefined ],
		] )( 'leaves the featured image alone when WordPress.com %s', async ( _label, shows ) => {
			mockApiFetch.mockResolvedValue( bootstrapBundle( { shows_featured_image: shows } ) );
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			expect( mountedEditorProps().config.editorSettings.styles ).toEqual( [ { css: 'body{}' } ] );
		} );

		it( 'sizes image captions from the design the bundle carries, beside the other rules', async () => {
			mockApiFetch.mockResolvedValue(
				bootstrapBundle( {
					shows_featured_image: false,
					global_styles: {
						...bootstrapBundle().global_styles,
						record: {
							...bootstrapBundle().global_styles.record,
							styles: { typography: { fontSize: '22px' } },
						},
					},
				} )
			);
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			// Without the variable the caption cells inherit the `font-size: 0px` the image tables
			// carry. Asserted whole, since every rule travels in this one array.
			expect( mountedEditorProps().config.editorSettings.styles ).toEqual( [
				{ css: 'body{}' },
				{ css: '.is-root-container{--wpcom-email-root-font-size:22px; }' },
				{ css: '.wp-block-post-featured-image { display: none; }' },
			] );
		} );

		it( 'leaves captions to the fallback when neither half of the bundle sets a size', async () => {
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			expect(
				mountedEditorProps().config.editorSettings.styles.some( entry =>
					entry.css?.includes( '--wpcom-email-root-font-size' )
				)
			).toBe( false );
		} );

		it( 'does not pass the bundle through in its own shape', async () => {
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			// The bundle's keys are snake_case and the store reads camelCase, so passing
			// it through unmapped is silently empty rather than an error.
			const { config } = mountedEditorProps();

			expect( config ).not.toHaveProperty( 'editor_settings' );
			expect( config ).not.toHaveProperty( 'editor_theme' );
			expect( config ).not.toHaveProperty( 'template' );
			expect( config ).not.toHaveProperty( 'elementId' );
		} );

		it( 'takes the global styles post id from the bundle, not the page', async () => {
			// A WordPress.com post id. A page working it out locally is right on Simple and
			// wrong on Atomic and self-hosted, exactly as for the template's id.
			window.JetpackEmailDesignEditor = pageData( { globalStylesPostId: 878 } );

			await loadEntryPoint();

			expect( mountedEditorProps().config.globalStylesPostId ).toBe( 999999999 );
		} );

		it( 'falls back to the page when the bundle carries no global styles post id', async () => {
			// Degrades to the previous behaviour against a bundle deployed before NL-871.
			mockApiFetch.mockResolvedValue( bootstrapBundle( { global_styles: undefined } ) );
			window.JetpackEmailDesignEditor = pageData( { globalStylesPostId: 878 } );

			await loadEntryPoint();

			expect( mountedEditorProps().config.globalStylesPostId ).toBe( 878 );
		} );

		it( 'defaults a missing global styles post id to null rather than undefined', async () => {
			mockApiFetch.mockResolvedValue( bootstrapBundle( { global_styles: undefined } ) );
			window.JetpackEmailDesignEditor = pageData( { globalStylesPostId: undefined } );

			await loadEntryPoint();

			expect( mountedEditorProps().config.globalStylesPostId ).toBeNull();
		} );
	} );

	describe( 'the urls it will let the editor navigate to', () => {
		const { buildEditorConfig } = jest.requireActual( '../src/index' );

		// Each of these is assigned to `window.location.href` by a header button, so a
		// scheme the browser executes rather than navigates to is code running in
		// wp-admin with the administrator's session.
		it.each( [ [ 'back' ], [ 'listings' ], [ 'send' ] ] )(
			'rejects a javascript: url in %s',
			key => {
				const data = pageData( {
					urls: { ...pageData().urls, [ key ]: 'javascript:alert(1)' },
				} );

				expect( () => buildEditorConfig( bootstrapBundle(), data ) ).toThrow(
					/must be an http or https URL/
				);
			}
		);

		it( 'rejects a javascript: url disguised by leading whitespace', () => {
			// The URL parser strips this before reading the scheme, so a check against
			// the raw string would pass it through.
			const data = pageData( {
				urls: { ...pageData().urls, back: '  javascript:alert(1)' },
			} );

			expect( () => buildEditorConfig( bootstrapBundle(), data ) ).toThrow(
				/must be an http or https URL/
			);
		} );

		it( 'rejects a data: url', () => {
			const data = pageData( {
				urls: { ...pageData().urls, back: 'data:text/html,<script></script>' },
			} );

			expect( () => buildEditorConfig( bootstrapBundle(), data ) ).toThrow(
				/must be an http or https URL/
			);
		} );

		it( 'shows the error state rather than mounting when a url is rejected', async () => {
			window.JetpackEmailDesignEditor = pageData( {
				urls: { ...pageData().urls, back: 'javascript:alert(1)' },
			} );

			await loadEntryPoint();

			expect( renderedTheErrorState() ).toBe( true );
		} );
	} );

	describe( 'preloading the templates the editor resolves', () => {
		const { buildPreloadMap } = jest.requireActual( '../src/index' );
		const templateId = 'pub/stylesheet//wpcom-newsletter';

		/**
		 * The map handed to `createPreloadingMiddleware` on the last mount.
		 *
		 * @return {object} The preload map.
		 */
		function preloadedMap() {
			return mockCreatePreloadingMiddleware.mock.calls[ 0 ][ 0 ];
		}

		it( 'preloads the collection under every context it has been seen asked for', async () => {
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			const map = preloadedMap();

			// Including no context at all: this editor asks for `?context=edit` on WordPress
			// 7.1, the same load on WordPress.com asks for none, and a miss leaves the editor
			// waiting on a record that never arrives.
			expect( map[ '/wp/v2/templates' ].body ).toHaveLength( 1 );
			expect( map[ '/wp/v2/templates?context=edit' ].body ).toHaveLength( 1 );
			expect( map[ '/wp/v2/templates?context=view' ].body ).toHaveLength( 1 );
		} );

		it( 'preloads the item under the id the bundle gave, not one it derived', async () => {
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			expect( preloadedMap() ).toHaveProperty( `/wp/v2/templates/${ templateId }?context=edit` );
		} );

		it( 'passes the records through untouched, since the editor reads fields we cannot invent', async () => {
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			// `post_types` is read without optional chaining in the package's selectors, so a
			// record missing it throws rather than degrading.
			const [ record ] = preloadedMap()[ '/wp/v2/templates?context=edit' ].body;

			expect( record.post_types ).toEqual( [ 'wp_template' ] );
			expect( record.source ).toBe( 'theme' );
			expect( record.has_theme_file ).toBe( true );
		} );

		it( 'gives every entry headers, which parse:false callers read unconditionally', async () => {
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			const { OPTIONS = {}, ...paths } = preloadedMap();

			// `OPTIONS` is the format's own container for OPTIONS responses rather than a path,
			// so its entries are one level down.
			[ ...Object.values( paths ), ...Object.values( OPTIONS ) ].forEach( entry => {
				expect( entry.headers ).toBeDefined();
			} );
		} );

		it( 'installs the middleware before the editor mounts', async () => {
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			// core-data resolves the template on the editor's first render, so a middleware
			// installed afterwards would be too late to answer for it.
			expect( mockUse.mock.invocationCallOrder[ 0 ] ).toBeLessThan(
				mockRender.mock.invocationCallOrder[ 0 ]
			);
		} );

		it( 'preloads the global styles record under every context', async () => {
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			const map = preloadedMap();
			const base = '/wp/v2/global-styles/999999999';

			// The record's contents are what paint the canvas, not just its id — measured on
			// WordPress.com, where a preloaded record's colour won over the stored design.
			[ base, `${ base }?context=view`, `${ base }?context=edit` ].forEach( path => {
				expect( map[ path ].body.styles.color.background ).toBe( '#00ff00' );
			} );
		} );

		it( 'answers the canUser probe, without which the canvas renders unstyled', async () => {
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			// The package guards on `postId && undefined !== canEdit`, and canEdit comes from an
			// OPTIONS request. Preload only the GET and it stays undefined, the selector returns
			// null, and the result is indistinguishable from the id never arriving.
			expect( preloadedMap().OPTIONS[ '/wp/v2/global-styles/999999999' ].headers.Allow ).toBe(
				'GET'
			);
		} );

		it( 'allows writes only when the bundle says the user may edit', async () => {
			mockApiFetch.mockResolvedValue(
				bootstrapBundle( {
					global_styles: {
						...bootstrapBundle().global_styles,
						can_edit: true,
					},
				} )
			);
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			expect( preloadedMap().OPTIONS[ '/wp/v2/global-styles/999999999' ].headers.Allow ).toBe(
				'GET, POST, PUT'
			);
		} );

		it( 'never keys a global styles record other than its own', async () => {
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			// The editor also loads the site's own record — measured as global-styles/2. Anything
			// broader than an exact id would push the site's own design through this plumbing.
			const map = preloadedMap();
			const keyed = [ ...Object.keys( map ), ...Object.keys( map.OPTIONS || {} ) ].filter( k =>
				k.includes( 'global-styles' )
			);

			expect( keyed.every( k => k.startsWith( '/wp/v2/global-styles/999999999' ) ) ).toBe( true );
			expect( keyed ).not.toContain( '/wp/v2/global-styles/2' );
		} );

		it.each( [
			[ 'a query string smuggled into the id', '2?context=edit' ],
			[ 'a numeric string', '999999999' ],
			[ 'zero', 0 ],
			[ 'a float', 1.5 ],
		] )( 'preloads no global styles path for %s', async ( _label, postId ) => {
			mockApiFetch.mockResolvedValue(
				bootstrapBundle( {
					global_styles: { ...bootstrapBundle().global_styles, post_id: postId },
				} )
			);
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			// The keys are interpolated from this value, and the editor loads the site's own
			// global-styles record alongside ours. An id carrying a query string or a slash would
			// widen what we answer for — `2?context=edit` is the site's own record's path.
			const map = preloadedMap();

			expect( Object.keys( map ).some( k => k.includes( 'global-styles' ) ) ).toBe( false );
			expect( Object.keys( map.OPTIONS || {} ) ).toHaveLength( 0 );
		} );

		it.each( [
			[ 'a query string smuggled into the id', '2?context=edit' ],
			[ 'a numeric string', '999999999' ],
			[ 'zero', 0 ],
			[ 'a negative id', -1 ],
			[ 'a float', 1.5 ],
		] )( 'falls back to the page id rather than passing on %s', async ( _label, postId ) => {
			// `??` only falls through on null/undefined, so an invalid id that is merely falsy —
			// 0 — would otherwise reach the editor instead of the fallback.
			mockApiFetch.mockResolvedValue(
				bootstrapBundle( {
					global_styles: { ...bootstrapBundle().global_styles, post_id: postId },
				} )
			);
			window.JetpackEmailDesignEditor = pageData( { globalStylesPostId: 878 } );

			await loadEntryPoint();

			expect( mountedEditorProps().config.globalStylesPostId ).toBe( 878 );
		} );

		it( 'preloads the template half even when the bundle carries no global styles', async () => {
			mockApiFetch.mockResolvedValue( bootstrapBundle( { global_styles: undefined } ) );
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			expect( preloadedMap() ).toHaveProperty( '/wp/v2/templates' );
			expect( preloadedMap().OPTIONS ).toBeUndefined();
		} );

		it( 'preloads the global styles half even when the bundle carries no templates', async () => {
			mockApiFetch.mockResolvedValue( bootstrapBundle( { templates: undefined } ) );
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			expect( preloadedMap() ).toHaveProperty( '/wp/v2/global-styles/999999999' );
			expect( preloadedMap() ).not.toHaveProperty( '/wp/v2/templates' );
		} );

		it( 'preloads nothing when the bundle carries no preloadable records', async () => {
			mockApiFetch.mockResolvedValue(
				bootstrapBundle( {
					templates: undefined,
					global_styles: undefined,
					personalization_tags: undefined,
				} )
			);
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			// WordPress.com does not send these yet. The editor must still mount rather than
			// the entry throwing on a key that is not there.
			expect( mockCreatePreloadingMiddleware ).not.toHaveBeenCalled();
			expect( renderedTheErrorState() ).toBe( false );

			// The save, test-send and read-only middlewares still install: the page named a
			// record even though the bundle carried none, and a write to it is still ours to catch.
			expect( mockUse ).toHaveBeenCalledTimes( 3 );
		} );

		describe( 'the Allow header the preloaded responses carry', () => {
			const id = 999999999;

			/**
			 * core-data derives a record's permissions from the `GET` response as well as the
			 * `OPTIONS` one, and reads a missing header as "nothing is permitted". The `GET`s
			 * resolve last, so dropping the header there hides the Styles panel outright.
			 *
			 * @param {boolean} canEdit - What WordPress.com reported for the record.
			 * @return {object} The preload map.
			 */
			function mapFor( canEdit ) {
				const bundle = bootstrapBundle( {
					global_styles: {
						post_id: id,
						can_edit: canEdit,
						record: { id, styles: {} },
					},
				} );

				return buildPreloadMap( bundle, templateId );
			}

			it( 'grants writes on every entry for the record when it is editable', () => {
				const map = mapFor( true );

				expect( map[ `/wp/v2/global-styles/${ id }` ].headers.Allow ).toBe( 'GET, POST, PUT' );
				expect( map[ `/wp/v2/global-styles/${ id }?context=edit` ].headers.Allow ).toBe(
					'GET, POST, PUT'
				);
				expect( map[ `/wp/v2/global-styles/${ id }?context=view` ].headers.Allow ).toBe(
					'GET, POST, PUT'
				);
				expect( map.OPTIONS[ `/wp/v2/global-styles/${ id }` ].headers.Allow ).toBe(
					'GET, POST, PUT'
				);
			} );

			it( 'grants only reads on every entry when it is not editable', () => {
				const map = mapFor( false );

				expect( map[ `/wp/v2/global-styles/${ id }` ].headers.Allow ).toBe( 'GET' );
				expect( map[ `/wp/v2/global-styles/${ id }?context=edit` ].headers.Allow ).toBe( 'GET' );
				expect( map.OPTIONS[ `/wp/v2/global-styles/${ id }` ].headers.Allow ).toBe( 'GET' );
			} );

			it( 'says the template is read-only rather than saying nothing', () => {
				const map = buildPreloadMap( bootstrapBundle(), templateId );

				expect( map[ `/wp/v2/templates/${ templateId }` ].headers.Allow ).toBe( 'GET' );
			} );
		} );

		it( 'installs nothing when the bundle sends an empty template collection', () => {
			const empty = bootstrapBundle( {
				templates: [],
				global_styles: undefined,
				personalization_tags: undefined,
			} );

			expect( buildPreloadMap( empty, templateId ) ).toBeNull();
		} );

		it( 'omits the item entry when no record matches the template id', () => {
			const map = buildPreloadMap( bootstrapBundle(), 'pub/other//something-else' );

			expect( Object.keys( map ).filter( k => k.startsWith( '/wp/v2/templates' ) ) ).toEqual( [
				'/wp/v2/templates',
				'/wp/v2/templates?context=edit',
				'/wp/v2/templates?context=view',
			] );
		} );

		it( 'preloads the template at view context and answers the package default lookup', () => {
			const bundle = bootstrapBundle();
			const map = buildPreloadMap( bundle, templateId );
			const expected = { body: bundle.templates[ 0 ], headers: { Allow: 'GET' } };

			expect( map[ `/wp/v2/templates/${ templateId }?context=view` ] ).toEqual( expected );
			expect( map[ '/wp/v2/templates/lookup?slug=email-general' ] ).toEqual( expected );
		} );

		describe( 'preloading personalization tags from the bundle', () => {
			const tags = [
				{
					name: 'Like Button URL',
					token: '[like-button-url]',
					category: 'Links',
					attributes: [],
					valueToInsert: '[like-button-url]',
					postTypes: [],
				},
				{
					name: 'Unsubscribe URL',
					token: '[unsubscribe-url]',
					category: 'Links',
					attributes: [],
					valueToInsert: '[unsubscribe-url]',
					postTypes: [],
				},
			];

			const encodedTemplateId = encodeURIComponent( templateId );

			it( 'preloads personalization tags for the template post id and without one', () => {
				const map = buildPreloadMap(
					bootstrapBundle( { personalization_tags: tags } ),
					templateId
				);
				const expected = {
					body: tags,
					headers: {
						'X-WP-Total': '2',
						'X-WP-TotalPages': '1',
					},
				};

				expect(
					map[
						`/woocommerce-email-editor/v1/personalization_tags?context=view&per_page=-1&post_id=${ encodedTemplateId }`
					]
				).toEqual( expected );
				expect(
					map[ '/woocommerce-email-editor/v1/personalization_tags?context=view&per_page=-1' ]
				).toEqual( expected );
			} );

			it( 'preloads an empty personalization_tags array so the client does not hit a missing route', () => {
				const map = buildPreloadMap(
					bootstrapBundle( {
						templates: undefined,
						global_styles: undefined,
						personalization_tags: [],
					} ),
					templateId
				);

				expect(
					map[
						`/woocommerce-email-editor/v1/personalization_tags?context=view&per_page=-1&post_id=${ encodedTemplateId }`
					]
				).toEqual( {
					body: [],
					headers: {
						'X-WP-Total': '0',
						'X-WP-TotalPages': '1',
					},
				} );
			} );

			it.each( [
				[ 'absent', undefined ],
				[ 'not an array', 'nope' ],
			] )( 'omits personalization tag preloads when the key is %s', ( _label, value ) => {
				const map = buildPreloadMap(
					bootstrapBundle( { personalization_tags: value } ),
					templateId
				);

				expect( Object.keys( map ).some( k => k.includes( 'personalization_tags' ) ) ).toBe(
					false
				);
			} );
		} );
	} );

	describe( 'the email blocks WordPress.com registers in PHP', () => {
		const { registerEmailBlocks } = jest.requireActual( '../src/index' );

		const payload = blocks => ( { blocks } );

		const HEADER_PREVIEW =
			'<div class="email-header"><a href="https://example.com">A blog</a></div>';

		/**
		 * Render the `edit` of the block the last call registered.
		 *
		 * @return {void}
		 */
		function renderEdit() {
			const [ , settings ] = mockRegisterBlockType.mock.calls[ 0 ];
			const Edit = settings.edit;

			render( <Edit /> );
		}

		it( 'registers each one the site has no definition for', () => {
			registerEmailBlocks(
				payload( [
					{ name: 'wpcom/email-header', title: 'Email header', category: 'text' },
					{ name: 'wpcom/email-footer', title: 'Email footer' },
				] )
			);

			expect( mockRegisterBlockType ).toHaveBeenCalledTimes( 2 );
			expect( mockRegisterBlockType ).toHaveBeenCalledWith(
				'wpcom/email-header',
				expect.objectContaining( { title: 'Email header', category: 'text' } )
			);
			// Defaulted rather than left undefined, which would fail block registration.
			expect( mockRegisterBlockType ).toHaveBeenCalledWith(
				'wpcom/email-footer',
				expect.objectContaining( { category: 'design', attributes: {} } )
			);
		} );

		it( 'leaves a block the site already registered alone', () => {
			mockGetBlockType.mockReturnValue( { name: 'wpcom/email-header' } );

			registerEmailBlocks( payload( [ { name: 'wpcom/email-header', title: 'Ours' } ] ) );

			// Registering over a real implementation would replace it with a placeholder.
			expect( mockRegisterBlockType ).not.toHaveBeenCalled();
		} );

		// The last case is not just an unlabelled block: a non-string title reaches the
		// placeholder as a React child, and an object there throws instead of rendering.
		it.each( [
			[ 'reported no title', undefined ],
			[ 'reported an empty title', '' ],
			[ 'reported a title that is not a string', { rendered: 'Email header' } ],
		] )( 'labels a block that %s with its slug', ( _label, title ) => {
			registerEmailBlocks( payload( [ { name: 'lately/bulletin-intro', title } ] ) );

			expect( mockRegisterBlockType ).toHaveBeenCalledWith(
				'lately/bulletin-intro',
				expect.objectContaining( { title: 'lately/bulletin-intro' } )
			);
		} );

		it.each( [
			[ 'no blocks key', {} ],
			[ 'a non-array', { blocks: 'nope' } ],
			[ 'an entry with no name', { blocks: [ { title: 'Nameless' } ] } ],
		] )( 'registers nothing given %s', ( _label, bundle ) => {
			expect( () => registerEmailBlocks( bundle ) ).not.toThrow();
			expect( mockRegisterBlockType ).not.toHaveBeenCalled();
		} );

		it( 'shows the structure WordPress.com rendered rather than the block name', () => {
			registerEmailBlocks(
				payload( [
					{ name: 'wpcom/email-header', title: 'Email header', preview_html: HEADER_PREVIEW },
				] )
			);

			renderEdit();

			expect( screen.getByText( 'A blog' ) ).toBeInTheDocument();
			expect( screen.queryByText( 'Email header' ) ).not.toBeInTheDocument();
		} );

		it( 'makes the preview inert, so a click selects the block instead of following a link', () => {
			registerEmailBlocks(
				payload( [
					{ name: 'wpcom/email-header', title: 'Email header', preview_html: HEADER_PREVIEW },
				] )
			);

			renderEdit();

			// No query expresses "this subtree is inert", which is the whole assertion: it is what
			// keeps the email's own links from taking focus or navigating out of the canvas.
			// eslint-disable-next-line testing-library/no-node-access -- see above.
			expect( screen.getByText( 'A blog' ).closest( '[inert]' ) ).not.toBeNull();
		} );

		// A block WordPress.com could not render arrives without the key rather than with an empty
		// one, so the label has to survive as the fallback.
		it.each( [
			[ 'sent no preview', undefined ],
			[ 'sent an empty preview', '' ],
			[ 'sent a preview that is not a string', { rendered: '<p>x</p>' } ],
		] )( 'labels a block that %s with its title', ( _label, previewHtml ) => {
			registerEmailBlocks(
				payload( [
					{ name: 'wpcom/email-header', title: 'Email header', preview_html: previewHtml },
				] )
			);

			renderEdit();

			expect( screen.getByText( 'Email header' ) ).toBeInTheDocument();
		} );

		it( 'registers before the editor renders, not after', async () => {
			const order = [];
			mockRegisterBlockType.mockImplementation( () => order.push( 'register' ) );
			mockRender.mockImplementation( () => order.push( 'render' ) );
			mockApiFetch.mockResolvedValue(
				bootstrapBundle( { blocks: [ { name: 'wpcom/email-header', title: 'Email header' } ] } )
			);
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			// The template is parsed on first render and resolved against the registry then, so
			// registering afterwards leaves the same unsupported-block errors.
			expect( order ).toEqual( [ 'register', 'render' ] );
		} );
	} );

	// The template's core blocks arrive with their own inspector controls, and nothing here saves
	// template edits — so every one of them is offered and then silently does nothing.
	describe( 'the block editing the canvas takes away', () => {
		const { lockCanvasEditing } = jest.requireActual( '../src/index' );

		it( 'disables editing on the root, which covers blocks the bundle never describes', () => {
			lockCanvasEditing();

			expect( mockBlockEditingModes ).toEqual( { '': 'disabled' } );
		} );

		it( 'locks the canvas as part of mounting, not only when called directly', async () => {
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			expect( mockBlockEditingModes ).toEqual( { '': 'disabled' } );
		} );

		it( 'does not lock a canvas that never loaded', async () => {
			mockApiFetch.mockRejectedValue( new Error( 'nope' ) );
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			expect( mockBlockEditingModes ).toEqual( {} );
		} );

		it( 'does not leave the editor holding a change to save', () => {
			lockCanvasEditing();

			// A mode is a view setting. Unmarked, it lands as an undo step and the editor opens
			// believing the creator has unsaved work.
			expect( mockDispatchLog ).toEqual( [ 'MARK_NOT_PERSISTENT', 'SET_BLOCK_EDITING_MODE' ] );
		} );
	} );

	// Three of three testers opened the sidebar, found Template and Blocks, and concluded the
	// screen had no styles at all. NL-948.
	describe( 'the Styles panel a creator has to find', () => {
		const {
			expandStylesPanelOnce,
			openStylesSidebar,
			openStylesSidebarOnLoad,
			registerEditorPlugin,
			screenControls,
			showStylesSidebar,
		} = jest.requireActual( '../src/index' );

		const setActive = area =>
			mockIsolatedData.dispatch( 'core/interface' ).setActiveComplementaryArea( area );

		// The default fixture reports a creator who may not edit, which is the case the preload
		// tests need. There is no panel to open for them, so these cases need the other one.
		beforeEach( () => {
			mockApiFetch.mockResolvedValue(
				bootstrapBundle( {
					global_styles: { ...bootstrapBundle().global_styles, can_edit: true },
				} )
			);
		} );

		// The watcher outlives the call that starts it, so it would answer the next test's
		// dispatches too.
		let stopWatching = () => {};

		const watch = () => {
			stopWatching = openStylesSidebarOnLoad();
		};

		afterEach( () => stopWatching() );

		it( 'opens the panel the package registered, not one of core scope', () => {
			openStylesSidebar();

			expect( mockEnabledAreas ).toEqual( [ [ 'core', 'null/email-styles-sidebar' ] ] );
		} );

		it( 'waits for core to choose rather than opening into a decision core then overwrites', () => {
			watch();

			expect( mockEnabledAreas ).toEqual( [] );
		} );

		it( 'keeps waiting while the store reports that nothing has chosen yet', () => {
			watch();

			dispatch( 'core/interface' ).setActiveComplementaryArea( undefined );

			expect( mockEnabledAreas ).toEqual( [] );
		} );

		it( 'replaces the Settings sidebar core opens by default', () => {
			watch();

			dispatch( 'core/interface' ).setActiveComplementaryArea( 'edit-post/document' );

			expect( mockEnabledAreas ).toEqual( [ [ 'core', 'null/email-styles-sidebar' ] ] );
		} );

		// Core's sidebar claims the scope more than once while the editor mounts, and again for
		// every mount effect a development build of React runs twice.
		it( 'asserts the panel again each time core claims the sidebar back', () => {
			watch();

			dispatch( 'core/interface' ).setActiveComplementaryArea( 'edit-post/document' );
			dispatch( 'core/interface' ).setActiveComplementaryArea( 'edit-post/document' );

			expect( mockEnabledAreas ).toEqual( [
				[ 'core', 'null/email-styles-sidebar' ],
				[ 'core', 'null/email-styles-sidebar' ],
			] );
		} );

		it( 'leaves a sidebar the creator closed closed', () => {
			watch();

			dispatch( 'core/interface' ).setActiveComplementaryArea( null );

			expect( mockEnabledAreas ).toEqual( [] );
		} );

		// Declining once is not enough: core reopens its own sidebar as the editor mounts, and
		// answering that would reopen a panel the creator had shut.
		it( 'stops for good once it finds the sidebar closed', () => {
			watch();

			dispatch( 'core/interface' ).setActiveComplementaryArea( null );
			dispatch( 'core/interface' ).setActiveComplementaryArea( 'edit-post/document' );

			expect( mockEnabledAreas ).toEqual( [] );
		} );

		it( 'stops at the creator’s first move, so the tab they chose is the one they keep', () => {
			watch();

			window.dispatchEvent( new window.Event( 'pointerdown' ) );
			dispatch( 'core/interface' ).setActiveComplementaryArea( 'edit-post/document' );

			expect( mockEnabledAreas ).toEqual( [] );
		} );

		it( 'stops on a keystroke too, which is how the panel is closed without a pointer', () => {
			watch();

			window.dispatchEvent( new window.Event( 'keydown' ) );
			dispatch( 'core/interface' ).setActiveComplementaryArea( 'edit-post/document' );

			expect( mockEnabledAreas ).toEqual( [] );
		} );

		it( 'opens the panel as part of mounting, not only when called directly', async () => {
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();
			setActive( 'edit-post/document' );

			expect( mockEnabledAreas ).toEqual( [ [ 'core', 'null/email-styles-sidebar' ] ] );
		} );

		it( 'does not open a panel for an editor that never loaded', async () => {
			mockApiFetch.mockRejectedValue( new Error( 'nope' ) );
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();
			setActive( 'edit-post/document' );

			expect( mockEnabledAreas ).toEqual( [] );
		} );

		// The package registers its sidebar only for a creator who may edit global styles. Opening
		// it for anyone else leaves the interface holding an identifier nothing fills, and the
		// sidebar collapses to an empty region.
		describe( 'a creator the package gives no panel', () => {
			beforeEach( async () => {
				mockApiFetch.mockResolvedValue( bootstrapBundle() );
				window.JetpackEmailDesignEditor = pageData();

				await loadEntryPoint();
			} );

			it( 'opens nothing when core claims the sidebar', () => {
				setActive( 'edit-post/document' );

				expect( mockEnabledAreas ).toEqual( [] );
			} );

			it( 'offers no way in from the Template tab either', () => {
				expect( mockRegisterPlugin ).not.toHaveBeenCalled();
			} );

			it( 'leaves the Template tab as it found it', () => {
				expect(
					mockIsolatedData
						.select( 'core/editor' )
						.isEditorPanelOpened( 'jetpack-email-design/email-styles' )
				).toBe( false );
			} );
		} );

		// The button sits in the sidebar that opening Styles replaces, so by the time the panel is
		// there the creator's focus has fallen back to the document.
		describe( 'the focus the panel takes with it', () => {
			// The id `ComplementaryArea` gives the panel, which is what the code looks it up by.
			const addPanel = () =>
				render( <div id="null:email-styles-sidebar" data-testid="styles-panel" /> );

			const settle = ms => new Promise( resolve => setTimeout( resolve, ms ) );

			it( 'moves focus into a panel that is already on screen', () => {
				addPanel();

				showStylesSidebar();

				expect( screen.getByTestId( 'styles-panel' ) ).toHaveFocus();
			} );

			it( 'waits for a panel React has not rendered yet', async () => {
				showStylesSidebar();

				expect( document.body ).toHaveFocus();

				addPanel();
				await settle( 60 );

				expect( screen.getByTestId( 'styles-panel' ) ).toHaveFocus();
			} );

			it( 'gives up rather than searching for a panel that never arrives', async () => {
				showStylesSidebar();

				// Longer than the ten frames it will wait, so the search is over by the time the
				// panel turns up.
				await settle( 400 );
				addPanel();
				await settle( 60 );

				expect( screen.getByTestId( 'styles-panel' ) ).not.toHaveFocus();
			} );
		} );

		describe( 'the way back in from the Template tab', () => {
			/**
			 * Mount whatever was registered for the package's plugin area.
			 *
			 * Rendered from this registry's copy of the entry point, not the isolated one: the
			 * isolated module carries its own React, whose hooks are not the ones under test here.
			 *
			 * @return {void}
			 */
			const renderRegisteredPlugin = () => {
				const [ , settings ] = mockRegisterPlugin.mock.calls[ 0 ];

				render( <settings.render /> );
			};

			beforeEach( () => {
				registerEditorPlugin();
			} );

			it( 'registers under the scope the package gives its plugin area', () => {
				const [ name, settings ] = mockRegisterPlugin.mock.calls[ 0 ];

				expect( name ).toBe( 'jetpack-email-design' );
				expect( settings.scope ).toBe( 'woocommerce-email-editor' );
			} );

			it( 'registers as part of mounting, not only when called directly', async () => {
				mockRegisterPlugin.mockClear();
				window.JetpackEmailDesignEditor = pageData();

				await loadEntryPoint();

				expect( mockRegisterPlugin ).toHaveBeenCalledTimes( 1 );
			} );

			// Its slot renders a disclosure that starts closed, which would put the button a click
			// further away than the icon it exists to make findable.
			describe( 'the row starting expanded', () => {
				const isOpen = () =>
					select( 'core/editor' ).isEditorPanelOpened( 'jetpack-email-design/email-styles' );

				it( 'expands the row a creator has never seen', () => {
					expandStylesPanelOnce();

					expect( isOpen() ).toBe( true );
				} );

				it( 'leaves the row collapsed once the creator has collapsed it', () => {
					expandStylesPanelOnce();
					dispatch( 'core/editor' ).toggleEditorPanelOpened( 'jetpack-email-design/email-styles' );

					expandStylesPanelOnce();

					expect( isOpen() ).toBe( false );
				} );

				// The row outlived this code being added, so a creator can arrive with it already
				// expanded and no preference recorded. Toggling then would close it.
				it( 'leaves a row that is already expanded alone', () => {
					dispatch( 'core/editor' ).toggleEditorPanelOpened( 'jetpack-email-design/email-styles' );

					expandStylesPanelOnce();

					expect( isOpen() ).toBe( true );
				} );

				it( 'expands the row as part of mounting, not only when called directly', async () => {
					window.JetpackEmailDesignEditor = pageData();

					await loadEntryPoint();

					expect(
						mockIsolatedData
							.select( 'core/editor' )
							.isEditorPanelOpened( 'jetpack-email-design/email-styles' )
					).toBe( true );
				} );
			} );

			it( 'offers a labelled control, which the panel’s own icon is not', () => {
				renderRegisteredPlugin();

				expect( screen.getByRole( 'button', { name: 'Edit email styles' } ) ).toBeVisible();
			} );

			it( 'opens the Styles panel when it is pressed', async () => {
				renderRegisteredPlugin();

				await userEvent.click( screen.getByRole( 'button', { name: 'Edit email styles' } ) );

				expect( mockEnabledAreas ).toEqual( [ [ 'core', 'null/email-styles-sidebar' ] ] );
			} );

			// The panels reset one screen at a time, which leaves a creator who has changed several
			// with no way back to the design WordPress.com derived from their site. NL-970.
			describe( 'the way back to the defaults', () => {
				// A record of its own per case: a failed reset leaves its edits behind, and core-data
				// holds them for the rest of the run.
				let ourId = 424242;

				const storeDesign = design => {
					dispatch( coreStore ).receiveEntityRecords( 'root', 'globalStyles', [
						{ id: ourId, ...design },
					] );

					// Resolution is cached across cases, so without this whichever runs first
					// fetches the record and the rest read what that answered. The screen itself
					// has it preloaded.
					[ 'getEntityRecord', 'getEditedEntityRecord' ].forEach( selectorName =>
						dispatch( coreStore ).finishResolution( selectorName, [
							'root',
							'globalStyles',
							ourId,
						] )
					);
				};

				const writes = () =>
					mockApiFetch.mock.calls.filter( ( [ options ] ) => 'POST' === options.method );

				/**
				 * Mount the panel as the editor's plugin area would, for a given record.
				 *
				 * @param {number|null} id - The global-styles id the bundle named.
				 * @return {void}
				 */
				const renderPanelFor = id => {
					mockRegisterPlugin.mockClear();
					registerEditorPlugin( id );

					const [ , settings ] = mockRegisterPlugin.mock.calls[ 0 ];

					render( <settings.render /> );
				};

				const resetButton = () => screen.getByRole( 'button', { name: 'Reset to defaults' } );

				let mockReload;

				beforeEach( () => {
					ourId += 1;
					mockReload = jest.spyOn( screenControls, 'reload' ).mockImplementation( () => {} );

					// `fluid: false` on purpose: it is a value the creator set, not an empty half.
					storeDesign( {
						styles: { color: { background: '#c0ffee' } },
						settings: { typography: { fluid: false } },
					} );
				} );

				afterEach( () => mockReload.mockRestore() );

				it( 'offers the control to a creator who has changed the design', () => {
					renderPanelFor( ourId );

					expect( resetButton() ).toBeEnabled();
				} );

				// An empty layer already is the default design, so there is nothing to put back.
				it( 'has nothing to put back for a design that was never changed', () => {
					storeDesign( { styles: {}, settings: {} } );

					renderPanelFor( ourId );

					expect( resetButton() ).toHaveAttribute( 'aria-disabled', 'true' );
				} );

				// Sanitizing on the WordPress.com side can drop a value and leave the branch that held
				// it, which a key count reads as a design.
				it( 'has nothing to put back for a half holding only empty branches', () => {
					storeDesign( { styles: { color: {} }, settings: [] } );

					renderPanelFor( ourId );

					expect( resetButton() ).toHaveAttribute( 'aria-disabled', 'true' );
				} );

				it( 'offers nothing when the bundle named no record to clear', () => {
					renderPanelFor( null );

					expect(
						screen.queryByRole( 'button', { name: 'Reset to defaults' } )
					).not.toBeInTheDocument();
				} );

				it( 'hands the panel the id from the bundle rather than the one the page carries', async () => {
					window.JetpackEmailDesignEditor = pageData();

					await loadEntryPoint();

					// The last registration, not the first: this block registers one of its own.
					const [ , settings ] = mockRegisterPlugin.mock.calls.at( -1 );

					// Called rather than rendered: the isolated module carries its own React, whose
					// hooks are not the ones this registry's renderer would run.
					expect( settings.render().props.id ).toBe( 999999999 );
				} );

				it( 'asks before it throws the design away', async () => {
					renderPanelFor( ourId );

					await userEvent.click( resetButton() );

					// Named, or a screen reader announces only "dialog" — and this one is destructive.
					expect( screen.getByRole( 'alertdialog', { name: 'Reset email design' } ) ).toBeVisible();
					expect( writes() ).toEqual( [] );
				} );

				it( 'leaves the design alone when the creator backs out', async () => {
					renderPanelFor( ourId );

					await userEvent.click( resetButton() );
					await userEvent.click( screen.getByRole( 'button', { name: 'Cancel' } ) );

					expect( writes() ).toEqual( [] );
					expect(
						select( coreStore ).getEditedEntityRecord( 'root', 'globalStyles', ourId ).styles
					).toEqual( { color: { background: '#c0ffee' } } );
				} );

				it.each( [
					[
						'Cancel',
						() => userEvent.click( screen.getByRole( 'button', { name: 'Cancel' } ) ),
						'cancelled',
					],
					[ 'Escape', () => userEvent.keyboard( '{Escape}' ), 'cancelled' ],
					[
						'Reset',
						() => userEvent.click( screen.getByRole( 'button', { name: 'Reset' } ) ),
						'reset',
					],
				] )( 'records a single reset outcome for %s', async ( _, close, outcome ) => {
					mockApiFetch.mockResolvedValue( { design: { styles: {}, settings: {} } } );
					renderPanelFor( ourId );

					await userEvent.click( resetButton() );
					await close();

					const outcomes = mockRecordEvent.mock.calls
						.filter( ( [ name ] ) => name === 'jetpack_newsletter_email_design_reset' )
						.map( ( [ , props ] ) => props.outcome );

					expect( outcomes ).toEqual( [ outcome ] );
				} );

				it( 'clears both halves, rather than writing today’s defaults into them', async () => {
					mockApiFetch.mockResolvedValue( { design: { styles: {}, settings: {} } } );
					renderPanelFor( ourId );

					await userEvent.click( resetButton() );
					await userEvent.click( screen.getByRole( 'button', { name: 'Reset' } ) );

					// Defaults written in would outlive a later change to the site they derive from,
					// and the canvas draws this layer over them anyway.
					expect( writes() ).toHaveLength( 1 );

					const [ [ write ] ] = writes();

					expect( write.path ).toBe( '/wpcom/v2/email-editor-bootstrap' );

					// Each half exactly, rather than the pair as a subset: an empty object is a
					// subset of any object, so a half full of defaults would satisfy that.
					expect( write.data.design.styles ).toEqual( {} );
					expect( write.data.design.settings ).toEqual( {} );
				} );

				/**
				 * Start a reset and stop while WordPress.com has not answered yet.
				 *
				 * @param {number} id - The global-styles id the bundle named.
				 * @return {Promise<Function>} The function that lets the request answer.
				 */
				const resetUntilWpcomAnswers = async id => {
					let storeDesignOnWpcom;

					mockApiFetch.mockReturnValue(
						new Promise( resolve => {
							storeDesignOnWpcom = resolve;
						} )
					);
					renderPanelFor( id );

					await userEvent.click( resetButton() );
					await userEvent.click( screen.getByRole( 'button', { name: 'Reset' } ) );

					return () =>
						act( async () => storeDesignOnWpcom( { design: { styles: {}, settings: {} } } ) );
				};

				// The store's own save reads the record it is about to replace, so clearing it there
				// first is what a creator would watch revert while the save and the reload run.
				it( 'leaves the design on screen while it clears it on WordPress.com', async () => {
					const answer = await resetUntilWpcomAnswers( ourId );

					expect(
						select( coreStore ).getEditedEntityRecord( 'root', 'globalStyles', ourId ).styles
					).toEqual( { color: { background: '#c0ffee' } } );

					await answer();
				} );

				// The save and the reload both take a moment on a hosted blog, and the editor goes on
				// drawing the design being thrown away for all of it.
				it( 'covers the screen for as long as the reset is running', async () => {
					const answer = await resetUntilWpcomAnswers( ourId );

					expect( screen.getByRole( 'status' ) ).toHaveTextContent( 'Resetting your email design' );

					await answer();

					// The page has not been replaced yet, so the cover stays.
					expect( screen.getByRole( 'status' ) ).toBeInTheDocument();
				} );

				// `UnsavedChangesWarning` turns the reload into a browser prompt while a half is
				// pending, and backing out of that prompt leaves the screen covered for good.
				it( 'clears what the creator had pending, so nothing blocks the reload', async () => {
					mockApiFetch.mockResolvedValue( { design: { styles: {}, settings: {} } } );
					dispatch( coreStore ).editEntityRecord( 'root', 'globalStyles', ourId, {
						styles: { color: { background: '#decaf0' } },
					} );
					renderPanelFor( ourId );

					await userEvent.click( resetButton() );
					await userEvent.click( screen.getByRole( 'button', { name: 'Reset' } ) );

					expect(
						select( coreStore ).hasEditsForEntityRecord( 'root', 'globalStyles', ourId )
					).toBe( false );
					expect( mockReload ).toHaveBeenCalled();
				} );

				// Uncovering it would show the design the creator still has, under an error saying it
				// could not be reset.
				it( 'uncovers the screen when the reset fails', async () => {
					mockApiFetch.mockRejectedValue( new Error( 'no' ) );
					renderPanelFor( ourId );

					await userEvent.click( resetButton() );
					await userEvent.click( screen.getByRole( 'button', { name: 'Reset' } ) );

					expect( screen.queryByRole( 'status' ) ).not.toBeInTheDocument();
				} );

				// The canvas draws previews WordPress.com rendered against the stored design and sent
				// once, at mount, so the reset one only appears on a fresh fetch.
				it( 'fetches the canvas again, rather than leaving the old design on screen', async () => {
					mockApiFetch.mockResolvedValue( { design: { styles: {}, settings: {} } } );
					renderPanelFor( ourId );

					await userEvent.click( resetButton() );
					await userEvent.click( screen.getByRole( 'button', { name: 'Reset' } ) );

					expect( mockReload ).toHaveBeenCalled();
				} );

				it( 'says so rather than going quiet when the reset does not reach WordPress.com', async () => {
					mockApiFetch.mockRejectedValue( new Error( 'no' ) );
					renderPanelFor( ourId );

					await userEvent.click( resetButton() );
					await userEvent.click( screen.getByRole( 'button', { name: 'Reset' } ) );

					expect( select( noticesStore ).getNotices() ).toEqual( [
						expect.objectContaining( {
							status: 'error',
							content: expect.stringContaining( 'could not be reset' ),
							type: 'snackbar',
						} ),
					] );

					// A reload would replace the notice with the screen the reset did not change.
					expect( mockReload ).not.toHaveBeenCalled();
				} );
			} );
		} );
	} );

	// Off Simple the bootstrap is proxied through `json_decode( …, true )`, so `{}` arrives as `[]`.
	// The editor writes edits onto whatever it finds, and a property set on an array is dropped by
	// JSON.stringify — the colour flashes and never persists. NL-871.
	describe( 'the empty halves the proxy turns into arrays', () => {
		const { buildPreloadMap, createDesignSaveMiddleware } = jest.requireActual( '../src/index' );
		const ourId = 999999999;

		const seed = design =>
			dispatch( coreStore ).receiveEntityRecords( 'root', 'globalStyles', [
				{ id: ourId, ...design },
			] );

		it( 'preloads them as objects the editor can write to', () => {
			const preload = buildPreloadMap(
				bootstrapBundle( {
					global_styles: {
						post_id: ourId,
						can_edit: true,
						record: { id: ourId, styles: [], settings: [] },
					},
				} ),
				null
			);

			const body = preload[ `/wp/v2/global-styles/${ ourId }` ].body;

			expect( Array.isArray( body.styles ) ).toBe( false );
			expect( body.styles ).toEqual( {} );
			expect( body.settings ).toEqual( {} );
		} );

		it( 'leaves a design that arrived intact alone', () => {
			const styles = { color: { background: '#c0ffee' } };
			const preload = buildPreloadMap(
				bootstrapBundle( {
					global_styles: {
						post_id: ourId,
						can_edit: true,
						record: { id: ourId, styles, settings: {} },
					},
				} ),
				null
			);

			expect( preload[ `/wp/v2/global-styles/${ ourId }` ].body.styles ).toEqual( styles );
		} );

		// The save response comes back through the same proxy, so a first save would otherwise hand
		// core-data an array again and break every edit after it.
		it( 'hands back objects after a save, not arrays', async () => {
			mockApiFetch.mockResolvedValueOnce( {
				blog_id: 1,
				design: { styles: [], settings: [] },
				discarded: false,
			} );
			seed( { styles: {}, settings: {} } );

			const result = await createDesignSaveMiddleware( ourId )(
				{ path: `/wp/v2/global-styles/${ ourId }`, method: 'PUT', data: { styles: {} } },
				jest.fn()
			);

			expect( Array.isArray( result.styles ) ).toBe( false );
			expect( result ).toEqual( { id: ourId, styles: {}, settings: {} } );
		} );
	} );

	describe( 'when the blog does not render through the email editor', () => {
		const { reportInactiveEmailDesign } = jest.requireActual( '../src/index' );

		const editorNotices = () => select( noticesStore ).getNotices( 'email-editor' );

		it( 'warns, pinned, when WordPress.com says it does not', () => {
			reportInactiveEmailDesign( { renders_through_email_editor: false } );

			// Pinned rather than dismissible: the editor's own list splits on that, and this is a
			// standing condition of the blog rather than something that just happened.
			expect( editorNotices() ).toEqual( [
				expect.objectContaining( {
					status: 'warning',
					type: 'default',
					isDismissible: false,
					content: expect.stringContaining( 'not active on this site' ),
				} ),
			] );
		} );

		// `null` is WordPress.com saying it could not determine this, which happens in a deploy
		// window. Warning then tells a creator on a healthy blog something false.
		it.each( [
			[ 'it renders through the editor', { renders_through_email_editor: true } ],
			[ 'the answer is null', { renders_through_email_editor: null } ],
			[ 'the key is absent', {} ],
			[ 'there is no bundle', undefined ],
		] )( 'says nothing when %s', ( _label, bundle ) => {
			reportInactiveEmailDesign( bundle );

			expect( editorNotices() ).toEqual( [] );
		} );

		it( 'does not put the warning where the snackbars are', () => {
			reportInactiveEmailDesign( { renders_through_email_editor: false } );

			expect( select( noticesStore ).getNotices() ).toEqual( [] );
		} );
	} );

	describe( 'when the Styles panel saves', () => {
		const { createDesignSaveMiddleware } = jest.requireActual( '../src/index' );
		const ourId = 999999999;

		/**
		 * Put a design in core-data, which is where the middleware reads what to send.
		 *
		 * @param {object} design - `styles` and `settings` as the record holds them.
		 * @return {void}
		 */
		const storeDesign = design =>
			dispatch( coreStore ).receiveEntityRecords( 'root', 'globalStyles', [
				{ id: ourId, ...design },
			] );

		beforeEach( () => {
			storeDesign( { styles: {}, settings: {} } );
		} );

		it( 'sends the design to WordPress.com rather than to the site', async () => {
			const next = jest.fn();
			// The shape WordPress.com actually answers with: a read-back wrapped in an envelope.
			mockApiFetch.mockResolvedValueOnce( {
				blog_id: 12345,
				design: { styles: { color: { background: '#c0ffee' } }, settings: {} },
				discarded: false,
			} );

			storeDesign( { styles: { color: { background: '#c0ffee' } }, settings: {} } );

			const result = await createDesignSaveMiddleware( ourId )(
				{
					path: `/wp/v2/global-styles/${ ourId }`,
					method: 'PUT',
					data: { styles: { color: { background: '#c0ffee' } } },
				},
				next
			);

			expect( next ).not.toHaveBeenCalled();
			expect( mockApiFetch ).toHaveBeenCalledWith( {
				path: '/wpcom/v2/email-editor-bootstrap',
				method: 'POST',
				data: { design: { styles: { color: { background: '#c0ffee' } }, settings: {} } },
			} );

			// core-data takes this as the record itself, and the canvas is drawn from its `styles`
			// and `settings`. Handing back the envelope leaves both undefined and the canvas snaps
			// to its pre-edit design.
			expect( result ).toEqual( {
				id: ourId,
				settings: {},
				styles: { color: { background: '#c0ffee' } },
			} );
		} );

		it( 'sends only the design, not the record it came from', async () => {
			mockApiFetch.mockResolvedValueOnce( { blog_id: 1, design: {}, discarded: false } );

			// core-data holds the whole record, envelope keys and all.
			storeDesign( {
				title: { rendered: 'Email styles' },
				version: 3,
				isGlobalStylesUserThemeJSON: true,
				styles: { color: { background: '#c0ffee' } },
				settings: { color: { palette: { custom: [] } } },
			} );

			await createDesignSaveMiddleware( ourId )(
				{ path: `/wp/v2/global-styles/${ ourId }`, method: 'PUT', data: { styles: {} } },
				jest.fn()
			);

			// The sentinel id is not a theme.json key, so it is dropped on the way through — and
			// sending it makes every save look like it lost a property.
			expect( mockApiFetch ).toHaveBeenCalledWith(
				expect.objectContaining( {
					data: {
						design: {
							styles: { color: { background: '#c0ffee' } },
							settings: { color: { palette: { custom: [] } } },
						},
					},
				} )
			);
		} );

		// The regression this replaced a refusal with. core-data strips unchanged keys from its
		// edits, so an ordinary styles-only save arrives with no `settings` at all — and the store
		// replaces rather than merges, so forwarding that would wipe whatever settings held.
		it( 'sends both halves when only one of them was edited', async () => {
			mockApiFetch.mockResolvedValueOnce( { blog_id: 1, design: {}, discarded: false } );
			storeDesign( {
				styles: { color: { text: '#003300' } },
				settings: { color: { palette: { custom: [ { slug: 'brand' } ] } } },
			} );

			await createDesignSaveMiddleware( ourId )(
				{ path: `/wp/v2/global-styles/${ ourId }`, method: 'PUT', data: { styles: {} } },
				jest.fn()
			);

			expect( mockApiFetch ).toHaveBeenCalledWith(
				expect.objectContaining( {
					data: {
						design: {
							styles: { color: { text: '#003300' } },
							settings: { color: { palette: { custom: [ { slug: 'brand' } ] } } },
						},
					},
				} )
			);
		} );

		it( 'hands back what was stored, not what was sent', async () => {
			// Sanitizing drops anything outside the theme.json schema, so the read-back can differ
			// from the submission. The panel has to show what survived.
			mockApiFetch.mockResolvedValueOnce( {
				blog_id: 12345,
				design: { styles: { color: { background: '#ffffff' } }, settings: {} },
				discarded: false,
			} );

			const result = await createDesignSaveMiddleware( ourId )(
				{
					path: `/wp/v2/global-styles/${ ourId }`,
					method: 'PUT',
					data: {
						styles: { color: { background: 'color-mix(in srgb, #fff 50%, #000)' } },
						settings: {},
					},
				},
				jest.fn()
			);

			expect( result.styles ).toEqual( { color: { background: '#ffffff' } } );
		} );

		it( 'tells the creator when the save kept nothing', async () => {
			mockApiFetch.mockResolvedValueOnce( { blog_id: 1, design: null, discarded: true } );

			await createDesignSaveMiddleware( ourId )(
				{
					path: `/wp/v2/global-styles/${ ourId }`,
					method: 'PUT',
					data: { styles: {}, settings: {} },
				},
				jest.fn()
			);

			// Without this the panel goes clean and the creator is told it saved, while the stored
			// design no longer holds what they set.
			expect( select( noticesStore ).getNotices() ).toEqual( [
				expect.objectContaining( {
					status: 'error',
					content: expect.stringContaining( 'could not be saved' ),
					type: 'snackbar',
				} ),
			] );
		} );

		// The silent half of NL-939: a creator told nothing and a dashboard told nothing either.
		it( 'records a save that kept nothing, with the halves it was sent', async () => {
			mockApiFetch.mockResolvedValueOnce( { blog_id: 1, design: null, discarded: true } );

			storeDesign( {
				styles: { color: { background: '#c0ffee' }, typography: { fontSize: '16px' } },
				settings: {},
			} );

			await createDesignSaveMiddleware( ourId )(
				{
					path: `/wp/v2/global-styles/${ ourId }`,
					method: 'PUT',
					data: { styles: {}, settings: {} },
				},
				jest.fn()
			);

			expect( mockRecordEvent ).toHaveBeenCalledWith( 'jetpack_newsletter_email_design_save', {
				site_type: 'jetpack',
				outcome: 'discarded',
				style_keys: 'color,typography',
				setting_keys: '',
			} );
		} );

		it( 'records a save the route refused, and still raises it', async () => {
			mockApiFetch.mockRejectedValueOnce( new Error( 'nope' ) );

			await expect(
				createDesignSaveMiddleware( ourId )(
					{
						path: `/wp/v2/global-styles/${ ourId }`,
						method: 'PUT',
						data: { styles: {}, settings: {} },
					},
					jest.fn()
				)
			).rejects.toThrow( 'nope' );

			expect( mockRecordEvent ).toHaveBeenCalledWith(
				'jetpack_newsletter_email_design_save',
				expect.objectContaining( { outcome: 'error' } )
			);
		} );

		it( 'stays quiet when the design was kept', async () => {
			mockApiFetch.mockResolvedValueOnce( {
				blog_id: 1,
				design: { styles: { color: { background: '#c0ffee' } }, settings: {} },
				discarded: false,
			} );

			await createDesignSaveMiddleware( ourId )(
				{
					path: `/wp/v2/global-styles/${ ourId }`,
					method: 'PUT',
					data: { styles: {}, settings: {} },
				},
				jest.fn()
			);

			expect( select( noticesStore ).getNotices() ).toEqual( [] );
		} );

		it( 'survives an envelope carrying no design', async () => {
			mockApiFetch.mockResolvedValueOnce( { blog_id: 12345, design: null, discarded: true } );

			const result = await createDesignSaveMiddleware( ourId )(
				{
					path: `/wp/v2/global-styles/${ ourId }`,
					method: 'PUT',
					data: { styles: {}, settings: {} },
				},
				jest.fn()
			);

			expect( result ).toEqual( { id: ourId, settings: {}, styles: {} } );
		} );

		it.each( [ 'POST', 'PUT', 'PATCH' ] )( 'catches a %s', async method => {
			mockApiFetch.mockResolvedValueOnce( {} );

			await createDesignSaveMiddleware( ourId )(
				{ path: `/wp/v2/global-styles/${ ourId }`, method, data: { styles: {}, settings: {} } },
				jest.fn()
			);

			expect( mockApiFetch ).toHaveBeenCalled();
		} );

		it( "leaves a write to the site's own record alone", async () => {
			const next = jest.fn( () => 'went to the network' );

			const result = await createDesignSaveMiddleware( ourId )(
				{ path: '/wp/v2/global-styles/59', method: 'PUT', data: { styles: {} } },
				next
			);

			// The regression this middleware exists to avoid: the site's design must never be
			// routed through the email endpoint, which would look correct on Simple while doing it.
			expect( mockApiFetch ).not.toHaveBeenCalled();
			expect( next ).toHaveBeenCalled();
			expect( result ).toBe( 'went to the network' );
		} );

		it( 'leaves reads of our own record alone', async () => {
			const next = jest.fn( () => 'went to the preload' );

			const result = await createDesignSaveMiddleware( ourId )(
				{ path: `/wp/v2/global-styles/${ ourId }?context=edit`, method: 'GET' },
				next
			);

			expect( mockApiFetch ).not.toHaveBeenCalled();
			expect( result ).toBe( 'went to the preload' );
		} );

		it( 'catches the write whatever query string it carries', async () => {
			const next = jest.fn();
			mockApiFetch.mockResolvedValueOnce( {} );

			await createDesignSaveMiddleware( ourId )(
				{
					path: `/wp/v2/global-styles/${ ourId }?_locale=user`,
					method: 'PUT',
					data: { styles: {}, settings: {} },
				},
				next
			);

			expect( next ).not.toHaveBeenCalled();
		} );

		it( 'does not match an id that merely starts the same', async () => {
			const next = jest.fn();

			await createDesignSaveMiddleware( 99 )(
				{ path: '/wp/v2/global-styles/991', method: 'PUT', data: {} },
				next
			);

			expect( mockApiFetch ).not.toHaveBeenCalled();
			expect( next ).toHaveBeenCalled();
		} );
	} );

	describe( "when core offers the site's own Styles panel", () => {
		const { createSiteStylesReadOnlyMiddleware } = jest.requireActual( '../src/index' );
		const ourId = 999999999;
		const siteId = 12;
		const sitePath = `/wp/v2/global-styles/${ siteId }`;
		const everything = 'GET, POST, PUT, PATCH, DELETE';

		/**
		 * What WordPress answers with for the site's own record.
		 *
		 * Shaped like a `parse: false` response, which is the only kind that carries the header
		 * core-data derives the capability from.
		 *
		 * @param {string} allow - The `Allow` header it arrives with.
		 * @return {object} A stand-in for the response.
		 */
		const siteResponse = allow => ( {
			ok: true,
			status: 200,
			json: async () => ( { id: siteId, styles: { color: { text: '#abcdef' } } } ),
			headers: {
				get: name =>
					'allow' === name.toLowerCase()
						? allow
						: ( { 'x-wp-totalpages': '3' }[ name.toLowerCase() ] ?? null ),
			},
		} );

		it.each( [
			[ 'the capability check', { path: sitePath, method: 'OPTIONS' } ],
			[ 'the read the canvas paints from', { path: `${ sitePath }?context=view` } ],
		] )( 'reports reads alone to %s', async ( _subject, options ) => {
			const next = jest.fn( async () => siteResponse( everything ) );

			// Both answers set the same permission and core-data keeps the last to arrive, so
			// rewriting either one alone leaves the sidebar rendering.
			const answer = await createSiteStylesReadOnlyMiddleware( ourId )(
				{ ...options, parse: false },
				next
			);

			expect( answer.headers.get( 'Allow' ) ).toBe( 'GET' );
		} );

		it( 'hands back the record and its other headers untouched', async () => {
			const next = jest.fn( async () => siteResponse( everything ) );

			const answer = await createSiteStylesReadOnlyMiddleware( ourId )(
				{ path: sitePath, parse: false },
				next
			);

			// The canvas takes the site's design from this body, so a stand-in that answers the
			// capability but drops the record repaints the email.
			await expect( answer.json() ).resolves.toEqual( {
				id: siteId,
				styles: { color: { text: '#abcdef' } },
			} );
			expect( answer.headers.get( 'X-WP-TotalPages' ) ).toBe( '3' );
			expect( answer.status ).toBe( 200 );
		} );

		it( "leaves the email's own record editable", async () => {
			const original = siteResponse( 'GET, POST, PUT' );
			const next = jest.fn( async () => original );

			const answer = await createSiteStylesReadOnlyMiddleware( ourId )(
				{ path: `/wp/v2/global-styles/${ ourId }?context=edit`, parse: false },
				next
			);

			// Our own record shares the path these are matched on. Catching it would take the
			// Styles panel this screen exists for with it.
			expect( answer ).toBe( original );
		} );

		it( 'leaves a parsed request alone', async () => {
			const next = jest.fn( async () => ( { id: siteId } ) );

			// A parsed response is the body itself: callers read its keys, not headers, and a
			// stand-in for one would hand them a response object instead of the record.
			await expect(
				createSiteStylesReadOnlyMiddleware( ourId )( { path: sitePath }, next )
			).resolves.toEqual( { id: siteId } );
		} );

		it( 'denies the site record when the bundle named no design of its own', async () => {
			const next = jest.fn( async () => siteResponse( everything ) );

			// Nothing here is ours to edit then, but core still offers the site's panel.
			const answer = await createSiteStylesReadOnlyMiddleware( null )(
				{ path: sitePath, method: 'OPTIONS', parse: false },
				next
			);

			expect( answer.headers.get( 'Allow' ) ).toBe( 'GET' );
		} );

		it( 'installs the middleware on the screen', async () => {
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			const options = { path: sitePath, method: 'OPTIONS', parse: false };
			const next = async () => siteResponse( everything );
			const answers = await Promise.all(
				mockUse.mock.calls
					// The preloading middleware is mocked as the map it was built from.
					.filter( ( [ middleware ] ) => 'function' === typeof middleware )
					.map( ( [ middleware ] ) => middleware( options, next ) )
			);

			expect( answers.map( answer => answer?.headers?.get( 'Allow' ) ) ).toContain( 'GET' );
		} );
	} );

	describe( 'when the creator sends a test email', () => {
		const { createTestSendMiddleware } = jest.requireActual( '../src/index' );

		// A record per test: core-data holds pending edits for the life of the store, so a shared
		// id would carry one case's unsaved edit into the next.
		let ourId = 900000000;
		const sendRequest = {
			path: '/woocommerce-email-editor/v1/send_preview_email',
			method: 'POST',
			data: { email: 'creator@example.com', postId: 'pub/stylesheet//wpcom-newsletter' },
		};

		/**
		 * Answer the post lookup with a published post, and the send with a success.
		 *
		 * @param {Array} posts - What the posts route returns.
		 * @return {void}
		 */
		const arrangeSend = ( posts = [ { id: 42 } ] ) => {
			mockApiFetch.mockReset();
			mockApiFetch.mockImplementation( options => {
				if ( options.path.startsWith( '/wp/v2/posts' ) ) {
					return Promise.resolve( posts );
				}

				return Promise.resolve( 'Email preview sent successfully.' );
			} );
		};

		beforeEach( () => {
			ourId += 1;
			dispatch( coreStore ).receiveEntityRecords( 'root', 'globalStyles', [
				{ id: ourId, styles: {}, settings: {} },
			] );
			arrangeSend();
		} );

		it( 'sends through the newsletter route rather than the one WooCommerce registers', async () => {
			const next = jest.fn();

			await createTestSendMiddleware( ourId )( sendRequest, next );

			expect( next ).not.toHaveBeenCalled();
			expect( mockApiFetch ).toHaveBeenCalledWith( {
				path: '/wpcom/v2/send-email-preview',
				method: 'POST',
				data: { id: 42, email: 'creator@example.com' },
			} );
		} );

		// The canvas previews that post, so a test email rendering a different one would show the
		// creator a design change against content they are not looking at. NL-1051.
		it( 'sends the post the canvas previews, where the previewer named one', async () => {
			await createTestSendMiddleware( ourId, 4242 )( sendRequest, jest.fn() );

			expect( mockApiFetch ).toHaveBeenCalledWith( {
				path: '/wpcom/v2/send-email-preview',
				method: 'POST',
				data: { id: 4242, email: 'creator@example.com' },
			} );
		} );

		it( 'does not look a post up when the previewer named one', async () => {
			await createTestSendMiddleware( ourId, 4242 )( sendRequest, jest.fn() );

			const paths = mockApiFetch.mock.calls.map( ( [ options ] ) => options.path );

			expect( paths.some( path => path.startsWith( '/wp/v2/posts' ) ) ).toBe( false );
		} );

		it( 'still sends a named post on a blog with nothing published', async () => {
			arrangeSend( [] );

			await createTestSendMiddleware( ourId, 4242 )( sendRequest, jest.fn() );

			expect( mockApiFetch ).toHaveBeenCalledWith( {
				path: '/wpcom/v2/send-email-preview',
				method: 'POST',
				data: { id: 4242, email: 'creator@example.com' },
			} );
		} );

		it( 'asks for the newest published post, which is what the send renders', async () => {
			await createTestSendMiddleware( ourId )( sendRequest, jest.fn() );

			const [ lookup ] = mockApiFetch.mock.calls
				.map( ( [ options ] ) => options.path )
				.filter( path => path.startsWith( '/wp/v2/posts' ) );

			expect( lookup ).toContain( 'status=publish' );
			expect( lookup ).toContain( 'per_page=1' );
			expect( lookup ).toContain( 'orderby=date' );
			expect( lookup ).toContain( 'order=desc' );
		} );

		it( 'saves a design the creator has not saved yet, which is what the send renders', async () => {
			dispatch( coreStore ).editEntityRecord( 'root', 'globalStyles', ourId, {
				styles: { color: { background: '#c0ffee' } },
			} );

			await createTestSendMiddleware( ourId )( sendRequest, jest.fn() );

			const paths = mockApiFetch.mock.calls.map( ( [ options ] ) => options.path );

			expect( paths.some( path => path.includes( `/wp/v2/global-styles/${ ourId }` ) ) ).toBe(
				true
			);
			expect( paths[ paths.length - 1 ] ).toBe( '/wpcom/v2/send-email-preview' );
		} );

		it( 'does not save a design nobody edited', async () => {
			await createTestSendMiddleware( ourId )( sendRequest, jest.fn() );

			const paths = mockApiFetch.mock.calls.map( ( [ options ] ) => options.path );

			expect( paths.some( path => path.includes( 'global-styles' ) ) ).toBe( false );
		} );

		it( 'refuses with guidance when the blog has nothing published to send', async () => {
			arrangeSend( [] );

			await expect(
				createTestSendMiddleware( ourId )( sendRequest, jest.fn() )
			).rejects.toMatchObject( { error: expect.stringContaining( 'Publish a post' ) } );

			const paths = mockApiFetch.mock.calls.map( ( [ options ] ) => options.path );

			expect( paths ).not.toContain( '/wpcom/v2/send-email-preview' );
		} );

		// The two failures are a product problem and a plumbing problem, and the package's own send
		// events name neither: it records one error whatever happened, and carries the address.
		it( 'records a refusal for want of a post as its own reason', async () => {
			arrangeSend( [] );

			await expect(
				createTestSendMiddleware( ourId )( sendRequest, jest.fn() )
			).rejects.toMatchObject( { error: expect.stringContaining( 'Publish a post' ) } );

			expect( mockRecordEvent ).toHaveBeenCalledWith(
				'jetpack_newsletter_email_design_test_email_error',
				{ site_type: 'jetpack', reason: 'no_post' }
			);
		} );

		it( 'records a send the route refused separately from one it never attempted', async () => {
			mockApiFetch.mockReset();
			mockApiFetch.mockImplementation( options =>
				options.path.startsWith( '/wp/v2/posts' )
					? Promise.resolve( [ { id: 42 } ] )
					: Promise.reject( { message: 'Sending failed.' } )
			);

			await expect(
				createTestSendMiddleware( ourId )( sendRequest, jest.fn() )
			).rejects.toMatchObject( { error: 'Sending failed.' } );

			expect( mockRecordEvent ).toHaveBeenCalledWith(
				'jetpack_newsletter_email_design_test_email_error',
				{ site_type: 'jetpack', reason: 'send_failed' }
			);
		} );

		it( 'records a send that went through, without the address it went to', async () => {
			await createTestSendMiddleware( ourId )( sendRequest, jest.fn() );

			expect( mockRecordEvent ).toHaveBeenCalledWith(
				'jetpack_newsletter_email_design_test_email_send',
				{ site_type: 'jetpack' }
			);
		} );

		it( 'reshapes a failure into the key the editor prints', async () => {
			mockApiFetch.mockReset();
			mockApiFetch.mockImplementation( options => {
				if ( options.path.startsWith( '/wp/v2/posts' ) ) {
					return Promise.resolve( [ { id: 42 } ] );
				}

				return Promise.reject( {
					code: 'unverified',
					message: 'Your email address must be verified.',
				} );
			} );

			// The editor renders `JSON.stringify( error.error )` and nothing else, so a `WP_Error`
			// body passed through unchanged prints the literal `undefined`.
			await expect(
				createTestSendMiddleware( ourId )( sendRequest, jest.fn() )
			).rejects.toMatchObject( { error: 'Your email address must be verified.' } );
		} );

		it( 'refuses when the design could not be saved, rather than sending the stored one', async () => {
			// Only the save fails. Rejecting everything would let this pass on the post lookup's
			// rejection instead, and go on passing with the save dropped altogether.
			mockApiFetch.mockReset();
			mockApiFetch.mockImplementation( options => {
				if ( options.path.includes( 'global-styles' ) ) {
					return Promise.reject( {
						code: 'email_design_unavailable',
						message: 'Your email design could not be saved.',
					} );
				}

				if ( options.path.startsWith( '/wp/v2/posts' ) ) {
					return Promise.resolve( [ { id: 42 } ] );
				}

				return Promise.resolve( 'Email preview sent successfully.' );
			} );
			dispatch( coreStore ).editEntityRecord( 'root', 'globalStyles', ourId, {
				styles: { color: { background: '#c0ffee' } },
			} );

			await expect(
				createTestSendMiddleware( ourId )( sendRequest, jest.fn() )
			).rejects.toMatchObject( { error: 'Your email design could not be saved.' } );

			const paths = mockApiFetch.mock.calls.map( ( [ options ] ) => options.path );

			expect( paths ).not.toContain( '/wpcom/v2/send-email-preview' );
		} );

		it.each( [
			[ 'another path', { path: '/wp/v2/posts', method: 'POST' } ],
			[ 'a read of the same path', { path: sendRequest.path, method: 'GET' } ],
		] )( 'leaves %s to the rest of the chain', async ( _label, options ) => {
			const next = jest.fn();

			await createTestSendMiddleware( ourId )( options, next );

			expect( next ).toHaveBeenCalledWith( options );
		} );
	} );

	describe( 'when a half left something out', () => {
		const { buildEditorConfig } = jest.requireActual( '../src/index' );

		it.each( [
			[ 'the bundle settings', bootstrapBundle( { editor_settings: undefined } ), pageData() ],
			[ 'the bundle theme', bootstrapBundle( { editor_theme: undefined } ), pageData() ],
			[ 'the urls', bootstrapBundle(), pageData( { urls: undefined } ) ],
			[ 'a listings url', bootstrapBundle(), pageData( { urls: { back: '/x' } } ) ],
		] )( 'throws rather than building a config without %s', ( _label, bundle, data ) => {
			expect( () => buildEditorConfig( bundle, data ) ).toThrow();
		} );
	} );
	// Rob could not tell which control changed which part of the email. NL-955.
	describe( 'the Styles panel labels', () => {
		const { relabelStylesSidebar } = jest.requireActual( '../src/styles-sidebar-labels' );

		// The panel the words belong to. Present, the filter owns them; absent, something else is
		// rendering in that region and they are not ours to answer.
		const showStylesPanel = () => {
			const panel = document.createElement( 'div' );

			panel.id = 'null:email-styles-sidebar';
			document.body.append( panel );

			return () => panel.remove();
		};

		it.each( [
			[ 'Headings', 'Titles & headings' ],
			[ 'Text', 'Default text' ],
			[ 'Layout', 'Spacing' ],
		] )( 'answers %s with what it changes', ( source, ours ) => {
			const hide = showStylesPanel();

			expect( relabelStylesSidebar( source, source ) ).toBe( ours );

			hide();
		} );

		it.each( [ 'Text', 'Headings', 'Layout' ] )(
			'leaves %s to whatever else is rendering in that region',
			source => {
				expect( relabelStylesSidebar( source, source ) ).toBe( source );
			}
		);

		it( 'answers a description of its own whether the panel is showing or not', () => {
			// Sentences only this package says, so there is nothing to stay out of the way of.
			expect(
				relabelStylesSidebar(
					'Manage the fonts and typography used on links.',
					'Manage the fonts and typography used on links.'
				)
			).toContain( 'Links inside your post' );
		} );

		it( 'keeps colour off the screens that have no colour control', () => {
			// Only Default text carries a Color panel; for the rest colour lives in the separate
			// Colors section, so naming it here describes a control that is not on screen. NL-1052.
			const described = source => relabelStylesSidebar( source, source );

			expect( described( 'Manage the fonts and typography used on links.' ) ).not.toContain(
				'color'
			);
			expect( described( 'Manage the fonts and typography used on buttons.' ) ).not.toContain(
				'color'
			);
			expect( described( 'Manage the fonts and typography used on headings.' ) ).not.toContain(
				'color'
			);
		} );

		it( 'says that the byline and footer take only the default colour', () => {
			const described = relabelStylesSidebar(
				'Manage the fonts and typography used on text.',
				'Manage the fonts and typography used on text.'
			);

			// Colour is all of this screen that reaches the byline, and all that reaches the
			// footer bar its copyright line, whose font is the one wpcom leaves unpinned. NL-1052.
			expect( described ).toContain( 'The byline and footer follow its color' );
			expect( described ).toContain( 'copyright line follows its font' );
			expect( described ).not.toContain( 'the whole email' );
		} );

		it( 'says which heading level moves the post title and which the site title', () => {
			const described = relabelStylesSidebar(
				'Manage the fonts and typography used on headings.',
				'Manage the fonts and typography used on headings.'
			);

			expect( described ).toContain( 'H1 styles your post title' );

			// The site title takes H2's font and not its size, so a creator who changes the size
			// and watches nothing move is the complaint this screen already collected.
			expect( described ).toContain( 'font only, not its size' );
		} );

		it( 'leaves a string we have no better name for as the package translated it', () => {
			// The package says Typography as the nav item, the screen header and the panel inside
			// it, and a source string cannot tell the three apart.
			expect( relabelStylesSidebar( 'Typographie', 'Typography' ) ).toBe( 'Typographie' );
		} );

		it( 'does not answer with a property every object carries', () => {
			// Held in a Map for this: `constructor` off an object literal is a function, which the
			// sidebar would render as a label.
			expect( relabelStylesSidebar( 'Constructeur', 'constructor' ) ).toBe( 'Constructeur' );
		} );

		it( 'relabels the package once the entry point has loaded', async () => {
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			expect(
				mockIsolatedI18n.__( 'Manage the fonts and typography used on links.', 'jetpack' )
			).toContain( 'Links inside your post' );
		} );

		it( 'relabels a screen the package titled before the entry point ran', async () => {
			window.JetpackEmailDesignEditor = pageData();

			await loadEntryPoint();

			// Read where the package reads it: at module scope, which a filter registered after
			// the package is imported never reaches, and where no panel is on screen yet.
			expect( mockCapturedHeadingDescription ).toContain( 'H1 styles your post title' );
			expect( mockCapturedHeadingTitle ).toBe( 'Titles & headings' );
		} );
	} );
} );
