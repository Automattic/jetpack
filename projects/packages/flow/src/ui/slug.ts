/** Turns text into an ID as it is typed, so it may still end in an underscore. */
export const toId = ( text: string ) =>
	text
		.toLowerCase()
		.replace( /[^a-z0-9]+/g, '_' )
		.replace( /^[^a-z]+/, '' )
		.slice( 0, 40 );

/** Finished ID, which never ends in an underscore. */
export const toSlug = ( text: string ) => toId( text ).replace( /_+$/, '' );
