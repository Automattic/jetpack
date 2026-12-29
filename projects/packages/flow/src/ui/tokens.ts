import { __, sprintf } from '@wordpress/i18n';

/** The same as Engine::TOKEN. */
const TOKEN = /(\{\{\s*[a-z0-9_]+(?:\.[a-z0-9_]+)?\s*(?:\|\s*fallback:\s*'[^{}]*'\s*)?\}\})/i;

/** Text and tokens in turns, starting with text: every odd part is a token. */
export const splitTokens = ( text: string ) => text.split( TOKEN );

export const hasToken = ( text: string ) => TOKEN.test( text );

/** The name in a token, and the text to use when its value is empty. */
export const parseToken = ( token: string ) => {
	const [ , name = '', fallback = '' ] =
		token.match( /^\{*\s*([^\s|{}]+)\s*(?:\|\s*fallback:\s*'([^{}]*)'\s*)?\}*$/i ) ?? [];
	return { name, fallback };
};

/** Names of the values in a text. */
export const tokensIn = ( text: string ) =>
	splitTokens( text )
		.filter( ( part, index ) => index % 2 )
		.map( token => parseToken( token ).name );

export const toToken = ( name: string, fallback = '' ) => {
	// Braces would end the token early.
	const text = fallback.replace( /[{}]/g, '' );
	return text ? `{{${ name } | fallback: '${ text }'}}` : `{{${ name }}}`;
};

/** Name of a value, with or without the braces, for people: "post_url" is "Post URL". */
export const tokenLabel = ( token: string ): string => {
	const { name: path, fallback } = parseToken( token );
	const label = path
		.split( '.' )
		.map( name => {
			const words = name
				.replace( /_+/g, ' ' )
				.trim()
				.replace( /\b(ai|id|ip|url)\b/gi, word => word.toUpperCase() );
			return words.charAt( 0 ).toUpperCase() + words.slice( 1 );
		} )
		.join( ' › ' );
	return fallback
		? /* translators: 1: name of a value, such as First name. 2: text used when it is empty. */
			sprintf( __( '%1$s or “%2$s”', 'jetpack-flow-pkg' ), label, fallback )
		: label;
};

/** The text for places that cannot show badges, such as a tooltip. */
export const quoteTokens = ( text: string ) =>
	splitTokens( text )
		.map( ( part, index ) =>
			/* translators: %s: name of a value, such as Form title. */
			index % 2 ? sprintf( __( '“%s”', 'jetpack-flow-pkg' ), tokenLabel( part ) ) : part
		)
		.join( '' );
