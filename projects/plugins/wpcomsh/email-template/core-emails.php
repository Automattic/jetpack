<?php
/**
 * Send WordPress core's own emails in the WordPress.com email template.
 *
 * Each core email's own filter records its text; the matching wp_mail() call is
 * then wrapped. Other plugins' emails never pass those filters, so they are left alone.
 *
 * @package wpcomsh
 */

/**
 * Core email filters we wrap, each with its title and the button labels for its key link,
 * keyed by URL regex. A null title keeps the subject, which is already specific.
 *
 * Strings are built on each call so they follow the locale core switched to for the recipient.
 *
 * @return array<string, array{heading:?string, links:string[]}>
 */
function wpcomsh_core_email_filters() {
	return array(
		// To the site owner.
		'wp_new_user_notification_email_admin'   => array(
			'heading' => __( 'Someone created an account on your site', 'wpcomsh' ),
			'links'   => array(),
		),
		'wp_password_change_notification_email'  => array(
			'heading' => __( 'A user on your site changed their password', 'wpcomsh' ),
			'links'   => array(),
		),
		'new_admin_email_content'                => array(
			'heading' => __( 'Confirm your site’s new admin email', 'wpcomsh' ),
			'links'   => array( '#[?&]adminhash=#' => __( 'Confirm new admin email', 'wpcomsh' ) ),
		),
		'site_admin_email_change_email'          => array(
			'heading' => __( 'Your site’s admin email has changed', 'wpcomsh' ),
			'links'   => array(),
		),
		'user_request_confirmed_email_content'   => array(
			'heading' => __( 'A visitor confirmed their privacy request', 'wpcomsh' ),
			'links'   => array( '#-personal-data\.php#' => __( 'Manage privacy requests', 'wpcomsh' ) ),
		),
		'comment_notification_text'              => array(
			'heading' => __( 'New comment on your post', 'wpcomsh' ),
			'links'   => array( '/#comments$/' => __( 'See all comments', 'wpcomsh' ) ),
		),
		'comment_moderation_text'                => array(
			'heading' => __( 'A comment is waiting for your approval', 'wpcomsh' ),
			'links'   => array( '#[?&]action=approve#' => __( 'Approve comment', 'wpcomsh' ) ),
		),
		'auto_plugin_theme_update_email'         => array(
			'heading' => null,
			'links'   => array(
				'#/plugins\.php#' => __( 'Go to Plugins', 'wpcomsh' ),
				'#/themes\.php#'  => __( 'Go to Themes', 'wpcomsh' ),
			),
		),
		'auto_core_update_email'                 => array(
			'heading' => null,
			'links'   => array(
				'#/about\.php#'       => __( 'See what’s new', 'wpcomsh' ),
				'#/update-core\.php#' => __( 'Go to Updates', 'wpcomsh' ),
			),
		),
		// To people with an account on the site.
		'wp_new_user_notification_email'         => array(
			'heading' => __( 'Your new account is ready', 'wpcomsh' ),
			'links'   => array( '#[?&]action=rp#' => __( 'Set your password', 'wpcomsh' ) ),
		),
		'retrieve_password_notification_email'   => array(
			'heading' => __( 'Reset your password', 'wpcomsh' ),
			'links'   => array( '#[?&]action=rp#' => __( 'Reset password', 'wpcomsh' ) ),
		),
		'password_change_email'                  => array(
			'heading' => __( 'Your password was changed', 'wpcomsh' ),
			'links'   => array(),
		),
		'new_user_email_content'                 => array(
			'heading' => __( 'Confirm your new email address', 'wpcomsh' ),
			'links'   => array( '#[?&]newuseremail=#' => __( 'Confirm new email', 'wpcomsh' ) ),
		),
		'wp_application_password_created_email'  => array(
			'heading' => __( 'A new application password was added to your account', 'wpcomsh' ),
			'links'   => array(),
		),
		// To visitors and customers.
		'user_request_action_email_content'      => array(
			'heading' => __( 'Confirm your privacy request', 'wpcomsh' ),
			'links'   => array( '#[?&]action=confirmaction#' => __( 'Confirm request', 'wpcomsh' ) ),
		),
		'wp_privacy_personal_data_email_content' => array(
			'heading' => __( 'Your personal data is ready to download', 'wpcomsh' ),
			'links'   => array( '#/wp-personal-data-exports/#' => __( 'Download your data', 'wpcomsh' ) ),
		),
		'user_erasure_fulfillment_email_content' => array(
			'heading' => __( 'Your personal data has been erased', 'wpcomsh' ),
			'links'   => array(),
		),
	);
}

/**
 * Placeholder values worth bolding when core fills them in: who, what and when.
 *
 * @return string[]
 */
function wpcomsh_core_email_emphasized_placeholders() {
	return array( 'USERNAME', 'NEW_EMAIL', 'ADMIN_EMAIL', 'USER_EMAIL', 'DESCRIPTION', 'EXPIRATION', 'APPLICATION_PASSWORD_NAME' );
}

/**
 * Remember the text of a core email about to be sent. Runs last on that email's own filter.
 *
 * @param string|array $value The email text, or core's { to, subject, message, headers } array.
 * @return string|array Unchanged.
 */
function wpcomsh_core_email_expect( $value ) {
	$message = is_array( $value ) ? ( $value['message'] ?? '' ) : $value;
	$filter  = current_filter();

	/**
	 * Filters whether a WordPress core email is sent in the WordPress.com email template.
	 *
	 * @since $$next-version$$
	 *
	 * @param bool   $wrap   Whether to wrap the email. Default true.
	 * @param string $filter The core filter the email came through, e.g. `retrieve_password_notification_email`.
	 */
	if ( is_string( $message ) && '' !== trim( $message ) && apply_filters( 'wpcomsh_core_email_template', true, $filter ) ) {
		wpcomsh_core_email_pending( $message, $filter );
	}
	return $value;
}

/**
 * Store, or list, the core emails waiting for their wp_mail() call.
 *
 * Some core emails keep `###PLACEHOLDERS###` that core fills in after the filter, so each
 * text is stored as a regex that captures whatever value takes their place.
 *
 * @param string|null $message Email text to remember, or null to only read.
 * @param string      $filter  The core filter it came through.
 * @return array<string, array{filter:string, placeholders:string[]}> Keyed by message regex.
 */
function wpcomsh_core_email_pending( $message = null, $filter = '' ) {
	static $pending = array();

	if ( null !== $message ) {
		$message = str_replace( "\r\n", "\n", $message );
		preg_match_all( '/###([A-Z_]+)###/', $message, $placeholders );
		$pieces  = preg_split( '/###[A-Z_]+###/', $message );
		$pattern = '/\A' . implode( '(.*?)', array_map( 'preg_quote', $pieces, array_fill( 0, count( $pieces ), '/' ) ) ) . '\z/s';

		unset( $pending[ $pattern ] );
		$pending[ $pattern ] = array(
			'filter'       => $filter,
			'placeholders' => $placeholders[1],
		);
		// Comment emails go to several people, so entries stay; keep only the latest few.
		$pending = array_slice( $pending, -20, null, true );
	}

	return $pending;
}

/**
 * Wrap a wp_mail() call whose message is a core email recorded above.
 *
 * @param array $atts { to, subject, message, headers, attachments }.
 * @return array
 */
function wpcomsh_core_email_wrap( $atts ) {
	if ( ! is_array( $atts ) || ! isset( $atts['message'] ) || ! is_string( $atts['message'] ) || false !== stripos( $atts['message'], '<html' ) ) {
		return $atts;
	}

	$message = str_replace( "\r\n", "\n", $atts['message'] );
	foreach ( wpcomsh_core_email_pending() as $pattern => $expected ) {
		if ( ! preg_match( $pattern, $message, $values ) ) {
			continue;
		}
		$config   = wpcomsh_core_email_filters()[ $expected['filter'] ] ?? array();
		$subject  = (string) ( $atts['subject'] ?? '' );
		$emphasis = array();
		foreach ( $expected['placeholders'] as $i => $name ) {
			if ( in_array( $name, wpcomsh_core_email_emphasized_placeholders(), true ) ) {
				$emphasis[] = trim( $values[ $i + 1 ] );
			}
		}

		$atts['message'] = wpcomsh_email_template_render(
			array(
				'subject' => $subject,
				'heading' => $config['heading'] ?? wpcomsh_email_template_heading_from_subject( $subject ),
				'body'    => wpcomsh_email_template_text_to_html( $message, $config['links'] ?? array(), $emphasis ),
			)
		);
		$atts['headers'] = wpcomsh_email_template_html_headers( $atts['headers'] ?? '' );
		break;
	}

	return $atts;
}

/**
 * Hook the core email filters. Runs on `init` because the button labels are translated.
 *
 * @return void
 */
function wpcomsh_core_email_register() {
	foreach ( array_keys( wpcomsh_core_email_filters() ) as $filter ) {
		add_filter( $filter, 'wpcomsh_core_email_expect', PHP_INT_MAX );
	}
	// Late, so a plugin that already turned the email into HTML wins and we skip it.
	add_filter( 'wp_mail', 'wpcomsh_core_email_wrap', 100 );
}
add_action( 'init', 'wpcomsh_core_email_register' );

require_once __DIR__ . '/email-template.php';
