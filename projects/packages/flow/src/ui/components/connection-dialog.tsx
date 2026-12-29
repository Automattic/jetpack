import { useId, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Button, Dialog, InputControl, Link, Notice, Stack } from '@wordpress/ui';
import { saveConnection, testConnection } from '../api';
import { noAutofill } from '../no-autofill';
import { SecretInput } from './secret-input';
import type { Connection, Integration } from '../types';
import type { FormEvent } from 'react';

type Props = {
	integration: Integration;
	/** The connection to edit; leave out to add one. */
	connection?: Connection;
	/** Whether the service already has a connection. */
	another?: boolean;
	/** Text of the button, when not the usual one. */
	label?: string;
	/** The keys are saved, but the service may still refuse them. */
	onSaved: ( connection: Connection ) => Promise< void > | void;
	/** The service accepted the keys. */
	onConnected?: ( connection: Connection ) => void;
};

/**
 * Help without a link. Help with one goes in `details`, as descriptions must be plain text.
 *
 * @param field - Connection field.
 * @return The help text, if it has no link.
 */
const plainHelp = ( field: Integration[ 'fields' ][ number ] ) =>
	field.help_url ? undefined : field.help;

/** Button and dialog for entering a service's keys. The keys are checked with the service on save. */
export function ConnectionDialog( {
	integration,
	connection,
	another,
	label,
	onSaved,
	onConnected,
}: Props ) {
	const formId = useId();
	const [ open, setOpen ] = useState( false );
	// Set once saved, so that correcting a refused key does not add a second connection.
	const [ savedId, setSavedId ] = useState( connection?.id );
	const [ fields, setFields ] = useState< Record< string, string > >( {} );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( '' );

	const onOpenChange = ( next: boolean ) => {
		if ( next ) {
			setSavedId( connection?.id );
			setFields( { ...connection?.settings } );
			setError( '' );
		} else {
			setFields( {} );
		}
		setOpen( next );
	};

	const submit = async ( event: FormEvent ) => {
		event.preventDefault();
		setSaving( true );
		setError( '' );
		try {
			// An empty secret means "keep the saved one", which the server does for fields left out.
			const values = Object.fromEntries(
				Object.entries( fields ).filter(
					( [ name, value ] ) =>
						value !== '' || ! integration.fields.find( f => f.name === name )?.secret
				)
			);
			const saved = await saveConnection( integration.id, values, savedId );
			setSavedId( saved.id );
			await onSaved( saved );
			await testConnection( saved.id );
			onOpenChange( false );
			onConnected?.( saved );
		} catch ( e ) {
			setError(
				( e as Error )?.message || __( 'Something went wrong. Try again.', 'jetpack-flow-pkg' )
			);
		}
		setSaving( false );
	};

	const newText = another
		? __( 'Connect another', 'jetpack-flow-pkg' )
		: __( 'Connect', 'jetpack-flow-pkg' );
	const triggerText = label ?? ( connection ? __( 'Edit', 'jetpack-flow-pkg' ) : newText );

	return (
		<Dialog.Root open={ open } onOpenChange={ onOpenChange }>
			<Dialog.Trigger
				render={
					<Button variant={ connection && ! label ? 'minimal' : 'outline' } size="compact" />
				}
			>
				{ triggerText }
			</Dialog.Trigger>
			<Dialog.Popup>
				<Dialog.Header>
					<Dialog.Title>
						{ connection && ! label
							? sprintf(
									/* translators: %s: name of a connection. */
									__( 'Edit “%s”', 'jetpack-flow-pkg' ),
									connection.label
								)
							: sprintf(
									/* translators: %s: service name, such as WhatsApp. */
									__( 'Connect %s', 'jetpack-flow-pkg' ),
									integration.label
								) }
					</Dialog.Title>
					<Dialog.CloseIconButton />
				</Dialog.Header>
				<Dialog.Content>
					<form id={ formId } onSubmit={ submit }>
						<Stack direction="column" gap="lg">
							{ integration.fields.map( field => {
								const props = {
									...noAutofill,
									label: field.label,
									description:
										field.secret && savedId
											? __( 'Leave empty to keep the saved one.', 'jetpack-flow-pkg' )
											: plainHelp( field ),
									details: field.help_url && (
										<>
											{ field.help }{ ' ' }
											<Link href={ field.help_url } openInNewTab>
												{ field.help_link || __( 'Setup guide', 'jetpack-flow-pkg' ) }
											</Link>
										</>
									),
									required: field.required && ! ( field.secret && savedId ),
									value: fields[ field.name ] ?? '',
									onValueChange: ( next: string ) =>
										setFields( current => ( { ...current, [ field.name ]: next } ) ),
								};
								return field.secret ? (
									<SecretInput key={ field.name } { ...props } autoComplete="new-password" />
								) : (
									<InputControl key={ field.name } { ...props } autoComplete="off" />
								);
							} ) }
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
						{ __( 'Save and test', 'jetpack-flow-pkg' ) }
					</Button>
				</Dialog.Footer>
			</Dialog.Popup>
		</Dialog.Root>
	);
}
