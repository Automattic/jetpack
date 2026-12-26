import type { FocusLabel } from './focus';
import type { Product } from './types';

/** A trigger or action picked in the middle of a text, or who an action should reach. */
export type Pick =
	| { kind: 'trigger' | 'action'; id: string; label: string; product: Product }
	| {
			kind: 'recipient';
			/** The service's own ID, such as a chat ID. */
			id: string;
			label: string;
			/** The action that reaches them, and through which connection. */
			action: string;
			connection: string;
	  };

/** Something to pick from the menu. */
export type Suggestion = Pick & {
	product: Product;
	/** Other words to find it by, separated by commas. */
	keywords: string;
	/** A few words that tell it apart from others with the same label. */
	hint?: string;
};

/** People and places to send to, by the action that reaches them. */
export type Recipients = Record< string, Suggestion[] >;

/** What was typed, with the picks in their places. */
export type Prompt = ( string | Pick )[];

/** Who was picked, in the order of the text. */
export const pickedRecipients = ( prompt: Prompt ) =>
	prompt.flatMap( part =>
		typeof part !== 'string' && part.kind === 'recipient' ? [ part ] : []
	);

/** The prompt as the AI reads it: names of triggers and actions in quotes, and stand-ins for people. */
export const promptText = ( prompt: Prompt ) => {
	let recipients = 0;
	return prompt
		.map( part => {
			if ( typeof part === 'string' ) {
				return part;
			}
			// Planner::recipients() gives them the same numbers.
			return part.kind === 'recipient' ? `(recipient ${ ++recipients })` : `"${ part.label }"`;
		} )
		.join( '' )
		.trim();
};

/** IDs of the picks of one kind, in the order of the text. */
export const pickedIds = ( prompt: Prompt, kind: 'trigger' | 'action' ) => [
	...new Set(
		prompt.flatMap( part => ( typeof part !== 'string' && part.kind === kind ? [ part.id ] : [] ) )
	),
];

/** The product whose logo a badge shows: none for people, WordPress itself and Flow's own steps. */
export const badgeProduct = ( badge: Pick | FocusLabel ) =>
	'product' in badge && badge.product !== 'wordpress' ? badge.product : undefined;

export const badgeClass = ( kind: Pick[ 'kind' ] ) =>
	`jetpack-flow-badge jetpack-flow-badge--${ kind }`;
