import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Button, CheckboxControl, Field, Fieldset, Input, Stack } from '@wordpress/ui';
import { noAutofill } from '../no-autofill';
import { tokenLabel } from '../tokens';
import type { Condition, Option, ValueInfo } from '../types';

type Operator = Condition[ 'is' ];

const operators = ( type?: ValueInfo[ 'type' ] ): Record< Operator, string > => ( {
	is: __( 'is', 'jetpack-flow-pkg' ),
	is_not: __( 'is not', 'jetpack-flow-pkg' ),
	one_of: __( 'is one of (separate with commas)', 'jetpack-flow-pkg' ),
	contains: __( 'contains', 'jetpack-flow-pkg' ),
	between: __( 'is between', 'jetpack-flow-pkg' ),
	at_least:
		type === 'time' || type === 'date'
			? __( 'is not before', 'jetpack-flow-pkg' )
			: __( 'is at least', 'jetpack-flow-pkg' ),
	below:
		type === 'time' || type === 'date'
			? __( 'is before', 'jetpack-flow-pkg' )
			: __( 'is below', 'jetpack-flow-pkg' ),
	is_empty: __( 'is empty', 'jetpack-flow-pkg' ),
	is_not_empty: __( 'is not empty', 'jetpack-flow-pkg' ),
} );

const withoutHint = ( label = '' ) => label.replace( / \(.*/, '' );

const hasSeveral = ( is: Operator ) => is === 'one_of' || is === 'between';

const needsValue = ( is: Operator ) => is !== 'is_empty' && is !== 'is_not_empty';

const split = ( to: string ) => to.split( ',' ).map( part => part.trim() );

const describeValue = ( { is, to }: Condition, options: Option[] = [] ) => {
	if ( ! needsValue( is ) ) {
		return '';
	}
	const parts = hasSeveral( is ) ? split( to ) : [ to ];
	const labels = parts.map(
		part => options.find( option => option.value === part.toLowerCase() )?.label ?? part
	);
	return is === 'between'
		? sprintf(
				/* translators: 1: start, such as 18:00 or Monday. 2: end. */
				__( '%1$s and %2$s', 'jetpack-flow-pkg' ),
				labels[ 0 ],
				labels[ 1 ] ?? ''
			)
		: labels.join( ', ' );
};

/** Conditions in words, for a closed card. */
export const describeConditions = (
	conditions: Condition[],
	values: Record< string, ValueInfo >
) =>
	conditions
		.map( rule =>
			[
				tokenLabel( rule.value ),
				withoutHint( operators( values[ rule.value ]?.type )[ rule.is ] ),
				describeValue( rule, values[ rule.value ]?.options ),
			]
				.filter( Boolean )
				.join( ' ' )
		)
		.join( ` ${ __( 'and', 'jetpack-flow-pkg' ) } ` );

const YEARLY = /^\d\d-\d\d$/;

/** A year to show a yearly date in, as a date input needs one. */
const yearFor = ( date: string ) => ( date === '02-29' ? 2028 : new Date().getFullYear() );

type InputsProps = {
	type?: ValueInfo[ 'type' ];
	labels: string[];
	values: string[];
	onChange: ( values: string[] ) => void;
};

/** One input, or two for a start and an end. */
function ValueInputs( { type, labels, values, onChange }: InputsProps ) {
	const [ wantsYearly, setWantsYearly ] = useState( false );
	const dates = values.filter( Boolean );
	const isYearly =
		type === 'date' && ( dates.length ? dates.some( date => YEARLY.test( date ) ) : wantsYearly );
	const inputType = type === 'time' || type === 'date' || type === 'number' ? type : 'text';

	return (
		<>
			{ labels.map( ( label, index ) => {
				const value = values[ index ] ?? '';
				return (
					<Field.Root key={ label }>
						<Field.Label>{ label }</Field.Label>
						<Input
							{ ...noAutofill }
							type={ inputType }
							step={ type === 'number' ? 'any' : undefined }
							className={
								type === 'time' || type === 'date' ? `jetpack-flow-${ type }` : undefined
							}
							value={ YEARLY.test( value ) ? `${ yearFor( value ) }-${ value }` : value }
							onValueChange={ next =>
								onChange(
									labels.map( ( _, i ) =>
										i === index ? next.slice( isYearly ? -5 : 0 ) : ( values[ i ] ?? '' )
									)
								)
							}
						/>
					</Field.Root>
				);
			} ) }
			{ type === 'date' && (
				<CheckboxControl
					label={ __( 'Every year', 'jetpack-flow-pkg' ) }
					checked={ isYearly }
					onCheckedChange={ checked => {
						setWantsYearly( checked );
						onChange(
							values.map( date => {
								const day = date.slice( -5 );
								return checked || ! day ? day : `${ yearFor( day ) }-${ day }`;
							} )
						);
					} }
				/>
			) }
		</>
	);
}

type Props = {
	conditions: Condition[];
	/** Values the trigger and the earlier steps give, and those of the clock. */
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
		<Field.Root key={ label }>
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

	const valueFields = ( rule: Condition, index: number ) => {
		const info = values[ rule.value ];
		const known = choices[ rule.value ];
		const isRange = rule.is === 'between';
		const labels = isRange
			? [ __( 'From', 'jetpack-flow-pkg' ), __( 'To', 'jetpack-flow-pkg' ) ]
			: [ __( 'Value', 'jetpack-flow-pkg' ) ];
		const parts = isRange ? split( rule.to ) : [ rule.to ];
		const setParts = ( next: string[] ) =>
			set( index, { to: next.some( Boolean ) ? next.join( ', ' ) : '' } );

		if ( known && rule.is === 'one_of' ) {
			const chosen = split( rule.to ).filter( Boolean );
			return (
				<Fieldset.Root>
					<Fieldset.Legend>{ labels[ 0 ] }</Fieldset.Legend>
					<Stack direction="column" gap="sm">
						{ known.map( option => {
							const isOther = ( value: string ) =>
								value.toLowerCase() !== option.value.toLowerCase();
							return (
								<CheckboxControl
									key={ option.value }
									label={ option.label }
									checked={ ! chosen.every( isOther ) }
									onCheckedChange={ checked =>
										setParts( [
											...chosen.filter( isOther ),
											...( checked ? [ option.value ] : [] ),
										] )
									}
								/>
							);
						} ) }
					</Stack>
				</Fieldset.Root>
			);
		}
		if ( known && [ 'is', 'is_not', 'between' ].includes( rule.is ) ) {
			return labels.map( ( label, part ) =>
				select(
					label,
					parts[ part ] ?? '',
					known.map( option => [ option.value, option.label ] ),
					next => setParts( labels.map( ( _, i ) => ( i === part ? next : ( parts[ i ] ?? '' ) ) ) )
				)
			);
		}
		// Of other values, only a range is sure to be about numbers.
		const rangeType = isRange ? 'number' : undefined;
		const type = info?.operators ? info.type : rangeType;
		return (
			<ValueInputs
				type={ rule.is === 'one_of' ? undefined : type }
				labels={ labels }
				values={ parts }
				onChange={ setParts }
			/>
		);
	};

	return (
		<Stack direction="column" gap="md">
			{ conditions.map( ( rule, index ) => {
				const info = values[ rule.value ];
				const allowed = Object.entries( operators( info?.type ) )
					.filter( ( [ id ] ) => info?.operators?.includes( id as Operator ) ?? true )
					.map( ( [ id, label ] ): [ string, string ] => [
						id,
						choices[ rule.value ] ? withoutHint( label ) : label,
					] );
				return (
					<Stack direction="column" gap="sm" key={ index }>
						{ select(
							__( 'Only if', 'jetpack-flow-pkg' ),
							rule.value,
							tokens.map( token => [ token, tokenLabel( token ) ] ),
							value => {
								const usable = values[ value ]?.operators;
								const is = usable && ! usable.includes( rule.is ) ? usable[ 0 ] : rule.is;
								set( index, { value, is, to: '' } );
							},
							tokenLabel,
							info?.description
						) }
						{ select( __( 'Condition', 'jetpack-flow-pkg' ), rule.is, allowed, is =>
							set( index, {
								is: is as Operator,
								to: hasSeveral( rule.is ) && is !== rule.is ? split( rule.to )[ 0 ] : rule.to,
							} )
						) }
						{ needsValue( rule.is ) && valueFields( rule, index ) }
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
