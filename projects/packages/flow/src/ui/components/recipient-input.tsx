import { useEffect, useState } from '@wordpress/element';
import { Autocomplete, Field } from '@wordpress/ui';
import { fetchRecipients } from '../api';
import { noAutofill } from '../no-autofill';
import type { Option } from '../types';

type Props = { connection: string; value: string; onChange: ( value: string ) => void };

const matches = ( { label, value }: Option, query: string ) =>
	`${ label } ${ value }`.toLowerCase().includes( query.trim().toLowerCase() );

/** An ID to type, or to find by the name of the person or channel. */
export function RecipientInput( { connection, value, onChange }: Props ) {
	const [ recipients, setRecipients ] = useState< Option[] >( [] );

	useEffect( () => {
		let current = true;
		setRecipients( [] );
		if ( connection ) {
			// Typing an ID works without suggestions.
			fetchRecipients( connection )
				.then( found => current && setRecipients( found ) )
				.catch( () => {} );
		}
		return () => {
			current = false;
		};
	}, [ connection ] );

	const chosen = recipients.find( recipient => recipient.value === value.trim() );

	return (
		<>
			<Autocomplete.Root
				items={ recipients }
				value={ value }
				onValueChange={ onChange }
				itemToStringValue={ ( recipient: Option ) => recipient.value }
				filter={ matches }
				openOnInputClick
			>
				<Autocomplete.Input { ...noAutofill } />
				{ /* An empty popup would still draw its border. */ }
				{ recipients.some( recipient => matches( recipient, value ) ) && (
					<Autocomplete.Popup>
						<Autocomplete.List>
							<Autocomplete.ListBody>
								<Autocomplete.Collection>
									{ ( recipient: Option ) => (
										<Autocomplete.Item key={ recipient.value } value={ recipient }>
											<Autocomplete.ItemLabel>
												{ recipient.label || recipient.value }
											</Autocomplete.ItemLabel>
											<Autocomplete.ItemDescription>
												{ recipient.value }
											</Autocomplete.ItemDescription>
										</Autocomplete.Item>
									) }
								</Autocomplete.Collection>
							</Autocomplete.ListBody>
						</Autocomplete.List>
					</Autocomplete.Popup>
				) }
			</Autocomplete.Root>
			{ chosen?.label && <Field.Description>{ chosen.label }</Field.Description> }
		</>
	);
}
