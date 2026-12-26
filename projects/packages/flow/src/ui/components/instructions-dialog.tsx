import { __ } from '@wordpress/i18n';
import { Button, Dialog, Link, Stack, Text } from '@wordpress/ui';
import type { Integration } from '../types';

type Props = { instructions: NonNullable< Integration[ 'instructions' ] > };

/** Who a connected account can write to, and what that takes. */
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
						{ instructions.map( ( { label, text, url } ) => (
							<Stack key={ label } direction="column" gap="xs">
								<Text variant="heading-sm">{ label }</Text>
								<Text>
									{ text }{ ' ' }
									{ url && (
										<Link href={ url } openInNewTab>
											{ __( 'Learn more', 'jetpack-flow-pkg' ) }
										</Link>
									) }
								</Text>
							</Stack>
						) ) }
					</Stack>
				</Dialog.Content>
			</Dialog.Popup>
		</Dialog.Root>
	);
}
