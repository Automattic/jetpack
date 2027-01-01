<?php

require_once JETPACK__PLUGIN_DIR . 'modules/subscriptions.php';
require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/premium-content/_inc/subscription-service/include.php';
require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';
require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/subscriptions/subscriptions.php';
require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/paywall/paywall.php';
require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/premium-content/premium-content.php';
require_once JETPACK__PLUGIN_DIR . 'class.json-api-endpoints.php';

use Automattic\Jetpack\Backup\V0006\REST_Controller as Backup_REST_Controller;
use Automattic\Jetpack\Connection\XMLRPC_Async_Call;
use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Extensions\Premium_Content\JWT;
use Automattic\Jetpack\Extensions\Premium_Content\Subscription_Service\Abstract_Token_Subscription_Service;
use Automattic\Jetpack\Extensions\Premium_Content\Subscription_Service\Jetpack_Token_Subscription_Service;
use Automattic\Jetpack\Extensions\Premium_Content\Subscription_Service\WPCOM_Offline_Subscription_Service;
use Automattic\Jetpack\Extensions\Premium_Content\Subscription_Service\WPCOM_Online_Subscription_Service;
use Automattic\Jetpack\Sync\Defaults;
use Automattic\Jetpack\Sync\Sender;
use Automattic\Jetpack\Sync\Settings as Sync_Settings;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Automattic\Jetpack\Extensions\Premium_Content\Test_Jetpack_Token_Subscription_Service;
use function Automattic\Jetpack\Extensions\Premium_Content\register_block as register_premium_content_block;
use function Automattic\Jetpack\Extensions\Subscriptions\register_block as register_subscription_block;
use const Automattic\Jetpack\Extensions\Subscriptions\META_NAME_CONTAINS_PAID_CONTENT;
use const Automattic\Jetpack\Extensions\Subscriptions\META_NAME_CONTAINS_PAYWALLED_CONTENT;
use const Automattic\Jetpack\Extensions\Subscriptions\META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS;
use const Automattic\Jetpack\Extensions\Subscriptions\META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS;
use const Automattic\Jetpack\Extensions\Subscriptions\META_NAME_FOR_POST_TIER_ID_SETTINGS;
use const Automattic\Jetpack\Extensions\Subscriptions\NEWSLETTER_COLUMN_ID;

define( 'EARN_JWT_SIGNING_KEY', 'whatever=' );

class Jetpack_Subscriptions_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	protected $regular_non_subscriber_id;
	protected $regular_subscriber_id;
	protected $paid_subscriber_id;
	protected $admin_user_id;
	protected $plan_id;
	protected $product_id = 1234;

	/**
	 * Registration of the "don't email" meta before a test unregistered it (empty if none), restored in tear_down().
	 *
	 * @var array|null
	 */
	private $dont_email_meta_args;

	/** Core's Tests_Query_CommentFeed::test_archive_comment_feed args. */
	const COMMENT_FEED_QUERY_ARGS = array(
		'withcomments'           => 1,
		'feed'                   => 'comments-rss',
		'post_type'              => 'post',
		'update_post_meta_cache' => false,
		'update_post_term_cache' => false,
		'ignore_sticky_posts'    => false,
		'no_found_rows'          => true,
		'cache_results'          => false,
	);

	const PAYWALL_POST_CONTENT = "<!-- wp:paragraph -->\n<p>Free part</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:jetpack/paywall /-->\n\n<!-- wp:paragraph -->\n<p>Subscriber part</p>\n<!-- /wp:paragraph -->";

	public function set_up() {
		parent::set_up();
		Jetpack_Memberships::clear_cache();
		Jetpack_Subscriptions::init();
		XMLRPC_Async_Call::$clients = array();
		add_filter( 'jetpack_is_connection_ready', '__return_true' );
		// Block refresh endpoint HTTP calls in tests by default so stale tokens deny
		// access (existing test expectations). Individual refresh tests can override.
		add_filter( 'pre_http_request', array( $this, 'block_refresh_endpoint' ), 10, 3 );
		$this->set_up_users();
	}

	public function tear_down() {
		// Clean up
		remove_all_filters( 'earn_get_user_subscriptions_for_site_id' );
		remove_all_filters( 'jetpack_is_connection_ready' );
		remove_all_filters( 'pre_http_request' );
		Constants::clear_single_constant( 'IS_WPCOM' );
		Constants::clear_single_constant( 'WP_CLI' );
		Constants::clear_single_constant( 'REST_API_REQUEST' );
		Constants::clear_single_constant( 'WPCOM_JOBS' );
		Constants::clear_single_constant( 'JETPACK_SYNC_READ_ONLY' );
		unset( $_GET['token'], $_COOKIE[ Test_Jetpack_Token_Subscription_Service::JWT_AUTH_TOKEN_COOKIE_NAME ] );
		Sync_Settings::set_is_syncing( false );
		if ( class_exists( 'WPCOM_JSON_API' ) ) {
			WPCOM_JSON_API::init()->token_details = array();
			WPCOM_JSON_API::init()->query         = array();
		}

		// Process-wide statics that WP_UnitTestCase does not reset; later tests can reuse these post IDs.
		\Automattic\Jetpack\Status\Cache::clear();
		Jetpack_Memberships::clear_post_access_level_cache();
		if ( null !== $this->dont_email_meta_args ) {
			unregister_meta_key( 'post', Jetpack_Newsletter_Send_Default::META_KEY, 'post' );
			if ( $this->dont_email_meta_args ) {
				register_post_meta( 'post', Jetpack_Newsletter_Send_Default::META_KEY, $this->dont_email_meta_args );
			}
			$this->dont_email_meta_args = null;
		}

		parent::tear_down();
	}

	/**
	 * Default pre_http_request mock for the refresh endpoint — returns a 500 so that
	 * refresh attempts fail transiently and the existing "expired subscription denies
	 * access" expectations in the access matrix still hold.
	 *
	 * @param mixed  $preempt Current preempt value.
	 * @param array  $args    Request args.
	 * @param string $url     Request URL.
	 * @return mixed
	 */
	public function block_refresh_endpoint( $preempt, $args, $url ) {
		if ( false !== strpos( $url, 'memberships/token/refresh' ) ) {
			return array(
				'response' => array(
					'code'    => 500,
					'message' => 'blocked in tests',
				),
				'body'     => '',
				'headers'  => array(),
				'cookies'  => array(),
			);
		}
		return $preempt;
	}

	private function set_up_users() {
		$this->regular_non_subscriber_id = $this->factory->user->create(
			array(
				'user_email' => 'test@example.com',
			)
		);

		$this->regular_subscriber_id = $this->factory->user->create(
			array(
				'user_email' => 'test-subscriber@example.com',
			)
		);
		$this->paid_subscriber_id    = $this->factory->user->create(
			array(
				'user_email' => 'test-paid@example.com',
			)
		);

		$this->admin_user_id = $this->factory->user->create(
			array(
				'user_email' => 'test-admin@example.com',
			)
		);

		get_user_by( 'id', $this->admin_user_id )->add_role( 'administrator' );
	}

	/**
	 * Verify that the subscriptions block adds newsletter-related post meta keys to the sync whitelist.
	 */
	public function test_subscriptions_block_adds_newsletter_meta_to_sync_whitelist() {
		// Activate the subscriptions module so register_block() adds its filter (it returns early if inactive).
		Jetpack_Options::update_option( 'active_modules', array( 'subscriptions' ) );
		// Call register_block directly to add the sync whitelist filter (avoids do_action('init') which re-registers blocks and triggers notices).
		register_subscription_block();

		$whitelist = Defaults::get_post_meta_whitelist();

		$expected_meta_keys = array(
			META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS,
			META_NAME_CONTAINS_PAYWALLED_CONTENT,
			META_NAME_FOR_POST_TIER_ID_SETTINGS,
			META_NAME_CONTAINS_PAID_CONTENT,
		);

		foreach ( $expected_meta_keys as $meta_key ) {
			$this->assertContains(
				$meta_key,
				$whitelist,
				sprintf( 'Post meta whitelist should include %s for sync to WPCom.', $meta_key )
			);
		}
	}

	/**
	 * Jetpack user identified by cookie.
	 */
	public function test_jetpack_cookie_user() {
		$this->markTestSkipped( 'setting cookies does not work well with tests. But the logic is here.' );
		// @phan-suppress-next-line PhanPluginUnreachableCode
		$post_id         = $this->setup_jetpack_paid_newsletters();
		$GLOBALS['post'] = get_post( $post_id );

		wp_set_current_user( 0 );

		$token_subscription_service = $this->set_returned_token(
			array(
				'blog_sub'      => 'inactive',
				'subscriptions' => array(
					$this->product_id => array(
						'status'     => 'active',
						'end_date'   => time() + HOUR_IN_SECONDS,
						'product_id' => $this->product_id,
					),
				),
			)
		);

		unset( $_COOKIE[ Test_Jetpack_Token_Subscription_Service::JWT_AUTH_TOKEN_COOKIE_NAME ] );

		$this->assertNotContains( Test_Jetpack_Token_Subscription_Service::JWT_AUTH_TOKEN_COOKIE_NAME, $_COOKIE );

		$this->assertTrue( $token_subscription_service->visitor_can_view_content( array( $this->plan_id ), '' ) );
		$this->assertTrue( $token_subscription_service->visitor_can_view_content( array( $this->plan_id ), 'everybody' ) );
		$this->assertTrue( $token_subscription_service->visitor_can_view_content( array( $this->plan_id ), 'subscribers' ) );
		$this->assertTrue( $token_subscription_service->visitor_can_view_content( array( $this->plan_id ), 'paid_subscribers' ) );

		// Now we make sure we have the cookie
		$this->assertNotNull( $_COOKIE[ Test_Jetpack_Token_Subscription_Service::JWT_AUTH_TOKEN_COOKIE_NAME ] );

		// We remove the token
		unset( $_GET['token'] );

		// We make sure everything still works
		$this->assertTrue( $token_subscription_service->visitor_can_view_content( array( $this->plan_id ), '' ) );
		$this->assertTrue( $token_subscription_service->visitor_can_view_content( array( $this->plan_id ), 'everybody' ) );
		$this->assertTrue( $token_subscription_service->visitor_can_view_content( array( $this->plan_id ), 'subscribers' ) );
		$this->assertTrue( $token_subscription_service->visitor_can_view_content( array( $this->plan_id ), 'paid_subscribers' ) );

		// We remove the cookie
		unset( $_COOKIE[ Test_Jetpack_Token_Subscription_Service::JWT_AUTH_TOKEN_COOKIE_NAME ] );

		// We make sure everything nothing works anymore
		$this->assertTrue( $token_subscription_service->visitor_can_view_content( array( $this->plan_id ), '' ) );
		$this->assertTrue( $token_subscription_service->visitor_can_view_content( array( $this->plan_id ), 'everybody' ) );
		$this->assertFalse( $token_subscription_service->visitor_can_view_content( array( $this->plan_id ), 'subscribers' ) );
		$this->assertFalse( $token_subscription_service->visitor_can_view_content( array( $this->plan_id ), 'paid_subscribers' ) );
	}

	/**
	 * Unregisters the "don't email" meta, as with the Blocks feature off and before the module registered it.
	 */
	private function unregister_dont_email_meta() {
		$this->dont_email_meta_args = get_registered_meta_keys( 'post', 'post' )[ Jetpack_Newsletter_Send_Default::META_KEY ] ?? array();
		unregister_meta_key( 'post', Jetpack_Newsletter_Send_Default::META_KEY, 'post' );
	}

	public function test_publishing_post_first_time_does_not_set_do_not_send_subscription_flag() {
		$post_id = $this->factory->post->create();
		wp_publish_post( $post_id );
		$this->assertEmpty( get_post_meta( $post_id, '_jetpack_dont_email_post_to_subs', true ) );
	}

	/**
	 * @return array
	 */
	public static function send_default_and_stored_flag_provider() {
		return array(
			'default on, no flag'           => array( 1, null, true ),
			'default off, no flag'          => array( 0, null, false ),
			'default off, flag set to send' => array( 0, 0, true ),
			'default on, flag set to skip'  => array( 1, 1, false ),
		);
	}

	/**
	 * Without the Subscriptions block the meta has no registered default, so the module must read the setting itself.
	 *
	 * @param int      $send_default Value of the "Email new posts to subscribers by default" setting.
	 * @param int|null $stored       Flag stored on the post, or null for none.
	 * @param bool     $should_send  Expected `send_subscription` flag.
	 * @dataProvider send_default_and_stored_flag_provider
	 */
	#[DataProvider( 'send_default_and_stored_flag_provider' )]
	public function test_send_flag_follows_stored_flag_then_setting_without_the_block( $send_default, $stored, $should_send ) {
		$this->unregister_dont_email_meta();
		update_option( 'wpcom_newsletter_send_default', $send_default );
		$post_id = $this->factory->post->create( array( 'post_status' => 'draft' ) );
		if ( null !== $stored ) {
			update_post_meta( $post_id, Jetpack_Newsletter_Send_Default::META_KEY, $stored );
		}

		$flags = Jetpack_Subscriptions::init()->set_post_flags( array(), get_post( $post_id ) );

		$this->assertSame( $should_send, $flags['send_subscription'] );
	}

	/**
	 * The Newsletter module registers and syncs the flag itself, so it works with the Blocks feature off.
	 */
	public function test_module_registers_and_syncs_the_flag() {
		$this->unregister_dont_email_meta();
		update_option( 'wpcom_newsletter_send_default', 0 );

		$this->assertSame( 9, has_action( 'init', array( 'Jetpack_Newsletter_Send_Default', 'register' ) ) );
		Jetpack_Newsletter_Send_Default::register();

		$this->assertContains( Jetpack_Newsletter_Send_Default::META_KEY, Defaults::get_post_meta_whitelist() );
		$post_id = $this->factory->post->create( array( 'post_status' => 'draft' ) );
		wp_set_current_user( $this->admin_user_id );
		$response = rest_do_request( new WP_REST_Request( 'GET', "/wp/v2/posts/$post_id" ) );
		$this->assertTrue( $response->get_data()['meta'][ Jetpack_Newsletter_Send_Default::META_KEY ] );
	}

	/**
	 * @return array
	 */
	public static function unpublished_status_provider() {
		return array(
			'draft'     => array( 'draft' ),
			'scheduled' => array( 'future' ),
		);
	}

	/**
	 * Digests only skip posts with the flag stored, and a later change to the setting must not reach the post.
	 *
	 * @param string $status Status the post is published from.
	 * @dataProvider unpublished_status_provider
	 */
	#[DataProvider( 'unpublished_status_provider' )]
	public function test_first_publish_with_the_setting_off_stores_the_flag( $status ) {
		update_option( 'wpcom_newsletter_send_default', 0 );
		$post_id = $this->factory->post->create(
			array(
				'post_status' => $status,
				'post_date'   => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
			)
		);

		wp_publish_post( $post_id );

		$this->assertTrue( metadata_exists( 'post', $post_id, Jetpack_Newsletter_Send_Default::META_KEY ) );
		$this->assertSame( '1', get_post_meta( $post_id, Jetpack_Newsletter_Send_Default::META_KEY, true ) );
	}

	public function test_updating_a_published_post_stores_no_flag() {
		$post_id = $this->factory->post->create( array( 'post_status' => 'publish' ) );
		update_option( 'wpcom_newsletter_send_default', 0 );

		wp_update_post(
			array(
				'ID'         => $post_id,
				'post_title' => 'Edited',
			)
		);

		$this->assertFalse( metadata_exists( 'post', $post_id, Jetpack_Newsletter_Send_Default::META_KEY ) );
	}

	/**
	 * @return array
	 */
	public static function paywall_access_level_provider() {
		$without_paywall = "<!-- wp:paragraph -->\n<p>Everything is free</p>\n<!-- /wp:paragraph -->";

		return array(
			'paywall block, no access set'           => array( self::PAYWALL_POST_CONTENT, null, 'subscribers', true ),
			'paywall block, access everybody'        => array( self::PAYWALL_POST_CONTENT, 'everybody', 'subscribers', true ),
			'paywall block, access paid subscribers' => array( self::PAYWALL_POST_CONTENT, 'paid_subscribers', 'paid_subscribers', true ),
			'no paywall block, no access set'        => array( $without_paywall, null, 'everybody', false ),
			'no paywall block, access everybody'     => array( $without_paywall, 'everybody', 'everybody', false ),
		);
	}

	/**
	 * Posts saved outside the block editor must still be gated by their Paywall block.
	 *
	 * @param string      $content            Post content.
	 * @param string|null $stored_access      Access level stored on the post, or null for none.
	 * @param string      $expected_access    Access level expected from Jetpack_Memberships::get_post_access_level().
	 * @param bool        $expected_paywalled Whether the post is flagged as containing paywalled content.
	 * @dataProvider paywall_access_level_provider
	 */
	#[DataProvider( 'paywall_access_level_provider' )]
	public function test_paywall_block_gates_post_without_access_level( $content, $stored_access, $expected_access, $expected_paywalled ) {
		$post_id = $this->factory->post->create( array( 'post_content' => $content ) );
		if ( null !== $stored_access ) {
			update_post_meta( $post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, $stored_access );
		}
		Jetpack_Memberships::clear_post_access_level_cache();

		\Automattic\Jetpack\Extensions\Subscriptions\add_paywalled_content_post_meta( $post_id, get_post( $post_id ) );

		$this->assertSame( (string) $stored_access, get_post_meta( $post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, true ) );
		$this->assertSame( $expected_access, Jetpack_Memberships::get_post_access_level( $post_id ) );
		$this->assertSame( $expected_paywalled, (bool) get_post_meta( $post_id, META_NAME_CONTAINS_PAYWALLED_CONTENT, true ) );
	}

	/**
	 * The Newsletter column in the posts list shows the access level visitors get, not the raw meta.
	 *
	 * @param string      $content            Post content.
	 * @param string|null $stored_access      Access level stored on the post, or null for none.
	 * @param string      $expected_access    Access level expected from Jetpack_Memberships::get_post_access_level().
	 * @param bool        $expected_paywalled Paywalled-content flag, covered by the test above.
	 * @dataProvider paywall_access_level_provider
	 */
	#[DataProvider( 'paywall_access_level_provider' )]
	public function test_newsletter_column_shows_effective_access_level( $content, $stored_access, $expected_access, $expected_paywalled ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		$labels = array(
			'everybody'        => 'Everybody',
			'subscribers'      => 'Subscribers',
			'paid_subscribers' => 'Paid Subscribers',
		);

		$post_id = $this->factory->post->create( array( 'post_content' => $content ) );
		if ( null !== $stored_access ) {
			update_post_meta( $post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, $stored_access );
		}
		Jetpack_Memberships::clear_post_access_level_cache();

		ob_start();
		\Automattic\Jetpack\Extensions\Subscriptions\render_newsletter_access_rows( NEWSLETTER_COLUMN_ID, $post_id );
		$this->assertSame( $labels[ $expected_access ], ob_get_clean() );
	}

	public static function newsletter_plan_meta_provider(): array {
		return array(
			'tier with mailing list off' => array(
				array(
					'jetpack_memberships_type'            => 'tier',
					'jetpack_memberships_site_subscriber' => '0',
				),
				true,
			),
			'legacy mailing list plan'   => array( array( 'jetpack_memberships_site_subscriber' => '1' ), true ),
			'non-tier plan'              => array( array( 'jetpack_memberships_site_subscriber' => '0' ), false ),
		);
	}

	/**
	 * @dataProvider newsletter_plan_meta_provider
	 */
	#[DataProvider( 'newsletter_plan_meta_provider' )]
	public function test_has_configured_newsletter_plan( array $meta, bool $expected ): void {
		// Outrank wpcomsh's priority-1000 filter.
		add_filter( 'jetpack_is_connection_ready', '__return_true', PHP_INT_MAX );

		$plan_id = $this->factory->post->create( array( 'post_type' => Jetpack_Memberships::$post_type_plan ) );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $plan_id, $key, $value );
		}

		$this->assertSame( $expected, Jetpack_Memberships::has_configured_plans_jetpack_recurring_payments( 'newsletter' ) );
	}

	/**
	 * Removing the Paywall block makes a post with no stored access level public again.
	 */
	public function test_removing_paywall_block_ungates_post() {
		Jetpack_Options::update_option( 'active_modules', array( 'subscriptions' ) );
		register_subscription_block();

		$post_id = $this->factory->post->create( array( 'post_content' => self::PAYWALL_POST_CONTENT ) );
		Jetpack_Memberships::clear_post_access_level_cache();
		$this->assertSame( 'subscribers', Jetpack_Memberships::get_post_access_level( $post_id ) );
		$this->assertTrue( (bool) get_post_meta( $post_id, META_NAME_CONTAINS_PAYWALLED_CONTENT, true ) );

		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => "<!-- wp:paragraph -->\n<p>Free part</p>\n<!-- /wp:paragraph -->",
			)
		);
		Jetpack_Memberships::clear_post_access_level_cache();

		$this->assertSame( 'everybody', Jetpack_Memberships::get_post_access_level( $post_id ) );
		$this->assertEmpty( get_post_meta( $post_id, META_NAME_CONTAINS_PAYWALLED_CONTENT, true ) );
	}

	/** @return array */
	public static function full_post_list_provider() {
		$secret = "<!-- wp:paragraph -->\n<p>Gated body</p>\n<!-- /wp:paragraph -->";

		return array(
			'subscribers-only post, visitor'  => array( false, 'subscribers', $secret, null, 'Gated body' ),
			'shortcode drops the global post' => array( false, 'subscribers', "[jetpack_test_drop_global_post]\n\n" . $secret, null, 'Gated body' ),
			'paid post, visitor'              => array( false, 'paid_subscribers', $secret, null, 'Gated body' ),
			'paywall block, visitor'          => array( false, null, self::PAYWALL_POST_CONTENT, 'Free part', 'Subscriber part' ),
			'public post, visitor'            => array( false, null, $secret, 'Gated body', null ),
			'subscribers-only post, can edit' => array( true, 'subscribers', $secret, 'Gated body', null ),
		);
	}

	/**
	 * The core Latest Posts block prints full content without `the_content`, so it must not skip the paywall.
	 *
	 * @param bool        $can_edit     Whether the viewer is an administrator.
	 * @param string|null $access_level Stored newsletter access level.
	 * @param string      $content      Post content.
	 * @param string|null $visible      Text the viewer must see.
	 * @param string|null $hidden       Text the viewer must not see.
	 * @dataProvider full_post_list_provider
	 */
	#[DataProvider( 'full_post_list_provider' )]
	public function test_full_post_latest_posts_block_applies_paywall( $can_edit, $access_level, $content, $visible, $hidden ) {
		Jetpack_Options::update_option( 'active_modules', array( 'subscriptions' ) );
		register_subscription_block();

		$post_id = $this->factory->post->create( array( 'post_content' => $content ) );
		if ( $access_level ) {
			update_post_meta( $post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, $access_level );
		}
		Jetpack_Memberships::clear_post_access_level_cache();
		wp_set_current_user( $can_edit ? $this->admin_user_id : 0 );
		// Stands in for a shortcode whose secondary loop resets the global post.
		add_shortcode(
			'jetpack_test_drop_global_post',
			static function () {
				$GLOBALS['post'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
				return '';
			}
		);

		$html = do_blocks( '<!-- wp:latest-posts {"postsToShow":1,"displayPostContent":true,"displayPostContentRadio":"full_post"} /-->' );
		remove_shortcode( 'jetpack_test_drop_global_post' );

		if ( $visible ) {
			$this->assertStringContainsString( $visible, $html );
		}
		if ( $hidden ) {
			$this->assertStringNotContainsString( $hidden, $html );
		}
	}

	/**
	 * @return array
	 */
	public static function gated_footnotes_provider() {
		$marker = '<sup data-fn="%1$s" class="fn"><a href="#%1$s" id="%1$s-link">%2$d</a></sup>';
		$public = '<!-- wp:paragraph --><p>Free part' . sprintf( $marker, 'fn-public', 1 ) . '</p><!-- /wp:paragraph -->';
		$gated  = '<!-- wp:paragraph --><p>Subscriber part' . sprintf( $marker, 'fn-gated', 2 ) . '</p><!-- /wp:paragraph -->';
		$above  = $public . '<!-- wp:footnotes /--><!-- wp:jetpack/paywall /-->' . $gated;

		return array(
			'visitor, Footnotes block above the paywall'   => array( $above, null, false, 'content', array() ),
			'editor, Footnotes block above the paywall'    => array(
				$above,
				null,
				true,
				'content',
				array(
					'fn-public' => null,
					'fn-gated'  => null,
				),
			),
			'visitor, Latest Posts full post'              => array( $above, null, false, 'latest posts', array() ),
			'visitor, subscriber-only post, template list' => array( $public . $gated, 'subscribers', false, 'template', array() ),
		);
	}

	/**
	 * Visitors without access get no footnotes, wherever the Footnotes block renders; editors get all of them.
	 *
	 * @param string      $content         Post content.
	 * @param string|null $access_level    Access level stored on the post, or null for none.
	 * @param bool        $as_editor       Whether the visitor can edit the post.
	 * @param string      $render          Where the Footnotes block renders: the post content, a Latest Posts block, or on its own as in a theme template.
	 * @param array       $expected_items  Rendered footnote ids, mapped to their `value` attribute.
	 * @dataProvider gated_footnotes_provider
	 */
	#[DataProvider( 'gated_footnotes_provider' )]
	public function test_footnotes_of_gated_content_are_hidden( $content, $access_level, $as_editor, $render, $expected_items ) {
		Jetpack_Options::update_option( 'active_modules', array( 'subscriptions' ) );
		register_subscription_block();

		$post_id = $this->factory->post->create( array( 'post_content' => $content ) );
		if ( null !== $access_level ) {
			update_post_meta( $post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, $access_level );
		}
		$footnotes = array(
			array(
				'id'      => 'fn-public',
				'content' => 'Public footnote',
			),
			array(
				'id'      => 'fn-gated',
				'content' => 'Gated footnote',
			),
		);
		update_post_meta( $post_id, 'footnotes', wp_slash( wp_json_encode( $footnotes, JSON_UNESCAPED_SLASHES ) ) );
		Jetpack_Memberships::clear_post_access_level_cache();
		wp_set_current_user( $as_editor ? $this->admin_user_id : 0 );

		$GLOBALS['post'] = get_post( $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $GLOBALS['post'] );
		$blocks = array(
			'template'     => '<!-- wp:footnotes /-->',
			'latest posts' => '<!-- wp:latest-posts {"postsToShow":1,"displayPostContent":true,"displayPostContentRadio":"full_post"} /-->',
		);
		$html   = isset( $blocks[ $render ] ) ? do_blocks( $blocks[ $render ] ) : apply_filters( 'the_content', $content );

		$items     = array();
		$processor = new WP_HTML_Tag_Processor( $html );
		while ( $processor->next_tag( 'LI' ) ) {
			$id = $processor->get_attribute( 'id' );
			if ( is_string( $id ) ) {
				$items[ $id ] = $processor->get_attribute( 'value' );
			}
		}
		$this->assertSame( $expected_items, $items );
	}

	/**
	 * Create synced patterns in order; `%N$d` in a pattern's content is the ID of the Nth pattern, itself included.
	 *
	 * @param string[] $patterns Pattern contents.
	 * @return int The last pattern's ID.
	 */
	private function create_synced_patterns( array $patterns ) {
		$ids = array();
		foreach ( $patterns as $content ) {
			$ids[] = self::factory()->post->create( array( 'post_type' => 'wp_block' ) );
			wp_update_post(
				array(
					'ID'           => end( $ids ),
					'post_content' => vsprintf( $content, $ids ),
				)
			);
		}
		return end( $ids );
	}

	/**
	 * @return array
	 */
	public static function synced_pattern_paywall_provider() {
		return array(
			'paywall in a synced pattern'                 => array( array( self::PAYWALL_POST_CONTENT ), 'subscribers', true ),
			'paywall in a pattern inside a pattern'       => array( array( self::PAYWALL_POST_CONTENT, '<!-- wp:block {"ref":%1$d} /-->' ), 'subscribers', true ),
			'pattern referencing itself, with no paywall' => array( array( '<!-- wp:paragraph --><p>Free</p><!-- /wp:paragraph --><!-- wp:block {"ref":%1$d} /-->' ), 'everybody', false ),
		);
	}

	/**
	 * A Paywall block gates the post when it reaches the post through synced patterns.
	 *
	 * @param string[] $patterns           Pattern contents, the post referencing the last one.
	 * @param string   $expected_access    Access level expected from Jetpack_Memberships::get_post_access_level().
	 * @param bool     $expected_paywalled Whether the post is flagged as containing paywalled content.
	 * @dataProvider synced_pattern_paywall_provider
	 */
	#[DataProvider( 'synced_pattern_paywall_provider' )]
	public function test_paywall_in_synced_pattern_gates_post( $patterns, $expected_access, $expected_paywalled ) {
		$pattern_id = $this->create_synced_patterns( $patterns );
		$post_id    = self::factory()->post->create( array( 'post_content' => '<!-- wp:block {"ref":' . $pattern_id . '} /-->' ) );
		Jetpack_Memberships::clear_post_access_level_cache();

		\Automattic\Jetpack\Extensions\Subscriptions\add_paywalled_content_post_meta( $post_id, get_post( $post_id ) );

		$this->assertSame( $expected_access, Jetpack_Memberships::get_post_access_level( $post_id ) );
		$this->assertSame( $expected_paywalled, (bool) get_post_meta( $post_id, META_NAME_CONTAINS_PAYWALLED_CONTENT, true ) );
	}

	/**
	 * A visitor without access gets the blocks above the synced pattern holding the Paywall, and nothing from or below it,
	 * even when the post also has a Paywall of its own further down.
	 *
	 * @param string $after_pattern Block markup between the pattern and the closing paragraph.
	 * @dataProvider synced_paywall_layout_provider
	 */
	#[DataProvider( 'synced_paywall_layout_provider' )]
	public function test_add_paywall_cuts_before_synced_pattern_with_paywall( $after_pattern ) {
		$post_id = $this->create_post_with_synced_paywall( $after_pattern );
		Jetpack_Memberships::clear_cache();
		$this->go_to( get_permalink( $post_id ) );
		the_post();

		$content = \Automattic\Jetpack\Extensions\Subscriptions\add_paywall( get_post( $post_id )->post_content );

		$this->assertStringStartsWith( "<!-- wp:paragraph -->\n<p>Post teaser</p>\n<!-- /wp:paragraph -->", $content );
		$this->assertStringNotContainsString( 'wp:block', $content );
		$this->assertStringNotContainsString( 'Post middle', $content );
		$this->assertStringNotContainsString( 'Post ending', $content );
		$this->assertStringContainsString( 'jetpack-subscribe-paywall', $content );
	}

	/** @return array */
	public static function paginated_paywall_provider() {
		$pattern = '<!-- wp:block {"ref":%1$d} /-->';
		$paywall = '<!-- wp:jetpack/paywall /-->';
		return array(
			'paywall in the post on page 1, pattern on page 2' => array( $paywall, $pattern ),
			'pattern on page 1, paywall in the post on page 2' => array( $pattern, $paywall ),
		);
	}

	/**
	 * A later page of a paginated post shows only the paywall when an earlier page holds a Paywall,
	 * whether either page places it directly or through a synced pattern.
	 *
	 * @param string $page_one_paywall Paywall markup on page 1.
	 * @param string $page_two_paywall Paywall markup on page 2.
	 * @dataProvider paginated_paywall_provider
	 */
	#[DataProvider( 'paginated_paywall_provider' )]
	public function test_add_paywall_gates_later_pages_after_a_paywall( $page_one_paywall, $page_two_paywall ) {
		$pattern_id = $this->create_synced_patterns( array( self::PAYWALL_POST_CONTENT ) );
		$post_id    = self::factory()->post->create(
			array(
				'post_content' => sprintf(
					"<!-- wp:paragraph -->\n<p>Page one teaser</p>\n<!-- /wp:paragraph -->\n\n%s\n\n<!-- wp:nextpage -->\n<!--nextpage-->\n<!-- /wp:nextpage -->\n\n<!-- wp:paragraph -->\n<p>Page two start</p>\n<!-- /wp:paragraph -->\n\n%s\n\n<!-- wp:paragraph -->\n<p>Page two end</p>\n<!-- /wp:paragraph -->",
					sprintf( $page_one_paywall, $pattern_id ),
					sprintf( $page_two_paywall, $pattern_id )
				),
			)
		);
		Jetpack_Memberships::clear_cache();
		$this->go_to( add_query_arg( 'page', 2, get_permalink( $post_id ) ) );
		the_post();

		$content = \Automattic\Jetpack\Extensions\Subscriptions\add_paywall( get_the_content() );

		$this->assertStringNotContainsString( 'Page two start', $content );
		$this->assertStringContainsString( 'jetpack-subscribe-paywall', $content );
	}

	/** @return array */
	public static function paginated_excerpt_provider() {
		return array(
			'paywall in the post on both pages' => array( '<!-- wp:jetpack/paywall /-->', '<!-- wp:jetpack/paywall /-->' ),
			'pattern on page 1, paywall in the post on page 2' => array( '<!-- wp:block {"ref":%1$d} /-->', '<!-- wp:jetpack/paywall /-->' ),
		);
	}

	/**
	 * The excerpt built while a later page is shown keeps only the teaser above the post's first Paywall.
	 *
	 * @param string $page_one_paywall Paywall markup on page 1.
	 * @param string $page_two_paywall Paywall markup on page 2.
	 * @dataProvider paginated_excerpt_provider
	 */
	#[DataProvider( 'paginated_excerpt_provider' )]
	public function test_excerpt_of_a_later_page_keeps_the_first_teaser( $page_one_paywall, $page_two_paywall ) {
		$pattern_id = $this->create_synced_patterns( array( self::PAYWALL_POST_CONTENT ) );
		$post_id    = self::factory()->post->create(
			array(
				'post_content' => sprintf(
					"<!-- wp:paragraph -->\n<p>Page one teaser</p>\n<!-- /wp:paragraph -->\n\n%s\n\n<!-- wp:nextpage -->\n<!--nextpage-->\n<!-- /wp:nextpage -->\n\n<!-- wp:paragraph -->\n<p>Page two start</p>\n<!-- /wp:paragraph -->\n\n%s\n\n<!-- wp:paragraph -->\n<p>Page two end</p>\n<!-- /wp:paragraph -->",
					sprintf( $page_one_paywall, $pattern_id ),
					sprintf( $page_two_paywall, $pattern_id )
				),
				'post_excerpt' => '',
			)
		);
		Jetpack_Memberships::clear_cache();
		$this->go_to( add_query_arg( 'page', 2, get_permalink( $post_id ) ) );
		the_post();
		add_filter( 'the_content', '\\Automattic\\Jetpack\\Extensions\\Subscriptions\\add_paywall', 8 );

		$this->assertSame( 'Page one teaser', get_the_excerpt() );
	}

	/** @return array */
	public static function pattern_gate_provider() {
		$paid_content = '<!-- wp:premium-content/container --><div>Paid</div><!-- /wp:premium-content/container -->';
		return array(
			'Paywall'                      => array( self::PAYWALL_POST_CONTENT, $paid_content, META_NAME_CONTAINS_PAYWALLED_CONTENT, array( 'subscriptions' ) ),
			'Paid Content, Newsletter off' => array( $paid_content, self::PAYWALL_POST_CONTENT, META_NAME_CONTAINS_PAID_CONTENT, array() ),
		);
	}

	/**
	 * Saving a synced pattern updates the gated content meta of the posts and pages that use it, even when one gate replaces the other.
	 *
	 * @param string   $gated_content Pattern content that gates the posts using it.
	 * @param string   $other_gate    Pattern content holding only the other gate, which sets another meta.
	 * @param string   $meta_key      Meta that marks those posts.
	 * @param string[] $modules       Active modules.
	 * @dataProvider pattern_gate_provider
	 */
	#[DataProvider( 'pattern_gate_provider' )]
	public function test_saving_a_pattern_updates_the_gated_content_meta_of_its_users( $gated_content, $other_gate, $meta_key, $modules ) {
		Jetpack_Options::update_option( 'active_modules', $modules );
		register_subscription_block();
		register_premium_content_block();
		$pattern_id = $this->create_synced_patterns( array( $other_gate ) );
		$user_ids   = array();
		foreach ( array( 'post', 'page' ) as $post_type ) {
			$user_ids[ $post_type ] = self::factory()->post->create(
				array(
					'post_type'    => $post_type,
					'post_content' => "<!-- wp:block {\"ref\":$pattern_id} /-->",
				)
			);
		}
		$get_flags = static function () use ( $user_ids, $meta_key ) {
			return array_map(
				static function ( $post_id ) use ( $meta_key ) {
					return (bool) get_post_meta( $post_id, $meta_key, true );
				},
				$user_ids
			);
		};

		wp_update_post(
			array(
				'ID'           => $pattern_id,
				'post_content' => $gated_content,
			)
		);
		$this->assertSame(
			array(
				'post' => true,
				'page' => true,
			),
			$get_flags(),
			'After the gate replaces the other one'
		);

		wp_update_post(
			array(
				'ID'           => $pattern_id,
				'post_content' => $other_gate,
			)
		);
		$this->assertSame(
			array(
				'post' => false,
				'page' => false,
			),
			$get_flags(),
			'After the other gate is back'
		);
	}

	/** @return array */
	public static function synced_paywall_layout_provider() {
		return array(
			'paywall in a synced pattern' => array( '' ),
			'pattern above a paywall placed in the post too' => array( "<!-- wp:paragraph -->\n<p>Post middle</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:jetpack/paywall /-->\n\n" ),
		);
	}

	/**
	 * Create a post with a teaser, a synced pattern holding a Paywall, then a closing paragraph.
	 *
	 * @param string $after_pattern Block markup placed between the pattern and the closing paragraph.
	 * @return int Post ID.
	 */
	private function create_post_with_synced_paywall( $after_pattern ) {
		$pattern_id = $this->create_synced_patterns( array( self::PAYWALL_POST_CONTENT ) );
		return self::factory()->post->create(
			array(
				'post_content' => "<!-- wp:paragraph -->\n<p>Post teaser</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:block {\"ref\":$pattern_id} /-->\n\n$after_pattern<!-- wp:paragraph -->\n<p>Post ending</p>\n<!-- /wp:paragraph -->",
				'post_excerpt' => '',
			)
		);
	}

	/**
	 * The excerpt shown to a visitor without access keeps the blocks above the synced pattern holding the Paywall, and only those.
	 *
	 * @param string $after_pattern Block markup between the pattern and the closing paragraph.
	 * @dataProvider synced_paywall_layout_provider
	 */
	#[DataProvider( 'synced_paywall_layout_provider' )]
	public function test_excerpt_keeps_teaser_above_synced_pattern_with_paywall( $after_pattern ) {
		$post_id = $this->create_post_with_synced_paywall( $after_pattern );
		Jetpack_Memberships::clear_cache();
		$this->go_to( get_permalink( $post_id ) );
		the_post();
		add_filter( 'the_content', '\\Automattic\\Jetpack\\Extensions\\Subscriptions\\add_paywall', 8 );

		$this->assertSame( 'Post teaser', get_the_excerpt() );
	}

	/**
	 * Contributors can submit a post for review without the "was ever published" meta
	 * blocking the save. Regression test for NL-706 / CM-232: the meta is included in
	 * the editor save payload, and its auth_callback previously required publish_posts,
	 * which Contributors lack — failing the first "Submit for Review" save.
	 */
	public function test_first_published_status_meta_auth_callback_allows_contributor() {
		$subscriptions  = Jetpack_Subscriptions::init();
		$contributor_id = $this->factory->user->create( array( 'role' => 'contributor' ) );

		wp_set_current_user( $contributor_id );
		$this->assertFalse(
			current_user_can( 'publish_posts' ),
			'Contributors should not be able to publish posts (test precondition).'
		);
		$this->assertTrue(
			$subscriptions->first_published_status_meta_auth_callback(),
			'Contributors must be authorized to save the "was ever published" meta.'
		);
	}

	/**
	 * A logged-out visitor cannot edit the "was ever published" meta, and the
	 * jetpack_subscriptions_post_was_ever_published_capability filter is still honored.
	 */
	public function test_first_published_status_meta_auth_callback_respects_filter_and_denies_anonymous() {
		$subscriptions = Jetpack_Subscriptions::init();

		wp_set_current_user( 0 );
		$this->assertFalse(
			$subscriptions->first_published_status_meta_auth_callback(),
			'Logged-out users must not be authorized to edit the meta.'
		);

		$contributor_id = $this->factory->user->create( array( 'role' => 'contributor' ) );
		wp_set_current_user( $contributor_id );

		add_filter(
			'jetpack_subscriptions_post_was_ever_published_capability',
			function () {
				return 'publish_posts';
			}
		);
		$this->assertFalse(
			$subscriptions->first_published_status_meta_auth_callback(),
			'The capability filter should still be able to restrict access.'
		);
		remove_all_filters( 'jetpack_subscriptions_post_was_ever_published_capability' );
	}

	/**
	 * Test that set_newsletter_send_default sets the option on first activation.
	 */
	public function test_set_newsletter_send_default_on_activation() {
		delete_option( 'wpcom_newsletter_send_default' );

		$subscriptions = Jetpack_Subscriptions::init();
		$subscriptions->set_newsletter_send_default();

		$this->assertSame( 1, get_option( 'wpcom_newsletter_send_default' ) );
	}

	/**
	 * Test that set_newsletter_send_default does not overwrite an existing value.
	 */
	public function test_set_newsletter_send_default_does_not_overwrite() {
		update_option( 'wpcom_newsletter_send_default', 0 );

		$subscriptions = Jetpack_Subscriptions::init();
		$subscriptions->set_newsletter_send_default();

		// add_option should not overwrite the existing value.
		$this->assertSame( 0, (int) get_option( 'wpcom_newsletter_send_default' ) );

		// Clean up.
		delete_option( 'wpcom_newsletter_send_default' );
	}

	/**
	 * On WordPress.com Simple, the default follows the site the post is read on, not the blog `init` ran on.
	 */
	public function test_dont_email_default_follows_site_the_post_is_read_on() {
		Constants::set_constant( 'IS_WPCOM', true );
		Jetpack_Options::update_option( 'active_modules', array( 'subscriptions' ) );
		update_option( 'wpcom_newsletter_send_default', 1 );
		register_subscription_block();

		// Stands in for switching to a site that doesn't email new posts by default.
		update_option( 'wpcom_newsletter_send_default', 0 );

		$post_id = $this->factory->post->create( array( 'post_status' => 'draft' ) );
		wp_set_current_user( $this->admin_user_id );
		$response = rest_do_request( new WP_REST_Request( 'GET', "/wp/v2/posts/$post_id" ) );

		$this->assertTrue( $response->get_data()['meta'][ META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS ], 'The editor must show the email as off.' );
		$this->assertTrue( get_post_meta( $post_id, META_NAME_FOR_POST_DONT_EMAIL_TO_SUBS, true ), 'The publish job must not email the post.' );

		delete_option( 'wpcom_newsletter_send_default' );
	}

	/**
	 * A simple helpful function to get the parameters name when filling the array
	 *
	 * @param string      $user_id
	 * @param bool        $logged
	 * @param bool        $token_set
	 * @param bool        $post_access_level
	 * @param bool        $is_email_sent
	 * @param bool        $does_user_access_post
	 * @param string|null $subscription_end_date
	 * @param string|null $status
	 * @return array
	 */
	private static function access_use_case( $user_id, $logged, $token_set, $post_access_level, $is_email_sent, $does_user_access_post, $subscription_end_date = null, $status = null ) {
		return array( $user_id, $logged, $token_set, $post_access_level, $is_email_sent, $does_user_access_post, $subscription_end_date, $status );
	}

	public static function matrix_access() {
		// A prior-day timestamp. Paid Content grants access through the end of the
		// end_date day (UTC), so an "expired" fixture must be before that day to
		// actually read as expired.
		$time_outdated = time() - 2 * DAY_IN_SECONDS;

		return array(
			// The follow use cases are mainly yot be thourough and probably duplicates some former use cases
			// Admin
				// not-logged / no jwt
			static::access_use_case( 'admin_user_id', false, false, '', true, true ),
			static::access_use_case( 'admin_user_id', false, false, 'everybody', true, true ),
			static::access_use_case( 'admin_user_id', false, false, 'subscribers', true, false ),
			static::access_use_case( 'admin_user_id', false, false, 'paid_subscribers', true, false ),
			// logged
			static::access_use_case( 'admin_user_id', true, false, '', true, true ),
			static::access_use_case( 'admin_user_id', true, false, 'everybody', true, true ),
			static::access_use_case( 'admin_user_id', true, false, 'subscribers', true, true ),
			static::access_use_case( 'admin_user_id', true, false, 'paid_subscribers', true, true ),
			// token set
			static::access_use_case( 'admin_user_id', false, true, '', true, true ),
			static::access_use_case( 'admin_user_id', false, true, 'everybody', true, true ),
			// Skipped as there is no way to know this is admin from the JWT token
			// static::access_use_case( 'admin_user_id', false, true, 'subscribers', true,  true ), // phpcs:ignore Squiz.PHP.CommentedOutCode.Found
			// static::access_use_case( 'admin_user_id', false, true, 'paid_subscribers', true,  true ), // phpcs:ignore Squiz.PHP.CommentedOutCode.Found

			// Regular user
				// not-logged / no jwt
			static::access_use_case( 'regular_non_subscriber_id', false, false, '', false, true ),
			static::access_use_case( 'regular_non_subscriber_id', false, false, 'everybody', false, true ),
			static::access_use_case( 'regular_non_subscriber_id', false, false, 'subscribers', false, false ),
			static::access_use_case( 'regular_non_subscriber_id', false, false, 'paid_subscribers', false, false ),
			// logged
			static::access_use_case( 'regular_non_subscriber_id', true, false, '', false, true ),
			static::access_use_case( 'regular_non_subscriber_id', true, false, 'everybody', false, true ),
			static::access_use_case( 'regular_non_subscriber_id', true, false, 'subscribers', false, false ),
			static::access_use_case( 'regular_non_subscriber_id', true, false, 'paid_subscribers', false, false ),
			// token set
			static::access_use_case( 'regular_non_subscriber_id', false, true, '', false, true ),
			static::access_use_case( 'regular_non_subscriber_id', false, true, 'everybody', false, true ),
			static::access_use_case( 'regular_non_subscriber_id', false, true, 'subscribers', false, false ),
			static::access_use_case( 'regular_non_subscriber_id', false, true, 'paid_subscribers', false, false ),

			// Subscriber user
				// not-logged / no jwt
			static::access_use_case( 'regular_subscriber_id', false, false, '', true, true ),
			static::access_use_case( 'regular_subscriber_id', false, false, 'everybody', true, true ),
			static::access_use_case( 'regular_subscriber_id', false, false, 'subscribers', true, false ),
			static::access_use_case( 'regular_subscriber_id', false, false, 'paid_subscribers', false, false ),
			// logged
			static::access_use_case( 'regular_subscriber_id', true, false, '', true, true ),
			static::access_use_case( 'regular_subscriber_id', true, false, 'everybody', true, true ),
			static::access_use_case( 'regular_subscriber_id', true, false, 'subscribers', true, true ),
			static::access_use_case( 'regular_subscriber_id', true, false, 'paid_subscribers', false, false ),
			// token set
			static::access_use_case( 'regular_subscriber_id', false, true, '', true, true ),
			static::access_use_case( 'regular_subscriber_id', false, true, 'everybody', true, true ),
			static::access_use_case( 'regular_subscriber_id', false, true, 'subscribers', true, true ),
			static::access_use_case( 'regular_subscriber_id', false, true, 'paid_subscribers', false, false ),

			// Paid Subscriber user
				// not-logged / no jwt
			static::access_use_case( 'paid_subscriber_id', false, false, '', true, true ),
			static::access_use_case( 'paid_subscriber_id', false, false, 'everybody', true, true ),
			static::access_use_case( 'paid_subscriber_id', false, false, 'subscribers', true, false ),
			static::access_use_case( 'paid_subscriber_id', false, false, 'paid_subscribers', true, false ),
			// logged
			static::access_use_case( 'paid_subscriber_id', true, false, '', true, true ),
			static::access_use_case( 'paid_subscriber_id', true, false, 'everybody', true, true ),
			static::access_use_case( 'paid_subscriber_id', true, false, 'subscribers', true, true ),
			static::access_use_case( 'paid_subscriber_id', true, false, 'paid_subscribers', true, true ),
			// token set
			static::access_use_case( 'paid_subscriber_id', false, true, '', true, true ),
			static::access_use_case( 'paid_subscriber_id', false, true, 'everybody', true, true ),
			static::access_use_case( 'paid_subscriber_id', false, true, 'subscribers', true, true ),
			static::access_use_case( 'paid_subscriber_id', false, true, 'paid_subscribers', true, true ),

			// Outdated paid subscription --  only matters for 'paid_subscribers' post - they are treated as normal "subscribers"
				// loggued
			static::access_use_case( 'paid_subscriber_id', true, false, '', true, true, $time_outdated ),
			static::access_use_case( 'paid_subscriber_id', true, false, 'everybody', true, true, $time_outdated ),
			static::access_use_case( 'paid_subscriber_id', true, false, 'subscribers', true, true, $time_outdated ),
			static::access_use_case( 'paid_subscriber_id', true, false, 'paid_subscribers', false, false, $time_outdated ),
			// token
			static::access_use_case( 'paid_subscriber_id', true, false, '', true, true, $time_outdated ),
			static::access_use_case( 'paid_subscriber_id', false, true, 'everybody', true, true, $time_outdated ),
			static::access_use_case( 'paid_subscriber_id', false, true, 'subscribers', true, true, $time_outdated ),
			static::access_use_case( 'paid_subscriber_id', false, true, 'paid_subscribers', false, false, $time_outdated ),

			// inactive subscription status
			static::access_use_case( 'paid_subscriber_id', true, false, 'paid_subscribers', false, false, null, 'inactive' ),

		);
	}

	/**
	 * Stubs Test_Jetpack_Token_Subscription_Service in order to return the provided token.
	 *
	 * @param array $payload
	 * @return mixed
	 */
	private function set_returned_token( $payload ) {
		// We remove anything else
		remove_all_filters( 'earn_get_user_subscriptions_for_site_id' );
		$service       = new Test_Jetpack_Token_Subscription_Service();
		$_GET['token'] = JWT::encode( $payload, $service->get_key() );
		return $service;
	}

	/**
	 * Retrieves payload for JWT token
	 *
	 * @param bool   $is_subscribed
	 * @param bool   $is_paid_subscriber
	 * @param int    $subscription_end_date
	 * @param string $status
	 * @param int    $product_id
	 * @param bool   $is_comp Whether the subscription represents a complimentary grant.
	 * @return array
	 */
	private function get_payload( $is_subscribed, $is_paid_subscriber = false, $subscription_end_date = null, $status = null, $product_id = 0, $is_comp = false ) {
		$product_id   = $product_id ? $product_id : $this->product_id;
		$subscription = array(
			'status'     => $status ? $status : 'active',
			'end_date'   => $subscription_end_date ? $subscription_end_date : time() + HOUR_IN_SECONDS,
			'product_id' => $product_id,
		);
		if ( $is_comp ) {
			$subscription['is_comp'] = true;
		}
		$subscriptions = ! $is_paid_subscriber ? array() : array( $product_id => $subscription );

		return array(
			'blog_sub'      => $is_subscribed ? 'active' : 'inactive',
			'subscriptions' => $subscriptions,
		);
	}

	/**
	 * Test the whole matrix access
	 *
	 * @dataProvider matrix_access
	 */
	#[DataProvider( 'matrix_access' )]
	public function test_subscriber_access_level( $type_user_id, $logged, $token_set, $post_access_level, $should_email_be_sent, $should_user_access_post, $subscription_end_date = null, $status = null ) {
		$user_id = null;
		if ( $type_user_id !== null ) {
			$user_id = $this->{$type_user_id};
		}

		if ( defined( 'IS_ATOMIC' ) && IS_ATOMIC ) {
			// Atomic's WPCOMSH_Require_Connection_Owner class filters the connection,
			// we should intercept that and make sure the connection is reported correctly.
			add_filter( 'jetpack_is_connection_ready', '__return_true', 1000 );
		}

		$is_blog_subscriber = $user_id === $this->paid_subscriber_id || $user_id === $this->regular_subscriber_id;
		$is_paid_subscriber = $user_id === $this->paid_subscriber_id;
		$payload            = $this->get_payload( $is_blog_subscriber, $is_paid_subscriber, $subscription_end_date, $status );

		$post_id = $this->setup_jetpack_paid_newsletters();
		$this->set_returned_subscriptions( $payload );

		$GLOBALS['post'] = get_post( $post_id );
		update_post_meta( $post_id, '_jetpack_newsletter_access', $post_access_level );

		if ( 'regular_non_subscriber_id' === $type_user_id || empty( $type_user_id ) ) {
			$this->assertFalse( $should_email_be_sent, ' regular_non_subscriber_id won\'t be called in the async job on WPCOM' );
		} else {
			$subscription_service = new WPCOM_Offline_Subscription_Service();
			$this->assertEquals(
				$should_email_be_sent,
				$subscription_service->subscriber_can_receive_post_by_mail( $user_id, $post_id ),
				$should_email_be_sent ? 'email should be sent' : 'email should not be sent'
			);
		}

		if ( $token_set ) {
			$this->set_returned_token( $payload );
			$token_subscription_service = new Test_Jetpack_Token_Subscription_Service();
			$result                     = $token_subscription_service->visitor_can_view_content( array( $this->plan_id ), $post_access_level );
		} else {
			if ( $logged ) {
				wp_set_current_user( $user_id );
			} else {
				wp_set_current_user( 0 );
			}
			$online_subscription_service = new WPCOM_Online_Subscription_Service();
			$ref_method                  = new ReflectionMethod( $online_subscription_service, 'user_can_view_content' );
			// @todo Remove this call once we no longer need to support PHP <8.1.
			if ( PHP_VERSION_ID < 80100 ) {
				$ref_method->setAccessible( true );
			}
			$result = $ref_method->invoke( $online_subscription_service, array( $this->plan_id ), $post_access_level, $logged && $is_blog_subscriber, get_the_ID() );
		}

		$this->assertEquals(
			$should_user_access_post,
			$result,
			$should_user_access_post ? 'user should be able to access the content' : 'user should not be able to access the content'
		);

		if ( defined( 'IS_ATOMIC' ) && IS_ATOMIC ) {
			// Removing the filter.
			remove_filter( 'jetpack_is_connection_ready', '__return_true', 1000 );
		}
	}

	public static function subscribe_prompt_visibility_provider() {
		$prompts  = array(
			'modal'           => array( 'Jetpack_Subscribe_Modal', 'should_user_see_modal', 'post' ),
			'overlay'         => array( 'Jetpack_Subscribe_Overlay', 'should_user_see_overlay', 'home' ),
			'floating button' => array( 'Jetpack_Subscribe_Floating_Button', 'should_user_see_floating_button', 'post' ),
		);
		$statuses = array(
			'unsubscribed' => array( null, true ),
			'pending'      => array( 'pending', false ),
			'active'       => array( 'active', false ),
		);

		$cases = array();
		foreach ( $prompts as $prompt_name => $prompt ) {
			foreach ( $statuses as $status_name => $status ) {
				$cases[ "$prompt_name, $status_name" ] = array_merge( $prompt, $status );
			}
		}
		return $cases;
	}

	/**
	 * Subscribe prompts are only shown to readers who are neither subscribed nor awaiting confirmation.
	 *
	 * @param string      $prompt_class Prompt class name.
	 * @param string      $method       Visibility method on the prompt.
	 * @param string      $page         Page to visit: 'post' or 'home'.
	 * @param string|null $blog_sub     Token blog_sub status, or null for no subscription.
	 * @param bool        $expected     Whether the prompt should be shown.
	 * @dataProvider subscribe_prompt_visibility_provider
	 */
	#[DataProvider( 'subscribe_prompt_visibility_provider' )]
	public function test_subscribe_prompt_visibility_for_subscription_status( $prompt_class, $method, $page, $blog_sub, $expected ) {
		wp_set_current_user( $this->regular_non_subscriber_id );
		$post_id = $this->factory->post->create();
		$this->go_to( 'post' === $page ? get_permalink( $post_id ) : home_url( '/' ) );

		$service          = new class() extends Jetpack_Token_Subscription_Service {
			public $payload = array();

			public function get_token_payload() {
				return $this->payload;
			}
		};
		$service->payload = null === $blog_sub ? array() : array( 'blog_sub' => $blog_sub );
		$inject_service   = static function () use ( $service ) {
			return $service;
		};
		add_filter( 'earn_premium_content_subscription_service', $inject_service, PHP_INT_MAX );

		$actual = $prompt_class::init()->$method();
		remove_filter( 'earn_premium_content_subscription_service', $inject_service, PHP_INT_MAX );

		$this->assertSame( $expected, $actual );
	}

	public static function comment_form_blog_option_provider() {
		return array(
			'unsubscribed' => array( null, true ),
			'pending'      => array( 'pending', false ),
			'active'       => array( 'active', false ),
		);
	}

	/**
	 * The comment form hides the blog subscribe option from known subscribers and keeps the comments option.
	 *
	 * @param string|null $blog_sub Token blog_sub status, or null for no subscription.
	 * @param bool        $expected Whether the blog option should be drawn.
	 * @dataProvider comment_form_blog_option_provider
	 */
	#[DataProvider( 'comment_form_blog_option_provider' )]
	public function test_comment_form_blog_option_for_subscription_status( $blog_sub, $expected ) {
		global $post;
		$post = get_post( $this->factory->post->create() );

		$service          = new class() extends Jetpack_Token_Subscription_Service {
			public $payload = array();

			public function get_token_payload() {
				return $this->payload;
			}
		};
		$service->payload = null === $blog_sub ? array() : array( 'blog_sub' => $blog_sub );
		$inject_service   = static function () use ( $service ) {
			return $service;
		};
		add_filter( 'earn_premium_content_subscription_service', $inject_service, PHP_INT_MAX );

		$html = Jetpack_Subscriptions::init()->comment_subscribe_init( '' );
		remove_filter( 'earn_premium_content_subscription_service', $inject_service, PHP_INT_MAX );

		$this->assertSame( $expected, str_contains( $html, 'name="subscribe_blog"' ) );
		$this->assertStringContainsString( 'name="subscribe_comments"', $html );
	}

	/**
	 * Tests for regression from https://github.com/Automattic/jetpack/commit/e2c3b99c39047a15de02ca82f23893185916e2d9
	 *
	 * @return void
	 */
	public function test_comments_are_not_displaying_on_not_pages() {
		$this->setup_jetpack_paid_newsletters();
		register_subscription_block();

		// When no post id is set, the comments should default to whatever is passed as default
		$this->assertFalse( apply_filters( 'comments_open', false, null ) );
		$this->assertTrue( apply_filters( 'comments_open', true, null ) );
	}

	/**
	 * Tests for regression from https://github.com/Automattic/jetpack/commit/e2c3b99c39047a15de02ca82f23893185916e2d9
	 *
	 * @return void
	 */
	public function test_comments_are_displaying_on_not_accessible_pages() {
		$enable_subscriptions_callback = function ( $active ) {
				return array_merge( $active, array( 'subscriptions' ) );
		};
		add_filter(
			'jetpack_active_modules',
			$enable_subscriptions_callback
		);

		$post_id = $this->setup_jetpack_paid_newsletters();
		register_subscription_block();

		// When post-id is passed, it should prevent access depending of the user access
		$is_user_subscribed   = false;
		$payload              = $this->get_payload( $is_user_subscribed );
		$subscription_service = $this->set_returned_token( $payload );
		$GLOBALS['post']      = get_post( $post_id );
		$post_access_level    = 'paid_subscribers';
		update_post_meta( $post_id, '_jetpack_newsletter_access', $post_access_level );

		$this->assertFalse( $subscription_service->visitor_can_view_content( array( $this->plan_id ), $post_access_level ) );
		$this->assertFalse( apply_filters( 'comments_open', true, $post_id ) );
		remove_filter(
			'jetpack_active_modules',
			$enable_subscriptions_callback
		);
	}

	/**
	 * Tests for regression from https://github.com/Automattic/jetpack/commit/e2c3b99c39047a15de02ca82f23893185916e2d9
	 *
	 * @return void
	 */
	public function test_comments_are_not_displaying_for_paid_subscribers_when_defaults_to_false() {
		$post_id = $this->setup_jetpack_paid_newsletters();
		register_subscription_block();

		// When post-id is passed, it should prevent access depending of the user access
		$payload              = $this->get_payload( true, true, null, null );
		$post_id              = $this->setup_jetpack_paid_newsletters();
		$subscription_service = $this->set_returned_token( $payload );
		$GLOBALS['post']      = get_post( $post_id );
		$post_access_level    = 'paid_subscribers';
		update_post_meta( $post_id, '_jetpack_newsletter_access', $post_access_level );
		$this->assertTrue( $subscription_service->visitor_can_view_content( array( $this->plan_id ), $post_access_level ) );

		// The user has access, BUT it still does NOT display comments if defaults to false
		$this->assertFalse( apply_filters( 'comments_open', false, $post_id ) );
	}

	/** @return array */
	public static function gated_comments_provider() {
		return array(
			'subscribers-only post, visitor'    => array( 'subscribers', 'visitor', false ),
			'subscribers-only post, subscriber' => array( 'subscribers', 'subscriber', true ),
			'subscribers-only post, editor'     => array( 'subscribers', 'editor', true ),
			'public post, visitor'              => array( null, 'visitor', true ),
		);
	}

	/**
	 * Comments follow their own post's access on every route, whatever the global post, as in REST and comment form requests.
	 *
	 * @param string|null $access_level Access level stored on the post, or null for none.
	 * @param string      $viewer       'visitor', 'subscriber' (logged out, with a subscriber token) or 'editor'.
	 * @param bool        $can_access   Whether the viewer can read and post comments.
	 * @dataProvider gated_comments_provider
	 */
	#[DataProvider( 'gated_comments_provider' )]
	public function test_comments_follow_their_post_access( $access_level, $viewer, $can_access ) {
		if ( 'subscriber' === $viewer ) {
			// Set before any comment is read, as access is cached per user and post.
			$service = new Test_Jetpack_Token_Subscription_Service();
			add_filter(
				'earn_premium_content_subscription_service',
				static function () use ( $service ) {
					return $service;
				}
			);
			$_GET['token'] = JWT::encode( $this->get_payload( true ), $service->get_key() );
		}
		list( $post_id, $comment_id ) = $this->create_post_with_comment( $access_level );
		$public_post_id               = $this->factory->post->create();
		$public_comment_id            = $this->factory->comment->create( array( 'comment_post_ID' => $public_post_id ) );
		// A public global post, as on a page showing a Recent Comments widget, must not open the gated post.
		$GLOBALS['post'] = get_post( $public_post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		if ( 'editor' === $viewer ) {
			wp_set_current_user( $this->factory->user->create( array( 'role' => 'editor' ) ) );
		}
		$expected = $can_access ? array( $comment_id ) : array();

		$this->assertSame( $expected, $this->get_rest_comment_ids( array( 'post' => $post_id ) ), 'wp/v2/comments?post=' );
		$this->assertSame( array_merge( $expected, array( $public_comment_id ) ), $this->get_rest_comment_ids( array() ), 'wp/v2/comments' );

		$replies = $this->call_json_api( '/sites/%s/posts/%d/replies/', array( $post_id ) );
		$this->assertSame( $expected, array_column( $replies['comments'], 'ID' ), 'v1.1 replies' );

		$comment = $this->call_json_api( '/sites/%s/comments/%d', array( $comment_id ) );
		if ( $can_access ) {
			$this->assertSame( 'Gated comment', $comment['raw_content'], 'v1.1 comment' );
		} else {
			$this->assertSame( 'unknown_comment', $comment->get_error_code(), 'v1.1 comment' );
		}

		// comment_subscribe_submit() sets cookies, which fails once PHPUnit has printed output.
		add_filter( 'jetpack_subscription_comment_subscribe_skip', '__return_true' );
		$submitted = wp_handle_comment_submission(
			array(
				'comment_post_ID' => $post_id,
				'comment'         => 'New comment',
				'author'          => 'Reader',
				'email'           => 'reader@example.com',
			)
		);
		if ( $can_access ) {
			$this->assertInstanceOf( WP_Comment::class, $submitted, 'wp-comments-post' );
		} else {
			$this->assertSame( 'comment_closed', $submitted->get_error_code(), 'wp-comments-post' );
		}
	}

	/** @return array */
	public static function closed_comment_form_posts_provider() {
		return array(
			'signed'                  => array( 'secret', false, true ),
			'signed, already retried' => array( 'secret', true, false ),
			'unsigned'                => array( 'forged', false, false ),
		);
	}

	/**
	 * The Jetpack comment form's first POST arrives without cookies, so a signed one is retried locally when access closes comments.
	 *
	 * @param string $signing_secret Secret the POST is signed with; only 'secret' matches the site's token.
	 * @param bool   $only_once      Whether the POST is already the local retry.
	 * @param bool   $retried        Whether the POST is retried locally.
	 * @dataProvider closed_comment_form_posts_provider
	 */
	#[DataProvider( 'closed_comment_form_posts_provider' )]
	public function test_comment_form_post_is_retried_locally_when_access_closes_comments( $signing_secret, $only_once, $retried ) {
		require_once JETPACK__PLUGIN_DIR . 'modules/comments/comments.php';
		// The iframe comment form, used where the Comments package is turned off. A new instance hooks again for each test.
		add_filter( 'jetpack_comments_enabled', '__return_false' );
		new Jetpack_Comments(); // @phan-suppress-current-line PhanNoopNew -- The constructor adds the hooks.
		Jetpack_Options::update_option( 'blog_token', 'key.secret' );
		$post_id = $this->create_post_with_comment( 'subscribers' )[0];
		$comment = array(
			'comment_post_ID' => $post_id,
			'comment'         => 'New comment',
			'author'          => 'Reader',
			'email'           => 'reader@example.com',
			'token_key'       => 'key',
		);
		$_POST   = $comment + array( 'sig' => Jetpack_Comments::sign_remote_comment_parameters( $comment, "key.{$signing_secret}" ) );
		if ( $only_once ) {
			$_GET['only_once'] = 'true';
		}
		// The retry prints a self-submitting form and exits, so stop it at its form action, the first call that can be intercepted.
		add_filter(
			'site_url',
			/** @return never */
			static function () {
				throw new RuntimeException( 'Retried locally' );
			}
		);

		ob_start();
		try {
			$result = wp_handle_comment_submission( $comment );
		} catch ( RuntimeException $e ) {
			$result = $e->getMessage();
		} finally {
			ob_end_clean();
			unset( $_GET['only_once'] );
			$_POST = array();
		}

		$this->assertSame( $retried ? 'Retried locally' : 'comment_closed', is_string( $result ) ? $result : $result->get_error_code() );
	}

	/** @return array */
	public static function background_comment_reads_provider() {
		return array(
			'cron'                                    => array( array( 'cron' ), false, true ),
			'WP-CLI'                                  => array( array( 'WP_CLI' ), false, true ),
			'WordPress.com job'                       => array( array( 'WPCOM_JOBS' ), false, true ),
			'Sync'                                    => array( array(), true, true ),
			'WordPress.com REST API, as for Sync and Backup' => array( array( 'REST_API_REQUEST' ), true, true ),
			'WordPress.com REST API on a Simple site' => array( array( 'REST_API_REQUEST', 'IS_WPCOM' ), true, false ),
		);
	}

	/**
	 * Background tasks such as Sync still read gated comments, but a WordPress.com REST API request is a visitor's.
	 *
	 * @param string[] $signals    Constants to set, or 'cron'.
	 * @param bool     $is_syncing Whether Sync is running.
	 * @param bool     $readable   Whether get_comment() returns the gated comment.
	 * @dataProvider background_comment_reads_provider
	 */
	#[DataProvider( 'background_comment_reads_provider' )]
	public function test_background_tasks_read_gated_comments( $signals, $is_syncing, $readable ) {
		$comment_id = $this->create_post_with_comment( 'subscribers' )[1];
		foreach ( $signals as $signal ) {
			if ( 'cron' === $signal ) {
				add_filter( 'wp_doing_cron', '__return_true' );
			} else {
				Constants::set_constant( $signal, true );
			}
		}
		Sync_Settings::set_is_syncing( $is_syncing );

		$this->assertSame( $readable, get_comment( $comment_id ) instanceof WP_Comment );
	}

	/** @return array */
	public static function json_api_background_provider() {
		return array(
			'WP-CLI'                        => array( 'WP_CLI' ),
			'API request on a Jetpack site' => array( 'REST_API_REQUEST' ),
		);
	}

	/**
	 * The WordPress.com REST API hides gated comments where get_comment() returns them: from WP-CLI, and over the API on a Jetpack site.
	 *
	 * @param string $constant Constant set for the request.
	 * @dataProvider json_api_background_provider
	 */
	#[DataProvider( 'json_api_background_provider' )]
	public function test_json_api_hides_gated_comment_where_get_comment_returns_it( $constant ) {
		list( $post_id, $comment_id ) = $this->create_post_with_comment( 'subscribers' );
		Constants::set_constant( $constant, true );

		$this->assertSame( 'unknown_comment', $this->call_json_api( '/sites/%s/comments/%d', array( $comment_id ) )->get_error_code() );
		$this->assertSame( array(), $this->call_json_api( '/sites/%s/posts/%d/replies/', array( $post_id ) )['comments'] );
	}

	/**
	 * A post's leftover access level doesn't hide its comments over the WordPress.com REST API once Newsletter is off.
	 */
	public function test_json_api_returns_comments_where_newsletter_is_off() {
		$post_id = $this->factory->post->create();
		update_post_meta( $post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, 'subscribers' );
		$comment_id = $this->factory->comment->create(
			array(
				'comment_post_ID' => $post_id,
				'comment_content' => 'Gated comment',
			)
		);
		wp_set_current_user( 0 );

		$this->assertSame( 'Gated comment', $this->call_json_api( '/sites/%s/comments/%d', array( $comment_id ) )['raw_content'] );
	}

	/** @return array */
	public static function background_comment_readers_provider() {
		return array(
			"Backup's jetpack/v4 route"    => array( 'backup' ),
			'jetpack.syncObject (XML-RPC)' => array( 'sync object' ),
		);
	}

	/**
	 * Blog-token reads with no user still get gated comments.
	 *
	 * @param string $reader 'backup' or 'sync object'.
	 * @dataProvider background_comment_readers_provider
	 */
	#[DataProvider( 'background_comment_readers_provider' )]
	public function test_background_readers_get_gated_comments( $reader ) {
		$comment_id = $this->create_post_with_comment( 'subscribers' )[1];
		if ( 'backup' === $reader ) {
			$request = new WP_REST_Request( 'GET', "/jetpack/v4/comments/{$comment_id}/backup" );
			$request->set_url_params( array( 'id' => $comment_id ) );
			$content = Backup_REST_Controller::fetch_comment_backup( $request )['comment']['comment_content'];
		} else {
			$sender  = Sender::get_instance();
			$content = $sender->get_codec()->decode( $sender->sync_object( array( 'comments', 'comment', $comment_id ) ) )->comment_content ?? null;
		}

		$this->assertSame( 'Gated comment', $content );
	}

	/** @return array */
	public static function comment_feeds_provider() {
		return array(
			'site feed, visitor'                      => array( 'site', 'visitor', false, 'meta' ),
			'post feed, visitor'                      => array( 'post', 'visitor', false, 'meta' ),
			'site feed, editor'                       => array( 'site', 'editor', true, 'meta' ),
			'site feed, reader'                       => array( 'site', 'subscriber', false, 'meta' ),
			'site feed, visitor, page with a Paywall' => array( 'site', 'visitor', false, 'page' ),
			'site feed, reader, page with a Paywall'  => array( 'site', 'subscriber', false, 'page' ),
		);
	}

	/**
	 * Comment feeds leave out comments on posts the visitor cannot view, rather than empty items.
	 *
	 * @param string $feed       'site' for the site's comment feed, or 'post' for the gated post's.
	 * @param string $viewer     'visitor', or the role of a logged-in user without a subscription.
	 * @param bool   $can_access Whether the viewer can read the gated post's comments.
	 * @param string $gated_by   'meta' for a post's access level, or 'page' for a page whose Paywall block gates it, which no flag marks.
	 * @dataProvider comment_feeds_provider
	 */
	#[DataProvider( 'comment_feeds_provider' )]
	public function test_comment_feeds_leave_out_gated_comments( $feed, $viewer, $can_access, $gated_by ) {
		list( $post_id, $comment_id ) = $this->create_post_with_comment( 'meta' === $gated_by ? 'subscribers' : null );
		if ( 'page' === $gated_by ) {
			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_type'    => 'page',
					'post_content' => '<!-- wp:paragraph --><p>Free part</p><!-- /wp:paragraph --><!-- wp:jetpack/paywall /--><!-- wp:paragraph --><p>Gated part</p><!-- /wp:paragraph -->',
				)
			);
			Jetpack_Memberships::clear_cache();
			Jetpack_Memberships::clear_post_access_level_cache();
		}
		$public_comment_id = $this->factory->comment->create( array( 'comment_post_ID' => $this->factory->post->create() ) );
		if ( 'visitor' !== $viewer ) {
			wp_set_current_user( $this->factory->user->create( array( 'role' => $viewer ) ) );
		}

		$this->go_to( 'site' === $feed ? get_feed_link( 'comments_rss2' ) : get_post_comments_feed_link( $post_id ) );

		$expected = $can_access ? array( (string) $comment_id ) : array();
		if ( 'site' === $feed ) {
			$expected[] = (string) $public_comment_id;
		}
		$comment_ids = wp_list_pluck( $GLOBALS['wp_query']->comments, 'comment_ID' );
		sort( $comment_ids );
		$this->assertSame( $expected, $comment_ids );
	}

	public function test_xmlrpc_comments_load_posts_together_and_hide_gated_comments() {
		global $wpdb;
		require_once ABSPATH . WPINC . '/class-IXR.php';
		require_once ABSPATH . WPINC . '/class-wp-xmlrpc-server.php';

		list( $gated_post_id ) = $this->create_post_with_comment( 'subscribers' );
		$public_post_ids       = self::factory()->post->create_many( 3 );
		foreach ( $public_post_ids as $post_id ) {
			self::factory()->comment->create( array( 'comment_post_ID' => $post_id ) );
		}
		$user = self::factory()->user->create_and_get( array( 'user_pass' => 'password' ) );
		foreach ( array_merge( $public_post_ids, array( $gated_post_id ) ) as $post_id ) {
			clean_post_cache( $post_id );
		}

		$post_queries = 0;
		add_filter(
			'query',
			static function ( $query ) use ( $wpdb, &$post_queries ) {
				if ( str_contains( $query, "FROM $wpdb->posts WHERE ID" ) ) {
					++$post_queries;
				}
				return $query;
			}
		);
		$comments = ( new wp_xmlrpc_server() )->wp_getComments( array( 1, $user->user_login, 'password', array( 'status' => 'approve' ) ) );
		$this->assertIsArray( $comments );
		$this->assertEqualsCanonicalizing( $public_post_ids, array_column( $comments, 'post_id' ) );
		$this->assertSame( 1, $post_queries );
	}

	/**
	 * Repeating an archive comment feed query costs one query, as core's Tests_Query_CommentFeed::test_archive_comment_feed expects.
	 */
	public function test_repeated_comment_feed_query_does_not_repeat_access_lookup() {
		$this->create_post_with_comment( 'subscribers' );
		$this->factory->comment->create_post_comments( $this->factory->post->create(), 3 );
		add_filter( 'split_the_query', '__return_false' );

		$first       = $this->get_comment_feed_post_ids();
		$num_queries = get_num_queries();
		$second      = $this->get_comment_feed_post_ids();

		$this->assertSame( $num_queries + 1, get_num_queries() );
		$this->assertSame( $first, $second );
		$this->assertCount( 3, $second );
	}

	/**
	 * A comment added to a gated post after the feed was built stays out of the next feed.
	 */
	public function test_comment_feed_leaves_out_new_comment_on_gated_post() {
		$post_id = $this->create_post_with_comment( null )[0];
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'subscriber' ) ) );
		$gated_post_id = $this->factory->post->create();
		update_post_meta( $gated_post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, 'subscribers' );
		$this->get_comment_feed_post_ids();

		$this->factory->comment->create( array( 'comment_post_ID' => $gated_post_id ) );

		$this->assertSame( array( $post_id ), $this->get_comment_feed_post_ids() );
	}

	/**
	 * A feed cached for a reader who can view a gated post still leaves its comments out for one who can't.
	 */
	public function test_comment_feed_cached_for_one_reader_is_gated_for_another() {
		$gated_post_id = $this->create_post_with_comment( 'subscribers' )[0];
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'editor' ) ) );
		$this->assertContains( $gated_post_id, $this->get_comment_feed_post_ids() );

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'subscriber' ) ) );

		$this->assertNotContains( $gated_post_id, $this->get_comment_feed_post_ids() );
	}

	/**
	 * Logged-out comment feeds must exclude gated comments without querying postmeta in the feed SQL.
	 */
	public function test_logged_out_comment_feed_does_not_query_postmeta() {
		global $wpdb;

		$this->create_post_with_comment( 'subscribers' );
		$public_comment_id = self::factory()->comment->create( array( 'comment_post_ID' => self::factory()->post->create() ) );

		$postmeta_comment_queries = array();
		$capture                  = static function ( $query ) use ( $wpdb, &$postmeta_comment_queries ) {
			if ( str_contains( $query, $wpdb->comments ) && str_contains( $query, $wpdb->postmeta ) ) {
				$postmeta_comment_queries[] = $query;
			}
			return $query;
		};
		add_filter( 'query', $capture );
		try {
			$this->go_to( get_feed_link( 'comments_rss2' ) );
		} finally {
			remove_filter( 'query', $capture );
		}

		$this->assertSame( array( (string) $public_comment_id ), wp_list_pluck( $GLOBALS['wp_query']->comments, 'comment_ID' ) );
		$this->assertSame( array(), $postmeta_comment_queries );
	}

	/**
	 * Gated comments must be excluded after other comment_feed_where filters have run.
	 */
	public function test_comment_feed_excludes_gated_comments_after_other_where_filters() {
		global $wpdb;

		update_option( 'posts_per_rss', 1 );
		$this->create_post_with_comment( 'subscribers' );
		$public_post_id = self::factory()->post->create();
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $public_post_id,
				'comment_date_gmt' => gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ),
			)
		);
		$excluded_post_id = self::factory()->post->create();
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $excluded_post_id,
				'comment_date_gmt' => gmdate( 'Y-m-d H:i:s', time() + 60 ),
			)
		);

		$exclude_post = static function ( $where ) use ( $wpdb, $excluded_post_id ) {
			return $where . $wpdb->prepare( " AND {$wpdb->comments}.comment_post_ID != %d", $excluded_post_id );
		};
		add_filter( 'comment_feed_where', $exclude_post, 20 );
		try {
			$this->go_to( get_feed_link( 'comments_rss2' ) );
		} finally {
			remove_filter( 'comment_feed_where', $exclude_post, 20 );
		}

		$this->assertSame( array( (string) $public_post_id ), wp_list_pluck( $GLOBALS['wp_query']->comments, 'comment_post_ID' ) );
	}

	/**
	 * A feed whose order and limit another plugin changes still gets the comments that plugin asked for.
	 *
	 * @dataProvider provide_comment_feed_order_and_limit_filters
	 *
	 * @param string $limits         Filtered comment_feed_limits value.
	 * @param int    $expected_start Start index in the ascending comment list.
	 * @param int    $expected_count Number of comments expected.
	 */
	#[DataProvider( 'provide_comment_feed_order_and_limit_filters' )]
	public function test_comment_feed_keeps_order_and_limit_set_by_later_filters( $limits, $expected_start, $expected_count ) {
		update_option( 'posts_per_rss', 1 );
		$this->create_post_with_comment( 'subscribers' );
		$public_post_id = self::factory()->post->create();
		$comment_ids    = array();
		for ( $hours_ago = 13; $hours_ago >= 2; $hours_ago-- ) {
			$comment_ids[] = (string) self::factory()->comment->create(
				array(
					'comment_post_ID'  => $public_post_id,
					'comment_date_gmt' => gmdate( 'Y-m-d H:i:s', time() - $hours_ago * HOUR_IN_SECONDS ),
				)
			);
		}
		add_filter( 'comment_feed_orderby', static fn() => 'comment_date_gmt ASC' );
		add_filter( 'comment_feed_limits', static fn() => $limits );

		$this->go_to( get_feed_link( 'comments_rss2' ) );

		$this->assertSame( array_slice( $comment_ids, $expected_start, $expected_count ), wp_list_pluck( $GLOBALS['wp_query']->comments, 'comment_ID' ) );
	}

	/**
	 * Data provider for test_comment_feed_keeps_order_and_limit_set_by_later_filters.
	 *
	 * @return array<string, array{string, int, int}>
	 */
	public static function provide_comment_feed_order_and_limit_filters() {
		return array(
			'ascending order and custom limit'     => array( 'LIMIT 2', 0, 2 ),
			'offset with MySQL max bigint limit'   => array( 'LIMIT 1, 18446744073709551615', 1, 11 ),
			'empty limit is not cut to default 10' => array( '', 0, 12 ),
		);
	}

	/**
	 * With more gated posts than one request checks, the feed is shorter rather than filled with old comments.
	 */
	public function test_comment_feed_is_shorter_when_too_many_gated_posts_come_first() {
		update_option( 'posts_per_rss', 2 );
		$this->create_post_with_comment( 'subscribers' );
		$public_post_id = self::factory()->post->create();
		$comment_dates  = array(
			array( $public_post_id, 1 ),
			array( $public_post_id, 1000 ),
			array( self::factory()->post->create(), 999 ),
		);
		foreach ( self::factory()->post->create_many( 205 ) as $index => $gated_post_id ) {
			update_post_meta( $gated_post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, 'subscribers' );
			$comment_dates[] = array( $gated_post_id, $index + 2 );
		}
		$comment_ids = array();
		foreach ( $comment_dates as list( $post_id, $minutes_ago ) ) {
			$comment_ids[] = self::factory()->comment->create(
				array(
					'comment_post_ID'  => $post_id,
					'comment_date_gmt' => gmdate( 'Y-m-d H:i:s', time() + HOUR_IN_SECONDS * 24 - $minutes_ago * MINUTE_IN_SECONDS ),
				)
			);
		}

		$this->go_to( get_feed_link( 'comments_rss2' ) );

		$this->assertSame( array( (string) $comment_ids[0] ), wp_list_pluck( $GLOBALS['wp_query']->comments, 'comment_ID' ) );
	}

	/**
	 * Lookup DB errors must fail closed without caching the failed result.
	 *
	 * @dataProvider provide_comment_feed_db_error_rounds
	 *
	 * @param int  $fail_on_probe  1-indexed lookup query number to fail.
	 * @param bool $expect_public  Whether the already-verified public post should still appear.
	 */
	#[DataProvider( 'provide_comment_feed_db_error_rounds' )]
	public function test_comment_feed_fails_closed_on_lookup_db_error( $fail_on_probe, $expect_public ) {
		global $wpdb;

		update_option( 'posts_per_rss', 2 );
		$gated_older_id  = $this->create_post_with_comment( 'subscribers' )[0];
		$public_post_id  = self::factory()->post->create();
		$gated_newest_id = self::factory()->post->create();
		update_post_meta( $gated_newest_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, 'subscribers' );
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $public_post_id,
				'comment_date_gmt' => gmdate( 'Y-m-d H:i:s', time() + 60 ),
			)
		);
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $gated_newest_id,
				'comment_date_gmt' => gmdate( 'Y-m-d H:i:s', time() + 120 ),
			)
		);
		Jetpack_Memberships::clear_post_access_level_cache();

		$probe_calls = 0;
		$fail_probe  = static function ( $query ) use ( $wpdb, $fail_on_probe, &$probe_calls ) {
			if ( str_starts_with( $query, "SELECT {$wpdb->comments}.comment_ID, {$wpdb->comments}.comment_post_ID FROM {$wpdb->comments}" ) ) {
				++$probe_calls;
				if ( $probe_calls === $fail_on_probe ) {
					return 'SELECT 1 FROM nonexistent_jetpack_comment_feed_table';
				}
			}
			return $query;
		};

		$suppress = $wpdb->suppress_errors();
		add_filter( 'query', $fail_probe );
		try {
			$post_ids = $this->get_comment_feed_post_ids();
		} finally {
			remove_filter( 'query', $fail_probe );
			$wpdb->suppress_errors( $suppress );
		}

		$this->assertSame( $fail_on_probe, $probe_calls );
		$this->assertSame( $expect_public ? array( $public_post_id ) : array(), $post_ids );
		$this->assertNotContains( $gated_older_id, $post_ids );
		// Confirm the failed probe was not cached so a subsequent healthy request recovers.
		$this->assertSame( array( $public_post_id ), $this->get_comment_feed_post_ids() );
	}

	/**
	 * Data provider for test_comment_feed_fails_closed_on_lookup_db_error.
	 *
	 * @return array<string, array{int, bool}>
	 */
	public static function provide_comment_feed_db_error_rounds() {
		return array(
			'round 0 DB error returns empty feed'      => array( 1, false ),
			'round 1 DB error keeps only checked post' => array( 2, true ),
		);
	}

	/**
	 * Post IDs of the comments core's archive comment feed query returns.
	 *
	 * @return int[]
	 */
	private function get_comment_feed_post_ids() {
		return array_map( 'intval', wp_list_pluck( (array) ( new WP_Query( self::COMMENT_FEED_QUERY_ARGS ) )->comments, 'comment_post_ID' ) );
	}

	/**
	 * Create a post with one approved comment, viewed by a logged-out visitor.
	 *
	 * @param string|null $access_level Access level stored on the post, or null for none.
	 * @return int[] Post ID and comment ID.
	 */
	private function create_post_with_comment( $access_level ) {
		Jetpack_Options::update_option( 'active_modules', array( 'subscriptions' ) );
		register_subscription_block();
		$post_id = $this->factory->post->create();
		if ( $access_level ) {
			update_post_meta( $post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, $access_level );
		}
		$comment_id = $this->factory->comment->create(
			array(
				'comment_post_ID' => $post_id,
				'comment_content' => 'Gated comment',
			)
		);
		Jetpack_Memberships::clear_post_access_level_cache();
		wp_set_current_user( 0 );
		return array( $post_id, $comment_id );
	}

	/**
	 * IDs of the comments wp/v2/comments returns.
	 *
	 * @param array $params Query params.
	 * @return int[]
	 */
	private function get_rest_comment_ids( $params ) {
		$request = new WP_REST_Request( 'GET', '/wp/v2/comments' );
		$request->set_query_params( $params + array( 'order' => 'asc' ) );
		return array_column( rest_do_request( $request )->get_data(), 'id' );
	}

	/**
	 * GET a WordPress.com REST API v1.1 endpoint on the current site.
	 *
	 * @param string $path   Registered path, e.g. `/sites/%s/comments/%d`.
	 * @param array  $args   Path arguments after the site.
	 * @return array|WP_Error
	 */
	private function call_json_api( $path, $args ) {
		if ( ! defined( 'WPCOM_JSON_API__BASE' ) ) {
			define( 'WPCOM_JSON_API__BASE', 'public-api.wordpress.com/rest/v1' );
		}
		$api                = WPCOM_JSON_API::init();
		$api->token_details = array( 'blog_id' => get_current_blog_id() );
		$api->query         = array();
		foreach ( $api->endpoints as $endpoints_by_method ) {
			// @phan-suppress-next-line PhanTypeArraySuspicious -- WPCOM_JSON_API::$endpoints is documented as endpoints, but holds arrays of them keyed by method.
			$endpoint = $endpoints_by_method['GET'] ?? null;
			if ( $endpoint && $path === $endpoint->path && '1.1' === $endpoint->max_version ) {
				$args = array_merge( array( get_current_blog_id() ), $args );
				return $endpoint->callback( vsprintf( $path, $args ), ...$args );
			}
		}
		$this->fail( "No GET endpoint registered for {$path}." );
	}

	public function test_posts_in_loop_have_the_right_access() {
		/**
		 *
		 * This test was implemented to prvent issues in loop (either because of cache issue or other
		 * It pre supposes that  while ( have_posts() ) : the_post(); uses the same order as the post creation
		 */
		$first_post_id  = $this->setup_jetpack_paid_newsletters();
		$second_post_id = $this->factory->post->create();
		update_post_meta( $second_post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, WPCOM_Offline_Subscription_Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS );
		$third_post_id = $this->factory->post->create();
		update_post_meta( $third_post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, WPCOM_Offline_Subscription_Service::POST_ACCESS_LEVEL_SUBSCRIBERS );
		$fourth_post_id = $this->factory->post->create();
		update_post_meta( $fourth_post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, WPCOM_Offline_Subscription_Service::POST_ACCESS_LEVEL_EVERYBODY );

		wp_publish_post( $first_post_id );
		wp_publish_post( $second_post_id );
		wp_publish_post( $third_post_id );
		wp_publish_post( $fourth_post_id );

		$posts_ids = array(
			$first_post_id,
			$second_post_id,
			$third_post_id,
			$fourth_post_id,
		);

		foreach ( $posts_ids as $current_post_id ) {

			$post            = get_post( $current_post_id );
			$GLOBALS['post'] =& $post;
			setup_postdata( $post );
			$level = get_post_meta( $current_post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, true );
			if ( empty( $level ) ) {
				$level = Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_EVERYBODY;
			}

			$this->assertEquals( $level, Jetpack_Memberships::get_post_access_level() );
			$this->assertEquals( $current_post_id === $first_post_id || $current_post_id === $fourth_post_id, Jetpack_Memberships::user_can_view_post() );

			wp_reset_postdata();

		}
	}

	/**
	 * Setup the newsletter post
	 *
	 * @return mixed
	 */
	private function setup_jetpack_paid_newsletters() {
		// We create a plan
		$this->plan_id = WP_UnitTestCase_Base::factory()->post->create(
			array(
				'post_type' => Jetpack_Memberships::$post_type_plan,
			)
		);

		// Connect the plan to a product and mark the plan as a "newsletter" plan
		update_post_meta( $this->plan_id, 'jetpack_memberships_product_id', $this->product_id );
		update_post_meta( $this->plan_id, 'jetpack_memberships_site_subscriber', true );
		update_post_meta( $this->plan_id, 'jetpack_memberships_interval', '1 month' );
		update_post_meta( $this->plan_id, 'jetpack_memberships_type', Jetpack_Memberships::$type_tier );

		// Connect the site to Stripe
		update_option( Jetpack_Memberships::$has_connected_account_option_name, true );

		// Create a post
		return $this->factory->post->create();
	}

	/**
	 * Mock earn_get_user_subscriptions_for_site_id filter by returning subscriptions from the payload
	 *
	 * @param array $payload .
	 * @return WPCOM_Online_Subscription_Service
	 */
	private function set_returned_subscriptions( $payload ) {
		remove_all_filters( 'earn_get_user_subscriptions_for_site_id' );
		$paid_subscriber_id = $this->paid_subscriber_id;
		add_filter(
			'earn_get_user_subscriptions_for_site_id',
			static function ( $subscriptions, $subscriber_id ) use ( $paid_subscriber_id, $payload ) {
				if ( $subscriber_id === $paid_subscriber_id ) {
					$subscriptions = array_merge( $subscriptions, $payload['subscriptions'] ?? array() );
				}

				return $subscriptions;
			},
			10,
			2
		);

		return new WPCOM_Online_Subscription_Service();
	}

	/**
	 * Verifies that a premium content JWT can't be be used to access a Paid Newsletter post
	 *
	 * @return void
	 */
	public function test_verify_a_premium_content_token_cannot_grant_access_to_paid_newsletter_post() {
		/**
		 * Create a premium content plan
		 */
		$premium_content_product_id = 5678;
		$premium_content_plan_id    = $this->factory->post->create(
			array(
				'post_type' => Jetpack_Memberships::$post_type_plan,
			)
		);
		update_post_meta( $premium_content_plan_id, 'jetpack_memberships_product_id', $premium_content_product_id );
		$this->factory->post->create();

		/**
		 * Generate a payload based on the premium content product ID
		 * and create a JWT token based on the payload
		 */
		$premium_content_jwt_payload = $this->get_payload( true, true, null, null, $premium_content_product_id );
		$subscription_service        = $this->set_returned_token( $premium_content_jwt_payload );

		/**
		 * Setup a paid newsletter plan and post then verify a premium content customer cannot access a newsletter paid post
		 */
		$post_access_level       = 'paid_subscribers';
		$newsletter_paid_post_id = $this->setup_jetpack_paid_newsletters();
		update_post_meta( $newsletter_paid_post_id, '_jetpack_newsletter_access', $post_access_level );

		$GLOBALS['post'] = get_post( $newsletter_paid_post_id );
		$this->assertFalse( $subscription_service->visitor_can_view_content( Jetpack_Memberships::get_all_newsletter_plan_ids(), $post_access_level ) );
	}

	/**
	 * Create a tier
	 *
	 * @param int        $newsletter_product_id Plan id.
	 * @param int        $newsletter_annual_product_id Annual plan ID.
	 * @param float      $price plan price.
	 * @param float|null $annual_price annual plan price.
	 * @param string     $currency currency.
	 * @return int post tier ID
	 */
	private function setup_jetpack_tier( $newsletter_product_id, $newsletter_annual_product_id, $price, $annual_price = null, $currency = 'EUR' ) {
		/**
		 * Create a newsletter plan
		 */
		$newsletter_plan_id = $this->factory->post->create(
			array(
				'post_type' => Jetpack_Memberships::$post_type_plan,
			)
		);
		update_post_meta( $newsletter_plan_id, 'jetpack_memberships_product_id', $newsletter_product_id );
		update_post_meta( $newsletter_plan_id, 'jetpack_memberships_site_subscriber', true );
		update_post_meta( $newsletter_plan_id, 'jetpack_memberships_price', $price );
		update_post_meta( $newsletter_plan_id, 'jetpack_memberships_currency', $currency );
		update_post_meta( $newsletter_plan_id, 'jetpack_memberships_interval', '1 month' );
		update_post_meta( $newsletter_plan_id, 'jetpack_memberships_type', 'tier' );

		$this->factory->post->create();

		if ( $annual_price !== null ) {
			$newsletter_annual_plan_id = $this->factory->post->create(
				array(
					'post_type' => Jetpack_Memberships::$post_type_plan,
				)
			);
			update_post_meta( $newsletter_annual_plan_id, 'jetpack_memberships_product_id', $newsletter_annual_product_id );
			update_post_meta( $newsletter_annual_plan_id, 'jetpack_memberships_site_subscriber', true );
			update_post_meta( $newsletter_annual_plan_id, 'jetpack_memberships_price', $annual_price );
			update_post_meta( $newsletter_annual_plan_id, 'jetpack_memberships_currency', $currency );
			update_post_meta( $newsletter_annual_plan_id, 'jetpack_memberships_interval', '1 year' );
			update_post_meta( $newsletter_annual_plan_id, 'jetpack_memberships_tier', $newsletter_plan_id );
			update_post_meta( $newsletter_annual_plan_id, 'jetpack_memberships_type', 'tier' );

			$this->factory->post->create();
		}

		return $newsletter_plan_id;
	}

	public function test_newsletter_tiers() {
		$bronze_tier_plan_id        = 1000;
		$bronze_tier_annual_plan_id = 2000;
		$silver_tier_plan_id        = 3000;
		$silver_tier_annual_plan_id = 5000;
		$gold_tier_plan_id          = 6000;
		$gold_tier_annual_plan_id   = 7000;

		if ( defined( 'IS_ATOMIC' ) && IS_ATOMIC ) {
			// Atomic's WPCOMSH_Require_Connection_Owner class filters the connection,
			// we should intercept that and make sure the connection is reported correctly.
			add_filter( 'jetpack_is_connection_ready', '__return_true', 1000 );
		}

		$this->setup_jetpack_tier( $bronze_tier_plan_id, $bronze_tier_annual_plan_id, 10, 100 );
		$silver_tier_id = $this->setup_jetpack_tier( $silver_tier_plan_id, $silver_tier_annual_plan_id, 20, 200 );
		$this->setup_jetpack_tier( $gold_tier_plan_id, $gold_tier_annual_plan_id, 30, 300 );

		/**
		 * Setup a paid newsletter plan and post then verify a premium content customer cannot access a newsletter paid post
		 */
		$post_access_level       = 'paid_subscribers';
		$newsletter_paid_post_id = $this->setup_jetpack_paid_newsletters();
		update_post_meta( $newsletter_paid_post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, $post_access_level );

		$GLOBALS['post'] = get_post( $newsletter_paid_post_id );

		// No subscription
		$subscription_service = $this->set_returned_token(
			$this->get_payload( true, false, null, null, 0 )
		);
		$this->assertFalse( $subscription_service->visitor_can_view_content( Jetpack_Memberships::get_all_newsletter_plan_ids(), $post_access_level ) );

		// We now set the "middle" tier in price
		update_post_meta( $newsletter_paid_post_id, META_NAME_FOR_POST_TIER_ID_SETTINGS, $silver_tier_id );

		$this->assertFalse( $subscription_service->visitor_can_view_content( Jetpack_Memberships::get_all_newsletter_plan_ids(), $post_access_level ) );

		// Let's subscribe the user to the Bronze, monthly or annual
		$subscription_service = $this->set_returned_token(
			$this->get_payload( true, true, null, null, $bronze_tier_plan_id )
		);
		$this->assertFalse( $subscription_service->visitor_can_view_content( Jetpack_Memberships::get_all_newsletter_plan_ids(), $post_access_level ) );
		$subscription_service = $this->set_returned_token(
			$this->get_payload( true, true, null, null, $bronze_tier_annual_plan_id )
		);
		$this->assertFalse( $subscription_service->visitor_can_view_content( Jetpack_Memberships::get_all_newsletter_plan_ids(), $post_access_level ) );

		// Let subscribe to the silver, monthly and annual
		$subscription_service = $this->set_returned_token(
			$this->get_payload( true, true, null, null, $silver_tier_plan_id )
		);
		$this->assertTrue( $subscription_service->visitor_can_view_content( Jetpack_Memberships::get_all_newsletter_plan_ids(), $post_access_level ) );
		$subscription_service = $this->set_returned_token(
			$this->get_payload( true, true, null, null, $silver_tier_annual_plan_id )
		);
		$this->assertTrue( $subscription_service->visitor_can_view_content( Jetpack_Memberships::get_all_newsletter_plan_ids(), $post_access_level ) );

		// Let subscribe to the gold, monthly and annual
		$subscription_service = $this->set_returned_token(
			$this->get_payload( true, true, null, null, $gold_tier_plan_id )
		);
		$this->assertTrue( $subscription_service->visitor_can_view_content( Jetpack_Memberships::get_all_newsletter_plan_ids(), $post_access_level ) );
		$subscription_service = $this->set_returned_token(
			$this->get_payload( true, true, null, null, $gold_tier_annual_plan_id )
		);
		$this->assertTrue( $subscription_service->visitor_can_view_content( Jetpack_Memberships::get_all_newsletter_plan_ids(), $post_access_level ) );

		// Let's make sure date is taken into account (a fully-past day, since access
		// lasts through the end of the end_date day).
		$subscription_service = $this->set_returned_token(
			$this->get_payload( true, true, time() - 2 * DAY_IN_SECONDS, null, $gold_tier_annual_plan_id )
		);
		$this->assertFalse( $subscription_service->visitor_can_view_content( Jetpack_Memberships::get_all_newsletter_plan_ids(), $post_access_level ) );

		// This was removed because subscriptions in JWT_token does not provide the subscription status
		// See https://github.com/Automattic/jetpack/pull/32710/commits/7e874089416d4d0f6b27d03420055f4b55d3c1e2
		// Let's make sure inactive subscriptions do not count
		// $subscription_service = $this->set_returned_token(
		// $this->get_payload( true, true, null, 'inactive', $gold_tier_annual_plan_id )
		// );
		// $this->assertFalse( $subscription_service->visitor_can_view_content( Jetpack_Memberships::get_all_newsletter_plan_ids(), $post_access_level ) );

		// Let's make sure non-paid subscribers do not count
		$subscription_service = $this->set_returned_token(
			$this->get_payload( true, false, null, null, $gold_tier_annual_plan_id )
		);
		$this->assertFalse( $subscription_service->visitor_can_view_content( Jetpack_Memberships::get_all_newsletter_plan_ids(), $post_access_level ) );

		if ( defined( 'IS_ATOMIC' ) && IS_ATOMIC ) {
			// Removing filter.
			remove_filter( 'jetpack_is_connection_ready', '__return_true', 1000 );
		}
	}

	public function test_newsletter_tier_comp_bypasses_price_gate() {
		$bronze_tier_plan_id        = 1100;
		$bronze_tier_annual_plan_id = 2100;
		$silver_tier_plan_id        = 3100;
		$silver_tier_annual_plan_id = 5100;

		if ( defined( 'IS_ATOMIC' ) && IS_ATOMIC ) {
			add_filter( 'jetpack_is_connection_ready', '__return_true', 1000 );
		}

		$this->setup_jetpack_tier( $bronze_tier_plan_id, $bronze_tier_annual_plan_id, 10, 100 );
		$silver_tier_id = $this->setup_jetpack_tier( $silver_tier_plan_id, $silver_tier_annual_plan_id, 20, 200 );

		$post_access_level       = 'paid_subscribers';
		$newsletter_paid_post_id = $this->setup_jetpack_paid_newsletters();
		update_post_meta( $newsletter_paid_post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, $post_access_level );
		update_post_meta( $newsletter_paid_post_id, META_NAME_FOR_POST_TIER_ID_SETTINGS, $silver_tier_id );

		$GLOBALS['post'] = get_post( $newsletter_paid_post_id );

		// A bronze paid subscription is below the silver tier price - normally blocked.
		$subscription_service = $this->set_returned_token(
			$this->get_payload( true, true, null, null, $bronze_tier_plan_id )
		);
		$this->assertFalse( $subscription_service->visitor_can_view_content( Jetpack_Memberships::get_all_newsletter_plan_ids(), $post_access_level ) );

		// Same bronze plan but flagged as a comp - should bypass the tier price gate.
		$subscription_service = $this->set_returned_token(
			$this->get_payload( true, true, null, null, $bronze_tier_plan_id, true )
		);
		$this->assertTrue( $subscription_service->visitor_can_view_content( Jetpack_Memberships::get_all_newsletter_plan_ids(), $post_access_level ) );

		// Expired comp should NOT bypass the tier gate (a fully-past day, since access
		// lasts through the end of the end_date day).
		$subscription_service = $this->set_returned_token(
			$this->get_payload( true, true, time() - 2 * DAY_IN_SECONDS, null, $bronze_tier_plan_id, true )
		);
		$this->assertFalse( $subscription_service->visitor_can_view_content( Jetpack_Memberships::get_all_newsletter_plan_ids(), $post_access_level ) );

		// Comp for a product_id with no matching plan on this site should NOT bypass the tier gate.
		$unknown_product_id   = 9999;
		$subscription_service = $this->set_returned_token(
			$this->get_payload( true, true, null, null, $unknown_product_id, true )
		);
		$this->assertFalse( $subscription_service->visitor_can_view_content( Jetpack_Memberships::get_all_newsletter_plan_ids(), $post_access_level ) );

		if ( defined( 'IS_ATOMIC' ) && IS_ATOMIC ) {
			remove_filter( 'jetpack_is_connection_ready', '__return_true', 1000 );
		}
	}

	/**
	 * Collect the `load-jetpack_page_*` hooks currently registered, one per page.
	 *
	 * Admin_Menu::add_menu() defers add_submenu_page() to admin_menu but registers this
	 * action synchronously, so it is the only trace a direct call leaves behind. It adds
	 * a `-network` variant per page too, which is dropped here so one page counts once.
	 *
	 * @return array List of hook names.
	 */
	private function get_jetpack_page_load_hooks() {
		return array_values(
			array_filter(
				array_keys( $GLOBALS['wp_filter'] ),
				static function ( $hook ) {
					return str_starts_with( $hook, 'load-jetpack_page_' ) && ! str_ends_with( $hook, '-network' );
				}
			)
		);
	}

	/**
	 * Put the site in the state the legacy Calypso shortcut requires: online, with a
	 * connected user, and not a WordPress.com platform.
	 */
	private function set_up_connected_self_hosted_site() {
		wp_set_current_user( $this->admin_user_id );
		Jetpack_Options::update_option( 'id', 12345 );
		Jetpack_Options::update_option( 'master_user', $this->admin_user_id );
		Jetpack_Options::update_option( 'user_tokens', array( $this->admin_user_id => "dummy.usertoken.{$this->admin_user_id}" ) );

		add_filter( 'jetpack_offline_mode', '__return_false', 99 );
		\Automattic\Jetpack\Status\Cache::clear();
	}

	/**
	 * The modernization filter defaults on, so the unified Newsletter page owns the
	 * Subscribers tab and add_subscribers_menu() registers no page at all.
	 */
	public function test_subscribers_menu_registers_nothing_when_modernization_filter_on() {
		$this->set_up_connected_self_hosted_site();

		$before = $this->get_jetpack_page_load_hooks();
		Jetpack_Subscriptions::init()->add_subscribers_menu();

		$this->assertSame(
			$before,
			$this->get_jetpack_page_load_hooks(),
			'No Subscribers page should be registered while the Newsletter modernization filter is on.'
		);
	}

	/**
	 * Witness for the assertion above: with the modernization filter off the same call
	 * does register the legacy Calypso shortcut, so its absence there is the filter
	 * taking effect rather than a harness that registers nothing either way.
	 */
	public function test_subscribers_menu_registers_legacy_link_when_modernization_filter_off() {
		$this->set_up_connected_self_hosted_site();
		add_filter( 'rsm_jetpack_ui_modernization_newsletter', '__return_false' );
		// The Calypso shortcut sits below a second gate that also defaults on.
		add_filter( 'jetpack_wp_admin_subscriber_management_enabled', '__return_false' );

		$before = $this->get_jetpack_page_load_hooks();
		Jetpack_Subscriptions::init()->add_subscribers_menu();
		$new = array_values( array_diff( $this->get_jetpack_page_load_hooks(), $before ) );

		$this->assertCount( 1, $new, 'The legacy Calypso Subscribers shortcut should be registered.' );
		$this->assertStringContainsString( 'jetpack-menu-jetpack-manage-subscribers', $new[0] );
	}

	/**
	 * Serve the site over https, connected, as a production site, so the silent check can run.
	 */
	private function set_up_silent_check_site() {
		$this->set_up_connected_self_hosted_site();
		add_filter( 'jetpack_is_development_site', '__return_false', 99 );
		add_filter(
			'home_url',
			function ( $url ) {
				return set_url_scheme( $url, 'https' );
			},
			99
		);
	}

	/**
	 * Capture what a printer function prints.
	 *
	 * @param callable $printer Function that prints.
	 * @return string
	 */
	private function capture( $printer ) {
		ob_start();
		$printer();
		return (string) ob_get_clean();
	}

	/**
	 * A connected https site gets the script, pointed at its own site ID and silent auth route.
	 */
	public function test_silent_subscriber_check_prints_for_connected_https_site() {
		$this->set_up_silent_check_site();

		$output = $this->capture( 'Automattic\Jetpack\Extensions\Subscriptions\print_silent_subscriber_check' );

		$this->assertStringContainsString( '<script', $output );
		$this->assertMatchesRegularExpression( '#"jwtBase":"https://subscribe\.wordpress\.com/memberships/jwt/\?site_id=12345[^"]*silent=1"#', $output );
		$this->assertMatchesRegularExpression( '#"authBase":"https://example\.org/[^"]*subscribers(/|%2F)auth[^"]*silent=1"#', $output );
		$this->assertStringContainsString( '"pauseCookie":"' . Abstract_Token_Subscription_Service::SILENT_SUBSCRIBER_CHECK_COOKIE . '"', $output );
	}

	/**
	 * A WordPress.com Simple site on a custom domain gets the script, pointed at its blog ID with no Jetpack auth hop.
	 */
	public function test_silent_subscriber_check_prints_for_simple_site_on_custom_domain() {
		$this->set_up_silent_check_site();
		Constants::set_constant( 'IS_WPCOM', true );

		$output = $this->capture( 'Automattic\Jetpack\Extensions\Subscriptions\print_silent_subscriber_check' );

		$this->assertMatchesRegularExpression( '#"jwtBase":"https://subscribe\.wordpress\.com/memberships/jwt/\?site_id=' . get_current_blog_id() . '[^"]*silent=1"#', $output );
		$this->assertStringContainsString( '"authBase":""', $output );
	}

	/**
	 * Each row puts the site or request in a state where the check must print nothing.
	 *
	 * @return array[]
	 */
	public static function silent_subscriber_check_skip_provider() {
		return array(
			'plain http site'                        => array(
				function () {
					add_filter(
						'home_url',
						function ( $url ) {
							return set_url_scheme( $url, 'http' );
						},
						100
					);
				},
			),
			'development site'                       => array(
				function () {
					add_filter( 'jetpack_is_development_site', '__return_true', 100 );
				},
			),
			'offline site'                           => array(
				function () {
					add_filter( 'jetpack_offline_mode', '__return_true', 100 );
				},
			),
			'safe mode'                              => array(
				function () {
					add_filter( 'jetpack_is_in_safe_mode', '__return_true', 100 );
				},
			),
			'unconnected site'                       => array(
				function () {
					Jetpack_Options::delete_option( 'id' );
				},
			),
			'filter off'                             => array(
				function () {
					add_filter( 'jetpack_subscriptions_silent_subscriber_check', '__return_false' );
				},
			),
			'return from a check'                    => array(
				function () {
					$_GET['jp_sub_check'] = '1';
				},
			),
			'Simple site on a wordpress.com address' => array(
				function () {
					Constants::set_constant( 'IS_WPCOM', true );
					add_filter(
						'home_url',
						function () {
							return 'https://example.wordpress.com/';
						},
						100
					);
				},
			),
		);
	}

	/**
	 * @dataProvider silent_subscriber_check_skip_provider
	 *
	 * @param callable $make_ineligible Puts the site or request in a state the check must skip.
	 */
	#[DataProvider( 'silent_subscriber_check_skip_provider' )]
	public function test_silent_subscriber_check_skips_ineligible_site( $make_ineligible ) {
		$this->set_up_silent_check_site();
		$make_ineligible();
		\Automattic\Jetpack\Status\Cache::clear();

		$this->assertSame( '', $this->capture( 'Automattic\Jetpack\Extensions\Subscriptions\print_silent_subscriber_check' ) );
	}

	/**
	 * The cleanup script prints only on the way back from a check, so other pages keep their query string.
	 */
	public function test_silent_subscriber_check_cleanup_prints_only_with_marker() {
		$printer = 'Automattic\Jetpack\Extensions\Subscriptions\print_silent_subscriber_check_cleanup';

		$this->assertSame( '', $this->capture( $printer ) );

		$_GET['jp_sub_check'] = '1';
		$this->assertStringContainsString( 'history.replaceState', $this->capture( $printer ) );
	}

	/**
	 * Logging out clears the subscriber token and pauses the silent check, so it can't sign them straight back in.
	 */
	public function test_subscriber_logout_pauses_silent_subscriber_check() {
		$token_cookie             = Jetpack_Token_Subscription_Service::JWT_AUTH_TOKEN_COOKIE_NAME;
		$pause_cookie             = Jetpack_Token_Subscription_Service::SILENT_SUBSCRIBER_CHECK_COOKIE;
		$_COOKIE[ $token_cookie ] = 'token';
		unset( $_COOKIE[ $pause_cookie ] );

		Jetpack_Memberships::get_instance()->subscriber_logout();
		$paused = $_COOKIE[ $pause_cookie ] ?? null;
		unset( $_COOKIE[ $pause_cookie ] );

		$this->assertArrayNotHasKey( $token_cookie, $_COOKIE );
		$this->assertSame( '1', $paused );
	}

	/**
	 * The paywall queues the check for a logged-out visitor, and not for someone it already recognizes.
	 */
	public function test_paywall_queues_silent_subscriber_check_only_for_unrecognized_visitor() {
		$printer = 'Automattic\Jetpack\Extensions\Subscriptions\print_silent_subscriber_check';
		remove_action( 'wp_footer', $printer );

		wp_set_current_user( $this->admin_user_id );
		\Automattic\Jetpack\Extensions\Subscriptions\get_paywall_blocks();
		$queued_for_admin = has_action( 'wp_footer', $printer );

		wp_set_current_user( 0 );
		\Automattic\Jetpack\Extensions\Subscriptions\get_paywall_blocks();
		$queued_for_visitor = has_action( 'wp_footer', $printer );
		remove_action( 'wp_footer', $printer );

		$this->assertFalse( $queued_for_admin );
		$this->assertNotFalse( $queued_for_visitor );
	}

	public static function comment_subscription_post_status_provider() {
		return array(
			'publish'                 => array( array( 'post_status' => 'publish' ), true ),
			'draft'                   => array( array( 'post_status' => 'draft' ), false ),
			'future'                  => array(
				array(
					'post_status' => 'future',
					'post_date'   => '2099-01-01 00:00:00',
				),
				false,
			),
			'private'                 => array( array( 'post_status' => 'private' ), false ),
			'attachment of a publish' => array( array( 'post_status' => 'publish' ), true, true ),
			'attachment of a draft'   => array( array( 'post_status' => 'draft' ), false, true ),
		);
	}

	/**
	 * @dataProvider comment_subscription_post_status_provider
	 */
	#[DataProvider( 'comment_subscription_post_status_provider' )]
	public function test_subscribe_to_post_comments_only_queues_publicly_viewable_posts( $post_args, $should_queue, $via_attachment = false ) {
		$post_id = self::factory()->post->create( $post_args );
		if ( $via_attachment ) {
			// Carousel comments land on attachments, whose 'inherit' status follows the parent post.
			$post_id = self::factory()->attachment->create_object( 'image.jpg', $post_id, array( 'post_mime_type' => 'image/jpeg' ) );
		}

		$result = Jetpack_Subscriptions::init()->subscribe( 'reader@example.com', array( $post_id ) );

		$this->assertSame( $should_queue, ! is_wp_error( $result ) );
		$this->assertSame( $should_queue, ! empty( XMLRPC_Async_Call::$clients ) );
	}

	/**
	 * @return array
	 */
	public static function author_paywall_preview_role_provider() {
		return array(
			'administrator without bypass sees paywall preview' => array( 'administrator', false, false, true, true, false ),
			'administrator with bypass reads full post'  => array( 'administrator', false, true, false, false, true ),
			'post author without bypass sees paywall preview' => array( 'author', true, false, true, true, false ),
			'post author with bypass reads full post'    => array( 'author', true, true, false, false, true ),
			'other author with bypass param stays gated' => array( 'author', false, true, true, false, false ),
			'contributor on published post with bypass stays gated' => array( 'contributor', true, true, true, false, false ),
			'logged-out visitor with bypass param stays gated' => array( 'logged_out', false, true, true, false, false ),
		);
	}

	/**
	 * Authors and admins preview the paywall with a click-to-bypass link, while non-privileged visitors stay gated even with the query parameter.
	 *
	 * @param string $role             Role of the visiting user, or 'logged_out'.
	 * @param bool   $is_post_author   Whether the visiting user authored the post.
	 * @param bool   $request_bypass   Whether the bypass query parameter is set.
	 * @param bool   $expect_paywall   Whether the paywall block should render.
	 * @param bool   $expect_notice    Whether the author bypass notice should render.
	 * @param bool   $expect_full_body Whether the gated body should render.
	 * @dataProvider author_paywall_preview_role_provider
	 */
	#[DataProvider( 'author_paywall_preview_role_provider' )]
	public function test_author_paywall_preview_and_bypass_by_role( $role, $is_post_author, $request_bypass, $expect_paywall, $expect_notice, $expect_full_body ) {
		$visitor_id = 'logged_out' === $role ? 0 : self::factory()->user->create( array( 'role' => $role ) );
		$author_id  = $is_post_author && $visitor_id ? $visitor_id : $this->admin_user_id;

		$plan_id = self::factory()->post->create( array( 'post_type' => Jetpack_Memberships::$post_type_plan ) );
		update_post_meta( $plan_id, 'jetpack_memberships_type', Jetpack_Memberships::$type_tier );
		update_post_meta( $plan_id, 'jetpack_memberships_product_id', $this->product_id );
		Jetpack_Options::update_option( 'id', 12345 );
		add_filter( 'jetpack_memberships_has_connected_account', '__return_true' );

		$post_id = self::factory()->post->create(
			array(
				'post_author'  => $author_id,
				'post_status'  => 'publish',
				'post_content' => self::PAYWALL_POST_CONTENT,
			)
		);
		update_post_meta( $post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS );
		Jetpack_Memberships::clear_cache();
		Jetpack_Memberships::clear_post_access_level_cache();

		wp_set_current_user( $visitor_id );
		$url = get_permalink( $post_id );
		if ( $request_bypass ) {
			$url = add_query_arg( 'jetpack_paywall_bypass', '1', $url );
		}

		$printer = 'Automattic\Jetpack\Extensions\Subscriptions\print_silent_subscriber_check';
		remove_action( 'wp_footer', $printer );

		$content = '';
		$queued  = false;
		try {
			$this->go_to( $url );
			the_post();
			$content = \Automattic\Jetpack\Extensions\Subscriptions\add_paywall( get_post( $post_id )->post_content );
			$queued  = has_action( 'wp_footer', $printer );
		} finally {
			remove_action( 'wp_footer', $printer );
			remove_filter( 'jetpack_memberships_has_connected_account', '__return_true' );
		}

		$this->assertStringContainsString( 'Free part', $content );
		if ( $expect_full_body ) {
			$this->assertStringContainsString( 'Subscriber part', $content );
		} else {
			$this->assertStringNotContainsString( 'Subscriber part', $content );
		}

		if ( $expect_paywall ) {
			$this->assertStringContainsString( 'jetpack-subscribe-paywall', $content );
		} else {
			$this->assertStringNotContainsString( 'jetpack-subscribe-paywall', $content );
		}

		if ( $expect_notice ) {
			$this->assertStringContainsString( 'jetpack_paywall_bypass=1', $content );
			$this->assertStringContainsString( 'Continue reading', $content );
			$this->assertStringContainsString( 'Subscribe to continue reading', $content );
			$this->assertStringNotContainsString( 'Upgrade to continue reading', $content );
			$this->assertFalse( $queued, 'Author paywall preview must not queue the silent subscriber redirect.' );
		} else {
			$this->assertStringNotContainsString( 'jetpack_paywall_bypass=1', $content );
			$this->assertStringNotContainsString( 'jetpack-subscribe-paywall__author-bypass', $content );
		}
	}

	/**
	 * Extract the first author paywall bypass href from rendered HTML, or empty string if absent.
	 *
	 * @param string $html Rendered HTML.
	 * @return string
	 */
	private function extract_author_paywall_bypass_href( $html ) {
		$processor = new WP_HTML_Tag_Processor( $html );
		while ( $processor->next_tag( 'A' ) ) {
			$candidate = (string) $processor->get_attribute( 'href' );
			if ( str_contains( $candidate, 'jetpack_paywall_bypass=1' ) ) {
				return $candidate;
			}
		}
		return '';
	}

	/**
	 * A whole-post gated post without a Paywall block previews with the bypass link for an author.
	 */
	public function test_whole_post_gated_post_previews_paywall_for_author() {
		$post_id = self::factory()->post->create(
			array(
				'post_author'  => $this->admin_user_id,
				'post_content' => "<!-- wp:paragraph -->\n<p>Secret whole post</p>\n<!-- /wp:paragraph -->",
			)
		);
		update_post_meta( $post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_SUBSCRIBERS );
		Jetpack_Memberships::clear_cache();
		Jetpack_Memberships::clear_post_access_level_cache();

		wp_set_current_user( $this->admin_user_id );
		$this->go_to( get_permalink( $post_id ) );
		the_post();
		$preview = \Automattic\Jetpack\Extensions\Subscriptions\add_paywall( get_post( $post_id )->post_content );

		$this->assertStringNotContainsString( 'Secret whole post', $preview );
		$this->assertStringContainsString( 'jetpack_paywall_bypass=1', $preview );
		$this->assertStringContainsString( 'Continue reading', $preview );
	}

	/**
	 * @return array
	 */
	public static function ungated_access_level_provider() {
		return array(
			'everybody access level' => array( Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_EVERYBODY ),
			'unknown legacy value'   => array( 'legacy_unknown_level' ),
		);
	}

	/**
	 * Public and legacy unknown access levels render directly for an admin without showing a paywall preview.
	 *
	 * @param string $access_level Stored newsletter access level.
	 * @dataProvider ungated_access_level_provider
	 */
	#[DataProvider( 'ungated_access_level_provider' )]
	public function test_ungated_and_unknown_access_posts_skip_author_paywall_preview( $access_level ) {
		$post_id = self::factory()->post->create(
			array(
				'post_author'  => $this->admin_user_id,
				'post_content' => "<!-- wp:paragraph -->\n<p>Public body</p>\n<!-- /wp:paragraph -->",
			)
		);
		update_post_meta( $post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, $access_level );
		Jetpack_Memberships::clear_cache();
		Jetpack_Memberships::clear_post_access_level_cache();

		wp_set_current_user( $this->admin_user_id );
		$this->go_to( get_permalink( $post_id ) );
		the_post();
		$content = \Automattic\Jetpack\Extensions\Subscriptions\add_paywall( get_post( $post_id )->post_content );

		$this->assertStringContainsString( 'Public body', $content );
		$this->assertStringNotContainsString( 'jetpack-subscribe-paywall', $content );
	}

	/**
	 * An active non-editor subscriber reads a gated post through add_paywall() without seeing a paywall preview.
	 */
	public function test_active_non_editor_subscriber_reads_gated_post_without_paywall_preview() {
		$post_id = self::factory()->post->create(
			array(
				'post_author'  => $this->admin_user_id,
				'post_content' => "<!-- wp:paragraph -->\n<p>Subscriber body</p>\n<!-- /wp:paragraph -->",
			)
		);
		update_post_meta( $post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_SUBSCRIBERS );
		Jetpack_Memberships::clear_cache();
		Jetpack_Memberships::clear_post_access_level_cache();

		wp_set_current_user( $this->regular_subscriber_id );
		$service_filter = static function () {
			return new Test_Jetpack_Token_Subscription_Service();
		};
		add_filter( \Automattic\Jetpack\Extensions\Premium_Content\PAYWALL_FILTER, $service_filter, 20 );

		$content = '';
		try {
			$this->go_to( get_permalink( $post_id ) );
			the_post();
			$this->set_returned_token(
				array(
					'blog_sub'      => 'active',
					'subscriptions' => array(),
				)
			);
			$content = \Automattic\Jetpack\Extensions\Subscriptions\add_paywall( get_post( $post_id )->post_content );
		} finally {
			remove_filter( \Automattic\Jetpack\Extensions\Premium_Content\PAYWALL_FILTER, $service_filter, 20 );
		}

		$this->assertStringContainsString( 'Subscriber body', $content );
		$this->assertStringNotContainsString( 'jetpack-subscribe-paywall', $content );
	}

	/**
	 * A subscribed author previewing a paywall sees the visitor subscribe form rather than a "✓ Subscribed" link.
	 */
	public function test_author_paywall_preview_renders_subscribe_form_when_author_is_subscribed() {
		Jetpack_Options::update_option( 'active_modules', array( 'subscriptions' ) );
		Jetpack_Options::update_option( 'id', 12345 );
		register_subscription_block();

		$post_id = self::factory()->post->create(
			array(
				'post_author'  => $this->admin_user_id,
				'post_content' => self::PAYWALL_POST_CONTENT,
			)
		);
		update_post_meta( $post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_SUBSCRIBERS );
		Jetpack_Memberships::clear_cache();
		Jetpack_Memberships::clear_post_access_level_cache();

		wp_set_current_user( $this->admin_user_id );
		$service_filter = static function () {
			return new Test_Jetpack_Token_Subscription_Service();
		};
		add_filter( \Automattic\Jetpack\Extensions\Premium_Content\PAYWALL_FILTER, $service_filter, 20 );

		$html = '';
		try {
			$this->go_to( get_permalink( $post_id ) );
			the_post();
			$this->set_returned_token(
				array(
					'blog_sub'      => 'active',
					'subscriptions' => array(),
				)
			);
			$markup = \Automattic\Jetpack\Extensions\Subscriptions\add_paywall( get_post( $post_id )->post_content );
			$html   = do_blocks( $markup );
		} finally {
			remove_filter( \Automattic\Jetpack\Extensions\Premium_Content\PAYWALL_FILTER, $service_filter, 20 );
		}

		$this->assertStringContainsString( '<form', $html );
		$this->assertStringContainsString( 'name="jetpack_subscriptions_widget"', $html );
		$this->assertStringNotContainsString( '✓ Subscribed', $html );
		$this->assertStringNotContainsString( 'test-admin@example.com', $html );
		$this->assertStringContainsString( 'jetpack_paywall_bypass=1', $html );
	}

	/**
	 * Previewing unsaved edits preserves preview_id and a valid preview_nonce on the author bypass link.
	 */
	public function test_author_paywall_preview_preserves_autosave_preview_params() {
		$post_id = self::factory()->post->create(
			array(
				'post_author'  => $this->admin_user_id,
				'post_status'  => 'publish',
				'post_content' => self::PAYWALL_POST_CONTENT,
			)
		);
		Jetpack_Memberships::clear_cache();
		Jetpack_Memberships::clear_post_access_level_cache();

		wp_set_current_user( $this->admin_user_id );
		$preview_url = add_query_arg(
			array(
				'preview'       => 'true',
				'preview_id'    => $post_id,
				'preview_nonce' => wp_create_nonce( 'post_preview_' . $post_id ),
			),
			get_permalink( $post_id )
		);
		$this->go_to( $preview_url );
		the_post();

		$content = \Automattic\Jetpack\Extensions\Subscriptions\add_paywall( get_post( $post_id )->post_content );
		$href    = $this->extract_author_paywall_bypass_href( $content );

		$this->assertNotSame( '', $href );
		$query = array();
		parse_str( (string) wp_parse_url( $href, PHP_URL_QUERY ), $query );
		$this->assertSame( 'true', $query['preview'] ?? null );
		$this->assertSame( (string) $post_id, $query['preview_id'] ?? null );
		$this->assertSame( '1', $query['jetpack_paywall_bypass'] ?? null );
		$this->assertNotFalse( wp_verify_nonce( $query['preview_nonce'] ?? '', 'post_preview_' . $post_id ) );
	}

	/**
	 * REST API requests keep full content for editors instead of returning the author paywall preview.
	 */
	public function test_author_paywall_preview_skips_rest_requests() {
		$post_id = self::factory()->post->create(
			array(
				'post_author'  => $this->admin_user_id,
				'post_content' => self::PAYWALL_POST_CONTENT,
			)
		);
		Jetpack_Memberships::clear_cache();
		Jetpack_Memberships::clear_post_access_level_cache();

		wp_set_current_user( $this->admin_user_id );
		$this->go_to( get_permalink( $post_id ) );
		the_post();

		$rest_content = '';
		Constants::set_constant( 'REST_REQUEST', true );
		try {
			$rest_content = \Automattic\Jetpack\Extensions\Subscriptions\add_paywall( get_post( $post_id )->post_content );
		} finally {
			Constants::clear_single_constant( 'REST_REQUEST' );
		}

		$this->assertStringContainsString( 'Subscriber part', $rest_content );
		$this->assertStringNotContainsString( 'jetpack-subscribe-paywall', $rest_content );
	}

	/**
	 * ActivityPub renders stay gated and omit the bypass notice even when an editor passes the bypass parameter.
	 */
	public function test_activitypub_stays_gated_even_with_author_bypass_param() {
		require_once JETPACK__PLUGIN_DIR . 'tests/php/3rd-party/fixtures/Activitypub/functions.php';

		$post_id = self::factory()->post->create(
			array(
				'post_author'  => $this->admin_user_id,
				'post_content' => self::PAYWALL_POST_CONTENT,
			)
		);
		Jetpack_Memberships::clear_cache();
		Jetpack_Memberships::clear_post_access_level_cache();

		wp_set_current_user( $this->admin_user_id );
		$this->go_to( add_query_arg( 'jetpack_paywall_bypass', '1', get_permalink( $post_id ) ) );
		the_post();

		$ap_content = '';
		add_filter( 'activitypub_is_activitypub_request', '__return_true' );
		try {
			$ap_content = \Automattic\Jetpack\Extensions\Subscriptions\add_paywall( get_post( $post_id )->post_content );
		} finally {
			remove_filter( 'activitypub_is_activitypub_request', '__return_true' );
		}

		$this->assertStringNotContainsString( 'Subscriber part', $ap_content );
		$this->assertStringContainsString( 'jetpack-subscribe-paywall', $ap_content );
		$this->assertStringNotContainsString( 'jetpack_paywall_bypass=1', $ap_content );
	}

	/**
	 * @return array
	 */
	public static function paginated_author_paywall_provider() {
		return array(
			'preview preserves page=2 in bypass link' => array( false ),
			'bypass unlocks page 2 content'           => array( true ),
		);
	}

	/**
	 * Paginated posts preserve the current page number on the author bypass link and unlock that page on bypass.
	 *
	 * @param bool $request_bypass Whether the bypass query parameter is set.
	 * @dataProvider paginated_author_paywall_provider
	 */
	#[DataProvider( 'paginated_author_paywall_provider' )]
	public function test_paginated_post_author_paywall_preview( $request_bypass ) {
		$post_id = self::factory()->post->create(
			array(
				'post_author'  => $this->admin_user_id,
				'post_content' => "<!-- wp:paragraph -->\n<p>Page one teaser</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:jetpack/paywall /-->\n\n<!-- wp:nextpage -->\n<!--nextpage-->\n<!-- /wp:nextpage -->\n\n<!-- wp:paragraph -->\n<p>Page two gated</p>\n<!-- /wp:paragraph -->",
			)
		);
		Jetpack_Memberships::clear_cache();
		Jetpack_Memberships::clear_post_access_level_cache();

		wp_set_current_user( $this->admin_user_id );
		$query_args = array( 'page' => 2 );
		if ( $request_bypass ) {
			$query_args['jetpack_paywall_bypass'] = '1';
		}
		$this->go_to( add_query_arg( $query_args, get_permalink( $post_id ) ) );
		the_post();
		$content = \Automattic\Jetpack\Extensions\Subscriptions\add_paywall( get_the_content() );

		if ( $request_bypass ) {
			$this->assertStringContainsString( 'Page two gated', $content );
			$this->assertStringNotContainsString( 'jetpack-subscribe-paywall', $content );
		} else {
			$this->assertStringNotContainsString( 'Page two gated', $content );
			$href  = $this->extract_author_paywall_bypass_href( $content );
			$query = array();
			parse_str( (string) wp_parse_url( $href, PHP_URL_QUERY ), $query );
			$this->assertSame( '2', $query['page'] ?? null );
			$this->assertSame( '1', $query['jetpack_paywall_bypass'] ?? null );
		}
	}

	/**
	 * @return array
	 */
	public static function custom_paywall_author_bypass_provider() {
		return array(
			'editor sees custom paywall plus bypass link' => array( true ),
			'logged-out visitor sees custom paywall only' => array( false ),
		);
	}

	/**
	 * Custom paywalls via jetpack_custom_paywall_blocks append the author bypass notice for editors only.
	 *
	 * @param bool $as_editor Whether the viewer is an administrator.
	 * @dataProvider custom_paywall_author_bypass_provider
	 */
	#[DataProvider( 'custom_paywall_author_bypass_provider' )]
	public function test_custom_paywall_filter_appends_author_bypass_only_for_editors( $as_editor ) {
		$post_id = self::factory()->post->create(
			array(
				'post_author'  => $this->admin_user_id,
				'post_content' => self::PAYWALL_POST_CONTENT,
			)
		);
		Jetpack_Memberships::clear_cache();
		Jetpack_Memberships::clear_post_access_level_cache();

		$custom_filter = static function () {
			return '<div class="custom-paywall">Custom gate</div>';
		};
		add_filter( 'jetpack_custom_paywall_blocks', $custom_filter );

		$content = '';
		try {
			wp_set_current_user( $as_editor ? $this->admin_user_id : 0 );
			$this->go_to( get_permalink( $post_id ) );
			the_post();
			$content = \Automattic\Jetpack\Extensions\Subscriptions\add_paywall( get_post( $post_id )->post_content );
		} finally {
			remove_filter( 'jetpack_custom_paywall_blocks', $custom_filter );
		}

		$this->assertStringContainsString( 'Custom gate', $content );
		if ( $as_editor ) {
			$this->assertStringContainsString( 'jetpack_paywall_bypass=1', $content );
			$this->assertStringContainsString( 'Continue reading', $content );
		} else {
			$this->assertStringNotContainsString( 'jetpack_paywall_bypass=1', $content );
		}
	}

	/**
	 * @return array
	 */
	public static function author_paywall_cache_guard_provider() {
		return array(
			'logged-out visitor on gated post' => array( false, true, false, false ),
			'author on public post'            => array( true, false, false, false ),
			'author on gated post preview'     => array( true, true, false, true ),
			'author on gated post with bypass' => array( true, true, true, true ),
		);
	}

	/**
	 * The template_redirect cache guard disables caching only for editors viewing a gated post.
	 *
	 * @param bool $as_author      Whether the viewer is the post author.
	 * @param bool $is_gated_post  Whether the post is paywalled.
	 * @param bool $request_bypass Whether the bypass query parameter is set.
	 * @param bool $expected       Whether caching should be disabled.
	 * @dataProvider author_paywall_cache_guard_provider
	 */
	#[DataProvider( 'author_paywall_cache_guard_provider' )]
	public function test_author_paywall_cache_guard_runs_only_for_editors_on_gated_posts( $as_author, $is_gated_post, $request_bypass, $expected ) {
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_id   = self::factory()->post->create(
			array(
				'post_author'  => $author_id,
				'post_content' => $is_gated_post ? self::PAYWALL_POST_CONTENT : "<!-- wp:paragraph -->\n<p>Public</p>\n<!-- /wp:paragraph -->",
			)
		);
		Jetpack_Memberships::clear_cache();
		Jetpack_Memberships::clear_post_access_level_cache();

		wp_set_current_user( $as_author ? $author_id : 0 );
		$url = get_permalink( $post_id );
		if ( $request_bypass ) {
			$url = add_query_arg( 'jetpack_paywall_bypass', '1', $url );
		}
		$this->go_to( $url );

		$this->assertSame( $expected, \Automattic\Jetpack\Extensions\Subscriptions\maybe_prevent_caching_author_paywall_view() );
	}

	/**
	 * @return array
	 */
	public static function post_end_subscribe_block_author_preview_provider() {
		return array(
			'omitted during author paywall preview' => array( false, false ),
			'restored after author bypass'          => array( true, true ),
		);
	}

	/**
	 * The automatic post-end Subscribe block is suppressed during author paywall preview and restored on bypass.
	 *
	 * @param bool $request_bypass   Whether the bypass query parameter is set.
	 * @param bool $expect_post_end  Whether the post-end Subscribe block should be appended.
	 * @dataProvider post_end_subscribe_block_author_preview_provider
	 */
	#[DataProvider( 'post_end_subscribe_block_author_preview_provider' )]
	public function test_post_end_subscribe_block_hidden_during_author_paywall_preview( $request_bypass, $expect_post_end ) {
		$post_id = self::factory()->post->create(
			array(
				'post_author'  => $this->admin_user_id,
				'post_content' => self::PAYWALL_POST_CONTENT,
			)
		);
		Jetpack_Memberships::clear_cache();
		Jetpack_Memberships::clear_post_access_level_cache();

		$site = new class() extends \Automattic\Jetpack\Extensions\Subscriptions\Jetpack_Subscription_Site {
			public function can_view_post() {
				return $this->user_can_view_post();
			}
		};

		wp_set_current_user( $this->admin_user_id );
		$url = get_permalink( $post_id );
		if ( $request_bypass ) {
			$url = add_query_arg( 'jetpack_paywall_bypass', '1', $url );
		}
		$this->go_to( $url );
		the_post();

		$this->assertSame( $expect_post_end, $site->can_view_post() );
	}
}
