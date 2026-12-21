<?php

use Automattic\Jetpack\Connection\Manager as Jetpack_Connection;
use Automattic\Jetpack\Connection\Protected_Owner;
use Automattic\Jetpack\Connection\Rest_Authentication;
use Automattic\Jetpack\Connection\Utils;
use Automattic\Jetpack\Connection\XMLRPC_Async_Call;
use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Sync\Modules;
use Automattic\Jetpack\Sync\Users;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/Jetpack_Sync_TestBase.php';

/**
 * Testing CRUD on Users
 */
class Jetpack_Sync_Users_Test extends Jetpack_Sync_TestBase {
	protected $user_id;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();

		// create a user
		$this->user_id = self::factory()->user->create();
		$this->sender->do_sync();
	}

	public function test_get_users_by_ids_returns_each_user_once() {
		$users = Modules\Users::get_users_by_ids( array( $this->user_id, (string) $this->user_id ) );

		$this->assertSame( array( $this->user_id ), wp_list_pluck( $users, 'ID' ) );
	}

	public function test_synced_users_fall_back_to_core_roles_when_no_role_has_a_level() {
		global $wpdb;
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$roles    = wp_roles()->roles;
		foreach ( wp_roles()->roles as $name => $role ) {
			wp_roles()->roles[ $name ]['capabilities'] = array_diff_key( $role['capabilities'], array_flip( preg_grep( '/^level_/', array_keys( $role['capabilities'] ) ) ) );
		}

		$user_ids = $wpdb->get_col( "SELECT user_id FROM {$wpdb->usermeta} WHERE " . Modules\Users::get_synced_user_meta_sql() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		wp_roles()->roles = $roles;

		$this->assertContains( (string) $admin_id, $user_ids );
	}

	public function test_insert_user_is_synced() {
		$user        = get_user_by( 'id', $this->user_id );
		$server_user = $this->server_replica_storage->get_user( $this->user_id );
		// make sure that we don't have a password
		unset( $user->data->user_pass );
		$this->assertFalse( isset( $server_user->data->user_pass ) );

		// The regular user object doesn't have allowed_mime_types
		unset( $server_user->data->allowed_mime_types );

		// WordPress 6.9 introduced lazy-loading of some WP_User properties.
		// It also made said properties protected, so we can't modify keys directly.
		$allcaps = $user->allcaps; // This triggers lazy loading
		unset( $allcaps['subscriber'] );
		unset( $allcaps['level_0'] );
		$user->allcaps = $allcaps;

		$this->assertEqualsObject( $user, $server_user, 'The replicastore user must equal the initial user.' );

		$event = $this->server_event_storage->get_most_recent_event( 'jetpack_sync_register_user' );

		$user_sync_module = Modules::get_module( 'users' );
		$synced_user      = $event->args[0];

		// grab the codec - we need to simulate the stripping of types that comes with encoding/decoding
		$codec = $this->sender->get_codec();

		$retrieved_user = $codec->decode(
			$codec->encode(
				$user_sync_module->get_object_by_id( 'user', $this->user_id )
			)
		);

		// TODO: this is to address a testing bug, alas :/
		unset( $retrieved_user->data->allowed_mime_types );
		unset( $retrieved_user->data->is_connected );

		$this->assertEquals( $synced_user, $retrieved_user, 'Retrieved user must equal the synced user.' );
	}

	public function test_update_user_password_is_synced_without_user_save_event() {
		$this->server_event_storage->reset();
		$new_password = 'New PassWord';

		wp_update_user(
			array(
				'ID'        => $this->user_id,
				'user_pass' => $new_password,
			)
		);

		$this->sender->do_sync();

		// Don't sync the password changes since we don't track passwords
		$events = $this->server_event_storage->get_all_events( 'jetpack_sync_save_user' );
		$this->assertTrue( $events[0]->args[1]['password_changed'] );
		$this->assertEquals( $this->user_id, $events[0]->args[0]->ID );

		// Only the sync save user event should be present.
		$this->assertFalse( isset( $events[1] ) );
	}

	public function test_update_user_url_is_synced_and_password_is_changed() {
		$this->server_event_storage->reset();
		$new_url = 'http://jetpack.com';

		wp_update_user(
			array(
				'ID'        => $this->user_id,
				'user_url'  => $new_url,
				'user_pass' => 'one,two,three',
			)
		);

		$this->sender->do_sync();

		$server_user = $this->server_replica_storage->get_user( $this->user_id );
		$this->assertEquals( $new_url, $server_user->data->user_url );

		$events = $this->server_event_storage->get_all_events( 'jetpack_sync_save_user' );
		$this->assertTrue( $events[0]->args[1]['password_changed'] );

		// Only the sync save user event should be present.
		$this->assertFalse( isset( $events[1] ) );
	}

	public function test_confirm_user_email_flag_gets_synced() {
		$this->server_event_storage->reset();
		$new_email = 'nobody@automattic.com';

		// Simulate waiting on email confirmation
		update_user_meta( $this->user_id, '_new_email', 1 );

		wp_update_user(
			array(
				'ID'         => $this->user_id,
				'user_email' => $new_email,
			)
		);

		$this->sender->do_sync();

		// Don't sync the password changes since we don't track passwords
		$events = $this->server_event_storage->get_all_events( 'jetpack_sync_save_user' );
		$this->assertTrue( $events[0]->args[1]['email_changed'] );
		$this->assertEquals( $this->user_id, $events[0]->args[0]->ID );

		// Only the sync save user event should be present.
		$this->assertFalse( isset( $events[1] ) );

		delete_user_meta( $this->user_id, '_new_email' );
	}

	public function test_delete_user_is_synced() {
		$user = get_user_by( 'id', $this->user_id );

		$this->sender->do_sync();

		// make sure user exists in replica
		$this->assertUsersEqual( $user, $this->server_replica_storage->get_user( $this->user_id ) );
		$this->server_event_storage->reset();
		wp_delete_user( $this->user_id );
		$this->sender->do_sync();

		$event           = $this->server_event_storage->get_most_recent_event( 'jetpack_deleted_user' );
		$save_user_event = $this->server_event_storage->get_most_recent_event( 'jetpack_sync_save_user' );
		$this->assertEmpty( $save_user_event );
		$this->assertEquals( $this->user_id, $event->args[0] );
		$this->assertNull( $event->args[1] ); // reassign user_id

		if ( is_multisite() ) {
			$this->assertTrue( $event->args[2] ); // is network delete
		} else {
			$this->assertFalse( $event->args[2] ); // is network delete
		}

		$this->assertNotEmpty( $event );

		$this->assertNull( $this->server_replica_storage->get_user( $this->user_id ) );
	}

	public function test_delete_user_reassign_is_synced() {
		$reassign = self::factory()->user->create();
		wp_delete_user( $this->user_id, $reassign );
		$this->sender->do_sync();

		$event = $this->server_event_storage->get_most_recent_event( 'jetpack_deleted_user' );

		$this->assertEquals( 'jetpack_deleted_user', $event->action );
		$this->assertEquals( $this->user_id, $event->args[0] );
		$this->assertEquals( $reassign, $event->args[1] ); // reassign user_id

		if ( is_multisite() ) {
			$this->assertTrue( $event->args[2] ); // is network delete
		} else {
			$this->assertFalse( $event->args[2] ); // is network delete
		}
	}

	/** User meta not syncing **/
	public function test_do_not_sync_user_data_on_user_meta_change() {
		$this->server_event_storage->reset();

		add_user_meta( $this->user_id, 'session_tokens', 'world', 1 );
		$this->sender->do_sync();
		$event = $this->server_event_storage->get_most_recent_event();
		$this->assertFalse( $event );

		update_user_meta( $this->user_id, 'session_tokens', 'moon' );
		$this->sender->do_sync();
		$event = $this->server_event_storage->get_most_recent_event();
		$this->assertFalse( $event );

		delete_user_meta( $this->user_id, 'session_tokens', 'moon' );
		$this->sender->do_sync();
		$event = $this->server_event_storage->get_most_recent_event();
		$this->assertFalse( $event );
	}

	/** Roles syncing **/
	public function test_user_add_role_is_synced() {
		$user = get_user_by( 'id', $this->user_id );
		$user->add_role( 'author' );

		$this->sender->do_sync();

		$server_user = $this->server_replica_storage->get_user( $this->user_id );
		$client_user = get_user_by( 'id', $this->user_id );
		unset( $client_user->data->user_pass );
		$this->assertUsersEqual( $client_user, $server_user );

		$save_event = $this->server_event_storage->get_most_recent_event( 'jetpack_sync_save_user' );
		$this->assertSame( 'author', $save_event->args[1]['role_added'] );
		$this->assertEquals( $this->user_id, $save_event->args[0]->ID );
	}

	public function test_user_set_role_is_synced() {
		$user = get_user_by( 'id', $this->user_id );
		$user->set_role( 'author' );

		$this->sender->do_sync();
		$server_user = $this->server_replica_storage->get_user( $this->user_id );

		$client_user = get_user_by( 'id', $this->user_id );
		unset( $client_user->data->user_pass );
		$this->assertUsersEqual( $client_user, $server_user );

		$save_event = $this->server_event_storage->get_most_recent_event( 'jetpack_sync_save_user' );
		$this->assertTrue( $save_event->args[1]['role_changed'] );
	}

	public function test_user_set_role_is_synced_in_wp_update_user_context() {
		$this->server_event_storage->reset(); // reset all the events...
		wp_update_user(
			array(
				'ID'       => $this->user_id,
				'user_url' => 'http://wordpress.com',
				'role'     => 'editor',
			)
		);

		$this->sender->do_sync();
		$server_user = $this->server_replica_storage->get_user( $this->user_id );

		$client_user = get_user_by( 'id', $this->user_id );
		unset( $client_user->data->user_pass );
		$this->assertUsersEqual( $client_user, $server_user );

		$events = $this->server_event_storage->get_all_events( 'jetpack_sync_save_user' );

		$this->assertTrue( $events[0]->args[1]['role_changed'] );
		$this->assertEquals( array( 'subscriber' ), $events[0]->args[1]['previous_role'] );
		$this->assertCount( 1, $events );
	}

	public function test_user_role_change_with_empty_set_user_role_value_uses_effective_role() {
		Jetpack_Options::update_option(
			'user_tokens',
			array(
				$this->user_id => 'apple.a.' . $this->user_id,
			)
		);

		XMLRPC_Async_Call::$clients = array();

		Users::user_role_change( $this->user_id );

		$method_names = array();
		foreach ( XMLRPC_Async_Call::$clients as $blog_clients ) {
			foreach ( $blog_clients as $client ) {
				foreach ( $client->calls as $call ) {
					$method_names[] = $call['methodName'];
				}
			}
		}

		$this->assertContains( 'jetpack.updateRole', $method_names );
	}

	public function test_user_role_change_with_empty_effective_role_sends_update() {
		$user = get_user_by( 'id', $this->user_id );
		$user->remove_role( 'subscriber' );

		Jetpack_Options::update_option(
			'user_tokens',
			array(
				$this->user_id => 'apple.a.' . $this->user_id,
			)
		);

		XMLRPC_Async_Call::$clients = array();

		Users::user_role_change( $this->user_id );

		$method_names = array();
		foreach ( XMLRPC_Async_Call::$clients as $blog_clients ) {
			foreach ( $blog_clients as $client ) {
				foreach ( $client->calls as $call ) {
					$method_names[] = $call['methodName'];
				}
			}
		}

		$this->assertContains( 'jetpack.updateRole', $method_names );
	}

	public function test_user_remove_role_is_synced() {
		$user = get_user_by( 'id', $this->user_id );
		$user->remove_role( 'subscriber' );
		$this->sender->do_sync();

		$server_user = $this->server_replica_storage->get_user( $this->user_id );

		$client_user = get_user_by( 'id', $this->user_id );
		unset( $client_user->data->user_pass );
		$this->assertUsersEqual( $client_user, $server_user );

		$save_event = $this->server_event_storage->get_most_recent_event( 'jetpack_sync_save_user' );
		$this->assertSame( 'subscriber', $save_event->args[1]['role_removed'] );
		$this->assertEquals( $this->user_id, $save_event->args[0]->ID );
	}

	/** Capabilities syncing **/
	public function test_user_add_capability_is_synced() {
		$user = get_user_by( 'id', $this->user_id );
		$user->add_cap( 'do_stuff', true );
		$this->sender->do_sync();

		$server_user = $this->server_replica_storage->get_user( $this->user_id );
		$client_user = get_user_by( 'id', $this->user_id );
		unset( $client_user->data->user_pass );
		$this->assertUsersEqual( $client_user, $server_user );

		// lets now remove role
		$user->remove_role( 'author' );
		$this->sender->do_sync();

		$server_user = $this->server_replica_storage->get_user( $this->user_id );

		$client_user = get_user_by( 'id', $this->user_id );
		unset( $client_user->data->user_pass );
		$this->assertUsersEqual( $client_user, $server_user );
	}

	public function test_user_update_capability_is_synced() {
		$user = get_user_by( 'id', $this->user_id );
		$user->add_cap( 'do_stuff', true );
		$this->sender->do_sync();

		$server_user = $this->server_replica_storage->get_user( $this->user_id );
		$client_user = get_user_by( 'id', $this->user_id );
		unset( $client_user->data->user_pass );
		$this->assertUsersEqual( $client_user, $server_user );

		// lets update the capability
		$user->add_cap( 'do_stuff', false );
		$this->sender->do_sync();

		$server_user = $this->server_replica_storage->get_user( $this->user_id );

		$client_user = get_user_by( 'id', $this->user_id );
		unset( $client_user->data->user_pass );
		$this->assertUsersEqual( $client_user, $server_user );
	}

	public function test_user_remove_capability_is_synced() {
		$user = get_user_by( 'id', $this->user_id );
		$user->add_cap( 'do_stuff', true );
		$this->sender->do_sync();

		$server_user = $this->server_replica_storage->get_user( $this->user_id );
		$client_user = get_user_by( 'id', $this->user_id );
		unset( $client_user->data->user_pass );
		$this->assertUsersEqual( $client_user, $server_user );

		// lets update the capability
		$user->remove_cap( 'do_stuff' );
		$this->sender->do_sync();

		$server_user = $this->server_replica_storage->get_user( $this->user_id );

		$client_user = get_user_by( 'id', $this->user_id );
		unset( $client_user->data->user_pass );
		$this->assertUsersEqual( $client_user, $server_user );
	}

	public function test_user_remove_all_capability_is_synced() {
		$user = get_user_by( 'id', $this->user_id );
		$user->add_cap( 'do_stuff', true );
		$this->sender->do_sync();

		$server_user = $this->server_replica_storage->get_user( $this->user_id );
		$client_user = get_user_by( 'id', $this->user_id );
		unset( $client_user->data->user_pass );

		$this->assertUsersEqual( $client_user, $server_user );

		// lets update the capability
		$user->remove_all_caps();
		$this->sender->do_sync();

		$server_user = $this->server_replica_storage->get_user( $this->user_id );
		$client_user = get_user_by( 'id', $this->user_id );
		unset( $client_user->data->user_pass );

		$this->assertUsersEqual( $client_user, $server_user );
	}

	public function test_sync_allowed_file_type() {
		$server_user_file_mime_types = $this->server_replica_storage->get_allowed_mime_types( $this->user_id );
		$this->assertEquals( get_allowed_mime_types( $this->user_id ), $server_user_file_mime_types );
	}

	public function test_deletes_users_removed_from_multisite() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Run it in multi site mode' );
		}

		$original_blog_id = get_current_blog_id();

		// NOTE this is necessary because WPMU causes certain assumptions about transients
		// to be wrong, and tests to explode. @see: https://github.com/sheabunge/WordPress/commit/ff4f1bb17095c6af8a0f35ac304f79074f3c3ff6
		global $wpdb;

		$suppress      = $wpdb->suppress_errors();
		$other_blog_id = wpmu_create_blog( 'foo.com', '', 'My Blog', $this->user_id );
		$wpdb->suppress_errors( $suppress );

		$other_blog_user_id = self::factory()->user->create();
		add_user_to_blog( $other_blog_id, $other_blog_user_id, 'administrator' );
		remove_user_from_blog( $other_blog_user_id, $original_blog_id );

		$this->sender->do_sync();

		$this->assertNull( $this->server_replica_storage->get_user( $other_blog_user_id ) );
	}

	public function test_get_object_by_id_skips_users_of_other_sites() {
		global $wpdb;

		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Run it in multi site mode' );
		}

		$original_blog_id = get_current_blog_id();

		$suppress      = $wpdb->suppress_errors();
		$other_blog_id = wpmu_create_blog( 'foo.com', '', 'My Blog', $this->user_id );
		$wpdb->suppress_errors( $suppress );

		$other_site_user_id = self::factory()->user->create();
		add_user_to_blog( $other_blog_id, $other_site_user_id, 'administrator' );
		remove_user_from_blog( $other_site_user_id, $original_blog_id );

		$user_sync_module = Modules::get_module( 'users' );

		$this->assertFalse( $user_sync_module->get_object_by_id( 'user', $other_site_user_id ) );
		$this->assertSame( array(), $user_sync_module->get_objects_by_id( 'user', array( $other_site_user_id ) ) );
		$this->assertNotFalse( $user_sync_module->get_object_by_id( 'user', $this->user_id ) );
	}

	public function test_get_object_by_id_returns_users_of_other_sites_to_wpcom() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Run it in multi site mode' );
		}

		$other_site_user_id = self::factory()->user->create();
		remove_user_from_blog( $other_site_user_id, get_current_blog_id() );

		$this->set_rest_authentication( true, 'blog' );
		try {
			$user = Modules::get_module( 'users' )->get_object_by_id( 'user', $other_site_user_id );
		} finally {
			$this->set_rest_authentication( null, null );
		}

		$this->assertInstanceOf( WP_User::class, $user );
		$this->assertSame( $other_site_user_id, $user->ID );
	}

	/**
	 * Set how the current request was signed.
	 *
	 * @param bool|null   $status Whether the signature was valid.
	 * @param string|null $type   Token type.
	 */
	private function set_rest_authentication( $status, $type ) {
		$instance   = Rest_Authentication::init();
		$reflection = new ReflectionClass( $instance );
		foreach ( array(
			'rest_authentication_status' => $status,
			'rest_authentication_type'   => $type,
		) as $name => $value ) {
			$property = $reflection->getProperty( $name );
			// @todo Remove this call once we no longer need to support PHP <8.1.
			if ( PHP_VERSION_ID < 80100 ) {
				$property->setAccessible( true );
			}
			$property->setValue( $instance, $value );
		}
	}

	public function test_syncs_users_added_to_multisite() {
		global $wpdb;

		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Run it in multi site mode' );
		}

		$original_blog_id = get_current_blog_id();

		// create a different blog
		$suppress      = $wpdb->suppress_errors();
		$other_blog_id = wpmu_create_blog( 'foo.com', '', 'My Blog', $this->user_id );
		$wpdb->suppress_errors( $suppress );

		// create a user from within that blog (won't be synced)
		switch_to_blog( $other_blog_id );
		$mu_blog_user_id = self::factory()->user->create();
		restore_current_blog();

		$this->sender->do_sync();
		$this->server_event_storage->reset(); // reset all the events...
		$this->assertNull( $this->server_replica_storage->get_user( $mu_blog_user_id ) );

		add_user_to_blog( $original_blog_id, $mu_blog_user_id, 'administrator' );

		$this->sender->do_sync();

		$this->assertNotNull( $this->server_replica_storage->get_user( $mu_blog_user_id ) );

		$add_event = $this->server_event_storage->get_most_recent_event( 'jetpack_sync_add_user' );
		$this->assertTrue( (bool) $add_event );

		$save_event = $this->server_event_storage->get_most_recent_event( 'jetpack_sync_save_user' );
		$this->assertFalse( (bool) $save_event );

		$user_sync_module = Modules::get_module( 'users' );
		$synced_user      = $add_event->args[0];

		// grab the codec - we need to simulate the stripping of types that comes with encoding/decoding
		$codec = $this->sender->get_codec();

		$retrieved_user = $codec->decode(
			$codec->encode(
				$user_sync_module->get_object_by_id( 'user', $mu_blog_user_id )
			)
		);

		// TODO: this is to address a testing bug, alas :/
		unset( $retrieved_user->data->allowed_mime_types );
		unset( $retrieved_user->data->is_connected );

		$this->assertEquals( $synced_user, $retrieved_user );
	}

	public function test_syncs_user_authentication_attempts() {
		$user_id = self::factory()->user->create( array( 'user_login' => 'foobar' ) );

		// TODO: ideally we would do wp_signon to trigger this event, but it tries to send headers and
		// causes an error.

		add_filter( 'pre_http_request', array( 'Jetpack_Sync_TestBase', 'pre_http_request_bruteprotect_api' ), 10, 3 );
		do_action( 'wp_login', 'foobar', get_user_by( 'ID', $user_id ) );
		remove_filter( 'pre_http_request', array( 'Jetpack_Sync_TestBase', 'pre_http_request_bruteprotect_api' ) );

		$this->sender->do_sync();

		$event                    = $this->server_event_storage->get_most_recent_event( 'jetpack_wp_login' );
		$user_data_sent_to_server = $event->args[1];
		$this->assertEquals( 'foobar', $user_data_sent_to_server->data->user_login );
		$this->assertEquals( $user_id, $user_data_sent_to_server->ID );
		$this->assertFalse( isset( $user_data_sent_to_server->data->user_pass ) );
	}

	public function test_does_not_sync_user_authentication_attempts_with_empty_user() {
		add_filter( 'pre_http_request', array( 'Jetpack_Sync_TestBase', 'pre_http_request_bruteprotect_api' ), 10, 3 );
		do_action( 'wp_login', '', new WP_User() );
		remove_filter( 'pre_http_request', array( 'Jetpack_Sync_TestBase', 'pre_http_request_bruteprotect_api' ) );

		$this->sender->do_sync();

		$event = $this->server_event_storage->get_most_recent_event( 'jetpack_wp_login' );
		$this->assertFalse( $event );
	}

	public function test_syncs_user_logout_event() {
		$user_id = self::factory()->user->create( array( 'user_login' => 'foobar' ) );

		// TODO: ideally we would do wp_logout to trigger this event, but it tries to send headers and
		// causes an error.
		wp_set_current_user( $user_id );
		do_action( 'wp_logout', $user_id );

		$this->sender->do_sync();

		$event = $this->server_event_storage->get_most_recent_event( 'wp_logout' );
		$this->assertEquals( 'foobar', $event->args[0] );
		$user_data_sent_to_server = $event->args[1];
		$this->assertEquals( 'foobar', $user_data_sent_to_server->data->user_login );
		$this->assertFalse( isset( $user_data_sent_to_server->data->user_pass ) );
	}

	public function test_syncs_user_logout_event_without_user() {
		$current_user_id = get_current_user_id();
		wp_set_current_user( 0 );
		do_action( 'wp_logout', 0 );

		$this->sender->do_sync();

		wp_set_current_user( $current_user_id );

		$event = $this->server_event_storage->get_most_recent_event( 'wp_logout' );
		$this->assertFalse( $event );
	}

	public function test_deleted_user_during_sync_doesnt_cause_error() {
		$this->server_event_storage->reset();

		do_action( 'jetpack_sync_save_user', null );

		$this->sender->do_sync();

		$event = $this->server_event_storage->get_most_recent_event( 'jetpack_sync_save_user' );

		$this->assertFalse( $event );
	}

	public function test_maybe_demote_master_user_method() {
		// set up
		$current_master_id = self::factory()->user->create( array( 'user_login' => 'current_master' ) );
		$new_master_id     = self::factory()->user->create( array( 'user_login' => 'new_master' ) );

		$current_master = get_user_by( 'id', $current_master_id );
		$current_master->set_role( 'author' );

		$new_master = get_user_by( 'id', $new_master_id );
		$new_master->set_role( 'administrator' );
		Jetpack_Options::update_option( 'master_user', $current_master_id );
		Jetpack_Options::update_option(
			'user_tokens',
			array(
				$current_master_id => 'apple.a.' . $current_master_id,
				$new_master_id     => 'kiwi.a.' . $new_master_id,
			)
		);

		// maybe
		Users::maybe_demote_master_user( $current_master_id );
		$this->assertEquals( $new_master_id, Jetpack_Options::get_option( 'master_user' ) );

		// don't demote user that if the user is still an admin.
		Users::maybe_demote_master_user( $new_master_id );
		$this->assertEquals( 'administrator', $new_master->roles[0] );
		$this->assertEquals( $new_master_id, Jetpack_Options::get_option( 'master_user' ), 'Do not demote the master user if the user is still an admin' );

		$new_master->set_role( 'author' );
		// don't demote user if the user one the only admin that is connected.
		Users::maybe_demote_master_user( $new_master_id );
		$this->assertEquals( $new_master_id, Jetpack_Options::get_option( 'master_user' ), 'Do not demote user if the user is the only connected user.' );
	}

	/**
	 * A locked protected owner anchor does not stop a demoted owner being replaced.
	 *
	 * Covers the deprecated Sync path only: Connection's handover keeps a locked owner.
	 *
	 * The anchor names a WordPress.com identity and `master_user` is a local pointer at it, so
	 * the two are allowed to diverge: the predicates consumers gate on report the mismatch, and
	 * the promote-on-connect hook realigns them.
	 */
	public function test_a_locked_anchor_does_not_stop_a_demoted_owner_being_replaced() {
		$demoted_id     = self::factory()->user->create( array( 'user_login' => 'anchored_master' ) );
		$replacement_id = self::factory()->user->create( array( 'user_login' => 'anchored_replacement' ) );

		get_user_by( 'id', $demoted_id )->set_role( 'administrator' );
		get_user_by( 'id', $replacement_id )->set_role( 'administrator' );

		Jetpack_Options::update_option( 'master_user', $demoted_id );
		Jetpack_Options::update_option(
			'user_tokens',
			array(
				$demoted_id     => 'apple.a.' . $demoted_id,
				$replacement_id => 'kiwi.a.' . $replacement_id,
			)
		);
		Protected_Owner::set( 4242, $demoted_id );
		Utils::set_wpcom_user_id( $demoted_id, 4242 );

		// Without the binding the gate falls back to a WordPress.com lookup and answers false,
		// which would let a guard keyed on it pass this test without ever firing.
		$this->assertTrue( ( new Jetpack_Connection() )->has_protected_owner(), 'Test setup: the owner should be protected.' );

		get_user_by( 'id', $demoted_id )->set_role( 'author' );
		Users::maybe_demote_master_user( $demoted_id );

		$this->assertEquals( $replacement_id, Jetpack_Options::get_option( 'master_user' ) );
		$this->assertNotNull( Protected_Owner::get_locked(), 'The anchor outlives the pointer moving.' );
	}

	public function test_returns_user_object_by_id() {
		$user_sync_module = Modules::get_module( 'users' );

		// get the synced object
		$event       = $this->server_event_storage->get_most_recent_event( 'jetpack_sync_register_user' );
		$synced_user = $event->args[0];

		// grab the codec - we need to simulate the stripping of types that comes with encoding/decoding
		$codec = $this->sender->get_codec();

		$retrieved_user = $codec->decode(
			$codec->encode(
				$user_sync_module->get_object_by_id( 'user', $this->user_id )
			)
		);

		// TODO: this is to address a testing bug, alas :/
		unset( $retrieved_user->data->allowed_mime_types );

		$this->assertFalse( $retrieved_user->data->is_connected );
		unset( $retrieved_user->data->is_connected );

		$this->assertEquals( $synced_user, $retrieved_user );
	}

	public function test_returns_user_object_by_id_with_connected_user() {
		Jetpack_Options::update_option(
			'user_tokens',
			array(
				$this->user_id => 'apple.a.' . $this->user_id,
			)
		);

		$user_sync_module = Modules::get_module( 'users' );
		// grab the codec - we need to simulate the stripping of types that comes with encoding/decoding
		$codec = $this->sender->get_codec();

		$retrieved_user = $codec->decode(
			$codec->encode(
				$user_sync_module->get_object_by_id( 'user', $this->user_id )
			)
		);

		$this->assertTrue( $retrieved_user->data->is_connected );
	}

	public function test_update_user_locale_changed_is_synced() {
		update_user_meta( $this->user_id, 'locale', 'en_GB' );
		$this->sender->do_sync();

		$event = $this->server_event_storage->get_most_recent_event( 'jetpack_sync_save_user' );
		$this->assertTrue( $event->args[1]['locale_changed'] );

		$server_user_local = $this->server_replica_storage->get_user_locale( $this->user_id );
		$this->assertEquals( get_user_locale( $this->user_id ), $server_user_local );
	}

	/**
	 * A user's own locale is synced even when a multilingual plugin filters the request's `locale` to match it.
	 */
	public function test_user_locale_is_synced_when_request_locale_matches_it() {
		add_filter(
			'locale',
			function () {
				return 'de_DE';
			}
		);
		update_user_meta( $this->user_id, 'locale', 'de_DE' );
		$this->sender->do_sync();

		$this->assertSame( 'de_DE', $this->server_replica_storage->get_user_locale( $this->user_id ) );
	}

	public function test_delete_user_locale_is_synced() {
		delete_user_meta( $this->user_id, 'locale' );
		$this->sender->do_sync();

		$event = $this->server_event_storage->get_most_recent_event( 'jetpack_sync_save_user' );
		$this->assertTrue( $event->args[1]['locale_changed'] );

		$server_user_local = $this->server_replica_storage->get_user_locale( $this->user_id );
		$this->assertSame( '', $server_user_local );
	}

	public function test_delete_user_from_network() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Run it in multi site mode' );
		}

		$this->server_event_storage->reset();

		wpmu_delete_user( $this->user_id );

		$this->sender->do_sync();

		$event = $this->server_event_storage->get_most_recent_event( 'jetpack_deleted_user' );
		$this->assertNotEmpty( $event );
		$this->assertEquals( $this->user_id, $event->args[0] );
		$this->assertEmpty( $event->args[1] ); // reassign user_id
		$this->assertTrue( $event->args[2] ); // is network

		$event = $this->server_event_storage->get_most_recent_event( 'jetpack_removed_user_from_blog' );
		$this->assertNotEmpty( $event );

		$this->assertNull( $this->server_replica_storage->get_user( $this->user_id ) );
	}

	public function test_remove_user_from_blog_without_reassign() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Run it in multi site mode' );
		}

		// NOTE this is necessary because WPMU causes certain assumptions about transients
		// to be wrong, and tests to explode. @see: https://github.com/sheabunge/WordPress/commit/ff4f1bb17095c6af8a0f35ac304f79074f3c3ff6.
		global $wpdb;

		$suppress = $wpdb->suppress_errors();
		$blog_id  = wpmu_create_blog( 'foo.com', '', 'My Blog', $this->user_id );
		$wpdb->suppress_errors( $suppress );

		add_user_to_blog( $this->user_id, $blog_id, 'administrator' );

		switch_to_blog( $blog_id );
		\Jetpack_Options::update_option( 'blog_token', 'asdasd.123123' );
		\Jetpack_Options::update_option( 'id', 1234 );
		restore_current_blog();

		$this->server_event_storage->reset();

		remove_user_from_blog( $this->user_id, $blog_id );

		// Switch to blog user was removed from so we can send sync action from that blog.
		switch_to_blog( $blog_id );

		$this->sender->do_sync();

		\Jetpack_Options::delete_option( 'blog_token' );
		\Jetpack_Options::delete_option( 'id' );

		// Switch back to the blog we were on.
		restore_current_blog();

		$event = $this->server_event_storage->get_most_recent_event( 'jetpack_deleted_user' );
		$this->assertFalse( $event );

		// With current blog.
		$event = $this->server_event_storage->get_most_recent_event( 'jetpack_removed_user_from_blog' );
		$this->assertEmpty( $event );

		// With blog user was removed from.
		$event = $this->server_event_storage->get_most_recent_event( 'jetpack_removed_user_from_blog', $blog_id );
		$this->assertNotEmpty( $event );
		$this->assertEquals( $this->user_id, $event->args['0'] );
		$this->assertSame( 0, $event->args['1'] );
	}

	public function test_remove_user_from_blog_with_reassign() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Run it in multi site mode' );
		}

		// NOTE this is necessary because WPMU causes certain assumptions about transients
		// to be wrong, and tests to explode. @see: https://github.com/sheabunge/WordPress/commit/ff4f1bb17095c6af8a0f35ac304f79074f3c3ff6.
		global $wpdb;

		$suppress = $wpdb->suppress_errors();
		$blog_id  = wpmu_create_blog( 'foo.com', '', 'My Blog', $this->user_id );
		$wpdb->suppress_errors( $suppress );

		switch_to_blog( $blog_id );
		\Jetpack_Options::update_option( 'blog_token', 'asdasd.123123' );
		\Jetpack_Options::update_option( 'id', 1234 );
		restore_current_blog();

		add_user_to_blog( $blog_id, $this->user_id, 'administrator' );

		$other_user_id = self::factory()->user->create();
		add_user_to_blog( $blog_id, $other_user_id, 'administrator' );

		$this->server_event_storage->reset();

		remove_user_from_blog( $this->user_id, $blog_id, $other_user_id );

		// Switch to blog user was removed from so we can send sync action from that blog.
		switch_to_blog( $blog_id );

		$this->sender->do_sync();

		\Jetpack_Options::delete_option( 'blog_token' );
		\Jetpack_Options::delete_option( 'id' );

		// Switch back to the blog we were on.
		restore_current_blog();

		$event = $this->server_event_storage->get_most_recent_event( 'jetpack_deleted_user' );
		$this->assertFalse( $event );

		// With current blog.
		$event = $this->server_event_storage->get_most_recent_event( 'jetpack_removed_user_from_blog' );
		$this->assertEmpty( $event );

		// With blog user was removed from.
		$event = $this->server_event_storage->get_most_recent_event( 'jetpack_removed_user_from_blog', $blog_id );
		$this->assertNotEmpty( $event );
		$this->assertEquals( $this->user_id, $event->args['0'] );
		$this->assertEquals( $other_user_id, $event->args['1'] );
	}

	public function test_no_save_user_sync_action_when_creating_user() {
		$this->server_event_storage->reset();
		self::factory()->user->create();

		$this->sender->do_sync();

		$event = $this->server_event_storage->get_most_recent_event( 'jetpack_sync_save_user' );
		$this->assertFalse( $event );

		$event = $this->server_event_storage->get_most_recent_event( 'jetpack_sync_register_user' );
		$this->assertNotEmpty( $event );
	}

	public function test_invite_user_sync_invite_event() {
		$this->server_event_storage->reset();
		// Fake it till you make it
		Constants::set_constant( 'JETPACK_INVITE_ACCEPTED', true );
		// We modify the input here to mimick the same call structure of the update user endpoint.
		Utils::generate_user( $this->get_invite_user_data() );
		$this->sender->do_sync();

		Constants::clear_constants();

		$event = $this->server_event_storage->get_most_recent_event( 'jetpack_sync_save_user' );
		$this->assertFalse( $event );

		$event = $this->server_event_storage->get_most_recent_event( 'jetpack_sync_register_user' );

		$this->assertTrue( $event->args[1]['invitation_accepted'] );
		$this->assertEquals( 'editor', $event->args[0]->roles[0] );
	}

	public function test_invite_user_sync_invite_event_false() {
		$this->server_event_storage->reset();
		// Fake it till we make it
		Constants::set_constant( 'JETPACK_INVITE_ACCEPTED', false );
		// We modify the input here to mimick the same call structure of the update user endpoint.
		Utils::generate_user( $this->get_invite_user_data() );
		$this->sender->do_sync();

		Constants::clear_constants();

		$event = $this->server_event_storage->get_most_recent_event( 'jetpack_sync_save_user' );
		$this->assertFalse( $event );

		$event = $this->server_event_storage->get_most_recent_event( 'jetpack_sync_register_user' );
		$this->assertFalse( isset( $event->args[1]['invitation_accepted'] ) );
		$this->assertEquals( 'editor', $event->args[0]->roles[0] );
	}

	public function test_sends_insecure_password_flag() {
		$user = get_user_by( 'ID', $this->user_id );

		do_action( 'authenticate', $user, $user->user_login, 'admin' );

		add_filter( 'pre_http_request', array( 'Jetpack_Sync_TestBase', 'pre_http_request_bruteprotect_api' ), 10, 3 );
		do_action( 'wp_login', $user->user_login, $user );
		remove_filter( 'pre_http_request', array( 'Jetpack_Sync_TestBase', 'pre_http_request_bruteprotect_api' ) );

		$this->sender->do_sync();

		$action = $this->server_event_storage->get_most_recent_event( 'jetpack_wp_login' );

		$this->assertInstanceOf( 'stdClass', $action );
		$this->assertArrayHasKey( 'warning', $action->args[2] );
	}

	public function test_does_not_send_insecure_password_flags_on_secure_password() {
		$user = get_user_by( 'ID', $this->user_id );

		do_action( 'authenticate', $user, $user->user_login, wp_generate_password( 25 ) );

		add_filter( 'pre_http_request', array( 'Jetpack_Sync_TestBase', 'pre_http_request_bruteprotect_api' ), 10, 3 );
		do_action( 'wp_login', $user->user_login, $user );
		remove_filter( 'pre_http_request', array( 'Jetpack_Sync_TestBase', 'pre_http_request_bruteprotect_api' ) );

		$this->sender->do_sync();

		$action = $this->server_event_storage->get_most_recent_event( 'jetpack_wp_login' );

		foreach ( $action->args as $value ) {
			if ( ! is_array( $value ) ) {
				continue;
			}
			$this->assertArrayNotHasKey( 'warning', $value );
		}
	}

	/**
	 * Data Provider for test_update_user_field_is_synced tests.
	 *
	 * @return array
	 */
	public static function get_user_fields_and_flags() {

		return array(
			array(
				'user_nicename',
				'dummy',
				'nicename_changed',
			),
			array(
				'user_url',
				'http://dummy.com',
				'url_changed',
			),
			array(
				'user_registered',
				'2022-12-12 10:10:10',
				'registration_date_changed',
			),
			array(
				'user_activation_key',
				'dummy_key',
				'activation_key_changed',
			),
			array(
				'display_name',
				'Dummy',
				'display_name_changed',
			),
		);
	}

	/**
	 * Test that user field updates are synced with the appropriate flags.
	 *
	 * @dataProvider get_user_fields_and_flags
	 *
	 * @param string $field_name  User field name to update.
	 * @param mixed  $field_value User field value to set.
	 * @param string $user_flag   The expected user flag that should be synced.
	 */
	#[DataProvider( 'get_user_fields_and_flags' )]
	public function test_update_user_field_is_synced( $field_name, $field_value, $user_flag ) {
		wp_update_user(
			array(
				'ID'        => $this->user_id,
				$field_name => $field_value,
			)
		);

		$this->sender->do_sync();

		$server_user = $this->server_replica_storage->get_user( $this->user_id );
		$this->assertEquals( $field_value, $server_user->data->$field_name );

		$events = $this->server_event_storage->get_all_events( 'jetpack_sync_save_user' );
		$this->assertTrue( $events[0]->args[1][ $user_flag ] );
		$this->assertEquals( $this->user_id, $events[0]->args[0]->ID );
	}

	protected function assertUsersEqual( $user1, $user2 ) {
		// order-independent comparison
		$user1_array = get_object_vars( $user1->data );
		$user2_array = get_object_vars( $user2->data );

		// we don't compare passwords because we don't sync them!
		unset( $user1_array['user_pass'] );
		unset( $user2_array['user_pass'] );

		$this->assertTrue( array_diff( $user1_array, $user2_array ) === array_diff( $user2_array, $user1_array ) );
	}

	private function get_invite_user_data() {
		return (object) array(
			'ID'           => 1234,
			'first_name'   => '',
			'last_name'    => '',
			'url'          => '',
			'login'        => 'test_user_invite',
			'email'        => 'test_user_invite@example.com',
			'role'         => 'editor',
			'display_name' => 'Gill',
			'description'  => '',
		);
	}
}
