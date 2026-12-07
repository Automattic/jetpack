<?php
/**
 * Tests for sending connected users' role changes to WordPress.com.
 *
 * @package automattic/jetpack-connection
 */

namespace Automattic\Jetpack\Connection;

use Jetpack_Options;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use WorDBless\BaseTestCase;

require_once ABSPATH . WPINC . '/IXR/class-IXR-client.php';

/**
 * Runs in separate processes because Manager::configure() registers hooks and cron events globally.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
class User_Role_Update_Test extends BaseTestCase {

	/**
	 * The ID of the user whose role changes.
	 *
	 * @var int
	 */
	private $user_id;

	/**
	 * Connect the site and configure the connection hooks.
	 */
	public function set_up() {
		$this->user_id = wp_insert_user(
			array(
				'user_login' => 'role_user',
				'user_pass'  => 'pass',
				'user_email' => 'role_user@example.com',
				'role'       => 'editor',
			)
		);

		Jetpack_Options::update_option( 'blog_token', 'blogkey.blogsecret' );
		Jetpack_Options::update_option( 'id', 1234 );

		Manager::configure();
		XMLRPC_Async_Call::$clients = array();
	}

	/**
	 * Role changes made through each role API.
	 *
	 * @return array
	 */
	public static function provide_role_changes() {
		return array(
			'set_role'    => array( 'set_role', 'author', 'author' ),
			'add_role'    => array( 'add_role', 'administrator', 'administrator' ),
			// Leaves the user with no Jetpack role, which WordPress.com takes as an empty role.
			'remove_role' => array( 'remove_role', 'editor', '' ),
		);
	}

	/**
	 * A connected user's role change is sent signed with the blog token, whoever made it.
	 *
	 * @dataProvider provide_role_changes
	 *
	 * @param string $method        The WP_User role method to call.
	 * @param string $role          The role to pass it.
	 * @param string $expected_role The role WordPress.com should receive.
	 */
	#[DataProvider( 'provide_role_changes' )]
	public function test_role_change_of_connected_user_is_sent_with_blog_token( $method, $role, $expected_role ) {
		Jetpack_Options::update_option( 'user_tokens', array( $this->user_id => 'userkey.usersecret.' . $this->user_id ) );

		get_userdata( $this->user_id )->$method( $role );

		$calls = $this->get_queued_calls();
		$this->assertSame( array( 0 ), array_keys( $calls ), 'The call should be signed with the blog token only.' );
		$this->assertCount( 1, $calls[0] );
		$this->assertSame( 'jetpack.updateRole', $calls[0][0]['methodName'] );
		$this->assertSame(
			array( $this->user_id, ( new Manager() )->sign_role( $expected_role, $this->user_id ) ),
			$calls[0][0]['params']
		);
	}

	/**
	 * A user without a WordPress.com connection has no role there to update.
	 */
	public function test_role_change_of_unconnected_user_is_not_sent() {
		get_userdata( $this->user_id )->set_role( 'author' );

		$this->assertSame( array(), $this->get_queued_calls() );
	}

	/**
	 * Demoting the owner schedules a transfer; demoting anyone else does not.
	 *
	 * @dataProvider provide_owner_flags
	 *
	 * @param bool $is_owner Whether the demoted user owns the connection.
	 */
	#[DataProvider( 'provide_owner_flags' )]
	public function test_demotion_schedules_owner_transfer_only_for_the_owner( $is_owner ) {
		Jetpack_Options::update_option( 'user_tokens', array( $this->user_id => 'userkey.usersecret.' . $this->user_id ) );
		if ( $is_owner ) {
			Jetpack_Options::update_option( 'master_user', $this->user_id );
		}

		get_userdata( $this->user_id )->set_role( 'author' );

		$this->assertSame( $is_owner, $this->is_owner_transfer_scheduled() );
	}

	/**
	 * Whether the demoted user owns the connection.
	 *
	 * @return array
	 */
	public static function provide_owner_flags() {
		return array(
			'owner'     => array( true ),
			'not owner' => array( false ),
		);
	}

	/**
	 * Who takes over from a demoted owner.
	 *
	 * @return array
	 */
	public static function provide_successors() {
		return array(
			'lowest user ID, whoever made the change' => array( 'admin_high', false, true, 'admin_low' ),
			'nobody logged in'                        => array( null, false, true, 'admin_low' ),
			'locked to a protected owner'             => array( null, true, true, null ),
			'owner still an administrator'            => array( null, false, false, null ),
		);
	}

	/**
	 * A demoted owner is replaced by the lowest-ID connected administrator, signed with the blog token.
	 *
	 * @dataProvider provide_successors
	 *
	 * @param string|null $current_user   Who made the change.
	 * @param bool        $locked         Whether a protected owner locks ownership.
	 * @param bool        $demote_owner   Whether the owner is demoted.
	 * @param string|null $expected_owner Who should become the owner, or null for no transfer.
	 */
	#[DataProvider( 'provide_successors' )]
	public function test_demoted_owner_is_replaced( $current_user, $locked, $demote_owner, $expected_owner ) {
		$users = array(
			'admin_low'  => $this->create_user( 'admin_low', 'administrator' ),
			'admin_high' => $this->create_user( 'admin_high', 'administrator' ),
		);
		get_userdata( $this->user_id )->set_role( $demote_owner ? 'editor' : 'administrator' );

		// Tokens in reverse ID order, so picking the first connected admin would fail.
		$tokens = array( $this->user_id => 'userkey.usersecret.' . $this->user_id );
		foreach ( array_reverse( $users ) as $user_id ) {
			$tokens[ $user_id ] = 'userkey.usersecret.' . $user_id;
		}
		Jetpack_Options::update_option( 'user_tokens', $tokens );
		Jetpack_Options::update_option( 'master_user', $this->user_id );
		if ( $locked ) {
			Protected_Owner::set( 4242, $this->user_id );
		}
		wp_set_current_user( $current_user ? $users[ $current_user ] : 0 );

		$manager = $this->getMockBuilder( Manager::class )->onlyMethods( array( 'update_connection_owner' ) )->getMock();
		if ( null === $expected_owner ) {
			$manager->expects( $this->never() )->method( 'update_connection_owner' );
		} else {
			$manager->expects( $this->once() )->method( 'update_connection_owner' )->with( $users[ $expected_owner ], 0 );
		}

		$manager->maybe_replace_demoted_owner();
	}

	/**
	 * A demoted owner with no other connected administrator keeps the connection.
	 */
	public function test_demoted_owner_without_successor_is_kept() {
		get_userdata( $this->user_id )->set_role( 'editor' );
		Jetpack_Options::update_option( 'user_tokens', array( $this->user_id => 'userkey.usersecret.' . $this->user_id ) );
		Jetpack_Options::update_option( 'master_user', $this->user_id );
		wp_set_current_user( $this->create_user( 'admin_unconnected', 'administrator' ) );

		$manager = $this->getMockBuilder( Manager::class )->onlyMethods( array( 'update_connection_owner' ) )->getMock();
		$manager->expects( $this->never() )->method( 'update_connection_owner' );

		$manager->maybe_replace_demoted_owner();
	}

	/**
	 * Create a user with a role.
	 *
	 * @param string $login The user login.
	 * @param string $role  The role.
	 * @return int The user ID.
	 */
	private function create_user( $login, $role ) {
		return wp_insert_user(
			array(
				'user_login' => $login,
				'user_pass'  => 'pass',
				'user_email' => $login . '@example.com',
				'role'       => $role,
			)
		);
	}

	/**
	 * Whether a demoted-owner transfer is hooked to shutdown.
	 *
	 * @return bool
	 */
	private function is_owner_transfer_scheduled() {
		global $wp_filter;

		foreach ( $wp_filter['shutdown']->callbacks ?? array() as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( is_array( $callback['function'] ) && 'maybe_replace_demoted_owner' === $callback['function'][1] ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * The calls queued for this blog, keyed by the ID of the user whose token signs them.
	 *
	 * @return array
	 */
	private function get_queued_calls() {
		$client_blog_id = is_multisite() ? get_current_blog_id() : 0;

		return array_map(
			function ( $client ) {
				return $client->calls;
			},
			XMLRPC_Async_Call::$clients[ $client_blog_id ] ?? array()
		);
	}
}
