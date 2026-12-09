<?php
/**
 * Jetpack Search Abilities Registration.
 *
 * @package automattic/jetpack-search
 */

namespace Automattic\Jetpack\Search\Abilities;

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Search\AI_Answers;
use Automattic\Jetpack\Search\Module_Control;
use Automattic\Jetpack\Search\Package;
use Automattic\Jetpack\Search\Plan;
use Automattic\Jetpack\Search\REST_Controller;
use Automattic\Jetpack\Search\Search_Blocks;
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
	 * Dashboard settings the abilities return, in order. update-settings can change each one.
	 */
	const SETTINGS = array(
		'experience',
		'search_suggestions_enabled',
		'ai_answers_enabled',
		'override_woocommerce_search_template',
	);

	/**
	 * HTTP statuses for the dashboard handler's errors that carry none, which would otherwise read as server errors.
	 */
	const ERROR_STATUSES = array(
		'site_offline'           => 503,
		'connection_required'    => 403,
		'not_supported'          => 403,
		'search_module_inactive' => 400,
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
			'description' => 'How visitors search. off: Jetpack Search is off and WordPress default search runs. inline: the theme\'s own search results page, with faster and more relevant results. overlay: instant search, results appear in an overlay as the visitor types. embedded: a search-as-you-type results page built with Search blocks (beta). overlay_blocks: an overlay built from Search blocks (beta).',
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
					'description' => 'Whether AI-written answers are shown with the search results. Applies to the overlay experience.',
				),
				'override_woocommerce_search_template' => array(
					'type'        => 'boolean',
					'description' => 'Whether WooCommerce product searches use the Jetpack Search results template instead of the WooCommerce one. Applies to the inline, embedded and overlay_blocks experiences.',
				),
				'available_experiences'                => array(
					'type'        => 'array',
					'items'       => array(
						'type' => 'string',
						'enum' => $experience['enum'],
					),
					'description' => 'Experiences this site can switch to, given its plan and settings.',
				),
				'ai_answers_available'                 => array(
					'type'        => 'boolean',
					'description' => 'Whether this site can turn AI answers on. It needs a paid Search plan and Jetpack AI turned on.',
				),
			),
		);

		$update_input = $settings_schema;
		unset( $update_input['properties']['available_experiences'], $update_input['properties']['ai_answers_available'] );
		$update_input['additionalProperties'] = false;
		$update_input['minProperties']        = 1;

		return array(
			'jetpack-search/get-settings'    => array(
				'label'               => __( 'Get Search settings', 'jetpack-search-pkg' ),
				'description'         => 'Read the Jetpack Search settings for the site\'s search box and results: whether Jetpack Search is on, which search experience visitors get (such as instant search in an overlay) and which ones the site can use, and whether search suggestions (autocomplete), AI answers and the WooCommerce product search template are turned on.',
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
						'readonly'      => true,
						'destructive'   => false,
						'idempotent'    => true,
						'openWorldHint' => false,
					),
					'public'       => true,
					'show_in_rest' => true,
					'mcp'          => $mcp,
				),
			),
			'jetpack-search/update-settings' => array(
				'label'               => __( 'Update Search settings', 'jetpack-search-pkg' ),
				'description'         => 'Change how site search works: turn Jetpack Search on or off, switch to instant search in an overlay or another search experience, and turn search suggestions (autocomplete), AI answers or the WooCommerce product search template on or off. Only the settings sent change. Change `experience` in a call of its own. Any experience except off turns Jetpack Search on.',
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
						'readonly'      => false,
						'destructive'   => false,
						'idempotent'    => true,
						'openWorldHint' => false,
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
		$controller = new REST_Controller();
		return self::with_availability( self::read_values( $controller ), $controller->plan );
	}

	/**
	 * Execute: update-settings.
	 *
	 * @param array|null $input Settings to change.
	 * @return array|WP_Error
	 */
	public static function update_settings( $input = null ) {
		$input      = is_array( $input ) ? $input : array();
		$controller = new REST_Controller();

		if ( isset( $input['experience'] ) ) {
			if ( count( $input ) > 1 ) {
				return new WP_Error(
					'jetpack_search_experience_not_alone',
					__( 'Change the search experience in a call of its own, then send the other settings in a second call.', 'jetpack-search-pkg' ),
					array( 'status' => 400 )
				);
			}
			if ( ! in_array( $input['experience'], self::available_experiences( $controller->plan ), true ) ) {
				return new WP_Error(
					'jetpack_search_experience_unavailable',
					/* translators: %s: a search experience slug, such as overlay. */
					sprintf( __( 'The %s search experience is not available on this site.', 'jetpack-search-pkg' ), $input['experience'] ),
					array( 'status' => 403 )
				);
			}
		}

		// Before WordPress 7.2 ability input isn't sanitized, so "false" arrives as a string and the handler's (bool) cast reads it as true.
		foreach ( $input as $key => $value ) {
			if ( 'experience' !== $key ) {
				$input[ $key ] = rest_sanitize_boolean( $value );
			}
		}

		$before = self::read_values( $controller );

		$request = new WP_REST_Request( 'POST', '/' . REST_Controller::$namespace . '/search/settings' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $input, JSON_UNESCAPED_SLASHES ) );

		$result = $controller->update_settings( $request );
		if ( is_wp_error( $result ) ) {
			$code = $result->get_error_code();
			if ( isset( self::ERROR_STATUSES[ $code ] ) && null === $result->get_error_data() ) {
				$result->add_data( array( 'status' => self::ERROR_STATUSES[ $code ] ) );
			}
			return $result;
		}

		$after = self::read_values( $controller );
		return array(
			'settings' => self::with_availability( $after, $controller->plan ),
			'changed'  => array_keys( array_diff_assoc( $after, $before ) ),
		);
	}

	/**
	 * Read the dashboard settings the abilities return from the dashboard's handler.
	 *
	 * @param REST_Controller $controller Search REST controller.
	 * @return array
	 */
	private static function read_values( REST_Controller $controller ): array {
		$settings = $controller->get_settings()->get_data();
		$values   = array();
		foreach ( self::SETTINGS as $key ) {
			$values[ $key ] = $settings[ $key ];
		}
		return $values;
	}

	/**
	 * Add what the site's plan and settings let it turn on.
	 *
	 * @param array $values Dashboard settings.
	 * @param Plan  $plan   Search plan.
	 * @return array
	 */
	private static function with_availability( array $values, Plan $plan ): array {
		$values['available_experiences'] = self::available_experiences( $plan );
		$values['ai_answers_available']  = Search_Blocks::supports_paid_search() && AI_Answers::is_master_enabled();
		return $values;
	}

	/**
	 * Experiences the Search dashboard offers this site; the handler itself checks only overlay's plan.
	 *
	 * @param Plan $plan Search plan.
	 * @return string[]
	 */
	private static function available_experiences( Plan $plan ): array {
		$experiences = array( Module_Control::EXPERIENCE_OFF, Module_Control::EXPERIENCE_INLINE );
		if ( $plan->supports_only_classic_search() ) {
			return $experiences;
		}
		if ( $plan->supports_instant_search() ) {
			$experiences[] = Module_Control::EXPERIENCE_OVERLAY;
		}
		/** This filter is documented in src/initializers/class-initializer.php */
		if ( ! apply_filters( 'jetpack_search_blocks_enabled', true ) ) {
			return $experiences;
		}
		$experiences[] = Module_Control::EXPERIENCE_EMBEDDED;
		if ( Search_Blocks::is_block_template_overlay_filter_on() ) {
			$experiences[] = Module_Control::EXPERIENCE_OVERLAY_BLOCKS;
		}
		return $experiences;
	}
}
