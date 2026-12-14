<?php
/**
 * Tests for the post-level newsletter access meta (`_jetpack_newsletter_access`),
 * covering NL-715: corrupt (non-string) values must not reach the strict
 * string-typed access checks and fatal the render.
 *
 * Two layers are exercised:
 *  - Read side: Jetpack_Memberships::get_post_access_level() coerces any
 *    non-string stored value to the "everybody" default.
 *  - Write side: the register_post_meta() sanitize_callback coerces a non-string
 *    write to '' so the corrupt value can't be persisted via sanitize_meta()
 *    write paths in the first place.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Extensions\Premium_Content\Subscription_Service\Abstract_Token_Subscription_Service;
use Automattic\Jetpack\Extensions\Premium_Content\Subscription_Service\Jetpack_Token_Subscription_Service;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;
use function Automattic\Jetpack\Extensions\Subscriptions\register_block as register_subscription_block;
use const Automattic\Jetpack\Extensions\Subscriptions\META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS;

require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/premium-content/_inc/subscription-service/include.php';
require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';
require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/subscriptions/subscriptions.php';

/**
 * @covers Jetpack_Memberships
 * @covers ::Automattic\Jetpack\Extensions\Subscriptions\reject_unknown_access_level
 * @covers ::Automattic\Jetpack\Extensions\Subscriptions\hide_footnotes_from_rest
 */
#[CoversClass( Jetpack_Memberships::class )]
#[CoversFunction( 'Automattic\\Jetpack\\Extensions\\Subscriptions\\reject_unknown_access_level' )]
#[CoversFunction( 'Automattic\\Jetpack\\Extensions\\Subscriptions\\hide_footnotes_from_rest' )]
class Jetpack_Subscriptions_Access_Level_Meta_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Reset the static access-level cache between tests so a value cached under a
	 * blog/post key in one test cannot leak into another.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		Jetpack_Memberships::clear_post_access_level_cache();
	}

	public function test_reader_access_is_separate_for_matching_post_ids_on_two_sites() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs multisite.' );
		}

		$public = get_current_blog_id();
		$locked = self::factory()->blog->create();
		$user   = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$post   = self::factory()->post->create( array( 'import_id' => 93001 ) );
		switch_to_blog( $locked );
		try {
			$this->assertSame( $post, self::factory()->post->create( array( 'import_id' => $post ) ) );
			update_post_meta( $post, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_SUBSCRIBERS );
		} finally {
			restore_current_blog();
		}

		wp_set_current_user( $user );
		$service = $this->createStub( Jetpack_Token_Subscription_Service::class );
		$service->method( 'visitor_can_view_content' )->willReturnCallback( static fn() => get_current_blog_id() === $public );
		$service->method( 'visitor_has_subscription_access' )->willReturn( false );
		add_filter( 'earn_premium_content_subscription_service', static fn() => $service, 20 );

		foreach ( array( array( $public, $locked ), array( $locked, $public ) ) as $sites ) {
			Jetpack_Memberships::clear_cache( $user );
			foreach ( $sites as $site ) {
				switch_to_blog( $site );
				try {
					$this->assertSame( $public === $site, Jetpack_Memberships::user_can_view_post( $post ) );
					$this->assertSame( $public === $site, Jetpack_Memberships::user_has_subscription_access( $post ) );
					$this->assertSame( $public === $site, Jetpack_Memberships::user_is_paid_subscriber( array( 7 ) ) );
				} finally {
					restore_current_blog();
				}
			}
		}
	}

	/**
	 * Writes a raw value straight into the postmeta table, bypassing
	 * update_post_meta()'s sanitization, to faithfully reproduce the corrupt rows
	 * that non-REST write paths persisted in production (e.g. a:1:{i:0;s:0:"";}).
	 *
	 * @param int   $post_id The post to attach the meta to.
	 * @param mixed $value   The raw (already-serializable) value to store.
	 * @return void
	 */
	private function force_corrupt_access_meta( $post_id, $value ) {
		global $wpdb;
		$wpdb->insert(
			$wpdb->postmeta,
			array(
				'post_id'    => $post_id,
				'meta_key'   => META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS,
				'meta_value' => maybe_serialize( $value ),
			)
		);
		wp_cache_delete( $post_id, 'post_meta' );
		Jetpack_Memberships::clear_post_access_level_cache();
	}

	/**
	 * The exact corrupt shape seen in production — an array containing one empty
	 * string — must be treated as "everybody" rather than flowing through as an
	 * array and fataling the strict string-typed `earn_user_has_access` callback.
	 *
	 * This is the regression test for NL-715: it fails before the guard (returns
	 * the array) and passes after (returns the EVERYBODY default).
	 *
	 * @return void
	 */
	public function test_array_access_level_meta_defaults_to_everybody() {
		$post_id = self::factory()->post->create();
		$this->force_corrupt_access_meta( $post_id, array( '' ) );

		// Sanity check: the corrupt array really is persisted and is not empty().
		$raw = get_post_meta( $post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, true );
		$this->assertIsArray( $raw );
		$this->assertNotEmpty( $raw );

		$this->assertSame(
			Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_EVERYBODY,
			Jetpack_Memberships::get_post_access_level( $post_id )
		);
	}

	/**
	 * A multi-value array (another corrupt shape a non-REST writer could persist)
	 * is likewise coerced to the everybody default rather than returned as an array.
	 *
	 * @return void
	 */
	public function test_multi_value_array_access_level_meta_defaults_to_everybody() {
		$post_id = self::factory()->post->create();
		$this->force_corrupt_access_meta(
			$post_id,
			array(
				Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS,
				Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_SUBSCRIBERS,
			)
		);

		$this->assertSame(
			Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_EVERYBODY,
			Jetpack_Memberships::get_post_access_level( $post_id )
		);
	}

	/**
	 * A valid string access level is returned unchanged — the guard must not
	 * regress the normal path.
	 *
	 * @return void
	 */
	public function test_valid_string_access_level_meta_is_returned_unchanged() {
		$post_id = self::factory()->post->create();
		update_post_meta(
			$post_id,
			META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS,
			Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_SUBSCRIBERS
		);
		Jetpack_Memberships::clear_post_access_level_cache();

		$this->assertSame(
			Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_SUBSCRIBERS,
			Jetpack_Memberships::get_post_access_level( $post_id )
		);
	}

	/**
	 * An unset access level falls back to everybody, as before.
	 *
	 * @return void
	 */
	public function test_missing_access_level_meta_defaults_to_everybody() {
		$post_id = self::factory()->post->create();

		$this->assertSame(
			Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_EVERYBODY,
			Jetpack_Memberships::get_post_access_level( $post_id )
		);
	}

	/**
	 * Write-side defense (NL-715): once the meta is registered, an array written
	 * through the normal update_post_meta() path is coerced to '' by the
	 * sanitize_callback, so the corrupt value can never be persisted in the first
	 * place via writers that route through sanitize_meta().
	 *
	 * @return void
	 */
	public function test_sanitize_callback_coerces_array_write_to_empty_string() {
		// Activate the subscriptions module so register_block() actually registers
		// the meta (it returns early when the module is inactive).
		Jetpack_Options::update_option( 'active_modules', array( 'subscriptions' ) );
		register_subscription_block();

		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, array( '' ) );

		$this->assertSame(
			'',
			get_post_meta( $post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, true )
		);
	}

	/**
	 * The same write-side defense must leave a legitimate string write untouched.
	 *
	 * @return void
	 */
	public function test_sanitize_callback_preserves_valid_string_write() {
		Jetpack_Options::update_option( 'active_modules', array( 'subscriptions' ) );
		register_subscription_block();

		$post_id = self::factory()->post->create();
		update_post_meta(
			$post_id,
			META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS,
			Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_SUBSCRIBERS
		);

		$this->assertSame(
			Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_SUBSCRIBERS,
			get_post_meta( $post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, true )
		);
	}

	/**
	 * @dataProvider provide_rest_access_levels
	 *
	 * @param mixed $access_level Value sent in the request.
	 * @param bool  $is_allowed   Whether the request should succeed.
	 * @return void
	 */
	#[DataProvider( 'provide_rest_access_levels' )]
	public function test_rest_create_rejects_unknown_access_level( $access_level, $is_allowed ) {
		$this->set_up_rest_author();

		$response = $this->save_over_rest(
			'/wp/v2/posts',
			array(
				'title'  => 'Paid only',
				'status' => 'publish',
				'meta'   => array( META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS => $access_level ),
			)
		);

		if ( $is_allowed ) {
			$this->assertSame( 201, $response->get_status() );
			$this->assertSame( $access_level, get_post_meta( $response->get_data()['id'], META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, true ) );
		} else {
			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( 'rest_invalid_param', $response->get_data()['code'] );
			$this->assertEmpty(
				get_posts(
					array(
						'title'       => 'Paid only',
						'post_status' => 'any',
					)
				),
				'A rejected request must not create the post.'
			);
		}
	}

	/**
	 * @dataProvider provide_rest_access_levels
	 *
	 * @param mixed $access_level Value sent in the request.
	 * @param bool  $is_allowed   Whether the request should succeed.
	 * @return void
	 */
	#[DataProvider( 'provide_rest_access_levels' )]
	public function test_rest_update_rejects_unknown_access_level( $access_level, $is_allowed ) {
		$this->set_up_rest_author();
		$post_id = self::factory()->post->create( array( 'post_title' => 'Before' ) );
		update_post_meta( $post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_SUBSCRIBERS );

		$response = $this->save_over_rest(
			'/wp/v2/posts/' . $post_id,
			array(
				'title' => 'After',
				'meta'  => array( META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS => $access_level ),
			)
		);

		if ( $is_allowed ) {
			$this->assertSame( 200, $response->get_status() );
			$this->assertSame( $access_level, get_post_meta( $post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, true ) );
		} else {
			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( 'rest_invalid_param', $response->get_data()['code'] );
			$this->assertSame( 'Before', get_post( $post_id )->post_title, 'A rejected request must not update the post.' );
			$this->assertSame( Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_SUBSCRIBERS, get_post_meta( $post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, true ) );
		}
	}

	/**
	 * @return void
	 */
	public function test_rest_update_allows_unchanged_unknown_access_level() {
		$this->set_up_rest_author();
		$post_id = self::factory()->post->create( array( 'post_title' => 'Before' ) );
		update_post_meta( $post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, 'paid' );

		$response = $this->save_over_rest(
			'/wp/v2/posts/' . $post_id,
			array(
				'title' => 'After',
				'meta'  => array( META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS => 'paid' ),
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'After', get_post( $post_id )->post_title );
	}

	/**
	 * @dataProvider provide_footnotes_visibility
	 *
	 * @param string      $route_base   REST collection route.
	 * @param string      $post_type    Post type to create.
	 * @param string      $content      Post content.
	 * @param string      $access_level Stored access level, or '' for none.
	 * @param string|null $role         Role of the requesting user, or null when logged out.
	 * @param bool        $is_visible   Whether the footnotes should be returned.
	 * @return void
	 */
	#[DataProvider( 'provide_footnotes_visibility' )]
	public function test_rest_hides_footnotes_from_visitors_who_cannot_read_the_post( $route_base, $post_type, $content, $access_level, $role, $is_visible ) {
		Jetpack_Options::update_option( 'active_modules', array( 'subscriptions' ) );
		register_subscription_block();
		// The test case resets registered meta between tests, so core's registration from `init` is gone.
		register_block_core_footnotes_post_meta();

		$post_id   = self::factory()->post->create(
			array(
				'post_type'    => $post_type,
				'post_content' => $content,
			)
		);
		$footnotes = array(
			array(
				'id'      => 'fn-1',
				'content' => 'FOOTNOTE-SECRET',
			),
		);
		update_post_meta( $post_id, 'footnotes', wp_slash( wp_json_encode( $footnotes, JSON_UNESCAPED_SLASHES ) ) );
		update_post_meta( $post_id, META_NAME_FOR_POST_LEVEL_ACCESS_SETTINGS, $access_level );
		if ( $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		}

		// A fresh server fires `rest_api_init` again, which an earlier test's server already did.
		$GLOBALS['wp_rest_server'] = null;
		$response                  = rest_get_server()->dispatch( new WP_REST_Request( 'GET', $route_base . $post_id ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			$is_visible ? '[{"id":"fn-1","content":"FOOTNOTE-SECRET"}]' : '',
			$response->get_data()['meta']['footnotes']
		);
	}

	/**
	 * Data provider for the REST footnotes test.
	 *
	 * @return array
	 */
	public static function provide_footnotes_visibility() {
		$paywall = '<!-- wp:paragraph --><p>Intro</p><!-- /wp:paragraph --><!-- wp:jetpack/paywall /--><!-- wp:footnotes /-->';
		return array(
			'subscribers post, logged out'   => array( '/wp/v2/posts/', 'post', '', Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_SUBSCRIBERS, null, false ),
			'Paywall block page, logged out' => array( '/wp/v2/pages/', 'page', $paywall, '', null, false ),
			'public post, logged out'        => array( '/wp/v2/posts/', 'post', '', '', null, true ),
			'subscribers post, editor'       => array( '/wp/v2/posts/', 'post', '', Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_SUBSCRIBERS, 'editor', true ),
		);
	}

	/**
	 * Data provider for the REST access level tests.
	 *
	 * @return array
	 */
	public static function provide_rest_access_levels() {
		return array(
			'paid subscribers' => array( Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS, true ),
			'empty'            => array( '', true ),
			'typo'             => array( 'paid', false ),
			'all tiers'        => array( Abstract_Token_Subscription_Service::POST_ACCESS_LEVEL_PAID_SUBSCRIBERS_ALL_TIERS, false ),
			'not a string'     => array( 1, false ),
		);
	}

	/**
	 * Registers the meta and logs in a user who can edit posts.
	 *
	 * @return void
	 */
	private function set_up_rest_author() {
		Jetpack_Options::update_option( 'active_modules', array( 'subscriptions' ) );
		register_subscription_block();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
	}

	/**
	 * Sends a POST request to a posts route.
	 *
	 * @param string $route  REST route.
	 * @param array  $params Body params.
	 * @return WP_REST_Response
	 */
	private function save_over_rest( $route, $params ) {
		$request = new WP_REST_Request( 'POST', $route );
		$request->set_body_params( $params );
		return rest_get_server()->dispatch( $request );
	}
}
