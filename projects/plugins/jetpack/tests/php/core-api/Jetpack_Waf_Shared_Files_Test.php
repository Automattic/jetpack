<?php

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Modules;
use Automattic\Jetpack\Protect\Sections\Firewall;
use Automattic\Jetpack\Protect\Settings as Protect_Settings;
use Automattic\Jetpack\Waf\REST_Controller as Waf_REST_Controller;
use Automattic\Jetpack\Waf\Waf_Constants;
use Automattic\Jetpack\Waf\Waf_Exception;
use Automattic\Jetpack\Waf\Waf_Initializer;
use Automattic\Jetpack\Waf\Waf_Multisite;
use Automattic\Jetpack\Waf\Waf_Rules_Manager;
use Automattic\Jetpack\Waf\Waf_Runner;
use Automattic\Jetpack\Waf\Waf_Self_Check;
use Automattic\Jetpack\Waf\Waf_Standalone_Bootstrap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once JETPACK__PLUGIN_DIR . 'class.json-api.php';
require_once JETPACK__PLUGIN_DIR . 'class.json-api-endpoints.php';
require_once JETPACK__PLUGIN_DIR . 'json-endpoints/jetpack/class.jetpack-json-api-endpoint.php';
require_once JETPACK__PLUGIN_DIR . 'json-endpoints/jetpack/class.wpcom-json-api-get-option-endpoint.php';
require_once JETPACK__PLUGIN_DIR . 'json-endpoints/jetpack/class.wpcom-json-api-update-option-endpoint.php';

/**
 * The firewall files that every site on a network shares. Needs a real multisite.
 *
 * @covers \Automattic\Jetpack\Waf\REST_Controller
 * @covers \Automattic\Jetpack\Waf\Waf_Rules_Manager
 */
#[CoversClass( Waf_REST_Controller::class )]
#[CoversClass( Waf_Rules_Manager::class )]
class Jetpack_Waf_Shared_Files_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	const FILES = array( 'rules/rules.php', 'rules/allow-ip.php', 'rules/block-ip.php', 'rules/automatic-rules.php', 'bootstrap.php', 'self-check-token' );

	/**
	 * A site other than the main site.
	 *
	 * @var int
	 */
	private $site_id;

	/**
	 * The rules API's status code and body.
	 *
	 * @var array
	 */
	private $rules_response;

	/**
	 * URLs requested.
	 *
	 * @var string[]
	 */
	private $requests = array();

	public function set_up() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs multisite.' );
		}
		parent::set_up();

		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		$this->rules_response = array( 200, '{"data":"<?php\n\/\/ New.\n"}' );
		add_filter( 'pre_http_request', array( $this, 'answer_request' ), 10, 3 );
		if ( ! defined( 'WPCOM_JSON_API__BASE' ) ) {
			define( 'WPCOM_JSON_API__BASE', 'public-api.wordpress.com/rest/v1' );
		}

		Waf_Constants::define_waf_directory();
		Waf_Constants::define_entrypoint();
		wp_mkdir_p( dirname( Waf_Runner::get_waf_file_path( 'rules/rules.php' ) ) );
		foreach ( self::FILES as $name ) {
			$this->write_file( $name, 'self-check-token' === $name ? null : "<?php\n// Original.\n" );
		}

		$this->use_user( 'super admin' );
		$this->site_id = self::factory()->blog->create();
		// Changing a table commits the test's transaction.
		add_filter( 'dbdelta_queries', '__return_empty_array' );
		$this->set_up_site( 1111 );
		switch_to_blog( $this->site_id );
		$this->set_up_site( 2222 );
		restore_current_blog();

		// Hooks that a site with the firewall on registers.
		Waf_Rules_Manager::add_hooks();
		$this->requests = array();
	}

	public function tear_down() {
		if ( is_multisite() ) {
			while ( ms_is_switched() ) {
				restore_current_blog();
			}
			Constants::clear_constants();
			remove_all_filters( 'filesystem_method' );
			Waf_Rules_Manager::take_rebuild_error();
		}
		parent::tear_down();
	}

	private function set_up_site( $id ) {
		Jetpack_Options::update_option( 'id', $id );
		Jetpack_Options::update_option( 'blog_token', 'key.secret' );
		update_option( 'jetpack_active_modules', array( 'waf', 'stats' ) );
		update_option( 'jetpack_waf_needs_update', false );
		update_option( 'blogname', 'before' );
		update_option( 'wpcom_reader_views_enabled', 1 );
	}

	/**
	 * Log in as someone new: 'super admin', 'administrator' (of the current site) or 'nobody'.
	 */
	private function use_user( $role ) {
		$user_id = 'nobody' === $role ? 0 : self::factory()->user->create();
		if ( 'super admin' === $role ) {
			grant_super_admin( $user_id );
		} elseif ( 'administrator' === $role ) {
			add_user_to_blog( get_current_blog_id(), $user_id, 'administrator' );
		}
		wp_set_current_user( $user_id );
	}

	/**
	 * Answer every request without sending it.
	 */
	public function answer_request( $response, $args, $url ) {
		$this->requests[] = $url;
		return array(
			'body'     => $this->rules_response[1],
			'response' => array(
				'code'    => $this->rules_response[0],
				'message' => '',
			),
		);
	}

	private function write_file( $name, $contents ) {
		$path = Waf_Runner::get_waf_file_path( $name );
		if ( null !== $contents ) {
			file_put_contents( $path, $contents );
		} elseif ( file_exists( $path ) ) {
			unlink( $path );
		}
	}

	private function read_file( $name ) {
		$path = Waf_Runner::get_waf_file_path( $name );
		return file_exists( $path ) ? file_get_contents( $path ) : null;
	}

	private function read_files() {
		$files = array();
		foreach ( self::FILES as $name ) {
			$files[ $name ] = $this->read_file( $name );
		}
		return $files;
	}

	private static function post( $params ) {
		$request = new WP_REST_Request( 'POST' );
		$request->set_body_params( $params );
		return $request;
	}

	private static function json( $params ) {
		$request = new WP_REST_Request( 'POST' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $params, JSON_UNESCAPED_SLASHES ) );
		return $request;
	}

	/**
	 * Save through the JSON API's site settings, with only the given keys in the request format.
	 */
	public static function update_site_settings( $settings ) {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['HTTP_HOST']      = '127.0.0.1';
		$_SERVER['REQUEST_URI']    = '/';

		$api               = WPCOM_JSON_API::init();
		$previous          = $api->endpoints;
		$api->post_body    = wp_json_encode( $settings, JSON_UNESCAPED_SLASHES );
		$api->content_type = 'application/json';
		$api->method       = 'POST';
		$endpoint          = new WPCOM_JSON_API_Site_Settings_Endpoint(
			array(
				'description'          => 'Update settings.',
				'group'                => '__do_not_document',
				'stat'                 => 'sites:X',
				'method'               => 'POST',
				'path'                 => '/sites/%s/waf-shared-files-test',
				'path_labels'          => array( '$site' => '(string) Site' ),
				'request_format'       => array(
					'blogname'                  => '(string) Name',
					'jetpack_waf_ip_block_list' => '(string) List',
				),
				'example_request'      => 'https://public-api.wordpress.com/rest/v1.1/sites/example.com/settings',
				'example_request_data' => array(),
			)
		);
		$api->endpoints    = $previous;

		return $endpoint->update_settings();
	}

	/**
	 * Save one option through the JSON API's option endpoint.
	 */
	private static function update_option_endpoint( $name, $value, $site_option = false ) {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['HTTP_HOST']      = '127.0.0.1';
		$_SERVER['REQUEST_URI']    = '/';

		$api               = WPCOM_JSON_API::init();
		$previous          = $api->endpoints;
		$api->query        = array(
			'option_name' => $name,
			'site_option' => $site_option,
		);
		$api->post_body    = wp_json_encode( array( 'option_value' => $value ), JSON_UNESCAPED_SLASHES );
		$api->content_type = 'application/json';
		$api->method       = 'POST';
		$endpoint          = new WPCOM_JSON_API_Update_Option_Endpoint(
			array(
				'description'          => 'Update an option.',
				'group'                => '__do_not_document',
				'stat'                 => 'option:update',
				'method'               => 'POST',
				'path'                 => '/sites/%s/waf-shared-files-option-test',
				'path_labels'          => array( '$site' => '(string) Site' ),
				'query_parameters'     => array(
					'option_name' => '(string) Name',
					'site_option' => '(bool=false) Site option',
					'is_array'    => '(bool=false) Array',
				),
				'request_format'       => array( 'option_value' => '(string|object) Value' ),
				'example_request'      => 'https://public-api.wordpress.com/rest/v1.1/sites/example.com/option',
				'example_request_data' => array(),
			)
		);
		$api->endpoints    = $previous;

		$valid = $endpoint->validate_input( new stdClass() );
		return is_wp_error( $valid ) ? $valid : $endpoint->result();
	}

	/**
	 * Every way to write the files that isn't a settings save.
	 */
	public static function provide_file_work() {
		$manager = Waf_Rules_Manager::class;
		return array(
			'option change'      => array(
				static function () {
					update_option( 'jetpack_waf_ip_block_list', '198.51.100.0/24' );
				},
			),
			'cron'               => array( array( $manager, 'update_rules_cron' ) ),
			'update check'       => array(
				static function () {
					update_option( 'jetpack_waf_needs_update', true );
					Waf_Initializer::check_for_updates();
				},
			),
			'module turned on'   => array( array( Waf_Initializer::class, 'on_waf_activation' ) ),
			'module turned off'  => array( array( Waf_Initializer::class, 'on_waf_deactivation' ) ),
			'activate'           => array( array( Waf_Runner::class, 'activate' ) ),
			'deactivate'         => array( array( Waf_Runner::class, 'deactivate' ) ),
			'update'             => array( array( Waf_Runner::class, 'update_waf' ) ),
			'automatic rules'    => array( array( $manager, 'generate_automatic_rules' ) ),
			'IP rules'           => array( array( $manager, 'generate_ip_rules' ) ),
			'entrypoint'         => array( array( $manager, 'generate_rules' ) ),
			'bootstrap'          => array(
				static function () {
					( new Waf_Standalone_Bootstrap() )->generate();
				},
			),
			'test token'         => array( array( Waf_Self_Check::class, 'create_token' ) ),
			'module list change' => array(
				static function () {
					( new Modules() )->update_active( array( 'stats' ) );
					( new Modules() )->update_active( array( 'stats', 'waf' ) );
				},
			),
		);
	}

	/**
	 * Shows the work does write the files, so the tests that expect no change can't pass by doing nothing.
	 *
	 * @dataProvider provide_file_work
	 */
	#[DataProvider( 'provide_file_work' )]
	public function test_the_main_site_writes_the_files( $work ) {
		$files = $this->read_files();

		$work();

		$this->assertNotSame( $files, $this->read_files() );
	}

	/**
	 * @dataProvider provide_file_work
	 */
	#[DataProvider( 'provide_file_work' )]
	public function test_other_sites_never_write_the_files( $work ) {
		foreach ( array( 'administrator', 'super admin', 'nobody' ) as $role ) {
			switch_to_blog( $this->site_id );
			$this->use_user( $role );
			$files = $this->read_files();

			try {
				$work();
			} catch ( Waf_Exception $e ) {
				$this->assertNotSame( '', $e->getMessage() );
			}

			$this->assertSame( $files, $this->read_files(), $role );
			$this->assertSame( $this->site_id, get_current_blog_id() );
			restore_current_blog();
		}
	}

	/**
	 * @dataProvider provide_file_work
	 */
	#[DataProvider( 'provide_file_work' )]
	public function test_switching_to_the_main_site_does_not_write_the_files( $work ) {
		$files = $this->read_files();
		switch_to_blog( $this->site_id );
		switch_to_blog( get_main_site_id( get_main_network_id() ) );
		wp_set_current_user( 0 );

		try {
			$work();
		} catch ( Waf_Exception $e ) {
			$this->assertNotSame( '', $e->getMessage() );
		}

		$this->assertSame( $files, $this->read_files() );
	}

	/**
	 * @dataProvider provide_cli_commands
	 */
	#[DataProvider( 'provide_cli_commands' )]
	public function test_cli_commands_refuse_other_sites( $command, $method, $args ) {
		if ( ! class_exists( 'WP_CLI' ) ) {
			require_once dirname( __DIR__ ) . '/lib/wp-cli-stub.php';
		}
		require_once JETPACK__PLUGIN_DIR . 'class.jetpack-cli.php';
		switch_to_blog( $this->site_id );
		update_option( 'jetpack_active_modules', array( 'waf', 'protect' ) );
		update_option( 'jetpack_waf_ip_allow_list', '192.0.2.20' );
		update_option( 'jetpack_waf_mode', 'normal' );
		$files = $this->read_files();

		$cli = 'jetpack' === $command ? new Jetpack_CLI() : new Automattic\Jetpack\Waf\CLI();
		try {
			$cli->$method( $args );
			$this->fail( 'The command should stop.' );
		} catch ( RuntimeException $e ) {
			$this->assertStringContainsString( 'main site', $e->getMessage() );
		}

		$this->assertSame( $files, $this->read_files() );
		$this->assertSame( '192.0.2.20', get_option( 'jetpack_waf_ip_allow_list' ) );
		$this->assertSame( 'normal', get_option( 'jetpack_waf_mode' ) );
	}

	public static function provide_cli_commands() {
		return array(
			'waf mode'           => array( 'waf', 'mode', array( 'silent' ) ),
			'waf setup'          => array( 'waf', 'setup', array( 'silent' ) ),
			'waf teardown'       => array( 'waf', 'teardown', array() ),
			'waf generate rules' => array( 'waf', 'generate_rules', array() ),
			'protect allow'      => array( 'jetpack', 'protect', array( 'allow', '198.51.100.7' ) ),
			'protect clear'      => array( 'jetpack', 'protect', array( 'allow', 'clear' ) ),
		);
	}

	public static function provide_refused_requests() {
		return array(
			'firewall permission'        => array( array( Waf_REST_Controller::class, 'waf_permissions_callback' ) ),
			'firewall settings'          => array(
				static function () {
					return Waf_REST_Controller::update_waf( self::post( array( 'jetpack_waf_ip_block_list' => '198.51.100.0/24' ) ) );
				},
			),
			'firewall sharing'           => array(
				static function () {
					return Waf_REST_Controller::update_waf( self::post( array( 'jetpack_waf_share_debug_data' => true ) ) );
				},
			),
			'rules update'               => array( array( Waf_REST_Controller::class, 'update_rules' ) ),
			'Jetpack settings'           => array(
				static function () {
					return ( new Jetpack_Core_API_Data() )->update_data(
						self::post(
							array(
								'wpcom_reader_views_enabled' => false,
								'jetpack_waf_ip_block_list' => '198.51.100.0/24',
							)
						)
					);
				},
			),
			'Protect dashboard settings' => array(
				static function () {
					return Protect_Settings::update_settings(
						self::json(
							array(
								'sso' => true,
								'jetpack_waf_ip_block_list' => '198.51.100.0/24',
							)
						)
					);
				},
			),
			'Protect dashboard test'     => array( array( Firewall::class, 'start_test' ) ),
			'JSON API settings'          => array(
				static function () {
					return self::update_site_settings(
						array(
							'blogname'                  => 'after',
							'jetpack_waf_ip_block_list' => '198.51.100.0/24',
						)
					);
				},
			),
		);
	}

	/**
	 * @dataProvider provide_refused_requests
	 */
	#[DataProvider( 'provide_refused_requests' )]
	public function test_request_without_network_permission_changes_nothing( $request ) {
		foreach ( array( get_current_blog_id(), $this->site_id ) as $site_id ) {
			foreach ( array( 'administrator', 'nobody' ) as $role ) {
				switch_to_blog( $site_id );
				$main = ! ms_is_switched() || get_main_site_id() === $site_id;
				if ( $main ) {
					restore_current_blog();
				}
				$this->use_user( $role );
				$this->assert_refused( $request, "$role, site $site_id" );
				if ( ! $main ) {
					restore_current_blog();
				}
			}
		}
	}

	private function assert_refused( $request, $message ) {
		$files = $this->read_files();

		$this->assertWPError( $request(), $message );

		$this->assertSame( $files, $this->read_files(), $message );
		$this->assertSame( 'before', get_option( 'blogname' ), $message );
		$this->assertSame( 1, (int) get_option( 'wpcom_reader_views_enabled' ), $message );
		$this->assertSame( array( 'waf', 'stats' ), get_option( 'jetpack_active_modules' ), $message );
		$this->assertFalse( get_option( 'jetpack_waf_ip_block_list' ), $message );
		$this->assertFalse( get_option( 'jetpack_waf_share_debug_data' ), $message );
	}

	/**
	 * A super admin on another site gets an error, because the change wouldn't do anything there.
	 *
	 * @dataProvider provide_refused_requests
	 */
	#[DataProvider( 'provide_refused_requests' )]
	public function test_super_admin_cannot_change_the_firewall_from_another_site( $request ) {
		if ( array( Waf_REST_Controller::class, 'waf_permissions_callback' ) === $request ) {
			$this->assertTrue( $request() );
			return;
		}
		switch_to_blog( $this->site_id );
		$this->use_user( 'super admin' );
		$this->assert_refused( $request, 'super admin' );
	}

	public static function provide_main_module_changes() {
		return array(
			'Jetpack settings'  => array(
				static function () {
					return ( new Jetpack_Core_API_Data() )->update_data(
						self::post(
							array(
								'wpcom_reader_views_enabled' => false,
								'waf' => false,
							)
						)
					);
				},
			),
			'Jetpack module'    => array(
				static function () {
					return ( new Jetpack_Core_API_Module_Toggle_Endpoint( new Jetpack_IXR_Client() ) )->deactivate_module( 'waf' );
				},
			),
			'Protect dashboard' => array(
				static function () {
					return Protect_Settings::update_settings(
						self::json(
							array(
								'sso' => true,
								'waf' => false,
							)
						)
					);
				},
			),
		);
	}

	/**
	 * @dataProvider provide_main_module_changes
	 */
	#[DataProvider( 'provide_main_module_changes' )]
	public function test_main_site_administrator_cannot_turn_the_firewall_off( $request ) {
		$this->use_user( 'administrator' );
		$this->assert_refused( $request, 'main site' );
	}

	/**
	 * @dataProvider provide_main_site_settings
	 */
	#[DataProvider( 'provide_main_site_settings' )]
	public function test_main_site_settings_need_network_permission( $option, $value ) {
		$this->use_user( 'administrator' );
		$before = get_option( $option );
		$files  = $this->read_files();

		$this->assertWPError( self::update_option_endpoint( $option, $value ) );
		update_option( $option, $value );

		$this->assertSame( $before, get_option( $option ) );
		$this->assertSame( $files, $this->read_files() );

		$this->use_user( 'super admin' );
		$this->assertNotWPError( self::update_option_endpoint( $option, $value ) );
		$this->assertSame( $value, get_option( $option ) );
	}

	public function test_network_allow_lists_need_network_permission() {
		switch_to_blog( $this->site_id );
		$value = array( '198.51.100.7' );

		foreach ( array(
			'administrator' => false,
			'nobody'        => true,
			'super admin'   => true,
		) as $role => $can_save ) {
			$this->use_user( $role );
			foreach ( Waf_Multisite::NETWORK_LOGIN_OPTIONS as $option ) {
				delete_site_option( $option );
				update_site_option( $option, $value );
				$this->assertSame( $can_save ? $value : false, get_site_option( $option ), "$role, $option" );
			}

			delete_site_option( 'jetpack_protect_global_whitelist' );
			$result      = self::update_option_endpoint( 'jetpack_protect_global_whitelist', '198.51.100.8', true );
			$can_use_api = $can_save && 'nobody' !== $role;
			$this->assertSame( ! $can_use_api, is_wp_error( $result ), "$role, endpoint" );
			$this->assertSame( $can_use_api ? '198.51.100.8' : false, get_site_option( 'jetpack_protect_global_whitelist' ), "$role, endpoint" );
		}
	}

	public function test_main_site_settings_can_change_without_a_user() {
		wp_set_current_user( 0 );

		update_option( 'jetpack_waf_ip_block_list', '192.0.2.10' );

		$this->assertSame( '192.0.2.10', get_option( 'jetpack_waf_ip_block_list' ) );
		$this->assertStringContainsString( '192.0.2.10', $this->read_file( 'rules/block-ip.php' ) );
	}

	public static function provide_main_site_settings() {
		return array(
			'block list'      => array( 'jetpack_waf_ip_block_list', '198.51.100.0/24' ),
			'block list on'   => array( 'jetpack_waf_ip_block_list_enabled', '1' ),
			'allow list'      => array( 'jetpack_waf_ip_allow_list', '198.51.100.7' ),
			'allow list on'   => array( 'jetpack_waf_ip_allow_list_enabled', '1' ),
			'automatic rules' => array( 'jetpack_waf_automatic_rules', '' ),
			'sharing'         => array( 'jetpack_waf_share_debug_data', '1' ),
		);
	}

	public function test_refused_module_toggles_say_why() {
		$endpoint = new Jetpack_Core_API_Module_Toggle_Endpoint( new Jetpack_IXR_Client() );
		$this->use_user( 'administrator' );
		$this->assertSame( 'invalid_user_permission_manage_network_options', $endpoint->deactivate_module( 'waf' )->get_error_code() );

		$this->use_user( 'super admin' );
		( new Modules() )->update_active( array( 'stats' ) );
		$this->use_user( 'administrator' );
		$this->assertSame( 'invalid_user_permission_manage_network_options', $endpoint->activate_module( 'waf' )->get_error_code() );
	}

	public function test_direct_changes_keep_the_main_sites_firewall_on_or_off() {
		$this->use_user( 'administrator' );
		update_option( 'jetpack_active_modules', array( 'stats' ) );
		$this->assertContains( 'waf', get_option( 'jetpack_active_modules' ) );
		delete_option( 'jetpack_active_modules' );
		$this->assertContains( 'waf', get_option( 'jetpack_active_modules' ) );

		$this->use_user( 'super admin' );
		update_option( 'jetpack_active_modules', array( 'stats' ) );
		$this->assertNotContains( 'waf', get_option( 'jetpack_active_modules' ) );
		$this->use_user( 'nobody' );
		update_option( 'jetpack_active_modules', array( 'stats', 'waf' ) );
		$this->assertNotContains( 'waf', get_option( 'jetpack_active_modules' ) );
	}

	public function test_refused_module_changes_are_not_reported_as_saved() {
		$this->use_user( 'administrator' );
		$this->assertFalse( Waf_Runner::disable() );
		$this->assertContains( 'waf', get_option( 'jetpack_active_modules' ) );

		$this->use_user( 'super admin' );
		update_option( 'jetpack_active_modules', array( 'stats' ) );
		$files = $this->read_files();
		$this->use_user( 'administrator' );
		$this->assertFalse( Waf_Runner::enable() );
		$this->assertNotContains( 'waf', get_option( 'jetpack_active_modules' ) );
		$this->assertSame( $files, $this->read_files() );

		$this->use_user( 'super admin' );
		$this->assertTrue( Waf_Runner::enable() );
		$this->assertContains( 'waf', get_option( 'jetpack_active_modules' ) );
	}

	public function test_another_site_can_turn_its_own_firewall_on_and_off() {
		switch_to_blog( $this->site_id );
		$this->use_user( 'administrator' );
		$files = $this->read_files();

		foreach ( array( array( 'stats' ), array( 'stats', 'waf' ) ) as $modules ) {
			( new Modules() )->update_active( $modules );
			$this->assertSame( in_array( 'waf', $modules, true ), in_array( 'waf', get_option( 'jetpack_active_modules' ), true ) );
			$this->assertSame( $files, $this->read_files() );
		}
		$this->assertSame( 'normal', get_option( 'jetpack_waf_mode' ), 'The site still runs the shared rules.' );
	}

	/**
	 * Waf_Runner refuses here, so this also fails if the module callbacks call a Waf_Runner that would write.
	 */
	public function test_another_sites_module_callbacks_only_change_its_options() {
		switch_to_blog( $this->site_id );
		$files = $this->read_files();

		$this->assertTrue( Waf_Initializer::on_waf_deactivation() );
		$this->assertFalse( get_option( 'jetpack_waf_mode' ) );
		$this->assertTrue( Waf_Initializer::on_waf_activation() );
		$this->assertSame( 'normal', get_option( 'jetpack_waf_mode' ) );
		$this->assertSame( $files, $this->read_files() );
	}

	public function test_wpcom_simple_sites_keep_their_own_settings() {
		Constants::set_constant( 'IS_WPCOM', true );
		switch_to_blog( $this->site_id );
		$this->use_user( 'administrator' );
		$params = array( 'jetpack_waf_ip_allow_list' => '198.51.100.7' );

		$this->assertSame( $params, Waf_Multisite::filter_changes( $params ) );
		$this->assertTrue( Waf_Multisite::can_write_files() );
		update_option( 'jetpack_waf_ip_allow_list', '198.51.100.7' );
		$this->assertSame( '198.51.100.7', get_option( 'jetpack_waf_ip_allow_list' ) );
	}

	public function test_super_admin_can_change_the_firewall_from_the_main_site() {
		$this->assertTrue( Waf_REST_Controller::waf_permissions_callback() );
		$response = Waf_REST_Controller::update_waf(
			self::post(
				array(
					'jetpack_waf_ip_block_list'         => '198.51.100.0/24',
					'jetpack_waf_ip_block_list_enabled' => true,
				)
			)
		);

		$this->assertNotWPError( $response );
		$this->assertStringContainsString( '198.51.100.0/24', $this->read_file( 'rules/block-ip.php' ) );
		$this->assertStringContainsString( 'block-ip.php', $this->read_file( 'rules/rules.php' ) );
		$this->assertNotWPError( Waf_REST_Controller::update_rules() );
		$this->assertIsArray( Firewall::start_test() );
		foreach ( $this->requests as $url ) {
			$this->assertStringContainsString( '/sites/1111/waf-rules', $url );
		}

		( new Modules() )->update_active( array( 'stats' ) );
		$this->assertSame( "<?php\n", $this->read_file( 'rules/rules.php' ) );
	}

	public function test_main_site_background_work_uses_the_main_sites_settings() {
		update_option( 'jetpack_waf_ip_block_list', '192.0.2.10' );
		switch_to_blog( $this->site_id );
		update_option( 'jetpack_waf_ip_block_list', '198.51.100.10' );
		restore_current_blog();
		$this->write_file( 'rules/block-ip.php', "<?php\n// 198.51.100.10\n" );
		$this->requests = array();
		wp_set_current_user( 0 );

		$this->assertTrue( Waf_Rules_Manager::update_rules_cron() );

		$this->assertStringContainsString( '192.0.2.10', $this->read_file( 'rules/block-ip.php' ) );
		$this->assertStringNotContainsString( '198.51.100.10', $this->read_file( 'rules/block-ip.php' ) );
		$this->assertCount( 1, $this->requests );
		$this->assertStringContainsString( '/sites/1111/waf-rules', (string) reset( $this->requests ) );
	}

	/**
	 * @dataProvider provide_unchanged_values
	 */
	#[DataProvider( 'provide_unchanged_values' )]
	public function test_unchanged_values_do_not_stop_other_changes( $list ) {
		foreach ( array( 1, 2 ) as $site ) {
			if ( 2 === $site ) {
				switch_to_blog( $this->site_id );
			}
			$this->use_user( 'super admin' );
			remove_all_actions( 'add_option_jetpack_waf_ip_block_list' );
			update_option( 'jetpack_waf_ip_block_list', "198.51.100.7\n198.51.100.1-198.51.100.5" );
			$files = $this->read_files();
			$this->use_user( 'administrator' );

			$response = ( new Jetpack_Core_API_Data() )->update_data(
				self::post(
					array(
						'wpcom_reader_views_enabled' => false,
						'jetpack_waf_ip_block_list'  => $list,
						'jetpack_waf_ip_block_list_enabled' => false,
					)
				)
			);

			$this->assertNotWPError( $response, is_wp_error( $response ) ? $response->get_error_message() : '' );
			$this->assertSame( 0, (int) get_option( 'wpcom_reader_views_enabled' ) );
			$this->assertSame( "198.51.100.7\n198.51.100.1-198.51.100.5", get_option( 'jetpack_waf_ip_block_list' ) );
			$this->assertSame( $files, $this->read_files() );
		}
	}

	public static function provide_unchanged_values() {
		return array(
			'same'        => array( "198.51.100.7\n198.51.100.1-198.51.100.5" ),
			'reformatted' => array( '198.51.100.1 - 198.51.100.5, 198.51.100.7' ),
		);
	}

	/**
	 * @dataProvider provide_malformed_lists
	 */
	#[DataProvider( 'provide_malformed_lists' )]
	public function test_malformed_lists_are_refused( $list ) {
		$this->use_user( 'administrator' );

		$this->assertWPError( Waf_Multisite::filter_changes( array( 'jetpack_waf_ip_allow_list' => $list ) ) );
	}

	public static function provide_malformed_lists() {
		return array(
			'string in local' => array( array( 'local' => '198.51.100.7' ) ),
			'nested in local' => array( array( 'local' => array( array( '192.0.2.1' ), '198.51.100.7' ) ) ),
		);
	}

	/**
	 * @dataProvider provide_api_errors
	 */
	#[DataProvider( 'provide_api_errors' )]
	public function test_lists_are_saved_when_the_rules_api_fails( $status, $body, $is_connected, $is_error ) {
		$this->rules_response = array( $status, $body );
		if ( ! $is_connected ) {
			Jetpack_Options::delete_option( 'id' );
		}

		$response = Waf_REST_Controller::update_waf(
			self::post(
				array(
					'jetpack_waf_ip_block_list'         => '198.51.100.0/24',
					'jetpack_waf_ip_block_list_enabled' => true,
				)
			)
		);

		$this->assertSame( $is_error, is_wp_error( $response ) );
		$this->assertStringContainsString( '198.51.100.0/24', $this->read_file( 'rules/block-ip.php' ) );
		$this->assertStringContainsString( 'block-ip.php', $this->read_file( 'rules/rules.php' ) );
		$this->assertSame( "<?php\n// Original.\n", $this->read_file( 'rules/automatic-rules.php' ) );

		update_option( 'jetpack_waf_ip_block_list', '192.0.2.0/24' );
		$this->write_file( 'rules/block-ip.php', "<?php\n" );
		$this->assertSame( $is_error, is_wp_error( Waf_Rules_Manager::update_rules_cron() ) );
		$this->assertStringContainsString( '192.0.2.0/24', $this->read_file( 'rules/block-ip.php' ) );
	}

	public static function provide_api_errors() {
		return array(
			'401'           => array( 401, '', true, false ),
			'500'           => array( 500, '', true, true ),
			'no data'       => array( 200, '{"data":""}', true, true ),
			'bad data'      => array( 200, '{"data":["<?php"]}', true, true ),
			'cut off'       => array( 200, '{"data":"<?php', true, true ),
			'not connected' => array( 200, '', false, true ),
		);
	}

	public function test_failed_request_does_not_start_loading_old_automatic_rules() {
		$this->rules_response = array( 500, '' );

		$this->assertWPError( Waf_REST_Controller::update_waf( self::post( array( 'jetpack_waf_automatic_rules' => true ) ) ) );
		$this->assertStringNotContainsString( 'automatic-rules.php', $this->read_file( 'rules/rules.php' ) );

		$this->rules_response = array( 200, '{"data":"<?php\n\/\/ New.\n"}' );
		$this->assertTrue( Waf_Rules_Manager::update_rules_cron() );
		$this->assertStringContainsString( 'automatic-rules.php', $this->read_file( 'rules/rules.php' ) );

		$this->rules_response = array( 500, '' );
		$this->assertWPError( Waf_Rules_Manager::update_rules_cron() );
		$this->assertStringContainsString( 'automatic-rules.php', $this->read_file( 'rules/rules.php' ), 'Rules already in use are kept.' );
	}

	public function test_every_route_reports_a_failed_rules_request() {
		$this->rules_response = array( 500, '' );
		$routes               = array(
			static function ( $list ) {
				return ( new Jetpack_Core_API_Data() )->update_data( self::post( array( 'jetpack_waf_ip_block_list' => $list ) ) );
			},
			static function ( $list ) {
				return self::update_site_settings( array( 'jetpack_waf_ip_block_list' => $list ) );
			},
			static function ( $list ) {
				return Protect_Settings::update_settings( self::json( array( 'jetpack_waf_ip_block_list' => $list ) ) );
			},
		);

		foreach ( $routes as $index => $route ) {
			$this->assertWPError( $route( "198.51.100.$index" ), "Route $index" );
			$this->assertStringContainsString( "198.51.100.$index", $this->read_file( 'rules/block-ip.php' ) );
		}
	}

	public function test_a_later_rebuild_does_not_hide_an_earlier_failure() {
		$this->rules_response = array( 500, '' );
		$this->assertWPError( Waf_Rules_Manager::reactivate_on_rules_option_change() );
		$this->rules_response = array( 200, '{"data":"<?php\n\/\/ New.\n"}' );
		$this->assertTrue( Waf_Rules_Manager::reactivate_on_rules_option_change() );

		$this->assertWPError( Waf_Rules_Manager::take_rebuild_error() );
		$this->assertNull( Waf_Rules_Manager::take_rebuild_error() );
	}

	public function test_activation_and_updates_write_the_bootstrap_when_the_rules_api_fails() {
		$this->rules_response = array( 500, '' );
		update_option( 'jetpack_waf_share_data', '1' );

		$this->assertWPError( Waf_Initializer::on_waf_activation() );
		$bootstrap = $this->read_file( 'bootstrap.php' );
		$this->assertStringContainsString( "'JETPACK_WAF_MODE', 'normal'", $bootstrap );
		$this->assertStringContainsString( "'JETPACK_WAF_SHARE_DATA', '1'", $bootstrap );

		$this->write_file( 'bootstrap.php', "<?php\n// Original.\n" );
		delete_option( 'jetpack_waf_rules_version' );
		try {
			Waf_Runner::update_waf();
			$this->fail( 'The rules request error should be reported.' );
		} catch ( Waf_Exception $e ) {
			$this->assertStringContainsString( "'JETPACK_WAF_MODE', 'normal'", $this->read_file( 'bootstrap.php' ) );
		}
	}

	/**
	 * @dataProvider provide_main_site_off
	 */
	#[DataProvider( 'provide_main_site_off' )]
	public function test_update_check_empties_only_the_lists_while_the_main_site_is_off( $modules, $names, $entrypoint ) {
		if ( null === $modules ) {
			delete_option( 'jetpack_active_modules' );
		} else {
			update_option( 'jetpack_active_modules', $modules );
		}
		update_option( 'jetpack_waf_ip_allow_list', '192.0.2.20' );
		update_option( 'jetpack_waf_ip_block_list', '192.0.2.10' );
		Jetpack_Options::update_raw_option( 'jetpack_protect_whitelist', array( (object) array( 'ip_address' => '192.0.2.30' ) ) );
		$this->write_file( 'rules/allow-ip.php', null );
		$this->write_file( 'rules/block-ip.php', null );
		foreach ( $names as $name ) {
			$this->write_file( $name, "<?php\nreturn \$waf->is_ip_in_array( array( '198.51.100.7' ) );\n" );
		}
		$this->write_file( 'rules/rules.php', $entrypoint );
		$before = $this->read_files();
		update_option( 'jetpack_waf_needs_update', true );
		$this->use_user( 'nobody' );

		$this->assertTrue( Waf_Initializer::check_for_updates() );

		$after = $this->read_files();
		foreach ( array( 'rules/allow-ip.php', 'rules/block-ip.php' ) as $name ) {
			$this->assertSame( in_array( $name, $names, true ), null !== $after[ $name ], $name );
			if ( null !== $after[ $name ] ) {
				$this->assertStringNotContainsString( '198.51.100.7', (string) $after[ $name ] );
				$this->assertStringNotContainsString( '192.0.2.', (string) $after[ $name ] );
				$this->assertFalse( $this->run_list_file( $name, '198.51.100.7' ) );
			}
			unset( $before[ $name ], $after[ $name ] );
		}
		$this->assertSame( $before, $after );
		$this->assertTrue( (bool) get_option( 'jetpack_waf_needs_update' ), 'The rest of the update runs once the firewall is on.' );
		$this->assertNull( Jetpack_Options::get_raw_option( 'jetpack_protect_whitelist' ) );
		$this->assertSame( "192.0.2.20\n192.0.2.30", Jetpack_Options::get_raw_option( 'jetpack_waf_ip_allow_list' ) );
		$this->assertTrue( Waf_Initializer::check_for_updates(), 'A repeated check does nothing.' );
	}

	public static function provide_main_site_off() {
		$lists = array( 'rules/allow-ip.php', 'rules/block-ip.php' );
		return array(
			'off'                       => array( array( 'stats' ), $lists, "<?php\nrequire 'allow-ip.php';\nrequire 'automatic-rules.php';\n" ),
			'never set up'              => array( null, $lists, "<?php\nrequire 'automatic-rules.php';\n" ),
			'only an allow list'        => array( array( 'stats' ), array( 'rules/allow-ip.php' ), "<?php\nrequire 'allow-ip.php';\n" ),
			'only a block list'         => array( array( 'stats' ), array( 'rules/block-ip.php' ), "<?php\n" ),
			'no lists or other entries' => array( array( 'stats' ), array(), "<?php\n" ),
		);
	}

	/**
	 * Load a list file the way the firewall does.
	 */
	private function run_list_file( $name, $ip ) {
		$waf = new class( $ip ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- The list file uses it.
			private $ip;
			public function __construct( $ip ) {
				$this->ip = $ip;
			}
			public function is_ip_in_array( $list ) {
				return in_array( $this->ip, $list, true );
			}
		};
		return require Waf_Runner::get_waf_file_path( $name );
	}

	public function test_update_check_rebuilds_while_the_main_site_is_on() {
		update_option( 'jetpack_active_modules', array( 'stats' ) );
		update_option( 'jetpack_waf_ip_block_list', '192.0.2.10' );
		update_option( 'jetpack_waf_needs_update', true );
		Waf_Initializer::check_for_updates();
		$this->assertStringNotContainsString( '192.0.2.10', $this->read_file( 'rules/block-ip.php' ) );

		( new Modules() )->update_active( array( 'stats', 'waf' ) );
		$this->assertStringContainsString( '192.0.2.10', $this->read_file( 'rules/block-ip.php' ), 'Turning it on later uses the main site\'s list.' );

		$this->write_file( 'rules/block-ip.php', "<?php\n// 198.51.100.7\n" );
		update_option( 'jetpack_waf_needs_update', true );
		$this->use_user( 'nobody' );
		$this->assertTrue( Waf_Initializer::check_for_updates() );
		$this->assertStringContainsString( '192.0.2.10', $this->read_file( 'rules/block-ip.php' ) );
		$this->assertStringNotContainsString( '198.51.100.7', $this->read_file( 'rules/block-ip.php' ) );
	}

	public function test_failed_cleanup_is_reported_and_tried_again() {
		update_option( 'jetpack_active_modules', array( 'stats' ) );
		update_option( 'jetpack_waf_needs_update', true );
		$this->write_file( 'rules/block-ip.php', "<?php\n// 198.51.100.7\n" );
		$path = Waf_Runner::get_waf_file_path( 'rules/block-ip.php' );
		chmod( $path, 0444 );
		$unavailable = static function () {
			return 'unavailable';
		};

		add_filter( 'filesystem_method', $unavailable );
		$result = Waf_Initializer::check_for_updates();
		remove_filter( 'filesystem_method', $unavailable );
		chmod( $path, 0644 );
		$this->assertWPError( $result );
		$this->assertTrue( (bool) get_option( 'jetpack_waf_needs_update' ) );

		$this->assertTrue( Waf_Initializer::check_for_updates() );
		$this->assertStringNotContainsString( '198.51.100.7', $this->read_file( 'rules/block-ip.php' ) );
	}

	public function test_unreadable_module_state_leaves_the_lists_alone() {
		global $wpdb;
		update_option( 'jetpack_active_modules', array( 'stats' ) );
		update_option( 'jetpack_waf_needs_update', true );
		$files = $this->read_files();
		$fail  = static function ( $query ) {
			return false !== strpos( $query, "'jetpack_active_modules'" ) ? 'NOT A QUERY' : $query;
		};

		add_filter( 'query', $fail );
		$suppress = $wpdb->suppress_errors();
		$result   = Waf_Initializer::check_for_updates();
		$wpdb->suppress_errors( $suppress );
		remove_filter( 'query', $fail );

		$this->assertWPError( $result );
		$this->assertSame( $files, $this->read_files() );
		$this->assertTrue( (bool) get_option( 'jetpack_waf_needs_update' ) );
	}

	public function test_saving_or_cron_while_the_main_site_is_off_leaves_the_files_alone() {
		update_option( 'jetpack_active_modules', array( 'stats' ) );
		delete_option( 'jetpack_waf_rules_version' );
		$files = $this->read_files();

		$this->assertNotWPError( Waf_REST_Controller::update_waf( self::post( array( 'jetpack_waf_ip_block_list' => '192.0.2.10' ) ) ) );
		$this->assertSame( '192.0.2.10', get_option( 'jetpack_waf_ip_block_list' ) );
		update_option( 'jetpack_waf_ip_allow_list', '192.0.2.20' );
		$this->assertTrue( Waf_Rules_Manager::update_rules_cron() );
		$this->assertSame( $files, $this->read_files() );
	}
}
