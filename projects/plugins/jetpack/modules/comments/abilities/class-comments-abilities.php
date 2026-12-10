<?php
/**
 * Jetpack Comments Abilities Registration
 *
 * Registers Jetpack Comments abilities with the WordPress Abilities API.
 *
 * @package automattic/jetpack
 */

namespace Automattic\Jetpack\Plugin\Abilities;

use Automattic\Jetpack\WP_Abilities\Registrar;
use Jetpack_Core_Json_Api_Endpoints;
use WP_Error;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Registers abilities that read and change the Jetpack Comments form settings.
 */
class Comments_Abilities extends Registrar {

	/**
	 * Ability field name => option name.
	 */
	private const FIELD_OPTIONS = array(
		'greeting'     => 'highlander_comment_form_prompt',
		'color_scheme' => 'jetpack_comment_form_color_scheme',
		'allow_blocks' => 'enable_blocks_comments',
	);

	/**
	 * {@inheritDoc}
	 */
	protected static function enabled_by_default(): bool {
		return true;
	}

	/**
	 * Returns the category slug this registrar owns.
	 */
	public static function get_category_slug(): string {
		return 'jetpack-comments';
	}

	/**
	 * Returns the category definition passed to wp_register_ability_category().
	 */
	public static function get_category_definition(): array {
		return array(
			// "Jetpack" is a product name and should not be translated.
			'label'       => 'Jetpack Comments',
			'description' => 'Abilities for the Jetpack comment form that visitors use to leave comments.',
		);
	}

	/**
	 * Returns the abilities this registrar owns as a [ slug => spec ] map.
	 */
	public static function get_abilities(): array {
		// Stored values can predate these rules, for example a greeting cleared on the settings screen, so only input enforces them.
		$output_schema = array(
			'type'       => 'object',
			'properties' => array(
				'greeting'     => array(
					'type'        => 'string',
					'description' => 'Plain-text prompt shown above the comment box. Default "Leave a Reply".',
				),
				'color_scheme' => array(
					'type'        => 'string',
					'description' => 'Color scheme of the comment form: "light", "dark" or "transparent". Default "light".',
				),
				'allow_blocks' => array(
					'type'        => 'boolean',
					'description' => 'Whether commenters can use blocks, such as lists, quotes and images, in the comment form. Default true.',
				),
			),
		);

		$input_schema = array(
			'type'                 => 'object',
			'properties'           => array(
				'greeting'     => array(
					'type'        => 'string',
					'minLength'   => 1,
					'description' => 'Plain-text prompt shown above the comment box, such as "What do you think?". Markup is removed. Default "Leave a Reply".',
				),
				'color_scheme' => array(
					'type'        => 'string',
					'enum'        => Jetpack_Core_Json_Api_Endpoints::get_updateable_data_list( 'comments' )[ self::FIELD_OPTIONS['color_scheme'] ]['enum'],
					'description' => 'Color scheme of the comment form: "light", "dark", or "transparent" to blend with the theme background. Default "light".',
				),
				'allow_blocks' => array(
					'type'        => 'boolean',
					'description' => 'Let commenters use blocks, such as lists, quotes and images, in the comment form. Set false to allow plain text only. Default true.',
				),
			),
			'additionalProperties' => false,
		);

		$meta = array(
			'public'       => true,
			'show_in_rest' => true,
			'mcp'          => array(
				'public' => true,
				'type'   => 'tool',
			),
		);

		return array(
			'jetpack-comments/get-settings'    => array(
				'label'               => __( 'Get Comments settings', 'jetpack' ),
				'description'         => 'Shows the Jetpack Comments form settings: the greeting above the comment box, the color scheme, and whether commenters can use blocks.',
				'input_schema'        => array(
					'type'                 => 'object',
					'default'              => array(),
					'properties'           => array(),
					'additionalProperties' => false,
				),
				'output_schema'       => $output_schema,
				'execute_callback'    => array( __CLASS__, 'get_settings' ),
				'permission_callback' => array( __CLASS__, 'can_view_settings' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				) + $meta,
			),

			'jetpack-comments/update-settings' => array(
				'label'               => __( 'Update Comments settings', 'jetpack' ),
				'description'         => 'Changes the greeting above the Jetpack Comments box, the comment form color scheme, and whether commenters can use blocks. Settings you leave out stay the same. To change who can comment or how comments are moderated, use the WordPress discussion settings instead.',
				'input_schema'        => $input_schema,
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'settings' => $output_schema,
						'changed'  => array(
							'type'        => 'array',
							'items'       => array(
								'type' => 'string',
								'enum' => array_keys( self::FIELD_OPTIONS ),
							),
							'description' => 'Names of the fields this call changed.',
						),
					),
				),
				'execute_callback'    => array( __CLASS__, 'update_settings' ),
				'permission_callback' => array( __CLASS__, 'can_manage_settings' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => true,
					),
				) + $meta,
			),
		);
	}

	/**
	 * Mirrors the jetpack/v4/settings route, which returns Comments options only to users who can manage options.
	 */
	public static function can_view_settings(): bool {
		return current_user_can( 'jetpack_admin_page' ) && current_user_can( 'manage_options' );
	}

	/**
	 * Mirrors the capability the jetpack/v4/settings route checks for writes.
	 */
	public static function can_manage_settings(): bool {
		return current_user_can( 'jetpack_configure_modules' );
	}

	/**
	 * Execute: return the current Comments form settings.
	 *
	 * @param array|null $input Unused: the input schema accepts no parameters.
	 * @return array
	 */
	public static function get_settings( $input = null ): array {
		unset( $input );

		// Read through the settings route's own defaults, so the result matches the settings screen.
		$options = Jetpack_Core_Json_Api_Endpoints::prepare_options_for_response( 'comments' );

		$settings = array();
		foreach ( self::FIELD_OPTIONS as $field => $option ) {
			$settings[ $field ] = $options[ $option ]['current_value'];
		}
		return $settings;
	}

	/**
	 * Execute: save the supplied fields through the jetpack/v4/settings route.
	 *
	 * @param array|null $input Input matching the ability's input_schema.
	 * @return array|WP_Error
	 */
	public static function update_settings( $input = null ) {
		$input = is_array( $input ) ? $input : array();

		// The settings route strips markup and spaces, so check what it would save.
		if ( isset( $input['greeting'] ) && '' === sanitize_text_field( $input['greeting'] ) ) {
			return new WP_Error(
				'jetpack_comments_invalid_greeting',
				__( 'The greeting must contain some text. Send plain text such as "What do you think?".', 'jetpack' ),
				array( 'status' => 400 )
			);
		}

		$before = self::get_settings();

		$params = array();
		foreach ( self::FIELD_OPTIONS as $field => $option ) {
			if ( array_key_exists( $field, $input ) ) {
				$params[ $option ] = $input[ $field ];
			}
		}

		if ( array() !== $params ) {
			$request = new WP_REST_Request( 'POST', '/jetpack/v4/settings' );
			$request->set_body_params( $params );

			$response = rest_do_request( $request );
			if ( $response->is_error() ) {
				return $response->as_error();
			}
		}

		$after = self::get_settings();

		return array(
			'settings' => $after,
			'changed'  => array_keys( array_diff_assoc( $after, $before ) ),
		);
	}
}
