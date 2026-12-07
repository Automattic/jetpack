/**
 * External dependencies
 */
import { __, sprintf } from '@wordpress/i18n';
import { Notice, Stack } from '@wordpress/ui';
/**
 * Internal dependencies
 */
import CandidateIdentity from './candidate-identity';
import PlanOwnershipNote from './plan-ownership-note';
import './style.scss';
import type { ConnectionOwnerCandidate } from './use-ownership-transfer';

export interface TransferDoneStepProps {
	/** The administrator who now owns the connection. */
	candidate: ConnectionOwnerCandidate;
	/** Whether the viewer owned the connection before the transfer. */
	isViewerOwner?: boolean;
	/** Whether the viewer is the administrator who now owns the connection. */
	isViewerNewOwner?: boolean;
}

/**
 * What the transfer means for the viewer.
 *
 * @param {TransferDoneStepProps} props - Component props.
 * @return {string} Message to show.
 */
const doneMessage = ( { candidate, isViewerOwner, isViewerNewOwner }: TransferDoneStepProps ) => {
	if ( isViewerNewOwner ) {
		return __( "You're now the connection owner.", 'jetpack-connection-js' );
	}

	if ( isViewerOwner ) {
		return sprintf(
			/* translators: %s: display name of the new connection owner. */
			__(
				"%s is now the connection owner. You're still connected as a regular user.",
				'jetpack-connection-js'
			),
			candidate.displayName
		);
	}

	return sprintf(
		/* translators: %s: display name of the new connection owner. */
		__( '%s is now the connection owner.', 'jetpack-connection-js' ),
		candidate.displayName
	);
};

/**
 * Confirmation that WordPress.com accepted the new owner.
 *
 * @param {TransferDoneStepProps} props - Component props.
 * @return {import('react').ReactNode} The TransferDoneStep component.
 */
const TransferDoneStep = ( {
	candidate,
	isViewerOwner,
	isViewerNewOwner,
}: TransferDoneStepProps ) => (
	<Stack direction="column" gap="lg" className="jp-connection__transfer-ownership">
		<CandidateIdentity
			displayName={ candidate.displayName }
			login={ candidate.login }
			email={ candidate.email }
			avatar={ candidate.avatar }
		/>

		<Notice.Root intent="success">
			<Notice.Description>
				{ doneMessage( { candidate, isViewerOwner, isViewerNewOwner } ) }
			</Notice.Description>
		</Notice.Root>

		<PlanOwnershipNote />
	</Stack>
);

export default TransferDoneStep;
