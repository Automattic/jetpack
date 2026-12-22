import { __ } from '@wordpress/i18n';
import { closeSmall } from '@wordpress/icons';
import { AlertDialog, IconButton } from '@wordpress/ui';
import { useRef } from 'react';
import type useSendToAgent from './use-send-to-agent';
import type { JSX } from 'react';
import './style.scss';

type UnsavedChangesDialogProps = {
	unsavedChanges: ReturnType< typeof useSendToAgent >[ 'unsavedChanges' ];
};

/**
 * Asks what to do with a live post's unsaved changes before an outside agent reads it.
 *
 * @param {UnsavedChangesDialogProps} props - Component props.
 * @return {JSX.Element} The dialog, closed unless a hand-off is waiting.
 */
export default function UnsavedChangesDialog( {
	unsavedChanges,
}: UnsavedChangesDialogProps ): JSX.Element {
	const dialogRef = useRef< HTMLDivElement >( null );

	return (
		<AlertDialog.Root
			open={ !! unsavedChanges }
			onOpenChange={ ( isOpen, details ) => {
				if ( isOpen ) {
					return;
				}
				// The dialog's second button closes it; Escape closes it too, and only cancels.
				if ( details?.reason === 'close-press' ) {
					unsavedChanges?.continue( false );
				} else {
					unsavedChanges?.cancel();
				}
			} }
			onConfirm={ () => {
				unsavedChanges?.continue( true );
			} }
		>
			<AlertDialog.Popup
				ref={ dialogRef }
				// The close button comes first in the dialog, so focus would land there.
				initialFocus={ () =>
					dialogRef.current?.querySelector< HTMLElement >(
						'button:not(.jetpack-ai-unsaved-changes__close)'
					) ?? true
				}
				title={ __( 'Update the post first?', 'jetpack' ) }
				description={ __(
					'Your agent reads the saved post, so it won’t see the changes you haven’t saved. Updating makes them live.',
					'jetpack'
				) }
				confirmButtonText={ __( 'Update and continue', 'jetpack' ) }
				cancelButtonText={ __( 'Continue without updating', 'jetpack' ) }
			>
				<IconButton
					className="jetpack-ai-unsaved-changes__close"
					variant="minimal"
					tone="neutral"
					size="compact"
					icon={ closeSmall }
					label={ __( 'Close', 'jetpack' ) }
					onClick={ () => unsavedChanges?.cancel() }
				/>
			</AlertDialog.Popup>
		</AlertDialog.Root>
	);
}
