import { __, sprintf } from '@wordpress/i18n';
import { AlertDialog, CheckboxControl } from '@wordpress/ui';
import { useCallback, useState } from 'react';
import { DeleteProductsError, useDeleteProducts } from '../../data/memberships';
import { showSuccessSnackbar } from '../../data/notices';
import { trackPaymentsEvent } from '../../data/tracking';
import type { Plan } from './plans';

/**
 * Confirms deleting a plan, optionally cancelling its subscriptions.
 *
 * @param props               - Component props.
 * @param props.plan          - The plan, with a tier's annual product.
 * @param props.hidesFreeTier - Whether deleting it takes the free tier out of the list.
 * @param props.onClose       - Called once the dialog should go.
 * @return The dialog.
 */
export default function DeletePlanDialog( {
	plan,
	hidesFreeTier = false,
	onClose,
}: {
	plan: Plan;
	hidesFreeTier?: boolean;
	onClose: () => void;
} ) {
	const [ cancelSubscriptions, setCancelSubscriptions ] = useState( false );
	const [ remainingIds, setRemainingIds ] = useState( () => [
		plan.product.id,
		...( plan.annual ? [ plan.annual.id ] : [] ),
	] );
	const deleteProducts = useDeleteProducts();
	// Once a product is gone, a retry must cancel (or keep) subscriptions the same way.
	const isPartlyDeleted = remainingIds.length < ( plan.annual ? 2 : 1 );

	const onOpenChange = useCallback(
		( open: boolean ) => {
			if ( ! open ) {
				onClose();
			}
		},
		[ onClose ]
	);

	const onConfirm = useCallback( async () => {
		try {
			await deleteProducts.mutateAsync( { ids: remainingIds, cancelSubscriptions } );
			trackPaymentsEvent( 'plan_delete', { cancel_subscriptions: cancelSubscriptions } );
			showSuccessSnackbar(
				/* translators: %s: the plan's name. */
				sprintf( __( 'Plan “%s” deleted.', 'jetpack-monetize' ), plan.product.title )
			);
		} catch ( error ) {
			if ( error instanceof DeleteProductsError ) {
				setRemainingIds( error.failedIds );
			}
			return {
				close: false,
				error:
					( error as Error ).message ||
					__( 'The plan could not be deleted. Please try again.', 'jetpack-monetize' ),
			};
		}
	}, [ cancelSubscriptions, deleteProducts, plan.product.title, remainingIds ] );

	return (
		<AlertDialog.Root open onOpenChange={ onOpenChange } onConfirm={ onConfirm }>
			<AlertDialog.Popup
				intent="irreversible"
				title={ __( 'Delete plan?', 'jetpack-monetize' ) }
				description={ sprintf(
					hidesFreeTier
						? /* translators: %s: the plan's name. */
							__(
								'Deleting “%s” won’t affect existing subscribers, who will continue to be charged unless you cancel their subscriptions too. It’s your last paid newsletter tier, so the Free tier will be removed too. Add a tier again to bring it back.',
								'jetpack-monetize'
							)
						: /* translators: %s: the plan's name. */
							__(
								'Deleting “%s” won’t affect existing subscribers, who will continue to be charged unless you cancel their subscriptions too.',
								'jetpack-monetize'
							),
					plan.product.title
				) }
				confirmButtonText={ __( 'Delete', 'jetpack-monetize' ) }
			>
				<div className="jp-monetize-payments__delete-options jp-monetize-payments__checkbox-row">
					<CheckboxControl
						label={ __( 'Cancel existing subscriptions', 'jetpack-monetize' ) }
						checked={ cancelSubscriptions }
						onCheckedChange={ setCancelSubscriptions }
						disabled={ deleteProducts.isPending || isPartlyDeleted }
					/>
				</div>
			</AlertDialog.Popup>
		</AlertDialog.Root>
	);
}
