<?php
/**
 * Post Like From Email
 *
 * Handles Like-button clicks originating from post-notification emails on
 * Atomic/WoW sites. Opening the link renders the post with a script that sends
 * the same URL back as a POST; only that POST is proxied to the wpcom/v2/email-like
 * endpoint (which validates the HMAC and records the like server-side).
 *
 * @package automattic/jetpack-mu-wpcom
 */

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Request is authenticated server-side via HMAC, not via WP nonces.

use Automattic\Jetpack\Connection\Client;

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
 * Print the script that sends the like as a POST and strips the like parameters from the address bar.
 *
 * @return void
 */
function wpcom_print_post_like_from_email_script() {
	wp_print_inline_script_tag(
		<<<'JS'
( function () {
	var url = new URL( window.location.href );
	window.fetch( url.href, { method: 'POST', redirect: 'manual', keepalive: true } ).catch( function () {} );
	[ 'like', 'postid', 'like_actor', 'like_hmac', 'source' ].forEach( function ( name ) {
		url.searchParams.delete( name );
	} );
	window.history.replaceState( null, '', url.href );
} )();
JS
	);
}
