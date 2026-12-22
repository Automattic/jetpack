<?php
/**
 * Tests for Jetpack_Subscriptions_Bulk_Edit.
 *
 * @package automattic/jetpack
 */

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- Stubs WordPress.com Simple's tracks_record_event() for this test class.

require_once ABSPATH . 'wp-admin/includes/post.php';
require_once JETPACK__PLUGIN_DIR . 'modules/subscriptions.php';
require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/subscriptions/subscriptions.php';

use Automattic\Jetpack\Constants;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use function Automattic\Jetpack\Extensions\Subscriptions\register_block as register_subscription_block;
use const Automattic\Jetpack\Extensions\Subscriptions\META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS;

if ( ! function_exists( 'tracks_record_event' ) ) {
	/**
	 * Capture Simple Tracks calls so tests can assert the recorded user, event name, and properties.
	 *
	 * @phan-suppress PhanRedefineFunction -- Stubs WordPress.com Simple's global helper for PHPUnit.
	 *
	 * @param mixed  $identity   WP_User or user identifier.
	 * @param string $event_name Full Tracks event name.
	 * @param array  $properties Event properties.
	 */
	function tracks_record_event( $identity, $event_name, $properties = array() ) {
		if ( ! isset( $GLOBALS['jetpack_test_tracks_events'] ) || ! is_array( $GLOBALS['jetpack_test_tracks_events'] ) ) {
			return;
		}
		$GLOBALS['jetpack_test_tracks_events'][] = array(
			'user_id' => $identity instanceof WP_User ? $identity->ID : $identity,
			'event'   => $event_name,
			'props'   => $properties,
		);
	}
}

/**
 * @covers \Jetpack_Subscriptions_Bulk_Edit
 */
#[CoversClass( Jetpack_Subscriptions_Bulk_Edit::class )]
class Jetpack_Subscriptions_Bulk_Edit_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/** @var int */
	private $admin_user_id;

	public function set_up() {
		parent::set_up();

		$this->admin_user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin_user_id );

		Jetpack_Options::update_option( 'active_modules', array( 'subscriptions' ) );
		update_option( 'wpcom_newsletter_send_default', 1 );
		set_current_screen( 'edit-post' );
	}

	public function tear_down() {
		unset( $GLOBALS['jetpack_test_tracks_events'] );
		Constants::clear_single_constant( 'IS_WPCOM' );
		\Automattic\Jetpack\Status\Cache::clear();
		wp_dequeue_script( 'jetpack-subscriptions-bulk-edit' );
		wp_deregister_script( 'jetpack-subscriptions-bulk-edit' );
		parent::tear_down();
	}

	/**
	 * Build a valid bulk-edit request, verify the nonce as `edit.php` does, and run `bulk_edit_posts()`.
	 *
	 * @param int[]  $post_ids Post IDs to edit.
	 * @param string $status   Target `_status` value.
	 * @param array  $extra    Extra request parameters.
	 * @param bool   $blocks   Whether the Blocks module is on, so the Subscriptions block registers.
	 * @return array Result returned by `bulk_edit_posts()`.
	 */
	private function run_bulk_edit( array $post_ids, $status = 'publish', array $extra = array(), $blocks = true ) {
		if ( $blocks ) {
			register_subscription_block();
		}
		$_REQUEST = array_merge(
			array(
				'bulk_edit' => 'Update',
				'_wpnonce'  => wp_create_nonce( 'bulk-posts' ),
				'post_type' => 'post',
				'_status'   => $status,
				'post'      => $post_ids,
			),
			$extra
		);

		check_admin_referer( 'bulk-posts' );

		return bulk_edit_posts( $_REQUEST );
	}

	public function test_bulk_publish_skips_emails_by_default_for_multiple_posts() {
		$post_1 = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$post_2 = self::factory()->post->create( array( 'post_status' => 'pending' ) );
		$this->assertTrue( Jetpack_Subscriptions::init()->should_email_post_to_subscribers( get_post( $post_1 ) ) );
		$this->assertTrue( Jetpack_Subscriptions::init()->should_email_post_to_subscribers( get_post( $post_2 ) ) );

		$result = $this->run_bulk_edit( array( $post_1, $post_2 ) );

		$this->assertSame( array( $post_1, $post_2 ), $result['updated'] );
		$this->assertSame( 'publish', get_post_status( $post_1 ) );
		$this->assertSame( 'publish', get_post_status( $post_2 ) );

		foreach ( array( $post_1, $post_2 ) as $post_id ) {
			$this->assertSame( '1', (string) get_post_meta( $post_id, META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS, true ) );
			$this->assertFalse( Jetpack_Subscriptions::init()->should_email_post_to_subscribers( get_post( $post_id ) ) );
		}
	}

	public function test_bulk_publish_skips_emails_by_default_when_blocks_module_is_off() {
		$post_1 = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$post_2 = self::factory()->post->create( array( 'post_status' => 'draft' ) );

		// Load the module again now that the test is on an admin screen, as a wp-admin request would.
		new Jetpack_Subscriptions();
		$this->run_bulk_edit( array( $post_1, $post_2 ), 'publish', array(), false );

		foreach ( array( $post_1, $post_2 ) as $post_id ) {
			$this->assertSame( 'publish', get_post_status( $post_id ) );
			$this->assertFalse( Jetpack_Subscriptions::init()->should_email_post_to_subscribers( get_post( $post_id ) ) );
		}
	}

	public function test_bulk_publish_sends_emails_when_multiple_posts_opt_in_and_preserves_existing_opt_out() {
		$post_1        = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$post_2        = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$pre_opted_out = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		update_post_meta( $pre_opted_out, META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS, 1 );

		$result = $this->run_bulk_edit(
			array( $post_1, $post_2, $pre_opted_out ),
			'publish',
			array( 'jetpack_bulk_email' => 'send' )
		);

		$this->assertSame( array( $post_1, $post_2, $pre_opted_out ), $result['updated'] );
		$this->assertFalse( metadata_exists( 'post', $post_1, META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS ) );
		$this->assertFalse( metadata_exists( 'post', $post_2, META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS ) );
		$this->assertTrue( Jetpack_Subscriptions::init()->should_email_post_to_subscribers( get_post( $post_1 ) ) );
		$this->assertTrue( Jetpack_Subscriptions::init()->should_email_post_to_subscribers( get_post( $post_2 ) ) );
		$this->assertSame( '1', (string) get_post_meta( $pre_opted_out, META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS, true ) );
		$this->assertFalse( Jetpack_Subscriptions::init()->should_email_post_to_subscribers( get_post( $pre_opted_out ) ) );
	}

	/**
	 * @dataProvider provide_single_post_cases
	 *
	 * @param array $extra       Extra bulk-edit form fields.
	 * @param bool  $expect_skip Whether subscriber email should be skipped.
	 */
	#[DataProvider( 'provide_single_post_cases' )]
	public function test_bulk_publish_single_post_respects_email_choice( array $extra, $expect_skip ) {
		$post_id = self::factory()->post->create( array( 'post_status' => 'draft' ) );

		$this->run_bulk_edit( array( $post_id ), 'publish', $extra );

		$this->assertSame( 'publish', get_post_status( $post_id ) );
		if ( $expect_skip ) {
			$this->assertSame( '1', (string) get_post_meta( $post_id, META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS, true ) );
			$this->assertFalse( Jetpack_Subscriptions::init()->should_email_post_to_subscribers( get_post( $post_id ) ) );
		} else {
			$this->assertFalse( metadata_exists( 'post', $post_id, META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS ) );
			$this->assertTrue( Jetpack_Subscriptions::init()->should_email_post_to_subscribers( get_post( $post_id ) ) );
		}
	}

	/**
	 * @return array
	 */
	public static function provide_single_post_cases() {
		return array(
			'default sends'              => array( array(), false ),
			'explicit send'              => array( array( 'jetpack_bulk_email' => 'send' ), false ),
			'explicit skip'              => array( array( 'jetpack_bulk_email' => 'skip' ), true ),
			'invalid falls back to send' => array( array( 'jetpack_bulk_email' => 'invalid' ), false ),
		);
	}

	public function test_bulk_publish_excludes_published_trashed_and_page_posts_from_threshold() {
		$published    = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$trashed      = self::factory()->post->create( array( 'post_status' => 'trash' ) );
		$single_draft = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$draft_page   = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'draft',
			)
		);

		$this->run_bulk_edit( array( $published, $trashed, $single_draft, $draft_page ) );

		$this->assertSame( 'publish', get_post_status( $single_draft ) );
		$this->assertFalse( metadata_exists( 'post', $published, META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS ) );
		$this->assertFalse( metadata_exists( 'post', $trashed, META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS ) );
		$this->assertFalse( metadata_exists( 'post', $single_draft, META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS ) );
		$this->assertFalse( metadata_exists( 'post', $draft_page, META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS ) );
	}

	public function test_bulk_publish_does_not_mark_already_published_post_when_batch_skips() {
		$published = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$draft_a   = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$draft_b   = self::factory()->post->create( array( 'post_status' => 'draft' ) );

		$this->run_bulk_edit( array( $published, $draft_a, $draft_b ) );

		$this->assertFalse( metadata_exists( 'post', $published, META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS ) );
		$this->assertSame( '1', (string) get_post_meta( $draft_a, META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS, true ) );
		$this->assertSame( '1', (string) get_post_meta( $draft_b, META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS, true ) );
	}

	public function test_bulk_publish_ignores_uneditable_posts_in_threshold() {
		$author_id   = self::factory()->user->create( array( 'role' => 'author' ) );
		$own_draft   = self::factory()->post->create(
			array(
				'post_status' => 'draft',
				'post_author' => $author_id,
			)
		);
		$other_draft = self::factory()->post->create(
			array(
				'post_status' => 'draft',
				'post_author' => $this->admin_user_id,
			)
		);
		wp_set_current_user( $author_id );

		$this->run_bulk_edit( array( $own_draft, $other_draft ) );

		$this->assertSame( 'publish', get_post_status( $own_draft ) );
		$this->assertSame( 'draft', get_post_status( $other_draft ) );
		$this->assertFalse( metadata_exists( 'post', $own_draft, META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS ) );
		$this->assertFalse( metadata_exists( 'post', $other_draft, META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS ) );
	}

	public function test_bulk_publish_future_dated_pending_post_gets_skip_meta_and_excluded_from_tracks_count() {
		Constants::set_constant( 'IS_WPCOM', true );
		\Automattic\Jetpack\Status\Cache::clear();
		$GLOBALS['jetpack_test_tracks_events'] = array();
		remove_all_actions( 'shutdown' );

		$future_date = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
		$draft_id    = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$pending_id  = self::factory()->post->create(
			array(
				'post_status'   => 'pending',
				'post_date'     => $future_date,
				'post_date_gmt' => $future_date,
			)
		);

		$this->run_bulk_edit( array( $draft_id, $pending_id ) );

		$this->assertSame( 'publish', get_post_status( $draft_id ) );
		$this->assertSame( 'future', get_post_status( $pending_id ) );
		$this->assertSame( '1', (string) get_post_meta( $draft_id, META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS, true ) );
		$this->assertSame( '1', (string) get_post_meta( $pending_id, META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS, true ) );

		do_action( 'shutdown' );

		$this->assertSame(
			array(
				array(
					'user_id' => $this->admin_user_id,
					'event'   => 'jetpack_newsletter_bulk_publish',
					'props'   => array(
						'post_count'      => 1,
						'email_action'    => 'skipped',
						'changed_default' => false,
					),
				),
			),
			$GLOBALS['jetpack_test_tracks_events']
		);
	}

	/**
	 * @dataProvider provide_skipped_guard_cases
	 *
	 * @param string $status       Target `_status` value.
	 * @param int    $send_default Value for `wpcom_newsletter_send_default`.
	 */
	#[DataProvider( 'provide_skipped_guard_cases' )]
	public function test_non_publish_or_send_default_off_does_not_set_skip_meta( $status, $send_default ) {
		update_option( 'wpcom_newsletter_send_default', $send_default );
		$post_1 = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$post_2 = self::factory()->post->create( array( 'post_status' => 'draft' ) );

		$this->run_bulk_edit( array( $post_1, $post_2 ), $status );

		$this->assertFalse( metadata_exists( 'post', $post_1, META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS ) );
		$this->assertFalse( metadata_exists( 'post', $post_2, META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS ) );
	}

	/**
	 * @return array
	 */
	public static function provide_skipped_guard_cases() {
		return array(
			'no change status' => array( '-1', 1 ),
			'draft status'     => array( 'draft', 1 ),
			'send default off' => array( 'publish', 0 ),
		);
	}

	public function test_render_enqueues_script_and_prints_hidden_box_on_edit_post() {
		register_subscription_block();
		set_current_screen( 'edit-post' );

		ob_start();
		try {
			Jetpack_Subscriptions_Bulk_Edit::render();
		} finally {
			$html = ob_get_clean();
		}

		$this->assertTrue( wp_script_is( 'jetpack-subscriptions-bulk-edit', 'enqueued' ) );
		$this->assertSame(
			array( 'inline-edit-post', 'wp-a11y', 'wp-api-fetch' ),
			wp_scripts()->registered['jetpack-subscriptions-bulk-edit']->deps
		);
		$this->assertStringContainsString( 'id="jp-bulk-email"', $html );
		$this->assertStringContainsString( 'data-jp-bulk-mode="multiple"', $html );
		$this->assertStringContainsString( 'data-jp-bulk-mode="single"', $html );
		$this->assertStringContainsString( 'data-jp-bulk-subs', $html );
		$this->assertStringContainsString( 'class="jp-bulk-email-count"', $html );
		$this->assertStringContainsString( 'name="jetpack_bulk_email" value="skip" disabled', $html );
		$this->assertStringContainsString( 'name="jetpack_bulk_email" value="send" disabled', $html );
	}

	/**
	 * @dataProvider provide_ineligible_render_cases
	 *
	 * @param string $screen_id    Current admin screen ID.
	 * @param string $role         User role.
	 * @param int    $send_default Value for `wpcom_newsletter_send_default`.
	 */
	#[DataProvider( 'provide_ineligible_render_cases' )]
	public function test_render_skips_ineligible_screens_and_users( $screen_id, $role, $send_default ) {
		register_subscription_block();
		update_option( 'wpcom_newsletter_send_default', $send_default );
		if ( 'administrator' !== $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		}
		set_current_screen( $screen_id );

		ob_start();
		try {
			Jetpack_Subscriptions_Bulk_Edit::render();
		} finally {
			$html = ob_get_clean();
		}

		$this->assertSame( '', $html );
		$this->assertFalse( wp_script_is( 'jetpack-subscriptions-bulk-edit', 'enqueued' ) );
	}

	/**
	 * @return array
	 */
	public static function provide_ineligible_render_cases() {
		return array(
			'non-post list table'           => array( 'edit-page', 'administrator', 1 ),
			'user without publish cap'      => array( 'edit-post', 'contributor', 1 ),
			'newsletter send default false' => array( 'edit-post', 'administrator', 0 ),
		);
	}

	/**
	 * @dataProvider provide_simple_tracks_cases
	 *
	 * @param int    $draft_count      Number of drafts to bulk-publish.
	 * @param array  $extra            Extra bulk-edit form fields.
	 * @param string $expected_action  Expected `email_action`.
	 * @param bool   $expected_changed Expected `changed_default`.
	 */
	#[DataProvider( 'provide_simple_tracks_cases' )]
	public function test_simple_tracks_payload_fires_on_shutdown( $draft_count, array $extra, $expected_action, $expected_changed ) {
		Constants::set_constant( 'IS_WPCOM', true );
		\Automattic\Jetpack\Status\Cache::clear();
		$GLOBALS['jetpack_test_tracks_events'] = array();
		remove_all_actions( 'shutdown' );

		$post_ids = array();
		for ( $i = 0; $i < $draft_count; $i++ ) {
			$post_ids[] = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		}

		$this->run_bulk_edit( $post_ids, 'publish', $extra );
		$this->assertSame( array(), $GLOBALS['jetpack_test_tracks_events'] );

		do_action( 'shutdown' );

		$this->assertSame(
			array(
				array(
					'user_id' => $this->admin_user_id,
					'event'   => 'jetpack_newsletter_bulk_publish',
					'props'   => array(
						'post_count'      => $draft_count,
						'email_action'    => $expected_action,
						'changed_default' => $expected_changed,
					),
				),
			),
			$GLOBALS['jetpack_test_tracks_events']
		);
	}

	/**
	 * @return array
	 */
	public static function provide_simple_tracks_cases() {
		return array(
			'multiple default skip' => array( 2, array(), 'skipped', false ),
			'multiple opt-in send'  => array( 2, array( 'jetpack_bulk_email' => 'send' ), 'sent', true ),
			'single default send'   => array( 1, array(), 'sent', false ),
			'single opt-out skip'   => array( 1, array( 'jetpack_bulk_email' => 'skip' ), 'skipped', true ),
		);
	}
}
