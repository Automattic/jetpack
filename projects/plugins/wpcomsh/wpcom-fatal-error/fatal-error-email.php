<?php
/**
 * Rewrite the recovery-mode email WordPress sends when a fatal error is
 * detected, so a non-technical site admin can understand what happened and
 * act without needing wp-admin credentials. It uses the WordPress.com email
 * template, like the other emails the site sends.
 *
 * @package wpcomsh
 */

/**
 * Filter callback for `recovery_mode_email`. Replaces subject, message, and
 * headers with the WordPress.com-branded rewrite.
 *
 * Runs at priority 20 so the `to`-blanking filter in functions.php (which
 * disables the email for opted-out sites) wins — when `to` is empty we
 * short-circuit, since wp_mail will drop the message regardless.
 *
 * `$url` and `$extension` are marked optional because some WordPress versions
 * (and some host-specific forks) only pass two arguments to this filter;
 * missing info simply skips the parts of the email that need it.
 *
 * @param array  $email     { to, subject, message, headers }.
 * @param string $url       Core-generated recovery-mode URL. Defaults to ''.
 * @param array  $extension { slug, type } — plugin or theme blamed by core. Defaults to [].
 * @return array
 */
function wpcomsh_fatal_customize_recovery_email( $email, $url = '', $extension = array() ) {
	unset( $extension );

	if ( empty( $email['to'] ) ) {
		// Distinguish the two reasons `to` lands empty here so they're
		// filterable downstream: `…_disabled` when the opt-out filter in
		// functions.php (`wpcomsh_disable_fatal_error_emails`, priority 10)
		// blanked it, vs `…_no_recipient` when core's
		// `get_recovery_mode_email_address()` returned empty (no admin_email
		// and no RECOVERY_MODE_EMAIL) — the latter is a real failure since
		// the admin won't receive the recovery link.
		$error_info = wpcomsh_fatal_get_last_error();
		$plugin     = $error_info ? wpcomsh_fatal_identify_plugin( $error_info ) : null;
		if ( is_array( $plugin ) ) {
			$message = get_option( 'wpcomsh_disable_fatal_error_emails', false )
				? 'wpcomsh_fatal_recovery_email_disabled'
				: 'wpcomsh_fatal_recovery_email_no_recipient';
			wpcomsh_fatal_log_event( $plugin, $message );
		}
		return $email;
	}

	wpcomsh_fatal_load_textdomain();

	$site_name = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
	$site_url  = home_url( '/' );

	$error_info  = wpcomsh_fatal_get_last_error();
	$plugin      = $error_info ? wpcomsh_fatal_identify_plugin( $error_info ) : null;
	$environment = wpcomsh_fatal_get_environment_lines();

	if ( is_array( $plugin ) ) {
		wpcomsh_fatal_log_event( $plugin, 'wpcomsh_fatal_recovery_email' );
	}

	$email['subject'] = wpcomsh_fatal_build_email_subject( $site_name, $plugin );
	$email['message'] = wpcomsh_fatal_build_email_message( $site_url, (string) $url, $plugin, $error_info, $environment );
	$email['headers'] = wpcomsh_fatal_merge_html_content_type( $email['headers'] ?? '' );

	return $email;
}
add_filter( 'recovery_mode_email', 'wpcomsh_fatal_customize_recovery_email', 20, 3 );
require_once dirname( __DIR__ ) . '/email-template/email-template.php';

/**
 * Force the Content-Type header to HTML while preserving any other headers
 * the caller (or upstream filter) already set. Accepts a string or array.
 *
 * @param string|array $headers Existing headers from the email payload.
 * @return array
 */
function wpcomsh_fatal_merge_html_content_type( $headers ) {
	return wpcomsh_email_template_html_headers( $headers );
}

/**
 * Pull the raw PHP error out of the same request that's sending the email.
 * The `recovery_mode_email` filter signature doesn't include `$error`, but
 * the email is dispatched from inside `WP_Fatal_Error_Handler::handle()` —
 * so `error_get_last()` still holds the fatal we're notifying about.
 *
 * Best-effort: returns null when nothing useful is available (e.g. when the
 * filter is invoked outside a fatal, like from the dev test harness).
 *
 * @return array{message:string,file:string,line:int}|null
 */
function wpcomsh_fatal_get_last_error() {
	$error = error_get_last();
	if ( ! is_array( $error ) || empty( $error['message'] ) ) {
		return null;
	}
	return array(
		'message' => (string) $error['message'],
		'file'    => (string) ( $error['file'] ?? '' ),
		'line'    => (int) ( $error['line'] ?? 0 ),
	);
}

/**
 * Build the subject line. Leading with the site name in brackets matches
 * admin-email conventions so inbox filters group these predictably.
 *
 * @param string     $site_name Site title (decoded).
 * @param array|null $plugin    Resolved extension info, or null when unknown.
 * @return string
 */
function wpcomsh_fatal_build_email_subject( $site_name, $plugin ) {
	if ( $plugin && ! empty( $plugin['name'] ) ) {
		return sprintf(
			/* translators: 1: site name, 2: plugin or theme display name. */
			__( '[%1$s] %2$s caused a critical error on your site', 'wpcomsh' ),
			$site_name,
			$plugin['name']
		);
	}
	return sprintf(
		/* translators: %s: site name. */
		__( '[%s] Your site hit a critical error', 'wpcomsh' ),
		$site_name
	);
}

/**
 * Build the HTML message body in the WordPress.com email template: one main action
 * (Fix my site), recovery mode as the fallback, and error details for developers last.
 *
 * @param string     $site_url     Site home URL.
 * @param string     $recovery_url Core recovery-mode URL, or '' when unavailable.
 * @param array|null $plugin       Resolved extension info, or null.
 * @param array|null $error_info   { message, file, line } from error_get_last(), or null.
 * @param string[]   $environment  Environment detail lines ("Label: value").
 * @return string
 */
function wpcomsh_fatal_build_email_message( $site_url, $recovery_url, $plugin, $error_info = null, $environment = array() ) {
	$kind = $plugin ? ( 'themes' === $plugin['kind'] ? 'theme' : 'plugin' ) : '';
	$host = (string) wp_parse_url( $site_url, PHP_URL_HOST );

	$intro     = array(
		/* translators: %s: site address, e.g. example.com. */
		'plugin' => __( 'A plugin on %s caused a fatal error, so your site may be down for visitors until it’s fixed.', 'wpcomsh' ),
		/* translators: %s: site address, e.g. example.com. */
		'theme'  => __( 'A theme on %s caused a fatal error, so your site may be down for visitors until it’s fixed.', 'wpcomsh' ),
		/* translators: %s: site address, e.g. example.com. */
		''       => __( 'Something on %s caused a fatal error, so your site may be down for visitors until it’s fixed.', 'wpcomsh' ),
	)[ $kind ];
	$next_step = array(
		'plugin' => __( 'Open your site in the dashboard to see what went wrong and how to fix it. In most cases, deactivating this plugin brings your site back.', 'wpcomsh' ),
		'theme'  => __( 'Open your site in the dashboard to see what went wrong and how to fix it. In most cases, switching to another theme brings your site back.', 'wpcomsh' ),
		''       => __( 'Open your site in the dashboard to see what went wrong and how to fix it.', 'wpcomsh' ),
	)[ $kind ];
	$recovery  = array(
		'plugin' => __( 'Use recovery mode. It signs you in with this plugin paused, so you can deactivate it safely.', 'wpcomsh' ),
		'theme'  => __( 'Use recovery mode. It signs you in with this theme paused, so you can switch themes safely.', 'wpcomsh' ),
		''       => __( 'Use recovery mode. It signs you in with the broken code paused, so you can fix it safely.', 'wpcomsh' ),
	)[ $kind ];

	$body = wpcomsh_email_template_paragraph( sprintf( esc_html( $intro ), '<span style="font-weight: 500;">' . esc_html( $host ) . '</span>' ) );

	if ( $plugin ) {
		$meta = 'theme' === $kind ? __( 'Theme', 'wpcomsh' ) : __( 'Plugin', 'wpcomsh' );
		if ( ! empty( $plugin['version'] ) ) {
			/* translators: 1: "Plugin" or "Theme", 2: version number. */
			$meta = sprintf( __( '%1$s · Version %2$s', 'wpcomsh' ), $meta, $plugin['version'] );
		}
		$body .= '<div style="margin: 0 0 16px; padding: 16px 20px; background-color: #fcf0f1; border: 1px solid #facfd2; border-radius: 4px;">'
			. wpcomsh_email_template_paragraph( esc_html__( 'Likely cause', 'wpcomsh' ), 'margin-bottom: 4px; font-size: 12px; line-height: 20px; font-weight: 500; color: #b32d2e; text-transform: uppercase;' )
			. wpcomsh_email_template_paragraph( esc_html( $plugin['name'] ), 'margin-bottom: 4px; font-size: 20px; line-height: 26px; font-weight: 500;' )
			. wpcomsh_email_template_paragraph( esc_html( $meta ), 'margin-bottom: 0; font-size: 14px; line-height: 20px; color: ' . WPCOMSH_EMAIL_TEMPLATE_MUTED_COLOR . ';' )
			. '</div>';
	}

	$body .= wpcomsh_email_template_paragraph( esc_html( $next_step ) );
	$body .= wpcomsh_email_template_button( __( 'Fix my site', 'wpcomsh' ), wpcomsh_fatal_dashboard_url() );

	$admin_screen = wpcomsh_fatal_admin_screen();
	if ( '' !== $admin_screen ) {
		$body .= wpcomsh_email_template_paragraph(
			sprintf(
				/* translators: %s: path of the wp-admin screen that crashed, such as /wp-admin/edit.php. */
				esc_html__( 'The error happened on this admin screen: %s', 'wpcomsh' ),
				'<code>' . esc_html( $admin_screen ) . '</code>'
			)
		);
	}

	if ( '' !== $recovery_url ) {
		$body .= wpcomsh_email_template_paragraph( esc_html__( 'Can’t open your dashboard?', 'wpcomsh' ), 'margin-bottom: 8px; font-weight: 500;' );
		$body .= wpcomsh_email_template_paragraph( esc_html( $recovery ), 'margin-bottom: 8px;' );
		$body .= wpcomsh_email_template_paragraph( wpcomsh_email_template_link( $recovery_url, __( 'Sign in with recovery mode', 'wpcomsh' ) ), 'margin-bottom: 8px;' );
		$body .= wpcomsh_email_template_paragraph( esc_html__( 'This link works for 1 day. If the error happens again after that, we’ll email you a new one.', 'wpcomsh' ), 'margin-bottom: 24px; font-size: 14px; line-height: 20px; color: ' . WPCOMSH_EMAIL_TEMPLATE_MUTED_COLOR . ';' );
	}

	$body .= wpcomsh_email_template_paragraph(
		sprintf(
			/* translators: %s: site address, linked. */
			esc_html__( 'P.S. Not sure anything’s wrong? Visit %s to check.', 'wpcomsh' ),
			wpcomsh_email_template_link( $site_url, $host )
		),
		'margin-bottom: 24px;'
	);

	if ( $error_info ) {
		$error_line = (string) $error_info['message'];
		if ( '' !== $error_info['file'] && $error_info['line'] > 0 && false === strpos( $error_line, $error_info['file'] ) ) {
			$error_line .= sprintf(
				/* translators: 1: error file path, 2: error line number. */
				' ' . __( '(in %1$s, line %2$d)', 'wpcomsh' ),
				$error_info['file'],
				$error_info['line']
			);
		}
		$body .= wpcomsh_email_template_code_box( __( 'Error details for developers', 'wpcomsh' ), $error_line );
	}

	if ( ! empty( $environment ) ) {
		$environment = preg_replace( '/^(WordPress|PHP): /', '$1 ', $environment );
		$body       .= wpcomsh_email_template_code_box( __( 'Environment', 'wpcomsh' ), implode( ' · ', $environment ) );
	}

	return wpcomsh_email_template_render(
		array(
			'subject'   => __( 'Your site has a critical error', 'wpcomsh' ),
			'heading'   => __( 'Your site has a critical error', 'wpcomsh' ),
			'preheader' => sprintf( $intro, $host ),
			'body'      => $body,
		)
	);
}

/**
 * The site's critical-error page in the WordPress.com dashboard. The page falls back to the site
 * overview when no fatal is recorded, so the link stays valid after the site recovers.
 *
 * @return string
 */
function wpcomsh_fatal_dashboard_url() {
	$slug = function_exists( 'wpcom_get_site_slug' ) ? wpcom_get_site_slug() : (string) wp_parse_url( home_url(), PHP_URL_HOST );
	return 'https://my.wordpress.com/sites/' . $slug . '/critical-error';
}

/**
 * The wp-admin screen that crashed, as a path plus its `page` value. The rest of the query string
 * is dropped because it can hold tokens, nonces and signatures.
 *
 * @return string Empty when the request was not an administrator's or not for a wp-admin screen.
 */
function wpcomsh_fatal_admin_screen() {
	try {
		$context = wpcomsh_fatal_request_context();
		if ( 'wp-admin' !== $context['kind'] || str_ends_with( $context['path'], '/admin-post.php' ) ) {
			return '';
		}

		// Whoever makes the request chooses the URL, so only an administrator's may reach the email.
		$user_id = wpcomsh_fatal_current_user_id();
		if ( ! $user_id || ! user_can( $user_id, 'manage_options' ) ) {
			return '';
		}

		$admin_path = rtrim( (string) wp_parse_url( admin_url(), PHP_URL_PATH ), '/' );
		if ( ! preg_match( '#^' . preg_quote( $admin_path, '#' ) . '(/[\w-]+\.php)?$#D', $context['path'] ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only names the screen in the email.
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';

		return $context['path'] . ( preg_match( '#^[\w./-]{1,100}$#D', $page ) ? '?page=' . $page : '' );
	} catch ( \Throwable $e ) { // A misbehaving filter must not cost the owner the email.
		return '';
	}
}

/**
 * Stylesheet for the previous email design.
 *
 * @deprecated $$next-version$$ The email now uses the WordPress.com email template's inline styles.
 * @return string
 */
function wpcomsh_fatal_email_styles() {
	_deprecated_function( __FUNCTION__, 'wpcomsh-$$next-version$$' );
	return '';
}
