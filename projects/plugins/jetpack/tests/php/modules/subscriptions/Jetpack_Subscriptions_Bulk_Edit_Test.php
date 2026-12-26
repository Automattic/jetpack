<?php
/**
 * Tests for Jetpack_Subscriptions_Bulk_Edit.
 *
 * @package automattic/jetpack
 */

require_once ABSPATH . 'wp-admin/includes/post.php';
require_once JETPACK__PLUGIN_DIR . 'modules/subscriptions.php';
require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/subscriptions/subscriptions.php';

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use function Automattic\Jetpack\Extensions\Subscriptions\register_block as register_subscription_block;
use const Automattic\Jetpack\Extensions\Subscriptions\META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS;

/**
 * @covers \Jetpack_Subscriptions_Bulk_Edit
 */
#[CoversClass( Jetpack_Subscriptions_Bulk_Edit::class )]
class Jetpack_Subscriptions_Bulk_Edit_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Jetpack_Options::update_option( 'active_modules', array( 'subscriptions' ) );
		update_option( 'wpcom_newsletter_send_default', 1 );
		set_current_screen( 'edit-post' );
		register_subscription_block();
	}

	public function tear_down() {
		wp_dequeue_script( 'jetpack-subscriptions-bulk-edit' );
		wp_deregister_script( 'jetpack-subscriptions-bulk-edit' );
		parent::tear_down();
	}

	/**
	 * Run a nonce-verified bulk-edit request against `bulk_edit_posts()`.
	 *
	 * @param int[]  $post_ids Post IDs to edit.
	 * @param string $status   Target `_status` value.
	 * @param array  $extra    Extra request parameters.
	 */
	private function run_bulk_edit( array $post_ids, $status = 'publish', array $extra = array() ) {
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
		bulk_edit_posts( $_REQUEST );
	}

	/**
	 * @dataProvider provide_email_choice_cases
	 * @param string[] $statuses    Initial post statuses.
	 * @param array    $extra       Extra bulk-edit fields.
	 * @param bool     $expect_skip Whether subscriber email should be skipped.
	 */
	#[DataProvider( 'provide_email_choice_cases' )]
	public function test_bulk_publish_email_choice( array $statuses, array $extra, $expect_skip ) {
		$post_ids = array_map(
			static fn( $status ) => self::factory()->post->create( array( 'post_status' => $status ) ),
			$statuses
		);

		$this->run_bulk_edit( $post_ids, 'publish', $extra );

		foreach ( $post_ids as $post_id ) {
			$this->assertSame( 'publish', get_post_status( $post_id ) );
			$this->assertSame( $expect_skip ? '1' : '', (string) get_post_meta( $post_id, META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS, true ) );
			$this->assertSame( ! $expect_skip, Jetpack_Subscriptions::init()->should_email_post_to_subscribers( get_post( $post_id ) ) );
		}
	}

	public static function provide_email_choice_cases() {
		return array(
			'multiple defaults to skip' => array( array( 'draft', 'pending' ), array(), true ),
			'multiple opts in to send'  => array( array( 'draft', 'draft' ), array( 'jetpack_bulk_email' => 'send' ), false ),
			'single defaults to send'   => array( array( 'draft' ), array(), false ),
			'single opts out to skip'   => array( array( 'draft' ), array( 'jetpack_bulk_email' => 'skip' ), true ),
		);
	}

	public function test_bulk_publish_counts_only_editable_unpublished_posts() {
		$other_draft = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$own_draft     = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$own_published = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$own_trashed   = self::factory()->post->create( array( 'post_status' => 'trash' ) );

		$this->run_bulk_edit( array( $own_draft, $own_published, $own_trashed, $other_draft ) );

		$this->assertSame( 'publish', get_post_status( $own_draft ) );
		foreach ( array( $own_draft, $own_published, $own_trashed, $other_draft ) as $post_id ) {
			$this->assertFalse( metadata_exists( 'post', $post_id, META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS ) );
		}
	}

	public function test_bulk_publish_records_event_through_wpcomsh_on_atomic() {
		if ( function_exists( 'wpcomsh_record_tracks_event' ) ) {
			$this->markTestSkipped( 'The real wpcomsh recorder is loaded.' );
		}
		require_once JETPACK__PLUGIN_DIR . 'tests/php/files/mock-wpcomsh-tracks.php';
		$GLOBALS['jetpack_test_wpcomsh_events'] = array();
		// Leave only the callback added by the bulk edit; the base test case restores the rest.
		remove_all_actions( 'shutdown' );

		$this->run_bulk_edit( self::factory()->post->create_many( 2, array( 'post_status' => 'draft' ) ) );
		do_action( 'shutdown' );

		$events = $GLOBALS['jetpack_test_wpcomsh_events'];
		unset( $GLOBALS['jetpack_test_wpcomsh_events'] );
		$this->assertSame(
			array(
				array(
					'jetpack_newsletter_bulk_publish',
					array(
						'post_count'      => 2,
						'email_action'    => 'skipped',
						'changed_default' => false,
					),
				),
			),
			$events
		);
	}

	public function test_bulk_publish_marks_future_dated_pending_post() {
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

		$this->assertSame( 'future', get_post_status( $pending_id ) );
		$this->assertSame( '1', (string) get_post_meta( $pending_id, META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS, true ) );
	}

	/**
	 * @dataProvider provide_skipped_guard_cases
	 * @param string $status       Target `_status` value.
	 * @param int    $send_default Value for `wpcom_newsletter_send_default`.
	 */
	#[DataProvider( 'provide_skipped_guard_cases' )]
	public function test_bulk_publish_skips_guard_when_not_publishing_or_default_off( $status, $send_default ) {
		update_option( 'wpcom_newsletter_send_default', $send_default );
		$post_1 = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$post_2 = self::factory()->post->create( array( 'post_status' => 'draft' ) );

		$this->run_bulk_edit( array( $post_1, $post_2 ), $status );

		$this->assertFalse( metadata_exists( 'post', $post_1, META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS ) );
		$this->assertFalse( metadata_exists( 'post', $post_2, META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS ) );
	}

	public static function provide_skipped_guard_cases() {
		return array(
			'no change status' => array( '-1', 1 ),
			'send default off' => array( 'publish', 0 ),
		);
	}

	/**
	 * @dataProvider provide_render_eligibility_cases
	 * @param string $screen_id       Admin screen ID.
	 * @param string $role            User role.
	 * @param int    $send_default    Value for `wpcom_newsletter_send_default`.
	 * @param bool   $expect_rendered Whether script and markup should output.
	 */
	#[DataProvider( 'provide_render_eligibility_cases' )]
	public function test_render_enqueues_only_when_eligible( $screen_id, $role, $send_default, $expect_rendered ) {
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

		$this->assertSame( $expect_rendered, wp_script_is( 'jetpack-subscriptions-bulk-edit', 'enqueued' ) );
		$this->assertSame( $expect_rendered, str_contains( $html, 'id="jp-bulk-email"' ) );
	}

	public static function provide_render_eligibility_cases() {
		return array(
			'eligible edit-post' => array( 'edit-post', 'administrator', 1, true ),
			'non-post screen'    => array( 'edit-page', 'administrator', 1, false ),
			'no publish cap'     => array( 'edit-post', 'contributor', 1, false ),
			'send default off'   => array( 'edit-post', 'administrator', 0, false ),
		);
	}
}
