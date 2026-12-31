<?php
/**
 * Tests for the Protect dashboard's settings route.
 *
 * @package automattic/jetpack-protect
 */

namespace Automattic\Jetpack\Protect;

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Waf\Waf_Rules_Manager;
use Jetpack_Options;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;
use WP_Error;
use WP_REST_Request;

/**
 * @covers \Automattic\Jetpack\Protect\Settings
 */
#[CoversClass( Settings::class )]
class Settings_Test extends BaseTestCase {

	/**
	 * Modules the test site offers.
	 *
	 * @var string[]
	 */
	private $available = array( 'protect' );

	/**
	 * The $_SERVER to restore.
	 *
	 * @var array
	 */
	private $server;

	/**
	 * URLs requested from WordPress.com.
	 *
	 * @var string[]
	 */
	private $requests = array();

	/**
	 * Start as a visitor at a known address, with only the `protect` module offered.
	 */
	public function set_up() {
		parent::set_up();
		$this->server           = $_SERVER;
		$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
		$this->requests         = array();
		add_filter( 'jetpack_get_available_standalone_modules', array( $this, 'available_modules' ) );
	}

	/**
	 * Leave no filters, options or users behind.
	 */
	public function tear_down() {
		$_SERVER = $this->server;
		Constants::clear_constants();
		remove_all_filters( 'jetpack_get_available_standalone_modules' );
		remove_all_filters( 'jetpack_active_modules' );
		remove_all_filters( 'jetpack_protect_dashboard_scan_upgrade_only' );
		remove_all_filters( 'pre_http_request' );
		remove_all_filters( 'jetpack_sso_match_by_email' );
		delete_option( 'jetpack_sso_match_by_email' );
		delete_option( 'jetpack_protect_vulnerability_checks' );
		Jetpack_Options::delete_option( array( 'active_modules', 'id', 'blog_token', 'user_tokens' ) );
		wp_set_current_user( 0 );
		remove_all_actions( 'rest_api_init' );
		$GLOBALS['wp_rest_server'] = null;
		parent::tear_down();
	}

	/**
	 * Filter callback: the modules this test site offers.
	 *
	 * @return string[]
	 */
	public function available_modules() {
		return $this->available;
	}

	/**
	 * Filter callback: WordPress.com can't be reached.
	 *
	 * @param false|array|WP_Error $preempt Unused.
	 * @param array                $args    Unused.
	 * @param string               $url     The requested URL.
	 * @return WP_Error
	 */
	public function fail_request( $preempt, $args, $url ) {
		$this->requests[] = $url;
		return new WP_Error( 'http_request_failed', 'unreachable' );
	}

	/**
	 * A POST to the route with a JSON body.
	 *
	 * @param array $patch The body.
	 * @return array|WP_Error
	 */
	private static function save( $patch ) {
		$request = new WP_REST_Request( 'POST', '/jetpack/v4/protect-dashboard/settings' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( $patch, JSON_UNESCAPED_SLASHES ) );
		return Settings::update_settings( $request );
	}

	/**
	 * A refused IP list stops the whole save, even for keys sent before it.
	 *
	 * @dataProvider provide_refused_ip_lists
	 *
	 * @param array  $patch The request body.
	 * @param string $key   The key the error names.
	 */
	#[DataProvider( 'provide_refused_ip_lists' )]
	public function test_refused_ip_list_saves_nothing( $patch, $key ) {
		update_option( Waf_Rules_Manager::IP_ALLOW_LIST_OPTION_NAME, '203.0.113.0/24' );
		update_option( Waf_Rules_Manager::IP_ALLOW_LIST_ENABLED_OPTION_NAME, '1' );

		$result = self::save( $patch );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'rest_invalid_param', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
		$this->assertArrayHasKey( $key, $result->get_error_data()['params'] );
		$this->assertSame( array(), Jetpack_Options::get_option( 'active_modules', array() ) );
		$this->assertSame( '203.0.113.0/24', get_option( Waf_Rules_Manager::IP_ALLOW_LIST_OPTION_NAME ) );
		$this->assertFalse( get_option( Waf_Rules_Manager::IP_BLOCK_LIST_OPTION_NAME ) );
	}

	/**
	 * Data provider for test_refused_ip_list_saves_nothing.
	 *
	 * @return array
	 */
	public static function provide_refused_ip_lists() {
		return array(
			'block list covering the allowed visitor' => array(
				array(
					'protect'                   => true,
					'jetpack_waf_ip_block_list' => '203.0.113.7',
				),
				'jetpack_waf_ip_block_list',
			),
			'block list that is not a string'         => array(
				array(
					'protect'                   => true,
					'jetpack_waf_ip_block_list' => array( '198.51.100.2' ),
				),
				'jetpack_waf_ip_block_list',
			),
			'allow list that is not a string'         => array(
				array(
					'protect'                   => true,
					'jetpack_waf_ip_allow_list' => 5,
				),
				'jetpack_waf_ip_allow_list',
			),
		);
	}

	public function test_accepted_ip_lists_are_stored_escaped() {
		// A host the firewall doesn't run on, so saving skips the rules rebuild, which needs a registered site.
		Constants::set_constant( 'WPCOM_IS_VIP_ENV', true );

		$result = self::save(
			array(
				'jetpack_waf_ip_allow_list' => '203.0.113.7&',
				'jetpack_waf_ip_block_list' => '198.51.100.2&',
			)
		);

		$this->assertNotInstanceOf( WP_Error::class, $result );
		$this->assertSame( '203.0.113.7&amp;', get_option( Waf_Rules_Manager::IP_ALLOW_LIST_OPTION_NAME ) );
		$this->assertSame( '198.51.100.2&amp;', get_option( Waf_Rules_Manager::IP_BLOCK_LIST_OPTION_NAME ) );
	}

	public function test_module_a_filter_forces_on_reports_it_could_not_be_switched_off() {
		Jetpack_Options::update_option( 'active_modules', array( 'protect' ) );
		add_filter(
			'jetpack_active_modules',
			static function ( $active ) {
				return array_merge( $active, array( 'protect' ) );
			}
		);

		$result = self::save( array( 'protect' => false ) );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'module_update_failed', $result->get_error_code() );
	}

	public function test_sso_options_are_ignored_when_sso_is_not_a_module() {
		$result = self::save( array( 'jetpack_sso_require_two_step' => true ) );

		$this->assertFalse( get_option( 'jetpack_sso_require_two_step' ) );
		$this->assertArrayNotHasKey( 'jetpack_sso_require_two_step', $result );
	}

	public function test_upgrade_only_hides_checks_and_rejects_a_mixed_patch_before_saving_anything() {
		add_filter( 'jetpack_protect_dashboard_scan_upgrade_only', '__return_true' );
		$checks = 'jetpack_protect_vulnerability_checks';
		update_option( $checks, 1 );

		$result = self::save(
			array(
				'protect' => true,
				$checks   => false,
			)
		);

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 403, $result->get_error_data()['status'] );
		$this->assertSame( '1', (string) get_option( $checks ) );
		$this->assertFalse( Settings::get_settings()['protect'] );

		$saved = self::save( array( 'protect' => true ) );
		$this->assertTrue( $saved['protect'] );
		$this->assertArrayNotHasKey( $checks, $saved );
	}

	public function test_scan_upgrade_only_keeps_other_protections_writable() {
		add_filter( 'jetpack_protect_dashboard_scan_upgrade_only', '__return_true' );
		$this->available = array( 'protect', 'sso', 'waf' );

		$saved = self::save(
			array(
				'protect' => true,
				'sso'     => true,
				'waf'     => true,
			)
		);

		$this->assertTrue( $saved['protect'] );
		$this->assertTrue( $saved['sso'] );
		$this->assertTrue( $saved['waf'] );
		$this->assertArrayNotHasKey( 'jetpack_protect_vulnerability_checks', $saved );
	}

	public function test_module_switches_on_and_off() {
		$on  = self::save( array( 'protect' => true ) );
		$off = self::save( array( 'protect' => false ) );

		$this->assertTrue( $on['protect'] );
		$this->assertFalse( $off['protect'] );
		$this->assertSame( array(), Jetpack_Options::get_option( 'active_modules', array() ) );
	}

	public function test_module_the_site_does_not_offer_is_refused_before_anything_is_saved() {
		$result = self::save(
			array(
				'protect' => true,
				'sso'     => true,
			)
		);

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'module_unavailable', $result->get_error_code() );
		$this->assertSame( array(), Jetpack_Options::get_option( 'active_modules', array() ) );
	}

	public function test_sso_option_turned_off_stays_off() {
		$this->available = array( 'sso' );

		$result = self::save( array( 'jetpack_sso_match_by_email' => false ) );

		$this->assertFalse( $result['jetpack_sso_match_by_email'] );
		$this->assertFalse( Settings::get_settings()['jetpack_sso_match_by_email'] );
	}

	public function test_daily_vulnerability_check_setting_defaults_to_on_and_persists_changes() {
		$option   = 'jetpack_protect_vulnerability_checks';
		$settings = Settings::get_settings();

		$this->assertArrayHasKey( $option, $settings );
		$this->assertTrue( $settings[ $option ] );

		$this->assertFalse( self::save( array( $option => false ) )[ $option ] );
		$this->assertSame( '0', (string) get_option( $option ) );
		$this->assertFalse( Settings::get_settings()[ $option ] );

		$this->assertTrue( self::save( array( $option => true ) )[ $option ] );
		$this->assertSame( '1', (string) get_option( $option ) );
	}

	public function test_sso_option_forced_by_a_filter_reports_the_forced_value() {
		$this->available = array( 'sso' );
		update_option( 'jetpack_sso_match_by_email', 1 );
		add_filter( 'jetpack_sso_match_by_email', '__return_false' );

		$this->assertFalse( Settings::get_settings()['jetpack_sso_match_by_email'] );
	}

	public function test_failed_monitor_lookup_is_not_retried_on_every_load() {
		$this->connect_user_with_monitor_on();

		$first  = Settings::get_settings();
		$second = Settings::get_settings();

		$this->assertFalse( $first[ Settings::MONITOR_NOTIFICATIONS ] );
		$this->assertFalse( $second[ Settings::MONITOR_NOTIFICATIONS ] );
		$this->assertCount( 1, $this->requests );
	}

	/**
	 * @dataProvider provide_failed_monitor_email_saves
	 *
	 * @param string $responder The filter callback that answers the request.
	 * @param string $reason    The reason the message should end with, or '' for none.
	 */
	#[DataProvider( 'provide_failed_monitor_email_saves' )]
	public function test_failed_monitor_email_save_reports_only_wpcom_reasons( $responder, $reason ) {
		$this->connect_user_with_monitor_on( $responder );

		$result = self::save( array( Settings::MONITOR_NOTIFICATIONS => true ) );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'monitor_notifications_failed', $result->get_error_code() );
		$this->assertSame( 'The "monitor_receive_notifications" setting couldn’t be saved.' . ( $reason ? " $reason" : '' ), $result->get_error_message() );
	}

	/**
	 * Data provider for test_failed_monitor_email_save_reports_only_wpcom_reasons.
	 *
	 * @return array
	 */
	public static function provide_failed_monitor_email_saves() {
		return array(
			'WordPress.com refuses'      => array( 'fault_response', 'Not allowed.' ),
			'WordPress.com is unreached' => array( 'fail_request', '' ),
		);
	}

	/**
	 * Filter callback: WordPress.com answers with an XML-RPC fault.
	 *
	 * @param false|array|WP_Error $preempt Unused.
	 * @param array                $args    Unused.
	 * @param string               $url     The requested URL.
	 * @return array
	 */
	public function fault_response( $preempt, $args, $url ) {
		$this->requests[] = $url;
		return array(
			'headers'  => array(),
			'body'     => '<?xml version="1.0"?><methodResponse><fault><value><struct><member><name>faultCode</name><value><int>403</int></value></member><member><name>faultString</name><value><string>Not allowed.</string></value></member></struct></value></fault></methodResponse>',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * @dataProvider provide_route_methods
	 *
	 * @param string $method The HTTP method.
	 */
	#[DataProvider( 'provide_route_methods' )]
	public function test_route_refuses_users_who_cannot_manage_the_site( $method ) {
		global $wp_rest_server;
		$wp_rest_server = null;
		add_action( 'rest_api_init', array( Settings::class, 'register_routes' ) );
		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'settings_subscriber',
					'user_pass'  => 'password',
					'role'       => 'subscriber',
				)
			)
		);
		$request = new WP_REST_Request( $method, '/jetpack/v4/protect-dashboard/settings' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( '{"protect":true}' );

		$response = rest_do_request( $request );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( array(), Jetpack_Options::get_option( 'active_modules', array() ) );
	}

	/**
	 * Data provider for test_route_refuses_users_who_cannot_manage_the_site.
	 *
	 * @return array
	 */
	public static function provide_route_methods() {
		return array(
			'read' => array( 'GET' ),
			'save' => array( 'POST' ),
		);
	}

	/**
	 * Sign in a connected administrator on a site with Monitor on, with WordPress.com answered by a filter callback.
	 *
	 * @param string $responder The `pre_http_request` callback; by default WordPress.com can't be reached.
	 */
	private function connect_user_with_monitor_on( $responder = 'fail_request' ) {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'settings_admin',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );
		Constants::set_constant( 'JETPACK__API_BASE', 'https://jetpack.wordpress.com/jetpack.' );
		Jetpack_Options::update_option( 'id', 123 );
		Jetpack_Options::update_option( 'blog_token', 'blog.token' );
		Jetpack_Options::update_option( 'user_tokens', array( $user_id => "token.secret.$user_id" ) );
		Jetpack_Options::update_option( 'active_modules', array( 'monitor' ) );
		$this->available = array( 'monitor' );
		add_filter( 'pre_http_request', array( $this, $responder ), 10, 3 );
	}
}
