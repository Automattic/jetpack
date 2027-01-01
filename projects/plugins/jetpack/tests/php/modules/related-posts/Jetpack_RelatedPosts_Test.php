<?php

use PHPUnit\Framework\Attributes\DataProvider;

require __DIR__ . '/../../../../modules/related-posts.php';

class Jetpack_RelatedPosts_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();

		Jetpack_RelatedPosts_Module::instance()->action_on_load();
		add_filter( 'jetpack_relatedposts_filter_options', '__return_null' );
	}

	/**
	 * Tear down.
	 *
	 * Reset the singleton's cached options so option state does not leak between
	 * tests (get_options() caches the first computed value on the instance).
	 */
	public function tear_down() {
		$options = new ReflectionProperty( Jetpack_RelatedPosts::class, 'options' );
		// @todo Remove this call once we no longer need to support PHP <8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$options->setAccessible( true );
		}
		$options->setValue( Jetpack_RelatedPosts::init(), null );

		parent::tear_down();
	}

	/**
	 * The Related Posts block renders through its own block callback, independently
	 * of the module's front-end asset gate (enabled_for_request()). Rendering the
	 * block must therefore enqueue its own stylesheet, otherwise the block appears
	 * as unstyled HTML in any context the gate skips — most notably a Related Posts
	 * block placed on a page while using a classic theme.
	 *
	 * Regression test for the "block CSS not enqueued on the frontend" bug. The fix
	 * must live on the block render path and must NOT widen enabled_for_request(),
	 * which would re-introduce #39783 (related posts auto-appended to classic-theme
	 * pages).
	 */
	public function test_render_block_enqueues_frontend_style() {
		$related_posts = Jetpack_RelatedPosts::init();

		// render_block() bails unless it is handling a front-end request.
		add_filter( 'jetpack_is_frontend', '__return_true' );

		// Use the module's real default options (enabled, size 3) instead of the
		// null options the shared set_up injects.
		remove_filter( 'jetpack_relatedposts_filter_options', '__return_null' );

		// Never hit the WordPress.com API during the test...
		add_filter(
			'pre_http_request',
			static function () {
				return new WP_Error( 'no_http_in_tests', 'HTTP disabled in tests' );
			}
		);

		// ...and inject a related post so the block produces markup.
		add_filter(
			'jetpack_relatedposts_returned_results',
			static function () {
				return array(
					array(
						'title' => 'A related post',
						'url'   => 'https://example.org/related-post/',
						'rel'   => '',
					),
				);
			}
		);

		// A singular post for render_block() to build against (it uses get_the_ID()).
		$post_id         = self::factory()->post->create();
		$GLOBALS['post'] = get_post( $post_id );

		// Sanity check: the stylesheet is not already enqueued.
		wp_dequeue_style( 'jetpack_related-posts' );
		$this->assertFalse( wp_style_is( 'jetpack_related-posts', 'enqueued' ) );

		// isServerRendered mirrors the get_server_rendered_html() path: calling
		// render_block() directly never registers a block, so block supports must
		// be skipped (otherwise WP_Block_Supports::apply_block_supports() reads an
		// offset on a null block_to_render and warns). The enqueue under test runs
		// before that branch, so this does not affect what we are asserting.
		$output = $related_posts->render_block(
			array(
				'isServerRendered'  => true,
				'displayThumbnails' => false,
				'displayDate'       => false,
			),
			''
		);

		$this->assertStringContainsString( 'jp-relatedposts-i2', $output, 'The block should render its markup.' );
		$this->assertTrue(
			wp_style_is( 'jetpack_related-posts', 'enqueued' ),
			'Rendering the Related Posts block should enqueue its stylesheet.'
		);

		// The block path only needs the stylesheet; the async script is intentionally
		// not enqueued here (enqueue_assets( false, true )).
		$this->assertFalse(
			wp_script_is( 'jetpack_related-posts', 'enqueued' ),
			'Rendering the Related Posts block should not enqueue the async script.'
		);
	}

	/**
	 * The stylesheet must only be enqueued when the block actually outputs markup.
	 * render_block() returns an empty string before the enqueue when there are no
	 * related posts, so rendering an empty block must not leave the stylesheet on
	 * the page.
	 */
	public function test_render_block_without_results_does_not_enqueue_style() {
		$related_posts = Jetpack_RelatedPosts::init();

		// render_block() bails unless it is handling a front-end request.
		add_filter( 'jetpack_is_frontend', '__return_true' );

		// Use the module's real default options (enabled, size 3) instead of the
		// null options the shared set_up injects.
		remove_filter( 'jetpack_relatedposts_filter_options', '__return_null' );

		// Never hit the WordPress.com API during the test...
		add_filter(
			'pre_http_request',
			static function () {
				return new WP_Error( 'no_http_in_tests', 'HTTP disabled in tests' );
			}
		);

		// ...and force an empty result set so the block renders nothing.
		add_filter( 'jetpack_relatedposts_returned_results', '__return_empty_array' );

		// A singular post for render_block() to build against (it uses get_the_ID()).
		$post_id         = self::factory()->post->create();
		$GLOBALS['post'] = get_post( $post_id );

		// Ensure a clean baseline: the stylesheet is not already enqueued.
		wp_dequeue_style( 'jetpack_related-posts' );
		$this->assertFalse( wp_style_is( 'jetpack_related-posts', 'enqueued' ) );

		$output = $related_posts->render_block(
			array(
				'displayThumbnails' => false,
				'displayDate'       => false,
			),
			''
		);

		$this->assertSame( '', $output, 'The block should render nothing when there are no related posts.' );
		$this->assertFalse(
			wp_style_is( 'jetpack_related-posts', 'enqueued' ),
			'The Related Posts block should not enqueue its stylesheet when it renders nothing.'
		);
	}

	/**
	 * Front-end init on a singular view enqueues the stylesheet and the legacy shortcode only on classic themes.
	 *
	 * @dataProvider provide_theme_types
	 * @param bool $is_block_theme Whether the active theme is a block theme.
	 */
	#[DataProvider( 'provide_theme_types' )]
	public function test_frontend_init_assets_and_shortcode_by_theme_type( $is_block_theme ) {
		add_filter( 'jetpack_is_fse_theme', $is_block_theme ? '__return_true' : '__return_false' );
		add_filter( 'jetpack_relatedposts_filter_enabled_for_request', '__return_true' );
		$this->go_to( get_permalink( self::factory()->post->create() ) );
		wp_dequeue_style( 'jetpack_related-posts' );

		Jetpack_RelatedPosts::init()->action_frontend_init();

		$this->assertSame( ! $is_block_theme, wp_style_is( 'jetpack_related-posts', 'enqueued' ) );
		$output = do_shortcode( '[jetpack-related-posts]' );
		if ( $is_block_theme ) {
			$this->assertStringNotContainsString( 'jp-relatedposts', $output );
		} else {
			$this->assertStringContainsString( "id='jp-relatedposts'", $output );
		}
	}

	/**
	 * Data provider for test_frontend_init_assets_and_shortcode_by_theme_type.
	 *
	 * @return array
	 */
	public static function provide_theme_types() {
		return array(
			'block theme'   => array( true ),
			'classic theme' => array( false ),
		);
	}

	public function test_reading_settings_preview_enqueues_style_on_block_themes() {
		add_filter( 'jetpack_is_fse_theme', '__return_true' );
		$pagenow            = $GLOBALS['pagenow'];
		$GLOBALS['pagenow'] = 'options-reading.php';
		wp_dequeue_style( 'jetpack_related-posts' );

		Jetpack_RelatedPosts::init()->action_admin_init();
		$GLOBALS['pagenow'] = $pagenow;

		$this->assertTrue( wp_style_is( 'jetpack_related-posts', 'enqueued' ) );
	}

	/**
	 * Verify that 'enabled' remains the same if it's true.
	 *
	 * @since  4.7.0
	 */
	public function test_options_ok() {
		$options_after_parse = array(
			'enabled'         => true,
			'show_headline'   => true,
			'show_thumbnails' => true,
			'show_date'       => true,
			'show_context'    => true,
			'layout'          => 'grid',
			'headline'        => 'Related',
			'size'            => null,
		);
		$options             = $options_after_parse;

		$this->assertEquals( $options_after_parse, Jetpack_RelatedPosts::init()->parse_options( $options ) );
	}

	/**
	 * Verify that if 'enabled' is somehow not passed to saving request, it's set to true.
	 *
	 * @since  4.7.0
	 */
	public function test_options_enabled_true_if_not_set() {
		$options_after_parse = array(
			// The option 'enabled' isn't passed if it's saved in Customizer
			'show_headline'   => true,
			'show_thumbnails' => true,
			'show_date'       => true,
			'show_context'    => true,
			'layout'          => 'grid',
			'headline'        => 'Related',
			'size'            => null,
		);
		$options             = $options_after_parse;

		// Must be true after saving in Customizer
		$options_after_parse['enabled'] = true;

		$this->assertEquals( $options_after_parse, Jetpack_RelatedPosts::init()->parse_options( $options ) );
	}

	/**
	 * Verify that 'enabled' is set to true if one of the keys saved by Customizer are passed.
	 *
	 * @since  4.7.0
	 */
	public function test_options_enabled_false_if_has_customizer_key() {
		$options_after_parse = array(
			'enabled'         => true,
			'show_headline'   => false,
			'show_thumbnails' => false,
			'show_date'       => true,
			'show_context'    => false,
			'layout'          => 'grid',
			'headline'        => 'Related',
			'size'            => null,
		);

		$this->assertEquals(
			$options_after_parse,
			Jetpack_RelatedPosts::init()->parse_options(
				array(
					'enabled'   => false,
					'show_date' => true,
				)
			)
		);

		$options_after_parse['show_date'] = false;
		$this->assertEquals(
			$options_after_parse,
			Jetpack_RelatedPosts::init()->parse_options(
				array(
					'show_date' => false,
				)
			)
		);
	}

	/**
	 * Verify that 'enabled' can be saved as false if it's explicitly set to false.
	 *
	 * @since  4.7.0
	 */
	public function test_options_enabled_false_if_not_customizer_key() {
		$options = array(
			'enabled'         => false, // set to false
			'show_headline'   => true,
			'show_thumbnails' => true,
			'size'            => null,
		);

		// When enabled is false, the other options are cleared.
		$empty_options = array(
			'enabled' => false,
			'size'    => null,
		);

		$this->assertEquals( $empty_options, Jetpack_RelatedPosts::init()->parse_options( $options ) );
	}

	private const GATED_BODY = 'Secret paragraph that paying subscribers alone are supposed to read. It runs well past the fifty word trim so the leak is visible in the excerpt: alpha bravo charlie delta echo foxtrot golf hotel india juliett kilo lima mike november oscar papa quebec romeo sierra tango uniform victor whiskey xray yankee zulu one two three four five six seven eight nine ten.';

	/**
	 * Creates a post and gives it a Newsletter access level.
	 *
	 * @param array  $args   Arguments for the post factory.
	 * @param string $access Newsletter access level, or '' to leave the post ungated.
	 * @return int Post ID.
	 */
	private function create_post( array $args = array(), $access = 'subscribers' ) {
		$post_id = self::factory()->post->create(
			array_merge(
				array(
					'post_title'   => 'A gated post',
					'post_content' => self::GATED_BODY,
					'post_excerpt' => '',
				),
				$args
			)
		);

		if ( '' !== $access ) {
			update_post_meta( $post_id, '_jetpack_newsletter_access', $access );
		}

		return $post_id;
	}

	public function test_gated_post_excerpt_is_not_built_from_the_body() {
		$data = Jetpack_RelatedPosts::init()->get_related_post_data_for_post( $this->create_post(), 0, 0 );

		$this->assertSame( '', $data['excerpt'] );
	}

	public function test_ungated_post_excerpt_is_still_built_from_the_body() {
		$data = Jetpack_RelatedPosts::init()->get_related_post_data_for_post( $this->create_post( array(), '' ), 0, 0 );

		$this->assertStringContainsString( 'Secret paragraph', $data['excerpt'] );
	}

	public function test_gated_post_keeps_its_manual_excerpt() {
		$post_id = $this->create_post( array( 'post_excerpt' => 'A summary the author chose to publish.' ) );

		$data = Jetpack_RelatedPosts::init()->get_related_post_data_for_post( $post_id, 0, 0 );

		$this->assertSame( 'A summary the author chose to publish.', $data['excerpt'] );
	}

	/**
	 * Escaped text in an excerpt is decoded without turning into tags.
	 *
	 * @dataProvider provide_escaped_excerpts
	 * @param string $stored   The excerpt as stored.
	 * @param string $expected The excerpt Related Posts returns.
	 */
	#[DataProvider( 'provide_escaped_excerpts' )]
	public function test_escaped_markup_in_the_excerpt_is_not_decoded_into_tags( $stored, $expected ) {
		$post_id = $this->create_post( array( 'post_excerpt' => $stored ), '' );

		$data = Jetpack_RelatedPosts::init()->get_related_post_data_for_post( $post_id, 0, 0 );

		$this->assertSame( $expected, $data['excerpt'] );
	}

	/**
	 * Data provider for test_escaped_markup_in_the_excerpt_is_not_decoded_into_tags.
	 *
	 * @return array
	 */
	public static function provide_escaped_excerpts() {
		return array(
			'img tag'                  => array( '&lt;img src=x onerror=alert(1)&gt; Tom &amp; Jerry, a &lt; b', 'Tom & Jerry, a < b' ),
			'tag rebuilt by stripping' => array( '&lt;&lt;b&gt;img src=x onerror=alert(1)&gt;Text', 'img src=x onerror=alert(1)>Text' ),
			'less-than before a digit' => array( 'If x &lt;10 then y.', 'If x <10 then y.' ),
			'heart'                    => array( 'I &lt;3 cats &gt; dogs', 'I <3 cats > dogs' ),
			'less-than-or-equal'       => array( 'x &lt;= y', 'x <= y' ),
		);
	}

	public function test_gated_post_title_does_not_fall_back_to_the_body() {
		$post_id = $this->create_post( array( 'post_title' => '' ) );

		$data = Jetpack_RelatedPosts::init()->get_related_post_data_for_post( $post_id, 0, 0 );

		$this->assertSame( 'Untitled Post', $data['title'] );
	}

	public function test_untitled_ungated_post_title_still_falls_back_to_the_body() {
		$post_id = $this->create_post( array( 'post_title' => '' ), '' );

		$data = Jetpack_RelatedPosts::init()->get_related_post_data_for_post( $post_id, 0, 0 );

		$this->assertStringContainsString( 'Secret', $data['title'] );
	}

	public function test_gated_post_image_is_not_taken_from_the_body() {
		$post_id = $this->create_post(
			array( 'post_content' => '<img src="https://example.org/in-the-body.jpg" width="800" height="600" alt="In the body" />' )
		);

		$data = Jetpack_RelatedPosts::init()->get_related_post_data_for_post( $post_id, 0, 0 );

		$this->assertSame( '', $data['img']['src'] );
		$this->assertSame( '', $data['img']['alt_text'] );
	}

	public function test_ungated_post_image_is_still_taken_from_the_body() {
		$post_id = $this->create_post(
			array( 'post_content' => '<img src="https://example.org/in-the-body.jpg" width="800" height="600" alt="In the body" />' ),
			''
		);

		$data = Jetpack_RelatedPosts::init()->get_related_post_data_for_post( $post_id, 0, 0 );

		$this->assertStringContainsString( 'in-the-body.jpg', $data['img']['src'] );
	}

	/**
	 * Bodies of the requests sent to the WordPress.com related posts API.
	 *
	 * @var array[]
	 */
	private $api_requests = array();

	/**
	 * Answers related posts API requests with the given posts, in order, and records each request body.
	 *
	 * @param int[] $hits Post IDs the API returns.
	 */
	private function stub_related_posts_api( array $hits ) {
		remove_filter( 'jetpack_relatedposts_filter_options', '__return_null' );

		add_filter(
			'pre_http_request',
			function ( $pre, $args ) use ( $hits ) {
				$this->api_requests[] = $args['body'];
				$found                = array();
				foreach ( array_slice( $hits, 0, $args['body']['size'] ) as $hit ) {
					$found[] = array( 'fields' => array( 'post_id' => $hit ) );
				}

				return array(
					'headers'  => array(),
					'body'     => wp_json_encode( array( 'hits' => $found ), JSON_UNESCAPED_SLASHES ),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			10,
			2
		);
	}

	/**
	 * Set the stored and filtered Related Posts options.
	 *
	 * @param mixed     $saved_options The stored Related Posts settings.
	 * @param bool|null $override      Optional filtered enabled value.
	 */
	private function set_related_posts_options( $saved_options, $override ) {
		remove_filter( 'jetpack_relatedposts_filter_options', '__return_null' );
		if ( null === $saved_options ) {
			Jetpack_Options::delete_option( 'relatedposts' );
		} else {
			Jetpack_Options::update_option( 'relatedposts', $saved_options );
		}
		if ( null !== $override ) {
			add_filter(
				'jetpack_relatedposts_filter_options',
				static function ( $options ) use ( $override ) {
					$options['enabled'] = $override;
					return $options;
				}
			);
		}
	}

	/**
	 * @dataProvider effective_enabled_options
	 */
	#[DataProvider( 'effective_enabled_options' )]
	public function test_block_uses_effective_enabled_option( $saved_options, $override, $enabled ) {
		$this->set_related_posts_options( $saved_options, $override );
		add_filter( 'jetpack_is_frontend', '__return_true' );
		add_filter(
			'jetpack_active_modules',
			static function ( $modules ) {
				$modules[] = 'related-posts';
				return $modules;
			}
		);
		$this->stub_related_posts_api( self::factory()->post->create_many( 3 ) );
		$GLOBALS['post'] = get_post( self::factory()->post->create() );

		require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/related-posts/related-posts.php';

		$registered = WP_Block_Type_Registry::get_instance()->is_registered( 'jetpack/related-posts' );
		if ( ! $registered ) {
			register_block_type(
				JETPACK__PLUGIN_DIR . 'extensions/blocks/related-posts',
				array( 'render_callback' => 'Automattic\Jetpack\Extensions\RelatedPosts\render_block' )
			);
		}

		try {
			$output = do_blocks( '<!-- wp:jetpack/related-posts /-->' );
			if ( $enabled ) {
				$this->assertStringContainsString( 'jp-relatedposts-i2', $output );
				$this->assertStringContainsString( 'data-post-count="3"', $output );
			} else {
				$this->assertSame( '', $output );
			}
		} finally {
			if ( ! $registered ) {
				unregister_block_type( 'jetpack/related-posts' );
			}
		}
	}

	/**
	 * @dataProvider effective_enabled_options
	 */
	#[DataProvider( 'effective_enabled_options' )]
	public function test_rest_status_uses_effective_enabled_option( $saved_options, $override, $enabled ) {
		$this->set_related_posts_options( $saved_options, $override );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$response = rest_do_request( new WP_REST_Request( 'GET', '/wpcom/v2/related-posts' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $enabled, $response->get_data()['enabled'] );
		$this->assertSame( $enabled, $response->get_data()['options']['enabled'] );
	}

	public static function effective_enabled_options() {
		return array(
			'no saved settings'   => array( null, null, true ),
			'partial settings'    => array( array( 'show_date' => false ), null, true ),
			'malformed settings'  => array( 'legacy', null, true ),
			'explicitly enabled'  => array( array( 'enabled' => true ), null, true ),
			'explicitly disabled' => array( array( 'enabled' => false ), null, false ),
			'filter enables'      => array( array( 'enabled' => false ), true, true ),
			'filter disables'     => array( array( 'enabled' => true ), false, false ),
		);
	}

	public function test_origin_post_is_dropped_after_one_cached_lookup() {
		$post_id = self::factory()->post->create();
		$hits    = self::factory()->post->create_many( 4 );
		$this->stub_related_posts_api( $hits );

		$related_posts = Jetpack_RelatedPosts::init();
		$first         = $related_posts->get_for_post_id( $post_id, array( 'origin_post_id' => $hits[1] ) );
		$second        = $related_posts->get_for_post_id( $post_id, array( 'origin_post_id' => 987654 ) );

		$this->assertCount( 1, $this->api_requests, 'A different origin should reuse the cached lookup.' );
		$this->assertSame( 4, $this->api_requests[0]['size'] );
		$this->assertSame( array( $hits[0], $hits[2], $hits[3] ), wp_list_pluck( $first, 'id' ) );
		$this->assertSame( array( 0, 1, 2 ), array_column( wp_list_pluck( $first, 'url_meta' ), 'position' ) );
		$this->assertSame( array_slice( $hits, 0, 3 ), wp_list_pluck( $second, 'id' ) );
	}

	public function test_hits_filter_gets_the_configured_count_without_the_origin() {
		$post_id = self::factory()->post->create();
		$hits    = self::factory()->post->create_many( 4 );
		$this->stub_related_posts_api( $hits );
		add_filter(
			'jetpack_relatedposts_filter_hits',
			static function ( $found ) {
				return array_slice( $found, 0, 3 );
			}
		);

		$related = Jetpack_RelatedPosts::init()->get_for_post_id( $post_id, array( 'origin_post_id' => $hits[0] ) );

		$this->assertSame( array( $hits[1], $hits[2], $hits[3] ), wp_list_pluck( $related, 'id' ) );
	}

	public function test_lookup_inside_a_hits_filter_keeps_its_usual_results() {
		$post_id       = self::factory()->post->create();
		$other_post_id = self::factory()->post->create();
		$hits          = self::factory()->post->create_many( 4 );
		$this->stub_related_posts_api( $hits );
		$related_posts = Jetpack_RelatedPosts::init();
		$inner         = array();
		$nested        = false;
		add_filter(
			'jetpack_relatedposts_filter_hits',
			static function ( $found ) use ( $related_posts, $other_post_id, &$inner, &$nested ) {
				if ( ! $nested ) {
					$nested = true;
					$inner  = $related_posts->get_for_post_id( $other_post_id, array() );
				}
				return $found;
			}
		);

		$outer = $related_posts->get_for_post_id( $post_id, array( 'origin_post_id' => $hits[0] ) );

		$this->assertSame( array( $hits[1], $hits[2], $hits[3] ), wp_list_pluck( $outer, 'id' ) );
		$this->assertSame( array( $hits[0], $hits[1], $hits[2] ), wp_list_pluck( $inner, 'id' ) );
	}

	public function test_block_drops_the_origin_post_from_the_url() {
		add_filter( 'jetpack_is_frontend', '__return_true' );
		$hits            = self::factory()->post->create_many( 4 );
		$GLOBALS['post'] = get_post( self::factory()->post->create() );
		$this->stub_related_posts_api( $hits );

		$_GET['relatedposts_origin'] = (string) $hits[0];
		$output                      = Jetpack_RelatedPosts::init()->render_block(
			array(
				'isServerRendered'  => true,
				'displayThumbnails' => false,
				'displayDate'       => false,
			),
			''
		);
		unset( $_GET['relatedposts_origin'] );

		$this->assertSame( 4, $this->api_requests[0]['size'] );
		$this->assertStringNotContainsString( 'href="' . esc_url( get_permalink( $hits[0] ) ) . '"', $output );
		$this->assertStringContainsString( 'href="' . esc_url( get_permalink( $hits[3] ) ) . '"', $output );
	}
}
