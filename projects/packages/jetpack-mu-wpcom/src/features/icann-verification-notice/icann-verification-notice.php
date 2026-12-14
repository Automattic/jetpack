<?php
/**
 * Dashboard notice for the owner of a domain whose ICANN contact verification is pending or overdue.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Connection\Client;
use Automattic\Jetpack\Constants;

const WPCOM_ICANN_NOTICE_CACHE_PREFIX = 'wpcom_icann_notice_';
const WPCOM_ICANN_NOTICE_DISMISSED    = 'wpcom_icann_notice_dismissed';
const WPCOM_ICANN_NOTICE_DISMISS_FOR  = DAY_IN_SECONDS;

/**
 * The notice entry for a domain, or null when its contact email needs nothing.
 *
 * @param string $domain    Domain name.
 * @param bool   $pending   Whether its contact verification is pending.
 * @param bool   $suspended Whether it is suspended for lack of verification.
 * @return array{domain:string,suspended:bool}|null
 */
function wpcom_icann_notice_entry( string $domain, bool $pending, bool $suspended ): ?array {
	// Moving a domain can clear the pending flag of a domain that stays suspended.
	if ( ! $pending && ! $suspended ) {
		return null;
	}
	return array(
		'domain'    => $domain,
		'suspended' => $suspended,
	);
}

/**
 * Keeps the domains the current user owns that still need their contact email verified.
 *
 * @param array<int,object> $domains Domain objects from /sites/{id}/domains (v1.2), requested as the current user.
 * @return array<int,array{domain:string,suspended:bool}>
 */
function wpcom_icann_notice_domains_from_api( array $domains ): array {
	$needs_verification = array();
	foreach ( $domains as $domain ) {
		if ( ! is_object( $domain ) || empty( $domain->domain ) || empty( $domain->current_user_is_owner ) ) {
			continue;
		}
		$entry = wpcom_icann_notice_entry( (string) $domain->domain, ! empty( $domain->is_pending_icann_verification ), ! empty( $domain->is_icann_verification_suspended ) );
		if ( $entry ) {
			$needs_verification[] = $entry;
		}
	}
	return $needs_verification;
}

/**
 * The current user's domains on this site that still need their contact email verified, or null when the lookup failed.
 *
 * @return array<int,array{domain:string,suspended:bool}>|null
 */
function wpcom_icann_notice_lookup(): ?array {
	if ( Constants::is_true( 'IS_WPCOM' ) ) {
		if ( ! class_exists( 'Domain_Management' ) ) {
			return null;
		}
		// Already limited to the domains the current user owns.
		$needs_verification = array();
		foreach ( \Domain_Management::get_paid_domains_with_icann_verification_status() as $domain ) {
			$entry = wpcom_icann_notice_entry( (string) $domain['domain'], ! empty( $domain['is_pending_icann_verification'] ), ! empty( $domain['is_icann_verification_suspended'] ) );
			if ( $entry ) {
				$needs_verification[] = $entry;
			}
		}
		return $needs_verification;
	}

	$site_id = (int) \Jetpack_Options::get_option( 'id' );
	if ( ! $site_id ) {
		return null;
	}

	// As the user, not the blog, so the response says which domains they own.
	$response = Client::wpcom_json_api_request_as_user(
		sprintf( '/sites/%d/domains', $site_id ),
		'1.2',
		array(
			'method'  => 'GET',
			'timeout' => 5,
		),
		null,
		'rest'
	);
	if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
		return null;
	}

	$body = json_decode( wp_remote_retrieve_body( $response ) );
	if ( ! is_object( $body ) || ! isset( $body->domains ) || ! is_array( $body->domains ) ) {
		return null;
	}
	return wpcom_icann_notice_domains_from_api( $body->domains );
}

/**
 * The current user's domains that need verification, cached per user.
 *
 * Nothing pending, the usual answer, is kept for 12 hours. While something is pending it is
 * rechecked every 10 minutes, so the notice goes away soon after the owner verifies.
 *
 * @return array<int,array{domain:string,suspended:bool}>
 */
function wpcom_icann_notice_get_domains(): array {
	$cache_key = WPCOM_ICANN_NOTICE_CACHE_PREFIX . get_current_user_id();
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$domains = wpcom_icann_notice_lookup();
	if ( null === $domains ) {
		set_transient( $cache_key, array(), 5 * MINUTE_IN_SECONDS );
		return array();
	}

	set_transient( $cache_key, $domains, empty( $domains ) ? 12 * HOUR_IN_SECONDS : 10 * MINUTE_IN_SECONDS );
	return $domains;
}

/**
 * Drops the domains the user hid within the last day.
 *
 * @param array<int,array{domain:string,suspended:bool}> $domains   Domains that need verification.
 * @param array<string,int>                              $dismissed Domain name => time it was hidden.
 * @param int                                            $now       Current time.
 * @return array<int,array{domain:string,suspended:bool}>
 */
function wpcom_icann_notice_without_dismissed( array $domains, array $dismissed, int $now ): array {
	return array_values(
		array_filter(
			$domains,
			static function ( $domain ) use ( $dismissed, $now ) {
				$dismissed_at = (int) ( $dismissed[ $domain['domain'] ] ?? 0 );
				return $now - $dismissed_at >= WPCOM_ICANN_NOTICE_DISMISS_FOR;
			}
		)
	);
}

/**
 * Renders the notice on the Dashboard screen.
 */
function wpcom_icann_notice_render() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'dashboard' !== $screen->id || ! current_user_can( 'manage_options' ) || ! is_user_connected( get_current_user_id() ) ) {
		return;
	}

	$dismissed = get_user_meta( get_current_user_id(), WPCOM_ICANN_NOTICE_DISMISSED, true );
	$domains   = wpcom_icann_notice_without_dismissed( wpcom_icann_notice_get_domains(), is_array( $dismissed ) ? $dismissed : array(), time() );

	foreach ( $domains as $domain ) {
		$name        = $domain['domain'];
		$verify_url  = 'https://wordpress.com/domains/manage/' . rawurlencode( $name ) . '/edit';
		$dismiss_url = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'wpcom_icann_notice_dismiss',
					'domain' => rawurlencode( $name ),
				),
				admin_url( 'admin-post.php' )
			),
			'wpcom_icann_notice_dismiss_' . $name
		);
		$message     = $domain['suspended']
			/* translators: %s: domain name, e.g. example.com */
			? __( '%s is suspended because its contact email address wasn’t verified. Verify it to get the domain working again.', 'jetpack-mu-wpcom' )
			/* translators: %s: domain name, e.g. example.com */
			: __( 'Verify the contact email address for %s, or the domain will stop working. Look for the verification email in the inbox of the domain’s contact address.', 'jetpack-mu-wpcom' );
		?>
		<div class="notice notice-error">
			<p><?php echo wp_kses( sprintf( $message, '<strong>' . esc_html( $name ) . '</strong>' ), array( 'strong' => array() ) ); ?></p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( $verify_url ); ?>"><?php esc_html_e( 'Verify email', 'jetpack-mu-wpcom' ); ?></a>
				<a class="button" href="<?php echo esc_url( $dismiss_url ); ?>"><?php esc_html_e( 'I’ve already verified it', 'jetpack-mu-wpcom' ); ?></a>
			</p>
		</div>
		<?php
	}
}
add_action( 'admin_notices', 'wpcom_icann_notice_render' );

/**
 * Hides the notice for one domain for a day and drops the cached lookup, so the next
 * Dashboard view asks again: a verified domain is gone for good, a pending one comes back.
 *
 * @return never
 */
function wpcom_icann_notice_handle_dismiss() {
	$domain = isset( $_GET['domain'] ) ? sanitize_text_field( wp_unslash( $_GET['domain'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified just below; the nonce action includes the domain.
	check_admin_referer( 'wpcom_icann_notice_dismiss_' . $domain );

	$user_id   = get_current_user_id();
	$dismissed = get_user_meta( $user_id, WPCOM_ICANN_NOTICE_DISMISSED, true );
	$now       = time();
	$dismissed = array_filter(
		is_array( $dismissed ) ? $dismissed : array(),
		static function ( $dismissed_at ) use ( $now ) {
			return $now - (int) $dismissed_at < WPCOM_ICANN_NOTICE_DISMISS_FOR;
		}
	);

	$dismissed[ $domain ] = $now;
	update_user_meta( $user_id, WPCOM_ICANN_NOTICE_DISMISSED, $dismissed );
	delete_transient( WPCOM_ICANN_NOTICE_CACHE_PREFIX . $user_id );

	wp_safe_redirect( admin_url() );
	exit;
}
add_action( 'admin_post_wpcom_icann_notice_dismiss', 'wpcom_icann_notice_handle_dismiss' );
