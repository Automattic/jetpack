<?php
/**
 * Small wrapper around WordPress core's AI client.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * One way to ask for text or JSON, with every failure returned as a WP_Error.
 */
class AI {

	/**
	 * Ask for text.
	 *
	 * @param string     $prompt Input.
	 * @param string     $system Instructions.
	 * @param array|null $schema JSON schema of the reply, or null for plain text.
	 * @return string|\WP_Error
	 */
	public static function text( $prompt, $system, $schema = null ) {
		/**
		 * Filters the AI's reply before core's AI client is asked, to answer from elsewhere.
		 *
		 * @since $$next-version$$
		 *
		 * @param string|null $reply  Reply, or null to ask core's AI client.
		 * @param string      $prompt Input.
		 * @param string      $system Instructions.
		 * @param array|null  $schema JSON schema of the reply.
		 */
		$reply = apply_filters( 'jetpack_flow_pre_ai_text', null, $prompt, $system, $schema );
		if ( is_string( $reply ) ) {
			return $reply;
		}
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return new \WP_Error( 'ai_missing', __( 'No AI client is available. Connect a provider on the Connectors page.', 'jetpack-flow-pkg' ) );
		}
		try {
			// The builder answers these through __call(), so method_exists() is always false for them.
			$builder = wp_ai_client_prompt( $prompt )->using_system_instruction( $system );
			if ( $schema ) {
				$builder = $builder->as_json_response( $schema );
			}
			$text = $builder->generate_text();
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'ai_failed', $e->getMessage() );
		}
		if ( is_wp_error( $text ) ) {
			return $text;
		}
		return is_string( $text ) && '' !== trim( $text ) ? $text : new \WP_Error( 'ai_failed', __( 'The AI returned nothing.', 'jetpack-flow-pkg' ) );
	}

	/**
	 * Ask for an object with the given properties, all required.
	 *
	 * @param string              $prompt     Input.
	 * @param string              $system     Instructions.
	 * @param array<string,array> $properties JSON schema of each property.
	 * @return array|\WP_Error
	 */
	public static function json( $prompt, $system, $properties ) {
		$text = self::text(
			$prompt,
			$system,
			array(
				'type'                 => 'object',
				'properties'           => $properties,
				'required'             => array_keys( $properties ),
				'additionalProperties' => false,
			)
		);
		if ( is_wp_error( $text ) ) {
			return $text;
		}
		$data = preg_match( '/\{.*\}/s', $text, $match ) ? json_decode( $match[0], true ) : null;
		return is_array( $data ) ? $data : new \WP_Error( 'ai_failed', __( 'The AI reply could not be read.', 'jetpack-flow-pkg' ) );
	}
}
