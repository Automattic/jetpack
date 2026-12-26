/**
 * Script module that registers a Jetpack connector card on the
 * WP core Settings > Connectors page (WP 7.0+).
 *
 * Built by webpack into dist/connectors/ and loaded via
 * wp_enqueue_script_module() with `@wordpress/connectors` as a static
 * dependency. Its other imports are classic scripts, which the PHP
 * enqueues beside it from the asset file's `dependencies`.
 *
 * Name, description, and logo are provided by the PHP registration
 * in register_connector() and merged automatically by the store.
 * This module adds the render function. Connection state shared with the
 * package's components comes from the jetpack-connection store; the
 * card-only extras come from script module data.
 *
 * The render prop naming differs between WP core (name, logo) and
 * the Gutenberg plugin (label, icon), so the card accepts both.
 *
 * @see Jetpack_Connector::enqueue_script_module()
 */

import {
	bumpConnectionStat,
	CONNECTION_EVENTS,
	CONNECTION_FROM,
	CONNECTION_STORE_ID,
	ConnectionErrorView,
	DisconnectDialog,
	DisconnectUserDialog,
	getProtectedOwnerConfirmationCopy,
	getRegistrationErrorCode,
	getRegistrationErrorDisplay,
	getTracksIdentity,
	IdentityCrisis,
	initializeTracksIdentity,
	onIdentityCrisisActionSuccess,
	ProtectedOwnerConfirmation,
	ProtectedOwnerRelease,
	TermsOfService,
	TransferConnectionOwnership,
	trackConnectionEvent,
	trackIdentityCrisisEvent,
	getUserConnectKind,
	getUserConnectMessage,
	// Aliased: the card's connection state keeps the results under these names.
	hasJetpackPlugin as includesJetpackPlugin,
	hasWooPlugin as includesWooPlugin,
	useConnectionErrorNotice,
} from '@automattic/jetpack-connection';
import * as components from '@wordpress/components';
// Namespace import: a missing named export would fail the whole module before the fallbacks run.
// eslint-disable-next-line import/no-unresolved -- resolved via WP import map at runtime.
import * as connectors from '@wordpress/connectors';
import { useDispatch, useSelect } from '@wordpress/data';
import {
	createContext,
	createElement,
	createInterpolateElement,
	useCallback,
	useContext,
	useState,
	useEffect,
	useMemo,
	useRef,
} from '@wordpress/element';
import { __, _x, sprintf } from '@wordpress/i18n';
import { getAccountSections } from './account-sections.mjs';
import {
	decorateAuthUrl,
	getCardConnection,
	getProtectedOwnerStatus,
	withoutClearConfirmation,
	withSkipPricing,
} from './card-state.mjs';
import { createRequestError, getConnectErrorDisplay } from './connect-error.mjs';

const registerConnector =
	connectors.__experimentalRegisterConnector || connectors.registerConnector;
const ConnectorItem = connectors.__experimentalConnectorItem || connectors.ConnectorItem;

const { Button, Modal, Notice, Tooltip } = components;
const HStack = components.__experimentalHStack || components.HStack;
const VStack = components.__experimentalVStack || components.VStack;
const Text = components.__experimentalText || components.Text;

const MODULE_ID = '@automattic/jetpack-connection-connectors';
const CONNECTOR_ID = 'wordpress_com';
// Links such as My Jetpack's "Manage connection" add ?connector=wordpress_com to open the details.
const isLinkedTo =
	new URLSearchParams( window.location.search ).get( 'connector' ) === CONNECTOR_ID;
const dataEl = document.getElementById( `wp-script-module-data-${ MODULE_ID }` );
const data = JSON.parse( dataEl?.textContent ?? '{}' );

// Card-only data. Connection state the package's components also read comes from the store; see useCardConnection().
const apiRoot = data.apiRoot || '';
const apiNonce = data.apiNonce || '';
const redirectUri = data.redirectUri || '';
// Absolute form of redirectUri, for flows that redirect without resolving it against wp-admin.
const connectorsUrl = data.connectorsUrl || undefined;
const connectionOwnerEditUrl = data.connectionOwnerEditUrl || null;
const connectedUsersUrl = data.connectedUsersUrl || '';
const pluginLogos = data.pluginLogos || {};
const siteDetails = data.siteDetails || null;
const isWoaSite = Boolean( data.isWoaSite );
const isVipSite = Boolean( data.isVipSite );
const isManagedPlatformSite = isWoaSite || isVipSite;
const CONNECTOR_LOGO = data.connectorLogoUrl
	? createElement( 'img', { src: data.connectorLogoUrl, alt: '', width: 36, height: 36 } )
	: null;
const ssoStatus = data.ssoStatus ?? null;
const isSafeModeConfirmed = Boolean( data.isSafeModeConfirmed );
const idc = data.idc || null;
// `platform` matches what the Identity Crisis screen sends with the same jetpack_idc_* events.
const idcTrackingProps = idc?.platform ? { platform: idc.platform } : {};
const protectedOwner = data.protectedOwner || null;
const protectedOwnerStatus = getProtectedOwnerStatus( protectedOwner );

/**
 * Connection state for the card, read from the jetpack-connection store.
 *
 * @return {object} Connection state and the values derived from it.
 */
function useCardConnection() {
	const {
		connectionStatus,
		userConnectionData,
		owner: storeOwner,
		plugins,
		isOfflineMode,
		blogId,
		canTakeOwnerSlot,
		canChangeOwner,
		identityCrisis,
	} = useSelect( select => {
		const store = select( CONNECTION_STORE_ID );
		return {
			connectionStatus: store.getConnectionStatus(),
			userConnectionData: store.getUserConnectionData(),
			owner: store.getConnectionOwner(),
			plugins: store.getConnectedPlugins(),
			isOfflineMode: store.getIsOfflineMode(),
			blogId: store.getBlogId() || null,
			// Optional: an older shared connection bundle has no such selector.
			canTakeOwnerSlot: store.getCanTakeOwnerSlot?.(),
			canChangeOwner: store.getCanChangeOwner?.(),
			identityCrisis: store.getIdentityCrisis?.(),
		};
	}, [] );

	return useMemo( () => {
		const connection = getCardConnection(
			{
				connectionStatus,
				userConnectionData,
				owner: storeOwner,
				plugins,
				isOfflineMode,
				blogId,
			},
			{ pluginLogos, ownerEditUrl: connectionOwnerEditUrl }
		);

		return {
			...connection,
			hasJetpackPlugin: includesJetpackPlugin( connection.connectedPlugins ),
			canTakeOwnerSlot,
			canChangeOwner: canChangeOwner ?? null,
			// Checked as a function too: an older shared connection bundle has no such component.
			useNewSafeModeScreen:
				Boolean( identityCrisis?.useNewScreen ) && typeof IdentityCrisis === 'function',
			tracksIdentity: getTracksIdentity( connection.currentUser ),
			subjectNoun: includesWooPlugin( connection.connectedPlugins )
				? _x(
						'store',
						'The thing connected to WordPress.com, in a WooCommerce context.',
						'jetpack-connection'
					)
				: _x( 'site', 'The thing connected to WordPress.com.', 'jetpack-connection' ),
		};
	}, [
		connectionStatus,
		userConnectionData,
		storeOwner,
		plugins,
		isOfflineMode,
		blogId,
		canTakeOwnerSlot,
		canChangeOwner,
		identityCrisis,
	] );
}

const TRACKING_CONTEXT = 'connectors';

// Opens the card's one disconnect dialog, which sits outside the connected layout so the store recording the disconnect cannot unmount it.
const OpenDisconnectDialog = createContext( () => {} );

/**
 * Tracks recording for the card, silent in offline mode where every action is disabled.
 *
 * Every event carries the viewer's `viewer_connection_type` from useCardConnection(). `track` is a no-op when an
 * older shared bundle lacks the helper.
 *
 * @param {object}  connection                      - Values from the caller's useCardConnection().
 * @param {boolean} connection.isOfflineMode        - Whether the site is in offline mode.
 * @param {string}  connection.viewerConnectionType - The viewer's connection: owner, user or site_only.
 * @return {{trackingContext: (string|undefined), track: Function}} Context for the shared dialogs, and a recorder.
 */
function useTracking( { isOfflineMode, viewerConnectionType } ) {
	return useMemo( () => {
		const trackingContext = isOfflineMode ? undefined : TRACKING_CONTEXT;
		const track = ( event, props ) => {
			if ( trackingContext && event && typeof trackConnectionEvent === 'function' ) {
				trackConnectionEvent( event, trackingContext, {
					...props,
					viewer_connection_type: viewerConnectionType,
				} );
			}
		};
		return { trackingContext, track };
	}, [ isOfflineMode, viewerConnectionType ] );
}

/**
 * Make a POST/GET request to a Jetpack REST endpoint with the standard
 * connection headers and error handling.
 *
 * Resolves with the parsed JSON body (or null if there is no body), and
 * throws an Error whose message is the server-provided message — falling
 * back to `fallbackError` — for both non-OK responses and network failures.
 * For a non-OK response, the error's `response` is the parsed body.
 *
 * @param {string} endpoint                - REST path relative to apiRoot.
 * @param {object} [options]               - Request options.
 * @param {string} [options.method]        - HTTP method (default 'GET').
 * @param {object} [options.body]          - JSON body; sets Content-Type when present.
 * @param {string} [options.fallbackError] - Message used when the server provides none.
 * @return {Promise<object|string|null>} Parsed JSON response.
 */
async function apiRequest( endpoint, { method = 'GET', body = null, fallbackError = '' } = {} ) {
	const errorMessage =
		fallbackError || __( 'An error occurred. Please try again.', 'jetpack-connection' );
	const options = { method, headers: { 'X-WP-Nonce': apiNonce } };
	if ( body ) {
		options.headers[ 'Content-Type' ] = 'application/json';
		options.body = JSON.stringify( body );
	}

	let response;
	try {
		response = await window.fetch( apiRoot + endpoint, options );
	} catch {
		throw Object.assign( new Error( errorMessage ), { name: 'FetchNetworkError' } );
	}

	if ( ! response.ok ) {
		const errBody = await response.json().catch( () => null );
		throw createRequestError( errBody, errorMessage, response.status );
	}

	// Some endpoints (e.g. disconnect) return an empty body on success; treat
	// an unparseable body as a successful no-content response rather than a
	// failure.
	return response.json().catch( () => null );
}

/**
 * Start the Jetpack connection flow: register the site (if needed),
 * then redirect to WordPress.com for user authorization.
 *
 * Mirrors the flow in useConnection / handleRegisterSite from
 * the `@automattic/jetpack-connection` JS package.
 *
 * @param {boolean} siteRegistered - Whether the site is already registered.
 * @return {Promise<void>} Resolves after redirect begins.
 */
async function startConnectionFlow( siteRegistered ) {
	if ( siteRegistered ) {
		const params = new URLSearchParams();
		if ( redirectUri ) {
			params.set( 'redirect_uri', redirectUri );
		}
		params.set( 'from', 'jetpack-connector' );
		const qs = params.toString();
		const authData = await apiRequest(
			'jetpack/v4/connection/authorize_url' + ( qs ? '?' + qs : '' ),
			{ fallbackError: __( 'Failed to retrieve authorization URL.', 'jetpack-connection' ) }
		);
		const authorizeUrl = authData?.authorizeUrl || authData;
		if ( typeof authorizeUrl !== 'string' || ! authorizeUrl ) {
			throw Object.assign( new Error( 'No authorization URL received' ), {
				name: 'missing_authorize_url',
			} );
		}
		window.location.href = decorateAuthUrl( authorizeUrl );
		return;
	}

	const body = { from: 'jetpack-connector' };
	if ( redirectUri ) {
		body.redirect_uri = redirectUri;
	}

	const result = await apiRequest( 'jetpack/v4/connection/register', {
		method: 'POST',
		body,
		fallbackError: __( 'Site registration failed.', 'jetpack-connection' ),
	} );

	if ( ! result?.authorizeUrl ) {
		throw Object.assign( new Error( 'No authorization URL received' ), {
			name: 'missing_authorize_url',
		} );
	}

	window.location.href = decorateAuthUrl( result.authorizeUrl );
}

/**
 * After a Safe Mode action, do what the shared Safe Mode screen does by default.
 *
 * @param {object} result - The action's result.
 */
function finishIdentityCrisisAction( result ) {
	// Optional: an older shared connection bundle has no such helper.
	if ( typeof onIdentityCrisisActionSuccess === 'function' ) {
		onIdentityCrisisActionSuccess( result );
		return;
	}
	if ( result.action !== 'confirm-safe-mode' ) {
		return;
	}
	const url = withoutClearConfirmation( window.location.href );
	if ( url === window.location.href ) {
		window.location.reload();
	} else {
		window.location.replace( url );
	}
}

/**
 * Focus an element once #wpwrap no longer has aria-hidden.
 *
 * The blur-before-open pattern on modal triggers and this helper are both
 * workarounds for a Gutenberg bug where aria-hidden is applied to #wpwrap
 * before focus has moved into the modal portal, causing a browser console warning.
 *
 * @see https://github.com/WordPress/gutenberg/issues/41503
 *
 * @param {HTMLElement|null} element - Element to focus.
 */
function focusWhenReady( element ) {
	if ( ! element ) {
		return;
	}
	const wpwrap = document.getElementById( 'wpwrap' );
	if ( ! wpwrap || ! wpwrap.hasAttribute( 'aria-hidden' ) ) {
		element.focus();
		return;
	}
	const observer = new MutationObserver( () => {
		if ( ! wpwrap.hasAttribute( 'aria-hidden' ) ) {
			observer.disconnect();
			element.focus();
		}
	} );
	observer.observe( wpwrap, { attributes: true, attributeFilter: [ 'aria-hidden' ] } );
}

/* ── Small presentational components ────────────────────────────── */

/**
 * Inline error notice with an optional dismiss button.
 *
 * @param {object}        props           - Component props.
 * @param {*}             props.message   - Error message.
 * @param {*}             props.detail    - Optional second line, such as the underlying cURL error.
 * @param {Function|null} props.onDismiss - Callback to clear the error; omit for non-dismissible.
 * @return {object} React element.
 */
function ErrorNotice( { message, detail = null, onDismiss = null } ) {
	return createElement(
		Notice,
		{
			status: 'error',
			isDismissible: Boolean( onDismiss ),
			onRemove: onDismiss || undefined,
			className: 'jetpack-connector__notice',
		},
		message,
		detail ? createElement( 'p', { className: 'jetpack-connector__notice-detail' }, detail ) : null
	);
}

/**
 * Notice explaining that connection management is disabled while the
 * site is in Jetpack's offline mode.
 *
 * @return {object} React element.
 */
function OfflineNotice() {
	const message = createInterpolateElement(
		__(
			'Your site is in <link>Offline Mode</link>, so connecting and disconnecting are disabled.',
			'jetpack-connection'
		),
		{
			link: createElement( 'a', {
				href: 'https://jetpack.com/support/offline-mode/',
				target: '_blank',
				rel: 'noopener noreferrer',
			} ),
		}
	);

	return createElement(
		Notice,
		{
			status: 'warning',
			isDismissible: false,
			className: 'jetpack-connector__notice',
		},
		message
	);
}

/**
 * Status badge with a BEM modifier for different connection states.
 *
 * @param {object} props          - Component props.
 * @param {string} props.label    - Badge text.
 * @param {string} props.modifier - BEM modifier suffix (e.g. 'connected', 'site-connected').
 * @return {object} React element.
 */
function StatusBadge( { label, modifier = 'connected' } ) {
	const cls = 'jetpack-connector__status-badge jetpack-connector__status-badge--' + modifier;
	return createElement( 'span', { className: cls }, label );
}

/**
 * A labelled user row with avatar, display name, and login.
 *
 * @param {object}            props            - Component props.
 * @param {string}            props.title      - Section heading (uppercase label).
 * @param {object|null}       props.user       - User data object with displayName, login, avatar, and an optional editUrl.
 * @param {string|false|null} props.subtitle   - Override for the default login/email line. Pass false to hide entirely.
 * @param {object|null}       props.actionSlot - Optional element rendered at the end of the user row.
 * @param {boolean}           props.showShield - Whether to show the protected-owner shield beside the title.
 * @return {object|null} React element or null.
 */
function UserSection( { title, user, subtitle = null, actionSlot = null, showShield = false } ) {
	if ( ! user ) {
		return null;
	}

	const defaultSubtitle = user.email ? user.login + ' (' + user.email + ')' : user.login;
	const showSubtitle = subtitle !== false;

	return createElement(
		VStack,
		{ spacing: 3, className: 'jetpack-connector__section' },
		createElement( SectionHeading, { title, showShield } ),
		createElement(
			HStack,
			null,
			createElement(
				HStack,
				{ spacing: 3, expanded: false, alignment: 'center' },
				user.avatar
					? createElement( 'img', {
							src: user.avatar,
							alt: '',
							width: 36,
							height: 36,
							className: 'jetpack-connector__owner-avatar',
						} )
					: null,
				createElement(
					VStack,
					{ spacing: 0 },
					user.editUrl
						? createElement(
								'a',
								{
									href: user.editUrl,
									className: 'jetpack-connector__user-link',
								},
								createElement( Text, { weight: 600, size: 13 }, user.displayName )
							)
						: createElement( Text, { weight: 600, size: 13 }, user.displayName ),
					showSubtitle
						? createElement( Text, { variant: 'muted', size: 12 }, subtitle || defaultSubtitle )
						: null
				)
			),
			actionSlot
		)
	);
}

/**
 * Connected plugins section displayed in the expanded card.
 *
 * @return {object|null} React element or null.
 */
function ConnectedPluginsSection() {
	const { connectedPlugins } = useCardConnection();

	if ( ! connectedPlugins.length ) {
		return null;
	}

	return createElement(
		VStack,
		{ spacing: 3, className: 'jetpack-connector__section' },
		createElement(
			Text,
			{
				variant: 'muted',
				size: 11,
				upperCase: true,
				weight: 500,
			},
			__( 'Connected plugins', 'jetpack-connection' )
		),
		createElement(
			HStack,
			{ spacing: 4, wrap: true, justify: 'flex-start' },
			...connectedPlugins.map( plugin =>
				createElement(
					HStack,
					{ key: plugin.slug, spacing: 2, expanded: false, alignment: 'center' },
					plugin.logoUrl
						? createElement( 'img', {
								src: plugin.logoUrl,
								alt: '',
								className: 'jetpack-connector__plugin-icon',
							} )
						: createElement( 'span', {
								className:
									'dashicons dashicons-admin-plugins jetpack-connector__plugin-icon jetpack-connector__plugin-icon--fallback',
							} ),
					createElement( Text, { size: 13 }, plugin.name )
				)
			)
		)
	);
}

/**
 * Uppercase section label, with an optional protected-owner shield.
 *
 * @param {object}  props            - Component props.
 * @param {string}  props.title      - Section heading.
 * @param {boolean} props.showShield - Whether to show the protected-owner shield.
 * @return {object} React element.
 */
function SectionHeading( { title, showShield = false } ) {
	const label = createElement(
		Text,
		{
			variant: 'muted',
			size: 11,
			upperCase: true,
			weight: 500,
		},
		title
	);

	if ( ! showShield ) {
		return label;
	}

	return createElement(
		HStack,
		{ spacing: 1, expanded: false, alignment: 'center', justify: 'flex-start' },
		label,
		createElement( ProtectedOwnerShield )
	);
}

/**
 * Shield shown beside the Connection owner title while a protected owner is requested or stored.
 *
 * Nothing is locked until an anchor exists, so a requested owner gets its own wording.
 *
 * @return {object} React element.
 */
function ProtectedOwnerShield() {
	// Shared with the confirmation dialog, so the badge and the dialog describe one lock.
	const { lockedNotice, pendingLockNotice } = getProtectedOwnerConfirmationCopy();
	const notice = protectedOwnerStatus.anchored ? lockedNotice : pendingLockNotice;
	const icon = createElement( 'span', {
		className: 'dashicons dashicons-shield jetpack-connector__protected-owner-shield',
		role: 'img',
		tabIndex: 0,
		'aria-label': notice,
	} );

	if ( ! Tooltip ) {
		return createElement( 'span', { title: notice }, icon );
	}

	return createElement( Tooltip, { text: notice }, icon );
}

/**
 * Title for the viewing admin's own account row.
 *
 * @param {object} user - Current user data, including isOwner.
 * @return {string} Section title.
 */
function connectedAccountTitle( user ) {
	if ( ! user.isOwner ) {
		return __( 'Connected as', 'jetpack-connection' );
	}

	if ( protectedOwnerStatus.isPending ) {
		return __( 'Connection owner — unconfirmed', 'jetpack-connection' );
	}

	return __( 'Connected as owner', 'jetpack-connection' );
}

/**
 * Support link for the protected-owner recovery copy.
 *
 * @return {object} React element for createInterpolateElement's `support` tag.
 */
function supportLink() {
	return createElement( 'a', {
		href: 'https://jetpack.com/redirect/?source=jetpack-support',
		target: '_blank',
		rel: 'noopener noreferrer',
	} );
}

/**
 * Whether the viewer can give up this site's protected ownership.
 *
 * @param {object|null} viewer - The viewer's row data from useCardConnection().
 * @return {boolean} True when the release row should be shown.
 */
function canReleaseProtectedOwner( viewer ) {
	// Holding the connection too, which is the gate the release endpoint applies: a settled site
	// has the anchored owner there, and a shared binding alone would earn a 403.
	return protectedOwnerStatus.canRelease && Boolean( viewer?.isOwner );
}

/**
 * Release-ownership row, shown under the confirmed owner's own account.
 *
 * @param {object}  props        - Component props.
 * @param {boolean} props.isBusy - Whether another account action is in progress (disables the link).
 * @return {object} React element.
 */
function ReleaseOwnershipSection( { isBusy = false } ) {
	const [ isReleaseOpen, setIsReleaseOpen ] = useState( false );
	const { isOfflineMode, subjectNoun, viewerConnectionType } = useCardConnection();
	const { trackingContext, track } = useTracking( { isOfflineMode, viewerConnectionType } );

	return createElement(
		VStack,
		{ spacing: 3, className: 'jetpack-connector__section' },
		createElement(
			Button,
			{
				variant: 'link',
				className: 'jetpack-connector__inline-action',
				disabled: isBusy || isOfflineMode,
				onClick: () => {
					track( CONNECTION_EVENTS?.cardActionClick, { action: 'release_protected_owner' } );
					setIsReleaseOpen( true );
				},
			},
			__( 'Release ownership', 'jetpack-connection' )
		),
		isReleaseOpen && ProtectedOwnerRelease
			? createElement( ProtectedOwnerRelease, {
					isOpen: true,
					apiRoot,
					apiNonce,
					subject: subjectNoun,
					trackingContext,
					onClose: () => setIsReleaseOpen( false ),
					onReleased: () => window.location.reload(),
				} )
			: null
	);
}

/**
 * Protected-owner slot.
 *
 * @return {object} React element.
 */
function ProtectedOwnerSection() {
	const [ isConfirmOpen, setIsConfirmOpen ] = useState( false );
	const { subjectNoun, isOfflineMode, viewerConnectionType } = useCardConnection();
	const { trackingContext, track } = useTracking( { isOfflineMode, viewerConnectionType } );
	const kind = protectedOwnerStatus.slot;
	let title;
	let body;

	if ( kind === 'reconnect' ) {
		title = __( 'Restore ownership', 'jetpack-connection' );

		// The owner's own token is what could not be read, so the viewer who holds the
		// anchored identity is asked to reconnect rather than to connect a second account.
		const text = protectedOwner.viewerIsConfirmedOwner
			? __(
					'Reconnect your account to restore ownership, or <support>contact support</support>.',
					'jetpack-connection'
				)
			: __(
					'The confirmed owner account could not be read. Reconnecting it restores ownership, or <support>contact support</support>.',
					'jetpack-connection'
				);

		body = createElement(
			Text,
			{ size: 13 },
			createInterpolateElement( text, { support: supportLink() } )
		);
	} else if ( kind === 'other-owner' ) {
		title = __( 'Restore ownership', 'jetpack-connection' );
		body = createElement(
			Text,
			{ size: 13 },
			createInterpolateElement(
				sprintf(
					// translators: %s: "site" or "store".
					__(
						'The confirmed %s owner needs to connect their account, or <support>contact support</support>.',
						'jetpack-connection'
					),
					subjectNoun
				),
				{ support: supportLink() }
			)
		);
	} else if ( kind === 'connect' ) {
		title = __( 'Confirm ownership', 'jetpack-connection' );
		body = createElement(
			Text,
			{ size: 13 },
			sprintf(
				// translators: %s: "site" or "store".
				__(
					'Connect your account before you can confirm you are the %s owner.',
					'jetpack-connection'
				),
				subjectNoun
			)
		);
	} else {
		title = __( 'Confirm ownership', 'jetpack-connection' );

		const requestedBy = sprintf(
			// translators: %s: "site" or "store".
			__( 'a plugin on this %s', 'jetpack-connection' ),
			subjectNoun
		);

		body = createElement(
			VStack,
			{ spacing: 2 },
			createElement(
				Button,
				{
					variant: 'link',
					className: 'jetpack-connector__inline-action',
					onClick: () => {
						track( CONNECTION_EVENTS?.cardActionClick, { action: 'confirm_protected_owner' } );
						setIsConfirmOpen( true );
					},
				},
				sprintf(
					// translators: %s: "site" or "store".
					__( 'Confirm you are the %s owner.', 'jetpack-connection' ),
					subjectNoun
				)
			),
			createElement(
				Text,
				{ variant: 'muted', size: 12 },
				sprintf(
					// translators: %1$s: who asked for a protected owner. %2$s: "site" or "store".
					__(
						'Confirming ownership is requested by %1$s, so important features stay tied to one account. Until an owner is confirmed, some features stay locked and the account that connected this %2$s is shown as the unconfirmed owner. Ownership can be transferred later.',
						'jetpack-connection'
					),
					requestedBy,
					subjectNoun
				)
			)
		);
	}

	return createElement(
		VStack,
		{ spacing: 3, className: 'jetpack-connector__section' },
		createElement( SectionHeading, { title, showShield: true } ),
		body,
		isConfirmOpen && ProtectedOwnerConfirmation
			? createElement( ProtectedOwnerConfirmation, {
					isOpen: true,
					apiRoot,
					apiNonce,
					subject: subjectNoun,
					trackingContext,
					onClose: () => setIsConfirmOpen( false ),
					onConfirmed: () => window.location.reload(),
				} )
			: null
	);
}

/**
 * Prompt shown to admins whose user account is not yet linked.
 *
 * @param {object}   props              - Component props.
 * @param {Function} props.onConnect    - Callback to start the authorization flow.
 * @param {boolean}  props.isConnecting - Whether a connection attempt is in progress.
 * @param {object}   props.buttonRef    - Ref to the connect button.
 * @return {object} React element.
 */
function ConnectPrompt( { onConnect, isConnecting, buttonRef } ) {
	const { isRegistered, isConnected, isOfflineMode, owner, currentUser, canTakeOwnerSlot } =
		useCardConnection();
	const promptKind = getUserConnectKind( {
		isRegistered,
		hasConnectedOwner: isConnected,
		owner,
		currentUserId: currentUser?.id,
		canTakeOwnerSlot,
	} );
	const isReconnectingOwner = 'reconnect-owner' === promptKind;
	const promptText = getUserConnectMessage( promptKind );

	let buttonText = __(
		'Connect account',
		'jetpack-connection',
		/* dummy arg to avoid bad minification */ 0
	);
	if ( isConnecting ) {
		buttonText = __( 'Connecting…', 'jetpack-connection' );
	} else if ( isReconnectingOwner ) {
		buttonText = __( 'Reconnect account', 'jetpack-connection' );
	}

	return createElement(
		HStack,
		{ spacing: 3, className: 'jetpack-connector__section' },
		createElement(
			'div',
			{ className: 'jetpack-connector__connect-prompt-text' },
			createElement( Text, { size: 13 }, promptText )
		),
		createElement(
			Button,
			{
				ref: buttonRef,
				variant: 'secondary',
				size: 'small',
				onClick: onConnect,
				isBusy: isConnecting,
				disabled: isConnecting || isOfflineMode,
				className: 'jetpack-connector__inline-action',
			},
			buttonText
		)
	);
}

/* ── Modal components ───────────────────────────────────────────── */

/**
 * Destructive confirmation dialog (disconnect site or unlink owner).
 *
 * @param {object}   props           - Component props.
 * @param {string}   props.title     - Modal heading.
 * @param {string}   props.message   - Body text explaining consequences.
 * @param {Function} props.onConfirm - Called when the user confirms.
 * @param {Function} props.onCancel  - Called when the user cancels or closes.
 * @return {object} React element.
 */
function ConfirmationModal( { title, message, onConfirm, onCancel } ) {
	return createElement(
		Modal,
		{
			title,
			onRequestClose: onCancel,
			size: 'small',
			role: 'alertdialog',
			className: 'jetpack-connector__confirm-modal',
		},
		createElement(
			VStack,
			{ spacing: 5 },
			createElement( Text, { size: 13 }, message ),
			createElement(
				HStack,
				{ spacing: 3, justify: 'flex-end' },
				createElement(
					Button,
					{ variant: 'tertiary', size: 'compact', onClick: onCancel, autoFocus: true },
					__( 'Cancel', 'jetpack-connection' )
				),
				createElement(
					Button,
					{
						variant: 'primary',
						isDestructive: true,
						size: 'compact',
						onClick: onConfirm,
					},
					__( 'Disconnect', 'jetpack-connection' )
				)
			)
		)
	);
}

/**
 * Modal hosting the ownership transfer flow.
 *
 * The shared component carries the choose → confirm → done flow and its own actions, so the
 * card supplies only the modal, its heading and the way out.
 *
 * @param {object}   props               - Component props.
 * @param {Function} props.onClose       - Called when the modal is dismissed.
 * @param {Function} props.onTransferred - Called once WordPress.com has accepted the new owner.
 * @return {object} React element.
 */
function TransferOwnershipModal( { onClose, onTransferred } ) {
	const [ isTransferring, setIsTransferring ] = useState( false );
	const { trackingContext } = useTracking( useCardConnection() );

	return createElement(
		Modal,
		{
			title: __( 'Transfer connection ownership', 'jetpack-connection' ),
			onRequestClose: onClose,
			size: 'small',
			className: 'jetpack-connector__transfer-modal',
			focusOnMount: 'firstElement',
			// A transfer cannot be undone halfway, so every way out is held shut while it runs.
			isDismissible: ! isTransferring,
			shouldCloseOnClickOutside: ! isTransferring,
			shouldCloseOnEsc: ! isTransferring,
		},
		createElement( TransferConnectionOwnership, {
			apiRoot,
			apiNonce,
			onBusyChange: setIsTransferring,
			onTransferred,
			trackingContext,
		} )
	);
}

/**
 * Read-only modal showing blog ID, site URL, home URL, and SSO status.
 *
 * @param {object}   props         - Component props.
 * @param {Function} props.onClose - Called when the modal is dismissed.
 * @return {object} React element.
 */
function SiteDetailsModal( { onClose } ) {
	const { blogId } = useCardConnection();
	const row = ( label, value ) => [
		createElement(
			Text,
			{ key: label, variant: 'muted', size: 12, className: 'jetpack-connector__details-label' },
			label
		),
		createElement(
			Text,
			{ key: label + '-value', size: 13, className: 'jetpack-connector__details-value' },
			value
		),
	];

	return createElement(
		Modal,
		{
			className: 'jetpack-connector__modal',
			title: __( 'Connection details', 'jetpack-connection' ),
			onRequestClose: onClose,
			size: 'small',
			focusOnMount: 'firstElement',
		},
		createElement(
			'div',
			{ className: 'jetpack-connector__details-modal' },
			...row( __( 'Blog ID', 'jetpack-connection' ), String( blogId ?? '' ) ),
			...row( __( 'Site URL', 'jetpack-connection' ), siteDetails.siteUrl ),
			...row( __( 'Home URL', 'jetpack-connection' ), siteDetails.homeUrl ),
			...( ssoStatus !== null
				? row(
						__( 'WordPress.com login (SSO)', 'jetpack-connection' ),
						ssoStatus
							? __( 'Enabled', 'jetpack-connection' )
							: __(
									'Not enabled',
									'jetpack-connection',
									/* dummy arg to avoid bad minification */ 0
								)
					)
				: [] )
		)
	);
}

/* ── Identity crisis (Safe Mode) panel ──────────────────────────── */

/**
 * POST to an identity-crisis REST endpoint.
 *
 * @param {string} action - Endpoint suffix (e.g. 'migrate', 'start-fresh', 'confirm-safe-mode').
 * @param {object} [body] - Optional JSON body.
 * @return {Promise<object|string>} Parsed JSON response.
 */
async function postIdcAction( action, body = null ) {
	return apiRequest( 'jetpack/v4/identity-crisis/' + action, { method: 'POST', body } );
}

/**
 * A single identity-crisis resolution option (title, description, action button).
 *
 * @param {object}   props             - Component props.
 * @param {string}   props.title       - Option heading.
 * @param {object}   props.description - Body element/text describing the option.
 * @param {string}   props.buttonLabel - Action button label.
 * @param {string}   props.busyLabel   - Action button label while busy.
 * @param {boolean}  props.isBusy      - Whether this action is in progress.
 * @param {boolean}  props.disabled    - Whether the button is disabled.
 * @param {Function} props.onClick     - Action callback.
 * @param {boolean}  props.isPrimary   - Whether to render a primary (vs secondary) button.
 * @return {object} React element.
 */
function IDCOption( {
	title,
	description,
	buttonLabel,
	busyLabel,
	isBusy,
	disabled,
	onClick,
	isPrimary,
} ) {
	return createElement(
		VStack,
		{ spacing: 2, className: 'jetpack-connector__idc-option' },
		createElement( Text, { weight: 600, size: 13 }, title ),
		createElement( Text, { variant: 'muted', size: 12 }, description ),
		createElement(
			Button,
			{
				variant: isPrimary ? 'primary' : 'secondary',
				size: 'compact',
				isBusy,
				disabled,
				onClick,
				className: 'jetpack-connector__inline-action',
			},
			isBusy ? busyLabel : buttonLabel
		)
	);
}

/**
 * Identity crisis (Safe Mode) resolution panel.
 *
 * Replaces the standard expanded details when the site URL recorded with
 * WordPress.com no longer matches the current site URL. Offers the same
 * resolutions as the standard Jetpack IDC screen (migrate the connection,
 * create a fresh connection, stay in Safe Mode) via the identity-crisis REST
 * endpoints, and adds a Disconnect site option.
 *
 * @return {object} React element.
 */
function IDCPanel() {
	const [ busyAction, setBusyAction ] = useState( null );
	const [ isMigrated, setIsMigrated ] = useState( false );
	const [ error, setError ] = useState( null );
	const [ pendingConfirm, setPendingConfirm ] = useState( null );
	const [ showWhy, setShowWhy ] = useState( false );
	const { hasJetpackPlugin, subjectNoun, isOfflineMode, viewerConnectionType } =
		useCardConnection();
	const { track, trackingContext } = useTracking( { isOfflineMode, viewerConnectionType } );
	const { disconnectSite } = useDispatch( CONNECTION_STORE_ID );
	// Also bumps the `jetpack-idc` MC stat the Identity Crisis screen bumps, when the site allows tracking.
	const trackIdc = ( event, stat ) => {
		track( event, idcTrackingProps );
		if ( stat && trackingContext && idc?.bumpStats && typeof bumpConnectionStat === 'function' ) {
			bumpConnectionStat( 'jetpack-idc', stat );
		}
	};

	const handleMigrate = async () => {
		trackIdc( 'jetpack_idc_migrate', 'migrate' );
		setBusyAction( 'migrate' );
		setError( null );
		try {
			await postIdcAction( 'migrate' );
			setIsMigrated( true );
		} catch ( err ) {
			setError(
				err?.message ||
					sprintf(
						// translators: %s: "site" or "store".
						__( 'Failed to update the %s address. Please try again.', 'jetpack-connection' ),
						subjectNoun
					)
			);
		} finally {
			setBusyAction( null );
		}
	};

	const handleStartFresh = async () => {
		trackIdc( 'jetpack_idc_start_fresh', 'start-fresh' );
		setBusyAction( 'start-fresh' );
		setError( null );
		try {
			const body = redirectUri ? { redirect_uri: redirectUri } : null;
			const result = await postIdcAction( 'start-fresh', body );
			const url = typeof result === 'string' ? result : result?.authorizeUrl || result?.url;
			if ( typeof url !== 'string' || ! url ) {
				throw new Error( __( 'No connection URL received.', 'jetpack-connection' ) );
			}
			window.location.href = decorateAuthUrl( url );
		} catch ( err ) {
			setError(
				err?.message ||
					__( 'Failed to create a fresh connection. Please try again.', 'jetpack-connection' )
			);
			setBusyAction( null );
		}
	};

	const handleStaySafe = async () => {
		trackIdc( 'jetpack_idc_confirm_safe_mode', 'confirm-safe-mode' );
		setBusyAction( 'safe-mode' );
		setError( null );
		try {
			await postIdcAction( 'confirm-safe-mode' );
		} catch ( err ) {
			if ( err?.response?.code !== 'confirm_safe_mode_not_in_safe_mode' ) {
				setError(
					err?.message ||
						__( 'Failed to confirm Safe Mode. Please try again.', 'jetpack-connection' )
				);
				setBusyAction( null );
				return;
			}
		}
		// Not a bare reload: the admin bar link's arguments would clear the confirmation again.
		finishIdentityCrisisAction( { action: 'confirm-safe-mode' } );
	};

	// During an identity crisis this only clears the local tokens: the Identity_Crisis filter
	// blocks the remote deregister call, so the original site keeps its registration.
	const executeDisconnect = async () => {
		trackIdc( 'jetpack_idc_disconnect_site' );
		setPendingConfirm( null );
		setBusyAction( 'disconnect' );
		setError( null );
		try {
			// Optional: an older shared connection bundle has no such action.
			await ( disconnectSite?.() ??
				apiRequest( 'jetpack/v4/connection', { method: 'POST', body: { isActive: false } } ) );
			window.location.reload();
		} catch ( err ) {
			// Not err.message: the store's API client appends the HTTP status to it.
			setError(
				err?.response?.message ||
					sprintf(
						// translators: %s: "site" or "store".
						__( 'Failed to disconnect the %s. Please try again.', 'jetpack-connection' ),
						subjectNoun
					)
			);
			setBusyAction( null );
		}
	};

	const handleDisconnect = () => {
		track( CONNECTION_EVENTS?.cardActionClick, { action: 'safe_mode_disconnect_site' } );
		setPendingConfirm( {
			title: sprintf(
				// translators: %s: "site" or "store".
				__( 'Disconnect this %s', 'jetpack-connection' ),
				subjectNoun
			),
			message: sprintf(
				// translators: %1$s: "site" or "store".
				__(
					'This clears the stale connection that triggered Safe Mode, so this %1$s stops being mistaken for another. Only this %1$s is affected — the original %1$s keeps its registration and data.',
					'jetpack-connection'
				),
				subjectNoun
			),
			onConfirm: executeDisconnect,
		} );
	};

	if ( isMigrated ) {
		return createElement(
			VStack,
			{ spacing: 4, className: 'jetpack-connector__idc-panel' },
			createElement(
				Text,
				{ weight: 600, size: 14 },
				__( 'Address updated', 'jetpack-connection' )
			),
			createElement(
				Text,
				{ variant: 'muted', size: 13 },
				sprintf(
					// translators: %s: "site" or "store".
					__( 'WordPress.com now recognizes this %s at its new address.', 'jetpack-connection' ),
					subjectNoun
				)
			),
			createElement(
				Button,
				{
					variant: 'primary',
					size: 'compact',
					onClick: () => window.location.reload(),
					className: 'jetpack-connector__inline-action',
				},
				__( 'Got it, thanks', 'jetpack-connection' )
			)
		);
	}

	const currentUrl = idc?.currentUrl || ( siteDetails ? siteDetails.homeUrl : '' );
	const wpcomUrl = idc?.wpcomHomeUrl || '';
	const isDevelopmentSite = Boolean( idc?.isDevelopmentSite );
	const possibleDynamicSiteUrl = Boolean( idc?.possibleDynamicSiteUrlDetected );

	// Build a fresh <strong> element for a URL on each call so the same React
	// element is never reused across parents.
	const urlEl = ( url, fallback ) =>
		url
			? createElement( 'strong', { title: url }, url )
			: createElement( 'strong', null, fallback );

	const introText = hasJetpackPlugin
		? // translators: %s: "site" or "store".
			__(
				'This %s is registered with WordPress.com at <wpcom />, but now loads at <current />. Features that sync with WordPress.com — like Stats and Backups — are paused in Safe Mode until you resolve this.',
				'jetpack-connection'
			)
		: // translators: %s: "site" or "store".
			__(
				'This %s is registered with WordPress.com at <wpcom />, but now loads at <current />. Features that sync with WordPress.com are paused in Safe Mode until you resolve this.',
				'jetpack-connection',
				/* dummy arg to avoid bad minification */ 0
			);

	const intro = createInterpolateElement( sprintf( introText, subjectNoun ), {
		wpcom: urlEl( wpcomUrl, __( 'its original address', 'jetpack-connection' ) ),
		current: urlEl( currentUrl, __( 'this address', 'jetpack-connection' ) ),
	} );

	const whyExplanation = createElement(
		VStack,
		{ spacing: 2, className: 'jetpack-connector__idc-why' },
		createElement(
			Text,
			{ size: 12, variant: 'muted' },
			__( 'This can happen when:', 'jetpack-connection' )
		),
		createElement(
			'ul',
			{ className: 'jetpack-connector__idc-why-list' },
			createElement(
				'li',
				null,
				sprintf(
					// translators: %s: "site" or "store".
					__( "You changed your %s's address.", 'jetpack-connection' ),
					subjectNoun
				)
			),
			createElement(
				'li',
				null,
				sprintf(
					// translators: %s: "site" or "store".
					__( 'Your %s is reachable at more than one address.', 'jetpack-connection' ),
					subjectNoun
				)
			),
			createElement(
				'li',
				null,
				__(
					'You restored or copied a database from another site that was already registered with WordPress.com.',
					'jetpack-connection'
				)
			)
		)
	);

	const migrateOption = createElement( IDCOption, {
		key: 'migrate',
		title: sprintf(
			// translators: %s: "site" or "store".
			__( 'Same %s, new address', 'jetpack-connection' ),
			subjectNoun
		),
		description: __(
			'Update the address WordPress.com has on file. Your connection, history, and data stay the same.',
			'jetpack-connection'
		),
		buttonLabel: __( 'Update address', 'jetpack-connection' ),
		busyLabel: __( 'Updating…', 'jetpack-connection' ),
		isBusy: busyAction === 'migrate',
		disabled: Boolean( busyAction ),
		onClick: handleMigrate,
		isPrimary: true,
	} );

	const freshOption = createElement( IDCOption, {
		key: 'fresh',
		title: sprintf(
			// translators: %s: "site" or "store".
			__( 'A different %s', 'jetpack-connection' ),
			subjectNoun
		),
		description: sprintf(
			// translators: %1$s: "site" or "store" (repeated).
			__(
				'This is a different %1$s from the one registered with WordPress.com. Give it its own connection — restoring its previous one if it had it, or starting fresh. The original %1$s is unaffected.',
				'jetpack-connection'
			),
			subjectNoun
		),
		buttonLabel: __( 'Connect separately', 'jetpack-connection' ),
		busyLabel: __( 'Connecting…', 'jetpack-connection' ),
		isBusy: busyAction === 'start-fresh',
		disabled: Boolean( busyAction ),
		onClick: handleStartFresh,
		isPrimary: true,
	} );

	// Development/staging sites are most often intentional clones, so migrating
	// (which would reassign the production site's ID and data to this copy) is
	// not offered — only a fresh connection, matching the Jetpack IDC screen
	// (ScreenMain in @automattic/jetpack-idc).
	const options = isDevelopmentSite ? [ freshOption ] : [ migrateOption, freshOption ];

	return createElement(
		VStack,
		{ spacing: 5, className: 'jetpack-connector__idc-panel' },
		createElement(
			Text,
			{ weight: 600, size: 14 },
			sprintf(
				// translators: %s: "site" or "store".
				__( 'Your %s address has changed', 'jetpack-connection' ),
				subjectNoun
			)
		),
		createElement( Text, { size: 13 }, intro ),
		// Collapsible "Show more details?" explanation keeps the panel compact
		// while making the likely causes available to anyone who wants them.
		createElement(
			Button,
			{
				variant: 'link',
				onClick: () => setShowWhy( value => ! value ),
				'aria-expanded': showWhy,
				'aria-controls': 'jetpack-connector-idc-why',
				className: 'jetpack-connector__idc-why-toggle',
			},
			__( 'Show more details?', 'jetpack-connection' )
		),
		// Wrap in a plain element so the `hidden` attribute actually hides the
		// region: VStack renders `display: flex`, which would override `hidden`.
		// The wrapper stays in the DOM so the toggle's aria-controls is always valid.
		createElement( 'div', { id: 'jetpack-connector-idc-why', hidden: ! showWhy }, whyExplanation ),
		// A dynamic site URL in wp-config.php can keep re-triggering Safe Mode,
		// so resolving the crisis won't stick until it's made static.
		possibleDynamicSiteUrl
			? createElement(
					Notice,
					{
						status: 'warning',
						isDismissible: false,
						className: 'jetpack-connector__notice',
					},
					createInterpolateElement(
						__(
							'Your <code>wp-config.php</code> may set the site URL dynamically, which can keep re-triggering Safe Mode. <link>Learn how to set a static site URL.</link>',
							'jetpack-connection'
						),
						{
							code: createElement( 'code' ),
							link: createElement( 'a', {
								href: 'https://jetpack.com/redirect/?source=jetpack-idcscreen-dynamic-site-urls',
								target: '_blank',
								rel: 'noopener noreferrer',
							} ),
						}
					)
				)
			: null,
		error
			? createElement( ErrorNotice, { message: error, onDismiss: () => setError( null ) } )
			: null,
		createElement(
			Text,
			{ weight: 600, size: 14, className: 'jetpack-connector__idc-choose' },
			__( 'Choose the option below that matches your situation', 'jetpack-connection' )
		),
		createElement(
			HStack,
			{ spacing: 4, alignment: 'top', className: 'jetpack-connector__idc-options' },
			...options
		),
		createElement( 'hr', { className: 'jetpack-connector__divider' } ),
		createElement(
			HStack,
			{ spacing: 3, alignment: 'center', className: 'jetpack-connector__idc-footer' },
			isSafeModeConfirmed
				? createElement(
						Text,
						{ variant: 'muted', size: 12 },
						__(
							'In Safe Mode. Features stay paused until you choose an option above.',
							'jetpack-connection'
						)
					)
				: createElement(
						'span',
						{ className: 'jetpack-connector__idc-safe-mode-group' },
						createElement(
							Button,
							{
								// No isBusy here: the striped "busy" background looks
								// odd on a link-style button, so the "Saving…" label
								// plus the disabled state convey progress instead.
								variant: 'link',
								disabled: Boolean( busyAction ),
								onClick: handleStaySafe,
								className: 'jetpack-connector__idc-safe-mode-link',
							},
							busyAction === 'safe-mode'
								? __( 'Saving…', 'jetpack-connection' )
								: __(
										'Not sure? Stay in Safe Mode',
										'jetpack-connection',
										/* dummy arg to avoid bad minification */ 0
									)
						),
						createElement(
							Text,
							{ variant: 'muted', size: 13 },
							createInterpolateElement( __( 'or <link>learn more</link>', 'jetpack-connection' ), {
								link: createElement( 'a', {
									href: 'https://jetpack.com/redirect/?source=jetpack-support-safe-mode',
									target: '_blank',
									rel: 'noopener noreferrer',
								} ),
							} )
						)
					),
			isManagedPlatformSite
				? null
				: createElement(
						Button,
						{
							variant: 'secondary',
							isDestructive: true,
							size: 'compact',
							isBusy: busyAction === 'disconnect',
							disabled: Boolean( busyAction ),
							onClick: handleDisconnect,
							className: 'jetpack-connector__disconnect-site',
						},
						__( 'Disconnect site', 'jetpack-connection' )
					)
		),
		pendingConfirm
			? createElement( ConfirmationModal, {
					title: pendingConfirm.title,
					message: pendingConfirm.message,
					onConfirm: pendingConfirm.onConfirm,
					onCancel: () => setPendingConfirm( null ),
				} )
			: null
	);
}

/**
 * The Disconnect site button, which opens the card's disconnect dialog.
 *
 * @param {object}  props            - Component props.
 * @param {boolean} props.isSafeMode - On the Safe Mode screen, where Disconnect records Safe Mode's events.
 * @return {object} React element.
 */
function DisconnectSite( { isSafeMode = false } ) {
	const { isOfflineMode, viewerConnectionType } = useCardConnection();
	const { track } = useTracking( { isOfflineMode, viewerConnectionType } );
	const buttonRef = useRef( null );
	const openDisconnectDialog = useContext( OpenDisconnectDialog );

	return createElement(
		Button,
		{
			ref: buttonRef,
			variant: 'secondary',
			isDestructive: true,
			size: 'compact',
			disabled: isOfflineMode,
			onClick: () => {
				track( CONNECTION_EVENTS?.cardActionClick, {
					action: isSafeMode ? 'safe_mode_disconnect_site' : 'disconnect_site',
				} );
				openDisconnectDialog( { isSafeMode, returnFocusTo: buttonRef } );
			},
			className: 'jetpack-connector__disconnect-site',
		},
		__( 'Disconnect site', 'jetpack-connection' )
	);
}

/**
 * The site disconnect dialog, opened from either Disconnect site button.
 *
 * @param {object}   props                  - Component props.
 * @param {boolean}  props.isSafeMode       - Opened from the Safe Mode screen, so its success records Safe Mode's event.
 * @param {object}   props.connectedUser    - The viewer's Tracks identity when the dialog opened.
 * @param {Array}    props.connectedPlugins - The connected plugins when the dialog opened.
 * @param {Function} props.onDisconnected   - Called once the site is disconnected and the dialog is left.
 * @param {Function} props.onClose          - Called when the dialog closes.
 * @return {object} React element.
 */
function SiteDisconnectDialog( {
	isSafeMode,
	connectedUser,
	connectedPlugins,
	onDisconnected,
	onClose,
} ) {
	return createElement( DisconnectDialog, {
		apiRoot,
		apiNonce,
		connectedPlugins,
		// No connectedSiteId: without it the dialog skips the disconnect survey.
		connectedUser,
		context: TRACKING_CONTEXT,
		isOpen: true,
		// The dialog disconnects on its first step, and calls this only when it is left.
		onDisconnected: () => {
			if ( isSafeMode && typeof trackIdentityCrisisEvent === 'function' ) {
				trackIdentityCrisisEvent( CONNECTION_EVENTS.idcDisconnectSite, TRACKING_CONTEXT, {
					use_beacon: true,
				} );
			}
			onDisconnected();
		},
		onClose,
	} );
}

/**
 * The new Safe Mode screen, behind the `connection-idc-screen` flag. It replaces IDCPanel and reads the shared state.
 *
 * @param {object}   props            - Component props.
 * @param {Function} props.onMigrated - Called once a migrate succeeds.
 * @return {object} React element.
 */
function SafeModeScreen( { onMigrated } ) {
	return createElement( IdentityCrisis, {
		context: 'connectors',
		showHeader: false,
		redirectUri: redirectUri || undefined,
		from: CONNECTION_FROM.connectionSafeModeConnectors,
		hostActions: isManagedPlatformSite
			? null
			: createElement( DisconnectSite, { isSafeMode: true } ),
		onActionSuccess: result => {
			if ( result.action === 'start-fresh' ) {
				window.location.href = withSkipPricing( result.connectUrl );
				return;
			}
			if ( result.action === 'migrate' ) {
				onMigrated();
			}
			finishIdentityCrisisAction( result );
		},
	} );
}

/* ── Expanded details panel ─────────────────────────────────────── */

/**
 * Expanded content shown when the user clicks "Details".
 *
 * @param {object}   props                       - Component props.
 * @param {boolean}  props.isConnecting          - Whether a user connection is in progress.
 * @param {Function} props.onConnect             - Callback to start user authorization flow.
 * @param {object}   props.connectionErrorNotice - The card's useConnectionErrorNotice() result, or null offline.
 * @param {object}   props.toggleRef             - Ref to the card's Details toggle.
 * @return {object} React element.
 */
function ExpandedDetails( {
	isConnecting = false,
	onConnect = null,
	connectionErrorNotice = null,
	toggleRef,
} ) {
	const {
		viewer,
		owner,
		ownerIsViewer,
		isOwnerConnectionBroken,
		isOfflineMode,
		viewerConnectionType,
		canChangeOwner,
	} = useCardConnection();
	const [ isDisconnectUserOpen, setIsDisconnectUserOpen ] = useState( false );
	const [ showDetailsModal, setShowDetailsModal ] = useState( false );
	const [ isTransferOpen, setIsTransferOpen ] = useState( false );
	const [ pendingConfirm, setPendingConfirm ] = useState( null );
	const [ actionError, setActionError ] = useState( null );
	const { track } = useTracking( { isOfflineMode, viewerConnectionType } );
	const detailsLinkRef = useRef( null );
	const transferOwnershipRef = useRef( null );
	const transferredRef = useRef( false );
	// The server decides; an older one sends no answer, so only the owner is offered it, as before.
	const canOfferTransfer = Boolean( viewer ) && ( canChangeOwner ?? viewer.isOwner );
	const confirmTriggerRef = useRef( null );
	const disconnectAccountRef = useRef( null );
	const connectAccountRef = useRef( null );
	const hasUnlinkedRef = useRef( false );

	// The unlink removes the button that opened the dialog, so focus what replaces it once that has rendered.
	useEffect( () => {
		if ( isDisconnectUserOpen || ! hasUnlinkedRef.current ) {
			return;
		}
		hasUnlinkedRef.current = false;
		focusWhenReady( connectAccountRef.current ?? toggleRef.current );
	}, [ isDisconnectUserOpen, toggleRef ] );

	const isErrorBannerShown = Boolean( connectionErrorNotice?.hasConnectionError );
	const sections = getAccountSections( {
		viewer,
		owner,
		ownerIsViewer,
		isOwnerConnectionBroken,
		canConnect: Boolean( onConnect ),
		isErrorBannerShown,
		isProtectedOwnerPending: protectedOwnerStatus.isPending,
	} );

	return createElement(
		VStack,
		{ spacing: 5 },

		// Offline mode notice (connecting/disconnecting disabled).
		isOfflineMode ? createElement( OfflineNotice ) : null,

		isErrorBannerShown
			? createElement( ConnectionErrorView, { notice: connectionErrorNotice } )
			: null,

		// Current user info + unlink action (only when the viewing admin is linked).
		viewer
			? createElement( UserSection, {
					title: connectedAccountTitle( viewer ),
					user: viewer,
					// This row stands in for the connection-owner row when the viewer is the
					// owner, so it carries the shield the other row would have shown.
					showShield: viewer.isOwner && protectedOwnerStatus.isEstablished,
					actionSlot:
						isManagedPlatformSite && viewer.isOwner
							? null
							: createElement(
									// The links right-align themselves; an alignment prop here would fight the mobile reset.
									VStack,
									{ spacing: 1 },
									canOfferTransfer
										? createElement(
												Button,
												{
													ref: transferOwnershipRef,
													variant: 'link',
													className: 'jetpack-connector__inline-action',
													disabled: isOfflineMode,
													onClick: () => {
														track( CONNECTION_EVENTS?.cardActionClick, {
															action: 'transfer_ownership',
														} );
														setIsTransferOpen( true );
													},
												},
												__( 'Transfer ownership', 'jetpack-connection' )
											)
										: null,
									createElement(
										Button,
										{
											ref: disconnectAccountRef,
											variant: 'link',
											isDestructive: true,
											disabled: isOfflineMode,
											onClick: () => {
												track( CONNECTION_EVENTS?.cardActionClick, {
													action: 'disconnect_account',
												} );
												setIsDisconnectUserOpen( true );
											},
											className: 'jetpack-connector__inline-action',
										},
										__( 'Disconnect account', 'jetpack-connection' )
									)
								),
				} )
			: null,

		// Release link, directly under the confirmed owner's own account row.
		canReleaseProtectedOwner( viewer ) ? createElement( ReleaseOwnershipSection ) : null,

		// Connect prompt (only when the viewing admin is NOT linked).
		sections.connectPrompt
			? createElement( ConnectPrompt, {
					onConnect,
					isConnecting,
					buttonRef: connectAccountRef,
				} )
			: null,

		// Unconfirmed owner row, in place of the connection-owner row while a protected owner is pending.
		sections.unconfirmedOwnerRow
			? createElement( UserSection, {
					title: __( 'Connection owner — unconfirmed', 'jetpack-connection' ),
					user: owner,
					subtitle: false,
				} )
			: null,

		protectedOwnerStatus.slot ? createElement( ProtectedOwnerSection ) : null,

		// Connection owner, once a protected owner is established or was never requested.
		sections.ownerRow
			? createElement( UserSection, {
					title: __( 'Connection owner', 'jetpack-connection' ),
					user: owner,
					subtitle: false,
					showShield: protectedOwnerStatus.isEstablished,
				} )
			: null,

		createElement( ConnectedPluginsSection ),

		actionError
			? createElement( ErrorNotice, {
					message: actionError,
					onDismiss: () => setActionError( null ),
				} )
			: null,

		// Footer: connection details and connected users links + disconnect site button.
		createElement( 'hr', { className: 'jetpack-connector__divider' } ),
		createElement(
			HStack,
			{ spacing: 3, alignment: 'center', wrap: true },
			// Grouped so the links stay together on one side, leaving the HStack's
			// space-between to separate them from the destructive action.
			createElement(
				HStack,
				{ spacing: 4, expanded: false, alignment: 'center', justify: 'flex-start' },
				siteDetails
					? createElement(
							Button,
							{
								ref: detailsLinkRef,
								variant: 'link',
								onClick: e => {
									e.currentTarget.blur();
									track( CONNECTION_EVENTS?.cardActionClick, { action: 'details_modal' } );
									setShowDetailsModal( true );
								},
								className: 'jetpack-connector__details-link',
							},
							__( 'Connection details', 'jetpack-connection' )
						)
					: null,
				connectedUsersUrl
					? createElement(
							Button,
							{
								variant: 'link',
								href: connectedUsersUrl,
								onClick: () =>
									track( CONNECTION_EVENTS?.cardActionClick, { action: 'connected_users' } ),
								className: 'jetpack-connector__connected-users-link',
							},
							__( 'Connected users', 'jetpack-connection' )
						)
					: null
			),
			isManagedPlatformSite ? null : createElement( DisconnectSite )
		),

		// Modals (rendered but visually hidden until triggered).
		showDetailsModal && siteDetails
			? createElement( SiteDetailsModal, {
					onClose: () => {
						setShowDetailsModal( false );
						focusWhenReady( detailsLinkRef.current );
					},
				} )
			: null,
		pendingConfirm
			? createElement( ConfirmationModal, {
					title: pendingConfirm.title,
					message: pendingConfirm.message,
					onConfirm: pendingConfirm.onConfirm,
					onCancel: () => {
						setPendingConfirm( null );
						focusWhenReady( confirmTriggerRef.current );
					},
				} )
			: null,
		isDisconnectUserOpen
			? createElement( DisconnectUserDialog, {
					isOpen: true,
					apiRoot,
					apiNonce,
					context: TRACKING_CONTEXT,
					// The unlink already recorded itself in the store, which a non-owner's row reads
					// from. Otherwise card-only data such as protectedOwner changed too, so reload.
					onUnlinked: () => {
						if ( viewer?.isOwner || protectedOwner ) {
							window.location.reload();
							return;
						}
						hasUnlinkedRef.current = true;
						setIsDisconnectUserOpen( false );
					},
					onClose: () => {
						setIsDisconnectUserOpen( false );
						focusWhenReady( disconnectAccountRef.current );
					},
					onTransferOwnership: canOfferTransfer
						? () => {
								setIsDisconnectUserOpen( false );
								setIsTransferOpen( true );
							}
						: undefined,
				} )
			: null,
		isTransferOpen
			? createElement( TransferOwnershipModal, {
					onTransferred: () => {
						transferredRef.current = true;
					},
					// Reloads for card-only data, held until the done step has been read.
					onClose: () => {
						setIsTransferOpen( false );

						if ( transferredRef.current ) {
							window.location.reload();
							return;
						}

						focusWhenReady( transferOwnershipRef.current );
					},
				} )
			: null
	);
}

/* ── Main card component ────────────────────────────────────────── */

/**
 * Render callback for the Jetpack connector card.
 *
 * Props vary between WordPress core (name, description, logo)
 * and the Gutenberg plugin (label, description, icon).
 *
 * @param {object} props             - Connector render props.
 * @param {string} props.name        - Connector name (core).
 * @param {string} props.label       - Connector label (Gutenberg).
 * @param {string} props.description - Connector description.
 * @param {object} props.logo        - Logo element (core).
 * @param {object} props.icon        - Icon element (Gutenberg).
 * @return {object} React element.
 */
function JetpackConnectorCard( { name, label, description, logo, icon } ) {
	const connectorName = name || label;
	const connectorLogo = logo || icon || CONNECTOR_LOGO;
	const [ isExpanded, setIsExpanded ] = useState( isLinkedTo );
	const [ hasBeenExpanded, setHasBeenExpanded ] = useState( isLinkedTo );
	const isMigrated = useRef( false );
	const {
		isConnected,
		isRegistered: isSiteRegistered,
		isOfflineMode,
		isFirstConnection,
		isInSafeMode,
		useNewSafeModeScreen,
		isOwnerConnectionBroken,
		viewer,
		currentUser,
		tracksIdentity,
		connectedPlugins,
		viewerConnectionType,
	} = useCardConnection();
	const { track } = useTracking( { isOfflineMode, viewerConnectionType } );
	const [ isConnecting, setIsConnecting ] = useState( false );
	// Holds what the dialog was opened with, since the disconnect clears the viewer's identity mid-flow.
	const [ disconnectDialog, setDisconnectDialog ] = useState( null );
	const openDisconnectDialog = useCallback(
		( { isSafeMode, returnFocusTo } ) =>
			setDisconnectDialog( {
				isSafeMode,
				returnFocusTo,
				connectedUser: tracksIdentity,
				connectedPlugins,
			} ),
		[ tracksIdentity, connectedPlugins ]
	);
	// Identify the viewer once here, so every dialog the card opens records events under them.
	useEffect( () => {
		initializeTracksIdentity( currentUser );
		// eslint-disable-next-line react-hooks/exhaustive-deps -- re-identify only when the identity changes.
	}, [ tracksIdentity.ID, tracksIdentity.login ] );
	const [ connectError, setConnectError ] = useState(
		data.authError ? { message: data.authError, detail: null } : null
	);
	const connectButtonRef = useRef( null );
	const toggleRef = useRef( null );
	const errorNotice = useConnectionErrorNotice( {
		trackingContext: TRACKING_CONTEXT,
		reconnectRedirectUrl: connectorsUrl,
		reconnectFrom: 'jetpack-connector',
	} );
	// Hidden in offline mode, where the card disables connection actions.
	const connectionErrorNotice = isOfflineMode ? null : errorNotice;
	const connectionErrorSeverity = connectionErrorNotice?.severity ?? null;

	// The denominator for every other event: once per page load, however often the card re-renders.
	const hasTrackedView = useRef( false );
	useEffect( () => {
		if ( hasTrackedView.current || isOfflineMode ) {
			return;
		}
		hasTrackedView.current = true;
		track( CONNECTION_EVENTS?.cardView );
		// Deliberately once: later changes to these values are not new views.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );
	// Reset "Connecting…" state when the page is restored from bfcache
	// (e.g. user hits Back after being redirected to the auth page).
	useEffect( () => {
		const onPageShow = e => {
			if ( e.persisted ) {
				setIsConnecting( false );
			}
		};
		window.addEventListener( 'pageshow', onPageShow );
		return () => window.removeEventListener( 'pageshow', onPageShow );
	}, [] );

	const handleConnect = async () => {
		if ( isOfflineMode ) {
			return;
		}
		track( CONNECTION_EVENTS?.cardActionClick, {
			action: isSiteRegistered ? 'connect_authorize' : 'connect_register',
		} );
		setIsConnecting( true );
		setConnectError( null );

		try {
			await startConnectionFlow( isSiteRegistered );
		} catch ( err ) {
			setConnectError(
				getConnectErrorDisplay(
					err,
					getRegistrationErrorDisplay,
					__( 'An error occurred. Please try again.', 'jetpack-connection' )
				)
			);
			setIsConnecting( false );
			track( CONNECTION_EVENTS?.registrationError, {
				error_code: getRegistrationErrorCode?.( err ) ?? 'unknown',
			} );
		}
	};

	// Named once: the button uses it, and the consent notice below names the button.
	const connectLabel = __(
		'Connect',
		'jetpack-connection',
		/* dummy arg to avoid bad minification */ 0
	);
	let actionArea;
	let expandedContent = null;

	if ( isConnected || isSiteRegistered ) {
		// Site is registered with WordPress.com (with or without a connected owner).
		let badgeProps;
		if ( isInSafeMode ) {
			// Identity crisis: the recorded site URL no longer matches WordPress.com.
			badgeProps = {
				label: __( 'Safe Mode', 'jetpack-connection' ),
				modifier: 'safe-mode',
			};
		} else if ( 'error' === connectionErrorSeverity ) {
			badgeProps = {
				label: __( 'Connection error', 'jetpack-connection' ),
				modifier: 'error',
			};
		} else if ( 'warning' === connectionErrorSeverity || isOwnerConnectionBroken ) {
			// 'warning' means only the owner can fix it. A broken owner can also have no verified error yet.
			badgeProps = {
				label: __( 'Needs attention', 'jetpack-connection' ),
				modifier: 'warning',
			};
		} else if ( isConnected ) {
			badgeProps = { label: __( 'Connected', 'jetpack-connection' ) };
		} else {
			badgeProps = {
				label: __( 'Site registered', 'jetpack-connection' ),
				modifier: 'site-registered',
			};
		}

		// In Safe Mode the toggle becomes a primary "Resolve" call to action
		// that surfaces the identity-crisis options. Once expanded it reverts to
		// a neutral "Close".
		const toggleProps = {
			ref: toggleRef,
			variant: 'secondary',
			size: 'compact',
			onClick: () => {
				// After a migrate, the page says Safe Mode until it reloads.
				if ( isMigrated.current ) {
					if ( isExpanded && isLinkedTo ) {
						// Keep the card closed after the reload.
						const url = new URL( window.location.href );
						url.searchParams.delete( 'connector' );
						window.history.replaceState( window.history.state, '', url );
					}
					window.location.reload();
					return;
				}
				if ( ! isExpanded ) {
					track( CONNECTION_EVENTS?.cardActionClick, { action: 'details_open' } );
				}
				setIsExpanded( ! isExpanded );
				setHasBeenExpanded( true );
			},
			'aria-expanded': isExpanded,
		};
		let toggleLabel = isExpanded
			? __( 'Close', 'jetpack-connection' )
			: __( 'Details', 'jetpack-connection', /* dummy arg to avoid bad minification */ 0 );
		if ( isInSafeMode && ! isExpanded ) {
			toggleProps.variant = 'primary';
			toggleLabel = __( 'Resolve', 'jetpack-connection' );
		}

		actionArea = createElement(
			HStack,
			{ spacing: 3, expanded: false },
			createElement( StatusBadge, badgeProps ),
			createElement( Button, toggleProps, toggleLabel )
		);

		// Close only hides the new screen: unmounting it would lose track of an action still running.
		const keepsSafeModeScreen = isInSafeMode && useNewSafeModeScreen && hasBeenExpanded;
		if ( isExpanded || keepsSafeModeScreen ) {
			const needsUserConnection = ! viewer;
			const safeModeContent = useNewSafeModeScreen
				? createElement( SafeModeScreen, {
						onMigrated: () => {
							isMigrated.current = true;
						},
					} )
				: createElement( IDCPanel );
			expandedContent = createElement(
				'div',
				{ className: 'jetpack-connector__expanded', hidden: ! isExpanded },
				// While in Safe Mode, the identity-crisis resolution options
				// replace the standard connection details.
				isInSafeMode
					? safeModeContent
					: createElement( ExpandedDetails, {
							isConnecting: needsUserConnection ? isConnecting : false,
							onConnect: needsUserConnection ? handleConnect : null,
							connectionErrorNotice,
							toggleRef,
						} )
			);
		}
	} else {
		// Not connected at all — show a simple connect button.
		actionArea = createElement(
			Button,
			{
				ref: connectButtonRef,
				variant: 'secondary',
				size: 'compact',
				onClick: handleConnect,
				isBusy: isConnecting,
				disabled: isConnecting || isOfflineMode,
			},
			isConnecting ? __( 'Connecting…', 'jetpack-connection' ) : connectLabel
		);
	}

	const showBadge = isConnected || isSiteRegistered;
	const styledDescription = showBadge
		? description
		: createElement( 'span', { className: 'jetpack-connector__description-padded' }, description );

	return createElement(
		OpenDisconnectDialog.Provider,
		{ value: openDisconnectDialog },
		createElement(
			ConnectorItem,
			{
				// ConnectorItem uses name/logo (core) or label/icon (Gutenberg).
				logo: connectorLogo,
				icon: connectorLogo,
				name: connectorName,
				label: connectorName,
				description: styledDescription,
				actionArea,
			},
			expandedContent,
			connectError
				? createElement( ErrorNotice, {
						message: connectError.message,
						detail: connectError.detail,
						onDismiss: () => setConnectError( null ),
					} )
				: null,
			isOfflineMode && ! isConnected && ! isSiteRegistered ? createElement( OfflineNotice ) : null,
			isFirstConnection && ! isOfflineMode && ! isConnected && ! isSiteRegistered
				? createElement( TermsOfService, {
						agreeButtonLabel: connectLabel,
						variant: 'body-sm',
						className: 'jetpack-connector__tos-notice',
					} )
				: null
		),
		// Mounted only while open, so a reopened dialog starts again at its first step.
		disconnectDialog
			? createElement( SiteDisconnectDialog, {
					isSafeMode: disconnectDialog.isSafeMode,
					connectedUser: disconnectDialog.connectedUser,
					connectedPlugins: disconnectDialog.connectedPlugins,
					onDisconnected: () => {
						// Reload in Safe Mode, whose admin bar button only goes on the next load, or if an older
						// shared bundle left the disconnect out of the store. Otherwise the store already shows it.
						if ( disconnectDialog.isSafeMode || isSiteRegistered ) {
							window.location.reload();
							return;
						}
						setConnectError( null );
					},
					onClose: () => {
						setDisconnectDialog( null );
						// After a disconnect the opening button is gone, and Connect stands in its place.
						focusWhenReady( disconnectDialog.returnFocusTo.current ?? connectButtonRef.current );
					},
				} )
			: null
	);
}

registerConnector( CONNECTOR_ID, {
	name: data.connectorName ?? 'Jetpack Connection',
	label: data.connectorName ?? 'Jetpack Connection',
	description:
		data.connectorDescription ??
		__(
			'Enhanced functionality for Jetpack and WooCommerce with WordPress.com cloud services.',
			'jetpack-connection'
		),
	logoUrl: data.connectorLogoUrl ?? '',
	render: JetpackConnectorCard,
} );
