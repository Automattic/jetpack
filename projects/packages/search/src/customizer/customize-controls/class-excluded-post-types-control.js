/* eslint-disable no-var */
/* global jQuery */

// The Customizer injects control markup when its section embeds, after DOM ready, so bind in ready().
window.wp.customize.controlConstructor[ 'excluded-post-types' ] =
	window.wp.customize.Control.extend( {
		ready: function () {
			var control = this;

			control.container.on(
				'change',
				'.customize-control-excluded-post-type-checkbox',
				function () {
					var $checkboxes = control.container.find(
						'.customize-control-excluded-post-type-checkbox'
					);
					var newValue = $checkboxes
						.filter( ':checked' )
						.map( function () {
							return jQuery( this ).val();
						} )
						.toArray();
					control.setting.set( newValue.join( ',' ) );

					// Disable the last unchecked checkbox to prevent the user from excluding all post types.
					var $unchecked = $checkboxes.not( ':checked' );
					$unchecked.prop( 'disabled', $unchecked.length <= 1 );
				}
			);
		},
	} );
