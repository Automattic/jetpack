<?php
/**
 * Shared base for services on Meta's Graph API.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Calls the Graph API and turns its errors into WP_Error.
 */
abstract class Meta_Integration extends Integration {

	const API_URL = 'https://graph.facebook.com/v27.0/';

	/**
	 * Call the API.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path and query.
	 * @param string     $token  Access token.
	 * @param array|null $body   JSON body.
	 * @return array|\WP_Error The response.
	 */
	protected function request( $method, $path, $token, $body = null ) {
		$args = array(
			'method'  => $method,
			'timeout' => 15,
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body, JSON_UNESCAPED_SLASHES );
		}

		$response = wp_safe_remote_request( static::API_URL . $path, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status >= 200 && $status < 300 ) {
			return is_array( $data ) ? $data : array();
		}
		$message = $data['error']['message'] ?? '';
		return new \WP_Error(
			$this->id() . '_error',
			is_string( $message ) && '' !== $message
				? $message
				/* translators: 1: service name, such as WhatsApp. 2: HTTP status code. */
				: sprintf( __( '%1$s returned status %2$d.', 'jetpack-flow-pkg' ), $this->label(), $status ),
			array(
				'status'        => 502,
				'remote_status' => $status,
				'remote_code'   => $data['error']['code'] ?? null,
			)
		);
	}
}
