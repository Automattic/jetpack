<?php
/**
 * Tests for the notice plugins.php shows after a WordPress.com plugin upload.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Jetpack_Mu_Wpcom;
use PHPUnit\Framework\Attributes\DataProvider;

require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/wpcom-plugins/wpcom-plugin-uploaded-notice.php';

/**
 * Class Wpcom_Plugin_Uploaded_Notice_Test
 */
class Wpcom_Plugin_Uploaded_Notice_Test extends \WorDBless\BaseTestCase {

	private const PLUGIN_FILE = 'hello-dolly/hello.php';

	/**
	 * Lands an administrator on plugins.php with one inactive plugin installed.
	 */
	public function set_up() {
		parent::set_up();

		global $pagenow;
		$pagenow = 'plugins.php';

		// get_plugins() answers from this cache before reading WP_PLUGIN_DIR.
		wp_cache_set( 'plugins', array( '' => array( self::PLUGIN_FILE => array( 'Name' => 'Hello Dolly' ) ) ), 'plugins' );
		update_option( 'active_plugins', array() );

		$admin_id = wp_insert_user(
			array(
				'user_login' => 'uploader',
				'user_pass'  => 'pass',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $admin_id );
	}

	/**
	 * Restores global request state.
	 */
	public function tear_down() {
		global $pagenow;
		$pagenow = 'index.php';

		unset( $_GET['wpcom_plugin_uploaded'] );
		wp_cache_delete( 'plugins', 'plugins' );
		delete_option( 'active_plugins' );
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	/**
	 * Renders the notice for the given plugin file.
	 *
	 * @param string $plugin_file Value of the query flag.
	 * @return string
	 */
	private function render( $plugin_file ) {
		$_GET['wpcom_plugin_uploaded'] = $plugin_file;

		ob_start();
		wpcom_plugin_uploaded_render_notice();
		return ob_get_clean();
	}

	/**
	 * An inactive uploaded plugin gets core's message and an Activate link core's plugins.php accepts.
	 */
	public function test_shows_activate_link_for_inactive_plugin() {
		$output = $this->render( self::PLUGIN_FILE );

		$this->assertStringContainsString( 'Plugin installed successfully.', $output );
		$this->assertSame( 1, preg_match( '/href="([^"]+)"/', $output, $matches ) );

		wp_parse_str( (string) wp_parse_url( html_entity_decode( $matches[1] ), PHP_URL_QUERY ), $query );
		$this->assertSame( 'activate', $query['action'] );
		$this->assertSame( self::PLUGIN_FILE, $query['plugin'] );
		$this->assertNotFalse( wp_verify_nonce( $query['_wpnonce'], 'activate-plugin_' . self::PLUGIN_FILE ) );
	}

	/**
	 * Nothing is shown when the plugin can't or needn't be activated.
	 *
	 * @dataProvider provide_hidden_cases
	 *
	 * @param string $plugin_file Value of the query flag.
	 * @param string $state       What to change about the site before rendering.
	 */
	#[DataProvider( 'provide_hidden_cases' )]
	public function test_shows_nothing( $plugin_file, $state ) {
		if ( 'active' === $state ) {
			update_option( 'active_plugins', array( self::PLUGIN_FILE ) );
		} elseif ( 'subscriber' === $state ) {
			wp_get_current_user()->set_role( 'subscriber' );
		}

		$this->assertSame( '', $this->render( $plugin_file ) );
	}

	/**
	 * Cases where the notice must stay hidden.
	 *
	 * @return array
	 */
	public static function provide_hidden_cases() {
		return array(
			'unknown plugin'       => array( 'not-installed/not-installed.php', '' ),
			'already active'       => array( self::PLUGIN_FILE, 'active' ),
			'user cannot activate' => array( self::PLUGIN_FILE, 'subscriber' ),
		);
	}

	/**
	 * The flag is stripped from the address bar, so a reload doesn't repeat the notice.
	 */
	public function test_flag_is_removable_query_arg() {
		$this->assertContains( 'wpcom_plugin_uploaded', wp_removable_query_args() );
	}
}
