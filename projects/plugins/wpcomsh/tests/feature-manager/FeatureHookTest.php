<?php
/**
 * Feature Hook Test file.
 *
 * @package wpcomsh
 */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Class FeatureHookTest.
 */
class FeatureHookTest extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Tests that map_atomic_plan_cap returns the capabilities unchanged when the site has
	 * an atomic supported plan.
	 */
	public function test_wpcomsh_map_feature_cap_with_atomic_supported_plan() {
		$purchase = array(
			'product_slug'    => 'ecommerce-bundle',
			'product_id'      => 1011,
			'product_type'    => 'bundle',
			'subscribed_date' => '2021-10-12T19:51:25+00:00',
			'expiry_date'     => '2022-10-12T00:00:00+00:00',
		);

		// Give the site an atomic supported plan.
		Atomic_Persistent_Data::set( 'WPCOM_PURCHASES', wp_json_encode( array( $purchase ), JSON_UNESCAPED_SLASHES ) );

		$input_caps = array( 'edit_themes' );
		$theme_caps = wpcomsh_map_feature_cap( $input_caps, 'edit_themes' );
		$this->assertSame( $input_caps, $theme_caps );

		$input_caps  = array( 'activate_plugins' );
		$plugin_caps = wpcomsh_map_feature_cap( $input_caps, 'activate_plugins' );
		$this->assertSame( $input_caps, $plugin_caps );
	}

	/**
	 * Tests that map_atomic_plan_cap adds 'do_not_allow' to the returned capabilities when the site
	 * does not have a plan with those features.
	 */
	public function test_wpcomsh_map_feature_cap_without_the_required_features() {
		// Use blogger-bundle: it does not include EDIT_THEMES or INSTALL_PLUGINS
		// (those require personal-bundle or higher).
		$purchase = array(
			'product_slug'    => 'blogger-bundle',
			'product_id'      => 1010,
			'product_type'    => 'bundle',
			'subscribed_date' => '2021-10-12T19:12:28+00:00',
			'expiry_date'     => '2022-10-12T00:00:00+00:00',
		);

		Atomic_Persistent_Data::set( 'WPCOM_PURCHASES', wp_json_encode( array( $purchase ), JSON_UNESCAPED_SLASHES ) );

		$input_caps   = array( 'edit_themes' );
		$theme_caps   = wpcomsh_map_feature_cap( $input_caps, 'edit_themes' );
		$input_caps[] = 'do_not_allow';
		$this->assertSame( $input_caps, $theme_caps );

		$input_caps   = array( 'activate_plugins' );
		$plugin_caps  = wpcomsh_map_feature_cap( $input_caps, 'activate_plugins' );
		$input_caps[] = 'do_not_allow';
		$this->assertSame( $input_caps, $plugin_caps );
	}

	/**
	 * Without INSTALL_PLUGINS, an admin can open Add Plugins, and only that: not install from it.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_add_plugins_screen_opens_without_install_plugins() {
		require_once dirname( __DIR__, 2 ) . '/jetpack_vendor/automattic/jetpack-mu-wpcom/src/features/wpcom-plugins/wpcom-marketplace-tab.php';
		Atomic_Persistent_Data::delete( 'WPCOM_PURCHASES' );
		$denied = array( 'install_plugins', 'do_not_allow' );

		$this->assertSame( $denied, wpcomsh_map_feature_cap( array( 'install_plugins' ), 'install_plugins' ) );

		remove_all_actions( 'load-plugin-install.php' );
		do_action( 'load-plugin-install.php' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Core hook.
		$this->assertSame( array( 'install_plugins' ), wpcomsh_map_feature_cap( array( 'install_plugins' ), 'install_plugins' ) );
		$this->assertContains( 'do_not_allow', wpcomsh_map_feature_cap( array( 'activate_plugins' ), 'activate_plugins' ) );

		apply_filters( 'install_plugins_tabs', array() );
		$this->assertSame( $denied, wpcomsh_map_feature_cap( array( 'install_plugins' ), 'install_plugins' ) );
	}

	/**
	 * Tests which plugins a WooCommerce onboarding request can manage on an ecommerce trial,
	 * whose plan leaves out INSTALL_PLUGINS.
	 *
	 * @dataProvider provide_woocommerce_onboarding_plugin_requests
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param int    $expected_status Expected response status.
	 * @param array  $body            JSON body parameters.
	 * @param array  $query           Query string parameters.
	 * @param string $action          Endpoint: install or activate.
	 * @param string $referer         Admin page the request comes from.
	 */
	#[DataProvider( 'provide_woocommerce_onboarding_plugin_requests' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_woocommerce_onboarding_plugin_requests_on_trial( $expected_status, $body, $query = array(), $action = 'install', $referer = 'admin.php?page=wc-admin&task=payments' ) {
		define( 'REST_REQUEST', true );

		Atomic_Persistent_Data::set(
			'WPCOM_PURCHASES',
			wp_json_encode(
				array(
					array(
						'product_slug'    => 'ecommerce-trial-bundle-monthly',
						'product_id'      => 1052,
						'product_type'    => 'bundle',
						'subscribed_date' => '2021-10-12T19:12:28+00:00',
						'expiry_date'     => '2022-10-12T00:00:00+00:00',
					),
				),
				JSON_UNESCAPED_SLASHES
			)
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		// Stands in for the WooCommerce endpoint, which checks the same capability.
		$route = '/wc-admin/plugins/' . $action;
		rest_get_server();
		register_rest_route(
			'wc-admin',
			'/plugins/' . $action,
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => '__return_empty_array',
				'permission_callback' => static fn () => current_user_can( 'install_plugins' ),
			),
			true
		);

		$_SERVER['REQUEST_METHOD']               = 'POST';
		$_SERVER['HTTP_REFERER']                 = admin_url( $referer );
		$GLOBALS['wp']->query_vars['rest_route'] = $route;

		$request = new WP_REST_Request( 'POST', $route );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $body, JSON_UNESCAPED_SLASHES ) );
		$request->set_query_params( $query );

		$this->assertSame( $expected_status, rest_do_request( $request )->get_status() );
	}

	/**
	 * Data provider for test_woocommerce_onboarding_plugin_requests_on_trial.
	 *
	 * @return array[]
	 */
	public static function provide_woocommerce_onboarding_plugin_requests() {
		return array(
			'onboarding plugin'                   => array( 200, array( 'plugins' => 'woocommerce-payments' ) ),
			'several onboarding plugins'          => array( 200, array( 'plugins' => 'jetpack,woocommerce-services' ) ),
			'activating an onboarding plugin'     => array( 200, array( 'plugins' => 'woocommerce-payments' ), array(), 'activate' ),
			'list in the query string'            => array( 200, array(), array( 'plugins' => 'woocommerce-payments' ) ),
			'other plugin'                        => array( 403, array( 'plugins' => 'hello-dolly' ) ),
			'activating another plugin'           => array( 403, array( 'plugins' => 'hello-dolly' ), array(), 'activate' ),
			'other plugin after onboarding one'   => array( 403, array( 'plugins' => 'woocommerce-payments,hello-dolly' ) ),
			'body overrides the query string'     => array( 403, array( 'plugins' => 'hello-dolly' ), array( 'plugins' => 'woocommerce-payments' ) ),
			'plugin file instead of a slug'       => array( 403, array( 'plugins' => 'woocommerce-payments/other.php' ) ),
			'array of plugins'                    => array( 403, array( 'plugins' => array( 'woocommerce-payments' ) ) ),
			'no plugins'                          => array( 403, array() ),
			'onboarding plugin from another page' => array( 403, array( 'plugins' => 'woocommerce-payments' ), array(), 'install', 'plugins.php' ),
		);
	}
}
