<?php

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Protect\Settings as Protect_Settings;
use Automattic\Jetpack\Waf\Brute_Force_Protection\Brute_Force_Protection;
use Automattic\Jetpack\Waf\Brute_Force_Protection\Brute_Force_Protection_Shared_Functions as Shared_Functions;
use Automattic\Jetpack\Waf\REST_Controller as Waf_REST_Controller;
use Automattic\Jetpack\Waf\Waf_Constants;
use Automattic\Jetpack\Waf\Waf_Rules_Manager;
use Automattic\Jetpack\Waf\Waf_Runner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once JETPACK__PLUGIN_DIR . 'class.json-api.php';
require_once JETPACK__PLUGIN_DIR . 'class.json-api-endpoints.php';

/**
 * Which allow list login checks use on a network. Needs a real multisite.
 *
 * @covers \Automattic\Jetpack\Waf\Brute_Force_Protection\Brute_Force_Protection
 * @covers \Automattic\Jetpack\Waf\Brute_Force_Protection\Brute_Force_Protection_Shared_Functions
 */
#[CoversClass( Brute_Force_Protection::class )]
#[CoversClass( Shared_Functions::class )]
class Jetpack_Login_Allow_List_Multisite_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	const ALLOW_LIST = 'jetpack_waf_ip_allow_list';
	const ENABLED    = 'jetpack_waf_ip_allow_list_enabled';

	/**
	 * A site other than the main site.
	 *
	 * @var int
	 */
	private $site_id;

	/**
	 * The main network.
	 *
	 * @var WP_Network
	 */
	private $main_network;

	public function set_up() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs multisite.' );
		}
		parent::set_up();

		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		add_filter( 'pre_http_request', array( $this, 'answer_request' ) );
		if ( ! defined( 'WPCOM_JSON_API__BASE' ) ) {
			define( 'WPCOM_JSON_API__BASE', 'public-api.wordpress.com/rest/v1' );
		}
		Waf_Constants::define_waf_directory();
		Waf_Constants::define_entrypoint();
		wp_mkdir_p( dirname( Waf_Runner::get_waf_file_path( 'rules/rules.php' ) ) );
		file_put_contents( Waf_Runner::get_waf_file_path( 'rules/allow-ip.php' ), "<?php\n" );

		$this->main_network = $GLOBALS['current_site'];
		$this->use_user( 'super admin' );
		$this->site_id = self::factory()->blog->create();
		// Changing a table commits the test's transaction.
		add_filter( 'dbdelta_queries', '__return_empty_array' );
		foreach ( array( get_current_blog_id(), $this->site_id ) as $index => $site_id ) {
			switch_to_blog( $site_id );
			Jetpack_Options::update_option( 'id', 1111 + $index );
			Jetpack_Options::update_option( 'blog_token', 'key.secret' );
			restore_current_blog();
		}
		update_option( 'jetpack_active_modules', array( 'waf', 'stats' ) );
		update_option( 'jetpack_waf_needs_update', false );
	}

	public function tear_down() {
		if ( is_multisite() ) {
			$GLOBALS['current_site'] = $this->main_network;
			while ( ms_is_switched() ) {
				restore_current_blog();
			}
			Constants::clear_constants();
		}
		parent::tear_down();
	}

	public function answer_request() {
		return array(
			'body'     => '{"data":"<?php\n"}',
			'response' => array(
				'code'    => 200,
				'message' => '',
			),
		);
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

	private function is_allowed( $ip ) {
		return Brute_Force_Protection::instance()->ip_is_allowed( $ip );
	}

	private static function ip( $ip ) {
		return (object) array(
			'range'      => false,
			'ip_address' => $ip,
		);
	}

	public function test_another_sites_list_and_setting_do_not_change_the_decision() {
		update_site_option( 'jetpack_protect_global_whitelist', array( self::ip( '192.0.2.1' ) ) );
		update_option( self::ALLOW_LIST, '192.0.2.20' );
		update_option( self::ENABLED, '1' );
		switch_to_blog( $this->site_id );
		update_option( self::ALLOW_LIST, '198.51.100.0/24' );
		update_option( 'jetpack_protect_whitelist', array( self::ip( '198.51.100.200' ) ) );

		foreach ( array( '1', '' ) as $enabled ) {
			update_option( self::ENABLED, $enabled );
			$this->assertFalse( $this->is_allowed( '198.51.100.7' ), "Setting: '$enabled'" );
			$this->assertFalse( $this->is_allowed( '198.51.100.200' ) );
			$this->assertTrue( $this->is_allowed( '192.0.2.1' ), 'The network list.' );
			$this->assertTrue( $this->is_allowed( '192.0.2.20' ), 'The main site\'s list.' );
			$this->assertSame( $this->site_id, get_current_blog_id() );
		}
	}

	/**
	 * A blocked address on another site isn't let in by that site's own list, and the existing exemptions still work.
	 */
	public function test_login_check_on_another_site_ignores_its_list() {
		update_option( self::ALLOW_LIST, '192.0.2.20' );
		switch_to_blog( $this->site_id );
		update_option( self::ALLOW_LIST, '198.51.100.7' );
		update_option( self::ENABLED, '1' );
		$protect     = Brute_Force_Protection::instance();
		$remote_addr = $_SERVER['REMOTE_ADDR'] ?? null;
		try {
			foreach ( array(
				'198.51.100.7' => false,
				'192.0.2.20'   => true,
				'10.0.0.7'     => true,
			) as $ip => $can_log_in ) {
				$_SERVER['REMOTE_ADDR'] = (string) $ip;
				$protect->set_transient( $protect->get_transient_name(), array( 'status' => 'blocked' ), 60 );
				$this->assertSame( $can_log_in, $protect->has_login_ability(), (string) $ip );
			}

			add_filter( 'jpp_allow_login', '__return_true' );
			$_SERVER['REMOTE_ADDR'] = '198.51.100.7';
			$this->assertTrue( $protect->has_login_ability(), 'The filter still lets them in.' );
		} finally {
			remove_filter( 'jpp_allow_login', '__return_true' );
			if ( null === $remote_addr ) {
				unset( $_SERVER['REMOTE_ADDR'] );
			} else {
				$_SERVER['REMOTE_ADDR'] = $remote_addr;
			}
		}
	}

	/**
	 * @dataProvider provide_main_site_settings
	 */
	#[DataProvider( 'provide_main_site_settings' )]
	public function test_main_sites_setting_is_used_on_every_site( $saved, $is_on ) {
		update_site_option( 'jetpack_protect_global_whitelist', array( self::ip( '192.0.2.1' ) ) );
		update_option( self::ALLOW_LIST, '192.0.2.20' );
		delete_option( self::ENABLED );
		if ( null !== $saved ) {
			update_option( self::ENABLED, $saved );
		}

		foreach ( array( get_current_blog_id(), $this->site_id ) as $site_id ) {
			switch_to_blog( $site_id );
			if ( $site_id === $this->site_id ) {
				update_option( self::ENABLED, $is_on ? '' : '1' );
			}
			$this->assertSame( $is_on, (bool) Brute_Force_Protection::ip_allow_list_enabled() );
			$this->assertSame( $is_on, $this->is_allowed( '192.0.2.1' ) );
			$this->assertSame( $is_on, $this->is_allowed( '192.0.2.20' ) );
			restore_current_blog();
		}
	}

	public static function provide_main_site_settings() {
		return array(
			'on'      => array( '1', true ),
			'off'     => array( '', false ),
			'missing' => array( null, true ),
		);
	}

	public function test_missing_lists_keep_the_network_list_on() {
		update_site_option( 'jetpack_protect_global_whitelist', array( self::ip( '192.0.2.1' ) ) );
		delete_option( self::ALLOW_LIST );
		delete_option( self::ENABLED );
		switch_to_blog( $this->site_id );
		update_option( self::ALLOW_LIST, '198.51.100.7' );
		update_option( self::ENABLED, '' );

		$this->assertTrue( $this->is_allowed( '192.0.2.1' ) );
		$this->assertFalse( $this->is_allowed( '198.51.100.7' ) );
	}

	/**
	 * Only the main site's older list still counts, and reading it from another site doesn't start its update check.
	 */
	public function test_main_sites_older_list_is_used_without_changing_the_main_site() {
		update_option( self::ALLOW_LIST, '192.0.2.20' );
		update_option( 'jetpack_protect_whitelist', array( self::ip( '192.0.2.40' ) ) );
		update_option( 'jetpack_waf_needs_update', false );
		switch_to_blog( $this->site_id );
		foreach ( array( true, false ) as $has_list ) {
			if ( ! $has_list ) {
				restore_current_blog();
				delete_option( self::ALLOW_LIST );
				update_option( 'jetpack_waf_needs_update', false );
				switch_to_blog( $this->site_id );
			}
			$this->assertTrue( $this->is_allowed( '192.0.2.40' ) );
			$this->assertSame( $has_list, $this->is_allowed( '192.0.2.20' ) );
			$this->assertFalse( (bool) get_blog_option( get_main_site_id(), 'jetpack_waf_needs_update', false ) );
		}
	}

	public function test_network_wide_older_list_is_still_not_used() {
		update_site_option( 'jetpack_protect_whitelist', array( self::ip( '192.0.2.50' ) ) );
		delete_option( self::ALLOW_LIST );
		switch_to_blog( $this->site_id );
		delete_option( self::ALLOW_LIST );

		$this->assertFalse( $this->is_allowed( '192.0.2.50' ) );
	}

	public function test_site_is_restored_after_an_error() {
		update_option( self::ALLOW_LIST, '192.0.2.20' );
		switch_to_blog( $this->site_id );
		/** @return never */
		$fail = static function () {
			throw new RuntimeException( 'Test.' );
		};

		add_filter( 'option_' . self::ALLOW_LIST, $fail );
		try {
			$this->is_allowed( '192.0.2.20' );
			$this->fail( 'Expected an exception.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( $this->site_id, get_current_blog_id() );
		} finally {
			remove_filter( 'option_' . self::ALLOW_LIST, $fail );
		}
	}

	public function test_each_network_uses_its_own_main_site_and_list() {
		remove_filter( 'dbdelta_queries', '__return_empty_array' );
		$network_id = self::factory()->network->create(
			array(
				'domain' => 'second.example.org',
				'path'   => '/',
			)
		);
		$sites      = array();
		foreach ( array( '/', '/other/' ) as $path ) {
			$sites[] = self::factory()->blog->create(
				array(
					'domain'     => 'second.example.org',
					'path'       => $path,
					'network_id' => $network_id,
				)
			);
		}
		add_filter( 'dbdelta_queries', '__return_empty_array' );
		update_site_option( 'jetpack_protect_global_whitelist', array( self::ip( '192.0.2.1' ) ) );
		update_network_option( $network_id, 'jetpack_protect_global_whitelist', array( self::ip( '192.0.2.2' ) ) );
		update_option( self::ALLOW_LIST, '192.0.2.20' );
		update_blog_option( $sites[0], self::ALLOW_LIST, '192.0.2.30' );
		update_blog_option( $sites[1], self::ALLOW_LIST, '198.51.100.7' );

		$GLOBALS['current_site'] = get_network( $network_id ); // Core has no function to switch networks.
		switch_to_blog( $sites[1] );
		$this->assertTrue( $this->is_allowed( '192.0.2.2' ) );
		$this->assertTrue( $this->is_allowed( '192.0.2.30' ) );
		foreach ( array( '192.0.2.1', '192.0.2.20', '198.51.100.7' ) as $ip ) {
			$this->assertFalse( $this->is_allowed( $ip ), $ip );
		}

		// Its administrators can change its main site's login list, but not the firewall.
		$user = self::factory()->user->create_and_get();
		$this->assertWPError( Shared_Functions::save_allow_list( array( '192.0.2.31' ) ) );
		switch_to_blog( $sites[0] );
		add_user_to_blog( $sites[0], $user->ID, 'administrator' );
		wp_set_current_user( $user->ID );
		$files = file_get_contents( Waf_Runner::get_waf_file_path( 'rules/allow-ip.php' ) );
		$this->assertWPError( Shared_Functions::save_allow_list( array( '192.0.2.31' ) ), 'Not a super admin.' );
		update_network_option( $network_id, 'site_admins', array( $user->user_login ) );
		Waf_Rules_Manager::add_hooks();
		$this->assertTrue( Shared_Functions::save_allow_list( array( '192.0.2.31' ) ) );
		$this->assertTrue( $this->is_allowed( '192.0.2.31' ) );
		$request = new WP_REST_Request( 'POST' );
		$request->set_body_params(
			array(
				self::ALLOW_LIST            => '192.0.2.32',
				'jetpack_waf_ip_block_list' => '192.0.2.33',
			)
		);
		$this->assertWPError( Waf_REST_Controller::update_waf( $request ) );
		$this->assertTrue( $this->is_allowed( '192.0.2.31' ), 'Nothing was saved.' );
		$this->assertSame( $files, file_get_contents( Waf_Runner::get_waf_file_path( 'rules/allow-ip.php' ) ) );
	}

	/**
	 * Every route that saves the list or its setting, along with something else where it can.
	 */
	public static function provide_saves() {
		$settings = static function ( $params ) {
			return static function () use ( $params ) {
				$request = new WP_REST_Request( 'POST' );
				$request->set_body_params( array( 'wpcom_reader_views_enabled' => false ) + $params );
				return ( new Jetpack_Core_API_Data() )->update_data( $request );
			};
		};
		$json     = static function ( $params ) {
			return static function () use ( $params ) {
				return self::update_site_settings( array( 'blogname' => 'after' ) + $params );
			};
		};
		$protect  = static function ( $params ) {
			return static function () use ( $params ) {
				$request = new WP_REST_Request( 'POST' );
				$request->set_header( 'Content-Type', 'application/json' );
				$request->set_body( wp_json_encode( array( 'sso' => true ) + $params, JSON_UNESCAPED_SLASHES ) );
				return Protect_Settings::update_settings( $request );
			};
		};
		$firewall = static function ( $params ) {
			return static function () use ( $params ) {
				$request = new WP_REST_Request( 'POST' );
				$request->set_body_params( $params );
				return Waf_REST_Controller::update_waf( $request );
			};
		};

		return array(
			'save function'            => array(
				static function () {
					return Shared_Functions::save_allow_list( array( '198.51.100.7' ) );
				},
			),
			'firewall list'            => array( $firewall( array( self::ALLOW_LIST => '198.51.100.7' ) ) ),
			'firewall setting'         => array( $firewall( array( self::ENABLED => false ) ) ),
			'firewall older setting'   => array( $firewall( array( 'jetpack_waf_ip_list' => false ) ) ),
			'Jetpack settings list'    => array( $settings( array( self::ALLOW_LIST => '198.51.100.7' ) ) ),
			'Jetpack settings setting' => array( $settings( array( self::ENABLED => false ) ) ),
			'Jetpack older list'       => array( $settings( array( 'jetpack_protect_global_whitelist' => '198.51.100.7' ) ) ),
			'JSON API list'            => array( $json( array( self::ALLOW_LIST => '198.51.100.7' ) ) ),
			'JSON API setting'         => array( $json( array( self::ENABLED => false ) ) ),
			'JSON API older list'      => array( $json( array( 'jetpack_protect_whitelist' => array( '198.51.100.7' ) ) ) ),
			'JSON API nested list'     => array( $json( array( 'jetpack_protect_whitelist' => array( 'local' => array( '198.51.100.7' ) ) ) ) ),
			'Protect dashboard list'   => array( $protect( array( self::ALLOW_LIST => '198.51.100.7' ) ) ),
			'Protect setting'          => array( $protect( array( self::ENABLED => false ) ) ),
		);
	}

	/**
	 * @dataProvider provide_saves
	 */
	#[DataProvider( 'provide_saves' )]
	public function test_refused_save_changes_nothing( $save ) {
		$cases = array(
			array( $this->site_id, 'administrator' ),
			array( $this->site_id, 'super admin' ),
			array( $this->site_id, 'nobody' ),
			array( get_current_blog_id(), 'administrator' ),
			array( get_current_blog_id(), 'nobody' ),
		);
		foreach ( $cases as list( $site_id, $role ) ) {
			$is_other = $site_id === $this->site_id;
			if ( $is_other ) {
				switch_to_blog( $site_id );
			}
			$this->use_user( 'super admin' );
			update_option( self::ALLOW_LIST, '192.0.2.20' );
			update_option( self::ENABLED, '1' );
			update_option( 'jetpack_active_modules', array( 'waf', 'stats' ) );
			update_option( 'blogname', 'before' );
			update_option( 'wpcom_reader_views_enabled', 1 );
			$this->use_user( $role );

			$this->assertWPError( $save(), "$role, site $site_id" );

			$this->assertSame( '192.0.2.20', get_option( self::ALLOW_LIST ) );
			$this->assertSame( '1', get_option( self::ENABLED ) );
			$this->assertSame( array( 'waf', 'stats' ), get_option( 'jetpack_active_modules' ) );
			$this->assertSame( 'before', get_option( 'blogname' ) );
			$this->assertSame( 1, (int) get_option( 'wpcom_reader_views_enabled' ) );
			if ( $is_other ) {
				restore_current_blog();
			}
		}
	}

	public function test_super_admin_can_change_the_main_sites_list() {
		update_option( self::ENABLED, '1' );
		foreach ( array( 'save function', 'firewall list', 'Jetpack settings list', 'JSON API older list', 'Protect dashboard list' ) as $name ) {
			update_option( self::ALLOW_LIST, '192.0.2.20' );
			if ( 'Jetpack settings list' === $name ) {
				update_option( 'wpcom_reader_views_enabled', 1 );
			}
			$save = self::provide_saves()[ $name ][0];
			$save();
			$this->assertSame( '198.51.100.7', get_option( self::ALLOW_LIST ), $name );
			switch_to_blog( $this->site_id );
			$this->assertTrue( $this->is_allowed( '198.51.100.7' ) );
			restore_current_blog();
		}
	}

	/**
	 * @dataProvider provide_unchanged_lists
	 */
	#[DataProvider( 'provide_unchanged_lists' )]
	public function test_unchanged_values_still_save_everything_else( $key, $value, $has_setting ) {
		foreach ( array( true, false ) as $is_other ) {
			if ( $is_other ) {
				switch_to_blog( $this->site_id );
			}
			$this->use_user( 'super admin' );
			update_option( self::ALLOW_LIST, "192.0.2.20\n192.0.2.1-192.0.2.5 2001:db8::1" );
			delete_option( self::ENABLED );
			if ( $has_setting ) {
				update_option( self::ENABLED, '1' );
			}
			update_option( 'wpcom_reader_views_enabled', 1 );
			update_option( 'blogname', 'before' );
			$this->use_user( 'administrator' );

			if ( 'jetpack_protect_whitelist' === $key ) {
				$result = self::update_site_settings(
					array(
						'blogname' => 'after',
						$key       => $value,
					)
				);
				$this->assertSame( 'after', get_option( 'blogname' ) );
			} else {
				$request = new WP_REST_Request( 'POST' );
				$request->set_body_params(
					array(
						'wpcom_reader_views_enabled' => false,
						$key                         => $value,
						self::ENABLED                => true,
					)
				);
				$result = ( new Jetpack_Core_API_Data() )->update_data( $request );
				$this->assertSame( 0, (int) get_option( 'wpcom_reader_views_enabled' ) );
			}

			$this->assertNotWPError( $result );
			$this->assertSame( "192.0.2.20\n192.0.2.1-192.0.2.5 2001:db8::1", get_option( self::ALLOW_LIST ) );
			$this->assertSame( $has_setting ? '1' : 'missing', get_option( self::ENABLED, 'missing' ) );
			if ( $is_other ) {
				restore_current_blog();
			}
		}
	}

	public static function provide_unchanged_lists() {
		$list = array( '2001:DB8:0::1', '192.0.2.1 - 192.0.2.5', '192.0.2.20' );
		return array(
			'same'                => array( self::ALLOW_LIST, "192.0.2.20\n192.0.2.1-192.0.2.5 2001:db8::1", true ),
			'reformatted'         => array( self::ALLOW_LIST, implode( ', ', $list ), true ),
			'setting not saved'   => array( self::ALLOW_LIST, implode( "\n", $list ), false ),
			'older list'          => array( 'jetpack_protect_global_whitelist', implode( ', ', $list ), true ),
			'JSON API list'       => array( 'jetpack_protect_whitelist', $list, true ),
			'JSON API nested one' => array( 'jetpack_protect_whitelist', array( 'local' => $list ), true ),
		);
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
				'path'                 => '/sites/%s/login-allow-list-test',
				'path_labels'          => array( '$site' => '(string) Site' ),
				'request_format'       => array(
					'blogname'                  => '(string) Name',
					self::ALLOW_LIST            => '(string) List',
					self::ENABLED               => '(bool) Enabled',
					'jetpack_protect_whitelist' => '(array) List',
				),
				'example_request'      => 'https://public-api.wordpress.com/rest/v1.1/sites/example.com/settings',
				'example_request_data' => array(),
			)
		);
		$api->endpoints    = $previous;

		return $endpoint->update_settings();
	}
}
