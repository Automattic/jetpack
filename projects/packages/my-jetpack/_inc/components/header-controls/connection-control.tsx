import {
	CONNECTION_FROM,
	ConnectionErrorDetails,
	getReconnectErrorMessage,
	ManageConnectionDialog,
	useConnectionErrorNotice,
} from '@automattic/jetpack-connection';
import { __, sprintf } from '@wordpress/i18n';
import { Badge, Link, Popover, Stack, Text } from '@wordpress/ui';
import clsx from 'clsx';
import { useCallback, useEffect, useId, useMemo, useRef, useState } from 'react';
import useAiUsage from '../../data/use-ai-usage';
import useSitePurchases from '../../data/use-site-purchases';
import { getMyJetpackWindowInitialState } from '../../data/utils/get-my-jetpack-window-state';
import useAnalytics from '../../hooks/use-analytics';
import useConnectionErrorTracking from '../../hooks/use-connection-error-tracking';
import { useConnectionState } from '../../hooks/use-connection-state';
import useMyJetpackConnection from '../../hooks/use-my-jetpack-connection';
import { assignLocation } from '../../hooks/use-notification-watcher/assignLocation';
import { ConnectionOwnerInfo } from '../connection-status-card/connection-owner-info';
import { ConnectionStatus } from '../connection-status-card/connection-status';
import emptyAvatar from '../connection-status-card/empty-avatar.svg';
import AiUsage from './ai-usage';
import PlanSummary from './plan-summary';
import PrimaryAction from './primary-action';
import styles from './style.module.scss';
import type { ConnectionState } from '../../hooks/use-connection-state';
import type { FC } from 'react';

const STATUS_INTENTS = {
	success: 'stable',
	neutral: 'none',
	warning: 'medium',
	error: 'high',
} as const;

/**
 * The badge text, also the trigger's name: a short "Connected" or "Not connected" for the plain connection states, else the state's own label.
 *
 * @param state - The connection state.
 * @return The badge text.
 */
function getBadgeLabel( state: ConnectionState ): string {
	if ( state.id === 'connected' || state.id === 'site-connected' ) {
		return __( 'Connected', 'jetpack-my-jetpack' );
	}

	if ( state.id === 'owner-missing' || state.id === 'user-not-connected' ) {
		return __( 'Not connected', 'jetpack-my-jetpack' );
	}

	return state.label;
}

interface ConnectionControlProps {
	/** The host page, e.g. 'my-jetpack' or 'boost', sent as `context` on connection Tracks events. */
	trackingContext: string | undefined;
}

/**
 * The shared header's connection control: the viewer's avatar opening today's Overview Connection and Plan sections.
 *
 * @param props                 - Component props.
 * @param props.trackingContext - The host page, for Tracks.
 * @return The control.
 */
const ConnectionControl: FC< ConnectionControlProps > = ( { trackingContext } ) => {
	const state = useConnectionState();
	const { apiRoot, apiNonce, isUserConnected, connectedPlugins, userConnectionData } =
		useMyJetpackConnection();
	const { recordEvent } = useAnalytics();
	const trackingCallback = useConnectionErrorTracking( recordEvent );
	const { errorGroups, showSupportLink, connectionErrorMessage, actions, restoreConnectionError } =
		useConnectionErrorNotice( {
			trackingCallback,
			trackingContext,
			trackingPlacement: 'header',
			navigate: assignLocation,
			reconnectFrom: CONNECTION_FROM?.myJetpackHeaderReconnect,
			// Read on each render, which opening the popover causes, so a repair returns to the page the header is on.
			reconnectRedirectUrl: window.location.href,
		} );
	const [ isOpen, setIsOpen ] = useState( false );
	const context = trackingContext || null;
	const tracksProperties = useMemo(
		() => ( { context, connection_state: state.id } ),
		[ context, state.id ]
	);
	// `location` tells the plan links apart from the same ones on the Overview.
	const planTracksProperties = useMemo( () => ( { location: 'header', context } ), [ context ] );
	const onOpenChange = useCallback(
		( open: boolean ) => {
			setIsOpen( open );
			if ( open ) {
				recordEvent( 'jetpack_myjetpack_header_connection_open', tracksProperties );
			}
		},
		[ recordEvent, tracksProperties ]
	);
	// The REPAIR buttons are left out: the connection package records them with `placement: 'header'`.
	const recordActionClick = useCallback(
		( action: 'connect_user' | 'connect_site' | 'manage_connection' ) =>
			recordEvent( 'jetpack_myjetpack_header_connection_action_click', {
				...tracksProperties,
				action,
			} ),
		[ recordEvent, tracksProperties ]
	);
	const onConnectClick = useCallback(
		() => recordActionClick( state.action === 'CONNECT_USER' ? 'connect_user' : 'connect_site' ),
		[ recordActionClick, state.action ]
	);
	const onManageConnectionClick = useCallback(
		() => recordActionClick( 'manage_connection' ),
		[ recordActionClick ]
	);
	const [ isDialogOpen, setIsDialogOpen ] = useState( false );
	const triggerRef = useRef< HTMLButtonElement >( null );
	const popupRef = useRef< HTMLDivElement >( null );
	const returnFocusRef = useRef( false );
	// Not Popover.Description: it adds body-md to the badge's body-sm, leaving the badge's size to wpui's rule order.
	const badgeId = useId();
	// Focus the panel itself on every open: its first link shows a focus ring even after a click (JETPACK-3422),
	// and a screen reader would skip the title and status above it (JETPACK-3907).
	const initialFocus = useCallback( () => popupRef.current, [] );
	// Never stale, so opening reuses what the Overview or an earlier open loaded.
	const isAdmin = !! getMyJetpackWindowInitialState( 'userIsAdmin' );
	const { data: purchases = null, isError: hasPurchasesError } = useSitePurchases( {
		enabled: isOpen,
		staleTime: Infinity,
	} );
	// Agents and the editor spend requests away from this page, so an open after a minute asks again.
	const aiUsage = useAiUsage( { enabled: isOpen, staleTime: 60_000 } );

	// The dialog cannot open on top of the popover: close it first and hand focus over.
	const openManageDialog = useCallback( () => {
		onManageConnectionClick();
		setIsOpen( false );
		setIsDialogOpen( true );
	}, [ onManageConnectionClick ] );
	const closeManageDialog = useCallback( () => {
		returnFocusRef.current = true;
		setIsDialogOpen( false );
	}, [] );

	// Focus the trigger once the dialog closes: the "Manage connection" link the dialog
	// would return focus to was in the popover, which is closed by then.
	useEffect( () => {
		if ( ! isDialogOpen && returnFocusRef.current ) {
			returnFocusRef.current = false;
			triggerRef.current?.focus();
		}
	}, [ isDialogOpen ] );
	const onDisconnected = useCallback( () => {
		window.location.href = getMyJetpackWindowInitialState( 'adminUrl' ) || window.location.href;
	}, [] );
	const onUnlinked = useCallback( () => window.location.reload(), [] );

	const badgeLabel = getBadgeLabel( state );
	const avatar = userConnectionData?.currentUser?.wpcomUser?.avatar;
	const showAvatar = isUserConnected || state.action === 'CONNECT_USER';

	return (
		<>
			<Popover.Root open={ isOpen } onOpenChange={ onOpenChange }>
				<Popover.Trigger
					ref={ triggerRef }
					className={ styles.trigger }
					aria-label={
						// An error's title already names Jetpack Connection.
						state.id === 'error'
							? badgeLabel
							: sprintf(
									/* translators: %s is the connection state, e.g. "Connected" or "Not connected". */
									__( 'Jetpack Connection: %s', 'jetpack-my-jetpack' ),
									badgeLabel
								)
					}
				>
					<img
						src={ isUserConnected && avatar ? avatar : emptyAvatar }
						alt=""
						className={ styles.avatar }
					/>
					<span className={ clsx( styles.dot, styles[ state.status ] ) } />
				</Popover.Trigger>
				<Popover.Popup
					ref={ popupRef }
					initialFocus={ initialFocus }
					aria-describedby={ badgeId }
					positioner={ <Popover.Positioner align="end" collisionPadding={ 16 } /> }
				>
					<Stack direction="column" gap="lg" className={ styles.content }>
						<Stack direction="column" gap="sm" align="start">
							<Text variant="heading-md" render={ <Popover.Title /> }>
								{ __( 'Jetpack Connection', 'jetpack-my-jetpack' ) }
							</Text>
							<ConnectionStatus
								status={ state.status }
								showAvatar={ showAvatar }
								className={ styles.illustration }
							/>
							<Badge id={ badgeId } intent={ STATUS_INTENTS[ state.status ] }>
								{ badgeLabel }
							</Badge>
							<ConnectionOwnerInfo />
							{ state.isDiagnosis && restoreConnectionError && (
								<Text variant="body-sm">
									{ getReconnectErrorMessage( restoreConnectionError ) }
								</Text>
							) }
							{ state.isDiagnosis && typeof ConnectionErrorDetails === 'function' && (
								<ConnectionErrorDetails
									variant="body-sm"
									errorGroups={ errorGroups }
									showSupportLink={ showSupportLink }
								/>
							) }
							{ state.isDiagnosis && typeof ConnectionErrorDetails !== 'function' && (
								<Text variant="body-sm">{ connectionErrorMessage }</Text>
							) }
							{ state.status !== 'success' && state.description && (
								<Text variant="body-sm">{ state.description }</Text>
							) }
							<PrimaryAction
								action={ state.action }
								repairActions={ actions }
								onConnect={ onConnectClick }
							/>
							{ state.manageConnection?.type === 'link' && (
								<Link href={ state.manageConnection.url } onClick={ onManageConnectionClick }>
									{ __( 'Manage connection', 'jetpack-my-jetpack' ) }
								</Link>
							) }
							{ state.manageConnection?.type === 'dialog' && (
								<Link render={ <button type="button" onClick={ openManageDialog } /> }>
									{ __( 'Manage connection', 'jetpack-my-jetpack' ) }
								</Link>
							) }
						</Stack>
						{ aiUsage && (
							<>
								<hr className={ styles.divider } />
								<AiUsage usage={ aiUsage } tracksProperties={ planTracksProperties } />
							</>
						) }
						{ ( purchases || ( hasPurchasesError && isAdmin ) ) && (
							<hr className={ styles.divider } />
						) }
						<PlanSummary
							purchases={ purchases }
							hasFailed={ hasPurchasesError }
							tracksProperties={ planTracksProperties }
						/>
					</Stack>
				</Popover.Popup>
			</Popover.Root>
			{ state.manageConnection?.type === 'dialog' && (
				<ManageConnectionDialog
					apiRoot={ apiRoot }
					apiNonce={ apiNonce }
					onDisconnected={ onDisconnected }
					onUnlinked={ onUnlinked }
					connectedPlugins={ connectedPlugins as { name: string; slug: string }[] }
					connectedUser={ userConnectionData }
					showSurvey={ false }
					isOpen={ isDialogOpen }
					onClose={ closeManageDialog }
					context={ trackingContext }
					placement="header"
				/>
			) }
		</>
	);
};

export default ConnectionControl;
