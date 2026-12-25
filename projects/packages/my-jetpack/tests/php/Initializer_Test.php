<?php
/**
 * Test the My Jetpack Initializer.
 *
 * @package automattic/my-jetpack
 */

namespace Automattic\Jetpack\My_Jetpack;

use Automattic\Jetpack\Admin_UI\Admin_Shell;
use Automattic\Jetpack\Connection\Client;
use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\Connection\Utils;
use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Current_Plan;
use Automattic\Jetpack\Feature_Flags\Feature_Flags;
use Automattic\Jetpack\Partner_Coupon;
use Automattic\Jetpack\Status\Cache as StatusCache;
use Jetpack_Options;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use WorDBless\BaseTestCase;

/**
 * Tests for the Initializer class.
 */
class Initializer_Test extends BaseTestCase {
	/**
	 * @var string|null Plugin directory created by this test.
	 */
	private $jetpack_mock_directory;

	/**
	 * @dataProvider modules_rest_results
	 */
	#[DataProvider( 'modules_rest_results' )]
	public function test_modules_rest_gate_rejects_disabled_and_error_results( $enabled, $auth, $expected ) {
		$enabled_filter = static function () use ( $enabled ) {
			return $enabled;
		};
		$auth_filter    = static function () use ( $auth ) {
			return $auth;
		};
		add_filter( 'rest_enabled', $enabled_filter );
		add_filter( 'rest_authentication_errors', $auth_filter, PHP_INT_MAX );
		try {
			$this->assertSame( $expected, Initializer::is_modules_rest_api_enabled() );
		} finally {
			remove_filter( 'rest_enabled', $enabled_filter );
			remove_filter( 'rest_authentication_errors', $auth_filter, PHP_INT_MAX );
		}
	}

	public static function modules_rest_results() {
		return array(
			'normal'      => array( true, null, true ),
			'disabled'    => array( false, null, false ),
			'auth denied' => array( true, false, false ),
			'auth error'  => array( true, new \WP_Error( 'denied' ), false ),
		);
	}

	/**
	 * @dataProvider modules_onboarding_cases
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @param bool $wizard_enabled Whether the wizard flag is enabled.
	 * @param bool $has_owner Whether the site has a connected owner.
	 * @param bool $skipped Whether this user has skipped setup.
	 * @param bool $expect_features Whether the link should open Features.
	 */
	#[DataProvider( 'modules_onboarding_cases' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_modules_links_avoid_the_onboarding_redirect( $wizard_enabled, $has_owner, $skipped, $expect_features ) {
		$this->load_jetpack_mock();
		$user_id = $this->log_in_as_admin();
		wp_get_current_user()->add_cap( 'jetpack_manage_modules' );
		add_filter( 'jetpack_offline_mode', '__return_false' );
		add_filter( 'jetpack_feature_flag_enabled_my-jetpack-modules-to-features', '__return_true' );
		if ( $wizard_enabled ) {
			$this->enable_wizard_flag();
		}
		if ( $has_owner ) {
			$this->connect_owner( $user_id );
		} else {
			$this->connect_site_only();
		}
		if ( $skipped ) {
			update_user_option( $user_id, Initializer::ONBOARDING_DISMISSED_USER_OPTION, true );
		}

		$eligible = null;
		$expected = $expect_features
			? admin_url( 'admin.php?page=my-jetpack&modules_fallback=1#/features' )
			: admin_url( 'admin.php?page=jetpack_modules' );
		$this->assertSame( $expected, Initializer::get_modules_management_url( array(), $eligible ) );
		$this->assertSame( $expect_features, $eligible );
	}

	public static function modules_onboarding_cases() {
		return array(
			'wizard needs an owner' => array( true, false, false, false ),
			'wizard disabled'       => array( false, false, false, true ),
			'owner connected'       => array( true, true, false, true ),
			'setup skipped'         => array( true, false, true, true ),
		);
	}

	/**
	 * @dataProvider modules_plugin_load_cases
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @param bool   $loaded Whether the Jetpack class is loaded.
	 * @param bool   $active Whether a recognized Jetpack plugin file is active.
	 * @param string $disabled_filter Filter to force off for this case.
	 */
	#[DataProvider( 'modules_plugin_load_cases' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_modules_links_require_the_loaded_jetpack_plugin( $loaded, $active, $disabled_filter = '' ) {
		if ( $loaded ) {
			$this->load_jetpack_mock( 'jetpack-dev' );
		}
		if ( ! $active ) {
			update_option( 'active_plugins', array() );
		}
		$this->assertSame( $loaded, class_exists( 'Jetpack' ) );
		$this->log_in_as_admin();
		wp_get_current_user()->add_cap( 'jetpack_manage_modules' );
		add_filter( 'jetpack_offline_mode', '__return_false' );
		add_filter( 'jetpack_feature_flag_enabled_my-jetpack-modules-to-features', '__return_true' );
		$this->connect_site_only();
		if ( $disabled_filter ) {
			add_filter( $disabled_filter, '__return_false' );
		}

		$expect_features = $active && ! $disabled_filter;
		$eligible        = null;
		$expected        = $expect_features
			? admin_url( 'admin.php?page=my-jetpack&modules_fallback=1#/features' )
			: admin_url( 'admin.php?page=jetpack_modules' );
		$this->assertSame( $expected, Initializer::get_modules_management_url( array(), $eligible ) );
		$this->assertSame( $expect_features, $eligible );
	}

	/**
	 * @dataProvider jetpack_plugin_load_cases
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @param bool $loaded Whether the Jetpack class is loaded.
	 * @param bool $active Whether a recognized Jetpack plugin file is active.
	 */
	#[DataProvider( 'jetpack_plugin_load_cases' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_modules_fallback_requires_the_loaded_jetpack_plugin( $loaded, $active ) {
		if ( $loaded ) {
			$this->load_jetpack_mock( 'jetpack-dev' );
		}
		if ( ! $active ) {
			update_option( 'active_plugins', array() );
		}
		$this->assertSame( $loaded, class_exists( 'Jetpack' ) );
		$this->log_in_as_admin();
		wp_get_current_user()->add_cap( 'jetpack_manage_modules' );
		add_filter( 'jetpack_feature_flag_enabled_my-jetpack-modules-to-features', '__return_true' );
		$_GET = array(
			'page'             => 'my-jetpack',
			'modules_fallback' => '1',
		);
		ob_start();
		Initializer::print_modules_fallback();
		$html = ob_get_clean();
		if ( $active ) {
			$this->assertStringStartsWith( '<noscript><meta', $html );
			$this->assertSame( 1, substr_count( $html, '<meta ' ) );
		} else {
			$this->assertSame( '', $html );
		}
	}

	/**
	 * @dataProvider installed_jetpack_copies
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @param bool   $active Whether Beta is active.
	 * @param string $expected_file Expected installed copy.
	 * @param string $expected_status Expected feature status.
	 */
	#[DataProvider( 'installed_jetpack_copies' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_modules_links_and_features_use_the_active_jetpack_copy( $active, $expected_file, $expected_status ) {
		$this->load_jetpack_mock( 'jetpack-dev' );
		add_filter(
			'all_plugins',
			static function () {
				return array(
					'jetpack/jetpack.php'     => array( 'Name' => 'Jetpack' ),
					'jetpack-dev/jetpack.php' => array( 'Name' => 'Jetpack Beta' ),
				);
			},
			20
		);
		update_option( 'active_plugins', $active ? array( 'jetpack-dev/jetpack.php' ) : array() );
		$this->log_in_as_admin();
		wp_get_current_user()->add_cap( 'jetpack_manage_modules' );
		add_filter( 'jetpack_offline_mode', '__return_false' );
		add_filter( 'jetpack_feature_flag_enabled_my-jetpack-modules-to-features', '__return_true' );
		$this->connect_site_only();

		$this->assertSame( $expected_file, Main_Features::get_plugin_file( Product::JETPACK_PLUGIN_SLUG ) );
		$this->assertSame( $expected_status, Main_Features::get_state( true )['jetpack'] );
		$expected_url = Main_Features::PLUGIN_ACTIVE === $expected_status
			? admin_url( 'admin.php?page=my-jetpack&modules_fallback=1#/features' )
			: admin_url( 'admin.php?page=jetpack_modules' );
		$this->assertSame( $expected_url, Initializer::get_modules_management_url() );
	}

	public static function installed_jetpack_copies() {
		return array(
			'Beta active with stable installed' => array( true, 'jetpack-dev/jetpack.php', Main_Features::PLUGIN_ACTIVE ),
			'neither copy active'               => array( false, 'jetpack/jetpack.php', Main_Features::PLUGIN_INACTIVE ),
		);
	}

	public static function jetpack_plugin_load_cases() {
		return array(
			'Beta plugin loaded'     => array( true, true ),
			'installed but inactive' => array( true, false ),
			'plugin not loaded'      => array( false, false ),
		);
	}

	public static function modules_plugin_load_cases() {
		return array_merge(
			self::jetpack_plugin_load_cases(),
			array(
				'My Jetpack disabled'       => array( true, true, 'jetpack_my_jetpack_should_initialize' ),
				'host redirects My Jetpack' => array( true, true, 'jetpack_my_jetpack_modules_management_available' ),
				'Modules flag off'          => array( true, true, 'jetpack_feature_flag_enabled_my-jetpack-modules-to-features' ),
			)
		);
	}

	public function test_rest_probe_preserves_the_admin_cookie_user_without_a_rest_nonce() {
		global $wp_rest_auth_cookie;
		$original_cookie = $wp_rest_auth_cookie;
		$user            = wp_insert_user(
			array(
				'user_login' => 'rest-probe-admin',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user );
		$wp_rest_auth_cookie = true;
		add_filter( 'rest_authentication_errors', 'rest_cookie_check_errors', 100 );
		try {
			$this->assertTrue( Initializer::is_modules_rest_api_enabled() );
			$this->assertSame( $user, get_current_user_id() );
			add_filter( 'rest_authentication_errors', '__return_null', 10 );
			$this->assertTrue( Initializer::is_modules_rest_api_enabled() );
			$this->assertSame( $user, get_current_user_id() );
		} finally {
			$wp_rest_auth_cookie = $original_cookie;
			remove_filter( 'rest_authentication_errors', 'rest_cookie_check_errors', 100 );
			remove_filter( 'rest_authentication_errors', '__return_null', 10 );
		}
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_marked_links_have_a_scoped_classic_fallback_with_preserved_arguments() {
		$this->load_jetpack_mock();
		add_filter( 'jetpack_feature_flag_enabled_my-jetpack-modules-to-features', '__return_true' );
		$user = wp_insert_user(
			array(
				'user_login' => 'modules-fallback',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user );
		wp_get_current_user()->add_cap( 'jetpack_manage_modules' );
		$_GET = array(
			'page'             => 'my-jetpack',
			'modules_fallback' => '1',
			's'                => 'stats & visits',
			'module_tag'       => 'Jetpack Stats',
			'redirect'         => 'https://example.test/unsafe',
		);
		ob_start();
		Initializer::print_modules_fallback();
		$html = ob_get_clean();
		$this->assertStringStartsWith( '<noscript><meta', $html );
		$this->assertSame( 1, substr_count( $html, '<meta ' ) );
		$this->assertStringContainsString( 'page=jetpack_modules', $html );
		$this->assertStringContainsString( 's=stats+%26+visits', $html );
		$this->assertStringContainsString( 'module_tag=Jetpack+Stats', $html );
		$this->assertStringNotContainsString( 'modules_fallback', $html );
		$this->assertStringNotContainsString( 'unsafe', $html );
		add_filter( 'rest_enabled', '__return_false' );
		try {
			ob_start();
			Initializer::print_modules_fallback();
			$this->assertSame( 2, substr_count( ob_get_clean(), '<meta ' ) );
		} finally {
			remove_filter( 'rest_enabled', '__return_false' );
		}
		unset( $_GET['modules_fallback'] );
		ob_start();
		Initializer::print_modules_fallback();
		$this->assertSame( '', ob_get_clean() );
		$_GET = array();
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_marked_links_print_no_fallback_when_the_flag_is_off() {
		$this->load_jetpack_mock();
		$this->log_in_as_admin();
		wp_get_current_user()->add_cap( 'jetpack_manage_modules' );
		$_GET   = array(
			'page'             => 'my-jetpack',
			'modules_fallback' => '1',
		);
		$probes = 0;
		$probe  = static function () use ( &$probes ) {
			++$probes;
			return false;
		};
		add_filter( 'rest_enabled', $probe );
		Initializer::register_feature_flags();
		add_filter( 'jetpack_feature_flag_enabled_my-jetpack-modules-to-features', '__return_false' );
		try {
			ob_start();
			Initializer::print_modules_fallback();
			$this->assertSame( '', ob_get_clean() );
			$this->assertSame( 0, $probes );
		} finally {
			remove_filter( 'rest_enabled', $probe );
			remove_filter( 'jetpack_feature_flag_enabled_my-jetpack-modules-to-features', '__return_false' );
			Feature_Flags::reset();
			$_GET = array();
		}
	}

	public function test_offline_feature_list_defaults_on_and_respects_rollback_and_host_hidden_modules() {
		global $_registered_pages;
		$original_pages    = $_registered_pages;
		$_registered_pages = array_fill_keys( array( 'jetpack_page_jetpack-forms', 'toplevel_page_jetpack-boost', 'admin_page_theme-editor', 'appearance_page_theme-editor', 'admin_page_plugin-editor', 'plugins_page_plugin-editor', 'admin_page_edit?post_type=feedback' ), true );
		$user              = wp_insert_user(
			array(
				'user_login' => 'unavailable-admin',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user );
		$_GET['page'] = 'my-jetpack';
		add_filter( 'jetpack_offline_mode', '__return_true' );
		$hide = static function ( $states ) {
			return array_merge(
				$states,
				array(
					'stats'   => 'hidden',
					'social'  => 'hidden',
					'monitor' => 'hidden',
				)
			);
		};
		add_filter( 'jetpack_my_jetpack_feature_visibility', $hide );
		try {
			$this->assertArrayHasKey( 'offlineFeatures', Initializer::add_admin_script_data( array() )['myJetpack'] );
			$state = Initializer::add_admin_script_data( array() )['myJetpack']['offlineFeatures']['mainFeatures'];
			$slugs = array_column( $state['features'], 'slug' );
			$this->assertSame( array( 'jetpack-forms', 'jetpack-boost', 'theme-editor', 'plugin-editor' ), $state['available_admin_pages'] );
			$this->assertContains( 'activity-log', $slugs );
			$this->assertNotContains( 'stats', $slugs );
			$this->assertNotContains( 'social', $slugs );
			$this->assertContains( 'stats', $state['hidden_modules'] );
			$this->assertContains( 'publicize', $state['hidden_modules'] );
			$this->assertContains( 'monitor', $state['hidden_modules'] );
			add_filter( 'jetpack_my_jetpack_offline_features', '__return_false' );
			$data = Initializer::add_admin_script_data( array() )['myJetpack'];
			$this->assertArrayNotHasKey( 'offlineFeatures', $data );
			$this->assertSame( $state['available_admin_pages'], $data['availableAdminPages'] );
			Jetpack_Options::update_option( 'user_tokens', array( $user => "honey.badger.$user" ) );
			$this->assertArrayNotHasKey( 'availableAdminPages', Initializer::add_admin_script_data( array() )['myJetpack'] );
		} finally {
			$_registered_pages = $original_pages;
			remove_filter( 'jetpack_my_jetpack_offline_features', '__return_false' );
			remove_filter( 'jetpack_my_jetpack_feature_visibility', $hide );
		}
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_offline_seed_with_copied_credentials_does_not_start_cloud_work() {
		$user = wp_insert_user(
			array(
				'user_login' => 'copied-admin',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user );
		Utils::init_default_constants();
		Jetpack_Options::update_options(
			array(
				'id'          => 123,
				'blog_token'  => 'copiedkey.copiedsecret',
				'master_user' => $user,
				'user_tokens' => array( $user => 'copied.secret.1' ),
			)
		);
		add_filter( 'jetpack_offline_mode', '__return_true' );
		$attempts = array();
		$tripwire = function ( $response, $args, $url ) use ( &$attempts ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- WordPress HTTP filter signature.
			$attempts[] = $url;
			return new \WP_Error( 'unexpected_http', 'Offline initialization attempted HTTP.' );
		};
		add_filter( 'pre_http_request', $tripwire, 10, 3 );
		$key = Historically_Active_Modules::UPDATE_HISTORICALLY_ACTIVE_JETPACK_MODULES_KEY;
		set_transient( $key, true );
		try {
			Client::wpcom_json_api_request_as_blog( '/sites/123', '1.1' );
			$this->assertCount( 1, $attempts, 'The signed control request must reach the HTTP tripwire.' );
			$attempts     = array();
			$_GET['page'] = 'my-jetpack';
			$_GET['step'] = 'onboarding';
			Initializer::init();
			Initializer::admin_init();
			Initializer::enqueue_scripts();
			do_action( 'rest_api_init' );
			$data = Initializer::add_admin_script_data( array() );
			$this->assertNotEmpty( $data['myJetpack']['offlineFeatures']['mainFeatures']['features'] );
			$this->assertTrue( Initializer::should_initialize() );
			$this->assertSame( 1, did_action( 'my_jetpack_init' ) );
			$this->assertTrue( get_transient( $key ) );
			$this->assertFalse( has_action( 'admin_init', array( Initializer::class, 'setup_historically_active_jetpack_modules_sync' ) ) );
			$this->assertFalse( has_action( 'admin_menu', array( Initializer::class, 'maybe_show_red_bubble' ) ) );
			$this->assertFalse( Initializer::is_onboarding_takeover() );
			$this->assertNull( Initializer::get_partner_coupon_screen() );
			$server = rest_get_server();
			$route  = '/wpcom/v2/my-jetpack/site/features';
			$this->assertSame( Main_Features::get_state( true ), $server->dispatch( new \WP_REST_Request( 'GET', $route ) )->get_data() );
			$request = new \WP_REST_Request( 'POST', $route . '/bulk' );
			$request->set_param( 'active', false );
			$this->assertSame( Main_Features::get_state( true ), $server->dispatch( $request )->get_data()['state'] );
			foreach ( array( '/my-jetpack/v1/site', '/my-jetpack/v1/site/products', '/my-jetpack/v1/site/purchases', '/my-jetpack/v1/site/jetpack-modules', '/my-jetpack/v1/site/notifications', $route . '/banner/dismiss' ) as $absent ) {
				$this->assertArrayNotHasKey( $absent, $server->get_routes() );
			}
			$register_modules = function () {
				register_rest_route(
					'jetpack/v4',
					'module/all',
					array(
						'methods'             => 'GET',
						'permission_callback' => '__return_true',
						'callback'            => function () {
							return rest_ensure_response(
								array(
									get_option( 'monitor_receive_notifications', 'does_not_exist' ),
									get_option( 'monitor_receive_notifications' . get_current_user_id(), 'does_not_exist' ),
									get_option( 'post_by_email_address' . get_current_user_id(), 'does_not_exist' ),
								)
							);
						},
					)
				);
			};
			add_action( 'rest_api_init', $register_modules );
			do_action( 'rest_api_init' );
			remove_action( 'rest_api_init', $register_modules );
			$this->assertSame( array( false, false, false ), $server->dispatch( new \WP_REST_Request( 'GET', '/jetpack/v4/module/all' ) )->get_data() );
			$this->assertSame( 'does_not_exist', get_option( 'monitor_receive_notifications', 'does_not_exist' ) );
			$this->assertSame( 'does_not_exist', get_option( 'monitor_receive_notifications' . get_current_user_id(), 'does_not_exist' ) );
			$this->assertSame( 'does_not_exist', get_option( 'post_by_email_address' . get_current_user_id(), 'does_not_exist' ) );
			$this->assertSame( array(), $attempts );
		} finally {
			delete_transient( $key );
			remove_filter( 'pre_http_request', $tripwire, 10 );
		}
	}

	/**
	 * @dataProvider offline_multisite_permissions
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @param bool $network_admin Whether the user manages the network.
	 */
	#[DataProvider( 'offline_multisite_permissions' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_offline_seed_requires_network_management_on_multisite( $network_admin ) {
		require __DIR__ . '/fixtures/offline-multisite.php';
		$user = wp_insert_user(
			array(
				'user_login' => 'offline-network',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user );
		wp_get_current_user()->add_cap( 'manage_network', $network_admin );
		add_filter( 'jetpack_offline_mode', '__return_true' );
		$_GET['page'] = 'my-jetpack';
		$this->assertSame( $network_admin, REST_Main_Features::permissions_callback() );
		$this->assertSame( $network_admin, isset( Initializer::add_admin_script_data( array() )['myJetpack']['offlineFeatures'] ) );
		$this->assertSame( $network_admin, Initializer::should_initialize() );
		Initializer::add_my_jetpack_menu_item();
		$this->assertSame( $network_admin, false !== has_action( 'load-admin_page_my-jetpack', array( Initializer::class, 'admin_init' ) ) );
		$this->assert_offline_page_permission( $network_admin );
	}

	/**
	 * @return array Permission cases.
	 */
	public static function offline_multisite_permissions() {
		return array(
			'site administrator'    => array( false ),
			'network administrator' => array( true ),
		);
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_offline_editor_gets_access_denied_before_enqueuing_features() {
		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'entry-editor',
					'user_pass'  => 'password',
					'role'       => 'editor',
				)
			)
		);
		add_filter( 'jetpack_offline_mode', '__return_true' );
		$this->assert_offline_page_permission( false );
	}

	private function assert_offline_page_permission( $allowed ) {
		$handler = function () {
			/** @return never */
			return function ( $message ) {
				throw new \RuntimeException( $message );
			};
		};
		add_filter( 'wp_die_handler', $handler );
		try {
			Initializer::admin_init();
			$this->assertTrue( $allowed, 'A denied viewer must not receive an empty Features page.' );
		} catch ( \RuntimeException $error ) {
			$this->assertFalse( $allowed );
			$this->assertSame( 'Sorry, you are not allowed to access this page.', $error->getMessage() );
		} finally {
			remove_filter( 'wp_die_handler', $handler );
		}
		$this->assertSame( $allowed, false !== has_action( 'admin_enqueue_scripts', array( Initializer::class, 'enqueue_scripts' ) ) );
	}

	public function test_offline_initialization_before_wordpress_loads_user_functions() {
		$process = proc_open(
			array( PHP_BINARY, '-d', 'display_errors=stderr', __DIR__ . '/fixtures/early-initialization.php' ),
			array( array( 'pipe', 'r' ), array( 'pipe', 'w' ), array( 'pipe', 'w' ) ),
			$pipes
		);
		$this->assertIsResource( $process );
		fclose( $pipes[0] );
		$stdout = stream_get_contents( $pipes[1] );
		$stderr = stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		$this->assertSame( 0, proc_close( $process ), $stderr );
		$this->assertSame(
			array(
				'user_functions_loaded' => false,
				'initialized'           => 1,
				'rest_registered'       => true,
			),
			json_decode( $stdout, true )
		);
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_offline_initialization_registers_features_before_the_user_resolves() {
		$user = wp_insert_user(
			array(
				'user_login' => 'early-rest-admin',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		unset( $GLOBALS['current_user'], $GLOBALS['wp_actions']['set_current_user'] );
		add_filter( 'jetpack_offline_mode', '__return_true' );
		Initializer::init();
		$this->assertSame( 0, did_action( 'set_current_user' ) );
		$this->assertSame( 1, did_action( 'my_jetpack_init' ) );
		wp_set_current_user( $user );
		$server = rest_get_server();
		$this->assertSame( 200, $server->dispatch( new \WP_REST_Request( 'GET', '/wpcom/v2/my-jetpack/site/features' ) )->get_status() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_offline_initialization_registers_features_during_rest_with_user_zero() {
		wp_set_current_user( 0 );
		$this->assertGreaterThan( 0, did_action( 'set_current_user' ) );
		Constants::set_constant( 'REST_REQUEST', true );
		add_filter( 'jetpack_offline_mode', '__return_true' );
		add_action( 'rest_api_init', array( Initializer::class, 'init' ), 0 );
		$this->assertArrayHasKey( '/wpcom/v2/my-jetpack/site/features', rest_get_server()->get_routes() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_offline_initialization_disables_the_add_license_screen() {
		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'license-admin',
					'user_pass'  => 'password',
					'role'       => 'administrator',
				)
			)
		);
		add_filter( 'jetpack_offline_mode', '__return_true' );
		Initializer::init();
		$this->assertFalse( apply_filters( 'jetpack_my_jetpack_should_enable_add_license_screen', true ) );
	}

	public function test_offline_initialization_answers_link_callers_for_the_current_user() {
		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'link-admin',
					'user_pass'  => 'password',
					'role'       => 'administrator',
				)
			)
		);
		add_filter( 'jetpack_offline_mode', '__return_true' );
		$this->assertTrue( Initializer::should_initialize() );
		wp_get_current_user()->add_cap( 'activate_plugins', false );
		$this->assertFalse( Initializer::should_initialize() );
		add_filter( 'jetpack_my_jetpack_should_initialize', '__return_true' );
		$this->assertFalse( Initializer::should_initialize(), 'A host opt-in cannot offer a page the viewer cannot use.' );
		remove_all_filters( 'jetpack_offline_mode' );
		StatusCache::clear();
		add_filter( 'jetpack_offline_mode', '__return_false' );
		$this->assertTrue( Initializer::should_initialize(), 'Online link behavior remains unchanged.' );
	}

	/**
	 * Set up before each test.
	 */
	public function set_up() {
		$this->reset_state();

		// WorDBless boots no plugin, so nothing has run Manager::configure(). Without its
		// mapping, `jetpack_connect` resolves to no capability at all, for every user.
		add_filter( 'map_meta_cap', array( new Connection_Manager(), 'jetpack_connection_custom_caps' ), 1, 4 );
	}

	/**
	 * Tear down after each test.
	 */
	public function tear_down() {
		if ( $this->jetpack_mock_directory ) {
			unlink( $this->jetpack_mock_directory . '/jetpack.php' );
			rmdir( $this->jetpack_mock_directory );
			wp_cache_delete( 'plugins', 'plugins' );
		}
		$this->reset_state();
	}

	/**
	 * Reset every piece of global state these tests touch, so each test starts
	 * from a clean slate regardless of what ran before it in the shared process.
	 *
	 * Runs from both set_up() and tear_down() so the two can't drift.
	 */
	private function reset_state() {
		Constants::clear_constants();
		StatusCache::clear();
		unset( $_GET['page'], $_GET['step'], $_GET['showCouponRedemption'] );
		wp_set_current_user( 0 );
		Jetpack_Options::delete_option(
			array(
				'id',
				'blog_token',
				'master_user',
				'user_tokens',
				'unique_registrations',
				Partner_Coupon::$coupon_option,
			)
		);
		remove_all_filters( 'jetpack_partner_coupon_supported_partners' );
		remove_all_filters( 'jetpack_partner_coupon_supported_presets' );
		remove_all_filters( 'jetpack_partner_coupon_products' );
		remove_all_filters( 'jetpack_my_jetpack_should_initialize' );
		remove_all_filters( 'jetpack_offline_mode' );
		remove_all_filters( 'jetpack_feature_flag_enabled_my-jetpack-onboarding-wizard' );
		remove_all_filters( 'jetpack_feature_flag_enabled_my-jetpack-modules-to-features' );
		remove_all_filters( 'jetpack_my_jetpack_offline_features' );
		Initializer::forget_onboarding_module_limit();
		delete_option( Initializer::ONBOARDING_HELD_MODULES_OPTION );

		// Connection_Manager memoizes is_connected() in a process-wide static that
		// WorDBless teardown does not reset. The admin_init tests that depend on that
		// memo run in their own process (see #[RunInSeparateProcess]), so isolation,
		// not this line, is what keeps them from reading a sibling test's connection
		// state. The reset is kept as defense-in-depth for any future shared-process
		// test in this file that reads connection state.
		( new Connection_Manager() )->reset_connection_status();
	}

	/**
	 * An editor with no Jetpack parent menu still reaches admin_init() through the fallback hook.
	 *
	 * The page is hand-registered with no jetpack parent, which is what makes core fall back to the
	 * admin_page_ name; without the Jetpack plugin, admin-ui registers that parent for every editor.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_editor_page_loads_without_a_jetpack_parent_menu() {
		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'my_jetpack_editor',
					'user_pass'  => 'password',
					'role'       => 'editor',
				)
			)
		);
		add_filter( 'jetpack_offline_mode', '__return_false' );
		$GLOBALS['menu']             = array();
		$GLOBALS['submenu']          = array();
		$GLOBALS['admin_page_hooks'] = array();
		Initializer::add_my_jetpack_menu_item();
		$hook = add_submenu_page( 'jetpack', 'My Jetpack', 'My Jetpack', 'edit_posts', 'my-jetpack', array( Initializer::class, 'admin_page' ) );
		$this->assertSame( 'admin_page_my-jetpack', $hook );
		$enqueue = array( Initializer::class, 'enqueue_scripts' );
		$this->assertFalse( has_action( 'admin_enqueue_scripts', $enqueue ) );

		do_action( 'load-' . $hook ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- WordPress core page-load hook.

		$this->assertNotFalse( has_action( 'admin_enqueue_scripts', $enqueue ), 'Expected the page load to reach admin_init().' );
	}

	/**
	 * The initial state carries the product slug the plan record stores.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_initial_state_carries_the_stored_plan_slug() {
		Current_Plan::update_from_site_record( array( 'plan' => array( 'product_slug' => 'personal-bundle' ) ) );

		try {
			Initializer::enqueue_scripts();
			$data = (string) wp_scripts()->get_data( Initializer::DATA_SCRIPT_HANDLE, 'data' );
			$this->assertStringContainsString( '"planSlug":"personal-bundle"', $data );
		} finally {
			wp_deregister_script( Initializer::DATA_SCRIPT_HANDLE );
			remove_filter( 'jetpack_admin_js_script_data', array( Initializer::class, 'add_script_data' ) );
			delete_option( Current_Plan::PLAN_OPTION );
			$cache = new \ReflectionProperty( Current_Plan::class, 'active_plan_cache' );
			// @todo Remove this call once we no longer need to support PHP <8.1.
			if ( PHP_VERSION_ID < 80100 ) {
				$cache->setAccessible( true );
			}
			$cache->setValue( null, null );
		}
	}

	/**
	 * A stale stored plan is refreshed from an admin's page load, never from a lesser user's or an AJAX request.
	 *
	 * @dataProvider provide_stale_plan_refreshers
	 *
	 * @param string $role             The current user's role.
	 * @param bool   $ajax             Whether the request is an AJAX request.
	 * @param int    $expected_fetches How many times WordPress.com should be asked for the plan.
	 */
	#[DataProvider( 'provide_stale_plan_refreshers' )]
	public function test_maybe_refresh_stale_plan( $role, $ajax, $expected_fetches ) {
		( new \Automattic\Jetpack\Connection\Tokens() )->update_blog_token( 'test.test' );
		Jetpack_Options::update_option( 'id', 123 );
		Utils::init_default_constants();
		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'plan_refresher_' . $role,
					'user_pass'  => 'pass',
					'role'       => $role,
				)
			)
		);

		$fetches = 0;
		$count   = static function ( $preempt, $args, $url ) use ( &$fetches ) {
			if ( false !== strpos( $url, '/sites/123' ) ) {
				++$fetches;
			}
			return new \WP_Error( 'http_request_failed', 'Not reaching WordPress.com in tests.' );
		};
		add_filter( 'pre_http_request', $count, 10, 3 );
		add_filter( 'wp_doing_ajax', $ajax ? '__return_true' : '__return_false' );

		try {
			Initializer::maybe_refresh_stale_plan();
		} finally {
			remove_filter( 'pre_http_request', $count, 10 );
			remove_filter( 'wp_doing_ajax', $ajax ? '__return_true' : '__return_false' );
		}

		$this->assertSame( $expected_fetches, $fetches );
	}

	/**
	 * Data provider for test_maybe_refresh_stale_plan.
	 *
	 * @return array[]
	 */
	public static function provide_stale_plan_refreshers() {
		return array(
			'an admin loading a page'  => array( 'administrator', false, 1 ),
			'an admin over AJAX'       => array( 'administrator', true, 0 ),
			'an editor loading a page' => array( 'editor', false, 0 ),
		);
	}

	/**
	 * How a site or request differs from a customer's production site, and the Tracks flags the state carries.
	 *
	 * @return array[]
	 */
	public static function provide_tracks_flag_sites() {
		return array(
			'a customer on a production site' => array( array(), '{"isA11n":false,"isTest":false}' ),
			'a request through the a8c proxy' => array( array( 'proxied' => true ), '{"isA11n":true,"isTest":false}' ),
			'a WordPress.com staging site'    => array( array( 'staging' => true ), '{"isA11n":false,"isTest":true}' ),
			'a Jurassic Ninja site'           => array( array( 'site_url' => 'https://bold-penguin.jurassic.ninja' ), '{"isA11n":false,"isTest":true}' ),
		);
	}

	/**
	 * The initial state flags Automattician requests and test sites, so Tracks counts can leave them out.
	 *
	 * @dataProvider provide_tracks_flag_sites
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param array  $site     How the site or request differs from a customer's production site.
	 * @param string $expected The `tracks` object the state should carry, as JSON.
	 */
	#[DataProvider( 'provide_tracks_flag_sites' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_initial_state_flags_staff_requests_and_test_sites( $site, $expected ) {
		if ( ! empty( $site['proxied'] ) ) {
			Constants::set_constant( 'AT_PROXIED_REQUEST', true );
		}
		if ( ! empty( $site['staging'] ) ) {
			update_option( 'wpcom_is_staging_site', 1 );
		}
		if ( isset( $site['site_url'] ) ) {
			add_filter( 'site_url', static fn() => $site['site_url'] );
		}

		Initializer::enqueue_scripts();

		$this->assertStringContainsString( '"tracks":' . $expected, (string) wp_scripts()->get_data( Initializer::DATA_SCRIPT_HANDLE, 'data' ) );
	}

	/**
	 * Onboarding is available on regular (non-Simple) sites.
	 */
	public function test_onboarding_is_available_by_default() {
		$this->assertTrue( Initializer::is_onboarding_available() );
	}

	/**
	 * Onboarding is never available on WordPress.com Simple sites.
	 */
	public function test_onboarding_is_not_available_on_wpcom_simple() {
		Constants::set_constant( 'IS_WPCOM', true );

		$this->assertFalse( Initializer::is_onboarding_available() );
	}

	/**
	 * Onboarding stays available on WordPress.com Atomic (WoA) sites: only
	 * Simple sites are excluded, not the whole WordPress.com platform.
	 *
	 * The constants below make Host::is_woa_site() true, which no other test
	 * sets up, so this is the only test that would catch a broadening of the
	 * exclusion from is_wpcom_simple() to is_wpcom_platform(). Don't delete it
	 * as a duplicate of the by-default test: that one sets no constants and
	 * can't tell the two classifiers apart.
	 */
	public function test_onboarding_is_available_on_woa() {
		Constants::set_constant( 'ATOMIC_SITE_ID', 123 );
		Constants::set_constant( 'ATOMIC_CLIENT_ID', 123 );
		Constants::set_constant( 'WPCOMSH__PLUGIN_FILE', '/tmp/wpcomsh/wpcomsh.php' );
		StatusCache::clear();

		$this->assertTrue( Initializer::is_onboarding_available() );
	}

	/**
	 * Turn the setup wizard's feature flag on for one test.
	 */
	private function enable_wizard_flag() {
		add_filter( 'jetpack_feature_flag_enabled_my-jetpack-onboarding-wizard', '__return_true' );
	}

	/**
	 * Load the mock Jetpack plugin. Only from a separate process: a class cannot be unloaded.
	 */
	private function run_jetpack_plugin() {
		require_once __DIR__ . '/assets/jetpack-mock-plugin.txt';
	}

	/**
	 * Everything the wizard needs on a self-hosted site: the flag and the Jetpack plugin.
	 */
	private function enable_wizard() {
		$this->enable_wizard_flag();
		$this->run_jetpack_plugin();
	}

	/**
	 * Data provider for the wizard with and without the Jetpack plugin.
	 *
	 * @return array
	 */
	public static function provide_jetpack_plugin_cases() {
		return array(
			'with the Jetpack plugin' => array( true ),
			// Its features step switches modules only the Jetpack plugin has.
			'standalone plugins only' => array( false ),
		);
	}

	/**
	 * With the flag on, a self-hosted site gets the wizard only when the Jetpack plugin runs.
	 *
	 * @dataProvider provide_jetpack_plugin_cases
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param bool $with_jetpack Whether the Jetpack plugin is active, and so whether the wizard runs.
	 */
	#[DataProvider( 'provide_jetpack_plugin_cases' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_the_wizard_needs_the_jetpack_plugin( $with_jetpack ) {
		$this->enable_wizard_flag();
		if ( $with_jetpack ) {
			$this->run_jetpack_plugin();
		}

		$this->assertSame( $with_jetpack, Initializer::is_onboarding_wizard_enabled() );
		$this->assertSame( $with_jetpack, null !== Initializer::get_onboarding_wizard_state() );
	}

	/**
	 * Data provider for REST dispatches, by route, `from` and the wizard's flag.
	 *
	 * @return array
	 */
	public static function provide_registration_cases() {
		$register = '/jetpack/v4/connection/register';

		return array(
			'wizard registration'            => array( $register, Initializer::ONBOARDING_WIZARD_FROM, true, true ),
			'another screen\'s registration' => array( $register, 'jetpack-onboarding', true, false ),
			'wizard flag off'                => array( $register, Initializer::ONBOARDING_WIZARD_FROM, false, false ),
			'another route'                  => array( '/jetpack/v4/connection', Initializer::ONBOARDING_WIZARD_FROM, true, false ),
		);
	}

	/**
	 * Get started holds back only the modules the features step is there to offer, and records them.
	 *
	 * @dataProvider provide_registration_cases
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param string $route       The dispatched route.
	 * @param string $from        The request's `from`.
	 * @param bool   $wizard_flag Whether the wizard's feature flag is on.
	 * @param bool   $limited     Whether the held-back modules are dropped.
	 */
	#[DataProvider( 'provide_registration_cases' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_registration_limits_only_the_wizard( $route, $from, $wizard_flag, $limited ) {
		$this->run_jetpack_plugin();
		if ( $wizard_flag ) {
			$this->enable_wizard_flag();
		}
		add_filter( 'jetpack_offline_mode', '__return_false' );
		Initializer::init();
		// Jetpack's default modules, from the `Auto Activate` headers in its modules directory.
		$defaults = array( 'activity-log', 'ai', 'backup', 'blaze', 'blocks', 'contact-form', 'json-api', 'monetize', 'notes', 'podcast', 'protect', 'protect-dashboard', 'seo-dashboard', 'seo-tools', 'stats', 'subscriptions', 'verification-tools', 'woocommerce-analytics' );
		$request  = new \WP_REST_Request( 'POST', $route );
		$request->set_param( 'from', $from );

		apply_filters( 'rest_pre_dispatch', null, rest_get_server(), $request );
		$modules = apply_filters( 'jetpack_get_default_modules', $defaults );

		if ( $limited ) {
			$this->assertSame(
				array( 'activity-log', 'backup', 'blocks', 'json-api', 'monetize', 'notes', 'podcast', 'protect', 'protect-dashboard', 'seo-dashboard', 'seo-tools', 'verification-tools', 'woocommerce-analytics' ),
				$modules
			);
			$this->assertSame( array( 'ai', 'blaze', 'contact-form', 'stats', 'subscriptions' ), get_option( Initializer::ONBOARDING_HELD_MODULES_OPTION ) );
		} else {
			$this->assertSame( $defaults, $modules );
			$this->assertFalse( get_option( Initializer::ONBOARDING_HELD_MODULES_OPTION ) );
		}
	}

	/**
	 * Data provider for the account connection, by where it sends the user back to.
	 *
	 * @return array
	 */
	public static function provide_account_authorize_cases() {
		$webhook = 'https://example.org/wp-admin/admin.php?handler=jetpack-connection-webhooks&action=authorize&redirect=';
		$wizard  = 'https://example.org/wp-admin/admin.php?page=my-jetpack&step=onboarding';

		return array(
			'wizard, from WordPress.com' => array( array( 'redirect_uri' => $webhook . rawurlencode( $wizard ) ), true, true ),
			'wizard, in the browser'     => array( array( 'redirect' => $wizard ), true, true ),
			'wizard, encoded twice'      => array( array( 'redirect_uri' => $webhook . rawurlencode( rawurlencode( $wizard ) ) ), true, true ),
			'another screen'             => array( array( 'redirect_uri' => $webhook . rawurlencode( 'https://example.org/wp-admin/admin.php?page=my-jetpack' ) ), true, false ),
			'another plugin\'s step'     => array( array( 'redirect_uri' => $webhook . rawurlencode( 'https://example.org/wp-admin/admin.php?page=acme&step=onboarding' ) ), true, false ),
			'wizard flag off'            => array( array( 'redirect_uri' => $webhook . rawurlencode( $wizard ) ), false, false ),
		);
	}

	/**
	 * The wizard's own account connection keeps the user-connection modules off, and only while Jetpack's handler runs.
	 *
	 * @dataProvider provide_account_authorize_cases
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param array $data        The authorize request.
	 * @param bool  $wizard_flag Whether the wizard's feature flag is on.
	 * @param bool  $limited     Whether the held-back modules are dropped.
	 */
	#[DataProvider( 'provide_account_authorize_cases' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_account_authorize_limits_only_the_wizard( $data, $wizard_flag, $limited ) {
		$this->run_jetpack_plugin();
		if ( $wizard_flag ) {
			$this->enable_wizard_flag();
		}
		add_filter( 'jetpack_offline_mode', '__return_false' );
		Initializer::init();
		$offered = array( 'ai', 'backup', 'notes', 'activity-log', 'subscriptions' );
		$modules = null;
		// Where Jetpack's own handler asks for its defaults.
		add_action(
			'jetpack_authorize_ending_authorized',
			function () use ( &$modules, $offered ) {
				$modules = Initializer::limit_onboarding_default_modules( $offered );
			}
		);

		do_action( 'jetpack_authorize_ending_authorized', $data );

		$this->assertSame( $limited ? array( 'backup', 'notes', 'activity-log' ) : $offered, $modules );
		$this->assertSame( $limited ? array( 'ai', 'subscriptions' ) : false, get_option( Initializer::ONBOARDING_HELD_MODULES_OPTION ) );
		$this->assertSame( $offered, Initializer::limit_onboarding_default_modules( $offered ) );
	}

	/**
	 * Registration and the account connection each hold some back, and the record keeps them all once.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_held_back_modules_accumulate_across_registration_and_authorize() {
		$this->enable_wizard();
		add_filter( 'jetpack_offline_mode', '__return_false' );
		Initializer::init();
		$request = new \WP_REST_Request( 'POST', '/jetpack/v4/connection/register' );
		$request->set_param( 'from', Initializer::ONBOARDING_WIZARD_FROM );

		apply_filters( 'rest_pre_dispatch', null, rest_get_server(), $request );
		apply_filters( 'jetpack_get_default_modules', array( 'stats', 'ai', 'blocks' ) );
		Initializer::forget_onboarding_module_limit();
		add_action(
			'jetpack_authorize_ending_authorized',
			function () {
				apply_filters( 'jetpack_get_default_modules', array( 'ai', 'subscriptions' ) );
			}
		);
		do_action( 'jetpack_authorize_ending_authorized', array( 'redirect' => 'https://example.org/wp-admin/admin.php?page=my-jetpack&step=onboarding' ) );

		$this->assertSame( array( 'stats', 'ai', 'subscriptions' ), get_option( Initializer::ONBOARDING_HELD_MODULES_OPTION ) );
	}

	/**
	 * Data provider for the ways a held-back module stops being the wizard's to restore.
	 *
	 * @return array
	 */
	public static function provide_held_module_switches() {
		return array(
			'about to be switched on'  => array( 'jetpack_pre_activate_module', array( 'stats', 'blaze' ), array( 'blaze' ) ),
			'about to be switched off' => array( 'jetpack_pre_deactivate_module', array( 'stats', 'blaze' ), array( 'blaze' ) ),
			'switched on in bulk'      => array( 'jetpack_activate_module', array( 'stats', 'blaze' ), array( 'blaze' ) ),
			'switched off in bulk'     => array( 'jetpack_deactivate_module', array( 'stats', 'blaze' ), array( 'blaze' ) ),
			'the last one'             => array( 'jetpack_pre_activate_module', array( 'stats' ), false ),
		);
	}

	/**
	 * Any switch of a held-back module is a choice a later skip must not undo.
	 *
	 * @dataProvider provide_held_module_switches
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param string      $hook     The module action that fires.
	 * @param string[]    $held     The record before.
	 * @param array|false $expected The record after.
	 */
	#[DataProvider( 'provide_held_module_switches' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_switching_a_held_back_module_drops_it_from_the_record( $hook, $held, $expected ) {
		Initializer::init();
		update_option( Initializer::ONBOARDING_HELD_MODULES_OPTION, $held, false );

		do_action( $hook, 'stats' );

		$this->assertSame( $expected, get_option( Initializer::ONBOARDING_HELD_MODULES_OPTION ) );
	}

	/**
	 * A disconnected site has nothing left for the wizard to restore.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_disconnecting_forgets_the_held_back_modules() {
		Initializer::init();
		update_option( Initializer::ONBOARDING_HELD_MODULES_OPTION, array( 'stats' ), false );

		do_action( 'jetpack_site_disconnected' );

		$this->assertFalse( get_option( Initializer::ONBOARDING_HELD_MODULES_OPTION ) );
	}

	/**
	 * A held-back module that won't switch on stays recorded for a retry, and without the Jetpack plugin so does
	 * one the standalone list doesn't name.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_held_back_modules_that_fail_to_switch_on_are_kept() {
		Initializer::init();
		$available = array( 'stats', 'subscriptions' );
		add_filter(
			'jetpack_get_available_standalone_modules',
			function () use ( &$available ) {
				return $available;
			}
		);
		// Stats refuses: it is gone by the time activate() checks it.
		add_action(
			'jetpack_pre_activate_module',
			function ( $module ) use ( &$available ) {
				$available = 'stats' === $module ? array( 'subscriptions' ) : $available;
			}
		);
		update_option( Initializer::ONBOARDING_HELD_MODULES_OPTION, array( 'stats', 'blaze', 'subscriptions' ), false );

		Initializer::activate_held_modules();

		$this->assertSame( array( 'subscriptions' ), array_values( (array) Jetpack_Options::get_option( 'active_modules', array() ) ) );
		$this->assertSame( array( 'stats', 'blaze' ), get_option( Initializer::ONBOARDING_HELD_MODULES_OPTION ) );
	}

	/**
	 * The restore's own switches are not the user's, so the record stays whole until it is written once at the end.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_restoring_held_back_modules_leaves_the_record_whole_until_done() {
		Initializer::init();
		add_filter(
			'jetpack_get_available_standalone_modules',
			function () {
				return array( 'stats', 'subscriptions' );
			}
		);
		$held = array( 'stats', 'subscriptions' );
		update_option( Initializer::ONBOARDING_HELD_MODULES_OPTION, $held, false );
		$seen = array();
		// After Initializer's own listener, as a request that exits mid-activation would leave it.
		add_action(
			'jetpack_pre_activate_module',
			function () use ( &$seen ) {
				$seen[] = get_option( Initializer::ONBOARDING_HELD_MODULES_OPTION );
			}
		);

		Initializer::activate_held_modules();

		$this->assertSame( array( $held, $held ), $seen );
		$this->assertFalse( get_option( Initializer::ONBOARDING_HELD_MODULES_OPTION ) );
	}

	/**
	 * Data provider for landing on My Jetpack with modules still held back.
	 *
	 * @return array
	 */
	public static function provide_abandoned_wizard_cases() {
		return array(
			'left the wizard unsettled' => array( '', false, true, true ),
			'still in the wizard'       => array( 'onboarding', false, true, false ),
			'settled it'                => array( '', true, true, false ),
			'wizard flag since off'     => array( '', true, false, true ),
			'Jetpack plugin off'        => array( '', false, false, false, false ),
		);
	}

	/**
	 * Leaving the wizard for My Jetpack without settling it counts as a skip.
	 *
	 * @dataProvider provide_abandoned_wizard_cases
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param string $step        The My Jetpack step requested.
	 * @param bool   $settled     Whether this user settled setup.
	 * @param bool   $wizard_flag Whether the wizard's feature flag is on.
	 * @param bool   $restored    Whether the held-back modules are switched on.
	 * @param bool   $jetpack     Whether the Jetpack plugin runs.
	 */
	#[DataProvider( 'provide_abandoned_wizard_cases' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_leaving_the_wizard_unsettled_switches_the_held_back_modules_on( $step, $settled, $wizard_flag, $restored, $jetpack = true ) {
		$user_id = $this->log_in_as_admin();
		$this->connect_owner( $user_id );
		if ( $jetpack ) {
			$this->run_jetpack_plugin();
		}
		if ( $wizard_flag ) {
			$this->enable_wizard_flag();
		}
		add_filter( 'jetpack_offline_mode', '__return_false' );
		add_filter(
			'jetpack_get_available_modules',
			function () {
				return array( 'stats' => '1.0' );
			}
		);
		if ( $settled ) {
			update_user_option( $user_id, Initializer::ONBOARDING_DISMISSED_USER_OPTION, true );
		}
		$_GET['step'] = $step;
		update_option( Initializer::ONBOARDING_HELD_MODULES_OPTION, array( 'stats' ), false );
		// The mock plugin's activation fails its plan check, so watch for the attempt.
		$attempted = array();
		add_action(
			'jetpack_pre_activate_module',
			function ( $module ) use ( &$attempted ) {
				$attempted[] = $module;
			}
		);

		Initializer::maybe_activate_abandoned_held_modules();

		$this->assertSame( $restored ? array( 'stats' ) : array(), $attempted );
		if ( ! $restored ) {
			$this->assertSame( array( 'stats' ), get_option( Initializer::ONBOARDING_HELD_MODULES_OPTION ) );
		}
	}

	/**
	 * The wizard is off by default, flag or no platform.
	 */
	public function test_wizard_is_disabled_by_default() {
		$this->assertFalse( Initializer::is_onboarding_wizard_enabled() );
		$this->assertNull( Initializer::get_onboarding_wizard_state() );
	}

	/**
	 * The wizard never runs on WordPress.com Simple, even with its flag on: the
	 * platform owns the connection and nobody chose to install Jetpack there.
	 *
	 * With the Jetpack plugin running, so only the platform check can say no.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_wizard_is_disabled_on_wpcom_simple() {
		$this->enable_wizard();
		Constants::set_constant( 'IS_WPCOM', true );
		StatusCache::clear();

		$this->assertFalse( Initializer::is_onboarding_wizard_enabled() );
		$this->assertNull( Initializer::get_onboarding_wizard_state() );
	}

	/**
	 * The wizard never runs on WordPress.com Atomic either.
	 *
	 * Note this deliberately differs from is_onboarding_available(), which stays
	 * true on WoA — only the wizard is gated, the existing takeover is untouched.
	 *
	 * With the Jetpack plugin running, so only the platform check can say no.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_wizard_is_disabled_on_woa() {
		$this->enable_wizard();
		Constants::set_constant( 'ATOMIC_SITE_ID', 123 );
		Constants::set_constant( 'ATOMIC_CLIENT_ID', 123 );
		Constants::set_constant( 'WPCOMSH__PLUGIN_FILE', '/tmp/wpcomsh/wpcomsh.php' );
		StatusCache::clear();

		$this->assertFalse( Initializer::is_onboarding_wizard_enabled() );
		$this->assertNull( Initializer::get_onboarding_wizard_state() );
		// The existing onboarding is unaffected by the wizard's gate.
		$this->assertTrue( Initializer::is_onboarding_available() );
	}

	/**
	 * Data provider for the onboarding redirect decision.
	 *
	 * @return array
	 */
	public static function provide_onboarding_redirect_cases() {
		$to_onboarding = array(
			'page' => 'my-jetpack',
			'step' => 'onboarding',
		);
		$to_home       = array( 'page' => 'my-jetpack' );

		return array(
			'available, disconnected, no step: redirect to onboarding' => array( '', false, true, false, $to_onboarding ),
			'available, disconnected, on onboarding: stay' => array( 'onboarding', false, true, false, null ),
			'available, connected, no step: stay'          => array( '', true, true, false, null ),
			'available, connected, on onboarding: redirect home' => array( 'onboarding', true, true, false, $to_home ),
			'unavailable, disconnected, no step: stay'     => array( '', false, false, false, null ),
			'unavailable, disconnected, on onboarding: redirect home' => array( 'onboarding', false, false, false, $to_home ),
			'unavailable, connected, no step: stay'        => array( '', true, false, false, null ),
			'unavailable, connected, on onboarding: redirect home' => array( 'onboarding', true, false, false, $to_home ),
			// The wizard sends the user to WordPress.com and back, so it has to survive connecting.
			'wizard, connected, on onboarding: stay'       => array( 'onboarding', true, true, true, null ),
			'wizard, disconnected, on onboarding: stay'    => array( 'onboarding', false, true, true, null ),
			'wizard, disconnected, no step: redirect to onboarding' => array( '', false, true, true, $to_onboarding ),
			'wizard, connected, no step: stay'             => array( '', true, true, true, null ),
			// Availability still wins: the wizard cannot render where onboarding does not.
			'wizard, connected, unavailable, on onboarding: redirect home' => array( 'onboarding', true, false, true, $to_home ),
		);
	}

	/**
	 * Data provider for the decision once setup has been settled.
	 *
	 * @return array
	 */
	public static function provide_settled_onboarding_cases() {
		return array(
			// The whole point: no more interrupting someone who has been through it.
			'settled, disconnected, no step: stay'       => array( '', false, null ),
			// Asking for it by its own URL still works, so a skip is reversible and a
			// second admin the site-wide flag does not cover can still run it.
			'settled, disconnected, on onboarding: stay' => array( 'onboarding', false, null ),
			// Connecting still ends it, exactly as it does for anyone else.
			'settled, connected, on onboarding: redirect home' => array( 'onboarding', true, array( 'page' => 'my-jetpack' ) ),
		);
	}

	/**
	 * A user who has finished or skipped setup is not sent back into it.
	 *
	 * @dataProvider provide_settled_onboarding_cases
	 *
	 * @param string     $step            The `step` query param.
	 * @param bool       $connection_done Whether the connection setup asks for is in place.
	 * @param array|null $expected        Expected redirect query args, or null to stay.
	 */
	#[DataProvider( 'provide_settled_onboarding_cases' )]
	public function test_settled_onboarding_is_not_offered_again( $step, $connection_done, $expected ) {
		$this->assertSame(
			$expected,
			Initializer::get_onboarding_redirect_args( $step, $connection_done, true, false, true )
		);
	}

	/**
	 * Settling is two facts, and only one of them is site-wide.
	 */
	public function test_completion_is_site_wide_and_skipping_is_not() {
		$this->assertFalse( Initializer::is_onboarding_settled() );

		$user_id = wp_insert_user(
			array(
				'user_login' => 'wizard_skipper',
				'user_pass'  => 'pass',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );
		update_user_option( $user_id, Initializer::ONBOARDING_DISMISSED_USER_OPTION, true );

		$this->assertTrue( Initializer::is_onboarding_settled(), 'the user who skipped is settled' );

		$other_id = wp_insert_user(
			array(
				'user_login' => 'wizard_newcomer',
				'user_pass'  => 'pass',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $other_id );

		$this->assertFalse(
			Initializer::is_onboarding_settled(),
			'one admin skipping must not answer for the next'
		);

		update_option( Initializer::ONBOARDING_COMPLETED_OPTION, true, false );

		$this->assertTrue(
			Initializer::is_onboarding_settled(),
			'finishing it settles the site, not just the person who did it'
		);
	}

	/**
	 * Nothing else gets to talk over the takeover.
	 */
	public function test_notice_channels_are_emptied_on_the_takeover() {
		$channels = array( 'admin_notices', 'all_admin_notices', 'network_admin_notices', 'user_admin_notices' );

		foreach ( $channels as $channel ) {
			add_action( $channel, '__return_true' );
		}

		$_GET['page'] = 'my-jetpack';
		$_GET['step'] = 'onboarding';
		Initializer::silence_onboarding_notices();

		foreach ( $channels as $channel ) {
			$this->assertFalse( has_action( $channel ), "$channel should be empty on the takeover" );
		}
	}

	/**
	 * Any admin page can carry `step=onboarding`, and emptying its notice channels
	 * would drop security and update notices on a screen the takeover never renders.
	 */
	public function test_notices_survive_step_onboarding_on_another_admin_page() {
		$channels = array( 'admin_notices', 'all_admin_notices', 'network_admin_notices', 'user_admin_notices' );

		foreach ( $channels as $channel ) {
			add_action( $channel, '__return_true' );
		}

		$_GET['step'] = 'onboarding';
		Initializer::silence_onboarding_notices();

		foreach ( $channels as $channel ) {
			$this->assertNotFalse( has_action( $channel ), "$channel should survive off My Jetpack" );
		}
	}

	/**
	 * Every other screen keeps its notices, including My Jetpack itself.
	 */
	public function test_notice_channels_are_left_alone_everywhere_else() {
		add_action( 'admin_notices', '__return_true' );

		unset( $_GET['step'] );
		Initializer::silence_onboarding_notices();

		$this->assertNotFalse( has_action( 'admin_notices' ) );
		remove_action( 'admin_notices', '__return_true' );
	}

	/**
	 * JITMs are opted out of by their own filter, not left to the notice sweep,
	 * so they never enqueue their assets in the first place.
	 */
	public function test_jitms_are_hidden_on_the_takeover_only() {
		// The takeover and the dashboard share this screen id, so it cannot decide.
		$screen       = 'jetpack_page_my-jetpack';
		$_GET['page'] = 'my-jetpack';

		$_GET['step'] = 'onboarding';
		$this->assertFalse( Initializer::hide_onboarding_jitms( true, $screen ) );

		unset( $_GET['step'] );
		$this->assertTrue( Initializer::hide_onboarding_jitms( true, $screen ) );

		// A screen that had already opted out stays opted out.
		$_GET['step'] = 'onboarding';
		$this->assertFalse( Initializer::hide_onboarding_jitms( false, $screen ) );
		unset( $_GET['step'] );
		$this->assertFalse( Initializer::hide_onboarding_jitms( false, $screen ) );
	}

	/**
	 * The full-screen class is appended, not glued onto whatever came before it.
	 */
	public function test_the_full_screen_body_class_survives_an_earlier_filter() {
		$this->assertSame(
			'wp-admin jetpack-admin-full-screen',
			Initializer::add_onboarding_admin_body_class( 'wp-admin' )
		);
	}

	/**
	 * The redirect decision is correct for every combination of step,
	 * connection state, and onboarding availability.
	 *
	 * @dataProvider provide_onboarding_redirect_cases
	 *
	 * @param string     $step                 The `step` query param.
	 * @param bool       $connection_done      Whether the connection setup asks for is in place.
	 * @param bool       $onboarding_available Whether onboarding is available on this site.
	 * @param bool       $wizard_enabled       Whether the takeover renders the wizard.
	 * @param array|null $expected             Expected redirect query args, or null to stay.
	 */
	#[DataProvider( 'provide_onboarding_redirect_cases' )]
	public function test_get_onboarding_redirect_args( $step, $connection_done, $onboarding_available, $wizard_enabled, $expected ) {
		$this->assertSame( $expected, Initializer::get_onboarding_redirect_args( $step, $connection_done, $onboarding_available, $wizard_enabled ) );

		if ( ! $wizard_enabled ) {
			// Omitting the argument has to decide exactly as passing it false does,
			// so every existing caller keeps its behaviour.
			$this->assertSame( $expected, Initializer::get_onboarding_redirect_args( $step, $connection_done, $onboarding_available ) );
		}
	}

	/**
	 * The admin page renders the onboarding container when onboarding is requested and available.
	 */
	public function test_admin_page_renders_the_onboarding_container_when_available() {
		$_GET['page'] = 'my-jetpack';
		$_GET['step'] = 'onboarding';

		ob_start();
		Initializer::admin_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'id="my-jetpack-container"', $output );
	}

	/**
	 * The admin page never renders the onboarding container on WordPress.com Simple sites,
	 * even when the redirect did not run.
	 */
	public function test_admin_page_does_not_render_the_onboarding_container_on_wpcom_simple() {
		Constants::set_constant( 'IS_WPCOM', true );
		$_GET['page'] = 'my-jetpack';
		$_GET['step'] = 'onboarding';

		ob_start();
		Initializer::admin_page();
		$output = ob_get_clean();

		$this->assertStringNotContainsString( 'my-jetpack-container', $output );
	}

	/**
	 * A disconnected site with no step is funneled into onboarding by admin_init().
	 *
	 * Calls admin_init() itself (not the extracted helper) so the call-site
	 * wiring is covered: the argument order passed to
	 * get_onboarding_redirect_args() and the redirect performed on its result.
	 *
	 * Runs in a separate process. admin_init() makes a real is_connected() call,
	 * which registers Connection_Manager's memo-invalidation hooks once per
	 * process and sets a process-wide "added" flag. WorDBless teardown restores
	 * the hook table but cannot reset that private flag, so a later test in the
	 * same process would find the flag set but the hooks gone and never
	 * reinstall them, leaving its own token writes unable to clear the connection
	 * memo. Isolation keeps that mutation out of the shared process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_admin_init_redirects_disconnected_site_to_onboarding() {
		$this->log_in_as_admin();

		$location = $this->capture_onboarding_redirect();

		$this->assertNotNull( $location, 'Expected a redirect.' );
		$this->assertStringContainsString( 'page=my-jetpack', $location );
		$this->assertStringContainsString( 'step=onboarding', $location );
	}

	/**
	 * A connected user stays on the onboarding page when the wizard is enabled,
	 * because connecting happens halfway through it: they authorize on
	 * WordPress.com and are sent back here to finish.
	 *
	 * Separate process for the same reason as the tests around it: admin_init()'s
	 * real is_connected() call leaks Connection_Manager's invalidation-hook
	 * registration flag across tests in a shared process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_admin_init_keeps_a_connected_user_on_the_wizard() {
		$user_id = $this->log_in_as_admin();
		$this->connect_owner( $user_id );
		$this->enable_wizard();
		$_GET['step'] = 'onboarding';

		$this->assertNull( $this->capture_onboarding_redirect() );
	}

	/**
	 * With the wizard off, the same connected user is still sent home: the flag
	 * is the only thing that changes this decision.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_admin_init_still_redirects_a_connected_user_home_without_the_wizard() {
		$user_id = $this->log_in_as_admin();
		$this->connect_owner( $user_id );
		$_GET['step'] = 'onboarding';

		$location = $this->capture_onboarding_redirect();

		$this->assertNotNull( $location );
		$this->assertStringContainsString( 'page=my-jetpack', $location );
		$this->assertStringNotContainsString( 'step=onboarding', $location );
	}

	/**
	 * An onboarding request on a WordPress.com Simple site is redirected home
	 * by admin_init() instead of letting the onboarding screen load.
	 *
	 * Separate process for the same reason as the disconnected test above:
	 * admin_init()'s real is_connected() call leaks Connection_Manager's
	 * invalidation-hook registration flag across tests in a shared process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_admin_init_redirects_onboarding_request_home_on_wpcom_simple() {
		$this->log_in_as_admin();
		Constants::set_constant( 'IS_WPCOM', true );
		$_GET['step'] = 'onboarding';

		$location = $this->capture_onboarding_redirect();

		$this->assertNotNull( $location, 'Expected a redirect away from onboarding.' );
		$this->assertStringContainsString( 'page=my-jetpack', $location );
		$this->assertStringNotContainsString( 'step=onboarding', $location );
	}

	/**
	 * A user who cannot connect the site is left on the dashboard instead of onboarding.
	 *
	 * Onboarding's only action is the register endpoint, which answers anyone without
	 * `jetpack_connect` with a 403 — so sending them there would be a dead end.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_admin_init_keeps_a_user_who_cannot_connect_off_onboarding() {
		$this->log_in_as_editor();

		$this->assertFalse( current_user_can( 'jetpack_connect' ) );
		$this->assertNull( $this->capture_onboarding_redirect() );
	}

	/**
	 * A user who cannot connect is sent back to the dashboard if they ask for onboarding.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_admin_init_bounces_a_user_who_cannot_connect_off_an_onboarding_request() {
		$this->log_in_as_editor();
		$_GET['step'] = 'onboarding';

		$location = $this->capture_onboarding_redirect();

		$this->assertNotNull( $location, 'Expected a redirect away from onboarding.' );
		$this->assertStringContainsString( 'page=my-jetpack', $location );
		$this->assertStringNotContainsString( 'step=onboarding', $location );
	}

	/**
	 * The route that settles setup answers only where the wizard runs.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_the_settle_route_answers_only_with_the_wizard() {
		$this->log_in_as_admin();

		$this->assertArrayHasKey( '/my-jetpack/v1/site/onboarding/settled', $this->capture_rest_routes() );
		$this->assertFalse( REST_Onboarding::permissions_callback() );

		$this->enable_wizard();

		$this->assertTrue( REST_Onboarding::permissions_callback() );
	}

	/**
	 * Register My Jetpack's REST routes against a fresh server and return them.
	 *
	 * @return array The registered routes, keyed by path.
	 */
	private function capture_rest_routes() {
		$register = array( Initializer::class, 'register_rest_endpoints' );
		// A fresh server, and through the action: core warns about routes registered
		// anywhere else, and the warning fails the run.
		$GLOBALS['wp_rest_server'] = null;
		add_action( 'rest_api_init', $register );
		$routes = rest_get_server()->get_routes();
		remove_action( 'rest_api_init', $register );

		return $routes;
	}

	/**
	 * The redirect runs from My Jetpack's own page load and from nowhere else.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_the_redirect_runs_from_the_my_jetpack_page_load_only() {
		$this->boot_my_jetpack();
		$admin_init = array( Initializer::class, 'admin_init' );

		$this->assertNotFalse( has_action( 'load-jetpack_page_my-jetpack', $admin_init ) );
		$this->assertNotFalse( has_action( 'load-admin_page_my-jetpack', $admin_init ) );
		$this->assertFalse(
			has_action( 'admin_init', array( Initializer::class, 'maybe_redirect_to_onboarding' ) ),
			'A global hook would have to rebuild what the page load already answers.'
		);
	}

	/**
	 * The Jetpack plugin's own pages are left to finish what they started.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_no_jetpack_plugin_screen_reaches_the_takeover() {
		$this->boot_my_jetpack();

		$this->assertFalse( has_action( 'load-toplevel_page_jetpack', array( Initializer::class, 'admin_init' ) ) );
		$this->assertFalse( has_action( 'load-toplevel_page_jetpack', array( Initializer::class, 'maybe_redirect_to_onboarding' ) ) );
	}

	/**
	 * The My Jetpack page is never registered in network admin, so nothing there can
	 * reach the page load the redirect runs from.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_the_my_jetpack_menu_item_is_registered_for_a_single_site_only() {
		$this->boot_my_jetpack();
		$add_menu_item = array( Initializer::class, 'add_my_jetpack_menu_item' );

		$this->assertNotFalse( has_action( 'admin_menu', $add_menu_item ) );
		$this->assertFalse( has_action( 'network_admin_menu', $add_menu_item ) );
	}

	/**
	 * A record left behind by a wizard run must not suppress the single screen's redirect.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_a_settled_record_does_not_suppress_the_redirect_without_the_wizard() {
		$this->log_in_as_admin();
		update_option( Initializer::ONBOARDING_COMPLETED_OPTION, true, false );

		$this->assertTrue( Initializer::is_onboarding_settled() );
		$this->assertFalse( Initializer::is_onboarding_wizard_enabled() );

		$location = $this->capture_onboarding_redirect();

		$this->assertNotNull( $location, 'Expected the flag-off redirect to run regardless.' );
		$this->assertStringContainsString( 'step=onboarding', $location );
	}

	/**
	 * Run My Jetpack's startup and the menu registration it hooks, as a request would.
	 */
	private function boot_my_jetpack() {
		add_filter( 'jetpack_offline_mode', '__return_false' );
		$GLOBALS['menu']             = array();
		$GLOBALS['submenu']          = array();
		$GLOBALS['admin_page_hooks'] = array();

		Initializer::init();
		do_action( 'admin_menu' );
	}

	/**
	 * My Jetpack's own arguments must not call off the redirect.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_admin_init_still_redirects_my_jetpack_carrying_other_args() {
		$this->log_in_as_admin();
		$_GET['page']                 = 'my-jetpack';
		$_GET['showCouponRedemption'] = '1';

		$location = $this->capture_onboarding_redirect();

		$this->assertNotNull( $location, 'Expected My Jetpack to stay exempt.' );
		$this->assertStringContainsString( 'step=onboarding', $location );
	}

	/**
	 * A site only a standalone plugin has registered still gets the wizard.
	 *
	 * The gate reads `unique_registrations`, which the Jetpack plugin alone writes, so the
	 * blog ID Boost, Protect or Social left behind is not Jetpack history.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_the_wizard_runs_for_a_standalone_plugin_user() {
		$this->enable_wizard();
		// A blog ID with no token: registered by a standalone plugin, not connected now.
		Jetpack_Options::update_option( 'id', 1234 );
		( new Connection_Manager() )->reset_connection_status();

		$this->assertTrue( Initializer::has_never_registered_jetpack() );
		$this->assertTrue( Initializer::is_onboarding_wizard_enabled() );
		$this->assertNotNull( Initializer::get_onboarding_wizard_state() );
	}

	/**
	 * Data provider for the held-back record, as the wizard receives it.
	 *
	 * @return array
	 */
	public static function provide_held_module_records() {
		return array(
			'recorded'      => array( array( 'stats', 'blaze' ), array( 'stats', 'blaze' ) ),
			'none recorded' => array( null, array() ),
			'not a list'    => array( 'stats', array() ),
		);
	}

	/**
	 * The wizard learns which defaults were held back, so it can keep them as the user saw them.
	 *
	 * @dataProvider provide_held_module_records
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param mixed    $record   The stored record, or null for none.
	 * @param string[] $expected What the wizard is given.
	 */
	#[DataProvider( 'provide_held_module_records' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_the_wizard_state_lists_the_held_back_modules( $record, $expected ) {
		$this->enable_wizard();
		if ( null !== $record ) {
			update_option( Initializer::ONBOARDING_HELD_MODULES_OPTION, $record, false );
		}

		$this->assertSame( $expected, Initializer::get_onboarding_wizard_state()['heldModules'] );
	}

	/**
	 * The run is stored per site and per user, so two admins sharing a browser tab,
	 * or two subdirectory sites on one domain, never resume each other's.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_the_wizard_scopes_its_run_to_the_user() {
		$this->enable_wizard();
		$this->log_in_as_admin();
		$scope = Initializer::get_onboarding_wizard_state()['runScope'];

		$this->assertMatchesRegularExpression( '/^[0-9a-f]{12}$/', $scope );
		$this->assertSame( $scope, Initializer::get_onboarding_wizard_state()['runScope'] );

		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'second_admin',
					'user_pass'  => 'pass',
					'role'       => 'administrator',
				)
			)
		);
		$this->assertNotSame( $scope, Initializer::get_onboarding_wizard_state()['runScope'] );
	}

	/**
	 * A site the Jetpack plugin has registered before does not get the wizard.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_a_previous_jetpack_registration_closes_the_wizard() {
		$this->enable_wizard();
		Jetpack_Options::update_option( 'unique_registrations', 2 );

		$this->assertFalse( Initializer::has_never_registered_jetpack() );
		$this->assertFalse( Initializer::is_onboarding_wizard_enabled() );
		$this->assertNull( Initializer::get_onboarding_wizard_state() );
	}

	/**
	 * Connecting mid-run does not close the wizard on the user doing it.
	 *
	 * The wizard registers the site at its first step, and registration is where the
	 * Jetpack plugin counts it. Without the connected site exempting itself, the trip back
	 * from WordPress.com would land on the plain connection screen instead of step two.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_connecting_mid_run_does_not_close_the_wizard() {
		$user_id = $this->log_in_as_admin();
		$this->enable_wizard();
		$this->connect_owner( $user_id );
		Jetpack_Options::update_option( 'unique_registrations', 1 );

		$this->assertFalse( Initializer::has_never_registered_jetpack() );
		$this->assertTrue( Initializer::is_onboarding_wizard_enabled() );
		$this->assertNotNull( Initializer::get_onboarding_wizard_state() );
	}

	/**
	 * A site-only connection is not a finished setup, so the user is sent back into it.
	 *
	 * Leaving at the WordPress.com stage registers the site and connects nobody, which
	 * `is_connected()` reports as connected for good.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_admin_init_sends_a_site_only_connection_back_into_setup() {
		$this->log_in_as_admin();
		$this->enable_wizard();
		$this->connect_site_only();

		$this->assertTrue( ( new Connection_Manager() )->is_connected() );
		$this->assertFalse( ( new Connection_Manager() )->has_connected_owner() );

		$location = $this->capture_onboarding_redirect();

		$this->assertNotNull( $location, 'Expected a redirect back into setup.' );
		$this->assertStringContainsString( 'step=onboarding', $location );
	}

	/**
	 * Data provider for a skip recorded before and after the site connection.
	 *
	 * @return array
	 */
	public static function provide_skip_connection_cases() {
		return array(
			'not connected: back into setup' => array( false, true ),
			'site-only: stays on My Jetpack' => array( true, false ),
		);
	}

	/**
	 * A skip opens My Jetpack only once the terms are accepted and the site is connected.
	 *
	 * @dataProvider provide_skip_connection_cases
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param bool $site_connected  Whether the site is registered.
	 * @param bool $expect_redirect Whether the user is sent back into setup.
	 */
	#[DataProvider( 'provide_skip_connection_cases' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_a_skip_needs_the_site_connection( $site_connected, $expect_redirect ) {
		$user_id = $this->log_in_as_admin();
		$this->enable_wizard();
		if ( $site_connected ) {
			$this->connect_site_only();
		}
		update_user_option( $user_id, Initializer::ONBOARDING_DISMISSED_USER_OPTION, true );

		$location = $this->capture_onboarding_redirect();

		if ( $expect_redirect ) {
			$this->assertNotNull( $location, 'Expected a redirect back into setup.' );
			$this->assertStringContainsString( 'step=onboarding', $location );
		} else {
			$this->assertNull( $location );
		}
	}

	/**
	 * With the wizard off, the same site-only connection is left where it is.
	 *
	 * The single screen's one control registers a site that is already registered, and it
	 * hides the admin menu, the toolbar and the footer, so arriving there is a dead end.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_admin_init_leaves_a_site_only_connection_alone_without_the_wizard() {
		$this->log_in_as_admin();
		$this->connect_site_only();

		$this->assertFalse( Initializer::is_onboarding_wizard_enabled() );
		$this->assertTrue( ( new Connection_Manager() )->is_connected() );
		$this->assertFalse( ( new Connection_Manager() )->has_connected_owner() );

		$this->assertNull( $this->capture_onboarding_redirect() );
	}

	/**
	 * An onboarding request on that site is sent home, so nobody stays stranded on it.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_admin_init_bounces_a_site_only_connection_out_of_setup_without_the_wizard() {
		$this->log_in_as_admin();
		$this->connect_site_only();
		$_GET['step'] = 'onboarding';

		$location = $this->capture_onboarding_redirect();

		$this->assertNotNull( $location, 'Expected a redirect out of setup.' );
		$this->assertStringContainsString( 'page=my-jetpack', $location );
		$this->assertStringNotContainsString( 'step=onboarding', $location );
	}

	/**
	 * A connection whose owner was removed is left alone too, with the wizard off.
	 *
	 * The owner resolves through `get_userdata()`, so deleting that user makes a fully
	 * connected site answer no, on any host and not just the Atomic one the wizard's
	 * gate describes.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_admin_init_leaves_a_connection_without_an_owner_alone_without_the_wizard() {
		$this->log_in_as_admin();
		// Reporting the missing owner is a request to WordPress.com.
		$this->block_http();
		$removed_id = 4242;
		Jetpack_Options::update_option( 'id', 1234 );
		Jetpack_Options::update_option( 'blog_token', 'asdasd.123123' );
		Jetpack_Options::update_option( 'master_user', $removed_id );
		Jetpack_Options::update_option( 'user_tokens', array( $removed_id => "honey.badger.$removed_id" ) );
		( new Connection_Manager() )->reset_connection_status();

		$this->assertFalse( get_userdata( $removed_id ) );
		$this->assertTrue( ( new Connection_Manager() )->is_connected() );
		$this->assertFalse( ( new Connection_Manager() )->has_connected_owner() );

		$this->assertNull( $this->capture_onboarding_redirect() );
	}

	/**
	 * Run Initializer::admin_init() and capture the redirect it attempts.
	 *
	 * The wp_redirect filter throws so the exit() that follows the redirect
	 * call never runs; the location is captured before the throw.
	 *
	 * @param callable|null $trigger What reaches admin_init(), for callers testing a route into it.
	 *                               Defaults to calling it directly.
	 * @return string|null The redirect location, or null when no redirect happened.
	 */
	private function capture_onboarding_redirect( ?callable $trigger = null ) {
		$location = null;
		$capture  =
			/** @return never */
			function ( $redirect_location ) use ( &$location ) {
				$location = $redirect_location;
				throw new \Exception( 'Intercepted redirect to skip exit().' );
			};
		$trigger  = $trigger === null ? array( Initializer::class, 'maybe_redirect_to_onboarding' ) : $trigger;

		add_filter( 'wp_redirect', $capture );
		try {
			$trigger();
		} catch ( \Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Expected: thrown by the capture filter above.
		} finally {
			remove_filter( 'wp_redirect', $capture );
		}

		return $location;
	}

	/**
	 * The AI card keeps its legacy action without a compatible Jetpack plugin.
	 */
	public function test_my_jetpack_flags_hide_the_ai_module_toggle_without_compatible_jetpack() {
		$this->assertFalse( Initializer::get_my_jetpack_flags()['showAiModuleToggle'] );
	}

	public function test_modules_to_features_defaults_on() {
		Initializer::register_feature_flags();
		try {
			$this->assertTrue( Feature_Flags::is_enabled( Initializer::MODULES_TO_FEATURES_FLAG ) );
		} finally {
			Feature_Flags::reset();
		}
	}

	/**
	 * Standalone plugins run no Jetpack bootstrap, so My Jetpack must list the admin shell flag on every request.
	 */
	public function test_register_feature_flags_registers_the_admin_shell_flag() {
		// An earlier admin menu test may have registered it through Admin_Menu.
		Feature_Flags::reset();
		Initializer::register_feature_flags();
		try {
			$this->assertNotNull( Feature_Flags::get( Admin_Shell::FLAG ) );
		} finally {
			Feature_Flags::reset();
		}
	}

	/**
	 * Overview v1 shows only with its flag on.
	 */
	public function test_my_jetpack_flags_show_overview_v1_only_when_the_flag_is_on() {
		Initializer::register_feature_flags();
		$this->assertFalse( Initializer::get_my_jetpack_flags()['overviewV1'] );

		add_filter( 'jetpack_feature_flag_enabled_' . Initializer::OVERVIEW_V1_FLAG, '__return_true' );
		try {
			$this->assertTrue( Initializer::get_my_jetpack_flags()['overviewV1'] );
		} finally {
			remove_filter( 'jetpack_feature_flag_enabled_' . Initializer::OVERVIEW_V1_FLAG, '__return_true' );
			Feature_Flags::reset();
		}
	}

	/**
	 * The blog posts route exists only with Overview v1's flag on.
	 */
	public function test_blog_posts_route_registers_only_when_overview_v1_is_on() {
		Initializer::register_feature_flags();
		$this->assertArrayNotHasKey( '/my-jetpack/v1/blog-posts', $this->capture_rest_routes() );

		add_filter( 'jetpack_feature_flag_enabled_' . Initializer::OVERVIEW_V1_FLAG, '__return_true' );
		try {
			$this->assertArrayHasKey( '/my-jetpack/v1/blog-posts', $this->capture_rest_routes() );
		} finally {
			remove_filter( 'jetpack_feature_flag_enabled_' . Initializer::OVERVIEW_V1_FLAG, '__return_true' );
			Feature_Flags::reset();
		}
	}

	/**
	 * Header controls default on, allow rollback, and respect My Jetpack's exclusions.
	 */
	public function test_header_controls_default_on_with_false_override_and_exclusions() {
		Initializer::register_feature_flags();

		try {
			$this->assertTrue( Initializer::get_my_jetpack_flags()['headerControls'] );
			add_filter( 'jetpack_feature_flag_enabled_' . Initializer::HEADER_CONTROLS_FLAG, '__return_false' );
			$this->assertFalse( Initializer::get_my_jetpack_flags()['headerControls'] );
			remove_filter( 'jetpack_feature_flag_enabled_' . Initializer::HEADER_CONTROLS_FLAG, '__return_false' );

			wp_set_current_user(
				wp_insert_user(
					array(
						'user_login' => 'header-controls-admin',
						'user_pass'  => 'password',
						'role'       => 'administrator',
					)
				)
			);
			add_filter( 'jetpack_offline_mode', '__return_true' );
			StatusCache::clear();
			$this->assertTrue( Initializer::should_initialize() );
			$this->assertFalse( Initializer::get_my_jetpack_flags()['headerControls'] );
			remove_filter( 'jetpack_offline_mode', '__return_true' );
			StatusCache::clear();

			add_filter( 'jetpack_my_jetpack_should_initialize', '__return_false' );
			$this->assertFalse( Initializer::get_my_jetpack_flags()['headerControls'] );
		} finally {
			remove_filter( 'jetpack_offline_mode', '__return_true' );
			remove_filter( 'jetpack_my_jetpack_should_initialize', '__return_false' );
			remove_filter( 'jetpack_feature_flag_enabled_' . Initializer::HEADER_CONTROLS_FLAG, '__return_false' );
			Feature_Flags::reset();
		}
	}

	/**
	 * Page flags use their registered defaults and honor specific overrides.
	 *
	 * @dataProvider page_feature_flags
	 * @param string $key     The page's name for the flag.
	 * @param string $flag    The registered flag.
	 * @param bool   $default The registered default.
	 */
	#[DataProvider( 'page_feature_flags' )]
	public function test_my_jetpack_flags_use_defaults_and_honor_overrides( $key, $flag, $default ) {
		Initializer::register_feature_flags();
		$this->assertSame( $default, Initializer::get_my_jetpack_flags()[ $key ] );

		$override = $default ? '__return_false' : '__return_true';
		add_filter( 'jetpack_feature_flag_enabled_' . $flag, $override );
		try {
			$this->assertSame( ! $default, Initializer::get_my_jetpack_flags()[ $key ] );
		} finally {
			remove_filter( 'jetpack_feature_flag_enabled_' . $flag, $override );
			Feature_Flags::reset();
		}
	}

	/**
	 * The flags the page reads, by the name it reads them under.
	 *
	 * @return array<string, array{string, string, bool}>
	 */
	public static function page_feature_flags() {
		return array(
			'overview v1'     => array( 'overviewV1', Initializer::OVERVIEW_V1_FLAG, false ),
			'account connect' => array( 'accountConnect', Initializer::ACCOUNT_CONNECT_FLAG, true ),
		);
	}

	/**
	 * No coupon, no coupon screen.
	 */
	public function test_partner_coupon_screen_is_null_without_a_coupon() {
		$this->log_in_as_admin();
		$this->pretend_jetpack_plugin_is_active();

		$this->assertNull( Initializer::get_partner_coupon_screen() );
	}

	/**
	 * An unregistered site with a coupon gets the screen, with the Jetpack plugin's images.
	 */
	public function test_partner_coupon_screen_shows_while_no_owner_is_connected() {
		$this->log_in_as_admin();
		$this->pretend_jetpack_plugin_is_active();
		$this->set_up_partner_coupon();

		$screen = Initializer::get_partner_coupon_screen();

		$this->assertIsArray( $screen );
		$this->assertSame( 'JPTST_JPTA_abc123', $screen['coupon']['coupon_code'] );
		$this->assertSame( plugins_url( '', WP_PLUGIN_DIR . '/jetpack/jetpack.php' ), $screen['assetBaseUrl'] );
	}

	/**
	 * A blog token without a connected owner still gets the screen (the gate is has_connected_owner()).
	 */
	public function test_partner_coupon_screen_shows_with_a_blog_token_but_no_owner() {
		$this->log_in_as_admin();
		$this->pretend_jetpack_plugin_is_active();
		$this->set_up_partner_coupon();
		Jetpack_Options::update_option( 'id', 1234 );
		Jetpack_Options::update_option( 'blog_token', 'asdasd.123123' );
		( new Connection_Manager() )->reset_connection_status();

		$this->assertNotNull( Initializer::get_partner_coupon_screen() );
	}

	/**
	 * A connected owner only sees the screen when a link asks for it.
	 */
	public function test_partner_coupon_screen_is_null_for_a_connected_owner_without_the_param() {
		$this->connect_owner( $this->log_in_as_admin() );
		$this->pretend_jetpack_plugin_is_active();
		$this->set_up_partner_coupon();

		$this->assertNull( Initializer::get_partner_coupon_screen() );
	}

	/**
	 * The JITM and partner links carry showCouponRedemption for connected owners.
	 */
	public function test_partner_coupon_screen_shows_for_a_connected_owner_with_the_param() {
		$this->connect_owner( $this->log_in_as_admin() );
		$this->pretend_jetpack_plugin_is_active();
		$this->set_up_partner_coupon();
		$_GET['showCouponRedemption'] = '1';

		$this->assertNotNull( Initializer::get_partner_coupon_screen() );
	}

	/**
	 * Only administrators can redeem.
	 */
	public function test_partner_coupon_screen_is_null_for_non_admins() {
		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'coupon_editor',
					'user_pass'  => 'pass',
					'role'       => 'editor',
				)
			)
		);
		$this->pretend_jetpack_plugin_is_active();
		$this->set_up_partner_coupon();

		$this->assertNull( Initializer::get_partner_coupon_screen() );
	}

	/**
	 * Where My Jetpack is off (WoA non-classic, VIP, host filters) the coupon screen is dropped.
	 */
	public function test_partner_coupon_screen_is_null_where_my_jetpack_is_off() {
		$this->log_in_as_admin();
		$this->pretend_jetpack_plugin_is_active();
		$this->set_up_partner_coupon();
		add_filter( 'jetpack_my_jetpack_should_initialize', '__return_false' );

		$this->assertNull( Initializer::get_partner_coupon_screen() );
	}

	/**
	 * Offline sites never show the coupon screen.
	 */
	public function test_partner_coupon_screen_is_null_offline() {
		$this->log_in_as_admin();
		$this->pretend_jetpack_plugin_is_active();
		$this->set_up_partner_coupon();
		add_filter( 'jetpack_offline_mode', '__return_true' );
		StatusCache::clear();

		$this->assertNull( Initializer::get_partner_coupon_screen() );
	}

	/**
	 * Without the Jetpack plugin there are no coupon images to show.
	 *
	 * Separate process: the mock Jetpack plugin other tests activate defines the constant for real.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_partner_coupon_screen_is_null_without_the_jetpack_plugin() {
		$this->log_in_as_admin();
		$this->set_up_partner_coupon();

		$this->assertFalse( defined( 'JETPACK__PLUGIN_FILE' ) );
		$this->assertNull( Initializer::get_partner_coupon_screen() );
	}

	/**
	 * The coupon's connect screen replaces onboarding.
	 */
	public function test_onboarding_yields_to_the_partner_coupon_screen() {
		$this->log_in_as_admin();
		$this->pretend_jetpack_plugin_is_active();
		$this->set_up_partner_coupon();

		$this->assertFalse( Initializer::is_onboarding_available() );
	}

	/**
	 * An unregistered coupon site stays on My Jetpack instead of going to onboarding.
	 *
	 * Separate process for the same reason as the other admin_init() tests.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_admin_init_keeps_an_unconnected_coupon_site_off_onboarding() {
		$this->log_in_as_admin();
		$this->pretend_jetpack_plugin_is_active();
		$this->set_up_partner_coupon();
		$this->block_http();

		$this->assertNull( $this->capture_onboarding_redirect() );
	}

	/**
	 * The showCouponRedemption param no longer bounces to the legacy dashboard.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_admin_init_no_longer_bounces_coupon_redemption_to_page_jetpack() {
		$this->connect_owner( $this->log_in_as_admin() );
		$this->pretend_jetpack_plugin_is_active();
		$this->set_up_partner_coupon();
		$this->block_http();
		$_GET['showCouponRedemption'] = '1';

		$this->assertNull( $this->capture_onboarding_redirect() );
	}

	/**
	 * Load the Jetpack plugin mock from the requested installation directory.
	 *
	 * @param string $directory Plugin directory name.
	 */
	private function load_jetpack_mock( $directory = 'jetpack' ) {
		$plugin_dir = WP_PLUGIN_DIR . '/' . $directory;
		if ( ! is_dir( $plugin_dir ) ) {
			mkdir( $plugin_dir, 0777, true );
			$this->jetpack_mock_directory = $plugin_dir;
		}
		copy( __DIR__ . '/assets/jetpack-mock-plugin.txt', $plugin_dir . '/jetpack.php' );
		require_once $plugin_dir . '/jetpack.php';
		wp_cache_delete( 'plugins', 'plugins' );
		add_filter(
			'all_plugins',
			static function ( $plugins ) use ( $directory ) {
				return array_intersect_key( $plugins, array( $directory . '/jetpack.php' => true ) );
			}
		);
		update_option( 'active_plugins', array( $directory . '/jetpack.php' ) );
	}

	/**
	 * Log in as a fresh administrator.
	 *
	 * @return int The user ID.
	 */
	private function log_in_as_admin() {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'coupon_admin',
				'user_pass'  => 'pass',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * Log in as a fresh editor, who has the page's capability but not the connection's.
	 *
	 * @return int The user ID.
	 */
	private function log_in_as_editor() {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'my_jetpack_editor',
				'user_pass'  => 'pass',
				'role'       => 'editor',
			)
		);
		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * Pretend the Jetpack plugin is active, which is what supplies the coupon's images.
	 */
	private function pretend_jetpack_plugin_is_active() {
		Constants::set_constant( 'JETPACK__PLUGIN_FILE', WP_PLUGIN_DIR . '/jetpack/jetpack.php' );
	}

	/**
	 * Store a coupon that Partner_Coupon::get_coupon() accepts.
	 */
	private function set_up_partner_coupon() {
		add_filter(
			'jetpack_partner_coupon_supported_partners',
			static function () {
				return array(
					'JPTST' => array(
						'name' => 'Jetpack Test Partner',
						'logo' => array(
							'src'    => '/images/ionos-logo.jpg',
							'width'  => 119,
							'height' => 32,
						),
					),
				);
			}
		);
		add_filter(
			'jetpack_partner_coupon_supported_presets',
			static function () {
				return array( 'JPTA' => 'jetpack_backup_daily' );
			}
		);
		add_filter(
			'jetpack_partner_coupon_products',
			static function () {
				return array(
					array(
						'title'       => 'Jetpack Backup',
						'slug'        => 'jetpack_backup_daily',
						'description' => 'Backups.',
						'features'    => array( 'Daily backups' ),
					),
				);
			}
		);
		Jetpack_Options::update_option( Partner_Coupon::$coupon_option, 'JPTST_JPTA_abc123' );
	}

	/**
	 * Register the site and connect nobody: the state leaving setup early produces.
	 */
	private function connect_site_only() {
		Jetpack_Options::update_option( 'id', 1234 );
		Jetpack_Options::update_option( 'blog_token', 'asdasd.123123' );
		( new Connection_Manager() )->reset_connection_status();
	}

	/**
	 * Register the site and connect the given user as its owner.
	 *
	 * @param int $user_id The owner.
	 */
	private function connect_owner( $user_id ) {
		Jetpack_Options::update_option( 'id', 1234 );
		Jetpack_Options::update_option( 'blog_token', 'asdasd.123123' );
		Jetpack_Options::update_option( 'master_user', $user_id );
		Jetpack_Options::update_option( 'user_tokens', array( $user_id => "honey.badger.$user_id" ) );
		( new Connection_Manager() )->reset_connection_status();
	}

	/**
	 * Fail every HTTP request fast.
	 */
	private function block_http() {
		add_filter(
			'pre_http_request',
			static function () {
				return new \WP_Error( 'http_blocked', 'Blocked in tests.' );
			}
		);
	}
}
