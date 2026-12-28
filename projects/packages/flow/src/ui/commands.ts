import { _x } from '@wordpress/i18n';

const normalize = ( text: string ) =>
	text
		.toLowerCase()
		.replace( /['’]/g, '' )
		.replace( /[^\p{L}\p{M}\p{N}]+/gu, ' ' )
		.trim();

const listOf = ( text: string ) => text.split( ',' ).map( normalize );

const fillers = () =>
	listOf(
		_x(
			'and, flow, it, just, lets, my, now, please, the, then, this',
			'Words that may stand around a short command in the chat, such as "save it now"; replace with those of your language',
			'jetpack-flow-pkg'
		)
	);

/** Whether a text is nothing but some of the words, and fillers around them. */
const isOnly = ( text: string, words: string[] ) => {
	const said = normalize( text ).split( ' ' );
	const around = fillers();
	return (
		said.some( word => words.includes( word ) ) &&
		said.every( word => words.includes( word ) || around.includes( word ) )
	);
};

/** Whether a message only asks to save the flow. Longer requests are for AI to understand. */
export const asksToSave = ( text: string ) =>
	isOnly(
		text,
		listOf(
			_x(
				'save, publish',
				'Words that save the flow when typed in the chat; replace with those of your language',
				'jetpack-flow-pkg'
			)
		)
	);

export const saysYes = ( text: string ) =>
	isOnly(
		text,
		listOf(
			_x(
				'yes, yeah, yep, y, ok, okay, sure, enable, activate, install',
				'Ways to agree in the chat, one word each; replace with those of your language',
				'jetpack-flow-pkg'
			)
		)
	);

export const saysNo = ( text: string ) =>
	isOnly(
		text,
		listOf(
			_x(
				'no, nope, n, not, yet, later',
				'Ways to decline in the chat, one word each; replace with those of your language',
				'jetpack-flow-pkg'
			)
		)
	);

/** Whether a message only asks what Flow can do. */
export const asksWhatIsPossible = ( text: string ) =>
	listOf(
		_x(
			'help, examples, show me whats possible, whats possible, what is possible, what can you do, what can i do, what can i do here, what can this do, what do you do, what are my options, show me examples, give me examples',
			'Ways to ask in the chat what Flow can do, without punctuation; replace with those of your language',
			'jetpack-flow-pkg'
		)
	).includes( normalize( text ) );
