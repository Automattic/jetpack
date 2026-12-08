<?php
/**
 * Jetpack Search Abilities Registration.
 *
 * @package automattic/jetpack-search
 */

namespace Automattic\Jetpack\Search\Abilities;

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Search\Module_Control;
use Automattic\Jetpack\Search\Package;
use Automattic\Jetpack\Search\Plan;
use Automattic\Jetpack\Search\REST_Controller;
use Automattic\Jetpack\WP_Abilities\Registrar;
use WP_Error;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Registers Jetpack Search abilities with the WordPress Abilities API.
 *
 * Both abilities call the Search dashboard's own `jetpack/v4/search/settings` handlers,
 * so they share its validation and plan checks. They register on connected sites whose
 * plan includes Search, with the module on or off, since update-settings can turn it on.
 */
class Search_Abilities extends Registrar {

	/**
	 * Settings the abilities read and write, in the order they are returned.
	 */
	const SETTINGS = array(
		'experience',
		'search_suggestions_enabled',
		'ai_answers_enabled',
		'ai_master_enabled',
		'override_woocommerce_search_template',
	);

	/**
	 * {@inheritDoc}
	 */
	protected static function enabled_by_default(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public static function get_category_slug(): string {
		return 'jetpack-search';
	}

	/**
	 * {@inheritDoc}
	 */
	public static function get_category_definition(): array {
		return array(
			'label'       => __( 'Jetpack Search', 'jetpack-search-pkg' ),
			'description' => 'Abilities for the Jetpack Search settings.',
		);
	}

	/**
	 * Register the category only on sites that can use Search.
	 *
	 * @return void
	 */
	public static function register_category() {
		if ( self::search_is_available() ) {
			parent::register_category();
		}
	}

	/**
	 * Register the abilities only on sites that can use Search.
	 *
	 * @return void
	 */
	public static function register_abilities() {
		if ( self::search_is_available() ) {
			parent::register_abilities();
		}
	}

	/**
	 * Is the site connected, with a plan that includes Search? The same check Initializer::init() makes before starting Search.
	 *
	 * @return bool
	 */
	private static function search_is_available(): bool {
		return ( new Connection_Manager( Package::SLUG ) )->is_connected() && ( new Plan() )->supports_search();
	}

	/**
	 * {@inheritDoc}
	 */
	public static function get_abilities(): array {
		$mcp = array(
			'public' => true,
			'type'   => 'tool',
		);

		$experience = array(
			'type'        => 'string',
			'enum'        => array(
				Module_Control::EXPERIENCE_OFF,
				Module_Control::EXPERIENCE_INLINE,
				Module_Control::EXPERIENCE_OVERLAY,
				Module_Control::EXPERIENCE_EMBEDDED,
				Module_Control::EXPERIENCE_OVERLAY_BLOCKS,
			),
			'description' => 'How visitors search. off: Jetpack Search is off and WordPress default search runs. inline: the theme\'s own search results page, with faster and more relevant results. overlay: instant search, results appear in an overlay as the visitor types (formerly Instant Search). embedded: a search-as-you-type results page built with Search blocks (beta). overlay_blocks: an overlay built from Search blocks (beta).',
		);

		$settings_schema = array(
			'type'       => 'object',
			'properties' => array(
				'experience'                           => $experience,
				'search_suggestions_enabled'           => array(
					'type'        => 'boolean',
					'description' => 'Whether autocomplete suggestions appear as visitors type. Applies to the overlay experience.',
				),
				'ai_answers_enabled'                   => array(
					'type'        => 'boolean',
					'description' => 'Whether AI-written answers are shown with the search results.',
				),
				'ai_master_enabled'                    => array(
					'type'        => 'boolean',
					'description' => 'Whether Jetpack AI is turned on for the site. AI answers stay off while it is off.',
				),
				'override_woocommerce_search_template' => array(
					'type'        => 'boolean',
					'description' => 'Whether WooCommerce product searches use the Jetpack Search results template instead of the WooCommerce one. Applies to every experience except overlay.',
				),
			),
		);

		$update_input = $settings_schema;
		unset( $update_input['properties']['ai_master_enabled'] );
		$update_input['additionalProperties'] = false;
		$update_input['minProperties']        = 1;

		return array(
			'jetpack-search/get-settings'    => array(
				'label'               => __( 'Get Search settings', 'jetpack-search-pkg' ),
				'description'         => 'Read the Jetpack Search settings for the site\'s search box and results: which search experience visitors get, and whether search suggestions (autocomplete), AI answers and the WooCommerce product search page are turned on.',
				'input_schema'        => array(
					'type'                 => 'object',
					'default'              => array(),
					'properties'           => array(),
					'additionalProperties' => false,
				),
				'output_schema'       => $settings_schema,
				'execute_callback'    => array( __CLASS__, 'get_settings' ),
				'permission_callback' => array( __CLASS__, 'can_manage_search' ),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'public'       => true,
					'show_in_rest' => true,
					'mcp'          => $mcp,
				),
			),
			'jetpack-search/update-settings' => array(
				'label'               => __( 'Update Search settings', 'jetpack-search-pkg' ),
				'description'         => 'Change how site search works: turn Jetpack Search on or off, switch to instant search or another search experience, and turn search suggestions (autocomplete), AI answers or the WooCommerce product search page on or off. Only the settings sent change. Send `experience` on its own, without other settings. Any experience except off turns Jetpack Search on. The overlay experience needs a plan with instant search. AI answers need a paid Search plan, the overlay experience and Jetpack AI turned on.',
				'input_schema'        => $update_input,
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'settings' => $settings_schema,
						'changed'  => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'Settings whose value changed. Empty when nothing changed.',
						),
					),
				),
				'execute_callback'    => array( __CLASS__, 'update_settings' ),
				'permission_callback' => array( __CLASS__, 'can_manage_search' ),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => true,
					),
					'public'       => true,
					'show_in_rest' => true,
					'mcp'          => $mcp,
				),
			),
		);
	}

	/**
	 * Permission: manage_options, as on the Search dashboard's REST routes.
	 *
	 * @return bool
	 */
	public static function can_manage_search(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Execute: get-settings.
	 *
	 * @param array|null $input Ignored — zero-arg ability.
	 * @return array
	 */
	public static function get_settings( $input = null ) {
		unset( $input );
		return self::read_settings( new REST_Controller() );
	}

	/**
	 * Execute: update-settings.
	 *
	 * @param array|null $input Settings to change.
	 * @return array|WP_Error
	 */
	public static function update_settings( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		foreach ( $input as $key => $value ) {
			if ( 'experience' !== $key ) {
				// The Abilities API accepts "false" as a boolean without casting it, and the handler's (bool) reads it as true.
				$input[ $key ] = rest_sanitize_boolean( $value );
			}
		}

		$controller = new REST_Controller();
		$before     = self::read_settings( $controller );

		$request = new WP_REST_Request( 'POST', '/' . REST_Controller::$namespace . '/search/settings' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $input, JSON_UNESCAPED_SLASHES ) );

		$result = $controller->update_settings( $request );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$after = self::read_settings( $controller );
		return array(
			'settings' => $after,
			'changed'  => array_keys( array_diff_assoc( $after, $before ) ),
		);
	}

	/**
	 * Read the settings the abilities expose from the dashboard's handler.
	 *
	 * @param REST_Controller $controller Search REST controller.
	 * @return array
	 */
	private static function read_settings( REST_Controller $controller ): array {
		$settings = $controller->get_settings()->get_data();
		$values   = array();
		foreach ( self::SETTINGS as $key ) {
			$values[ $key ] = $settings[ $key ];
		}
		return $values;
	}
}
