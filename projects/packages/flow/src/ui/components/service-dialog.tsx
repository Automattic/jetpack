import { useId, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, Dialog, Notice, Stack, Text, TextareaControl } from '@wordpress/ui';
import { addService } from '../api';
import { newService, toDefinition } from '../service-draft';
import { quoteTokens } from '../tokens';
import { ServiceForm } from './service-form';
import type { FormEvent } from 'react';

/**
 * Button and dialog for adding a service Flow does not know, by describing it to the site's AI or in a form.
 *
 * @param root0         - Props.
 * @param root0.onAdded - Called once the service is saved.
 * @return The button.
 */
export function ServiceDialog( { onAdded }: { onAdded: () => Promise< void > } ) {
	const formId = useId();
	const [ open, setOpen ] = useState( false );
	const [ manual, setManual ] = useState( false );
	const [ description, setDescription ] = useState( '' );
	const [ service, setService ] = useState( newService );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( '' );

	const submit = async ( event: FormEvent ) => {
		event.preventDefault();
		setSaving( true );
		setError( '' );
		try {
			await addService( manual ? { definition: toDefinition( service ) } : { description } );
			await onAdded();
			setDescription( '' );
			setService( newService() );
			setManual( false );
			setOpen( false );
		} catch ( e ) {
			setError(
				( e as Error )?.message || __( 'Something went wrong. Try again.', 'jetpack-flow-pkg' )
			);
		}
		setSaving( false );
	};

	const switchForm = () => {
		setError( '' );
		setManual( ! manual );
	};

	return (
		<Dialog.Root open={ open } onOpenChange={ setOpen }>
			<Dialog.Trigger render={ <Button variant="outline" size="compact" /> }>
				{ __( 'Add a service', 'jetpack-flow-pkg' ) }
			</Dialog.Trigger>
			<Dialog.Popup size={ manual ? 'large' : 'medium' }>
				<Dialog.Header>
					<Dialog.Title>{ __( 'Add a service', 'jetpack-flow-pkg' ) }</Dialog.Title>
					<Dialog.CloseIconButton />
				</Dialog.Header>
				<Dialog.Content>
					<form id={ formId } onSubmit={ submit }>
						<Stack direction="column" gap="lg">
							{ manual ? (
								<ServiceForm service={ service } onChange={ setService } />
							) : (
								<>
									<Text>
										{ __(
											'AI works out how to talk to the service, then you enter any keys it needs.',
											'jetpack-flow-pkg'
										) }
									</Text>
									<TextareaControl
										label={ __( 'Which service, and what should it do?', 'jetpack-flow-pkg' ) }
										description={ __(
											'Name the service and say what to send or receive. If it is not widely known, include a link to its API documentation.',
											'jetpack-flow-pkg'
										) }
										required
										value={ description }
										onValueChange={ setDescription }
									/>
								</>
							) }
							{ error && (
								<Notice.Root intent="error">
									<Notice.Description>{ quoteTokens( error ) }</Notice.Description>
								</Notice.Root>
							) }
						</Stack>
					</form>
				</Dialog.Content>
				<Dialog.Footer>
					<Stack justify="space-between" gap="sm" className="jetpack-flow-dialog-footer">
						<Button variant="minimal" disabled={ saving } onClick={ switchForm }>
							{ manual
								? __( 'Describe with AI', 'jetpack-flow-pkg' )
								: __( 'Add manually', 'jetpack-flow-pkg' ) }
						</Button>
						<Stack gap="sm">
							<Dialog.Action variant="minimal">
								{ __( 'Cancel', 'jetpack-flow-pkg' ) }
							</Dialog.Action>
							<Button type="submit" form={ formId } loading={ saving }>
								{ __( 'Add', 'jetpack-flow-pkg' ) }
							</Button>
						</Stack>
					</Stack>
				</Dialog.Footer>
			</Dialog.Popup>
		</Dialog.Root>
	);
}
