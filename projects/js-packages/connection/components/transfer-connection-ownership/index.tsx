/**
 * External dependencies
 */
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { Button, Stack } from '@wordpress/ui';
import { useEffect, useState } from 'react';
/**
 * Internal dependencies
 */
import { STORE_ID } from '../../state/store';
import { isConnectionOwner, type ConnectionScriptData } from '../../types';
import OwnerCandidateList from './candidate-list';
import TransferConfirmStep from './confirm-step';
import TransferDoneStep from './done-step';
import useOwnershipTransfer, { type ConnectionOwnerCandidate } from './use-ownership-transfer';
import type { ConnectionPlacement } from '../../helpers/connection-tracking.ts';

export type { ConnectionOwnerCandidate };

type StoreSelector = ( storeId: string ) => Record< string, ( ...args: unknown[] ) => unknown >;

export interface TransferConnectionOwnershipProps {
	/** API root URL. */
	apiRoot: string;
	/** API nonce. */
	apiNonce: string;
	/** Called as soon as WordPress.com accepts the new owner. */
	onTransferred?: ( newOwnerId: number ) => void;
	/** Called while a transfer is in flight, so a host can hold its own exits shut. */
	onBusyChange?: ( isBusy: boolean ) => void;
	/** Surface to report Tracks events as, e.g. 'connectors'. Sent as null when omitted. */
	trackingContext?: string;
	/** Where on the page the flow sits, e.g. 'header'. Sent as `placement` when set. */
	trackingPlacement?: ConnectionPlacement;
	/** Local user IDs to leave out of the candidates, such as users the page is about to delete. */
	excludeCandidateIds?: number[];
}

/**
 * Hand this site's WordPress.com connection to another connected administrator.
 *
 * Carries the whole choose → confirm → done flow and its own actions.
 *
 * @param {TransferConnectionOwnershipProps} props - Component props.
 * @return {import('react').ReactNode} The TransferConnectionOwnership component.
 */
const TransferConnectionOwnership = ( {
	apiRoot,
	apiNonce,
	onTransferred,
	onBusyChange,
	trackingContext,
	trackingPlacement,
	excludeCandidateIds,
}: TransferConnectionOwnershipProps ) => {
	const {
		candidates,
		selectedId,
		setSelectedId,
		selectedCandidate,
		step,
		confirm,
		back,
		transfer,
		isTransferring,
		error,
	} = useOwnershipTransfer( {
		apiRoot,
		apiNonce,
		onTransferred,
		trackingContext,
		trackingPlacement,
		excludeCandidateIds,
	} );

	// Null only while the request is in flight: a failure resolves to an empty list.
	const isLoading = null === candidates;
	const hasCandidates = !! candidates?.length;

	useEffect( () => {
		onBusyChange?.( isTransferring );
	}, [ isTransferring, onBusyChange ] );
	const currentUser = useSelect(
		( select: StoreSelector ) =>
			(
				select( STORE_ID ).getUserConnectionData() as
					Partial< ConnectionScriptData[ 'userConnectionData' ] > | undefined
			 )?.currentUser,
		[]
	);
	// Settled on mount: a completed transfer moves isMaster, and the done step describes the viewer as they were.
	const [ isViewerOwner ] = useState( () => !! currentUser?.isMaster );
	// The store answers for the site; the copy says "you're", so only the owner gets it.
	const hasProtectedOwner = useSelect(
		( select: StoreSelector ) => !! select( STORE_ID ).getHasProtectedOwner(),
		[]
	);
	const isProtectedOwner = isViewerOwner && hasProtectedOwner;
	const isViewerNewOwner = !! selectedCandidate && selectedCandidate.id === currentUser?.id;
	const currentOwner = useSelect( ( select: StoreSelector ) => {
		const owner = select( STORE_ID ).getConnectionOwner();
		return isConnectionOwner( owner ) ? owner : null;
	}, [] );

	if ( 'done' === step && selectedCandidate ) {
		return (
			<Stack direction="column" gap="lg" className="jp-connection__transfer-ownership-form">
				<TransferDoneStep
					candidate={ selectedCandidate }
					isViewerOwner={ isViewerOwner }
					isViewerNewOwner={ isViewerNewOwner }
				/>
			</Stack>
		);
	}

	if ( 'confirm' === step && selectedCandidate ) {
		// "anyway" acknowledges the warning above it on a protected-owner site.
		let confirmLabel: string = __( 'Transfer ownership', 'jetpack-connection-js' );
		if ( isProtectedOwner ) {
			confirmLabel = __( 'Transfer anyway', 'jetpack-connection-js' );
		}

		return (
			<Stack direction="column" gap="lg" className="jp-connection__transfer-ownership-form">
				<TransferConfirmStep
					candidate={ selectedCandidate }
					currentOwner={ currentOwner }
					isViewerOwner={ isViewerOwner }
					isViewerNewOwner={ isViewerNewOwner }
					isProtectedOwner={ isProtectedOwner }
					error={ error }
				/>

				<Stack
					direction="row"
					align="center"
					gap="sm"
					className="jp-connection__transfer-ownership__actions"
				>
					<Button variant="minimal" onClick={ back } disabled={ isTransferring }>
						{ __( 'Back', 'jetpack-connection-js' ) }
					</Button>
					<Button
						variant="solid"
						onClick={ transfer }
						loading={ isTransferring }
						loadingAnnouncement={ __( 'Transferring ownership…', 'jetpack-connection-js' ) }
					>
						{ confirmLabel }
					</Button>
				</Stack>
			</Stack>
		);
	}

	return (
		<Stack direction="column" gap="lg" className="jp-connection__transfer-ownership-form">
			<OwnerCandidateList
				candidates={ candidates }
				selectedId={ selectedId }
				onSelect={ setSelectedId }
				error={ error }
			/>

			{ ( isLoading || hasCandidates ) && (
				<Stack
					direction="row"
					align="center"
					gap="sm"
					className="jp-connection__transfer-ownership__actions"
				>
					<Button variant="solid" onClick={ confirm } disabled={ ! selectedId }>
						{ __( 'Continue', 'jetpack-connection-js' ) }
					</Button>
				</Stack>
			) }
		</Stack>
	);
};

export default TransferConnectionOwnership;
