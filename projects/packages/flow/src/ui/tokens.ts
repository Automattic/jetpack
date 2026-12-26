import { __, sprintf } from '@wordpress/i18n';

/** The same names as Engine::TOKEN. */
const TOKEN = /(\{\{\s*[a-z0-9_]+(?:\.[a-z0-9_]+)?\s*\}\})/i;

/** Text and tokens in turns, starting with text: every odd part is a token. */
export const splitTokens = ( text: string ) => text.split( TOKEN );

export const hasToken = ( text: string ) => TOKEN.test( text );

/** Names of the values in a text. */
export const tokensIn = ( text: string ) =>
	splitTokens( text )
		.filter( ( part, index ) => index % 2 )
		.map( token => token.replace( /[{}\s]/g, '' ) );

export const toToken = ( name: string ) => `{{${ name }}}`;

/** Name of a value, with or without the braces, for people: "post_url" is "Post URL". */
export const tokenLabel = ( token: string ) =>
	token
		.replace( /[{}\s]/g, '' )
		.split( '.' )
		.map( name => {
			const words = name
				.replace( /_+/g, ' ' )
				.trim()
				.replace( /\b(ai|id|ip|url)\b/gi, word => word.toUpperCase() );
			return words.charAt( 0 ).toUpperCase() + words.slice( 1 );
		} )
		.join( ' › ' );

/** The text for places that cannot show badges, such as a tooltip. */
export const quoteTokens = ( text: string ) =>
	splitTokens( text )
		.map( ( part, index ) =>
			/* translators: %s: name of a value, such as Form title. */
			index % 2 ? sprintf( __( '“%s”', 'jetpack-flow-pkg' ), tokenLabel( part ) ) : part
		)
		.join( '' );
