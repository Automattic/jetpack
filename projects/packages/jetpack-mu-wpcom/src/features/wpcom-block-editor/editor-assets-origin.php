<?php
/**
 * Serves the block editor's stylesheets from the site's own domain in the block editor assets endpoint.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Status\Host;

/**
 * Points the stylesheets in the block editor assets response from the static CDN to the editor's own domain.
 *
 * The block editor copies styles that plugins add to the page into its iframed canvas, but can only
 * read stylesheets from the page's domain, as wp-admin's concatenated ones are.
 *
 * @since $$next-version$$
 *
 * @param WP_REST_Response|WP_HTTP_Response|WP_Error|mixed $response Result to send to the client.
 * @param array                                            $handler  Route handler used for the request.
 * @param WP_REST_Request                                  $request  Request used to generate the response.
 * @return WP_REST_Response|WP_HTTP_Response|WP_Error|mixed
 */
function wpcom_serve_block_editor_assets_styles_from_site_domain( $response, $handler, $request ) {
	if ( ! $response instanceof WP_REST_Response || '/wp-block-editor/v1/assets' !== $request->get_route() ) {
		return $response;
	}

	$data = $response->get_data();
	if ( ! is_array( $data ) || empty( $data['styles'] ) || ! is_array( $data['styles'] ) ) {
		return $response;
	}

	$admin  = wp_parse_url( admin_url() );
	$origin = $admin['scheme'] . '://' . $admin['host'] . ( isset( $admin['port'] ) ? ':' . $admin['port'] : '' );
	foreach ( $data['styles'] as $handle => $style ) {
		if ( is_array( $style ) && isset( $style['src'] ) && is_string( $style['src'] ) ) {
			$data['styles'][ $handle ]['src'] = preg_replace( '#^(?:https?:)?//s[0-2]\.wp\.com(?=/wp-content/)#', $origin, $style['src'] );
		}
	}
	$response->set_data( $data );

	return $response;
}

if ( ( new Host() )->is_wpcom_simple() ) {
	add_filter( 'rest_request_after_callbacks', 'wpcom_serve_block_editor_assets_styles_from_site_domain', 10, 3 );
}
