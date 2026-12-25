import { useId, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, Dialog, InputControl, Notice, Stack, Text, TextareaControl } from '@wordpress/ui';
import { addService } from '../api';
import type { FormEvent } from 'react';

/**
 * Button and dialog for adding a service Flow does not know. The site's AI writes its definition.
 *
 * @param root0         - Props.
 * @param root0.onAdded - Called once the service is saved.
 * @return The button.
 */
export function ServiceDialog( { onAdded }: { onAdded: () => Promise< void > } ) {
	const formId = useId();
	const [ open, setOpen ] = useState( false );
	const [ description, setDescription ] = useState( '' );
	const [ docsUrl, setDocsUrl ] = useState( '' );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( '' );

	const submit = async ( event: FormEvent ) => {
		event.preventDefault();
		setSaving( true );
		setError( '' );
		try {
			await addService( description, docsUrl );
			await onAdded();
			setDescription( '' );
			setDocsUrl( '' );
			setOpen( false );
		} catch ( e ) {
			setError(
				( e as Error )?.message || __( 'Something went wrong. Try again.', 'jetpack-flow-pkg' )
			);
		}
		setSaving( false );
	};

	return (
		<Dialog.Root open={ open } onOpenChange={ setOpen }>
			<Dialog.Trigger render={ <Button variant="outline" size="compact" /> }>
				{ __( 'Add a service', 'jetpack-flow-pkg' ) }
			</Dialog.Trigger>
			<Dialog.Popup>
				<Dialog.Header>
					<Dialog.Title>{ __( 'Add a service', 'jetpack-flow-pkg' ) }</Dialog.Title>
					<Dialog.CloseIconButton />
				</Dialog.Header>
				<Dialog.Content>
					<form id={ formId } onSubmit={ submit }>
						<Stack direction="column" gap="lg">
							<Text>
								{ __(
									'AI works out how to talk to the service. You enter its keys afterwards, so leave them out here.',
									'jetpack-flow-pkg'
								) }
							</Text>
							<TextareaControl
								label={ __( 'Which service, and what should it do?', 'jetpack-flow-pkg' ) }
								description={ __(
									'For example: Zapier, to send new orders to a Zap.',
									'jetpack-flow-pkg'
								) }
								required
								value={ description }
								onValueChange={ setDescription }
							/>
							<InputControl
								type="url"
								label={ __( 'Link to its API documentation (optional)', 'jetpack-flow-pkg' ) }
								value={ docsUrl }
								onValueChange={ setDocsUrl }
							/>
							{ error && (
								<Notice.Root intent="error">
									<Notice.Description>{ error }</Notice.Description>
								</Notice.Root>
							) }
						</Stack>
					</form>
				</Dialog.Content>
				<Dialog.Footer>
					<Dialog.Action variant="minimal">{ __( 'Cancel', 'jetpack-flow-pkg' ) }</Dialog.Action>
					<Button type="submit" form={ formId } loading={ saving }>
						{ __( 'Add', 'jetpack-flow-pkg' ) }
					</Button>
				</Dialog.Footer>
			</Dialog.Popup>
		</Dialog.Root>
	);
}
