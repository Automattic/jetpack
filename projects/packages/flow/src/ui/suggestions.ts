import { _x } from '@wordpress/i18n';
import type { Suggestion } from './prompt';
import type { Option } from './types';

const MIN_LENGTH = 3;
const MIN_NAME_LENGTH = 2;
const MAX_WORDS = 4;

const normalize = ( text: string ) =>
	text.normalize( 'NFD' ).replace( /\p{M}/gu, '' ).toLowerCase().replace( /\s+/g, ' ' ).trim();

/** How well an item fits, lower is better, or null when it does not. */
function rank( item: Suggestion, query: string ) {
	const has = ( text: string ) => ` ${ normalize( text ) }`.includes( ` ${ query }` );
	const hasWhole = ( text: string ) => ` ${ normalize( text ) } `.includes( ` ${ query } ` );
	const keywords = item.keywords.split( ',' );
	const checks = [
		() => normalize( item.label ).startsWith( query ),
		() => hasWhole( item.label ),
		() => keywords.some( keyword => normalize( keyword ) === query ),
		() => has( item.label ),
		() => keywords.some( has ),
		() =>
			item.kind !== 'recipient' &&
			item.product !== 'wordpress' &&
			has( item.product.replace( /[_-]/g, ' ' ) ),
	];
	const score = checks.findIndex( check => check() );
	return score === -1 ? null : score;
}

function search( items: Suggestion[], query: string ) {
	return items
		.map( item => ( { item, score: rank( item, query ) } ) )
		.filter( ( found ): found is { item: Suggestion; score: number } => found.score !== null )
		.sort( ( a, b ) => a.score - b.score )
		.map( found => found.item );
}

/**
 * The one person or place that a typed name can mean, ignoring case and accents.
 *
 * @param options - Who can be reached.
 * @param typed   - A name, a part of it, or a value.
 * @return The option, or undefined when none or several fit.
 */
export function findByName( options: Option[], typed: string ) {
	const query = normalize( typed );
	const known = options.find( option => option.value === typed.trim() );
	// Digits are an ID or a phone number, not a part of a name.
	if ( known || query.length < MIN_NAME_LENGTH || /^[\d\s()+-]+$/.test( query ) ) {
		return known;
	}
	const named = ( test: ( name: string ) => boolean ) =>
		options.filter( ( { label } ) =>
			[ label, label.replace( /[#@]/g, '' ) ].some( name => test( normalize( name ) ) )
		);
	const whole = named( name => name === query );
	const found = whole.length ? whole : named( name => ` ${ name }`.includes( ` ${ query }` ) );
	return found.length === 1 ? found[ 0 ] : undefined;
}

/** Whether the typed words, which end in a space, are the beginning of a longer name. */
const continues = ( { label, keywords }: Suggestion, query: string ) =>
	[ label, keywords ].some( name => normalize( name ).startsWith( `${ query } ` ) );

/**
 * Items for the words just before the caret, preferring the longest phrase that finds any.
 *
 * @param before     - Text up to the caret.
 * @param items      - Triggers and actions that can be picked.
 * @param recipients - Who the action before the text can send to.
 * @return The items and where their phrase starts, or null when nothing fits.
 */
export function suggest( before: string, items: Suggestion[], recipients: Suggestion[] = [] ) {
	const text = before.replace( /\s$/, '' );
	const paused = text !== before;
	const words = [ ...text.matchAll( /[#@]?[\p{L}\p{M}\p{N}'’_-]+/gu ) ];
	const last = words.at( -1 );
	if ( ! last || last.index + last[ 0 ].length !== text.length ) {
		return null;
	}
	// "Send a" would find "Send a webhook" and many more; the first letter of a surname is fine.
	const isLetter = normalize( last[ 0 ] ).length < 2;
	const fillers = _x(
		'a, an, and, for, from, only, that, the, then, this, to, with',
		'Words that should not bring up suggestions while typing; replace with those of your language',
		'jetpack-flow-pkg'
	).split( /,\s*/ );

	for ( const word of words.slice( -MAX_WORDS ) ) {
		const query = normalize( text.slice( word.index ).replace( /^[#@]/, '' ) );
		if ( query.length < MIN_NAME_LENGTH || fillers.includes( normalize( word[ 0 ] ) ) ) {
			continue;
		}
		let found = paused
			? recipients.filter( item => continues( item, query ) )
			: search( recipients, query );
		if ( ! paused && ! isLetter && query.length >= MIN_LENGTH ) {
			found = [ ...found, ...search( items, query ) ];
			if ( ! found.length && query.length > MIN_LENGTH && query.endsWith( 's' ) ) {
				// "forms" finds "form".
				found = search( items, query.slice( 0, -1 ) );
			}
		}
		if ( found.length ) {
			return { start: word.index, items: found };
		}
	}
	return null;
}
