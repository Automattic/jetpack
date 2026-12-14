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

		$json = json_decode( $request->get_body() );
		if ( ! is_array( $json->rules ?? null ) ) {
			return false;
		}
		foreach ( $json->rules as $rule ) {
			if ( is_object( $rule->categories->terms ?? null ) || is_object( $rule->tags->terms ?? null ) ) {
				return false;
			}
		}
		return true;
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
	 * @return WP_REST_Response
	 */
	public function get_rules() {
		self::load();
		return $this->respond( Jetpack_Memberships_Paywall_Rules::conflicts( Jetpack_Memberships_Paywall_Rules::get() ) );
	}

	/**
	 * Replace all rules.
	 *
	 * @param WP_REST_Request $request Request with the full list of rules and the revision it replaces.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_rules( $request ) {
		self::load();
		wp_cache_delete( Jetpack_Memberships_Paywall_Rules::OPTION, 'options' );
		// Two saves in the same instant can both pass this check; only an atomic write in SQL would stop that.
		if ( Jetpack_Memberships_Paywall_Rules::revision() !== $request['revision'] ) {
			return new WP_Error(
				'paywall_rules_changed',
				__( 'The paywall rules changed since you loaded them. Reload them and try again.', 'jetpack' ),
				array( 'status' => 409 )
			);
		}

		$rules = Jetpack_Memberships_Paywall_Rules::sanitize( $request['rules'] );
		if ( is_wp_error( $rules ) ) {
			return $rules;
		}

		$stored = Jetpack_Memberships_Paywall_Rules::get();
		$kept   = array_filter( $stored, fn( $rule ) => in_array( $rule, $rules, true ) );
		if ( array_values( $kept ) !== $rules && ! Jetpack_Memberships_Paywall_Rules::plan_allows_editing() ) {
			return new WP_Error(
				'paywall_rules_plan_required',
				__( 'Adding or changing paywall rules needs a WordPress.com Business plan or higher. You can still remove rules.', 'jetpack' ),
				array( 'status' => 403 )
			);
		}

		$without_name = static fn( $rule ) => array_diff_key( $rule, array( 'name' => true ) );
		$unchanged    = array_map( $without_name, $stored );
		$conflicts    = Jetpack_Memberships_Paywall_Rules::conflicts( $rules );
		foreach ( $conflicts as list( $a, $b ) ) {
			if ( in_array( $without_name( $rules[ $a ] ), $unchanged, true ) && in_array( $without_name( $rules[ $b ] ), $unchanged, true ) ) {
				continue;
			}
			return new WP_Error(
				'paywall_rules_currency_conflict',
				/* translators: 1, 2: names of paywall rules. */
				sprintf( __( '"%1$s" and "%2$s" cover the same posts but name plans in different currencies. Change which posts they cover, or pick plans in one currency.', 'jetpack' ), $rules[ $a ]['name'], $rules[ $b ]['name'] ),
				array(
					'status' => 400,
					'rules'  => array( $a, $b ),
				)
			);
		}

		update_option( Jetpack_Memberships_Paywall_Rules::OPTION, $rules, false );
		if ( Jetpack_Memberships_Paywall_Rules::get() !== $rules ) {
			return new WP_Error( 'paywall_rules_not_saved', __( 'The paywall rules could not be saved.', 'jetpack' ), array( 'status' => 500 ) );
		}
		return $this->respond( $conflicts );
	}

	/**
	 * The stored rules, with their revision and conflicts.
	 *
	 * @param array[] $conflicts Pairs of conflicting rule positions.
	 * @return WP_REST_Response
	 */
	private function respond( $conflicts ) {
		return rest_ensure_response(
			array(
				'revision'  => Jetpack_Memberships_Paywall_Rules::revision(),
				'rules'     => Jetpack_Memberships_Paywall_Rules::get(),
				'conflicts' => $conflicts,
			)
		);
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
