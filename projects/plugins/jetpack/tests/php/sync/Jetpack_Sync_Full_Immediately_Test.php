<?php

use Automattic\Jetpack\Sync\Actions;
use Automattic\Jetpack\Sync\Health;
use Automattic\Jetpack\Sync\Modules;
use Automattic\Jetpack\Sync\Modules\Full_Sync;
use Automattic\Jetpack\Sync\Settings;
use PHPUnit\Framework\Attributes\DataProvider;

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed

require_once __DIR__ . '/Jetpack_Sync_TestBase.php';

if ( ! function_exists( 'jetpack_foo_full_sync_callable' ) ) {
	function jetpack_foo_full_sync_callable() {
		return 'the value';
	}
}

class Jetpack_Sync_Full_Immediately_Test extends Jetpack_Sync_TestBase {

	/** @var \Automattic\Jetpack\Sync\Modules\Full_Sync_Immediately */
	private $full_sync;

	private $full_sync_end_range;
	private $full_sync_start_config;
	private $synced_user_ids;

	private $started_sync_count       = 0;
	private $test_posts_count         = 20;
	private $test_comments_count      = 11;
	private $before_module_sync_count = 0;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		Settings::reset_data();

		$this->full_sync = Modules::get_module( 'full-sync' );

		$this->server_replica_storage->reset();
		$this->sender->reset_data();
		$this->sender->set_enqueue_wait_time( 0 );
	}

	public function test_sync_start_action_with_ranges() {
		$post = self::factory()->post->create();
		self::factory()->comment->create_post_comments( $post, 11 );

		$this->full_sync->start();
		$this->sender->do_full_sync();

		$start_event = $this->server_event_storage->get_most_recent_event( 'jetpack_full_sync_start' );
		$this->assertTrue( $start_event !== false );

		list( $config, $range ) = $start_event->args;

		$this->assertTrue( $config !== false );

		$this->assertTrue( isset( $range['posts']->max ) );
		$this->assertTrue( isset( $range['posts']->min ) );
		$this->assertTrue( isset( $range['posts']->count ) );

		$this->assertTrue( isset( $range['comments']->max ) );
		$this->assertTrue( isset( $range['comments']->min ) );
		$this->assertTrue( isset( $range['comments']->count ) );
	}

	public function test_sync_health_in_sync_on_full_sync_end() {
		Health::update_status( Health::STATUS_OUT_OF_SYNC );
		$this->assertEquals( Health::STATUS_OUT_OF_SYNC, Health::get_status() );
		$post = self::factory()->post->create();
		self::factory()->comment->create_post_comments( $post, 11 );

		$this->full_sync->start();
		$this->sender->do_full_sync();
		$this->assertEquals( Health::STATUS_IN_SYNC, Health::get_status() );
	}

	/** This only applies to the test replicastore - in production we overlay data. */
	public function test_sync_start_resets_storage() {
		self::factory()->post->create();
		$this->sender->do_sync();

		$this->assertSame( 1, $this->server_replica_storage->post_count() );

		$this->sender->send_action( 'jetpack_full_sync_start' );
		$this->assertSame( 0, $this->server_replica_storage->post_count() );

		$this->full_sync->start();
		$this->sender->do_full_sync();

		$this->assertSame( 1, $this->server_replica_storage->post_count() );
	}

	public function test_sync_start_resets_previous_sync_and_sends_full_sync_cancelled() {
		self::factory()->post->create();
		$this->full_sync->start();
		$this->sender->do_full_sync();
		// fake the last sync being in progress
		$this->full_sync->update_status( array( 'finished' => false ) );
		$this->full_sync->start();

		$this->sender->do_full_sync();

		$cancelled_event = $this->server_event_storage->get_all_events( 'jetpack_full_sync_cancelled' );

		$this->assertNotEmpty( $cancelled_event );
	}

	public function test_full_sync_lock_has_one_hour_timeout() {
		$this->started_sync_count = 0;

		add_action( 'jetpack_full_sync_start', array( $this, 'count_full_sync_start' ) );

		$this->full_sync->start();
		$this->sender->do_full_sync();
		$this->assertSame( 1, $this->started_sync_count );

		// fake the last sync being over an hour ago
		$prefix = Full_Sync::STATUS_OPTION_PREFIX;
		update_option( "{$prefix}_started", time() - 3700 );

		$this->full_sync->start();
		$this->sender->do_full_sync();

		$this->assertEquals( 2, $this->started_sync_count );
	}

	public function count_full_sync_start() {
		$this->started_sync_count += 1;
	}

	public function test_full_sync_can_select_modules() {
		$this->server_replica_storage->reset();
		$this->sender->reset_data();
		self::factory()->post->create();

		$this->full_sync->start( array( 'options' => true ) );

		$this->sender->do_full_sync();

		$start_event = $this->server_event_storage->get_most_recent_event( 'jetpack_full_sync_start' );

		$options_full_sync_actions = Modules::get_module( 'options' )->get_full_sync_actions();
		$options_event             = $this->server_event_storage->get_most_recent_event( $options_full_sync_actions[0] );

		$posts_full_sync_actions = Modules::get_module( 'posts' )->get_full_sync_actions();
		$posts_event             = $this->server_event_storage->get_most_recent_event( $posts_full_sync_actions[0] );

		$this->assertNotFalse( $start_event );
		$this->assertNotFalse( $options_event );
		$this->assertFalse( $posts_event );
	}

	public function test_full_sync_sends_wp_version() {
		$this->server_replica_storage->reset();
		$this->sender->reset_data();

		$this->full_sync->start();
		$this->sender->do_full_sync();

		global $wp_version;
		$this->assertEquals( $wp_version, $this->server_replica_storage->get_callable( 'wp_version' ) );
	}

	public function test_sync_post_filtered_content_was_filtered_when_syncing_all() {
		$post_id = self::factory()->post->create();
		$post    = get_post( $post_id );
		add_shortcode( 'foo', array( $this, 'foo_shortcode' ) );
		$post->post_content = '[foo]';
		wp_update_post( $post );
		$this->server_replica_storage->reset();
		$this->sender->reset_data();
		// this only applies to rendered content, which is off by default
		Settings::update_settings( array( 'render_filtered_content' => 1 ) );

		$this->full_sync->start();
		$this->sender->do_full_sync();

		$post_on_server = $this->server_replica_storage->get_post( $post->ID );
		$this->assertEquals( '[foo]', $post_on_server->post_content );
		$this->assertEquals( 'bar', trim( $post_on_server->post_content_filtered ) );
	}

	public function foo_shortcode() {
		return 'bar';
	}

	public function test_full_sync_sends_all_comments() {
		$post = self::factory()->post->create();
		self::factory()->comment->create_post_comments( $post, 11 );

		// simulate emptying the server storage
		$this->server_replica_storage->reset();
		$this->sender->reset_data();

		$this->full_sync->start();
		$this->sender->do_full_sync();

		$comments = $this->server_replica_storage->get_comments();
		$this->assertCount( 11, $comments );
	}

	public function test_full_sync_restores_newsletter_rules_and_manual_choice() {
		require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/subscriptions/subscriptions.php';
		Jetpack_Options::update_option( 'active_modules', array( 'subscriptions' ) );
		\Automattic\Jetpack\Extensions\Subscriptions\register_block();
		$post_id = self::factory()->post->create();
		$rules   = array(
			array(
				'id'      => 'news',
				'access'  => 'subscribers',
				'tier_id' => 0,
			),
		);
		update_option( 'jetpack_paywall_rules', $rules );
		update_post_meta( $post_id, '_jetpack_newsletter_access_manual', true );

		$this->sender->reset_data();
		$this->full_sync->start();
		$this->sender->do_full_sync();

		$this->assertSame( $rules, $this->server_replica_storage->get_option( 'jetpack_paywall_rules' ) );
		$this->assertSame( '1', $this->server_replica_storage->get_metadata( 'post', $post_id, '_jetpack_newsletter_access_manual', true ) );
	}

	public function test_full_sync_sends_comments_hidden_from_visitors() {
		require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/subscriptions/subscriptions.php';
		Jetpack_Options::update_option( 'active_modules', array( 'subscriptions' ) );
		\Automattic\Jetpack\Extensions\Subscriptions\register_block();
		$post = self::factory()->post->create();
		update_post_meta( $post, '_jetpack_newsletter_access', 'subscribers' );
		self::factory()->comment->create_post_comments( $post, 3 );
		// Full Sync sends on shutdown of a visitor's request, such as a comment POST.
		wp_set_current_user( 0 );
		$this->server_replica_storage->reset();
		$this->sender->reset_data();

		$this->full_sync->start();
		$this->sender->do_full_sync();

		$this->assertCount( 3, $this->server_replica_storage->get_comments() );
	}

	public function test_full_sync_sends_all_terms() {
		$number_of_terms_to_create = 11;
		$this->server_replica_storage->reset();
		$this->sender->reset_data();
		for ( $i = 0; $i < $number_of_terms_to_create; $i++ ) {
			wp_insert_term( 'category ' . $i, 'category' );
			wp_insert_term( 'term ' . $i, 'post_tag' );
		}

		// simulate emptying the server storage
		$this->server_replica_storage->reset();
		$this->sender->reset_data();

		$this->full_sync->start();
		$this->sender->do_full_sync();

		$terms = $this->server_replica_storage->get_terms( 'post_tag' );
		$this->assertCount( $number_of_terms_to_create, $terms );

		$terms = $this->server_replica_storage->get_terms( 'category' );
		$this->assertCount( $number_of_terms_to_create + 1, $terms ); // 11 + 1 (for uncategorized term)
	}

	public function test_full_sync_sends_all_terms_with_previous_interval_end() {
		Settings::update_settings( array( 'max_full_sync_terms' => 1 ) );

		for ( $i = 0; $i < 25; $i++ ) {
			wp_insert_term( 'term' . $i, 'post_tag' );
		}

		// The first event is for full sync start.
		$this->full_sync->start( array( 'terms' => true ) );
		$this->sender->do_full_sync();

		$event                 = $this->server_event_storage->get_most_recent_event( 'jetpack_full_sync_terms' );
		$previous_interval_end = $event->args['previous_end'];
		// The first batch has the previous_min_is not set.
		// We user ~0 to denote that the previous min id unknown.
		$this->assertEquals( '~0', $previous_interval_end );

		$this->full_sync->reset_data();
	}

	public function test_full_sync_send_immediately_skips_queue() {
		$posts_count = 100;
		self::factory()->post->create_many( $posts_count );

		$this->full_sync->start( array( 'posts' => true ) );
		$this->sender->do_full_sync();
		// $this->sender->do_full_sync() is not necessary! phpcs:ignore Squiz.PHP.CommentedOutCode.Found

		$this->assertCount( $posts_count, $this->server_replica_storage->get_posts() );
	}

	public function test_full_sync_sends_all_term_relationships() {
		global $wpdb;
		$this->sender->reset_data();

		$post_ids = self::factory()->post->create_many( 20 );

		foreach ( $post_ids as $post_id ) {
			wp_set_object_terms( $post_id, array( 'cat1', 'cat2', 'cat3' ), 'category', true );
			wp_set_object_terms( $post_id, array( 'tag1', 'tag2', 'tag3' ), 'post_tag', true );
		}

		$original_number_of_term_relationships = $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->term_relationships" );

		// simulate emptying the server storage
		$this->server_replica_storage->reset();

		$this->full_sync->start( array( 'term_relationships' => true ) );
		$this->sender->do_full_sync();

		$replica_number_of_term_relationships = count( $this->server_replica_storage->get_term_relationships() );
		$this->assertEquals( $original_number_of_term_relationships, $replica_number_of_term_relationships );
	}

	public function test_full_sync_sends_all_term_relationships_with_previous_interval_end() {
		$post_id = self::factory()->post->create();

		$terms = array();
		for ( $i = 0; $i < 25; $i++ ) {
			$terms[] = wp_insert_term( 'term ' . $i, 'category' );
		}

		// Sync the posts and terms first.
		$this->full_sync->start(
			array(
				'posts' => true,
				'terms' => true,
			)
		);
		$this->sender->do_full_sync();

		// Simulate emptying the server storage.
		$this->server_replica_storage->reset();
		$this->sender->reset_data();

		Settings::update_settings(
			array(
				'term_relationships_full_sync_item_size' => 10,
			)
		);

		foreach ( $terms as $term ) {
			wp_set_object_terms( $post_id, array( $term['term_id'] ), 'category', true );
		}

		// The first event is for full sync start.
		$this->full_sync->start( array( 'term_relationships' => 1 ) );
		$this->sender->do_full_sync();

		$event                 = $this->server_event_storage->get_most_recent_event( 'jetpack_full_sync_term_relationships' );
		$previous_interval_end = $event->args['previous_end'];

		$this->assertEquals(
			array(
				'object_id'        => Modules\Term_Relationships::MAX_INT,
				'term_taxonomy_id' => Modules\Term_Relationships::MAX_INT,
			),
			$previous_interval_end
		);
	}

	/**
	 * Full Sync is limited to users whose role is contributor or above.
	 * This test verifies only contributors are sent.
	 */
	public function test_full_sync_sends_all_users() {
		self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$first_user_id = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$user_id       = 0; // Phan thinks the for loop might not run and thus $user_id might not be declared, so let's initialize it.
		for ( $i = 0; $i < 9; $i++ ) {
			$user_id = self::factory()->user->create( array( 'role' => 'contributor' ) );
		}

		update_user_meta( $user_id, 'locale', 'en_GB' );
		// simulate emptying the server storage
		$this->server_replica_storage->reset();
		$this->sender->reset_data();

		$this->full_sync->start();
		$this->sender->do_full_sync();

		// 10 + 1 = 1 users gets always created.
		$this->assertEquals( 11, $this->server_replica_storage->user_count() );
		$user = $this->server_replica_storage->get_user( $user_id );
		$this->assertEquals( get_allowed_mime_types( $user_id ), $this->server_replica_storage->get_allowed_mime_types( $user_id ) );

		$this->assertEquals( get_user_locale( $user_id ), $this->server_replica_storage->get_user_locale( $user_id ) );
		$this->assertSame( '', $this->server_replica_storage->get_user_locale( $first_user_id ) );

		// Lets make sure that we don't send users passwords around.
		$this->assertFalse( isset( $user->data->user_pass ) );
	}

	/**
	 * Capabilities and user_level (null for no row) of a user, and whether full sync sends it.
	 *
	 * @return array
	 */
	public static function user_role_and_level_provider() {
		return array(
			'administrator, no user level' => array( array( 'administrator' => true ), true ),
			'administrator, integer value' => array( array( 'administrator' => 1 ), true ),
			'administrator, string value'  => array( array( 'administrator' => '1' ), true ),
			'administrator, user level 0'  => array( array( 'administrator' => true ), true, '0' ),
			'contributor, no user level'   => array( array( 'contributor' => true ), true ),
			'subscriber, no user level'    => array( array( 'subscriber' => true ), false ),
			'subscriber, user level 0'     => array( array( 'subscriber' => true ), false, '0' ),
			'subscriber, user level 10'    => array( array( 'subscriber' => true ), false, '10' ),
			'no role, user level 10'       => array( array(), false, '10' ),
		);
	}

	/**
	 * @dataProvider user_role_and_level_provider
	 *
	 * @param array       $capabilities Value of the user's capabilities meta.
	 * @param bool        $is_synced    Whether full sync should send the user.
	 * @param string|null $user_level   Value of the user's user_level meta, or null for no row.
	 */
	#[DataProvider( 'user_role_and_level_provider' )]
	public function test_full_sync_selects_users_by_role_not_user_level( $capabilities, $is_synced, $user_level = null ) {
		global $wpdb;
		$user_id = self::factory()->user->create();
		update_user_meta( $user_id, $wpdb->prefix . 'capabilities', $capabilities );
		if ( null === $user_level ) {
			delete_user_meta( $user_id, $wpdb->prefix . 'user_level' );
		} else {
			update_user_meta( $user_id, $wpdb->prefix . 'user_level', $user_level );
		}

		$this->server_replica_storage->reset();
		$this->full_sync->start();
		$this->sender->do_full_sync();

		$this->assertSame( $is_synced, null !== $this->server_replica_storage->get_user( $user_id ) );
	}

	public function test_full_sync_sends_users_hidden_from_user_queries() {
		global $wpdb;
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$hide    = static function ( $query ) use ( $wpdb, $user_id ) {
			$query->query_where .= $wpdb->prepare( " AND {$wpdb->users}.ID != %d", $user_id ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		};
		add_action( 'pre_user_query', $hide );

		$this->server_replica_storage->reset();
		$this->full_sync->start();
		$this->sender->do_full_sync();
		remove_action( 'pre_user_query', $hide );

		$this->assertNotNull( $this->server_replica_storage->get_user( $user_id ) );
	}

	public function test_full_sync_sends_previous_interval_end_for_users() {
		$user_ids = array();
		for ( $i = 0; $i < 45; $i++ ) {
			$user_ids[] = self::factory()->user->create();
		}

		// The first event is for full sync start.
		$this->full_sync->start( array( 'users' => true ) );
		$this->sender->do_full_sync();

		$events                = $this->server_event_storage->get_all_events( 'jetpack_full_sync_users' );
		$previous_interval_end = $events[0]->args['previous_end'];

		// The first batch has the previous_min_is not set.
		// We user ~0 to denote that the previous min id unknown.
		$this->assertEquals( '~0', $previous_interval_end );
	}

	public function test_full_sync_sends_only_current_blog_users_in_multisite() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Run it in multi site mode' );
		}

		$original_blog_id = get_current_blog_id();

		$user_id = self::factory()->user->create( array( 'role' => 'contributor' ) );

		// NOTE this is necessary because WPMU causes certain assumptions about transients
		// to be wrong, and tests to explode. @see: https://github.com/sheabunge/WordPress/commit/ff4f1bb17095c6af8a0f35ac304f79074f3c3ff6
		global $wpdb;

		$suppress      = $wpdb->suppress_errors();
		$other_blog_id = wpmu_create_blog( 'foo.com', '', 'My Blog', null );
		$wpdb->suppress_errors( $suppress );

		// let's create some users on the other blog
		switch_to_blog( $other_blog_id );
		$mu_blog_user_id       = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$added_mu_blog_user_id = self::factory()->user->create( array( 'role' => 'contributor' ) );
		restore_current_blog();

		// add one of the users to our current blog
		add_user_to_blog( $original_blog_id, $added_mu_blog_user_id, 'administrator' );

		// reset the storage, check value, and do full sync - storage should be set!
		$this->server_replica_storage->reset();
		$this->full_sync->start();
		$this->sender->do_full_sync();

		// admin user, our current-blog-created user and our "added" user
		$this->assertEquals( 3, $this->server_replica_storage->user_count() );

		$this->assertNotNull( $this->server_replica_storage->get_user( $user_id ) );
		$this->assertNotNull( $this->server_replica_storage->get_user( $added_mu_blog_user_id ) );
		$this->assertNull( $this->server_replica_storage->get_user( $mu_blog_user_id ) );

		// now switch to the other site and sync, and ensure that only that site's users get synced.
		switch_to_blog( $other_blog_id );
		$this->server_replica_storage->reset();
		$this->synced_user_ids = null;

		$this->full_sync->start();
		$this->sender->do_full_sync();

		$user_count             = $this->server_replica_storage->user_count();
		$srs_added_mu_blog_user = $this->server_replica_storage->get_user( $added_mu_blog_user_id );
		$srs_user               = $this->server_replica_storage->get_user( $user_id );
		$srs_mu_blog_user       = $this->server_replica_storage->get_user( $mu_blog_user_id );

		// restore context then run assertions.
		restore_current_blog();

		$this->assertEquals( 2, $user_count );

		// again, opposite users from previous sync.
		$this->assertNotNull( $srs_added_mu_blog_user );
		$this->assertNull( $srs_user );
		$this->assertNotNull( $srs_mu_blog_user );
	}

	public function record_full_synced_users( $user_ids ) {
		$this->synced_user_ids = $user_ids;
	}

	public function test_full_sync_sends_all_constants() {
		define( 'TEST_SYNC_ALL_CONSTANTS', 'foo' );

		$helper                 = new Jetpack_Sync_Test_Helper();
		$helper->array_override = array( 'TEST_SYNC_ALL_CONSTANTS' );
		add_filter( 'jetpack_sync_constants_whitelist', array( $helper, 'filter_override_array' ) );

		$this->sender->do_sync();

		// reset the storage, check value, and do full sync - storage should be set!
		$this->server_replica_storage->reset();

		$this->assertNull( $this->server_replica_storage->get_constant( 'TEST_SYNC_ALL_CONSTANTS' ) );

		$this->full_sync->start();
		$this->sender->do_full_sync();

		$this->assertEquals( 'foo', $this->server_replica_storage->get_constant( 'TEST_SYNC_ALL_CONSTANTS' ) );
	}

	public function test_full_sync_constants_updates_checksums() {
		define( 'FOO_SYNC_ALL_CONSTANTS', 'foo' );
		$this->resetCallableAndConstantTimeouts();
		$helper                 = new Jetpack_Sync_Test_Helper();
		$helper->array_override = array( 'FOO_SYNC_ALL_CONSTANTS' );
		add_filter( 'jetpack_sync_constants_whitelist', array( $helper, 'filter_override_array' ) );
		$this->full_sync->start();
		$this->sender->do_full_sync();

		$this->assertEquals( 'foo', $this->server_replica_storage->get_constant( 'FOO_SYNC_ALL_CONSTANTS' ) );

		// reset the storage, check value, and do full sync - storage should be set!
		$this->server_replica_storage->reset();
		$this->server_event_storage->reset();
		// Do Sync shouldn't send anything becuase the checksums are up to date.
		$this->sender->do_sync();
		$this->assertNull( $this->server_replica_storage->get_constant( 'FOO_SYNC_ALL_CONSTANTS' ) );
		$events = $this->server_event_storage->get_all_events( 'jetpack_sync_constant' );
		$this->assertEmpty( $events );
	}

	public function test_full_sync_sends_all_functions() {
		$callable_module = Modules::get_module( 'functions' );
		'@phan-var \Automattic\Jetpack\Sync\Modules\Callables $callable_module';
		$callable_module->set_callable_whitelist( array( 'jetpack_foo' => 'jetpack_foo_full_sync_callable' ) );
		$this->sender->do_sync();

		// reset the storage, check value, and do full sync - storage should be set!
		$this->server_replica_storage->reset();

		$this->assertNull( $this->server_replica_storage->get_callable( 'jetpack_foo' ) );

		$this->full_sync->start();
		$this->sender->do_full_sync();

		$this->assertEquals( 'the value', $this->server_replica_storage->get_callable( 'jetpack_foo' ) );
	}

	public function test_full_sync_sends_all_functions_inverse() {
		$callable_module = Modules::get_module( 'functions' );
		'@phan-var \Automattic\Jetpack\Sync\Modules\Callables $callable_module';
		$callable_module->set_callable_whitelist( array( 'jetpack_foo' => 'jetpack_foo_full_sync_callable' ) );

		// reset the storage, check value, and do full sync - storage should be set!
		$this->server_replica_storage->reset();

		$this->assertNull( $this->server_replica_storage->get_callable( 'jetpack_foo' ) );

		$this->full_sync->start();
		$this->sender->do_full_sync();
		$this->server_replica_storage->reset();
		$this->server_event_storage->reset();

		$this->resetCallableAndConstantTimeouts();
		$this->sender->do_sync();

		$this->assertNull( $this->server_replica_storage->get_callable( 'jetpack_foo' ) );
		$events = $this->server_event_storage->get_all_events( 'jetpack_sync_callable' );
		$this->assertEmpty( $events );
	}

	public function test_full_sync_sends_all_options() {
		delete_option( 'non_existant' );
		$options_module = Modules::get_module( 'options' );
		'@phan-var \Automattic\Jetpack\Sync\Modules\Options $options_module';
		$options_module->set_options_whitelist(
			array(
				'my_option',
				'my_prefix_value',
				'non_existant',
			)
		);
		update_option( 'my_option', 'foo' );
		update_option( 'my_prefix_value', 'bar' );
		update_option( 'my_non_synced_option', 'baz' );

		$this->sender->do_sync();

		// confirm sync worked as expected
		$this->assertEquals( 'foo', $this->server_replica_storage->get_option( 'my_option' ) );
		$this->assertEquals( 'bar', $this->server_replica_storage->get_option( 'my_prefix_value' ) );
		$this->assertFalse( $this->server_replica_storage->get_option( 'my_non_synced_option' ) );
		$this->assertFalse( $this->server_replica_storage->get_option( 'non_existant' ) );

		// reset the storage, check value, and do full sync - storage should be set!
		$this->server_replica_storage->reset();

		$this->assertFalse( $this->server_replica_storage->get_option( 'my_option' ) );
		$this->assertFalse( $this->server_replica_storage->get_option( 'my_prefix_value' ) );
		$this->assertFalse( $this->server_replica_storage->get_option( 'non_existant' ) );

		$this->full_sync->start();
		$this->sender->do_full_sync();

		$synced_options_event = $this->server_event_storage->get_most_recent_event( 'jetpack_full_sync_options' );
		$this->assertCount( 2, $synced_options_event->args, 'Size of synced options not as expected' );
		$this->assertEquals( 'foo', $synced_options_event->args['my_option'] );
		$this->assertEquals( 'bar', $synced_options_event->args['my_prefix_value'] );

		$this->assertEquals( 'foo', $this->server_replica_storage->get_option( 'my_option' ) );
		$this->assertEquals( 'bar', $this->server_replica_storage->get_option( 'my_prefix_value' ) );
		$this->assertFalse( $this->server_replica_storage->get_option( 'my_non_synced_option' ) );
		$this->assertFalse( $this->server_replica_storage->get_option( 'non_existant' ) );
	}

	public function test_full_sync_sends_all_network_options() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Run it in multi site mode' );
		}

		$network_options_module = Modules::get_module( 'network_options' );
		'@phan-var \Automattic\Jetpack\Sync\Modules\Network_Options $network_options_module';
		$network_options_module->set_network_options_whitelist(
			array(
				'my_option',
				'my_prefix_value',
			)
		);
		update_site_option( 'my_option', 'foo' );
		update_site_option( 'my_prefix_value', 'bar' );
		update_site_option( 'my_non_synced_option', 'baz' );

		$this->sender->do_sync();

		// confirm sync worked as expected
		$this->assertEquals( 'foo', $this->server_replica_storage->get_site_option( 'my_option' ), '' );
		$this->assertEquals( 'bar', $this->server_replica_storage->get_site_option( 'my_prefix_value' ) );
		$this->assertFalse( $this->server_replica_storage->get_site_option( 'my_non_synced_option' ) );

		// reset the storage, check value, and do full sync - storage should be set!
		$this->server_replica_storage->reset();

		$this->assertFalse( $this->server_replica_storage->get_site_option( 'my_option' ) );
		$this->assertFalse( $this->server_replica_storage->get_site_option( 'my_prefix_value' ) );

		$this->full_sync->start();
		$this->sender->do_full_sync();

		$this->assertEquals( 'foo', $this->server_replica_storage->get_site_option( 'my_option' ), 'Network options not synced during full sync' );
		$this->assertEquals( 'bar', $this->server_replica_storage->get_site_option( 'my_prefix_value' ) );
		$this->assertFalse( $this->server_replica_storage->get_site_option( 'my_non_synced_option' ) );
	}

	public function test_full_sync_sends_all_post_meta() {
		$post_id = self::factory()->post->create();

		Settings::update_settings( array( 'post_meta_whitelist' => array( 'test_meta_key', 'test_meta_array' ) ) );

		add_post_meta( $post_id, 'test_meta_key', 'foo' );
		add_post_meta( $post_id, 'test_meta_array', array( 'foo', 'bar' ) );

		$this->sender->do_sync();

		$this->assertEquals( 'foo', $this->server_replica_storage->get_metadata( 'post', $post_id, 'test_meta_key', true ) );
		$this->assertEquals(
			array(
				'foo',
				'bar',
			),
			$this->server_replica_storage->get_metadata( 'post', $post_id, 'test_meta_array', true )
		);

		// reset the storage, check value, and do full sync - storage should be set!
		$this->server_replica_storage->reset();

		$this->assertSame( '', $this->server_replica_storage->get_metadata( 'post', $post_id, 'test_meta_key', true ) );
		$this->assertSame( '', $this->server_replica_storage->get_metadata( 'post', $post_id, 'test_meta_array', true ) );

		$this->full_sync->start();
		$this->sender->do_full_sync();

		$this->assertEquals( 'foo', $this->server_replica_storage->get_metadata( 'post', $post_id, 'test_meta_key', true ) );
		$this->assertEquals(
			array(
				'foo',
				'bar',
			),
			$this->server_replica_storage->get_metadata( 'post', $post_id, 'test_meta_array', true )
		);
	}

	public function test_full_sync_doesnt_sends_forbiden_private_or_public_post_meta() {
		$post_id = self::factory()->post->create();

		Settings::update_settings( array( 'post_meta_whitelist' => array( 'a_public_meta' ) ) );

		// forbidden private meta
		add_post_meta( $post_id, '_test_meta_key', 'foo1' );
		add_post_meta( $post_id, '_test_meta_array', array( 'foo2', 'bar' ) );
		// forbidden public meta
		add_post_meta( $post_id, 'snapTW', 'foo3' );
		// ok private meta
		add_post_meta( $post_id, '_wp_attachment_metadata', 'foo4' );
		// ok public meta
		add_post_meta( $post_id, 'a_public_meta', 'foo5' );

		$this->sender->do_sync();
		$this->assertSame( '', $this->server_replica_storage->get_metadata( 'post', $post_id, '_test_meta_key', true ) );
		$this->assertSame( '', $this->server_replica_storage->get_metadata( 'post', $post_id, '_test_meta_array', true ) );
		$this->assertSame( '', $this->server_replica_storage->get_metadata( 'post', $post_id, 'snapTW', true ) );
		$this->assertEquals( 'foo4', $this->server_replica_storage->get_metadata( 'post', $post_id, '_wp_attachment_metadata', true ) );
		$this->assertEquals( 'foo5', $this->server_replica_storage->get_metadata( 'post', $post_id, 'a_public_meta', true ) );
		// reset the storage, check value, and do full sync - storage should be set!
		$this->server_replica_storage->reset();

		$this->assertSame( '', $this->server_replica_storage->get_metadata( 'post', $post_id, '_test_meta_key', true ) );
		$this->assertSame( '', $this->server_replica_storage->get_metadata( 'post', $post_id, '_test_meta_array', true ) );
		$this->assertSame( '', $this->server_replica_storage->get_metadata( 'post', $post_id, 'snapTW', true ) );
		$this->assertSame( '', $this->server_replica_storage->get_metadata( 'post', $post_id, '_wp_attachment_metadata', true ) );
		$this->assertSame( '', $this->server_replica_storage->get_metadata( 'post', $post_id, 'a_public_meta', true ) );

		$this->full_sync->start();
		$this->sender->do_full_sync();
		$this->assertSame( '', $this->server_replica_storage->get_metadata( 'post', $post_id, '_test_meta_key', true ) );
		$this->assertSame( '', $this->server_replica_storage->get_metadata( 'post', $post_id, '_test_meta_array', true ) );
		$this->assertSame( '', $this->server_replica_storage->get_metadata( 'post', $post_id, 'snapTW', true ) );
		$this->assertEquals( 'foo4', $this->server_replica_storage->get_metadata( 'post', $post_id, '_wp_attachment_metadata', true ) );
		$this->assertEquals( 'foo5', $this->server_replica_storage->get_metadata( 'post', $post_id, 'a_public_meta', true ) );
	}

	public function test_full_sync_sends_all_comment_meta() {
		$post_id     = self::factory()->post->create();
		$comment_ids = self::factory()->comment->create_post_comments( $post_id );
		$comment_id  = $comment_ids[0];

		Settings::update_settings( array( 'comment_meta_whitelist' => array( 'test_meta_key' ) ) );

		add_comment_meta( $comment_id, 'test_meta_key', 'foo' );

		$this->sender->do_sync();

		$this->assertEquals( 'foo', $this->server_replica_storage->get_metadata( 'comment', $comment_id, 'test_meta_key', true ) );

		// reset the storage, check value, and do full sync - storage should be set!
		$this->server_replica_storage->reset();

		$this->assertSame( '', $this->server_replica_storage->get_metadata( 'comment', $comment_id, 'test_meta_key', true ) );

		$this->full_sync->start();
		$this->sender->do_full_sync();

		$this->assertEquals( 'foo', $this->server_replica_storage->get_metadata( 'comment', $comment_id, 'test_meta_key', true ) );
	}

	public function test_full_sync_sends_theme_info() {
		// make sure we don't already use this theme
		$this->assertNotEquals( 'twentyfourteen', get_option( 'stylesheet' ) );

		switch_theme( 'twentyfourteen' );
		set_theme_mod( 'foo', 'bar' );
		$this->sender->do_sync();

		$this->assertEquals( 'twentyfourteen', $this->server_replica_storage->get_option( 'stylesheet' ) );

		// now reset the storage and confirm the value is reset
		$this->server_replica_storage->reset();
		$this->assertNotEquals( 'twentyfourteen', $this->server_replica_storage->get_option( 'stylesheet' ) );

		// full sync should restore the value
		$this->full_sync->start();
		$this->sender->do_full_sync();

		$this->assertEquals( 'twentyfourteen', $this->server_replica_storage->get_option( 'stylesheet' ) );
		$local_option  = get_option( 'theme_mods_twentyfourteen' );
		$remote_option = $this->server_replica_storage->get_option( 'theme_mods_twentyfourteen' );

		if ( isset( $local_option[0] ) ) {
			// this is a spurious value that sometimes gets set during tests, and is
			// actively removed before sending to WPCOM
			// it appears to be due to a bug which sets array( false ) as the default value for theme_mods
			unset( $local_option[0] );
		}

		$this->assertEquals( $local_option, $remote_option );

		$synced_theme_caps_event = $this->server_event_storage->get_most_recent_event( 'jetpack_full_sync_theme_data' );
		$synced_theme_info       = $synced_theme_caps_event->args[0];

		$this->assertTrue( isset( $synced_theme_info['name'] ) );
		$this->assertTrue( isset( $synced_theme_info['slug'] ) );
		$this->assertTrue( isset( $synced_theme_info['uri'] ) );
		$this->assertTrue( isset( $synced_theme_info['version'] ) );

		$theme_support = $this->server_replica_storage->get_callable( 'theme_support' );
		$this->assertTrue( isset( $theme_support['post-thumbnails'] ) );

		$this->assertTrue( $theme_support['post-thumbnails'] );

		$this->assertTrue( $this->server_replica_storage->current_theme_supports( 'post-thumbnails' ) );
	}

	public function test_full_sync_sends_plugin_updates() {
		if ( defined( 'IS_ATOMIC' ) && IS_ATOMIC ) {
			$this->markTestSkipped( 'is temporarily skipped' );
		}

		if ( is_multisite() ) {
			$this->markTestSkipped( 'Not compatible with multisite mode' );
		}

		add_filter( 'pre_http_request', array( 'Jetpack_Sync_TestBase', 'pre_http_request_wordpress_org_updates' ), 10, 3 );
		wp_update_plugins();
		remove_filter( 'pre_http_request', array( 'Jetpack_Sync_TestBase', 'pre_http_request_wordpress_org_updates' ) );

		$this->check_for_updates_to_sync();
		$this->sender->do_sync();

		// check that an update just finished
		$updates = $this->server_replica_storage->get_updates( 'plugins' );
		$this->assertTrue( $updates->last_checked > strtotime( '-10 seconds' ) );

		$this->server_replica_storage->reset();

		$this->assertNull( $this->server_replica_storage->get_updates( 'plugins' ) );

		// full sync should re-check for plugin updates
		$this->full_sync->start();
		$this->sender->do_full_sync();

		$updates = $this->server_replica_storage->get_updates( 'plugins' );
		$this->assertNotNull( $updates );
		$this->assertTrue( $updates->last_checked > strtotime( '-10 seconds' ), 'Last checked is less then 2 seconds: ' . $updates->last_checked . ' - lest then 10 sec:' . strtotime( '-10 seconds' ) );
	}

	public function check_for_updates_to_sync() {
		$updates_module = Modules::get_module( 'updates' );
		'@phan-var \Automattic\Jetpack\Sync\Modules\Updates $updates_module';
		$updates_module->sync_last_event();
	}

	public function test_full_sync_sends_theme_updates() {
		if ( defined( 'IS_ATOMIC' ) && IS_ATOMIC ) {
			$this->markTestSkipped( 'is temporarily skipped' );
		}

		if ( is_multisite() ) {
			$this->markTestSkipped( 'Not compatible with multisite mode' );
		}

		add_filter( 'pre_http_request', array( 'Jetpack_Sync_TestBase', 'pre_http_request_wordpress_org_updates' ), 10, 3 );
		wp_update_themes();
		remove_filter( 'pre_http_request', array( 'Jetpack_Sync_TestBase', 'pre_http_request_wordpress_org_updates' ) );
		$this->check_for_updates_to_sync();
		$this->sender->do_sync();

		// check that an update just finished
		$updates = $this->server_replica_storage->get_updates( 'themes' );
		$this->assertTrue( $updates->last_checked > strtotime( '-2 seconds' ) );

		// we need to do this because there's a check for elapsed time since last update
		// in the wp_update_themes() function
		$this->server_replica_storage->reset();

		$this->assertNull( $this->server_replica_storage->get_updates( 'themes' ) );

		// full sync should re-check for plugin updates
		$this->full_sync->start();
		$this->sender->do_full_sync();

		$updates = $this->server_replica_storage->get_updates( 'themes' );
		$this->assertNotNull( $updates );
		$this->assertTrue( $updates->last_checked > strtotime( '-10 seconds' ) );
	}

	public function test_full_sync_start_sends_configuration() {
		$post_ids = self::factory()->post->create_many( 3 );

		// this is so that on WPCOM we can tell what has been synchronized in the past
		add_action( 'jetpack_full_sync_start', array( $this, 'record_full_sync_start_config' ), 10, 1 );

		$standard_config = array(
			'constants'          => 1,
			'functions'          => 1,
			'options'            => 1,
			'terms'              => 1,
			'term_relationships' => 1,
			'themes'             => 1,
			'users'              => 1,
			'updates'            => 1,
			'posts'              => 1,
			'comments'           => 1,
		);

		if ( is_multisite() ) {
			$standard_config['network_options'] = 1;
		}

		$this->full_sync->start();
		$this->sender->do_full_sync();

		$this->assertEquals( $standard_config, $this->full_sync_start_config );

		$custom_config = array( 'posts' => $post_ids );

		$this->full_sync->start( $custom_config );
		$this->sender->do_full_sync();
		$this->assertEquals( $custom_config, $this->full_sync_start_config );
	}

	public function test_full_sync_end_sends_range() {
		$this->create_dummy_data_and_reset_sync_status();
		add_action( 'jetpack_full_sync_end', array( $this, 'record_full_sync_end_checksum' ), 10, 2 );

		$this->full_sync->start();
		$this->sender->do_full_sync();
		// @phan-suppress-next-line PhanPluginDuplicateAdjacentStatement -- Intentional to ensure we get everything.
		$this->sender->do_full_sync();
		// @phan-suppress-next-line PhanPluginDuplicateAdjacentStatement -- Intentional to ensure we get everything.
		$this->sender->do_full_sync();

		$this->assertTrue( isset( $this->full_sync_end_range ) );
		$this->assertTrue( isset( $this->full_sync_end_range['posts']->max ) );
		$this->assertTrue( isset( $this->full_sync_end_range['posts']->min ) );
		$this->assertTrue( isset( $this->full_sync_end_range['posts']->count ) );

		$this->assertTrue( isset( $this->full_sync_end_range['comments']->max ) );
		$this->assertTrue( isset( $this->full_sync_end_range['comments']->min ) );
		$this->assertTrue( isset( $this->full_sync_end_range['comments']->count ) );

		$event = $this->server_event_storage->get_most_recent_event( 'jetpack_full_sync_end' );

		list( $checksum, $range ) = $event->args; // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		$this->assertTrue( isset( $range['posts']->max ) );
		$this->assertTrue( isset( $range['posts']->min ) );
		$this->assertTrue( isset( $range['posts']->count ) );

		$this->assertTrue( isset( $range['comments']->max ) );
		$this->assertTrue( isset( $range['comments']->min ) );
		$this->assertTrue( isset( $range['comments']->count ) );
	}

	public function create_dummy_data_and_reset_sync_status() {
		// lets create a bunch of posts
		$post = 0; // Phan thinks the for loop might not run and thus $post might not be declared, so let's initialize it.
		for ( $i = 0; $i < $this->test_posts_count; $i++ ) {
			$post = self::factory()->post->create();
		}
		// lets create a bunch of comments
		self::factory()->comment->create_post_comments( $post, $this->test_comments_count );

		// reset the data before the full sync
		$this->sender->reset_data();
	}

	public function record_full_sync_end_checksum( $checksum, $range ) {
		// $checksum  has been deprecated...
		$this->full_sync_end_range = $range;
	}

	public function record_full_sync_start_config( $modules ) {
		$this->full_sync_start_config = $modules;
	}

	public function test_full_sync_status_should_be_not_started_after_reset() {
		$this->create_dummy_data_and_reset_sync_status();

		$full_sync_status = $this->full_sync->get_status();

		$this->assertEquals(
			array(
				'started'                    => false,
				'finished'                   => false,
				'progress'                   => array(),
				'config'                     => array(),
				'start_action_processed'     => false,
				'cancelled_action_processed' => true,
				'context'                    => null,
			),
			$full_sync_status
		);
	}

	public function test_full_sync_status_after_start() {
		$this->create_dummy_data_and_reset_sync_status();

		$this->full_sync->start();

		$full_sync_status = $this->full_sync->get_status();

		$this->assertIsInt( $full_sync_status['started'] );
		$this->assertFalse( $full_sync_status['finished'] );
	}

	public function test_full_sync_status_after_end() {
		$this->create_dummy_data_and_reset_sync_status();

		$this->full_sync->start();
		$this->sender->do_full_sync();

		$status = $this->full_sync->get_status();

		foreach ( $status['progress'] as $module_status ) {
			if ( isset( $module_status['total'] ) ) {
				$this->assertEquals( $module_status['total'], $module_status['sent'] );
			}
			$this->assertTrue( $module_status['finished'] ); // TODO: this could be a timestamp
		}

		$this->assertIsInt( $status['finished'] );
	}

	public function test_full_sync_respects_post_and_comment_filters() {
		add_filter( 'jetpack_sync_prevent_sending_comment_data', '__return_true' );
		add_filter( 'jetpack_sync_prevent_sending_post_data', '__return_true' );

		$post_id = self::factory()->post->create();
		self::factory()->comment->create_post_comments( $post_id, 3 );

		$this->full_sync->start();
		$this->sender->do_full_sync();

		remove_filter( 'jetpack_sync_prevent_sending_comment_data', '__return_true' );
		remove_filter( 'jetpack_sync_prevent_sending_post_data', '__return_true' );

		$this->assertEquals( 3, $this->server_replica_storage->comment_count( 'jetpack_sync_blocked' ) );
		$blocked_post = $this->server_replica_storage->get_post( $post_id );
		$this->assertEquals( 'jetpack_sync_blocked', $blocked_post->post_status );
	}

	public function test_full_sync_do_not_sync_events_if_no_data_to_sync() {
		$non_existent_id      = 123123123123123213;
		$non_existent_post    = get_post( $non_existent_id );
		$non_existent_comment = get_comment( $non_existent_id );
		$non_existent_user    = get_user_by( 'id', $non_existent_id );

		$this->assertEmpty( $non_existent_post );
		$this->assertEmpty( $non_existent_comment );
		$this->assertEmpty( $non_existent_user );

		$this->full_sync->start(
			array(
				'posts'    => array( $non_existent_id ),
				'comments' => array( $non_existent_id ),
				'users'    => array( $non_existent_id ),
			)
		);
		$this->sender->do_full_sync();

		$this->assertFalse( $this->server_event_storage->get_most_recent_event( 'jetpack_full_sync_posts' ) );
		$this->assertFalse( $this->server_event_storage->get_most_recent_event( 'jetpack_full_sync_comments' ) );
		$this->assertFalse( $this->server_event_storage->get_most_recent_event( 'jetpack_full_sync_users' ) );
	}

	public function test_full_sync_can_sync_individual_posts() {
		$sync_post_id    = self::factory()->post->create();
		$sync_post_id_2  = self::factory()->post->create();
		$no_sync_post_id = self::factory()->post->create(); // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable

		$this->full_sync->start( array( 'posts' => array( $sync_post_id, $sync_post_id_2 ) ) );
		$this->sender->do_full_sync();

		$synced_posts_event = $this->server_event_storage->get_most_recent_event( 'jetpack_full_sync_posts' );

		$posts = $synced_posts_event->args[0];

		$this->assertCount( 2, $posts );
		$this->assertEquals( $sync_post_id_2, $posts[0]->ID );
		$this->assertEquals( $sync_post_id, $posts[1]->ID );

		$sync_status = $this->full_sync->get_status();
		$this->assertEquals( array( $sync_post_id, $sync_post_id_2 ), $sync_status['config']['posts'] );
	}

	public function test_full_sync_can_sync_individual_comments() {
		$post_id = self::factory()->post->create();
		list( $sync_comment_id, $no_sync_comment_id, $sync_comment_id_2 ) = self::factory()->comment->create_post_comments( $post_id, 3 ); // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable

		$this->full_sync->start( array( 'comments' => array( $sync_comment_id, $sync_comment_id_2 ) ) );
		$this->sender->do_full_sync();

		$synced_comments_event = $this->server_event_storage->get_most_recent_event( 'jetpack_full_sync_comments' );

		$comments = $synced_comments_event->args[0];

		$this->assertCount( 2, $comments );
		$comment_ids = array( (int) $comments[0]->comment_ID, (int) $comments[1]->comment_ID );

		$this->assertContains( $sync_comment_id, $comment_ids );
		$this->assertContains( $sync_comment_id_2, $comment_ids );

		$sync_status = $this->full_sync->get_status();
		$this->assertEquals( array( $sync_comment_id, $sync_comment_id_2 ), $sync_status['config']['comments'] );
	}

	public function test_full_sync_can_sync_individual_users() {
		$sync_user_id   = self::factory()->user->create( array( 'role' => 'editor' ) );
		$sync_user_id_2 = self::factory()->user->create( array( 'role' => 'editor' ) );
		self::factory()->user->create( array( 'role' => 'editor' ) );

		$this->full_sync->start( array( 'users' => array( $sync_user_id, $sync_user_id_2 ) ) );
		$this->sender->do_full_sync();

		$synced_users_event = $this->server_event_storage->get_most_recent_event( 'jetpack_full_sync_users' );

		$users = $synced_users_event->args['users'];

		$this->assertCount( 2, $users );
		// The users are ordered in reverse order now.
		$this->assertEquals( $sync_user_id_2, $users[0]->ID );
		$this->assertEquals( $sync_user_id, $users[1]->ID );

		$sync_status = $this->full_sync->get_status();
		$this->assertEquals( array( $sync_user_id, $sync_user_id_2 ), $sync_status['config']['users'] );
	}

	public function test_full_sync_doesnt_send_deleted_posts() {
		// previously, the behavior was to send false or throw errors - we
		// should actively detect false values and remove them
		$keep_post_id   = self::factory()->post->create( array( 'role' => 'editor' ) );
		$delete_post_id = self::factory()->post->create( array( 'role' => 'editor' ) );

		$this->full_sync->start();

		wp_delete_post( $delete_post_id, true );

		$this->sender->do_full_sync();

		$synced_posts_event = $this->server_event_storage->get_most_recent_event( 'jetpack_full_sync_posts' );

		$posts = $synced_posts_event->args[0];
		$this->assertCount( 1, $posts );
		$this->assertEquals( $keep_post_id, $posts[0]->ID );
	}

	public function test_full_sync_doesnt_send_deleted_comments() {
		// previously, the behavior was to send false or throw errors - we
		// should actively detect false values and remove them
		$post_id                                     = self::factory()->post->create();
		list( $keep_comment_id, $delete_comment_id ) = self::factory()->comment->create_post_comments( $post_id, 2 );

		$this->full_sync->start();

		wp_delete_comment( $delete_comment_id, true );

		$this->sender->do_full_sync();

		$synced_comments_event = $this->server_event_storage->get_most_recent_event( 'jetpack_full_sync_comments' );

		$comments = $synced_comments_event->args[0];
		$this->assertCount( 1, $comments );
		$this->assertEquals( $keep_comment_id, $comments[0]->comment_ID );
	}

	public function test_full_sync_doesnt_send_deleted_users() {
		$user_counts         = count_users();
		$existing_user_count = $user_counts['total_users'];

		// previously, the behavior was to send false or throw errors - we
		// should actively detect false values and remove them
		$keep_user_id   = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$delete_user_id = self::factory()->user->create( array( 'role' => 'contributor' ) );

		$this->full_sync->start();

		wp_delete_user( $delete_user_id );

		$this->sender->do_full_sync();

		$synced_users_event = $this->server_event_storage->get_most_recent_event( 'jetpack_full_sync_users' );
		$users              = $synced_users_event->args['users'];

		$this->assertCount( $existing_user_count + 1, $users );
		// the last created user should be the fist sent out.
		$this->assertEquals( $keep_user_id, $users[0]->ID );
	}

	public function test_full_sync_has_correct_sent_count_even_if_some_actions_unsent() {
		add_filter( 'jetpack_sync_before_send_jetpack_full_sync_users', array( $this, 'dont_sync_users' ) );

		foreach ( range( 1, 3 ) as $i ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
			self::factory()->user->create();
		}

		$this->full_sync->start( array( 'users' => true ) );

		$this->sender->do_full_sync();
		// @phan-suppress-next-line PhanPluginDuplicateAdjacentStatement -- Intentional to ensure we get everything.
		$this->sender->do_full_sync();
		// @phan-suppress-next-line PhanPluginDuplicateAdjacentStatement -- Intentional to ensure we get everything.
		$this->sender->do_full_sync();

		$full_sync_status = $this->full_sync->get_status();

		$this->assertEquals( $full_sync_status['progress']['users']['total'], $full_sync_status['progress']['users']['sent'] );
	}

	public function dont_sync_users() {
		return false;
	}

	public function test_sync_call_ables_does_not_modify_globals() {
		global $wp_taxonomies;
		// assert that $wp_taxonomy object stays an array.
		$this->assertIsArray( $wp_taxonomies['category']->rewrite );
		$this->setSyncClientDefaults();
		$this->full_sync->start();
		$this->sender->do_full_sync();
		$this->assertIsArray( $wp_taxonomies['category']->rewrite );
	}

	public function test_initial_sync_doesnt_sync_subscribers() {
		self::factory()->user->create(
			array(
				'user_login' => 'theauthor',
				'role'       => 'author',
			)
		);
		self::factory()->user->create(
			array(
				'user_login' => 'theadmin',
				'role'       => 'administrator',
			)
		);
		foreach ( range( 1, 10 ) as $i ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
			self::factory()->user->create( array( 'role' => 'subscriber' ) );
		}
		$this->full_sync->start();
		$this->sender->do_full_sync();
		$this->assertEquals( 3, $this->server_replica_storage->user_count() );
		$this->server_replica_storage->reset();
		$this->assertSame( 0, $this->server_replica_storage->user_count() );
		$users_module = Modules::get_module( 'users' );
		'@phan-var \Automattic\Jetpack\Sync\Modules\Users $users_module';
		$user_ids = $users_module->get_initial_sync_user_config();
		$this->assertCount( 3, $user_ids );
		$this->full_sync->start( array( 'users' => 'initial' ) );
		$this->sender->do_full_sync();
		$this->assertEquals( 3, $this->server_replica_storage->user_count() );
		// finally, let's make sure that the initial sync method actually invokes our initial sync user config
		Actions::do_initial_sync();
		$current_user = wp_get_current_user();

		$expected_sync_config = array(
			'options'         => true,
			'functions'       => true,
			'constants'       => true,
			'users'           => array( $current_user->ID ),
			'network_options' => true,
		);

		$full_sync_status = $this->full_sync->get_status();
		$this->assertEquals(
			$expected_sync_config,
			$full_sync_status['config']
		);
	}

	public function test_full_sync_sends_previous_interval_end_on_posts() {
		self::factory()->post->create_many( 25 );

		// The first event is for full sync start.
		$this->full_sync->start( array( 'posts' => true ) );
		$this->sender->do_full_sync();

		$this->full_sync->continue_sending();
		$this->sender->do_full_sync();

		$events = $this->server_event_storage->get_all_events( 'jetpack_full_sync_posts' );
		list( $posts, $meta, $taxonomy, $previous_interval_end ) = $events[0]->args; // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable

		// The first batch has the previous_min_is not set.
		// We user ~0 to denote that the previous min id unknown.
		$this->assertEquals( '~0', $previous_interval_end );
	}

	public function test_full_sync_sends_previous_interval_end_on_comments() {
		$post_id = self::factory()->post->create();
		for ( $i = 0; $i < 25; $i++ ) {
			self::factory()->comment->create_post_comments( $post_id );
		}
		// The first event is for full sync start.
		$this->full_sync->start( array( 'comments' => true ) );
		$this->sender->do_full_sync();

		$this->full_sync->continue_sending();
		$this->sender->do_full_sync();

		$events = $this->server_event_storage->get_all_events( 'jetpack_full_sync_comments' );
		list( $comments, $meta, $previous_interval_end ) = $events[0]->args; // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable

		// The first batch has the previous_min_is not set.
		// We user ~0 to denote that the previous min id unknown.
		$this->assertEquals( '~0', $previous_interval_end );
	}

	public function test_disable_sending_full_sync() {
		self::factory()->post->create_many( 2 );

		$this->sender->reset_data();
		$this->server_event_storage->reset();

		Settings::update_settings( array( 'full_sync_sender_enabled' => 0 ) );

		$this->full_sync->start();
		$this->sender->do_full_sync();

		$start_event = $this->server_event_storage->get_most_recent_event( 'jetpack_full_sync_start' );
		$this->assertTrue( ! $start_event );
	}

	public function test_full_sync_send_max_chunks() {
		self::factory()->post->create_many( 10 );

		$this->sender->reset_data();
		$this->server_event_storage->reset();

		$limits          = \Automattic\Jetpack\Sync\Defaults::$default_full_sync_limits;
		$limits['posts'] = array(
			'chunk_size' => 1,
			'max_chunks' => 5,
		);

		Settings::update_settings( array( 'full_sync_limits' => $limits ) );

		$this->full_sync->start();
		$this->sender->do_full_sync();

		$this->assertEquals( 5, $this->server_replica_storage->post_count() );
	}

	public function test_enable_sending_full_sync() {
		self::factory()->post->create_many( 2 );

		$this->sender->reset_data();
		$this->server_event_storage->reset();

		Settings::update_settings( array( 'full_sync_sender_enabled' => 1 ) );

		$this->full_sync->start();
		$this->sender->do_full_sync();

		$start_event = $this->server_event_storage->get_most_recent_event( 'jetpack_full_sync_start' );
		$this->assertTrue( ! empty( $start_event ) );
	}

	public function test_full_sync_sends_actions_sorted_by_config_constants_always_first() {
		$post_id = self::factory()->post->create();
		self::factory()->comment->create_post_comments( $post_id );

		$this->full_sync->start(
			array(
				'terms' => true,
				'users' => true,
			)
		);
		$this->sender->do_full_sync();

		$this->full_sync->continue_sending();
		$this->sender->do_full_sync();

		$events                       = $this->server_event_storage->get_all_events();
		$expected_events_action_names = array(
			'jetpack_full_sync_start',
			'jetpack_full_sync_terms',
			'jetpack_full_sync_users',
			'jetpack_full_sync_end',
		);
		$actual_events_action_names   = wp_list_pluck( $events, 'action' );
		$this->assertEquals( $expected_events_action_names, $actual_events_action_names );
	}

	public function test_full_sync_sends_actions_sorted_by_config() {
		$post_id = self::factory()->post->create();
		self::factory()->comment->create_post_comments( $post_id );

		$this->full_sync->start(
			array(
				'posts'     => true,
				'users'     => true,
				'constants' => true,
				'comments'  => true,
				'terms'     => true,
			)
		);
		$this->sender->do_full_sync();

		$this->full_sync->continue_sending();
		$this->sender->do_full_sync();

		$events                       = $this->server_event_storage->get_all_events();
		$expected_events_action_names = array(
			'jetpack_full_sync_start',
			'jetpack_full_sync_constants',
			'jetpack_full_sync_posts',
			'jetpack_full_sync_users',
			'jetpack_full_sync_comments',
			'jetpack_full_sync_terms',
			'jetpack_full_sync_end',
		);
		$actual_events_action_names   = wp_list_pluck( $events, 'action' );
		$this->assertEquals( $expected_events_action_names, $actual_events_action_names );
	}

	public function test_full_sync_ignores_modules_added_after_start() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Test targets single-site extra module behavior (network_options is used an extra module)' );
		}
		$this->server_event_storage->reset();
		$this->full_sync->start();
		$this->full_sync->send();

		$this->before_module_sync_count = 0;
		// network_options (class-network-options.php) has already defined a before-send filter, and is not included in regular single site sync defaults so is ideal for testing here.
		add_filter( 'jetpack_sync_before_send_jetpack_full_sync_network_options', array( $this, 'count_before_module_sync_start' ) );

		$status = $this->full_sync->get_status();

		// Inject an extra module into config only.
		$status['config']['network_options'] = 1;

		$this->full_sync->update_status( $status );
		$this->full_sync->send();

		// We're confirming no send attempt for the extra module
		$this->assertSame( 0, $this->before_module_sync_count, 'Extra module must not be sent when not in frozen progress.' );

		$new_status = $this->full_sync->get_status();
		$this->assertNotEmpty( $new_status['finished'], 'Full sync should be marked finished.' );

		$end_events = $this->server_event_storage->get_all_events( 'jetpack_full_sync_end' );
		$this->assertNotEmpty( $end_events, 'Full sync end event should be emitted.' );

		remove_filter( 'jetpack_sync_before_send_jetpack_full_sync_network_options', array( $this, 'count_before_module_sync_start' ) );
	}

	public function count_before_module_sync_start() {
		$this->before_module_sync_count += 1;
	}

	/**
	 * Test that get_last_item result is stored in module progress status
	 * and reused across subsequent full sync invocations.
	 */
	public function test_full_sync_stores_last_item_in_status() {
		self::factory()->post->create_many( 5 );

		// Use chunk_size=1, max_chunks=1 so the sync needs multiple rounds.
		$limits          = \Automattic\Jetpack\Sync\Defaults::$default_full_sync_limits;
		$limits['posts'] = array(
			'chunk_size' => 1,
			'max_chunks' => 1,
		);
		Settings::update_settings( array( 'full_sync_limits' => $limits ) );

		$this->full_sync->start( array( 'posts' => true ) );
		$this->sender->do_full_sync();

		$status_after_first = $this->full_sync->get_status();
		$this->assertArrayHasKey( 'last_item', $status_after_first['progress']['posts'], 'last_item should be stored in progress after first sync round.' );

		$stored_last_item = $status_after_first['progress']['posts']['last_item'];
		$this->assertNotNull( $stored_last_item, 'last_item should not be null.' );

		// Run another round — last_item should be reused, not re-queried.
		$this->full_sync->continue_sending();
		$this->sender->do_full_sync();

		$status_after_second = $this->full_sync->get_status();
		$this->assertSame(
			$stored_last_item,
			$status_after_second['progress']['posts']['last_item'],
			'last_item should remain the same across sync rounds (stored).'
		);
	}

	/**
	 * Helper: build the transient key used by adjust_chunk_size_if_stuck.
	 *
	 * @param string $module_name The module name (e.g. 'posts').
	 * @param int    $started     The full sync started timestamp.
	 * @return string Transient key.
	 */
	private function get_stuck_transient_key( $module_name, $started ) {
		return 'jetpack_sync_last_sent_' . $module_name . '_' . $started;
	}

	/**
	 * Test that the adjusted chunk size is preserved across invocations when stuck.
	 *
	 * Previously, adjusted_chunk_size was reset to the default on every invocation,
	 * so a reduced chunk size (e.g. 50) would be lost and revert to 100.
	 */
	public function test_stuck_sync_preserves_adjusted_chunk_size() {
		self::factory()->post->create_many( 3 );

		$this->full_sync->start( array( 'posts' => true ) );
		$started = $this->full_sync->get_status()['started'];

		// Simulate a stuck state: last_sent hasn't advanced, chunk was already halved to 50,
		// but the 10-minute threshold has NOT passed yet (only 5 minutes).
		$transient_key = $this->get_stuck_transient_key( 'posts', $started );
		set_transient(
			$transient_key,
			array(
				'last_sent'           => '~0',
				'timestamp'           => time() - 5 * MINUTE_IN_SECONDS, // Only 5 min — not enough for another adjustment.
				'stuck_count'         => 1,
				'adjusted_chunk_size' => 50,
			),
			HOUR_IN_SECONDS
		);

		$this->sender->do_full_sync();

		// The transient should still have chunk_size 50 (preserved, not reset to default).
		$stuck_data = get_transient( $transient_key );
		$this->assertSame( 50, $stuck_data['adjusted_chunk_size'], 'Adjusted chunk size should be preserved when stuck but before the 10-minute threshold.' );
		$this->assertSame( 1, $stuck_data['stuck_count'], 'Stuck count should be preserved.' );
	}

	/**
	 * Test that chunk size is halved after being stuck for 10+ minutes.
	 */
	public function test_stuck_sync_halves_chunk_size_after_10_minutes() {
		self::factory()->post->create_many( 3 );

		$limits          = \Automattic\Jetpack\Sync\Defaults::$default_full_sync_limits;
		$limits['posts'] = array(
			'chunk_size' => 100,
			'max_chunks' => 10,
		);
		Settings::update_settings( array( 'full_sync_limits' => $limits ) );

		$this->full_sync->start( array( 'posts' => true ) );
		$started = $this->full_sync->get_status()['started'];

		// Simulate stuck for over 10 minutes with the configured chunk size.
		$transient_key = $this->get_stuck_transient_key( 'posts', $started );
		set_transient(
			$transient_key,
			array(
				'last_sent'           => '~0',
				'timestamp'           => time() - 11 * MINUTE_IN_SECONDS,
				'stuck_count'         => 0,
				'adjusted_chunk_size' => 100,
			),
			HOUR_IN_SECONDS
		);

		$this->sender->do_full_sync();

		$stuck_data = get_transient( $transient_key );
		$this->assertSame( 50, $stuck_data['adjusted_chunk_size'], 'Chunk size should be halved after 10 minutes stuck.' );
		$this->assertSame( 1, $stuck_data['stuck_count'], 'Stuck count should be incremented.' );
	}

	/**
	 * Test that timestamp is reset after a chunk size adjustment so
	 * each new chunk size gets a 10-minute window before halving further.
	 */
	public function test_stuck_sync_resets_timestamp_after_adjustment() {
		self::factory()->post->create_many( 3 );

		$limits          = \Automattic\Jetpack\Sync\Defaults::$default_full_sync_limits;
		$limits['posts'] = array(
			'chunk_size' => 100,
			'max_chunks' => 10,
		);
		Settings::update_settings( array( 'full_sync_limits' => $limits ) );

		$this->full_sync->start( array( 'posts' => true ) );
		$started = $this->full_sync->get_status()['started'];

		$old_timestamp = time() - 11 * MINUTE_IN_SECONDS;
		$transient_key = $this->get_stuck_transient_key( 'posts', $started );
		set_transient(
			$transient_key,
			array(
				'last_sent'           => '~0',
				'timestamp'           => $old_timestamp,
				'stuck_count'         => 0,
				'adjusted_chunk_size' => 100,
			),
			HOUR_IN_SECONDS
		);

		$this->sender->do_full_sync();

		$stuck_data = get_transient( $transient_key );
		$this->assertGreaterThan(
			$old_timestamp,
			$stuck_data['timestamp'],
			'Timestamp should be reset after an adjustment so the new chunk size gets a fresh 10-minute window.'
		);
	}

	/**
	 * Test that timestamp is preserved when stuck but no adjustment is made
	 * (still waiting for the 10-minute threshold).
	 */
	public function test_stuck_sync_preserves_timestamp_when_no_adjustment() {
		self::factory()->post->create_many( 3 );

		$this->full_sync->start( array( 'posts' => true ) );
		$started = $this->full_sync->get_status()['started'];

		$original_timestamp = time() - 5 * MINUTE_IN_SECONDS;
		$transient_key      = $this->get_stuck_transient_key( 'posts', $started );
		set_transient(
			$transient_key,
			array(
				'last_sent'           => '~0',
				'timestamp'           => $original_timestamp,
				'stuck_count'         => 1,
				'adjusted_chunk_size' => 50,
			),
			HOUR_IN_SECONDS
		);

		$this->sender->do_full_sync();

		$stuck_data = get_transient( $transient_key );
		$this->assertSame(
			$original_timestamp,
			$stuck_data['timestamp'],
			'Timestamp should be preserved when stuck but no adjustment is made.'
		);
	}

	/**
	 * Test that send_action is only fired when chunk size reaches the minimum (1),
	 * not on intermediate cascade steps.
	 */
	public function test_stuck_sync_sends_action_only_at_minimum_chunk_size() {
		self::factory()->post->create_many( 3 );

		$limits          = \Automattic\Jetpack\Sync\Defaults::$default_full_sync_limits;
		$limits['posts'] = array(
			'chunk_size' => 100,
			'max_chunks' => 10,
		);
		Settings::update_settings( array( 'full_sync_limits' => $limits ) );

		$this->full_sync->start( array( 'posts' => true ) );
		$started = $this->full_sync->get_status()['started'];

		// Simulate stuck at chunk_size 50 for over 10 minutes — should halve to 25, no send_action.
		$transient_key = $this->get_stuck_transient_key( 'posts', $started );
		set_transient(
			$transient_key,
			array(
				'last_sent'           => '~0',
				'timestamp'           => time() - 11 * MINUTE_IN_SECONDS,
				'stuck_count'         => 1,
				'adjusted_chunk_size' => 50,
			),
			HOUR_IN_SECONDS
		);

		$this->server_event_storage->reset();
		$this->sender->do_full_sync();

		$stuck_event = $this->server_event_storage->get_most_recent_event( 'jetpack_full_sync_stuck_adjustment' );
		$this->assertFalse( $stuck_event, 'send_action should NOT fire on intermediate cascade steps (50 -> 25).' );

		// Now simulate stuck at chunk_size 2 for over 10 minutes — should reach 1 and fire send_action.
		// Need to restart since the sync likely finished.
		$this->full_sync->reset_data();
		$this->full_sync->start( array( 'posts' => true ) );
		$started = $this->full_sync->get_status()['started'];

		$transient_key = $this->get_stuck_transient_key( 'posts', $started );
		set_transient(
			$transient_key,
			array(
				'last_sent'           => '~0',
				'timestamp'           => time() - 11 * MINUTE_IN_SECONDS,
				'stuck_count'         => 6, // default 100 / 2^7 = 0, clamped to 1.
				'adjusted_chunk_size' => 2,
			),
			HOUR_IN_SECONDS
		);

		$this->server_event_storage->reset();
		$this->sender->do_full_sync();

		$stuck_event = $this->server_event_storage->get_most_recent_event( 'jetpack_full_sync_stuck_adjustment' );
		$this->assertNotFalse( $stuck_event, 'send_action should fire when chunk size reaches minimum (1).' );

		// Verify the event data is a flat associative array, not nested in an extra wrapper.
		$event_data = $stuck_event->args;
		$this->assertArrayHasKey( 'module', $event_data, 'Event data should contain module key at the top level.' );
		$this->assertArrayHasKey( 'adjusted_chunk_size', $event_data, 'Event data should contain adjusted_chunk_size key at the top level.' );
		$this->assertSame( 'posts', $event_data['module'] );
		$this->assertSame( 1, $event_data['adjusted_chunk_size'] );
	}

	/**
	 * Test that transient TTL is refreshed when already stuck at minimum chunk size,
	 * preventing expiry-driven reset cycles.
	 */
	public function test_stuck_sync_refreshes_transient_ttl_at_minimum() {
		self::factory()->post->create_many( 3 );

		$this->full_sync->start( array( 'posts' => true ) );
		$started = $this->full_sync->get_status()['started'];

		$transient_key = $this->get_stuck_transient_key( 'posts', $started );
		set_transient(
			$transient_key,
			array(
				'last_sent'           => '~0',
				'timestamp'           => time() - 30 * MINUTE_IN_SECONDS,
				'stuck_count'         => 7,
				'adjusted_chunk_size' => 1,
			),
			HOUR_IN_SECONDS
		);

		$this->sender->do_full_sync();

		// The transient should still exist (TTL refreshed) and data should be unchanged.
		$stuck_data = get_transient( $transient_key );
		$this->assertNotFalse( $stuck_data, 'Transient should still exist after TTL refresh.' );
		$this->assertSame( 1, $stuck_data['adjusted_chunk_size'], 'Chunk size should remain at minimum.' );
		$this->assertSame( 7, $stuck_data['stuck_count'], 'Stuck count should not be incremented further at minimum.' );
	}

	/**
	 * Test that stuck state resets when sync makes progress (last_sent advances).
	 */
	public function test_stuck_sync_resets_when_progress_is_made() {
		self::factory()->post->create_many( 3 );

		$limits          = \Automattic\Jetpack\Sync\Defaults::$default_full_sync_limits;
		$limits['posts'] = array(
			'chunk_size' => 100,
			'max_chunks' => 10,
		);
		Settings::update_settings( array( 'full_sync_limits' => $limits ) );

		$this->full_sync->start( array( 'posts' => true ) );
		$started = $this->full_sync->get_status()['started'];

		// Simulate stuck at a reduced chunk size, but with a last_sent that
		// will NOT match the current status (sync has made progress).
		$transient_key = $this->get_stuck_transient_key( 'posts', $started );
		set_transient(
			$transient_key,
			array(
				'last_sent'           => '999999', // Different from '~0' — not stuck.
				'timestamp'           => time() - 20 * MINUTE_IN_SECONDS,
				'stuck_count'         => 3,
				'adjusted_chunk_size' => 12,
			),
			HOUR_IN_SECONDS
		);

		$this->sender->do_full_sync();

		$stuck_data = get_transient( $transient_key );
		$this->assertSame( 0, $stuck_data['stuck_count'], 'Stuck count should reset to 0 when progress is made.' );
		$this->assertSame( 100, $stuck_data['adjusted_chunk_size'], 'Chunk size should return to default when progress is made.' );
	}
}
