<?php

namespace Automattic\Jetpack\My_Jetpack;

use Automattic\Jetpack\Connection\Tokens;
use Automattic\Jetpack\My_Jetpack\Products\Videopress;
use Jetpack_Options;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WorDBless\Options as WorDBless_Options;
use WorDBless\Users as WorDBless_Users;

/**
 * Unit tests for the REST API endpoints.
 *
 * @package automattic/my-jetpack
 * @see \Automattic\Jetpack\My_Jetpack\Rest_Products
 */
class Videopress_Product_Test extends TestCase {

	/**
	 * The current user id.
	 *
	 * @var int
	 */
	private static $user_id;

	/**
	 * Setting up the test.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->install_mock_plugins();
		wp_cache_delete( 'plugins', 'plugins' );

		self::$user_id = wp_insert_user(
			array(
				'user_login' => 'test_admin',
				'user_pass'  => '123',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( self::$user_id );
	}

	/**
	 * Installs the mock plugin present in the test assets folder as if it was the Boost plugin
	 *
	 * @return void
	 */
	public function install_mock_plugins() {
		$plugin_dir = WP_PLUGIN_DIR . '/' . Videopress::$plugin_slug;
		if ( ! file_exists( $plugin_dir ) ) {
			mkdir( $plugin_dir, 0777, true );
		}
		if ( ! file_exists( WP_PLUGIN_DIR . '/jetpack' ) ) {
			mkdir( WP_PLUGIN_DIR . '/jetpack', 0777, true );
		}
		copy( __DIR__ . '/assets/videopress-mock-plugin.txt', WP_PLUGIN_DIR . '/jetpack-videopress/jetpack-videopress.php' );
		copy( __DIR__ . '/assets/jetpack-mock-plugin.txt', WP_PLUGIN_DIR . '/jetpack/jetpack.php' );
	}

	/**
	 * Returning the environment into its initial state.
	 */
	public function tearDown(): void {
		parent::tearDown();
		WorDBless_Options::init()->clear_options();
		WorDBless_Users::init()->clear_all_users();
	}

	/**
	 * Tests with Jetpack active
	 */
	public function test_if_jetpack_active_return_false() {
		activate_plugins( 'jetpack/jetpack.php' );
		$this->assertTrue( Videopress::is_plugin_active() );
	}

	/**
	 * Tests with Videopress active
	 */
	public function test_if_jetpack_inactive_and_videopress_active_return_true() {
		deactivate_plugins( 'jetpack/jetpack.php' );
		activate_plugins( Videopress::get_installed_plugin_filename() );
		$this->assertTrue( Videopress::is_plugin_active() );
	}

	/**
	 * Tests with both inactive
	 */
	public function test_if_jetpack_inactive_and_videopress_inactive_return_false() {
		deactivate_plugins( 'jetpack/jetpack.php' );
		deactivate_plugins( Videopress::get_installed_plugin_filename() );
		$this->assertFalse( Videopress::is_plugin_active() );
	}

	/**
	 * Tests Videopress Manage URL with Videopress plugin
	 */
	public function test_videopress_manage_url_with_videopress() {
		deactivate_plugins( 'jetpack/jetpack.php' );
		activate_plugins( Videopress::get_installed_plugin_filename() );
		\Automattic\Jetpack\VideoPress\Initializer::update_init_options( array( 'admin_ui' => true ) );
		$this->assertSame( admin_url( 'admin.php?page=jetpack-videopress' ), Videopress::get_manage_url() );
	}

	/**
	 * Tests Videopress Post Activation URL with Jetpack disconected
	 */
	public function test_videopress_post_activation_url_with_jetpack_disconnected() {
		activate_plugins( 'jetpack/jetpack.php' );
		deactivate_plugins( Videopress::get_installed_plugin_filename() );
		$this->assertSame( '', Videopress::get_post_activation_url() );
	}

	/**
	 * Tests Videopress Post Activation URL with Videopress disconected
	 */
	public function test_videopress_post_activation_url_with_videopress_disconnected() {
		deactivate_plugins( 'jetpack/jetpack.php' );
		activate_plugins( Videopress::get_installed_plugin_filename() );
		$this->assertSame( '', Videopress::get_post_activation_url() );
	}

	/**
	 * Tests Videopress Post Activation URL with Jetpack conected
	 */
	public function test_videopress_post_activation_url_with_jetpack_connected() {
		// Mock site connection.
		( new Tokens() )->update_blog_token( 'test.test.1' );
		( new Tokens() )->update_user_token( self::$user_id, 'test.test.' . self::$user_id, true );
		Jetpack_Options::update_option( 'id', 123 );

		activate_plugins( 'jetpack/jetpack.php' );
		deactivate_plugins( Videopress::get_installed_plugin_filename() );
		$this->assertSame( '', Videopress::get_post_activation_url() );
	}

	/**
	 * Tests Videopress Post Activation URL with Videopress conected
	 */
	public function test_videopress_post_activation_url_with_videopress_connected() {
		// Mock site connection.
		( new Tokens() )->update_blog_token( 'test.test.1' );
		( new Tokens() )->update_user_token( self::$user_id, 'test.test.' . self::$user_id, true );
		Jetpack_Options::update_option( 'id', 123 );

		deactivate_plugins( 'jetpack/jetpack.php' );
		activate_plugins( Videopress::get_installed_plugin_filename() );
		$this->assertSame( '', Videopress::get_post_activation_url() );
	}

	/**
	 * Data provider for test_activation_uses_the_standalone_plugin_only_without_jetpack.
	 */
	public static function provide_jetpack_plugin_states() {
		return array(
			'Jetpack plugin active'   => array( true, false ),
			'Jetpack plugin inactive' => array( false, true ),
		);
	}

	/**
	 * @dataProvider provide_jetpack_plugin_states
	 *
	 * @param bool $jetpack  Whether the Jetpack plugin is active.
	 * @param bool $expected Whether activation uses the standalone plugin.
	 */
	#[DataProvider( 'provide_jetpack_plugin_states' )]
	public function test_activation_uses_the_standalone_plugin_only_without_jetpack( $jetpack, $expected ) {
		update_option( 'active_plugins', $jetpack ? array( 'jetpack/jetpack.php' ) : array() );

		$this->assertSame( $expected, Videopress::should_use_standalone_plugin() );
	}

	/**
	 * An installed but inactive standalone plugin stays off when the Jetpack plugin is active.
	 */
	public function test_activate_plugin_leaves_an_inactive_standalone_plugin_off_with_jetpack() {
		update_option( 'active_plugins', array( 'jetpack/jetpack.php' ) );

		Videopress::activate_plugin();

		$this->assertFalse( Videopress::is_standalone_plugin_active() );
	}

	/**
	 * With the standalone plugin active and the module off, a site with no owner reads Inactive, as one with an owner does.
	 */
	public function test_status_without_user_connection_with_the_module_off() {
		( new Tokens() )->update_blog_token( 'test.test.1' );
		Jetpack_Options::update_option( 'id', 123 );
		update_option( 'active_plugins', array( 'jetpack/jetpack.php', Videopress::get_installed_plugin_filename() ) );

		$this->assertSame( Products::STATUS_USER_CONNECTION_ERROR, Videopress::get_status() );
		$this->assertSame( Products::STATUS_MODULE_DISABLED, Videopress::get_status_without_account() );
	}
}
