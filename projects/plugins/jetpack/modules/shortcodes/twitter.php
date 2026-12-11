<?php
/**
 * Twitter/X oEmbed proxy functionality.
 *
 * This file handles proxying Twitter/X oEmbed requests through Automattic's infrastructure
 * to minimize issues with rate limiting with 404 responses from Twitter/X.
 *
 * Unlike tweet.php which handles the [tweet] shortcode, this file provides core oEmbed support
 * and is force-loaded via module-extras.php regardless of module status.
 *
 * @package automattic/jetpack
 * @since 14.5
 */

use Automattic\Jetpack\Connection\Client;
use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Status;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Get the URL of the WordPress.com endpoint that proxies Twitter/X oEmbed requests.
 *
 * @since $$next-version$$
 *
 * @return string The endpoint URL, without a query string.
 */
function jetpack_twitter_oembed_proxy_url() {
	return esc_url_raw( Constants::get_constant( 'JETPACK__WPCOM_JSON_API_BASE' ) . '/wpcom/v2/oembed-proxy' );
}

/**
 * Check whether a URL is the WordPress.com Twitter/X oEmbed proxy endpoint, with any query string.
 *
 * @since $$next-version$$
 *
 * @param string $url The URL to check.
 *
 * @return bool
 */
function jetpack_is_twitter_oembed_proxy_url( $url ) {
	return explode( '?', (string) $url, 2 )[0] === jetpack_twitter_oembed_proxy_url();
}

/**
 * Remove the hooks that add JP auth headers to a proxied oEmbed request.
 *
 * @since $$next-version$$
 */
function jetpack_twitter_oembed_remove_hooks() {
	remove_filter( 'oembed_remote_get_args', 'jetpack_twitter_oembed_remote_get_args', 10 );
	remove_action( 'http_api_debug', 'jetpack_twitter_oembed_prepare_retry', 10 );
}

/**
 * Update Twitter providers to use Automattic's Twitter/X oEmbed proxy.
 *
 * See paFLeq-3QD-p2.
 *
 * @param string $provider The URL of the oEmbed provider.
 *
 * @return string The modified URL of the oEmbed provider.
 */
function jetpack_proxy_twitter_oembed_provider( $provider ) {
	// An earlier fetch may have stopped before its request was sent.
	jetpack_twitter_oembed_remove_hooks();

	if ( ! wp_startswith( $provider, 'https://publish.twitter.com/oembed' ) ) {
		return $provider;
	}

	// Allow other plugins to override the proxy URL. This constant should be set on the WordPress.com side
	// to handle proxying after we're authenticated the request with the Jetpack token.
	$oembed_proxy_url = Constants::is_defined( 'JETPACK__TWITTER_OEMBED_PROXY_URL' )
		? Constants::get_constant( 'JETPACK__TWITTER_OEMBED_PROXY_URL' )
		: '';

	// If we don't have a proxy URL, then we'll try to proxy through the WordPress.com.
	// To that end, we need to make sure that we're connected to WP.com and that we're not in offline mode.
	if ( empty( $oembed_proxy_url ) ) {
		if ( ! Jetpack::is_connection_ready() || ( new Status() )->is_offline_mode() ) {
			return $provider;
		}

		$oembed_proxy_url = jetpack_twitter_oembed_proxy_url();

		add_filter( 'oembed_remote_get_args', 'jetpack_twitter_oembed_remote_get_args', 10, 2 );
	}

	return str_replace( 'https://publish.twitter.com/oembed', $oembed_proxy_url, $provider );
}
add_filter( 'oembed_fetch_url', 'jetpack_proxy_twitter_oembed_provider', 10 );

/**
 * Add JP auth headers if we're proxying through WP.com.
 *
 * Applies to one request, then removes itself.
 *
 * @param array  $args oEmbed remote get arguments.
 * @param string $url  URL to be inspected.
 *
 * @return array
 */
function jetpack_twitter_oembed_remote_get_args( $args, $url ) {
	jetpack_twitter_oembed_remove_hooks();

	if ( ! jetpack_is_twitter_oembed_proxy_url( $url ) ) {
		return $args;
	}

	$method         = 'GET';
	$signed_request = Client::build_signed_request(
		compact( 'url', 'method' )
	);

	if ( is_wp_error( $signed_request ) ) {
		return $args;
	}

	$query = array();
	wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
	if ( 'json' === ( $query['format'] ?? '' ) ) {
		add_action( 'http_api_debug', 'jetpack_twitter_oembed_prepare_retry', 10, 5 );
	}

	return $signed_request['request'];
}

/**
 * Add JP auth headers to the XML request that WP_oEmbed::fetch() makes when the JSON one returns a 501.
 *
 * @since $$next-version$$
 *
 * @param array|WP_Error $response     HTTP response or error.
 * @param string         $context      Context under which the hook is fired.
 * @param string         $transport    HTTP transport used.
 * @param array          $request_args HTTP request arguments.
 * @param string|false   $url          The request URL, or false if WordPress rejected it.
 */
function jetpack_twitter_oembed_prepare_retry( $response, $context, $transport, $request_args, $url ) {
	// Skip other requests made while the proxied one is in progress.
	if ( $url && ! jetpack_is_twitter_oembed_proxy_url( $url ) ) {
		return;
	}

	jetpack_twitter_oembed_remove_hooks();

	if ( 501 === wp_remote_retrieve_response_code( $response ) ) {
		add_filter( 'oembed_remote_get_args', 'jetpack_twitter_oembed_remote_get_args', 10, 2 );
	}
}
