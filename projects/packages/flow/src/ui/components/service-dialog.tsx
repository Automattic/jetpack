import { useId, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, Dialog, Notice, Stack } from '@wordpress/ui';
import { addService } from '../api';
import { newService, toDefinition } from '../service-draft';
import { quoteTokens } from '../tokens';
import { ServiceForm } from './service-form';
import type { FormEvent } from 'react';

/**
 * Button and dialog for adding a service Flow does not know, by filling in all its settings.
 *
 * @param root0         - Props.
 * @param root0.onAdded - Called once the service is saved.
 * @return The button.
 */
export function ServiceDialog( { onAdded }: { onAdded: () => Promise< void > } ) {
	const formId = useId();
	const [ open, setOpen ] = useState( false );
	const [ service, setService ] = useState( newService );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( '' );

	const submit = async ( event: FormEvent ) => {
		event.preventDefault();
		setSaving( true );
		setError( '' );
		try {
			await addService( { definition: toDefinition( service ) } );
			await onAdded();
			setService( newService() );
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
			<Dialog.Trigger render={ <Button variant="outline" /> }>
				{ __( 'Add manually', 'jetpack-flow-pkg' ) }
			</Dialog.Trigger>
			<Dialog.Popup size="large">
				<Dialog.Header>
					<Dialog.Title>{ __( 'Add a service', 'jetpack-flow-pkg' ) }</Dialog.Title>
					<Dialog.CloseIconButton />
				</Dialog.Header>
				<Dialog.Content>
					<form id={ formId } onSubmit={ submit }>
						<Stack direction="column" gap="lg">
							<ServiceForm service={ service } onChange={ setService } />
							{ error && (
								<Notice.Root intent="error">
									<Notice.Description>{ quoteTokens( error ) }</Notice.Description>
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
