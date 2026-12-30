/* global jetpack_recipes_vars */
( function ( $ ) {
	$( window ).load( function () {
		$( '.jetpack-recipe-print a' ).click( function ( event ) {
			event.preventDefault();

			// Print the DIV.
			$( this )
				.closest( '.jetpack-recipe' )
				.printThis( {
					// printThis expects HTML here, but the title is plain text.
					pageTitle: $( '<div>' ).text( jetpack_recipes_vars.pageTitle ).html(),
					loadCSS: jetpack_recipes_vars.loadCSS,
				} );
		} );
	} );
} )( jQuery );
