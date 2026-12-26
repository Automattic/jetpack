import { useEffect, useState } from '@wordpress/element';
import { Autocomplete, Field } from '@wordpress/ui';
import { noAutofill } from '../no-autofill';
import type { Option } from '../types';

type Props = {
	/** What the suggestions depend on, such as a connection. Without a value there are none. */
	of?: string;
	load: ( of: string ) => Promise< Option[] >;
	/** The value is a comma-separated list. */
	list?: boolean;
	placeholder?: string;
	/** Name of the input, when no field around it names it. */
	label?: string;
	value: string;
	onChange: ( value: string ) => void;
};

/** A value to type, or to find by its name. */
export function SuggestInput( {
	of,
	load,
	list = false,
	placeholder,
	label,
	value,
	onChange,
}: Props ) {
	const [ options, setOptions ] = useState< Option[] >( [] );

	useEffect( () => {
		let current = true;
		setOptions( [] );
		if ( of !== '' ) {
			// Typing a value works without suggestions.
			load( of ?? '' )
				.then( found => current && setOptions( found ) )
				.catch( () => {} );
		}
		return () => {
			current = false;
		};
	}, [ of, load ] );

	const start = list ? value.lastIndexOf( ',' ) + 1 : 0;
	const before = value.slice( 0, start );
	const taken = before.split( ',' ).map( name => name.trim() );
	const matches = ( option: Option ) =>
		! taken.includes( option.value ) &&
		`${ option.label } ${ option.value }`
			.toLowerCase()
			.includes( value.slice( start ).trim().toLowerCase() );
	const chosen = options.find( option => option.value === value.trim() );

	return (
		<>
			<Autocomplete.Root
				items={ options }
				value={ value }
				onValueChange={ onChange }
				itemToStringValue={ ( option: Option ) => `${ before }${ before && ' ' }${ option.value }` }
				filter={ matches }
				openOnInputClick
			>
				<Autocomplete.Input { ...noAutofill } aria-label={ label } placeholder={ placeholder } />
				{ /* An empty popup would still draw its border. */ }
				{ options.some( matches ) && (
					<Autocomplete.Popup>
						<Autocomplete.List>
							<Autocomplete.ListBody>
								<Autocomplete.Collection>
									{ ( option: Option ) => (
										<Autocomplete.Item key={ option.value } value={ option }>
											<Autocomplete.ItemLabel>
												{ option.label || option.value }
											</Autocomplete.ItemLabel>
											{ option.label !== option.value && (
												<Autocomplete.ItemDescription>
													{ option.value }
												</Autocomplete.ItemDescription>
											) }
										</Autocomplete.Item>
									) }
								</Autocomplete.Collection>
							</Autocomplete.ListBody>
						</Autocomplete.List>
					</Autocomplete.Popup>
				) }
			</Autocomplete.Root>
			{ chosen && chosen.label !== chosen.value && (
				<Field.Description>{ chosen.label }</Field.Description>
			) }
		</>
	);
}
