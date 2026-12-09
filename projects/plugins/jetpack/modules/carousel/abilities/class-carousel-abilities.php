<?php
/**
 * Jetpack Carousel Abilities Registration
 *
 * Registers Jetpack Carousel abilities with the WordPress Abilities API.
 *
 * @package automattic/jetpack
 */

namespace Automattic\Jetpack\Plugin\Abilities;

use Automattic\Jetpack\WP_Abilities\Registrar;
use WP_Error;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Registers abilities that read and change the site-wide Carousel display settings.
 */
class Carousel_Abilities extends Registrar {

	/**
	 * Ability field name => option name.
	 */
	private const FIELD_OPTIONS = array(
		'background_color' => 'carousel_background_color',
		'display_exif'     => 'carousel_display_exif',
		'display_comments' => 'carousel_display_comments',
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
		return 'jetpack-carousel';
	}

	/**
	 * Returns the category definition passed to wp_register_ability_category().
	 */
	public static function get_category_definition(): array {
		return array(
			// "Jetpack" is a product name and should not be translated.
			'label'       => 'Jetpack Carousel',
			'description' => 'Abilities for the full-screen image carousel that opens when a visitor clicks a gallery image.',
		);
	}

	/**
	 * Returns the abilities this registrar owns as a [ slug => spec ] map.
	 */
	public static function get_abilities(): array {
		$settings_schema = array(
			'type'                 => 'object',
			'properties'           => array(
				'background_color' => array(
					'type'        => 'string',
					'enum'        => array( 'black', 'white' ),
					'description' => 'Background color of the carousel. Default "black".',
				),
				'display_exif'     => array(
					'type'        => 'boolean',
					'description' => 'Show photo metadata (Exif) such as camera, aperture and shutter speed under each image, when the image has it. Default true.',
				),
				'display_comments' => array(
					'type'        => 'boolean',
					'description' => 'Show the comments area under each image. Default true.',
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
			'jetpack-carousel/get-settings'    => array(
				'label'               => __( 'Get Carousel settings', 'jetpack' ),
				'description'         => 'Return the site-wide settings of the Jetpack Carousel, the full-screen viewer that opens when a visitor clicks an image in a gallery, including Tiled Gallery blocks. Always returns { background_color: "black"|"white", display_exif: bool, display_comments: bool }, reflecting what visitors see. Read-only and idempotent. To change a value, call jetpack-carousel/update-settings.',
				'input_schema'        => array(
					'type'                 => 'object',
					'default'              => array(),
					'properties'           => array(),
					'additionalProperties' => false,
				),
				'output_schema'       => $settings_schema,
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

			'jetpack-carousel/update-settings' => array(
				'label'               => __( 'Update Carousel settings', 'jetpack' ),
				'description'         => 'Change one or more site-wide settings of the Jetpack Carousel, the full-screen viewer that opens when a visitor clicks a gallery image. Supply any subset of background_color, display_exif and display_comments; omitted fields stay as they are. Idempotent. Returns { settings: <all three values after the update>, changed: <names of the fields that changed> }; changed is empty when nothing needed to change. Invalid values are rejected before anything is saved. Turning the carousel itself on or off is done with jetpack/set-module-status.',
				'input_schema'        => $settings_schema,
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'settings' => $settings_schema,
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
	 * Mirrors the capability the jetpack/v4/settings route checks for reads.
	 */
	public static function can_view_settings(): bool {
		return current_user_can( 'jetpack_admin_page' );
	}

	/**
	 * Mirrors the capability the jetpack/v4/settings route checks for writes.
	 */
	public static function can_manage_settings(): bool {
		return current_user_can( 'jetpack_configure_modules' );
	}

	/**
	 * Execute: return the current Carousel settings.
	 *
	 * @param array|null $input Unused: the input schema accepts no parameters.
	 * @return array
	 */
	public static function get_settings( $input = null ): array {
		unset( $input );

		// Defaults match the ones the carousel applies when it renders.
		return array(
			'background_color' => 'white' === get_option( self::FIELD_OPTIONS['background_color'] ) ? 'white' : 'black',
			'display_exif'     => self::option_is_on( self::FIELD_OPTIONS['display_exif'] ),
			'display_comments' => self::option_is_on( self::FIELD_OPTIONS['display_comments'] ),
		);
	}

	/**
	 * Execute: save the supplied fields through the jetpack/v4/settings route.
	 *
	 * @param array|null $input Input matching the ability's input_schema.
	 * @return array|WP_Error
	 */
	public static function update_settings( $input = null ) {
		$input  = is_array( $input ) ? $input : array();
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

	/**
	 * Whether an on/off Carousel option is on. An option that was never saved counts as on.
	 *
	 * @param string $option Option name.
	 */
	private static function option_is_on( string $option ): bool {
		$value = get_option( $option );
		// Same loose check as Jetpack_Carousel::test_1or0_option(), so the result matches what visitors see.
		return false === $value || 1 == $value; // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
	}
}
