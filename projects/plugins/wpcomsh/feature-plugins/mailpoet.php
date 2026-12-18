<?php
/**
 * MailPoet plugin tweaks for WoA sites.
 *
 * @package wpcomsh
 */

/**
 * Prevent MailPoet from redirecting wp-admin to its onboarding page after activation.
 *
 * WoA activates MailPoet during the Simple-to-Atomic transfer and on managed reactivations, which the user never asked for.
 * Priority 1 clears `mailpoet_plugin_activated` before MailPoet's own admin_init handler (priority 10) reads it.
 */
function wpcomsh_suppress_mailpoet_activation_redirect() {
	if ( get_option( 'mailpoet_plugin_activated' ) ) {
		delete_option( 'mailpoet_plugin_activated' );
	}
}
add_action( 'admin_init', 'wpcomsh_suppress_mailpoet_activation_redirect', 1 );
