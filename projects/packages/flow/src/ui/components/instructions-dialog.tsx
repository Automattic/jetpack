import { __ } from '@wordpress/i18n';
import { Button, Dialog, Stack, Text } from '@wordpress/ui';
import type { Integration } from '../types';

type Props = { instructions: NonNullable< Integration[ 'instructions' ] > };

/** How to let a connected account write to someone. */
export function InstructionsDialog( { instructions }: Props ) {
	return (
		<Dialog.Root>
			<Dialog.Trigger render={ <Button variant="minimal" size="compact" /> }>
				{ __( 'Instructions', 'jetpack-flow-pkg' ) }
			</Dialog.Trigger>
			<Dialog.Popup size="small">
				<Dialog.Header>
					<Dialog.Title>{ __( 'Instructions', 'jetpack-flow-pkg' ) }</Dialog.Title>
					<Dialog.CloseIconButton />
				</Dialog.Header>
				<Dialog.Content>
					<Stack direction="column" gap="lg">
						{ instructions.map( ( { label, text } ) => (
							<Stack key={ label } direction="column" gap="xs">
								<Text variant="heading-sm">{ label }</Text>
								<Text>{ text }</Text>
							</Stack>
						) ) }
						<Text>{ __( 'Then press Test to see who it can send to.', 'jetpack-flow-pkg' ) }</Text>
					</Stack>
				</Dialog.Content>
			</Dialog.Popup>
		</Dialog.Root>
	);
}
