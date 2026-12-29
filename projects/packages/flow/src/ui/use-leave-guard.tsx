import { useCallback, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { AlertDialog } from '@wordpress/ui';

/**
 * Asks before unsaved changes are lost.
 *
 * @param hasChanges - Whether there is something to lose.
 * @return A function that does what leaves the page, at once or after a yes, and the dialog to render.
 */
export function useLeaveGuard( hasChanges: boolean ) {
	const [ pending, setPending ] = useState< { leave: () => void } | null >( null );

	useEffect( () => {
		if ( ! hasChanges ) {
			return undefined;
		}
		const warn = ( event: BeforeUnloadEvent ) => event.preventDefault();
		window.addEventListener( 'beforeunload', warn );
		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ hasChanges ] );

	const guard = useCallback(
		( leave: () => void ) => ( hasChanges ? setPending( { leave } ) : leave() ),
		[ hasChanges ]
	);

	const dialog = (
		<AlertDialog.Root
			open={ !! pending }
			onOpenChange={ open => ! open && setPending( null ) }
			onConfirm={ () => pending?.leave() }
		>
			<AlertDialog.Popup
				intent="irreversible"
				title={ __( 'Discard unsaved changes?', 'jetpack-flow-pkg' ) }
				description={ __( 'Your changes to the settings are not saved yet.', 'jetpack-flow-pkg' ) }
				confirmButtonText={ __( 'Discard changes', 'jetpack-flow-pkg' ) }
				cancelButtonText={ __( 'Keep editing', 'jetpack-flow-pkg' ) }
			/>
		</AlertDialog.Root>
	);

	return { guard, dialog };
}
