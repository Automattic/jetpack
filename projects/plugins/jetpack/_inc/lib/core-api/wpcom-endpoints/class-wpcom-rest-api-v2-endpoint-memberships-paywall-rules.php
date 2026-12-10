<?php
/**
 * REST API endpoint for site-wide paywall rules.
 *
 * GET /wpcom/v2/memberships/paywall-rules
 * PUT /wpcom/v2/memberships/paywall-rules
 *
 * @package automattic/jetpack
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Reads and replaces the site's paywall rules.
 */
class WPCOM_REST_API_V2_Endpoint_Memberships_Paywall_Rules extends WP_REST_Controller {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->namespace = 'wpcom/v2';
		$this->rest_base = 'memberships/paywall-rules';

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register routes.
	 */
	public function register_routes() {
		require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships-paywall-rules.php';
		if ( ! Jetpack_Memberships_Paywall_Rules::is_enabled() ) {
			return;
		}

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_rules' ),
					'permission_callback' => array( $this, 'can_read' ),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'update_rules' ),
					'permission_callback' => array( $this, 'can_edit' ),
					'args'                => array(
						'rules' => array(
							'type'              => 'array',
							'required'          => true,
							'validate_callback' => static function ( $rules ) {
								return is_array( $rules );
							},
						),
					),
				),
			)
		);
	}

	/**
	 * Administrators can read rules on any plan, so the settings card can show rules left after a downgrade.
	 *
	 * @return bool
	 */
	public function can_read() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Changing rules needs an administrator on an eligible WordPress.com plan.
	 *
	 * @return bool|WP_Error
	 */
	public function can_edit() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		self::load();
		if ( ! Jetpack_Memberships_Paywall_Rules::user_can_edit() ) {
			return new WP_Error(
				'paywall_rules_plan_required',
				__( 'Paywall rules need a WordPress.com Business plan or higher.', 'jetpack' ),
				array( 'status' => 403 )
			);
		}
		return true;
	}

	/**
	 * List the rules.
	 *
	 * @return WP_REST_Response
	 */
	public function get_rules() {
		self::load();
		return rest_ensure_response( Jetpack_Memberships_Paywall_Rules::get() );
	}

	/**
	 * Replace all rules.
	 *
	 * @param WP_REST_Request $request Request with the full list of rules.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_rules( $request ) {
		self::load();
		$rules = Jetpack_Memberships_Paywall_Rules::sanitize( $request['rules'] );
		if ( is_wp_error( $rules ) ) {
			return $rules;
		}
		update_option( Jetpack_Memberships_Paywall_Rules::OPTION, $rules, false );
		return rest_ensure_response( Jetpack_Memberships_Paywall_Rules::get() );
	}

	/**
	 * Load the memberships classes.
	 */
	private static function load() {
		require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/premium-content/_inc/subscription-service/include.php';
		require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';
	}
}

wpcom_rest_api_v2_load_plugin( 'WPCOM_REST_API_V2_Endpoint_Memberships_Paywall_Rules' );
