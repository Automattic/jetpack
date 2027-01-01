<?php
namespace Automattic\Jetpack\Stats_Admin;

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Current_Plan;
use Automattic\Jetpack\Stats_Admin\TestCase as Stats_TestCase;

/**
 * Unit tests for the Odyssey_Config_Data class.
 *
 * @package automattic/jetpack-stats-admin
 */
class Odyssey_Config_Data_Test extends Stats_TestCase {
	/**
	 * Timeout the mocked `/sites/999` request was sent with, or null when it was not sent.
	 *
	 * @var int|null
	 */
	private $wpcom_site_record_timeout;

	/**
	 * Returning the environment into its initial state.
	 */
	public function tearDown(): void {
		Constants::clear_single_constant( 'IS_WPCOM' );
		remove_all_filters( 'pre_http_request', 5 );
		$this->wpcom_site_record_timeout = null;
		parent::tearDown();
	}

	/**
	 * Test configData set to JS.
	 */
	public function test_render_config_data() {
		$config_data = new Odyssey_Config_Data();
		$this->assertTrue( strpos( $config_data->get_js_config_data(), 'window.configData' ) === 0 );
	}

	/**
	 * Test configData set to JS.
	 */
	public function test_render_config_data_with_param() {
		$config_data = new Odyssey_Config_Data();
		$this->assertTrue( strpos( $config_data->get_js_config_data( 'configData', array( 'testtesttest' ) ), 'window.configData' ) === 0 );
		$this->assertTrue( strpos( $config_data->get_js_config_data( 'configData', array( 'testtesttest' ) ), 'testtesttest' ) > 0 );
	}

	/**
	 * The app paywalls on the feature list printed here and has no route to refresh it, so a site
	 * that can answer for itself must not be described by a plan it cached before its last
	 * purchase. See STATS-475.
	 */
	public function test_config_data_features_come_from_the_site_itself_on_atomic() {
		update_option( Current_Plan::PLAN_OPTION, array( 'product_slug' => 'jetpack_free' ), true );
		$this->make_site_atomic();

		$data = ( new Odyssey_Config_Data() )->get_data();

		$this->assertSame(
			array( 'stats-paid', 'support' ),
			$data['intial_state']['sites']['features']['999']['data']['active']
		);
	}

	/**
	 * A registry with nothing in it cannot be told apart from a site that bought nothing, so the
	 * cached plan is still the better answer.
	 */
	public function test_config_data_features_fall_back_when_the_registry_has_no_purchases() {
		update_option(
			Current_Plan::PLAN_OPTION,
			array(
				'product_slug' => 'personal-bundle',
				'features'     => array( 'active' => array( 'stats-paid' ) ),
			),
			true
		);
		$this->make_site_atomic();
		$GLOBALS['wpcom_test_site_purchases'] = array();

		$data = ( new Odyssey_Config_Data() )->get_data();

		$this->assertSame(
			array( 'stats-paid' ),
			$data['intial_state']['sites']['features']['999']['data']['active']
		);
	}

	/**
	 * A site carrying no WordPress.com feature registry has only its cached plan to go on.
	 */
	public function test_config_data_features_fall_back_to_the_cached_plan() {
		update_option(
			Current_Plan::PLAN_OPTION,
			array(
				'product_slug' => 'personal-bundle',
				'features'     => array( 'active' => array( 'stats-paid' ) ),
			),
			true
		);

		$data = ( new Odyssey_Config_Data() )->get_data();

		$this->assertSame(
			array( 'stats-paid' ),
			$data['intial_state']['sites']['features']['999']['data']['active']
		);
	}

	public function test_config_data_merges_the_wpcom_site_record_like_the_app() {
		wp_set_current_user( $this->admin_id );
		$this->mock_wpcom_site_record(
			200,
			'{"ID":999,"jetpack":false,"name":"Remote","meta":{},"options":{"is_commercial":false,"admin_url":"https://stale.example/wp-admin/"},"capabilities":{"view_stats":false}}'
		);

		$site = ( new Odyssey_Config_Data() )->get_data( true )['intial_state']['sites']['items']['999'];

		$this->assertSame( 5, $this->wpcom_site_record_timeout );
		$this->assertSame( 'Remote', $site['name'] );
		$this->assertTrue( $site['jetpack'] );
		$this->assertFalse( $site['options']['is_commercial'] );
		$this->assertSame( 'https://stale.example/wp-admin/', $site['options']['admin_url'] );
		$this->assertTrue( $site['options']['has_stats_settings'] );
		$this->assertFalse( $site['capabilities']['view_stats'] );
		$this->assertArrayHasKey( 'manage_options', $site['capabilities'] );
		$this->assertArrayHasKey( 'install_plugins', $site['capabilities'] );
		$this->assertStringContainsString( '"meta":{}', wp_json_encode( $site, JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Installing is gated on `install_plugins`, which core maps to `do_not_allow` when file
	 * modifications are disallowed, while `activate_plugins` stays allowed. The widget needs
	 * both values to tell Install apart from Activate. See #54188.
	 */
	public function test_config_data_reports_install_plugins_separately_from_activate_plugins() {
		wp_set_current_user( $this->admin_id );
		add_filter( 'file_mod_allowed', '__return_false' );

		try {
			$site = ( new Odyssey_Config_Data() )->get_data()['intial_state']['sites']['items']['999'];

			$this->assertTrue( $site['capabilities']['activate_plugins'] );
			$this->assertFalse( $site['capabilities']['install_plugins'] );
		} finally {
			remove_filter( 'file_mod_allowed', '__return_false' );
		}
	}

	public function test_config_data_keeps_the_seeded_site_when_wpcom_fails() {
		wp_set_current_user( $this->admin_id );
		$this->mock_wpcom_site_record( 500, '{"error":"unknown"}' );

		$site = ( new Odyssey_Config_Data() )->get_data( true )['intial_state']['sites']['items']['999'];

		$this->assertNotNull( $this->wpcom_site_record_timeout );
		$this->assertArrayNotHasKey( 'is_commercial', $site['options'] );
		$this->assertSame( admin_url(), $site['options']['admin_url'] );
	}

	public function test_config_data_leaves_out_the_wpcom_site_record_for_users_the_site_route_refuses() {
		$subscriber = wp_insert_user(
			array(
				'user_login' => 'stats_subscriber',
				'user_pass'  => 'pass',
				'role'       => 'subscriber',
			)
		);
		wp_set_current_user( $subscriber );
		$this->mock_wpcom_site_record( 200, '{"ID":999,"name":"Remote","options":{"is_commercial":false}}' );

		$site = ( new Odyssey_Config_Data() )->get_data( true )['intial_state']['sites']['items']['999'];

		$this->assertNull( $this->wpcom_site_record_timeout );
		$this->assertArrayNotHasKey( 'name', $site );
		$this->assertArrayNotHasKey( 'is_commercial', $site['options'] );
	}

	/**
	 * Answer the connection package's `/sites/999` request, recording the timeout it was sent with.
	 *
	 * @param int    $code HTTP status.
	 * @param string $body Response body.
	 */
	private function mock_wpcom_site_record( $code, $body ) {
		add_filter(
			'pre_http_request',
			function ( $response, $args, $url ) use ( $code, $body ) {
				if ( false === strpos( $url, '/sites/999?force=wpcom' ) ) {
					return $response;
				}
				$this->wpcom_site_record_timeout = $args['timeout'];
				return array(
					'response' => array( 'code' => $code ),
					'body'     => $body,
				);
			},
			5,
			3
		);
	}

	/**
	 * Test config_data has all necessary keys.
	 */
	public function test_config_data() {
		$config_data = new Odyssey_Config_Data();
		$data        = $config_data->get_data();
		$this->assertArrayHasKey( 'admin_page_base', $data );
		$this->assertArrayHasKey( 'api_root', $data );
		$this->assertArrayHasKey( 'blog_id', $data );
		$this->assertArrayHasKey( 'env_id', $data );
		$this->assertArrayHasKey( 'google_analytics_key', $data );
		$this->assertArrayHasKey( 'google_maps_and_places_api_key', $data );
		$this->assertArrayHasKey( 'i18n_default_locale_slug', $data );
		$this->assertArrayHasKey( 'nonce', $data );
		$this->assertArrayHasKey( 'site_name', $data );
		$this->assertArrayHasKey( 'intial_state', $data );
		$this->assertArrayHasKey( 'is_running_in_jetpack_site', $data['features'] );
		$this->assertTrue( $data['intial_state']['sites']['items']['999']['options']['has_stats_settings'] );
	}

	/**
	 * On Simple sites the Stats app talks to WordPress.com, so it cannot use this package's settings route.
	 */
	public function test_config_data_does_not_offer_the_settings_tab_on_simple_sites() {
		Constants::set_constant( 'IS_WPCOM', true );
		$data = ( new Odyssey_Config_Data() )->get_data();

		$this->assertFalse( $data['intial_state']['sites']['items']['999']['options']['has_stats_settings'] );
	}

	/**
	 * The app reads the versions from the site record when there is one, so they have to be
	 * available on their own for the site that has none.
	 */
	public function test_config_data_carries_versions_outside_the_site_record() {
		$data = ( new Odyssey_Config_Data() )->get_data();

		$this->assertArrayHasKey( 'jetpack_version', $data );
		$this->assertArrayHasKey( 'stats_admin_version', $data );
		$this->assertArrayHasKey( 'software_version', $data );
		$this->assertSame(
			$data['intial_state']['sites']['items']['999']['options']['admin_url'],
			$data['admin_url']
		);
		$this->assertSame(
			$data['intial_state']['sites']['items']['999']['options']['stats_admin_version'],
			$data['stats_admin_version']
		);
	}

	public function test_config_data_carries_the_site_timezone() {
		update_option( 'timezone_string', 'America/New_York' );

		$data = ( new Odyssey_Config_Data() )->get_data();

		delete_option( 'timezone_string' );
		$this->assertSame( 'America/New_York', $data['timezone'] );
	}

	/**
	 * A site that disconnects keeps its blog ID, but the app cannot sign a single request with
	 * it, so it has to be told there is no site rather than handed one that does not work.
	 */
	public function test_config_data_when_a_connected_site_disconnects() {
		$this->disconnect_site_keeping_blog_id();

		$data = ( new Odyssey_Config_Data() )->get_data();

		$this->assertSame( 0, $data['blog_id'] );
		$this->assertArrayNotHasKey( 'intial_state', $data );
	}

	/**
	 * Keep a registered site's identity when its token is malformed. The traffic request
	 * reports the connection failure; dropping the ID would send paid sites to plan selection.
	 */
	public function test_config_data_with_invalid_blog_token() {
		$this->use_invalid_blog_token();

		$data = ( new Odyssey_Config_Data() )->get_data();

		$this->assertSame( 999, $data['blog_id'] );
		$this->assertArrayHasKey( '999', $data['intial_state']['sites']['items'] );
	}

	/**
	 * Without a connection there is no site to describe, and a record keyed on a blog ID of 0
	 * would only make every lookup in the app miss.
	 */
	public function test_config_data_without_a_connection() {
		$this->disconnect_site();

		$data = ( new Odyssey_Config_Data() )->get_data();

		$this->assertSame( 0, $data['blog_id'] );
		$this->assertArrayNotHasKey( 'intial_state', $data );
		$this->assertArrayHasKey( 'api_root', $data );
		$this->assertArrayHasKey( 'nonce', $data );
		$this->assertArrayHasKey( 'admin_url', $data );
		$this->assertArrayHasKey( 'stats_admin_version', $data );
	}
}
