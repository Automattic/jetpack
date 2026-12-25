import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { AlertDialog, Button, InputControl, Stack, Text } from '@wordpress/ui';
import { deleteService } from '../api';
import type { Integration } from '../types';

type Props = {
	service: Integration;
	/** Whether it has saved keys, which must be deleted first. */
	connected: boolean;
	onDeleted: () => Promise< void >;
};

/** What an added service does, where it sends data, and the address for its webhooks. */
export function ServiceDetails( { service, connected, onDeleted }: Props ) {
	const [ copied, setCopied ] = useState( false );

	const copy = async () => {
		await navigator.clipboard.writeText( service.webhook_url ?? '' );
		setCopied( true );
	};

	const remove = async () => {
		try {
			await deleteService( service.id );
			await onDeleted();
		} catch ( error ) {
			return { error: ( error as Error )?.message };
		}
	};

	return (
		<Stack direction="column" gap="md">
			{ service.description && <Text>{ service.description }</Text> }
			{ !! service.sends_to?.length && (
				<Text variant="body-sm">
					{ sprintf(
						/* translators: %s: list of domains. */
						__( 'Sends data and keys only to: %s', 'jetpack-flow-pkg' ),
						service.sends_to.join( ', ' )
					) }
				</Text>
			) }
			{ service.webhook_url && (
				<Stack direction="column" gap="sm" align="start">
					<InputControl
						readOnly
						label={ __( 'Address for incoming events', 'jetpack-flow-pkg' ) }
						description={ __(
							'Paste it into the service to start flows from there. Keep it private: anyone who has it can start them.',
							'jetpack-flow-pkg'
						) }
						value={ service.webhook_url }
					/>
					<Button variant="outline" size="compact" onClick={ copy }>
						{ copied ? __( 'Copied', 'jetpack-flow-pkg' ) : __( 'Copy', 'jetpack-flow-pkg' ) }
					</Button>
				</Stack>
			) }
			{ ! connected && (
				<Stack>
					<AlertDialog.Root onConfirm={ remove }>
						<AlertDialog.Trigger render={ <Button variant="minimal" size="compact" /> }>
							{ __( 'Remove service', 'jetpack-flow-pkg' ) }
						</AlertDialog.Trigger>
						<AlertDialog.Popup
							intent="irreversible"
							title={ sprintf(
								/* translators: %s: service name. */
								__( 'Remove “%s”?', 'jetpack-flow-pkg' ),
								service.label
							) }
							description={ __(
								'Its actions and its address for incoming events stop working.',
								'jetpack-flow-pkg'
							) }
							confirmButtonText={ __( 'Remove', 'jetpack-flow-pkg' ) }
						/>
					</AlertDialog.Root>
				</Stack>
			) }
		</Stack>
	);
}
