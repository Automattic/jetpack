import { __ } from '@wordpress/i18n';
import { useNavigate } from '@wordpress/route';
import { Button, Field, Input, Stack, Text, Textarea } from '@wordpress/ui';
import { fetchMetaFields, fetchPostTypes, fetchRecipients, fetchTerms } from '../api';
import { noAutofill } from '../no-autofill';
import { QuestionsField } from './questions-field';
import { QuerySummary, SourceFinder } from './source-finder';
import { SuggestInput } from './suggest-input';
import type { Catalog, CatalogItem, FieldDef, Option } from '../types';

type Props = {
	item: CatalogItem;
	config: Record< string, string >;
	catalog: Catalog;
	tokens: string[];
	onChange: ( config: Record< string, string > ) => void;
};

/** Where the suggestions of a field come from, and the other field they depend on. */
const suggestions: Record<
	NonNullable< FieldDef[ 'suggest' ] >,
	{ of?: string; load: ( of: string ) => Promise< Option[] >; list?: boolean }
> = {
	recipients: { of: 'connection_id', load: fetchRecipients },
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
	return field.type === 'role' ? catalog.roles : field.options;
};

/**
 *
 * @param root0
 * @param root0.item
 * @param root0.config
 * @param root0.catalog
 * @param root0.tokens
 * @param root0.onChange
 */
export function StepFields( { item, config, catalog, tokens, onChange }: Props ) {
	const navigate = useNavigate();
	const value = ( name: string, fallback = '' ) => config[ name ] ?? fallback;
	const set = ( name: string, next: string ) => onChange( { ...config, [ name ]: next } );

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
					placeholder={ field.placeholder }
					value={ value( field.name, field.default ) }
					onChange={ next => set( field.name, next ) }
				/>
			);
		}
		return (
			<Input
				{ ...noAutofill }
				type={ field.type === 'url' || field.type === 'time' ? field.type : 'text' }
				value={ value( field.name, field.default ) }
				onValueChange={ next => set( field.name, next ) }
			/>
		);
	};

	return (
		<div className="jetpack-flow-fields">
			{ item.fields.map( field => {
				const visible = Object.entries( field.showIf ?? {} ).every( ( [ key, expected ] ) =>
					[ expected ]
						.flat()
						.includes( value( key, item.fields.find( f => f.name === key )?.default ) )
				);
				// A condition that has a value still counts, so it must stay in sight.
				if ( ! visible && ! ( field.condition && value( field.name ) ) ) {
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

				return (
					<Field.Root key={ field.name }>
						<Field.Label>{ field.label }</Field.Label>
						{ control( field ) }
						{ field.help && <Field.Description>{ field.help }</Field.Description> }
					</Field.Root>
				);
			} ) }
			{ tokens.length > 0 && (
				<Text variant="body-sm" className="jetpack-flow-tokens">
					{ tokens.map( token => `{{${ token }}}` ).join( '  ' ) }
				</Text>
			) }
		</div>
	);
}
