<?php
/**
 * Tests for multisite permission checks in the plugins endpoints.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/update.php';
require_once JETPACK__PLUGIN_DIR . 'class.json-api.php';
require_once JETPACK__PLUGIN_DIR . 'class.json-api-endpoints.php';

/**
 * Tests for multisite permission checks in the plugins endpoints.
 *
 * @covers \Jetpack_JSON_API_Plugins_Endpoint
 * @covers \Jetpack_JSON_API_Plugins_Modify_Endpoint
 * @covers \Jetpack_JSON_API_Plugins_New_Endpoint
 * @covers \Jetpack_JSON_API_Plugins_Replace_Endpoint
 */
#[CoversClass( Jetpack_JSON_API_Plugins_Endpoint::class )]
#[CoversClass( Jetpack_JSON_API_Plugins_Modify_Endpoint::class )]
#[CoversClass( Jetpack_JSON_API_Plugins_New_Endpoint::class )]
#[CoversClass( Jetpack_JSON_API_Plugins_Replace_Endpoint::class )]
class Jetpack_JSON_API_Plugins_Modify_Endpoint_Test extends WP_UnitTestCase {
	use WP_UnitTestCase_Fix;

	/**
	 * The HTTP host before the test.
	 *
	 * @var string|null
	 */
	private $http_host;

	/**
	 * The test plugin's file, relative to the plugins directory.
	 *
	 * @var string
	 */
	private $plugin;

	/**
	 * How many outgoing HTTP requests the code under test tried.
	 *
	 * @var int
	 */
	private $http_requests = 0;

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

		// A unique single-file plugin, so parallel runs sharing the plugins directory don't collide.
		$this->plugin = 'jp-network-wide-' . strtolower( wp_generate_password( 8, false ) ) . '.php';
		file_put_contents( WP_PLUGIN_DIR . '/' . $this->plugin, "<?php\n/*\n * Plugin Name: Network Wide Test\n */\n" );
		wp_cache_delete( 'plugins', 'plugins' );

		// Never download anything; count the attempts. Core raises a warning for a WP_Error, but not for a 500.
		add_filter(
			'pre_http_request',
			function () {
				++$this->http_requests;
				return array(
					'headers'  => array(),
					'body'     => '',
					'response' => array(
						'code'    => 500,
						'message' => 'Blocked in tests.',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			}
		);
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
		wp_delete_file( WP_PLUGIN_DIR . '/' . $this->plugin );
		wp_cache_delete( 'plugins', 'plugins' );
		parent::tear_down();
		// Creating a sub-site leaves its permalink structure in the global rewrite object.
		$GLOBALS['wp_rewrite']->init();
	}

	/**
	 * Network-wide activation and deactivation, each from a site token with and without capabilities granted to user 0.
	 *
	 * @return array[] Whether to activate, then whether to grant capabilities to user 0.
	 */
	public static function provide_site_token_network_wide_changes() {
		return array(
			'activate'                     => array( true, false ),
			'deactivate'                   => array( false, false ),
			'activate with granted caps'   => array( true, true ),
			'deactivate with granted caps' => array( false, true ),
		);
	}

	/**
	 * A sub-site's token can't activate or deactivate plugins network-wide.
	 *
	 * @dataProvider provide_site_token_network_wide_changes
	 *
	 * @param bool $activate   Whether to activate rather than deactivate.
	 * @param bool $grant_caps Whether a filter grants network capabilities to user 0.
	 */
	#[DataProvider( 'provide_site_token_network_wide_changes' )]
	public function test_site_token_is_refused_network_wide_on_multisite( $activate, $grant_caps ) {
		$this->use_sub_site( true );
		if ( ! $activate ) {
			activate_plugin( $this->plugin, '', true );
		}
		if ( $grant_caps ) {
			add_filter(
				'user_has_cap',
				fn( $allcaps ) => array_merge(
					$allcaps,
					array(
						'manage_network_plugins' => true,
						'activate_plugins'       => true,
					)
				)
			);
		}

		$result = $this->request( $activate, true );

		$this->assertWPError( $result );
		$this->assertSame( 'unauthorized', $result->get_error_code() );
		$this->assertSame( 403, $result->get_error_data() );
		$this->assertSame( ! $activate, is_plugin_active_for_network( $this->plugin ) );
	}

	/**
	 * The main site's token can't activate plugins network-wide either.
	 */
	public function test_main_site_token_is_refused_network_wide() {
		$this->use_main_site();

		$result = $this->request( true, true );

		$this->assertWPError( $result );
		$this->assertSame( 'unauthorized', $result->get_error_code() );
		$this->assertSame( 403, $result->get_error_data() );
		$this->assertFalse( is_plugin_active_for_network( $this->plugin ) );
	}

	/**
	 * Activation and deactivation.
	 *
	 * @return array[] Whether to activate.
	 */
	public static function provide_own_site_toggles() {
		return array(
			'activate'   => array( true ),
			'deactivate' => array( false ),
		);
	}

	/**
	 * A sub-site's token can still activate or deactivate a plugin on its own site.
	 *
	 * @dataProvider provide_own_site_toggles
	 *
	 * @param bool $activate Whether to activate rather than deactivate.
	 */
	#[DataProvider( 'provide_own_site_toggles' )]
	public function test_site_token_can_toggle_on_its_own_site( $activate ) {
		$this->use_sub_site( true );
		if ( ! $activate ) {
			activate_plugin( $this->plugin );
		}

		$this->assertIsArray( $this->request( $activate, false ) );
		$this->assertSame( $activate, is_plugin_active( $this->plugin ) );
		$this->assertFalse( is_plugin_active_for_network( $this->plugin ) );
	}

	/**
	 * A sub-site's token can still list plugins.
	 */
	public function test_site_token_can_list_on_its_own_site() {
		$this->use_sub_site( true );

		$result = $this->dispatch( Jetpack_JSON_API_Plugins_List_Endpoint::class, 'GET', '/sites/%s/plugins', null, null );

		$this->assertIsArray( $result );
		$this->assertContains( $this->plugin, array_column( $result['plugins'], 'plugin' ) );
	}

	/**
	 * Requests that change shared plugin files or network plugin settings.
	 *
	 * @return array[] Endpoint class, path, body, plugin in the path, and whether to grant capabilities to user 0.
	 */
	public static function provide_shared_changes() {
		$changes = array(
			'update action'              => array( Jetpack_JSON_API_Plugins_Modify_Endpoint::class, '/sites/%s/plugins/%s', array( 'action' => 'update' ), '{plugin}' ),
			'update path'                => array( Jetpack_JSON_API_Plugins_Modify_v1_2_Endpoint::class, '/sites/%s/plugins/%s/update/', array(), '{plugin}' ),
			'bulk update action'         => array(
				Jetpack_JSON_API_Plugins_Modify_Endpoint::class,
				'/sites/%s/plugins',
				array(
					'action'  => 'update',
					'plugins' => array( '{plugin}' ),
				),
				null,
			),
			'install action'             => array( Jetpack_JSON_API_Plugins_Modify_Endpoint::class, '/sites/%s/plugins/%s', array( 'action' => 'install' ), '{plugin}' ),
			'delete action'              => array( Jetpack_JSON_API_Plugins_Modify_Endpoint::class, '/sites/%s/plugins/%s', array( 'action' => 'delete' ), '{plugin}' ),
			'update_translations action' => array( Jetpack_JSON_API_Plugins_Modify_Endpoint::class, '/sites/%s/plugins/%s', array( 'action' => 'update_translations' ), '{plugin}' ),
			'autoupdate toggle'          => array( Jetpack_JSON_API_Plugins_Modify_v1_2_Endpoint::class, '/sites/%s/plugins/%s', array( 'autoupdate' => true ), '{plugin}' ),
			'install endpoint'           => array( Jetpack_JSON_API_Plugins_Install_Endpoint::class, '/sites/%s/plugins/%s/install', array(), 'jp-not-installed-plugin' ),
			'delete endpoint'            => array( Jetpack_JSON_API_Plugins_Delete_Endpoint::class, '/sites/%s/plugins/%s/delete', array(), '{plugin}' ),
			'new endpoint'               => array( Jetpack_JSON_API_Plugins_New_Endpoint::class, '/sites/%s/plugins/new', array(), null ),
			'replace endpoint'           => array( Jetpack_JSON_API_Plugins_Replace_Endpoint::class, '/sites/%s/plugins/replace', array(), null ),
		);

		$rows = array();
		foreach ( $changes as $name => $change ) {
			$rows[ $name ]                        = array_merge( $change, array( false ) );
			$rows[ $name . ' with granted caps' ] = array_merge( $change, array( true ) );
		}
		return $rows;
	}

	/**
	 * A sub-site's token can't change shared plugin files or network plugin settings.
	 *
	 * @dataProvider provide_shared_changes
	 *
	 * @param string      $endpoint_class Endpoint class.
	 * @param string      $path           Endpoint path.
	 * @param array       $body           Request body.
	 * @param string|null $plugin         Plugin in the path.
	 * @param bool        $grant_caps     Whether a filter grants plugin capabilities to user 0.
	 */
	#[DataProvider( 'provide_shared_changes' )]
	public function test_sub_site_token_is_refused_shared_changes( $endpoint_class, $path, $body, $plugin, $grant_caps ) {
		$this->use_sub_site( true );
		if ( $grant_caps ) {
			add_filter(
				'user_has_cap',
				fn( $allcaps ) => array_merge(
					$allcaps,
					array_fill_keys( array( 'install_plugins', 'update_plugins', 'delete_plugins', 'activate_plugins', 'manage_network_plugins', 'manage_network' ), true )
				)
			);
		}
		$auto_updates = get_site_option( 'auto_update_plugins', array() );

		$result = $this->dispatch( $endpoint_class, 'POST', $path, $body, $plugin );

		$this->assertWPError( $result );
		$this->assertSame( 'unauthorized', $result->get_error_code() );
		$this->assertSame( 403, $result->get_error_data() );
		$this->assertSame( 0, $this->http_requests );
		$this->assertFileExists( WP_PLUGIN_DIR . '/' . $this->plugin );
		$this->assertSame( $auto_updates, get_site_option( 'auto_update_plugins', array() ) );
	}

	/**
	 * Upload endpoints that a sub-site's token is refused.
	 *
	 * @return array[] Endpoint class and path.
	 */
	public static function provide_upload_endpoints() {
		return array(
			'new endpoint'     => array( Jetpack_JSON_API_Plugins_New_Endpoint::class, '/sites/%s/plugins/new' ),
			'replace endpoint' => array( Jetpack_JSON_API_Plugins_Replace_Endpoint::class, '/sites/%s/plugins/replace' ),
		);
	}

	/**
	 * A refused upload from a sub-site's token deletes the uploaded zip.
	 *
	 * @dataProvider provide_upload_endpoints
	 *
	 * @param string $endpoint_class Endpoint class.
	 * @param string $path           Endpoint path.
	 */
	#[DataProvider( 'provide_upload_endpoints' )]
	public function test_sub_site_token_refused_upload_deletes_zip( $endpoint_class, $path ) {
		$this->use_sub_site( true );
		$file = wp_upload_dir()['path'] . '/jp-refused-' . strtolower( wp_generate_password( 8, false ) ) . '.zip';
		file_put_contents( $file, 'PK' );
		$attachment_id = self::factory()->attachment->create_object(
			array(
				'file'           => $file,
				'post_mime_type' => 'application/zip',
				'post_author'    => 0,
			)
		);
		$this->assertSame( $file, get_attached_file( $attachment_id ) );

		$result = $this->dispatch(
			$endpoint_class,
			'POST',
			$path,
			array(
				'zip'  => array( array( 'id' => $attachment_id ) ),
				'slug' => 'jp-refused',
			),
			null
		);

		$this->assertWPError( $result );
		$this->assertSame( 'unauthorized', $result->get_error_code() );
		$this->assertNull( get_post( $attachment_id ) );
		$this->assertFileDoesNotExist( $file );
	}

	/**
	 * The main site's token can still update plugins.
	 */
	public function test_main_site_token_can_update() {
		$this->use_main_site();

		$result = $this->dispatch( Jetpack_JSON_API_Plugins_Modify_Endpoint::class, 'POST', '/sites/%s/plugins/%s', array( 'action' => 'update' ), '{plugin}' );

		$this->assertIsArray( $result );
	}

	/**
	 * The main site's token passes the check on plugin installs.
	 */
	public function test_main_site_token_is_not_refused_install() {
		$this->use_main_site();

		$result = $this->dispatch( Jetpack_JSON_API_Plugins_Install_Endpoint::class, 'POST', '/sites/%s/plugins/%s/install', array(), 'jp-not-installed-plugin' );

		// With no user on multisite, the installer itself refuses, after the token check.
		$this->assertWPError( $result );
		$this->assertSame( 'not_allowed', $result->get_error_code() );
	}

	/**
	 * Shared changes a network administrator can still make from a sub-site.
	 *
	 * @return array[] Endpoint class, path, body, and plugin in the path.
	 */
	public static function provide_network_admin_changes() {
		return array(
			'update action'     => array( Jetpack_JSON_API_Plugins_Modify_Endpoint::class, '/sites/%s/plugins/%s', array( 'action' => 'update' ), '{plugin}' ),
			'autoupdate toggle' => array( Jetpack_JSON_API_Plugins_Modify_v1_2_Endpoint::class, '/sites/%s/plugins/%s', array( 'autoupdate' => true ), '{plugin}' ),
			'install endpoint'  => array( Jetpack_JSON_API_Plugins_Install_Endpoint::class, '/sites/%s/plugins/%s/install', array(), 'jp-not-installed-plugin' ),
			'delete endpoint'   => array( Jetpack_JSON_API_Plugins_Delete_Endpoint::class, '/sites/%s/plugins/%s/delete', array(), '{plugin}' ),
		);
	}

	/**
	 * A network administrator on a sub-site is not refused shared changes.
	 *
	 * @dataProvider provide_network_admin_changes
	 *
	 * @param string      $endpoint_class Endpoint class.
	 * @param string      $path           Endpoint path.
	 * @param array       $body           Request body.
	 * @param string|null $plugin         Plugin in the path.
	 */
	#[DataProvider( 'provide_network_admin_changes' )]
	public function test_network_admin_is_not_refused_shared_changes( $endpoint_class, $path, $body, $plugin ) {
		$this->use_sub_site( false );
		$admin = self::factory()->user->create();
		grant_super_admin( $admin );
		wp_set_current_user( $admin );
		add_filter( 'filesystem_method', fn() => 'direct' );

		$result = $this->dispatch( $endpoint_class, 'POST', $path, $body, $plugin );

		$this->assertNotSame( 'unauthorized', is_wp_error( $result ) ? $result->get_error_code() : null );
	}

	/**
	 * A network administrator can still activate a plugin network-wide.
	 */
	public function test_network_admin_can_activate_network_wide() {
		$this->use_sub_site( false );
		$admin = self::factory()->user->create();
		grant_super_admin( $admin );
		wp_set_current_user( $admin );

		$this->assertIsArray( $this->request( true, true ) );
		$this->assertTrue( is_plugin_active_for_network( $this->plugin ) );
	}

	/**
	 * Switch to a new sub-site, as its token unless told otherwise.
	 *
	 * @param bool $site_token Whether to use the site's token.
	 */
	private function use_sub_site( $site_token ) {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs multisite.' );
		}
		$site_id = self::factory()->blog->create();
		switch_to_blog( $site_id );
		if ( $site_token ) {
			wp_set_current_user( 0 );
		}
	}

	/**
	 * Stay on the main site of the main network, as its token.
	 */
	private function use_main_site() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs multisite.' );
		}
		$this->assertTrue( is_main_site() && is_main_network() );
		wp_set_current_user( 0 );
	}

	/**
	 * Send a request to activate or deactivate the test plugin, as the current user.
	 *
	 * @param bool $active       Whether to activate rather than deactivate.
	 * @param bool $network_wide Whether to ask for the change network-wide.
	 * @return array|WP_Error
	 */
	private function request( $active, $network_wide ) {
		return $this->dispatch(
			Jetpack_JSON_API_Plugins_Modify_Endpoint::class,
			'POST',
			'/sites/%s/plugins/%s',
			array(
				'active'       => $active,
				'network_wide' => $network_wide,
			),
			'{plugin}'
		);
	}

	/**
	 * Send a request to a plugins endpoint for the current site, with its token when no user is logged in.
	 *
	 * @param string      $endpoint_class Endpoint class.
	 * @param string      $method         HTTP method.
	 * @param string      $path           Endpoint path, with `%s` for the site and the plugin.
	 * @param array|null  $body           Request body; `{plugin}` stands for the test plugin.
	 * @param string|null $plugin         Plugin in the path; `{plugin}` stands for the test plugin.
	 * @return array|WP_Error
	 */
	private function dispatch( $endpoint_class, $method, $path, $body, $plugin ) {
		$plugin  = '{plugin}' === $plugin ? $this->plugin : $plugin;
		$version = Jetpack_JSON_API_Plugins_Modify_v1_2_Endpoint::class === $endpoint_class ? 'v1.2' : 'v1.1';
		$url     = sprintf( $path, get_current_blog_id(), null === $plugin ? '' : rawurlencode( $plugin ) );
		if ( null !== $body ) {
			$body = str_replace( '{plugin}', $this->plugin, (string) wp_json_encode( (object) $body, JSON_UNESCAPED_SLASHES ) );
		}

		$api = WPCOM_JSON_API::init();
		$api->setup_inputs( $method, 'https://public-api.wordpress.com/rest/' . $version . $url, $body );
		$api->token_details = array( 'blog_id' => get_current_blog_id() );

		$endpoint = new $endpoint_class(
			array(
				'method'                  => $method,
				'path'                    => $path,
				'stat'                    => 'plugins:test',
				'min_version'             => ltrim( $version, 'v' ),
				'allow_jetpack_site_auth' => true,
				'request_format'          => array(
					'action'       => '(string) The action',
					'active'       => '(bool) Activate or deactivate the plugin',
					'autoupdate'   => '(bool) Whether or not to automatically update the plugin',
					'network_wide' => '(bool) Do action network wide (default value: false)',
					'plugins'      => '(array) A list of plugin ids to modify',
					'zip'          => '(array) Reference to an uploaded plugin zip file',
					'slug'         => '(string) The plugin slug the zip must resolve to',
				),
				'response_format'         => Jetpack_JSON_API_Plugins_Endpoint::$_response_format,
			)
		);

		return $endpoint->callback( '', get_current_blog_id(), $plugin );
	}
}
