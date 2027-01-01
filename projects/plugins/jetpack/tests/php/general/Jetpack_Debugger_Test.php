<?php
/**
 * Tests the Jetpack_Debugger class.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Connection\Plugin as Connection_Plugin;
use Automattic\Jetpack\Connection\Plugin_Storage;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Test class for the debugger's disconnect link.
 *
 * @covers \Jetpack_Debugger
 */
#[CoversClass( Jetpack_Debugger::class )]
class Jetpack_Debugger_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Whether a followed link reached the disconnect.
	 *
	 * @var bool
	 */
	private $disconnected = false;

	/**
	 * Where a followed link redirected to, if it redirected.
	 *
	 * @var string|null
	 */
	private $redirected_to = null;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		// Rendering the page and removing a user both send requests.
		add_filter(
			'pre_http_request',
			static function () {
				return new WP_Error( 'offline', 'No requests in tests.' );
			}
		);
		require_once JETPACK__PLUGIN_DIR . '_inc/lib/debugger.php';
		$this->mock_connection();
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		unset( $_GET['nonce'], $_GET['disconnect'], $_GET['connection_kept'] );
		Plugin_Storage::delete( 'jetpack-boost' );
		$this->remove_mock_connection();
		parent::tear_down();
	}

	/**
	 * Connect the current site, with an owner: WordPress.com-hosted sites need one to count as connected.
	 */
	private function mock_connection() {
		$owner = self::factory()->user->create( array( 'role' => 'administrator' ) );
		Jetpack_Options::update_option( 'id', 1234 );
		Jetpack_Options::update_option( 'blog_token', 'asdasd.123123' );
		Jetpack_Options::update_option( 'master_user', $owner );
		Jetpack_Options::update_option( 'user_tokens', array( $owner => "honey.badger.$owner" ) );
		Jetpack::connection()->reset_connection_status();
	}

	/**
	 * Disconnect the current site.
	 */
	private function remove_mock_connection() {
		Jetpack_Options::delete_option( array( 'id', 'blog_token', 'master_user', 'user_tokens' ) );
		Jetpack::connection()->reset_connection_status();
	}

	/**
	 * Create a site, connect it and switch to it.
	 *
	 * @param int         $user_id User to add to the site.
	 * @param string|null $role    The user's role there, null to not add it.
	 */
	private function switch_to_new_site( $user_id, $role ) {
		$site = self::factory()->blog->create();
		if ( $role ) {
			add_user_to_blog( $site, $user_id, $role );
		}
		switch_to_blog( $site );
		$this->mock_connection();
	}

	/**
	 * Disconnect the site switched to, and switch back.
	 */
	private function leave_site() {
		$this->remove_mock_connection();
		restore_current_blog();
	}

	/**
	 * Create a user and make it the current one.
	 *
	 * @param string $role Role on the main site.
	 * @return int User ID.
	 */
	private function log_in_as( $role ) {
		$user_id = self::factory()->user->create( array( 'role' => $role ) );
		wp_set_current_user( $user_id );
		return $user_id;
	}

	/**
	 * Nonce from the disconnect link the debugger page shows the current user.
	 *
	 * @return string[] Empty when the page shows no link.
	 */
	private function nonces_from_debugger_page() {
		ob_start();
		Jetpack_Debugger::jetpack_debug_display_handler();
		$page = ob_get_clean();

		preg_match( '/disconnect=1(?:&|&amp;|&#038;)nonce=([a-z0-9]+)/', $page, $matches );
		return isset( $matches[1] ) ? array( $matches[1] ) : array();
	}

	/**
	 * Follow the disconnect link with each nonce.
	 *
	 * @param array $nonces Nonces to try, null for a link without one.
	 * @return bool Whether the site was disconnected.
	 * @throws RuntimeException When something other than the disconnect threw.
	 */
	private function follow_disconnect_link( $nonces ) {
		$this->disconnected  = false;
		$this->redirected_to = null;
		$stop                = array( $this, 'stop_disconnect' );
		$stop_redirect       = array( $this, 'stop_redirect' );
		add_action( 'jetpack_site_before_disconnected', $stop );
		add_filter( 'wp_redirect', $stop_redirect );

		$_GET['disconnect'] = '1';
		foreach ( $nonces as $nonce ) {
			unset( $_GET['nonce'] );
			if ( null !== $nonce ) {
				$_GET['nonce'] = $nonce;
			}
			try {
				Jetpack_Debugger::disconnect_and_redirect();
			} catch ( RuntimeException $e ) {
				if ( ! in_array( $e->getMessage(), array( 'disconnecting', 'redirecting' ), true ) ) {
					throw $e;
				}
			}
		}

		remove_action( 'jetpack_site_before_disconnected', $stop );
		remove_filter( 'wp_redirect', $stop_redirect );
		return $this->disconnected;
	}

	/**
	 * Note where the handler redirects, and stop before its exit.
	 *
	 * @param string $location Redirect target.
	 * @throws RuntimeException Always.
	 * @return never
	 */
	public function stop_redirect( $location ) {
		$this->redirected_to = $location;
		throw new RuntimeException( 'redirecting' );
	}

	/**
	 * Note the disconnect, and stop before the WordPress.com request and the handler's exit.
	 *
	 * @throws RuntimeException Always.
	 * @return never
	 */
	public function stop_disconnect() {
		$this->disconnected = true;
		throw new RuntimeException( 'disconnecting' );
	}

	/**
	 * The link the debugger page shows works for a user allowed to disconnect the site.
	 */
	public function test_link_on_debugger_page_disconnects() {
		$this->log_in_as( 'administrator' );

		$nonces = $this->nonces_from_debugger_page();

		$this->assertCount( 1, $nonces );
		$this->assertTrue( $this->follow_disconnect_link( $nonces ) );
	}

	/**
	 * When another plugin keeps the connection, the link returns to the page, which names that plugin.
	 */
	public function test_link_kept_by_another_plugin_returns_to_page_naming_it() {
		$this->log_in_as( 'administrator' );
		$nonces = $this->nonces_from_debugger_page();
		( new Connection_Plugin( 'jetpack-boost' ) )->add( 'Jetpack Boost' );

		$this->assertFalse( $this->follow_disconnect_link( $nonces ) );
		$this->assertTrue( Jetpack::is_connection_ready() );
		$this->assertStringContainsString( 'page=jetpack-debugger', (string) $this->redirected_to );
		$this->assertStringContainsString( 'connection_kept=1', (string) $this->redirected_to );

		$_GET['connection_kept'] = '1';
		ob_start();
		Jetpack_Debugger::jetpack_debug_display_handler();
		$this->assertStringContainsString( 'Jetpack Boost also uses the connection', ob_get_clean() );
	}

	/**
	 * The link does nothing for an administrator the site does not let disconnect.
	 */
	public function test_does_not_disconnect_when_disconnect_capability_is_denied() {
		$this->log_in_as( 'administrator' );
		$nonces = $this->nonces_from_debugger_page();
		add_filter(
			'jetpack_disconnect_cap',
			static function () {
				return array( 'do_not_allow' );
			}
		);

		$this->assertCount( 1, $nonces );
		$this->assertFalse( $this->follow_disconnect_link( $nonces ) );
	}

	/**
	 * The link does nothing for a user who can no longer disconnect the site.
	 */
	public function test_does_not_disconnect_for_user_who_cannot_disconnect() {
		$this->log_in_as( 'administrator' );
		$nonces = $this->nonces_from_debugger_page();
		wp_get_current_user()->set_role( 'subscriber' );

		$this->assertCount( 1, $nonces );
		$this->assertFalse( $this->follow_disconnect_link( $nonces ) );
	}

	/**
	 * The link does nothing without a valid nonce.
	 */
	public function test_does_not_disconnect_without_valid_nonce() {
		$this->log_in_as( 'administrator' );

		$this->assertFalse( $this->follow_disconnect_link( array( 'invalid', null ) ) );
	}

	/**
	 * A link from one site of a network does nothing on another site.
	 *
	 * @dataProvider roles_on_other_site
	 * @param string|null $role_on_other_site Role on the other site, null for none.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'roles_on_other_site' )]
	public function test_link_from_one_site_does_not_disconnect_another( $role_on_other_site ) {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs multisite.' );
		}

		$user_id = $this->log_in_as( 'subscriber' );

		$this->switch_to_new_site( $user_id, 'administrator' );
		$nonces = $this->nonces_from_debugger_page();
		$this->leave_site();
		$this->assertCount( 1, $nonces );
		$nonces[] = wp_create_nonce( 'jp_disconnect' );

		$this->switch_to_new_site( $user_id, $role_on_other_site );
		$connected      = Jetpack::is_connection_ready();
		$can_disconnect = current_user_can( 'jetpack_disconnect' );
		$disconnected   = $this->follow_disconnect_link( $nonces );
		$this->leave_site();

		$this->assertTrue( $connected );
		$this->assertSame( 'administrator' === $role_on_other_site, $can_disconnect );
		$this->assertFalse( $disconnected );
	}

	/**
	 * Another site's own link does nothing for someone who is no longer a user there.
	 */
	public function test_link_on_another_site_does_nothing_for_removed_user() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs multisite.' );
		}

		$user_id = $this->log_in_as( 'administrator' );

		$this->switch_to_new_site( $user_id, 'administrator' );
		$nonces = $this->nonces_from_debugger_page();
		remove_user_from_blog( $user_id, get_current_blog_id() );
		// Reload the user, which still holds the removed role.
		wp_set_current_user( 0 );
		wp_set_current_user( $user_id );
		$disconnected = $this->follow_disconnect_link( $nonces );
		$this->leave_site();

		$this->assertCount( 1, $nonces );
		$this->assertFalse( $disconnected );
	}

	/**
	 * The link shown on another site of a network disconnects that site, for an administrator of only that site.
	 */
	public function test_link_on_another_site_disconnects_that_site() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs multisite.' );
		}

		$user_id = $this->log_in_as( 'subscriber' );

		$this->switch_to_new_site( $user_id, 'administrator' );
		$disconnected = $this->follow_disconnect_link( $this->nonces_from_debugger_page() );
		$this->leave_site();

		$this->assertTrue( $disconnected );
	}

	/**
	 * Data provider.
	 *
	 * @return array
	 */
	public static function roles_on_other_site() {
		return array(
			'not a member'  => array( null ),
			'administrator' => array( 'administrator' ),
		);
	}
}
