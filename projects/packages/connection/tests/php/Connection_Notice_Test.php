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
	}

	/**
	 * Testing the "choose new owner" notice.
	 */
	public function test_delete_user_change_owner_notice() {
		$output = $this->render_notice();

		$this->assertStringContainsString( 'id="jetpack-delete-owner-notice-transfer"', $output );
		$this->assertStringContainsString( 'window.jpTracksContext.blog_id = 12345;', implode( '', (array) wp_scripts()->get_data( self::OWNER_SCRIPT_HANDLE, 'before' ) ) );
		$this->assertStringNotContainsString( self::CANNOT_TRANSFER_TEXT, $output );
		$this->assertTrue( wp_script_is( self::OWNER_SCRIPT_HANDLE, 'enqueued' ) );
	}

	/**
	 * Where the owner cannot be changed, the notice says so instead of offering a transfer.
	 */
	public function test_delete_user_cannot_transfer_notice() {
		// Any reason Manager::current_user_may_change_owner() refuses; its own tests cover each one.
		Constants::set_constant( 'WPCOM_IS_VIP_ENV', true );

		$output = $this->render_notice();

		$this->assertStringContainsString( self::CANNOT_TRANSFER_TEXT, $output );
		$this->assertSame( 1, substr_count( $output, 'contact our support team' ) );
		$this->assertStringNotContainsString( 'jetpack-delete-owner-notice-transfer', $output );
		$this->assertStringNotContainsString( 'Connect to WordPress.com', $output );
		$this->assertFalse( wp_script_is( self::OWNER_SCRIPT_HANDLE, 'enqueued' ) );
	}

	/**
	 * On a locked site, a viewer who isn't connected is offered a connection only if they are the protected owner.
	 *
	 * @dataProvider provide_locked_site_viewer_bindings
	 *
	 * @param int  $viewer_wpcom_user_id The WordPress.com ID bound to the viewer, who is not connected.
	 * @param bool $expect_connect       Whether the notice should offer the connect button.
	 */
	#[DataProvider( 'provide_locked_site_viewer_bindings' )]
	public function test_delete_user_notice_on_a_locked_site( $viewer_wpcom_user_id, $expect_connect ) {
		\Jetpack_Options::update_option( 'user_tokens', array( $this->fake_users[0] => 'asd123.asd123.' . $this->fake_users[0] ) );
		Protected_Owner::set( 555, $this->fake_users[1] );
		Utils::set_wpcom_user_id( $this->fake_users[1], $viewer_wpcom_user_id );

		$output = $this->render_notice();

		$this->assertSame( $expect_connect, str_contains( $output, 'Connect to WordPress.com' ) );
		$this->assertSame( ! $expect_connect, str_contains( $output, self::CANNOT_TRANSFER_TEXT ) );
	}

	/**
	 * Data provider for test_delete_user_notice_on_a_locked_site.
	 *
	 * @return array
	 */
	public static function provide_locked_site_viewer_bindings() {
		return array(
			'the protected owner' => array( 555, true ),
			'another admin'       => array( 999, false ),
		);
	}

	/**
	 * Where core refuses to delete the owner, as WordPress.com on Atomic makes it, there is nothing to warn about.
	 */
	public function test_delete_user_notice_is_skipped_when_the_owner_cannot_be_deleted() {
		$owner_id = $this->fake_users[0];
		$filter   = static function ( $allcaps, $caps, $args ) use ( $owner_id ) {
			return 'delete_user' === $args[0] && isset( $args[2] ) && $owner_id === (int) $args[2] ? array() : $allcaps;
		};
		add_filter( 'user_has_cap', $filter, 10, 3 );

		try {
			$this->assertSame( '', $this->render_notice() );
		} finally {
			remove_filter( 'user_has_cap', $filter, 10 );
		}
	}

	/**
	 * Users deleted alongside the owner can't take over, but the viewer, whom core never deletes, can.
	 */
	public function test_delete_user_notice_excludes_users_deleted_with_the_owner() {
		unset( $_REQUEST['user'] );
		$_REQUEST['users'] = array( $this->fake_users[0], 777, $this->fake_users[1] );

		$output = $this->render_notice();

		$this->assertStringContainsString( 'data-exclude-candidates="[' . $this->fake_users[0] . ',777]"', $output );
	}

	/**
	 * A hand-made `users=<id>` arrives as a string, which core casts rather than refuses.
	 */
	public function test_delete_user_notice_accepts_users_as_a_string() {
		unset( $_REQUEST['user'] );
		$_REQUEST['users'] = (string) $this->fake_users[0];

		$this->assertStringContainsString( 'jetpack-notice-switch-connection-owner', $this->render_notice() );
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
		$admin_role->add_cap( 'jetpack_connect', true );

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

		foreach ( array( self::OWNER_SCRIPT_HANDLE, 'jetpack-connection', 'jp-tracks', 'jp-tracks-functions' ) as $handle ) {
			wp_dequeue_script( $handle );
		}
		wp_deregister_script( self::OWNER_SCRIPT_HANDLE );
		wp_dequeue_style( 'jetpack-connection' );

		delete_transient( 'jetpack_connected_user_data_' . get_current_user_id() );

		unset( $current_screen );
		unset( $_REQUEST['action'] );

		unset( $_REQUEST['users'] );
		unset( $_REQUEST['user'] );

		\Jetpack_Options::delete_option( 'blog_token' );
		\Jetpack_Options::delete_option( 'user_tokens' );
		\Jetpack_Options::delete_option( 'id' );
		\Jetpack_Options::delete_option( 'master_user' );
		Protected_Owner::clear();

		remove_filter( 'wordbless_wpdb_query_results', $this->users_query_filter, 10 );

		Constants::clear_constants();
		StatusCache::clear();

		wp_destroy_current_session();

		foreach ( $this->fake_users as $user_id ) {
			wp_delete_user( $user_id );
		}

		$admin_role = get_role( 'administrator' );
		$admin_role->remove_cap( 'jetpack_disconnect' );
		$admin_role->remove_cap( 'jetpack_connect' );
	}
}
