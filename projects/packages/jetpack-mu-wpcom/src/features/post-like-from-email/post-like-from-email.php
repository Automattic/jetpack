<?php
/**
 * Post Like From Email
 *
 * Handles Like-button clicks originating from post-notification emails on
 * Atomic/WoW sites. Opening the link renders the post with a script that sends
 * the same URL back as a POST; only that POST is proxied to the wpcom/v2/email-like
 * endpoint (which validates the HMAC and records the like server-side). The script then
 * asks the Like button to refresh, and the like parameters survive old-slug redirects
 * but stay out of the URL that the page's own links and forms are built from.
 *
 * @package automattic/jetpack-mu-wpcom
 */

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Request is authenticated server-side via HMAC, not via WP nonces.

use Automattic\Jetpack\Connection\Client;

/**
 * Query parameters that a Like link in a post email carries.
 *
 * @return string[]
 */
function wpcom_post_like_from_email_params() {
	return array( 'like', 'postid', 'like_actor', 'like_hmac', 'source' );
}

/**
 * Detect a like-from-email request; on POST, forward it to wpcom and redirect to the post.
 *
 * Any other method renders the post and prints the script that sends the POST.
 * The response body from the wpcom endpoint is intentionally ignored.
 *
 * @return void
 */
function wpcom_handle_post_like_from_email() {
	if ( ! isset( $_GET['like'] ) || ! isset( $_GET['postid'] ) || ! isset( $_GET['like_actor'] ) || ! isset( $_GET['like_hmac'] ) ) {
		return;
	}

	if ( 1 !== (int) $_GET['like'] ) {
		return;
	}

	// On wpcom, the like is already handled at the same priority — bail to avoid
	// double-firing if jetpack-mu-wpcom is loaded inside wpcom.
	if ( defined( 'IS_WPCOM' ) && IS_WPCOM ) {
		return;
	}

	// Opening a link must not save a like, so the page sends it as a POST once it loads.
	if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
		// First in the head, so that no other script sees the signed URL.
		add_action( 'wp_head', 'wpcom_print_post_like_from_email_script', PHP_INT_MIN );
		add_filter( 'old_slug_redirect_url', 'wpcom_post_like_from_email_keep_params' );
		// Last, because redirect_canonical() needs the parameters first.
		add_action( 'template_redirect', 'wpcom_post_like_from_email_strip_request_uri', PHP_INT_MAX );
		return;
	}

	$postid     = (int) $_GET['postid'];
	$like_actor = sanitize_text_field( wp_unslash( $_GET['like_actor'] ) );
	$like_hmac  = sanitize_text_field( wp_unslash( $_GET['like_hmac'] ) );

	if ( $postid <= 0 || '' === $like_actor || '' === $like_hmac ) {
		return;
	}

	$blog_id = get_wpcom_blog_id();
	if ( ! $blog_id ) {
		return;
	}

	Client::wpcom_json_api_request_as_blog(
		'/sites/' . $blog_id . '/email-like',
		'2',
		array(
			'method'  => 'POST',
			'headers' => array(
				'content-type' => 'application/json',
			),
		),
		wp_json_encode(
			array(
				'post_id'    => $postid,
				'like_actor' => $like_actor,
				'like_hmac'  => $like_hmac,
			),
			JSON_UNESCAPED_SLASHES
		),
		'wpcom'
	);

	$permalink = get_permalink( $postid );
	if ( ! $permalink ) {
		$permalink = home_url( '/' );
	}

	wp_safe_redirect( $permalink );
	exit;
}
add_action( 'template_redirect', 'wpcom_handle_post_like_from_email', 1 );

/**
 * Put the like parameters back on a renamed post's new URL, which wp_old_slug_redirect() builds without the query string.
 *
 * @param string $link The new URL.
 * @return string
 */
function wpcom_post_like_from_email_keep_params( $link ) {
	$params = array();
	foreach ( wpcom_post_like_from_email_params() as $name ) {
		if ( isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ) {
			$params[ $name ] = rawurlencode( wp_unslash( $_GET[ $name ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Encoded for the URL, and validated by the endpoint.
		}
	}
	return add_query_arg( $params, $link );
}

/**
 * Remove the like parameters from REQUEST_URI, so that links and forms built from the current URL leave them out.
 *
 * @return void
 */
function wpcom_post_like_from_email_strip_request_uri() {
	if ( isset( $_SERVER['REQUEST_URI'] ) ) {
		$_SERVER['REQUEST_URI'] = remove_query_arg( wpcom_post_like_from_email_params(), $_SERVER['REQUEST_URI'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Written back where it came from, still slashed as WordPress keeps it.
	}
}

/**
 * Print the script that sends the like as a POST, refreshes the Like button once it's saved, and strips the like parameters from the address bar.
 *
 * @return void
 */
function wpcom_print_post_like_from_email_script() {
	$refresh = array(
		'event'   => 'refreshPostLikes',
		'blog_id' => (int) get_wpcom_blog_id(),
		'post_id' => isset( $_GET['postid'] ) ? (int) $_GET['postid'] : 0,
	);

	wp_print_inline_script_tag(
		sprintf(
			<<<'JS'
( function () {
	var url = new URL( window.location.href );
	var refresh = %1$s;
	window.fetch( url.href, { method: 'POST', redirect: 'manual', keepalive: true } ).then( function ( response ) {
		// The handler redirects only after it has sent the like to WordPress.com.
		var likes = window.frames[ 'likes-master' ];
		if ( 'opaqueredirect' === response.type && likes ) {
			likes.postMessage( JSON.stringify( { type: 'likesMessage', data: refresh } ), 'https://widgets.wp.com' );
		}
	} ).catch( function () {} );
	%2$s.forEach( function ( name ) {
		url.searchParams.delete( name );
	} );
	window.history.replaceState( null, '', url.href );
} )();
JS
			,
			wp_json_encode( $refresh, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ),
			wp_json_encode( wpcom_post_like_from_email_params(), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES )
		)
	);
}
