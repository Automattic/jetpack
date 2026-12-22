import { AlertDialog } from '@wordpress/ui';
import type { JSX } from 'react';

export type Confirmation = {
	title: string;
	/** Gets the name of the agent that would do it. */
	getDescription: ( agentName: string ) => string;
	confirmButtonText: string;
};

/**
 * Asks before a task replaces what the user already has.
 *
 * @param {object}       props              - Component props.
 * @param {Confirmation} props.confirmation - What to ask.
 * @param {string}       props.agentName    - The agent that would do it.
 * @param {boolean}      props.isOpen       - Whether the question shows.
 * @param {Function}     props.onClose      - Called when it closes, whatever the answer.
 * @param {Function}     props.onConfirm    - Runs the task.
 * @return {JSX.Element} The dialog.
 */
export default function ConfirmDialog( {
	confirmation,
	agentName,
	isOpen,
	onClose,
	onConfirm,
}: {
	confirmation: Confirmation;
	agentName: string;
	isOpen: boolean;
	onClose: () => void;
	onConfirm: () => void;
} ): JSX.Element {
	return (
		<AlertDialog.Root
			open={ isOpen }
			onOpenChange={ open => {
				if ( ! open ) {
					onClose();
				}
			} }
			onConfirm={ onConfirm }
		>
			<AlertDialog.Popup
				title={ confirmation.title }
				description={ confirmation.getDescription( agentName ) }
				confirmButtonText={ confirmation.confirmButtonText }
			/>
		</AlertDialog.Root>
	);
}
