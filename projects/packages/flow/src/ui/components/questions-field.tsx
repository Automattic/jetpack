import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, Field, Input, Stack, Textarea } from '@wordpress/ui';
import { noAutofill } from '../no-autofill';
import type { Question } from '../types';

/** A question as typed: names can still clash or be empty, and options are one per line. */
type Draft = { id: string; type: Question[ 'type' ]; instructions: string; options: string };

const parse = ( value: string ): Draft[] => {
	let questions: Record< string, Question > = {};
	try {
		questions = JSON.parse( value ) ?? {};
	} catch {
		// Nothing saved yet.
	}
	return Object.entries( questions ).map( ( [ id, { type, instructions, criteria = {} } ] ) => ( {
		id,
		type,
		instructions,
		options: Array.isArray( criteria )
			? criteria.join( '\n' )
			: Object.entries( criteria )
					.map( ( [ name, about ] ) => ( about ? `${ name }: ${ about }` : name ) )
					.join( '\n' ),
	} ) );
};

const serialize = ( drafts: Draft[] ) => {
	const taken = new Set< string >();
	return JSON.stringify(
		Object.fromEntries(
			drafts.map( ( { id, type, instructions, options } ) => {
				const lines = options
					.split( '\n' )
					.map( line => line.trim() )
					.filter( Boolean );
				const named = Object.fromEntries(
					lines.map( line => {
						const [ name, ...about ] = line.split( ':' );
						return [ name.trim(), about.join( ':' ).trim() ];
					} )
				);
				const criteria = type === 'score' ? lines : named;
				// Two equal names would drop a question.
				let name = id;
				for ( let i = 2; taken.has( name ); i++ ) {
					name = `${ id }_${ i }`;
				}
				taken.add( name );
				return [ name, { type, instructions, ...( lines.length ? { criteria } : {} ) } ];
			} )
		)
	);
};

const toId = ( text: string ) =>
	text
		.toLowerCase()
		.replace( /[^a-z0-9]+/g, '_' )
		.replace( /^[^a-z]+/, '' )
		.slice( 0, 40 );

const optionLabels = () => ( {
	noul: __( 'What yes and no mean, optional (true: …, false: …)', 'jetpack-flow-pkg' ),
	choice: __( 'Options, one per line (name: description)', 'jetpack-flow-pkg' ),
	score: __( 'Levels from low to high, one per line', 'jetpack-flow-pkg' ),
} );

type Props = { value: string; onChange: ( value: string ) => void };

/** Lists the questions of a "Decide with AI" step. */
export function QuestionsField( { value, onChange }: Props ) {
	const [ drafts, setDrafts ] = useState( () => parse( value ) );

	const update = ( next: Draft[] ) => {
		setDrafts( next );
		onChange( serialize( next ) );
	};
	const set = ( index: number, change: Partial< Draft > ) =>
		update( drafts.map( ( draft, i ) => ( i === index ? { ...draft, ...change } : draft ) ) );
	const add = () => {
		let number = drafts.length + 1;
		while ( drafts.some( draft => draft.id === `question_${ number }` ) ) {
			number++;
		}
		update( [
			...drafts,
			{ id: `question_${ number }`, type: 'choice', instructions: '', options: '' },
		] );
	};

	return (
		<Stack direction="column" gap="lg">
			{ drafts.map( ( draft, index ) => (
				<Stack direction="column" gap="sm" key={ index }>
					<Field.Root>
						<Field.Label>{ __( 'Question', 'jetpack-flow-pkg' ) }</Field.Label>
						<Input
							{ ...noAutofill }
							value={ draft.instructions }
							onValueChange={ instructions => set( index, { instructions } ) }
						/>
					</Field.Root>
					<Field.Root>
						<Field.Label>{ __( 'Answer', 'jetpack-flow-pkg' ) }</Field.Label>
						<Field.Control
							render={
								<select
									{ ...noAutofill }
									className="jetpack-flow-select"
									value={ draft.type }
									onChange={ event =>
										set( index, { type: event.target.value as Draft[ 'type' ], options: '' } )
									}
								>
									<option value="choice">{ __( 'One option', 'jetpack-flow-pkg' ) }</option>
									<option value="noul">
										{ __( 'How likely it is, from 0 to 1', 'jetpack-flow-pkg' ) }
									</option>
									<option value="score">{ __( 'A score', 'jetpack-flow-pkg' ) }</option>
								</select>
							}
						/>
					</Field.Root>
					<Field.Root>
						<Field.Label>{ optionLabels()[ draft.type ] }</Field.Label>
						<Textarea
							{ ...noAutofill }
							rows={ draft.type === 'noul' ? 2 : 4 }
							value={ draft.options }
							onValueChange={ options => set( index, { options } ) }
						/>
					</Field.Root>
					<Field.Root>
						<Field.Label>{ __( 'Name for the answer', 'jetpack-flow-pkg' ) }</Field.Label>
						<Input
							{ ...noAutofill }
							value={ draft.id }
							onValueChange={ id => set( index, { id: toId( id ) } ) }
						/>
					</Field.Root>
					<Stack justify="flex-end">
						<Button
							variant="minimal"
							onClick={ () => update( drafts.filter( ( _, i ) => i !== index ) ) }
						>
							{ __( 'Remove question', 'jetpack-flow-pkg' ) }
						</Button>
					</Stack>
				</Stack>
			) ) }
			<Stack>
				<Button variant="outline" onClick={ add }>
					{ __( 'Add question', 'jetpack-flow-pkg' ) }
				</Button>
			</Stack>
		</Stack>
	);
}
