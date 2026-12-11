/**
 * Client-side entry point for the newsletter email design screen.
 *
 * The editor's bootstrap bundle lives on the WordPress.com shadow blog and is
 * fetched from the browser rather than inlined, so the screen paints without a
 * blocking proxy request on Atomic and self-hosted. It also carries records the
 * editor would otherwise fetch — see `buildPreloadMap()`.
 *
 * The page that renders the container and localises
 * `window.JetpackEmailDesignEditor` lands separately; until then nothing enqueues
 * this bundle and the mount below returns. See NL-848 and NL-851.
 */

// Imported ahead of the package deliberately: it resolves its screens' titles and descriptions at
// module scope, and a filter added any later never sees them.
// eslint-disable-next-line import/order
import { STYLES_SIDEBAR_ID } from './styles-sidebar-labels';
import { ExperimentalEmailEditor } from '@woocommerce/email-editor';
import apiFetch from '@wordpress/api-fetch';
import { useBlockProps } from '@wordpress/block-editor';
import { getBlockType, registerBlockType } from '@wordpress/blocks';
import {
	Button,
	Disabled,
	Notice,
	// eslint-disable-next-line @wordpress/no-unsafe-wp-apis
	__experimentalVStack as VStack,
} from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { dispatch, select, subscribe, useSelect } from '@wordpress/data';
import { PluginDocumentSettingPanel } from '@wordpress/editor';
import {
	createPortal,
	createRoot,
	RawHTML,
	StrictMode,
	useCallback,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { registerPlugin } from '@wordpress/plugins';
import { AlertDialog, Progress } from '@wordpress/ui';
import { addQueryArgs } from '@wordpress/url';
import { designKeys, forwardEditorEvents, initializeTracks, recordDesignEvent } from './analytics';
import { watchDerivedTextColor } from './derived-text-color';
import { bundleRootFontSize, watchRootFontSize, withRootFontSize } from './root-font-size';

// Declared by the Jetpack plugin on every platform, answered by WordPress.com, so
// the browser calls one local URL everywhere.
const BOOTSTRAP_PATH = '/wpcom/v2/email-editor-bootstrap';

// The design is a block template. Unlike the template's id, this is the same
// everywhere, so the page does not supply it.
const TEMPLATE_POST_TYPE = 'wp_template';

// The editor assigns these straight to `window.location.href`, so `javascript:`
// and `data:` would execute rather than navigate.
const NAVIGABLE_PROTOCOLS = [ 'http:', 'https:' ];

// Addressed by name rather than by importing the store descriptor: importing it pulls
// `@wordpress/block-editor`'s own store module, which resolves core's private APIs at load time.
const BLOCK_EDITOR_STORE = 'core/block-editor';

// A save arrives as any of these, depending on whether core-data creates or updates.
const WRITE_METHODS = [ 'POST', 'PUT', 'PATCH' ];

// Where both the email's design and the site's own theme styles are addressed.
const GLOBAL_STYLES_PATH = '/wp/v2/global-styles/';

// Addressed by name for a second reason as well: WordPress registers no `wp-interface` script, so
// importing the package would add a dependency nothing answers and the bundle would never enqueue.
const INTERFACE_STORE = 'core/interface';

// Every sidebar on this screen, ours and core's, shares core's scope.
const SIDEBAR_SCOPE = 'core';

// `@woocommerce/email-editor` renders the Styles panel as a `PluginSidebar` outside any
// `PluginArea`, so the plugin name the interface store keys it under is literally `null`.
// Re-check on a package bump, alongside the private-API note in the screen's PHP.
const STYLES_SIDEBAR = 'null/email-styles-sidebar';

// Frames to wait for a panel React has not committed yet — far more than the one or two it takes,
// and bounded so a panel that never arrives stops the search rather than polling forever.
const FOCUS_ATTEMPTS = 10;

// The package renders a `PluginArea` under this scope, which is where our own fills land.
const PLUGIN_SCOPE = 'woocommerce-email-editor';

// The Template tab's styles row. Core keys an editor panel by plugin and panel name together.
const PLUGIN_NAME = 'jetpack-email-design';
const STYLES_PANEL_NAME = 'email-styles';
const STYLES_PANEL = `${ PLUGIN_NAME }/${ STYLES_PANEL_NAME }`;

// Ours rather than core's, so the one-time expansion below is remembered without standing in for
// the creator's own answer about whether that row is open.
const PREFERENCE_SCOPE = 'jetpack/email-design';
const EDITOR_STORE = 'core/editor';
const PREFERENCES_STORE = 'core/preferences';

// Where the package sends a test email, and where a newsletter blog has to send one instead.
const TEST_SEND_PATH = '/woocommerce-email-editor/v1/send_preview_email';
const TEST_SEND_TARGET = '/wpcom/v2/send-email-preview';

// Where the package fetches personalization tags; WordPress.com deliberately does not register
// this namespace on sites, so the tags travel in the bootstrap bundle instead.
const PERSONALIZATION_TAGS_PATH = '/woocommerce-email-editor/v1/personalization_tags';

// The package's hardcoded fallback template slug when `getCurrentTemplate()` runs before
// `core/editor` knows the current post type is `wp_template`.
const PACKAGE_DEFAULT_TEMPLATE_LOOKUP = '/wp/v2/templates/lookup?slug=email-general';

/**
 * Check that a URL the editor will navigate to is one the browser can navigate to.
 *
 * Reads the parsed protocol rather than testing the string: relative resolution
 * does not neutralise a scheme, and the parser strips leading whitespace that a
 * `startsWith( 'javascript:' )` test would miss.
 *
 * @param {*}      value - The configured URL.
 * @param {string} key   - Its key, named in the error so the page can be fixed.
 * @throws {Error} If the value is not a URL the browser can navigate to.
 * @return {void}
 */
function assertNavigableUrl( value, key ) {
	if ( typeof value !== 'string' ) {
		throw new Error( `JetpackEmailDesignEditor.urls.${ key } must be a string.` );
	}

	let resolved;

	try {
		resolved = new URL( value, window.location.href );
	} catch {
		throw new Error( `JetpackEmailDesignEditor.urls.${ key } is not a valid URL.` );
	}

	if ( ! NAVIGABLE_PROTOCOLS.includes( resolved.protocol ) ) {
		throw new Error( `JetpackEmailDesignEditor.urls.${ key } must be an http or https URL.` );
	}
}

/**
 * Translate the page's data and the fetched bundle into the editor's configuration.
 *
 * Not a pass-through: the bundle is snake_cased (`editor_settings`, `editor_theme`)
 * while the package's store reads `editorSettings`, `theme`, `urls`, `userEmail`
 * and `globalStylesPostId`. Passing it unmapped boots the editor with no settings
 * and no theme, and reports nothing.
 *
 * `editorSettings` merges both halves — WordPress.com strips the two settings that
 * describe the installation rather than the design, and the page supplies this
 * site's own — with the page's half last so it wins.
 *
 * @param {object} bundle - The response from the bootstrap route.
 * @param {object} data   - The value of `window.JetpackEmailDesignEditor`.
 * @throws {Error} If either half left out something the editor cannot start without.
 * @return {object} The editor's `config` prop.
 */
export function buildEditorConfig( bundle, data ) {
	const { editorSettings, urls, userEmail, globalStylesPostId } = data;

	// Nothing validates these on the `config` prop path, so an omission would
	// otherwise surface as an unrelated failure deep in the editor.
	if ( ! bundle?.editor_settings ) {
		throw new Error( 'The email editor bundle is missing editor_settings.' );
	}

	if ( ! bundle?.editor_theme ) {
		throw new Error( 'The email editor bundle is missing editor_theme.' );
	}

	if ( typeof urls?.back !== 'string' || typeof urls?.listings !== 'string' ) {
		throw new Error( 'JetpackEmailDesignEditor.urls.back and .listings are required strings.' );
	}

	// These all end up assigned to `window.location.href` by the editor's header
	// buttons.
	Object.entries( urls ).forEach( ( [ key, value ] ) => assertNavigableUrl( value, key ) );

	return {
		// Forced last so neither half can turn it off. The package renders core's `FullscreenMode`
		// on this, which hides the admin menu — without it a full-viewport editor sits beside a menu
		// whose flyouts open over the canvas, and no z-index satisfies both. Forced rather than the
		// `fullscreenMode` preference so it is not a per-user toggle; it also brings the back button.
		editorSettings: withCanvasStyles(
			{
				...bundle.editor_settings,
				...editorSettings,
				isFullScreenForced: true,
			},
			bundle
		),
		theme: bundle.editor_theme,
		urls,
		userEmail,

		// Dereferenced, not merely a flag: null makes the package generate no canvas CSS at all,
		// and any valid id has its record fetched — which the preload answers. The record's
		// `styles` and `settings` are merged last over `editor_theme`, which is what paints the
		// canvas while editing. Bundle first because it is a WordPress.com post id; the page stays
		// a fallback. See NL-871.
		globalStylesPostId: getGlobalStylesPostId( bundle ) ?? globalStylesPostId ?? null,
	};
}

/**
 * Add the canvas rules that depend on what the bundle reported, keeping the ones it sent.
 *
 * Appended to `styles` rather than replacing it: WordPress.com ships the email's own stylesheet
 * through that same array, and the package reads the whole of it.
 *
 * One hides the featured image. `core/post-featured-image` is a core block, so WordPress.com
 * deliberately leaves it out of `blocks` — sending core definitions would replace this site's
 * working implementations with placeholders — and no `preview_html` can reach it. Only
 * WordPress.com knows whether a send carries the image, so the bundle reports that instead.
 *
 * The other publishes the root font size image captions are sized from, which `watchRootFontSize`
 * then keeps current.
 *
 * @param {object} settings - The editor settings assembled so far.
 * @param {object} bundle   - The response from the bootstrap route.
 * @return {object} The settings, with any extra canvas rules appended.
 */
function withCanvasStyles( settings, bundle ) {
	const styles = withRootFontSize( settings.styles, bundleRootFontSize( bundle ) );

	// Strictly false. A bundle from before WordPress.com reported this omits the key, and hiding
	// the image on that reading would be a regression on every blog that does send one.
	if ( false === bundle?.shows_featured_image ) {
		styles.push( { css: '.wp-block-post-featured-image { display: none; }' } );
	}

	return {
		...settings,
		styles,
	};
}

/**
 * Everything the editor would otherwise fetch, keyed by the path it asks for.
 *
 * The canvas templates and the global-styles record are registered only while
 * WordPress.com builds the bootstrap bundle, so a request from the browser cannot
 * reach them and the editor waits forever on a record it will never get.
 *
 * Registering them for every REST request would fix that, but would also list the
 * email templates in the Site Editor — a visible regression on every enrolled blog.
 * Preloading confines them to this page.
 *
 * The records come from the bundle rather than being assembled here: the editor
 * reads fields a four-field summary cannot stand in for, including `post_types`
 * with no optional chaining.
 *
 * @param {object} bundle     - The response from the bootstrap route.
 * @param {string} templateId - The id of the template the editor opens.
 * @return {object|null} A map for `createPreloadingMiddleware`, or null when the bundle
 *                       carries nothing to preload.
 */
export function buildPreloadMap( bundle, templateId ) {
	const map = {
		...templatePreloads( bundle, templateId ),
		...globalStylesPreloads( bundle ),
		...personalizationTagsPreloads( bundle, templateId ),
	};

	return Object.keys( map ).length > 0 ? map : null;
}

/**
 * The colors the site gives text, links, headings and buttons, before WordPress.com made any
 * readable.
 *
 * A bundle from before WordPress.com reported these omits the key, and the watcher then leaves
 * links and headings to WordPress.com — which is what every blog saw before.
 *
 * @param {object} bundle - The response from the bootstrap route.
 * @return {object} The inherited colors, keyed by element.
 */
export function inheritedColors( bundle ) {
	const colors = bundle?.inherited_colors;

	return colors && 'object' === typeof colors ? colors : {};
}

/**
 * The id of the global-styles record the bundle points at, or null when it sent no usable one.
 *
 * Validated because it is interpolated into the preload's path keys, which are
 * deliberately exact — an id carrying a slash or query string would widen what we
 * answer for, and the site's own global-styles record has to keep reaching the
 * network untouched.
 *
 * @param {object} bundle - The response from the bootstrap route.
 * @return {number|null} The record's id, or null.
 */
function getGlobalStylesPostId( bundle ) {
	const id = bundle?.global_styles?.post_id;

	return Number.isInteger( id ) && id > 0 ? id : null;
}

/**
 * The global-styles record the editor reads its design from.
 *
 * The `GET` and the `OPTIONS` both matter, and both carry `Allow`: core-data derives the
 * record's permissions from either response, last one winning.
 *
 * The body has to be the record WordPress.com sent, not a placeholder — the canvas
 * takes its colours from these contents.
 *
 * `can_edit` decides whether the Styles panel exists at all. Without update permission the
 * package's sidebar returns nothing; it does not render a read-only panel.
 *
 * Only this exact id, never a pattern — the editor loads the site's own global-styles
 * record alongside ours, and that one must keep reaching the network.
 *
 * @param {object} bundle - The response from the bootstrap route.
 * @return {object} Preload entries, empty when the bundle carries no global styles.
 */
/**
 * A theme.json half as an object, whatever shape it arrived in.
 *
 * Off Simple the bootstrap is proxied through `json_decode( …, true )`, so an empty `{}` comes
 * back as `[]`. The editor writes edits onto whatever it finds, and a property set on an array is
 * dropped by `JSON.stringify` — the swatch flashes and nothing persists. See NL-871.
 *
 * @param {*} value - `styles` or `settings` as it arrived.
 * @return {object} The value when it is a usable object, an empty object otherwise.
 */
function objectOrEmpty( value ) {
	return value && 'object' === typeof value && ! Array.isArray( value ) ? value : {};
}

function globalStylesPreloads( bundle ) {
	const globalStyles = bundle?.global_styles;
	const id = getGlobalStylesPostId( bundle );

	if ( ! id || ! globalStyles?.record ) {
		return {};
	}

	// A preloaded GET carries permissions as well as data: core-data reads `Allow` off the record's
	// own response too, and reads a missing header as "nothing is permitted" rather than as silence.
	// The GETs resolve after the OPTIONS, so omitting it here overwrites the OPTIONS answer with a
	// flat no and the Styles panel never renders.
	const allow = globalStyles.can_edit ? 'GET, POST, PUT' : 'GET';
	const record = {
		body: {
			...globalStyles.record,
			styles: objectOrEmpty( globalStyles.record.styles ),
			settings: objectOrEmpty( globalStyles.record.settings ),
		},
		headers: { Allow: allow },
	};

	return {
		[ `/wp/v2/global-styles/${ id }` ]: record,
		[ `/wp/v2/global-styles/${ id }?context=view` ]: record,
		[ `/wp/v2/global-styles/${ id }?context=edit` ]: record,

		// OPTIONS responses live under their own top-level key in the preload format.
		OPTIONS: {
			[ `/wp/v2/global-styles/${ id }` ]: { body: {}, headers: { Allow: allow } },
		},
	};
}

/**
 * The template records the editor resolves its canvas from.
 *
 * @param {object} bundle     - The response from the bootstrap route.
 * @param {string} templateId - The id of the template the editor opens.
 * @return {object} Preload entries, empty when the bundle carries no template records.
 */
function templatePreloads( bundle, templateId ) {
	const templates = bundle?.templates;

	if ( ! Array.isArray( templates ) || 0 === templates.length ) {
		return {};
	}

	// `parse: false` callers build a Response from these and read `headers`
	// unconditionally, so every entry carries one even when empty.
	const collection = {
		body: templates,
		headers: {
			'X-WP-Total': String( templates.length ),
			'X-WP-TotalPages': '1',
		},
	};

	// The context asked for varies by platform (`?context=edit` on WordPress 7.1, none
	// on WordPress.com). An unmatched key costs nothing; a miss leaves the editor
	// waiting forever.
	const map = {
		'/wp/v2/templates': collection,
		'/wp/v2/templates?context=edit': collection,
		'/wp/v2/templates?context=view': collection,
	};

	const item = templates.find( template => template?.id === templateId );

	if ( item ) {
		// Explicitly read-only, for the reason above: the header is an assertion, not decoration.
		// Nothing on this screen edits the template, and granting writes here would hand the
		// editor a template it believes it may save.
		const record = { body: item, headers: { Allow: 'GET' } };

		map[ `/wp/v2/templates/${ templateId }` ] = record;
		map[ `/wp/v2/templates/${ templateId }?context=edit` ] = record;
		map[ `/wp/v2/templates/${ templateId }?context=view` ] = record;

		// Before `@wordpress/editor` mounts and sets `core/editor`'s current post type to
		// `wp_template`, the package's `useContentValidation()` calls `getCurrentTemplate()` ->
		// `getEditedPostTemplate()`, which falls back to `getDefaultTemplateId( { slug:
		// 'email-general' } )` and then reads that template at view context. Answering both from
		// the bundle stops it from resolving the site's `index` template across platforms. NL-872.
		map[ PACKAGE_DEFAULT_TEMPLATE_LOOKUP ] = record;
	}

	return map;
}

/**
 * The personalization tags the editor asks for from WooCommerce's own namespace.
 *
 * WordPress.com deliberately does not register `woocommerce-email-editor/v1` (WooCommerce owns
 * that namespace and can be active on the same blog), so tags travel in the bootstrap bundle
 * instead. Without this preload, every load hits a route that 404s on every platform, and core's
 * `fetchAllMiddleware` then rewrites `per_page=-1` to `per_page=100` and fires a second request
 * that 404s too. Answering the first request here prevents both. See NL-872.
 *
 * An empty array is still preloaded: it means this blog has no tags, and declining to answer
 * would send the client to the same missing route.
 *
 * @param {object} bundle     - The response from the bootstrap route.
 * @param {string} templateId - The id of the template the editor opens.
 * @return {object} Preload entries, empty when the bundle carries no personalization_tags array.
 */
function personalizationTagsPreloads( bundle, templateId ) {
	const tags = bundle?.personalization_tags;

	if ( ! Array.isArray( tags ) ) {
		return {};
	}

	const collection = {
		body: tags,
		headers: {
			'X-WP-Total': String( tags.length ),
			'X-WP-TotalPages': '1',
		},
	};

	const map = {
		[ addQueryArgs( PERSONALIZATION_TAGS_PATH, { context: 'view', per_page: -1 } ) ]: collection,
	};

	if ( typeof templateId === 'string' && '' !== templateId ) {
		map[
			addQueryArgs( PERSONALIZATION_TAGS_PATH, {
				context: 'view',
				per_page: -1,
				post_id: templateId,
			} )
		] = collection;
	}

	return map;
}

/**
 * The id of the template the editor opens.
 *
 * Read from the bundle, never derived: the package builds it from the stylesheet of
 * whichever installation registered the template, so computing it locally is right on
 * Simple and wrong on Atomic and self-hosted.
 *
 * @param {object} bundle - The response from the bootstrap route.
 * @throws {Error} If the bundle carries no template.
 * @return {string} The template's id.
 */
export function getTemplateId( bundle ) {
	const id = bundle?.template?.id;

	if ( typeof id !== 'string' || '' === id ) {
		throw new Error( 'The email editor bundle is missing its template id.' );
	}

	return id;
}

/**
 * Register the email blocks the bootstrap describes and no client defines.
 *
 * They are registered in PHP only, on every host including Simple, so without this the editor
 * reports each one as an unsupported block. WordPress.com allowlists the namespaces it owns, but
 * a site is still free to have registered one itself, so anything already registered is left
 * alone rather than replaced by a placeholder.
 *
 * Dynamic blocks with no client-side edit. Where WordPress.com sent the block's rendered structure
 * the canvas shows that; otherwise it falls back to a labelled placeholder. What the subscriber
 * receives is rendered server-side and is unaffected either way.
 *
 * @param {object} bundle - The response from the bootstrap route.
 * @return {void}
 */
export function registerEmailBlocks( bundle ) {
	const blocks = Array.isArray( bundle?.blocks ) ? bundle.blocks : [];

	blocks.forEach( block => {
		if ( ! block?.name || getBlockType( block.name ) ) {
			return;
		}

		// Falls back to the slug on anything that is not a usable string. A non-string title is
		// not just unlabelled: it reaches the placeholder as a React child, and an object there
		// throws rather than rendering.
		const title = typeof block.title === 'string' && block.title ? block.title : block.name;

		// Server-rendered markup, trusted on the same footing as the rest of the bundle: it reaches
		// us from WordPress.com over the route that already supplies `editor_settings`.
		const preview =
			typeof block.preview_html === 'string' && block.preview_html ? block.preview_html : '';

		// Named and capitalised so it reads as a component: `useBlockProps` is a hook, and an
		// anonymous arrow here trips rules-of-hooks.
		const EmailBlockEdit = () => (
			<div { ...useBlockProps() }>
				{ preview ? (
					// `inert`, so clicking the email's own links selects the block rather than
					// navigating, and tabbing skips them. The outline stays on the wrapper above.
					<Disabled>
						<RawHTML>{ preview }</RawHTML>
					</Disabled>
				) : (
					title
				) }
			</div>
		);

		registerBlockType( block.name, {
			apiVersion: 3,
			title,
			description: block.description || '',
			category: block.category || 'design',
			attributes: block.attributes || {},

			// Template furniture rather than blocks a creator adds by hand.
			supports: { ...( block.supports || {} ), html: false, inserter: false },

			edit: EmailBlockEdit,
			save: () => null,
		} );
	} );
}

/**
 * Take block editing away from the canvas, leaving the Styles panel as the only control.
 *
 * The template's core blocks arrive with their own inspector controls — a background on the
 * "Email Content" group, say — and nothing on this screen saves template edits, so every one of
 * them is offered and then silently does nothing. `templateLock` does not help: it stops blocks
 * being moved or removed and leaves the settings panel exactly where it was.
 *
 * Set on the root, which the store's derived modes propagate down to every descendant, so this
 * covers blocks the bundle never describes. Marked not-persistent because a mode is a view
 * setting: without it the editor opens holding an undo step and believing it has changes to save.
 *
 * @return {void}
 */
export function lockCanvasEditing() {
	// `dispatch()` answers null for a store the registry does not hold. Controls that do nothing are
	// a worse screen; no screen at all is worse still, so this declines rather than throwing into
	// the mount's catch.
	const blockEditor = dispatch( BLOCK_EDITOR_STORE );

	if ( ! blockEditor ) {
		return;
	}

	blockEditor.__unstableMarkNextChangeAsNotPersistent();
	blockEditor.setBlockEditingMode( '', 'disabled' );
}

/**
 * Show the Styles panel, the only part of this screen that changes anything.
 *
 * @return {void}
 */
export function openStylesSidebar() {
	// `dispatch()` answers null for a store the registry does not hold.
	dispatch( INTERFACE_STORE )?.enableComplementaryArea( SIDEBAR_SCOPE, STYLES_SIDEBAR );
}

/**
 * Whether the package will register a Styles panel for this creator at all.
 *
 * It renders its sidebar only for someone who may edit global styles — the same `can_edit` the
 * preloaded `Allow` header is built from. Opening it for anyone else swaps core's Settings sidebar
 * for an identifier nothing fills, and the sidebar collapses to an empty region.
 *
 * @param {object} bundle - The response from the bootstrap route.
 * @return {boolean} True when there is a panel to open.
 */
export function canEditDesign( bundle ) {
	return !! bundle?.global_styles?.can_edit;
}

/**
 * Move focus into the Styles panel once it is on screen.
 *
 * Whatever opened it sat in the sidebar it replaces, so that element is already gone and focus has
 * fallen back to the document. Without this a creator on a keyboard resumes at the top of the page
 * with no sign the panel opened.
 *
 * @param {number} attempts - Frames left to wait for the panel to render.
 * @return {void}
 */
export function focusStylesSidebar( attempts = FOCUS_ATTEMPTS ) {
	const panel = document.getElementById( STYLES_SIDEBAR_ID );

	if ( panel ) {
		// A plain div takes focus only once it is allowed to hold it.
		panel.tabIndex = -1;
		panel.focus();
		return;
	}

	if ( attempts > 0 ) {
		window.requestAnimationFrame( () => focusStylesSidebar( attempts - 1 ) );
	}
}

/**
 * Open the Styles panel for a creator who has not closed the sidebar.
 *
 * Core's own Settings sidebar is active by default, so it claims the sidebar on load and offers
 * Template and Blocks — two tabs that `lockCanvasEditing()` has emptied.
 *
 * Whether the sidebar shows at all is the one piece of this that persists between visits, so a
 * creator who closed it is left alone. Which panel was showing is not persisted by anyone.
 *
 * @return {Function} Stops watching, for a caller that unmounts the editor.
 */
export function openStylesSidebarOnLoad() {
	const interfaceSelect = select( INTERFACE_STORE );

	if ( ! interfaceSelect ) {
		return () => {};
	}

	const unsubscribe = subscribe( () => {
		const active = interfaceSelect.getActiveComplementaryArea( SIDEBAR_SCOPE );

		// Undefined until something chooses. Null once the sidebar is closed — by core on a phone,
		// or by the creator on a previous visit, which is the one state worth leaving alone.
		if ( undefined === active ) {
			return;
		}

		if ( null === active ) {
			stopWatching();
		} else if ( STYLES_SIDEBAR !== active ) {
			openStylesSidebar();
		}
	} );

	/**
	 * Stop asserting our choice.
	 *
	 * @return {void}
	 */
	function stopWatching() {
		unsubscribe();
		window.removeEventListener( 'pointerdown', stopWatching, true );
		window.removeEventListener( 'keydown', stopWatching, true );
	}

	// Asserted until the creator touches the editor chrome rather than once, because core's
	// Settings sidebar claims the scope more than once while the editor mounts — twice more under
	// a development build of React, which runs mount effects again. Capturing, so a creator who
	// opens Template themselves gets it: this runs before the click that does so. The canvas is an
	// iframe, so its own events never arrive and the watch can outlast the editor settling.
	window.addEventListener( 'pointerdown', stopWatching, true );
	window.addEventListener( 'keydown', stopWatching, true );

	return stopWatching;
}

/**
 * Open the Styles panel and take the creator with it.
 *
 * @return {void}
 */
export function showStylesSidebar() {
	openStylesSidebar();
	focusStylesSidebar();
}

// Wrapped so a test can watch for it: jsdom defines `location.reload` as neither writable nor
// configurable, which leaves it impossible to stub or spy on directly.
export const screenControls = { reload: () => window.location.reload() };

/**
 * Whether a value holds a set property, however deeply nested.
 *
 * Sanitizing can drop a value and leave the branch that held it, so a shallow key count reports a
 * design for `{ color: {} }`, which is nothing.
 *
 * @param {*} value - A design, one half of one, or any part of either.
 * @return {boolean} True when some leaf holds a value.
 */
function hasLeaf( value ) {
	if ( null === value || undefined === value ) {
		return false;
	}

	// `false` and `0` are values a creator set, so only containers are looked into.
	return 'object' === typeof value ? Object.values( value ).some( hasLeaf ) : true;
}

/**
 * Whether a design holds anything of the creator's own.
 *
 * @param {object} design - A record or a submission, with `styles` and `settings`.
 * @return {boolean} True when either half holds something.
 */
function hasAnyDesign( design ) {
	return hasLeaf( design?.styles ) || hasLeaf( design?.settings );
}

/**
 * Put the design back to the one WordPress.com derives from the site.
 *
 * Clears the creator's layer rather than writing the defaults into it: the canvas draws that
 * layer over the theme, so an empty one already *is* the default design.
 *
 * Addressed to the route rather than saved through core-data, which would mean clearing the record
 * first for {@see createDesignSaveMiddleware} to read — an edit the screen would show for as long
 * as the save and the reload take, and would be left holding if either failed.
 *
 * @param {number} id - The global-styles id the bundle named.
 * @return {Promise<void>} Resolves once WordPress.com has stored the cleared design.
 */
async function resetDesign( id ) {
	const edited = select( coreStore ).getEditedEntityRecord( 'root', 'globalStyles', id );

	await apiFetch( {
		path: BOOTSTRAP_PATH,
		method: 'POST',
		data: { design: { styles: {}, settings: {} } },
	} );

	// Afterwards, and in one dispatch: `UnsavedChangesWarning` blocks the reload below while a half
	// is pending, and `watchDerivedTextColor()` writes a colour for a cleared background whenever
	// one is. Naming what was sent is what drops them, the way core-data's own saves do.
	dispatch( coreStore ).receiveEntityRecords(
		'root',
		'globalStyles',
		[ { id, styles: {}, settings: {} } ],
		undefined,
		false,
		{ styles: edited?.styles, settings: edited?.settings }
	);
}

/**
 * Cover the screen while the design is cleared and the page is fetched again.
 *
 * @param {object}       props           - Component props.
 * @param {Element|null} props.container - The screen's own container, which caps the overlay below
 *                                       the admin bar.
 * @return {import('react').ReactElement} The overlay.
 */
function ResetOverlay( { container } ) {
	return createPortal(
		<div className="jetpack-email-design-reset-overlay" role="status">
			<Progress.Root value={ null } className="jetpack-email-design-reset-overlay__progress">
				<Progress.Label>{ __( 'Resetting your email design…', 'jetpack' ) }</Progress.Label>
				<Progress.Track>
					<Progress.Indicator />
				</Progress.Track>
			</Progress.Root>
		</div>,
		container ?? document.body
	);
}

/**
 * A way back to the design WordPress.com derived from the site.
 *
 * The panels reset one screen at a time, which leaves a creator who has changed several with no
 * way back to where they started. See NL-970.
 *
 * @param {object}       props           - Component props.
 * @param {number}       props.id        - The global-styles id the bundle named.
 * @param {Element|null} props.container - The screen's own container, for the busy overlay.
 * @return {import('react').ReactElement} The control.
 */
function ResetDesignControl( { id, container } ) {
	const [ isConfirming, setIsConfirming ] = useState( false );
	const [ isResetting, setIsResetting ] = useState( false );

	// The creator's own layer, pending edits and all: an empty one already is the default design,
	// so there is nothing for this to put back.
	const hasDesign = useSelect(
		selectFrom =>
			hasAnyDesign( selectFrom( coreStore ).getEditedEntityRecord( 'root', 'globalStyles', id ) ),
		[ id ]
	);

	// The dialog closes after a confirm too, and that close is not a cancellation.
	const hasConfirmed = useRef( false );

	const openConfirmation = useCallback( () => {
		hasConfirmed.current = false;
		setIsConfirming( true );
	}, [] );

	const onOpenChange = useCallback( open => {
		setIsConfirming( open );

		if ( ! open && ! hasConfirmed.current ) {
			recordDesignEvent( 'reset', { outcome: 'cancelled' } );
		}
	}, [] );

	/**
	 * Clear the design, then fetch the canvas again.
	 *
	 * @return {Promise<void>} Resolves once the reload is under way, or the creator has been told.
	 */
	const confirmReset = useCallback( async () => {
		setIsResetting( true );

		try {
			await resetDesign( id );

			recordDesignEvent( 'reset', { outcome: 'reset' } );

			// The canvas draws the block previews WordPress.com rendered, fetched once when the
			// screen mounted and inline-styled for email clients, so it goes on showing the design
			// that was stored then. Fetching them again is what shows the reset one. NL-970.
			screenControls.reload();
		} catch ( error ) {
			recordDesignEvent( 'reset', { outcome: 'error' } );

			// The notice deliberately does not name what failed; this does.
			// eslint-disable-next-line no-console
			console.error( 'Jetpack email design reset:', error );

			dispatch( noticesStore ).createNotice(
				'error',
				__( 'Your email design could not be reset. Please try again.', 'jetpack' ),
				{ type: 'snackbar', isDismissible: true }
			);

			// Only here: the success path keeps the control busy until the reload takes the page.
			setIsResetting( false );
		}
	}, [ id ] );

	// Not returned, so the dialog closes at once and the overlay covers the reset.
	const startReset = useCallback( () => {
		hasConfirmed.current = true;
		confirmReset();
	}, [ confirmReset ] );

	return (
		<>
			{ isResetting && <ResetOverlay container={ container } /> }
			<Button
				variant="secondary"
				disabled={ ! hasDesign || isResetting }
				accessibleWhenDisabled
				isBusy={ isResetting }
				onClick={ openConfirmation }
			>
				{ __( 'Reset to defaults', 'jetpack' ) }
			</Button>
			<AlertDialog.Root
				open={ isConfirming }
				onOpenChange={ onOpenChange }
				onConfirm={ startReset }
			>
				<AlertDialog.Popup
					intent="irreversible"
					title={ __( 'Reset email design', 'jetpack' ) }
					description={ __(
						'Are you sure you want to reset your email design? It will go back to the one based on your site, and the changes you made will be lost.',
						'jetpack'
					) }
					confirmButtonText={ __( 'Reset', 'jetpack' ) }
				/>
			</AlertDialog.Root>
		</>
	);
}

/**
 * A labelled way into the Styles panel, for a creator who closed it.
 *
 * The panel's own affordance is an unlabelled icon in the top right, and the Template tab this
 * lands in has nothing else to offer while block editing is off. See NL-948.
 *
 * @param {object}       props           - Component props.
 * @param {number|null}  props.id        - The global-styles id the bundle named.
 * @param {Element|null} props.container - The screen's own container, for the reset overlay.
 * @return {import('react').ReactElement} The panel.
 */
function StylesPanelLink( { id, container } ) {
	return (
		<PluginDocumentSettingPanel
			name={ STYLES_PANEL_NAME }
			title={ __( 'Email styles', 'jetpack' ) }
		>
			<VStack alignment="left">
				<Button variant="secondary" onClick={ showStylesSidebar }>
					{ __( 'Edit email styles', 'jetpack' ) }
				</Button>
				{ /* Without an id there is no record to clear, and nothing installed to carry the
				     clearing to WordPress.com. */ }
				{ !! id && <ResetDesignControl id={ id } container={ container } /> }
			</VStack>
		</PluginDocumentSettingPanel>
	);
}

/**
 * Show that row open the first time a creator reaches this screen.
 *
 * `PluginDocumentSettingPanel` is the only slot that renders in the Template tab, and it is a
 * disclosure that starts closed — which would leave the way into Styles a click further away than
 * the icon it exists to make findable. Done once, so a creator who collapses it keeps it collapsed.
 *
 * @return {void}
 */
export function expandStylesPanelOnce() {
	// Declining rather than throwing into the mount's catch, for `lockCanvasEditing()`'s reason:
	// a disclosure that opens itself is not worth replacing the screen with an error over.
	const preferences = dispatch( PREFERENCES_STORE );
	const preferenceValues = select( PREFERENCES_STORE );
	const editor = dispatch( EDITOR_STORE );
	const editorPanels = select( EDITOR_STORE );

	if ( ! preferences || ! preferenceValues || ! editor || ! editorPanels ) {
		return;
	}

	if ( preferenceValues.get( PREFERENCE_SCOPE, 'expandedStylesPanel' ) ) {
		return;
	}

	preferences.set( PREFERENCE_SCOPE, 'expandedStylesPanel', true );

	if ( ! editorPanels.isEditorPanelOpened( STYLES_PANEL ) ) {
		editor.toggleEditorPanelOpened( STYLES_PANEL );
	}
}

/**
 * Register the fills the editor renders through its own plugin area.
 *
 * @param {number|null}  [globalStylesPostId] - The global-styles id the bundle named.
 * @param {Element|null} [container]          - The screen's own container, for the reset overlay.
 * @return {void}
 */
export function registerEditorPlugin( globalStylesPostId = null, container = null ) {
	registerPlugin( PLUGIN_NAME, {
		scope: PLUGIN_SCOPE,
		render: () => <StylesPanelLink id={ globalStylesPostId } container={ container } />,
	} );
}

/**
 * The path a request addresses, without its query.
 *
 * Empty for a request made by `url` rather than by `path`, which the middlewares below do not
 * claim.
 *
 * @param {object} options - The `apiFetch` options the middleware was handed.
 * @return {string} The path, or an empty string.
 */
function requestPath( options ) {
	return 'string' === typeof options.path ? options.path.split( '?' )[ 0 ] : '';
}

/**
 * Catch the Styles panel's save and send it to WordPress.com instead.
 *
 * The editor writes a core-data `globalStyles` entity, but the design is stored in a WordPress.com
 * blog option rather than a post, so the write has to be re-addressed to the bootstrap route.
 *
 * Matched on this one record's exact path and nothing else. The editor also holds the *site's* own
 * global-styles record, at edit context, so anything broader would push the site's design through
 * the email endpoint — and would look correct while doing it on Simple, where the site and the
 * shadow blog are the same database.
 *
 * @param {number} id - The global-styles id the bundle named.
 * @return {Function} An `apiFetch` middleware.
 */
export function createDesignSaveMiddleware( id ) {
	const target = `${ GLOBAL_STYLES_PATH }${ id }`;

	return async ( options, next ) => {
		const path = requestPath( options );
		const method = ( options.method || 'GET' ).toUpperCase();

		if ( target !== path || ! WRITE_METHODS.includes( method ) ) {
			return next( options );
		}

		// Only the theme.json halves: core-data hands over its whole record, and its `id` is the
		// sentinel that stands in for a post that does not exist. Sanitizing drops it either way,
		// but sending it makes every save look like it lost a property to anything comparing what
		// was sent against what was stored. `version` and `isGlobalStylesUserThemeJSON` are the
		// store's to set, so they are not ours to send.
		// core-data drops unchanged keys from its edits, so `options.data` routinely carries one half
		// — a styles-only save is the ordinary case here, not an anomaly. The store replaces the
		// whole document rather than merging, so sending that half alone would destroy the other.
		// The editor's own view — persisted record plus pending edits — is what the creator means.
		const edited = select( coreStore ).getEditedEntityRecord( 'root', 'globalStyles', id );

		if ( ! edited ) {
			throw new Error( 'Email design save found no global styles record to read.' );
		}

		const submitted = { styles: edited.styles ?? {}, settings: edited.settings ?? {} };

		const changed = {
			style_keys: designKeys( submitted.styles ),
			setting_keys: designKeys( submitted.settings ),
		};

		let saved;

		try {
			saved = await apiFetch( {
				path: BOOTSTRAP_PATH,
				method: 'POST',
				data: { design: submitted },
			} );
		} catch ( error ) {
			recordDesignEvent( 'save', { outcome: 'error', ...changed } );

			throw error;
		}

		// The route answers with an envelope — `{ blog_id, design, discarded }` — around a read-back
		// of what was stored, since sanitizing drops anything outside the theme.json schema. Unwrap
		// it: core-data takes what comes back as the record itself, and the canvas is drawn by
		// merging that record's `styles` and `settings` over the theme, so handing back the envelope
		// leaves both undefined and the canvas snaps to its pre-edit design.
		const design = saved?.design ?? {};

		// `discarded` means the save succeeded and kept none of it: sanitizing drops whatever falls
		// outside the theme.json schema. Without saying so, the panel goes clean and the creator is
		// told their edit was saved when the stored design no longer contains it.
		if ( saved?.discarded ) {
			dispatch( noticesStore ).createNotice(
				'error',
				__( 'Those changes could not be saved to your email design.', 'jetpack' ),
				{ type: 'snackbar', isDismissible: true }
			);
		}

		// The one outcome the package cannot see, because `discarded` never reaches a store.
		recordDesignEvent( 'save', {
			outcome: saved?.discarded ? 'discarded' : 'saved',
			...changed,
		} );

		return {
			id,
			settings: objectOrEmpty( design.settings ),
			styles: objectOrEmpty( design.styles ),
		};
	};
}

/**
 * Report every global-styles record but the email's as read-only.
 *
 * `@wordpress/editor` renders core's Global Styles sidebar — the site's theme, not the email — for
 * a `wp_template` whose viewer may update the site's global-styles record, which on a block theme
 * an admin may. Saving from it changes the site, while the package's blanket notice says the email
 * design was updated. See NL-1089.
 *
 * Denying the capability is the lever: core renders no read-only version of that sidebar, and the
 * canvas is unaffected, since without it core reads the same record at view context.
 *
 * Rewritten rather than preloaded: both answers set the permission, see `globalStylesPreloads()`.
 *
 * @param {number|null} id - The global-styles id the bundle named, null when it sent none.
 * @return {Function} An `apiFetch` middleware.
 */
export function createSiteStylesReadOnlyMiddleware( id ) {
	const ours = id ? `${ GLOBAL_STYLES_PATH }${ id }` : null;

	return async ( options, next ) => {
		const path = requestPath( options );

		// Only an unparsed response carries headers, and only a header sets a permission.
		if ( false !== options.parse || ! path.startsWith( GLOBAL_STYLES_PATH ) || path === ours ) {
			return next( options );
		}

		return readOnlyResponse( await next( options ) );
	};
}

/**
 * The same response, reporting reads as all it permits.
 *
 * A stand-in rather than the response itself, whose `Headers` are not ours to set. It carries what
 * core-data reads off an unparsed one: the body, and whichever header it asks for by name.
 *
 * @param {object} response - What the request answered with.
 * @return {object} The response to hand back instead.
 */
function readOnlyResponse( response ) {
	return {
		ok: response.ok,
		status: response.status,
		statusText: response.statusText,
		headers: {
			get: name =>
				'allow' === String( name ).toLowerCase() ? 'GET' : response.headers.get( name ),
		},
		json: () => response.json(),
		text: () => response.text(),
	};
}

/**
 * A failure the package's modal can print.
 *
 * It renders `JSON.stringify( error.error )` and nothing else, so a REST error body reaches the
 * creator as the literal `undefined`.
 */
class TestSendError extends Error {
	/**
	 * @param {string} message - What to tell the creator.
	 */
	constructor( message ) {
		super( message );
		this.name = 'TestSendError';
		this.error = message;
	}
}

/**
 * Save the design the creator is looking at, if they have not.
 *
 * The send renders from the design WordPress.com stored, so without this an unsaved edit sends
 * the previous design and the modal reports success. Routed through core-data rather than the
 * bootstrap route directly so it takes `createDesignSaveMiddleware` with it.
 *
 * @param {number|null} id - The global-styles id the bundle named.
 * @return {Promise<void>} Resolves once there is nothing pending.
 */
async function flushDesign( id ) {
	if ( ! id || ! select( coreStore ).hasEditsForEntityRecord( 'root', 'globalStyles', id ) ) {
		return;
	}

	// core-data suppresses save errors by default, which would send the stored design and report
	// success — the outcome this function exists to prevent.
	await dispatch( coreStore ).saveEditedEntityRecord( 'root', 'globalStyles', id, {
		throwOnError: true,
	} );
}

/**
 * The post the test send falls back to.
 *
 * Entered from Appearance this screen edits a design rather than a post, so there is nothing here
 * to send and the newest published post stands in. Both platforms seed one at install, so a blog
 * with none is a creator who deleted it.
 *
 * @return {Promise<number|null>} The post's id, or null when the blog has published nothing.
 */
async function newestPublishedPostId() {
	const posts = await apiFetch( {
		path: addQueryArgs( '/wp/v2/posts', {
			status: 'publish',
			per_page: 1,
			orderby: 'date',
			order: 'desc',
			_fields: 'id',
		} ),
	} );

	return Array.isArray( posts ) && posts[ 0 ]?.id ? posts[ 0 ].id : null;
}

/**
 * Catch the package's test send and route it through the newsletter one.
 *
 * The package posts to a route in WooCommerce's namespace, which registers it and a newsletter
 * blog does not. `send-email-preview` sends through `Subscription_Mailer`, so what arrives is the
 * email a subscriber gets rather than WooCommerce's own render of it. See NL-953.
 *
 * @param {number|null} globalStylesPostId - The global-styles id the bundle named.
 * @param {number|null} previewPostId      - The post the canvas previews, where one was named.
 * @return {Function} An `apiFetch` middleware.
 */
export function createTestSendMiddleware( globalStylesPostId, previewPostId = null ) {
	return async ( options, next ) => {
		const path = requestPath( options );
		const method = ( options.method || 'GET' ).toUpperCase();

		if ( TEST_SEND_PATH !== path || 'POST' !== method ) {
			return next( options );
		}

		try {
			await flushDesign( globalStylesPostId );

			// The post on the canvas, so the test lands in an inbox showing what the screen shows.
			const id = previewPostId || ( await newestPublishedPostId() );

			if ( ! id ) {
				recordDesignEvent( 'test_email_error', { reason: 'no_post' } );

				throw new TestSendError(
					__(
						'Publish a post first — test emails are sent using your most recent post.',
						'jetpack'
					)
				);
			}

			// The package's own `postId` is this screen's template id, which the route would read
			// as a post.
			const sent = await apiFetch( {
				path: TEST_SEND_TARGET,
				method: 'POST',
				data: { id, email: options.data?.email },
			} );

			// Recorded here rather than forwarded from the package, whose own send events carry the
			// recipient's address and a `postId` that is this screen's template.
			recordDesignEvent( 'test_email_send' );

			return sent;
		} catch ( error ) {
			if ( error instanceof TestSendError ) {
				throw error;
			}

			recordDesignEvent( 'test_email_error', { reason: 'send_failed' } );

			throw new TestSendError(
				error?.message ?? __( 'Your test email could not be sent.', 'jetpack' )
			);
		}
	};
}

/**
 * Tell the creator when a design saved here would never reach anyone.
 *
 * `renders_through_email_editor` is the blog's state, not the reader's — independent of
 * `can_edit`, which asks whether *this person* may edit. Only `false` warns: `null` means
 * WordPress.com could not determine it during a deploy window, and warning a creator whose blog is
 * fine is a false alarm they cannot act on. Pinned, not a snackbar — it is a standing condition.
 * See NL-864.
 *
 * @param {object} bundle - The response from the bootstrap route.
 * @return {void}
 */
export function reportInactiveEmailDesign( bundle ) {
	if ( false !== bundle?.renders_through_email_editor ) {
		return;
	}

	dispatch( noticesStore ).createNotice(
		'warning',
		__(
			'Email design is not active on this site, so changes saved here will not affect the emails your subscribers receive.',
			'jetpack'
		),
		// The editor's pinned notice list reads this context and this type; the default context
		// only reaches its snackbars.
		{ context: 'email-editor', type: 'default', isDismissible: false }
	);
}

/**
 * What the screen shows when it could not load.
 *
 * The design lives on another site, so without this "nothing appeared" and "your
 * design is empty" look identical to whoever opened the page.
 *
 * @param {object} props       - Component props.
 * @param {*}      props.error - What the load threw.
 * @return {import('react').ReactElement} The error notice.
 */
function LoadError( { error } ) {
	// WordPress.com's rollout rule refused the site, so reloading would not help. NL-1201.
	if ( error?.code === 'email_editor_not_enabled' ) {
		return (
			<Notice status="warning" isDismissible={ false }>
				{ __( 'Email design is not available on this site.', 'jetpack' ) }
			</Notice>
		);
	}

	// This admin's own WordPress.com account isn't connected, which the proxy needs.
	if ( error?.code === 'rest_unauthorized' ) {
		return (
			<Notice status="warning" isDismissible={ false }>
				{ __( 'Connect your WordPress.com account to edit the email design.', 'jetpack' ) }
			</Notice>
		);
	}

	return (
		<Notice status="error" isDismissible={ false }>
			{ __(
				'The email design editor could not be loaded. Please reload the page to try again.',
				'jetpack'
			) }
		</Notice>
	);
}

/**
 * The bootstrap route, with whatever this entry point narrows the bundle to.
 *
 * `post_id` is the post the canvas should preview, which the previewer's link carries; entering
 * from Appearance or Newsletter settings sends none and WordPress.com picks the default. NL-1051.
 *
 * @param {object} data - The value of `window.JetpackEmailDesignEditor`.
 * @return {string} The path to fetch.
 */
function bootstrapPath( data ) {
	const args = {};

	if ( data.templateSlug ) {
		args.template_slug = data.templateSlug;
	}

	if ( data.postId ) {
		args.post_id = data.postId;
	}

	return Object.keys( args ).length ? addQueryArgs( BOOTSTRAP_PATH, args ) : BOOTSTRAP_PATH;
}

/**
 * Fetch the bootstrap bundle and mount the editor into the page's container.
 *
 * @return {Promise<void>} Resolves once the editor or an error has rendered.
 */
export async function mountEmailDesignEditor() {
	const data = window.JetpackEmailDesignEditor;

	// Not our page — the bundle is only enqueued on the design screen.
	if ( ! data || typeof data !== 'object' ) {
		return;
	}

	const container = document.getElementById( data.elementId );

	if ( ! container ) {
		return;
	}

	const root = createRoot( container );

	// Before the editor mounts, which is when the package reads the filter that turns its own
	// events on. {@see forwardEditorEvents}
	initializeTracks( data.tracks );
	forwardEditorEvents();

	let stopWatchingSidebar = null;
	let stopDerivingTextColor = null;
	let stopWatchingRootFontSize = null;

	try {
		const bundle = await apiFetch( { path: bootstrapPath( data ) } );

		const config = buildEditorConfig( bundle, data );

		// Before the render, not after: the template is parsed on first render and its blocks are
		// resolved against the registry at that moment. Registering later leaves the same
		// unsupported-block errors, which looks identical to this never running.
		registerEmailBlocks( bundle );
		lockCanvasEditing();
		reportInactiveEmailDesign( bundle );

		// Everything that leads to the Styles panel, only for a creator the package will give one.
		if ( canEditDesign( bundle ) ) {
			registerEditorPlugin( config.globalStylesPostId, container );
			expandStylesPanelOnce();
		}

		const postId = getTemplateId( bundle );
		const preload = buildPreloadMap( bundle, postId );

		if ( config.globalStylesPostId ) {
			apiFetch.use( createDesignSaveMiddleware( config.globalStylesPostId ) );
		}

		// Unconditional: with no design of our own to edit, core's sidebar is still the site's.
		apiFetch.use( createSiteStylesReadOnlyMiddleware( config.globalStylesPostId ) );

		apiFetch.use( createTestSendMiddleware( config.globalStylesPostId, data.postId ?? null ) );

		if ( preload ) {
			// Registered last so it runs first: api-fetch applies middlewares right to
			// left, so this sees `options.path` before the rewriting middlewares. Must be
			// installed before the editor mounts, which resolves the template on first
			// render.
			apiFetch.use( apiFetch.createPreloadingMiddleware( preload ) );
		}

		// Last, so nothing above it can throw and leave a watcher asserting a sidebar over an
		// error screen.
		if ( canEditDesign( bundle ) ) {
			stopWatchingSidebar = openStylesSidebarOnLoad();
			stopDerivingTextColor = watchDerivedTextColor(
				config.globalStylesPostId,
				inheritedColors( bundle )
			);

			// Only a creator with the panel can change the size, and the canvas was built with the
			// one the screen opened on.
			stopWatchingRootFontSize = watchRootFontSize( bundleRootFontSize( bundle ) );
		}

		root.render(
			<StrictMode>
				<ExperimentalEmailEditor
					postId={ postId }
					postType={ TEMPLATE_POST_TYPE }
					config={ config }
				/>
			</StrictMode>
		);
	} catch ( error ) {
		stopWatchingSidebar?.();
		stopDerivingTextColor?.();
		stopWatchingRootFontSize?.();

		// The screen's own view event is recorded server-side, so this is what tells the two apart:
		// a creator who arrived and a creator who got an editor. `reason` keeps the expected refusals
		// apart from real failures.
		recordDesignEvent( 'load_error', {
			reason: typeof error?.code === 'string' ? error.code : 'unknown',
		} );

		// The generic notice does not name which half failed; this does.
		// eslint-disable-next-line no-console
		console.error( 'Jetpack email design editor:', error );
		root.render( <LoadError error={ error } /> );
	}
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', mountEmailDesignEditor, { once: true } );
} else {
	mountEmailDesignEditor();
}
