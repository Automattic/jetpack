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
	 * Handle of the script that shows the demote notice on a role change.
	 */
	const WATCHER_SCRIPT_HANDLE = 'jetpack-connection-owner-demote-watcher';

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

		$output = $this->render_notice();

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
	 * On a locked site, only the protected owner is offered anything: a connection, if they aren't connected.
	 *
	 * @dataProvider provide_locked_site_viewers
	 *
	 * @param int  $viewer_wpcom_user_id The WordPress.com ID bound to the viewer.
	 * @param bool $is_viewer_connected  Whether the viewer holds a token.
	 * @param bool $expect_connect       Whether the notice should offer the connect button rather than support.
	 */
	#[DataProvider( 'provide_locked_site_viewers' )]
	public function test_delete_user_notice_on_a_locked_site( $viewer_wpcom_user_id, $is_viewer_connected, $expect_connect ) {
		if ( ! $is_viewer_connected ) {
			\Jetpack_Options::update_option( 'user_tokens', array( $this->fake_users[0] => 'asd123.asd123.' . $this->fake_users[0] ) );
		}
		Protected_Owner::set( 555, $this->fake_users[1] );
		Utils::set_wpcom_user_id( $this->fake_users[1], $viewer_wpcom_user_id );

		$output = $this->render_notice();

		$this->assertSame( $expect_connect, str_contains( $output, 'Connect to WordPress.com' ) );
		$this->assertSame( ! $expect_connect, str_contains( $output, self::CANNOT_TRANSFER_TEXT ) );
		$this->assertSame( 1, substr_count( $output, 'contact our support team' ) );
		$this->assertStringNotContainsString( 'jetpack-delete-owner-notice-transfer', $output );
		$this->assertFalse( wp_script_is( self::OWNER_SCRIPT_HANDLE, 'enqueued' ) );
	}

	/**
	 * Data provider for test_delete_user_notice_on_a_locked_site.
	 *
	 * @return array
	 */
	public static function provide_locked_site_viewers() {
		return array(
			'the protected owner, not connected' => array( 555, false, true ),
			'another admin, not connected'       => array( 999, false, false ),
			'another admin, connected'           => array( 999, true, false ),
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
	 * Which notice each Users screen gets.
	 *
	 * @return array
	 */
	public static function provide_screens() {
		return array(
			'deleting users' => array( 'users', 'delete', 'delete_user_update_connection_owner_notice' ),
			'the Users list' => array( 'users', null, 'demote_user_update_connection_owner_notice' ),
			'editing a user' => array( 'user-edit', null, 'demote_user_update_connection_owner_notice' ),
			'another screen' => array( 'dashboard', null, null ),
		);
	}

	/**
	 * Each Users screen gets one notice: the delete screen never also gets the demote notice.
	 *
	 * @dataProvider provide_screens
	 *
	 * @param string      $base     The screen base.
	 * @param string|null $action   The request's action.
	 * @param string|null $expected The notice method hooked, or null for none.
	 */
	#[DataProvider( 'provide_screens' )]
	public function test_notice_for_screen( $base, $action, $expected ) {
		$_REQUEST['action'] = $action;
		$notice             = new Connection_Notice();
		$screen             = \WP_Screen::get();
		$screen->base       = $base;

		try {
			$notice->initialize_notices( $screen );

			foreach ( array( 'delete_user_update_connection_owner_notice', 'demote_user_update_connection_owner_notice' ) as $method ) {
				$this->assertSame( $method === $expected, false !== has_action( 'admin_notices', array( $notice, $method ) ), $method );
			}
		} finally {
			remove_all_actions( 'admin_notices' );
		}
	}

	/**
	 * Editing the owner prints the demote notice hidden, with what its script needs to show it on a role change.
	 */
	public function test_demote_user_notice_is_hidden_until_a_role_change() {
		$output = $this->render_demote_notice( 'user-edit', $this->fake_users[0] );

		$this->assertStringContainsString( ' hidden data-owner-id="' . $this->fake_users[0] . '"', $output );
		$this->assertMatchesRegularExpression( '#data-admin-roles="\[[^"]*&quot;administrator&quot;#', $output );
		$this->assertStringContainsString( 'id="jetpack-delete-owner-notice-transfer"', $output );
		$this->assertStringContainsString( 'id="jetpack-notice-switch-connection-owner-proceed"', $output );
		$this->assertTrue( wp_script_is( self::WATCHER_SCRIPT_HANDLE, 'enqueued' ) );
		$this->assertTrue( wp_script_is( self::OWNER_SCRIPT_HANDLE, 'enqueued' ) );
	}

	/**
	 * A viewer who can't transfer gets only the watcher, not the transfer flow and its bundle.
	 */
	public function test_demote_user_notice_without_the_transfer_loads_only_the_watcher() {
		$tokens = \Jetpack_Options::get_option( 'user_tokens' );
		\Jetpack_Options::update_option( 'user_tokens', array_slice( $tokens, 0, 1, true ) );

		$this->render_demote_notice( 'users', $this->fake_users[0] );

		$this->assertTrue( wp_script_is( self::WATCHER_SCRIPT_HANDLE, 'enqueued' ) );
		$this->assertFalse( wp_script_is( self::OWNER_SCRIPT_HANDLE, 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'jetpack-connection', 'enqueued' ) );
	}

	/**
	 * Requests where no role change can demote the owner.
	 *
	 * @return array
	 */
	public static function provide_demote_skips() {
		return array(
			'editing another user'         => array( 'user-edit', 'another_user' ),
			'the owner on the Users list'  => array( 'users', 'owner_viewing' ),
			'a viewer who cannot promote'  => array( 'users', 'editor_viewing' ),
			'a site without an owner'      => array( 'users', 'no_owner' ),
			'an owner who is not an admin' => array( 'user-edit', 'owner_not_admin' ),
		);
	}

	/**
	 * No demote notice is printed where the owner can't be demoted.
	 *
	 * @dataProvider provide_demote_skips
	 *
	 * @param string $base The screen base.
	 * @param string $case What sets the request apart.
	 */
	#[DataProvider( 'provide_demote_skips' )]
	public function test_demote_user_notice_is_skipped( $base, $case ) {
		$edited = $this->fake_users[0];
		switch ( $case ) {
			case 'another_user':
				$edited = 777;
				break;
			case 'owner_viewing':
				wp_set_current_user( $this->fake_users[0] );
				break;
			case 'editor_viewing':
				$this->fake_users[] = wp_insert_user(
					array(
						'user_login' => 'editor',
						'user_pass'  => 'pass',
						'role'       => 'editor',
					)
				);
				wp_set_current_user( end( $this->fake_users ) );
				break;
			case 'no_owner':
				\Jetpack_Options::delete_option( 'master_user' );
				break;
			case 'owner_not_admin':
				get_userdata( $this->fake_users[0] )->set_role( 'editor' );
				break;
		}

		$this->assertSame( '', $this->render_demote_notice( $base, $edited ) );
	}

	/**
	 * Where the connect flow returns from each screen.
	 *
	 * @return array
	 */
	public static function provide_demote_return_screens() {
		return array(
			'the Users list' => array( 'users', 'users.php' ),
			'editing a user' => array( 'user-edit', 'user-edit.php?user_id=%d' ),
		);
	}

	/**
	 * A viewer who must connect first comes back to the screen they changed the role on.
	 *
	 * @dataProvider provide_demote_return_screens
	 *
	 * @param string $base   The screen base.
	 * @param string $return The admin path the connect flow should return to, with `%d` for the owner.
	 */
	#[DataProvider( 'provide_demote_return_screens' )]
	public function test_demote_user_connect_notice_returns_to_the_screen( $base, $return ) {
		$tokens = \Jetpack_Options::get_option( 'user_tokens' );
		\Jetpack_Options::update_option( 'user_tokens', array_slice( $tokens, 0, 1, true ) );

		$output = $this->render_demote_notice( $base, $this->fake_users[0] );

		$this->assertStringContainsString( 'from=demote_connection_owner_notice', $output );
		preg_match( "#href='([^']*jetpack\.authorize[^']*)'#", $output, $matches );
		wp_parse_str( (string) wp_parse_url( html_entity_decode( $matches[1], ENT_QUOTES | ENT_HTML5 ), PHP_URL_QUERY ), $authorize_args );
		wp_parse_str( (string) wp_parse_url( $authorize_args['redirect_uri'], PHP_URL_QUERY ), $return_args );
		$this->assertSame( admin_url( sprintf( $return, $this->fake_users[0] ) ), $return_args['redirect'] );
	}

	/**
	 * Render the demote notice on a screen.
	 *
	 * @param string $base    The screen base.
	 * @param int    $user_id The user being edited, on the user-edit screen.
	 * @return string
	 */
	private function render_demote_notice( $base, $user_id ) {
		get_current_screen()->base = $base;
		unset( $_REQUEST['action'], $_REQUEST['user'] );
		$_REQUEST['user_id'] = $user_id;

		ob_start();
		( new Connection_Notice() )->demote_user_update_connection_owner_notice();
		return ob_get_clean();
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

		foreach ( array( self::OWNER_SCRIPT_HANDLE, self::WATCHER_SCRIPT_HANDLE, 'jetpack-connection', 'jp-tracks', 'jp-tracks-functions' ) as $handle ) {
			wp_dequeue_script( $handle );
		}
		wp_deregister_script( self::OWNER_SCRIPT_HANDLE );
		wp_deregister_script( self::WATCHER_SCRIPT_HANDLE );
		wp_dequeue_style( self::OWNER_SCRIPT_HANDLE );
		wp_deregister_style( self::OWNER_SCRIPT_HANDLE );
		wp_dequeue_style( 'jetpack-connection' );

		delete_transient( 'jetpack_connected_user_data_' . get_current_user_id() );

		unset( $current_screen );
		unset( $_REQUEST['action'] );

		unset( $_REQUEST['users'] );
		unset( $_REQUEST['user'] );
		unset( $_REQUEST['user_id'] );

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
