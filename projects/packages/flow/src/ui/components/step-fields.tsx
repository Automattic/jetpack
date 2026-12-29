import { __ } from '@wordpress/i18n';
import { useNavigate } from '@wordpress/route';
import {
	Button,
	CheckboxControl,
	Field,
	Fieldset,
	Input,
	Stack,
	SwitchControl,
	Text,
	Textarea,
} from '@wordpress/ui';
import { fetchMetaFields, fetchPostTypes, fetchTerms } from '../api';
import { noAutofill } from '../no-autofill';
import { hasToken, quoteTokens } from '../tokens';
import { loadRecipients } from '../use-recipients';
import { QuestionsField } from './questions-field';
import { QuerySummary, SourceFinder } from './source-finder';
import { SuggestInput } from './suggest-input';
import { TokenFields } from './token-fields';
import { TokenInput } from './token-input';
import type { Catalog, CatalogItem, FieldDef, Option } from '../types';

type Props = {
	item: CatalogItem;
	config: Record< string, string >;
	catalog: Catalog;
	/** Values to put into the texts; leave out where no text can use them. */
	tokens?: string[];
	/** What to know about those values. */
	tokensNote?: string;
	onChange: ( config: Record< string, string > ) => void;
};

/** Where the suggestions of a field come from, and the other field they depend on. */
const suggestions: Record<
	NonNullable< FieldDef[ 'suggest' ] >,
	{ of?: string; load: ( of: string ) => Promise< Option[] >; list?: boolean }
> = {
	recipients: { of: 'connection_id', load: loadRecipients },
	post_types: { load: fetchPostTypes },
	categories: { of: 'post_type', load: type => fetchTerms( type, 'category' ) },
	tags: { of: 'post_type', load: type => fetchTerms( type, 'tag' ) },
	meta_fields: {
		of: 'post_type',
		load: async type =>
			( await fetchMetaFields( type ) ).map( name => ( { value: name, label: name } ) ),
		list: true,
	},
};

export const optionsFor = ( field: FieldDef, catalog: Catalog ) => {
	if ( field.type === 'user' ) {
		return catalog.users;
	}
	return field.type === 'role' || field.type === 'roles' ? catalog.roles : field.options;
};

/** The roles in a setting that can hold several. */
export const splitRoles = ( value: string ) => value.split( ',' ).filter( Boolean );

/** A number without limits is one of an added service, which can also be a value from another step. */
const inputType = ( { type, max }: FieldDef ) =>
	type === 'url' || type === 'time' || ( type === 'number' && max ) ? type : 'text';

/** Any number of roles, one checkbox for each. */
function RolesField( {
	field,
	options,
	value,
	onChange,
}: {
	field: FieldDef;
	options: Option[];
	value: string;
	onChange: ( value: string ) => void;
} ) {
	const chosen = splitRoles( value );
	// A role that is gone still counts, so there must be a way to clear it.
	const gone = chosen.filter( role => ! options.some( option => option.value === role ) );
	return (
		<Fieldset.Root>
			<Fieldset.Legend>{ field.label }</Fieldset.Legend>
			<Stack direction="column" gap="sm">
				{ [ ...options, ...gone.map( role => ( { value: role, label: role } ) ) ].map(
					( { value: role, label } ) => (
						<CheckboxControl
							key={ role }
							label={ label }
							checked={ chosen.includes( role ) }
							onCheckedChange={ checked =>
								onChange(
									( checked ? [ ...chosen, role ] : chosen.filter( other => other !== role ) ).join(
										','
									)
								)
							}
						/>
					)
				) }
			</Stack>
			{ field.help && <Fieldset.Description>{ field.help }</Fieldset.Description> }
		</Fieldset.Root>
	);
}

/** The settings of a trigger or action. */
export function StepFields( { item, config, catalog, tokens, tokensNote, onChange }: Props ) {
	const navigate = useNavigate();
	const value = ( name: string, fallback = '' ) => config[ name ] ?? fallback;
	const set = ( name: string, next: string ) => onChange( { ...config, [ name ]: next } );

	const isVisible = ( field: FieldDef ) =>
		Object.entries( field.showIf ?? {} ).every( ( [ key, expected ] ) =>
			[ expected ].flat().includes( value( key, item.fields.find( f => f.name === key )?.default ) )
		);
	const takesTokens = ( field: FieldDef ) =>
		!! tokens &&
		[ 'text', 'textarea', 'email', 'url' ].includes( field.type ) &&
		! field.fixed &&
		! field.finds &&
		! optionsFor( field, catalog ) &&
		// A name to look up, unless it already comes from a value.
		( ! field.suggest || hasToken( value( field.name ) ) );

	const control = ( field: FieldDef ) => {
		const options = optionsFor( field, catalog );
		if ( field.name === 'connection_id' && ! options?.length ) {
			return (
				<Button variant="outline" onClick={ () => navigate( { href: '/connections' } ) }>
					{ __( 'Connect an account', 'jetpack-flow-pkg' ) }
				</Button>
			);
		}
		if ( options ) {
			const current = value( field.name, field.default );
			const isUnknown =
				( field.type === 'user' || field.name === 'post_type' ) &&
				!! current &&
				! options.some( option => option.value === current );
			return (
				<Field.Control
					render={
						<select
							{ ...noAutofill }
							className="jetpack-flow-select"
							value={ current }
							onChange={ event => set( field.name, event.target.value ) }
						>
							{ field.type === 'user' && <option value="">{ field.placeholder ?? '—' }</option> }
							{ isUnknown && <option value={ current }>{ current }</option> }
							{ options.map( option => (
								<option key={ option.value } value={ option.value }>
									{ option.label }
								</option>
							) ) }
						</select>
					}
				/>
			);
		}
		if ( field.finds ) {
			return (
				<SourceFinder
					value={ value( field.name ) }
					onChange={ next => set( field.name, next ) }
					onFind={ found => onChange( { ...config, ...found } ) }
				/>
			);
		}
		if ( takesTokens( field ) ) {
			return (
				<TokenInput
					rows={ field.type === 'textarea' ? 4 : undefined }
					dir={ field.type === 'url' || field.type === 'email' ? 'ltr' : undefined }
					value={ value( field.name, field.default ) }
					onChange={ next => set( field.name, next ) }
					hasFallbacks={ ! field.target && field.type !== 'url' }
				/>
			);
		}
		if ( field.type === 'textarea' ) {
			return (
				<Textarea
					{ ...noAutofill }
					rows={ 4 }
					value={ value( field.name, field.default ) }
					onValueChange={ next => set( field.name, next ) }
				/>
			);
		}
		if ( field.suggest ) {
			const { of, load, list } = suggestions[ field.suggest ];
			return (
				<SuggestInput
					key={ field.name }
					of={
						field.post_type ??
						( of && value( of, item.fields.find( f => f.name === of )?.default ) )
					}
					load={ load }
					list={ list }
					byName={ field.suggest === 'recipients' }
					placeholder={ field.placeholder }
					value={ value( field.name, field.default ) }
					onChange={ next => set( field.name, next ) }
				/>
			);
		}
		return (
			<Input
				{ ...noAutofill }
				className={ field.type === 'time' ? 'jetpack-flow-time' : undefined }
				type={ inputType( field ) }
				min={ field.min }
				max={ field.max }
				value={ value( field.name, field.default ) }
				onValueChange={ next => set( field.name, next ) }
			/>
		);
	};

	const usesTokens = item.fields.some( field => isVisible( field ) && takesTokens( field ) );

	return (
		<TokenFields tokens={ usesTokens ? ( tokens ?? [] ) : [] } note={ tokensNote }>
			<div className="jetpack-flow-fields">
				{ item.fields.map( field => {
					// A condition that has a value still counts, so it must stay in sight.
					if ( ! isVisible( field ) && ! ( field.condition && value( field.name ) ) ) {
						return null;
					}

					if ( field.type === 'query' || field.type === 'plugin' ) {
						const known = field.type === 'plugin' ? value( 'plugin_name', value( 'plugin' ) ) : '';
						return value( field.name ) ? (
							<Stack key={ field.name } direction="column" gap="xs">
								<Text variant="heading-sm">{ field.label }</Text>
								{ known ? <Text>{ known }</Text> : <QuerySummary query={ value( field.name ) } /> }
							</Stack>
						) : null;
					}

					if ( field.type === 'questions' ) {
						return (
							<QuestionsField
								key={ field.name }
								value={ value( field.name ) }
								onChange={ next => set( field.name, next ) }
							/>
						);
					}

					if ( field.type === 'roles' ) {
						return (
							<RolesField
								key={ field.name }
								field={ field }
								options={ catalog.roles }
								value={ value( field.name ) }
								onChange={ next => set( field.name, next ) }
							/>
						);
					}

					if ( field.toggle ) {
						return (
							<SwitchControl
								key={ field.name }
								label={ field.label }
								description={ field.help }
								checked={ value( field.name, field.default ) === 'yes' }
								onCheckedChange={ checked => set( field.name, checked ? 'yes' : 'no' ) }
							/>
						);
					}

					return (
						<Field.Root key={ field.name }>
							<Field.Label>{ field.label }</Field.Label>
							{ control( field ) }
							{ field.help && <Field.Description>{ quoteTokens( field.help ) }</Field.Description> }
						</Field.Root>
					);
				} ) }
			</div>
		</TokenFields>
	);
}
