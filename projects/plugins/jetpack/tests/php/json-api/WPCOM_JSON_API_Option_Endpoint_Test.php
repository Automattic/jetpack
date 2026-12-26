<?php
/**
 * Tests for the `/sites/%s/option` endpoints.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once JETPACK__PLUGIN_DIR . 'class.json-api.php';
require_once JETPACK__PLUGIN_DIR . 'class.json-api-endpoints.php';
require_once JETPACK__PLUGIN_DIR . 'json-endpoints/jetpack/class.jetpack-json-api-endpoint.php';
require_once JETPACK__PLUGIN_DIR . 'json-endpoints/jetpack/class.wpcom-json-api-get-option-endpoint.php';
require_once JETPACK__PLUGIN_DIR . 'json-endpoints/jetpack/class.wpcom-json-api-update-option-endpoint.php';

/**
 * Tests for the `/sites/%s/option` endpoints.
 *
 * @covers \WPCOM_JSON_API_Get_Option_Endpoint
 * @covers \WPCOM_JSON_API_Update_Option_Endpoint
 */
#[CoversClass( WPCOM_JSON_API_Get_Option_Endpoint::class )]
#[CoversClass( WPCOM_JSON_API_Update_Option_Endpoint::class )]
class WPCOM_JSON_API_Option_Endpoint_Test extends WP_UnitTestCase {
	use WP_UnitTestCase_Fix;

	/**
	 * The HTTP host before the test.
	 *
	 * @var string|null
	 */
	private $http_host;

	/**
	 * Set up.
	 */
	public function set_up() {
		if ( ! defined( 'WPCOM_JSON_API__BASE' ) ) {
			define( 'WPCOM_JSON_API__BASE', 'public-api.wordpress.com/rest/v1' );
		}
		parent::set_up();
		$this->http_host      = $_SERVER['HTTP_HOST'] ?? null;
		$_SERVER['HTTP_HOST'] = '127.0.0.1';
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		WPCOM_JSON_API::init()->token_details = array();
		wp_set_current_user( 0 );
		if ( null === $this->http_host ) {
			unset( $_SERVER['HTTP_HOST'] );
		} else {
			$_SERVER['HTTP_HOST'] = $this->http_host;
		}
		parent::tear_down();
		// Creating a sub-site leaves its permalink structure in the global rewrite object.
		$GLOBALS['wp_rewrite']->init();
	}

	/**
	 * VaultPress settings stay private even when an older plugin adds them to the whitelist.
	 */
	public function test_vaultpress_settings_are_private() {
		$this->assert_vaultpress_settings_are_private();
	}

	/**
	 * VaultPress settings stay private from a sub-site's administrator.
	 */
	public function test_sub_site_admin_cannot_access_vaultpress_settings() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs multisite.' );
		}
		$site_id = self::factory()->blog->create();
		$user_id = self::factory()->user->create();
		add_user_to_blog( $site_id, $user_id, 'administrator' );
		switch_to_blog( $site_id );
		wp_set_current_user( $user_id );
		$this->assert_vaultpress_settings_are_private();
	}

	/**
	 * Assert that the endpoint rejects VaultPress settings that a filter whitelists.
	 */
	private function assert_vaultpress_settings_are_private() {
		$allow_vaultpress = static function ( $options ) {
			$options[] = 'vaultpress';
			return $options;
		};
		add_filter( 'jetpack_options_whitelist', $allow_vaultpress );

		try {
			foreach ( array( '', '&site_option=1' ) as $scope ) {
				$query = 'option_name=vaultpress' . $scope;
				$get   = $this->request( 'GET', $query );
				$post  = $this->request( 'POST', $query, 'test-fixture' );
				$this->assertWPError( $get );
				$this->assertSame( 'option_name_not_in_whitelist', $get->get_error_code() );
				$this->assertWPError( $post );
				$this->assertSame( 'option_name_not_in_whitelist', $post->get_error_code() );
			}
		} finally {
			remove_filter( 'jetpack_options_whitelist', $allow_vaultpress );
		}
	}

	/**
	 * Requests that change or read the network, or change the code or updates it runs.
	 *
	 * @return array[] Method, query string, option, whether it is a site option.
	 */
	public static function provide_network_requests() {
		return array(
			'read network option'  => array( 'GET', 'option_name=jetpack_protect_key&site_option=1', 'jetpack_protect_key', true ),
			'write network option' => array( 'POST', 'option_name=admin_email&site_option=1', 'admin_email', true ),
			'write network title'  => array( 'POST', 'option_name=blogname&site_option=1', 'blogname', true ),
			'write active_plugins' => array( 'POST', 'option_name=active_plugins&is_array=1', 'active_plugins', false ),
			'write stylesheet'     => array( 'POST', 'option_name=stylesheet', 'stylesheet', false ),
			'write uninstall hook' => array( 'POST', 'option_name=uninstall_plugins&is_array=1', 'uninstall_plugins', false ),
			'write plugin updates' => array( 'POST', 'option_name=jetpack_autoupdate_plugins&is_array=1', 'jetpack_autoupdate_plugins', false ),
			'write theme updates'  => array( 'POST', 'option_name=jetpack_autoupdate_themes&is_array=1', 'jetpack_autoupdate_themes', false ),
			'write core updates'   => array( 'POST', 'option_name=jetpack_autoupdate_core', 'jetpack_autoupdate_core', false ),
			'write language packs' => array( 'POST', 'option_name=jetpack_autoupdate_translations', 'jetpack_autoupdate_translations', false ),
			'write unlisted'       => array( 'POST', 'option_name=jetpack_scheduled_plugins_update', 'jetpack_scheduled_plugins_update', false ),
		);
	}

	/**
	 * The same requests, once for an administrator and once for a site token.
	 *
	 * @return array[] Whether to use a site token, then the request.
	 */
	public static function provide_requests_by_caller() {
		$rows = array();
		foreach ( self::provide_network_requests() as $name => $request ) {
			$rows[ "$name as admin" ]      = array_merge( array( false ), $request );
			$rows[ "$name as site token" ] = array_merge( array( true ), $request );
		}
		return $rows;
	}

	/**
	 * The same requests for an administrator, plus a site token on a single site.
	 *
	 * @return array[] Whether to use a site token, then the request.
	 */
	public static function provide_allowed_requests() {
		return array_filter(
			self::provide_requests_by_caller(),
			fn( $row ) => ! $row[0] || ! is_multisite()
		);
	}

	/**
	 * An administrator and a site token.
	 *
	 * @return array[] Whether to use a site token.
	 */
	public static function provide_callers() {
		return array(
			'admin'      => array( false ),
			'site token' => array( true ),
		);
	}

	/**
	 * A sub-site administrator or the sub-site's token can't use them.
	 *
	 * @dataProvider provide_requests_by_caller
	 *
	 * @param bool   $site_token   Whether to use a site token instead of an administrator.
	 * @param string $method       HTTP method.
	 * @param string $query        Query string.
	 * @param string $option       Option name.
	 * @param bool   $network_wide Whether the option is a site option.
	 */
	#[DataProvider( 'provide_requests_by_caller' )]
	public function test_sub_site_is_refused_on_multisite( $site_token, $method, $query, $option, $network_wide ) {
		$this->use_sub_site( $site_token );
		$before = $network_wide ? get_site_option( $option ) : get_option( $option );

		$result = $this->request( $method, $query, 'POST' === $method ? 'refused@example.com' : null );

		$this->assertWPError( $result );
		$this->assertSame( 'network_admin_required', $result->get_error_code() );
		$this->assertSame( 403, $result->get_error_data() );
		$this->assertSame( $before, $network_wide ? get_site_option( $option ) : get_option( $option ) );
	}

	/**
	 * A sub-site's token is refused even when a filter grants capabilities to the logged-out user.
	 *
	 * @dataProvider provide_network_requests
	 *
	 * @param string $method       HTTP method.
	 * @param string $query        Query string.
	 * @param string $option       Option name.
	 * @param bool   $network_wide Whether the option is a site option.
	 */
	#[DataProvider( 'provide_network_requests' )]
	public function test_sub_site_token_is_refused_when_user_0_has_caps( $method, $query, $option, $network_wide ) {
		$this->use_sub_site( true );
		add_filter(
			'user_has_cap',
			fn( $allcaps, $caps, $args, $user ) => 0 === $user->ID ? array_merge( $allcaps, array_fill_keys( $caps, true ) ) : $allcaps,
			10,
			4
		);
		$before = $network_wide ? get_site_option( $option ) : get_option( $option );

		$result = $this->request( $method, $query, 'POST' === $method ? 'refused@example.com' : null );

		$this->assertWPError( $result );
		$this->assertSame( 'network_admin_required', $result->get_error_code() );
		$this->assertSame( 403, $result->get_error_data() );
		$this->assertSame( $before, $network_wide ? get_site_option( $option ) : get_option( $option ) );
	}

	/**
	 * The main site's token can't use them either.
	 *
	 * @dataProvider provide_network_requests
	 *
	 * @param string $method       HTTP method.
	 * @param string $query        Query string.
	 * @param string $option       Option name.
	 * @param bool   $network_wide Whether the option is a site option.
	 */
	#[DataProvider( 'provide_network_requests' )]
	public function test_main_site_token_is_refused_on_multisite( $method, $query, $option, $network_wide ) {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs multisite.' );
		}
		wp_set_current_user( 0 );
		$before = $network_wide ? get_site_option( $option ) : get_option( $option );

		$result = $this->request( $method, $query, 'POST' === $method ? 'refused@example.com' : null );

		$this->assertWPError( $result );
		$this->assertSame( 'network_admin_required', $result->get_error_code() );
		$this->assertSame( 403, $result->get_error_data() );
		$this->assertSame( $before, $network_wide ? get_site_option( $option ) : get_option( $option ) );
	}

	/**
	 * A network administrator, a single-site administrator and a single site's token can still use them.
	 *
	 * @dataProvider provide_allowed_requests
	 *
	 * @param bool   $site_token   Whether to use a site token instead of an administrator.
	 * @param string $method       HTTP method.
	 * @param string $query        Query string.
	 * @param string $option       Option name.
	 * @param bool   $network_wide Whether the option is a site option.
	 */
	#[DataProvider( 'provide_allowed_requests' )]
	public function test_admin_and_site_token_are_allowed( $site_token, $method, $query, $option, $network_wide ) {
		if ( ! $site_token ) {
			$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
			if ( is_multisite() ) {
				grant_super_admin( $admin );
			}
			wp_set_current_user( $admin );
		}
		update_site_option( 'jetpack_protect_key', 'network-key' );
		$value = 'POST' === $method ? 'allowed@example.com' : null;

		$result = $this->request( $method, $query, $value );

		$saved = $network_wide ? get_site_option( $option ) : get_option( $option );
		if ( 'GET' === $method ) {
			$this->assertSame( array( 'option_value' => $saved ), $result );
		} elseif ( str_contains( $query, 'is_array=1' ) ) {
			// Hosts can filter in their own entries, such as wpcomsh adding plugins to active_plugins.
			$this->assertContains( $value, $saved );
		} else {
			$this->assertSame( $value, $saved );
		}
	}

	public function test_generic_option_endpoint_cannot_overwrite_paywall_rules() {
		$result = $this->request( 'POST', 'option_name=jetpack_paywall_rules', 'invalid' );

		$this->assertWPError( $result );
		$this->assertSame( 'option_name_not_in_whitelist', $result->get_error_code() );
	}

	/**
	 * A sub-site administrator or token can still change the settings core lets them change, and read the site's options.
	 *
	 * @dataProvider provide_callers
	 *
	 * @param bool $site_token Whether to use a site token instead of an administrator.
	 */
	#[DataProvider( 'provide_callers' )]
	public function test_sub_site_keeps_site_settings_on_multisite( $site_token ) {
		$this->use_sub_site( $site_token );

		$this->assertSame( array( 'option_value' => 'A new name' ), $this->request( 'POST', 'option_name=blogname', 'A new name' ) );
		$this->assertSame( array( 'option_value' => get_option( 'active_plugins' ) ), $this->request( 'GET', 'option_name=active_plugins' ) );
	}

	/**
	 * Each network capability covers only its own options.
	 */
	public function test_network_capabilities_cover_only_their_own_options() {
		$this->use_sub_site( false );
		$user = wp_get_current_user();
		$user->add_cap( 'manage_network_options' );

		$this->assertIsArray( $this->request( 'POST', 'option_name=admin_email&site_option=1', 'network@example.com' ) );
		$this->assertSame( 'network_admin_required', $this->request( 'POST', 'option_name=active_plugins&is_array=1', 'hello.php' )->get_error_code() );

		$user->add_cap( 'manage_network_plugins' );
		$this->assertIsArray( $this->request( 'POST', 'option_name=active_plugins&is_array=1', 'hello.php' ) );
		$this->assertSame( 'network_admin_required', $this->request( 'POST', 'option_name=stylesheet', 'twentytwenty' )->get_error_code() );
	}

	/**
	 * Switch to a new sub-site, as its token or as its administrator, who isn't a network administrator.
	 *
	 * @param bool $site_token Whether to use the site's token instead of an administrator.
	 */
	private function use_sub_site( $site_token ) {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs multisite.' );
		}
		$site_id = self::factory()->blog->create();
		$user_id = 0;
		if ( ! $site_token ) {
			$user_id = self::factory()->user->create();
			add_user_to_blog( $site_id, $user_id, 'administrator' );
		}
		switch_to_blog( $site_id );
		wp_set_current_user( $user_id );
	}

	/**
	 * Send a request to the endpoint for a method, as the current user.
	 *
	 * @param string      $method HTTP method.
	 * @param string      $query  Query string.
	 * @param string|null $value  Option value to send.
	 * @return array|WP_Error
	 */
	private function request( $method, $query, $value = null ) {
		$api = WPCOM_JSON_API::init();
		$api->setup_inputs(
			$method,
			'https://public-api.wordpress.com/rest/v1.1/sites/' . get_current_blog_id() . '/option?' . $query,
			null === $value ? null : http_build_query( array( 'option_value' => $value ) )
		);
		$api->token_details = array( 'blog_id' => get_current_blog_id() );

		$args     = array(
			'method'                  => $method,
			'path'                    => '/sites/%s/option',
			'stat'                    => 'option',
			'allow_jetpack_site_auth' => true,
			'query_parameters'        => array(
				'option_name' => '(string)',
				'site_option' => '(bool=false)',
				'is_array'    => '(bool=false)',
			),
			'request_format'          => array( 'option_value' => '(string|object)' ),
		);
		$endpoint = 'GET' === $method ? new WPCOM_JSON_API_Get_Option_Endpoint( $args ) : new WPCOM_JSON_API_Update_Option_Endpoint( $args );

		return $endpoint->callback( '', get_current_blog_id() );
	}
}
