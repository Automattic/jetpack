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
		require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships-paywall-rules-settings.php';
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
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'update_rules' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array(
						'revision' => array(
							'type'        => 'string',
							'required'    => true,
							'description' => __( 'The revision returned with the rules being replaced.', 'jetpack' ),
						),
						'rules'    => array(
							'type'              => 'array',
							'required'          => true,
							'validate_callback' => array( $this, 'validate_rule_lists' ),
						),
						'confirm'  => array(
							'type'        => 'string',
							'default'     => '',
							'description' => __( 'The value returned with a paywall_rules_confirm error, to save a change that opens posts to more people.', 'jetpack' ),
						),
					),
				),
			)
		);
	}

	/**
	 * WordPress decodes JSON objects as arrays, so an empty object looks like a request to remove all rules.
	 *
	 * @param mixed           $rules   Submitted rules.
	 * @param WP_REST_Request $request REST request.
	 * @return bool
	 */
	public function validate_rule_lists( $rules, $request ) {
		if ( ! is_array( $rules ) || ! array_is_list( $rules ) ) {
			return false;
		}
		if ( ! $request->get_body() || ! isset( $request->get_json_params()['rules'] ) ) {
			return true;
		}

		return Jetpack_Memberships_Paywall_Rules_Settings::valid_lists( json_decode( $request->get_body() )->rules ?? null );
	}

	/**
	 * Administrators can read and remove rules on any plan, so rules left after a downgrade stay manageable.
	 *
	 * @return bool
	 */
	public function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * List the rules.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_rules() {
		return rest_ensure_response( Jetpack_Memberships_Paywall_Rules_Settings::get() );
	}

	/**
	 * Replace all rules.
	 *
	 * @param WP_REST_Request $request Request with the full list of rules and the revision it replaces.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_rules( $request ) {
		return rest_ensure_response( Jetpack_Memberships_Paywall_Rules_Settings::save( $request['revision'], $request['rules'], $request['confirm'] ) );
	}
}

wpcom_rest_api_v2_load_plugin( 'WPCOM_REST_API_V2_Endpoint_Memberships_Paywall_Rules' );
