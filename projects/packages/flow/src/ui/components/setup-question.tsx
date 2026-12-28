import { useCallback, useEffect, useId, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, Field, Stack, Text } from '@wordpress/ui';
import { findByName } from '../suggestions';
import { loadRecipients } from '../use-recipients';
import { InstructionsDialog } from './instructions-dialog';
import { optionsFor, StepFields } from './step-fields';
import { SuggestInput } from './suggest-input';
import { TokenText } from './token-text';
import type { Catalog, CatalogItem, FieldDef, Integration, Option, Step } from '../types';
import type { FormEvent } from 'react';

const MAX_BUTTONS = 6;

type Props = {
	step: Step;
	action: CatalogItem;
	field: FieldDef;
	question: string;
	/** What is wrong with the current value, if there is one. */
	problem: string;
	catalog: Catalog;
	instructions?: Integration[ 'instructions' ];
	onAnswer: ( value: string, label: string ) => void;
	onSkip: () => void;
};

/** People and places a connection can send to, as quick answers and as suggestions while typing. */
function Recipients( {
	label,
	connection,
	instructions,
	options,
	setOptions,
	value,
	onChange,
	onPick,
}: {
	label: string;
	connection: string;
	instructions?: Integration[ 'instructions' ];
	/** Null while loading. */
	options: Option[] | null;
	setOptions: ( options: Option[] | null ) => void;
	value: string;
	onChange: ( value: string ) => void;
	onPick: ( option: Option ) => void;
} ) {
	const reload = useCallback( () => {
		let current = true;
		setOptions( null );
		( connection ? loadRecipients( connection ) : Promise.resolve( [] ) )
			// An address can still be typed.
			.catch( () => [] )
			.then( found => current && setOptions( found ) );
		return () => {
			current = false;
		};
	}, [ connection, setOptions ] );
	useEffect( () => reload(), [ reload ] );

	const load = useCallback( () => Promise.resolve( options ?? [] ), [ options ] );

	return (
		<Stack direction="column" gap="md">
			{ !! options?.length && options.length <= MAX_BUTTONS && (
				<Stack gap="sm" wrap="wrap">
					{ options.map( option => (
						<Button
							key={ option.value }
							variant="outline"
							size="compact"
							onClick={ () => onPick( option ) }
						>
							{ option.label || option.value }
						</Button>
					) ) }
				</Stack>
			) }
			<Field.Root>
				<SuggestInput
					label={ label }
					placeholder={ label }
					load={ load }
					value={ value }
					onChange={ onChange }
				/>
			</Field.Root>
			{ connection && options?.length === 0 && (
				<Text variant="body-sm">{ __( 'Nobody to choose from yet.', 'jetpack-flow-pkg' ) }</Text>
			) }
			{ connection && (
				<Stack align="center" gap="sm" wrap="wrap">
					{ !! instructions?.length && <InstructionsDialog instructions={ instructions } /> }
					<Button
						variant="minimal"
						size="compact"
						loading={ ! options }
						disabled={ ! options }
						onClick={ reload }
					>
						{ __( 'Look again', 'jetpack-flow-pkg' ) }
					</Button>
				</Stack>
			) }
		</Stack>
	);
}

/** Asks for the value of one field of a step. */
export function SetupQuestion( {
	step,
	action,
	field,
	question,
	problem,
	catalog,
	instructions,
	onAnswer,
	onSkip,
}: Props ) {
	const options = field.type === 'text' ? undefined : optionsFor( field, catalog );
	const saved = step.config[ field.name ] ?? '';
	const isKnown = ! options || options.some( option => option.value === saved );
	// A list without an empty choice already shows its first one.
	const first = field.type === 'user' ? '' : options?.[ 0 ]?.value;
	const [ value, setValue ] = useState( ( isKnown && saved ) || field.default || first || '' );
	const [ people, setPeople ] = useState< Option[] | null >( null );
	const labelId = useId();

	const submit = ( event: FormEvent ) => {
		event.preventDefault();
		if ( value.trim() ) {
			const chosen =
				options?.find( option => option.value === value ) ?? findByName( people ?? [], value );
			onAnswer( chosen?.value ?? value, chosen?.label || value );
		}
	};

	return (
		<form onSubmit={ submit } aria-labelledby={ labelId }>
			<Stack direction="column" gap="md">
				<Text id={ labelId }>{ question }</Text>
				{ problem && (
					<Text variant="body-sm">
						<TokenText text={ problem } />
					</Text>
				) }
				{ field.suggest === 'recipients' ? (
					<Recipients
						label={ field.label }
						connection={ step.config.connection_id ?? '' }
						instructions={ instructions }
						options={ people }
						setOptions={ setPeople }
						value={ value }
						onChange={ setValue }
						onPick={ option => onAnswer( option.value, option.label || option.value ) }
					/>
				) : (
					<StepFields
						item={ { ...action, fields: [ { ...field, showIf: undefined } ] } }
						config={ { ...step.config, [ field.name ]: value } }
						catalog={ catalog }
						tokens={ [] }
						onChange={ config => setValue( config[ field.name ] ?? '' ) }
					/>
				) }
				<Stack gap="sm">
					<Button type="submit" size="compact" disabled={ ! value.trim() }>
						{ __( 'Continue', 'jetpack-flow-pkg' ) }
					</Button>
					<Button variant="minimal" tone="neutral" size="compact" onClick={ onSkip }>
						{ __( 'Skip for now', 'jetpack-flow-pkg' ) }
					</Button>
				</Stack>
			</Stack>
		</form>
	);
}
