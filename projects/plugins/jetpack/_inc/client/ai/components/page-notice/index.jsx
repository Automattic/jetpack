import { getRedirectUrl } from '@automattic/jetpack-components';
import { ConnectionError } from '@automattic/jetpack-connection';
import { CONNECTION_FROM } from '@automattic/jetpack-connection/connection-from';
import { speak } from '@wordpress/a11y';
import { useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Notice } from '@wordpress/ui';
import { getAccountConnectionUrl, getSiteConnectionUrl } from '../../connect-url';
import { NOTICE_VIEWS } from '../../constants';

// Listed in the order getPageNoticeState resolves them.
const PAGE_NOTICE_STATES = {
	OFFLINE_MODE: 'offline-mode',
	CONNECTION_ERROR: 'connection-error',
	HOST_OFF: 'host-off',
	FORCED_OFF: 'forced-off',
	SITE_DISCONNECTED: 'site-disconnected',
	USER_UNLINKED: 'user-unlinked',
	MASTER_OFF: 'master-off',
};

// The states about the connection itself rather than about AI. MCP rides the
// same connection, so on the MCP view one of these speaks for the whole view.
const CONNECTION_NOTICE_STATES = [
	PAGE_NOTICE_STATES.OFFLINE_MODE,
	PAGE_NOTICE_STATES.SITE_DISCONNECTED,
	PAGE_NOTICE_STATES.USER_UNLINKED,
];

/**
 * Whether a resolved state is about the connection rather than about AI.
 *
 * @param {string|null} state - The state from getPageNoticeState.
 * @return {boolean} True for offline mode, a disconnected site or an unlinked account.
 */
export function isConnectionNoticeState( state ) {
	return CONNECTION_NOTICE_STATES.includes( state );
}

/**
 * Decide which site-state notice the page owes the reader, if any.
 *
 * Every input is page data, so the page names its state on first paint. The
 * feature-settings request exists for the AI Features toggles, not for this.
 *
 * @param {object}  options                      - Options.
 * @param {string}  options.view                 - The view being rendered.
 * @param {number}  [options.blogId]             - Site's blog ID; falsy when not registered.
 * @param {boolean} [options.isUserConnected]    - Whether this user's account is linked.
 * @param {boolean} [options.isConnected]        - Whether the site has a connected owner.
 * @param {boolean} [options.isOfflineMode]      - Whether the site is in offline mode.
 * @param {boolean} [options.hostAllowsAi]       - Whether the host allows AI at all.
 * @param {boolean} [options.masterEnabled]      - Whether the AI module is on.
 * @param {string}  [options.masterForcedOff]    - Which hook custom code used to hold AI
 *                                               off; empty when none does.
 * @param {boolean} [options.hasConnectionError] - Whether the connection store reports a
 *                                               connection the site cannot use.
 * @param {boolean} [options.showFeaturesView]   - Whether this host shows the AI features section.
 * @return {string|null} The state to render, or null.
 */
export function getPageNoticeState( {
	view,
	blogId,
	isUserConnected,
	isConnected,
	isOfflineMode,
	hostAllowsAi,
	masterEnabled,
	masterForcedOff,
	hasConnectionError,
	showFeaturesView = true,
} ) {
	// Where the AI features section is hidden, Settings keeps MCP's own connection asks.
	if ( ! NOTICE_VIEWS.includes( view ) || ( ! showFeaturesView && view === 'mcp' ) ) {
		return null;
	}

	// Send to agent needs the connection, not the AI module.
	const aiStatesApply = view !== 'skills';

	// First: offline mode is why the connection looks broken, and reconnecting is
	// the one thing it forbids.
	if ( isOfflineMode ) {
		return PAGE_NOTICE_STATES.OFFLINE_MODE;
	}

	if ( hasConnectionError ) {
		return PAGE_NOTICE_STATES.CONNECTION_ERROR;
	}

	if ( aiStatesApply && hostAllowsAi === false ) {
		return PAGE_NOTICE_STATES.HOST_OFF;
	}

	// Below HOST_OFF: a host that offers no AI at all is the fuller answer.
	if ( aiStatesApply && masterForcedOff ) {
		return PAGE_NOTICE_STATES.FORCED_OFF;
	}

	if ( ! blogId || isConnected === false ) {
		return PAGE_NOTICE_STATES.SITE_DISCONNECTED;
	}

	if ( isUserConnected === false ) {
		return PAGE_NOTICE_STATES.USER_UNLINKED;
	}

	if ( aiStatesApply && masterEnabled === false && showFeaturesView ) {
		return PAGE_NOTICE_STATES.MASTER_OFF;
	}

	return null;
}

const HOST_OFF_SLUG = 'jetpack-ai-hub-notice-host-off';
const OFFLINE_SLUG = 'jetpack-support-development-mode';
const SITE_DISCONNECTED_CANNOT_CONNECT_SLUG =
	'jetpack-ai-hub-notice-site-disconnected-cannot-connect';

// Custom code reaches the same state by more than one route, and each route has
// its own documentation page. VIP documents the filter as its own off switch.
const FORCED_OFF_SLUGS = {
	filter: 'jetpack-ai-hub-notice-forced-off-filter',
	'filter-vip': 'jetpack-ai-hub-notice-forced-off-filter-vip',
	modules: 'jetpack-ai-hub-notice-forced-off-modules',
};

/**
 * The action for a site with no connection owner.
 *
 * Hosts that manage the connection themselves, VIP among them, refuse
 * `jetpack_connect`, as does a multisite sub-site; the link would only mislead.
 *
 * @param {object} pageData - Page data the states link to; see PageNotice's props.
 * @return {object} `{ href, label, openInNewTab }`.
 */
function getSiteDisconnectedAction( pageData ) {
	// Strict false: older page data (undefined) must not read as refused.
	if ( pageData.canConnectSite === false ) {
		return {
			href: getRedirectUrl( SITE_DISCONNECTED_CANNOT_CONNECT_SLUG ),
			label: __( 'Learn more', 'jetpack' ),
			openInNewTab: true,
		};
	}

	const from = CONNECTION_FROM.jetpackAiHubNoticeSite;

	// The direct link bounces a viewer who is already linked straight back; My Jetpack's screen re-authorizes them.
	return {
		href:
			pageData.blogId && pageData.isUserConnected === false
				? getAccountConnectionUrl( from, pageData )
				: getSiteConnectionUrl( from, pageData ),
		label: __( 'Connect Jetpack', 'jetpack' ),
	};
}

/**
 * Title, body and action for one state, as plain data.
 *
 * @param {string} state    - The state to render.
 * @param {object} pageData - Page data the states link to; see PageNotice's props.
 * @return {object|null} `{ title, description, action }`, or null for a state with none.
 */
function getNoticeContent( state, pageData ) {
	switch ( state ) {
		case PAGE_NOTICE_STATES.HOST_OFF:
			return {
				title: __( 'Jetpack AI is not available for this site.', 'jetpack' ),
				action: {
					href: getRedirectUrl( HOST_OFF_SLUG ),
					label: __( 'Learn more', 'jetpack' ),
					openInNewTab: true,
				},
			};

		case PAGE_NOTICE_STATES.FORCED_OFF:
			return {
				title: __( 'Jetpack AI is turned off by custom code on this site.', 'jetpack' ),
				description: __( 'It can’t be turned on from here.', 'jetpack' ),
				action: {
					href: getRedirectUrl(
						FORCED_OFF_SLUGS[ pageData.masterForcedOff ] ?? FORCED_OFF_SLUGS.modules
					),
					label: __( 'Learn more', 'jetpack' ),
					openInNewTab: true,
				},
			};

		case PAGE_NOTICE_STATES.OFFLINE_MODE:
			return {
				title: __( 'Jetpack AI is not available in Offline Mode.', 'jetpack' ),
				action: {
					href: getRedirectUrl( OFFLINE_SLUG ),
					label: __( 'Learn more', 'jetpack' ),
					openInNewTab: true,
				},
			};

		case PAGE_NOTICE_STATES.SITE_DISCONNECTED:
			return {
				title: __( 'This site is not connected to WordPress.com.', 'jetpack' ),
				// The settings it names are the AI features section's, which Skills doesn't show.
				description:
					pageData.showFeaturesView === false || pageData.view === 'skills'
						? undefined
						: __(
								'Your feature settings are saved and will apply again once the site is connected.',
								'jetpack'
							),
				action: getSiteDisconnectedAction( pageData ),
			};

		case PAGE_NOTICE_STATES.USER_UNLINKED:
			return {
				title: __( 'Your WordPress.com account isn’t connected.', 'jetpack' ),
				action: {
					href: getAccountConnectionUrl( CONNECTION_FROM.jetpackAiHubNoticeUser, pageData ),
					label: __( 'Connect account', 'jetpack' ),
				},
			};

		case PAGE_NOTICE_STATES.MASTER_OFF:
			return {
				title: __( 'Jetpack AI is turned off for this site.', 'jetpack' ),
				description: __(
					'Your feature settings are saved and will apply again when AI is turned back on.',
					'jetpack'
				),
				action: {
					href: pageData.manageUrl,
					label: pageData.hasMyJetpack
						? __( 'Manage in My Jetpack', 'jetpack' )
						: __( 'Manage in Jetpack modules', 'jetpack' ),
				},
			};

		default:
			return null;
	}
}

/**
 * The one site-state notice the Jetpack AI Hub shows: above Overview and Skills, and on
 * the MCP view either at the top of the view (the connection states, which
 * stand in for MCP's own connection asks) or at the head of its AI features
 * section (the rest). Nothing else on the page renders these states.
 *
 * @param {object}      props                     - Component props.
 * @param {string|null} props.state               - The resolved state, from getPageNoticeState.
 * @param {string}      [props.view]              - The view it renders on.
 * @param {string}      [props.masterForcedOff]   - Which hook custom code used to hold AI off.
 * @param {number}      [props.blogId]            - Site's blog ID; falsy when not registered.
 * @param {boolean}     [props.isUserConnected]   - Whether this user's account is linked.
 * @param {string}      [props.userConnectionUrl] - My Jetpack's connection screen, or the host's own page.
 * @param {string}      [props.manageUrl]         - Where this host manages the AI module.
 * @param {boolean}     [props.hasMyJetpack]      - Whether My Jetpack is loaded on this host.
 * @param {boolean}     [props.canConnectSite]    - Whether this user may connect the site.
 * @param {boolean}     [props.showFeaturesView]  - Whether this host shows the AI features section.
 * @return {object|null} Component markup.
 */
export default function PageNotice( props ) {
	const { state } = props;
	const content = getNoticeContent( state, props );
	// Not static: the state follows the view and the connection store, so each
	// new message is announced.
	const message = content
		? [ content.title, content.description ].filter( Boolean ).join( ' ' )
		: '';

	useEffect( () => {
		if ( message ) {
			speak( message, 'polite' );
		}
	}, [ message ] );

	// The shared notice brings no page spacing of its own.
	if ( state === PAGE_NOTICE_STATES.CONNECTION_ERROR ) {
		return (
			<div className="jetpack-ai-admin__page-notice">
				<ConnectionError
					trackingContext="jetpack-ai"
					reconnectFrom={ CONNECTION_FROM.jetpackAiHubNoticeReconnect }
					reconnectRedirectUrl={ window.location.href }
				/>
			</div>
		);
	}

	if ( ! content ) {
		return null;
	}

	const { title, description, action } = content;

	return (
		<Notice.Root intent="warning" className="jetpack-ai-admin__page-notice">
			{ title && <Notice.Title>{ title }</Notice.Title> }
			{ description && <Notice.Description>{ description }</Notice.Description> }
			{ action && (
				<Notice.Actions>
					<Notice.ActionLink href={ action.href } openInNewTab={ action.openInNewTab }>
						{ action.label }
					</Notice.ActionLink>
				</Notice.Actions>
			) }
		</Notice.Root>
	);
}
