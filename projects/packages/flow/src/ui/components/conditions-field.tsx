import { __ } from '@wordpress/i18n';
import { Button, Field, Input, Stack } from '@wordpress/ui';
import { noAutofill } from '../no-autofill';
import { tokenLabel } from '../tokens';
import type { Condition, Option, ValueInfo } from '../types';

const operators = (): Record< Condition[ 'is' ], string > => ( {
	is: __( 'is', 'jetpack-flow-pkg' ),
	is_not: __( 'is not', 'jetpack-flow-pkg' ),
	one_of: __( 'is one of (separate with commas)', 'jetpack-flow-pkg' ),
	contains: __( 'contains', 'jetpack-flow-pkg' ),
	at_least: __( 'is at least', 'jetpack-flow-pkg' ),
	below: __( 'is below', 'jetpack-flow-pkg' ),
	is_empty: __( 'is empty', 'jetpack-flow-pkg' ),
	is_not_empty: __( 'is not empty', 'jetpack-flow-pkg' ),
} );

const needsValue = ( is: Condition[ 'is' ] ) => is !== 'is_empty' && is !== 'is_not_empty';

/** Conditions in words, for a closed card. */
export const describeConditions = ( conditions: Condition[] ) =>
	conditions
		.map( ( { value, is, to } ) =>
			[ tokenLabel( value ), operators()[ is ]?.replace( / \(.*/, '' ), needsValue( is ) ? to : '' ]
				.filter( Boolean )
				.join( ' ' )
		)
		.join( ` ${ __( 'and', 'jetpack-flow-pkg' ) } ` );

type Props = {
	conditions: Condition[];
	/** Values the trigger and the earlier steps give. */
	tokens: string[];
	/** Possible values, for those that have a fixed set. */
	choices: Record< string, Option[] >;
	/** What the values mean, by name. */
	values: Record< string, ValueInfo >;
	onChange: ( conditions: Condition[] ) => void;
};

/** Rules that must all hold for a step to run. */
export function ConditionsField( { conditions, tokens, choices, values, onChange }: Props ) {
	const set = ( index: number, change: Partial< Condition > ) =>
		onChange( conditions.map( ( rule, i ) => ( i === index ? { ...rule, ...change } : rule ) ) );

	const select = (
		label: string,
		value: string,
		options: [ string, string ][],
		pick: ( value: string ) => void,
		unknown = ( id: string ) => id,
		description = ''
	) => (
		<Field.Root>
			<Field.Label>{ label }</Field.Label>
			<Field.Control
				render={
					<select
						{ ...noAutofill }
						className="jetpack-flow-select"
						value={ value }
						onChange={ event => pick( event.target.value ) }
					>
						{ ! options.some( ( [ id ] ) => id === value ) && (
							<option value={ value }>{ unknown( value ) || '—' }</option>
						) }
						{ options.map( ( [ id, text ] ) => (
							<option key={ id } value={ id }>
								{ text }
							</option>
						) ) }
					</select>
				}
			/>
			{ description && <Field.Description>{ description }</Field.Description> }
		</Field.Root>
	);

	return (
		<Stack direction="column" gap="md">
			{ conditions.map( ( rule, index ) => {
				const known = [ 'is', 'is_not' ].includes( rule.is ) ? choices[ rule.value ] : undefined;
				return (
					<Stack direction="column" gap="sm" key={ index }>
						{ select(
							__( 'Only if', 'jetpack-flow-pkg' ),
							rule.value,
							tokens.map( token => [ token, tokenLabel( token ) ] ),
							value => set( index, { value, to: '' } ),
							tokenLabel,
							values[ rule.value ]?.description
						) }
						{ select(
							__( 'Condition', 'jetpack-flow-pkg' ),
							rule.is,
							Object.entries( operators() ),
							is => set( index, { is: is as Condition[ 'is' ] } )
						) }
						{ needsValue( rule.is ) &&
							( known ? (
								select(
									__( 'Value', 'jetpack-flow-pkg' ),
									rule.to,
									known.map( option => [ option.value, option.label ] ),
									to => set( index, { to } )
								)
							) : (
								<Field.Root>
									<Field.Label>{ __( 'Value', 'jetpack-flow-pkg' ) }</Field.Label>
									<Input
										{ ...noAutofill }
										value={ rule.to }
										onValueChange={ to => set( index, { to } ) }
									/>
								</Field.Root>
							) ) }
						<Stack justify="flex-end">
							<Button
								variant="minimal"
								onClick={ () => onChange( conditions.filter( ( _, i ) => i !== index ) ) }
							>
								{ __( 'Remove condition', 'jetpack-flow-pkg' ) }
							</Button>
						</Stack>
					</Stack>
				);
			} ) }
			<Stack>
				<Button
					variant="outline"
					onClick={ () => onChange( [ ...conditions, { value: '', is: 'is', to: '' } ] ) }
				>
					{ __( 'Add condition', 'jetpack-flow-pkg' ) }
				</Button>
			</Stack>
		</Stack>
	);
}
