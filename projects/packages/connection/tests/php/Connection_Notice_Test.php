<?php
/**
 * The nonce handler tests.
 *
 * @package automattic/jetpack-connection
 */

namespace Automattic\Jetpack\Connection;

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Status\Cache as StatusCache;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The nonce handler tests.
 */
class Connection_Notice_Test extends TestCase {

	/**
	 * Handle of the script that mounts the transfer flow.
	 */
	const OWNER_SCRIPT_HANDLE = 'jetpack-connection-delete-owner-notice';

	/**
	 * The text of the body shown where the owner cannot be changed.
	 */
	const CANNOT_TRANSFER_TEXT = 'The connection owner cannot be changed from this page.';

	/**
	 * Database query filter.
	 *
	 * @var callable
	 */
	private $users_query_filter;

	/**
	 * Filters added by a test, keyed by hook.
	 *
	 * @var callable[]
	 */
	private $filters = array();

	/**
	 * Fake users created by the tests.
	 *
	 * @var array
	 */
	private $fake_users = array();

	/**
	 * Initialize the hooks to reset memoized connection properties.
	 */
	public static function setUpBeforeClass(): void {
		// Use reflection to call the private method that sets up cache invalidation hooks.
		$manager    = new Manager();
		$reflection = new \ReflectionClass( $manager );
		$method     = $reflection->getMethod( 'add_connection_status_invalidation_hooks' );
		// @todo Remove this call once we no longer need to support PHP <8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		$method->invoke( $manager );
	}

	/**
	 * Testing the "need to connect first" notice.
	 */
	public function test_delete_user_connect_notice() {
		$tokens = \Jetpack_Options::get_option( 'user_tokens' );
		\Jetpack_Options::update_option( 'user_tokens', array_slice( $tokens, 0, 1, true ) );

		$notice = new Connection_Notice();

		ob_start();
		$notice->delete_user_update_connection_owner_notice();
		$output = ob_get_clean();

		$this->assertMatchesRegularExpression( '#Connect to WordPress.com#i', $output );
		$this->assertMatchesRegularExpression( '#https:\/\/jetpack\.wordpress\.com\/jetpack\.authorize\/1\/\?response_type=code#i', $output ); // phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText
		$this->assertFalse( wp_script_is( self::OWNER_SCRIPT_HANDLE, 'enqueued' ) );
		$this->assertStringContainsString( 'from=delete_connection_owner_notice', $output );

		// Back to the Users list, never to this screen and its nonce.
		preg_match( "#href='([^']*jetpack\.authorize[^']*)'#", $output, $matches );
		wp_parse_str( (string) wp_parse_url( html_entity_decode( $matches[1], ENT_QUOTES | ENT_HTML5 ), PHP_URL_QUERY ), $authorize_args );
		wp_parse_str( (string) wp_parse_url( $authorize_args['redirect_uri'], PHP_URL_QUERY ), $return_args );
		$this->assertSame( admin_url( 'users.php' ), $return_args['redirect'] );

		\Jetpack_Options::update_option( 'user_tokens', $tokens );
	}

	/**
	 * Testing the "choose new owner" notice.
	 */
	public function test_delete_user_change_owner_notice() {
		$output = $this->render_notice();

		$this->assertStringContainsString( 'id="jetpack-delete-owner-notice-transfer"', $output );
		$this->assertStringNotContainsString( self::CANNOT_TRANSFER_TEXT, $output );
		$this->assertTrue( wp_script_is( self::OWNER_SCRIPT_HANDLE, 'enqueued' ) );
	}

	/**
	 * Where the owner cannot be changed, the notice says so instead of offering a transfer.
	 *
	 * @dataProvider provide_untransferable_sites
	 *
	 * @param array    $constants    Constants that describe the host.
	 * @param int|null $anchor_wpcom The WordPress.com user ID ownership is locked to, if any.
	 * @param array    $filters      Callbacks to add, keyed by hook.
	 */
	#[DataProvider( 'provide_untransferable_sites' )]
	public function test_delete_user_cannot_transfer_notice( $constants, $anchor_wpcom, $filters = array() ) {
		foreach ( $constants as $name => $value ) {
			Constants::set_constant( $name, $value );
		}
		foreach ( $filters as $hook => $callback ) {
			add_filter( $hook, $callback );
			$this->filters[ $hook ] = $callback;
		}
		if ( $anchor_wpcom ) {
			Protected_Owner::set( $anchor_wpcom, $this->fake_users[0] );
			Utils::set_wpcom_user_id( $this->fake_users[0], $anchor_wpcom );
		}

		$output = $this->render_notice();

		$this->assertStringContainsString( self::CANNOT_TRANSFER_TEXT, $output );
		$this->assertSame( 1, substr_count( $output, 'contact our support team' ) );
		$this->assertStringNotContainsString( 'jetpack-delete-owner-notice-transfer', $output );
		$this->assertStringNotContainsString( 'Connect to WordPress.com', $output );
		$this->assertFalse( wp_script_is( self::OWNER_SCRIPT_HANDLE, 'enqueued' ) );
	}

	/**
	 * Data provider for test_delete_user_cannot_transfer_notice.
	 *
	 * @return array
	 */
	public static function provide_untransferable_sites() {
		return array(
			'WordPress.com on Atomic'   => array(
				array(
					'ATOMIC_SITE_ID'       => 1,
					'ATOMIC_CLIENT_ID'     => 1,
					'WPCOMSH__PLUGIN_FILE' => 'wpcomsh.php',
				),
				null,
			),
			'VIP'                       => array( array( 'WPCOM_IS_VIP_ENV' => true ), null ),
			'locked to another account' => array( array(), 555 ),
			'offline mode'              => array( array(), null, array( 'jetpack_offline_mode' => '__return_true' ) ),
			'no permission to transfer' => array(
				array(),
				null,
				array(
					'user_has_cap' => static function ( $allcaps ) {
						// jetpack_disconnect maps to manage_options where the package's caps are hooked.
						return array_merge(
							$allcaps,
							array(
								'jetpack_disconnect' => false,
								'manage_options'     => false,
							)
						);
					},
				),
			),
		);
	}

	/**
	 * The protected owner may move a locked connection, once connected.
	 *
	 * @dataProvider provide_protected_owner_viewer
	 *
	 * @param bool   $is_connected Whether the viewer is connected.
	 * @param string $expected     What the notice offers them.
	 */
	#[DataProvider( 'provide_protected_owner_viewer' )]
	public function test_delete_user_notice_for_the_protected_owner( $is_connected, $expected ) {
		Protected_Owner::set( 777, $this->fake_users[1] );
		Utils::set_wpcom_user_id( $this->fake_users[0], 888 );
		Utils::set_wpcom_user_id( $this->fake_users[1], 777 );
		if ( ! $is_connected ) {
			\Jetpack_Options::update_option( 'user_tokens', array( $this->fake_users[0] => 'asd123.asd123.' . $this->fake_users[0] ) );
		}

		$output = $this->render_notice();

		$this->assertStringContainsString( $expected, $output );
		$this->assertStringNotContainsString( self::CANNOT_TRANSFER_TEXT, $output );
	}

	/**
	 * Data provider for test_delete_user_notice_for_the_protected_owner.
	 *
	 * @return array
	 */
	public static function provide_protected_owner_viewer() {
		return array(
			'connected'     => array( true, 'jetpack-delete-owner-notice-transfer' ),
			'not connected' => array( false, 'Connect to WordPress.com' ),
		);
	}

	/**
	 * Render the notice for the request set up in setUp().
	 *
	 * @return string
	 */
	private function render_notice() {
		$notice = new Connection_Notice();

		ob_start();
		$notice->delete_user_update_connection_owner_notice();
		return ob_get_clean();
	}

	/**
	 * Set up the environment.
	 */
	protected function setUp(): void {
		parent::setUp();

		global $current_screen;

		\Jetpack_Options::update_option( 'blog_token', 'asdasd.123123' );
		\Jetpack_Options::update_option( 'id', '12345' );

		// Before the users exist, so the current user's capabilities include it.
		$admin_role = get_role( 'administrator' );
		$admin_role->add_cap( 'jetpack_disconnect', true );

		$id_admin           = wp_insert_user(
			array(
				'user_login' => 'admin',
				'user_pass'  => 'pass',
				'role'       => 'administrator',
			)
		);
		$this->fake_users[] = $id_admin;

		$id_admin2          = wp_insert_user(
			array(
				'user_login' => 'admin2',
				'user_pass'  => 'pass2',
				'role'       => 'administrator',
			)
		);
		$this->fake_users[] = $id_admin2;
		wp_set_current_user( $id_admin2 );

		set_transient( 'jetpack_connected_user_data_' . $id_admin2, array( 'ID' => '12345' ) );

		$current_screen       = \WP_Screen::get();
		$current_screen->base = 'users';

		$_REQUEST['action'] = 'delete';
		$_REQUEST['user']   = $id_admin;

		Constants::set_constant( 'JETPACK__API_BASE', 'https://jetpack.wordpress.com/jetpack.' );
		Constants::set_constant( 'JETPACK__API_VERSION', '1' );

		\Jetpack_Options::update_option(
			'user_tokens',
			array(
				$id_admin  => 'asd123.asd123.' . $id_admin,
				$id_admin2 => 'asd123.asd123.' . $id_admin2,
			)
		);
		\Jetpack_Options::update_option( 'master_user', $id_admin );

		$this->users_query_filter = function ( $result, $query ) {
			if ( str_starts_with( trim( $query ), 'SELECT wp_users.ID,wp_users.user_registered' )
				&& preg_match( '#wp_usermeta\.meta_value LIKE \'\{.*?\}"administrator"\{.*?\}\'#i', $query )
			) {
				return array(
					(object) array(
						'ID'              => 12346,
						'user_registered' => '2012-03-19 00:00:00',
					),
				);
			}

			return $result;
		};

		add_filter( 'wordbless_wpdb_query_results', $this->users_query_filter, 10, 2 );
	}

	/**
	 * Clean up.
	 */
	protected function tearDown(): void {
		parent::tearDown();

		global $current_screen;

		wp_dequeue_script( self::OWNER_SCRIPT_HANDLE );
		wp_deregister_script( self::OWNER_SCRIPT_HANDLE );

		delete_transient( 'jetpack_connected_user_data_' . get_current_user_id() );

		unset( $current_screen );
		unset( $_REQUEST['action'] );

		unset( $_REQUEST['user'] );

		\Jetpack_Options::delete_option( 'blog_token' );
		\Jetpack_Options::delete_option( 'user_tokens' );
		\Jetpack_Options::delete_option( 'id' );
		\Jetpack_Options::delete_option( 'master_user' );
		\Jetpack_Options::delete_option( Protected_Owner::OPTION );

		remove_filter( 'wordbless_wpdb_query_results', $this->users_query_filter, 10 );
		foreach ( $this->filters as $hook => $callback ) {
			remove_filter( $hook, $callback );
		}
		$this->filters = array();

		Constants::clear_constants();
		StatusCache::clear();

		wp_destroy_current_session();

		foreach ( $this->fake_users as $user_id ) {
			wp_delete_user( $user_id );
		}

		$admin_role = get_role( 'administrator' );
		$admin_role->remove_cap( 'jetpack_disconnect' );
	}
}
