/**
 * External dependencies
 */
import { isWoASite } from '@automattic/jetpack-script-data';
import { Modal } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { Button, Text } from '@wordpress/ui';
import { useCallback, useEffect, useRef, useState, useMemo } from 'react';
/**
 * Internal dependencies
 */
import { STORE_ID } from '../../state/store';
import DisconnectDialog from '../disconnect-dialog';
import DisconnectUserDialog from '../disconnect-user-dialog';
import SharedHelpFooter from '../shared/help-footer';
import ManageConnectionActionCard from '../shared/manage-connection-action-card';
import TransferConnectionOwnership from '../transfer-connection-ownership';
import useConnection from '../use-connection';
import type { ConnectionPlacement } from '../../helpers/connection-tracking.ts';
import type { UserConnectionData } from '../use-connection/types';
import type { MouseEvent } from 'react';
import './style.scss';

/** Optional: an older shared connection bundle can register the store without this selector. */
interface StoreSelectors {
	getCanChangeOwner?: () => boolean | null;
}

type StoreSelector = ( storeId: string ) => StoreSelectors;

/** Which view the dialog is showing. */
type TransferView = 'choosing' | 'transferred';

interface ManageConnectionDialogProps {
	/** The modal title. */
	title?: string;
	/** API root URL, required. */
	apiRoot: string;
	/** API Nonce, required. */
	apiNonce: string;
	/** Plugins that are using the Jetpack connection. */
	connectedPlugins?: Array< { name: string; slug: string } >;
	/** The callback to be called upon disconnection success. */
	onDisconnected?: () => void;
	/** The callback to be called upon user unlink success. */
	onUnlinked: () => void;
	/** The context in which this component is being used, e.g. 'my-jetpack'. Sent as null when omitted. */
	context?: string;
	/** Where on the page the dialog was opened from, e.g. 'header'. Sent as `placement` when set. */
	placement?: ConnectionPlacement;
	/**
	 * Ignored: the dialog reads the viewer from the `jetpack-connection` store.
	 *
	 * @deprecated 2.21.2
	 */
	connectedUser?: UserConnectionData;
	/** ID of the currently connected site. */
	connectedSiteId?: number;
	/** Whether or not the dialog modal should be open. */
	isOpen?: boolean;
	/** Callback function for when the modal closes. */
	onClose: () => void;
}

/**
 * The RNA Manage Connection Dialog component.
 *
 * @param {ManageConnectionDialogProps} props -- The properties.
 * @return {import('react').ReactNode} The `ManageConnectionDialog` component.
 */
const ManageConnectionDialog = ( {
	title = __( 'Manage your Jetpack connection', 'jetpack-connection-js' ),
	apiRoot,
	apiNonce,
	connectedPlugins,
	onDisconnected,
	onUnlinked,
	context,
	placement,
	connectedSiteId,
	isOpen = false,
	onClose,
}: ManageConnectionDialogProps ) => {
	const [ isDisconnectDialogOpen, setIsDisconnectDialogOpen ] = useState( false );
	const [ isDisconnectUserDialogOpen, setIsDisconnectUserDialogOpen ] = useState( false );
	const [ transferView, setTransferView ] = useState< TransferView | null >( null );
	const [ isTransferring, setIsTransferring ] = useState( false );
	const headingRef = useRef< HTMLHeadingElement >( null );

	const { userConnectionData } = useConnection( { apiRoot, apiNonce } );
	const currentUser = userConnectionData?.currentUser;

	/**
	 * Open the Disconnect Dialog.
	 */
	const openDisconnectDialog = useCallback(
		( e?: MouseEvent< HTMLElement > ) => {
			e && e.preventDefault();
			setIsDisconnectDialogOpen( true );
		},
		[ setIsDisconnectDialogOpen ]
	);

	/**
	 * Close the Disconnect Dialog.
	 */
	const closeDisconnectDialog = useCallback(
		( e?: MouseEvent< HTMLElement > ) => {
			e && e.preventDefault();
			setIsDisconnectDialogOpen( false );
		},
		[ setIsDisconnectDialogOpen ]
	);

	const isCurrentUserAdmin = !! currentUser?.permissions?.manage_options;
	const isCurrentUserConnected = !! currentUser?.isConnected;
	const isCurrentUserOwner = !! currentUser?.isMaster;
	const canChangeOwner = useSelect(
		( select: StoreSelector ) => select( STORE_ID ).getCanChangeOwner?.() ?? null,
		[]
	);
	// The server decides; an older one sends no answer, so only the owner is offered it, as before.
	const canOfferTransfer =
		isCurrentUserConnected && ( canChangeOwner ?? ( isCurrentUserAdmin && isCurrentUserOwner ) );

	// Map the connected user into the shape DisconnectDialog expects. Memoized so a
	// fresh object literal each render doesn't re-fire the dialog's analytics effect.
	const disconnectDialogUser = useMemo(
		() => ( {
			ID: currentUser?.id,
			login: currentUser?.username,
		} ),
		[ currentUser?.id, currentUser?.username ]
	);

	const handleDisconnectUser = useCallback( ( e?: MouseEvent< HTMLElement > ) => {
		e && e.preventDefault();
		setIsDisconnectUserDialogOpen( true );
	}, [] );

	const handleCloseDisconnectUserDialog = useCallback( () => {
		setIsDisconnectUserDialogOpen( false );
	}, [] );

	// A finished unlink leaves nothing to come back to, so close the action list behind it.
	const handleUnlinked = useCallback( () => {
		setIsDisconnectUserDialogOpen( false );
		onClose();
		onUnlinked();
	}, [ onClose, onUnlinked ] );

	const openTransferDialog = useCallback( ( e?: MouseEvent< HTMLElement > ) => {
		e && e.preventDefault();
		setTransferView( 'choosing' );
	}, [] );

	// Transferring is the way out of the owner-disconnect warning, so hand the user to
	// that flow rather than running a second copy of it inside the warning.
	const openTransferFromOwnerDialog = useCallback( () => {
		setIsDisconnectUserDialogOpen( false );
		setTransferView( 'choosing' );
	}, [] );

	const recordNewOwner = useCallback( () => {
		setTransferView( 'transferred' );
	}, [] );

	// Closing from anywhere starts the next open on the action list, so a finished
	// transfer cannot come back as the first thing the user sees.
	useEffect( () => {
		if ( ! isOpen ) {
			setTransferView( null );
			setIsTransferring( false );
		}
	}, [ isOpen ] );

	// Swapping the view removes whatever was focused, which otherwise drops focus to the
	// body and leaves a keyboard or screen reader user outside the dialog they are in.
	useEffect( () => {
		if ( isOpen ) {
			headingRef.current?.focus();
		}
	}, [ isOpen, transferView ] );

	// The dialog's own exit, which always closes it. It cannot read "Back": the step
	// has its own Back, and this does something else. Statements rather than a ternary
	// — the minifier folds two `__()` calls into one with a non-literal argument.
	let footerDismissLabel: string = __( 'Cancel', 'jetpack-connection-js' );
	if ( 'transferred' === transferView ) {
		footerDismissLabel = __( 'Close', 'jetpack-connection-js' );
	}

	const heading = transferView
		? __( 'Transfer connection ownership', 'jetpack-connection-js' )
		: title;

	return (
		<>
			{ isOpen && (
				<>
					<Modal
						title=""
						contentLabel={ heading }
						aria={ {
							labelledby: 'jp-connection__manage-dialog__heading',
						} }
						onRequestClose={ onClose }
						shouldCloseOnClickOutside={ 'transferred' === transferView }
						shouldCloseOnEsc={ 'transferred' === transferView }
						isDismissible={ false }
						className={ 'jp-connection__manage-dialog' }
					>
						<div className="jp-connection__manage-dialog__content">
							<h1 id="jp-connection__manage-dialog__heading" ref={ headingRef } tabIndex={ -1 }>
								{ heading }
							</h1>
							<Text className="jp-connection__manage-dialog__large-text">
								{ __(
									'At least one user must be connected for your Jetpack products to work properly.',
									'jetpack-connection-js'
								) }
							</Text>
							{ transferView && (
								<TransferConnectionOwnership
									apiRoot={ apiRoot }
									apiNonce={ apiNonce }
									onTransferred={ recordNewOwner }
									onBusyChange={ setIsTransferring }
									trackingContext={ context }
									trackingPlacement={ placement }
								/>
							) }
							{ ! transferView && canOfferTransfer && (
								<ManageConnectionActionCard
									title={ __( 'Transfer ownership to another admin', 'jetpack-connection-js' ) }
									onClick={ openTransferDialog }
									key="transfer"
									action="transfer"
									disabled={ isTransferring }
								/>
							) }
							{ ! transferView && isCurrentUserConnected && (
								<ManageConnectionActionCard
									title={ __( 'Disconnect my user account', 'jetpack-connection-js' ) }
									onClick={ handleDisconnectUser }
									key="unlink"
									action="unlink"
									disabled={ isTransferring }
								/>
							) }
							{ ! transferView && isCurrentUserAdmin && ! isWoASite() && (
								<ManageConnectionActionCard
									title={ __( 'Disconnect Jetpack', 'jetpack-connection-js' ) }
									onClick={ openDisconnectDialog }
									key="disconnect"
									action="disconnect"
									disabled={ isTransferring }
								/>
							) }
						</div>
						<HelpFooter
							onClose={ onClose }
							disabled={ isTransferring }
							dismissLabel={ footerDismissLabel }
						/>

						<DisconnectDialog
							apiRoot={ apiRoot }
							apiNonce={ apiNonce }
							onDisconnected={ onDisconnected }
							connectedPlugins={ connectedPlugins }
							connectedSiteId={ connectedSiteId }
							connectedUser={ disconnectDialogUser }
							isOpen={ isDisconnectDialogOpen }
							onClose={ closeDisconnectDialog }
							context={ context }
							placement={ placement }
						/>

						{ /* Mounted only while open, so a failed attempt cannot survive a reopen. */ }
						{ isDisconnectUserDialogOpen && (
							<DisconnectUserDialog
								isOpen
								onClose={ handleCloseDisconnectUserDialog }
								apiRoot={ apiRoot }
								apiNonce={ apiNonce }
								onUnlinked={ handleUnlinked }
								onTransferOwnership={ canOfferTransfer ? openTransferFromOwnerDialog : undefined }
								context={ context }
								placement={ placement }
							/>
						) }
					</Modal>
				</>
			) }
		</>
	);
};

interface HelpFooterProps {
	/** Callback function for when the cancel button is clicked. */
	onClose: () => void;
	/** Whether the cancel button is disabled. */
	disabled?: boolean;
	/** Label for the dismiss button, which depends on where it takes the user. */
	dismissLabel: string;
}

const HelpFooter = ( { onClose, disabled, dismissLabel }: HelpFooterProps ) => {
	return (
		<div className="jp-row jp-connection__manage-dialog__actions">
			<div className="jp-connection__manage-dialog__text-wrap lg-col-span-9 md-col-span-7 sm-col-span-3">
				{ /* TODO add click tracks */ }
				<SharedHelpFooter namespace="jp-connection__manage-dialog" />
			</div>
			<div className="jp-connection__manage-dialog__button-wrap lg-col-span-3 md-col-span-1 sm-col-span-1">
				<Button
					variant="outline"
					onClick={ onClose }
					className="jp-connection__manage-dialog__btn-dismiss"
					disabled={ disabled }
				>
					{ dismissLabel }
				</Button>
			</div>
		</div>
	);
};

export default ManageConnectionDialog;
