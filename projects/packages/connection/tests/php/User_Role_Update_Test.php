<?php
/**
 * Tests for sending connected users' role changes to WordPress.com.
 *
 * @package automattic/jetpack-connection
 */

namespace Automattic\Jetpack\Connection;

use Automattic\Jetpack\Constants;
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
		$this->user_id = $this->create_user( 'role_user', 'editor' );

		Jetpack_Options::update_option( 'blog_token', 'blogkey.blogsecret' );
		Jetpack_Options::update_option( 'id', 1234 );

		Manager::configure();
		XMLRPC_Async_Call::$clients = array();
	}

	/**
	 * Clear the VIP constant.
	 */
	public function tear_down() {
		Constants::clear_single_constant( 'WPCOM_IS_VIP_ENV' );
	}

	/**
	 * Role changes made in one request, and the role WordPress.com should receive, or null for none.
	 *
	 * @return array
	 */
	public static function provide_role_changes() {
		return array(
			'set_role'                       => array( array( array( 'set_role', 'author' ) ), 'author' ),
			'add_role'                       => array( array( array( 'add_role', 'administrator' ) ), 'administrator' ),
			// Leaves the user with no Jetpack role, which WordPress.com takes as an empty role.
			'remove_role'                    => array( array( array( 'remove_role', 'editor' ) ), '' ),
			'changed twice'                  => array( array( array( 'set_role', 'author' ), array( 'set_role', 'administrator' ) ), 'administrator' ),
			'role taken away and given back' => array( array( array( 'remove_role', 'editor' ), array( 'add_role', 'editor' ) ), null ),
			'a second, lower role'           => array( array( array( 'add_role', 'subscriber' ) ), null ),
		);
	}

	/**
	 * A connected user's role at the end of the request is sent once, signed with the blog token, if it changed.
	 *
	 * @dataProvider provide_role_changes
	 *
	 * @param array       $changes       The WP_User role methods to call, with the role to pass each.
	 * @param string|null $expected_role The role WordPress.com should receive, or null for no call.
	 */
	#[DataProvider( 'provide_role_changes' )]
	public function test_role_the_request_ends_with_is_sent( $changes, $expected_role ) {
		Jetpack_Options::update_option( 'user_tokens', array( $this->user_id => 'userkey.usersecret.' . $this->user_id ) );

		foreach ( $changes as list( $method, $role ) ) {
			get_userdata( $this->user_id )->$method( $role );
		}
		( new Manager() )->send_user_role_changes();

		$calls = $this->get_queued_calls();
		if ( null === $expected_role ) {
			$this->assertSame( array(), $calls );
			return;
		}
		$this->assertSame( array( 0 ), array_keys( $calls ), 'The call should be signed with the blog token only.' );
		$this->assertCount( 1, $calls[0] );
		$this->assertSame( 'jetpack.updateRole', $calls[0][0]['methodName'] );
		$this->assertSame(
			array( $this->user_id, ( new Manager() )->sign_role( $expected_role, $this->user_id ) ),
			$calls[0][0]['params']
		);
	}

	/**
	 * Sites that must not speak for the connection.
	 *
	 * @return array
	 */
	public static function provide_silent_sites() {
		return array(
			'user not connected' => array( null ),
			'offline mode'       => array( 'jetpack_offline_mode' ),
			// A staging copy in Safe Mode still holds production's tokens.
			'Safe Mode'          => array( 'jetpack_is_in_safe_mode' ),
		);
	}

	/**
	 * Nothing is sent for a user without a WordPress.com connection, or from a site in offline mode or Safe Mode.
	 *
	 * @dataProvider provide_silent_sites
	 *
	 * @param string|null $mode_filter The filter that puts the site in its mode, or null to leave the user unconnected.
	 */
	#[DataProvider( 'provide_silent_sites' )]
	public function test_role_change_is_not_sent( $mode_filter ) {
		if ( $mode_filter ) {
			add_filter( $mode_filter, '__return_true' );
			Jetpack_Options::update_option( 'user_tokens', array( $this->user_id => 'userkey.usersecret.' . $this->user_id ) );
		}

		get_userdata( $this->user_id )->set_role( 'author' );
		( new Manager() )->send_user_role_changes();

		$this->assertSame( array(), $this->get_queued_calls() );
	}

	/**
	 * Who takes over after a role change.
	 *
	 * @return array
	 */
	public static function provide_successors() {
		return array(
			'lowest user ID, whoever made the change' => array( 'admin_high', 'demote owner', '', 'admin_low' ),
			'nobody logged in'                        => array( null, 'demote owner', '', 'admin_low' ),
			'locked to a protected owner'             => array( null, 'demote owner', 'locked', null ),
			'on VIP'                                  => array( null, 'demote owner', 'vip', null ),
			'owner still an administrator'            => array( null, 'give owner a second role', '', null ),
			'another administrator demoted'           => array( null, 'demote admin_high', '', null ),
		);
	}

	/**
	 * A demoted owner is replaced by the lowest-ID connected administrator, signed with the blog token.
	 *
	 * @dataProvider provide_successors
	 *
	 * @param string|null $current_user   Who made the change.
	 * @param string      $change         The role change.
	 * @param string      $site           'locked' for a protected owner, 'vip' for VIP, or ''.
	 * @param string|null $expected_owner Who should become the owner, or null for no transfer.
	 */
	#[DataProvider( 'provide_successors' )]
	public function test_owner_is_replaced_after_a_demotion( $current_user, $change, $site, $expected_owner ) {
		$users = array(
			'admin_low'  => $this->create_user( 'admin_low', 'administrator' ),
			'admin_high' => $this->create_user( 'admin_high', 'administrator' ),
		);
		get_userdata( $this->user_id )->set_role( 'administrator' );

		// Tokens in reverse ID order, so picking the first connected admin would fail.
		$tokens = array( $this->user_id => 'userkey.usersecret.' . $this->user_id );
		foreach ( array_reverse( $users ) as $user_id ) {
			$tokens[ $user_id ] = 'userkey.usersecret.' . $user_id;
		}
		Jetpack_Options::update_option( 'user_tokens', $tokens );
		Jetpack_Options::update_option( 'master_user', $this->user_id );
		if ( 'locked' === $site ) {
			Protected_Owner::set( 4242, $this->user_id );
		} elseif ( 'vip' === $site ) {
			Constants::set_constant( 'WPCOM_IS_VIP_ENV', true );
		}
		wp_set_current_user( $current_user ? $users[ $current_user ] : 0 );

		if ( 'demote owner' === $change ) {
			get_userdata( $this->user_id )->set_role( 'editor' );
		} elseif ( 'give owner a second role' === $change ) {
			get_userdata( $this->user_id )->add_role( 'subscriber' );
		} else {
			get_userdata( $users['admin_high'] )->set_role( 'editor' );
		}

		$manager = $this->getMockBuilder( Manager::class )->onlyMethods( array( 'update_connection_owner' ) )->getMock();
		if ( null === $expected_owner ) {
			$manager->expects( $this->never() )->method( 'update_connection_owner' );
		} else {
			$manager->expects( $this->once() )->method( 'update_connection_owner' )->with( $users[ $expected_owner ], 0 );
		}

		$manager->send_user_role_changes();
		$manager->maybe_replace_demoted_owner();
	}

	/**
	 * A demoted owner with no other connected administrator keeps the connection.
	 */
	public function test_demoted_owner_without_successor_is_kept() {
		get_userdata( $this->user_id )->set_role( 'administrator' );
		Jetpack_Options::update_option( 'user_tokens', array( $this->user_id => 'userkey.usersecret.' . $this->user_id ) );
		Jetpack_Options::update_option( 'master_user', $this->user_id );
		wp_set_current_user( $this->create_user( 'admin_unconnected', 'administrator' ) );

		get_userdata( $this->user_id )->set_role( 'editor' );

		$manager = $this->getMockBuilder( Manager::class )->onlyMethods( array( 'update_connection_owner' ) )->getMock();
		$manager->expects( $this->never() )->method( 'update_connection_owner' );

		$manager->send_user_role_changes();
		$manager->maybe_replace_demoted_owner();
	}

	/**
	 * Who is deleted or removed, and who should take over.
	 *
	 * @return array
	 */
	public static function provide_removals() {
		return array(
			'owner removed'              => array( 'owner', null, 'admin_low' ),
			'another admin removed'      => array( 'admin_high', null, null ),
			'owner removed in Safe Mode' => array( 'owner', 'jetpack_is_in_safe_mode', null ),
		);
	}

	/**
	 * A deleted or removed owner is replaced by the lowest-ID connected administrator.
	 *
	 * @dataProvider provide_removals
	 *
	 * @param string      $removed        Who is deleted or removed.
	 * @param string|null $mode_filter    The filter that puts the site in a mode, or null.
	 * @param string|null $expected_owner Who should become the owner, or null for no transfer.
	 */
	#[DataProvider( 'provide_removals' )]
	public function test_removed_owner_is_replaced( $removed, $mode_filter, $expected_owner ) {
		// Before the role changes below, which read and cache the mode.
		if ( $mode_filter ) {
			add_filter( $mode_filter, '__return_true' );
		}
		$users = array(
			'owner'      => $this->user_id,
			'admin_low'  => $this->create_user( 'admin_low', 'administrator' ),
			'admin_high' => $this->create_user( 'admin_high', 'administrator' ),
		);
		get_userdata( $this->user_id )->set_role( 'administrator' );
		$tokens = array();
		foreach ( $users as $user_id ) {
			$tokens[ $user_id ] = 'userkey.usersecret.' . $user_id;
		}
		Jetpack_Options::update_option( 'user_tokens', $tokens );
		Jetpack_Options::update_option( 'master_user', $this->user_id );

		$manager = $this->getMockBuilder( Manager::class )->onlyMethods( array( 'update_connection_owner' ) )->getMock();
		if ( null === $expected_owner ) {
			$manager->expects( $this->never() )->method( 'update_connection_owner' );
		} else {
			$manager->expects( $this->once() )->method( 'update_connection_owner' )->with( $users[ $expected_owner ], 0 );
		}

		$manager->maybe_replace_removed_owner( $users[ $removed ] );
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
